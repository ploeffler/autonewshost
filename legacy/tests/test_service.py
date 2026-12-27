"""Dienstbetrieb: start, status, stop, Sperre, Scheduler und die zwei HTTPS-Listener (T182, #63)."""
import http.client
import io
import json
import os
import shutil
import signal
import socket
import ssl
import subprocess
import sys
import tempfile
import time
import unittest
from contextlib import redirect_stdout
from datetime import datetime, timedelta, timezone
from pathlib import Path

from scripts import service
from scripts import admin_server
from scripts import tls_certs
from scripts.admin_auth import HASH_VARIABLE, load_admin_credentials, make_password_hash

REPO = Path(__file__).resolve().parents[1]
OWN_SECRET = 'eigenes-geheimnis'
OWN_CREDENTIALS = {HASH_VARIABLE: make_password_hash(OWN_SECRET)}


def make_root(tmp):
    root = Path(tmp)
    shutil.copytree(REPO / 'scripts', root / 'scripts', ignore=shutil.ignore_patterns('__pycache__'))
    shutil.copytree(REPO / 'deploy', root / 'deploy')
    for name in ('config.example.json', 'config.schema.json', 'start.sh', 'stop.sh', 'status.sh'):
        shutil.copy2(REPO / name, root / name)
    shutil.copy2(REPO / 'config.example.json', root / 'config.json')
    (root / 'out' / 'public').mkdir(parents=True)
    (root / 'out' / 'public' / 'index.html').write_text('hallo', encoding='utf-8')
    return root


def free_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def ensure_certificate(root):
    """Selbstsigniertes Paar im Testbaum über ``openssl`` (Q16); liefert die Zertifikatsangaben."""
    settings = tls_certs.load_settings({}, cert_file=str(Path(root) / 'state/tls/server.crt'),
                                       key_file=str(Path(root) / 'state/tls/server.key'))
    info, _created = tls_certs.ensure_certificate(settings)
    return info


def client_context():
    context = ssl.create_default_context()
    context.check_hostname = False
    context.verify_mode = ssl.CERT_NONE
    return context


def https_request(port, method='GET', path='/', headers=None, body=None):
    connection = http.client.HTTPSConnection('127.0.0.1', port, context=client_context(), timeout=15)
    try:
        connection.request(method, path, body=json.dumps(body).encode('utf-8') if body is not None else None,
                           headers=dict(headers or {}))
        response = connection.getresponse()
        return response.status, response.read(), response.headers
    finally:
        connection.close()


class FakeHandle:
    def __init__(self, pid=999_999, code=None):
        self.pid, self.returncode, self._code = pid, code, code

    def poll(self):
        return self._code


class SchedulerTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = make_root(tmp.name)
        ensure_certificate(self.root)
        self.launched = []
        self.due = {'due': True, 'slot_utc': '2027-01-01T06:05:00+00:00'}

    def svc(self):
        def launch(show):
            self.launched.append(show)
            self.handle = FakeHandle()
            return self.handle
        instance = service.Service(self.root, port=free_port(), tick=5, due_fn=lambda show: self.due,
                                   launch_fn=launch)
        self.addCleanup(lambda: instance.server and (instance.server.shutdown(), instance.server.server_close()))
        return instance

    def test_due_show_starts_one_job_and_not_twice(self):
        instance = self.svc()
        instance.tick()
        instance.tick()
        self.assertEqual(self.launched, ['main'])
        self.assertEqual(json.loads(service.service_paths(self.root)['state'].read_text())['jobs']['main']['slot'], self.due['slot_utc'])

    def test_finished_slot_is_not_produced_again_after_restart(self):
        first = self.svc()
        first.tick()
        self.handle._code, self.handle.returncode = 0, 0
        first.tick()
        self.assertEqual(self.launched, ['main'])
        second = self.svc()  # new process, state read from disk
        second.tick()
        self.assertEqual(self.launched, ['main'])
        self.due = {'due': True, 'slot_utc': '2027-01-01T12:05:00+00:00'}
        second.tick()
        self.assertEqual(self.launched, ['main', 'main'])

    def test_failed_job_is_retried_on_next_tick(self):
        instance = self.svc()
        instance.tick()
        self.handle._code, self.handle.returncode = 1, 1
        instance.tick()
        self.assertEqual(self.launched, ['main', 'main'])
        self.assertIn('Code 1', instance.state['last_error'])

    def test_not_due_and_config_errors_are_reported(self):
        self.due = {'due': False, 'slot_utc': None}
        instance = self.svc()
        instance.tick()
        self.assertEqual(self.launched, [])
        self.assertEqual(instance.state['scheduler'], 'ok')
        (self.root / 'config.json').write_text('{kaputt', encoding='utf-8')
        instance.tick()
        self.assertEqual(instance.state['scheduler'], 'error')

    def test_public_listener_serves_over_https_and_recovers(self):
        shutil.rmtree(self.root / 'out' / 'public')
        instance = self.svc()
        instance.tick()
        self.assertTrue(instance.state['http']['status'].startswith('unavailable'))
        (self.root / 'out' / 'public').mkdir()
        (self.root / 'out' / 'public' / 'index.html').write_text('da', encoding='utf-8')
        instance.tick()
        self.assertEqual(instance.state['http']['status'], 'ok')
        status, body, _headers = https_request(instance.port)
        self.assertEqual((status, body), (200, b'da'))
        self.assertEqual(instance.state['http']['bind'], '127.0.0.1')
        self.assertTrue(instance.state['http']['tls'])

    def test_public_listener_answers_no_plain_http(self):
        instance = self.svc()
        instance.tick()
        with socket.create_connection(('127.0.0.1', instance.port), timeout=3) as conn:
            conn.sendall(b'GET / HTTP/1.0\r\n\r\n')
            try:
                received = conn.recv(4096)
            except OSError:
                received = b''
        self.assertFalse(received.startswith(b'HTTP/'))
        self.assertEqual(instance.state['http']['status'], 'ok')

    def test_shutdown_marks_running_jobs_interrupted(self):
        instance = self.svc()
        instance.tick()
        instance.jobs['main']['handle'] = FakeHandle()
        instance.terminate_job = lambda job: None
        instance.shutdown(grace=0)
        state = json.loads(service.service_paths(self.root)['state'].read_text())
        self.assertEqual(state['status'], 'stopped')
        self.assertEqual(state['interrupted'][0]['show'], 'main')
        self.assertEqual(state['jobs'], {})

    def test_dead_job_from_previous_run_is_detected_on_adoption(self):
        paths = service.service_paths(self.root)
        service.write_state(paths, {'jobs': {'main': {'pid': 999_998, 'slot': 'x'}}})
        instance = self.svc()
        instance.adopt_previous_jobs()
        self.assertEqual(instance.jobs, {})
        self.assertEqual(instance.state['interrupted'][0]['slot'], 'x')


class LifecycleTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = make_root(tmp.name)
        self.env = {**os.environ, 'PNH_PORT': str(free_port()), 'PNH_TICK_SECONDS': '5'}
        self.addCleanup(lambda: self.sh('stop.sh'))

    def sh(self, script, *args):
        return subprocess.run(['bash', str(self.root / script), *args], cwd=self.root, env=self.env,
                              capture_output=True, text=True, timeout=120)

    def test_start_status_stop_restart_are_idempotent(self):
        stopped = self.sh('status.sh')
        self.assertEqual(stopped.returncode, service.EXIT_STOPPED, stopped.stderr)
        stop = self.sh('stop.sh')
        self.assertEqual(stop.returncode, 0, stop.stderr)  # stopping a stopped service is safe
        first = self.sh('start.sh')
        self.assertEqual(first.returncode, 0, first.stderr)
        second = self.sh('start.sh')
        self.assertIn('läuft bereits', second.stdout)
        status = self.sh('status.sh')
        report = json.loads(status.stdout)
        self.assertEqual((status.returncode, report['running'], report['mode']), (0, True, 'manual'))
        pid = report['pid']
        self.assertTrue(service.process_is_ours(pid, self.root))
        # Der Listener öffnet erst nach dem Start (Zertifikat, zweiter Listener): bis zu 15 s warten.
        deadline = time.monotonic() + 15
        while True:
            try:
                with socket.create_connection(('127.0.0.1', int(self.env['PNH_PORT'])), timeout=3):
                    break
            except OSError:
                if time.monotonic() > deadline:
                    raise
                time.sleep(0.2)
        stop = self.sh('stop.sh')
        self.assertEqual(stop.returncode, 0, stop.stderr)
        # Der Prozess kann nach dem Stopp noch kurz beenden (CI-Läufer sind langsam): bis zu 10 s warten.
        deadline = time.monotonic() + 10
        while time.monotonic() < deadline and service.pid_alive(pid) and service.process_is_ours(pid, self.root):
            time.sleep(0.1)
        self.assertFalse(service.pid_alive(pid) and service.process_is_ours(pid, self.root))
        stopped = self.sh('status.sh')
        self.assertEqual(stopped.returncode, service.EXIT_STOPPED, stopped.stderr)
        restart = self.sh('start.sh')
        self.assertEqual(restart.returncode, 0, restart.stderr)  # restart works
        self.assertTrue(json.loads(self.sh('status.sh').stdout)['running'])

    def test_second_run_in_foreground_is_refused_by_the_lock(self):
        started = self.sh('start.sh')
        self.assertEqual(started.returncode, 0, started.stderr)
        other = subprocess.run([sys.executable, str(self.root / 'scripts' / 'service.py'), 'run'], cwd=self.root,
                               env=self.env, capture_output=True, text=True, timeout=30)
        self.assertEqual(other.returncode, service.EXIT_RUNNING)
        self.assertIn('läuft bereits', other.stderr)

    def test_stop_ignores_foreign_lock_holder(self):
        paths = service.service_paths(self.root)
        paths['dir'].mkdir(parents=True)
        holder = subprocess.Popen([sys.executable, '-c', 'import fcntl,os,sys,time;f=os.open(sys.argv[1],os.O_RDWR|os.O_CREAT);'
                                   'fcntl.flock(f,fcntl.LOCK_EX);print("ok",flush=True);time.sleep(30)', str(paths['lock'])],
                                  stdout=subprocess.PIPE, text=True)
        self.addCleanup(holder.kill)
        holder.stdout.readline()
        self.addCleanup(holder.stdout.close)
        service.write_state(paths, {'pid': holder.pid, 'mode': 'manual'})
        result = self.sh('stop.sh')
        self.assertEqual(result.returncode, service.EXIT_FAILED)
        self.assertIsNone(holder.poll())  # foreign process untouched

    def test_systemd_mode_is_not_controlled_by_scripts(self):
        proc = subprocess.Popen([sys.executable, str(self.root / 'scripts' / 'service.py'), 'run', '--managed', 'systemd'],
                                cwd=self.root, env=self.env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (proc.send_signal(signal.SIGTERM), proc.wait(timeout=30)))
        paths = service.service_paths(self.root)
        for _ in range(50):
            if service.read_state(paths).get('mode') == 'systemd':
                break
            time.sleep(0.1)
        stop = self.sh('stop.sh')
        self.assertEqual(stop.returncode, service.EXIT_FAILED, stop.stderr)
        self.assertIn('systemctl --user stop', stop.stdout + stop.stderr)
        self.assertIn('systemctl --user start', self.sh('start.sh').stdout)
        self.assertIsNone(proc.poll())

    def test_job_children_are_stopped_with_the_service(self):
        instance = service.Service(self.root, port=free_port(), tick=5, due_fn=lambda s: {'due': False})
        child = subprocess.Popen([sys.executable, '-c', 'import time;time.sleep(60)  # local_runtime.py ' + str(self.root)],
                                 start_new_session=True)
        self.addCleanup(child.kill)
        instance.jobs['main'] = {'pid': child.pid, 'slot': 's', 'handle': child}
        instance.terminate_job(instance.jobs['main'])
        self.assertIsNotNone(child.poll())


class ContainerTests(unittest.TestCase):
    """Container-Betrieb: Bind-Adresse per PNH_BIND, öffentliche Bindung nur mit Erlaubnis, Healthcheck (#50)."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.root = make_root(self._tmp.name)
        ensure_certificate(self.root)

    def tearDown(self):
        self._tmp.cleanup()

    def write_state(self, **fields):
        paths = service.service_paths(self.root)
        paths['dir'].mkdir(parents=True, exist_ok=True)
        base = {'status': 'running', 'tick_seconds': 60,
                'updated_at': service.now_iso()}
        base.update(fields)
        paths['state'].write_text(json.dumps(base), encoding='utf-8')

    def health(self):
        return service.cmd_health(self.root, None)

    def test_health_is_green_for_fresh_running_state(self):
        self.write_state()
        self.assertEqual(self.health(), 0)

    def test_health_is_red_without_state_or_after_stop(self):
        self.assertEqual(self.health(), service.EXIT_FAILED)
        self.write_state(status='stopped')
        self.assertEqual(self.health(), service.EXIT_FAILED)

    def test_health_is_red_when_state_stops_being_written(self):
        stale = (datetime.now(timezone.utc) - timedelta(hours=1)).isoformat(timespec='seconds')
        self.write_state(updated_at=stale)
        self.assertEqual(self.health(), service.EXIT_FAILED)

    def test_health_tolerates_a_long_tick_interval(self):
        # 3 x Takt (600 s) ist größer als die Mindestfrist; 300 s alt bleibt gesund.
        recent = (datetime.now(timezone.utc) - timedelta(seconds=300)).isoformat(timespec='seconds')
        self.write_state(tick_seconds=200, updated_at=recent)
        self.assertEqual(self.health(), 0)

    def test_container_bind_is_reported_and_reachable_from_loopback(self):
        instance = service.Service(self.root, port=free_port(), tick=60, bind='0.0.0.0', allow_public_bind=True,
                                   due_fn=lambda show: {'due': False})
        try:
            instance.tick()
            self.assertEqual(instance.state['http']['bind'], '0.0.0.0')
            self.assertEqual(instance.state['http']['status'], 'ok')
            status, body, _headers = https_request(instance.port)
            self.assertEqual((status, body), (200, b'hallo'))
        finally:
            instance.shutdown()

    def test_public_bind_without_permission_stays_closed(self):
        port = free_port()
        instance = service.Service(self.root, port=port, tick=60, bind='0.0.0.0',
                                   due_fn=lambda show: {'due': False})
        try:
            instance.tick()
            self.assertTrue(instance.state['http']['status'].startswith('unavailable'))
            self.assertIn('allow_public_bind', instance.http_error)
            with self.assertRaises(OSError):
                socket.create_connection(('127.0.0.1', port), timeout=1).close()
        finally:
            instance.shutdown()

    def test_default_bind_stays_on_loopback(self):
        instance = service.Service(self.root, port=free_port(), tick=60, due_fn=lambda show: {'due': False})
        try:
            instance.tick()
            self.assertEqual(instance.state['http']['bind'], '127.0.0.1')
        finally:
            instance.shutdown()


class StorageTests(unittest.TestCase):
    """Logrotation, Speichergrenzen und Fehlerdiagnose im Dienst (Q22, #58)."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self._tmp.cleanup)
        self.root = make_root(self._tmp.name)
        ensure_certificate(self.root)
        self.paths = service.service_paths(self.root)

    def svc(self, **kwargs):
        kwargs.setdefault('port', free_port())
        kwargs.setdefault('due_fn', lambda show: {'due': False})
        instance = service.Service(self.root, **kwargs)
        self.addCleanup(lambda: instance.shutdown(grace=0))
        return instance

    def write_log(self, text):
        self.paths['dir'].mkdir(parents=True, exist_ok=True)
        with open(self.paths['log'], 'a', encoding='utf-8') as handle:
            handle.write(text)

    def copy(self, number=1):
        return self.paths['log'].with_name(f'service.log.{number}').read_text(encoding='utf-8')

    def test_log_is_rotated_at_the_limit_and_copies_are_kept(self):
        self.write_log('erste Zeile\n')
        instance = self.svc(log_max_bytes=5, log_keep=2)
        instance.tick()  # der Takt kürzt das Protokoll
        self.assertEqual(self.paths['log'].read_text(encoding='utf-8'), '')
        self.assertIn('erste Zeile', self.copy(1))
        self.assertEqual(instance.state['log_rotation']['kept'], 2)
        self.write_log('zweite Zeile\n')
        instance.rotate_logs()
        self.assertIn('zweite Zeile', self.copy(1))
        self.assertIn('erste Zeile', self.copy(2))

    def test_running_production_keeps_writing_into_the_same_log(self):
        # Copy-Truncate: ein laufender Produktionslauf hält das Dateiende und schreibt weiter.
        self.write_log('alt\n')
        instance = self.svc(log_max_bytes=2, log_keep=1)
        with open(self.paths['log'], 'ab') as writer:
            instance.rotate_logs()
            writer.write(b'nach der Rotation\n')
            writer.flush()
        self.assertEqual(self.paths['log'].read_text(encoding='utf-8'), 'nach der Rotation\n')
        self.assertIn('alt', self.copy(1))

    def test_rotation_can_be_switched_off(self):
        self.write_log('viel Text\n')
        instance = self.svc(log_max_bytes=0)
        instance.rotate_logs()
        self.assertIn('viel Text', self.paths['log'].read_text(encoding='utf-8'))
        self.assertNotIn('log_rotation', instance.state)

    def test_keep_zero_drops_the_old_log(self):
        self.write_log('viel Text\n')
        instance = self.svc(log_max_bytes=4, log_keep=0)
        instance.rotate_logs()
        self.assertEqual(self.paths['log'].read_text(encoding='utf-8'), '')
        self.assertFalse(self.paths['log'].with_name('service.log.1').exists())

    def test_limits_come_from_the_environment_and_fall_back_cleanly(self):
        self.assertEqual(service.log_limits({'PNH_LOG_MAX_BYTES': '1024', 'PNH_LOG_KEEP': '7'}),
                         (1024, 7, []))
        max_bytes, keep, notes = service.log_limits({'PNH_LOG_MAX_BYTES': 'viel', 'PNH_LOG_KEEP': '99'})
        self.assertEqual((max_bytes, keep), (service.LOG_MAX_BYTES, service.LOG_KEEP))
        self.assertEqual(len(notes), 2)
        self.assertIn('PNH_LOG_MAX_BYTES', notes[0])
        self.assertIn('PNH_LOG_KEEP', notes[1])

    def test_storage_report_names_sizes_limits_and_warnings(self):
        self.write_log('x' * 100)
        report = service.storage_report(self.root, self.paths, 10, 2)
        self.assertEqual(report['log_bytes'], 100)
        self.assertEqual(report['log_max_bytes'], 10)
        self.assertIn('disk_free_bytes', report)
        self.assertTrue(any('Protokoll über der Grenze' in text for text in report['warnings']))

    def test_interrupted_list_stays_bounded(self):
        entries = [{'show': 'main', 'slot': str(index), 'detected_at': service.now_iso()} for index in range(200)]
        service.write_state(self.paths, {'interrupted': entries})
        instance = self.svc()
        instance.save()
        state = json.loads(self.paths['state'].read_text(encoding='utf-8'))
        self.assertEqual(len(state['interrupted']), service.INTERRUPTED_KEEP)
        self.assertEqual(state['interrupted'][-1]['slot'], '199')

    def test_configuration_errors_keep_the_cause_but_not_the_content(self):
        (self.root / 'config.json').write_text('{kaputt', encoding='utf-8')
        instance = self.svc()
        instance.tick()
        text = instance.state['errors'][0]
        self.assertTrue(text.startswith('Konfiguration: JSONDecodeError'), text)
        self.assertNotIn('kaputt', text)
        self.assertEqual(instance.state['scheduler'], 'error')

    def test_long_error_text_is_capped(self):
        def explode(show):
            raise ValueError('x' * 1000)
        instance = self.svc(due_fn=explode)
        instance.tick()
        self.assertLessEqual(len(instance.state['errors'][0]), service.ERROR_TEXT_MAX)

    def test_status_shows_storage_rotation_and_log_tail(self):
        self.write_log('alt\n')
        instance = self.svc(log_max_bytes=2, log_keep=1)
        instance.rotate_logs()
        instance.save()
        self.write_log('neu 1\nneu 2\n')
        with redirect_stdout(io.StringIO()) as out:
            code = service.main(['status', '--log-lines', '2'], root=self.root)
        self.assertEqual(code, service.EXIT_STOPPED)
        report = json.loads(out.getvalue())
        self.assertEqual(report['log_tail'], ['neu 1', 'neu 2'])
        self.assertEqual(report['log_rotation']['max_bytes'], 2)
        self.assertEqual(report['storage']['log_keep'], 1)
        self.assertIn('disk_free_bytes', report['storage'])


class AdminListenerTests(unittest.TestCase):
    """Verwaltung als eigener HTTPS-Listener im Dienst (Issue #61 Teil A, Q14; TLS aus Q20)."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.root = make_root(self._tmp.name)
        ensure_certificate(self.root)

    def tearDown(self):
        self._tmp.cleanup()

    def app(self):
        return admin_server.AdminApp(load_admin_credentials(OWN_CREDENTIALS))

    def instance(self, admin, port=None, admin_port=None):
        return service.Service(self.root, port=port or free_port(), admin_port=admin_port or free_port(), tick=60,
                               due_fn=lambda show: {'due': False}, admin=admin)

    def test_admin_listener_starts_on_its_own_port_and_is_reported(self):
        instance = self.instance(self.app())
        try:
            instance.tick()
            self.assertEqual(instance.state['admin'],
                             {'port': instance.admin_port, 'bind': '127.0.0.1', 'tls': True, 'status': 'ok'})
            status, _body, _headers = https_request(instance.admin_port, path='/admin/api/session')
            self.assertEqual(status, 401)
        finally:
            instance.shutdown()

    def test_default_credentials_do_not_start_a_tls_listener(self):
        instance = self.instance(admin_server.app_from_environment({}))
        try:
            instance.tick()
            self.assertTrue(instance.state['admin']['status'].startswith('unavailable'))
            self.assertIn('ADMIN_PASSWORD_HASH', instance.admin_error)
        finally:
            instance.shutdown()

    def test_admin_stays_closed_without_access(self):
        instance = self.instance(None)
        try:
            instance.tick()
            self.assertEqual(instance.state['admin']['status'], 'disabled')
        finally:
            instance.shutdown()

    def test_status_runs_without_argon2(self):
        blocker = Path(self._tmp.name) / 'ohne-argon2'
        blocker.mkdir()
        (blocker / 'argon2.py').write_text('raise ImportError("argon2 fehlt im Test")\n', encoding='utf-8')
        result = subprocess.run([sys.executable, str(self.root / 'scripts' / 'service.py'), 'status'], cwd=self.root,
                                env={**os.environ, 'PYTHONPATH': str(blocker)}, capture_output=True, text=True, timeout=60)
        self.assertEqual(result.returncode, service.EXIT_STOPPED, result.stderr)

    def test_admin_does_not_share_the_preview_port(self):
        port = free_port()
        instance = self.instance(admin_server.app_from_environment({}), port=port, admin_port=port)
        try:
            instance.tick()
            self.assertTrue(instance.state['admin']['status'].startswith('unavailable'))
            self.assertIn('Auslieferungsport', instance.admin_error)
        finally:
            instance.shutdown()


class ListenerSettingsTests(unittest.TestCase):
    """Zwei HTTPS-Listener: Konfigurationsschlüssel, Fehlerbilder und Trennung (#63 Teil B, Q20)."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self._tmp.cleanup)
        self.root = make_root(self._tmp.name)
        self.tls_info = ensure_certificate(self.root)

    def configure(self, **section):
        config = json.loads((self.root / 'config.json').read_text(encoding='utf-8'))
        config['service'] = section
        (self.root / 'config.json').write_text(json.dumps(config), encoding='utf-8')

    def app(self):
        return admin_server.AdminApp(load_admin_credentials(OWN_CREDENTIALS))

    def instance(self, admin=None, **kwargs):
        kwargs.setdefault('tick', 60)
        kwargs.setdefault('due_fn', lambda show: {'due': False})
        return service.Service(self.root, admin=admin, **kwargs)

    def login_cookie(self, port):
        status, _body, headers = https_request(
            port, 'POST', '/admin/api/login', body={'username': 'admin', 'password': OWN_SECRET},
            headers={'Content-Type': 'application/json', 'Origin': 'https://127.0.0.1:' + str(port)})
        self.assertEqual(status, 200)
        cookie = next(value for value in headers.get_all('Set-Cookie') if value.startswith('pnh_admin='))
        return cookie.split(';', 1)[0]

    def test_ports_and_binds_come_from_the_configuration(self):
        public, admin = free_port(), free_port()
        self.configure(public={'port': public, 'bind': '127.0.0.1'},
                       admin={'port': admin, 'bind': '127.0.0.1'})
        instance = self.instance()
        try:
            instance.tick()
            self.assertEqual((instance.port, instance.admin_port), (public, admin))
            self.assertEqual(instance.state['http']['status'], 'ok')
            self.assertTrue(instance.state['http']['tls'])
            self.assertEqual(instance.state['tls']['fingerprint'], self.tls_info.fingerprint)
            self.assertEqual(len(instance.state['tls']['fingerprint']), 64)
        finally:
            instance.shutdown()

    def test_default_ports_are_443_and_8444_on_loopback(self):
        self.configure()
        settings = service.load_settings(self.root, environ={})
        self.assertEqual((settings.public.port, settings.admin.port), (443, 8444))
        self.assertEqual((settings.public.bind, settings.admin.bind), ('127.0.0.1', '127.0.0.1'))
        self.assertFalse(settings.public.allow_public_bind)
        self.assertFalse(settings.admin.allow_public_bind)

    def test_argument_then_environment_then_configuration(self):
        self.configure(public={'port': 4433}, admin={'port': 8443})
        self.assertEqual(service.load_settings(self.root, environ={}).public.port, 4433)
        self.assertEqual(service.load_settings(self.root, environ={'PNH_PORT': '5443'}).public.port, 5443)
        self.assertEqual(service.load_settings(self.root, environ={'PNH_PORT': '5443'},
                                               overrides={'public_port': 6443}).public.port, 6443)
        settings = service.load_settings(self.root, environ={'PNH_ALLOW_PUBLIC_BIND': '1'})
        self.assertTrue(settings.public.allow_public_bind)

    def test_public_bind_without_permission_stays_closed(self):
        port = free_port()
        instance = self.instance(port=port, bind='0.0.0.0')
        try:
            instance.tick()
            self.assertIn('allow_public_bind', instance.http_error)
            with self.assertRaises(OSError):
                socket.create_connection(('127.0.0.1', port), timeout=1).close()
        finally:
            instance.shutdown()

    def test_broken_certificate_blocks_both_listeners_without_http(self):
        folder = self.root / 'state' / 'tls'
        folder.mkdir(parents=True, exist_ok=True)
        (folder / 'server.crt').write_text('kaputt', encoding='utf-8')
        (folder / 'server.key').write_text('kaputt', encoding='utf-8')
        instance = self.instance(port=free_port(), admin_port=free_port(), admin=self.app())
        try:
            instance.tick()
            self.assertTrue(instance.state['http']['status'].startswith('unavailable'))
            self.assertIn('TLS', instance.state['http']['status'])
            self.assertIn('TLS', instance.state['admin']['status'])
            self.assertFalse(instance.state['tls']['enabled'])
            self.assertTrue(instance.state['tls']['error'])
            with self.assertRaises(OSError):
                socket.create_connection(('127.0.0.1', instance.port), timeout=1).close()
        finally:
            instance.shutdown()

    def test_port_collision_is_reported_clearly(self):
        with socket.socket() as taken:
            taken.bind(('127.0.0.1', 0))
            taken.listen(1)
            instance = self.instance(port=taken.getsockname()[1], admin_port=free_port())
            try:
                instance.tick()
                self.assertTrue(instance.state['http']['status'].startswith('unavailable'))
                self.assertIn('OSError', instance.http_error)
            finally:
                instance.shutdown()

    def test_admin_routes_are_not_available_on_the_public_port(self):
        instance = self.instance(port=free_port(), admin_port=free_port(), admin=self.app())
        try:
            instance.tick()
            cookie = self.login_cookie(instance.admin_port)
            self.assertEqual(https_request(instance.admin_port, path='/admin/api/config',
                                           headers={'Cookie': cookie})[0], 200)
            for path in ('/admin/api/config', '/admin/api/session', '/admin/settings.html',
                         '/settings.html', '/config.json'):
                self.assertEqual(https_request(instance.port, path=path, headers={'Cookie': cookie})[0], 404, path)
        finally:
            instance.shutdown()

    def test_origin_from_the_public_port_is_refused_on_the_admin_listener(self):
        instance = self.instance(port=free_port(), admin_port=free_port(), admin=self.app())
        try:
            instance.tick()
            status, _body, _headers = https_request(
                instance.admin_port, 'POST', '/admin/api/login', body={'username': 'admin', 'password': OWN_SECRET},
                headers={'Content-Type': 'application/json', 'Origin': 'https://127.0.0.1:' + str(instance.port)})
            self.assertEqual(status, 403)
        finally:
            instance.shutdown()

    def test_private_key_is_neither_served_nor_written_to_the_state(self):
        settings = tls_certs.load_settings({}, cert_file=str(self.root / 'state/tls/server.crt'),
                                           key_file=str(self.root / 'state/tls/server.key'))
        tls_certs.ensure_certificate(settings)
        instance = self.instance(port=free_port())
        try:
            instance.tick()
            self.assertEqual(instance.state['http']['status'], 'ok')
            for path in ('/state/tls/server.key', '/../state/tls/server.key', '/%2e%2e/state/tls/server.key'):
                self.assertEqual(https_request(instance.port, path=path)[0], 404, path)
            state = service.service_paths(self.root)['state'].read_text(encoding='utf-8')
            self.assertNotIn('PRIVATE KEY', state)
            self.assertNotIn(settings.key_file.read_text(encoding='utf-8').splitlines()[-1], state)
        finally:
            instance.shutdown()

    def test_both_listeners_answer_a_client_that_trusts_the_certificate(self):
        instance = self.instance(port=free_port(), admin_port=free_port(), admin=self.app())
        try:
            instance.tick()
            context = ssl.create_default_context(cafile=str(self.root / 'state' / 'tls' / 'server.crt'))
            for port, expected in ((instance.port, b'hallo'), (instance.admin_port, b'Anmeldung')):
                connection = http.client.HTTPSConnection('127.0.0.1', port, context=context, timeout=15)
                try:
                    connection.request('GET', '/')
                    response = connection.getresponse()
                    self.assertEqual(response.status, 200, port)
                    self.assertIn(expected, response.read())
                finally:
                    connection.close()
        finally:
            instance.shutdown()

    def test_admin_listener_answers_no_plain_http(self):
        instance = self.instance(port=free_port(), admin_port=free_port(), admin=self.app())
        try:
            instance.tick()
            self.assertEqual(instance.state['admin']['status'], 'ok')
            with socket.create_connection(('127.0.0.1', instance.admin_port), timeout=3) as conn:
                conn.sendall(b'GET / HTTP/1.0\r\n\r\n')
                try:
                    received = conn.recv(4096)
                except OSError:
                    received = b''
            self.assertFalse(received.startswith(b'HTTP/'))
        finally:
            instance.shutdown()

    def test_restart_keeps_the_certificate_fingerprint(self):
        settings = tls_certs.load_settings({}, cert_file=str(self.root / 'state/tls/server.crt'),
                                           key_file=str(self.root / 'state/tls/server.key'))
        info, _created = tls_certs.ensure_certificate(settings)
        first = self.instance(port=free_port())
        first.tick()
        fingerprint = first.state['tls']['fingerprint']
        first.shutdown()
        second = self.instance(port=free_port())
        try:
            second.tick()
            third = self.instance(port=free_port())
            third.tick()
            self.assertEqual(second.state['tls']['fingerprint'], fingerprint)
            self.assertEqual(third.state['tls']['fingerprint'], fingerprint)
            self.assertEqual(fingerprint, info.fingerprint)
        finally:
            second.shutdown()


class SystemdUnitTests(unittest.TestCase):
    def test_unit_is_rendered_installed_and_not_overwritten_silently(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = make_root(tempfile.mkdtemp(dir=tmp))
            home = Path(tmp) / 'home'
            self.assertEqual(service.main(['install-systemd', '--home', str(home), '--python', '/opt/py/bin/python'], root=root), 0)
            unit = service.unit_target(home).read_text(encoding='utf-8')
            self.assertIn(f'ExecStart=/opt/py/bin/python {root}/scripts/service.py run --managed systemd', unit)
            self.assertIn(f'WorkingDirectory={root}', unit)
            self.assertNotIn('@ROOT@', unit)
            self.assertNotIn('@PYTHON@', unit)
            self.assertEqual(service.main(['install-systemd', '--home', str(home), '--python', '/opt/py/bin/python'], root=root), 0)
            self.assertEqual(service.main(['install-systemd', '--home', str(home), '--python', '/other/python'], root=root), service.EXIT_FAILED)
            self.assertEqual(service.main(['install-systemd', '--home', str(home), '--python', '/other/python', '--force'], root=root), 0)
            self.assertEqual(service.main(['uninstall-systemd', '--home', str(home)], root=root), 0)
            self.assertFalse(service.unit_target(home).exists())

    @unittest.skipUnless(shutil.which('systemd-analyze'), 'systemd-analyze fehlt')
    def test_unit_passes_systemd_analyze_verify(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = make_root(tmp)
            unit = Path(tmp) / 'personalnewshost.service'
            unit.write_text(service.unit_text(root, sys.executable), encoding='utf-8')
            result = subprocess.run(['systemd-analyze', '--user', 'verify', str(unit)], capture_output=True, text=True, timeout=60)
            self.assertNotIn('Unknown key', result.stderr + result.stdout)
            self.assertNotIn('Failed to parse', result.stderr + result.stdout)


if __name__ == '__main__':
    unittest.main()
