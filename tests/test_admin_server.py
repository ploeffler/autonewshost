"""Anmeldung, Sitzung, CSRF, Konfigurationszugriff und Listener der Verwaltung (Issue #61, Q14/Q21; TLS: Q20)."""
import http.client
import json
import os
from pathlib import Path
import ssl
import tempfile
import threading
import unittest

from scripts import admin_server
from scripts import tls_certs
from scripts.admin_auth import DEFAULT_PASSWORD, DEFAULT_USER, HASH_VARIABLE, load_admin_credentials, make_password_hash
from scripts.admin_server import AdminApp, AdminError, LoginLimiter, Request, SessionStore

ROOT = Path(__file__).resolve().parents[1]
OWN_SECRET = 'eigenes-geheimnis'
OWN_CREDENTIALS = {HASH_VARIABLE: make_password_hash(OWN_SECRET)}


def default_app(**kwargs):
    return AdminApp(load_admin_credentials({}), **kwargs)


def own_app(**kwargs):
    return AdminApp(load_admin_credentials(OWN_CREDENTIALS), **kwargs)


def tls_context(directory):
    """Selbstsigniertes Paar für den Test-Listener, echt über ``openssl`` (Q16)."""
    folder = Path(directory) / 'tls'
    settings = tls_certs.load_settings({}, cert_file=str(folder / 'server.crt'),
                                       key_file=str(folder / 'server.key'))
    tls_certs.ensure_certificate(settings)
    return tls_certs.server_context(settings)


def client_context():
    context = ssl.create_default_context()
    context.check_hostname = False
    context.verify_mode = ssl.CERT_NONE
    return context


def login_body(username=DEFAULT_USER, secret=DEFAULT_PASSWORD):
    return {'username': username, 'password': secret}


def call(app, method, path, body=None, cookie=None, csrf=None, client='127.0.0.1', secure=False, origin=True):
    """Ruf ohne Netz: Anfrage direkt an die App (für Uhr- und Begrenzungstests)."""
    headers = {}
    raw = b''
    if body is not None:
        raw = json.dumps(body).encode('utf-8')
        headers['content-type'] = 'application/json'
    if cookie:
        headers['cookie'] = cookie
    if csrf:
        headers['x-csrf-token'] = csrf
    if origin and method not in admin_server.SAFE_METHODS:
        headers['origin'] = ('https://' if secure else 'http://') + '127.0.0.1'
    return app.dispatch(Request(method, path, headers, raw, client, secure))


def first_cookie(headers):
    for value in headers.get_all('Set-Cookie') or ():
        if value.startswith(admin_server.SESSION_COOKIE + '='):
            return value.split(';', 1)[0]
    return ''


class FakeClock:
    def __init__(self):
        self.now = 1000.0

    def __call__(self):
        return self.now

    def advance(self, seconds):
        self.now += seconds


class AdminServerTestCase(unittest.TestCase):
    """Echter Listener auf Loopback; Port 0 wählt einen freien Port."""

    app_factory = staticmethod(default_app)

    def setUp(self):
        self.app = self.app_factory()
        self.server = admin_server.build_server(self.app, 0)
        self.port = self.server.server_address[1]
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()
        self.addCleanup(self.stop)

    def start(self, app, tls_context=None):
        server = admin_server.build_server(app, 0, tls_context=tls_context)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        self.addCleanup(lambda: (server.shutdown(), server.server_close()))
        return server

    def stop(self):
        if self.server is not None:
            self.server.shutdown()
            self.server.server_close()
            self.server = None

    def request(self, method, path, body=None, cookie=None, csrf=None, origin=True, host=None,
                content_type='application/json', port=None, scheme='http', secure_transport=False):
        connection = http.client.HTTPSConnection('127.0.0.1', port or self.port, timeout=15, context=client_context()) \
            if secure_transport else http.client.HTTPConnection('127.0.0.1', port or self.port, timeout=15)
        payload, headers = None, {}
        if body is not None:
            payload = json.dumps(body).encode('utf-8')
            headers.update({'Content-Type': content_type, 'Content-Length': str(len(payload))})
        if cookie:
            headers['Cookie'] = cookie
        if csrf:
            headers['X-CSRF-Token'] = csrf
        if origin and method not in admin_server.SAFE_METHODS:
            headers['Origin'] = scheme + '://127.0.0.1:' + str(port or self.port)
        if host:
            headers['Host'] = host
        connection.request(method, path, body=payload, headers=headers)
        response = connection.getresponse()
        raw = response.read()
        received = response.headers
        connection.close()
        return response.status, json.loads(raw.decode('utf-8')) if raw else {}, received

    def login(self, secret=DEFAULT_PASSWORD, username=DEFAULT_USER, cookie=None):
        return self.request('POST', '/admin/api/login', login_body(username, secret), cookie=cookie)


class LoginTests(AdminServerTestCase):
    def test_login_returns_hardened_cookie_and_csrf_token(self):
        status, body, headers = self.login()
        self.assertEqual(status, 200)
        self.assertEqual(body['username'], DEFAULT_USER)
        self.assertTrue(body['default_password'])
        self.assertGreaterEqual(len(body['csrf']), 20)
        cookie = '; '.join(headers.get_all('Set-Cookie') or ())
        self.assertIn(admin_server.SESSION_COOKIE, cookie)
        for attribute in ('Path=/', 'HttpOnly', 'SameSite=Strict'):
            self.assertIn(attribute, cookie)
        self.assertNotIn('Secure', cookie)

    def test_session_endpoint_needs_the_cookie_and_returns_the_csrf_token(self):
        self.assertEqual(self.request('GET', '/admin/api/session')[0], 401)
        self.assertEqual(self.request('HEAD', '/admin/api/session')[0], 401)
        status, body, headers = self.login()
        self.assertEqual(status, 200)
        cookie = first_cookie(headers)
        self.assertTrue(cookie)
        code, current, _ = self.request('GET', '/admin/api/session', cookie=cookie)
        self.assertEqual(code, 200)
        self.assertEqual(current['csrf'], body['csrf'])
        self.assertNotIn(cookie.split('=', 1)[1], json.dumps(current))

    def test_wrong_credentials_open_no_session(self):
        status, body, headers = self.login(secret='falsch')
        self.assertEqual(status, 401)
        self.assertEqual(headers.get_all('Set-Cookie') or [], [])
        self.assertNotIn(DEFAULT_PASSWORD, json.dumps(body))
        self.assertNotIn('falsch', json.dumps(body))

    def test_own_credentials_replace_the_default_access(self):
        app = own_app()
        self.assertFalse(app.credentials.is_default_password)
        with self.assertRaises(AdminError) as refused:
            call(app, 'POST', '/admin/api/login', login_body())
        self.assertEqual(refused.exception.status, 401)
        granted = call(app, 'POST', '/admin/api/login', login_body(secret=OWN_SECRET))
        self.assertEqual(granted.status, 200)
        self.assertFalse(granted.payload['default_password'])

    def test_each_login_renews_the_session_id(self):
        _, _, first = self.login()
        old = first_cookie(first)
        _, second_body, second = self.login(cookie=old)
        new = first_cookie(second)
        self.assertNotEqual(old, new)
        self.assertEqual(self.request('GET', '/admin/api/session', cookie=old)[0], 401)
        status, current, _ = self.request('GET', '/admin/api/session', cookie=new)
        self.assertEqual(status, 200)
        self.assertEqual(current['csrf'], second_body['csrf'])

    def test_login_requires_json_matching_origin_and_host(self):
        self.assertEqual(self.request('POST', '/admin/api/login', login_body(), content_type='text/plain')[0], 415)
        self.assertEqual(self.request('POST', '/admin/api/login', login_body(), origin=False)[0], 403)
        self.assertEqual(self.request('GET', '/admin/api/session', host='fremd.example')[0], 403)
        self.assertEqual(self.request('POST', '/admin/api/login', login_body(), scheme='https')[0], 403)


class CsrfAndLogoutTests(AdminServerTestCase):
    def setUp(self):
        super().setUp()
        _, self.body, headers = self.login()
        self.cookie = first_cookie(headers)

    def test_logout_needs_the_session_csrf_token(self):
        self.assertEqual(self.request('POST', '/admin/api/logout', {}, cookie=self.cookie)[0], 403)
        self.assertEqual(self.request('POST', '/admin/api/logout', {}, cookie=self.cookie, csrf='falsch')[0], 403)
        self.assertEqual(self.request('GET', '/admin/api/session', cookie=self.cookie)[0], 200)

    def test_logout_clears_the_cookie_and_revokes_the_session(self):
        status, _, headers = self.request('POST', '/admin/api/logout', {}, cookie=self.cookie, csrf=self.body['csrf'])
        self.assertEqual(status, 204)
        self.assertIn('Max-Age=0', '; '.join(headers.get_all('Set-Cookie')))
        self.assertEqual(self.request('GET', '/admin/api/session', cookie=self.cookie)[0], 401)

    def test_protected_route_added_later_inherits_session_and_csrf(self):
        seen = []

        def probe(request, session):
            seen.append(session.username)
            return admin_server.Response(200, {'ok': True})

        self.app.register('POST', '/admin/api/probe', probe)
        self.assertEqual(self.request('POST', '/admin/api/probe', {}, cookie=self.cookie)[0], 403)
        self.assertEqual(self.request('POST', '/admin/api/probe', {})[0], 401)
        self.assertEqual(self.request('POST', '/admin/api/probe', {}, cookie=self.cookie, csrf=self.body['csrf'])[0], 200)
        self.assertEqual(seen, [DEFAULT_USER])

    def test_unknown_path_is_refused_with_security_headers(self):
        status, body, headers = self.request('GET', '/admin/api/unbekannt')
        self.assertEqual(status, 404)
        self.assertIn('error', body)
        self.assertEqual(headers.get('Cache-Control'), 'no-store')
        self.assertEqual(headers.get('X-Content-Type-Options'), 'nosniff')
        self.assertEqual(headers.get('X-Frame-Options'), 'DENY')


class SessionAndRateLimitTests(unittest.TestCase):
    def test_session_expires_after_its_lifetime(self):
        clock = FakeClock()
        store = SessionStore(lifetime=60, clock=clock)
        session = store.start(DEFAULT_USER)
        clock.advance(59)
        self.assertIsNotNone(store.get(session.token))
        clock.advance(2)
        self.assertIsNone(store.get(session.token))

    def test_restart_drops_sessions_and_keeps_a_new_key(self):
        clock = FakeClock()
        first = AdminApp(load_admin_credentials({}), sessions=SessionStore(clock=clock))
        session = first.sessions.start(DEFAULT_USER)
        self.assertIsNotNone(first.authenticate(admin_server.SESSION_COOKIE + '=' + session.token))
        restarted = AdminApp(load_admin_credentials({}), sessions=SessionStore(clock=clock))
        self.assertIsNone(restarted.authenticate(admin_server.SESSION_COOKIE + '=' + session.token))
        self.assertNotEqual(first.sessions.key, restarted.sessions.key)

    def test_store_and_session_keep_no_plain_session_id(self):
        store = SessionStore()
        session = store.start(DEFAULT_USER)
        self.assertNotIn(session.token, repr(store._sessions))
        self.assertNotIn(session.token, repr(session))
        self.assertNotIn(session.csrf, repr(session))

    def test_repeated_failures_lock_the_client_and_success_resets_it(self):
        clock = FakeClock()
        app = AdminApp(load_admin_credentials({}), sessions=SessionStore(clock=clock),
                       limiter=LoginLimiter(clock=clock))
        for _ in range(admin_server.LOGIN_LIMIT):
            with self.assertRaises(AdminError) as refused:
                call(app, 'POST', '/admin/api/login', login_body(secret='falsch'))
            self.assertEqual(refused.exception.status, 401)
        with self.assertRaises(AdminError) as locked:
            call(app, 'POST', '/admin/api/login', login_body())
        self.assertEqual(locked.exception.status, 429)
        self.assertIn('Retry-After', locked.exception.headers)
        clock.advance(admin_server.LOGIN_WINDOW + 1)
        self.assertEqual(call(app, 'POST', '/admin/api/login', login_body()).status, 200)

    def test_successful_login_clears_earlier_failures(self):
        clock = FakeClock()
        app = AdminApp(load_admin_credentials({}), sessions=SessionStore(clock=clock),
                       limiter=LoginLimiter(clock=clock))
        for _ in range(admin_server.LOGIN_LIMIT - 1):
            with self.assertRaises(AdminError):
                call(app, 'POST', '/admin/api/login', login_body(secret='falsch'))
        self.assertEqual(call(app, 'POST', '/admin/api/login', login_body()).status, 200)
        for _ in range(admin_server.LOGIN_LIMIT - 1):
            with self.assertRaises(AdminError) as refused:
                call(app, 'POST', '/admin/api/login', login_body(secret='falsch'))
            self.assertEqual(refused.exception.status, 401)


class ListenerTests(AdminServerTestCase):
    app_factory = staticmethod(own_app)

    @classmethod
    def setUpClass(cls):
        cls._tls_folder = tempfile.TemporaryDirectory()
        cls.tls_context = tls_context(cls._tls_folder.name)

    @classmethod
    def tearDownClass(cls):
        cls._tls_folder.cleanup()

    def test_secure_cookies_on_a_tls_listener(self):
        server = self.start(own_app(), tls_context=self.tls_context)
        port = server.server_address[1]
        status, body, headers = self.request('POST', '/admin/api/login', login_body(secret=OWN_SECRET),
                                             port=port, scheme='https', secure_transport=True)
        self.assertEqual(status, 200)
        cookie = '; '.join(headers.get_all('Set-Cookie') or ())
        self.assertIn('Secure', cookie)
        self.assertIn('HttpOnly', cookie)
        self.assertNotIn(body['csrf'], cookie)

    def test_public_bind_needs_permission_and_own_credentials(self):
        with self.assertRaises(ValueError):
            admin_server.build_server(default_app(), 0, '0.0.0.0')
        with self.assertRaises(ValueError):
            admin_server.build_server(own_app(), 0, '0.0.0.0')
        with self.assertRaises(ValueError):
            admin_server.build_server(default_app(), 0, '127.0.0.1', tls_context=self.tls_context)
        with self.assertRaises(ValueError):
            app = own_app()
            app.allow_public_bind = True
            admin_server.build_server(app, 0, '0.0.0.0', tls_context=None)
        app = own_app()
        app.allow_public_bind = True
        with admin_server.build_server(app, 0, '0.0.0.0', tls_context=self.tls_context) as server:
            self.assertEqual(server.app, app)


class SettingsAndConfigTests(unittest.TestCase):
    """Konfigurationsseite und Konfig-API nur hinter der Anmeldung (Q21)."""

    def setUp(self):
        self.configured = json.loads((ROOT / 'config.example.json').read_text(encoding='utf-8'))
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        (self.root / 'admin').mkdir()
        (self.root / 'admin' / 'settings.html').write_text(
            '<!doctype html><html><head><title>Konfiguration</title></head><body>'
            '<script id="embedded-config">{}</script></body></html>',
            encoding='utf-8')
        (self.root / 'docs' / 'assets').mkdir(parents=True)
        (self.root / 'docs' / 'feed-picker.css').write_text('body{}', encoding='utf-8')
        (self.root / 'docs' / 'components.json').write_text('{}', encoding='utf-8')
        (self.root / 'docs' / 'assets' / 'logo.png').write_bytes(b'\x89PNG\r\n')
        (self.root / 'config.json').write_text(json.dumps(self.configured), encoding='utf-8')
        os.chmod(self.root / 'config.json', 0o640)
        self.app = AdminApp(load_admin_credentials({}),
                            config_path=self.root / 'config.json',
                            site_root=self.root / 'docs',
                            page_path=self.root / 'admin' / 'settings.html')

    def login(self):
        return self.cookie(call(self.app, 'POST', '/admin/api/login', login_body()))

    @staticmethod
    def cookie(response):
        for value in response.cookies:
            if value.startswith(admin_server.SESSION_COOKIE + '='):
                return value.split(';', 1)[0]
        raise AssertionError('Kein Sitzungscookie in der Antwort')

    def csrf(self, cookie):
        return self.app.sessions.get(admin_server.cookie_token(cookie)).csrf

    def page(self, path, cookie=None):
        return call(self.app, 'GET', path, cookie=cookie)

    def test_every_page_path_shows_only_the_login_form_without_a_session(self):
        for path in admin_server.PAGE_PATHS:
            with self.subTest(path=path):
                response = self.page(path)
                self.assertEqual(response.status, 200)
                self.assertIn('id="login"', response.payload.decode('utf-8'))
                self.assertNotIn('embedded-config', response.payload.decode('utf-8'))
                self.assertEqual(response.headers['Content-Security-Policy'], admin_server.LOGIN_CSP)

    def test_page_after_login_serves_the_configuration_page_with_its_own_policy(self):
        cookie = self.login()
        for path in admin_server.PAGE_PATHS:
            with self.subTest(path=path):
                response = self.page(path, cookie)
                self.assertEqual(response.status, 200)
                self.assertIn('embedded-config', response.payload.decode('utf-8'))
                self.assertIn('<meta name="pnh-csrf" content="' + self.csrf(cookie) + '">',
                              response.payload.decode('utf-8'))
                policy = response.headers['Content-Security-Policy']
                self.assertEqual(policy, admin_server.PAGE_CSP)
                self.assertIn("script-src 'self'", policy)
                self.assertIn('https://cdn.jsdelivr.net', policy)
                self.assertIn("connect-src 'self' https://api.github.com", policy)
                self.assertIn("frame-ancestors 'none'", policy)

    def test_config_api_and_companion_files_need_a_session(self):
        for method, path in [('GET', '/admin/api/config'), ('GET', '/config.json'),
                             ('GET', '/feed-picker.css'), ('GET', '/assets/logo.png'),
                             ('PUT', '/admin/api/config')]:
            with self.subTest(path=path, method=method):
                with self.assertRaises(AdminError) as refused:
                    call(self.app, method, path, body={} if method == 'PUT' else None)
                self.assertEqual(refused.exception.status, 401)

    def test_config_endpoint_returns_the_stored_configuration(self):
        response = call(self.app, 'GET', '/admin/api/config', cookie=self.login())
        self.assertEqual(response.status, 200)
        self.assertEqual(response.payload, self.configured)

    def test_saving_needs_csrf_a_valid_object_and_leaves_the_file_intact_on_errors(self):
        cookie = self.login()
        before = (self.root / 'config.json').read_text(encoding='utf-8')
        with self.assertRaises(AdminError) as refused:
            call(self.app, 'PUT', '/admin/api/config', self.configured, cookie=cookie)
        self.assertEqual(refused.exception.status, 403)
        session = self.app.sessions.get(admin_server.cookie_token(cookie))
        for body in ([self.configured], {'title': 5}):
            with self.assertRaises(AdminError) as refused:
                call(self.app, 'PUT', '/admin/api/config', body, cookie=cookie, csrf=session.csrf)
            self.assertEqual(refused.exception.status, 400)
        self.assertEqual((self.root / 'config.json').read_text(encoding='utf-8'), before)

    def test_valid_save_replaces_the_file_atomically_and_keeps_its_mode(self):
        cookie = self.login()
        session = self.app.sessions.get(admin_server.cookie_token(cookie))
        changed = dict(self.configured, title='Geänderter Titel')
        response = call(self.app, 'PUT', '/admin/api/config', changed, cookie=cookie, csrf=session.csrf)
        self.assertEqual(response.status, 200)
        self.assertEqual(response.payload, {'saved': True})
        stored = json.loads((self.root / 'config.json').read_text(encoding='utf-8'))
        self.assertEqual(stored['title'], 'Geänderter Titel')
        self.assertEqual((self.root / 'config.json').stat().st_mode & 0o777, 0o640)
        self.assertEqual([p.name for p in self.root.iterdir() if p.suffix == '.tmp'], [])

    def test_unlisted_paths_and_traversal_stay_closed(self):
        cookie = self.login()
        for path in ('/components.json', '/assets/../config.json', '/assets/../../config.json',
                     '/admin/settings.html.bak', '/admin/api/unbekannt'):
            with self.subTest(path=path):
                with self.assertRaises(AdminError) as refused:
                    call(self.app, 'GET', path, cookie=cookie)
                self.assertEqual(refused.exception.status, 404)

    def test_companion_files_are_served_from_the_public_tree_only(self):
        cookie = self.login()
        css = call(self.app, 'GET', '/feed-picker.css', cookie=cookie)
        self.assertEqual((css.status, css.content_type), (200, 'text/css; charset=utf-8'))
        image = call(self.app, 'GET', '/assets/logo.png', cookie=cookie)
        self.assertEqual((image.status, image.content_type), (200, 'image/png'))
        self.assertEqual(image.payload, b'\x89PNG\r\n')

    def test_logout_takes_the_page_away_again(self):
        cookie = self.login()
        session = self.app.sessions.get(admin_server.cookie_token(cookie))
        self.assertIn('embedded-config', self.page('/', cookie).payload.decode('utf-8'))
        call(self.app, 'POST', '/admin/api/logout', cookie=cookie, csrf=session.csrf)
        self.assertNotIn('embedded-config', self.page('/', cookie).payload.decode('utf-8'))


class SettingsListenerTests(AdminServerTestCase):
    app_factory = staticmethod(default_app)

    def test_response_headers_keep_the_default_policy_on_api_answers(self):
        status, body, headers = self.request('GET', '/admin/api/unknown')
        self.assertEqual(status, 404)
        self.assertEqual(headers.get('Content-Security-Policy'),
                         "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'")

    def test_login_page_over_the_listener_carries_the_login_policy(self):
        connection = http.client.HTTPConnection('127.0.0.1', self.port, timeout=15)
        connection.request('GET', '/', headers={'Host': '127.0.0.1:' + str(self.port)})
        response = connection.getresponse()
        page = response.read().decode('utf-8')
        connection.close()
        self.assertEqual(response.status, 200)
        self.assertIn('id="login"', page)
        self.assertEqual(response.headers.get('Content-Security-Policy'), admin_server.LOGIN_CSP)
        self.assertEqual(response.headers.get('X-Frame-Options'), 'DENY')
        self.assertEqual(response.headers.get('Cache-Control'), 'no-store')


class SettingsListenerFlowTests(unittest.TestCase):
    """Anmelden, Seite öffnen und Konfiguration speichern über den echten Listener."""

    def setUp(self):
        self.configured = json.loads((ROOT / 'config.example.json').read_text(encoding='utf-8'))
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.config = self.root / 'config.json'
        self.config.write_text(json.dumps(self.configured), encoding='utf-8')
        self.app = AdminApp(load_admin_credentials({}), config_path=self.config)
        self.server = admin_server.build_server(self.app, 0)
        self.port = self.server.server_address[1]
        threading.Thread(target=self.server.serve_forever, daemon=True).start()
        self.addCleanup(lambda: (self.server.shutdown(), self.server.server_close()))

    def raw(self, method, path, payload=None, cookie=None, csrf=None, origin=True, content_type='application/json'):
        connection = http.client.HTTPConnection('127.0.0.1', self.port, timeout=15)
        headers = {'Host': '127.0.0.1:' + str(self.port)}
        body = None
        if payload is not None:
            body = json.dumps(payload).encode('utf-8')
            headers.update({'Content-Type': content_type, 'Content-Length': str(len(body))})
        if cookie:
            headers['Cookie'] = cookie
        if csrf:
            headers['X-CSRF-Token'] = csrf
        if origin and method not in admin_server.SAFE_METHODS:
            headers['Origin'] = 'http://127.0.0.1:' + str(self.port)
        connection.request(method, path, body=body, headers=headers)
        response = connection.getresponse()
        data = response.read()
        connection.close()
        return response.status, data, response.headers

    def test_full_login_page_load_and_save_cycle(self):
        status, page, _ = self.raw('GET', '/')
        self.assertEqual(status, 200)
        self.assertIn('id="login"', page.decode('utf-8'))
        status, body, headers = self.raw('POST', '/admin/api/login', login_body())
        self.assertEqual(status, 200)
        cookie = first_cookie(headers)
        csrf = json.loads(body.decode('utf-8'))['csrf']
        status, page, headers = self.raw('GET', '/', cookie=cookie)
        self.assertEqual(status, 200)
        self.assertIn('id="embedded-config"', page.decode('utf-8'))
        self.assertIn('<meta name="pnh-csrf" content="' + csrf + '">', page.decode('utf-8'))
        self.assertEqual(headers.get('Content-Security-Policy'), admin_server.PAGE_CSP)
        status, body, _ = self.raw('GET', '/config.json', cookie=cookie)
        self.assertEqual(status, 200)
        self.assertEqual(json.loads(body.decode('utf-8'))['title'], self.configured['title'])
        changed = dict(self.configured, title='Über den Listener gespeichert')
        self.assertEqual(self.raw('PUT', '/admin/api/config', changed, cookie=cookie)[0], 403)
        status, _, _ = self.raw('PUT', '/admin/api/config', changed, cookie=cookie, csrf=csrf, origin=False)
        self.assertEqual(status, 403)
        status, body, _ = self.raw('PUT', '/admin/api/config', changed, cookie=cookie, csrf=csrf)
        self.assertEqual((status, json.loads(body.decode('utf-8'))), (200, {'saved': True}))
        self.assertEqual(json.loads(self.config.read_text(encoding='utf-8'))['title'],
                         'Über den Listener gespeichert')


class PublicOutputTests(unittest.TestCase):
    def test_public_site_has_no_admin_page_and_no_configuration_copy(self):
        self.assertTrue((ROOT / 'admin' / 'settings.html').is_file())
        for name in ('settings.html', 'config.json'):
            with self.subTest(name=name):
                self.assertFalse((ROOT / 'docs' / name).exists())
        self.assertNotIn('settings.html', (ROOT / 'scripts' / 'generate.py').read_text(encoding='utf-8'))


if __name__ == '__main__':
    unittest.main()
