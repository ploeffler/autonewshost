#!/usr/bin/env bash
# Installiert WordPress und die WP-Testsuite (tests/phpunit/includes, data) für die Integrationstests.
# Aufruf: bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version|latest] [skip-db-create]
# Ziele: WP_CORE_DIR (Standard /tmp/wordpress), WP_TESTS_DIR (Standard /tmp/wordpress-tests-lib).
set -euo pipefail

if [ $# -lt 3 ]; then
	echo "Aufruf: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version|latest] [skip-db-create]" >&2
	exit 1
fi

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=${4:-localhost}
WP_VERSION=${5:-latest}
SKIP_DB_CREATE=${6:-false}

WP_CORE_DIR=${WP_CORE_DIR:-/tmp/wordpress}
WP_TESTS_DIR=${WP_TESTS_DIR:-/tmp/wordpress-tests-lib}

if [ "$WP_VERSION" = "latest" ]; then
	WP_VERSION=$(curl -fsSL https://api.wordpress.org/core/version-check/1.7/ | php -r '$d = json_decode( stream_get_contents( STDIN ), true ); echo $d["offers"][0]["current"];')
fi
if [[ ! "$WP_VERSION" =~ ^[0-9]+\.[0-9]+(\.[0-9]+)?$ ]]; then
	echo "Ungültige WordPress-Version: $WP_VERSION" >&2
	exit 1
fi
echo "WordPress $WP_VERSION"

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

if [ ! -f "$WP_CORE_DIR/wp-settings.php" ]; then
	mkdir -p "$WP_CORE_DIR"
	curl -fsSL "https://wordpress.org/wordpress-$WP_VERSION.tar.gz" -o "$tmp/wp.tar.gz"
	tar --strip-components=1 -zxf "$tmp/wp.tar.gz" -C "$WP_CORE_DIR"
fi

if [ ! -d "$WP_TESTS_DIR/includes" ]; then
	mkdir -p "$WP_TESTS_DIR"
	# Erstes Release einer Reihe heißt im Repository „6.5.0“ oder „6.5“.
	dev_tag=$WP_VERSION
	if ! curl -fsSL "https://github.com/WordPress/wordpress-develop/archive/refs/tags/$dev_tag.tar.gz" -o "$tmp/dev.tar.gz"; then
		dev_tag="$WP_VERSION.0"
		curl -fsSL "https://github.com/WordPress/wordpress-develop/archive/refs/tags/$dev_tag.tar.gz" -o "$tmp/dev.tar.gz"
	fi
	tar -zxf "$tmp/dev.tar.gz" -C "$tmp"
	cp -r "$tmp/wordpress-develop-$dev_tag/tests/phpunit/includes" "$WP_TESTS_DIR/includes"
	cp -r "$tmp/wordpress-develop-$dev_tag/tests/phpunit/data" "$WP_TESTS_DIR/data"
fi

if [ ! -f "$WP_TESTS_DIR/wp-tests-config.php" ]; then
	cat > "$WP_TESTS_DIR/wp-tests-config.php" <<PHP
<?php
define( 'ABSPATH', '$WP_CORE_DIR/' );
define( 'WP_DEBUG', true );
define( 'DB_NAME', '$DB_NAME' );
define( 'DB_USER', '$DB_USER' );
define( 'DB_PASSWORD', '$DB_PASS' );
define( 'DB_HOST', '$DB_HOST' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
\$table_prefix = 'wptests_';
PHP
fi

if [ "$SKIP_DB_CREATE" != "true" ]; then
	host=${DB_HOST%%:*}
	port=""
	[[ "$DB_HOST" == *:* ]] && port="--port=${DB_HOST##*:} --protocol=tcp"
	# shellcheck disable=SC2086
	mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" --host="$host" $port 2>/dev/null || echo "Datenbank $DB_NAME existiert bereits oder konnte nicht angelegt werden."
fi
