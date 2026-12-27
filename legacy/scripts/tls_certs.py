#!/usr/bin/env python3
"""Selbstsigniertes TLS-Zertifikat für den Dienst (Issue #63, T191; Coding-Queue #70, Q16).

Teil A ist diese Bibliothek samt Kommandozeile. Die beiden HTTPS-Listener und die
Konfigurationsschlüssel folgen mit Q20; Parameter kommen deshalb nur aus der
Umgebung und aus Aufrufargumenten.

  PNH_TLS_CERT       Zertifikat (PEM). Standard: ``state/tls/server.crt``
  PNH_TLS_KEY        privater Schlüssel (PEM). Standard: ``state/tls/server.key``
  PNH_TLS_HOSTS      Subject Alternative Names, mit Komma getrennt.
                     Standard: ``localhost,127.0.0.1,::1``
  PNH_TLS_DAYS       Gültigkeit in Tagen bei der Erzeugung. Standard: 365
  PNH_TLS_WARN_DAYS  Ablaufhinweis ab so vielen restlichen Tagen. Standard: 30

Relative Pfade gelten ab dem Projektordner. Erzeugt wird nur, wenn beide Dateien
fehlen. Der private Schlüssel ist danach nur für den Dienst lesbar (0600, neu
angelegtes Verzeichnis 0700). Ein unlesbares, abgelaufenes oder nicht
zusammenpassendes Paar führt zu einem klaren Fehler; es gibt keinen
unverschlüsselten Ersatz und keinen Rückfall auf HTTP.

  python3 scripts/tls_certs.py pruefen
  python3 scripts/tls_certs.py sicherstellen [--host NAME]... [--tage N]
  python3 scripts/tls_certs.py erneuern [--host NAME]... [--tage N]

``erneuern`` legt das alte Paar als ``<Name>.vor-erneuerung-<UTC>`` beiseite und
stellt es zurück, wenn die Erzeugung scheitert. Erzeugt wird mit dem
Kommandozeilenwerkzeug ``openssl``; damit braucht der Dienst kein zusätzliches
Python-Paket.
"""
import argparse
from dataclasses import dataclass
from datetime import datetime, timezone
import ipaddress
import os
from pathlib import Path
import re
import shutil
import ssl
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
CERT_VARIABLE = 'PNH_TLS_CERT'
KEY_VARIABLE = 'PNH_TLS_KEY'
HOSTS_VARIABLE = 'PNH_TLS_HOSTS'
DAYS_VARIABLE = 'PNH_TLS_DAYS'
WARN_VARIABLE = 'PNH_TLS_WARN_DAYS'
DEFAULT_CERT = Path('state/tls/server.crt')
DEFAULT_KEY = Path('state/tls/server.key')
DEFAULT_HOSTS = ('localhost', '127.0.0.1', '::1')
DEFAULT_DAYS = 365
DEFAULT_WARN_DAYS = 30
MIN_DAYS, MAX_DAYS = 1, 3650
KEY_MODE, CERT_MODE, DIR_MODE = 0o600, 0o644, 0o700
OPENSSL_TIMEOUT = 60
_DNS_LABEL = re.compile(r'[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?')
_FINGERPRINT = re.compile(r'(?i)sha256 fingerprint=([0-9A-F:]+)')
_DATE = re.compile(r'([A-Z][a-z]{2})\s+(\d{1,2})\s+(\d{2}):(\d{2}):(\d{2})\s+(\d{4})\s+GMT')
_MONTHS = {name: number for number, name in enumerate(
    ('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'), 1)}


class TlsError(RuntimeError):
    """Zertifikat oder Schlüssel fehlt, ist unlesbar, ungültig oder passt nicht zusammen."""


@dataclass(frozen=True)
class TlsSettings:
    cert_file: Path
    key_file: Path
    hosts: tuple[str, ...]
    days: int
    warn_days: int


@dataclass(frozen=True)
class CertificateInfo:
    cert_file: Path
    key_file: Path
    subject: str
    fingerprint: str
    not_before: datetime
    not_after: datetime
    sans: tuple[str, ...]

    def days_left(self, now=None):
        """Volle Tage bis zum Ablauf; negativ, wenn das Zertifikat abgelaufen ist."""
        return int((self.not_after - _utcnow(now)).total_seconds() // 86400)

    def is_expired(self, now=None):
        return _utcnow(now) >= self.not_after

    def has_host(self, host):
        """True, wenn der Name als DNS-Eintrag oder IP-Adresse in den SANs steht."""
        try:
            name = _host(host)
        except TlsError:
            return False
        return _san(name) in self.sans


def _utcnow(value=None):
    moment = datetime.now(timezone.utc) if value is None else value
    if moment.tzinfo is None:
        moment = moment.replace(tzinfo=timezone.utc)
    return moment.astimezone(timezone.utc)


def is_ip(value):
    try:
        ipaddress.ip_address(str(value).strip())
    except ValueError:
        return False
    return True


def _host(value):
    host = str(value).strip()
    if not host:
        raise TlsError('Leerer Name in ' + HOSTS_VARIABLE)
    if is_ip(host):
        return str(ipaddress.ip_address(host))
    if len(host) > 253 or not all(_DNS_LABEL.fullmatch(label) for label in host.split('.')):
        raise TlsError(f'{host!r} ist kein gültiger DNS-Name und keine IP-Adresse')
    return host


def _san(host):
    return ('IP:' if is_ip(host) else 'DNS:') + host


def _project_path(value):
    path = Path(str(value)).expanduser()
    return (path if path.is_absolute() else ROOT / path).resolve()


def _path_setting(environ, name, default, override):
    if override is not None:
        raw = str(override).strip()
        if not raw:
            raise TlsError(name + ' ist angegeben, aber leer')
    elif name in environ:
        raw = environ[name].strip()
        if not raw:
            raise TlsError(name + ' ist gesetzt, aber leer')
    else:
        return (ROOT / default).resolve()
    return _project_path(raw)


def _number_setting(environ, name, default, override, low, high):
    if override is not None:
        raw = override
    elif name in environ:
        raw = environ[name]
        if not str(raw).strip():
            raise TlsError(name + ' ist gesetzt, aber leer')
    else:
        raw = default
    try:
        number = int(str(raw).strip())
    except (TypeError, ValueError):
        raise TlsError(name + ' ist keine ganze Zahl') from None
    if not low <= number <= high:
        raise TlsError(f'{name} muss zwischen {low} und {high} liegen')
    return number


def load_settings(environ=None, cert_file=None, key_file=None, hosts=None, days=None, warn_days=None):
    """Einstellungen aus Umgebung und Aufrufargumenten; Argumente haben Vorrang."""
    environ = os.environ if environ is None else environ
    cert = _path_setting(environ, CERT_VARIABLE, DEFAULT_CERT, cert_file)
    key = _path_setting(environ, KEY_VARIABLE, DEFAULT_KEY, key_file)
    if cert == key:
        raise TlsError('Zertifikat und Schlüssel müssen verschiedene Dateien sein')
    if hosts is not None:
        raw_hosts = [hosts] if isinstance(hosts, str) else list(hosts)
    elif HOSTS_VARIABLE in environ:
        raw_hosts = environ[HOSTS_VARIABLE].split(',')
    else:
        raw_hosts = list(DEFAULT_HOSTS)
    if not [host for host in raw_hosts if str(host).strip()]:
        raise TlsError(HOSTS_VARIABLE + ' enthält keinen Namen')
    names = tuple(dict.fromkeys(_host(host) for host in raw_hosts if str(host).strip()))
    validity = _number_setting(environ, DAYS_VARIABLE, DEFAULT_DAYS, days, MIN_DAYS, MAX_DAYS)
    warn = _number_setting(environ, WARN_VARIABLE, DEFAULT_WARN_DAYS, warn_days, 0, MAX_DAYS)
    return TlsSettings(cert, key, names, validity, warn)


def _run(arguments, check=True):
    binary = shutil.which('openssl')
    if not binary:
        raise TlsError('openssl fehlt; das Zertifikat kann nicht erzeugt oder gelesen werden')
    try:
        result = subprocess.run([binary, *arguments], capture_output=True, text=True,
                                timeout=OPENSSL_TIMEOUT)
    except OSError as error:
        raise TlsError('openssl nicht ausführbar: ' + error.strerror) from None
    except subprocess.TimeoutExpired:
        raise TlsError('openssl hat nicht innerhalb von '
                       + str(OPENSSL_TIMEOUT) + ' Sekunden geantwortet') from None
    if check and result.returncode != 0:
        detail = (result.stderr or result.stdout).strip().splitlines()
        raise TlsError('openssl ' + arguments[0] + ' fehlgeschlagen: '
                       + (detail[-1] if detail else 'ohne Meldung'))
    return result


def _parse_date(value):
    match = _DATE.fullmatch(value.strip())
    if not match or match.group(1) not in _MONTHS:
        raise TlsError('Unbekanntes Datumsformat im Zertifikat: ' + value.strip())
    month, day, hour, minute, second, year = match.groups()
    return datetime(int(year), _MONTHS[month], int(day), int(hour), int(minute), int(second),
                    tzinfo=timezone.utc)


def _verify_pair(cert_file, key_file):
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    try:
        context.load_cert_chain(str(cert_file), str(key_file))
    except (ssl.SSLError, OSError, ValueError) as error:
        raise TlsError('Zertifikat und privater Schlüssel sind nicht verwendbar: '
                       + str(error)) from None


def _subject_alt_names(cert_file):
    result = _run(['x509', '-in', str(cert_file), '-noout', '-ext', 'subjectAltName'], check=False)
    if result.returncode != 0:
        if 'no extensions' in result.stderr.lower():
            return ()
        detail = result.stderr.strip().splitlines()
        raise TlsError('openssl x509 konnte die SANs nicht lesen: '
                       + (detail[-1] if detail else 'ohne Meldung'))
    lines = result.stdout.splitlines()
    text = ' '.join(line.strip() for line in lines[1:]) if len(lines) > 1 else ''
    names = []
    for entry in text.split(','):
        entry = entry.strip()
        if entry.startswith('IP Address:'):
            names.append('IP:' + str(ipaddress.ip_address(entry[len('IP Address:'):].strip())))
        elif entry.startswith('IP:'):
            names.append('IP:' + str(ipaddress.ip_address(entry[len('IP:'):].strip())))
        elif entry.startswith('DNS:'):
            names.append('DNS:' + entry[len('DNS:'):].strip())
    return tuple(names)


def certificate_info(settings):
    """Prüft das vorhandene Paar und liest Subject, SANs, Fingerabdruck und Laufzeit."""
    for path, label in ((settings.cert_file, 'Zertifikat'), (settings.key_file, 'privater Schlüssel')):
        if not path.is_file():
            raise TlsError(f'{label} fehlt: {path}')
    _verify_pair(settings.cert_file, settings.key_file)
    _enforce_permissions(settings)
    result = _run(['x509', '-in', str(settings.cert_file), '-noout',
                   '-subject', '-nameopt', 'RFC2253', '-fingerprint', '-sha256',
                   '-startdate', '-enddate'])
    lines = [line.strip() for line in result.stdout.splitlines() if line.strip()]
    subject = next((line.split('=', 1)[1] for line in lines if line.startswith('subject=')), '')
    fingerprint = next((_FINGERPRINT.search(line).group(1).replace(':', '').lower()
                        for line in lines if _FINGERPRINT.search(line)), '')
    dates = {}
    for line in lines:
        name, _, value = line.partition('=')
        if name in ('notBefore', 'notAfter'):
            dates[name] = _parse_date(value)
    if not subject or not fingerprint or len(dates) != 2:
        raise TlsError('Zertifikat hat kein lesbares Subject oder keine Laufzeit: ' + str(settings.cert_file))
    not_before, not_after = dates['notBefore'], dates['notAfter']
    if not_after <= not_before:
        raise TlsError('Zertifikat hat eine ungültige Laufzeit: ' + str(settings.cert_file))
    return CertificateInfo(settings.cert_file, settings.key_file, subject, fingerprint,
                           not_before, not_after, _subject_alt_names(settings.cert_file))


def _enforce_permissions(settings):
    try:
        os.chmod(settings.key_file, KEY_MODE)
    except OSError as error:
        raise TlsError('Dateirechte des privaten Schlüssels lassen sich nicht auf 0600 setzen: '
                       + str(error.strerror)) from None
    try:
        os.chmod(settings.cert_file, CERT_MODE)
    except OSError:
        pass  # Das Zertifikat ist öffentlich; nur der Schlüssel braucht enge Rechte.


def expiry_warning(info, warn_days=DEFAULT_WARN_DAYS, now=None):
    """Deutscher Hinweis vor oder nach dem Ablauf; None, solange das Zertifikat lange gilt."""
    if info.is_expired(now):
        return ('Zertifikat ist am ' + info.not_after.isoformat() + ' abgelaufen; '
                'erneuern mit "python3 scripts/tls_certs.py erneuern". '
                'Ohne gültiges Zertifikat gibt es keinen unverschlüsselten Ersatz.')
    remaining = info.days_left(now)
    if remaining <= warn_days:
        return ('Zertifikat läuft am ' + info.not_after.isoformat() + f' ab (noch {remaining} Tage); '
                'erneuern mit "python3 scripts/tls_certs.py erneuern".')
    return None


def _openssl_request(settings, cert_file, key_file):
    _run(['req', '-x509', '-newkey', 'rsa:3072', '-sha256', '-nodes',
          '-days', str(settings.days), '-keyout', str(key_file), '-out', str(cert_file),
          '-subj', '/CN=' + settings.hosts[0],
          '-addext', 'subjectAltName=' + ','.join(_san(host) for host in settings.hosts),
          '-addext', 'basicConstraints=critical,CA:FALSE',
          '-addext', 'keyUsage=critical,digitalSignature,keyEncipherment',
          '-addext', 'extendedKeyUsage=serverAuth'])


def generate_certificate(settings):
    """Erzeugt ein neues Paar und legt es an die vorgesehenen Plätze; ohne Rückfall auf HTTP."""
    for directory in {settings.cert_file.parent, settings.key_file.parent}:
        if not directory.exists():
            directory.mkdir(parents=True, exist_ok=True)
            os.chmod(directory, DIR_MODE)
    with tempfile.TemporaryDirectory(dir=settings.key_file.parent) as temporary:
        cert, key = Path(temporary) / 'server.crt', Path(temporary) / 'server.key'
        _openssl_request(settings, cert, key)
        os.chmod(key, KEY_MODE)
        os.chmod(cert, CERT_MODE)
        _verify_pair(cert, key)
        os.replace(key, settings.key_file)
        os.replace(cert, settings.cert_file)
    return certificate_info(settings)


def renew_certificate(settings):
    """Ersetzt das Paar und legt das alte als ``.vor-erneuerung-<UTC>`` beiseite."""
    stamp = _utcnow().strftime('%Y%m%dT%H%M%SZ')
    moved = []
    try:
        for path in (settings.key_file, settings.cert_file):
            if path.exists():
                target = path.with_name(path.name + '.vor-erneuerung-' + stamp)
                os.replace(path, target)
                moved.append((target, path))
        return generate_certificate(settings), tuple(target for target, _ in moved)
    except Exception:
        for target, path in moved:
            os.replace(target, path)
        raise


def ensure_certificate(settings, renew=False):
    """Liefert ``(CertificateInfo, erzeugt)``; erzeugt nur bei fehlendem Paar oder ``renew``."""
    if renew:
        info, _backups = renew_certificate(settings)
        return info, True
    present = (settings.cert_file.exists(), settings.key_file.exists())
    if all(present):
        return certificate_info(settings), False
    if any(present):
        missing = settings.key_file if present[0] else settings.cert_file
        raise TlsError(f'Unvollständiges Zertifikatspaar, {missing} fehlt; '
                       'mit "python3 scripts/tls_certs.py erneuern" neu erzeugen')
    return generate_certificate(settings), True


def server_context(settings):
    """TLS-Kontext ab TLS 1.2 für beide Listener; ohne gültiges Paar kein Kontext."""
    certificate_info(settings)
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    try:
        context.load_cert_chain(str(settings.cert_file), str(settings.key_file))
    except (ssl.SSLError, OSError, ValueError) as error:
        raise TlsError('TLS-Kontext nicht möglich: ' + str(error)) from None
    return context


def _report(info, warn_days=DEFAULT_WARN_DAYS):
    print('Zertifikat: ' + str(info.cert_file))
    print('Schlüssel:  ' + str(info.key_file))
    print('Subject:    ' + info.subject)
    print('SHA256:     ' + info.fingerprint)
    print('Gültig:     ' + info.not_before.isoformat() + ' bis ' + info.not_after.isoformat()
          + f' ({info.days_left()} Tage)')
    print('Namen:      ' + (', '.join(name.replace(':', ' ', 1) for name in info.sans) or 'keine'))
    warning = expiry_warning(info, warn_days)
    if warning:
        print('Hinweis:    ' + warning)


def main(argv=None):
    parser = argparse.ArgumentParser(
        description='Selbstsigniertes TLS-Zertifikat des Dienstes prüfen, erzeugen oder erneuern.')
    parser.add_argument('befehl', choices=('pruefen', 'sicherstellen', 'erneuern'))
    parser.add_argument('--host', action='append', dest='hosts', metavar='NAME',
                        help='Subject Alternative Name; mehrfach möglich')
    parser.add_argument('--tage', type=int, help='Gültigkeit in Tagen bei der Erzeugung')
    parser.add_argument('--warn-tage', type=int, help='Ablaufhinweis ab so vielen restlichen Tagen')
    args = parser.parse_args(argv)
    try:
        settings = load_settings(hosts=args.hosts, days=args.tage, warn_days=args.warn_tage)
        if args.befehl == 'pruefen':
            info = certificate_info(settings)
            _report(info, settings.warn_days)
            return 1 if info.is_expired() else 0
        if args.befehl == 'erneuern':
            info, backups = renew_certificate(settings)
            print('Erneuert; altes Paar: '
                  + (', '.join(str(path) for path in backups) if backups else 'war nicht vorhanden'))
        else:
            info, created = ensure_certificate(settings)
            print('Erzeugt.' if created else 'Vorhandenes Paar wird weiterverwendet.')
        _report(info, settings.warn_days)
        return 0
    except (TlsError, OSError) as error:
        print('Fehler: ' + str(error), file=sys.stderr)
        return 1


if __name__ == '__main__':
    raise SystemExit(main())
