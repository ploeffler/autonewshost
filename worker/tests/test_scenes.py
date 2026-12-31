"""Scenes: the right background per segment, and what stands in for a missing one."""

import json
from dataclasses import replace

import pytest
from conftest import fake_speech, needs_ffmpeg
from PIL import Image, ImageDraw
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



@needs_ffmpeg
@pytest.mark.parametrize("figure", ["", "alex"])
def test_an_insert_lies_over_the_beginning_of_its_block(data, pictures, tmp_path, figure):
    data["presenter"] = {"name": "Alex", "figure": figure} if figure else {"name": "Alex"}
    with_scenes(data, ["desk", "desk", "desk"], "total", "desk")
    data["segments"][1]["text"] = "Die Brücke ist wieder offen. " * 6
    plain = pipeline.render(job.parse(data, pictures), tmp_path / "plain", synthesize=fake_speech)
    data["segments"][1]["insert"] = "total"
    parsed = job.parse(data, pictures)
    result = pipeline.render(parsed, tmp_path / "out", synthesize=fake_speech)
    start, end = result["segments"][1]["start"], result["segments"][1]["end"]
    assert end - start > 3
    for second, scene in ((start - 0.2, "desk"), (start + 0.2, "total"), (start + 2.3, "total"), (start + 2.7, "desk")):
        picture = frame(tmp_path / "out/media.mp4", second, tmp_path)
        assert all(abs(a - b) < 25 for a, b in zip(picture.getpixel(CORNER), COLOURS[scene])), (second, scene)
        assert badge_is_there(picture, parsed)
    # Sound, times and subtitles are untouched.
    assert (result["duration"], result["segments"], result["avatar"]) == (plain["duration"], plain["segments"], plain["avatar"])
    for name in ("subtitles.vtt", "subtitles.srt"):
        assert (tmp_path / "out" / name).read_bytes() == (tmp_path / "plain" / name).read_bytes()


@pytest.mark.parametrize("insert", ["talk", "moon", "desk", 3, ["total"], None])
def test_a_missing_or_unknown_insert_is_left_out(data, pictures, tmp_path, insert):
    with_scenes(data, ["desk", "desk", "desk"], "total", "desk")
    times = [(0.0, 3.0, 3.0), (3.0, 6.0, 6.0), (6.0, 9.0, 9.0)]
    before = job.parse(data, pictures)
    data["segments"][0]["insert"] = insert
    parsed = job.parse(data, pictures)
    assert parsed.insert_of(parsed.segments[0]) is None
    for number, work in enumerate((before, parsed)):
        (tmp_path / str(number)).mkdir()
    old, new = pipeline._stills(before, tmp_path / "0", times), pipeline._stills(parsed, tmp_path / "1", times)
    assert old[1] == new[1] == [3.0] * 3
    assert [path.read_bytes() for path in old[0]] == [path.read_bytes() for path in new[0]]


def test_a_short_block_and_a_broken_picture_get_no_insert(data, pictures, tmp_path):
    with_scenes(data, ["desk", "desk", "desk"], "total", "desk")
    data["segments"][0]["insert"] = "total"
    parsed = job.parse(data, pictures)
    times = [(0.0, 1.9, 1.9), (1.9, 6.0, 6.0), (6.0, 9.0, 9.0)]
    assert len(pipeline._stills(parsed, tmp_path, times)[0]) == 3
    (pictures / "total.png").write_text("text")
    assert len(pipeline._stills(parsed, tmp_path, [(0.0, 5.0, 5.0)] + times[1:])[0]) == 3


def test_the_inserts_match_the_plugin():
    from conftest import EXAMPLE

    source = EXAMPLE.parents[2] / "plugin/autonewshost/src/Studio/RenderData.php"
    line = next(text for text in source.read_text(encoding="utf-8").splitlines() if "const INSERTS" in text)
    names = line.split("array(")[1].split(")")[0].replace("'", '"')
    assert tuple(json.loads(f"[{names}]")) == job.INSERTS


LONG = "Die Stadt beschließt nach langer Debatte den Neubau der großen Brücke über den Fluss und sperrt dafür die Innenstadt"


def layer(data, pictures, people, place, monkeypatch, headline=LONG, scene="screen", size=SIZE):
    """The parsed job, the story, and where each text of the front layer sits."""
    data["orientation"] = "portrait" if size[1] > size[0] else "landscape"
    data["presenter"] = {"name": "Alex", "figure": "alex"}
    data["co_presenters"] = [{"name": f"Kim {number}", "figure": "kim"} for number in range(1, people)]
    data = with_scenes(data, [None, scene, None], "desk", "screen")
    data["studio"]["presenter_position"] = place
    data["segments"][1]["headline"] = headline
    parsed = job.parse(data, pictures)
    story = replace(parsed.segments[1], sources=["Beispielblatt der ganzen Region"] * 8)
    boxes, text = [], ImageDraw.ImageDraw.text

    def note(draw, xy, words, *args, **options):
        boxes.append((words, draw.textbbox(xy, words, font=options["font"], anchor=options.get("anchor"))))
        return text(draw, xy, words, *args, **options)

    monkeypatch.setattr(ImageDraw.ImageDraw, "text", note)
    picture = cards.text_layer(parsed, story, size)
    monkeypatch.undo()
    return parsed, story, picture, boxes


@pytest.mark.parametrize("people, place", [(1, "right"), (1, "left"), (1, "center"), (2, "right"), (4, "right")])
@pytest.mark.parametrize("headline", ["Kurz", LONG])
def test_the_large_screen_stays_free(data, pictures, monkeypatch, people, place, headline):
    parsed, story, picture, boxes = layer(data, pictures, people, place, monkeypatch, headline)
    start = next(number for number, (words, _) in enumerate(boxes) if words.startswith("Quellen"))
    sources = boxes[start:start + 2]
    assert sources[1][0].startswith(("Beispielblatt", "der", "ganzen", "Region")), "Two lines of sources."
    title = boxes[1:start]
    assert " ".join(words for words, _ in title) == headline
    for _, (left, top, right, bottom) in title + sources:
        assert top > (180 if place == "center" or people > 1 else 400), "The upper part of the picture is free."
        assert {picture.getpixel((x, y))[3] for x, y in ((left - 8, top), (right + 8, bottom))} == {cards.PANEL[3]}
        assert bottom < cards.badge_box(SIZE, parsed.disclosure["overlay"])[0][1]
        for number in range(people):
            person = replace(story, presenter=number)
            figure = cards._still(parsed, person, SIZE)
            x, y = cards.position(parsed, person, SIZE, figure.size)
            assert right + 28 <= x or left - 36 >= x + figure.width or bottom + 8 <= y, "Nobody is covered."


@pytest.mark.parametrize("people", [1, 2])
def test_only_the_scene_with_the_screen_in_landscape_has_the_low_band(data, pictures, monkeypatch, people):
    def drawn(**changes):
        return layer(json.loads(json.dumps(data)), pictures, people, "right", monkeypatch, **changes)[2].tobytes()

    desk = drawn(scene="desk")
    assert drawn(scene=None) == drawn(scene="total") == desk != drawn()
    upright = cards.SIZES["portrait"]
    assert drawn(size=upright) == drawn(size=upright, scene=None)


def tag_boxes(parsed, segment, size, monkeypatch):
    """Where the drawn texts of the front layer sit: ``{text: (left, top, right, bottom)}``."""
    boxes, text = {}, ImageDraw.ImageDraw.text

    def note(draw, xy, words, *args, **options):
        boxes[words] = draw.textbbox(xy, words, font=options["font"], anchor=options.get("anchor"))
        return text(draw, xy, words, *args, **options)

    monkeypatch.setattr(ImageDraw.ImageDraw, "text", note)
    cards.text_layer(parsed, segment, size)
    monkeypatch.undo()
    return boxes


def two_people(data, pictures, size, second):
    """Alex with the figure, the second place holding ``second``; the story on screen is Kim's."""
    data["orientation"] = "portrait" if size[1] > size[0] else "landscape"
    data["presenter"] = {"name": "Alex", "figure": "alex"}
    data["co_presenters"] = [second]
    data["segments"][1]["presenter"] = 1
    parsed = job.parse(with_scenes(data, [None, None, None]), pictures)
    return parsed, replace(parsed.segments[1], presenter=1)


@pytest.mark.parametrize("size", [cards.SIZES["landscape"], cards.SIZES["portrait"]])
def test_the_name_of_a_person_without_appearance_never_stands_on_the_figure(data, pictures, monkeypatch, size):
    parsed, kim = two_people(data, pictures, size, {"name": "Kim"})
    assert set(cards._slots(parsed, size)) == {0, 1}, "Everybody keeps a place of their own."
    tag = tag_boxes(parsed, kim, size, monkeypatch)["Kim (virtuell)"]
    slot = cards._slots(parsed, size)[1]
    assert slot[0] <= (tag[0] + tag[2]) / 2 <= slot[0] + slot[2], "The tag stands in the place of its own person."
    alex = replace(kim, presenter=0)
    figure = cards._still(parsed, alex, size)
    left, top = cards.position(parsed, alex, size, figure.size)
    assert tag[2] <= left or tag[0] >= left + figure.width or tag[3] <= top or tag[1] >= top + figure.height


@pytest.mark.parametrize("size", [cards.SIZES["landscape"], cards.SIZES["portrait"]])
def test_a_person_without_appearance_stands_in_a_neutral_place(data, pictures, size):
    parsed, kim = two_people(data, pictures, size, {"name": "Kim"})
    box = cards._box(parsed, kim, size)
    place = cards._still(parsed, kim, size)
    assert place.size == box, "The neutral place fills the place of the person."
    assert place.getpixel((place.width // 2, place.height // 2))[3] > 0, "It is drawn, not empty."
    assert place.getpixel((place.width // 2, 4))[3] == cards.PANEL[3], "A panel in the colour of the studio."
    framed, same_person = two_people(json.loads(json.dumps(data)), pictures, size, {"name": "Kim", "figure": "kim"})
    assert place.tobytes() == cards._placeholder(box).tobytes()
    assert cards._still(framed, same_person, size).tobytes() != cards._placeholder(box).tobytes(), "A figure is not mistaken for the neutral place."


@pytest.mark.parametrize("second", [{"name": "Kim", "figure": "kim"}, {"name": "Kim", "image": "kim.png"}])
def test_two_people_with_an_appearance_look_as_before(data, pictures, second):
    if second.get("image"):
        Image.new("RGB", (40, 60), (30, 90, 30)).save(pictures / "kim.png")
    parsed, kim = two_people(data, pictures, cards.SIZES["landscape"], second)
    for number in range(2):
        person = replace(kim, presenter=number)
        still = cards._still(parsed, person, cards.SIZES["landscape"])
        assert still is not None
        assert still.tobytes() != cards._placeholder(cards._box(parsed, person, cards.SIZES["landscape"])).tobytes()


def test_one_person_without_appearance_stays_as_before(data, pictures):
    data["presenter"] = {"name": "Alex"}
    parsed = job.parse(with_scenes(data, [None, None, None]), pictures)
    assert cards._slots(parsed, cards.SIZES["landscape"]) == {}, "One person alone needs no place."
    assert cards._still(parsed, parsed.segments[0], cards.SIZES["landscape"]) is None
