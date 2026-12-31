"""Several presenters in one episode: voices, pictures and names."""

import json
import math
import sys
import types
import wave
from array import array

import pytest
from conftest import fake_speech, needs_ffmpeg
from PIL import Image, ImageChops

from anh_render import RenderError, cards, doctor, job, pipeline, speech, subtitles

NAMES = ("Alex Beispiel", "Kim Muster", "Toni <b>", "Mika Test")
VOICES = ("de_DE-thorsten-medium", "de_DE-mls-medium#148", "de_DE-mls-medium#106", "de_DE-kerstin-medium")


def several(data, count):
    """The example with ``count`` presenters who take turns."""
    figures = ("alex", "kim", "alex", "kim")
    people = [{"name": NAMES[n], "voice": VOICES[n], "figure": figures[n]} for n in range(count)]
    data["presenter"], data["co_presenters"] = people[0], people[1:]
    story = data["segments"][1]
    data["segments"][1:2] = [{**story, "presenter": n} for n in range(1, count)]
    return data


def tone(path, seconds=0.5, level=9000, rate=22050):
    samples = array("h", (int(level * math.sin(2 * math.pi * 220 * i / rate)) for i in range(int(seconds * rate))))
    with wave.open(str(path), "wb") as target:
        target.setnchannels(1)
        target.setsampwidth(2)
        target.setframerate(rate)
        target.writeframes(samples.tobytes())
    return path


@pytest.fixture
def piper(monkeypatch, tmp_path):
    """A stand-in for piper-tts; ``loaded`` lists the models, ``spoken`` who said what."""
    seen = types.SimpleNamespace(loaded=[], spoken=[], dir=tmp_path / "voices")

    class PiperVoice:
        @classmethod
        def load(cls, model):
            seen.loaded.append(model.stem)
            voice = cls()
            voice.model = model.stem
            return voice

        def phonemize(self, text):
            return [list(sentence) for sentence in subtitles.split_sentences(text)]

        def synthesize(self, text, syn_config):
            for phonemes in self.phonemize(text):
                seen.spoken.append((self.model, syn_config.speaker_id, "".join(phonemes)))
                yield types.SimpleNamespace(sample_channels=1, sample_width=2, sample_rate=22050,
                                            audio_int16_bytes=array("h", [4000, -4000] * 3000).tobytes())

    config = lambda speaker_id, length_scale: types.SimpleNamespace(speaker_id=speaker_id, length_scale=length_scale)  # noqa: E731
    monkeypatch.setitem(sys.modules, "piper_tts", types.SimpleNamespace(PiperVoice=PiperVoice, SynthesisConfig=config, __spec__=True))
    seen.dir.mkdir()
    for name, count in (("de_DE-thorsten-medium", 1), ("de_DE-kerstin-medium", 1), ("de_DE-mls-medium", 236)):
        (seen.dir / f"{name}.onnx").touch()
        (seen.dir / f"{name}.onnx.json").write_text(json.dumps({"num_speakers": count}))
    return seen


def test_voice_with_speaker_number(data, tmp_path):
    parsed = job.parse(several(data, 4), tmp_path)
    assert [(v.model, v.speaker) for v in parsed.voices] == [
        ("de_DE-thorsten-medium", None), ("de_DE-mls-medium", 148), ("de_DE-mls-medium", 106), ("de_DE-kerstin-medium", None)]
    assert parsed.voices[1].id == "de_DE-mls-medium#148"


@pytest.mark.parametrize("voice", ["de_DE-mls-medium#", "de_DE-mls-medium#x", "de_DE-mls-medium#1;id", "de_DE-mls-medium#-1"])
def test_bad_speaker_numbers_are_refused(data, tmp_path, voice):
    several(data, 2)["co_presenters"][0]["voice"] = voice
    with pytest.raises(RenderError, match="co_presenter.voice"):
        job.parse(data, tmp_path)


def test_number_goes_with_a_voice_of_another_language(data, tmp_path):
    data["presenter"]["voice"] = "en_US-any-medium#12"
    assert job.parse(data, tmp_path).voices == (job.Voice("de_DE-thorsten-medium"),)


def test_unknown_speaker_is_named(piper):
    with pytest.raises(RenderError, match="de_DE-mls-medium has no speaker 236"):
        speech.engines([job.Voice("de_DE-thorsten-medium"), job.Voice("de_DE-mls-medium", 236)], piper.dir)
    assert not piper.loaded
    found = dict(doctor.checks(piper.dir, ["de_DE-mls-medium#235", "de_DE-mls-medium#236", "de_DE-kerstin-medium"]))
    assert [found["voice " + name] for name in ("de_DE-mls-medium#235", "de_DE-mls-medium#236", "de_DE-kerstin-medium")] == [True, False, True]


@needs_ffmpeg
def test_everybody_speaks_with_their_own_voice(data, tmp_path, piper):
    data["format"] = "audio"
    parsed = job.parse(several(data, 4), tmp_path)
    result = pipeline.render(parsed, tmp_path / "out", voices=piper.dir)
    assert piper.loaded == ["de_DE-thorsten-medium", "de_DE-mls-medium", "de_DE-kerstin-medium"]
    order = list(dict.fromkeys((model, speaker) for model, speaker, _ in piper.spoken))
    assert order == [(v.model, v.speaker) for v in parsed.voices]
    # The model with many speakers says a whole passage at once.
    assert sum(model == "de_DE-mls-medium" for model, _, _ in piper.spoken) == 2
    assert result["voices"] == list(VOICES)


def test_passages():
    assert speech.passages([["a"] * 5, [], ["b"] * 5], 4) == [["a"] * 5, ["b"] * 5]
    assert speech.passages([["a"] * 3, ["b"] * 3, ["c"]], 4) == [["a"] * 3 + [" "] + ["b"] * 3 + [" ", "c"]]
    assert speech.passages([["a"]]) == [["a"]]


@needs_ffmpeg
def test_voices_get_one_loudness_and_format(tmp_path):
    loud, low, other = tone(tmp_path / "a.wav", level=12000), tone(tmp_path / "b.wav", level=6000), tone(tmp_path / "c.wav", rate=16000)
    before = low.read_bytes()
    speech.match([[loud], [low], [other]])
    peaks = [max(subtitles.frame_levels(path)[0]) for path in (loud, low, other)]
    assert max(peaks) < min(peaks) * 1.05
    assert low.read_bytes() == before
    with wave.open(str(other)) as source:
        assert source.getframerate() == 22050


def test_one_voice_is_left_alone(tmp_path):
    path = tone(tmp_path / "a.wav")
    before = path.read_bytes()
    speech.match([[path]])
    assert path.read_bytes() == before


@pytest.mark.parametrize("size", cards.SIZES.values(), ids=list(cards.SIZES))
@pytest.mark.parametrize("count", [2, 3, 4])
def test_everybody_stands_in_the_picture(data, tmp_path, size, count):
    parsed = job.parse(several(data, count), tmp_path)
    slots = [(x, y, x + w, y + h) for x, y, w, h in cards._slots(parsed, size).values()]
    assert len(slots) == count
    for number, (left, top, right, bottom) in enumerate(slots):
        assert left >= 0 and right <= size[0] and top > size[1] * 0.5 and bottom <= size[1]
        assert all(right <= o[0] or o[2] <= left or bottom <= o[1] or o[3] <= top for o in slots[number + 1:])
    left, top, right, bottom = cards.badge_box(size, parsed.disclosure["overlay"])[0]
    badge = (left + 8, top, right - 8, bottom)  # without the round corners
    empty = cards.badge_layer(size, parsed.disclosure["overlay"])
    pictures = []
    for segment in parsed.segments[1:count]:
        picture = cards.card(parsed, segment, size)
        # The disclosure stays readable whoever speaks.
        shown = Image.new("RGB", size)
        shown.paste(empty, mask=empty.getchannel("A"))
        assert ImageChops.difference(picture.crop(badge), shown.crop(badge)).point(lambda v: 255 if v > 60 else 0).getbbox() is None
        pictures.append(picture)
    for a, b in zip(pictures, pictures[1:]):
        assert ImageChops.difference(a, b).getbbox()


def test_only_the_speaker_moves(data, tmp_path):
    parsed = job.parse(several(data, 2), tmp_path)
    size = cards.SIZES["landscape"]
    kim = next(s for s in parsed.segments if s.presenter == 1)
    behind = cards.backdrop(parsed, kim, size)
    left, right = (cards._slots(parsed, size)[n] for n in (0, 1))
    blank = Image.new("RGBA", size, parsed.background_color)
    assert ImageChops.difference(behind.convert("RGB"), blank.convert("RGB")).getbbox()[2] <= left[0] + left[2] <= right[0]


def test_one_presenter_has_no_name_tag(data, tmp_path):
    parsed = job.parse(data, tmp_path)
    data["presenter"].pop("name")
    size = cards.SIZES["landscape"]
    assert cards.card(parsed, parsed.segments[1], size).tobytes() == cards.card(job.parse(data, tmp_path), parsed.segments[1], size).tobytes()


@needs_ffmpeg
@pytest.mark.parametrize("orientation", ["landscape", "portrait"])
def test_video_with_four(data, tmp_path, orientation):
    data["orientation"] = orientation
    result = pipeline.render(job.parse(several(data, 4), tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert result["avatar"] == {"status": "animated"}
    vtt, srt = ((tmp_path / "out" / f"subtitles.{kind}").read_text() for kind in ("vtt", "srt"))
    assert "\nKim Muster (virtuell): In Beispielstadt" in vtt
    assert "\nToni &lt;b&gt; (virtuell): " in vtt
    assert vtt.count("(virtuell)") == 5  # Alex, three others, Alex again
    assert "\nKim Muster (virtuell): In Beispielstadt" in srt and srt.count("(virtuell)") == 5


@needs_ffmpeg
def test_names_are_not_repeated_while_one_goes_on(data, tmp_path):
    data["format"] = "audio"
    several(data, 2)["segments"].append({"type": "outro", "text": "Bis morgen."})
    pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert (tmp_path / "out/subtitles.srt").read_text().count("(virtuell)") == 3


@needs_ffmpeg
def test_one_presenter_is_not_named_in_the_subtitles(data, tmp_path):
    data["format"] = "audio"
    result = pipeline.render(job.parse(data, tmp_path), tmp_path / "out", synthesize=fake_speech)
    assert "Alex" not in (tmp_path / "out/subtitles.vtt").read_text() + (tmp_path / "out/subtitles.srt").read_text()
    assert "voices" not in result


def test_many_short_blocks(data, tmp_path):
    data["segments"] = [data["segments"][0]] + [{"type": "story", "text": "Ja."}] * (job.MAX_SEGMENTS - 1)
    assert len(job.parse(data, tmp_path).segments) == job.MAX_SEGMENTS
    data["segments"].append({"type": "story", "text": "Ja."})
    with pytest.raises(RenderError):
        job.parse(data, tmp_path)


@needs_ffmpeg
def test_finished_sound_is_used_instead_of_piper(data, tmp_path, piper):
    data["format"] = "audio"
    for number, segment in enumerate(data["segments"]):
        tone(tmp_path / f"speech-{number:03d}.wav", seconds=2, rate=24000)
        segment["audio"] = f"speech-{number:03d}.wav"
    parsed = job.parse(data, tmp_path)
    result = pipeline.render(parsed, tmp_path / "out", voices=tmp_path / "no-voices")
    assert not piper.loaded and not piper.spoken
    assert result["duration"] >= 2 * len(data["segments"])


@needs_ffmpeg
def test_piper_speaks_only_the_segments_without_sound(data, tmp_path, piper):
    data["format"] = "audio"
    tone(tmp_path / "speech-000.wav", rate=24000)
    data["segments"][0]["audio"] = "speech-000.wav"
    pipeline.render(job.parse(data, tmp_path), tmp_path / "out", voices=piper.dir)
    spoken = "".join(text for _, _, text in piper.spoken)
    assert data["segments"][0]["text"][:20] not in spoken
    assert data["segments"][1]["text"][:20] in spoken


@pytest.mark.parametrize("name", ["../speech.wav", "speech.mp3", "missing.wav"])
def test_bad_sound_is_refused(data, tmp_path, name):
    data["segments"][0]["audio"] = name
    with pytest.raises(RenderError, match="audio"):
        job.parse(data, tmp_path)
