"""Tests run offline and without Piper: a fake engine writes tones with pauses."""

import copy
import json
import math
import shutil
import wave
from array import array
from pathlib import Path

import pytest

from anh_render import subtitles

EXAMPLE = Path(__file__).resolve().parents[1] / "examples/job.de.json"
RATE = 22050


def fake_speech(text, path):
    samples = array("h")
    for sentence in subtitles.split_sentences(text):
        length = int(RATE * (0.2 + 0.02 * len(sentence)))
        samples.extend(int(9000 * math.sin(2 * math.pi * 220 * i / RATE)) for i in range(length))
        samples.extend([0] * int(RATE * 0.35))
    with wave.open(str(path), "wb") as target:
        target.setnchannels(1)
        target.setsampwidth(2)
        target.setframerate(RATE)
        target.writeframes(samples.tobytes())


@pytest.fixture
def data():
    return copy.deepcopy(json.loads(EXAMPLE.read_text(encoding="utf-8")))


needs_ffmpeg = pytest.mark.skipif(not shutil.which("ffmpeg"), reason="ffmpeg is not installed")
