import os
from pathlib import Path
import subprocess
import sys
import unittest

from scripts.admin_auth import (
    AdminConfigError, DEFAULT_PASSWORD, DEFAULT_PASSWORD_HASH, DEFAULT_USER, HASH_VARIABLE,
    USER_VARIABLE, is_valid_hash, load_admin_credentials, make_password_hash, verify_login,
)

ROOT = Path(__file__).resolve().parent.parent
GOOD_HASH = make_password_hash('geheimes Passwort')


class DefaultAccessTests(unittest.TestCase):
    def test_without_variables_admin_admin_works(self):
        credentials = load_admin_credentials({})
        self.assertEqual(credentials.username, DEFAULT_USER)
        self.assertTrue(credentials.is_default_password)
        self.assertTrue(verify_login(credentials, 'admin', 'admin'))

    def test_shipped_default_hash_matches_default_password(self):
        self.assertTrue(is_valid_hash(DEFAULT_PASSWORD_HASH))
        self.assertTrue(verify_login(load_admin_credentials({}), DEFAULT_USER, DEFAULT_PASSWORD))
        self.assertFalse(verify_login(load_admin_credentials({}), DEFAULT_USER, 'admin2'))

    def test_wrong_user_or_password_is_refused(self):
        credentials = load_admin_credentials({})
        self.assertFalse(verify_login(credentials, 'root', 'admin'))
        self.assertFalse(verify_login(credentials, 'admin', ''))
        self.assertFalse(verify_login(credentials, 'admin', 'Admin'))


class ConfiguredAccessTests(unittest.TestCase):
    def test_only_configured_access_works_when_hash_is_set(self):
        credentials = load_admin_credentials({USER_VARIABLE: 'redaktion', HASH_VARIABLE: GOOD_HASH})
        self.assertFalse(credentials.is_default_password)
        self.assertTrue(verify_login(credentials, 'redaktion', 'geheimes Passwort'))
        self.assertFalse(verify_login(credentials, 'redaktion', 'admin'))
        self.assertFalse(verify_login(credentials, 'admin', 'admin'))
        self.assertFalse(verify_login(credentials, 'admin', 'geheimes Passwort'))

    def test_user_defaults_to_admin_when_only_hash_is_set(self):
        credentials = load_admin_credentials({HASH_VARIABLE: GOOD_HASH})
        self.assertEqual(credentials.username, 'admin')
        self.assertTrue(verify_login(credentials, 'admin', 'geheimes Passwort'))
        self.assertFalse(verify_login(credentials, 'admin', 'admin'))

    def test_hash_never_appears_in_representation(self):
        credentials = load_admin_credentials({HASH_VARIABLE: GOOD_HASH})
        self.assertNotIn(GOOD_HASH, repr(credentials))


class ConfigurationErrorTests(unittest.TestCase):
    def test_explicit_empty_values_are_refused(self):
        for environ in ({USER_VARIABLE: ''}, {USER_VARIABLE: '   '},
                        {HASH_VARIABLE: ''}, {HASH_VARIABLE: ' '}):
            with self.subTest(environ=environ), self.assertRaises(AdminConfigError):
                load_admin_credentials(environ)

    def test_invalid_hash_is_refused_without_fallback(self):
        bad_values = ['klartext', '$argon2i$v=19$m=65536,t=3,p=4$c2FsdA$aGFzaA',
                      '$argon2id$garbage', '$2b$12$abcdefghijklmnopqrstuvwxyzabcdefghijklmnopqrstuvwxyz',
                      'admin']
        for value in bad_values:
            with self.subTest(value=value[:12]), self.assertRaises(AdminConfigError) as ctx:
                load_admin_credentials({HASH_VARIABLE: value})
            self.assertNotIn(value, str(ctx.exception))

    def test_error_message_names_variable_not_value(self):
        with self.assertRaises(AdminConfigError) as ctx:
            load_admin_credentials({USER_VARIABLE: ''})
        self.assertIn(USER_VARIABLE, str(ctx.exception))


class HashTests(unittest.TestCase):
    def test_hash_is_argon2id_phc_and_verifies(self):
        self.assertTrue(GOOD_HASH.startswith('$argon2id$v=19$'))
        self.assertTrue(is_valid_hash(GOOD_HASH))
        self.assertTrue(verify_login(load_admin_credentials({HASH_VARIABLE: GOOD_HASH}), 'admin', 'geheimes Passwort'))

    def test_empty_password_is_refused(self):
        with self.assertRaises(ValueError):
            make_password_hash('')

    def test_password_shorter_than_eight_characters_is_refused(self):
        with self.assertRaises(ValueError):
            make_password_hash('1234567')
        with self.assertRaises(ValueError):
            make_password_hash('admin')

    def test_password_of_eight_characters_is_accepted(self):
        hashed = make_password_hash('12345678')
        self.assertTrue(verify_login(load_admin_credentials({HASH_VARIABLE: hashed}), 'admin', '12345678'))

    def test_wrong_password_for_hash_is_refused(self):
        self.assertFalse(verify_login(load_admin_credentials({HASH_VARIABLE: GOOD_HASH}), 'admin', 'x'))


class CliTests(unittest.TestCase):
    def run_cli(self, stdin_text):
        return subprocess.run([sys.executable, str(ROOT / 'scripts' / 'admin_hash.py')], input=stdin_text,
                              capture_output=True, text=True, timeout=120, env=dict(os.environ))

    def test_cli_prints_verifiable_hash_from_stdin(self):
        result = self.run_cli('cli-passwort\n')
        self.assertEqual(result.returncode, 0, result.stderr)
        produced = result.stdout.strip()
        self.assertTrue(is_valid_hash(produced))
        self.assertTrue(verify_login(load_admin_credentials({HASH_VARIABLE: produced}), 'admin', 'cli-passwort'))

    def test_cli_refuses_empty_input(self):
        result = self.run_cli('\n')
        self.assertEqual(result.returncode, 1)
        self.assertEqual(result.stdout, '')

    def test_cli_refuses_password_shorter_than_eight_characters(self):
        result = self.run_cli('kurz\n')
        self.assertEqual(result.returncode, 1)
        self.assertEqual(result.stdout, '')
        self.assertIn('8 Zeichen', result.stderr)
        self.assertNotIn('kurz', result.stderr)


if __name__ == '__main__':
    unittest.main()
