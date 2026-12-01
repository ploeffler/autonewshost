#!/usr/bin/env python3
"""Sendungsmedien außerhalb von Git: Ablage als Anhänge des Releases „medien“.

Videos und Audiodateien der Sendung werden nicht eingecheckt (PNH-Issue #208, P7).
Die Workflows holen sie vor der Produktion aus dem Release (``pull``), legen neue
und geänderte Dateien danach wieder ab (``push``) und veröffentlichen die Seite
samt Medien als Pages-Artefakt.

Dateinamen: Pfad relativ zum Repository, ``/`` wird zu ``--``
(``docs/broadcasts/20261201T085725Z.mp4`` → ``docs--broadcasts--20261201T085725Z.mp4``).

Sicherheit: ``push`` löscht nur Anhänge, die beim letzten ``pull`` in diesem
Arbeitsverzeichnis vorhanden waren und lokal nicht mehr existieren (rotiert).
Ohne vorherigen ``pull`` wird nichts gelöscht. ``pull`` bricht bei jedem Fehler ab,
damit eine unvollständige Kopie nie als Löschauftrag gilt.

Aufruf (in Workflows, mit ``GITHUB_TOKEN`` und ``GITHUB_REPOSITORY``)::

    python3 scripts/media_store.py pull [--scope all|broadcast|short|demo]
    python3 scripts/media_store.py push --scope broadcast
    python3 scripts/media_store.py list
"""
import argparse
import fnmatch
import hashlib
import json
import os
from pathlib import Path
import sys
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
TAG = 'medien'
STATE = Path('.cache') / 'media-store.json'
SCOPES = {
    'broadcast': ('docs/latest.mp4', 'docs/broadcasts/*.mp4'),
    'short': ('docs/short-update-audio/*.wav', 'docs/short-update-video/*.mp4'),
    'demo': ('demos/newsshow-demo.mp4',),
}
SCOPES['all'] = tuple(p for name in ('broadcast', 'short', 'demo') for p in SCOPES[name])
CONTENT_TYPES = {'.mp4': 'video/mp4', '.wav': 'audio/wav'}
API = 'https://api.github.com'
UPLOADS = 'https://uploads.github.com'


class StoreError(RuntimeError):
    pass


def asset_name(relative):
    return str(relative).replace('/', '--')


def relative_path(name):
    return name.replace('--', '/')


def in_scope(relative, scope):
    return any(fnmatch.fnmatchcase(relative, pattern) and relative.count('/') == pattern.count('/')
               for pattern in SCOPES[scope])


def local_files(root, scope):
    found = {}
    for pattern in SCOPES[scope]:
        for path in sorted(Path(root).glob(pattern)):
            if path.is_file():
                found[path.relative_to(root).as_posix()] = path
    return found


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as stream:
        for block in iter(lambda: stream.read(1 << 20), b''):
            digest.update(block)
    return 'sha256:' + digest.hexdigest()


def same(path, asset):
    if path.stat().st_size != asset.get('size'):
        return False
    digest = asset.get('digest')
    return sha256(path) == digest if digest else True


class _NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class GitHub:
    """Minimal REST client; the download redirect is followed without credentials."""

    def __init__(self, repository, token, tag=TAG):
        self.repository, self.token, self.tag = repository, token, tag
        self._opener = urllib.request.build_opener(_NoRedirect)

    def _request(self, method, url, data=None, headers=None, raw=False):
        request = urllib.request.Request(url, data=data, method=method)
        request.add_header('Accept', 'application/vnd.github+json')
        request.add_header('X-GitHub-Api-Version', '2022-11-28')
        if self.token:
            request.add_header('Authorization', 'Bearer ' + self.token)
        for key, value in (headers or {}).items():
            request.add_header(key, value)
        try:
            with self._opener.open(request, timeout=120) as response:
                body = response.read()
        except urllib.error.HTTPError as error:
            if error.code in (301, 302, 303, 307, 308) and raw:
                with urllib.request.urlopen(error.headers['Location'], timeout=300) as response:
                    return response.read()
            if error.code == 404:
                return None
            raise StoreError(f'{method} {urllib.parse.urlsplit(url).path}: HTTP {error.code}') from None
        if raw:
            return body
        return json.loads(body) if body else {}

    def release(self, create=False):
        found = self._request('GET', f'{API}/repos/{self.repository}/releases/tags/{self.tag}')
        if found is not None or not create:
            return found
        body = {'tag_name': self.tag, 'name': 'Medienablage',
                'body': 'Sendungsvideos und -audio, verwaltet von scripts/media_store.py. '
                        'Nicht von Hand ändern; Medien liegen nicht im Git-Repository.',
                'make_latest': 'false'}
        return self._request('POST', f'{API}/repos/{self.repository}/releases',
                             json.dumps(body).encode(), {'Content-Type': 'application/json'})

    def assets(self, release):
        result, page = [], 1
        while True:
            batch = self._request('GET', f"{API}/repos/{self.repository}/releases/{release['id']}/assets"
                                  f'?per_page=100&page={page}') or []
            result.extend(batch)
            if len(batch) < 100:
                return result
            page += 1

    def download(self, asset):
        data = self._request('GET', f"{API}/repos/{self.repository}/releases/assets/{asset['id']}",
                             headers={'Accept': 'application/octet-stream'}, raw=True)
        if data is None:
            raise StoreError(f"Anhang {asset['name']} fehlt")
        return data

    def upload(self, release, name, path):
        content_type = CONTENT_TYPES.get(path.suffix, 'application/octet-stream')
        url = (f"{UPLOADS}/repos/{self.repository}/releases/{release['id']}/assets?"
               + urllib.parse.urlencode({'name': name}))
        return self._request('POST', url, path.read_bytes(), {'Content-Type': content_type})

    def delete(self, asset):
        self._request('DELETE', f"{API}/repos/{self.repository}/releases/assets/{asset['id']}")


def pull(api, root, scope):
    root = Path(root)
    release = api.release()
    names = []
    if release is None:
        print(f'Release „{api.tag}“ existiert noch nicht; keine Medien zu holen.')
    else:
        for asset in api.assets(release):
            relative = relative_path(asset['name'])
            if not in_scope(relative, scope):
                continue
            names.append(asset['name'])
            target = root / relative
            if target.is_file() and same(target, asset):
                continue
            target.parent.mkdir(parents=True, exist_ok=True)
            data = api.download(asset)
            if len(data) != asset.get('size'):
                raise StoreError(f"{asset['name']}: Größe passt nicht ({len(data)} statt {asset.get('size')})")
            target.write_bytes(data)
            print(f'geholt: {relative}')
    state = root / STATE
    state.parent.mkdir(parents=True, exist_ok=True)
    previous = json.loads(state.read_text()) if state.is_file() else {}
    previous[scope] = sorted(names)
    state.write_text(json.dumps(previous, indent=1) + '\n')
    print(f'{len(names)} Mediendateien im Bereich „{scope}“.')


def pulled_names(root, scope):
    state = Path(root) / STATE
    if not state.is_file():
        return None
    data = json.loads(state.read_text())
    names = set()
    found = False
    for pulled_scope, entries in data.items():
        if pulled_scope == scope or pulled_scope == 'all':
            found = True
            names.update(n for n in entries if in_scope(relative_path(n), scope))
    return names if found else None


def push(api, root, scope):
    root = Path(root)
    release = api.release(create=True)
    existing = {a['name']: a for a in api.assets(release) if in_scope(relative_path(a['name']), scope)}
    files = local_files(root, scope)
    uploaded = 0
    for relative, path in files.items():
        name = asset_name(relative)
        asset = existing.get(name)
        if asset is not None and same(path, asset):
            continue
        if asset is not None:
            api.delete(asset)
        api.upload(release, name, path)
        uploaded += 1
        print(f'abgelegt: {relative}')
    pulled = pulled_names(root, scope)
    removed = 0
    if pulled is None:
        print('Kein vorheriger pull in diesem Arbeitsverzeichnis: es wird nichts gelöscht.')
    else:
        for name, asset in existing.items():
            if name in pulled and relative_path(name) not in files:
                api.delete(asset)
                removed += 1
                print(f'entfernt: {relative_path(name)}')
    print(f'Bereich „{scope}“: {uploaded} abgelegt, {removed} entfernt, {len(files)} lokal.')


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument('command', choices=('pull', 'push', 'list'))
    parser.add_argument('--scope', choices=sorted(SCOPES), default='all')
    parser.add_argument('--root', default=str(ROOT))
    parser.add_argument('--tag', default=os.environ.get('MEDIA_RELEASE_TAG', TAG))
    args = parser.parse_args(argv)
    # Trockenlauf (Issue #52): lesen ja, nie in den Release schreiben oder dort löschen.
    if args.command == 'push' and os.environ.get('TROCKENLAUF', '').strip().lower() in ('1', 'true', 'ja', 'yes', 'on'):
        print(f'Trockenlauf: Medienablage „{args.scope}“ übersprungen (nichts abgelegt, nichts entfernt).')
        return 0
    repository = os.environ.get('GITHUB_REPOSITORY')
    if not repository:
        parser.error('GITHUB_REPOSITORY fehlt')
    api = GitHub(repository, os.environ.get('GITHUB_TOKEN') or os.environ.get('GH_TOKEN'), args.tag)
    try:
        if args.command == 'pull':
            pull(api, args.root, args.scope)
        elif args.command == 'push':
            push(api, args.root, args.scope)
        else:
            release = api.release()
            for asset in api.assets(release) if release else []:
                print(f"{asset['size']:>12}  {relative_path(asset['name'])}")
    except StoreError as error:
        print(f'::error::Medienablage: {error}', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
