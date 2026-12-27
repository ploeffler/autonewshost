from conftest import fake_speech

from anh_render import subtitles


def test_abbreviations_and_ordinals_stay_together():
    assert subtitles.split_sentences("Am 3. November kam z. B. Post. Dann nichts.") == [
        "Am 3. November kam z. B. Post.", "Dann nichts."]


def test_cues_follow_the_pauses(tmp_path):
    wav = tmp_path / "a.wav"
    fake_speech("Ein erster Satz. Und noch ein zweiter, etwas längerer Satz.", wav)
    cues = subtitles.aligned_cues("Ein erster Satz. Und noch ein zweiter, etwas längerer Satz.", wav, offset=10)
    assert [c[2].replace("\n", " ") for c in cues] == ["Ein erster Satz.", "Und noch ein zweiter, etwas längerer Satz."]
    assert cues[0][0] >= 10000 and cues[0][1] <= cues[1][0]


def test_vtt_escapes_markup():
    assert "&lt;b&gt; &amp;" in subtitles.to_vtt([(0, 1000, "<b> &")])
