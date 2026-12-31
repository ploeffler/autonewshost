"""Piper speech output. Models must be present; nothing is downloaded here."""

import json
import os
import shutil
import wave
from array import array
from pathlib import Path

from anh_render import RenderError, media, subtitles

SENTENCE_SILENCE = 0.35
# Trained on long passages only: a short sentence on its own comes out garbled, so
# sentences are spoken together in passages of about this many phonemes.
PASSAGE_MODELS = ("de_DE-mls-medium",)
PASSAGE = 220


def voices_dir(explicit=None):
    if explicit or os.environ.get("ANH_VOICES_DIR"):
        return Path(explicit or os.environ["ANH_VOICES_DIR"])
    # The same folder install.py writes to.
    return Path(os.environ.get("ANH_HOME") or Path.home() / ".local/share/anh-render") / "voices"


def model_path(name, directory=None):
    model = voices_dir(directory) / (name + ".onnx")
    if not model.is_file() or not model.with_name(model.name + ".json").is_file():
        raise RenderError(f"Voice {name} is not installed (run install.py).")
    return model


def check(voice, directory=None):
    """Path of the model of a voice such as ``de_DE-mls-medium#17``, whose speaker has to exist."""
    name, _, speaker = voice.partition("#")
    model = model_path(name, directory)
    if speaker:
        try:
            count = int(json.loads(model.with_name(model.name + ".json").read_text(encoding="utf-8"))["num_speakers"])
            known = int(speaker) < count
        except (KeyError, TypeError, ValueError) as error:
            raise RenderError(f"The settings of voice {name} cannot be read.") from error
        if not known:
            raise RenderError(f"Voice {name} has no speaker {speaker}.")
    return model


def passages(sentences, size=PASSAGE):
    """Lists of phonemes joined to passages of at least ``size``; a short rest goes to the last one."""
    joined = []
    for sentence in sentences:
        if not sentence:
            continue
        if joined and len(joined[-1]) < size:
            joined[-1] = [*joined[-1], " ", *sentence]
        else:
            joined.append(list(sentence))
    if len(joined) > 1 and len(joined[-1]) < size // 2:
        rest = joined.pop()
        joined[-1] += [" ", *rest]
    return joined


def load(model):
    try:
        from piper_tts import PiperVoice
    except ImportError as error:
        raise RenderError("piper-tts is not installed (run install.py).") from error
    voice = PiperVoice.load(model)
    if model.stem in PASSAGE_MODELS:
        phonemize = voice.phonemize
        voice.phonemize = lambda text: passages(phonemize(text))
    return voice


class Piper:
    """Writes one WAV per text, with a fixed pause after every sentence (or passage)."""

    def __init__(self, voice, speaker, length_scale):
        from piper_tts import SynthesisConfig
        self._voice = voice
        self._config = SynthesisConfig(speaker_id=speaker, length_scale=length_scale)

    def __call__(self, text, path):
        chunks = list(self._voice.synthesize(text, syn_config=self._config))
        if not chunks:
            raise RenderError("Piper produced no audio.")
        with wave.open(str(path), "wb") as target:
            first = chunks[0]
            target.setnchannels(first.sample_channels)
            target.setsampwidth(first.sample_width)
            target.setframerate(first.sample_rate)
            pause = bytes(round(first.sample_rate * SENTENCE_SILENCE) * first.sample_width * first.sample_channels)
            for chunk in chunks:
                target.writeframes(chunk.audio_int16_bytes)
                target.writeframes(pause)


def engines(voices, directory=None):
    """One engine per presenter; a model that several of them use is loaded once."""
    loaded, found = {}, []
    # All are checked first: loading takes long.
    paths = [check(voice.id, directory) for voice in voices]
    for voice, path in zip(voices, paths):
        if path not in loaded:
            loaded[path] = load(path)
        found.append(Piper(loaded[path], voice.speaker, voice.length_scale))
    return found


def take(source, path):
    """Copies the finished sound of a segment, which has to be a 16 bit PCM WAV file."""
    try:
        with wave.open(str(source), "rb") as sound:
            usable = sound.getsampwidth() == 2 and sound.getnframes() > 0
    except (OSError, EOFError, wave.Error) as error:
        raise RenderError(f"{source.name} is not a WAV file.") from error
    if not usable:
        raise RenderError(f"{source.name} has no 16 bit sound.")
    shutil.copyfile(source, path)


def _loudness(paths):
    """RMS of the spoken frames of one voice."""
    levels = [level for path in paths for level in subtitles.frame_levels(path)[0]]
    limit = max(levels, default=0) * 0.1
    spoken = [level * level for level in levels if level > limit]
    return (sum(spoken) / len(spoken)) ** 0.5 if spoken else 0.0


def _shape(path):
    with wave.open(str(path), "rb") as source:
        return source.getnchannels(), source.getsampwidth(), source.getframerate()


def match(groups):
    """Makes several voices fit together: one audio format, and as loud as the quietest.

    ``groups`` holds the speech files of each voice. Turning down never distorts.
    """
    groups = [paths for paths in groups if paths]
    if not groups:
        return
    shape = _shape(groups[0][0])
    for path in (path for paths in groups for path in paths):
        if _shape(path) != shape:
            converted = path.with_name(path.stem + "-converted.wav")
            media.run(["-i", str(path), "-ac", str(shape[0]), "-ar", str(shape[2]), "-c:a", f"pcm_s{8 * shape[1]}le", str(converted)])
            converted.replace(path)
    if len(groups) < 2:
        return
    levels = [_loudness(paths) for paths in groups]
    if shape[1] != 2 or not all(levels):
        return
    for paths, level in zip(groups, levels):
        gain = min(levels) / level
        for path in paths if gain < 0.97 else ():
            with wave.open(str(path), "rb") as source:
                params, samples = source.getparams(), array("h", source.readframes(source.getnframes()))
            with wave.open(str(path), "wb") as target:
                target.setparams(params)
                target.writeframes(array("h", (round(sample * gain) for sample in samples)).tobytes())
