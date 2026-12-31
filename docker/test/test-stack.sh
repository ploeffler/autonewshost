#!/usr/bin/env bash
# Prüft den Portainer-Stack mit lokal gebauten Images (autonewshost:local, autonewshost-caddy:local).
#   docker/test/test-stack.sh fresh     frischer Start, Zugriff per Name und IP, Cronjob
#   docker/test/test-stack.sh upgrade   Umstieg vom Stack von 1.0.0 mit vorhandenen Daten
# Beide Läufe können gleichzeitig laufen. Am Ende werden Container und Volumes des Laufs gelöscht.
# ANH_100_ZIP: autonewshost.zip von 1.0.0, falls die Container kein Netz haben.
set -euo pipefail

mode=${1:?fresh oder upgrade}
cd "$(dirname "$0")/.."
tmp=$(mktemp -d)
export COMPOSE_PROJECT_NAME=anh-test-$mode
export DB_PASSWORD=test-db WP_ADMIN_PASSWORD='test "pass" $x'
new=(docker compose -f portainer/docker-compose.yml -f portainer/compose.build.yml)
old=(docker compose -f test/stack-1.0.0.yml)

finish() {
	local code=$?
	[ "$code" = 0 ] || "${new[@]}" logs --tail 60 || true
	"${new[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
	docker network rm "$COMPOSE_PROJECT_NAME-offline" >/dev/null 2>&1 || true
	rm -rf "$tmp"
	exit "$code"
}
trap finish EXIT

ok() { echo "ok  $*"; }
fail() { echo "FEHLER  $*" >&2; exit 1; }
same() { [ "$2" = "$3" ] || fail "$1: erwartet '$3', ist '$2'"; ok "$1"; }
until_ok() { # Beschreibung, Sekunden, Befehl
	local text=$1 end=$((SECONDS + $2))
	shift 2
	until "$@" >/dev/null 2>&1; do
		[ "$SECONDS" -lt "$end" ] || fail "$text (Zeit abgelaufen)"
		sleep 2
	done
	ok "$text"
}
wp() { "${new[@]}" exec -T wordpress wp "$@"; }
logged() { "${new[@]}" logs --no-log-prefix "$1" 2>/dev/null | grep -q -- "$2"; }
site() { # Name, Port, Pfad, weitere Optionen von curl: Antwort über HTTPS, Zertifikat gegen die CA von Caddy geprüft
	curl -fsS --noproxy "$1" --cacert "$tmp/ca.crt" --resolve "$1:$2:127.0.0.1" "${@:4}" "https://$1:$2$3"
}
page() { # Beschreibung, Name, Port, Pfad, Text: Seite antwortet, auch nach einer Umleitung, mit dem Text
	site "$2" "$3" "$4" -L >"$tmp/page" || fail "$1: keine Antwort"
	grep -qF -- "$5" "$tmp/page" || fail "$1: '$5' fehlt"
	ok "$1"
}
starts() { "${new[@]}" logs --no-log-prefix wordpress 2>/dev/null | grep -c '\[anh-stack\] Fertig:' || true; }
started_after() { [ "$(starts)" -gt "$1" ]; }
restart() { # Dienste neu starten und die Einrichtung abwarten
	local before
	before=$(starts)
	"${new[@]}" restart "$@" 2>/dev/null
	until_ok 'Neustart fertig' 120 started_after "$before"
}

# FFmpeg, Schrift, Piper und Stimmen im Image, und eigene Pfade aus wp-config.php gehen vor.
render() {
	local service
	for service in wordpress anh-cron; do
		"${new[@]}" exec -T "$service" sh -ec '
			ffmpeg -hide_banner -filters | grep -qw drawtext
			for codec in libx264 aac libmp3lame; do ffmpeg -hide_banner -encoders | grep -qw "$codec"; done
			test -f /usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf
			piper --help >/dev/null
			for voice in de_DE-thorsten-medium en_US-joe-medium; do test -f "/opt/anh-render/voices/$voice.onnx" -a -f "/opt/anh-render/voices/$voice.onnx.json"; done
		' >/dev/null || fail "Programme, Schrift und Stimmen in $service"
		ok "Programme, Schrift und Stimmen in $service"
		same "Weg local in $service" "$("${new[@]}" exec -T "$service" wp eval '$r = new Autonewshost\Render\Local\LocalRenderer(); $a = $r->available(); echo $a->reason, implode( ",", $a->formats );')" video,audio
	done

	# Ohne Netzzugriff: WordPress hängt für die Probe nur in einem Netz ohne Ausgang, neben der Datenbank.
	local web db net="$COMPOSE_PROJECT_NAME-offline" default="${COMPOSE_PROJECT_NAME}_default"
	web=$("${new[@]}" ps -q wordpress)
	db=$("${new[@]}" ps -q db)
	docker network create --internal "$net" >/dev/null
	docker network connect --alias db "$net" "$db"
	docker network connect "$net" "$web"
	docker network disconnect "$default" "$web"
	"${new[@]}" exec -T wordpress curl -sS -m 5 https://huggingface.co >/dev/null 2>&1 && fail 'Netz für die Probe getrennt'
	"${new[@]}" cp test/probe-local.php wordpress:/tmp/probe-local.php >/dev/null 2>&1
	wp eval-file /tmp/probe-local.php >"$tmp/probe" 2>&1 || { cat "$tmp/probe"; fail 'Probefolgen ohne Netz'; }
	ok 'Probefolgen Deutsch und Englisch ohne Netz, einmal ganz abgespielt'
	docker network connect --alias wordpress "$default" "$web"
	docker network disconnect "$net" "$web"
	docker network disconnect "$net" "$db"
	docker network rm "$net" >/dev/null

	wp config set ANH_PIPER_VOICES /tmp/eigene-stimmen >/dev/null
	same 'eigener Pfad in wp-config.php gilt' "$(wp eval 'echo ( new Autonewshost\Render\Local\Host() )->voices_dir();' 2>&1)" /tmp/eigene-stimmen
	wp config delete ANH_PIPER_VOICES >/dev/null
}

fresh() {
	export ANH_LOCAL_NAMES='news.test, 127.0.0.1' HTTP_PORT=8180 HTTPS_PORT=8543
	"${new[@]}" up -d --no-build
	until_ok 'Ersteinrichtung fertig' 180 logged wordpress '\[anh-stack\] Fertig: https://news.test:8543'
	"${new[@]}" cp caddy:/data/caddy/pki/authorities/local/root.crt "$tmp/ca.crt" 2>/dev/null

	same 'autonewshost aktiv, sonst kein Plugin' "$(wp plugin list --status=active --field=name)" autonewshost
	same 'Blocksy aktiv' "$(wp theme list --status=active --field=name)" blocksy
	same 'Auto-Update eingeschaltet' "$(wp plugin auto-updates status autonewshost --field=status)" enabled
	wp user check-password admin "$WP_ADMIN_PASSWORD" || fail 'Passwort des Administrators'
	ok 'Passwort des Administrators'
	"${new[@]}" logs 2>/dev/null | grep -qF "$WP_ADMIN_PASSWORD" && fail 'Passwort steht im Log'
	ok 'Passwort steht nicht im Log'
	same 'alles gehört www-data' "$("${new[@]}" exec -T wordpress find /var/www/html ! -user www-data)" ''

	same 'Permalinks der neuen Seite' "$(wp option get permalink_structure)" '/%postname%/'

	local name
	for name in news.test 127.0.0.1; do
		site "$name" 8543 / >"$tmp/page"
		grep -q "https://$name:8543/" "$tmp/page" || fail "Links der Seite unter $name"
		ok "HTTPS unter $name mit passenden Links"
		same "HTTP unter $name leitet um" "$(curl -sS --noproxy "$name" --resolve "$name:8180:127.0.0.1" -o /dev/null -w '%{http_code} %{redirect_url}' "http://$name:8180/x?y=1")" "308 https://$name:8543/x?y=1"
		page "/redaktion/ unter $name zeigt die Anmeldung der Redaktion" "$name" 8543 /redaktion/ '<body class="anh-r">'
	done
	"${new[@]}" exec -T wordpress curl -sS -H 'Host: fremd.example' -H 'X-Forwarded-Proto: https' 'http://localhost/?rest_route=/' >"$tmp/rest"
	same 'fremder Host wird nicht übernommen' "$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["home"])' "$tmp/rest")" https://news.test:8543
	same 'Seite erreicht sich selbst' "$(wp eval 'echo wp_remote_retrieve_response_code( wp_remote_get( rest_url(), array( "sslverify" => false ) ) );')" 200

	until_ok 'Nachrichtenlauf über den Dienst cron' 80 logged cron 'wp autonewshost newsdesk run'
	until_ok 'Nachrichtenlauf beendet' 60 logged cron '^Success:'

	# Ein fälliges Ereignis, das seine Aufrufe zählt, läuft genau einmal. WordPress hält alle
	# Ereignisse in einer Option: Schreibt gleichzeitig ein anderer Prozess, geht eines verloren.
	# Deshalb erst nach dem Nachrichtenlauf und mit Abstand zum Takt zur vollen Minute anlegen.
	while [[ $(date +%S) =~ ^(0|5) ]]; do sleep 1; done
	"${new[@]}" exec -T wordpress sh -c 'echo "<?php add_action( \"anh_test\", function () { file_put_contents( WP_CONTENT_DIR . \"/anh-test\", \"x\", FILE_APPEND ); sleep( 5 ); } );" > /var/www/html/wp-content/mu-plugins/anh-test.php'
	wp cron event schedule anh_test now >/dev/null
	same 'Testereignis angelegt' "$(wp cron event list --hook=anh_test --format=count)" 1
	until_ok 'anh-cron startet fällige Ereignisse' 80 "${new[@]}" exec -T wordpress test -s /var/www/html/wp-content/anh-test
	until_ok 'Takt läuft' 10 logged anh-cron 'Success: 0 due job'
	sleep 6
	same 'Ereignis lief genau einmal' "$("${new[@]}" exec -T wordpress cat /var/www/html/wp-content/anh-test)" x

	wp option update permalink_structure '' >/dev/null
	restart wordpress
	same 'bewusste Rückstellung auf „Einfach“ bleibt' "$(wp option get permalink_structure)" ''

	render
}

upgrade() {
	export FACTCHECKER_LOCAL_NAMES=127.0.0.1 HTTP_PORT=8280 HTTPS_PORT=8643 WP_URL=https://127.0.0.1:8643 FACTCHECKER_TAG=v2.2.0
	"${old[@]}" up -d
	owp() { "${old[@]}" exec -T wordpress wp --allow-root "$@"; }
	until_ok '1.0.0: Factchecker aktiv' 180 owp plugin is-active cross-source-fact-check
	if [ -n "${ANH_100_ZIP:-}" ]; then
		"${old[@]}" cp "$ANH_100_ZIP" wordpress:/tmp/anh.zip
		owp plugin install /tmp/anh.zip >/dev/null
		"${old[@]}" up -d autonewshost
	fi
	until_ok '1.0.0: autonewshost aktiv' 120 owp plugin is-active autonewshost
	local post
	post=$(owp post create --post_title='Beitrag vor dem Umstieg' --post_status=publish --porcelain)
	# Permalinks auf „Einfach“, dazu eine eigene Zeile neben dem leeren Abschnitt von WordPress.
	owp option update permalink_structure '' >/dev/null
	"${old[@]}" exec -T wordpress sh -c 'printf "# Eigene Zeile\n# BEGIN WordPress\n# END WordPress\n" > /var/www/html/.htaccess'
	owp option update factchecker_interval_minutes 7 >/dev/null
	local theme user ca
	theme=$(owp theme list --status=active --field=name)
	user=$(owp user get admin --field=user_pass)
	until_ok '1.0.0: HTTPS' 60 "${old[@]}" cp caddy:/data/caddy/pki/authorities/local/root.crt "$tmp/ca.crt"
	ca=$(sha256sum <"$tmp/ca.crt")

	"${new[@]}" up -d --no-build --remove-orphans
	until_ok 'Umstieg fertig' 180 logged wordpress '\[anh-stack\] Fertig: https://127.0.0.1:8643'
	"${new[@]}" cp caddy:/data/caddy/pki/authorities/local/root.crt "$tmp/ca.crt" 2>/dev/null
	same 'Zertifizierungsstelle unverändert' "$(sha256sum <"$tmp/ca.crt")" "$ca"
	same 'Beitrag noch da' "$(wp post list --post_type=post --field=post_title | grep -c 'Beitrag vor dem Umstieg')" 1
	same 'Konto unverändert' "$(wp user get admin --field=user_pass)" "$user"
	same 'Theme unverändert' "$(wp theme list --status=active --field=name)" "$theme"
	until_ok 'HTTPS über die IP' 30 site 127.0.0.1 8643 /
	same '„Einfach“ einmal umgestellt' "$(wp option get permalink_structure)" '/%postname%/'
	same 'eigene Zeile in .htaccess noch da' "$("${new[@]}" exec -T wordpress head -n 1 /var/www/html/.htaccess)" '# Eigene Zeile'
	page '/redaktion/ geht nach dem Umstieg' 127.0.0.1 8643 /redaktion/ '<body class="anh-r">'
	page 'neuer Link führt zum Beitrag' 127.0.0.1 8643 /beitrag-vor-dem-umstieg/ 'Beitrag vor dem Umstieg'
	page 'alter Link führt zum Beitrag' 127.0.0.1 8643 "/?p=$post" 'Beitrag vor dem Umstieg'
	same 'alter Link leitet auf den neuen um' "$(site 127.0.0.1 8643 "/?p=$post" -o /dev/null -w '%{redirect_url}')" https://127.0.0.1:8643/beitrag-vor-dem-umstieg/
	"${new[@]}" exec -T wordpress diff -rq /usr/src/autonewshost/plugins/autonewshost /var/www/html/wp-content/plugins/autonewshost || fail 'Plugin aus dem Image'
	ok 'Plugin aus dem Image eingespielt'
	same 'beide Plugins aktiv' "$(wp plugin list --status=active --field=name | sort | paste -sd' ')" 'autonewshost cross-source-fact-check'
	wp option delete factchecker_last_run >/dev/null
	until_ok 'Factchecker läuft weiter' 80 logged cron 'wp factchecker run'

	wp autonewshost takeover --apply >"$tmp/takeover" || { cat "$tmp/takeover"; fail 'Übernahme'; }
	ok 'Daten übernommen'
	same 'Einstellung übernommen' "$(wp option get anh_nd_interval_minutes)" 7
	wp plugin deactivate cross-source-fact-check >/dev/null
	wp plugin delete cross-source-fact-check >/dev/null
	# Der letzte Lauf wurde mit übernommen; ohne ihn ist sofort einer fällig.
	wp option delete anh_nd_last_run >/dev/null
	wp option update permalink_structure '' >/dev/null
	restart wordpress cron
	same 'bewusste Rückstellung auf „Einfach“ bleibt' "$(wp option get permalink_structure)" ''
	until_ok 'eigener Nachrichtenlauf' 160 logged cron 'wp autonewshost newsdesk run'
	same 'Factchecker bleibt gelöscht' "$(wp plugin list --status=active --field=name)" autonewshost
	same 'Beitrag nach der Übernahme noch da' "$(wp post list --post_type=post --field=post_title | grep -c 'Beitrag vor dem Umstieg')" 1

	# Eigene Struktur beim ersten Start mit diesem Image: Zustand davor, also ohne Merkzeichen.
	wp option update permalink_structure '/archiv/%post_id%/' >/dev/null
	"${new[@]}" exec -T wordpress rm /var/www/html/wp-content/.anh-stack-permalinks
	"${new[@]}" exec -T wordpress cat /var/www/html/.htaccess >"$tmp/htaccess"
	restart wordpress
	same 'eigene Permalink-Struktur bleibt' "$(wp option get permalink_structure)" '/archiv/%post_id%/'
	"${new[@]}" exec -T wordpress cat /var/www/html/.htaccess | cmp - "$tmp/htaccess" || fail '.htaccess bei eigener Struktur unverändert'
	ok '.htaccess bei eigener Struktur unverändert'
	"${new[@]}" exec -T wordpress test -e /var/www/html/wp-content/.anh-stack-permalinks || fail 'Merkzeichen gesetzt'
	ok 'Merkzeichen auch ohne Umstellung gesetzt'

	render
}

case $mode in
	fresh | upgrade) "$mode" ;;
	*) fail "unbekannter Lauf: $mode" ;;
esac
echo "Alles in Ordnung: $mode"
