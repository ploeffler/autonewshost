#!/usr/bin/env bash
# Sagt, ob die Vollprobe laufen muss: gibt "true" oder "false" aus, den Grund auf stderr.
#
# Vollprobe heißt WP-Testsuite, docker/dev und der Portainer-Stack in .github/workflows/ci.yml.
# Sie läuft auf Anruf (workflow_dispatch) und immer dann, wenn die Version des Plugins eine reine
# Nummer ist und der Tag v<Version> noch fehlt: das ist der Versions-PR, dessen Merge die
# Veröffentlichung ist (docs/release.md). Alles andere prüft nur Lint, Unit-Tests, React-Hooks
# und das Render-Skriptpaket.
#
# Umgebung wie in der CI: GITHUB_EVENT_NAME, GITHUB_REPOSITORY, GH_TOKEN.
# Ohne GitHub prüfen: ANH_TAG_VORHANDEN=ja|nein setzt die Tag-Prüfung außer Kraft.
set -uo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
plugin="$root/plugin/autonewshost/autonewshost.php"
version=$(sed -nE 's/^ \* Version:[[:space:]]+([^[:space:]]+).*/\1/p' "$plugin")

# Entscheidung nach stdout, Begründung nach stderr, damit die CI nur den Wert einsammelt.
say() {
	echo "$2" >&2
	echo "$1"
}

# 0: Tag ist da, 1: Tag fehlt, 2: nicht feststellbar.
tag_da() {
	local tag=$1 out
	if [ -n "${ANH_TAG_VORHANDEN:-}" ]; then
		[ "$ANH_TAG_VORHANDEN" = ja ] && return 0
		return 1
	fi
	if ! command -v gh >/dev/null 2>&1 || [ -z "${GITHUB_REPOSITORY:-}" ]; then
		return 2
	fi
	if out=$(gh api "repos/$GITHUB_REPOSITORY/git/ref/tags/$tag" --jq .ref 2>&1); then
		return 0
	fi
	case "$out" in
		*"Not Found"* | *404*) return 1 ;;
		*) return 2 ;;
	esac
}

if [ -z "$version" ]; then
	say true "Version nicht gefunden in $plugin – Vollprobe läuft."
	exit 0
fi

if [ "${GITHUB_EVENT_NAME:-}" = workflow_dispatch ]; then
	say true "workflow_dispatch – Vollprobe läuft."
	exit 0
fi

if ! [[ "$version" =~ ^[0-9]+\.[0-9]+(\.[0-9]+)?$ ]]; then
	say false "Version $version ist keine reine Nummer – keine Vollprobe."
	exit 0
fi

tag="v$version"
tag_da "$tag"
case $? in
	0) say false "Tag $tag ist vorhanden – keine Vollprobe." ;;
	1) say true "Tag $tag fehlt – Versions-PR, Vollprobe läuft." ;;
	*) say true "Tag $tag nicht prüfbar – Vollprobe läuft vorsichtshalber." ;;
esac
