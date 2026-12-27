import subprocess
import sys
import wave

import pytest
from conftest import EXAMPLE, fake_speech, needs_ffmpeg
from PIL import Image, ImageChops, ImageDraw

from anh_render import RenderError, avatar, cards, job, pipeline

MOUTH = {"x": 0.5, "y": 0.42, "width": 0.2, "height": 0.06}
EYE = {"x": 0.38, "y": 0.28, "width": 0.14, "height": 0.04}


def portrait_file(path):
    image = Image.new("RGBA", (400, 500), (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    draw.ellipse((60, 40, 340, 420), fill="#d9a679")
    draw.line((170, 210, 230, 210), fill="#7c2f33", width=8)
    image.save(path)


def frame(video, seconds, target):
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-ss", f"{seconds:.3f}", "-i", str(video),
                    "-frames:v", "1", str(target)], check=True)
    return Image.open(target).convert("L")


def differs(a, b):
    """Whether two video frames differ by more than compression noise."""
    return ImageChops.difference(a, b).point(lambda v: 255 if v > 48 else 0).getbbox()


def test_reading_a_job_needs_no_pillow():
    code = "import sys; sys.modules['PIL'] = None; from anh_render import job; print(len(job.load(sys.argv[1]).segments))"
    done = subprocess.run([sys.executable, "-c", code, str(EXAMPLE)], cwd=EXAMPLE.parents[1], capture_output=True, text=True)
    assert done.stdout.strip() == "3", done.stderr
    assert set(job.FIGURES) == set(avatar.FIGURES)


def test_mouth_follows_the_speech(tmp_path):
    fake_speech("Ein Satz. Noch ein Satz.", tmp_path / "a.wav")
    with wave.open(str(tmp_path / "a.wav")) as source:
        seconds = source.getnframes() / source.getframerate()
    levels = avatar.mouth_levels(tmp_path / "a.wav", int(seconds * 25) + 25)
    assert max(levels) == avatar.LEVELS
    assert levels[-25:] == [0] * 25
    assert 0 in levels[:int(seconds * 25)]


def test_motion_blinks_and_is_reproducible():
    states = avatar.Motion("x").states([0] * 750, 0)
    assert states == avatar.Motion("x").states([0] * 750, 0)
    blinking = sum(blink for _, blink, _ in states)
    assert 4 * avatar.BLINK_FRAMES <= blinking <= 14 * avatar.BLINK_FRAMES
    assert {bob for _, _, bob in states} == set(range(avatar.BOB_PIXELS + 1))


@pytest.mark.parametrize("name", sorted(avatar.FIGURES))
def test_figures_are_transparent_layers_that_move(name):
    figure = avatar.Figure(name, (460, 576))
    closed = figure.pose()
    assert closed.getpixel((0, 0))[3] == 0
    for other in (figure.pose(avatar.LEVELS), figure.pose(blink=True), figure.pose(bob=3)):
        assert ImageChops.difference(closed.convert("RGB"), other.convert("RGB")).getbbox()


@needs_ffmpeg
@pytest.mark.parametrize("presenter", [{"figure": "alex"}, {"image": "anchor.png", "mouth": MOUTH, "eyes": [EYE]}])
def test_animated_episode_keeps_the_label(data, tmp_path, presenter):
    portrait_file(tmp_path / "anchor.png")
    data["presenter"].update(presenter)
    parsed = job.parse(data, tmp_path)
    result = pipeline.render(parsed, tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"] == {"status": "animated"}

    video = tmp_path / "out/media.mp4"
    size = cards.SIZES["landscape"]
    box, _ = cards.badge_box(size, parsed.disclosure["overlay"])
    expected = cards.card(parsed, parsed.segments[0], size).crop(box).convert("L")
    spoken = [frame(video, t / 25, tmp_path / "f.png") for t in range(10, 40, 3)]
    assert any(differs(spoken[0], other) for other in spoken[1:])
    for seen in spoken + [frame(video, result["duration"] - 0.1, tmp_path / "f.png")]:
        difference = [abs(a - b) for a, b in zip(seen.crop(box).tobytes(), expected.tobytes())]
        assert sum(difference) / len(difference) < 6

    probe = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v", "-show_entries", "stream=nb_frames",
                            "-of", "csv=p=0", str(video)], check=True, capture_output=True, text=True)
    assert abs(int(probe.stdout) - result["duration"] * 25) <= 1


@needs_ffmpeg
def test_co_presenter_speaks_its_segment(data, tmp_path):
    data["presenter"]["figure"] = "alex"
    data["co_presenters"] = [{"figure": "kim"}]
    data["segments"][1]["presenter"] = 1
    parsed = job.parse(data, tmp_path)
    result = pipeline.render(parsed, tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"] == {"status": "animated"}
    size = cards.SIZES["landscape"]
    first, second = (cards.puppet(parsed, parsed.segments[i], size).pose() for i in (0, 1))
    assert ImageChops.difference(first.convert("RGB"), second.convert("RGB")).getbbox()


@needs_ffmpeg
def test_unusable_mouth_falls_back_to_the_still_picture(data, tmp_path):
    portrait_file(tmp_path / "anchor.png")
    data["presenter"].update(image="anchor.png", mouth={"x": 0.01, "y": 0.5, "width": 0.4, "height": 0.1})
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"]["status"] == "still" and "does not fit" in result["avatar"]["reason"]
    assert [f["kind"] for f in result["files"]] == ["subtitles_srt", "subtitles_vtt", "video"]


@needs_ffmpeg
def test_any_avatar_failure_falls_back(data, tmp_path, monkeypatch):
    def broken(*args, **kwargs):
        raise MemoryError

    monkeypatch.setattr(avatar.Figure, "__init__", broken)
    data["presenter"]["figure"] = "kim"
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"] == {"status": "still", "reason": "MemoryError"}
    assert (tmp_path / "out/media.mp4").stat().st_size > 0


@needs_ffmpeg
def test_picture_without_mouth_stays_still(data, tmp_path):
    portrait_file(tmp_path / "anchor.png")
    data["presenter"]["image"] = "anchor.png"
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"] == {"status": "none"}


@pytest.mark.parametrize("change", [
    lambda d: d["presenter"].update(figure="mickey"),
    lambda d: d["presenter"].update(figure=["alex"]),
    lambda d: d["presenter"].update(mouth={"x": 0.5}),
    lambda d: d["presenter"].update(mouth={"x": True, "y": 0.5, "width": 0.1, "height": 0.1}),
    lambda d: d["presenter"].update(eyes=[EYE, EYE, EYE]),
    lambda d: d.update(co_presenters=[{}] * 5),
    lambda d: d["segments"][0].update(presenter=1),
])
def test_bad_avatar_settings_are_refused(data, tmp_path, change):
    change(data)
    with pytest.raises(RenderError):
        job.parse(data, tmp_path)
