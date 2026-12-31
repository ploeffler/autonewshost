import copy
import json
from pathlib import Path

import pytest

from anh_render import RenderError, brief, cli, disclosure, job

EXAMPLE = Path(__file__).resolve().parents[1] / "examples/brief.de.json"


@pytest.fixture
def short():
    return json.loads(EXAMPLE.read_text(encoding="utf-8"))


def test_example_builds_a_job_the_worker_reads(short):
    built = brief.build(short)
    label = disclosure.label("de", False)
    assert built["disclosure"] == label
    assert built["language"] == "de"
    assert built["title"] == "Nachrichten am Abend"
    assert built["station"] == {"name": "Autonewshost Beispielsender"}
    # Intro, one story and outro.
    assert [block["type"] for block in built["segments"]] == ["intro", "story", "outro"]
    assert built["segments"][0]["text"].startswith("Guten Abend.")
    assert label["spoken"] in built["segments"][0]["text"]
    assert label["spoken"] in built["segments"][-1]["text"]
    assert built["segments"][1]["event_id"] == 1
    assert built["segments"][1]["headline"].startswith("Beispielstadt")
    assert built["sources"] == [
        {
            "event_id": 1,
            "publisher": "Beispielblatt",
            "title": "Beispielstadt eröffnet neue Fußgängerbrücke über den Fluss",
            "url": "https://example.org/a",
        }
    ]
    assert built["presenter"] == {"figure": "alex"}


def test_auto_approved_is_never_guessed(short):
    for wrong in (None, 1, "true", "false"):
        changed = copy.deepcopy(short)
        changed["auto_approved"] = wrong
        with pytest.raises(RenderError):
            brief.build(changed)
    without = copy.deepcopy(short)
    without.pop("auto_approved")
    with pytest.raises(RenderError):
        brief.build(without)


def test_the_disclosure_follows_auto_approved(short):
    short["auto_approved"] = True
    built = brief.build(short)
    assert built["disclosure"]["overlay"] == "KI-erzeugt: automatisch erstellt und freigegeben"
    assert built["disclosure"]["metadata"]["anh_auto_approved"] == "true"
    assert "Automatisch erstellt und freigegeben" in built["segments"][0]["text"]


def test_english_uses_english_words(short):
    short.update(language="en", auto_approved=True)
    built = brief.build(short)
    assert built["disclosure"]["overlay"].startswith("AI-generated")
    assert built["segments"][0]["text"].startswith("Good evening.")
    assert built["segments"][-1]["text"].endswith("Goodbye.")


def test_a_source_is_not_needed(short):
    short["stories"] = [{"text": "Die Brücke ist offen."}]
    built = brief.build(short)
    assert built["sources"] == []
    assert "headline" not in built["segments"][1]


@pytest.mark.parametrize("change", [
    lambda d: d.pop("stories"),
    lambda d: d.update(stories=[]),
    lambda d: d.update(stories=[{"text": ""}]),
    lambda d: d.update(stories=[{"text": "Die Brücke ist offen.", "quelle": "Beispielblatt"}]),
    lambda d: d.update(stories=[{"text": "Die Brücke ist offen.", "url": "javascript:alert(1)"}]),
    lambda d: d.update(stories=[{"text": "Die Brücke ist offen."}] * (brief.MAX_STORIES + 1)),
    lambda d: d.pop("title"),
    lambda d: d.update(title="x" * 201),
    lambda d: d.update(language="deutsch!"),
    lambda d: d.update(language="ja"),  # no voice and no disclosure for it
    lambda d: d.update(presenter="gabi"),
    lambda d: d.update(presenter={"figur": "alex"}),
    lambda d: d.update(presenter={}),
    lambda d: d.update(format="gif"),
    lambda d: d.update(orientation="side"),
    lambda d: d.update(quelle="Beispielblatt"),
    lambda d: d.update(disclosure=disclosure.label("de", True)),
])
def test_bad_briefs_are_refused(short, change):
    change(short)
    with pytest.raises(RenderError):
        brief.build(short)


def test_an_altered_disclosure_cannot_come_in(short):
    short["disclosure"] = {**disclosure.label("de", False), "overlay": ""}
    with pytest.raises(RenderError):
        brief.build(short)


def test_cli_writes_a_job_the_worker_loads(tmp_path):
    target = tmp_path / "job.json"
    assert cli.main(["brief", str(EXAMPLE), "--out", str(target)]) == 0
    built = job.load(target)
    assert built.title == "Nachrichten am Abend"
    assert built.disclosure["spoken"] in built.segments[0].text


def test_cli_prints_the_job_when_no_file_is_given(capsys):
    assert cli.main(["brief", str(EXAMPLE)]) == 0
    printed = json.loads(capsys.readouterr().out)
    assert printed == brief.build(json.loads(EXAMPLE.read_text(encoding="utf-8")))


def test_cli_errors_are_one_line(tmp_path, capsys):
    broken = tmp_path / "brief.json"
    broken.write_text("{", encoding="utf-8")
    assert cli.main(["brief", str(broken)]) == 1
    assert capsys.readouterr().err == "anh-render: The short form file is not valid JSON.\n"

    missing = tmp_path / "nothing.json"
    assert cli.main(["brief", str(missing), "--out", str(tmp_path / "job.json")]) == 1
    assert capsys.readouterr().err == "anh-render: The short form file is missing or too large.\n"
