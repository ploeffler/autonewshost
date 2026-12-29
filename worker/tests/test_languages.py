import re
import runpy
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
    ("de", "de_DE-kerstin-medium", "de_DE-kerstin-medium"),
    ("en", "de_DE-kerstin-medium", "en_US-joe-medium"),
    ("cs", "cs_CZ-jirka-medium", "cs_CZ-jirka-medium"),
])
def test_voice_follows_the_language(data, tmp_path, language, voice, expected):
    parsed = job.parse(_as(data, language, voice), tmp_path)
    assert (parsed.language, parsed.voices[0].model, parsed.disclosure["language"]) == (language, expected, disclosure.language_of(language))


def test_language_without_voice_is_refused_by_name(data, tmp_path):
    with pytest.raises(RenderError, match="no voice for the language cs"):
        job.parse(_as(data, "cs"), tmp_path)


def test_voices_are_the_same_as_in_the_plugin_and_in_install_py():
    source = (ROOT / "plugin/autonewshost/src/I18n/Voices.php").read_text(encoding="utf-8")
    assert dict(re.findall(r"'([a-z]{2})' => '([^']+)'", source)) == {**job.VOICES, **job.EXTRA_VOICES}
    more = {code: tuple(re.findall(r"'([^']+)'", names)) for code, names in re.findall(r"'([a-z]{2})' => array\((.+?)\)", source, re.S)}
    assert more == job.MORE_VOICES
    install = runpy.run_path(str(ROOT / "worker/install.py"))
    assert {entry[1] for entry in install["DEFAULT_VOICES"]} == set(job.VOICES.values())
    assert {code: entry[1] for code, entry in install["VOICES"].items()} == job.EXTRA_VOICES
    assert [entry[1] for entry in install["MORE_VOICES"]] == list(dict.fromkeys(voice.partition("#")[0] for voices in more.values() for voice in voices))
    for path, voice, model, config in [*install["DEFAULT_VOICES"], *install["VOICES"].values(), *install["MORE_VOICES"]]:
        locale, name, quality = voice.split("-")
        assert path == f"{locale[:2]}/{locale}/{name}/{quality}"
        assert re.fullmatch("[0-9a-f]{64}", model) and re.fullmatch("[0-9a-f]{64}", config), voice


def test_install_fetches_only_what_is_asked_for():
    install = runpy.run_path(str(ROOT / "worker/install.py"))

    def names(*asked):
        return [entry[1] for entry in install["wanted_voices"](asked)]

    default = list(job.VOICES.values())
    assert names() == names("de", "en", "de_DE-thorsten-medium") == default
    assert names("fr", "de_DE-kerstin-medium", "de_DE-kerstin-medium") == [*default, "fr_FR-siwis-medium", "de_DE-kerstin-medium"]
    # A model with several speakers comes once.
    assert names("de_DE-mls-medium#148", "de_DE-mls-medium#106") == [*default, "de_DE-mls-medium"]
    with pytest.raises(SystemExit, match="Unknown voice: de_DE-thorsten-high"):
        names("de_DE-thorsten-high")
