#!/usr/bin/env bash
# Baut die beiden Release-ZIPs aus dem Arbeitsstand, ohne Netz und ohne etwas zu veröffentlichen:
#   autonewshost.zip        mit GitHub-Updater (Stack, Installation von Hand)
#   autonewshost-wporg.zip  ohne Updater (WordPress.org)
# Beide enthalten worker/ (ohne Tests und Beispiele). Aufruf: bin/build-release.sh [Zielordner]
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
out=$(mkdir -p "${1:-$root/out/release}" && cd "${1:-$root/out/release}" && pwd)
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
plugin="$stage/autonewshost"
mkdir -p "$plugin/worker/anh_render"

# Nur versionierte Dateien, damit nichts Lokales ins ZIP gerät.
git -C "$root" ls-files -z -- plugin/autonewshost | while IFS= read -r -d '' file; do
	rel=${file#plugin/autonewshost/}
	case "$rel" in
		assets/* | blocks/* | data/* | languages/* | src/* | autonewshost.php | readme.txt | uninstall.php | wpml-config.xml) ;;
		*) continue ;;
	esac
	mkdir -p "$plugin/$(dirname "$rel")"
	cp "$root/$file" "$plugin/$rel"
done
git -C "$root" ls-files -z -- worker/install.py worker/anh-render.py 'worker/anh_render/*.py' | while IFS= read -r -d '' file; do
	cp "$root/$file" "$plugin/$file"
done
cp "$root/LICENSE" "$plugin/LICENSE"

rm -f "$out/autonewshost.zip" "$out/autonewshost-wporg.zip"
(cd "$stage" && zip -qrX "$out/autonewshost.zip" autonewshost)
(cd "$stage" && zip -qrX "$out/autonewshost-wporg.zip" autonewshost -x 'autonewshost/src/Update/*')

# Prüfen, was die ZIPs enthalten müssen und nicht enthalten dürfen.
for zip in "$out/autonewshost.zip" "$out/autonewshost-wporg.zip"; do
	list=$(unzip -Z1 "$zip")
	for need in autonewshost.php readme.txt uninstall.php LICENSE languages/autonewshost.pot data/feeds/agencies.json \
		worker/install.py worker/anh-render.py worker/anh_render/__main__.py worker/anh_render/cli.py; do
		grep -qx "autonewshost/$need" <<<"$list" || { echo "$zip: $need fehlt" >&2; exit 1; }
	done
	if grep -E '/(tests|vendor|__pycache__)/|/(icon-[0-9x]+|banner-[0-9x]+|screenshot-[0-9]+)\.(png|jpg|svg)$' <<<"$list"; then
		echo "$zip: enthält Dateien, die nicht ins ZIP gehören" >&2
		exit 1
	fi
	# Plugin Check (WordPress.org) verbietet Shell-Skripte (application_detected).
	if grep -E '\.sh$' <<<"$list"; then
		echo "$zip: enthält Shell-Skripte" >&2
		exit 1
	fi
done
if unzip -Z1 "$out/autonewshost-wporg.zip" | grep -q '/src/Update/'; then
	echo "autonewshost-wporg.zip enthält den GitHub-Updater" >&2
	exit 1
fi
grep -q 'GitHubUpdater.php' <<<"$(unzip -Z1 "$out/autonewshost.zip")" || { echo "autonewshost.zip: Updater fehlt" >&2; exit 1; }
echo "Gebaut: $out/autonewshost.zip, $out/autonewshost-wporg.zip"
