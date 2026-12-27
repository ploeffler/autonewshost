#!/usr/bin/env python3
"""Release vorbereiten und prüfen (docs/guide/arbeitsregeln.md, Abschnitt 8).

  python3 scripts/release.py prepare --version 0.2 --repo ploeffler/autonewshost --report bericht.md
  python3 scripts/release.py check   --version 0.2 [--report bericht.md]

`prepare` setzt VERSION, trägt einen Entwurf der Release Notes aus den seit dem
letzten Tag gemergten PRs in docs/guide/release-notes.md ein und schreibt einen
Bericht (offene `bug`-Issues im Meilenstein, Urteil). `check` prüft ohne
Netzwerk, ob eine Version veröffentlicht werden darf: VERSION stimmt, die Release
Notes stehen da und tragen keine Entwurfsmarkierung. Tag-Schema: `vX.Y` für
X.Y.0, `vX.Y.Z` für Patch-Stände. Es wird nie ein Tag oder Release angelegt;
das macht allein der Workflow `release.yml`.

Das Token für `prepare` kommt aus GITHUB_TOKEN (nur lesend).
"""
import argparse
import json
import os
import re
import sys
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
NOTES = Path('docs/guide/release-notes.md')
ENTWURF = '<!-- ENTWURF: Release Notes noch nicht freigegeben -->'
BEREIT = 'bereit zum Scharfschalten'
NICHT_BEREIT = 'nicht bereit'
FINAL = re.compile(r'(\d+)\.(\d+)(?:\.(\d+))?')


class ReleaseError(ValueError):
    pass


def parse_version(text):
    """Endgültige Version (kein -dev.N) als (X, Y, Z); sonst ReleaseError."""
    match = FINAL.fullmatch((text or '').strip())
    if not match:
        raise ReleaseError(f'keine endgültige Version (X.Y oder X.Y.Z): {text!r}')
    return tuple(int(part or 0) for part in match.groups())


def tag_for(version):
    x, y, z = parse_version(version)
    return f'v{x}.{y}' if z == 0 else f'v{x}.{y}.{z}'


def section_title(version):
    x, y, z = parse_version(version)
    return f'## Version {x}.{y}' + (f'.{z}' if z else '')


def split_sections(text):
    """[(Überschrift, Text)] der `## Version …`-Abschnitte; der Kopf steht unter ''."""
    parts = re.split(r'(?m)^(?=## Version )', text)
    result = []
    for part in parts:
        first = part.split('\n', 1)[0]
        result.append((first if first.startswith('## Version ') else '', part))
    return result


def find_section(text, version):
    title = section_title(version)
    for head, body in split_sections(text):
        if head.strip() == title:
            return body
    return None


def draft_section(version, prs):
    lines = [section_title(version), '', ENTWURF, '']
    if prs:
        lines += [f'- {pr["title"].strip()} (#{pr["number"]})' for pr in prs]
    else:
        lines.append('- (keine gemergten PRs seit dem letzten Tag gefunden)')
    return '\n'.join(lines) + '\n'


def put_section(text, version, section):
    """Ersetzt den Abschnitt der Version oder fügt ihn oben (nach dem Kopf) ein."""
    old = find_section(text, version)
    if old is not None:
        return text.replace(old, section.rstrip('\n') + '\n\n', 1)
    head = '# Release Notes\n\nNeueste Version zuerst. Ein Abschnitt mit Entwurfsmarkierung ist noch nicht freigegeben.\n\n'
    if not text.strip():
        return head + section
    first = re.search(r'(?m)^## Version ', text)
    if not first:
        return text.rstrip('\n') + '\n\n' + section
    return text[:first.start()] + section.rstrip('\n') + '\n\n' + text[first.start():]


def check(root, version):
    """(ok, [Befunde]). Reine Dateiprüfung, kein Netzwerk."""
    problems = []
    try:
        tag_for(version)
    except ReleaseError as error:
        return False, [str(error)]
    root = Path(root)
    stand = (root / 'VERSION').read_text(encoding='utf-8').strip() if (root / 'VERSION').is_file() else ''
    try:
        if parse_version(stand) != parse_version(version):
            problems.append(f'VERSION ist {stand!r}, erwartet {version!r}')
    except ReleaseError:
        problems.append(f'VERSION ist {stand!r}, erwartet {version!r}')
    notes = (root / NOTES).read_text(encoding='utf-8') if (root / NOTES).is_file() else ''
    section = find_section(notes, version)
    if section is None:
        problems.append(f'{NOTES}: Abschnitt „{section_title(version)}“ fehlt')
    else:
        if ENTWURF in section or 'ENTWURF' in section:
            problems.append(f'{NOTES}: Entwurfsmarkierung steht noch im Abschnitt')
        if not [line for line in section.splitlines()[1:] if line.strip().startswith('-')]:
            problems.append(f'{NOTES}: der Abschnitt enthält keine Einträge')
    return not problems, problems


def notes_text(root, version):
    section = find_section((Path(root) / NOTES).read_text(encoding='utf-8'), version)
    if section is None:
        raise ReleaseError('Release Notes fehlen')
    return section.split('\n', 1)[1].strip() + '\n'


def report(version, ok_notes, bugs, verify_ok, problems):
    ready = ok_notes and not bugs and verify_ok is not False
    lines = [f'# Release-Bericht {version}', '', f'**Urteil: {BEREIT if ready else NICHT_BEREIT}**', '',
             f'- Tag: `{tag_for(version)}`',
             f'- Release Notes ohne Entwurfsmarkierung: {"ja" if ok_notes else "nein"}',
             f'- Offene `bug`-Issues im Meilenstein {version}: {len(bugs)}']
    lines += [f'  - #{bug["number"]} {bug["title"]}' for bug in bugs]
    lines.append('- Prüfbericht `verify.py`: ' + {True: 'grün', False: 'rot', None: 'nicht gelaufen'}[verify_ok])
    lines += [f'- Befund: {problem}' for problem in problems]
    lines += ['', 'Voll-Testsuite (`run_tests.py`) läuft im Release-PR; alle Aufträge des Meilensteins müssen vorher gemergt sein.']
    return '\n'.join(lines) + '\n', ready


def api_get(path):
    request = urllib.request.Request('https://api.github.com' + path, headers={
        'Accept': 'application/vnd.github+json', 'X-GitHub-Api-Version': '2022-11-28',
        'Authorization': f'Bearer {os.environ["GITHUB_TOKEN"]}'})
    with urllib.request.urlopen(request, timeout=30) as response:
        return json.load(response)


def merged_prs_since_tag(repo):
    tags = [t for t in api_get(f'/repos/{repo}/tags?per_page=100') if re.fullmatch(r'v\d+\.\d+(\.\d+)?', t['name'])]
    since = None
    if tags:
        newest = max(tags, key=lambda t: tuple(int(p) for p in t['name'][1:].split('.')))
        since = api_get(f'/repos/{repo}/commits/{newest["commit"]["sha"]}')['commit']['committer']['date']
    prs = []
    for page in range(1, 6):
        batch = api_get(f'/repos/{repo}/pulls?state=closed&base=main&sort=updated&direction=desc&per_page=100&page={page}')
        if not batch:
            break
        prs += [pr for pr in batch if pr.get('merged_at') and (since is None or pr['merged_at'] > since)]
    return sorted(prs, key=lambda pr: pr['merged_at'])


def open_bugs(repo, version):
    milestones = api_get(f'/repos/{repo}/milestones?state=all&per_page=100')
    wanted = {m['number'] for m in milestones if m['title'].strip() in {version, tag_for(version), f'v{version}'}}
    bugs = []
    for number in wanted:
        bugs += api_get(f'/repos/{repo}/issues?milestone={number}&state=open&labels=bug&per_page=100')
    return [bug for bug in bugs if 'pull_request' not in bug]


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest='command', required=True)
    prep = sub.add_parser('prepare')
    chk = sub.add_parser('check')
    for p in (prep, chk):
        p.add_argument('--version', required=True)
        p.add_argument('--report')
        p.add_argument('--root', default=str(ROOT))
    prep.add_argument('--repo', required=True)
    prep.add_argument('--verify-ok', choices=['yes', 'no'], help='Ergebnis von scripts/verify.py')
    args = parser.parse_args(argv)
    root = Path(args.root)
    try:
        if args.command == 'prepare':
            (root / 'VERSION').write_text(args.version.strip() + '\n', encoding='utf-8')
            notes_path = root / NOTES
            old = notes_path.read_text(encoding='utf-8') if notes_path.is_file() else ''
            if find_section(old, args.version) is None:
                notes_path.parent.mkdir(parents=True, exist_ok=True)
                notes_path.write_text(put_section(old, args.version, draft_section(args.version, merged_prs_since_tag(args.repo))), encoding='utf-8')
            bugs = open_bugs(args.repo, args.version)
            verify_ok = {'yes': True, 'no': False, None: None}[args.verify_ok]
        else:
            bugs, verify_ok = [], None
        ok, problems = check(root, args.version)
        text, ready = report(args.version, ok, bugs, verify_ok, problems)
        if args.report:
            Path(args.report).write_text(text, encoding='utf-8')
        print(text)
        return 0 if (ok if args.command == 'check' else True) else 1
    except (ReleaseError, OSError, KeyError) as error:
        print(f'Release: {error}', file=sys.stderr)
        return 2


if __name__ == '__main__':
    sys.exit(main())
