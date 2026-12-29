"""Short videos in 9:16 (Feinplanung W6-A): one story, subtitles burned into the picture.

A job is a reel when its disclosure has the kind ``reel``. The package is zipped
flat (build.py), so this lives here and not in a folder of its own.
"""

import wave

from PIL import Image, ImageDraw, ImageFont

from anh_render import RenderError, avatar, cards, media

MIN_SECONDS = 15.0
MAX_SECONDS = 60.0
# Characters per subtitle line; big letters on a narrow picture.
CUE_WIDTH = 26
# Upper edge of the subtitles: between the headline panel and the presenter's face.
CAPTION_TOP = 652
CAPTION_SIZE = 40
# Upper edge with subtitles at the top: below logo and station, or below sources there.
CAPTION_HIGH = 130
CAPTION_BELOW_SOURCES = 172


def fit_length(audio, times):
    """Refuses a reel that is too long and fills a short one with silence at the end.

    Returns the times with the end of the last part moved accordingly.
    """
    end = times[-1][2]
    if end > MAX_SECONDS:
        raise RenderError(f"The text is too long for a reel: {end:.0f} s, at most {MAX_SECONDS:.0f} s.")
    if end >= MIN_SECONDS:
        return times
    with wave.open(str(audio), "rb") as source:
        shape = source.getparams()
        data = source.readframes(shape.nframes)
    missing = round(MIN_SECONDS * shape.framerate) - shape.nframes
    with wave.open(str(audio), "wb") as target:
        target.setnchannels(shape.nchannels)
        target.setsampwidth(shape.sampwidth)
        target.setframerate(shape.framerate)
        target.writeframes(data + bytes(missing * shape.nchannels * shape.sampwidth))
    start, spoken_end, _ = times[-1]
    return times[:-1] + [(start, spoken_end, MIN_SECONDS)]


def caption_layer(text, size, edge=CAPTION_TOP):
    """A subtitle on a dark panel, centred, its upper edge at ``edge``."""
    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    width = size[0]
    points = CAPTION_SIZE
    while True:
        font = ImageFont.truetype(cards.font_path(True), points)
        box = draw.multiline_textbbox((0, 0), text, font=font, spacing=8, align="center")
        if box[2] - box[0] <= width - 2 * cards.MARGIN - 40 or points <= 18:
            break
        points -= 2
    text_width, text_height = box[2] - box[0], box[3] - box[1]
    left, top = (width - text_width) // 2, edge + 20
    draw.rounded_rectangle((left - 20, edge, left + text_width + 20, top + text_height + 20), radius=14, fill=cards.PANEL)
    draw.multiline_text((left - box[0], top - box[1]), text, font=font, fill=cards.INK, spacing=8, align="center")
    return layer


def _cue_at(cues, milliseconds):
    for index, (start, end, _) in enumerate(cues):
        if start <= milliseconds < end:
            return index
    return None


def pictures(job, work, parts, times, cues, animate):
    """``(pictures, durations)``; one picture per distinct pose and subtitle.

    With ``animate`` false the presenter stays still.
    """
    size = cards.SIZES[job.orientation]
    motion = avatar.Motion(f"{job.id}/{job.episode_id}")
    files, durations, previous = [], [], None
    for index, (segment, part, (start, _, end)) in enumerate(zip(job.segments, parts, times)):
        first, last = round(start * media.FPS), round(end * media.FPS)
        puppet = cards.puppet(job, segment, size) if animate else None
        if puppet:
            front = cards.text_layer(job, segment, size)
            position = cards.position(job, segment, size, puppet.size)
            backdrop = cards.backdrop(job, segment, size)
            states = list(motion.states(avatar.mouth_levels(part, last - first), first))
        else:
            base = cards.card(job, segment, size).convert("RGBA")
            states = [None] * (last - first)
        made = {}
        edge = CAPTION_TOP
        if job.subtitle_position == "top":
            edge = CAPTION_BELOW_SOURCES if segment.sources and job.source_position == "top_left" else CAPTION_HIGH
        for number, state in enumerate(states):
            cue = _cue_at(cues, (first + number) * 1000 // media.FPS)
            key = (index, state, cue)
            if key == previous:
                durations[-1] += 1 / media.FPS
                continue
            previous = key
            if key not in made:
                made[key] = work / f"reel-{index:03d}-{len(made):04d}.png"
                if puppet:
                    image = backdrop.copy()
                    image.alpha_composite(puppet.pose(*state), position)
                    image.alpha_composite(front)
                else:
                    image = base.copy()
                if cue is not None:
                    image.alpha_composite(caption_layer(cues[cue][2], size, edge))
                image.convert("RGB").save(made[key], compress_level=1)
            files.append(made[key])
            durations.append(1 / media.FPS)
    return files, durations
