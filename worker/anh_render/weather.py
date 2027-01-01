"""The picture of a weather block: the map of the places or the board of the next days.

Every number here comes from job.json, where the plugin put the values it also spoke. The card
only draws them: it never computes a temperature, so words and picture cannot disagree. The
service that answered and its licence line stand in the picture and cannot be left out.

The symbols are drawn here from shapes, not taken from a service: the symbol codes of GeoSphere
Austria have no published meaning (see issue #594), and the pictures of MET Norway carry their
own licence.
"""

import math

from PIL import Image, ImageDraw

from anh_render import RenderError
from anh_render.cards import _font, badge_layer, fit

INK = "#f4f7fc"
SOFT = (244, 247, 252, 190)
MARGIN = 48
# The heading of a weather picture; other languages get the English words. A board of days names
# the place it speaks about.
HEADINGS = {
    "de": ("Heute", "Die nächsten Tage in %s"),
    "en": ("Today", "The next days in %s"),
}
GUST = {
    "de": "Böen",
    "en": "Gusts",
}
PLAIN = {
    "de": ("Heute", "Die nächsten Tage"),
    "en": ("Today", "The next days"),
}


def picture(job, segment, size):
    """The finished picture of a weather block, with the disclosure label and the source line."""
    data = segment.weather
    if not data:
        raise RenderError("A weather block without values.")
    image = Image.new("RGBA", size, job.background_color)
    draw = ImageDraw.Draw(image)
    footer = _footer(draw, data, size)
    bottom = size[1] - footer
    if "days" == data["kind"]:
        _days(draw, data, size, job, bottom)
    else:
        _map(draw, data, size, job, bottom)
    _source_line(draw, data, size)
    image.alpha_composite(badge_layer(size, job.disclosure["overlay"], job.breaking))
    return image.convert("RGB")


def _heading(draw, job, index, place=""):
    """The heading of the picture, in the language of the episode."""
    words = HEADINGS.get(job.language, HEADINGS["en"])
    text = words[index] % place if place else PLAIN.get(job.language, PLAIN["en"])[index]
    draw.text((MARGIN, 96), text, font=_font(46, True), fill=INK)
    draw.rectangle((MARGIN, 156, MARGIN + 140, 162), fill=job.accent_color)


def _map(draw, data, size, job, bottom):
    """The places on a plain field, each with its symbol, its name and its temperature."""
    width = size[0]
    _heading(draw, job, 0)
    words = GUST.get(job.language, GUST["en"])
    top = 190
    draw.rounded_rectangle((MARGIN, top - 16, width - MARGIN, bottom + 16), radius=16, outline=SOFT, width=2)
    # Room for the symbol above and the name below, so no label leaves the field.
    left, right = MARGIN + 80, width - MARGIN - 80
    upper, lower = top + 45, bottom - 80
    for place in data["places"]:
        x = left + (right - left) * (place["x"] if place["x"] is not None else 0.5)
        y = upper + (lower - upper) * (place["y"] if place["y"] is not None else 0.5)
        symbol(draw, place["symbol"], (x, y - 30), 28, job.accent_color)
        draw.text((x, y + 14), _degree(place["temp"]), font=_font(34, True), fill=INK, anchor="ma")
        draw.text((x, y + 58), place["name"], font=_font(26), fill=SOFT, anchor="ma")
        if place["gust"] is not None and place["gust"] > (place["wind"] or 0):
            draw.text((x, y + 90), f"{words} {_number(place['gust'])}", font=_font(22), fill=SOFT, anchor="ma")


def _days(draw, data, size, job, bottom):
    """The next days side by side: day, symbol, highest and lowest, rain, and the gust where known."""
    width, height = size
    portrait = height > width
    _heading(draw, job, 1, data["place"])
    top = 190
    days = data["days"][: 3 if portrait else 4]
    count = max(1, len(days))
    columns, rows = (1, count) if portrait else (count, 1)
    column_width = (width - 2 * MARGIN) / columns
    row_height = (bottom - top) / rows
    for number, day in enumerate(days):
        column, row = (0, number) if portrait else (number, 0)
        left = MARGIN + column * column_width
        upper = top + row * row_height
        box = (left + 6, upper + 4, left + column_width - 6, upper + row_height - 10)
        draw.rounded_rectangle(box, radius=14, outline=SOFT, width=2)
        middle = (box[0] + box[2]) / 2
        room = box[3] - box[1]
        draw.text((middle, box[1] + room * 0.09), day["label"], font=_font(30, True), fill=INK, anchor="ma")
        symbol(draw, day["symbol"], (middle, box[1] + room * 0.33), 30, job.accent_color)
        draw.text((middle, box[1] + room * 0.52), _degree(day["tmax"]), font=_font(38, True), fill=INK, anchor="ma")
        draw.text((middle, box[1] + room * 0.67), _degree(day["tmin"]), font=_font(26), fill=SOFT, anchor="ma")
        if (day["rain"] or 0) > 0:
            draw.text((middle, box[1] + room * 0.78), f"{_number(day['rain'])} l/m²", font=_font(22), fill=SOFT, anchor="ma")
        if day["gust"] is not None and day["gust"] > (day["wind"] or 0):
            draw.text((middle, box[1] + room * 0.89), f"{GUST.get(job.language, GUST['en'])} {_number(day['gust'])} km/h", font=_font(22), fill=SOFT, anchor="ma")


def _footer(draw, data, size):
    """How much room the service line and the time of the data need at the bottom."""
    _, lines, step = fit(draw, data["attribution"], size[0] - 2 * MARGIN - 60, size[1] // 10, 24, 16)
    return MARGIN + len(lines) * step + 44


def _source_line(draw, data, size):
    """The service and its licence line, always in the picture; the time of the data above it."""
    width, height = size
    font, lines, step = fit(draw, data["attribution"], width - 2 * MARGIN - 60, height // 10, 24, 16)
    top = height - MARGIN - len(lines) * step - 4
    for number, line in enumerate(lines):
        draw.text((MARGIN, top + number * step), line, font=font, fill=SOFT)
    if data["updated"]:
        draw.text((MARGIN, top - 30), data["updated"], font=_font(20), fill=SOFT)


def symbol(draw, name, center, radius, accent):
    """One weather symbol, drawn from shapes so that no picture of a service is needed."""
    x, y = center
    r = radius
    if "clear" == name:
        draw.ellipse((x - r * 0.55, y - r * 0.55, x + r * 0.55, y + r * 0.55), fill="#f5c542")
        for step in range(8):
            angle = math.pi * step / 4
            draw.line(
                (
                    x + math.cos(angle) * r * 0.75,
                    y + math.sin(angle) * r * 0.75,
                    x + math.cos(angle) * r * 1.0,
                    y + math.sin(angle) * r * 1.0,
                ),
                fill="#f5c542",
                width=3,
            )
        return
    if "partly" == name:
        draw.ellipse((x - r * 0.95, y - r * 0.95, x - r * 0.15, y - r * 0.15), fill="#f5c542")
    cloud = (x - r, y - r * 0.2, x + r, y + r * 0.6)
    draw.ellipse((cloud[0], cloud[1], cloud[0] + r, cloud[3]), fill="#cfd8e3")
    draw.ellipse((cloud[0] + r * 0.35, cloud[1] - r * 0.45, cloud[0] + r * 1.35, cloud[3]), fill="#cfd8e3")
    draw.ellipse((cloud[2] - r * 0.9, cloud[1] + r * 0.1, cloud[2], cloud[3]), fill="#cfd8e3")
    draw.rectangle((cloud[0] + r * 0.4, cloud[1] + r * 0.35, cloud[2] - r * 0.4, cloud[3]), fill="#cfd8e3")
    if "overcast" == name:
        draw.ellipse((x - r * 1.1, y - r * 0.5, x + r * 1.1, y + r * 0.7), fill="#9fb0c4")
        return
    if "cloudy" == name or "partly" == name:
        return
    if "rain" == name or "showers" == name:
        for step in (-1, 0, 1):
            draw.line(
                (x + step * r * 0.45, y + r * 0.6, x + step * r * 0.45 - r * 0.15, y + r * 1.15),
                fill="#6fc3f7",
                width=4,
            )
        return
    if "snow" == name:
        for step in (-1, 0, 1):
            draw.ellipse((x + step * r * 0.5 - 4, y + r * 0.75, x + step * r * 0.5 + 4, y + r * 0.95), fill="#e8f1ff")
        return
    if "thunder" == name:
        draw.polygon(
            (
                (x - r * 0.15, y + r * 0.45),
                (x + r * 0.35, y + r * 0.45),
                (x + r * 0.05, y + r * 0.85),
                (x + r * 0.5, y + r * 0.85),
                (x - r * 0.2, y + r * 1.4),
                (x, y + r * 0.95),
                (x - r * 0.35, y + r * 0.95),
            ),
            fill="#f5c542",
        )
        return
    draw.ellipse((x - r * 0.3, y - r * 0.3, x + r * 0.3, y + r * 0.3), outline=accent, width=3)


def _degree(value):
    """A temperature as the words say it: whole degrees, with the sign."""
    if value is None:
        return "–"
    return f"{round(value)}°"


def _number(value):
    """Rain in one decimal, wind whole: the same rounding the plugin uses for the words."""
    return f"{value:.1f}".replace(".", ",") if value % 1 else f"{round(value)}"
