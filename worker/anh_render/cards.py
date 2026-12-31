"""Still pictures of the segments, drawn with Pillow.

All text is drawn here, so no job text ever reaches an ffmpeg filter. Every
card carries the disclosure label at the bottom right.
"""

from dataclasses import replace
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont, ImageOps

from anh_render import RenderError, avatar, disclosure

SIZES = {"landscape": (1280, 720), "portrait": (720, 1280)}
FONT_DIRS = ("/usr/share/fonts/truetype/dejavu", "/usr/share/fonts/dejavu", "/usr/share/fonts/TTF")
FORMATS = ("PNG", "JPEG", "WEBP")
SOURCES_LABEL = {
    "de": ("Quelle", "Quellen"), "en": ("Source", "Sources"), "es": ("Fuente", "Fuentes"),
    "fr": ("Source", "Sources"), "it": ("Fonte", "Fonti"),
}
INK = "#f4f7fc"
PANEL = (11, 19, 34, 225)
MARGIN = 48
# Red of the insert and the opener of breaking news; white on it has a contrast of more than 6:1.
ALERT = "#b3121d"


def font_path(bold=False):
    name = "DejaVuSans-Bold.ttf" if bold else "DejaVuSans.ttf"
    for directory in FONT_DIRS:
        if (Path(directory) / name).is_file():
            return str(Path(directory) / name)
    raise RenderError("DejaVu fonts are not installed (package fonts-dejavu-core).")


def _font(size, bold=False):
    return ImageFont.truetype(font_path(bold), size)


def wrap(draw, text, font, width):
    """Lines no wider than ``width``; a single word that is too long is split."""
    lines, line = [], ""
    for word in text.split():
        trial = (line + " " + word).strip()
        if draw.textlength(trial, font=font) <= width:
            line = trial
            continue
        if line:
            lines.append(line)
        line = ""
        for char in word:
            if line and draw.textlength(line + char, font=font) > width:
                lines.append(line)
                line = ""
            line += char
    if line:
        lines.append(line)
    return lines


def fit(draw, text, width, height, largest=56, smallest=26):
    """Largest bold font at which the text fits the box; cut with an ellipsis if none does."""
    for size in range(largest, smallest - 1, -3):
        font = _font(size, True)
        lines = wrap(draw, text, font, width)
        if len(lines) * size * 1.3 <= height:
            return font, lines, round(size * 1.3)
    rows = max(1, int(height // (size * 1.3)))
    lines = lines[:rows]
    lines[-1] = lines[-1][:-2].rstrip() + " …"
    return font, lines, round(size * 1.3)


def _open(path):
    try:
        with Image.open(path, formats=FORMATS) as image:
            return ImageOps.exif_transpose(image).convert("RGBA")
    except (OSError, ValueError, Image.DecompressionBombError) as error:
        raise RenderError(f"Picture {path.name} cannot be read.") from error


def _background(job, segment, size):
    picture = job.background_of(segment)
    if picture:
        return ImageOps.fit(_open(picture), size)
    return Image.new("RGBA", size, job.background_color)


def badge_box(size, text):
    """Where the disclosure sits: bottom right, inside the picture."""
    draw = ImageDraw.Draw(Image.new("L", (1, 1)))
    font = _font(24, True)
    while draw.textlength(text, font=font) > size[0] - 2 * MARGIN - 32:
        font = _font(font.size - 1, True)
    width = round(draw.textlength(text, font=font)) + 32
    return (size[0] - 24 - width, size[1] - 68, size[0] - 24, size[1] - 24), font


def presenter_box(size, position="right"):
    """The space a presenter may take, standing at the bottom edge."""
    width, height = size
    if height > width:
        return round(width * 0.8), round(height * 0.45)
    # In the middle it stays below the headline.
    return round(width * 0.36), round(height * (0.52 if position == "center" else 0.8))


def place(size, presenter_size, position="right"):
    """Top left corner; in portrait there is room in the centre only."""
    width, height = size
    if height > width or position == "center":
        x = (width - presenter_size[0]) // 2
    else:
        x = 24 if position == "left" else width - presenter_size[0] - 24
    return x, height - presenter_size[1]


def together(job):
    """Whether several presenters stand in the picture."""
    return len(job.presenters) > 1


def _slots(job, size):
    """``{presenter: (left, top, width, height)}`` of everybody when there are several.

    They stand at the bottom edge: side by side, in portrait in rows of two. A person the
    video cannot show keeps a place of their own, with a neutral place in it, so that the
    name tag of one never stands on the figure of another.
    """
    if not together(job):
        return {}
    seen = list(range(len(job.presenters)))
    width, height = size
    columns = 2 if height > width else 4
    rows = [seen[start:start + columns] for start in range(0, len(seen), columns)]
    found = {}
    space = round(height * (0.45 if height > width else 0.46))
    for number, row in enumerate(rows):
        row_height = space // len(rows)
        cell = min((width - 2 * MARGIN) // len(row), round(row_height * 1.1))
        left = (width - cell * len(row)) // 2
        for place_in_row, presenter in enumerate(row):
            found[presenter] = (left + place_in_row * cell, height - row_height * (len(rows) - number), cell, row_height)
    return found


def _box(job, segment, size):
    if together(job):
        return _slots(job, size)[segment.presenter][2:]
    return presenter_box(size, job.presenter_position)


def position(job, segment, size, presenter_size):
    """Top left corner of the presenter of a segment."""
    if not together(job):
        return place(size, presenter_size, job.presenter_position)
    left, top, width, height = _slots(job, size)[segment.presenter]
    return left + (width - presenter_size[0]) // 2, top + height - presenter_size[1]


def puppet(job, segment, size):
    """The animated presenter of a segment, or None for a still (or no) picture.

    Raises if the avatar cannot be built; the caller then keeps the still picture.
    """
    look = job.presenters[segment.presenter]
    if look.image:
        if not look.mouth:
            return None
        picture = ImageOps.contain(_open(look.image), _box(job, segment, size))
        return avatar.Portrait(picture, look.mouth, look.eyes)
    return avatar.Figure(look.figure, _box(job, segment, size)) if look.figure else None


def _placeholder(size):
    """A neutral place for somebody the video cannot show: no figure and no picture."""
    width, height = size
    image = Image.new("RGBA", size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    draw.rounded_rectangle((0, 0, width - 1, height - 1), radius=max(8, round(min(size) * 0.05)), fill=PANEL)
    # Head and shoulders, faint, so nobody takes it for the person of another name tag.
    faint = (244, 247, 252, 80)
    head = round(width * 0.16)
    draw.ellipse((width // 2 - head, round(height * 0.16), width // 2 + head, round(height * 0.16) + 2 * head), fill=faint)
    shoulders = round(height * 0.16)
    draw.rounded_rectangle((round(width * 0.22), height - shoulders, round(width * 0.78), height - 1), radius=shoulders, fill=faint)
    return image


def _still(job, segment, size):
    look = job.presenters[segment.presenter]
    if look.image:
        return ImageOps.contain(_open(look.image), _box(job, segment, size))
    if look.figure:
        try:
            return avatar.Figure(look.figure, _box(job, segment, size)).pose()
        except Exception:  # a failing avatar must not fail the episode
            return None
    return _placeholder(_box(job, segment, size)) if together(job) else None


def card(job, segment, size):
    """The still picture of a segment."""
    image = backdrop(job, segment, size)
    presenter = _still(job, segment, size)
    if presenter:
        image.alpha_composite(presenter, position(job, segment, size, presenter.size))
    image.alpha_composite(text_layer(job, segment, size))
    return image.convert("RGB")


def backdrop(job, segment, size):
    """What lies behind the presenter of a segment: its scene of the studio and the others, who stand still."""
    image = _background(job, segment, size)
    if together(job):
        for number in _slots(job, size):
            if number != segment.presenter:
                silent = replace(segment, presenter=number)
                other = _still(job, silent, size)
                if other:
                    image.alpha_composite(other, position(job, silent, size, other.size))
    return image


def _name_tag(draw, job, segment, size):
    """Name of who speaks, marked as virtual, above the disclosure label."""
    name = job.presenters[segment.presenter].name
    if not name:
        return
    label = disclosure.virtual(name, job.disclosure["language"])
    width = size[0]
    slot = _slots(job, size).get(segment.presenter)
    bottom = badge_box(size, job.disclosure["overlay"])[0][1] - 12
    if slot:
        bottom = min(bottom, slot[1] + slot[3] - 12)
    font, lines, _ = fit(draw, label, width - 2 * MARGIN - 32, 34, 24, 16)
    half = round(draw.textlength(lines[0], font=font)) // 2 + 16
    middle = slot[0] + slot[2] // 2 if slot else width // 2
    middle = max(MARGIN + half, min(width - MARGIN - half, middle))
    box = (middle - half, bottom - 40, middle + half, bottom)
    draw.rounded_rectangle(box, radius=8, fill=PANEL, outline=job.accent_color, width=2)
    draw.text((middle, bottom - 20), lines[0], font=font, fill=INK, anchor="mm")


def _sources(draw, job, segment, font, width):
    """At most two lines that name the sources of a segment."""
    word = SOURCES_LABEL.get(job.language, SOURCES_LABEL["en"])[len(segment.sources) > 1]
    return wrap(draw, word + ": " + ", ".join(segment.sources), font, width)[:2]


def _panel(layer, draw, job, segment, area, several, beside, logo_width):
    """Picture, headline and sources of a segment."""
    left, top, right, bottom = area
    width, height = size = layer.size
    portrait = height > width
    # Several presenters fill the lower part.
    sources_on_top = bool(segment.sources) and (several or job.source_position == "top_left")
    if sources_on_top:
        top = max(top, 180 if beside == "center" and several else 210)
    if job.reel and job.subtitle_position == "top":
        top = max(top, 340)
    title = segment.headline or job.title
    if segment.image:
        picture_height = 100 if beside == "center" else (bottom - top) // 2 + (80 if portrait else 40)
        picture = ImageOps.contain(_open(segment.image), (right - left, picture_height))
        # Never into the station name.
        edge = max(104, top - 40)
        layer.alpha_composite(picture, (left, edge))
        top = edge + picture.height + 20
    if title:
        font, lines, step = fit(draw, title, right - left - 64, max(34, bottom - top - 56))
        panel_bottom = top + len(lines) * step + 56
        draw.rounded_rectangle((left, top, right, panel_bottom), radius=18, fill=PANEL)
        draw.rectangle((left, top, left + 12, panel_bottom), fill=job.accent_color)
        for row, line in enumerate(lines):
            draw.text((left + 36, top + 28 + row * step), line, font=font, fill=INK)

    box = badge_box(size, job.disclosure["overlay"])[0]
    if segment.sources:
        font = _font(22)
        end = width - MARGIN
        if sources_on_top:
            end -= logo_width
        elif beside == "center":
            end = (width - presenter_box(size, "center")[0]) // 2 - 16
        elif beside == "right" and job.presenters[segment.presenter].figure:
            end = right
        lines = _sources(draw, job, segment, font, end - left)
        for row, line in enumerate(lines):
            y = 104 + row * 30 if sources_on_top else box[1] - 16 - (len(lines) - row) * 30
            draw.text((left, y), line, font=font, fill=INK, stroke_width=2, stroke_fill="#0b1322")


def _screen_band(layer, draw, job, segment, sides, several, beside):
    """Headline and sources in front of the large screen of a studio: one low band, so that the screen stays free.

    Where the screen of an uploaded picture is, nobody knows. So the band only keeps clear of the
    people, of the place of the subtitles and of the disclosure label, and brings its own ground.
    """
    width, height = layer.size
    left, right = sides
    if several and beside:
        bottom = height - round(height * 0.46) - 8
    elif beside == "center":
        bottom = height - presenter_box(layer.size, "center")[1] - 8
    else:
        bottom = round(height * 0.82)
    title = segment.headline or job.title
    font, lines, step = fit(draw, title, right - left - 64, 72 if beside == "center" else 106, 36) if title else (None, [], 0)
    small = _font(22)
    sources = _sources(draw, job, segment, small, right - left - 64) if segment.sources else []
    top = bottom - 24 - len(lines) * step - len(sources) * 30
    if segment.image:
        room = min(100 if beside == "center" else 225, top - 16 - 104)
        layer.alpha_composite(ImageOps.contain(_open(segment.image), (right - left, room)), (left, 104))
    if not lines and not sources:
        return
    longest = max([draw.textlength(line, font=font) for line in lines] + [draw.textlength(line, font=small) for line in sources])
    draw.rounded_rectangle((left, top, left + 64 + round(longest), bottom), radius=18, fill=PANEL)
    draw.rectangle((left, top, left + 12, bottom), fill=job.accent_color)
    for row, line in enumerate(lines):
        draw.text((left + 36, top + 10 + row * step), line, font=font, fill=INK)
    for row, line in enumerate(sources):
        draw.text((left + 36, top + 12 + len(lines) * step + row * 30), line, font=small, fill=INK)


def text_layer(job, segment, size):
    """Everything in front of the presenter, the disclosure label included."""
    width, height = size
    portrait = height > width
    look = job.presenters[segment.presenter]
    several = together(job)
    presenter = bool(_slots(job, size)) if several else bool(look.image or look.figure)

    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    draw.rectangle((0, 0, 12, height), fill=job.accent_color)
    logo_width = 0
    if job.logo:
        logo = ImageOps.contain(_open(job.logo), (180, 90))
        layer.alpha_composite(logo, (width - logo.width - 30, 30))
        logo_width = logo.width + 30
    station_left = MARGIN
    if job.breaking:
        station_left = _breaking(draw, job.breaking) + 20
    if job.station:
        font, lines, _ = fit(draw, job.station, width - MARGIN - station_left - logo_width, 40, 28, 18)
        draw.text((station_left, 40), lines[0], font=font, fill=INK)
        draw.rectangle((station_left, 84, station_left + 140, 90), fill=job.accent_color)

    left, right = MARGIN, width - MARGIN
    top, bottom = (170, round(height * 0.5)) if portrait else (170, 540)
    beside = ("center" if several else job.presenter_position) if presenter and not portrait else ""
    if beside == "right":
        right = round(width * 0.62)
    elif beside == "left":
        left = round(width * 0.38)
    elif beside == "center":
        top, bottom = 130, 330
    if segment.scene == "screen" and job.scenes.get("screen") and not portrait:
        _screen_band(layer, draw, job, segment, (left, right), several, beside)
    else:
        _panel(layer, draw, job, segment, (left, top, right, bottom), several, beside, logo_width)

    if several:
        _name_tag(draw, job, segment, size)
    _badge(draw, size, job.disclosure["overlay"])
    return layer


def badge_layer(size, text, breaking=""):
    """The disclosure label, and the insert of breaking news, for pictures that are not drawn here."""
    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    _badge(draw, size, text)
    if breaking:
        _breaking(draw, breaking)
    return layer


def _breaking(draw, text):
    """The insert of breaking news, top left in the row of the station; returns its right edge."""
    font = _font(26, True)
    right = MARGIN + 28 + round(draw.textlength(text, font=font))
    draw.rounded_rectangle((MARGIN, 34, right, 78), radius=6, fill=ALERT)
    draw.text((MARGIN + 14, 56), text, font=font, fill="#ffffff", anchor="lm")
    return right


def opener(job, size):
    """The picture before breaking news begins: the word, the title and the disclosure label."""
    width, height = size
    image = Image.new("RGBA", size, ALERT)
    draw = ImageDraw.Draw(image)
    # The longest word stays in one piece, also in portrait.
    largest = 112
    while largest > 40 and max(draw.textlength(word, font=_font(largest, True)) for word in job.breaking.split()) > width - 2 * MARGIN:
        largest -= 4
    font, lines, step = fit(draw, job.breaking, width - 2 * MARGIN, height // 3, largest, 40)
    top = round(height * 0.45) - len(lines) * step // 2
    for row, line in enumerate(lines):
        draw.text((width // 2, top + row * step), line, font=font, fill="#ffffff", anchor="ma")
    if job.title:
        below = top + len(lines) * step + 24
        draw.rectangle((width // 2 - 70, below, width // 2 + 70, below + 6), fill="#ffffff")
        font, lines, step = fit(draw, job.title, width - 2 * MARGIN, height // 5, 40, 22)
        for row, line in enumerate(lines):
            draw.text((width // 2, below + 30 + row * step), line, font=font, fill="#ffffff", anchor="ma")
    _badge(draw, size, job.disclosure["overlay"])
    return image.convert("RGB")


def insert(path, size, text, frames, growth=0.08, breaking=""):
    """Yields ``frames`` pictures of a scene that slowly comes nearer, each with the disclosure label."""
    # Larger than shown, so that the slow movement stays smooth.
    scene = ImageOps.fit(_open(path).convert("RGB"), (size[0] * 2, size[1] * 2))
    badge = badge_layer(size, text, breaking)
    for number in range(frames):
        zoom = 1 + growth * number / frames
        width, height = scene.width / zoom, scene.height / zoom
        left, top = (scene.width - width) / 2, (scene.height - height) / 2
        image = scene.resize(size, Image.Resampling.BICUBIC, box=(left, top, left + width, top + height)).convert("RGBA")
        image.alpha_composite(badge)
        yield image.convert("RGB")


def _badge(draw, size, text):
    box, font = badge_box(size, text)
    draw.rounded_rectangle(box, radius=8, fill=(0, 0, 0, 235), outline=INK, width=2)
    draw.text(((box[0] + box[2]) // 2, (box[1] + box[3]) // 2), text, font=font, fill="#ffffff", anchor="mm")
