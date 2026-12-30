"""Own videos between the blocks: length, place, picture, sound, subtitles and result.json."""

import subprocess
import wave
from array import array

import pytest
from conftest import fake_speech, needs_ffmpeg
from test_render import probe
from test_studio import badge_is_there, frame, media_file

from anh_render import RenderError, cards, job, media, pipeline, videos


def clip(path, size="320x180", rate=30, sound=600, seconds=4, colour="lime"):
    """A film whose first second is red, so that the start of an excerpt can be seen."""
    command = ["ffmpeg", "-v", "error", "-y", "-f", "lavfi", "-i",
               f"color=c={colour}:s={size}:r={rate}:d={seconds},drawbox=t=fill:c=red:enable='lt(t,1)'"]
    if sound:
        command += ["-f", "lavfi", "-i", f"sine=frequency={sound}:duration={seconds},volume=0.1"]
    subprocess.run([*command, str(path)], check=True)
    return path


def block(file="own.mp4", **change):
    settings = {"file": file, "start": 1.0, "end": 3.0, "sound": True, "volume": 100, "fit": "pad", "title": "Our film",
                "label": "Own video, source: Our camera", "cues": [], **change}
    return {"type": "video", "text": "", "event_id": 0, "scene": "", "video": settings}


def placed(data, *places, **change):
    for place in sorted(places, reverse=True):
        data["segments"].insert(place, block(**change))
    return data


def level(path, start, end, tmp_path):
    """Loudness of a stretch as the mean of all samples, and whether 600 Hz or the voice is heard."""
    target = tmp_path / "part.wav"
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", str(path), "-ss", str(start), "-t", str(end - start), "-ac", "1", "-ar", "8000", str(target)], check=True)
    with wave.open(str(target)) as sound:
        samples = array("h", sound.readframes(sound.getnframes()))
    return sum(abs(s) for s in samples) / max(1, len(samples))


def seconds(path):
    return float(probe(path)["format"]["duration"])


@needs_ffmpeg
@pytest.mark.parametrize("places", [(0,), (2,), (99,), (0, 2, 99)])
def test_place_and_length(data, tmp_path, places):
    clip(tmp_path / "own.mp4")
    plain = pipeline.render(job.parse(data, tmp_path), tmp_path / "plain", synthesize=fake_speech)
    parsed = job.parse(placed(data, *places), tmp_path)
    out = tmp_path / "out"
    result = pipeline.render(parsed, out, synthesize=fake_speech)

    assert abs(result["duration"] - plain["duration"] - 2 * len(places)) < 0.001
    stream = next(s for s in probe(out / "media.mp4")["streams"] if s["codec_type"] == "video")
    assert int(stream["nb_frames"]) == round(result["duration"] * media.FPS)
    assert abs(seconds(out / "media.mp4") - result["duration"]) < 0.1
    # One after the other without a gap, in the order of the script.
    clock = result["segments"][0]["start"]
    for entry in result["segments"]:
        assert abs(entry["start"] - clock) < 0.002
        clock = entry["end"]
    assert [s["type"] for s in result["segments"]].count("video") == len(places) == len(result["videos"])
    subtitles = (out / "subtitles.vtt").read_text()
    assert subtitles.count("Our film") == len(places)
    for own in result["videos"]:
        assert result["segments"][own["segment"]]["type"] == "video"
        assert own["end"] - own["start"] == pytest.approx(2, abs=0.002)
        # Hard cuts: the first and the last picture are of the film, those around are not.
        for second in (own["start"] + 0.02, own["end"] - 0.06):
            picture = frame(out / "media.mp4", second, tmp_path)
            assert picture.getpixel((640, 300))[1] > 200 and picture.getpixel((640, 300))[0] < 90
            assert badge_is_there(picture, parsed)
        for second in (own["start"] - 0.06, own["end"] + 0.02):
            if 0 < second < result["duration"] - 0.04:
                red, green, _ = frame(out / "media.mp4", second, tmp_path).getpixel((640, 300))
                assert not (green > 200 and red < 90)
        assert level(out / "media.mp4", own["start"] + 0.2, own["end"] - 0.2, tmp_path) > 500


@needs_ffmpeg
def test_loudness_volume_and_silence(data, tmp_path):
    clip(tmp_path / "own.mp4")
    clip(tmp_path / "mute.webm", sound=None)
    data["segments"][1:1] = [block(), block(volume=50), block(sound=False), block("mute.webm", sound=False)]
    out = tmp_path / "out"
    result = pipeline.render(job.parse(data, tmp_path), out, synthesize=fake_speech)
    levels = [level(out / "media.mp4", v["start"] + 0.2, v["end"] - 0.2, tmp_path) for v in result["videos"]]
    speech = level(out / "media.mp4", 0.05, 0.6, tmp_path)
    assert 0.5 < levels[0] / speech < 2  # the film itself is far quieter
    assert 0.4 < levels[1] / levels[0] < 0.6
    assert max(levels[2:]) < 5


@needs_ffmpeg
def test_portrait_film_with_border_and_cut(data, tmp_path):
    clip(tmp_path / "own.mp4", size="180x320", rate=50)
    data["segments"][1:1] = [block(), block(fit="crop")]
    parsed = job.parse(data, tmp_path)
    out = tmp_path / "out"
    border, cut = pipeline.render(parsed, out, synthesize=fake_speech)["videos"]
    with_border, filled = (frame(out / "media.mp4", v["start"] + 1, tmp_path) for v in (border, cut))
    assert with_border.getpixel((640, 300))[1] > 200 and max(with_border.getpixel((200, 300))) < 30
    assert filled.getpixel((20, 20))[1] > 200
    # With a border nothing of the film is below the captions.
    _, free = videos.caption_layer((1280, 720), "Own video, source: Our camera", parsed.disclosure["overlay"])
    assert with_border.getpixel((640, free - 6))[1] > 200 and max(with_border.getpixel((640, free + 6))) < 30
    assert badge_is_there(filled, parsed)


@needs_ffmpeg
def test_sound_only(data, tmp_path):
    clip(tmp_path / "own.mp4")
    data["format"] = "audio"
    data["segments"][1:1] = [block(), block(sound=False)]
    out = tmp_path / "out"
    result = pipeline.render(job.parse(data, tmp_path), out, synthesize=fake_speech)
    assert result["videos"][1] == {"segment": 2, "left_out": "silent"}
    assert "start" not in result["segments"][2] and result["segments"][1]["end"] == result["segments"][3]["start"]
    assert abs(seconds(out / "media.mp3") - result["duration"]) < 0.1


@needs_ffmpeg
def test_intro_opener_and_own_subtitles(data, tmp_path):
    media_file(tmp_path / "intro.mp4", colour="blue", seconds=2)
    media_file(tmp_path / "outro.mp4", colour="blue", seconds=1)
    clip(tmp_path / "own.mp4")
    data["studio"] = {"intro": "intro.mp4", "outro": "outro.mp4"}
    data["breaking"] = "EIL"
    data["segments"].insert(0, block(cues=[{"start": 0.5, "end": 1.5, "text": "Said <there>"}]))
    out = tmp_path / "out"
    result = pipeline.render(job.parse(data, tmp_path), out, synthesize=fake_speech)
    start = result["videos"][0]["start"]
    assert abs(start - result["studio"]["intro"] - pipeline.OPENER_SECONDS) < 0.05
    assert frame(out / "media.mp4", start + 0.1, tmp_path).getpixel((640, 300))[1] > 200
    subtitles = (out / "subtitles.vtt").read_text()
    assert "Said &lt;there&gt;" in subtitles and "Our film" not in subtitles
    assert abs(seconds(out / "media.mp4") - result["duration"]) < 0.1


@needs_ffmpeg
def test_a_broken_film_stops_the_job(data, tmp_path):
    (tmp_path / "own.mp4").write_text("#EXTM3U\n/etc/passwd\n")
    with pytest.raises(RenderError, match="segment 2"):
        pipeline.render(job.parse(placed(data, 1), tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert not (tmp_path / "out/result.json").exists()


def test_captions_fit():
    long = "Own video, source: " + "A very long name of somebody " * 12
    for size in cards.SIZES.values():
        for label in ("Own video, source: Us", long):
            layer, free = videos.caption_layer(size, label, "AI-generated")
            assert free > size[1] * 0.7 and layer.getbbox()[0] >= 24 and layer.getbbox()[2] <= size[0]
            assert layer.getbbox()[1] >= free


@pytest.mark.parametrize("change", [
    {"file": "../own.mp4"}, {"file": "own.m3u8"}, {"file": ""}, {"end": 1.0}, {"end": 5000}, {"start": True}, {"sound": 1},
    {"volume": 0}, {"volume": 151}, {"fit": "stretch"}, {"title": ""}, {"label": ""}, {"cues": "x"},
])
def test_settings_are_checked(data, tmp_path, change):
    (tmp_path / "own.mp4").write_bytes(b"x")
    job.parse(placed(data, 1), tmp_path)
    data["segments"][1] = block(**{"file": "own.mp4", **change})
    with pytest.raises(RenderError):
        job.parse(data, tmp_path)


def test_without_videos_nothing_changes(data, tmp_path):
    parsed = job.parse(data, tmp_path)
    assert parsed.videos == () and len(parsed.segments) == len(data["segments"])
