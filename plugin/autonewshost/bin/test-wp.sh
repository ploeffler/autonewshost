#!/usr/bin/env bash
# WP-Testsuite auf mehrere Prozesse verteilt (ParaTest). Aufruf: composer test:wp
# Jeder Prozess bekommt eine eigene Datenbank und eine eigene Kopie von WordPress (samt uploads),
# jeder Lauf eigene Namen: Ein hängengebliebener früherer Lauf blockiert den nächsten nicht.
# Voraussetzung wie bisher: bin/install-wp-tests.sh, WP_TESTS_DIR.
# ANH_TEST_PROCESSES: Zahl der Prozesse (Standard: Zahl der Kerne, höchstens 8).
set -euo pipefail

cd "$(dirname "$0")/.."

tests_dir=${WP_TESTS_DIR:-/tmp/wordpress-tests-lib}
config="$tests_dir/wp-tests-config.php"
[ -f "$config" ] || { echo "Keine WP-Testsuite in $tests_dir. Zuerst bin/install-wp-tests.sh ausführen." >&2; exit 1; }

processes=${ANH_TEST_PROCESSES:-$(nproc 2>/dev/null || echo 4)}
[ "$processes" -le 8 ] || [ -n "${ANH_TEST_PROCESSES:-}" ] || processes=8

run=$(mktemp -d "${TMPDIR:-/tmp}/anh-wp-test.XXXXXX")
export ANH_TEST_RUN=$run

cleanup() {
	php bin/test-wp-workers.php drop "$config" "$run" "$processes" || true
	rm -rf "$run"
}
trap cleanup EXIT

php bin/test-wp-workers.php create "$config" "$run" "$processes"

echo "== Integration ($processes Prozesse)"
status=0
vendor/bin/paratest -c phpunit.integration.xml.dist --runner=WrapperRunner --processes="$processes" "$@" || status=1

echo "== Integration mit Factchecker"
vendor/bin/phpunit -c phpunit.integration-factchecker.xml.dist || status=1

exit "$status"
