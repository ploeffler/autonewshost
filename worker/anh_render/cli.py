"""anh-render job.json --out dir [--zip file]  |  anh-render brief brief.json [--out job.json]  |  anh-render doctor"""

import argparse
import json
import sys
from pathlib import Path

from anh_render import RenderError, __version__


def _doctor(argv):
    parser = argparse.ArgumentParser(prog="anh-render doctor", description="Check the required tools.")
    parser.add_argument("--voices", help="folder with the Piper voices")
    parser.add_argument("--voice", action="append", help="voice that must be installed (repeatable)")
    args = parser.parse_args(argv)
    from anh_render import doctor
    results = doctor.checks(args.voices, args.voice)
    for name, ok in results:
        print(("ok      " if ok else "MISSING ") + name)
    return 0 if all(ok for _, ok in results) else 1


def _brief(argv):
    parser = argparse.ArgumentParser(prog="anh-render brief", description="Build job.json from the short form.")
    parser.add_argument("brief", help="the short form, for example examples/brief.de.json")
    parser.add_argument("--out", help="write job.json here instead of printing it")
    args = parser.parse_args(argv)
    from anh_render import brief
    text = json.dumps(brief.load(args.brief), ensure_ascii=False, indent=2) + "\n"
    if args.out:
        Path(args.out).write_text(text, encoding="utf-8")
    else:
        print(text, end="")
    return 0


def main(argv=None):
    argv = list(sys.argv[1:] if argv is None else argv)
    try:
        if argv and argv[0] == "doctor":
            return _doctor(argv[1:])
        if argv and argv[0] == "brief":
            return _brief(argv[1:])
    except RenderError as error:
        print(f"anh-render: {error}", file=sys.stderr)
        return 1
    parser = argparse.ArgumentParser(prog="anh-render", description="Render a job; 'anh-render doctor' checks the tools; 'anh-render brief' builds a job from the short form.")
    parser.add_argument("job", help="job.json")
    parser.add_argument("--out", required=True, help="output folder")
    parser.add_argument("--zip", help="also pack result.json and all media into this file")
    parser.add_argument("--progress", help="keep this JSON file up to date")
    parser.add_argument("--voices", help="folder with the Piper voices")
    parser.add_argument("--version", action="version", version=__version__)
    args = parser.parse_args(argv)
    try:
        # Imported here, so that doctor works even when Pillow is missing.
        from anh_render import job, pipeline
        result = pipeline.render(job.load(args.job), args.out, progress=args.progress, voices=args.voices)
        if args.zip:
            pipeline.bundle(args.out, result, args.zip)
    except ImportError as error:
        print(f"anh-render: {error} (run install.py)", file=sys.stderr)
        return 2
    except RenderError as error:
        print(f"anh-render: {error}", file=sys.stderr)
        return 1
    print(f"Rendered {len(result['files'])} files, {result['duration']} s, into {args.out}")
    return 0
