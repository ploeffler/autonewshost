"""Archivbetrieb: Speicherverbrauch, freier Platz und Pflicht-Volume im Container (T260, Q15)."""
import collections
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from scripts import archive_store as ar

ROOT = Path(__file__).resolve().parents[1]
SPACE = collections.namedtuple('space', 'total used free')


class UsageTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.store = Path(self.tmp.name) / 'archiv'

    def test_usage_counts_files_and_bytes_without_deleting(self):
        values = ar.usage(self.store)  # the archive path need not exist yet
        self.assertEqual((values['files'], values['bytes']), (0, 0))
        folder = self.store / '2026' / '11' / '21' / 'main' / '20261121T060500Z'
        folder.mkdir(parents=True)
        (folder / 'main.mp4').write_bytes(b'x' * 100)
        (folder / 'manifest.json').write_text('{}')
        values = ar.usage(self.store)
        self.assertEqual((values['files'], values['bytes']), (2, 102))
        self.assertGreater(values['free_bytes'], 0)
        self.assertGreaterEqual(values['total_bytes'], values['free_bytes'])
        self.assertTrue((folder / 'main.mp4').is_file())  # read only

    def test_usage_line_is_empty_without_archive_path(self):
        self.assertEqual(ar.usage_line({}, env={}, root=Path(self.tmp.name)), '')

    def test_usage_line_reports_path_size_and_free_space(self):
        self.store.mkdir()
        (self.store / 'a.mp4').write_bytes(b'x' * 2048)
        line = ar.usage_line({}, env={'PNH_ARCHIVE_PATH': str(self.store)}, root=Path(self.tmp.name))
        self.assertIn(str(self.store), line)
        self.assertIn('1 Dateien', line)
        self.assertIn('frei', line)

    def test_usage_line_uses_configured_path(self):
        config = {'archive': {'path': 'archiv'}}
        line = ar.usage_line(config, env={}, root=Path(self.tmp.name))
        self.assertIn(str(Path(self.tmp.name) / 'archiv'), line)


class FreeSpaceTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.source = Path(self.tmp.name) / 'latest.mp4'
        self.source.write_bytes(b'v' * 1024)
        self.target = Path(self.tmp.name) / 'archiv' / 'main.mp4'

    def test_full_storage_is_reported_before_writing(self):
        with patch.object(ar.shutil, 'disk_usage', return_value=SPACE(1 << 40, 1 << 40, 1024)):
            with self.assertRaises(ar.ArchiveError) as raised:
                ar.store_file(self.source, self.target)
        self.assertIn('storage full', str(raised.exception))
        self.assertFalse(self.target.exists())
        self.assertFalse(self.target.parent.exists())  # nothing created on a full disk

    def test_enough_space_stores_and_verifies(self):
        digest = ar.store_file(self.source, self.target)
        self.assertEqual(self.target.read_bytes(), b'v' * 1024)
        self.assertEqual(digest, ar.sha256(self.source))
        self.assertEqual(ar.store_file(self.source, self.target), digest)  # repeating is a no-op

    def test_free_bytes_of_missing_path_uses_existing_parent(self):
        self.assertEqual(ar.free_bytes(Path(self.tmp.name) / 'noch' / 'nicht' / 'da'),
                         shutil.disk_usage(self.tmp.name).free)


class ContainerVolumeTests(unittest.TestCase):
    """Das Archivvolume ist Pflicht (T260): ohne es wäre das Archiv beim nächsten Update weg."""

    def setUp(self):
        self.compose = (ROOT / 'compose.yaml').read_text(encoding='utf-8')
        self.dockerfile = (ROOT / 'Dockerfile').read_text(encoding='utf-8')

    def test_compose_mounts_archive_volume_and_sets_path(self):
        self.assertIn('PNH_ARCHIVE_PATH: /app/archive', self.compose)
        self.assertIn('- archive:/app/archive', self.compose)
        self.assertRegex(self.compose, r'(?m)^volumes:\n(?:  \S+:.*\n)*  archive:\n')

    def test_image_creates_writable_archive_directory(self):
        self.assertIn('/app/archive', self.dockerfile)
        self.assertRegex(self.dockerfile, r'mkdir -p [^\n]*/app/archive')
        self.assertRegex(self.dockerfile, r'chown -R pnh:pnh [^\n]*/app/archive')

    @unittest.skipUnless(shutil.which('docker'), 'docker CLI nicht vorhanden')
    def test_compose_config_accepts_the_file(self):
        result = subprocess.run(['docker', 'compose', '-f', str(ROOT / 'compose.yaml'), 'config'],
                                capture_output=True, text=True, cwd=ROOT)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn('target: /app/archive', result.stdout)


if __name__ == '__main__':
    unittest.main()
