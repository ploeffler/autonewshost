#!/usr/bin/env bash
# Runs anh-render with the Python environment install.sh created.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
home=${ANH_HOME:-$HOME/.local/share/anh-render}
python=$home/venv/bin/python
[ -x "$python" ] || python=python3
if [ -f "$here/anh-render.pyz" ]; then
	exec "$python" "$here/anh-render.pyz" "$@"
fi
PYTHONPATH="$here" exec "$python" -m anh_render "$@"
