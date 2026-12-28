import subprocess

import pytest
from conftest import fake_speech, needs_ffmpeg
from PIL import Image
from test_render import probe

from anh_render import RenderError, cards, job, pipeline, reel


def media_file(path, colour=None, sound=None, seconds=1):
    command = ["ffmpeg", "-v", "error", "-y"]
    if colour:
        command += ["-f", "lavfi", "-i", f"color=c={colour}:s=320x400:r=10:d={seconds}"]
    if sound:
        command += ["-f", "lavfi", "-i", f"sine=frequency={sound}:duration={seconds}"]
    subprocess.run([*command, str(path)], check=True)


def frame(video, second, tmp_path):
    target = tmp_path / f"at-{second:.2f}.png"
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-ss", str(second), "-i", str(video), "-frames:v", "1", str(target)], check=True)
    return Image.open(target).convert("RGB")


def badge_is_there(picture, parsed):
    box, _ = cards.badge_box(picture.size, parsed.disclosure["overlay"])
    seen = picture.crop(box).convert("L")
    wanted = cards.badge_layer(picture.size, parsed.disclosure["overlay"]).crop(box).convert("L")
    difference = [abs(a - b) for a, b in zip(seen.tobytes(), wanted.tobytes())]
    return sum(difference) / len(difference) < 12


def first_cue(path):
    return next(line for line in path.read_text().splitlines() if "-->" in line)


@needs_ffmpeg
def test_intro_jingle_and_outro(data, tmp_path):
    media_file(tmp_path / "intro.mp4", colour="red", seconds=2)  # without sound
    media_file(tmp_path / "outro.webm", colour="blue", sound=300)
    media_file(tmp_path / "jingle.mp3", sound=500)
    plain = pipeline.render(job.parse(data, tmp_path), tmp_path / "plain", synthesize=fake_speech)
    data["studio"] = {"intro": "intro.mp4", "outro": "outro.webm", "jingle": "jingle.mp3", "subtitle_position": "top"}
    parsed = job.parse(data, tmp_path)
    out = tmp_path / "out"
    result = pipeline.render(parsed, out, synthesize=fake_speech)

    used = result["studio"]
    assert used["skipped"] == []
    assert abs(used["intro"] - 2) < 0.2 and abs(used["jingle"] - 1.4) < 0.2 and abs(used["outro"] - 1) < 0.2  # jingle: 1 s and a pause
    added = used["intro"] + used["jingle"] + used["outro"]
    assert abs(result["duration"] - plain["duration"] - added) < 0.1
    assert abs(float(probe(out / "media.mp4")["format"]["duration"]) - result["duration"]) < 0.3
    assert abs(result["segments"][0]["start"] - used["intro"] - used["jingle"]) < 0.01
    cue = first_cue(out / "subtitles.vtt")
    assert cue.startswith("00:00:03") and cue.endswith(" line:0")
    assert first_cue(out / "subtitles.srt").startswith("00:00:03")

    opening, closing = frame(out / "media.mp4", 0.5, tmp_path), frame(out / "media.mp4", result["duration"] - 0.5, tmp_path)
    assert opening.getpixel((640, 360))[0] > 200 and closing.getpixel((640, 360))[2] > 200
    for picture in (opening, closing, frame(out / "media.mp4", used["intro"] + 0.5, tmp_path)):
        assert badge_is_there(picture, parsed)


@needs_ffmpeg
def test_unreadable_files_are_left_out(data, tmp_path):
    (tmp_path / "intro.mp4").write_text("#EXTM3U\n/etc/passwd\n")
    (tmp_path / "jingle.wav").write_bytes(b"not a sound")
    data["studio"] = {"intro": "intro.mp4", "jingle": "jingle.wav"}
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["studio"] == {"intro": 0.0, "jingle": 0.0, "outro": 0.0, "skipped": ["jingle", "intro"]}
    assert (tmp_path / "out/media.mp4").stat().st_size > 0


@needs_ffmpeg
def test_audio_takes_the_jingle_only(data, tmp_path):
    media_file(tmp_path / "intro.mp4", colour="red")
    media_file(tmp_path / "jingle.wav", sound=500)
    data["format"] = "audio"
    data["studio"] = {"intro": "intro.mp4", "jingle": "jingle.wav"}
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["studio"]["intro"] == 0.0 and abs(result["studio"]["jingle"] - 1.4) < 0.1


@pytest.mark.parametrize("presenter", ["left", "center", "right"])
@pytest.mark.parametrize("source", ["bottom_left", "top_left"])
def test_layout_choices(data, tmp_path, presenter, source):
    data["presenter"]["figure"] = "alex"
    data["studio"] = {"presenter_position": presenter, "source_position": source}
    parsed = job.parse(data, tmp_path)
    story = next(s for s in parsed.segments if s.sources)
    size = cards.SIZES["landscape"]
    picture = cards.card(parsed, story, size)
    width = cards.puppet(parsed, story, size).size[0]
    x = cards.place(size, (width, 400), presenter)[0]
    assert {"left": x == 24, "center": x == (1280 - width) // 2, "right": x == 1280 - width - 24}[presenter]
    assert badge_is_there(picture, parsed)
    # The sources stand where the studio puts them.
    text = cards.text_layer(parsed, story, size).getchannel("A")
    left = round(1280 * 0.38) if presenter == "left" else cards.MARGIN
    assert bool(text.crop((left, 104, left + 200, 128)).getbbox()) == (source == "top_left")


def test_studio_choices_are_checked(data, tmp_path):
    for key, value in (("presenter_position", "up"), ("intro", "../intro.mp4"), ("jingle", "list.m3u8")):
        data["studio"] = {key: value}
        with pytest.raises(RenderError):
            job.parse(data, tmp_path)


@needs_ffmpeg
def test_reel_with_captions_at_the_top(tmp_path):
    from conftest import EXAMPLE
    import json

    data = json.loads(EXAMPLE.with_name("reel.de.json").read_text(encoding="utf-8"))
    media_file(tmp_path / "intro.mp4", colour="red")
    data["studio"] = {"subtitle_position": "top", "intro": "intro.mp4"}
    parsed = job.parse(data, tmp_path)
    out = tmp_path / "out"
    result = pipeline.render(parsed, out, synthesize=fake_speech)
    assert "studio" not in result and "line:0" not in (out / "subtitles.vtt").read_text()
    assert result["duration"] <= reel.MAX_SECONDS
    picture = frame(out / "media.mp4", 1.0, tmp_path)
    assert badge_is_there(picture, parsed)
