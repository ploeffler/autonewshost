"""Broadcast archive: JSON index, archive page and permanent video store (T030, T260, Q15).

* Every finished broadcast is added to ``docs/archive.json`` (metadata only:
  date, show, stories, sources, video link) and listed on ``docs/archive.html``.
* Publishing does not wait for the archive (decision Peter, 25.12.2026). A
  missing or failing archive marks the broadcast ``archive_pending`` and prints
  an ALARM line; the edition is still published.
* The sandbox that produces the broadcast does not store anything. It writes a
  delivery bundle (``write_delivery``) outside ``docs/``: the files plus
  ``manifest.json`` and ``SHA256SUMS``. A script on Peter's computer runs
  ``python3 scripts/archive_store.py deliver <bundle>``: it checks every file
  against ``SHA256SUMS`` and only then stores it under
  ``YYYY/MM/DD/<show_id>/<production_id>/<variant_id>.<ext>`` with a manifest.
  Any mismatch stores nothing and exits with status 1 (alarm).
* Nothing in this module deletes archived files. Existing files are never
  overwritten; repeating the same archive step is a no-op. Only the temporary
  publication copies under ``docs/broadcasts/`` are rotated (broadcast_archive.py).
"""
import datetime as dt
import hashlib
import html
import json
import os
import re
import shutil
from pathlib import Path
from zoneinfo import ZoneInfo

ROOT = Path(__file__).resolve().parents[1]
FILES = (('video', '.mp4'), ('transcript', '.txt'),
         ('subtitles', '.vtt'), ('subtitle_download', '.srt'))
DEFAULT_VARIANT = 'main'
# (record key, file in the delivery bundle, suffix of the archived file)
DELIVERY = (('video', 'video.mp4', '.mp4'), ('transcript', 'transcript.txt', '.txt'),
            ('subtitles', 'subtitles.de.vtt', '.vtt'), ('subtitle_download', 'subtitles.de.srt', '.srt'))
SUMS = 'SHA256SUMS'
SHA_LINE = re.compile(r'([0-9a-f]{64})  \*?([A-Za-z0-9._-]+)')
SAFE_ID = re.compile(r'[A-Za-z0-9][A-Za-z0-9_-]{0,63}')
WEEKDAYS = ('Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag')


class ArchiveError(RuntimeError):
    pass


def archive_root(config, env=None, root=ROOT):
    """Return the configured archive directory; the archive is mandatory, so a missing path is an error."""
    env = os.environ if env is None else env
    raw = env.get('PNH_ARCHIVE_PATH') or (config.get('archive') or {}).get('path') or ''
    if not str(raw).strip():
        raise ArchiveError('No archive path configured (archive.path or PNH_ARCHIVE_PATH); edition not published')
    path = Path(str(raw)).expanduser()
    return path if path.is_absolute() else Path(root) / path


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as source:
        for block in iter(lambda: source.read(1 << 20), b''):
            digest.update(block)
    return digest.hexdigest()


def store_file(source, target):
    """Copy without ever overwriting: temp file, verify, then publish atomically."""
    source, target = Path(source), Path(target)
    expected = sha256(source)
    if target.exists():
        if sha256(target) == expected:
            return expected  # same archive step repeated
        raise ArchiveError(f'{target.name} already archived with different content')
    target.parent.mkdir(parents=True, exist_ok=True)
    temporary = target.with_name(f'.{target.name}.{os.getpid()}.part')
    try:
        with open(source, 'rb') as reader, open(temporary, 'wb') as writer:
            for block in iter(lambda: reader.read(1 << 20), b''):
                writer.write(block)
            writer.flush()
            os.fsync(writer.fileno())
        if temporary.stat().st_size != source.stat().st_size or sha256(temporary) != expected:
            raise ArchiveError(f'{target.name}: copy incomplete')
        try:
            os.link(temporary, target)  # fails if the target appeared meanwhile: no overwrite
        except FileExistsError:
            if sha256(target) != expected:
                raise ArchiveError(f'{target.name} already archived with different content') from None
        except OSError:
            if target.exists():
                raise ArchiveError(f'{target.name} appeared during archiving') from None
            os.replace(temporary, target)
    except OSError as exc:
        raise ArchiveError(f'Archive storage failed: {type(exc).__name__}') from exc
    finally:
        temporary.unlink(missing_ok=True)
    return expected


def _read(path, default):
    try:
        return json.loads(Path(path).read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return default


def build_record(docs, config):
    docs = Path(docs)
    entries = _read(docs / 'broadcasts.json', {}).get('broadcasts', [])
    if not entries:
        raise ArchiveError('No broadcast to archive')
    entry = max(entries, key=lambda e: e['created_at'])
    show = str(config.get('show_id') or 'main')
    if not SAFE_ID.fullmatch(show) or not SAFE_ID.fullmatch(entry['id']):
        raise ArchiveError('Unsafe show or broadcast ID')
    zone_name = (config.get('automation') or {}).get('timezone') or 'UTC'
    local = dt.datetime.fromtimestamp(entry['created_at'], dt.timezone.utc).astimezone(ZoneInfo(zone_name))
    manifest = _read(docs / 'articles.json', {})
    stories = []
    if manifest.get('broadcast') == entry['id']:
        stories = [{'title': a['title'], 'page': a['path'], 'category': a.get('category'),
                    'sources': a.get('sources', [])} for a in manifest.get('articles', [])]
    return entry, {
        'id': entry['id'], 'show': show, 'title': entry.get('title', ''),
        'created_at': entry['created_at'],
        'created_utc': dt.datetime.fromtimestamp(entry['created_at'], dt.timezone.utc).isoformat(),
        'timezone': zone_name, 'local_date': local.date().isoformat(), 'local_time': local.strftime('%H:%M'),
        'stories': stories,
        'sources': [s.get('url') for s in entry.get('sources', []) if str(s.get('url', '')).startswith(('https://', 'http://'))],
        'video': entry.get('video'), 'archived': False}


def _store_broadcast(docs, entry, record, target_root, variant):
    """Copy the broadcast files into the archive and write its manifest. Never overwrites."""
    day = record['local_date'].split('-')
    folder = target_root.joinpath(*day, record['show'], record['id'])
    files = {}
    for key, _bundle_name, suffix in DELIVERY:
        relative = entry.get(key)
        if relative and (docs / relative).is_file():
            files[variant + suffix] = {'sha256': store_file(docs / relative, folder / (variant + suffix)),
                                       'bytes': (docs / relative).stat().st_size}
    if variant + '.mp4' not in files:
        raise ArchiveError('Broadcast video missing; nothing archived')
    # One manifest per production; further variants are added to it, earlier entries are kept.
    manifest_path = folder / 'manifest.json'
    previous = _read(manifest_path, {})
    manifest = {**{k: v for k, v in record.items() if k not in ('video', 'archived', 'archive_pending', 'archive_error')},
                'files': {**previous.get('files', {}), **files},
                'archived_at': previous.get('archived_at') or dt.datetime.now(dt.timezone.utc).isoformat()}
    if manifest != previous:
        temporary = folder / '.manifest.json.part'
        temporary.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
        os.replace(temporary, manifest_path)
    return '/'.join([*day, record['show'], record['id']])


def persist_edition(docs, config, root=ROOT, env=None, variant=DEFAULT_VARIANT):
    """Refresh archive.json/archive.html for the newest broadcast and try to archive it.

    Publishing is not blocked: if the archive is missing or fails, the record is
    marked ``archive_pending`` and an ALARM line is printed. The copy is then
    stored from the delivery bundle (see ``archive_delivery``).
    """
    docs = Path(docs)
    if not SAFE_ID.fullmatch(str(variant)):
        raise ArchiveError('Unsafe variant ID')
    entry, record = build_record(docs, config)
    try:
        target_root = archive_root(config, env, root)
        record.update(archived=True, archive_dir=_store_broadcast(docs, entry, record, target_root, variant))
    except ArchiveError as exc:
        record.update(archived=False, archive_pending=True, archive_error=str(exc))
        print(f'ALARM archive pending for {record["show"]}/{record["id"]}: {exc}')
    index = _read(docs / 'archive.json', {}).get('broadcasts', [])
    index = [r for r in index if not (r.get('id') == record['id'] and r.get('show') == record['show'])] + [record]
    index.sort(key=lambda r: r['created_at'], reverse=True)
    (docs / 'archive.json').write_text(json.dumps({'version': 1, 'broadcasts': index}, ensure_ascii=False, indent=1) + '\n',
                                       encoding='utf-8')
    (docs / 'archive.html').write_text(render_page(index, docs, config), encoding='utf-8')
    return record


def _slug(text):
    slug = re.sub(r'[^a-z0-9]+', '-', str(text).lower()).strip('-')
    return slug or 'sendung'


def delivery_root(env=None, root=ROOT):
    env = os.environ if env is None else env
    raw = env.get('PNH_DELIVERY_PATH') or ''
    if not str(raw).strip():
        return Path(root) / 'out' / 'delivery'
    path = Path(str(raw)).expanduser()
    return path if path.is_absolute() else Path(root) / path


def write_delivery(docs, config, out_root):
    """Sandbox side: write the delivery bundle ``<title>-<date>-<time>/`` outside ``docs/``.

    Holds the broadcast files, ``manifest.json`` and ``SHA256SUMS``. Publishing
    the bundle (artifact or release) is not part of this module.
    """
    docs = Path(docs)
    entry, record = build_record(docs, config)
    bundle = Path(out_root) / '-'.join([_slug(config.get('title') or record['show']), record['local_date'],
                                         record['local_time'].replace(':', '')])
    bundle.mkdir(parents=True, exist_ok=True)
    copied = []
    for key, bundle_name, _suffix in DELIVERY:
        relative = entry.get(key)
        if relative and (docs / relative).is_file():
            shutil.copyfile(docs / relative, bundle / bundle_name)
            copied.append(bundle_name)
    if 'video.mp4' not in copied:
        raise ArchiveError('Broadcast video missing; no delivery written')
    manifest = {k: v for k, v in record.items() if k not in ('video', 'archived', 'archive_pending', 'archive_error')}
    manifest['variant'] = DEFAULT_VARIANT
    (bundle / 'manifest.json').write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    names = sorted([*copied, 'manifest.json'])
    (bundle / SUMS).write_text(''.join(f'{sha256(bundle / name)}  {name}\n' for name in names), encoding='utf-8')
    return bundle


def read_checksums(bundle):
    path = Path(bundle) / SUMS
    try:
        lines = path.read_text(encoding='utf-8').splitlines()
    except OSError as exc:
        raise ArchiveError(f'{SUMS} missing or unreadable') from exc
    sums = {}
    for line in lines:
        if not line.strip():
            continue
        match = SHA_LINE.fullmatch(line)
        if not match:
            raise ArchiveError(f'{SUMS}: malformed line')
        sums[match.group(2)] = match.group(1)
    return sums


def archive_delivery(bundle, config, root=ROOT, env=None, variant=DEFAULT_VARIANT):
    """Peter's computer: verify every file of the bundle against SHA256SUMS, then store it.

    Any mismatch, missing file or storage error raises ``ArchiveError`` and stores nothing new.
    """
    bundle = Path(bundle)
    if not SAFE_ID.fullmatch(str(variant)):
        raise ArchiveError('Unsafe variant ID')
    sums = read_checksums(bundle)
    if 'manifest.json' not in sums or 'video.mp4' not in sums:
        raise ArchiveError(f'{SUMS} must list manifest.json and video.mp4')
    for name, digest in sums.items():
        path = bundle / name
        if not path.is_file() or sha256(path) != digest:
            raise ArchiveError(f'{name}: checksum mismatch or missing; nothing archived')
    manifest = _read(bundle / 'manifest.json', None)
    if not isinstance(manifest, dict):
        raise ArchiveError('manifest.json unreadable')
    show, production = str(manifest.get('show', '')), str(manifest.get('id', ''))
    day = str(manifest.get('local_date', ''))
    if not (SAFE_ID.fullmatch(show) and SAFE_ID.fullmatch(production) and re.fullmatch(r'\d{4}-\d{2}-\d{2}', day)):
        raise ArchiveError('Unsafe or incomplete manifest')
    target_root = archive_root(config, env, root)
    entry = {key: name for key, name, _suffix in DELIVERY if name in sums}
    record = {**manifest, 'video': None}
    # The archive copies are named after the variant; the bundle files keep their names.
    folder = target_root.joinpath(*day.split('-'), show, production)
    files = {}
    for key, bundle_name, suffix in DELIVERY:
        if bundle_name in sums:
            files[variant + suffix] = {'sha256': store_file(bundle / bundle_name, folder / (variant + suffix)),
                                       'bytes': (bundle / bundle_name).stat().st_size}
    previous = _read(folder / 'manifest.json', {})
    stored = {**{k: v for k, v in manifest.items() if k != 'variant'}, 'variant': variant,
              'files': {**previous.get('files', {}), **files},
              'archived_at': previous.get('archived_at') or dt.datetime.now(dt.timezone.utc).isoformat()}
    if stored != previous:
        temporary = folder / '.manifest.json.part'
        temporary.write_text(json.dumps(stored, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
        os.replace(temporary, folder / 'manifest.json')
    return folder


def main(argv=None):
    """Command line for Peter's computer: ``archive_store.py deliver <bundle-dir>``."""
    import argparse
    parser = argparse.ArgumentParser(description='Store a delivered broadcast bundle in the permanent archive.')
    sub = parser.add_subparsers(dest='command', required=True)
    deliver = sub.add_parser('deliver', help='verify SHA256SUMS and store the bundle')
    deliver.add_argument('bundle', type=Path)
    deliver.add_argument('--config', type=Path, default=ROOT / 'config.json')
    args = parser.parse_args(argv)
    config = _read(args.config, None)
    if not isinstance(config, dict):
        print(f'ALARM cannot read {args.config}; nothing archived')
        return 1
    try:
        folder = archive_delivery(args.bundle, config)
    except ArchiveError as exc:
        print(f'ALARM archive failed: {exc}')
        return 1
    print(f'Archived to {folder}')
    return 0


def render_page(records, docs, config):
    """Static list of past broadcasts grouped by local date, newest first."""
    docs = Path(docs)
    esc = html.escape
    days = {}
    for record in records:
        days.setdefault(record['local_date'], []).append(record)
    sections = []
    for day in sorted(days, reverse=True):
        date = dt.date.fromisoformat(day)
        heading = f'{WEEKDAYS[date.weekday()]}, {date.strftime("%d.%m.%Y")}'
        items = []
        for record in sorted(days[day], key=lambda r: r['created_at'], reverse=True):
            links = []
            if record.get('video') and (docs / record['video']).is_file():
                links.append(f"<a href='{esc(record['video'], quote=True)}'>Video</a>")
            if record.get('archived'):
                links.append("<span class='badge'>dauerhaft archiviert</span>")
            stories = ''.join(
                (f"<li><a href='{esc(s['page'], quote=True)}'>{esc(s['title'])}</a></li>"
                 if s.get('page') and (docs / s['page']).is_file() else
                 f"<li>{esc(s['title'])}" + (f" – <a rel='noopener noreferrer' href='{esc(s['sources'][0], quote=True)}'>Quelle</a>"
                                             if s.get('sources') else '') + '</li>')
                for s in record.get('stories', []))
            items.append(
                f"<li class='archive-entry'><h3><time datetime='{esc(record['created_utc'])}'>{esc(record['local_time'])}</time> "
                f"{esc(record['title'])} <span class='show'>({esc(record['show'])})</span></h3>"
                + (f"<p>{' · '.join(links)}</p>" if links else '')
                + (f"<ul>{stories}</ul>" if stories else '') + '</li>')
        sections.append(f"<section aria-labelledby='day-{day}'><h2 id='day-{day}'>{esc(heading)}</h2>"
                        f"<ol class='archive-list'>{''.join(items)}</ol></section>")
    title = esc(str(config.get('title', 'PersonalNewsHost')))
    return ("<!doctype html><html lang='de'><head><meta charset='utf-8'>"
            "<meta name='viewport' content='width=device-width,initial-scale=1'>"
            f"<title>Archiv – {title}</title><link rel='stylesheet' href='site.css'>"
            "<style>body{font:1.05rem/1.55 system-ui;max-width:900px;margin:2rem auto;padding:0 1rem}"
            ".archive-list{list-style:none;padding:0}.archive-entry{border-top:1px solid var(--border);padding:.8rem 0}"
            ".archive-entry h3{font-size:1.05rem;margin:0 0 .3rem}.show{color:var(--muted);font-weight:400}"
            ".badge{font-size:.8rem;border:1px solid var(--border);border-radius:5px;padding:1px 6px;color:var(--muted)}</style>"
            "</head><body><main><nav><a href='index.html'>← Zur Startseite</a></nav>"
            f"<h1>Archiv</h1><p>{len(records)} Sendungen, nach Datum sortiert. Videos sind öffentlich nur für die "
            "letzten Sendungen abrufbar; dauerhaft archivierte Sendungen liegen im Archivspeicher des Betreibers.</p>"
            + (''.join(sections) or '<p>Noch keine Sendungen archiviert.</p>')
            + "</main><script src='theme.js'></script></body></html>\n")


if __name__ == '__main__':
    raise SystemExit(main())
