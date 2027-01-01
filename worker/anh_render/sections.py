"""A long episode in sections, each rendered in a conversation of its own (#557).

The plugin cuts the spoken blocks into contiguous sections and orders one job per section;
a section job renders only its own blocks. A last job joins the finished sections into one
episode: one sound, one picture, the subtitles with the times of the whole episode, the
chapters and the AI disclosure. Sections are only cut from a plain episode: a reel, an
audio job and an episode with its own videos are rendered in one go.
"""

import json
import subprocess
import tempfile
import zipfile
from dataclasses import replace
from pathlib import Path

from anh_render import RenderError, __version__, disclosure, media, pipeline, subtitles

# Most sections a job may be cut into; the plugin keeps below the limit of running sessions.
MAX_PARTS = 4
# Files a section job writes next to the episode: what it rendered and for which blocks.
PART_FILE = "part.json"
CUES_FILE = "cues.json"
# The one media file of a section.
MEDIA = ("media.mp4", "media.mp3")
# What a section zip may hold; anything else is refused when joining.
PART_MEMBERS = ("result.json", "media.mp4", "media.mp3", "subtitles.srt", "subtitles.vtt", CUES_FILE, PART_FILE)
# How loud the joined episode is taken to be, in LUFS.
LOUDNESS = -16.0
TRUE_PEAK = -1.5


def _whole(value, name):
    if type(value) is not int or value < 0:
        raise RenderError(f"{name} must be a whole number of 0 or more.")
    return value


def part(job, index, of, first, last):
    """The job of one section: its own blocks, the intro at the start, the outro at the end."""
    count = len(job.segments)
    _whole(index, "part")
    _whole(of, "of")
    _whole(first, "first")
    _whole(last, "last")
    if not 1 <= index <= of <= MAX_PARTS:
        raise RenderError(f"A section must be one of 1 to {MAX_PARTS}; {index} of {of} is not.")
    if not 0 <= first <= last < count:
        raise RenderError(f"The section {index} names the blocks {first} to {last} of {count}.")
    if job.videos:
        raise RenderError("An episode with its own videos is rendered in one go.")
    return replace(
        job,
        segments=job.segments[first:last + 1],
        videos=(),
        intro=job.intro if first == 0 else None,
        jingle=job.jingle if first == 0 else None,
        outro=job.outro if last == count - 1 else None,
    )


def render(job, out, index, of, first, last, progress=None, voices=None, synthesize=None):
    """Renders one section into ``out`` and writes ``part.json`` and ``cues.json``."""
    cut = part(job, index, of, first, last)
    out = Path(out)
    result = pipeline.render(cut, out, synthesize=synthesize, progress=progress, voices=voices, cues_path=out / CUES_FILE)
    pipeline.write_json(
        out / PART_FILE,
        {
            "part": index,
            "of": of,
            "first": first,
            "last": last,
            "blocks": len(cut.segments),
            "duration": result["duration"],
        },
    )
    return result


def bundle(out, result, target, extra=(CUES_FILE, PART_FILE)):
    """The one result file of a section job: result.json, its media and what joining needs."""
    target = Path(target)
    target.parent.mkdir(parents=True, exist_ok=True)
    temporary = target.with_name(target.name + ".tmp")
    names = ["result.json"] + [entry["name"] for entry in result["files"]] + list(extra)
    with zipfile.ZipFile(temporary, "w", zipfile.ZIP_STORED) as archive:
        for name in names:
            archive.write(Path(out) / name, name)
    temporary.replace(target)


def _unpack(path, target):
    """Reads one section zip; only the files of a section are taken, nothing else."""
    try:
        with zipfile.ZipFile(path) as archive:
            found = {}
            for name in archive.namelist():
                if name not in PART_MEMBERS:
                    raise RenderError(f"The section holds {name}, which does not belong to it.")
                found[name] = archive.read(name)
    except (zipfile.BadZipFile, OSError) as error:
        raise RenderError("A section of the episode cannot be read.") from error
    for name in ("result.json", PART_FILE):
        if name not in found:
            raise RenderError(f"The section {path.name} holds no {name}.")
    media_name = next((name for name in MEDIA if name in found), "")
    if not media_name:
        raise RenderError(f"The section {path.name} holds no media file.")
    target.mkdir(parents=True, exist_ok=True)
    for name, data in found.items():
        (target / name).write_bytes(data)
    return {
        "dir": target,
        "media": target / media_name,
        "part": json.loads(found[PART_FILE].decode("utf-8")),
        "result": json.loads(found["result.json"].decode("utf-8")),
        "cues": json.loads(found.get(CUES_FILE, b'{"cues": []}').decode("utf-8")).get("cues", []),
    }


def _seconds(path):
    """The length of a media file; ``None`` when it cannot be measured."""
    try:
        out = subprocess.run(
            ["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "default=nw=1:nk=1", str(path)],
            check=True, capture_output=True, text=True, timeout=120,
        ).stdout.strip()
        return float(out)
    except (OSError, subprocess.SubprocessError, ValueError):
        return None


def _checked(job, found):
    """Whether the sections are all there, in order, and cover every block of the job."""
    if not found:
        raise RenderError("The episode has no sections to join.")
    of = _whole(found[0]["part"].get("of"), "of")
    for number, section in enumerate(found, 1):
        info = section["part"]
        first = _whole(info.get("first"), "first")
        last = _whole(info.get("last"), "last")
        if _whole(info.get("of"), "of") != of or _whole(info.get("part"), "part") != number:
            raise RenderError("The sections of the episode do not belong together.")
        if last - first + 1 != _whole(info.get("blocks"), "blocks"):
            raise RenderError(f"Section {number} does not name its blocks.")
    if len(found) != of:
        raise RenderError(f"The episode has {len(found)} sections instead of {of}.")
    if _whole(found[0]["part"].get("first"), "first") != 0 or _whole(found[-1]["part"].get("last"), "last") != len(job.segments) - 1:
        raise RenderError("The sections do not cover the whole episode.")
    for before, after in zip(found, found[1:]):
        if _whole(before["part"].get("last"), "last") + 1 != _whole(after["part"].get("first"), "first"):
            raise RenderError("The sections of the episode leave a gap.")
    return of


def _concat(media_files, target, listing, format_name, metadata):
    """Joins the media of the sections; the sound is brought to one loudness."""
    listing.write_text(
        "ffconcat version 1.0\n" + "".join(f"file '{path.resolve().as_posix()}'\n" for path in media_files),
        encoding="utf-8",
    )
    loudness = f"loudnorm=I={LOUDNESS}:TP={TRUE_PEAK}:LRA=11"
    if format_name == "audio":
        media.run(["-f", "concat", "-safe", "0", "-i", str(listing), "-af", loudness,
                   "-c:a", "libmp3lame", "-b:a", "128k", "-ar", "44100", *media.metadata_arguments(metadata), str(target)])
        return
    media.run(["-f", "concat", "-safe", "0", "-i", str(listing), "-map", "0:v", "-map", "0:a",
               "-c:v", "copy", "-af", loudness, "-c:a", "aac", "-ar", "48000", "-b:a", "128k",
               "-movflags", "+faststart+use_metadata_tags", *media.metadata_arguments(metadata), str(target)])


def _avatar(found):
    """What became of the avatar in the sections: animated only if it was everywhere."""
    states = {str(section["result"].get("avatar", {}).get("status", "none")) for section in found}
    for state in ("still", "none"):
        if state in states:
            return {"status": state}
    return {"status": "animated"}


def join(job, parts, out, progress=None):
    """Joins the finished sections into the episode and returns its result."""
    out = Path(out)
    out.mkdir(parents=True, exist_ok=True)

    def say(percent, message):
        if progress:
            pipeline.write_json(progress, {"percent": percent, "message": message})

    say(5, "Reading sections")
    with tempfile.TemporaryDirectory() as directory:
        work = Path(directory)
        found = [_unpack(Path(path), work / f"part-{number:02d}") for number, path in enumerate(parts, 1)]
        found.sort(key=lambda section: int(section["part"]["part"]))
        of = _checked(job, found)
        offsets, clock = [], 0.0
        for section in found:
            offsets.append(clock)
            measured = _seconds(section["media"])
            clock += measured if measured else float(section["part"]["duration"])

        label = job.disclosure
        metadata = {**label["metadata"], "title": job.title, "comment": label["description"]}
        say(30, "Joining " + ("sound" if job.format == "audio" else "video"))
        name = "media.mp3" if job.format == "audio" else "media.mp4"
        target = out / name
        _concat([section["media"] for section in found], target, work / "sections.txt", job.format, metadata)

        cues = []
        for offset, section in zip(offsets, found):
            cues += [(a + round(offset * 1000), b + round(offset * 1000), text) for a, b, text in section["cues"]]
        cues.sort(key=lambda cue: cue[0])
        top = job.subtitle_position == "top" and not job.reel
        (out / "subtitles.srt").write_text(subtitles.to_srt(cues), encoding="utf-8")
        (out / "subtitles.vtt").write_text(subtitles.to_vtt(cues, top), encoding="utf-8")

        say(80, "Writing result")
        segments = []
        for offset, section in zip(offsets, found):
            for entry in section["result"].get("segments", []):
                shifted = dict(entry)
                for key in ("start", "end"):
                    if isinstance(shifted.get(key), (int, float)):
                        shifted[key] = round(shifted[key] + offset, 3)
                segments.append(shifted)
        result = {
            "version": 1,
            "renderer": "anh-render " + __version__ + " sections",
            "job_id": job.id,
            "episode_id": job.episode_id,
            "script_hash": job.script_hash,
            "script_version": job.script_version,
            "language": job.language,
            "disclosure": label,
            "auto_approved": job.auto_approved,
            "overlay": label["overlay"],
            "description": label["description"],
            "spoken": "\n\n".join(segment.text for segment in job.segments),
            "metadata": metadata,
            "voice": job.voices[0].id,
            "avatar": _avatar(found),
            "duration": round(_seconds(target) or clock, 3),
            "segments": segments,
            "sections": of,
            "files": [
                {
                    "name": subtitle,
                    "kind": "subtitles_" + subtitle.rsplit(".", 1)[-1],
                    "bytes": (out / subtitle).stat().st_size,
                    "sha256": pipeline.checksum(out / subtitle),
                }
                for subtitle in ("subtitles.srt", "subtitles.vtt")
            ]
            + [
                {
                    "name": name,
                    "kind": "audio" if job.format == "audio" else "video",
                    "bytes": target.stat().st_size,
                    "sha256": pipeline.checksum(target),
                }
            ],
        }
        if len(job.voices) > 1:
            result["voices"] = [voice.id for voice in job.voices]
        disclosure.check_spoken(result["spoken"], label)
        pipeline.write_json(out / "result.json", result)
        say(100, "Done")
        return result
