"""Sections of a long episode (#557): cutting, rendering one section and joining them."""

import argparse
import json
import subprocess
import zipfile
from dataclasses import replace
from pathlib import Path

import pytest
from conftest import fake_speech, needs_ffmpeg

from anh_render import RenderError, cli, job, sections


def duration(path):
    out = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "default=nw=1:nk=1", str(path)],
                         check=True, capture_output=True, text=True).stdout.strip()
    return float(out)


def test_a_section_holds_its_blocks_and_the_studio_stays_at_the_edges(tmp_path, data):
    episode = job.parse(data, tmp_path)
    episode = replace(episode, intro=tmp_path / "intro.mp4", outro=tmp_path / "outro.mp4", jingle=tmp_path / "jingle.wav")

    first = sections.part(episode, 1, 2, 0, 0)
    last = sections.part(episode, 2, 2, 1, 2)

    assert [segment.type for segment in first.segments] == ["intro"]
    assert [segment.type for segment in last.segments] == ["story", "outro"]
    assert first.intro and first.jingle and not first.outro
    assert last.outro and not last.intro and not last.jingle
    assert len(episode.segments) == 3


def test_a_section_beyond_the_job_is_refused(tmp_path, data):
    episode = job.parse(data, tmp_path)
    with pytest.raises(RenderError):
        sections.part(episode, 3, 2, 0, 1)
    with pytest.raises(RenderError):
        sections.part(episode, 1, 2, 1, 3)
    with pytest.raises(RenderError):
        sections.part(episode, 0, 2, 0, 1)


def test_an_episode_with_its_own_videos_is_not_cut(tmp_path, data):
    episode = job.parse(data, tmp_path)
    with pytest.raises(RenderError):
        sections.part(replace(episode, videos=(object(),)), 1, 2, 0, 0)


@needs_ffmpeg
def test_a_section_writes_what_joining_needs(tmp_path, data):
    episode = job.parse(data, tmp_path)
    out = tmp_path / "section"
    result = sections.render(episode, out, 1, 2, 0, 0, synthesize=fake_speech)
    assert result["duration"] > 0
    part = json.loads((out / sections.PART_FILE).read_text())
    assert (part["part"], part["of"], part["first"], part["last"], part["blocks"]) == (1, 2, 0, 0, 1)
    assert json.loads((out / sections.CUES_FILE).read_text())["cues"]

    zip_path = tmp_path / "part-1.zip"
    sections.bundle(out, result, zip_path)
    with zipfile.ZipFile(zip_path) as archive:
        names = set(archive.namelist())
    assert {"result.json", "media.mp4", "subtitles.srt", "subtitles.vtt", sections.CUES_FILE, sections.PART_FILE} <= names


@needs_ffmpeg
def test_two_sections_become_one_episode(tmp_path, data):
    episode = job.parse(data, tmp_path)
    zips, durations = [], []
    for number, (first, last) in enumerate(((0, 0), (1, 2)), 1):
        out = tmp_path / f"section-{number}"
        result = sections.render(episode, out, number, 2, first, last, synthesize=fake_speech)
        sections.bundle(out, result, tmp_path / f"part-{number}.zip")
        zips.append(tmp_path / f"part-{number}.zip")
        durations.append(result["duration"])

    out = tmp_path / "episode"
    joined = sections.join(episode, zips, out)

    assert joined["sections"] == 2
    assert abs(joined["duration"] - sum(durations)) < 0.3
    assert abs(duration(out / "media.mp4") - joined["duration"]) < 0.2
    assert len(joined["segments"]) == len(episode.segments)
    assert joined["segments"][-1]["end"] > joined["segments"][0]["end"]
    assert joined["disclosure"] == data["disclosure"]
    assert joined["metadata"]["anh_ai_generated"] == "true"
    assert joined["spoken"] == "\n\n".join(segment.text for segment in episode.segments)
    assert {entry["name"] for entry in joined["files"]} == {"media.mp4", "subtitles.srt", "subtitles.vtt"}

    cues = [line for line in (out / "subtitles.srt").read_text().splitlines() if "-->" in line]
    # The cues of the second section lie after those of the first one.
    assert cues and cues[-1] != cues[0]
    assert (out / "subtitles.vtt").read_text().startswith("WEBVTT")
    assert json.loads((out / "result.json").read_text())["sections"] == 2


@needs_ffmpeg
def test_joining_refuses_an_incomplete_or_foreign_set(tmp_path, data):
    episode = job.parse(data, tmp_path)
    made = []
    for number, (first, last) in enumerate(((0, 0), (1, 2)), 1):
        out = tmp_path / f"section-{number}"
        result = sections.render(episode, out, number, 2, first, last, synthesize=fake_speech)
        sections.bundle(out, result, tmp_path / f"part-{number}.zip")
        made.append(tmp_path / f"part-{number}.zip")

    with pytest.raises(RenderError):
        sections.join(episode, made[:1], tmp_path / "only-one")

    foreign = tmp_path / "part-3.zip"
    with zipfile.ZipFile(foreign, "w") as archive:
        for name in ("result.json", "part.json", "media.mp4"):
            with zipfile.ZipFile(made[0]) as source:
                archive.writestr(name, source.read(name))
        archive.writestr("../outside.txt", "x")
    with pytest.raises(RenderError):
        sections.join(episode, [made[0], foreign], tmp_path / "foreign")

    gap = tmp_path / "part-2-gap.zip"
    with zipfile.ZipFile(gap, "w") as archive:
        with zipfile.ZipFile(made[1]) as source:
            for name in source.namelist():
                if name != sections.PART_FILE:
                    archive.writestr(name, source.read(name))
        info = {"part": 2, "of": 2, "first": 2, "last": 2, "blocks": 1, "duration": 1.0}
        archive.writestr(sections.PART_FILE, json.dumps(info))
    with pytest.raises(RenderError):
        sections.join(episode, [made[0], gap], tmp_path / "gap")


def test_the_command_line_reads_a_section(tmp_path, data):
    assert cli._section("1/2") == (1, 2)
    with pytest.raises(argparse.ArgumentTypeError):
        cli._section("1")

    job_path = tmp_path / "job.json"
    job_path.write_text(json.dumps(data), encoding="utf-8")
    # A section without its blocks is refused before anything is rendered.
    assert 1 == cli.main([str(job_path), "--out", str(tmp_path / "cli"), "--part", "1/2"])
