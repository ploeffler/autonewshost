"""ffmpeg calls. Arguments are passed as a list, never through a shell."""

import subprocess
import wave

from anh_render import RenderError

FPS = 25
GAP_SECONDS = 0.4
TIMEOUT = 1800


def run(arguments):
    command = ["ffmpeg", "-y", "-nostdin", "-loglevel", "error", "-protocol_whitelist", "file,pipe", *arguments]
    try:
        subprocess.run(command, check=True, capture_output=True, timeout=TIMEOUT)
    except FileNotFoundError as error:
        raise RenderError("ffmpeg is not installed.") from error
    except subprocess.TimeoutExpired as error:
        raise RenderError("ffmpeg took too long.") from error
    except subprocess.CalledProcessError as error:
        detail = error.stderr.decode("utf-8", "replace").strip().splitlines()[-3:]
        raise RenderError("ffmpeg failed: " + " / ".join(detail)) from error


def join_audio(parts, target):
    """Concatenates segment WAVs and returns ``(start, spoken_end, end)`` seconds per part.

    Every part is padded to whole video frames, so picture, sound and subtitles
    cannot drift apart however many segments there are.
    """
    times, written, shape = [], 0, None
    with wave.open(str(target), "wb") as out:
        for part in parts:
            with wave.open(str(part), "rb") as source:
                found = (source.getnchannels(), source.getsampwidth(), source.getframerate())
                data = source.readframes(source.getnframes())
                samples = source.getnframes()
            if shape is None:
                shape = found
                out.setnchannels(found[0])
                out.setsampwidth(found[1])
                out.setframerate(found[2])
            elif found != shape:
                raise RenderError("The speech parts have different audio formats.")
            rate = shape[2]
            wanted = written + samples + round(GAP_SECONDS * rate)
            frames = -(-wanted * FPS // rate)
            end = round(frames * rate / FPS)
            out.writeframes(data + bytes((end - written - samples) * shape[0] * shape[1]))
            times.append((written / rate, (written + samples) / rate, end / rate))
            written = end
    return times


def metadata_arguments(values):
    return [part for key, value in values.items() for part in ("-metadata", f"{key}={value}")]


def video(pictures, durations, audio, target, metadata):
    """One picture per segment, held for its duration, with the joined audio."""
    listing = pictures[0].with_name("pictures.txt")
    lines = ["ffconcat version 1.0"]
    for picture, seconds in zip(pictures, durations):
        lines += [f"file '{picture.name}'", f"duration {seconds:.6f}"]
    lines.append(f"file '{pictures[-1].name}'")
    listing.write_text("\n".join(lines) + "\n", encoding="utf-8")
    run(["-f", "concat", "-safe", "1", "-i", str(listing), "-i", str(audio),
         "-vf", f"fps={FPS},format=yuv420p", "-map", "0:v", "-map", "1:a",
         "-c:v", "libx264", "-preset", "veryfast", "-tune", "stillimage", "-crf", "23",
         "-c:a", "aac", "-ar", "48000", "-b:a", "128k", "-t", f"{sum(durations):.6f}",
         "-movflags", "+faststart+use_metadata_tags", *metadata_arguments(metadata), str(target)])


def mp3(audio, target, metadata):
    run(["-i", str(audio), "-c:a", "libmp3lame", "-b:a", "128k", "-ar", "44100", *metadata_arguments(metadata), str(target)])
