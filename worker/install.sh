#!/usr/bin/env bash
# Prepares a Linux environment (the OpenHands sandbox) for anh-render. This is
# the only step that needs the network; rendering works offline afterwards.
# German and English voices are always fetched; "install.sh fr es" adds others.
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

for language in "$@"; do
	case "$language" in
	es)
		fetch es/es_ES/davefx/medium es_ES-davefx-medium.onnx d2c9224e122321aac3c33343957fff4d0f465226cb74c66b0f520ca3f8c0dd07
		fetch es/es_ES/davefx/medium es_ES-davefx-medium.onnx.json 7d82d069eccca0f87963bd23c33166fe1ef6d24a6b231543931bfe692397f256
		;;
	fr)
		fetch fr/fr_FR/siwis/medium fr_FR-siwis-medium.onnx b1d946fd68d0347155fa59bce0a018924abbef3c1561181db45ca463d83963ef
		fetch fr/fr_FR/siwis/medium fr_FR-siwis-medium.onnx.json 3b3efdbcdcae930c40d8255527170ec5c87bf05e510b67f53d75fd028df40f43
		;;
	it)
		fetch it/it_IT/paola/medium it_IT-paola-medium.onnx f9b8658aa8c01f8280aa88488f6e7643a639b6225a81514c40440a01f6364a20
		fetch it/it_IT/paola/medium it_IT-paola-medium.onnx.json 10e46e8534dd2d4051f1534ba6542f189f854454acea44a6d45ff464a83260fa
		;;
	nl)
		fetch nl/nl_BE/rdh/medium nl_BE-rdh-medium.onnx 59fcf2d6037e1c12386e3d2cf6721c727f286cfeec9db5617407d3bfb4c32559
		fetch nl/nl_BE/rdh/medium nl_BE-rdh-medium.onnx.json 83a5719c3cf138cc5fd4a9ad7d6752982a7fb5ccf94b6b6d4a9637bcee1b5d46
		;;
	pl)
		fetch pl/pl_PL/darkman/medium pl_PL-darkman-medium.onnx cf757ee307e3a7c23d5d8f69934deab51683d01c1c6be376d3e13146020f1530
		fetch pl/pl_PL/darkman/medium pl_PL-darkman-medium.onnx.json 1208a7d257daba8d0a421e9f55ec8210db009d785cd4f7e0b0c9936b3168f1a0
		;;
	pt)
		fetch pt/pt_BR/faber/medium pt_BR-faber-medium.onnx 75e913eb463db0b6ac7ddf68d3e4c9ac19ace36dc3b710a81039b448352b8ffc
		fetch pt/pt_BR/faber/medium pt_BR-faber-medium.onnx.json 6b6801319e5a70aa4d75c63343515f55d1cd671ecd1ac511586bc16216812261
		;;
	sv)
		fetch sv/sv_SE/nst/medium sv_SE-nst-medium.onnx df011f56825a59dd1efc080c38a65a1ef70407e60f63050e9246f43a3d7e471e
		fetch sv/sv_SE/nst/medium sv_SE-nst-medium.onnx.json d45dd74cbb4eca58694bf04a97e243044092476f28a55ae26424f0653086980a
		;;
	*) echo "No voice for the language: $language" >&2; exit 1 ;;
	esac
done
