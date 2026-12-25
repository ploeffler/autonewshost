"""Admin-Zugang über Laufzeitvariablen (Issue #60, T188; Coding-Queue #70, Q10).

Die Bibliothek liest die Zugangsdaten aus der Laufzeitumgebung und prüft Anmeldungen.
Sie startet keinen Dienst; die Einbindung in die Konfigurationsseite ist Q14/Q21.

  ADMIN_USER           Benutzername. Nicht gesetzt: „admin“.
  ADMIN_PASSWORD_HASH  Argon2id-Hash im PHC-Format. Nicht gesetzt: Hash des Standardpassworts „admin“.

Regeln:
- Ein explizit gesetzter, aber leerer Wert ist ein Konfigurationsfehler.
- Ein ungültiger Hash ist ein Konfigurationsfehler. Es gibt keinen Rückfall auf admin/admin.
- Ohne ADMIN_PASSWORD_HASH gilt der Standardzugang admin/admin. Das ist eine Produktvorgabe
  und wird als `is_default_password` gekennzeichnet, damit das Setup es anzeigen kann.
- Hash und Passwort werden weder ausgegeben noch geloggt; die Repräsentation verbirgt den Hash.
"""
from collections.abc import Mapping
from dataclasses import dataclass, field
import hmac
import os
import re

from argon2 import PasswordHasher
from argon2.exceptions import InvalidHashError, VerificationError, VerifyMismatchError

USER_VARIABLE = 'ADMIN_USER'
HASH_VARIABLE = 'ADMIN_PASSWORD_HASH'
DEFAULT_USER = 'admin'
DEFAULT_PASSWORD = 'admin'
# Mindestlänge für selbst gesetzte Passwörter (Entscheidung Peter, 25.12.2026). Der Standard „admin“
# ist eine Produktvorgabe und wird nicht über make_password_hash erzeugt.
MIN_PASSWORD_LENGTH = 8
# Argon2id mit den Standardparametern von argon2-cffi, Passwort „admin“. Test: tests/test_admin_auth.py.
DEFAULT_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=3,p=4$J/TWw/yeZL6i1T9WwDHbSg$KonC9ffRak8Sgei+U49tX/92IaGJFEwLnp3+5UdvIzs'

_PHC_ARGON2ID = re.compile(r'\$argon2id\$v=19\$m=[0-9]+,t=[0-9]+,p=[0-9]+\$[A-Za-z0-9+/]+\$[A-Za-z0-9+/]+')
_hasher = PasswordHasher()


class AdminConfigError(ValueError):
    """Konfigurationsfehler. Die Meldung nennt die Variable, nie deren Wert."""


@dataclass(frozen=True)
class AdminCredentials:
    username: str
    password_hash: str = field(repr=False)
    is_default_password: bool


def is_valid_hash(value):
    """True nur für einen Argon2id-Hash im PHC-Format, den argon2-cffi lesen kann."""
    if not isinstance(value, str) or not _PHC_ARGON2ID.fullmatch(value):
        return False
    try:
        _hasher.check_needs_rehash(value)
    except InvalidHashError:
        return False
    return True


def _explicit(environ, name, default):
    if name not in environ:
        return default
    value = environ[name]
    if not value or not value.strip():
        raise AdminConfigError(name + ' ist gesetzt, aber leer')
    return value


def load_admin_credentials(environ=None):
    environ = os.environ if environ is None else environ
    username = _explicit(environ, USER_VARIABLE, DEFAULT_USER)
    if HASH_VARIABLE not in environ:
        return AdminCredentials(username, DEFAULT_PASSWORD_HASH, True)
    password_hash = _explicit(environ, HASH_VARIABLE, None)
    if not is_valid_hash(password_hash):
        raise AdminConfigError(HASH_VARIABLE + ' ist kein gültiger Argon2id-Hash im PHC-Format')
    return AdminCredentials(username, password_hash, False)


def verify_login(credentials, username, password):
    """Prüft beide Teile immer vollständig, damit die Antwortzeit keinen Benutzernamen verrät."""
    user_ok = hmac.compare_digest(str(username).encode('utf-8'), credentials.username.encode('utf-8'))
    try:
        password_ok = _hasher.verify(credentials.password_hash, str(password))
    except (VerifyMismatchError, VerificationError, InvalidHashError):
        password_ok = False
    return bool(user_ok and password_ok)


def make_password_hash(password):
    """Erzeugt einen Argon2id-Hash für ADMIN_PASSWORD_HASH.

    Leere und zu kurze Passwörter (unter MIN_PASSWORD_LENGTH Zeichen) werden abgelehnt.
    """
    if not isinstance(password, str) or not password:
        raise ValueError('Passwort ist leer')
    if len(password) < MIN_PASSWORD_LENGTH:
        raise ValueError('Passwort ist kürzer als ' + str(MIN_PASSWORD_LENGTH) + ' Zeichen')
    return _hasher.hash(password)
