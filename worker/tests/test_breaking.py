"""Breaking news: the insert in every picture and the opener before the first word."""

import json
import subprocess
from pathlib import Path

import pytest
from conftest import fake_speech, needs_ffmpeg
from PIL import Image

from anh_render import RenderError, cards, job, pipeline, reel

REEL = Path(__file__).resolve().parents[1] / "examples/reel.de.json"
WORD = "Eilmeldung"


def frame(video, seconds, target):
    subprocess.run(["ffmpeg", "-v", "error", "-ss", str(seconds), "-i", str(video), "-frames:v", "1", "-y", str(target)], check=True)
    return Image.open(target).convert("RGB")


def red(image, box):
    """Share of the pixels that have the red of the insert."""
    data = image.crop(box).resize((40, 10)).tobytes()
    return sum(1 for i in range(0, len(data), 3) if data[i] > 130 and max(data[i + 1:i + 3]) < 80) * 3 / len(data)


def insert_box():
    return (cards.MARGIN + 2, 36, cards.MARGIN + 60, 40)


def test_without_the_field_nothing_changes(data, tmp_path):
    plain = job.parse(data, tmp_path)
    assert plain.breaking == ""
    data["breaking"] = ""
    same = job.parse(data, tmp_path)
    size = cards.SIZES["landscape"]
    assert cards.card(plain, plain.segments[0], size).tobytes() == cards.card(same, same.segments[0], size).tobytes()


@pytest.mark.parametrize("value", ["x" * 41, 5, ["a"]])
def test_only_a_short_text_is_accepted(data, tmp_path, value):
    data["breaking"] = value
    with pytest.raises(RenderError, match="breaking"):
        job.parse(data, tmp_path)


@pytest.mark.parametrize("orientation", ["landscape", "portrait"])
def test_insert_covers_neither_station_nor_disclosure(data, tmp_path, orientation):
    data.update(breaking=WORD, orientation=orientation)
    data["station"] = {"name": "Ein ziemlich langer Name eines Senders für die Region"}
    parsed = job.parse(data, tmp_path)
    size = cards.SIZES[orientation]
    image = cards.card(parsed, parsed.segments[0], size)
    assert red(image, insert_box()) > 0.9
    badge, _ = cards.badge_box(size, parsed.disclosure["overlay"])
    before = cards.card(job.parse({**data, "breaking": ""}, tmp_path), parsed.segments[0], size)
    assert image.crop(badge).tobytes() == before.crop(badge).tobytes()
    # Everything below the row of the station stays where it was.
    below = (0, 92, *size)
    assert image.crop(below).tobytes() == before.crop(below).tobytes()


@pytest.mark.parametrize("orientation", ["landscape", "portrait"])
def test_opener_keeps_the_word_in_one_line(data, tmp_path, orientation, monkeypatch):
    data.update(breaking=WORD, orientation=orientation)
    drawn = []
    fit = cards.fit
    monkeypatch.setattr(cards, "fit", lambda *a: drawn.append(fit(*a)) or drawn[-1])
    cards.opener(job.parse(data, tmp_path), cards.SIZES[orientation])
    assert drawn[0][1] == [WORD]


@needs_ffmpeg
def test_opener_shifts_sound_subtitles_and_times(data, tmp_path):
    usual = pipeline.render(job.parse(data, tmp_path), tmp_path / "usual", synthesize=fake_speech)
    data["breaking"] = WORD
    parsed = job.parse(data, tmp_path)
    result = pipeline.render(parsed, tmp_path / "out", synthesize=fake_speech)
    assert result["duration"] == pytest.approx(usual["duration"] + pipeline.OPENER_SECONDS, abs=0.001)
    assert [s["start"] for s in result["segments"]] == pytest.approx(
        [s["start"] + pipeline.OPENER_SECONDS for s in usual["segments"]], abs=0.001)
    assert (tmp_path / "out/subtitles.vtt").read_text(encoding="utf-8").count("-->") == \
        (tmp_path / "usual/subtitles.vtt").read_text(encoding="utf-8").count("-->")

    video = tmp_path / "out/media.mp4"
    size = cards.SIZES["landscape"]
    opener = frame(video, 0.8, tmp_path / "opener.png")
    assert red(opener, (100, 20, 600, 100)) > 0.95
    badge, _ = cards.badge_box(size, parsed.disclosure["overlay"])
    drawn = cards.opener(parsed, size).crop(badge).convert("L").tobytes()
    seen = opener.crop(badge).convert("L").tobytes()
    assert sum(abs(a - b) for a, b in zip(drawn, seen)) / len(drawn) < 8
    after = frame(video, pipeline.OPENER_SECONDS + 0.3, tmp_path / "after.png")
    assert red(after, insert_box()) > 0.9 and red(after, (300, 150, 900, 160)) < 0.2


@needs_ffmpeg
def test_sound_alone_has_no_opener(data, tmp_path):
    data["format"] = "audio"
    usual = pipeline.render(job.parse(data, tmp_path), tmp_path / "usual", synthesize=fake_speech)
    data["breaking"] = WORD
    assert pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)["duration"] == usual["duration"]


@needs_ffmpeg
def test_short_video_has_both_and_drops_only_the_opener_if_full(tmp_path, monkeypatch):
    data = json.loads(REEL.read_text(encoding="utf-8"))
    usual = pipeline.render(job.parse(data, tmp_path), tmp_path / "usual", synthesize=fake_speech)
    data["breaking"] = WORD
    parsed = job.parse(data, tmp_path)
    result = pipeline.render(parsed, tmp_path / "out", synthesize=fake_speech)
    assert result["segments"][0]["start"] == pytest.approx(pipeline.OPENER_SECONDS, abs=0.001)
    assert red(frame(tmp_path / "out/media.mp4", 0.8, tmp_path / "a.png"), (100, 20, 600, 100)) > 0.95
    assert red(frame(tmp_path / "out/media.mp4", 3, tmp_path / "b.png"), insert_box()) > 0.9

    monkeypatch.setattr(reel, "MAX_SECONDS", usual["duration"] + 0.5)
    monkeypatch.setattr(reel, "MIN_SECONDS", 1.0)
    text_end = pipeline.render(job.parse({**data, "breaking": ""}, tmp_path), tmp_path / "c", synthesize=fake_speech)["duration"]
    monkeypatch.setattr(reel, "MAX_SECONDS", text_end + 0.5)
    full = pipeline.render(parsed, tmp_path / "full", synthesize=fake_speech)
    assert full["segments"][0]["start"] == 0 and full["duration"] == text_end
    assert red(frame(tmp_path / "full/media.mp4", 0.5, tmp_path / "d.png"), insert_box()) > 0.9
