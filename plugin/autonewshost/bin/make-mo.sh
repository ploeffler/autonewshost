#!/usr/bin/env bash
# Baut jede languages/*.mo mit GNU msgfmt aus der gleichnamigen .po. Aufruf: composer i18n
# `wp i18n make-mo` schreibt nur einen Teil der Texte in die .mo (#552), deshalb msgfmt.
set -euo pipefail

cd "$(dirname "$0")/.."

if ! command -v msgfmt > /dev/null 2>&1; then
        echo "msgfmt fehlt; Paket gettext installieren." >&2
        exit 1
fi

for po in languages/*.po; do
        msgfmt -o "${po%.po}.mo" "$po"
done
