"""Intro, outro and jingle of a studio.

The files are data from outside: the reader of ffmpeg is fixed by the ending of the
name, so a file cannot pose as a playlist that pulls in other files. A clip gets the
disclosure picture on every frame before it is joined with the episode. This is one
module rather than a folder, so that build.py and the plugin carry it.
"""

import wave

from anh_render import media

# Longest part of a clip or jingle that is used.
CLIP_SECONDS = 30
READERS = {".mp4": "mp4", ".webm": "matroska", ".mp3": "mp3", ".m4a": "mp4", ".wav": "wav", ".ogg": "ogg"}
_SOUND = "aresample=48000,aformat=channel_layouts=stereo"


def _input(path):
    return ["-protocol_whitelist", "file,pipe", "-f", READERS[path.suffix.lower()], "-t", str(CLIP_SECONDS), "-i", str(path)]


def seconds(path):
    with wave.open(str(path), "rb") as source:
        return source.getnframes() / source.getframerate()


def jingle(source, like, target):
    """``source`` as a WAV in the format of the speech file ``like``."""
    with wave.open(str(like), "rb") as speech:
        channels, rate = speech.getnchannels(), speech.getframerate()
    media.run([*_input(source)[2:], "-vn", "-ac", str(channels), "-ar", str(rate), "-c:a", "pcm_s16le", str(target)])
    if not seconds(target):
        raise media.RenderError("The jingle has no sound.")


def clip(source, size, badge, target):
    """Writes ``source`` at the size of the episode, with sound and ``badge``; returns its seconds."""
    width, height = size
    picture = target.with_name(target.stem + "-picture.mp4")
    media.run([*_input(source)[2:], "-protocol_whitelist", "file,pipe", "-i", str(badge), "-filter_complex",
               f"[0:v:0]scale={width}:{height}:force_original_aspect_ratio=decrease,"
               f"pad={width}:{height}:(ow-iw)/2:(oh-ih)/2,setsar=1,fps={media.FPS}[scaled];"
               "[scaled][1:v]overlay=0:0,format=yuv420p[v]",
               "-map", "[v]", "-c:v", "libx264", "-preset", "veryfast", "-crf", "20", str(picture)])
    # One line per frame gives the exact length; the sound is cut or filled to it.
    frames = target.with_suffix(".frames")
    media.run(["-i", str(picture), "-c", "copy", "-f", "framecrc", str(frames)])
    length = sum(1 for line in frames.read_text().splitlines() if line and not line.startswith("#")) / media.FPS
    if not length:
        raise media.RenderError("The clip has no picture.")

    def mux(sound, stream):
        media.run(["-i", str(picture), *sound, "-map", "0:v", "-map", stream, "-af", f"{_SOUND},apad",
                   "-c:v", "copy", "-c:a", "aac", "-b:a", "160k", "-t", f"{length:.3f}", str(target)])

    try:
        mux(["-protocol_whitelist", "file,pipe", *_input(source)[2:]], "1:a:0")
    except media.RenderError:  # a clip without sound gets silence
        mux(["-f", "lavfi", "-i", "anullsrc=r=48000:cl=stereo"], "1:a")
    return length


def join(videos, target, metadata):
    """The clips and the episode, one after the other."""
    inputs, graph, pads = [], [], ""
    for number, video in enumerate(videos):
        inputs += ["-protocol_whitelist", "file,pipe", "-i", str(video)]
        graph.append(f"[{number}:v]setsar=1,fps={media.FPS}[v{number}];[{number}:a]{_SOUND}[a{number}]")
        pads += f"[v{number}][a{number}]"
    graph.append(f"{pads}concat=n={len(videos)}:v=1:a=1[v][a]")
    media.run([*inputs[2:], "-filter_complex", ";".join(graph), "-map", "[v]", "-map", "[a]", "-map_metadata", "-1",
               "-c:v", "libx264", "-preset", "veryfast", "-tune", "stillimage", "-crf", "23",
               "-c:a", "aac", "-ar", "48000", "-b:a", "128k", "-movflags", "+faststart+use_metadata_tags",
               *media.metadata_arguments(metadata), str(target)])
