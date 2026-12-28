import re
import subprocess
import sys
import zipfile
from pathlib import Path

import build

from anh_render import cli, doctor, speech

ROOT = Path(__file__).resolve().parents[1]
SOURCES = sorted((ROOT / "anh_render").glob("*.py"))


def test_doctor_reports_missing_tools(monkeypatch, tmp_path, capsys):
    monkeypatch.setattr(doctor.shutil, "which", lambda name: None)
    assert cli.main(["doctor", "--voices", str(tmp_path)]) == 1
    out = capsys.readouterr().out
    assert "MISSING ffmpeg" in out
    assert "MISSING voice de_DE-thorsten-medium" in out


def test_job_errors_are_one_line(tmp_path, capsys):
    (tmp_path / "job.json").write_text("{", encoding="utf-8")
    assert cli.main([str(tmp_path / "job.json"), "--out", str(tmp_path / "out")]) == 1
    assert capsys.readouterr().err == "anh-render: The job file is not valid JSON.\n"


def test_no_network_and_no_keys_in_the_package():
    for path in SOURCES:
        source = path.read_text(encoding="utf-8")
        assert not re.search(r"^\s*(import|from) (socket|urllib|http|requests|ftplib|smtplib)\b", source, re.M), path.name
        assert not re.search(r"(api[_-]?key|secret|password|token)", source, re.I), path.name


def test_archive_is_reproducible_and_runs(tmp_path):
    first = build.build(tmp_path / "a").read_bytes()
    second = build.build(tmp_path / "b")
    assert second.read_bytes() == first
    assert "anh_render/cli.py" in zipfile.ZipFile(second).namelist()
    version = subprocess.run([sys.executable, str(second), "x", "--out", "y", "--version"], capture_output=True, text=True)
    assert version.stdout.strip() == "0.1.0"
    assert (tmp_path / "b/install.sh").is_file() and (tmp_path / "b/anh-render.sh").is_file()


def test_voices_follow_anh_home(monkeypatch, tmp_path):
    monkeypatch.delenv("ANH_VOICES_DIR", raising=False)
    monkeypatch.setenv("ANH_HOME", str(tmp_path))
    assert speech.voices_dir() == tmp_path / "voices"
    monkeypatch.setenv("ANH_VOICES_DIR", str(tmp_path / "other"))
    assert speech.voices_dir() == tmp_path / "other"
