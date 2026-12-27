"""Checks that everything needed to render is installed."""

import importlib.util
import shutil
import subprocess

from anh_render import RenderError, cards, job, speech


def _encoders():
    if not shutil.which("ffmpeg"):
        return ""
    return subprocess.run(["ffmpeg", "-hide_banner", "-encoders"], capture_output=True, text=True, timeout=60).stdout


def _passes(check):
    try:
        check()
        return True
    except RenderError:
        return False


def checks(voices=None, names=None):
    """``[(name, ok)]``."""
    encoders = _encoders()
    found = [("ffmpeg", bool(shutil.which("ffmpeg")))]
    found += [("ffmpeg encoder " + e, e in encoders) for e in ("libx264", "aac", "libmp3lame")]
    found += [("python package Pillow", importlib.util.find_spec("PIL") is not None),
              ("python package piper-tts", importlib.util.find_spec("piper_tts") is not None),
              ("DejaVu fonts", _passes(lambda: (cards.font_path(), cards.font_path(True))))]
    found += [("voice " + n, _passes(lambda n=n: speech.model_path(n, voices))) for n in names or job.VOICES.values()]
    return found
