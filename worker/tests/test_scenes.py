"""Scenes: the right background per segment, and what stands in for a missing one."""

import json

import pytest
from conftest import fake_speech, needs_ffmpeg
from PIL import Image
from test_studio import badge_is_there, frame

from anh_render import RenderError, cards, job, pipeline

SIZE = cards.SIZES["landscape"]
COLOURS = {"background": (120, 120, 0), "desk": (200, 0, 0), "total": (0, 200, 0), "screen": (0, 0, 200)}
CORNER = (1270, 10)  # nothing but the background is drawn here


@pytest.fixture
def pictures(tmp_path):
    for name, colour in COLOURS.items():
        Image.new("RGB", (64, 36), colour).save(tmp_path / f"{name}.png")
    return tmp_path


def with_scenes(data, scenes, *pictures, background=True):
    data["studio"] = {"scenes": {name: f"{name}.png" for name in pictures}}
    if background:
        data["studio"]["background"] = "background.png"
    for segment, scene in zip(data["segments"], scenes):
        if scene is not None:
            segment["scene"] = scene
    return data


def seen(parsed):
    return [cards.card(parsed, segment, SIZE).getpixel(CORNER) for segment in parsed.segments]


def test_each_segment_has_its_scene(data, pictures):
    parsed = job.parse(with_scenes(data, ["total", "screen", None], "total", "screen", "desk"), pictures)
    assert seen(parsed) == [COLOURS["total"], COLOURS["screen"], COLOURS["background"]]


def test_a_missing_scene_becomes_desk_then_background_then_colour(data, pictures):
    parsed = job.parse(with_scenes(data, ["total", "talk", "desk"], "desk"), pictures)
    assert seen(parsed) == [COLOURS["desk"]] * 3
    parsed = job.parse(with_scenes(data, ["total", "talk", "desk"], "screen"), pictures)
    assert seen(parsed) == [COLOURS["background"]] * 3
    parsed = job.parse(with_scenes(data, ["total", "talk", "desk"], background=False), pictures)
    assert seen(parsed) == [(0x13, 0x24, 0x3A)] * 3


def test_a_job_without_the_new_fields_looks_as_before(data, pictures):
    data["studio"] = {"background": "background.png"}
    before = job.parse(data, pictures)
    assert before.scenes == {} and {segment.scene for segment in before.segments} == {""}
    named = job.parse(with_scenes(data, ["total", "desk", "close"]), pictures)
    for old, new in zip(before.segments, named.segments):
        assert cards.card(before, old, SIZE).tobytes() == cards.card(named, new, SIZE).tobytes()


@pytest.mark.parametrize("scenes", [
    ["desk.png"], {"kitchen": "desk.png"}, {"desk": "gone.png"}, {"desk": "../desk.png"}, {"desk": "desk.svg"}, {"desk": 1},
])
def test_wrong_pictures_are_refused(data, pictures, scenes):
    data["studio"] = {"scenes": scenes}
    with pytest.raises(RenderError):
        job.parse(data, pictures)


@pytest.mark.parametrize("scene", ["kitchen", "Desk", 3, ["desk"], {"desk": 1}])
def test_an_unknown_scene_is_refused(data, pictures, scene):
    data["segments"][0]["scene"] = scene
    with pytest.raises(RenderError):
        job.parse(data, pictures)


def test_a_file_that_is_no_picture_is_refused(data, pictures):
    (pictures / "desk.png").write_text("text")
    parsed = job.parse(with_scenes(data, ["desk", None, None], "desk"), pictures)
    with pytest.raises(RenderError):
        cards.card(parsed, parsed.segments[0], SIZE)


@needs_ffmpeg
def test_two_people_in_changing_scenes(data, pictures, tmp_path):
    data["presenter"] = {"name": "Alex", "figure": "alex"}
    data["co_presenters"] = [{"name": "Kim", "figure": "kim"}]
    first, story, last = data["segments"]
    data["segments"] = [first, story, dict(story, text="Eine zweite kurze Meldung."), last]
    for number, segment in enumerate(data["segments"]):
        segment["presenter"] = number % 2
    # The first person speaks in two scenes and so does the second.
    wanted = ["total", "desk", "screen", "total"]
    parsed = job.parse(with_scenes(data, wanted, "total", "desk", "screen"), pictures)
    result = pipeline.render(parsed, tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"]["status"] == "animated"
    for segment, scene in zip(result["segments"], wanted):
        picture = frame(tmp_path / "out/media.mp4", (segment["start"] + segment["end"]) / 2, tmp_path)
        colour = picture.getpixel(CORNER)
        assert all(abs(a - b) < 25 for a, b in zip(colour, COLOURS[scene])), (scene, colour)
        assert badge_is_there(picture, parsed)


def test_the_names_match_the_plugin():
    from conftest import EXAMPLE

    source = EXAMPLE.parents[2] / "plugin/autonewshost/src/Studio/Repository.php"
    line = next(text for text in source.read_text(encoding="utf-8").splitlines() if "const SCENES" in text)
    names = line.split("array(")[1].split(")")[0].replace("'", '"')
    assert tuple(json.loads(f"[{names}]")) == job.SCENES
