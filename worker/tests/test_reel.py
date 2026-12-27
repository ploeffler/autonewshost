"""Reels (W6-A): upright, 15 to 60 seconds, subtitles and disclosure burned in."""

import json
import subprocess
from pathlib import Path

import pytest
from conftest import fake_speech, needs_ffmpeg
from PIL import Image

from anh_render import RenderError, cards, job, pipeline, reel

EXAMPLE = Path(__file__).resolve().parents[1] / "examples/reel.de.json"
SIZE = (720, 1280)


@pytest.fixture
def data():
    return json.loads(EXAMPLE.read_text(encoding="utf-8"))


def probe(path):
    out = subprocess.run(["ffprobe", "-v", "error", "-show_streams", "-show_format", "-of", "json", str(path)],
                         check=True, capture_output=True, text=True).stdout
    return json.loads(out)


def frame(video, seconds, target):
    subprocess.run(["ffmpeg", "-v", "error", "-ss", str(seconds), "-i", str(video), "-frames:v", "1", str(target)], check=True)
    return Image.open(target).convert("RGB")


def mean_difference(one, two):
    pairs = zip(one.convert("L").tobytes(), two.convert("L").tobytes())
    return sum(abs(a - b) for a, b in pairs) / (one.width * one.height)


def test_reel_is_upright_by_itself(data, tmp_path):
    parsed = job.parse(data, tmp_path)
    assert parsed.reel and parsed.orientation == "portrait"


@pytest.mark.parametrize("field, value", [("orientation", "landscape"), ("format", "audio")])
def test_reel_accepts_nothing_else(data, tmp_path, field, value):
    data[field] = value
    with pytest.raises(RenderError, match="portrait"):
        job.parse(data, tmp_path)


@needs_ffmpeg
@pytest.mark.parametrize("figure", ["alex", ""])
def test_length_format_captions_and_disclosure(data, tmp_path, figure):
    data["presenter"]["figure"] = figure
    parsed = job.parse(data, tmp_path)
    out = tmp_path / "out"
    result = pipeline.render(parsed, out, synthesize=fake_speech)

    info = probe(out / "media.mp4")
    video = next(s for s in info["streams"] if s["codec_type"] == "video")
    assert (video["width"], video["height"]) == SIZE
    assert reel.MIN_SECONDS <= result["duration"] <= reel.MAX_SECONDS
    assert abs(float(info["format"]["duration"]) - result["duration"]) < 0.2
    assert result["disclosure"]["kind"] == "reel"

    start = result["segments"][0]["start"]
    seen = frame(out / "media.mp4", start + 1.0, tmp_path / "frame.png")
    badge, _ = cards.badge_box(SIZE, parsed.disclosure["overlay"])
    expected = cards.card(parsed, parsed.segments[0], SIZE)
    assert mean_difference(seen.crop(badge), expected.crop(badge)) < 6

    # The subtitle panel is in the picture while someone speaks, not after the last cue.
    band = (cards.MARGIN, reel.CAPTION_TOP, SIZE[0] - cards.MARGIN, reel.CAPTION_TOP + 60)
    later = frame(out / "media.mp4", result["duration"] - 0.1, tmp_path / "end.png")
    assert mean_difference(seen.crop(band), later.crop(band)) > 8
    assert max(len(line) for line in (out / "subtitles.srt").read_text(encoding="utf-8").splitlines()
               if "-->" not in line) <= reel.CUE_WIDTH


@needs_ffmpeg
def test_short_text_is_filled_up(data, tmp_path):
    data["segments"][0]["text"] = data["disclosure"]["spoken"]
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["duration"] == reel.MIN_SECONDS
    assert abs(float(probe(tmp_path / "out/media.mp4")["format"]["duration"]) - reel.MIN_SECONDS) < 0.2


def test_too_long_is_refused(data, tmp_path):
    data["segments"][0]["text"] = data["disclosure"]["spoken"] + " Ein weiterer Satz mit einigen Wörtern steht hier." * 60
    with pytest.raises(RenderError, match="too long"):
        pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
