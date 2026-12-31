#!/usr/bin/env python3
"""Runs the FFmpeg calls of the autonewshost plugin in a sandbox.

Usage: ffmpeg.py <plan.json> <result.zip> <progress.json>

The plan comes from the plugin (Render/Sandbox/Recorder.php). The files it
names lie next to it. The result holds the video, five still pictures of it
and a receipt with the checksum of the plan. Standard library only; ffmpeg
and ffprobe must be there.
"""

import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

FONTS = [
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    "/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf",
    "/usr/share/fonts/TTF/DejaVuSans-Bold.ttf",
]
NAME = re.compile(r"[A-Za-z0-9][A-Za-z0-9._-]*")
GAIN = re.compile(r"\{gain:(-?[0-9.]+):(-?[0-9.]+)\}")
STILLS = 5


def fail(message):
    print("ffmpeg.py: " + message, file=sys.stderr)
    sys.exit(1)


def checked(name):
    if not NAME.fullmatch(name):
        fail("wrong file name")
    return name


def font():
    for path in FONTS:
        if os.path.isfile(path):
            return path
    fail("the font DejaVu Sans Bold is missing")


def gain(work, match):
    """What makes the sound measured last as loud as wanted, as in Composer.php."""
    target, extra = float(match.group(1)), float(match.group(2))
    found = re.findall(r"r128\.I=(-?[0-9.]+)", (work / "loudness.txt").read_text())
    loudness = float(found[-1]) if found else -70.0
    value = max(-20.0, min(20.0, target - loudness)) if loudness > -60 else 0.0
    return "%.2f" % (value + extra)


def progress(path, percent, message):
    path.write_text(json.dumps({"percent": percent, "message": message}))


def stills(work, video, archive):
    length = float(subprocess.run(
        ["ffprobe", "-v", "error", "-show_entries", "stream=duration", "-select_streams", "v:0",
         "-of", "default=noprint_wrappers=1:nokey=1", video],
        cwd=work, check=True, capture_output=True, text=True).stdout.strip())
    for number in range(1, STILLS + 1):
        at = max(0.0, length - 0.2) * (number - 1) / (STILLS - 1)
        name = "still-%d.png" % number
        subprocess.run(["ffmpeg", "-y", "-nostdin", "-loglevel", "error", "-ss", "%.3f" % at, "-i", video,
                        "-frames:v", "1", name], cwd=work, check=True, timeout=120)
        archive.write(work / name, name)


def main():
    if len(sys.argv) != 4:
        fail("usage: ffmpeg.py <plan.json> <result.zip> <progress.json>")
    plan_path, result, report = (Path(value).resolve() for value in sys.argv[1:])
    raw = plan_path.read_bytes()
    plan = json.loads(raw)
    inputs = plan_path.parent
    work = Path(tempfile.mkdtemp())
    steps = plan["steps"]
    for number, step in enumerate(steps):
        progress(report, int(90 * number / len(steps)), "cut")
        for name, asset in step["files"].items():
            source = inputs / checked(asset) if asset else font()
            shutil.copyfile(source, work / checked(name))
        for name, text in step["texts"].items():
            (work / checked(name)).write_text(text, encoding="utf-8")
        args = [GAIN.sub(lambda match: gain(work, match), arg) for arg in step["args"]]
        subprocess.run(["ffmpeg", *args], cwd=work, check=True, timeout=1800, stdout=subprocess.DEVNULL)
    video = checked(plan["output"])
    partial = result.with_suffix(".part")
    with zipfile.ZipFile(partial, "w", zipfile.ZIP_STORED) as archive:
        archive.write(work / video, "media.mp4")
        stills(work, video, archive)
        archive.writestr("receipt.json", json.dumps({"plan": hashlib.sha256(raw).hexdigest()}))
    os.replace(partial, result)
    progress(report, 100, "done")


if __name__ == "__main__":
    main()
