"""Piper speech output. Models must be present; nothing is downloaded here."""

import os
import wave
from pathlib import Path

from anh_render import RenderError

SENTENCE_SILENCE = 0.35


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


class Piper:
    """Writes one WAV per text, with a fixed pause after every sentence."""

    def __init__(self, voice, speaker=None, length_scale=1.0, directory=None):
        model = model_path(voice, directory)
        try:
            from piper_tts import PiperVoice, SynthesisConfig
        except ImportError as error:
            raise RenderError("piper-tts is not installed (run install.py).") from error
        self._voice = PiperVoice.load(model)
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
