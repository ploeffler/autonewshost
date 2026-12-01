#!/usr/bin/env python3
"""Trockenlauf-Schalter für die Sendungs-Workflows (Issue #52).

Im Trockenlauf läuft die Produktion wie gewohnt, aber nichts wird
veröffentlicht oder dauerhaft geschrieben: kein Telegram, kein Pages-Deploy,
keine Medienablage im Release, kein Commit oder Push auf ``main`` und keine
Feed-Meldungen. Das Ergebnis landet nur als Workflow-Artefakt.

Der Schalter ist die Umgebungsvariable ``TROCKENLAUF`` (``true``/``1``/``ja``).
Die Workflows setzen sie aus der ``workflow_dispatch``-Eingabe ``trockenlauf``
oder der Repository-Variable ``SENDUNG_TROCKENLAUF``. Die Skripte mit
Veröffentlichungswirkung prüfen den Schalter zusätzlich selbst, damit ein
vergessenes ``if:`` im Workflow nichts versendet.

Aufruf im Workflow:
    python3 scripts/trockenlauf.py --status
    python3 scripts/trockenlauf.py --zusammenfassung "Telegram" "Pages-Deploy"
"""
import argparse
import os
import sys

ENV = 'TROCKENLAUF'
_WAHR = {'1', 'true', 'ja', 'yes', 'on'}


def aktiv(environ=None):
    """True, wenn der Trockenlauf eingeschaltet ist."""
    environ = os.environ if environ is None else environ
    return str(environ.get(ENV, '')).strip().lower() in _WAHR


def _summary(zeilen, environ):
    pfad = environ.get('GITHUB_STEP_SUMMARY')
    if pfad:
        with open(pfad, 'a', encoding='utf-8') as handle:
            handle.write('\n'.join(zeilen) + '\n')


def ueberspringen(schritt, environ=None):
    """Meldet einen übersprungenen Schritt und gibt True zurück, wenn der Trockenlauf aktiv ist."""
    environ = os.environ if environ is None else environ
    if not aktiv(environ):
        return False
    print(f'Trockenlauf: {schritt} übersprungen (nichts veröffentlicht).')
    _summary([f'- {schritt}: übersprungen wegen Trockenlauf'], environ)
    return True


def main(argv=None, environ=None):
    environ = os.environ if environ is None else environ
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    gruppe = parser.add_mutually_exclusive_group(required=True)
    gruppe.add_argument('--status', action='store_true', help='Zustand ausgeben (Exit 0)')
    gruppe.add_argument('--zusammenfassung', nargs='+', metavar='SCHRITT',
                        help='Übersprungene Schritte in die Job-Zusammenfassung schreiben')
    args = parser.parse_args(argv)
    if args.status:
        zustand = 'an' if aktiv(environ) else 'aus'
        print(f'Trockenlauf: {zustand}')
        if aktiv(environ):
            _summary(['## Trockenlauf', '',
                      'Dieser Lauf veröffentlicht nichts. Das Ergebnis liegt als Workflow-Artefakt vor.', ''],
                     environ)
        return 0
    if aktiv(environ):
        for schritt in args.zusammenfassung:
            ueberspringen(schritt, environ)
    return 0


if __name__ == '__main__':
    sys.exit(main())
