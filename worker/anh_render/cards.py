"""Still pictures of the segments, drawn with Pillow.

All text is drawn here, so no job text ever reaches an ffmpeg filter. Every
card carries the disclosure label at the bottom right.
"""

from pathlib import Path

from PIL import Image, ImageDraw, ImageFont, ImageOps

from anh_render import RenderError, avatar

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


def _background(job, size):
    if job.background:
        return ImageOps.fit(_open(job.background), size)
    return Image.new("RGBA", size, job.background_color)


def badge_box(size, text):
    """Where the disclosure sits: bottom right, inside the picture."""
    draw = ImageDraw.Draw(Image.new("L", (1, 1)))
    font = _font(24, True)
    while draw.textlength(text, font=font) > size[0] - 2 * MARGIN - 32:
        font = _font(font.size - 1, True)
    width = round(draw.textlength(text, font=font)) + 32
    return (size[0] - 24 - width, size[1] - 68, size[0] - 24, size[1] - 24), font


def presenter_box(size):
    """The space a presenter may take, standing at the bottom edge."""
    width, height = size
    portrait = height > width
    return round(width * (0.8 if portrait else 0.36)), round(height * (0.45 if portrait else 0.8))


def place(size, presenter_size):
    """Top left corner: centred in portrait, else at the right."""
    width, height = size
    x = (width - presenter_size[0]) // 2 if height > width else width - presenter_size[0] - 24
    return x, height - presenter_size[1]


def puppet(job, segment, size):
    """The animated presenter of a segment, or None for a still (or no) picture.

    Raises if the avatar cannot be built; the caller then keeps the still picture.
    """
    look = job.presenters[segment.presenter]
    if look.image:
        if not look.mouth:
            return None
        return avatar.Portrait(ImageOps.contain(_open(look.image), presenter_box(size)), look.mouth, look.eyes)
    return avatar.Figure(look.figure, presenter_box(size)) if look.figure else None


def _still(job, segment, size):
    look = job.presenters[segment.presenter]
    if look.image:
        return ImageOps.contain(_open(look.image), presenter_box(size))
    if look.figure:
        try:
            return avatar.Figure(look.figure, presenter_box(size)).pose()
        except Exception:  # a failing avatar must not fail the episode
            return None
    return None


def card(job, segment, size):
    """The still picture of a segment."""
    image = _background(job, size)
    presenter = _still(job, segment, size)
    if presenter:
        image.alpha_composite(presenter, place(size, presenter.size))
    image.alpha_composite(text_layer(job, segment, size))
    return image.convert("RGB")


def backdrop(job, size):
    """What lies behind an animated presenter."""
    return _background(job, size)


def text_layer(job, segment, size):
    """Everything in front of the presenter, the disclosure label included."""
    width, height = size
    portrait = height > width
    look = job.presenters[segment.presenter]
    presenter = bool(look.image or look.figure)

    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    draw.rectangle((0, 0, 12, height), fill=job.accent_color)
    logo_width = 0
    if job.logo:
        logo = ImageOps.contain(_open(job.logo), (180, 90))
        layer.alpha_composite(logo, (width - logo.width - 30, 30))
        logo_width = logo.width + 30
    if job.station:
        font, lines, _ = fit(draw, job.station, width - 2 * MARGIN - logo_width, 40, 28, 18)
        draw.text((MARGIN, 40), lines[0], font=font, fill=INK)
        draw.rectangle((MARGIN, 84, MARGIN + 140, 90), fill=job.accent_color)

    right = width - MARGIN
    if presenter and not portrait:
        right = round(width * 0.62)
    top, bottom = (170, round(height * 0.5)) if portrait else (170, 540)
    title = segment.headline or job.title
    if segment.image:
        picture_height = (bottom - top) // 2 + (80 if portrait else 40)
        picture = ImageOps.contain(_open(segment.image), (right - MARGIN, picture_height))
        layer.alpha_composite(picture, (MARGIN, top - 40))
        top += picture.height - 20
    if title:
        font, lines, step = fit(draw, title, right - MARGIN - 64, bottom - top - 56)
        panel_bottom = top + len(lines) * step + 56
        draw.rounded_rectangle((MARGIN, top, right, panel_bottom), radius=18, fill=PANEL)
        draw.rectangle((MARGIN, top, MARGIN + 12, panel_bottom), fill=job.accent_color)
        for row, line in enumerate(lines):
            draw.text((MARGIN + 36, top + 28 + row * step), line, font=font, fill=INK)

    box, badge_font = badge_box(size, job.disclosure["overlay"])
    if segment.sources:
        word = SOURCES_LABEL.get(job.language, SOURCES_LABEL["en"])[len(segment.sources) > 1]
        font = _font(22)
        lines = wrap(draw, word + ": " + ", ".join(segment.sources), font, (right if look.figure else width - MARGIN) - MARGIN)[:2]
        for row, line in enumerate(lines):
            y = box[1] - 16 - (len(lines) - row) * 30
            draw.text((MARGIN, y), line, font=font, fill=INK, stroke_width=2, stroke_fill="#0b1322")

    draw.rounded_rectangle(box, radius=8, fill=(0, 0, 0, 235), outline=INK, width=2)
    draw.text(((box[0] + box[2]) // 2, (box[1] + box[3]) // 2), job.disclosure["overlay"], font=badge_font, fill="#ffffff", anchor="mm")
    return layer
