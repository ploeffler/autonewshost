# Portainer-Stack mit HTTPS

[`docker/portainer/docker-compose.yml`](../docker/portainer/docker-compose.yml) startet WordPress mit Factchecker und autonewshost hinter Caddy. Es wird nichts gebaut: Die Images von Factchecker kommen aus der Registry, autonewshost aus der GitHub-Release.

## Anlegen

1. In Portainer **Stacks → Add stack → Web editor**, Inhalt der Datei einfügen.
2. Unter **Environment variables** mindestens `DB_PASSWORD` und `WP_ADMIN_PASSWORD` eintragen, dazu die Variablen der gewünschten HTTPS-Art.
3. **Deploy the stack.** Der erste Start dauert einige Minuten. Der Container `autonewshost` installiert das Plugin und beendet sich danach; das ist kein Fehler.
4. Anmelden unter `<WP_URL>/wp-admin` und in Factchecker eine KI-Verbindung einrichten. Weiter mit [installation.md](installation.md#erste-sendung).

Die Ports 80 und 443 müssen frei sein, sonst `HTTP_PORT` und `HTTPS_PORT` setzen (dann den Port auch in `WP_URL` angeben). HTTP leitet auf den gesetzten HTTPS-Port um.

## Zugriff über eine IP-Adresse

Im Heimnetz ohne Namen: die IP des Docker-Hosts eintragen und den Stack aktualisieren.

```
FACTCHECKER_LOCAL_NAMES=192.168.1.10
HTTPS_PORT=8643
WP_URL=https://192.168.1.10:8643
```

Die IP muss in `FACTCHECKER_LOCAL_NAMES` an erster Stelle stehen. Bei Port 443 entfallen `HTTPS_PORT` und `:8643`.

## HTTPS

| Art | Variablen |
|---|---|
| Lokal, eigenes Zertifikat (Standard) | keine für `https://localhost`. Für eine IP oder einen anderen Namen `FACTCHECKER_LOCAL_NAMES=news.lan` und `WP_URL=https://news.lan` |
| Eigene Domain, aus dem Internet erreichbar (Let's Encrypt) | `FACTCHECKER_DOMAIN=news.example.org`, `WP_URL=https://news.example.org`, `FACTCHECKER_ACME_EMAIL` |
| Eigene Domain, nicht aus dem Internet erreichbar (DNS-Challenge) | zusätzlich `FACTCHECKER_ACME_DNS` (`cloudflare`, `hetzner`, `desec` mit `FACTCHECKER_ACME_DNS_TOKEN`; `inwx` mit `FACTCHECKER_ACME_DNS_USER`, `FACTCHECKER_ACME_DNS_PASSWORD`, optional `FACTCHECKER_ACME_DNS_SECRET`) |

Beim eigenen Zertifikat warnt der Browser, bis das Wurzelzertifikat als vertrauenswürdig eingetragen ist. Es liegt im Container `caddy` unter `/data/caddy/pki/authorities/local/root.crt`.

## Cronjob

Der Dienst `anh-cron` ruft jede Minute über WP-CLI `wp autonewshost tick` und danach `wp cron event run --due-now` auf. Ein eigener System-Cron ist nicht nötig. Im Log des Containers steht jede Minute eine Zeile mit der Uhrzeit und dem Ergebnis; die Seite **Schedule** zeigt den letzten Takt. Die Läufe von Factchecker startet weiterhin der Dienst `cron` alle `FACTCHECKER_INTERVAL_MINUTES` Minuten.

Bestehender Stack: im Web editor den Text ersetzen und **Update the stack** wählen. Daten und Variablen bleiben.

## Weitere Variablen

`WP_TITLE`, `WP_ADMIN_USER`, `WP_ADMIN_EMAIL`, `FACTCHECKER_AI_PROVIDER` (Standard `openhands`), `FACTCHECKER_AI_BASE_URL`, `FACTCHECKER_AI_MODEL`, `FACTCHECKER_AI_KEY`, `FACTCHECKER_INTERVAL_MINUTES` (Standard 15), `FACTCHECKER_TAG` (Standard `latest`), `ANH_TAG` (Standard `v1.0.0`, wirkt nur bei der ersten Installation; danach Updates in WordPress).

## Grenzen

- Ein lokales Sprachmodell ist nicht enthalten.
- Piper und FFmpeg sind nicht in den Images: Ton und Video entstehen über die OpenHands-Verbindung ([renderer.md](renderer.md)).
- Geprüft wurde der Start mit Docker Compose und lokalem Zertifikat, nicht in Portainer selbst und nicht mit Let's Encrypt.
