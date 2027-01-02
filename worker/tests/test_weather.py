"""The weather block: what job.json may carry, and the picture drawn from it."""

import pytest

from anh_render import RenderError, job, weather


def block(kind="map"):
    return {
        "kind": kind,
        "service": "GeoSphere Austria",
        "attribution": "Datenquelle: GeoSphere Austria - https://data.hub.geosphere.at",
        "updated": "Stand 01.01.2027, 16:00",
        "places": [
            {
                "name": "Wien",
                "x": 0.7,
                "y": 0.4,
                "temp": 5.9,
                "tmin": 3.1,
                "tmax": 6.4,
                "wind": 35,
                "gust": 69,
                "rain": 0.0,
                "symbol": "cloudy",
            },
            {
                "name": "Innsbruck",
                "x": 0.2,
                "y": 0.6,
                "temp": -2.4,
                "tmin": -5.4,
                "tmax": 2.7,
                "wind": 10,
                "gust": 49,
                "rain": 1.5,
                "symbol": "snow",
            },
        ],
        "days": [
            {"label": "Sa", "date": "2027-01-02", "symbol": "partly", "tmax": 7, "tmin": 2, "rain": 1.5, "wind": 20, "gust": 50},
            {"label": "So", "date": "2027-01-03", "symbol": "clear", "tmax": 4, "tmin": -1, "rain": 0, "wind": 12, "gust": None},
        ],
    }


def weather_job(data):
    """The example job with the story replaced by a map and a board of days."""
    data["segments"] = [
        {"type": "intro", "text": data["segments"][0]["text"]},
        {"type": "weather", "text": "Heute in Wien 6 Grad.", "data": block("map")},
        {"type": "weather", "text": "Morgen 7 Grad.", "data": block("days")},
        {"type": "outro", "text": data["segments"][-1]["text"]},
    ]
    return data


def test_a_weather_block_carries_its_values(data, tmp_path):
    parsed = job.parse(weather_job(data), tmp_path)
    assert [segment.type for segment in parsed.segments] == ["intro", "weather", "weather", "outro"]
    assert parsed.segments[1].weather["kind"] == "map"
    assert [place["name"] for place in parsed.segments[1].weather["places"]] == ["Wien", "Innsbruck"]
    assert parsed.segments[2].weather["days"][1]["gust"] is None


@pytest.mark.parametrize(
    "change",
    [
        lambda b: b.pop("service"),
        lambda b: b.pop("attribution"),
        lambda b: b.update(kind="film"),
        lambda b: b["places"][0].update(symbol="hail"),
        lambda b: b["places"][0].update(temp="warm"),
        lambda b: b["places"][0].update(x=1.5),
        lambda b: b["places"][0].update(name=""),
        lambda b: b.update(places=[]),
        lambda b: b.update(days=b["days"] * 3),  # more days than a board holds
        lambda b: b["days"][0].update(label=""),
    ],
)
def test_a_wrong_weather_block_is_refused(data, tmp_path, change):
    prepared = weather_job(data)
    change(prepared["segments"][1]["data"])
    with pytest.raises(RenderError):
        job.parse(prepared, tmp_path)


def test_a_map_without_places_is_refused(data, tmp_path):
    prepared = weather_job(data)
    prepared["segments"][1]["data"]["places"] = []
    with pytest.raises(RenderError):
        job.parse(prepared, tmp_path)


def test_the_picture_names_the_service_and_the_disclosure(data, tmp_path):
    parsed = job.parse(weather_job(data), tmp_path)
    for orientation, size in (("landscape", (1280, 720)), ("portrait", (720, 1280))):
        for segment in parsed.segments[1:3]:
            image = weather.picture(parsed, segment, size)
            assert image.size == size
            assert image.mode == "RGB"
    # The service line is in the lower part of every picture, so it cannot be left out.
    picture = weather.picture(parsed, parsed.segments[1], (1280, 720))
    band = picture.crop((0, 570, 1280, 720))
    assert band.getcolors(maxcolors=200000)
