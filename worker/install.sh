#!/usr/bin/env bash
# Prepares a Linux environment (the OpenHands sandbox) for anh-render. This is
# the only step that needs the network; rendering works offline afterwards.
# Voices: see docs/lizenzen.md. Their checksums are pinned.
set -euo pipefail

home=${ANH_HOME:-$HOME/.local/share/anh-render}
base=https://huggingface.co/rhasspy/piper-voices/resolve/main

packages=()
command -v ffmpeg >/dev/null || packages+=(ffmpeg)
[ -f /usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf ] || [ -f /usr/share/fonts/dejavu/DejaVuSans-Bold.ttf ] \
	|| packages+=(fonts-dejavu-core)
python3 -c 'import ensurepip' >/dev/null 2>&1 || packages+=(python3-venv)
if [ "${#packages[@]}" -gt 0 ]; then
	sudo=""
	[ "$(id -u)" -eq 0 ] || sudo="sudo -n"
	$sudo apt-get update -qq
	$sudo env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq --no-install-recommends "${packages[@]}"
fi

[ -x "$home/venv/bin/python" ] || python3 -m venv "$home/venv"
"$home/venv/bin/python" -m pip install --quiet --disable-pip-version-check piper-tts==1.9.2 pillow==13.0.0

mkdir -p "$home/voices"
fetch() { # path on the server, file, SHA-256
	local target=$home/voices/$2
	echo "$3  $target" | sha256sum --check --status 2>/dev/null && return 0
	curl -fsSL --retry 3 -o "$target.part" "$base/$1/$2"
	echo "$3  $target.part" | sha256sum --check --status || { echo "Checksum mismatch: $2" >&2; rm -f "$target.part"; exit 1; }
	mv "$target.part" "$target"
}
fetch de/de_DE/thorsten/medium de_DE-thorsten-medium.onnx fd270eb3d1ebf91d763f8a0f949b1b1bebdfefaea18c3aaf8577dd34536e064f
fetch de/de_DE/thorsten/medium de_DE-thorsten-medium.onnx.json e5bb7410dcbbcc0be6f4544f6bc66612b315ab5cb3099ec44bb46d860bc7cca9
fetch en/en_US/joe/medium en_US-joe-medium.onnx abf4b998e34045cbd00eaf050de2de620f81ded6eb8b85a24b022a1c2b3f08d2
fetch en/en_US/joe/medium en_US-joe-medium.onnx.json 9b91a652090ffa8a49e36569afa9acc8ead2b3a22a950e8e6ca11914f3e85d56
