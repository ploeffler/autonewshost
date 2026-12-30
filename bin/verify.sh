#!/usr/bin/env bash
# Prüfbericht für Pull Requests: Lint, Unit-Tests und (falls eingerichtet) WP-Testsuite.
# Ausgabe vollständig in den PR unter „Belege“ übernehmen. Endet mit 1, wenn etwas fehlschlägt.
# WP-Testsuite einrichten: plugin/autonewshost/bin/install-wp-tests.sh, dann WP_TESTS_DIR setzen.
set -uo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
cd "$root/plugin/autonewshost" || exit 1

# Composer bricht Skripte sonst nach 300 Sekunden ab; die WP-Testsuite mit FFmpeg dauert länger.
export COMPOSER_PROCESS_TIMEOUT=0

failed=0
summary=()

run() {
	local name=$1
	shift
	echo "== $name: $*"
	if "$@"; then
		summary+=("ok              $name")
	else
		summary+=("FEHLGESCHLAGEN  $name")
		failed=1
	fi
	echo
}

if [ ! -x vendor/bin/phpunit ] || [ ! -x vendor/bin/phpcs ]; then
	composer install --no-interaction --prefer-dist || exit 1
fi

run "Lint (PHPCS)" composer lint
run "Unit-Tests" composer test
if [ -n "${WP_TESTS_DIR:-}" ]; then
	run "WP-Testsuite" composer test:wp
else
	summary+=("nicht gelaufen  WP-Testsuite (WP_TESTS_DIR nicht gesetzt)")
fi

dirty=""
[ -n "$(git -C "$root" status --porcelain 2>/dev/null)" ] && dirty=" (mit nicht committeten Änderungen)"
echo "== Prüfbericht"
echo "Commit: $(git -C "$root" rev-parse --short HEAD)$dirty"
echo "PHP:    $(php -r 'echo PHP_VERSION;')"
printf '%s\n' "${summary[@]}"
exit "$failed"
