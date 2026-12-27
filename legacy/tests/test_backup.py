from datetime import datetime, timezone
from pathlib import Path
import hashlib
import io
import json
import tarfile
import tempfile
import unittest

from scripts.backup import BackupError, FORMAT, MANIFEST, create_backup, restore_backup
from scripts.provider_budget import Budget


def _write(path, data):
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(data if isinstance(data, bytes) else data.encode('utf-8'))


class BackupTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        base = Path(self.temp.name)
        self.source = base / 'quelle'
        self.archive = base / 'archiv'
        self.dest = base / 'sicherungen'
        self.target = base / 'ziel'
        self.target.mkdir()
        self.moment = datetime(2026, 12, 25, 8, 0, tzinfo=timezone.utc)
        config = json.dumps({'archive': {'path': str(self.archive)}})
        _write(self.source / 'config.json', config)
        _write(self.source / 'VERSION', '0.2\n')
        budget = Budget(self.source / 'state' / 'usage.sqlite', monthly_budget_eur=5, per_run_budget_eur=5)
        budget.reserve('app', 'lauf-1', 'mock', '0.50', {'tokens': 12})
        _write(self.source / 'state' / 'service' / 'state.json',
               json.dumps({'produced': {'morgen': '2026-12-25T06:05:00Z'}, 'jobs': {}, 'interrupted': []}))
        _write(self.archive / '2026' / '12' / '25' / 'show' / 'b1' / 'video.mp4', b'video-bytes')
        _write(self.archive / '2026' / '12' / '25' / 'show' / 'b1' / 'manifest.json', '{}')

    def _backup(self):
        return create_backup(self.dest, root=self.source, now=self.moment)

    def _restore_root(self):
        _write(self.target / 'config.json', json.dumps({'archive': {'path': str(self.target.parent / 'neues-archiv')}}))
        return self.target

    def test_roundtrip_restores_config_archive_and_counters(self):
        backup, manifest = self._backup()
        self.assertEqual(manifest['format'], FORMAT)
        self.assertEqual(manifest['version'], '0.2')
        self.assertIn('state/usage.sqlite', manifest['dateien'])
        self.assertEqual(backup.stat().st_mode & 0o777, 0o600)

        root = self._restore_root()
        (root.parent / 'neues-archiv').mkdir()
        with self.assertRaises(BackupError):  # eine vorhandene config.json wird nicht still überschrieben
            restore_backup(backup, root=root, apply=True, now=self.moment)
        summary = restore_backup(backup, root=root, apply=True, replace=True, now=self.moment)
        self.assertTrue(summary['ausgefuehrt'])
        self.assertEqual((root / 'config.json').read_text(encoding='utf-8'),
                         (self.source / 'config.json').read_text(encoding='utf-8'))
        restored = root.parent / 'neues-archiv' / '2026' / '12' / '25' / 'show' / 'b1' / 'video.mp4'
        self.assertEqual(restored.read_bytes(), b'video-bytes')
        counters = Budget(root / 'state' / 'usage.sqlite', monthly_budget_eur=5, per_run_budget_eur=5).summary('app', 'lauf-1')
        self.assertEqual(counters['providers']['mock']['reserved_eur'], '0.50')
        self.assertEqual(json.loads((root / 'state' / 'service' / 'state.json').read_text(encoding='utf-8'))['produced'],
                         {'morgen': '2026-12-25T06:05:00Z'})

    def test_job_state_is_optional_and_older_backups_still_restore(self):
        backup, manifest = self._backup()
        self.assertIn('state/service/state.json', manifest['dateien'])
        without_state = Path(self.temp.name) / 'ohne-zustand.tar.gz'
        files = self._members(backup, manifest)
        del files['state/service/state.json'], manifest['dateien']['state/service/state.json']
        self._craft(without_state, manifest, files)
        root = self._restore_root()
        (root.parent / 'neues-archiv').mkdir()
        restore_backup(without_state, root=root, apply=True, replace=True, now=self.moment)
        self.assertTrue((root / 'config.json').is_file())
        self.assertFalse((root / 'state' / 'service' / 'state.json').exists())

    def test_broken_job_state_changes_nothing(self):
        backup, manifest = self._backup()
        files = self._members(backup, manifest)
        broken = b'{"produced":'
        files['state/service/state.json'] = broken
        manifest['dateien']['state/service/state.json'] = {'sha256': hashlib.sha256(broken).hexdigest(),
                                                           'bytes': len(broken)}
        damaged = Path(self.temp.name) / 'zustand-kaputt.tar.gz'
        self._craft(damaged, manifest, files)
        root = self._restore_root()
        (root.parent / 'neues-archiv').mkdir()
        with self.assertRaises(BackupError):
            restore_backup(damaged, root=root, apply=True, replace=True, now=self.moment)
        self.assertFalse((root / 'state' / 'service' / 'state.json').exists())
        self.assertEqual(list(root.rglob('*.teil')), [])

    def test_partial_restore_keeps_counters_and_archive(self):
        backup, _ = self._backup()
        root = self._restore_root()
        (root.parent / 'neues-archiv').mkdir()
        budget = Budget(root / 'state' / 'usage.sqlite', monthly_budget_eur=5, per_run_budget_eur=5)
        budget.reserve('app', 'lauf-2', 'mock', '0.25')
        summary = restore_backup(backup, root=root, apply=True, replace=True, only=['config'], now=self.moment)
        self.assertTrue(summary['ausgefuehrt'])
        self.assertEqual(summary['dateien'], 1)
        self.assertEqual((root / 'config.json').read_text(encoding='utf-8'),
                         (self.source / 'config.json').read_text(encoding='utf-8'))
        kept = list(root.glob('config.json.vor-wiederherstellung-*'))
        self.assertEqual(len(kept), 1)
        self.assertIn('neues-archiv', kept[0].read_text(encoding='utf-8'))
        counters = Budget(root / 'state' / 'usage.sqlite', monthly_budget_eur=5, per_run_budget_eur=5).summary('app', 'lauf-2')
        self.assertEqual(counters['providers']['mock']['reserved_eur'], '0.25')
        self.assertEqual(list((root.parent / 'neues-archiv').iterdir()), [])

    def test_partial_restore_rejects_area_missing_in_backup(self):
        backup, manifest = self._backup()
        files = self._members(backup, manifest)
        del files['state/service/state.json'], manifest['dateien']['state/service/state.json']
        without_state = Path(self.temp.name) / 'ohne-zustand.tar.gz'
        self._craft(without_state, manifest, files)
        with self.assertRaises(BackupError):
            restore_backup(without_state, root=self._restore_root(), only=['zustand'])
        with self.assertRaises(BackupError):
            restore_backup(backup, root=self._restore_root(), only=['alles'])

    def test_dry_run_changes_nothing(self):
        backup, _ = self._backup()
        root = self._restore_root()
        (root.parent / 'neues-archiv').mkdir()
        summary = restore_backup(backup, root=root, apply=False)
        self.assertFalse(summary['ausgefuehrt'])
        self.assertFalse((root / 'state').exists())
        self.assertEqual(list((root.parent / 'neues-archiv').iterdir()), [])

    def test_existing_files_need_replace_and_are_kept_aside(self):
        backup, _ = self._backup()
        root = self._restore_root()
        (root.parent / 'neues-archiv').mkdir()
        with self.assertRaises(BackupError):
            restore_backup(backup, root=root, apply=True)
        restore_backup(backup, root=root, apply=True, replace=True, now=self.moment)
        kept = list(root.glob('config.json.vor-wiederherstellung-*'))
        self.assertEqual(len(kept), 1)
        self.assertIn('neues-archiv', kept[0].read_text(encoding='utf-8'))

    def test_missing_archive_stops_backup_but_allows_config_restore(self):
        backup, _ = self._backup()
        root = Path(self.temp.name) / 'ohne-archiv'
        _write(root / 'config.json', json.dumps({'title': 'eigene Fassung'}))
        with self.assertRaises(BackupError):
            create_backup(self.dest, root=root, now=self.moment)
        restore_backup(backup, root=root, apply=True, replace=True, only=['config'], now=self.moment)
        self.assertEqual((root / 'config.json').read_text(encoding='utf-8'),
                         (self.source / 'config.json').read_text(encoding='utf-8'))

    def test_destination_inside_repository_is_refused(self):
        with self.assertRaises(BackupError):
            create_backup(self.source / 'sicherung', root=self.source, now=self.moment)

    def test_tampered_checksum_changes_nothing(self):
        backup = Path(self.temp.name) / 'kaputt.tar.gz'
        manifest = {'format': FORMAT, 'erstellt_utc': 'x', 'version': '0.2',
                    'dateien': {'config.json': {'sha256': '0' * 64, 'bytes': 2}}}
        self._craft(backup, manifest, {'config.json': b'{}'})
        root = self._restore_root()
        before = (root / 'config.json').read_bytes()
        with self.assertRaises(BackupError):
            restore_backup(backup, root=root, apply=True, replace=True)
        self.assertEqual((root / 'config.json').read_bytes(), before)
        self.assertEqual(list(root.glob('*.teil')), [])

    def test_unexpected_member_is_refused(self):
        backup = Path(self.temp.name) / 'fremd.tar.gz'
        data = b'{}'
        manifest = {'format': FORMAT, 'erstellt_utc': 'x', 'version': '',
                    'dateien': {'config.json': {'sha256': hashlib.sha256(data).hexdigest(), 'bytes': len(data)}}}
        self._craft(backup, manifest, {'config.json': data, '../../evil': b'x'})
        with self.assertRaises(BackupError):
            restore_backup(backup, root=self._restore_root(), apply=True)

    def test_unsafe_manifest_name_is_refused(self):
        backup = Path(self.temp.name) / 'pfad.tar.gz'
        data = b'x'
        manifest = {'format': FORMAT, 'erstellt_utc': 'x', 'version': '',
                    'dateien': {'/etc/passwd': {'sha256': hashlib.sha256(data).hexdigest(), 'bytes': 1}}}
        self._craft(backup, manifest, {'/etc/passwd': data})
        with self.assertRaises(BackupError):
            restore_backup(backup, root=self._restore_root(), apply=False)

    @staticmethod
    def _members(backup, manifest):
        with tarfile.open(backup) as tar:
            return {name: tar.extractfile(name).read() for name in manifest['dateien']}

    def _craft(self, path, manifest, files):
        with tarfile.open(path, 'w:gz') as tar:
            blob = json.dumps(manifest).encode('utf-8')
            info = tarfile.TarInfo(MANIFEST)
            info.size = len(blob)
            tar.addfile(info, io.BytesIO(blob))
            for name, data in files.items():
                info = tarfile.TarInfo(name)
                info.size = len(data)
                tar.addfile(info, io.BytesIO(data))


if __name__ == '__main__':
    unittest.main()
