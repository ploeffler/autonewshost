# Portainer-Stack mit HTTPS

[`docker/portainer/docker-compose.yml`](../docker/portainer/docker-compose.yml) startet WordPress mit autonewshost und dem Theme Blocksy hinter Caddy. Factchecker ist nicht mehr nötig. Es wird nichts gebaut, die Images kommen aus der Registry `ghcr.io/ploeffler`.

## Anlegen

1. In Portainer **Stacks → Add stack → Web editor**, Inhalt der Datei einfügen.
2. Unter **Environment variables** mindestens `DB_PASSWORD` und `WP_ADMIN_PASSWORD` eintragen, dazu die Variablen der gewünschten HTTPS-Art.
3. **Deploy the stack.** Die Seite ist bereit, wenn im Log des Containers `wordpress` die Zeile `[anh-stack] Fertig: …` mit der Adresse steht.
4. Anmelden unter `<Adresse>/wp-admin`. Der Hinweis auf dem Dashboard öffnet den Durchgang **Setup**, der bis zur ersten Folge führt.
5. Das Redaktionssystem liegt unter `<Adresse>/redaktion/`, ohne weitere Einstellung. Ohne Anmeldung erscheint dort das Anmeldeformular.

Die Ports 80 und 443 müssen frei sein, sonst `HTTP_PORT` und `HTTPS_PORT` setzen. HTTP leitet auf den gesetzten HTTPS-Port um.

## Zugriff per Name und IP-Adresse

Im Heimnetz alle Namen und IP-Adressen des Docker-Hosts eintragen, mit Komma getrennt:

```
ANH_LOCAL_NAMES=news.lan,192.168.1.10
HTTPS_PORT=8643
```

Die Seite antwortet dann unter `https://news.lan:8643` und `https://192.168.1.10:8643`; Links zeigen jeweils auf die benutzte Adresse. Der erste Eintrag ist die Hauptadresse, etwa für E-Mails und Feeds. Eine andere Hauptadresse setzt `WP_URL`. Den Namen muss das Heimnetz selbst auflösen (Router oder `hosts`-Datei).

## HTTPS

| Art | Variablen |
|---|---|
| Lokal, eigenes Zertifikat (Standard) | keine für `https://localhost`, sonst `ANH_LOCAL_NAMES` |
| Eigene Domain, aus dem Internet erreichbar (Let's Encrypt) | `ANH_DOMAIN=news.example.org`, `ANH_ACME_EMAIL` |
| Eigene Domain, nicht aus dem Internet erreichbar (DNS-Challenge) | zusätzlich `ANH_ACME_DNS` (`cloudflare`, `hetzner`, `desec` mit `ANH_ACME_DNS_TOKEN`; `inwx` mit `ANH_ACME_DNS_USER`, `ANH_ACME_DNS_PASSWORD`, optional `ANH_ACME_DNS_SECRET`) |

Bei `hetzner` ist ein API-Token aus der Hetzner Console nötig; Tokens der früheren DNS Console funktionieren nicht.

Beim eigenen Zertifikat warnt der Browser, bis das Wurzelzertifikat als vertrauenswürdig eingetragen ist. Es liegt im Container `caddy` unter `/data/caddy/pki/authorities/local/root.crt`.

## Umstieg vom Stack von 1.0.0

Vorher die Datenbank sichern. Dann im Web editor den Text ersetzen und **Update the stack** wählen. Den Stack nicht umbenennen, sonst entstehen neue, leere Volumes.

- Beiträge, Konten, Einstellungen, Theme und Zertifikate bleiben. Die bisherigen Variablen `FACTCHECKER_*` und `WP_URL` gelten weiter; `ANH_TAG` und `FACTCHECKER_AI_*` haben keine Wirkung mehr.
- autonewshost kommt jetzt aus dem Image und ersetzt die vorhandene Version, wenn diese nicht neuer ist.
- Factchecker bleibt installiert und aktiv, und seine Läufe gehen weiter. Der eigene Nachrichtenteil startet erst nach der Übernahme: [Von Factchecker wechseln](installation.md#von-factchecker-wechseln). Danach lässt sich Factchecker löschen und kommt nicht wieder.
- Der alte Container `autonewshost` wird nicht mehr gebraucht. Bleibt er stehen, kann er gelöscht werden.
- Blocksy und automatische Updates richtet der Stack nur auf neuen Seiten ein.

## Updates

- **autonewshost und Blocksy** aktualisieren sich auf neuen Seiten selbst. Umschalten: **Plugins** bzw. **Design → Themes**, Spalte bzw. Link für automatische Updates.
- **WordPress** aktualisiert sich selbst.
- **Permalinks:** `/redaktion/` braucht unter **Einstellungen → Permalinks** eine andere Auswahl als „Einfach“. Neue Seiten bekommen „Beitragsname“. Eine vorhandene Seite mit „Einfach“ stellt der erste Start mit einem Image ab Version 1.2 einmal darauf um; alte Links `/?p=…` führen weiter zum Beitrag. Eine andere Auswahl bleibt, ebenso eine spätere Rückstellung auf „Einfach“. Dann ist die Redaktion unter `<Adresse>/?anh_redaktion=1` erreichbar.
- **Images:** in Portainer **Update the stack** mit **Re-pull image**. Eine neuere Version von autonewshost, die WordPress schon geladen hat, bleibt dabei erhalten.

## Dienste

| Dienst | Aufgabe |
|---|---|
| `caddy` | HTTPS, einziger Dienst mit offenen Ports |
| `db` | MariaDB |
| `wordpress` | die Seite; richtet sie beim ersten Start ein |
| `cron` | Nachrichtenläufe im Abstand aus den Einstellungen des Nachrichtenteils, oder fest alle `ANH_INTERVAL_MINUTES` Minuten. „Lauf durch Seitenaufrufe“ ist deshalb unter **Lauf → Ablauf** ausgeschaltet und gesperrt |
| `anh-cron` | jede Minute `wp autonewshost tick` und `wp cron event run --due-now` |

Ein eigener System-Cron ist nicht nötig. Nur `anh-cron` darf fällige Ereignisse starten, und zwar in genau einem Container: Laufen zwei nebeneinander, kann dasselbe Ereignis doppelt ausgeführt werden. Im Log von `anh-cron` steht jede Minute die Uhrzeit mit dem Ergebnis.

WP-CLI von Hand: im Container `wordpress` den Befehl `wp …` aufrufen; er läuft immer als `www-data`.

## Weitere Variablen

`WP_TITLE`, `WP_ADMIN_USER`, `WP_ADMIN_EMAIL` und `WP_ADMIN_PASSWORD` wirken nur bei der ersten Einrichtung. `ANH_IMAGE_TAG` (Standard `latest`) wählt die Version der Images.

KI-Verbindungen werden nicht über Variablen gesetzt, sondern in der **Einrichtung** oder unter **AutoNewsHost → Verbindungen**.

## Images selbst bauen

Im Klon des Repositorys, mit `DB_PASSWORD` und `WP_ADMIN_PASSWORD` in der Umgebung oder einer `.env` neben der Stack-Datei:

```bash
docker compose -f docker/portainer/docker-compose.yml -f docker/portainer/compose.build.yml up -d --build
```

In Portainer: **Add stack → Repository**, Adresse `https://github.com/ploeffler/autonewshost`, *Compose path* `docker/portainer/docker-compose.yml`, unter *Additional paths* `docker/portainer/compose.build.yml`.

Im Image sind Deutsch und Englisch als Stimmen. Weitere Standardstimmen ([sprachen.md](sprachen.md)) beim Bauen über die Umgebungsvariable `ANH_VOICES`, etwa `ANH_VOICES="fr es"`.

Mit FFmpeg und Piper im Image kann das Plugin selbst sprechen, schneiden und prüfen (Weg „local“, [renderer.md](renderer.md)): Fallen die Wege davor aus, entsteht ein einfaches Video mit Standbild auf dem eigenen Server, wo die Folge bisher gewartet hat. Sprachausgabe und Schnitt belasten dann den Docker-Host. Eigene Videos werden beim Hochladen einmal ganz abgespielt, und ein eingerichteter Avatar-Dienst wird benutzt, weil sich die KI-Kennzeichnung ins Bild schreiben lässt. Dessen Aufrufe kosten beim Anbieter Geld ([avatare.md](avatare.md)).

Prüfen: `docker/test/test-stack.sh fresh` und `docker/test/test-stack.sh upgrade` (nach dem Bauen von `autonewshost:local` und `autonewshost-caddy:local`).

## Images veröffentlichen

**Nur mit ausdrücklicher Freigabe von Peter**, das nächste Mal zu Version 2.0 (Entscheidung Peter, 30.12.2026). Auf GitHub **Actions → Docker-Images → Run workflow** mit einem Tag, etwa `test` oder `v1.2`; `latest` nur für Releases ankreuzen. Veröffentlicht sind `v1.2` (zugleich `latest`), `v1.1.0` und `test`; beide Pakete sind öffentlich.

## Grenzen

- Ein lokales Sprachmodell ist nicht enthalten.
- FFmpeg und Piper sind ab Version 1.6 im Image. Veröffentlichte Images gibt es erst wieder zu 2.0: Bis dahin bringt sie nur [selbst bauen](#images-selbst-bauen) mit, ein Update des Plugins nicht.
- Folgen mit mehreren Sprechenden macht der Weg „local“ nicht.
- Geprüft mit Docker Compose und lokalem Zertifikat, nicht in Portainer selbst und nicht mit Let's Encrypt.
