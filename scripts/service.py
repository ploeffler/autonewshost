#!/usr/bin/env python3
"""Dauerbetrieb unter Linux: Scheduler und HTTPS-Auslieferung als ein Dienst (T182).

Befehle: ``run`` (Vordergrund, auch für systemd), ``start`` (im Hintergrund),
``stop``, ``status``, ``install-systemd``/``uninstall-systemd``.

* Genau eine Instanz je Projektordner: exklusive Sperre ``state/service/service.lock``
  (der Kernel gibt sie beim Prozessende frei; es gibt keine veralteten Sperren).
* ``stop`` signalisiert nur den eigenen, geprüften Dienstprozess. Der Dienst beendet
  den Scheduler, wartet auf laufende Produktionsläufe und beendet sie erst nach
  Ablauf der Frist geordnet (SIGTERM an die eigene Prozessgruppe).
* Zustand für die Wiederaufnahme: ``state/service/state.json`` (Zeitpunkte, laufende
  und unterbrochene Aufträge, zuletzt produzierte Slots). Ein Neustart startet eine
  Sendung nur, wenn der Slot fällig ist und noch nicht produziert wurde.
* Betriebsart ``systemd`` (``run --managed systemd``) und manuelle Skripte werden
  getrennt: Läuft der Dienst unter systemd, verweisen start/stop darauf.
* Die öffentliche Ausgabe und die Verwaltung laufen auf zwei getrennten HTTPS-Listenern.
  Ports und Bind-Adressen stehen in ``service.public`` und ``service.admin`` der
  Konfiguration; Aufrufargumente und Umgebungsvariablen (``PNH_PORT``, ``PNH_BIND``,
  ``PNH_ADMIN_PORT``, ``PNH_ADMIN_BIND``, ``PNH_ALLOW_PUBLIC_BIND``,
  ``PNH_ADMIN_ALLOW_PUBLIC_BIND``) haben Vorrang. Ohne TLS-Zertifikat aus
  ``scripts/tls_certs.py`` liefert keiner der beiden Listener aus; einen unverschlüsselten
  Ersatz gibt es nicht. Eine öffentliche Bind-Adresse ist nur mit ``allow_public_bind``
  erlaubt, und die Verwaltung verlangt an einem TLS-Listener eigene Zugangsdaten
  (``ADMIN_PASSWORD_HASH``). Anmeldung, Sitzung und CSRF: ``scripts/admin_server.py``.
* Speichergrenzen: ``state/service/service.log`` wird bei Überschreiten von
  ``PNH_LOG_MAX_BYTES`` (Standard 5 MiB) per Copy-Truncate gekürzt; ``PNH_LOG_KEEP``
  (Standard 3) gibt an, wie viele Fassungen als ``service.log.1`` bis ``service.log.N``
  bleiben. ``PNH_LOG_MAX_BYTES=0`` schaltet die Rotation ab, ``PNH_LOG_KEEP=0`` behält
  keine Fassung. Die Liste ``interrupted`` im Zustand bleibt auf die letzten
  ``INTERRUPTED_KEEP`` Einträge begrenzt. Der Zustand führt unter ``storage`` die
  Dateigrößen, den freien Speicher und Warnungen; ``status`` zeigt sie samt Ende des
  Protokolls (``--log-lines``), damit ein voller Speicher oder ein wachsender Log
  ohne Handarbeit erkennbar ist.
"""
import argparse
import datetime as dt
from dataclasses import dataclass
import fcntl
import json
import os
from pathlib import Path
import shutil
import signal
import subprocess
import sys
import threading
import time

try:
    from . import local_runtime, tls_certs
except ImportError:
    import local_runtime
    import tls_certs

ROOT = Path(__file__).resolve().parents[1]
UNIT_NAME = 'personalnewshost.service'
EXIT_RUNNING, EXIT_STOPPED, EXIT_FAILED = 0, 3, 1
DEFAULT_TICK, DEFAULT_PUBLIC_PORT, DEFAULT_ADMIN_PORT, STOP_GRACE = 60, 443, 8444, 90
DEFAULT_BIND = '127.0.0.1'  # Container-Betrieb setzt PNH_BIND=0.0.0.0 (Dockerfile)
DEFAULT_ADMIN_BIND = '127.0.0.1'
HEALTH_MIN_AGE = 180  # Sekunden ohne Zustandsschreiben, ab denen der Dienst als ausgefallen gilt
LOG_MAX_BYTES, LOG_KEEP = 5 * 1024 * 1024, 3
DISK_WARN_BYTES, STATE_WARN_BYTES = 500 * 1024 * 1024, 256 * 1024
INTERRUPTED_KEEP, ERROR_TEXT_MAX, LOG_TAIL_LINES = 50, 300, 10
LOOPBACK = frozenset({'127.0.0.1', '::1', 'localhost'})
TRUE_VALUES = frozenset({'1', 'true', 'yes', 'on', 'ja'})
FALSE_VALUES = frozenset({'0', 'false', 'no', 'off', 'nein'})


def service_paths(root=ROOT):
    folder = Path(root).resolve() / 'state' / 'service'
    return {'dir': folder, 'lock': folder / 'service.lock', 'pid': folder / 'service.pid',
            'state': folder / 'state.json', 'log': folder / 'service.log'}


def now_iso():
    return dt.datetime.now(dt.timezone.utc).isoformat(timespec='seconds')


def read_state(paths):
    try:
        value = json.loads(paths['state'].read_text(encoding='utf-8'))
        return value if isinstance(value, dict) else {}
    except (OSError, ValueError):
        return {}


def write_state(paths, state):
    paths['dir'].mkdir(parents=True, exist_ok=True)
    temporary = paths['state'].with_name('.state.json.tmp')
    temporary.write_text(json.dumps(state, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    os.replace(temporary, paths['state'])


def lock_held(paths):
    """True if another process holds the instance lock."""
    try:
        descriptor = os.open(paths['lock'], os.O_RDWR)
    except OSError:
        return False
    try:
        fcntl.flock(descriptor, fcntl.LOCK_EX | fcntl.LOCK_NB)
        fcntl.flock(descriptor, fcntl.LOCK_UN)
        return False
    except OSError:
        return True
    finally:
        os.close(descriptor)


def acquire_lock(paths):
    paths['dir'].mkdir(parents=True, exist_ok=True)
    descriptor = os.open(paths['lock'], os.O_RDWR | os.O_CREAT, 0o600)
    try:
        fcntl.flock(descriptor, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        os.close(descriptor)
        return None
    return descriptor


def process_is_ours(pid, root=ROOT, markers=('service.py', 'local_runtime.py')):
    """The process exists, belongs to this user and was started from this project."""
    try:
        command = Path(f'/proc/{int(pid)}/cmdline').read_bytes().split(b'\0')
        if Path(f'/proc/{int(pid)}').stat().st_uid != os.getuid():
            return False
    except (OSError, ValueError):
        return False
    text = ' '.join(part.decode('utf-8', 'replace') for part in command)
    return str(Path(root).resolve()) in text and any(marker in text for marker in markers)


def pid_alive(pid):
    try:
        os.kill(int(pid), 0)
        return True
    except (OSError, ValueError, TypeError):
        return False


@dataclass(frozen=True)
class Listener:
    """Ein Listener: Port, Bind-Adresse und Erlaubnis für eine öffentliche Bindung."""

    port: int
    bind: str = DEFAULT_BIND
    allow_public_bind: bool = False

    @property
    def public(self):
        return str(self.bind).strip() not in LOOPBACK


@dataclass(frozen=True)
class ServiceSettings:
    """Beide Listener und die TLS-Einstellungen aus ``scripts/tls_certs.py``."""

    public: Listener
    admin: Listener
    tls: tls_certs.TlsSettings


def _config_section(config):
    try:
        value = json.loads(Path(config).read_text(encoding='utf-8')).get('service')
    except (OSError, ValueError, AttributeError):
        return {}  # der Scheduler meldet Konfigurationsfehler selbst
    return value if isinstance(value, dict) else {}


def _setting(section, name, field, overrides, environ, variable, default):
    """Aufrufargument vor Umgebung vor Konfiguration vor Standard."""
    value = overrides.get(name + '_' + field)
    if value not in (None, ''):
        return value
    from_environment = str(environ.get(variable, '')).strip()
    if from_environment:
        return from_environment
    value = (section.get(name) or {}).get(field)
    return default if value is None else value


def _port(value, label):
    try:
        port = int(str(value).strip())
    except (TypeError, ValueError):
        raise ValueError(label + ' ist keine ganze Zahl') from None
    if not 1 <= port <= 65535:
        raise ValueError(label + ' muss zwischen 1 und 65535 liegen')
    return port


def _boolean(value, label):
    if isinstance(value, bool):
        return value
    text = str(value).strip().lower()
    if text in TRUE_VALUES:
        return True
    if text in FALSE_VALUES:
        return False
    raise ValueError(label + ' ist kein Wahrheitswert')


def _tls_settings(section, overrides, environ, root):
    tls = section.get('tls') if isinstance(section.get('tls'), dict) else {}
    defaults = {'certificate': tls_certs.DEFAULT_CERT, 'key': tls_certs.DEFAULT_KEY}

    def resolve(value):
        path = Path(str(value)).expanduser()
        return str((path if path.is_absolute() else Path(root) / path).resolve())

    def chosen(variable, key, field):
        if overrides.get(key) is not None:
            return overrides[key]
        if str(environ.get(variable, '')).strip():
            return None  # Umgebung hat Vorrang; tls_certs liest die Variable selbst
        return resolve(tls.get(field) or defaults[field])

    hosts = overrides.get('tls_hosts')
    if hosts is None and not str(environ.get(tls_certs.HOSTS_VARIABLE, '')).strip():
        hosts = tls.get('hosts')
    return tls_certs.load_settings(
        environ, cert_file=chosen(tls_certs.CERT_VARIABLE, 'tls_cert', 'certificate'),
        key_file=chosen(tls_certs.KEY_VARIABLE, 'tls_key', 'key'), hosts=hosts)


def load_settings(root=ROOT, config=None, environ=None, overrides=None):
    """Ports, Bind-Adressen und TLS auflösen; Fehler nennen die Einstellung, nie einen Wert."""
    root = Path(root).resolve()
    environ = os.environ if environ is None else environ
    overrides = dict(overrides or {})
    section = _config_section(config or local_runtime.layout(root)['config'])
    public = Listener(
        _port(_setting(section, 'public', 'port', overrides, environ, 'PNH_PORT', DEFAULT_PUBLIC_PORT),
              'Port der öffentlichen Ausgabe'),
        str(_setting(section, 'public', 'bind', overrides, environ, 'PNH_BIND', DEFAULT_BIND)).strip(),
        _boolean(_setting(section, 'public', 'allow_public_bind', overrides, environ,
                          'PNH_ALLOW_PUBLIC_BIND', False), 'allow_public_bind der öffentlichen Ausgabe'))
    admin = Listener(
        _port(_setting(section, 'admin', 'port', overrides, environ, 'PNH_ADMIN_PORT', DEFAULT_ADMIN_PORT),
              'Port der Verwaltung'),
        str(_setting(section, 'admin', 'bind', overrides, environ, 'PNH_ADMIN_BIND', DEFAULT_ADMIN_BIND)).strip(),
        _boolean(_setting(section, 'admin', 'allow_public_bind', overrides, environ,
                          'PNH_ADMIN_ALLOW_PUBLIC_BIND', False), 'allow_public_bind der Verwaltung'))
    if not public.bind or not admin.bind:
        raise ValueError('Bind-Adresse fehlt')
    return ServiceSettings(public, admin, _tls_settings(section, overrides, environ, root))


def describe_error(error):
    """Kurzer, klarer Text für Zustand und Protokoll; enthält keine Zugangsdaten."""
    if isinstance(error, OSError) and error.strerror:
        text = f'{type(error).__name__}: {error.strerror}'
    else:
        text = f'{type(error).__name__}: {error}'
    return text[:ERROR_TEXT_MAX]


def _limit(name, value, default, minimum, maximum):
    """Umgebungswert prüfen; ein unbrauchbarer Wert fällt auf den Standard zurück und wird gemeldet."""
    if value is None or str(value).strip() == '':
        return default, ''
    try:
        number = int(str(value).strip())
    except (TypeError, ValueError):
        return default, f'{name} ist keine ganze Zahl; es gilt der Standard {default}'
    if not minimum <= number <= maximum:
        return default, f'{name} muss zwischen {minimum} und {maximum} liegen; es gilt der Standard {default}'
    return number, ''


def log_limits(environ=None):
    """(max_bytes, keep, notes) für ``service.log`` aus ``PNH_LOG_MAX_BYTES`` und ``PNH_LOG_KEEP``."""
    environ = os.environ if environ is None else environ
    max_bytes, first = _limit('PNH_LOG_MAX_BYTES', environ.get('PNH_LOG_MAX_BYTES'), LOG_MAX_BYTES, 0, 1 << 40)
    keep, second = _limit('PNH_LOG_KEEP', environ.get('PNH_LOG_KEEP'), LOG_KEEP, 0, 20)
    return max_bytes, keep, [note for note in (first, second) if note]


def rotate_log(paths, max_bytes, keep):
    """``service.log`` per Copy-Truncate kürzen; ``None``, solange die Grenze nicht erreicht ist.

    Copy-Truncate statt Umbenennen: Produktionsläufe halten das Protokoll über ihr
    offenes Dateiende (``O_APPEND``) und schrieben sonst in die weggeräumte Fassung weiter.
    """
    log = Path(paths['log'])
    try:
        size = log.stat().st_size
    except OSError:
        return None
    if max_bytes <= 0 or size <= max_bytes:
        return None
    if keep > 0:
        for index in range(keep - 1, 0, -1):
            older, newer = log.with_name(f'{log.name}.{index + 1}'), log.with_name(f'{log.name}.{index}')
            if newer.exists():
                os.replace(newer, older)
        shutil.copyfile(log, log.with_name(log.name + '.1'))
    with open(log, 'r+b') as handle:
        handle.truncate(0)
    return {'rotated_at': now_iso(), 'released_bytes': size, 'kept': keep}


def log_tail(path, lines=LOG_TAIL_LINES, limit=8192):
    """Letzte Zeilen des Protokolls für die Diagnose; ohne Datei leer."""
    if lines <= 0:
        return []
    try:
        with open(path, 'rb') as handle:
            handle.seek(0, os.SEEK_END)
            handle.seek(max(0, handle.tell() - limit))
            data = handle.read()
    except OSError:
        return []
    return data.decode('utf-8', 'replace').splitlines()[-lines:]


def _size(path):
    try:
        return Path(path).stat().st_size
    except OSError:
        return 0


def trim_state(state, keep=INTERRUPTED_KEEP):
    """``interrupted`` bleibt begrenzt, damit die Zustandsdatei nicht unbegrenzt wächst."""
    interrupted = state.get('interrupted')
    if isinstance(interrupted, list) and len(interrupted) > keep:
        state['interrupted'] = interrupted[-keep:]


def storage_report(root, paths, max_bytes, keep, notes=()):
    """Speicherlage für Zustand und ``status``: Dateigrößen, freier Platz, Warnungen."""
    report = {'log': str(paths['log']), 'log_bytes': _size(paths['log']), 'log_max_bytes': max_bytes,
              'log_keep': keep, 'state_bytes': _size(paths['state']),
              'state_max_bytes': STATE_WARN_BYTES, 'disk_warn_bytes': DISK_WARN_BYTES,
              'warnings': list(notes)}
    try:
        usage = shutil.disk_usage(str(Path(root)))
        report.update({'disk_free_bytes': usage.free, 'disk_total_bytes': usage.total})
    except OSError as error:
        report['disk_error'] = describe_error(error)
    if max_bytes > 0 and report['log_bytes'] > max_bytes:
        report['warnings'].append(f'Protokoll über der Grenze ({report["log_bytes"]} > {max_bytes} Bytes)')
    if report.get('disk_free_bytes') is not None and report['disk_free_bytes'] < DISK_WARN_BYTES:
        report['warnings'].append(f'Wenig freier Speicher ({report["disk_free_bytes"]} Bytes)')
    if report['state_bytes'] > STATE_WARN_BYTES:
        report['warnings'].append(f'Zustandsdatei groß ({report["state_bytes"]} Bytes)')
    return report


class Service:
    """Scheduler loop; clock, due-check and job launch are injectable for tests."""

    def __init__(self, root=ROOT, config=None, port=None, tick=DEFAULT_TICK, managed='manual',
                 due_fn=None, launch_fn=None, clock=None, bind=None, admin=None, admin_port=None,
                 admin_bind=None, allow_public_bind=None, admin_allow_public_bind=None,
                 settings=None, environ=None, log_max_bytes=None, log_keep=None):
        self.root, self.paths = Path(root).resolve(), service_paths(root)
        self.layout = local_runtime.layout(self.root)
        self.config = Path(config) if config else self.layout['config']
        self.log_max_bytes, self.log_keep, self.log_notes = log_limits(environ)
        if log_max_bytes is not None:
            self.log_max_bytes = int(log_max_bytes)
        if log_keep is not None:
            self.log_keep = int(log_keep)
        self.settings = settings or load_settings(
            self.root, self.config, overrides={
                'public_port': port, 'public_bind': bind, 'public_allow_public_bind': allow_public_bind,
                'admin_port': admin_port, 'admin_bind': admin_bind,
                'admin_allow_public_bind': admin_allow_public_bind})
        self.public_listener, self.admin_listener = self.settings.public, self.settings.admin
        self.port, self.bind = self.public_listener.port, self.public_listener.bind
        self.admin_port, self.admin_bind = self.admin_listener.port, self.admin_listener.bind
        self.tick_seconds, self.managed = tick, managed
        self.due_fn = due_fn or (lambda show: local_runtime.due(self.config, show, self.layout, self.clock()))
        self.launch_fn = launch_fn or self._launch
        self.clock = clock or (lambda: dt.datetime.now(dt.timezone.utc))
        self.stop_event = threading.Event()
        self.jobs, self.server, self.http_thread = {}, None, None
        self.admin_app = admin
        self.admin_server, self.admin_thread, self.admin_error = None, None, ''
        self.tls_context, self.tls_info, self.tls_error = None, None, ''
        self.state = read_state(self.paths)
        self.state.setdefault('produced', {})

    # --- storage ------------------------------------------------------------
    def rotate_logs(self):
        """Protokoll vor dem nächsten Start kürzen; Ergebnis bleibt für ``status`` im Zustand."""
        result = rotate_log(self.paths, self.log_max_bytes, self.log_keep)
        if result is not None:
            self.state['log_rotation'] = {**result, 'max_bytes': self.log_max_bytes, 'keep': self.log_keep}

    # --- jobs -------------------------------------------------------------
    def _launch(self, show):
        command = [sys.executable, str(Path(__file__).with_name('local_runtime.py')), 'produce',
                   '--config', str(self.config), '--show', show]
        log = open(self.paths['log'], 'ab')
        return subprocess.Popen(command, cwd=self.root, stdin=subprocess.DEVNULL, stdout=log, stderr=log,
                                start_new_session=True)

    def _job_running(self, job):
        handle = job.get('handle')
        if handle is not None:
            return handle.poll() is None
        return pid_alive(job['pid']) and process_is_ours(job['pid'], self.root)

    def reap(self):
        for show, job in list(self.jobs.items()):
            if self._job_running(job):
                continue
            handle = job.get('handle')
            code = handle.returncode if handle is not None else None
            self.state['produced'][show] = job['slot']
            if code not in (0, None):
                self.state['produced'].pop(show, None)
                self.state['last_error'] = f'Produktionslauf {show} endete mit Code {code}'
            self.state['last_production'] = {'show': show, 'slot': job['slot'], 'finished_at': now_iso(), 'exit_code': code}
            del self.jobs[show]

    def adopt_previous_jobs(self):
        """Resume bookkeeping after a restart: live own jobs are kept, dead ones are marked interrupted."""
        for show, job in (self.state.get('jobs') or {}).items():
            if pid_alive(job.get('pid')) and process_is_ours(job['pid'], self.root):
                self.jobs[show] = {'pid': job['pid'], 'slot': job.get('slot'), 'handle': None}
            else:
                self.state.setdefault('interrupted', []).append({'show': show, 'slot': job.get('slot'), 'detected_at': now_iso()})
        self.state['jobs'] = {}

    # --- scheduler ----------------------------------------------------------
    def shows(self):
        try:
            from .shows import resolve_shows
        except ImportError:
            from shows import resolve_shows
        return [item['id'] for item in resolve_shows(json.loads(self.config.read_text(encoding='utf-8')))]

    def tick(self):
        self.reap()
        self.rotate_logs()
        errors = []
        try:
            ids = self.shows()
        except (OSError, ValueError) as exc:
            ids, errors = [], [f'Konfiguration: {describe_error(exc)}']
        for show in ids:
            if show in self.jobs or self.stop_event.is_set():
                continue
            try:
                result = self.due_fn(show)
            except (OSError, ValueError) as exc:
                errors.append(f'{show}: {describe_error(exc)}')
                continue
            slot = result.get('slot_utc')
            if not result.get('due') or self.state['produced'].get(show) == slot:
                continue
            handle = self.launch_fn(show)
            self.jobs[show] = {'pid': handle.pid, 'slot': slot, 'handle': handle}
            self.state['produced'].pop(show, None)
        self.ensure_http()
        self.ensure_admin()
        self.save(errors)

    # --- http -------------------------------------------------------------
    def tls(self):
        """TLS-Kontext aus Q16 (einmal aufgebaut); ``None`` samt Grund in ``self.tls_error``."""
        if self.tls_context is not None or self.tls_error:
            return self.tls_context
        try:
            self.tls_info = tls_certs.certificate_info(self.settings.tls)
            self.tls_context = tls_certs.server_context(self.settings.tls)
        except (tls_certs.TlsError, OSError) as error:
            self.tls_error = str(error) or type(error).__name__
        return self.tls_context

    def ensure_http(self):
        """Öffentliche Ausgabe über HTTPS; ohne TLS oder Erlaubnis bleibt der Port zu."""
        if self.server is not None:
            return
        if self.public_listener.public and not self.public_listener.allow_public_bind:
            self.http_error = f'Bindung an {self.bind} nur mit allow_public_bind'
            return
        if self.tls() is None:
            self.http_error = 'TLS: ' + self.tls_error
            return
        if self.public_listener.port == self.admin_listener.port:
            self.http_error = 'Port der öffentlichen Ausgabe ist der Port der Verwaltung'
            return
        try:
            self.server = local_runtime.public_server(self.layout, self.port, self.bind, self.tls_context)
        except (OSError, ValueError) as error:
            self.http_error = describe_error(error)
            return
        self.http_error = ''
        self.http_thread = threading.Thread(target=self.server.serve_forever, name='pnh-https', daemon=True)
        self.http_thread.start()

    def ensure_admin(self):
        """Verwaltung auf eigenem HTTPS-Listener; ohne Zugangsdaten oder bei Fehlern bleibt sie zu."""
        if self.admin_server is not None or self.admin_app is None:
            return
        if self.admin_listener.port == self.public_listener.port:
            self.admin_error = 'Port der Verwaltung ist der Auslieferungsport'
            return
        if self.admin_listener.public and not self.admin_listener.allow_public_bind:
            self.admin_error = f'Bindung an {self.admin_bind} nur mit allow_public_bind'
            return
        if self.tls() is None:
            self.admin_error = 'TLS: ' + self.tls_error
            return
        self.admin_app.allow_public_bind = self.admin_listener.allow_public_bind
        self.admin_app.secure_cookies = True
        try:
            self.admin_server = self.admin_app.build(self.admin_port, self.admin_bind,
                                                     tls_context=self.tls_context)
        except (OSError, ValueError) as error:
            self.admin_error = describe_error(error)
            return
        self.admin_error = ''
        self.admin_thread = threading.Thread(target=self.admin_server.serve_forever, name='pnh-admin', daemon=True)
        self.admin_thread.start()

    http_error = ''

    # --- state ------------------------------------------------------------
    def save(self, errors=(), status='running'):
        trim_state(self.state)
        self.state.update({
            'status': status, 'pid': os.getpid(), 'mode': self.managed, 'updated_at': now_iso(),
            'started_at': self.state.get('started_at') or now_iso(), 'tick_seconds': self.tick_seconds,
            'scheduler': 'ok' if not errors else 'error',
            'errors': [str(text)[:ERROR_TEXT_MAX] for text in list(errors)[:5]],
            'storage': storage_report(self.root, self.paths, self.log_max_bytes, self.log_keep, self.log_notes),
            'http': {'port': self.port, 'bind': self.bind, 'tls': self.tls_context is not None,
                     'status': 'ok' if self.server is not None and self.http_thread and self.http_thread.is_alive()
                     else ('unavailable: ' + self.http_error if self.http_error else 'stopped')},
            'admin': {'port': self.admin_port, 'bind': self.admin_bind, 'tls': self.tls_context is not None,
                      'status': self.admin_status()},
            'tls': self.tls_status(),
            'jobs': {show: {'pid': job['pid'], 'slot': job['slot']} for show, job in self.jobs.items()}})
        write_state(self.paths, self.state)

    def tls_status(self):
        """Zertifikat im Zustand: Pfad und öffentlicher Fingerabdruck, nie der Schlüssel."""
        report = {'certificate': str(self.settings.tls.cert_file), 'enabled': self.tls_context is not None,
                  'fingerprint': self.tls_info.fingerprint if self.tls_info else ''}
        if self.tls_info is not None:
            report['days_left'] = self.tls_info.days_left()
        if self.tls_error:
            report['error'] = self.tls_error
        return report

    def admin_status(self):
        if self.admin_app is None:
            return 'disabled'
        if self.admin_server is not None and self.admin_thread and self.admin_thread.is_alive():
            return 'ok'
        return 'unavailable: ' + self.admin_error if self.admin_error else 'stopped'

    # --- lifecycle ----------------------------------------------------------
    def run(self):
        self.state['started_at'] = now_iso()
        self.adopt_previous_jobs()
        for name in (signal.SIGTERM, signal.SIGINT):
            signal.signal(name, lambda *_: self.stop_event.set())
        self.save()
        while not self.stop_event.is_set():
            try:
                self.tick()
            except Exception as exc:  # the loop must survive a bad tick
                self.state['last_error'] = 'tick: ' + describe_error(exc)
            self.stop_event.wait(self.tick_seconds)
        self.shutdown()

    def shutdown(self, grace=STOP_GRACE):
        self.stop_event.set()
        if self.server is not None:
            self.server.shutdown()
            self.server.server_close()
            self.server = None
        if self.admin_server is not None:
            self.admin_server.shutdown()
            self.admin_server.server_close()
            self.admin_server = None
        deadline = time.monotonic() + grace
        while self.jobs and time.monotonic() < deadline:
            self.reap()
            time.sleep(0.5)
        for show, job in list(self.jobs.items()):
            self.terminate_job(job)
            self.state.setdefault('interrupted', []).append({'show': show, 'slot': job['slot'], 'detected_at': now_iso()})
        self.jobs.clear()
        self.save(status='stopped')

    def terminate_job(self, job):
        """Stop an own job: whole process group, SIGTERM first, SIGKILL after 10 s."""
        pid = job['pid']
        if not process_is_ours(pid, self.root) and job.get('handle') is None:
            return
        for sig, wait in ((signal.SIGTERM, 10), (signal.SIGKILL, 2)):
            try:
                os.killpg(pid, sig)
            except OSError:
                return
            end = time.monotonic() + wait
            while time.monotonic() < end:
                handle = job.get('handle')
                if (handle.poll() is not None) if handle is not None else not pid_alive(pid):
                    return
                time.sleep(0.2)


# --- commands --------------------------------------------------------------
def current(paths, root=ROOT):
    """(running, pid, state) of the service; running means the instance lock is held."""
    state = read_state(paths)
    running = lock_held(paths)
    pid = state.get('pid') if running else None
    if running and not (pid and process_is_ours(pid, root)):
        pid = None
    return running, pid, state


def admin_from_environment():
    """Verwaltung aus der Umgebung; ``None`` samt Grund, wenn sie nicht starten kann.

    Der Import passiert erst hier, damit ``status`` und ``stop`` auch mit einem
    Interpreter ohne Argon2 laufen (etwa der Vorgabe-``python3`` der Startskripte).
    """
    try:
        try:
            from . import admin_server
        except ImportError:
            import admin_server
    except ImportError as exc:
        return None, f'Modul fehlt ({exc})'
    try:
        return admin_server.app_from_environment(), ''
    except admin_server.AdminConfigError as exc:
        return None, str(exc)


def cmd_run(root, args):
    paths = service_paths(root)
    descriptor = acquire_lock(paths)
    if descriptor is None:
        print('Der Dienst läuft bereits (Sperre belegt); kein zweiter Start.', file=sys.stderr)
        return EXIT_RUNNING
    paths['pid'].write_text(f'{os.getpid()}\n', encoding='utf-8')
    try:
        try:
            settings = load_settings(root, args.config, overrides=_overrides(args))
        except (ValueError, tls_certs.TlsError) as error:
            print('Dienst nicht gestartet: ' + str(error), file=sys.stderr)
            return EXIT_FAILED
        try:
            info, created = tls_certs.ensure_certificate(settings.tls)
        except (tls_certs.TlsError, OSError) as error:
            # Kein HTTP-Rückfall: der Dienst bleibt erreichbar für status, liefert aber nichts aus.
            print('HTTPS nicht verfügbar: ' + str(error), file=sys.stderr)
        else:
            print('HTTPS: ' + str(info.cert_file) + (' (neu erzeugt)' if created else '')
                  + ' SHA256 ' + info.fingerprint, flush=True)
            warning = tls_certs.expiry_warning(info, settings.tls.warn_days)
            if warning:
                print('Hinweis: ' + warning, file=sys.stderr)
        admin = None
        if args.admin:
            admin, problem = admin_from_environment()
            if problem:
                print('Verwaltung nicht gestartet: ' + problem, file=sys.stderr)
        Service(root, args.config, settings=settings, tick=args.tick, managed=args.managed, admin=admin).run()
    finally:
        paths['pid'].unlink(missing_ok=True)
        os.close(descriptor)
    return 0


def _overrides(args):
    return {'public_port': args.port, 'public_bind': args.bind,
            'public_allow_public_bind': args.allow_public_bind, 'admin_port': args.admin_port,
            'admin_bind': args.admin_bind, 'admin_allow_public_bind': args.admin_allow_public_bind}


def cmd_start(root, args):
    paths = service_paths(root)
    running, pid, state = current(paths, root)
    if running:
        if state.get('mode') == 'systemd':
            print(f'Der Dienst läuft unter systemd (PID {pid}); bitte `systemctl --user start {UNIT_NAME}` verwenden.')
        else:
            print(f'Der Dienst läuft bereits (PID {pid}).')
        return EXIT_RUNNING
    try:
        settings = load_settings(root, args.config, overrides=_overrides(args))
    except (ValueError, tls_certs.TlsError) as error:
        print('Dienst nicht gestartet: ' + str(error), file=sys.stderr)
        return EXIT_FAILED
    paths['dir'].mkdir(parents=True, exist_ok=True)
    command = [sys.executable, str(Path(__file__).resolve()), 'run', '--tick', str(args.tick),
               '--port', str(settings.public.port), '--bind', settings.public.bind,
               '--admin-port', str(settings.admin.port), '--admin-bind', settings.admin.bind]
    if settings.public.allow_public_bind:
        command.append('--allow-public-bind')
    if settings.admin.allow_public_bind:
        command.append('--admin-allow-public-bind')
    if not args.admin:
        command.append('--no-admin')
    if args.config:
        command += ['--config', str(args.config)]
    with open(paths['log'], 'ab') as log:
        subprocess.Popen(command, cwd=root, stdin=subprocess.DEVNULL, stdout=log, stderr=log, start_new_session=True)
    for _ in range(100):
        time.sleep(0.1)
        running, pid, _ = current(paths, root)
        if running and pid:
            print(f'Dienst gestartet (PID {pid}).')
            return 0
    print(f'Dienst konnte nicht gestartet werden; siehe {paths["log"]}', file=sys.stderr)
    return EXIT_FAILED


def cmd_stop(root, args):
    paths = service_paths(root)
    running, pid, state = current(paths, root)
    if not running:
        print('Der Dienst läuft nicht.')
        return 0
    if state.get('mode') == 'systemd':
        print(f'Der Dienst läuft unter systemd; bitte `systemctl --user stop {UNIT_NAME}` verwenden.')
        return EXIT_FAILED
    if not pid:
        print('Die Sperre wird von einem fremden Prozess gehalten; nichts wird beendet.', file=sys.stderr)
        return EXIT_FAILED
    os.kill(pid, signal.SIGTERM)
    end = time.monotonic() + args.timeout
    while time.monotonic() < end:
        if not lock_held(paths):
            print('Dienst beendet.')
            return 0
        time.sleep(0.2)
    print(f'Der Dienst (PID {pid}) beendet laufende Aufträge noch; später erneut `status` prüfen.', file=sys.stderr)
    return EXIT_FAILED


def cmd_status(root, args):
    paths = service_paths(root)
    running, pid, state = current(paths, root)
    max_bytes, keep, notes = log_limits()
    storage = state.get('storage') or storage_report(root, paths, max_bytes, keep, notes)
    report = {'running': running, 'pid': pid, 'mode': state.get('mode') if running else None,
              'status': state.get('status') if running else state.get('status', 'never started'),
              'started_at': state.get('started_at'), 'updated_at': state.get('updated_at'),
              'scheduler': state.get('scheduler'), 'http': state.get('http'), 'admin': state.get('admin'),
              'tls': state.get('tls'), 'storage': storage, 'log_rotation': state.get('log_rotation'),
              'jobs': state.get('jobs', {}),
              'last_production': state.get('last_production'), 'interrupted': state.get('interrupted', []),
              'errors': state.get('errors', []), 'log': str(paths['log']),
              'log_tail': log_tail(paths['log'], args.log_lines)}
    print(json.dumps(report, ensure_ascii=False, indent=2))
    return EXIT_RUNNING if running else EXIT_STOPPED


def cmd_health(root, args):
    """Container-Healthcheck: gesund, wenn der Dienst seinen Zustand regelmäßig schreibt.

    Der Scheduler schreibt jeden Takt ``state.json``. Bleibt der Zeitstempel länger als
    ``max(HEALTH_MIN_AGE, 3 × Takt)`` stehen oder steht der Status nicht auf ``running``
    (Dienst beendet oder nie gestartet), ist der Dienst ausgefallen. Die Auslieferung
    selbst wird nicht geprüft: fehlt ``out/public`` vor der ersten Sendung, bleibt der
    Dienst gesund.
    """
    paths = service_paths(root)
    state = read_state(paths)
    try:
        updated = dt.datetime.fromisoformat(str(state.get('updated_at')))
    except ValueError:
        updated = None
    tick = state.get('tick_seconds') if isinstance(state.get('tick_seconds'), int) else DEFAULT_TICK
    limit = max(HEALTH_MIN_AGE, 3 * tick)
    age = (dt.datetime.now(dt.timezone.utc) - updated).total_seconds() if updated and updated.tzinfo else None
    healthy = state.get('status') == 'running' and age is not None and age <= limit
    print('healthy' if healthy else 'unhealthy')
    return 0 if healthy else EXIT_FAILED


def unit_text(root=ROOT, python=None):
    template = (Path(root) / 'deploy' / UNIT_NAME).read_text(encoding='utf-8')
    return template.replace('@ROOT@', str(Path(root).resolve())).replace('@PYTHON@', python or sys.executable)


def unit_target(home=None):
    return Path(home or Path.home()) / '.config' / 'systemd' / 'user' / UNIT_NAME


def cmd_install_systemd(root, args):
    text, target = unit_text(root, args.python), unit_target(args.home)
    if target.exists() and target.read_text(encoding='utf-8') != text and not args.force:
        print(f'{target} existiert mit anderem Inhalt; mit --force überschreiben.', file=sys.stderr)
        return EXIT_FAILED
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(text, encoding='utf-8')
    print(f'Unit geschrieben: {target}')
    print(f'Aktivieren: systemctl --user daemon-reload && systemctl --user enable --now {UNIT_NAME}')
    print('Start auch ohne Anmeldung nach einem Neustart: loginctl enable-linger "$USER" (einmalig, braucht Rechte)')
    return 0


def cmd_uninstall_systemd(root, args):
    target = unit_target(args.home)
    if target.exists():
        target.unlink()
        print(f'Unit entfernt: {target}. Danach: systemctl --user disable --now {UNIT_NAME}; systemctl --user daemon-reload')
    else:
        print('Keine Unit installiert.')
    return 0


def main(argv=None, root=ROOT):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('command', choices=['run', 'start', 'stop', 'status', 'health',
                                            'install-systemd', 'uninstall-systemd'])
    parser.add_argument('--config', type=Path)
    parser.add_argument('--port', type=int, help='Port der öffentlichen Ausgabe (Standard 443)')
    parser.add_argument('--bind', help='Bind-Adresse der öffentlichen Ausgabe (Standard 127.0.0.1)')
    parser.add_argument('--admin-port', type=int, help='Port der Verwaltung (Standard 8444)')
    parser.add_argument('--admin-bind', help='Bind-Adresse der Verwaltung (Standard 127.0.0.1)')
    parser.add_argument('--allow-public-bind', action='store_const', const=True, default=None,
                        help='öffentliche Bind-Adresse der Ausgabe erlauben')
    parser.add_argument('--admin-allow-public-bind', action='store_const', const=True, default=None,
                        help='öffentliche Bind-Adresse der Verwaltung erlauben')
    parser.add_argument('--no-admin', dest='admin', action='store_false', help='Verwaltung nicht starten')
    parser.add_argument('--tick', type=int, default=int(os.environ.get('PNH_TICK_SECONDS', DEFAULT_TICK)))
    parser.add_argument('--log-lines', type=int, default=LOG_TAIL_LINES,
                        help='Zeilen des Protokolls in `status` (0 = keine; Standard 10)')
    parser.add_argument('--managed', choices=['manual', 'systemd'], default='manual')
    parser.add_argument('--timeout', type=int, default=STOP_GRACE + 30)
    parser.add_argument('--python')
    parser.add_argument('--home')
    parser.add_argument('--force', action='store_true')
    args = parser.parse_args(argv)
    if not 5 <= args.tick <= 3600:
        parser.error('--tick muss zwischen 5 und 3600 Sekunden liegen')
    handler = {'run': cmd_run, 'start': cmd_start, 'stop': cmd_stop, 'status': cmd_status, 'health': cmd_health,
               'install-systemd': cmd_install_systemd, 'uninstall-systemd': cmd_uninstall_systemd}[args.command]
    return handler(Path(root).resolve(), args)


if __name__ == '__main__':
    raise SystemExit(main())
