#!/usr/bin/env python3
"""Merge-Wächter: grüne, freigegebene Pull Requests als Merge-Commit übernehmen.

Regeln: docs/guide/arbeitsregeln.md, Abschnitt 7 (Dauerfreigabe Peters,
Entscheidung vom 19.12.2026, #141). Der Wächter läuft nur bei Ereignissen
(.github/workflows/merge-watch.yml), nie nach Zeitplan.

Je Lauf wird höchstens ein PR gemergt. Ein PR kommt in Frage, wenn

* er kein Entwurf ist, gegen den Standard-Branch geht, aus diesem Repository
  stammt (kein Fork) und nicht `release/*` heißt (Releases mergt ANH-CODEBOSS),
* er freigegeben ist: entweder trägt er das Label `merge-bereit` oder er ist ein
  Q-PR (sein Issue steht in der Coding-Queue) und die Dauerfreigabe gilt noch
  (Programmversion in VERSION liegt unter der Grenze AUTO_MERGE_BIS),
* der Check `validate` für den aktuellen Kopf grün ist,
* weder der PR noch ein verknüpftes Issue `braucht-entscheidung` trägt und kein
  Änderungswunsch offen ist,
* der Kopf-Commit mindestens fünf Minuten ruht und der Merge-Zustand `clean` ist,
* er die Sendung nur zwischen den Sendungen berührt (Sperrfenster um 7:05, 12:05
  und 20:05 Uhr, Europe/Vienna).

Grenze: Repository-Variable AUTO_MERGE_BIS (Umgebungsvariable gleichen Namens);
fehlt sie, gilt der Rückfall AUTO_MERGE_BIS unten. Der Lauf nennt Grenze und Quelle.

  python3 scripts/merge_watch.py --repo ploeffler/autonewshost --check validate \\
      --queue-issue 70 --version-repo ploeffler/autonewshost [--dry-run] [--pr N]

Mit --dry-run wird nichts geschrieben (kein Label, kein Merge, kein Kommentar).
Das Token kommt aus GITHUB_TOKEN.
"""
import argparse
import datetime as dt
import fnmatch
import json
import os
import re
import sys
import time
import urllib.error
import urllib.request
from zoneinfo import ZoneInfo

# Rückfall, wenn die Repository-Variable AUTO_MERGE_BIS fehlt. Bewusst die
# kleinste Version: ohne gesetzte Grenze gilt die Dauerfreigabe nie, es werden
# nur PRs mit ausdrücklichem Label `merge-bereit` gemergt.
AUTO_MERGE_BIS = '0.0.0'

LABEL_BEREIT = 'merge-bereit'
LABEL_ENTSCHEIDUNG = 'braucht-entscheidung'
LABEL_PREFIX_ARBEIT = 'in-arbeit:'
RUHEZEIT = dt.timedelta(minutes=5)

# Merges, die die Sendung berühren, nur zwischen den Sendungen (Regeln, Abschnitt 7).
SENDEZEITEN = ((7, 5), (12, 5), (20, 5))  # Europe/Vienna
SENDEZONE = 'Europe/Vienna'
SPERRE_VOR = dt.timedelta(minutes=30)
SPERRE_NACH = dt.timedelta(minutes=60)
SENDUNG_DATEIEN = (
    '.github/workflows/*',
    'scripts/produce_show.py', 'scripts/generate.py', 'scripts/collect_news.py',
    'scripts/assemble_segments.py', 'scripts/build_broadcast_plan.py',
    'scripts/check_schedule.py', 'scripts/publish_*.py', 'scripts/short_updates*.py',
    'scripts/breaking_news.py', 'scripts/broadcast_archive.py', 'scripts/archive_store.py',
    'config.json',
)
# Stände einer Queue-Zeile, bei denen kein PR automatisch gemergt wird.
GESPERRTE_STAENDE = ('angelegt, nicht freigegeben', 'zurückgestellt')


class ApiError(Exception):
    def __init__(self, status, message):
        super().__init__(f'HTTP {status}: {message}')
        self.status = status


class Api:
    """Schmaler REST-Client (nur Standardbibliothek)."""

    def __init__(self, token, base='https://api.github.com'):
        self.token = token
        self.base = base

    def call(self, method, path, body=None, raw=False):
        data = None if body is None else json.dumps(body).encode()
        request = urllib.request.Request(self.base + path, data=data, method=method, headers={
            'Authorization': 'Bearer ' + self.token,
            'Accept': 'application/vnd.github.raw+json' if raw else 'application/vnd.github+json',
            'X-GitHub-Api-Version': '2022-11-28',
            'User-Agent': 'autonewshost-merge-watch',
        })
        try:
            with urllib.request.urlopen(request, timeout=30) as response:
                text = response.read().decode('utf-8')
        except urllib.error.HTTPError as error:
            detail = error.read().decode('utf-8', 'replace')
            try:
                detail = json.loads(detail).get('message', detail)
            except ValueError:
                pass
            raise ApiError(error.code, detail[:300]) from None
        if raw:
            return text
        return json.loads(text) if text.strip() else None

    def get(self, path, raw=False):
        return self.call('GET', path, raw=raw)

    def paginate(self, path, key=None):
        items, page = [], 1
        sep = '&' if '?' in path else '?'
        while True:
            chunk = self.call('GET', f'{path}{sep}per_page=100&page={page}')
            chunk = chunk[key] if key else chunk
            items.extend(chunk)
            if len(chunk) < 100:
                return items
            page += 1

    def post(self, path, body):
        return self.call('POST', path, body)

    def put(self, path, body):
        return self.call('PUT', path, body)

    def delete(self, path):
        return self.call('DELETE', path)


# ---------------------------------------------------------------- reine Logik

def version_key(text):
    """Sortierschlüssel einer Version ("0.2", "v0.2.0", "0.3.0-dev.4").

    Eine Vorabversion (-dev.N) liegt unter der Version ohne Zusatz."""
    match = re.fullmatch(r'v?(\d+)(?:\.(\d+))?(?:\.(\d+))?(?:-([0-9A-Za-z.-]+))?', (text or '').strip())
    if not match:
        raise ValueError(f'keine Version: {text!r}')
    numbers = tuple(int(part or 0) for part in match.groups()[:3])
    pre = match.group(4)
    if pre is None:
        return numbers, 1, ()
    return numbers, 0, tuple((0, int(x), '') if x.isdigit() else (1, 0, x) for x in pre.split('.'))


def dauerfreigabe_gilt(version, grenze):
    """(gilt, Begründung). Sie endet, sobald die Programmversion die Grenze erreicht."""
    try:
        aktuell, bis = version_key(version), version_key(grenze)
    except ValueError as error:
        return False, f'{error}; Dauerfreigabe gilt nicht'
    if aktuell < bis:
        return True, f'Version {version.strip()} liegt unter der Grenze {grenze.strip()}'
    return False, f'Version {version.strip()} hat die Grenze {grenze.strip()} erreicht'


def verknuepfte_issues(body):
    """(Closes-Nummern, Refs-Nummern) aus der PR-Beschreibung, nur dieses Repository."""
    closes, refs = set(), set()
    for word, number in re.findall(r'(?<![\w/])(\w+)\s*:?\s+#(\d+)\b', body or ''):
        word = word.lower()
        if word in ('close', 'closes', 'closed', 'fix', 'fixes', 'fixed', 'resolve', 'resolves', 'resolved'):
            closes.add(int(number))
        elif word in ('ref', 'refs'):
            refs.add(int(number))
    return closes, refs - closes


def queue_zeilen(body):
    """Issue-Nummer -> Liste (Qn, Stand) aus der Tabelle der Coding-Queue."""
    zeilen = {}
    for line in (body or '').splitlines():
        if not line.startswith('|'):
            continue
        cells = [cell.strip() for cell in line.strip().strip('|').split('|')]
        if len(cells) < 6 or not re.fullmatch(r'Q\d+', cells[0]):
            continue
        for number in set(re.findall(r'#(\d+)', cells[1])):
            zeilen.setdefault(int(number), []).append((cells[0], cells[4]))
    return zeilen


def sendung_beruehrt(dateien):
    return sorted(f for f in dateien if any(fnmatch.fnmatch(f, muster) for muster in SENDUNG_DATEIEN))


def sendefenster(now):
    """Beschreibung des laufenden Sperrfensters oder None."""
    zone = ZoneInfo(SENDEZONE)
    lokal = now.astimezone(zone)
    for tag in (-1, 0, 1):
        datum = lokal.date() + dt.timedelta(days=tag)
        for stunde, minute in SENDEZEITEN:
            sendung = dt.datetime(datum.year, datum.month, datum.day, stunde, minute, tzinfo=zone)
            if sendung - SPERRE_VOR <= lokal < sendung + SPERRE_NACH:
                ende = (sendung + SPERRE_NACH).astimezone(zone)
                return f'Sendung {sendung:%H:%M} Uhr, Sperre bis {ende:%H:%M} Uhr ({SENDEZONE})'
    return None


def parse_zeit(text):
    return dt.datetime.fromisoformat(text.replace('Z', '+00:00'))


def aenderungswunsch_offen(reviews):
    letzter = {}
    for review in sorted(reviews, key=lambda r: r.get('submitted_at') or ''):
        if review.get('state') in ('APPROVED', 'CHANGES_REQUESTED', 'DISMISSED'):
            letzter[(review.get('user') or {}).get('login')] = review['state']
    return sorted(user for user, state in letzter.items() if state == 'CHANGES_REQUESTED')


# ------------------------------------------------------------------- Wächter

class Waechter:
    def __init__(self, api, repo, check='validate', queue_issue=70, version_repo=None,
                 grenze=AUTO_MERGE_BIS, grenze_quelle='Rückfall im Skript', dry_run=False,
                 now=None, log=print, sleep=time.sleep):
        self.api, self.repo, self.check = api, repo, check
        self.queue_issue, self.version_repo = queue_issue, version_repo or repo
        self.grenze, self.grenze_quelle = grenze, grenze_quelle
        self.dry_run, self.log, self.sleep = dry_run, log, sleep
        self.now = now or (lambda: dt.datetime.now(dt.timezone.utc))
        self.ergebnisse = []

    # --- Lesen
    def lade_kontext(self):
        repo = self.api.get(f'/repos/{self.repo}')
        self.standard_branch = repo['default_branch']
        version = self.api.get(f'/repos/{self.version_repo}/contents/VERSION', raw=True).strip()
        self.version = version
        self.gilt, grund = dauerfreigabe_gilt(version, self.grenze)
        queue = self.api.get(f'/repos/{self.repo}/issues/{self.queue_issue}')
        self.queue = queue_zeilen(queue.get('body'))
        self.log(f'Grenze AUTO_MERGE_BIS: {self.grenze} (Quelle: {self.grenze_quelle})')
        self.log(f'Programmversion: {version} (VERSION in {self.version_repo})')
        self.log(f'Dauerfreigabe: {"gilt" if self.gilt else "gilt nicht"} ({grund})')
        self.log(f'Queue #{self.queue_issue}: {len(self.queue)} Issues in der Tabelle'
                 + ('; Probelauf, es wird nichts geschrieben' if self.dry_run else ''))

    def issue_labels(self, number):
        issue = self.api.get(f'/repos/{self.repo}/issues/{number}')
        return {label['name'] for label in issue.get('labels', [])}

    def check_gruen(self, sha):
        runs = self.api.get(f'/repos/{self.repo}/commits/{sha}/check-runs?check_name={self.check}&per_page=100')['check_runs']
        runs = [r for r in runs if (r.get('app') or {}).get('slug') == 'github-actions']
        if not runs:
            return False, f'kein Check „{self.check}“ für den Kopf {sha[:7]}'
        neuester = max(runs, key=lambda r: (r.get('started_at') or '', r.get('id') or 0))
        if neuester.get('status') != 'completed':
            return False, f'„{self.check}“ läuft noch'
        if neuester.get('conclusion') != 'success':
            return False, f'„{self.check}“ ist {neuester.get("conclusion")}'
        return True, f'„{self.check}“ grün für {sha[:7]}'

    def merge_zustand(self, nummer):
        pr = None
        for versuch in range(4):
            pr = self.api.get(f'/repos/{self.repo}/pulls/{nummer}')
            if pr.get('mergeable_state') not in (None, 'unknown'):
                break
            self.sleep(3)
        return pr

    # --- Bewerten
    def bewerte(self, pr):
        """(Aktion, Grund, Modus); Aktion: 'merge', 'wartet' oder 'übersprungen'."""
        nummer = pr['number']
        labels = {label['name'] for label in pr.get('labels', [])}
        if pr.get('draft'):
            return 'übersprungen', 'Entwurf', None
        if pr['base']['ref'] != self.standard_branch:
            return 'übersprungen', f'Ziel ist {pr["base"]["ref"]}, nicht {self.standard_branch}', None
        if (pr['head'].get('repo') or {}).get('full_name') != self.repo:
            return 'übersprungen', 'Kopf liegt nicht in diesem Repository (Fork)', None
        if pr['head']['ref'].startswith('release/') or 'release' in labels:
            return 'übersprungen', 'Release-PR (mergt ANH-CODEBOSS selbst)', None

        closes, refs = verknuepfte_issues(pr.get('body'))
        issues = sorted(closes | refs)
        zeilen = [z for n in issues for z in self.queue.get(n, [])]
        q_pr = bool(zeilen) and any(not stand.startswith(GESPERRTE_STAENDE) for _, stand in zeilen)
        if LABEL_BEREIT in labels:
            modus = 'Label merge-bereit'
        elif q_pr and self.gilt:
            modus = 'Dauerfreigabe (Q-PR ' + ', '.join(q for q, _ in zeilen) + ')'
        elif zeilen and not q_pr:
            return 'übersprungen', 'Queue-Zeile nicht freigegeben bzw. zurückgestellt', None
        elif q_pr:
            return 'übersprungen', 'Q-PR, aber die Dauerfreigabe gilt nicht und `merge-bereit` fehlt', None
        else:
            return 'übersprungen', 'kein Q-PR und kein `merge-bereit`', None

        if LABEL_ENTSCHEIDUNG in labels:
            return 'wartet', f'Label {LABEL_ENTSCHEIDUNG} am PR', modus
        for issue in issues:
            if LABEL_ENTSCHEIDUNG in self.issue_labels(issue):
                return 'wartet', f'Issue #{issue} trägt {LABEL_ENTSCHEIDUNG}', modus
        sperrende = aenderungswunsch_offen(self.api.paginate(f'/repos/{self.repo}/pulls/{nummer}/reviews'))
        if sperrende:
            return 'wartet', 'Änderungswunsch offen von ' + ', '.join(sperrende), modus
        sha = pr['head']['sha']
        gruen, grund = self.check_gruen(sha)
        if not gruen:
            return 'wartet', grund, modus
        commit = self.api.get(f'/repos/{self.repo}/commits/{sha}')
        stand = parse_zeit(commit['commit']['committer']['date'])
        alter = self.now() - stand
        if alter < RUHEZEIT:
            return 'wartet', f'Kopf-Commit ist erst {int(alter.total_seconds() // 60)} Minuten alt (Ruhezeit 5)', modus
        pr = self.merge_zustand(nummer)
        if pr.get('head', {}).get('sha') != sha:
            return 'wartet', 'Kopf hat sich während der Prüfung geändert', modus
        if pr.get('mergeable_state') != 'clean':
            return 'wartet', f'Merge-Zustand {pr.get("mergeable_state")} (nötig: clean)', modus
        dateien = [f['filename'] for f in self.api.paginate(f'/repos/{self.repo}/pulls/{nummer}/files')]
        betroffen = sendung_beruehrt(dateien)
        if betroffen:
            fenster = sendefenster(self.now())
            if fenster:
                return 'wartet', f'berührt die Sendung ({betroffen[0]} u. a.), {fenster}', modus
        return 'merge', f'{grund}; Kopf ruht {int(alter.total_seconds() // 60)} Minuten; Zustand clean', modus

    # --- Schreiben
    def merge(self, pr, modus):
        nummer, sha = pr['number'], pr['head']['sha']
        gesetzt = False
        if LABEL_BEREIT not in {label['name'] for label in pr.get('labels', [])}:
            self.api.post(f'/repos/{self.repo}/issues/{nummer}/labels', {'labels': [LABEL_BEREIT]})
            gesetzt = True
        try:
            ergebnis = self.api.put(f'/repos/{self.repo}/pulls/{nummer}/merge', {
                'merge_method': 'merge', 'sha': sha,
                'commit_title': f'Merge pull request #{nummer} from {self.repo.split("/")[0]}/{pr["head"]["ref"]}',
            })
        except ApiError:
            if gesetzt:  # Das Label bleibt nur stehen, wenn jemand anderes es gesetzt hat.
                try:
                    self.api.delete(f'/repos/{self.repo}/issues/{nummer}/labels/{LABEL_BEREIT}')
                except ApiError:
                    pass
            raise
        merge_sha = (ergebnis or {}).get('sha', '?')
        closes, _ = verknuepfte_issues(pr.get('body'))
        for issue in sorted(closes):  # Refs: Teilumsetzung, die Labels bleiben
            try:
                for name in sorted(self.issue_labels(issue)):
                    if name.startswith(LABEL_PREFIX_ARBEIT):
                        self.api.delete(f'/repos/{self.repo}/issues/{issue}/labels/{name}')
            except ApiError as error:
                self.log(f'Warnung: Labels von #{issue} nicht abgeräumt ({error})')
        zeile = (f'Merge-Wächter: PR #{nummer} gemergt (Merge `{merge_sha[:7]}`, {modus}). '
                 'Queue-Zeile bitte auf „erledigt“ ziehen, Branch nicht gelöscht.')
        try:
            self.api.post(f'/repos/{self.repo}/issues/{self.queue_issue}/comments', {'body': zeile})
        except ApiError as error:
            self.log(f'Warnung: Zeile im Queue-Issue nicht geschrieben ({error})')
        return merge_sha

    def lauf(self, nur_pr=None):
        self.lade_kontext()
        offene = self.api.paginate(f'/repos/{self.repo}/pulls?state=open&sort=created&direction=asc')
        offene = [p for p in sorted(offene, key=lambda p: p['number']) if nur_pr in (None, p['number'])]
        gemergt = False
        for pr in offene:
            nummer = pr['number']
            try:
                aktion, grund, modus = self.bewerte(pr)
                if aktion == 'merge' and gemergt:
                    aktion, grund = 'wartet', 'je Lauf höchstens ein Merge; der nächste Kandidat folgt beim nächsten Ereignis'
                elif aktion == 'merge' and self.dry_run:
                    aktion, grund = 'würde mergen', grund
                elif aktion == 'merge':
                    sha = self.merge(pr, modus)
                    aktion, grund, gemergt = 'gemergt', f'{grund}; Merge {sha[:7]}', True
            except ApiError as error:
                aktion, grund, modus = 'Fehler', str(error), None
            self.ergebnisse.append((nummer, aktion, grund, modus))
            self.log(f'#{nummer} {pr["title"][:60]}: {aktion} – {grund}' + (f' [{modus}]' if modus else ''))
        if not offene:
            self.log('Keine offenen PRs' + (f' (Filter #{nur_pr})' if nur_pr else ''))
        return self.ergebnisse


def grenze_aus_umgebung(env=os.environ):
    wert = (env.get('AUTO_MERGE_BIS') or '').strip()
    if wert:
        return wert, 'Repository-Variable AUTO_MERGE_BIS'
    return AUTO_MERGE_BIS, 'Rückfall im Skript (Variable AUTO_MERGE_BIS fehlt oder ist leer)'


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--repo', required=True, help='owner/name')
    parser.add_argument('--check', default='validate', help='Name des Pflicht-Checks')
    parser.add_argument('--queue-issue', type=int, default=70, help='Coding-Queue (Tabelle der Q-Aufträge)')
    parser.add_argument('--version-repo', help='Repository mit der Datei VERSION (Standard: --repo)')
    parser.add_argument('--dry-run', action='store_true', help='nichts schreiben')
    parser.add_argument('--pr', type=int, help='nur diesen PR prüfen')
    args = parser.parse_args(argv)
    if not re.fullmatch(r'[\w.-]+/[\w.-]+', args.repo):
        parser.error('--repo muss owner/name sein')
    token = os.environ.get('GITHUB_TOKEN') or os.environ.get('GH_TOKEN')
    if not token:
        parser.error('GITHUB_TOKEN fehlt')
    grenze, quelle = grenze_aus_umgebung()
    waechter = Waechter(Api(token), args.repo, args.check, args.queue_issue, args.version_repo,
                        grenze, quelle, args.dry_run)
    ergebnisse = waechter.lauf(args.pr)
    summary = os.environ.get('GITHUB_STEP_SUMMARY')
    if summary:
        with open(summary, 'a', encoding='utf-8') as handle:
            handle.write(f'### Merge-Wächter\n\nGrenze `{grenze}` ({quelle}); Programmversion `{waechter.version}`; '
                         f'Probelauf: {"ja" if args.dry_run else "nein"}\n\n| PR | Ergebnis | Grund |\n|---|---|---|\n')
            for nummer, aktion, grund, _ in ergebnisse:
                handle.write(f'| #{nummer} | {aktion} | {grund.replace("|", "/")} |\n')
    return 1 if any(e[1] == 'Fehler' for e in ergebnisse) else 0


if __name__ == '__main__':
    sys.exit(main())
