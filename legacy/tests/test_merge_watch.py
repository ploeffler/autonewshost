import datetime as dt
import re
import unittest
from pathlib import Path

from scripts import merge_watch as mw

ROOT = Path(__file__).resolve().parent.parent
REPO = 'ploeffler/autonewshost'
# Mittwoch, 12:30 Wien (Winter, UTC+1) liegt im Sperrfenster; 10:00 Wien nicht.
FREI = dt.datetime(2026, 12, 16, 9, 0, tzinfo=dt.timezone.utc)    # 10:00 Wien
SPERRE = dt.datetime(2026, 12, 16, 11, 30, tzinfo=dt.timezone.utc)  # 12:30 Wien

QUEUE = """\
| Nr | Auftrag | Hängt ab von | Parallel | Stand | Bearbeiter | Übergabe |
|---|---|---|---|---|---|---|
| Q6 | #50 Docker | – | ja | angelegt, nicht freigegeben (Plan) | ANH-CODE | – |
| Q19 | [#141](https://x/issues/141) Regeln | – | nein | erledigt (PR #142) | ANH-CODE | – |
| Q23 | [#143](https://x/issues/143) Wächter | – | ja | in Arbeit (ANH-CODE) | ANH-CODE | – |
| Q24 | #150 Kleinkram | – | ja | PR #151 offen | ANH-CODE | – |
"""


class FakeApi:
    """Beantwortet die GET-Pfade des Wächters aus Tabellen und merkt sich Schreibzugriffe."""

    def __init__(self):
        self.version = '0.2.0-dev.3'
        self.prs = {}
        self.issues = {70: {'body': QUEUE, 'labels': []}}
        self.checks = {}
        self.reviews = {}
        self.files = {}
        self.age = {}
        self.state = {}
        self.writes = []
        self.merge_error = None

    def pr(self, number, body='Refs #150', sha=None, head='feat/x', base='main', draft=False, labels=(),
           state='clean', files=('scripts/foo.py',), check='success', minutes=30, fork=False, title='Titel'):
        sha = sha or f'{number:040x}'
        self.prs[number] = {
            'number': number, 'title': title, 'body': body, 'draft': draft,
            'labels': [{'name': n} for n in labels], 'base': {'ref': base},
            'head': {'ref': head, 'sha': sha, 'repo': {'full_name': 'andere/fork' if fork else REPO}},
            'mergeable_state': state,
        }
        self.files[number] = list(files)
        self.age[sha] = minutes
        if check:
            self.checks[sha] = [{'id': 1, 'status': 'completed', 'conclusion': check,
                                 'started_at': '2026-12-16T08:00:00Z', 'app': {'slug': 'github-actions'}}]
        return self.prs[number]

    def get(self, path, raw=False):
        if path == f'/repos/{REPO}':
            return {'default_branch': 'main'}
        if path.endswith('/contents/VERSION'):
            return self.version + '\n'
        match = re.fullmatch(rf'/repos/{REPO}/issues/(\d+)', path)
        if match:
            issue = self.issues.get(int(match[1]), {'body': '', 'labels': []})
            return {'body': issue['body'], 'labels': [{'name': n} for n in issue['labels']]}
        match = re.fullmatch(rf'/repos/{REPO}/commits/(\w+)/check-runs\?.*', path)
        if match:
            return {'check_runs': self.checks.get(match[1], [])}
        match = re.fullmatch(rf'/repos/{REPO}/commits/(\w+)', path)
        if match:
            stand = FREI - dt.timedelta(minutes=self.age[match[1]])
            return {'commit': {'committer': {'date': stand.isoformat().replace('+00:00', 'Z')}}}
        match = re.fullmatch(rf'/repos/{REPO}/pulls/(\d+)', path)
        if match:
            return self.prs[int(match[1])]
        raise AssertionError('unerwarteter GET ' + path)

    def paginate(self, path, key=None):
        if path.startswith(f'/repos/{REPO}/pulls?'):
            return list(self.prs.values())
        match = re.fullmatch(rf'/repos/{REPO}/pulls/(\d+)/reviews', path)
        if match:
            return self.reviews.get(int(match[1]), [])
        match = re.fullmatch(rf'/repos/{REPO}/pulls/(\d+)/files', path)
        if match:
            return [{'filename': f} for f in self.files[int(match[1])]]
        raise AssertionError('unerwarteter Abruf ' + path)

    def post(self, path, body):
        self.writes.append(('POST', path, body))

    def put(self, path, body):
        if self.merge_error:
            raise self.merge_error
        self.writes.append(('PUT', path, body))
        return {'sha': 'abcdef1234567890', 'merged': True}

    def delete(self, path):
        self.writes.append(('DELETE', path, None))


def waechter(api, grenze='0.3.0', dry_run=False, now=FREI):
    return mw.Waechter(api, REPO, 'validate', 70, REPO, grenze, 'Test', dry_run,
                       now=lambda: now, log=lambda *_: None, sleep=lambda _: None)


def aktionen(w, nur=None):
    return {n: (a, g) for n, a, g, _ in w.lauf(nur)}


class VersionTests(unittest.TestCase):
    def test_dev_liegt_unter_release(self):
        self.assertLess(mw.version_key('0.3.0-dev.9'), mw.version_key('0.3.0'))
        self.assertLess(mw.version_key('0.3.0-dev.2'), mw.version_key('0.3.0-dev.10'))
        self.assertEqual(mw.version_key('0.2'), mw.version_key('v0.2.0'))

    def test_dauerfreigabe_endet_beim_erreichen(self):
        self.assertTrue(mw.dauerfreigabe_gilt('0.3.0-dev.1', 'v0.3.0')[0])
        self.assertFalse(mw.dauerfreigabe_gilt('0.3.0', '0.3.0')[0])
        self.assertFalse(mw.dauerfreigabe_gilt('0.4.0-dev.1', '0.3.0')[0])

    def test_rueckfall_sperrt_und_ungueltig_sperrt(self):
        self.assertFalse(mw.dauerfreigabe_gilt('0.2.0-dev.1', mw.AUTO_MERGE_BIS)[0])
        gilt, grund = mw.dauerfreigabe_gilt('0.2', 'bald')
        self.assertFalse(gilt)
        self.assertIn('keine Version', grund)

    def test_grenze_aus_umgebung(self):
        self.assertEqual(mw.grenze_aus_umgebung({'AUTO_MERGE_BIS': ' 0.3.0 '})[0], '0.3.0')
        wert, quelle = mw.grenze_aus_umgebung({'AUTO_MERGE_BIS': ''})
        self.assertEqual(wert, mw.AUTO_MERGE_BIS)
        self.assertIn('Rückfall', quelle)
        self.assertEqual(mw.grenze_aus_umgebung({})[0], mw.AUTO_MERGE_BIS)


class TextTests(unittest.TestCase):
    def test_verknuepfte_issues(self):
        closes, refs = mw.verknuepfte_issues('Closes #143\nRefs #70, refs #143\nSiehe #5\nFixes: #7 und other/repo#9')
        self.assertEqual(closes, {143, 7})
        self.assertEqual(refs, {70})
        self.assertEqual(mw.verknuepfte_issues('Closes #\n<!-- Closes #N -->'), (set(), set()))

    def test_queue_zeilen(self):
        zeilen = mw.queue_zeilen(QUEUE)
        self.assertEqual(zeilen[141], [('Q19', 'erledigt (PR #142)')])
        self.assertEqual(zeilen[50][0][0], 'Q6')
        self.assertNotIn(142, zeilen)

    def test_sendefenster(self):
        self.assertIsNone(mw.sendefenster(FREI))
        self.assertIn('12:05', mw.sendefenster(SPERRE))
        winter = dt.timezone.utc
        self.assertIsNotNone(mw.sendefenster(dt.datetime(2026, 12, 16, 6, 40, tzinfo=winter)))  # 7:40 Wien
        self.assertIsNone(mw.sendefenster(dt.datetime(2026, 12, 16, 7, 10, tzinfo=winter)))     # 8:10 Wien
        self.assertIsNotNone(mw.sendefenster(dt.datetime(2026, 12, 16, 19, 10, tzinfo=winter)))  # 20:10 Wien

    def test_sendung_beruehrt(self):
        self.assertEqual(mw.sendung_beruehrt(['docs/a.md', 'scripts/x.py']), [])
        self.assertEqual(mw.sendung_beruehrt(['.github/workflows/neu.yml']), ['.github/workflows/neu.yml'])
        self.assertTrue(mw.sendung_beruehrt(['scripts/generate.py']))

    def test_aenderungswunsch(self):
        reviews = [
            {'user': {'login': 'a'}, 'state': 'CHANGES_REQUESTED', 'submitted_at': '1'},
            {'user': {'login': 'b'}, 'state': 'CHANGES_REQUESTED', 'submitted_at': '1'},
            {'user': {'login': 'b'}, 'state': 'APPROVED', 'submitted_at': '2'},
            {'user': {'login': 'a'}, 'state': 'COMMENTED', 'submitted_at': '3'},
        ]
        self.assertEqual(mw.aenderungswunsch_offen(reviews), ['a'])


class EntscheidungTests(unittest.TestCase):
    def test_q_pr_unter_der_grenze_wird_gemergt(self):
        api = FakeApi()
        api.pr(151, body='Closes #150', title='Kleinkram')
        api.issues[150] = {'body': '', 'labels': ['in-arbeit:code', 'in-arbeit:anh-code', 'chore']}
        w = waechter(api)
        self.assertEqual(aktionen(w)[151][0], 'gemergt')
        arten = [(m, p) for m, p, _ in api.writes]
        self.assertIn(('POST', f'/repos/{REPO}/issues/151/labels'), arten)
        merge = [w_ for w_ in api.writes if w_[0] == 'PUT'][0]
        self.assertEqual(merge[1], f'/repos/{REPO}/pulls/151/merge')
        self.assertEqual(merge[2]['merge_method'], 'merge')
        self.assertEqual(merge[2]['sha'], f'{151:040x}')
        self.assertIn(('DELETE', f'/repos/{REPO}/issues/150/labels/in-arbeit:code'), arten)
        self.assertIn(('DELETE', f'/repos/{REPO}/issues/150/labels/in-arbeit:anh-code'), arten)
        self.assertNotIn(('DELETE', f'/repos/{REPO}/issues/150/labels/chore'), arten)
        self.assertIn(('POST', f'/repos/{REPO}/issues/70/comments'), arten)

    def test_refs_laesst_die_arbeitslabels_stehen(self):
        api = FakeApi()
        api.pr(151, body='Refs #150')
        api.issues[150] = {'body': '', 'labels': ['in-arbeit:code']}
        self.assertEqual(aktionen(waechter(api))[151][0], 'gemergt')
        self.assertFalse([w for w in api.writes if w[0] == 'DELETE'])

    def test_dry_run_schreibt_nichts(self):
        api = FakeApi()
        api.pr(151)
        self.assertEqual(aktionen(waechter(api, dry_run=True))[151][0], 'würde mergen')
        self.assertEqual(api.writes, [])

    def test_ohne_grenze_nur_mit_label(self):
        api = FakeApi()
        api.pr(151)
        api.pr(152, body='Doku', labels=['merge-bereit'])
        ergebnis = aktionen(waechter(api, grenze=mw.AUTO_MERGE_BIS))
        self.assertEqual(ergebnis[151][0], 'übersprungen')
        self.assertIn('Dauerfreigabe gilt nicht', ergebnis[151][1])
        self.assertEqual(ergebnis[152][0], 'gemergt')

    def test_nach_der_grenze_nur_mit_label(self):
        api = FakeApi()
        api.version = '0.3.0'
        api.pr(151)
        self.assertEqual(aktionen(waechter(api, grenze='0.3.0'))[151][0], 'übersprungen')

    def test_kein_q_pr_ohne_label_wird_uebersprungen(self):
        api = FakeApi()
        api.pr(151, body='Closes #999')
        api.pr(152, body='')
        self.assertEqual({a for a, _ in aktionen(waechter(api)).values()}, {'übersprungen'})
        self.assertEqual(api.writes, [])

    def test_nicht_freigegebene_queue_zeile(self):
        api = FakeApi()
        api.pr(151, body='Refs #50')
        ergebnis = aktionen(waechter(api))[151]
        self.assertEqual(ergebnis[0], 'übersprungen')
        self.assertIn('nicht freigegeben', ergebnis[1])

    def test_nie_entwurf_release_fork_oder_anderes_ziel(self):
        api = FakeApi()
        api.pr(151, draft=True, labels=['merge-bereit'])
        api.pr(152, head='release/0.2.0', labels=['merge-bereit'])
        api.pr(153, labels=['merge-bereit'], fork=True)
        api.pr(154, labels=['merge-bereit'], base='entwicklung')
        api.pr(155, labels=['merge-bereit', 'release'])
        ergebnis = aktionen(waechter(api))
        self.assertEqual({a for a, _ in ergebnis.values()}, {'übersprungen'})
        self.assertEqual(api.writes, [])

    def test_wartet_bei_rot_fehlend_laufend_alt_und_zustand(self):
        api = FakeApi()
        api.pr(151, check='failure')
        api.pr(152, check=None)
        api.pr(153, minutes=2)
        api.pr(154, state='behind')
        api.pr(155, state='dirty')
        api.pr(156)
        api.checks[f'{156:040x}'][0]['status'] = 'in_progress'
        ergebnis = aktionen(waechter(api))
        for nummer in range(151, 157):
            self.assertEqual(ergebnis[nummer][0], 'wartet', nummer)
        self.assertIn('failure', ergebnis[151][1])
        self.assertIn('kein Check', ergebnis[152][1])
        self.assertIn('Ruhezeit', ergebnis[153][1])
        self.assertIn('behind', ergebnis[154][1])
        self.assertIn('läuft noch', ergebnis[156][1])
        self.assertEqual(api.writes, [])

    def test_neuester_lauf_zaehlt_und_fremde_app_nicht(self):
        api = FakeApi()
        api.pr(151)
        sha = f'{151:040x}'
        api.checks[sha].append({'id': 2, 'status': 'completed', 'conclusion': 'failure',
                                'started_at': '2026-12-16T08:30:00Z', 'app': {'slug': 'github-actions'}})
        self.assertEqual(aktionen(waechter(api))[151][0], 'wartet')
        api2 = FakeApi()
        api2.pr(151)
        api2.checks[f'{151:040x}'][0]['app'] = {'slug': 'jemand-anders'}
        self.assertEqual(aktionen(waechter(api2))[151][0], 'wartet')

    def test_unbekannter_zustand_wird_wiederholt(self):
        api = FakeApi()
        api.pr(151, state='unknown')
        pausen = []
        w = mw.Waechter(api, REPO, 'validate', 70, REPO, '0.3.0', 'Test', False, now=lambda: FREI,
                        log=lambda *_: None, sleep=pausen.append)
        self.assertEqual(aktionen(w)[151][0], 'wartet')
        self.assertEqual(len(pausen), 4)

    def test_braucht_entscheidung_und_aenderungswunsch(self):
        api = FakeApi()
        api.pr(151, labels=['braucht-entscheidung'])
        api.pr(152, body='Refs #150')
        api.issues[150] = {'body': '', 'labels': ['braucht-entscheidung']}
        api.pr(153, body='Refs #143')
        api.reviews[153] = [{'user': {'login': 'peter'}, 'state': 'CHANGES_REQUESTED', 'submitted_at': '1'}]
        ergebnis = aktionen(waechter(api))
        self.assertEqual([ergebnis[n][0] for n in (151, 152, 153)], ['wartet'] * 3)
        self.assertIn('Änderungswunsch', ergebnis[153][1])
        self.assertEqual(api.writes, [])

    def test_sendung_nur_zwischen_den_sendungen(self):
        api = FakeApi()
        api.pr(151, files=['.github/workflows/merge-watch.yml'])
        self.assertEqual(aktionen(waechter(api, now=SPERRE))[151][0], 'wartet')
        api2 = FakeApi()
        api2.pr(151, files=['.github/workflows/merge-watch.yml'])
        self.assertEqual(aktionen(waechter(api2, now=FREI))[151][0], 'gemergt')
        api3 = FakeApi()  # Doku-PR im Sperrfenster: kein Grund zu warten
        api3.pr(151, files=['docs/guide/x.md'])
        self.assertEqual(aktionen(waechter(api3, now=SPERRE))[151][0], 'gemergt')

    def test_hoechstens_ein_merge_je_lauf(self):
        api = FakeApi()
        api.pr(151)
        api.pr(152)
        ergebnis = aktionen(waechter(api))
        self.assertEqual(ergebnis[151][0], 'gemergt')
        self.assertEqual(ergebnis[152][0], 'wartet')
        self.assertEqual(len([w for w in api.writes if w[0] == 'PUT']), 1)

    def test_nur_pr_filter(self):
        api = FakeApi()
        api.pr(151)
        api.pr(152)
        self.assertEqual(set(aktionen(waechter(api), nur=152)), {152})

    def test_fehlgeschlagener_merge_nimmt_eigenes_label_zurueck(self):
        api = FakeApi()
        api.pr(151)
        api.merge_error = mw.ApiError(405, 'Head branch was modified')
        ergebnis = aktionen(waechter(api))[151]
        self.assertEqual(ergebnis[0], 'Fehler')
        self.assertIn(('DELETE', f'/repos/{REPO}/issues/151/labels/merge-bereit', None), api.writes)

    def test_fremdes_label_bleibt_bei_fehlgeschlagenem_merge(self):
        api = FakeApi()
        api.pr(151, labels=['merge-bereit'])
        api.merge_error = mw.ApiError(409, 'konflikt')
        self.assertEqual(aktionen(waechter(api))[151][0], 'Fehler')
        self.assertFalse([w for w in api.writes if w[0] == 'DELETE'])


class WorkflowTests(unittest.TestCase):
    text = (ROOT / '.github/workflows/merge-watch.yml').read_text()

    def test_kein_zeitplan(self):
        self.assertNotRegex(self.text, r'(?m)^\s*schedule:')
        self.assertNotRegex(self.text, r'(?m)^\s*-?\s*cron:')

    def test_nur_erwartete_ereignisse(self):
        for ereignis in ('workflow_run:', 'pull_request_target:', 'workflow_dispatch:'):
            self.assertIn(ereignis, self.text)
        self.assertIn('default: true', self.text)  # Probelauf ist der Standard

    def test_actions_auf_sha_gepinnt(self):
        for action in re.findall(r'\buses:\s*(\S+)', self.text):
            self.assertRegex(action, r'^[^@]+@[0-9a-f]{40}$')

    def test_kein_code_aus_dem_pr(self):
        self.assertNotIn('github.head_ref', self.text)
        self.assertNotIn('pull_request.head', self.text)
        self.assertIn('default_branch', self.text)

    def test_keine_direkte_einsetzung_in_run(self):
        run = self.text.split('run: |', 1)[1]
        self.assertNotIn('${{', run)


if __name__ == '__main__':
    unittest.main()
