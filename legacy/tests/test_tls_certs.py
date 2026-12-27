import os
from pathlib import Path
import shutil
import socket
import ssl
import stat
import subprocess
import sys
import tempfile
import threading
import unittest
from datetime import timedelta

from scripts import local_runtime, tls_certs

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / 'scripts' / 'tls_certs.py'


def free_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def settings_for(base, **values):
    base = Path(base)
    values.setdefault('cert_file', base / 'server.crt')
    values.setdefault('key_file', base / 'server.key')
    return tls_certs.load_settings(environ={}, **values)


class SettingsTests(unittest.TestCase):
    def test_standardwerte(self):
        settings = tls_certs.load_settings(environ={})
        self.assertEqual(settings.cert_file, (ROOT / 'state/tls/server.crt').resolve())
        self.assertEqual(settings.key_file, (ROOT / 'state/tls/server.key').resolve())
        self.assertEqual(settings.hosts, ('localhost', '127.0.0.1', '::1'))
        self.assertEqual((settings.days, settings.warn_days), (365, 30))

    def test_umgebung_wird_gelesen(self):
        environ = {'PNH_TLS_CERT': '/zert/c.pem', 'PNH_TLS_KEY': 'state/k.pem',
                   'PNH_TLS_HOSTS': 'news.example.org, 192.0.2.10 ,::1',
                   'PNH_TLS_DAYS': '90', 'PNH_TLS_WARN_DAYS': '14'}
        settings = tls_certs.load_settings(environ=environ)
        self.assertEqual(settings.cert_file, Path('/zert/c.pem'))
        self.assertEqual(settings.key_file, (ROOT / 'state/k.pem').resolve())
        self.assertEqual(settings.hosts, ('news.example.org', '192.0.2.10', '::1'))
        self.assertEqual((settings.days, settings.warn_days), (90, 14))

    def test_aufrufargumente_haben_vorrang(self):
        environ = {'PNH_TLS_CERT': '/zert/c.pem', 'PNH_TLS_HOSTS': 'alt.example.org',
                   'PNH_TLS_DAYS': '90'}
        settings = tls_certs.load_settings(environ=environ, cert_file='/neu/c.pem',
                                           hosts=['neu.example.org'], days=7, warn_days=2)
        self.assertEqual(settings.cert_file, Path('/neu/c.pem'))
        self.assertEqual(settings.hosts, ('neu.example.org',))
        self.assertEqual((settings.days, settings.warn_days), (7, 2))

    def test_doppelte_namen_werden_zusammengefasst(self):
        settings = tls_certs.load_settings(environ={}, hosts=['localhost', 'localhost', '::1'])
        self.assertEqual(settings.hosts, ('localhost', '::1'))

    def test_fehlende_und_leere_werte_sind_konfigurationsfehler(self):
        for environ in ({'PNH_TLS_CERT': ''}, {'PNH_TLS_KEY': '  '}, {'PNH_TLS_HOSTS': ''},
                        {'PNH_TLS_DAYS': ''}, {'PNH_TLS_WARN_DAYS': ''}):
            with self.subTest(environ=environ), self.assertRaises(tls_certs.TlsError):
                tls_certs.load_settings(environ=environ)

    def test_ungueltige_werte_werden_abgelehnt(self):
        faelle = ({'PNH_TLS_HOSTS': 'news.example.org,exa mple'}, {'PNH_TLS_HOSTS': 'a/b'},
                  {'PNH_TLS_HOSTS': '-falsch.example.org'}, {'PNH_TLS_DAYS': '0'},
                  {'PNH_TLS_DAYS': '3651'}, {'PNH_TLS_DAYS': 'viele'}, {'PNH_TLS_WARN_DAYS': '-1'})
        for environ in faelle:
            with self.subTest(environ=environ), self.assertRaises(tls_certs.TlsError):
                tls_certs.load_settings(environ=environ)

    def test_zertifikat_und_schluessel_muessen_verschieden_sein(self):
        with self.assertRaises(tls_certs.TlsError):
            tls_certs.load_settings(environ={}, cert_file='/tmp/gleich.pem', key_file='/tmp/gleich.pem')

    def test_ip_adressen_werden_normalisiert(self):
        settings = tls_certs.load_settings(environ={}, hosts=['0:0:0:0:0:0:0:1'])
        self.assertEqual(settings.hosts, ('::1',))


class CertificateTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory()
        cls.base = Path(cls.temp.name)
        cls.settings = settings_for(cls.base, days=30)
        cls.info, cls.created = tls_certs.ensure_certificate(cls.settings)

    @classmethod
    def tearDownClass(cls):
        cls.temp.cleanup()

    def test_erzeugt_ein_paar(self):
        self.assertTrue(self.created)
        self.assertTrue(self.settings.cert_file.is_file())
        self.assertTrue(self.settings.key_file.is_file())

    def test_dateirechte(self):
        self.assertEqual(stat.S_IMODE(self.settings.key_file.stat().st_mode), 0o600)
        self.assertEqual(stat.S_IMODE(self.settings.cert_file.stat().st_mode), 0o644)
        self.assertEqual(stat.S_IMODE(self.base.stat().st_mode), 0o700)

    def test_zweiter_aufruf_verwendet_das_paar_weiter(self):
        info, created = tls_certs.ensure_certificate(self.settings)
        self.assertFalse(created)
        self.assertEqual(info.fingerprint, self.info.fingerprint)
        self.assertEqual(info.not_after, self.info.not_after)

    def test_lesbare_angaben(self):
        self.assertEqual(self.info.subject, 'CN=localhost')
        self.assertEqual(len(self.info.fingerprint), 64)
        int(self.info.fingerprint, 16)
        self.assertLess(self.info.not_before, self.info.not_after)
        self.assertGreaterEqual((self.info.not_after - self.info.not_before).days, 29)

    def test_sans_enthalten_dns_und_ip(self):
        self.assertIn('DNS:localhost', self.info.sans)
        self.assertIn('IP:127.0.0.1', self.info.sans)
        self.assertIn('IP:::1', self.info.sans)
        self.assertTrue(self.info.has_host('localhost'))
        self.assertTrue(self.info.has_host('127.0.0.1'))
        self.assertTrue(self.info.has_host('::1'))
        self.assertFalse(self.info.has_host('fremd.example.org'))
        self.assertFalse(self.info.has_host('kein name'))

    def test_gueltigkeit_in_tagen(self):
        self.assertFalse(self.info.is_expired())
        self.assertTrue(28 <= self.info.days_left() <= 30)

    def test_kein_ablaufhinweis_bei_langer_gueltigkeit(self):
        self.assertIsNone(tls_certs.expiry_warning(self.info, warn_days=1))

    def test_ablaufhinweis_vor_dem_ablauf(self):
        hinweis = tls_certs.expiry_warning(self.info, warn_days=60)
        self.assertIn('läuft am', hinweis)
        self.assertIn('erneuern', hinweis)

    def test_ablaufhinweis_nach_dem_ablauf_ohne_http_ersatz(self):
        spaeter = self.info.not_after + timedelta(seconds=1)
        self.assertTrue(self.info.is_expired(now=spaeter))
        self.assertLess(self.info.days_left(now=spaeter), 0)
        hinweis = tls_certs.expiry_warning(self.info, warn_days=60, now=spaeter)
        self.assertIn('abgelaufen', hinweis)
        self.assertIn('keinen unverschlüsselten Ersatz', hinweis)


class SanTests(unittest.TestCase):
    def test_konfigurierte_namen_stehen_im_zertifikat(self):
        with tempfile.TemporaryDirectory() as temp:
            settings = settings_for(temp, hosts=['news.example.org', '192.0.2.10', '::1'], days=5)
            info, _ = tls_certs.ensure_certificate(settings)
        self.assertEqual(info.sans, ('DNS:news.example.org', 'IP:192.0.2.10', 'IP:::1'))
        self.assertTrue(info.has_host('192.0.2.10'))
        self.assertFalse(info.has_host('localhost'))


class FailureTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.settings = settings_for(self.temp.name, days=30)

    def test_fehlendes_paar_ist_ein_klarer_fehler(self):
        with self.assertRaises(tls_certs.TlsError) as context:
            tls_certs.certificate_info(self.settings)
        self.assertIn('Zertifikat fehlt', str(context.exception))

    def test_server_context_erzeugt_nichts_und_hat_keinen_http_rueckfall(self):
        with self.assertRaises(tls_certs.TlsError):
            tls_certs.server_context(self.settings)
        self.assertFalse(self.settings.cert_file.exists())
        self.assertFalse(self.settings.key_file.exists())

    def test_unvollstaendiges_paar_wird_nicht_still_ergaenzt(self):
        tls_certs.ensure_certificate(self.settings)
        self.settings.key_file.unlink()
        with self.assertRaises(tls_certs.TlsError) as context:
            tls_certs.ensure_certificate(self.settings)
        self.assertIn('Unvollständiges Zertifikatspaar', str(context.exception))
        self.assertIn('erneuern', str(context.exception))
        self.assertFalse(self.settings.key_file.exists())

    def test_unlesbares_zertifikat_wird_abgelehnt(self):
        tls_certs.ensure_certificate(self.settings)
        self.settings.cert_file.write_text('kein Zertifikat\n', encoding='utf-8')
        with self.assertRaises(tls_certs.TlsError):
            tls_certs.certificate_info(self.settings)
        with self.assertRaises(tls_certs.TlsError):
            tls_certs.server_context(self.settings)

    def test_fremder_schluessel_wird_abgelehnt(self):
        tls_certs.ensure_certificate(self.settings)
        with tempfile.TemporaryDirectory() as other:
            fremd = settings_for(other, days=30)
            tls_certs.ensure_certificate(fremd)
            shutil.copy(fremd.key_file, self.settings.key_file)
            os.chmod(self.settings.key_file, 0o600)
        with self.assertRaises(tls_certs.TlsError) as context:
            tls_certs.certificate_info(self.settings)
        self.assertIn('nicht verwendbar', str(context.exception))

    def test_offene_rechte_des_schluessels_werden_begrenzt(self):
        tls_certs.ensure_certificate(self.settings)
        os.chmod(self.settings.key_file, 0o644)
        tls_certs.certificate_info(self.settings)
        self.assertEqual(stat.S_IMODE(self.settings.key_file.stat().st_mode), 0o600)


class RenewalTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.settings = settings_for(self.temp.name, days=5)
        self.alt, _ = tls_certs.ensure_certificate(self.settings)

    def test_erneuern_legt_das_alte_paar_beiseite(self):
        info, backups = tls_certs.renew_certificate(settings_for(self.temp.name, days=400))
        self.assertEqual(len(backups), 2)
        for backup in backups:
            self.assertRegex(backup.name, r'\.vor-erneuerung-\d{8}T\d{6}Z$')
            self.assertTrue(backup.is_file())
        self.assertEqual(stat.S_IMODE(backups[0].stat().st_mode), 0o600)
        self.assertNotEqual(info.fingerprint, self.alt.fingerprint)
        self.assertTrue(395 <= info.days_left() <= 400)

    def test_gescheiterte_erneuerung_stellt_das_alte_paar_zurueck(self):
        if os.geteuid() == 0:
            self.skipTest('Als root greifen Dateirechte nicht')
        gesperrt = Path(self.temp.name) / 'gesperrt'
        gesperrt.mkdir()
        settings = tls_certs.load_settings(environ={}, cert_file=gesperrt / 'server.crt',
                                           key_file=Path(self.temp.name) / 'anderer.key', days=5)
        alt = tls_certs.ensure_certificate(settings)[0]
        os.chmod(gesperrt, 0o500)
        self.addCleanup(os.chmod, gesperrt, 0o700)
        with self.assertRaises(OSError):
            tls_certs.renew_certificate(tls_certs.load_settings(
                environ={}, cert_file=gesperrt / 'server.crt',
                key_file=Path(self.temp.name) / 'anderer.key', days=400))
        info = tls_certs.certificate_info(settings)
        self.assertEqual(info.fingerprint, alt.fingerprint)
        self.assertEqual(sorted(path.name for path in Path(self.temp.name).iterdir()),
                         ['anderer.key', 'gesperrt', 'server.crt', 'server.key'])
        self.assertEqual([path.name for path in gesperrt.iterdir()], ['server.crt'])


class ServerContextTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory()
        cls.settings = settings_for(cls.temp.name, days=30)
        tls_certs.ensure_certificate(cls.settings)
        cls.context = tls_certs.server_context(cls.settings)

    @classmethod
    def tearDownClass(cls):
        cls.temp.cleanup()

    def test_mindestens_tls_1_2(self):
        self.assertEqual(self.context.minimum_version, ssl.TLSVersion.TLSv1_2)
        self.assertEqual(self.context.verify_mode, ssl.CERT_NONE)

    def test_tls_handshake_ueber_loopback(self):
        errors = []
        with socket.create_server(('127.0.0.1', 0)) as server:
            port = server.getsockname()[1]

            def serve():
                try:
                    with server.accept()[0] as raw:
                        with self.context.wrap_socket(raw, server_side=True) as tls:
                            tls.recv(1)
                except OSError as error:
                    errors.append(error)

            thread = threading.Thread(target=serve, daemon=True)
            thread.start()
            client = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
            client.check_hostname = False
            client.verify_mode = ssl.CERT_NONE
            with socket.create_connection(('127.0.0.1', port), timeout=10) as raw:
                with client.wrap_socket(raw) as tls:
                    self.assertIn(tls.version(), ('TLSv1.2', 'TLSv1.3'))
                    tls.sendall(b'x')
            thread.join(10)
        self.assertEqual(errors, [])


class ClientTrustTests(unittest.TestCase):
    """Testclient prüft das vertraute Zertifikat und den Namen, statt die Prüfung abzuschalten (#64)."""

    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory()
        base = Path(cls.temp.name)
        cls.public = base / 'public'
        cls.public.mkdir()
        (cls.public / 'index.html').write_text('vertraut', encoding='utf-8')
        cls.settings = settings_for(base, hosts=['news.example.org', '127.0.0.1'], days=30)
        tls_certs.ensure_certificate(cls.settings)
        cls.server = local_runtime.public_server({'public': cls.public}, free_port(), '127.0.0.1',
                                                 tls_certs.server_context(cls.settings))
        cls.server.handle_error = lambda *args: None  # abgewiesene Handshakes sind hier erwartet
        cls.port = cls.server.server_address[1]
        cls.thread = threading.Thread(target=cls.server.serve_forever, daemon=True)
        cls.thread.start()

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.server.server_close()
        cls.temp.cleanup()

    def fetch(self, server_hostname, context=None):
        """Anfrage mit Namensprüfung: der Name geht als SNI und als Prüfname mit."""
        context = context or ssl.create_default_context(cafile=str(self.settings.cert_file))
        with socket.create_connection(('127.0.0.1', self.port), timeout=10) as raw:
            with context.wrap_socket(raw, server_hostname=server_hostname) as tls:
                tls.sendall(f'GET / HTTP/1.0\r\nHost: {server_hostname}\r\n\r\n'.encode('ascii'))
                chunks = []
                while True:
                    data = tls.recv(4096)
                    if not data:
                        break
                    chunks.append(data)
        return b''.join(chunks)

    def test_vertrautes_zertifikat_mit_passender_ip_liefert_aus(self):
        answer = self.fetch('127.0.0.1')
        self.assertIn(b'200', answer.split(b'\r\n', 1)[0])
        self.assertIn(b'vertraut', answer)

    def test_dns_name_aus_den_sans_verbindet(self):
        answer = self.fetch('news.example.org')
        self.assertIn(b'200', answer.split(b'\r\n', 1)[0])

    def test_fremder_name_wird_abgewiesen(self):
        with self.assertRaises(ssl.SSLCertVerificationError) as raised:
            self.fetch('falsch.example.org')
        self.assertIn('name', str(raised.exception).lower())

    def test_unbekannte_ca_wird_abgewiesen(self):
        with self.assertRaises(ssl.SSLCertVerificationError):
            self.fetch('127.0.0.1', ssl.create_default_context())

    def test_pruefen_nennt_fingerabdruck_und_namen_fuer_den_vergleich(self):
        info = tls_certs.certificate_info(self.settings)
        self.assertEqual(len(info.fingerprint), 64)
        self.assertTrue(info.has_host('news.example.org'))
        self.assertTrue(info.has_host('127.0.0.1'))
        self.assertFalse(info.has_host('falsch.example.org'))


class CommandLineTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.environ = dict(os.environ, PNH_TLS_CERT=str(Path(self.temp.name) / 'c.pem'),
                            PNH_TLS_KEY=str(Path(self.temp.name) / 'k.pem'),
                            PNH_TLS_HOSTS='localhost', PNH_TLS_DAYS='30')

    def run_cli(self, *arguments):
        return subprocess.run([sys.executable, str(SCRIPT), *arguments], cwd=ROOT,
                              env=self.environ, capture_output=True, text=True, timeout=120)

    def test_sicherstellen_und_pruefen(self):
        created = self.run_cli('sicherstellen')
        self.assertEqual(created.returncode, 0, created.stderr)
        self.assertIn('Erzeugt.', created.stdout)
        self.assertIn('DNS localhost', created.stdout)
        checked = self.run_cli('pruefen')
        self.assertEqual(checked.returncode, 0, checked.stderr)
        self.assertIn('Gültig:', checked.stdout)

    def test_pruefen_ohne_zertifikat_ist_ein_fehler(self):
        result = self.run_cli('pruefen')
        self.assertEqual(result.returncode, 1)
        self.assertIn('Fehler:', result.stderr)

    def test_ausgabe_enthaelt_keinen_schluessel(self):
        self.assertEqual(self.run_cli('sicherstellen').returncode, 0)
        ausgabe = self.run_cli('pruefen').stdout
        schluessel = (Path(self.temp.name) / 'k.pem').read_text(encoding='utf-8')
        self.assertNotIn('PRIVATE KEY', ausgabe)
        self.assertNotIn(schluessel.splitlines()[1], ausgabe)

    def test_unbekannter_befehl_wird_abgelehnt(self):
        result = self.run_cli('loeschen')
        self.assertEqual(result.returncode, 2)
        self.assertIn('invalid choice', result.stderr)
