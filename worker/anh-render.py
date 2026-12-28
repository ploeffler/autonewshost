#!/usr/bin/env python3
"""Runs anh-render with the Python environment install.py created."""

import os
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent


def command():
    """The interpreter, its arguments and the environment to replace this process with."""
    home = Path(os.environ.get("ANH_HOME") or Path.home() / ".local/share/anh-render")
    python = str(home / "venv/bin/python")
    if not os.access(python, os.X_OK):
        python = sys.executable
    env = dict(os.environ)
    archive = HERE / "anh-render.pyz"
    if archive.is_file():
        return python, [python, str(archive)], env
    env["PYTHONPATH"] = str(HERE)
    return python, [python, "-m", "anh_render"], env


if __name__ == "__main__":
    python, arguments, env = command()
    os.execve(python, arguments + sys.argv[1:], env)
