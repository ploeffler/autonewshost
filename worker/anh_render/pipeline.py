"""Renders one job into an output folder and writes result.json."""

import hashlib
import json
import tempfile
import zipfile
from pathlib import Path

from anh_render import __version__, cards, media, speech, subtitles


def write_json(path, data):
    """Atomic, so that a reader never sees half a file."""
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    temporary = path.with_name(path.name + ".tmp")
    temporary.write_text(json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    temporary.replace(path)


def checksum(path):
    digest = hashlib.sha256()
    with open(path, "rb") as source:
        for block in iter(lambda: source.read(1 << 20), b""):
            digest.update(block)
    return digest.hexdigest()


def render(job, out, synthesize=None, progress=None, voices=None):
    """Writes media, subtitles and result.json to ``out`` and returns the result.

    ``synthesize(text, wav_path)`` defaults to Piper with the job's voice.
    """
    def report(percent, message):
        if progress:
            write_json(progress, {"percent": percent, "message": message})

    out = Path(out)
    out.mkdir(parents=True, exist_ok=True)
    (out / "result.json").unlink(missing_ok=True)
    synthesize = synthesize or speech.Piper(job.voice, job.speaker, job.length_scale, voices)
    label = job.disclosure
    metadata = {**label["metadata"], "title": job.title, "comment": label["description"]}
    files = {}

    with tempfile.TemporaryDirectory() as directory:
        work = Path(directory)
        parts = []
        for number, segment in enumerate(job.segments):
            report(5 + 55 * number // len(job.segments), f"Speech {number + 1}/{len(job.segments)}")
            parts.append(work / f"speech-{number:03d}.wav")
            synthesize(segment.text, parts[-1])
        audio = work / "audio.wav"
        times = media.join_audio(parts, audio)

        cues = []
        for segment, part, (start, spoken_end, _) in zip(job.segments, parts, times):
            cues += subtitles.aligned_cues(segment.text, part, offset=start, limit=spoken_end)
        for kind, text in (("srt", subtitles.to_srt(cues)), ("vtt", subtitles.to_vtt(cues))):
            name = "subtitles." + kind
            (out / name).write_text(text, encoding="utf-8")
            files[name] = "subtitles_" + kind

        report(60, "Writing " + job.format)
        if job.format == "audio":
            media.mp3(audio, out / "media.mp3", metadata)
            files["media.mp3"] = "audio"
        else:
            pictures = []
            for index, segment in enumerate(job.segments):
                pictures.append(work / f"card-{index:03d}.png")
                cards.card(job, segment, cards.SIZES[job.orientation]).save(pictures[-1])
            media.video(pictures, [end - start for start, _, end in times], audio, out / "media.mp4", metadata)
            files["media.mp4"] = "video"

    result = {
        "version": 1,
        "renderer": "anh-render " + __version__,
        "job_id": job.id,
        "episode_id": job.episode_id,
        "script_hash": job.script_hash,
        "script_version": job.script_version,
        "language": job.language,
        # The keys Disclosure\Gate::assert() reads.
        "disclosure": label,
        "auto_approved": job.auto_approved,
        "overlay": label["overlay"],
        "description": label["description"],
        "spoken": "\n\n".join(s.text for s in job.segments),
        "metadata": label["metadata"],
        "voice": job.voice,
        "duration": round(times[-1][2], 3),
        "segments": [
            {"type": s.type, "event_id": s.event_id, "headline": s.headline, "start": round(start, 3), "end": round(end, 3)}
            for s, (start, _, end) in zip(job.segments, times)
        ],
        "files": [
            {"name": name, "kind": kind, "bytes": (out / name).stat().st_size, "sha256": checksum(out / name)}
            for name, kind in files.items()
        ],
    }
    write_json(out / "result.json", result)
    report(100, "Done")
    return result


def bundle(out, result, target):
    """The one result file of a job: result.json and everything it lists, stored unpacked."""
    target = Path(target)
    target.parent.mkdir(parents=True, exist_ok=True)
    temporary = target.with_name(target.name + ".tmp")
    with zipfile.ZipFile(temporary, "w", zipfile.ZIP_STORED) as archive:
        for name in ["result.json"] + [f["name"] for f in result["files"]]:
            archive.write(Path(out) / name, name)
    temporary.replace(target)
