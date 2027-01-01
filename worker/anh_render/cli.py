"""anh-render job.json --out dir [--zip file]  |  anh-render brief brief.json [--out job.json]  |  anh-render doctor
   anh-render job.json --out dir --part 1/2 --first 0 --last 3
   anh-render join job.json --parts part-1.zip part-2.zip --out dir [--zip file]"""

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


def _section(value):
    """``1/2`` as ``(1, 2)``; the number of the section and how many there are."""
    number, _, count = str(value).partition("/")
    if not (number.isdigit() and count.isdigit()):
        raise argparse.ArgumentTypeError("a section is written as 1/2")
    return int(number), int(count)


def _join(argv):
    parser = argparse.ArgumentParser(prog="anh-render join", description="Join the finished sections into the episode.")
    parser.add_argument("job", help="job.json of the whole episode")
    parser.add_argument("--parts", nargs="+", required=True, help="the section zips, in order")
    parser.add_argument("--out", required=True, help="output folder")
    parser.add_argument("--zip", help="also pack result.json and all media into this file")
    parser.add_argument("--progress", help="keep this JSON file up to date")
    args = parser.parse_args(argv)
    try:
        from anh_render import job, pipeline, sections
        result = sections.join(job.load(args.job), args.parts, args.out, progress=args.progress)
        if args.zip:
            pipeline.bundle(args.out, result, args.zip)
    except ImportError as error:
        print(f"anh-render: {error} (run install.py)", file=sys.stderr)
        return 2
    except RenderError as error:
        print(f"anh-render: {error}", file=sys.stderr)
        return 1
    print(f"Joined {len(args.parts)} sections, {result['duration']} s, into {args.out}")
    return 0


def main(argv=None):
    argv = list(sys.argv[1:] if argv is None else argv)
    try:
        if argv and argv[0] == "doctor":
            return _doctor(argv[1:])
        if argv and argv[0] == "brief":
            return _brief(argv[1:])
        if argv and argv[0] == "join":
            return _join(argv[1:])
    except RenderError as error:
        print(f"anh-render: {error}", file=sys.stderr)
        return 1
    parser = argparse.ArgumentParser(prog="anh-render", description="Render a job; 'anh-render doctor' checks the tools; 'anh-render brief' builds a job from the short form; 'anh-render join' joins finished sections.")
    parser.add_argument("job", help="job.json")
    parser.add_argument("--out", required=True, help="output folder")
    parser.add_argument("--zip", help="also pack result.json and all media into this file")
    parser.add_argument("--progress", help="keep this JSON file up to date")
    parser.add_argument("--voices", help="folder with the Piper voices")
    parser.add_argument("--part", type=_section, help="render only one section of the episode, written as 1/2")
    parser.add_argument("--first", type=int, help="first block of the section, counted from 0")
    parser.add_argument("--last", type=int, help="last block of the section, counted from 0")
    parser.add_argument("--version", action="version", version=__version__)
    args = parser.parse_args(argv)
    try:
        # Imported here, so that doctor works even when Pillow is missing.
        from anh_render import job, pipeline, sections
        episode = job.load(args.job)
        if args.part:
            if args.first is None or args.last is None:
                raise RenderError("A section needs --first and --last.")
            number, count = args.part
            result = sections.render(episode, args.out, number, count, args.first, args.last, progress=args.progress, voices=args.voices)
            if args.zip:
                sections.bundle(args.out, result, args.zip)
        else:
            result = pipeline.render(episode, args.out, progress=args.progress, voices=args.voices)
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
