"""Anmeldung, Sitzung, CSRF und Listener der Verwaltung (Issue #61 Teil A, Q14)."""
import http.client
import json
import threading
import unittest

from scripts import admin_server
from scripts.admin_auth import DEFAULT_PASSWORD, DEFAULT_USER, HASH_VARIABLE, load_admin_credentials, make_password_hash
from scripts.admin_server import AdminApp, AdminError, LoginLimiter, Request, SessionStore

OWN_SECRET = 'eigenes-geheimnis'
OWN_CREDENTIALS = {HASH_VARIABLE: make_password_hash(OWN_SECRET)}


def default_app(**kwargs):
    return AdminApp(load_admin_credentials({}), **kwargs)


def own_app(**kwargs):
    return AdminApp(load_admin_credentials(OWN_CREDENTIALS), **kwargs)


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

    def start(self, app, tls=False):
        server = admin_server.build_server(app, 0, tls=tls)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        self.addCleanup(lambda: (server.shutdown(), server.server_close()))
        return server

    def stop(self):
        if self.server is not None:
            self.server.shutdown()
            self.server.server_close()
            self.server = None

    def request(self, method, path, body=None, cookie=None, csrf=None, origin=True, host=None,
                content_type='application/json', port=None, scheme='http'):
        connection = http.client.HTTPConnection('127.0.0.1', port or self.port, timeout=15)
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

    def test_secure_cookies_on_a_tls_listener(self):
        server = self.start(own_app(), tls=True)
        port = server.server_address[1]
        status, body, headers = self.request('POST', '/admin/api/login', login_body(secret=OWN_SECRET),
                                             port=port, scheme='https')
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
            admin_server.build_server(default_app(), 0, '127.0.0.1', tls=True)
        app = own_app()
        app.allow_public_bind = True
        with admin_server.build_server(app, 0, '0.0.0.0') as server:
            self.assertEqual(server.app, app)


if __name__ == '__main__':
    unittest.main()
