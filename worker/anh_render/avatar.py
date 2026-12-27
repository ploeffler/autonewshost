"""Presenter animation: the mouth follows the speech, with blinking and a slight head movement.

Offline and with Pillow only, no models. The mouth is driven by the loudness of
the speech (an approximation, not phoneme-exact lip sync; taken over from
legacy/scripts/lipsync.py). There are two kinds of puppets: the built-in figures,
drawn here as separate transparent layers (own drawings, GPL-3.0-or-later), and
a presenter picture whose mouth rectangle the job names.

This is one module rather than a folder, so that build.py and the plugin, which
both pack anh_render/*.py, carry it without changes.
"""

import math
import random

from PIL import Image, ImageChops, ImageDraw, ImageFilter

from anh_render import media, subtitles

LEVELS = 4  # mouth openings above "closed"
BOB_PIXELS = 3
BOB_SECONDS = 4.7
BLINK_FRAMES = 3
_LEVEL_FRAMES = round(1 / media.FPS / subtitles.FRAME_SECONDS)


def mouth_levels(wav, frames):
    """Mouth opening 0..LEVELS for each of ``frames`` video frames of one speech WAV."""
    levels, _ = subtitles.frame_levels(wav)
    energy = []
    for frame in range(frames):
        window = levels[frame * _LEVEL_FRAMES:(frame + 1) * _LEVEL_FRAMES]
        energy.append(sum(window) / len(window) if window else 0.0)
    spoken = sorted(value for value in energy if value > 30)
    if not spoken:
        return [0] * frames
    peak = spoken[int(len(spoken) * 0.85)]
    openings, previous = [], 0.0
    for value in energy:
        target = max(0.0, min(1.0, (value / peak - 0.08) / 0.8))
        previous = 0.25 * previous + 0.75 * target
        openings.append(round(previous * LEVELS))
    return openings


class Motion:
    """Blinking and head movement over the whole episode; the same job gives the same motion."""

    def __init__(self, seed):
        self._random = random.Random(str(seed))
        self._blink = self._pause()

    def _pause(self):
        return self._random.randint(int(2.5 * media.FPS), int(5.5 * media.FPS))

    def states(self, mouths, first_frame):
        """``(mouth, blink, bob)`` per frame; call once per segment, in order."""
        found = []
        for frame, mouth in enumerate(mouths, first_frame):
            if frame >= self._blink + BLINK_FRAMES:
                self._blink = frame + self._pause()
            blink = self._blink <= frame
            phase = 2 * math.pi * frame / (BOB_SECONDS * media.FPS)
            found.append((mouth, blink, round(BOB_PIXELS * (1 - math.cos(phase)) / 2)))
        return found


# The built-in figures, on a canvas of 400 x 500 units.
FIGURES = {
    "alex": {"skin": "#e2ac86", "hair": "#3b2a21", "jacket": "#31496e", "shirt": "#eef1f6", "long": False, "glasses": False},
    "kim": {"skin": "#9c6b4a", "hair": "#17110f", "jacket": "#7a2f45", "shirt": "#f2e7d3", "long": True, "glasses": True},
}
_CANVAS = (400, 500)
_MOUTH = (200, 262)


class _Pen:
    """One transparent layer, drawn at double size and scaled down for smooth edges."""

    def __init__(self, size):
        self.size = size
        self.scale = 2 * size[1] / _CANVAS[1]
        self.image = Image.new("RGBA", (size[0] * 2, size[1] * 2), (0, 0, 0, 0))
        self.draw = ImageDraw.Draw(self.image)

    def _box(self, box):
        return [value * self.scale for value in box]

    def ellipse(self, box, **kwargs):
        self.draw.ellipse(self._box(box), **kwargs)

    def rounded(self, box, radius, **kwargs):
        self.draw.rounded_rectangle(self._box(box), radius=radius * self.scale, **kwargs)

    def polygon(self, points, fill):
        self.draw.polygon([(x * self.scale, y * self.scale) for x, y in points], fill=fill)

    def arc(self, box, start, end, fill, width):
        self.draw.arc(self._box(box), start, end, fill=fill, width=max(1, round(width * self.scale)))

    def outline(self, box, color, width):
        self.draw.ellipse(self._box(box), outline=color, width=max(1, round(width * self.scale)))

    def done(self):
        return self.image.resize(self.size, Image.Resampling.LANCZOS)


class Figure:
    """A drawn presenter: body, head, eyes and mouth as separate layers."""

    def __init__(self, name, box):
        look = FIGURES[name]
        scale = min(box[0] / _CANVAS[0], box[1] / _CANVAS[1])
        self.size = (max(1, round(_CANVAS[0] * scale)), max(1, round(_CANVAS[1] * scale)))
        self._body = self._draw_body(look)
        self._head = self._draw_head(look)
        self._eyes = [self._draw_eyes(look, closed) for closed in (False, True)]
        self._mouths = [self._draw_mouth(level) for level in range(LEVELS + 1)]

    def _draw_body(self, look):
        pen = _Pen(self.size)
        if look["long"]:
            pen.rounded((78, 80, 322, 350), 90, fill=look["hair"])
        pen.rounded((168, 270, 232, 370), 26, fill=look["skin"])
        pen.rounded((40, 340, 360, 640), 110, fill=look["jacket"])
        pen.polygon([(160, 342), (240, 342), (200, 450)], look["shirt"])
        pen.polygon([(160, 342), (200, 450), (138, 392)], "#00000040")
        pen.polygon([(240, 342), (200, 450), (262, 392)], "#00000040")
        return pen.done()

    def _draw_head(self, look):
        pen = _Pen(self.size)
        pen.ellipse((94, 178, 126, 228), fill=look["skin"])
        pen.ellipse((274, 178, 306, 228), fill=look["skin"])
        pen.ellipse((108, 74, 292, 322), fill=look["skin"])
        # Hair: the top of a slightly larger oval, with a parting.
        pen.draw.chord(pen._box((100, 58, 300, 250)), 185, 355, fill=look["hair"])
        pen.ellipse((100, 92, 196, 156), fill=look["hair"])
        pen.ellipse((166, 70, 296, 142), fill=look["hair"])
        pen.arc((136, 156, 180, 184), 200, 340, look["hair"], 6)
        pen.arc((220, 156, 264, 184), 200, 340, look["hair"], 6)
        pen.arc((182, 190, 214, 232), 20, 130, "#00000055", 4)
        return pen.done()

    def _draw_eyes(self, look, closed):
        pen = _Pen(self.size)
        for x in (158, 242):
            if closed:
                pen.arc((x - 17, 174, x + 17, 198), 20, 160, "#2a1b14", 5)
            else:
                pen.ellipse((x - 17, 180, x + 17, 204), fill="#ffffff")
                pen.ellipse((x - 8, 184, x + 8, 200), fill="#3a2a20")
                pen.ellipse((x - 2, 187, x + 4, 193), fill="#ffffff")
            if look["glasses"]:
                pen.outline((x - 30, 166, x + 30, 218), "#d9b25f", 5)
        if look["glasses"]:
            pen.arc((186, 182, 214, 202), 200, 340, "#d9b25f", 5)
        return pen.done()

    def _draw_mouth(self, level):
        pen = _Pen(self.size)
        x, y = _MOUTH
        if not level:
            pen.arc((x - 30, y - 26, x + 30, y + 8), 30, 150, "#7c2f33", 6)
            return pen.done()
        half, height = 26 - level, 5 + 7 * level
        pen.ellipse((x - half, y - height / 2 - 2, x + half, y + height / 2 + 2), fill="#a8474a")
        pen.ellipse((x - half + 4, y - height / 2 + 2, x + half - 4, y + height / 2 - 2), fill="#3a1216")
        if level > 1:
            pen.rounded((x - half + 10, y - height / 2 + 2, x + half - 10, y - height / 2 + 8), 3, fill="#f4f1ea")
        return pen.done()

    def pose(self, mouth=0, blink=False, bob=0):
        image = self._body.copy()
        for layer in (self._head, self._eyes[blink], self._mouths[mouth]):
            image.alpha_composite(layer, (0, bob))
        return image


def _region(size, spec):
    """Pixel box of a rectangle given as centre and size in shares of the picture."""
    width, height = size
    w, h = max(10, int(width * spec["width"])), max(6, int(height * spec["height"]))
    x, y = int(width * spec["x"]), int(height * spec["y"])
    if not (w < width // 2 and h < height // 5 and w // 2 < x < width - w // 2 and h < y < height - h):
        raise ValueError("The mouth or eye rectangle does not fit the picture.")
    return x - w // 2, y - h, x + w // 2, y + h


class Portrait:
    """A presenter picture: the mouth region opens, the eyelids close if eyes are named."""

    def __init__(self, picture, mouth, eyes=()):
        self._picture = picture
        self.size = picture.size
        box = _region(picture.size, mouth)
        original = picture.crop(box)
        width, height = original.size
        mask = Image.new("L", original.size, 0)
        ImageDraw.Draw(mask).ellipse((3, 2, width - 3, height - 2), fill=220)
        mask = mask.filter(ImageFilter.GaussianBlur(max(2, height // 6)))
        self._mouths = [None]
        for level in range(1, LEVELS + 1):
            opening = level / LEVELS
            stretched_height = round(height * (1 + 0.9 * opening))
            stretched = original.resize((width, stretched_height), Image.Resampling.BICUBIC)
            patch = stretched.crop((0, (stretched_height - height) // 2, width, (stretched_height - height) // 2 + height))
            inside = Image.new("L", original.size, 0)
            half_w, half_h = width * 0.26, max(1.0, height * 0.24 * opening)
            ImageDraw.Draw(inside).ellipse(
                (width / 2 - half_w, height / 2 - half_h, width / 2 + half_w, height / 2 + half_h), fill=235)
            patch.paste((48, 14, 18, 255), (0, 0), inside.filter(ImageFilter.GaussianBlur(max(1, height // 20))))
            # Never paint outside the presenter.
            alpha = ImageChops.multiply(mask, original.getchannel("A"))
            self._mouths.append((patch, box[:2], alpha))
        self._lids = [self._lid(spec) for spec in eyes]

    def _lid(self, spec):
        left, top, right, bottom = _region(self.size, spec)
        # The skin just above the eye.
        color = self._picture.getpixel(((left + right) // 2, max(0, top - 2)))
        lid = Image.new("RGBA", (right - left, bottom - top), (0, 0, 0, 0))
        draw = ImageDraw.Draw(lid)
        draw.ellipse((0, 0, lid.width - 1, lid.height - 1), fill=color)
        dark = tuple(channel // 3 for channel in color[:3]) + (color[3],)
        draw.line((lid.width * 0.15, lid.height * 0.62, lid.width * 0.85, lid.height * 0.62), fill=dark, width=max(1, lid.height // 10))
        return lid, (left, top)

    def pose(self, mouth=0, blink=False, bob=0):
        face = self._picture.copy()
        if mouth:
            patch, position, mask = self._mouths[mouth]
            face.paste(patch, position, mask)
        if blink:
            for lid, position in self._lids:
                face.alpha_composite(lid, position)
        if not bob:
            return face
        image = Image.new("RGBA", self.size, (0, 0, 0, 0))
        image.paste(face, (0, bob))
        return image
