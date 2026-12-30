"""Runs the render scripts of worker/ on a job, with a tone instead of Piper.

Usage: fake-worker.py <worker folder> <job.json> <output folder>
"""

import sys
import wave
from array import array
from pathlib import Path

sys.path.insert(0, sys.argv[1])

from anh_render import job, pipeline  # noqa: E402


def tone(text, path):
    samples = array("h", [8000, -8000] * (100 * len(text)))
    with wave.open(str(path), "wb") as target:
        target.setnchannels(1)
        target.setsampwidth(2)
        target.setframerate(8000)
        target.writeframes(samples.tobytes())


pipeline.render(job.load(sys.argv[2]), Path(sys.argv[3]), synthesize=tone)
