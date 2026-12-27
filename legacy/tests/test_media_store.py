import hashlib
from pathlib import Path
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
import media_store  # noqa: E402


class FakeApi:
    tag = 'medien'

    def __init__(self, files=None, exists=True):
        self.store = dict(files or {})
        self.exists = exists
        self.uploads, self.deletes = [], []

    def _asset(self, name, data):
        return {'id': name, 'name': name, 'size': len(data),
                'digest': 'sha256:' + hashlib.sha256(data).hexdigest()}

    def release(self, create=False):
        if not self.exists and create:
            self.exists = True
        return {'id': 1} if self.exists else None

    def assets(self, release):
        return [self._asset(n, d) for n, d in sorted(self.store.items())]

    def download(self, asset):
        return self.store[asset['name']]

    def upload(self, release, name, path):
        self.uploads.append(name)
        self.store[name] = path.read_bytes()

    def delete(self, asset):
        self.deletes.append(asset['name'])
        del self.store[asset['name']]


class MediaStoreTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.root = Path(self.tmp.name)

    def tearDown(self):
        self.tmp.cleanup()

    def write(self, relative, data):
        path = self.root / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(data)

    def test_names_round_trip(self):
        name = media_store.asset_name('docs/broadcasts/20261201T085725Z.mp4')
        self.assertEqual(name, 'docs--broadcasts--20261201T085725Z.mp4')
        self.assertEqual(media_store.relative_path(name), 'docs/broadcasts/20261201T085725Z.mp4')

    def test_scopes_do_not_overlap(self):
        self.assertTrue(media_store.in_scope('docs/latest.mp4', 'broadcast'))
        self.assertFalse(media_store.in_scope('docs/latest.mp4', 'short'))
        self.assertTrue(media_store.in_scope('docs/short-update-audio/abc.wav', 'short'))
        self.assertFalse(media_store.in_scope('docs/broadcasts/x/y.mp4', 'broadcast'))
        self.assertTrue(media_store.in_scope('demos/newsshow-demo.mp4', 'all'))

    def test_pull_restores_missing_and_changed_files(self):
        api = FakeApi({'docs--latest.mp4': b'new', 'docs--short-update-audio--a.wav': b'wav'})
        self.write('docs/latest.mp4', b'old')
        media_store.pull(api, self.root, 'all')
        self.assertEqual((self.root / 'docs/latest.mp4').read_bytes(), b'new')
        self.assertEqual((self.root / 'docs/short-update-audio/a.wav').read_bytes(), b'wav')

    def test_pull_without_release_is_empty(self):
        api = FakeApi(exists=False)
        media_store.pull(api, self.root, 'all')
        self.assertEqual(media_store.pulled_names(self.root, 'broadcast'), set())

    def test_push_uploads_changes_and_removes_rotated_files(self):
        api = FakeApi({'docs--latest.mp4': b'v1', 'docs--broadcasts--A.mp4': b'a',
                       'docs--short-update-audio--s.wav': b's'})
        media_store.pull(api, self.root, 'all')
        (self.root / 'docs/broadcasts/A.mp4').unlink()
        self.write('docs/broadcasts/B.mp4', b'b')
        self.write('docs/latest.mp4', b'v2')
        media_store.push(api, self.root, 'broadcast')
        self.assertEqual(sorted(api.uploads), ['docs--broadcasts--B.mp4', 'docs--latest.mp4'])
        self.assertIn('docs--broadcasts--A.mp4', api.deletes)
        # Other scopes stay untouched.
        self.assertIn('docs--short-update-audio--s.wav', api.store)

    def test_push_without_pull_never_deletes(self):
        api = FakeApi({'docs--broadcasts--A.mp4': b'a'})
        self.write('docs/latest.mp4', b'v')
        media_store.push(api, self.root, 'broadcast')
        self.assertIn('docs--broadcasts--A.mp4', api.store)
        self.assertEqual(api.deletes, [])

    def test_push_keeps_assets_added_after_pull(self):
        api = FakeApi({})
        media_store.pull(api, self.root, 'short')
        api.store['docs--short-update-video--late.mp4'] = b'x'
        media_store.push(api, self.root, 'short')
        self.assertIn('docs--short-update-video--late.mp4', api.store)

    def test_push_creates_release(self):
        api = FakeApi(exists=False)
        self.write('demos/newsshow-demo.mp4', b'demo')
        media_store.push(api, self.root, 'demo')
        self.assertEqual(api.uploads, ['demos--newsshow-demo.mp4'])


if __name__ == '__main__':
    unittest.main()
