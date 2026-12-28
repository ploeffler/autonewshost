#!/bin/sh
# Schreibt das Caddyfile aus den Umgebungsvariablen und startet Caddy.
#   ohne ANH_DOMAIN      eigenes Zertifikat für alle Namen und IP-Adressen in ANH_LOCAL_NAMES
#   ANH_DOMAIN           Let's Encrypt über die HTTP-Challenge
#   zusätzlich ANH_ACME_DNS  Let's Encrypt über die DNS-Challenge
set -eu

list() { echo "$1" | tr -s ', ' '\n\n' | sed '/^$/d'; }
fail() { echo "$*" >&2; exit 1; }

global=""
tls=""
if [ -z "${ANH_DOMAIN:-}" ]; then
	names=$(list "${ANH_LOCAL_NAMES:-localhost}")
	# Beim Aufruf über eine IP nennt der Browser keinen Namen; dann gilt das Zertifikat der ersten IP.
	default=$(echo "$names" | grep -Ex '[0-9]+(\.[0-9]+){3}' | head -n 1 || true)
	[ -n "$default" ] || default=$(echo "$names" | head -n 1)
	global="default_sni $default"
	tls="tls internal"
else
	names=$(list "$ANH_DOMAIN")
	[ -z "${ANH_ACME_EMAIL:-}" ] || global="email $ANH_ACME_EMAIL"
	case "${ANH_ACME_DNS:-}" in
		"") ;; # HTTP-Challenge: Die Ports 80 und 443 müssen aus dem Internet erreichbar sein.
		cloudflare | hetzner | desec)
			[ -n "${ANH_ACME_DNS_TOKEN:-}" ] || fail "ANH_ACME_DNS_TOKEN fehlt"
			tls="tls {
		dns $ANH_ACME_DNS {env.ANH_ACME_DNS_TOKEN}
		propagation_delay 30s
	}"
			;;
		inwx)
			[ -n "${ANH_ACME_DNS_USER:-}" ] || fail "ANH_ACME_DNS_USER fehlt"
			[ -n "${ANH_ACME_DNS_PASSWORD:-}" ] || fail "ANH_ACME_DNS_PASSWORD fehlt"
			secret=""
			[ -z "${ANH_ACME_DNS_SECRET:-}" ] || secret="shared_secret {env.ANH_ACME_DNS_SECRET}"
			tls="tls {
		dns inwx {
			username {env.ANH_ACME_DNS_USER}
			password {env.ANH_ACME_DNS_PASSWORD}
			$secret
		}
		propagation_delay 30s
	}"
			;;
		*) fail "ANH_ACME_DNS=$ANH_ACME_DNS wird nicht unterstützt (cloudflare, hetzner, desec, inwx)" ;;
	esac
fi

port=""
[ "${HTTPS_PORT:-443}" = 443 ] || port=":$HTTPS_PORT"

cat > /tmp/Caddyfile <<EOF
{
	auto_https disable_redirects
	$global
}

http:// {
	redir https://{host}$port{uri} 308
}

$(echo "$names" | paste -sd, - | sed 's/,/, /g') {
	$tls
	encode zstd gzip
	reverse_proxy wordpress:80
}
EOF
exec caddy run --config /tmp/Caddyfile --adapter caddyfile
