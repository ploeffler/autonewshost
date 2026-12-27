"""Anmeldung, Sitzung, CSRF und Konfigurationszugriff der Verwaltung (Issue #61).

Teil A (Q14): Anmeldung, Sitzung und CSRF. Teil B (Q21): Konfigurationsseite und
Konfig-API nur hinter der Anmeldung, Sicherheitsrichtlinie je Route. Q20 gibt dem
Listener TLS: ``build_server`` nimmt den Kontext aus ``scripts/tls_certs.py``, setzt
``Secure``-Cookies und verlangt an einem TLS-Listener eigene Zugangsdaten. Der Baustein
verlässt sich auf ``scripts/admin_auth.py`` (Q10) für Benutzer, Hash und Prüfung.

* ``AdminApp``: Anmeldung, Abmeldung, serverseitige Sitzungen, CSRF-Prüfung und
  Anmeldebegrenzung. Weitere Routen kommen über ``AdminApp.register`` dazu; sie sind
  voreingestellt geschützt und verlangen bei Zustandsänderungen den CSRF-Token.
  Voreingestellt sind außerdem die Konfigurationsseite (``admin/settings.html``) und
  die Konfig-API; die Seite liegt bewusst außerhalb von ``docs/``, damit die
  öffentliche Ausgabe keine Verwaltungsseite enthält.
* ``build_server``: Abbild der Routen mit Sicherheitsköpfen, Host- und Origin-Prüfung.
  Standard ist Loopback ohne TLS (Test und Handbetrieb); mit ``tls_context`` spricht der
  Listener HTTPS, eine öffentliche Adresse gibt es nur mit ``allow_public_bind`` und
  eigenen Zugangsdaten.
* ``app_from_environment``: Zugangsdaten aus ``ADMIN_USER`` und ``ADMIN_PASSWORD_HASH``.

Sitzungen und der Sitzungsschlüssel liegen nur im Arbeitsspeicher und entstehen bei
jedem Start neu; ein Neustart entwertet alle Sitzungen. Cookies sind HttpOnly,
SameSite=Strict, Path=/ und Secure, sobald der Listener TLS spricht.
"""
import argparse
import hashlib
import hmac
import html
from http.cookies import SimpleCookie
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
import secrets
import tempfile
import threading
import time
from dataclasses import dataclass, field
from pathlib import Path
import sys
from urllib.parse import urlsplit

try:
    from .admin_auth import AdminConfigError, load_admin_credentials, verify_login
except ImportError:
    from admin_auth import AdminConfigError, load_admin_credentials, verify_login

ROOT = Path(__file__).resolve().parents[1]
SESSION_COOKIE = 'pnh_admin'
SESSION_LIFETIME = 8 * 3600
LOGIN_LIMIT, LOGIN_WINDOW = 5, 900
LOGIN_RETRY_AFTER = 60
# Konfigurationen sind größer als Formulardaten; die Grenze begrenzt trotzdem jede Anfrage.
MAX_BODY = 1024 * 1024
SAFE_METHODS = frozenset({'GET', 'HEAD'})
LOOPBACK = frozenset({'127.0.0.1', '::1', 'localhost'})
WILDCARD = frozenset({'0.0.0.0', '::'})
SECURITY_HEADERS = {
    'Cache-Control': 'no-store',
    'X-Content-Type-Options': 'nosniff',
    'X-Frame-Options': 'DENY',
    'Referrer-Policy': 'no-referrer',
    'Content-Security-Policy': "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
}
# Die Verwaltungsseite liegt außerhalb von ``docs/``: die öffentliche Ausgabe von
# Pages und Vorschau enthält keine Verwaltungsseite und keine Konfiguration.
ADMIN_PAGE = ROOT / 'admin' / 'settings.html'
CONFIG_PATH = ROOT / 'config.json'
SITE_ROOT = ROOT / 'docs'
PAGE_PATHS = ('/', '/settings.html', '/admin/', '/admin/settings.html')
# Die Seite bindet Bootstrap und libsodium vom CDN, eigene Skripte und Stile und
# spricht mit der Konfig-API des Dienstes sowie der GitHub-API (Speichern als Secret).
PAGE_CSP = ("default-src 'none'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; connect-src 'self' https://api.github.com; "
            "img-src 'self' data: blob:; font-src 'self' data:; base-uri 'none'; form-action 'self'; "
            "frame-ancestors 'none'")
LOGIN_CSP = ("default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; "
             "base-uri 'none'; form-action 'self'; frame-ancestors 'none'")
# Öffentliche Begleitdateien der Seite; nur diese Namen und der Ordner ``assets/``
# werden aus ``docs/`` ausgeliefert, und nur nach Anmeldung.
STATIC_FILES = frozenset({'feed-picker.css', 'feed-picker.js', 'i18n.js', 'provider-research.json'})
STATIC_PREFIXES = ('assets/',)
STATIC_TYPES = {'.css': 'text/css; charset=utf-8', '.js': 'text/javascript; charset=utf-8',
                '.json': 'application/json; charset=utf-8', '.md': 'text/markdown; charset=utf-8',
                '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.svg': 'image/svg+xml',
                '.webp': 'image/webp', '.ico': 'image/x-icon', '.woff2': 'font/woff2'}
LOGIN_PAGE = """<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Verwaltung · Anmeldung</title>
<style>
:root{color-scheme:dark}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0c1727;
color:#edf4fc;font:16px/1.5 system-ui,sans-serif}main{width:min(360px,92vw);padding:26px;border:1px solid #354963;
border-radius:16px;background:#14243a}h1{font-size:1.3rem;margin:0 0 18px}label{display:block;margin:14px 0 6px}
input{box-sizing:border-box;width:100%;padding:10px;border:1px solid #58718e;border-radius:9px;background:#0c1b2e;
color:#f5f9ff;font:inherit}button{width:100%;margin-top:20px;padding:11px;border:0;border-radius:9px;background:#65cde5;
color:#082238;font-weight:700;cursor:pointer}button:disabled{opacity:.55;cursor:wait}#status{margin:14px 0 0;color:#ffb5b5;
min-height:1.5em}#status.ok{color:#aaf2c6}
</style></head><body><main><h1>Anmeldung</h1>
<form id="login"><label for="username">Benutzer</label>
<input id="username" name="username" autocomplete="username" required autofocus>
<label for="password">Passwort</label>
<input id="password" name="password" type="password" autocomplete="current-password" required>
<button type="submit">Anmelden</button></form>
<p id="status" role="status"></p></main>
<script>
"use strict";
const form=document.getElementById("login"),status=document.getElementById("status");
form.addEventListener("submit",async event=>{
 event.preventDefault();
 const button=form.querySelector("button");
 button.disabled=true;status.className="";status.textContent="Anmeldung läuft …";
 try{
  const response=await fetch("/admin/api/login",{method:"POST",headers:{"Content-Type":"application/json"},
   body:JSON.stringify({username:document.getElementById("username").value,password:document.getElementById("password").value})});
  if(!response.ok){status.textContent=response.status===429?"Zu viele Anmeldeversuche; später erneut versuchen.":
   "Anmeldung fehlgeschlagen (HTTP "+response.status+").";return}
  location.replace("/");
 }catch(error){status.textContent="Anmeldung fehlgeschlagen: "+error.message}
 finally{button.disabled=false}
});
</script></body></html>
"""


class AdminError(Exception):
    """Abgewiesene Anfrage. ``status`` geht in die Antwort, die Meldung ist generisch."""

    def __init__(self, status, message, headers=None):
        super().__init__(message)
        self.status, self.message, self.headers = int(status), message, dict(headers or {})


@dataclass(frozen=True)
class Session:
    token: str = field(repr=False)
    username: str
    csrf: str = field(repr=False)
    expires_at: float
    default_password: bool


class SessionStore:
    """Serverseitige Sitzungen im Arbeitsspeicher; gespeichert werden nur Kennwerte.

    Der Sitzungsschlüssel entsteht bei jedem Start aus ``secrets`` und wird nie aus den
    Zugangsdaten abgeleitet. Ein neuer Prozess kennt keine alten Sitzungen.
    """

    def __init__(self, lifetime=SESSION_LIFETIME, clock=None):
        self.lifetime, self.clock = int(lifetime), clock or time.monotonic
        self.key = secrets.token_bytes(32)
        self._sessions, self._lock = {}, threading.Lock()

    def _fingerprint(self, token):
        return hmac.new(self.key, str(token).encode('utf-8'), hashlib.sha256).hexdigest()

    def _drop_expired(self, now):
        for fingerprint, entry in list(self._sessions.items()):
            if entry.expires_at <= now:
                del self._sessions[fingerprint]

    def start(self, username, default_password=False):
        token, now = secrets.token_urlsafe(32), self.clock()
        session = Session(token, username, secrets.token_urlsafe(32), now + self.lifetime, default_password)
        with self._lock:
            self._drop_expired(now)
            self._sessions[self._fingerprint(token)] = session
        return session

    def rotate(self, session):
        """Erneuert die Sitzungs-ID und entwertet die bisherige (Anmeldung, Rechtewechsel)."""
        self.end(session)
        return self.start(session.username, session.default_password)

    def get(self, token):
        if not token:
            return None
        now = self.clock()
        with self._lock:
            self._drop_expired(now)
            session = self._sessions.get(self._fingerprint(token))
        return session if session and session.expires_at > now else None

    def end(self, session):
        with self._lock:
            self._sessions.pop(self._fingerprint(session.token), None)

    def clear(self):
        with self._lock:
            self._sessions.clear()

    def active(self):
        with self._lock:
            self._drop_expired(self.clock())
            return len(self._sessions)


class LoginLimiter:
    """Begrenzt Fehlversuche je Client; nach Ablauf des Zeitfensters ist wieder frei."""

    def __init__(self, limit=LOGIN_LIMIT, window=LOGIN_WINDOW, clock=None):
        self.limit, self.window, self.clock = int(limit), int(window), clock or time.monotonic
        self._failures, self._lock = {}, threading.Lock()

    def _recent(self, client, now):
        return [stamp for stamp in self._failures.get(client, ()) if stamp > now - self.window]

    def wait(self, client):
        """Verbleibende Sperre in Sekunden; 0 heißt frei."""
        now = self.clock()
        with self._lock:
            recent = self._recent(client, now)
            self._failures[client] = recent
            if len(recent) < self.limit:
                return 0
            return max(1, int(round(recent[0] + self.window - now)))

    def failure(self, client):
        now = self.clock()
        with self._lock:
            self._failures[client] = self._recent(client, now) + [now]

    def success(self, client):
        with self._lock:
            self._failures.pop(client, None)


@dataclass(frozen=True)
class Request:
    method: str
    path: str
    headers: dict
    body: bytes
    client: str
    secure: bool = False

    def header(self, name, default=''):
        return self.headers.get(name.lower(), default)

    def json(self):
        try:
            value = json.loads(self.body.decode('utf-8')) if self.body else {}
        except (UnicodeDecodeError, ValueError):
            raise AdminError(400, 'JSON erwartet') from None
        if not isinstance(value, dict):
            raise AdminError(400, 'JSON-Objekt erwartet')
        return value


@dataclass(frozen=True)
class Response:
    status: int = 200
    payload: object = None
    content_type: str = 'application/json; charset=utf-8'
    cookies: tuple = ()
    headers: dict = field(default_factory=dict)


def cookie_token(cookie_header):
    """Wert des Sitzungscookies aus einem Cookie-Kopf, oder '' wenn keiner passt."""
    try:
        parsed = SimpleCookie()
        parsed.load(cookie_header or '')
        return parsed[SESSION_COOKIE].value
    except (KeyError, ValueError):
        return ''


class AdminApp:
    """Anmeldung, Sitzung und CSRF; offen für weitere Routen der Verwaltung."""

    def __init__(self, credentials, sessions=None, limiter=None, secure_cookies=False,
                 config_path=None, site_root=None, page_path=None):
        self.credentials = credentials
        self.sessions = sessions or SessionStore()
        self.limiter = limiter or LoginLimiter()
        self.secure_cookies = bool(secure_cookies)
        self.config_path = Path(config_path) if config_path else CONFIG_PATH
        self.site_root = Path(site_root) if site_root else SITE_ROOT
        self.page_path = Path(page_path) if page_path else ADMIN_PAGE
        self.routes = {}
        self.allow_public_bind = False
        self.register('POST', '/admin/api/login', self.login, protected=False)
        self.register('POST', '/admin/api/logout', self.logout)
        self.register('GET', '/admin/api/session', self.describe)
        for path in PAGE_PATHS:
            self.register('GET', path, self.settings_page, protected=False)
        self.register('GET', '/config.json', self.read_config)
        self.register('GET', '/admin/api/config', self.read_config)
        self.register('PUT', '/admin/api/config', self.write_config)

    # --- Routen -------------------------------------------------------------
    def register(self, method, path, handler, protected=True):
        """Neue Route; ``protected`` verlangt Sitzung und bei Zustandsänderungen CSRF."""
        self.routes[(method.upper(), path)] = (handler, bool(protected))

    def dispatch(self, request):
        route = self.routes.get((request.method, request.path))
        if route is None:
            return self.static_file(request)
        handler, protected = route
        session = self.authenticate(request.header('cookie'))
        if protected:
            if session is None:
                raise AdminError(401, 'Bitte anmelden')
            if request.method not in SAFE_METHODS and not self.csrf_ok(session, request.header('x-csrf-token')):
                raise AdminError(403, 'CSRF-Prüfung fehlgeschlagen')
        return handler(request, session)

    def authenticate(self, cookie_header):
        return self.sessions.get(cookie_token(cookie_header))

    def csrf_ok(self, session, token):
        return bool(token) and hmac.compare_digest(str(token), session.csrf)

    # --- Anmeldung ----------------------------------------------------------
    def login(self, request, session=None):
        client, wait = request.client, self.limiter.wait(request.client)
        if wait:
            raise AdminError(429, 'Zu viele Anmeldeversuche; später erneut versuchen.',
                             {'Retry-After': str(min(wait, LOGIN_RETRY_AFTER))})
        body = request.json()
        username, secret = body.get('username'), body.get('password')
        if not isinstance(username, str) or not isinstance(secret, str):
            raise AdminError(400, 'Benutzername und Passwort erforderlich')
        if not verify_login(self.credentials, username, secret):
            self.limiter.failure(client)
            raise AdminError(401, 'Anmeldung fehlgeschlagen')
        self.limiter.success(client)
        created = self.sessions.rotate(session) if session is not None else \
            self.sessions.start(self.credentials.username, self.credentials.is_default_password)
        return Response(200, self.describe_session(created), cookies=(self.cookie(created, request.secure),))

    def logout(self, request, session):
        self.sessions.end(session)
        return Response(204, None, cookies=(self.cookie(None, request.secure),))

    def describe(self, request, session):
        return Response(200, self.describe_session(session))

    def describe_session(self, session):
        return {'username': session.username, 'csrf': session.csrf,
                'default_password': session.default_password, 'expires_in': self.sessions.lifetime}

    # --- Konfigurationsseite und Konfig-API ---------------------------------
    def settings_page(self, request, session=None):
        """Konfigurationsseite nur mit gültiger Sitzung, sonst die Anmeldeseite."""
        if session is None:
            return Response(200, LOGIN_PAGE.encode('utf-8'), 'text/html; charset=utf-8',
                            headers={'Content-Security-Policy': LOGIN_CSP})
        try:
            page = self.page_path.read_text(encoding='utf-8')
        except OSError:
            raise AdminError(503, 'Verwaltungsseite fehlt') from None
        page = inject_csrf(page, session.csrf)
        return Response(200, page.encode('utf-8'), 'text/html; charset=utf-8',
                        headers={'Content-Security-Policy': PAGE_CSP})

    def read_config(self, request, session):
        try:
            return Response(200, json.loads(self.config_path.read_text(encoding='utf-8')))
        except (OSError, ValueError):
            raise AdminError(503, 'Konfiguration nicht lesbar') from None

    def write_config(self, request, session):
        """Konfiguration prüfen und atomar ersetzen; Fehler lassen die Datei unverändert."""
        config = request.json()
        try:
            validate_config(config)
        except ImportError:
            raise AdminError(503, 'Konfigurationsprüfung nicht verfügbar') from None
        except ValueError as error:
            raise AdminError(400, 'Ungültige Konfiguration: ' + str(error)) from None
        try:
            self.save_config(config)
        except OSError:
            raise AdminError(503, 'Konfiguration nicht speicherbar') from None
        return Response(200, {'saved': True})

    def save_config(self, config):
        target = self.config_path
        target.parent.mkdir(parents=True, exist_ok=True)
        try:
            mode = target.stat().st_mode & 0o777
        except OSError:
            mode = 0o600
        data = (json.dumps(config, ensure_ascii=False, indent=2) + '\n').encode('utf-8')
        handle, temp = tempfile.mkstemp(prefix=target.name + '.', suffix='.tmp', dir=str(target.parent))
        try:
            with os.fdopen(handle, 'wb') as stream:
                stream.write(data)
                stream.flush()
                os.fsync(stream.fileno())
            os.chmod(temp, mode)
            os.replace(temp, target)
        except BaseException:
            Path(temp).unlink(missing_ok=True)
            raise

    def static_file(self, request):
        """Begleitdateien der Seite aus der öffentlichen Ausgabe, nur nach Anmeldung."""
        if request.method not in SAFE_METHODS:
            raise AdminError(404, 'Nicht gefunden')
        relative = request.path.lstrip('/')
        if relative not in STATIC_FILES and not relative.startswith(STATIC_PREFIXES):
            raise AdminError(404, 'Nicht gefunden')
        if self.authenticate(request.header('cookie')) is None:
            raise AdminError(401, 'Bitte anmelden')
        root = self.site_root.resolve()
        candidate = root
        for part in Path(relative).parts:
            candidate = candidate / part
            if part in ('..', '.') or candidate.is_symlink():
                raise AdminError(404, 'Nicht gefunden')
        try:
            resolved = candidate.resolve(strict=True)
        except (OSError, RuntimeError):
            raise AdminError(404, 'Nicht gefunden') from None
        content_type = STATIC_TYPES.get(resolved.suffix.lower())
        if content_type is None or not resolved.is_file() or not resolved.is_relative_to(root):
            raise AdminError(404, 'Nicht gefunden')
        return Response(200, resolved.read_bytes(), content_type)

    # --- Listener -----------------------------------------------------------
    def build(self, port, bind='127.0.0.1', tls_context=None):
        """Gebundener Listener für diese App (Einzelheiten ``build_server``)."""
        return build_server(self, port, bind=bind, tls_context=tls_context)

    # --- Cookies ------------------------------------------------------------
    def cookie(self, session, secure=False):
        parts = [SESSION_COOKIE + '=' + (session.token if session else ''), 'Path=/', 'HttpOnly', 'SameSite=Strict',
                 'Max-Age=' + (str(self.sessions.lifetime) if session else '0')]
        if secure or self.secure_cookies:
            parts.append('Secure')
        return '; '.join(parts)


def inject_csrf(page, token):
    """CSRF-Token der Sitzung in die Seite geben, damit sie im Dienst speichern kann."""
    meta = '<meta name="pnh-csrf" content="' + html.escape(str(token), quote=True) + '">'
    return page.replace('</head>', meta + '</head>', 1) if '</head>' in page else meta + page


def validate_config(config):
    """Konfigurationsprüfung erst beim Speichern laden; ohne ``jsonschema`` bleibt das Speichern zu."""
    try:
        from .validate_config import validate_config as check
    except ImportError:
        from validate_config import validate_config as check
    check(config)


def app_from_environment(environ=None, **kwargs):
    """Verwaltung mit den Zugangsdaten aus der Laufzeitumgebung (``admin_auth.py``)."""
    return AdminApp(load_admin_credentials(environ), **kwargs)


class AdminRequestHandler(BaseHTTPRequestHandler):
    server_version = 'PNHAdmin'
    sys_version = ''
    timeout = 15

    def log_message(self, *args):
        """Keine Zugriffsdaten in der Konsole; der Dienst führt sein eigenes Protokoll."""

    def do_GET(self):
        self.handle_request('GET')

    def do_HEAD(self):
        self.handle_request('HEAD')

    def do_POST(self):
        self.handle_request('POST')

    def do_PUT(self):
        self.handle_request('PUT')

    def do_DELETE(self):
        self.handle_request('DELETE')

    def handle_request(self, method):
        try:
            request = self.build_request('GET' if method == 'HEAD' else method)
            self.guard(request)
            response = self.server.app.dispatch(request)
        except AdminError as error:
            response = Response(error.status, {'error': error.message}, headers=error.headers)
        except (ValueError, KeyError, TypeError):
            response = Response(400, {'error': 'Ungültige Anfrage'})
        except Exception:  # der Listener muss weiterlaufen
            response = Response(503, {'error': 'Verwaltung vorübergehend nicht verfügbar'})
        self.reply(response, method)

    def build_request(self, method):
        length = self.headers.get('Content-Length', '0')
        try:
            size = int(length or 0)
        except ValueError:
            raise AdminError(400, 'Ungültige Anfragegröße') from None
        if size < 0 or size > MAX_BODY:
            raise AdminError(413, 'Anfrage zu groß')
        if size and not self.headers.get('Content-Type', '').lower().startswith('application/json'):
            raise AdminError(415, 'JSON erforderlich')
        split = urlsplit(self.path)
        return Request(method, split.path, {key.lower(): value for key, value in self.headers.items()},
                       self.rfile.read(size) if size else b'', self.client_address[0], bool(self.server.tls))

    def guard(self, request):
        """Wehrt fremde Host-Köpfe (DNS-Rebinding) und fremde Ursprünge ab."""
        host = request.header('host')
        if not self.server.host_allowed(host):
            raise AdminError(403, 'Ungültiger Host')
        if request.method in SAFE_METHODS:
            return
        expected = ('https://' if request.secure else 'http://') + host
        if request.header('origin') != expected:
            raise AdminError(403, 'Ungültiger Ursprung')

    def reply(self, response, method='GET'):
        raw = b''
        if response.payload is not None:
            raw = response.payload if isinstance(response.payload, bytes) else \
                json.dumps(response.payload, ensure_ascii=False).encode('utf-8')
        self.send_response(response.status)
        headers = dict(SECURITY_HEADERS, **response.headers)
        self.send_header('Content-Type', response.content_type)
        self.send_header('Content-Length', str(len(raw)))
        for name, value in headers.items():
            self.send_header(name, value)
        for cookie in response.cookies:
            self.send_header('Set-Cookie', cookie)
        self.end_headers()
        if method != 'HEAD' and raw:
            self.wfile.write(raw)


class AdminServer(ThreadingHTTPServer):
    daemon_threads = True

    def __init__(self, address, app, tls_context=None):
        host, port = address
        if host not in LOOPBACK and not app.allow_public_bind:
            raise ValueError('Verwaltung nur an Loopback binden; öffentlich nur mit allow_public_bind und TLS')
        if host not in LOOPBACK and tls_context is None:
            raise ValueError('Verwaltung nur mit TLS öffentlich binden; ohne Zertifikat gibt es keinen HTTP-Ersatz')
        if app.credentials.is_default_password and (host not in LOOPBACK or tls_context is not None):
            raise ValueError('Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; '
                             'ADMIN_PASSWORD_HASH setzen')
        self.app, self.tls = app, tls_context is not None
        super().__init__((host, port), AdminRequestHandler)
        if tls_context is not None:
            self.socket = tls_context.wrap_socket(self.socket, server_side=True)
        bound = self.server_address[1]
        self.allowed_hosts = {'127.0.0.1:' + str(bound), 'localhost:' + str(bound), '[::1]:' + str(bound)}
        if host not in WILDCARD:
            self.allowed_hosts.add(host + ':' + str(bound))
        self.any_host = host in WILDCARD

    def host_allowed(self, host):
        if not host:
            return False
        if self.any_host:
            return host.rsplit(':', 1)[-1] == str(self.server_address[1])
        return host in self.allowed_hosts


def build_server(app, port, bind='127.0.0.1', tls_context=None):
    """Gebundener (noch nicht dienender) Verwaltungsserver; Port 0 wählt einen freien Port.

    ``tls_context`` kommt aus ``scripts/tls_certs.py``; mit TLS verlangt der Listener
    eigene Zugangsdaten (``ADMIN_PASSWORD_HASH``) und setzt ``Secure``-Cookies.
    """
    port = int(port)
    if not 0 <= port <= 65535:
        raise ValueError('Verwaltungsport muss 0..65535 sein')
    return AdminServer((bind, port), app, tls_context=tls_context)


def main(argv=None):
    parser = argparse.ArgumentParser(description='Verwaltung des Dienstes mit Anmeldung; Test und Handbetrieb.')
    parser.add_argument('--port', type=int, default=8444)
    parser.add_argument('--bind', default='127.0.0.1')
    args = parser.parse_args(argv)
    try:
        app = app_from_environment()
    except AdminConfigError as error:
        print('Fehler: ' + str(error) + '.', file=sys.stderr)
        return 1
    with build_server(app, args.port, args.bind) as server:
        print('Verwaltung: http://' + args.bind + ':' + str(server.server_address[1]), flush=True)
        if app.credentials.is_default_password:
            print('Achtung: Standardzugang admin/admin aktiv; ADMIN_PASSWORD_HASH setzen.', file=sys.stderr, flush=True)
        try:
            server.serve_forever()
        except KeyboardInterrupt:
            pass
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
