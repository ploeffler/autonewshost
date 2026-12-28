import hashlib
import runpy
from pathlib import Path

import pytest

WORKER = Path(__file__).resolve().parents[1]


@pytest.fixture
def install():
    return runpy.run_path(str(WORKER / "install.py"))


def test_download_is_kept_only_with_the_pinned_checksum(install, tmp_path):
    source = tmp_path / "server"
    source.write_bytes(b"voice")
    target = tmp_path / "voice.onnx"
    with pytest.raises(SystemExit, match="Checksum mismatch: voice.onnx"):
        install["fetch"](source.as_uri(), target, "0" * 64)
    assert sorted(path.name for path in tmp_path.iterdir()) == ["server"]
    install["fetch"](source.as_uri(), target, hashlib.sha256(b"voice").hexdigest())
    assert target.read_bytes() == b"voice"
    source.unlink()  # A complete file is not fetched again.
    install["fetch"](source.as_uri(), target, hashlib.sha256(b"voice").hexdigest())


def test_unknown_language_stops_before_anything_is_installed(install):
    with pytest.raises(SystemExit, match="No voice for the language: cs"):
        install["main"](["cs"])


def test_runner_prefers_the_environment_and_the_archive(monkeypatch, tmp_path):
    runner = runpy.run_path(str(WORKER / "anh-render.py"))
    monkeypatch.setenv("ANH_HOME", str(tmp_path))
    python, arguments, env = runner["command"]()
    assert arguments[1:] == ["-m", "anh_render"] and env["PYTHONPATH"] == str(WORKER)
    venv = tmp_path / "venv/bin/python"
    venv.parent.mkdir(parents=True)
    venv.write_text("")
    venv.chmod(0o755)
    assert runner["command"]()[0] == str(venv)
