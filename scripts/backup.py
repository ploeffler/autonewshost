#!/usr/bin/env python3
"""Sicherung und Wiederherstellung: Archiv, Konfiguration und Verbrauchszähler (Q13, #58, T186).

Eine Sicherung ist ein Archiv ``autonewshost-sicherung-<UTC-Zeit>.tar.gz`` mit:

* ``manifest.json``: Format, Erstellzeit (UTC), Version, SHA-256 und Größe je Datei,
* ``config.json`` (falls vorhanden),
* ``state/usage.sqlite``: Verbrauchszähler und Reservierungen, als konsistente
  Momentaufnahme über die SQLite-Backup-Funktion kopiert,
* ``state/service/state.json``: Jobzustand des Dienstes (zuletzt produzierte
  Slots, laufende und unterbrochene Aufträge), sofern vorhanden,
* ``archiv/…``: das dauerhafte Videoarchiv, sofern ``archive.path`` oder
  ``PNH_ARCHIVE_PATH`` gesetzt ist.

Wiederherstellung prüft zuerst alles: Namen (nur die erwarteten Dateien, keine
absoluten Pfade, keine ``..``), Prüfsummen, Größen, die SQLite-Integrität und den
Jobzustand als JSON.
Erst wenn alle Dateien vollständig und geprüft neben ihrem Ziel liegen, wird
umbenannt. Vorhandene Dateien werden nur mit ``--ersetzen`` ersetzt; die alte
Fassung bleibt dann als ``<Name>.vor-wiederherstellung-<Zeit>`` liegen. Ohne
``--ausfuehren`` zeigt die Wiederherstellung nur den Plan. Mit ``--nur`` werden
nur einzelne Bereiche eingespielt (``config``, ``verbrauch``, ``zustand``,
``archiv``), etwa nach einem Update nur die eigene Konfiguration.

  python3 scripts/backup.py sichern --ziel ~/Sicherungen
  python3 scripts/backup.py wiederherstellen DATEI                 # nur Plan
  python3 scripts/backup.py wiederherstellen DATEI --ausfuehren    # ausführen
  python3 scripts/backup.py wiederherstellen DATEI --nur config --ausfuehren --ersetzen

Vor einer Wiederherstellung Sendung und Dienst anhalten. Eine Sicherung liegt
außerhalb des Repositorys (das Skript verweigert ein Ziel im Repository). Sie
enthält ``config.json`` und damit mögliche Zugangsdaten: Ablage nur auf
geschützten Medien. Logrotation und Speichergrenzen gehören nicht hierher (Q22).
"""
import argparse
import hashlib
import json
import os
import sqlite3
import sys
import tarfile
from contextlib import closing
from datetime import datetime, timezone
from pathlib import Path, PurePosixPath
import tempfile

ROOT = Path(__file__).resolve().parents[1]
FORMAT = 'autonewshost-sicherung-1'
MANIFEST = 'manifest.json'
CONFIG = 'config.json'
USAGE = 'state/usage.sqlite'
SERVICE_STATE = 'state/service/state.json'  # Pfad wie scripts/service.py, service_paths()
ARCHIVE_PREFIX = 'archiv/'
AREAS = {'config': CONFIG, 'verbrauch': USAGE, 'zustand': SERVICE_STATE, 'archiv': ARCHIVE_PREFIX}
CHUNK = 1024 * 1024


class BackupError(RuntimeError):
    pass


if __package__ in (None, ''):
    sys.path.insert(0, str(ROOT))
from scripts.archive_store import ArchiveError, archive_root  # noqa: E402


def _sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        for block in iter(lambda: handle.read(CHUNK), b''):
            digest.update(block)
    return digest.hexdigest()


def _load_config(root):
    path = Path(root) / CONFIG
    if not path.is_file():
        return {}
    try:
        return json.loads(path.read_text(encoding='utf-8'))
    except (OSError, ValueError) as error:
        raise BackupError(f'{CONFIG} ist nicht lesbar: {error.__class__.__name__}') from None


def _version(root):
    try:
        return (Path(root) / 'VERSION').read_text(encoding='utf-8').strip()
    except OSError:
        return ''


def _safe_arcname(name):
    """Nur die erwarteten Bereiche; alles andere wird abgelehnt."""
    if not isinstance(name, str) or '\\' in name or not name:
        return False
    path = PurePosixPath(name)
    if path.is_absolute() or any(part in ('', '.', '..') for part in path.parts):
        return False
    if name in (CONFIG, USAGE, SERVICE_STATE):
        return True
    return name.startswith(ARCHIVE_PREFIX) and len(path.parts) > 1


def _check_json(path):
    try:
        json.loads(Path(path).read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return False
    return True


def _snapshot_sqlite(source, target):
    with closing(sqlite3.connect(Path(source).resolve().as_uri() + '?mode=ro', uri=True)) as src, \
            closing(sqlite3.connect(target)) as dst:
        src.backup(dst)


def _check_sqlite(path):
    try:
        with closing(sqlite3.connect(path)) as db:
            result = db.execute('PRAGMA integrity_check').fetchone()
    except sqlite3.DatabaseError:
        return False
    return bool(result) and result[0] == 'ok'


def _archive_root(config, root, env):
    """Archivpfad oder ``None``; das Archiv ist seit 0.2 Pflicht, hier aber nicht immer nötig."""
    try:
        return archive_root(config, env=env, root=root)
    except ArchiveError:
        return None


def collect(root=ROOT, env=None):
    """Liste der Quelldateien als (Quelle, Name im Archiv); ohne Archiv wird nicht gesichert."""
    root = Path(root)
    config = _load_config(root)
    items = []
    if (root / CONFIG).is_file():
        items.append((root / CONFIG, CONFIG))
    if (root / USAGE).is_file():
        items.append((root / USAGE, USAGE))
    if (root / SERVICE_STATE).is_file():
        items.append((root / SERVICE_STATE, SERVICE_STATE))
    archive = _archive_root(config, root, env)
    if archive is None:
        raise BackupError('Kein Archivpfad konfiguriert (archive.path oder PNH_ARCHIVE_PATH); Sicherung abgebrochen, damit das Archiv nicht fehlt.')
    if not archive.is_dir():
        raise BackupError('Das konfigurierte Archiv fehlt; Sicherung abgebrochen, damit kein unvollständiges Archiv entsteht.')
    for path in sorted(archive.rglob('*')):
        if path.is_file() and not path.is_symlink():
            items.append((path, ARCHIVE_PREFIX + path.relative_to(archive).as_posix()))
    return items


def create_backup(dest_dir, root=ROOT, env=None, now=None):
    root = Path(root).resolve()
    dest_dir = Path(dest_dir).expanduser().resolve()
    if dest_dir == root or root in dest_dir.parents:
        raise BackupError('Das Ziel liegt im Repository. Sicherungen gehören außerhalb des Repositorys.')
    items = collect(root, env)
    moment = now or datetime.now(timezone.utc)
    dest_dir.mkdir(parents=True, exist_ok=True)
    target = dest_dir / f'autonewshost-sicherung-{moment.strftime("%Y%m%d-%H%M%S")}.tar.gz'
    if target.exists():
        raise BackupError('Eine Sicherung mit diesem Zeitstempel existiert bereits.')
    with tempfile.TemporaryDirectory(prefix='sicherung-') as staging:
        files, sources = {}, {}
        for source, arcname in items:
            if arcname == USAGE:  # konsistente Momentaufnahme statt Kopie einer laufenden Datei
                snap = Path(staging) / 'usage.sqlite'
                _snapshot_sqlite(source, snap)
                source = snap
            sources[arcname] = source
            files[arcname] = {'sha256': _sha256(source), 'bytes': source.stat().st_size}
        manifest = {
            'format': FORMAT,
            'erstellt_utc': moment.astimezone(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),
            'version': _version(root),
            'dateien': files,
        }
        manifest_path = Path(staging) / MANIFEST
        manifest_path.write_text(json.dumps(manifest, ensure_ascii=False, indent=2, sort_keys=True), encoding='utf-8')
        partial = target.with_name(target.name + '.teil')
        with tarfile.open(partial, 'w:gz') as tar:
            tar.add(manifest_path, arcname=MANIFEST)
            for arcname in sorted(sources):
                tar.add(sources[arcname], arcname=arcname, recursive=False)
        os.replace(partial, target)
    os.chmod(target, 0o600)
    return target, manifest


def _read_manifest(tar):
    try:
        member = tar.getmember(MANIFEST)
    except KeyError:
        raise BackupError('Kein Manifest: keine gültige Sicherung.') from None
    manifest = json.loads(tar.extractfile(member).read().decode('utf-8'))
    if manifest.get('format') != FORMAT or not isinstance(manifest.get('dateien'), dict):
        raise BackupError('Unbekanntes Sicherungsformat.')
    for name, info in manifest['dateien'].items():
        if not _safe_arcname(name) or not isinstance(info, dict):
            raise BackupError('Das Manifest nennt einen unzulässigen Dateinamen.')
    return manifest


def _destinations(root, env):
    """Zieldateien in der aktuellen Installation; Archivziel nur, wenn ein Archiv konfiguriert ist."""
    root = Path(root)
    archive = _archive_root(_load_config(root), root, env)
    targets = {CONFIG: root / CONFIG, USAGE: root / USAGE, SERVICE_STATE: root / SERVICE_STATE}
    return targets, archive


def _selected(name, areas):
    return any(name == areas[key] or (areas[key] == ARCHIVE_PREFIX and name.startswith(ARCHIVE_PREFIX))
               for key in areas)


def _areas(only):
    unknown = [key for key in only if key not in AREAS]
    if unknown:
        raise BackupError(f'Unbekannter Bereich: {", ".join(unknown)}. Erlaubt sind {", ".join(AREAS)}.')
    return {key: AREAS[key] for key in only}


def restore_backup(backup, root=ROOT, env=None, *, apply=False, replace=False, only=(), now=None):
    root = Path(root).resolve()
    backup = Path(backup).expanduser()
    moment = now or datetime.now(timezone.utc)
    stamp = moment.strftime('%Y%m%d-%H%M%S')
    fixed, archive = _destinations(root, env)
    with tarfile.open(backup, 'r:gz') as tar:
        manifest = _read_manifest(tar)
        expected = manifest['dateien']
        members = {}
        for member in tar.getmembers():
            if member.name == MANIFEST:
                continue
            if not member.isfile() or member.name not in expected or not _safe_arcname(member.name):
                raise BackupError('Unerwartete Datei in der Sicherung; Wiederherstellung abgebrochen.')
            members[member.name] = member
        if set(members) != set(expected):
            raise BackupError('Die Sicherung ist unvollständig; Wiederherstellung abgebrochen.')

        areas = _areas(only)
        plan = []
        for name in sorted(expected):
            if areas and not _selected(name, areas):
                continue
            if name.startswith(ARCHIVE_PREFIX):
                if archive is None:
                    raise BackupError('Die Sicherung enthält ein Archiv, aber in dieser Installation ist keines konfiguriert.')
                destination = archive / name[len(ARCHIVE_PREFIX):]
            else:
                destination = fixed[name]
            plan.append((name, destination))

        if areas and not plan:
            raise BackupError(f'Die Sicherung enthält keinen der gewählten Bereiche: {", ".join(areas)}.')

        summary = {'dateien': len(plan), 'bytes': sum(int(expected[n]['bytes']) for n, _ in plan),
                   'ziel': [str(d) for _, d in plan], 'ausgefuehrt': False}
        if not apply:
            return summary

        existing = [d for _, d in plan if d.exists()]
        if existing and not replace:
            raise BackupError(f'{len(existing)} Ziel(e) existieren bereits; mit --ersetzen wiederherstellen.')

        # Phase 1: alles in Teildateien neben dem Ziel schreiben und prüfen; noch nichts umbenennen.
        parts = []
        try:
            for name, destination in plan:
                destination.parent.mkdir(parents=True, exist_ok=True)
                part = destination.with_name(destination.name + f'.wiederherstellung-{stamp}.teil')
                parts.append((part, destination))
                digest = hashlib.sha256()
                size = 0
                with tar.extractfile(members[name]) as source, open(part, 'wb') as out:
                    for block in iter(lambda: source.read(CHUNK), b''):
                        digest.update(block)
                        size += len(block)
                        out.write(block)
                if digest.hexdigest() != expected[name]['sha256'] or size != int(expected[name]['bytes']):
                    raise BackupError('Prüfsumme stimmt nicht; Wiederherstellung abgebrochen, nichts geändert.')
                if name == USAGE and not _check_sqlite(part):
                    raise BackupError('Verbrauchszähler sind beschädigt; Wiederherstellung abgebrochen, nichts geändert.')
                if name == SERVICE_STATE and not _check_json(part):
                    raise BackupError('Der Jobzustand ist beschädigt; Wiederherstellung abgebrochen, nichts geändert.')
        except BaseException:
            for part, _ in parts:
                part.unlink(missing_ok=True)
            raise

        # Phase 2: vorhandene Fassungen beiseite legen, dann Teildateien an ihre Stelle setzen.
        for part, destination in parts:
            if destination.exists():
                os.replace(destination, destination.with_name(destination.name + f'.vor-wiederherstellung-{stamp}'))
            os.replace(part, destination)
        summary['ausgefuehrt'] = True
        return summary


def _cli(argv=None):
    parser = argparse.ArgumentParser(description='Sicherung und Wiederherstellung von Archiv, Konfiguration und Verbrauchszählern.')
    sub = parser.add_subparsers(dest='befehl', required=True)
    create = sub.add_parser('sichern', help='Sicherung erstellen')
    create.add_argument('--ziel', required=True, help='Ordner außerhalb des Repositorys')
    restore = sub.add_parser('wiederherstellen', help='Sicherung einspielen (ohne --ausfuehren nur Plan)')
    restore.add_argument('datei')
    restore.add_argument('--ausfuehren', action='store_true', help='tatsächlich einspielen')
    restore.add_argument('--ersetzen', action='store_true', help='vorhandene Dateien beiseite legen und ersetzen')
    restore.add_argument('--nur', action='append', default=[], metavar='BEREICH',
                         help=f'nur diese Bereiche einspielen ({", ".join(AREAS)}); mehrfach oder mit Komma')
    args = parser.parse_args(argv)
    try:
        if args.befehl == 'sichern':
            target, manifest = create_backup(args.ziel)
            print(f'Sicherung: {target}')
            print(f'Dateien: {len(manifest["dateien"])}, Version {manifest["version"] or "unbekannt"}, {manifest["erstellt_utc"]}')
            return 0
        only = [part.strip() for value in args.nur for part in value.split(',') if part.strip()]
        summary = restore_backup(args.datei, apply=args.ausfuehren, replace=args.ersetzen, only=only)
        print(f'Dateien: {summary["dateien"]}, Größe: {summary["bytes"]} Byte')
        for target in summary['ziel']:
            print(f'  -> {target}')
        print('Ausgeführt.' if summary['ausgefuehrt'] else 'Nur Plan; mit --ausfuehren einspielen.')
        return 0
    except (BackupError, tarfile.TarError, OSError, ValueError) as error:
        print(f'Fehler: {error}', file=sys.stderr)
        return 1


if __name__ == '__main__':
    raise SystemExit(_cli())
