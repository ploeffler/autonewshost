"""The measurement table of the studio picture.

The preview in the workspace draws with ``plugin/autonewshost/assets/studio-layout.json``. The
render scripts keep their own numbers, because the worker is installed on its own. This test
compares both: every value of the table is checked against what ``cards`` and ``reel`` really
draw, and where a text decides the width the table may differ by a tenth.
"""

import json
from pathlib import Path

import pytest
from PIL import Image

from anh_render import cards, disclosure, job, reel

TABLE = json.loads((Path(__file__).resolve().parents[2] / "plugin/autonewshost/assets/studio-layout.json").read_text(encoding="utf-8"))
ORIENTATIONS = ["landscape", "portrait"]
PRESENTERS = ["left", "center", "right"]
SOURCES = ["bottom_left", "top_left"]
OVERLAYS = [values[key] for values in disclosure.TEXTS.values() for key in ("overlay", "overlay_auto")]


def presenter(orientation, place):
    """The box the preview draws for the presenter, from the table alone."""
    width, height = TABLE["frames"][orientation]
    ratios = TABLE["presenter"][orientation]
    ratio = ratios["height_center"] if place == "center" and orientation == "landscape" else ratios["height"]
    size = (round(width * ratios["width"]), round(height * ratio))
    if place == "center" or orientation == "portrait":
        left = (width - size[0]) // 2
    else:
        left = TABLE["edge"] if place == "left" else width - size[0] - TABLE["edge"]
    return left, height - size[1], size[0], size[1]


def badge(orientation, text):
    """The box the preview draws for the disclosure label, from the table alone."""
    width, height = TABLE["frames"][orientation]
    values = TABLE["disclosure"]
    # The video shrinks the label until it fits between the margins; the table keeps the same edge.
    size = min(round(len(text) * values["per_char"]) + 2 * values["padding"], width - 2 * TABLE["margin"] - 32)
    return width - values["right"] - size, height - values["bottom"] - values["height"], size, values["height"]


def band(orientation, place, where):
    """The box the preview draws for the sources, from the table alone."""
    head = TABLE["headline"][orientation]
    beside = TABLE["headline"]
    values = TABLE["sources"]
    left, right = head["left"], head["right"]
    if orientation == "landscape" and place == "left":
        left = round(TABLE["frames"][orientation][0] * beside["beside_left"])
    if orientation == "landscape" and place == "right":
        right = round(TABLE["frames"][orientation][0] * beside["beside_right"])
    height = values["lines"] * values["line_height"]
    if where == "top_left":
        return left, values["top"], right - left - values["logo_reserve"], height
    bottom = badge(orientation, OVERLAYS[0])[1] - values["gap"]
    return left, bottom - height, right - left, height


def text_layer(data, tmp_path, presenter_place, source_place):
    """The layer a still picture carries: logo, station, headline, sources and the label."""
    data["presenter"]["figure"] = "alex"
    data["studio"] = {"presenter_position": presenter_place, "source_position": source_place}
    parsed = job.parse(data, tmp_path)
    story = next(segment for segment in parsed.segments if segment.sources)
    return cards.text_layer(parsed, story, cards.SIZES["landscape"]).getchannel("A")


@pytest.mark.parametrize("orientation", ORIENTATIONS)
def test_the_table_knows_the_frames_of_the_video(orientation):
    assert tuple(TABLE["frames"][orientation]) == cards.SIZES[orientation]


@pytest.mark.parametrize("orientation", ORIENTATIONS)
@pytest.mark.parametrize("place", PRESENTERS)
def test_the_presenter_stands_where_the_table_says(orientation, place):
    size = cards.SIZES[orientation]
    left, top, width, height = presenter(orientation, place)
    assert cards.presenter_box(size, place) == (width, height)
    assert cards.place(size, (width, height), place) == (left, top)


@pytest.mark.parametrize("orientation", ORIENTATIONS)
@pytest.mark.parametrize("place", PRESENTERS)
def test_the_drawn_presenter_fills_the_box_of_the_table(orientation, place):
    """What stands in for a person is drawn into exactly the box the preview shows."""
    size = cards.SIZES[orientation]
    left, top, width, height = presenter(orientation, place)
    picture = Image.new("RGBA", size, (0, 0, 0, 0))
    picture.alpha_composite(cards._placeholder(cards.presenter_box(size, place)), (left, top))
    assert picture.getbbox() == (left, top, left + width, top + height)


@pytest.mark.parametrize("orientation", ORIENTATIONS)
def test_the_disclosure_sits_where_the_table_says(orientation):
    size = cards.SIZES[orientation]
    for text in OVERLAYS:
        drawn, _ = cards.badge_box(size, text)
        left, top, width, height = badge(orientation, text)
        assert (drawn[1], drawn[3], drawn[2]) == (top, top + height, left + width)
        # The width follows the text, so the table may be a tenth off.
        assert abs((drawn[2] - drawn[0]) - width) <= 0.1 * (drawn[2] - drawn[0])


def test_the_logo_stands_where_the_table_says(data, tmp_path):
    """A logo of two to one keeps the whole box of the table."""
    values = TABLE["logo"]
    Image.new("RGBA", (values["width"] * 2, values["height"] * 2), (200, 200, 200, 255)).save(tmp_path / "logo.png")
    data["station"] = {"name": "", "logo": "logo.png"}
    data["studio"] = {"presenter_position": "right"}
    parsed = job.parse(data, tmp_path)
    layer = cards.text_layer(parsed, parsed.segments[0], cards.SIZES["landscape"]).getchannel("A")
    size = cards.SIZES["landscape"]
    box = (size[0] - values["width"] - values["right"], values["top"])
    assert layer.crop((*box, box[0] + values["width"], box[1] + values["height"])).getbbox() == (0, 0, values["width"], values["height"])


@pytest.mark.parametrize("place", PRESENTERS)
@pytest.mark.parametrize("where", SOURCES)
def test_the_sources_stand_where_the_table_says(data, tmp_path, place, where):
    """The sources stand at the top or at the bottom of the band of the headline."""
    layer = text_layer(data, tmp_path, place, where)
    left, top, width, height = band("landscape", place, where)
    edge = left + min(width, 300)
    if where == "top_left":
        # The first line stands at the top of the band.
        assert layer.crop((left, top, edge, top + 24)).getbbox()
        return
    # The last line stands at the bottom of the band, not above it.
    assert layer.crop((left, top + height - 30, edge, top + height)).getbbox()
    if place == "center":
        # Nothing else stands between the panel and the band, so the space above stays empty.
        assert not layer.crop((left, top - 60, edge, top - 6)).getbbox()


@pytest.mark.parametrize("orientation", ORIENTATIONS)
@pytest.mark.parametrize("where", ["bottom", "top"])
def test_the_subtitles_stand_where_the_table_says(orientation, where):
    values = TABLE["subtitles"][orientation]
    assert values["bottom"] == reel.CAPTION_TOP
    assert values["top"] == reel.CAPTION_HIGH
    assert values["top_below_sources"] == reel.CAPTION_BELOW_SOURCES
    assert values[where] in (reel.CAPTION_TOP, reel.CAPTION_HIGH)
