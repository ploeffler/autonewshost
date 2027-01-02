"""Renders one job into an output folder and writes result.json."""

import hashlib
import json
import tempfile
import wave
import zipfile
from pathlib import Path

from anh_render import RenderError, __version__, avatar, cards, disclosure, media, reel, speech, studio, subtitles, videos, weather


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


# Seconds of the opener of breaking news.
OPENER_SECONDS = 1.6

# Seconds a scene lies over the beginning of a block, and the shortest block that gets one.
INSERT_SECONDS = 2.5
INSERT_BLOCK = 2.0


def _with_insert(job, work, index, pictures, durations):
    """The pictures of one segment, its beginning replaced by the scene of ``insert``.

    The length stays the same, so sound, subtitles and chapters are not touched.
    """
    path = job.insert_of(job.segments[index])
    length = sum(durations)
    if not path or length < INSERT_BLOCK:
        return pictures, durations
    frames = min(round(INSERT_SECONDS * media.FPS), int(length * media.FPS))
    shown = []
    try:
        for number, image in enumerate(cards.insert(path, cards.SIZES[job.orientation], job.disclosure["overlay"], frames, breaking=job.breaking)):
            shown.append(work / f"insert-{index:03d}-{number:03d}.png")
            image.save(shown[-1], compress_level=1)
    except RenderError:
        return pictures, durations  # without it rather than not at all
    rest, clock = [], 0.0
    for picture, seconds in zip(pictures, durations):
        clock += seconds
        left = min(seconds, clock - frames / media.FPS)
        if left > 0.001:
            rest.append((picture, left))
    return shown + [picture for picture, _ in rest], [1 / media.FPS] * frames + [seconds for _, seconds in rest]


def _stills(job, work, times):
    pictures, durations = [], []
    for index, (segment, (start, _, end)) in enumerate(zip(job.segments, times)):
        card = work / f"card-{index:03d}.png"
        _still(job, segment, card)
        found = _with_insert(job, work, index, [card], [end - start])
        pictures += found[0]
        durations += found[1]
    return pictures, durations


def _still(job, segment, path):
    """The one picture of a block: its weather picture, otherwise the card with the presenter."""
    if segment.weather:
        weather.picture(job, segment, cards.SIZES[job.orientation]).save(path)
        return
    cards.card(job, segment, cards.SIZES[job.orientation]).save(path)


def _animated(job, work, parts, times):
    """``(pictures, durations)`` with a moving presenter; one picture per distinct pose."""
    size = cards.SIZES[job.orientation]
    motion = avatar.Motion(f"{job.id}/{job.episode_id}")
    backdrops, puppets, pictures, durations = {}, {}, [], []
    begins = []
    for index, (segment, part, (start, _, end)) in enumerate(zip(job.segments, parts, times)):
        begins.append(len(pictures))
        if segment.presenter not in puppets:
            # A weather block is a picture of its own; nobody stands in front of it.
            puppets[segment.presenter] = None if segment.weather else cards.puppet(job, segment, size)
        puppet = puppets[segment.presenter]
        frames = round((end - start) * media.FPS)
        if not puppet:
            pictures.append(work / f"card-{index:03d}.png")
            _still(job, segment, pictures[-1])
            durations.append(frames / media.FPS)
            continue
        view = (segment.presenter, job.background_of(segment))
        if view not in backdrops:
            backdrops[view] = cards.backdrop(job, segment, size)
        front = cards.text_layer(job, segment, size)
        position = cards.position(job, segment, size, puppet.size)
        poses, previous = {}, None
        for state in motion.states(avatar.mouth_levels(part, frames), round(start * media.FPS)):
            if state == previous:
                durations[-1] += 1 / media.FPS
                continue
            previous = state
            if state not in poses:
                poses[state] = work / f"pose-{index:03d}-{len(poses):03d}.png"
                image = backdrops[view].copy()
                image.alpha_composite(puppet.pose(*state), position)
                image.alpha_composite(front)
                image.convert("RGB").save(poses[state], compress_level=1)
            pictures.append(poses[state])
            durations.append(1 / media.FPS)
    parted = [
        _with_insert(job, work, index, pictures[begin:end], durations[begin:end])
        for index, (begin, end) in enumerate(zip(begins, begins[1:] + [len(pictures)]))
    ]
    return [picture for part, _ in parted for picture in part], [seconds for _, part in parted for seconds in part]


def _held_part(part, hold):
    """``part`` with silence at its end, so that the picture of its block stays ``hold`` seconds.

    A block already lasts one gap longer than its speech (media.join_audio), so only the rest is added.
    Returns the file to join and the seconds of its speech, which the subtitles keep to.
    """
    with wave.open(str(part), "rb") as sound:
        shape = sound.getparams()
        data = sound.readframes(shape.nframes)
    spoken = shape.nframes / shape.framerate
    wanted = round((hold - media.GAP_SECONDS) * shape.framerate)
    if hold <= 0 or wanted <= shape.nframes:
        return part, spoken
    target = part.with_name(part.stem + "-hold.wav")
    with wave.open(str(target), "wb") as out:
        out.setnchannels(shape.nchannels)
        out.setsampwidth(shape.sampwidth)
        out.setframerate(shape.framerate)
        out.writeframes(data + bytes((wanted - shape.nframes) * shape.nchannels * shape.sampwidth))
    return target, spoken


def _held(durations, lead):
    """The first picture also stands while the jingle plays."""
    return [durations[0] + lead] + durations[1:]


def _with_opener(job, work, pictures, durations, lead):
    """All pictures: the opener of breaking news, then those of the episode."""
    if not lead or not job.breaking:
        return pictures, _held(durations, lead)
    opener = work / "opener.png"
    cards.opener(job, cards.SIZES[job.orientation]).save(opener)
    return [opener] + pictures, [OPENER_SECONDS] + _held(durations, lead - OPENER_SECONDS)


def _silence(like, target):
    """The sound of the opener in the format of the speech file ``like``; join_audio() adds its gap."""
    with wave.open(str(like), "rb") as speech:
        shape = speech.getparams()
    with wave.open(str(target), "wb") as out:
        out.setnchannels(shape.nchannels)
        out.setsampwidth(shape.sampwidth)
        out.setframerate(shape.framerate)
        samples = round((OPENER_SECONDS - media.GAP_SECONDS) * shape.framerate)
        out.writeframes(bytes(samples * shape.nchannels * shape.sampwidth))
    return target


def _joined(job, work, parts, jingle, audio):
    """``(times, lead)``: joins the sound; ``lead`` is what comes before the first word."""
    first = []
    if job.breaking and job.format == "video":
        first.append(_silence(parts[0], work / "opener.wav"))
    if jingle:
        first.append(jingle)
    times = media.join_audio(first + parts, audio)
    if job.reel and first and times[-1][2] > reel.MAX_SECONDS:
        # A short video that is full does without the opener; the insert stays.
        first = []
        times = media.join_audio(parts, audio)
    lead = times[len(first) - 1][2] if first else 0.0
    return times[len(first):], lead


def _studio_sound(job, work, parts, skipped):
    """The jingle as a WAV like the speech, or None."""
    if not job.jingle or job.reel:
        return None
    try:
        studio.jingle(job.jingle, parts[0], work / "jingle.wav")
    except (RenderError, OSError, EOFError, wave.Error):
        skipped.append("jingle")
        return None
    return work / "jingle.wav"


def _studio_clips(job, work, skipped):
    """``{name: (video, seconds)}`` of intro and outro that could be read; only a video has them."""
    found = {}
    if job.reel or job.format != "video" or not (job.intro or job.outro):
        return found
    size = cards.SIZES[job.orientation]
    badge = work / "badge.png"
    cards.badge_layer(size, job.disclosure["overlay"]).save(badge)
    for name, source in (("intro", job.intro), ("outro", job.outro)):
        if not source:
            continue
        target = work / f"{name}.mp4"
        try:
            found[name] = (target, studio.clip(source, size, badge, target))
        except (RenderError, OSError, EOFError, wave.Error):
            skipped.append(name)
    return found


def _video(job, work, parts, times, cues, audio, target, metadata, lead=0.0):
    """Writes the video and returns what became of the avatar: none, animated or still.

    Whatever goes wrong with the animation, the episode is rendered with still pictures.
    """
    state, reason = "none", ""
    if any(look.mouth if look.image else look.figure for look in job.presenters):
        try:
            if job.reel:
                pictures, durations = reel.pictures(job, work, parts, times, cues, True)
            else:
                pictures, durations = _animated(job, work, parts, times)
            media.video(*_with_opener(job, work, pictures, durations, lead), audio, target, metadata)
            return {"status": "animated"}
        except Exception as error:  # fall back to the still picture
            state = "still"
            reason = str(error) if isinstance(error, (RenderError, ValueError)) else type(error).__name__
    if job.reel:
        pictures, durations = reel.pictures(job, work, parts, times, cues, False)
    else:
        pictures, durations = _stills(job, work, times)
    media.video(*_with_opener(job, work, pictures, durations, lead), audio, target, metadata)
    return {"status": state, "reason": reason} if reason else {"status": state}


def _names(job, firsts):
    """``{cue number: name}`` where somebody else begins to speak; ``firsts`` is the first cue per segment."""
    names, last = {}, None
    for segment, first in zip(job.segments, firsts):
        name = job.presenters[segment.presenter].name
        if len(job.presenters) > 1 and first is not None and segment.presenter != last:
            last = segment.presenter
            if name:
                names[first] = disclosure.virtual(name, job.disclosure["language"])
    return names


def _segments(job, spoken, excerpts, left_out, intro):
    """All segments of the job with their times in the finished file; a video that is left out has none."""
    entries = [
        {"type": s.type, "event_id": s.event_id, "headline": s.headline, "start": round(start, 3), "end": round(end, 3)}
        for s, (start, end) in zip(job.segments, spoken)
    ]
    shown = {
        e.video.segment: {"segment": e.video.segment, "start": round(intro + start, 3), "end": round(intro + start + e.seconds, 3)}
        for e, start in zip(excerpts, videos.starts(excerpts))
    }
    for video in job.videos:
        entry = {"type": "video", "event_id": 0, "headline": video.title}
        entry.update({key: shown[video.segment][key] for key in ("start", "end")} if video.segment in shown else {})
        entries.insert(video.segment, entry)
    return entries, sorted([*shown.values(), *left_out], key=lambda entry: entry["segment"])


def _match_voices(job, parts):
    spoken = {}
    for segment, part in zip(job.segments, parts):
        spoken.setdefault(job.voices[segment.presenter].id, []).append(part)
    speech.match(list(spoken.values()))


def render(job, out, synthesize=None, progress=None, voices=None, cues_path=None):
    """Writes media, subtitles and result.json to ``out`` and returns the result.

    ``synthesize(text, wav_path)`` defaults to Piper with the voice of each presenter.
    ``cues_path`` writes the cues with their speaker names for joining sections (#557).
    """
    def report(percent, message):
        if progress:
            write_json(progress, {"percent": percent, "message": message})

    out = Path(out)
    out.mkdir(parents=True, exist_ok=True)
    (out / "result.json").unlink(missing_ok=True)
    # Only the voices that are heard have to be there.
    heard = sorted({segment.presenter for segment in job.segments if not segment.audio})
    engines = {} if synthesize else dict(zip(heard, speech.engines([job.voices[n] for n in heard], voices)))
    label = job.disclosure
    metadata = {**label["metadata"], "title": job.title, "comment": label["description"]}
    files = {}
    animation = {"status": "none"}

    with tempfile.TemporaryDirectory() as directory:
        work = Path(directory)
        parts = []
        for number, segment in enumerate(job.segments):
            report(5 + 55 * number // len(job.segments), f"Speech {number + 1}/{len(job.segments)}")
            parts.append(work / f"speech-{number:03d}.wav")
            if segment.audio:
                speech.take(segment.audio, parts[-1])
            else:
                (synthesize or engines[segment.presenter])(segment.text, parts[-1])
        _match_voices(job, parts)
        # A rule of the cut may keep the picture of a block longer than its speech: the sound pauses,
        # the picture stays. Both are counted from the same parts, so subtitles and chapters follow.
        speaking = list(parts)
        held = [_held_part(part, segment.hold) for part, segment in zip(parts, job.segments)]
        parts = [part for part, _ in held]
        audio = work / "audio.wav"
        skipped = []
        jingle = _studio_sound(job, work, parts, skipped)
        times, lead = _joined(job, work, parts, jingle, audio)
        width = 42
        if job.reel:
            times = reel.fit_length(audio, times)
            width = reel.CUE_WIDTH

        cues, firsts = [], []
        for segment, part, (start, _, _), (_, spoken) in zip(job.segments, speaking, times, held):
            found = subtitles.aligned_cues(segment.text, part, offset=start, limit=start + spoken, width=width)
            firsts.append(len(cues) if found else None)
            cues += found
        names = _names(job, firsts)
        clips = _studio_clips(job, work, skipped)
        if job.videos:
            report(58, "Own videos")
        excerpts, left_out = videos.prepare(job, work, times, audio)
        # Times in the finished file; the pictures of the episode count from its own start.
        intro = clips["intro"][1] if "intro" in clips else 0.0
        outro = clips["outro"][1] if "outro" in clips else 0.0
        shift = round(intro * 1000)
        shown = [(a + shift, b + shift, text) for a, b, text in cues]
        shown_names = names
        if excerpts:
            # Everything after a video comes later; the names keep to their cues.
            later = [round((videos.moved(excerpts, a / 1000) - a / 1000) * 1000) for a, _, _ in cues]
            parted = [(a + ms, b + ms, text, names.get(n)) for n, ((a, b, text), ms) in enumerate(zip(shown, later))]
            parted += [(a + shift, b + shift, text, None) for a, b, text in videos.cues(excerpts)]
            parted.sort(key=lambda cue: cue[0])
            shown = [cue[:3] for cue in parted]
            shown_names = {n: cue[3] for n, cue in enumerate(parted) if cue[3]}
        if cues_path:
            write_json(cues_path, {"cues": [[round(a, 3), round(b, 3), text] for a, b, text in subtitles.named(shown, shown_names)]})
        top = job.subtitle_position == "top" and not job.reel
        for kind, text in (("srt", subtitles.to_srt(shown, shown_names)), ("vtt", subtitles.to_vtt(shown, top, shown_names))):
            name = "subtitles." + kind
            (out / name).write_text(text, encoding="utf-8")
            files[name] = "subtitles_" + kind

        report(60, "Writing " + job.format)
        if job.format == "audio":
            if excerpts:
                videos.splice(excerpts, None, audio, times[-1][2], out / "media.mp3", metadata)
            else:
                media.mp3(audio, out / "media.mp3", metadata)
            files["media.mp3"] = "audio"
        else:
            target = work / "main.mp4" if clips or excerpts else out / "media.mp4"
            animation = _video(job, work, parts, times, subtitles.named(cues, names), audio, target, metadata, lead)
            before = [clips[name][0] for name in ("intro",) if name in clips]
            after = [clips[name][0] for name in ("outro",) if name in clips]
            if excerpts:
                videos.splice(excerpts, target, audio, times[-1][2], out / "media.mp4", metadata, before, after)
            elif clips:
                studio.join([*before, target, *after], out / "media.mp4", metadata)
            files["media.mp4"] = "video"

    spoken = [(intro + videos.moved(excerpts, start), intro + videos.moved(excerpts, end, False)) for start, _, end in times]
    segments, own = _segments(job, spoken, excerpts, left_out, intro)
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
        "voice": job.voices[0].id,
        "avatar": animation,
        "duration": round(intro + times[-1][2] + sum(e.seconds for e in excerpts) + outro, 3),
        "segments": segments,
        "files": [
            {"name": name, "kind": kind, "bytes": (out / name).stat().st_size, "sha256": checksum(out / name)}
            for name, kind in files.items()
        ],
    }
    if own:
        result["videos"] = own
    if len(job.voices) > 1:
        result["voices"] = [voice.id for voice in job.voices]
    if not job.reel and (job.intro or job.outro or job.jingle):
        opener = OPENER_SECONDS if lead and job.breaking else 0.0
        result["studio"] = {"intro": round(intro, 3), "jingle": round(lead - opener, 3), "outro": round(outro, 3), "skipped": skipped}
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
