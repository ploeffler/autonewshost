"""Own videos between the blocks of an episode.

As in studio.py the files are data from outside, so the reader of ffmpeg is fixed by the
ending of the name. The episode is rendered as if there were no videos; then its picture
and sound are cut at whole frames and the excerpts are put in between. Unlike an intro, a
video that cannot be read stops the job: nothing somebody has approved is left out silently.
"""

import math
import re
from dataclasses import dataclass
from pathlib import Path

from PIL import Image, ImageDraw

from anh_render import RenderError, cards, media, studio, subtitles

# How loud the speech is taken to be if it cannot be measured, in LUFS.
LOUDNESS = -18.0
# Longest time the title is a subtitle if the video has none of its own.
TITLE_SECONDS = 5.0
RATE = 48000
_SOUND = f"aresample={RATE},aformat=channel_layouts=stereo"


@dataclass(frozen=True)
class Excerpt:
    """An excerpt that is ready to be put in; ``at`` is a time of the finished speech."""

    video: object
    at: float
    picture: Path | None
    sound: Path

    @property
    def seconds(self):
        return frames(self.video) / media.FPS


def frames(video):
    return max(1, round((video.end - video.start) * media.FPS))


def _measure(arguments, work):
    """How loud a sound is, in LUFS; -70 is silence."""
    listing = work / "loudness.txt"
    listing.unlink(missing_ok=True)
    media.run([*arguments, "-af", f"ebur128=metadata=1,ametadata=mode=print:key=lavfi.r128.I:file={listing}", "-f", "null", "-"])
    found = re.findall(r"r128\.I=(-?[\d.]+)", listing.read_text()) if listing.is_file() else []
    return float(found[-1]) if found else -70.0


def caption_layer(size, label, overlay):
    """``(picture, height)``: source and disclosure at the bottom, and how much is free above them.

    They stand side by side if there is room, else the source is above the disclosure.
    """
    width, height = size
    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    draw = ImageDraw.Draw(layer)
    box, _ = cards.badge_box(size, overlay)
    font = cards._font(24)
    beside = box[0] - 24 - 24 - 32
    stacked = beside < 300
    room = width - 48 - 32 if stacked else beside
    lines = cards.wrap(draw, label, font, room)
    if len(lines) > 2:
        lines = [lines[0], " ".join(lines[1:])]
        while draw.textlength(lines[1] + " …", font=font) > room:
            lines[1] = lines[1][:-1].rstrip()
        lines[1] += " …"
    step = 30
    bottom = box[1] - 12 if stacked else box[3]
    top = bottom - max(44, len(lines) * step + 14)
    right = 24 + 32 + round(max(draw.textlength(line, font=font) for line in lines))
    draw.rounded_rectangle((24, top, right, bottom), radius=8, fill=(0, 0, 0, 235))
    middle = (top + bottom) / 2 - (len(lines) - 1) * step / 2
    for row, line in enumerate(lines):
        draw.text((40, middle + row * step), line, font=font, fill="#ffffff", anchor="lm")
    cards._badge(draw, size, overlay)
    free = min(top, box[1]) - 12
    return layer, free - free % 2


def _excerpt(job, work, video, number, at, speech):
    """Picture and sound of one excerpt, both exactly ``frames(video)`` long."""
    length = frames(video)
    source = ["-protocol_whitelist", "file,pipe", "-f", studio.READERS[video.file.suffix.lower()],
              "-ss", f"{video.start:.3f}", "-t", f"{length / media.FPS:.3f}", "-i", str(video.file)]
    picture = None
    if job.format == "video":
        width, height = cards.SIZES[job.orientation]
        layer, free = caption_layer((width, height), video.label, job.disclosure["overlay"])
        captions = work / f"own-{number}.png"
        layer.save(captions)
        if video.fit == "crop":
            shape = f"scale={width}:{height}:force_original_aspect_ratio=increase,crop={width}:{height}"
        else:
            # The captions stand below the video, so they cover nothing that is in it.
            shape = (f"scale={width}:{free}:force_original_aspect_ratio=decrease:force_divisible_by=2,"
                     f"pad={width}:{height}:(ow-iw)/2:({free}-ih)/2")
        picture = work / f"own-{number}.mp4"
        media.run([*source[2:], "-protocol_whitelist", "file,pipe", "-i", str(captions), "-filter_complex",
                   f"[0:v:0]scale=trunc(iw*sar/2)*2:ih,setsar=1,fps={media.FPS}:start_time=0,{shape},setsar=1,"
                   f"tpad=stop_mode=clone:stop=-1,trim=end_frame={length}[shown];[shown][1:v]overlay=0:0,format=yuv420p[v]",
                   "-map", "[v]", "-an", "-map_metadata", "-1", "-frames:v", str(length),
                   "-c:v", "libx264", "-preset", "veryfast", "-crf", "20", str(picture)])
    sound = work / f"own-{number}.wav"
    if video.sound:
        taken = [*source[2:], "-map", "0:a:0"]
        loud = _measure(taken, work)
        gain = max(-20.0, min(20.0, speech - loud)) if loud > -60 else 0.0
        gain += 20 * math.log10(video.volume / 100)
        # A sound that begins later than the picture stays where it is.
        media.run([*taken, "-af", f"aresample={RATE}:async=1:first_pts=0,volume={gain:.2f}dB,aformat=channel_layouts=stereo,"
                   f"alimiter=limit=0.9:level=disabled,apad,atrim=end_sample={length * RATE // media.FPS}",
                   "-map_metadata", "-1", "-c:a", "pcm_s16le", str(sound)])
    else:
        media.run(["-f", "lavfi", "-i", f"anullsrc=r={RATE}:cl=stereo", "-t", f"{length / media.FPS:.3f}", "-c:a", "pcm_s16le", str(sound)])
    return Excerpt(video, at, picture, sound)


def prepare(job, work, times, audio):
    """``(excerpts, left_out)`` in the order of the script; without a picture only sound counts."""
    if not job.videos:
        return [], []
    loud = _measure(["-f", "wav", "-i", str(audio)], work)
    speech = loud if loud > -60 else LOUDNESS
    excerpts, left_out = [], []
    for number, video in enumerate(job.videos):
        if job.format == "audio" and not video.sound:
            left_out.append({"segment": video.segment, "left_out": "silent"})
            continue
        at = times[video.before][0] if video.before < len(times) else times[-1][2]
        try:
            excerpts.append(_excerpt(job, work, video, number, at, speech))
        except RenderError as error:
            raise RenderError(f"The own video in segment {video.segment + 1} cannot be used. {error}") from error
    return excerpts, left_out


def moved(excerpts, second, begins=True):
    """A time of the speech in the finished episode.

    What begins where a video is put in comes after it, what ends there comes before.
    """
    return second + sum(e.seconds for e in excerpts if (e.at <= second + 0.001 if begins else e.at < second - 0.001))


def starts(excerpts):
    """When each excerpt begins in the finished episode."""
    found, before = [], 0.0
    for excerpt in excerpts:
        found.append(excerpt.at + before)
        before += excerpt.seconds
    return found


def cues(excerpts, width=42):
    """Subtitles of the videos ``(start_ms, end_ms, text)``: their own, or the title for a moment."""
    found = []
    for excerpt, start in zip(excerpts, starts(excerpts)):
        own = excerpt.video.cues or ((0.0, min(TITLE_SECONDS, excerpt.seconds), excerpt.video.title),)
        for begin, end, text in own:
            end = min(end, excerpt.seconds)
            chunks = subtitles.cue_chunks(text, width)
            total = sum(len(chunk) for chunk in chunks)
            for chunk in chunks:
                until = begin + (end - begin) * len(chunk) / total
                if round(until * 1000) > round(begin * 1000):
                    found.append((round((start + begin) * 1000), round((start + until) * 1000), chunk))
                total -= len(chunk)
                begin = until
    return found


def splice(excerpts, main, audio, length, target, metadata, before=(), after=()):
    """Writes the episode with the excerpts.

    ``main`` is the video without them, or None for sound alone; ``before`` and ``after`` are
    clips with picture and sound. Each piece of the episode is read on its own, so nothing
    long has to be kept in memory.
    """
    pieces, done = [(clip, None, 0, 0) for clip in before], 0
    for excerpt in excerpts:
        cut = round(excerpt.at * media.FPS)
        if cut > done:
            pieces.append((main, audio, done, cut - done))
            done = cut
        pieces.append((excerpt.picture, excerpt.sound, 0, frames(excerpt.video)))
    rest = round(length * media.FPS) - done
    if rest > 0:
        pieces.append((main, audio, done, rest))
    pieces += [(clip, None, 0, 0) for clip in after]

    inputs, graph, pads, number = [], [], "", 0
    for piece, (picture, sound, start, count) in enumerate(pieces):
        part = ["-ss", f"{start / media.FPS:.3f}", "-t", f"{count / media.FPS:.3f}"] if count else []
        if main:
            inputs += ["-protocol_whitelist", "file,pipe", *part, "-i", str(picture)]
            exact = f":start_time=0,tpad=stop_mode=clone:stop=-1,trim=end_frame={count}" if count else ""
            graph.append(f"[{number}:v]setsar=1,fps={media.FPS}{exact}[v{piece}]")
            pads += f"[v{piece}]"
        if sound:
            number += 1 if main else 0
            inputs += ["-protocol_whitelist", "file,pipe", *part, "-f", "wav", "-i", str(sound)]
        exact = f",apad,atrim=end_sample={count * RATE // media.FPS}" if count else ""
        graph.append(f"[{number}:a]{_SOUND}{exact}[a{piece}]")
        pads += f"[a{piece}]"
        number += 1
    graph.append(f"{pads}concat=n={len(pieces)}:v={'1:a=1[v][a]' if main else '0:a=1[a]'}")
    encode = ["-map", "[v]", "-c:v", "libx264", "-preset", "veryfast", "-crf", "22"] if main else []
    encode += ["-map", "[a]", "-map_metadata", "-1"]
    encode += (["-c:a", "aac", "-ar", str(RATE), "-b:a", "160k", "-movflags", "+faststart+use_metadata_tags"] if main
               else ["-c:a", "libmp3lame", "-b:a", "128k", "-ar", "44100"])
    media.run([*inputs[2:], "-filter_complex", ";".join(graph), *encode, *media.metadata_arguments(metadata), str(target)])
