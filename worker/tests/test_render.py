import copy
import json
import re
import subprocess
import zipfile

import pytest
from conftest import EXAMPLE, fake_speech, needs_ffmpeg
from PIL import Image

from anh_render import RenderError, cards, job, pipeline


def probe(path):
    out = subprocess.run(["ffprobe", "-v", "error", "-show_streams", "-show_format", "-of", "json", str(path)],
                         check=True, capture_output=True, text=True).stdout
    return json.loads(out)


@needs_ffmpeg
@pytest.mark.parametrize("orientation, size", [("landscape", (1280, 720)), ("portrait", (720, 1280))])
def test_video_result(data, tmp_path, orientation, size):
    data["orientation"] = orientation
    out = tmp_path / "out"
    progress = tmp_path / "progress.json"
    result = pipeline.render(job.parse(data, tmp_path), out, synthesize=fake_speech, progress=progress)
    pipeline.bundle(out, result, tmp_path / "episode.zip")

    info = probe(out / "media.mp4")
    video = next(s for s in info["streams"] if s["codec_type"] == "video")
    assert (video["width"], video["height"]) == size
    assert {s["codec_type"] for s in info["streams"]} == {"video", "audio"}
    assert abs(float(info["format"]["duration"]) - result["duration"]) < 0.2
    assert info["format"]["tags"]["anh_ai_generated"] == "true"
    assert result["disclosure"] == data["disclosure"]
    assert result["overlay"] == data["disclosure"]["overlay"]
    assert data["disclosure"]["short"] in result["spoken"]
    assert json.loads(progress.read_text())["percent"] == 100

    cues = " ".join(line for line in (out / "subtitles.vtt").read_text().splitlines() if line and "-->" not in line)
    assert data["disclosure"]["subtitle"] in cues
    stamps = re.findall(r"(\d\d:\d\d:\d\d),(\d{3})", (out / "subtitles.srt").read_text())
    assert stamps == sorted(stamps)

    with zipfile.ZipFile(tmp_path / "episode.zip") as archive:
        assert sorted(archive.namelist()) == ["media.mp4", "result.json", "subtitles.srt", "subtitles.vtt"]
    for entry in result["files"]:
        assert pipeline.checksum(out / entry["name"]) == entry["sha256"]


@needs_ffmpeg
def test_disclosure_is_visible_in_every_frame(data, tmp_path):
    out = tmp_path / "out"
    parsed = job.parse(data, tmp_path)
    result = pipeline.render(parsed, out, synthesize=fake_speech)
    size = cards.SIZES["landscape"]
    box, _ = cards.badge_box(size, parsed.disclosure["overlay"])
    expected = cards.card(parsed, parsed.segments[0], size).crop(box).convert("L")
    for number, segment in enumerate(result["segments"]):
        frame = tmp_path / f"{number}.png"
        subprocess.run(["ffmpeg", "-v", "error", "-ss", str((segment["start"] + segment["end"]) / 2),
                        "-i", str(out / "media.mp4"), "-frames:v", "1", str(frame)], check=True)
        seen = Image.open(frame).crop(box).convert("L")
        difference = [abs(a - b) for a, b in zip(seen.tobytes(), expected.tobytes())]
        assert sum(difference) / len(difference) < 6
        assert max(seen.tobytes()) > 220 and min(seen.tobytes()) < 30


@needs_ffmpeg
def test_a_longer_hold_keeps_the_picture_of_a_block(data, tmp_path):
    plain = pipeline.render(job.parse(copy.deepcopy(data), tmp_path), tmp_path / "plain", synthesize=fake_speech)
    asked = copy.deepcopy(data)
    asked["segments"][0]["hold"] = 8.0
    parsed = job.parse(asked, tmp_path)
    longer = pipeline.render(parsed, tmp_path / "held", synthesize=fake_speech)

    before, after = plain["segments"][0], longer["segments"][0]
    # The block lasts what the rule asks for, its picture as well as its sound.
    assert after["end"] - after["start"] >= 8.0 - 1 / 25
    assert after["end"] - after["start"] > before["end"] - before["start"] + 1
    # No other block changes, and the whole episode grows by exactly the hold.
    rest = [s["end"] - s["start"] for s in plain["segments"][1:]]
    assert [s["end"] - s["start"] for s in longer["segments"][1:]] == pytest.approx(rest, abs=0.001)
    grown = (after["end"] - after["start"]) - (before["end"] - before["start"])
    assert longer["duration"] == pytest.approx(plain["duration"] + grown, abs=0.01)

    # Late in the hold the first picture still stands: the camera does not cut away when the speech ends.
    size = cards.SIZES["landscape"]
    box, _ = cards.badge_box(size, parsed.disclosure["overlay"])
    expected = cards.card(parsed, parsed.segments[0], size).crop(box).convert("L")
    frame = tmp_path / "held.png"
    subprocess.run(["ffmpeg", "-v", "error", "-ss", str(after["start"] + 6.5), "-i", str(tmp_path / "held/media.mp4"),
                    "-frames:v", "1", str(frame)], check=True)
    seen = Image.open(frame).crop(box).convert("L")
    difference = [abs(a - b) for a, b in zip(seen.tobytes(), expected.tobytes())]
    assert sum(difference) / len(difference) < 6


@needs_ffmpeg
def test_without_a_rule_the_pictures_are_the_ones_of_before(data, tmp_path):
    plain = pipeline.render(job.parse(copy.deepcopy(data), tmp_path), tmp_path / "plain", synthesize=fake_speech)
    zero = copy.deepcopy(data)
    for segment in zero["segments"]:
        segment["hold"] = 0
    same = pipeline.render(job.parse(zero, tmp_path), tmp_path / "zero", synthesize=fake_speech)
    assert same["duration"] == plain["duration"]
    assert same["segments"] == plain["segments"]
    assert same["files"] == plain["files"]


@needs_ffmpeg
def test_audio_result(data, tmp_path):
    data["format"] = "audio"
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    info = probe(tmp_path / "out/media.mp3")
    assert [s["codec_name"] for s in info["streams"]] == ["mp3"]
    assert data["disclosure"]["short"] in info["format"]["tags"]["comment"]
    assert [f["kind"] for f in result["files"]] == ["subtitles_srt", "subtitles_vtt", "audio"]


@needs_ffmpeg
def test_studio_pictures(data, tmp_path):
    Image.new("RGB", (300, 900), "#336699").save(tmp_path / "bg.jpg")
    Image.new("RGBA", (400, 600), (200, 100, 50, 255)).save(tmp_path / "anchor.png")
    Image.new("RGBA", (500, 100), (255, 255, 255, 128)).save(tmp_path / "logo.png")
    data["studio"] = {"background": "bg.jpg"}
    data["presenter"]["image"] = "anchor.png"
    data["station"]["logo"] = "logo.png"
    data["segments"][1]["image"] = "bg.jpg"
    data["segments"][1]["headline"] = "Wort " * 59 + "Ende"
    pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)


def test_broken_picture_is_reported(data, tmp_path):
    (tmp_path / "bg.png").write_bytes(b"not a picture")
    data["studio"] = {"background": "bg.png"}
    parsed = job.parse(data, tmp_path)
    with pytest.raises(RenderError):
        cards.card(parsed, parsed.segments[0], (1280, 720))


def test_example_stays_valid():
    assert job.load(EXAMPLE).segments
