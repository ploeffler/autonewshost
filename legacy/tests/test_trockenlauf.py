"""Trockenlauf (Issue #52): im Trockenlauf wird nichts gesendet, abgelegt oder committet.

Alle Netzaufrufe sind gesperrt (urlopen wirft), damit ein Versand den Test sofort sichtbar scheitern ließe.
"""
import contextlib
import importlib.util
import io
import json
import os
from pathlib import Path
import re
import runpy
import sys
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
SCRIPTS = ROOT / 'scripts'
WORKFLOWS = ROOT / '.github' / 'workflows'
sys.path.insert(0, str(SCRIPTS))
import trockenlauf  # noqa: E402
import media_store  # noqa: E402
import feed_resilience  # noqa: E402

_spec = importlib.util.spec_from_file_location('short_telegram_dry', SCRIPTS / 'publish_short_updates_telegram.py')
short_telegram = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(short_telegram)

DRY = {'TROCKENLAUF': 'true', 'TELEGRAM_BOT_TOKEN': 'fake', 'TELEGRAM_CHAT_ID': 'first',
       'TELEGRAM_CHAT_ID_SECONDARY': 'second', 'TELEGRAM_ADMIN_CHAT_ID': 'admin',
       'GITHUB_REPOSITORY': 'owner/repo', 'GITHUB_TOKEN': 'fake'}


def _no_network(*args, **kwargs):
    raise AssertionError('Netzaufruf im Trockenlauf')


class SchalterTests(unittest.TestCase):
    def test_werte(self):
        for wert in ('true', 'TRUE', '1', 'ja', 'yes', 'on', ' true '):
            self.assertTrue(trockenlauf.aktiv({'TROCKENLAUF': wert}), wert)
        for wert in ('', 'false', '0', 'nein', 'off'):
            self.assertFalse(trockenlauf.aktiv({'TROCKENLAUF': wert}), wert)
        self.assertFalse(trockenlauf.aktiv({}))

    def test_job_zusammenfassung(self):
        with tempfile.TemporaryDirectory() as temp:
            summary = Path(temp) / 'summary.md'
            env = {'TROCKENLAUF': 'true', 'GITHUB_STEP_SUMMARY': str(summary)}
            with contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(trockenlauf.main(['--status'], env), 0)
                self.assertEqual(trockenlauf.main(['--zusammenfassung', 'Telegram', 'Pages-Deploy'], env), 0)
            text = summary.read_text(encoding='utf-8')
            self.assertIn('## Trockenlauf', text)
            self.assertIn('- Telegram: übersprungen wegen Trockenlauf', text)
            self.assertIn('- Pages-Deploy: übersprungen wegen Trockenlauf', text)

    def test_ohne_trockenlauf_keine_zusammenfassung(self):
        with tempfile.TemporaryDirectory() as temp:
            summary = Path(temp) / 'summary.md'
            env = {'TROCKENLAUF': 'false', 'GITHUB_STEP_SUMMARY': str(summary)}
            with contextlib.redirect_stdout(io.StringIO()):
                trockenlauf.main(['--status'], env)
                trockenlauf.main(['--zusammenfassung', 'Telegram'], env)
            self.assertFalse(summary.exists())

    def test_skripte_erkennen_dieselben_werte(self):
        """Die Skripte prüfen den Schalter selbst; ihre Werteliste muss zu trockenlauf.py passen."""
        for name in ('publish_telegram.py', 'publish_short_updates_telegram.py', 'media_store.py', 'feed_resilience.py'):
            text = (SCRIPTS / name).read_text(encoding='utf-8')
            found = re.search(r"get\(['\"]TROCKENLAUF['\"], ['\"]['\"]\)\.strip\(\)\.lower\(\) in \(([^)]*)\)", text)
            self.assertIsNotNone(found, name)
            werte = set(re.findall(r"['\"]([^'\"]+)['\"]", found.group(1)))
            self.assertEqual(werte, trockenlauf._WAHR, name)


class SkriptTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        for patcher in (patch.dict(os.environ, DRY, clear=True),
                        patch('urllib.request.urlopen', side_effect=_no_network)):
            patcher.start()
            self.addCleanup(patcher.stop)

    def test_telegram_sendung_sendet_nichts(self):
        (self.root / 'scripts').mkdir()
        (self.root / 'docs').mkdir()
        (self.root / 'scripts/publish_telegram.py').write_text((SCRIPTS / 'publish_telegram.py').read_text())
        (self.root / 'config.json').write_text(json.dumps({'telegram': {'enabled': True, 'delivery': 'link'}}))
        (self.root / 'docs/latest.mp4').write_bytes(b'offline fixture')
        out = io.StringIO()
        with contextlib.redirect_stdout(out), self.assertRaises(SystemExit) as exit_:
            runpy.run_path(str(self.root / 'scripts/publish_telegram.py'), run_name='__main__')
        self.assertIn(exit_.exception.code, (0, None))
        self.assertIn('Trockenlauf', out.getvalue())
        self.assertFalse((self.root / 'docs/telegram-state.json').exists())

    def test_telegram_kurzupdates_reservieren_und_senden_nichts(self):
        queue = self.root / 'queue.json'
        for mode in ('--prepare', '--send'):
            with patch.object(sys, 'argv', ['publish_short_updates_telegram.py', mode, '--queue', str(queue)]), \
                    patch.object(short_telegram, 'prepare', side_effect=AssertionError('prepare')), \
                    patch.object(short_telegram, 'deliver', side_effect=AssertionError('deliver')), \
                    contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(short_telegram.main(), 0)
        self.assertFalse(queue.exists())

    def test_medienablage_legt_nichts_ab(self):
        with patch.object(media_store, 'GitHub', side_effect=AssertionError('GitHub-API im Trockenlauf')), \
                patch.object(media_store, 'push', side_effect=AssertionError('push')), \
                contextlib.redirect_stdout(io.StringIO()) as out:
            for scope in ('broadcast', 'short'):
                self.assertEqual(media_store.main(['push', '--scope', scope, '--root', str(self.root)]), 0)
        self.assertIn('Trockenlauf', out.getvalue())

    def test_medienablage_lesen_bleibt_erlaubt(self):
        calls = []
        with patch.object(media_store, 'GitHub', return_value=object()), \
                patch.object(media_store, 'pull', side_effect=lambda *a: calls.append(a)):
            self.assertEqual(media_store.main(['pull', '--root', str(self.root)]), 0)
        self.assertEqual(len(calls), 1)

    def test_feed_meldungen_senden_nichts(self):
        (self.root / 'config.json').write_text(json.dumps({'title': 'Test'}))
        with patch.object(feed_resilience, 'notify', side_effect=AssertionError('notify')), \
                contextlib.redirect_stdout(io.StringIO()) as out:
            self.assertEqual(feed_resilience.main(['--notify', '--root', str(self.root)]), 0)
        self.assertIn('Trockenlauf', out.getvalue())


def _steps(text):
    """Schritte eines Workflows als (Name, Block) – einfache Textzerlegung ohne YAML-Abhängigkeit."""
    text = text[text.index('\n    steps:\n'):]  # nur die Schritte, nicht etwa die Pfadliste unter on.push
    blocks = re.split(r'\n(?=      - )', text)
    result = []
    for block in blocks[1:]:
        name = re.search(r'name: (.+)', block)
        result.append((name.group(1).strip() if name else block.splitlines()[0].strip(), block))
    return result


# Schritte mit Veröffentlichungs- oder Schreibwirkung erkennt der Test am Inhalt, nicht am Namen.
PUBLISHING = re.compile(r'actions/deploy-pages@|actions/upload-pages-artifact@|actions/cache/save@|'
                        r'publish_telegram\.py|publish_short_updates_telegram\.py|media_store\.py push|'
                        r'git push|feed_resilience\.py --notify')


class WorkflowTests(unittest.TestCase):
    def test_veroeffentlichende_schritte_sind_im_trockenlauf_gesperrt(self):
        for name in ('news.yml', 'short-updates.yml'):
            text = (WORKFLOWS / name).read_text(encoding='utf-8')
            gesperrt = 0
            for step, block in _steps(text):
                if PUBLISHING.search(block):
                    condition = re.search(r'\n        if: (.+)', block)
                    self.assertIsNotNone(condition, f'{name}: {step} ohne if')
                    self.assertIn("env.TROCKENLAUF != 'true'", condition.group(1), f'{name}: {step}')
                    gesperrt += 1
            self.assertGreaterEqual(gesperrt, 6, name)

    def test_schalter_und_artefakt(self):
        for name, artifact in (('news.yml', 'trockenlauf-sendung'), ('short-updates.yml', 'trockenlauf-kurzupdates')):
            text = (WORKFLOWS / name).read_text(encoding='utf-8')
            eingabe = text[text.index('      trockenlauf:'):].split('\n')[:4]
            self.assertIn('type: boolean', '\n'.join(eingabe), name)
            self.assertIn('default: true', '\n'.join(eingabe), name)
            self.assertIn("TROCKENLAUF: ${{ (github.event_name == 'workflow_dispatch' && inputs.trockenlauf) "
                          "|| vars.SENDUNG_TROCKENLAUF == 'true' }}", text, name)
            self.assertIn("if: vars.SENDUNG_AKTIV == 'true' || (github.event_name == 'workflow_dispatch' "
                          "&& inputs.trockenlauf)", text, name)
            self.assertIn('python3 scripts/trockenlauf.py --status', text, name)
            self.assertIn('name: ' + artifact, text, name)
            step = dict(_steps(text))['Keep dry-run result as workflow artifact']
            self.assertIn("env.TROCKENLAUF == 'true'", step)
            self.assertIn('actions/upload-artifact@', step)


if __name__ == '__main__':
    unittest.main()
