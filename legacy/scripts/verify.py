#!/usr/bin/env python3
"""Prüfbericht vor dem Pull Request (Coding-Queue #70, Q1; Regeln: docs/guide/arbeitsregeln.md).

Führt die Prüfungen aus START.md, „Arbeitsablauf“, nacheinander aus und bricht
beim ersten harten Fehler ab; die folgenden Schritte stehen dann als
„nicht ausgeführt“ im Bericht:

  1. scripts/check_repository.py --no-tests (Syntax, Secret-Suche, lokale Links)
  2. scripts/security_checks.py --pinning --outputs docs/
  3. scripts/validate_config.py config.example.json config.shows.example.json
  4. Secret-Muster in den hinzugefügten Zeilen gegenüber der Basis (Vorgabe origin/main)
     und in neuen, noch nicht versionierten Dateien; gemeldet werden nur Muster und
     Fundstelle, nie der Wert
  5. git diff --check gegenüber der Basis (Leerzeichenfehler, Konfliktmarker)
  6. Tests (scripts/run_tests.py) nur mit --tests, sonst „übersprungen“

  python3 scripts/verify.py                      # Bericht auf der Konsole
  python3 scripts/verify.py --tests              # zusätzlich die ganze Testsuite
  python3 scripts/verify.py --out pruefbericht.txt
  python3 scripts/verify.py --base origin/main   # Basis für die Schritte 4 und 5

Gesamturteil „bereit für PR“, wenn kein Schritt „nicht bestanden“ ist; sonst
„nicht bereit“ (Rückgabewert 1). Den vollständigen Bericht in den PR unter
„Belege“ übernehmen. Das Skript startet keine Workflows und braucht kein Netz.
"""
import argparse
import datetime as dt
import re
import subprocess
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / 'scripts'))
from security_checks import PATTERNS, environment_secrets  # noqa: E402

BESTANDEN = 'bestanden'
NICHT_BESTANDEN = 'nicht bestanden'
UEBERSPRUNGEN = 'übersprungen'
NICHT_AUSGEFUEHRT = 'nicht ausgeführt'

# Bezeichnungen zu security_checks.PATTERNS (gleiche Reihenfolge).
PATTERN_NAMES = (
    'Token oder API-Schlüssel',
    'privater Schlüssel',
    'Zugangsdaten in einer URL',
    'Token oder Passwort als URL-Parameter',
    'Zugangsdaten als Schlüssel-Wert-Paar',
)
TAIL = 25  # so viele letzte Ausgabezeilen bei einem Fehler


def pattern_name(index):
    return PATTERN_NAMES[index] if index < len(PATTERN_NAMES) else f'Secret-Muster {index + 1}'


def git(*args):
    return subprocess.run(['git', *args], cwd=ROOT, capture_output=True, text=True)


def added_lines(diff):
    """Hinzugefügte Zeilen aus einem Unified-Diff (git diff -U0) als (Datei, Zeile, Text)."""
    path, line = None, 0
    for raw in diff.splitlines():
        if raw.startswith('+++ '):
            target = raw[4:]
            path = None if target == '/dev/null' else re.sub(r'^b/', '', target)
        elif raw.startswith('@@'):
            m = re.match(r'@@ -\S+ \+(\d+)', raw)
            line = int(m.group(1)) if m else 0
        elif raw.startswith('+') and path is not None:
            yield path, line, raw[1:]
            line += 1


def scan_lines(lines, patterns=PATTERNS, values=()):
    """Fundstellen als Text „Datei:Zeile: Muster“ – ohne den gefundenen Wert."""
    findings = []
    for path, number, text in lines:
        for index, pattern in enumerate(patterns):
            if pattern.search(text):
                findings.append(f'{path}:{number}: {pattern_name(index)}')
        if any(value and value in text for value in values):
            findings.append(f'{path}:{number}: Wert einer geheimen Umgebungsvariable')
    return findings


def resolve_base(base):
    """Merge-Base zwischen Basis und HEAD; ohne gemeinsame Geschichte die Basis selbst."""
    if git('rev-parse', '--verify', '--quiet', base + '^{commit}').returncode:
        return None
    merge_base = git('merge-base', base, 'HEAD')
    return merge_base.stdout.strip() if merge_base.returncode == 0 else base


def untracked_lines():
    names = git('ls-files', '--others', '--exclude-standard', '-z').stdout.split('\0')
    for name in filter(None, names):
        path = ROOT / name
        if not path.is_file() or path.stat().st_size > 2_000_000:
            continue
        try:
            text = path.read_text(encoding='utf-8')
        except UnicodeDecodeError:
            continue
        for number, line in enumerate(text.splitlines(), 1):
            yield name, number, line


def step_secret_diff(base):
    commit = resolve_base(base)
    if commit is None:
        return NICHT_BESTANDEN, f'Basis {base} nicht gefunden (z. B. git fetch --depth=50 origin main)'
    diff = git('diff', '-U0', '--no-color', '--no-ext-diff', commit)
    if diff.returncode:
        return NICHT_BESTANDEN, diff.stderr.strip()
    lines = list(added_lines(diff.stdout)) + list(untracked_lines())
    findings = scan_lines(lines, values=environment_secrets())
    if findings:
        return NICHT_BESTANDEN, '\n'.join(findings)
    return BESTANDEN, f'{len(lines)} hinzugefügte Zeilen gegenüber {base} geprüft, keine Secret-Muster'


def step_diff_check(base):
    commit = resolve_base(base)
    if commit is None:
        return NICHT_BESTANDEN, f'Basis {base} nicht gefunden'
    check = git('diff', '--check', '--no-color', commit)
    if check.returncode:
        return NICHT_BESTANDEN, (check.stdout + check.stderr).strip()
    return BESTANDEN, f'keine Leerzeichenfehler oder Konfliktmarker gegenüber {base}'


def command_step(*args, summary=None):
    """Skript ausführen; bei Erfolg die Zeile, die zu ``summary`` passt, sonst die letzte."""
    def run():
        r = subprocess.run([sys.executable, *args], cwd=ROOT, capture_output=True, text=True)
        output = (r.stdout + r.stderr).strip()
        lines = output.splitlines()
        if r.returncode == 0:
            matches = [line for line in lines if summary and re.search(summary, line)]
            return BESTANDEN, (matches or lines or ['ohne Ausgabe'])[-1]
        return NICHT_BESTANDEN, '\n'.join(lines[-TAIL:]) or f'Rückgabewert {r.returncode}'
    return run


def steps(base, tests):
    """Liste der Schritte als (Name, Funktion oder None = übersprungen)."""
    return [
        ('check_repository.py --no-tests', command_step('scripts/check_repository.py', '--no-tests')),
        ('security_checks.py --pinning --outputs docs/',
         command_step('scripts/security_checks.py', '--pinning', '--outputs', 'docs/')),
        ('validate_config.py config.example.json config.shows.example.json',
         command_step('scripts/validate_config.py', 'config.example.json', 'config.shows.example.json')),
        (f'Secret-Muster in hinzugefügten Zeilen (gegenüber {base})', lambda: step_secret_diff(base)),
        (f'git diff --check (gegenüber {base})', lambda: step_diff_check(base)),
        ('Tests (run_tests.py)', command_step('scripts/run_tests.py', summary=r'^\d+ Tests in ') if tests else None),
    ]


def run_steps(plan, clock=time.monotonic):
    """Führt die Schritte aus; nach dem ersten „nicht bestanden“ wird nichts mehr ausgeführt."""
    results, stopped = [], False
    for name, action in plan:
        if stopped:
            results.append((name, NICHT_AUSGEFUEHRT, 'Abbruch nach vorherigem Fehler', 0.0))
            continue
        if action is None:
            results.append((name, UEBERSPRUNGEN, 'nur mit --tests', 0.0))
            continue
        start = clock()
        try:
            status, detail = action()
        except Exception as exc:  # Fehler im Prüfschritt selbst zählt als nicht bestanden
            status, detail = NICHT_BESTANDEN, f'{type(exc).__name__}: {exc}'
        results.append((name, status, detail, clock() - start))
        stopped = status == NICHT_BESTANDEN
    return results


def verdict(results):
    return 'nicht bereit' if any(status == NICHT_BESTANDEN for _, status, _, _ in results) else 'bereit für PR'


def report(results, header=()):
    lines = ['Prüfbericht (scripts/verify.py)', *header, '']
    for number, (name, status, detail, seconds) in enumerate(results, 1):
        took = f' ({seconds:.1f} s)' if seconds else ''
        lines.append(f'{number}. {name}: {status}{took}')
        lines.extend('   ' + part for part in str(detail).splitlines())
    lines += ['', f'Gesamturteil: {verdict(results)}']
    return '\n'.join(lines) + '\n'


def header(base):
    head = git('rev-parse', '--short', 'HEAD').stdout.strip() or 'unbekannt'
    branch = git('branch', '--show-current').stdout.strip() or '(kein Branch)'
    dirty = ' (mit nicht committeten Änderungen)' if git('status', '--porcelain').stdout.strip() else ''
    now = dt.datetime.now(dt.timezone.utc).strftime('%Y-%m-%d %H:%M UTC')
    return [f'Branch: {branch} · Commit: {head}{dirty} · Basis: {base} · {now}']


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--tests', action='store_true', help='zusätzlich scripts/run_tests.py ausführen')
    ap.add_argument('--base', default='origin/main', help='Vergleichsbasis für Schritt 4 und 5 (Vorgabe: origin/main)')
    ap.add_argument('--out', type=Path, help='Bericht zusätzlich in diese Datei schreiben')
    a = ap.parse_args(argv)
    results = run_steps(steps(a.base, a.tests))
    text = report(results, header(a.base))
    print(text, end='')
    if a.out:
        a.out.write_text(text, encoding='utf-8')
    return 0 if verdict(results) == 'bereit für PR' else 1


if __name__ == '__main__':
    sys.exit(main())
