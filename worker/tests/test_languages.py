import re
from pathlib import Path

import pytest

from anh_render import RenderError, disclosure, job

ROOT = Path(__file__).resolve().parents[2]


def _as(data, language, voice=""):
    label = disclosure.label(disclosure.language_of(language), False)
    data.update(language=language, disclosure=label, presenter={"voice": voice})
    data["segments"] = [{"type": "intro", "text": label["spoken"]}]
    return data


@pytest.mark.parametrize("language, voice, expected", [
    ("fr", "", "fr_FR-siwis-medium"),
    ("fr", "de_DE-thorsten-medium", "fr_FR-siwis-medium"),
    ("fr", "fr_FR-tom-medium", "fr_FR-tom-medium"),
    ("cs", "cs_CZ-jirka-medium", "cs_CZ-jirka-medium"),
])
def test_voice_follows_the_language(data, tmp_path, language, voice, expected):
    parsed = job.parse(_as(data, language, voice), tmp_path)
    assert (parsed.language, parsed.voice, parsed.disclosure["language"]) == (language, expected, "en")


def test_language_without_voice_is_refused_by_name(data, tmp_path):
    with pytest.raises(RenderError, match="no voice for the language cs"):
        job.parse(_as(data, "cs"), tmp_path)


def test_voices_are_the_same_as_in_the_plugin_and_in_install_sh():
    source = (ROOT / "plugin/autonewshost/src/I18n/Voices.php").read_text(encoding="utf-8")
    assert dict(re.findall(r"'([a-z]{2})' => '([^']+)'", source)) == {**job.VOICES, **job.EXTRA_VOICES}
    install = (ROOT / "worker/install.sh").read_text(encoding="utf-8")
    for voice in [*job.VOICES.values(), *job.EXTRA_VOICES.values()]:
        assert re.search(rf"fetch \S+ {voice}\.onnx [0-9a-f]{{64}}\n", install), voice
        assert re.search(rf"fetch \S+ {voice}\.onnx\.json [0-9a-f]{{64}}\n", install), voice
