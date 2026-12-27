#!/usr/bin/env python3
"""Erzeugt den Wert für ADMIN_PASSWORD_HASH (Argon2id, PHC-Format). Coding-Queue #70, Q10.

  python3 scripts/admin_hash.py
      Passwort verdeckt eingeben, zweimal zur Kontrolle.
  printf '%s\\n' "$PASSWORT" | python3 scripts/admin_hash.py
      Ohne Terminal wird die erste Zeile der Standardeingabe gelesen.

Der Hash geht auf die Standardausgabe, Hinweise auf die Fehlerausgabe. Das Passwort
steht nie in den Kommandozeilenargumenten.
"""
import argparse
import getpass
import sys

from admin_auth import make_password_hash


def read_password():
    if not sys.stdin.isatty():
        return sys.stdin.readline().rstrip('\r\n')
    first = getpass.getpass('Neues Admin-Passwort: ', stream=sys.stderr)
    second = getpass.getpass('Passwort wiederholen: ', stream=sys.stderr)
    if first != second:
        print('Fehler: Die Eingaben stimmen nicht überein.', file=sys.stderr)
        return None
    return first


def main(argv=None):
    parser = argparse.ArgumentParser(description='Argon2id-Hash für ADMIN_PASSWORD_HASH erzeugen.')
    parser.parse_args(argv)
    password = read_password()
    if not password:
        print('Fehler: Kein Passwort eingegeben (leer oder Eingaben verschieden).', file=sys.stderr)
        return 1
    try:
        hashed = make_password_hash(password)
    except ValueError as error:
        print('Fehler: ' + str(error) + '.', file=sys.stderr)
        return 1
    print(hashed)
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
