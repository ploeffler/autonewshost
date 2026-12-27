import io
import sys
import tempfile
import unittest
from contextlib import redirect_stdout
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / 'scripts'))
import security_checks  # noqa: E402
import verify  # noqa: E402

# Zusammengesetzt, damit die Secret-Suche des Repositorys diese Datei nicht meldet.
FAKE_TOKEN = 'gh' + 'p_' + 'A1b2C3d4' * 5
DIFF = f"""diff --git a/scripts/neu.py b/scripts/neu.py
new file mode 100644
--- /dev/null
+++ b/scripts/neu.py
@@ -0,0 +1,2 @@
+print('hallo')
+TOKEN = '{FAKE_TOKEN}'
diff --git a/README.md b/README.md
--- a/README.md
+++ b/README.md
@@ -10,0 +11 @@ Kopf
+Neue Zeile
diff --git a/alt.txt b/alt.txt
deleted file mode 100644
--- a/alt.txt
+++ /dev/null
@@ -1 +0,0 @@
-weg
"""


class AddedLinesTest(unittest.TestCase):
    def test_zeilennummern_und_dateien(self):
        self.assertEqual(list(verify.added_lines(DIFF)), [
            ('scripts/neu.py', 1, "print('hallo')"),
            ('scripts/neu.py', 2, f"TOKEN = '{FAKE_TOKEN}'"),
            ('README.md', 11, 'Neue Zeile'),
        ])


class ScanTest(unittest.TestCase):
    def test_meldet_muster_und_fundstelle_ohne_wert(self):
        findings = verify.scan_lines(verify.added_lines(DIFF))
        self.assertEqual(findings, ['scripts/neu.py:2: Token oder API-Schlüssel'])
        self.assertNotIn(FAKE_TOKEN, '\n'.join(findings))

    def test_wert_aus_umgebung_ohne_namen_und_wert(self):
        geheim = 'sehr-geheimer-wert-123'
        findings = verify.scan_lines([('a.txt', 3, f'x = {geheim}')], patterns=(), values=[geheim])
        self.assertEqual(findings, ['a.txt:3: Wert einer geheimen Umgebungsvariable'])

    def test_jedes_muster_hat_eine_bezeichnung(self):
        self.assertEqual(len(verify.PATTERN_NAMES), len(security_checks.PATTERNS))


class RunStepsTest(unittest.TestCase):
    def test_abbruch_nach_erstem_fehler(self):
        aufrufe = []
        def ok():
            aufrufe.append('ok')
            return verify.BESTANDEN, 'gut'
        def rot():
            aufrufe.append('rot')
            return verify.NICHT_BESTANDEN, 'kaputt'
        results = verify.run_steps([('a', ok), ('b', rot), ('c', ok), ('d', None)])
        self.assertEqual([r[1] for r in results], [verify.BESTANDEN, verify.NICHT_BESTANDEN,
                                                    verify.NICHT_AUSGEFUEHRT, verify.NICHT_AUSGEFUEHRT])
        self.assertEqual(aufrufe, ['ok', 'rot'])
        self.assertEqual(verify.verdict(results), 'nicht bereit')

    def test_uebersprungene_tests_sind_bereit(self):
        results = verify.run_steps([('a', lambda: (verify.BESTANDEN, 'gut')), ('Tests', None)])
        self.assertEqual(results[1][1], verify.UEBERSPRUNGEN)
        self.assertEqual(verify.verdict(results), 'bereit für PR')

    def test_ausnahme_zaehlt_als_fehler(self):
        def kaputt():
            raise RuntimeError('unerwartet')
        results = verify.run_steps([('a', kaputt), ('b', lambda: (verify.BESTANDEN, ''))])
        self.assertEqual(results[0][1], verify.NICHT_BESTANDEN)
        self.assertIn('RuntimeError', results[0][2])
        self.assertEqual(results[1][1], verify.NICHT_AUSGEFUEHRT)

    def test_befehl_mit_zusammenfassung(self):
        skript = 'import sys; print("622 Tests in 80 Modulen, 37 s"); print("OK")'
        self.assertEqual(verify.command_step('-c', skript, summary=r'^\d+ Tests in ')(),
                         (verify.BESTANDEN, '622 Tests in 80 Modulen, 37 s'))
        self.assertEqual(verify.command_step('-c', skript)(), (verify.BESTANDEN, 'OK'))

    def test_befehl_rot_zeigt_ausgabe(self):
        status, detail = verify.command_step('-c', 'import sys; print("kaputt"); sys.exit(3)')()
        self.assertEqual((status, detail), (verify.NICHT_BESTANDEN, 'kaputt'))

    def test_tests_nur_mit_schalter(self):
        self.assertIsNone(verify.steps('origin/main', tests=False)[-1][1])
        self.assertIsNotNone(verify.steps('origin/main', tests=True)[-1][1])


class ReportTest(unittest.TestCase):
    def test_bericht_mit_urteil(self):
        text = verify.report([('Schritt', verify.BESTANDEN, 'zwei\nZeilen', 1.25)], ['Kopf'])
        self.assertIn('1. Schritt: bestanden (1.2 s)', text)
        self.assertIn('   zwei\n   Zeilen', text)
        self.assertTrue(text.rstrip().endswith('Gesamturteil: bereit für PR'))

    def test_main_schreibt_out_und_rueckgabewert(self):
        plan = [('a', lambda: (verify.NICHT_BESTANDEN, 'rot'))]
        with tempfile.TemporaryDirectory() as tmp, \
             patch.object(verify, 'steps', return_value=plan), \
             patch.object(verify, 'header', return_value=['Kopf']), \
             redirect_stdout(io.StringIO()) as out:
            ziel = Path(tmp) / 'bericht.txt'
            code = verify.main(['--out', str(ziel)])
            self.assertEqual(code, 1)
            self.assertEqual(ziel.read_text(encoding='utf-8'), out.getvalue())
            self.assertIn('Gesamturteil: nicht bereit', out.getvalue())

    def test_fehlende_basis(self):
        status, detail = verify.step_secret_diff('gibt-es-nicht/zweig-xyz')
        self.assertEqual(status, verify.NICHT_BESTANDEN)
        self.assertIn('nicht gefunden', detail)


if __name__ == '__main__':
    unittest.main()
