# Betrieb mit Docker CLI

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Diese Anleitung richtet sich an Betreiber, die autonewshost als Container auf einem eigenen Docker-Host betreiben. Sie beschreibt den Weg über die Kommandozeile: Repository auschecken, Image lokal bauen, mit `docker compose` starten, prüfen, sichern, aktualisieren und wieder entfernen. Grundlage sind `Dockerfile` und `compose.yaml` im Repository (Entwicklungsstand T184 / 0.2).

Für den Betrieb ohne Container siehe [Repository-Installation unter Linux](linux-installation.md) und [Dienstbetrieb unter Linux](dienst.md); für Portainer die [Anleitung zum Portainer-Betrieb](docker-portainer.md). Verwaltung, Anmeldung und Zugangsdaten stehen in [Verwaltung und Zugangsdaten](verwaltung.md), die Ports, das Zertifikat und die Zugriffstests in [HTTPS-Installation und Zugriffstests](https-installation.md). Die Hintergründe zu Sicherung, Update und Rollback stehen in [Betrieb und Sicherheit](betrieb-und-sicherheit.md), die Ablage der Videos in [Archiv](archiv.md).

**Stand der Prüfung:** Die Schritte sind im Sandkasten ohne Docker-Daemon und ohne Netz entstanden und **nicht live geprüft**; geprüft wurden nur Dateien und Befehle gegen `Dockerfile` und `compose.yaml` auf `main`. Die Abnahme auf einem frischen Docker-Host macht der Betreiber (Abschnitt 16).

## 1. Voraussetzungen

- **Docker Engine** mit dem **Compose-Plugin ab v2.24**. Ältere Compose-Fassungen verstehen die Objektform von `env_file` in `compose.yaml` (`path` und `required`) nicht.
- **Git** für den Checkout.
- **Netz** für den ersten Build (Basisimage, Systempakete, Pythonpakete) und für die Sendungen (RSS-Quellen, Provider).
- **Freier Platz:** rund 2 GB für Image und Build, dazu Platz für Archiv und Lieferpakete.
- **Architektur:** geprüft ist `x86_64`; andere Architekturen sind nicht geprüft.
- **Rechte:** ein Benutzer, der `docker` ausführen darf (Mitglied der Gruppe `docker` oder `sudo`).

```bash
docker version
docker compose version
git --version
```

Ein Registry-Image gibt es nicht. Das Image wird immer lokal aus dem Repository gebaut; `docker pull` ist nicht vorgesehen.

## 2. Repository holen

```bash
git clone https://github.com/ploeffler/autonewshost.git
cd autonewshost
git rev-parse HEAD
```

Den Commit notieren; er erleichtert Update und Rollback. Der Branch `main` ist veränderlich. Wer im eigenen Fork arbeitet, setzt die eigene URL ein.

## 3. Konfiguration prüfen

`config.json` liegt im Repository als öffentliche Grundkonfiguration und wird vom Container **nur lesend** eingebunden. `config.example.json` ist die vollständige Vorlage mit allen Schlüsseln; `config.shows.example.json` zeigt mehrere Shows. Für den Einstieg genügt die mitgelieferte `config.json`.

Wichtige Stellen:

- `title`, `language`, `voice` – Name und Sprache der Sendung.
- `automation.enabled`, `automation.timezone`, `automation.interval_hours` – Zeitplan (Abschnitt 8).
- `shows` in der Konfiguration – mehrere Sendungen, Beispiel in `config.shows.example.json`, siehe [Shows](shows.md).
- `archive.path` – dauerhaftes Videoarchiv, siehe Abschnitt 10.

**Keine Zugangsdaten in `config.json`.** Weil die Datei versioniert ist, erscheinen eigene Änderungen in `git status`; committet werden nur Werte, die öffentlich sein dürfen. Telegram-Token und Admin-Hash gehören in `.env` (Abschnitt 4). Die Datei muss für den Containerbenutzer lesbar sein; `644` genügt, weil sie keine Geheimnisse enthält. Ein restriktives `600` macht sie für den Container unlesbar.

Prüfen lässt sich die Datei nach dem Build (Abschnitt 5):

```bash
docker compose run --rm pnh python3 scripts/validate_config.py /app/config.json
```

## 4. Zugangsdaten in `.env`

Neben `compose.yaml` liegt eine Datei `.env`. Sie ist in `.gitignore` eingetragen, wird über `env_file` in den Container gereicht und füllt die Platzhalter in `compose.yaml`. Anlegen und schützen:

```bash
touch .env
chmod 600 .env
```

Inhalt (auskommentierte Zeilen erst aktivieren, wenn ein Wert vorliegt):

```ini
# Telegram (optional)
# TELEGRAM_BOT_TOKEN=
# TELEGRAM_ADMIN_CHAT_ID=

# Admin-Anmeldung (Hash erzeugen, siehe unten)
# ADMIN_USER=admin
# ADMIN_PASSWORD_HASH='$argon2id$…'

PNH_TICK_SECONDS=60
PNH_PUBLISH=127.0.0.1:8080
```

- **Telegram** ist optional; ohne Token wird nichts gesendet. Einrichtung: [Betrieb und Sicherheit](betrieb-und-sicherheit.md).
- **Admin-Zugang:** `ADMIN_USER` und `ADMIN_PASSWORD_HASH` reicht `compose.yaml` aus `.env` in den Container; die Verwaltung ist damit hinter der Anmeldung (Q14/Q21). Ohne `ADMIN_PASSWORD_HASH` gilt der Standardzugang `admin`/`admin` – **im Container startet die Verwaltung dann nicht**, weil sie TLS spricht und eigene Zugangsdaten verlangt; `status` zeigt unter `admin.status` `unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; ADMIN_PASSWORD_HASH setzen`. Ein leerer oder ungültiger Wert führt dagegen zu `Verwaltung nicht gestartet: …` im Protokoll und `disabled` im Status. Ein auskommentierter Platzhalter ist Absicht: Ein gesetzter, aber leerer Wert ist ein Konfigurationsfehler. Erzeugen:

  ```bash
  docker compose run --rm pnh python3 /app/scripts/admin_hash.py
  ```

  Das Passwort wird verdeckt abgefragt; ausgegeben wird nur der Argon2id-Hash. In `.env` gehört der Wert in **einfache Anführungszeichen**, damit die `$`-Zeichen erhalten bleiben: `ADMIN_PASSWORD_HASH='$argon2id$…'`. Ohne sie liest Compose `$argon2id`, `$v`, `$m` und `$p` als Variablennamen und der Hash ist ungültig (aus der Compose-Syntax abgeleitet, **nicht live geprüft**).

  Ob der Container den Hash unverändert sieht, prüft der Befehl aus [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 5 – er gibt nur „Hash gültig“ samt Benutzer aus, nie den Wert. Die Anmeldung selbst ist derzeit **nicht erreichbar**: Der Verwaltungsport ist im Container nicht veröffentlicht und dem Image fehlt `openssl` (Abschnitt 7). Bis zum Container-Folgeauftrag bleibt die Verwaltung im Container zu; die Regeln für Hash, Anmeldung und Sitzung stehen vollständig in [Verwaltung und Zugangsdaten](verwaltung.md).
- **`PNH_TICK_SECONDS`** ist das Prüfintervall des Dienstes in Sekunden (5 bis 3600, Standard 60).
- **`PNH_PUBLISH`** ist die Portbindung (Abschnitt 7).

`.env` niemals committen und nie in Issues oder Pull Requests ausgeben. `docker compose config --quiet` prüft die Datei, ohne Werte auszugeben; ein blankes `docker compose config` würde die Werte auf die Konsole schreiben und ist zu vermeiden.

## 5. Image bauen

```bash
docker compose build
docker image ls personalnewshost
```

Das Image heißt `personalnewshost:local`. Das Basisimage ist im `Dockerfile` mit Digest gepinnt; `docker compose build --pull` holt deshalb keinen stillen Basiswechsel. Ein Basisupdate ist eine bewusste Änderung des Digests. Der Build installiert dieselben Systempakete wie die Linux-Installation (`ffmpeg`, `espeak-ng`, Schriftarten) und die gepinnten Pythonabhängigkeiten.

## 6. Starten und prüfen

```bash
docker compose up -d
docker compose ps
docker compose logs -f pnh
```

`docker compose ps` zeigt den Zustand samt Health-Spalte (`healthy`). Der Healthcheck prüft, ob der Dienst seinen Zustand regelmäßig schreibt; die Startphase ist 120 s lang kulant. Direkt im Container:

```bash
docker compose exec pnh python3 scripts/service.py status
docker inspect --format '{{.State.Health.Status}}' "$(docker compose ps -q pnh)"
```

Die lokale Auslieferung ist danach unter `http://127.0.0.1:8080/` erreichbar (erste Seite erst nach der ersten Sendung). `docker compose logs -f` beendet nur die Anzeige, nicht den Container.

**Ausgeliefert wird im Container derzeit nichts.** Seit Q20 (#63 Teil B) spricht der Dienst ausschließlich HTTPS und braucht dafür `openssl`; das Image installiert es nicht, veröffentlicht weiterhin nur Port 8080 und setzt kein `PNH_ALLOW_PUBLIC_BIND`. Der Container läuft, der Healthcheck bleibt `healthy`, der Scheduler produziert – aber `http://127.0.0.1:8080/` antwortet nicht, weil der Listener bewusst geschlossen bleibt. `docker compose exec pnh python3 scripts/service.py status` zeigt den Grund unter `http.status`, zum Beispiel `unavailable: TLS: …` oder `Bindung an 0.0.0.0 nur mit allow_public_bind`. Die Verwaltung startet aus demselben Grund nicht (`admin.status`). Das ist kein Fehlgriff der Anleitung, sondern eine offene Lücke: `Dockerfile` und `compose.yaml` brauchen `openssl`, einen unprivilegierten HTTPS-Port, die Portfreigaben und die Erlaubnisse aus einem eigenen Folgeauftrag. Einzelheiten und die Regeln für Zugangsdaten: [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 11. Welche Einstellungen der Container danach braucht (beide Ports, `PNH_TLS_HOSTS`, Erlaubnisse, Zertifikatsvolume) und wie der Zugriff dann geprüft wird, steht in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitt 12.

## 7. Ports und Netz

Standardmäßig liegt der Port nur auf dem eigenen Rechner: `${PNH_PUBLISH:-127.0.0.1:8080}` aus `compose.yaml`. Für ein anderes Netz in `.env` zum Beispiel:

```ini
PNH_PUBLISH=0.0.0.0:8080
```

Danach `docker compose up -d`, damit der Container neu erstellt wird. Öffnen Sie den Port nur in einem vertrauenswürdigen Netz und nur mit passender Firewall. Der Dienst arbeitet mit zwei HTTPS-Listenern (öffentliche Ausgabe und Verwaltung); die Regeln für Ports, Bind-Adressen und Erlaubnisse stehen in [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 9. Im Container sind sie noch nicht verdrahtet (Abschnitt 6 und 11 dieser Anleitung); ohne TLS gehört die Instanz nicht ins offene Internet. Die Adressen im Zielbild (`https://HOST` für die Nachrichten, `https://HOST:8444` für die Verwaltung) und der Unterschied zwischen Host- und Container-Port stehen in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitte 1 bis 3.

## 8. Zeitzone

Der Zeitplan kommt aus der Konfiguration, nicht aus der Systemzeit des Containers: `automation.timezone` (in `config.example.json` `UTC`, in der mitgelieferten `config.json` und in `config.shows.example.json` `Europe/Vienna`). Der Zeitstempel im Archiv richtet sich nach derselben Zeitzone, siehe [Archiv](archiv.md).

Der Container selbst läuft in UTC; Protokollzeilen tragen UTC. Ein `TZ` in der Containerumgebung ändert nur Programme, die `TZ` auswerten, nicht den Zeitplan. Für den Sendebetrieb in Wien bleibt `automation.timezone` auf `Europe/Vienna`.

## 9. Daten, Volumes und Dateirechte

| Einbindung | Typ | Inhalt | Lebensdauer |
| --- | --- | --- | --- |
| `./config.json` | Bind, nur lesend | Konfiguration vom Host | bleibt beim Entfernen des Containers |
| `state` | benanntes Volume | Jobzustand, Verbrauchszähler, Protokolle | bleibt bei `down`, erst `down --volumes` löscht |
| `out` | benanntes Volume | Produktionen, öffentliche Dateien, Lieferpakete | wie `state` |
| `models` | benanntes Volume | Sprachmodelle | wie `state` |

Die Volumes heißen mit dem Projektnamen aus `compose.yaml` zum Beispiel `personalnewshost_state`. Ansehen mit `docker volume ls`, Größe mit `docker system df -v`.

Das Image läuft als unprivilegierter Benutzer mit fester **UID/GID 10001** (`pnh`). Neue benannte Volumes übernehmen die Rechte aus dem Image und sind sofort beschreibbar. **Bind-Mounts vom Host** müssen Sie vorbereiten:

```bash
sudo install -d -o 10001 -g 10001 /srv/pnh-archiv
```

Ohne diese Vorbereitung schreibt der Container nicht und meldet einen Rechtefehler. `config.json` braucht nur Leserechte für UID 10001.

## 10. Lieferpaket und dauerhaftes Archiv

Die Sendung wird auch dann veröffentlicht, wenn keine dauerhafte Ablage eingerichtet ist. In diesem Fall steht sie im Archivindex als `archive_pending`, und im Protokoll erscheint eine `ALARM`-Zeile. Das dauerhafte Videoarchiv ist im Containerbetrieb **nicht** Teil von `compose.yaml`: Die Produktion schreibt ein Lieferpaket nach `out/delivery/<titel>-<datum>-<uhrzeit>/` mit Video, Transkript, Untertiteln, `manifest.json` und `SHA256SUMS`. Dieses Paket holen Sie auf den Betreiber-Rechner und legen es dort ab:

```bash
mkdir -p lieferpakete
docker compose cp pnh:/app/out/delivery ./lieferpakete
PNH_ARCHIVE_PATH=/srv/pnh-archiv python3 scripts/archive_store.py deliver ./lieferpakete/delivery/<paket-ordner>
```

`deliver` braucht nur Python 3 ohne Zusatzpakete sowie einen Archivpfad aus `config.json` (`archive.path`) oder der Umgebungsvariable `PNH_ARCHIVE_PATH`. Es prüft jede Datei gegen `SHA256SUMS`; nur bei Übereinstimmung wird abgelegt. Einzelheiten und die Ablagestruktur: [Archiv](archiv.md). Die Lieferpakete sind kein Ersatz für eine Sicherung.

**Archiv im Container (optional):** Wer das Archiv lieber am Docker-Host halten will, legt neben `compose.yaml` eine lokale Datei `compose.override.yaml` an. Compose liest sie automatisch mit ein; `compose.yaml` selbst bleibt unverändert.

```yaml
services:
  pnh:
    environment:
      PNH_ARCHIVE_PATH: /app/archive
    volumes:
      - ${PNH_ARCHIV_PFAD:-/srv/pnh-archiv}:/app/archive
```

Den Hostordner vorher mit `sudo install -d -o 10001 -g 10001 /srv/pnh-archiv` anlegen und in `.env` bei Bedarf `PNH_ARCHIV_PFAD` setzen. Danach `docker compose up -d`. Mit gesetztem Archivpfad schreibt der Dienst direkt in dieses Verzeichnis, und `scripts/backup.py` kann das Archiv mitsichern. Ein Archivvolume in `compose.yaml` selbst ist derzeit nicht enthalten; ob es dazukommt, ist ein eigener kleiner Auftrag.

## 11. Start nach einem Neustart des Hosts

`restart: unless-stopped` in `compose.yaml` sorgt dafür, dass der Container nach einem Neustart des Docker-Dienstes wieder läuft – außer er wurde vorher von Hand gestoppt (`docker compose stop` oder `docker compose down`). Damit der Docker-Dienst selbst beim Booten startet:

```bash
sudo systemctl enable --now docker
```

Nach einem Neustart prüfen:

```bash
docker compose ps
docker compose logs --since 10m pnh
```

Der Dienst wartet beim Beenden bis 90 s auf laufende Produktionsläufe und beendet sie danach selbst; Docker lässt ihm dafür 120 s (`stop_grace_period`). Ein unterbrochener Lauf wird beim nächsten Start vorgemerkt und wiederholt.

## 12. Update

Ein Update tauscht die Software, nicht die Daten. Die Volumes bleiben erhalten; `config.json` ist versioniert und kann durch das Update ersetzt werden. Haben Sie sie geändert, lehnt `git pull` den Wechsel wegen lokaler Änderungen ab – sichern Sie die Datei dann vorher weg und spielen Sie sie nach dem Update zurück (unten).

```bash
docker compose stop
cat VERSION
git pull --ff-only
docker image tag personalnewshost:local personalnewshost:vorher
docker compose build
docker compose up -d
docker compose ps
```

Das vorherige Image bleibt als `personalnewshost:vorher` für den Rollback liegen. Wurde `config.json` durch das Update ersetzt, holen Sie die eigene Fassung aus der Sicherung auf dem Host zurück:

```bash
sudo tar -xzf ~/pnh-sicherungen/autonewshost-sicherung-<Zeit>.tar.gz -O config.json > config.json.neu
mv config.json.neu config.json
```

Danach `docker compose restart pnh` und im Container prüfen:

```bash
docker compose exec pnh python3 scripts/validate_config.py /app/config.json
docker compose exec pnh python3 scripts/service.py status
```

Ohne Sicherung kein Update; der allgemeine Ablauf steht in [Betrieb und Sicherheit](betrieb-und-sicherheit.md).

**Rollback:**

```bash
docker compose stop
docker image tag personalnewshost:vorher personalnewshost:local
docker compose up -d --force-recreate --no-build
```

Verbrauchszähler, Jobzustand und Archiv bleiben dabei auf dem aktuellen Stand; nur die Software geht zurück. Sollen auch die Daten zurück, siehe Abschnitt 13.

## 13. Sicherung und Wiederherstellung

`scripts/backup.py` sichert `config.json`, Verbrauchszähler, Jobzustand und das Videoarchiv in eine Datei außerhalb des Repositorys. Es braucht dafür einen konfigurierten Archivpfad (Abschnitt 10); ohne Archiv bricht es bewusst ab, damit keine Sicherung ohne Archiv entsteht.

Sicherungsordner auf dem Host vorbereiten, damit der Containerbenutzer schreiben darf:

```bash
sudo install -d -o 10001 -g 10001 "$HOME/pnh-sicherungen"
```

**Sicherung:**

```bash
docker compose stop
docker compose run --rm -v "$HOME/pnh-sicherungen:/sicherungen" pnh \
  python3 /app/scripts/backup.py sichern --ziel /sicherungen
docker compose start pnh
```

Die Sicherung liegt danach als `~/pnh-sicherungen/autonewshost-sicherung-<Zeit>.tar.gz` auf dem Host, mit `manifest.json` und Prüfsummen je Datei. Sie gehört dem Containerbenutzer 10001 und hat die Dateirechte `600`; auf dem Host lesen Sie sie mit `sudo`. Sie enthält die Konfiguration und gehört deshalb auf geschützte Medien.

**Wiederherstellung:** Zuerst nur den Plan ansehen, dann ausführen.

```bash
docker compose stop
docker compose run --rm -v "$HOME/pnh-sicherungen:/sicherungen" pnh \
  python3 /app/scripts/backup.py wiederherstellen /sicherungen/<sicherung>.tar.gz
docker compose run --rm -v "$HOME/pnh-sicherungen:/sicherungen" pnh \
  python3 /app/scripts/backup.py wiederherstellen /sicherungen/<sicherung>.tar.gz \
  --nur verbrauch --nur zustand --nur archiv --ausfuehren --ersetzen
```

`config.json` wird **nicht** aus dem Container zurückgeschrieben: Die Datei liegt auf dem Host und ist im Container nur lesend eingebunden. Holen Sie sie direkt aus der Sicherung:

```bash
sudo tar -xzf "$HOME/pnh-sicherungen/<sicherung>.tar.gz" -O config.json > config.json.neu
mv config.json.neu config.json
```

Danach `docker compose start pnh` und den Status prüfen. Vorhandene Dateien werden nur mit `--ersetzen` ersetzt und bleiben als `*.vor-wiederherstellung-<Zeit>` liegen. Ohne Archiv im Container (Abschnitt 10) gibt es keine `backup.py`-Sicherung; dann sichern Sie die Konfiguration auf dem Host und legen die Lieferpakete beiseite.

## 14. Anhalten, Beenden und Deinstallation

```bash
docker compose stop     # Container anhalten, bleibt bestehen; docker compose start pnh startet ihn wieder
docker compose down     # Container und Netz entfernen; Volumes und Image bleiben erhalten
docker compose down --volumes   # zusätzlich die benannten Volumes löschen
docker image rm personalnewshost:local   # Image entfernen (optional)
```

- **Containerentfernung** (`down`) löscht keine Daten: `state`, `out` und `models` bleiben als Volumes liegen, `config.json` und `.env` bleiben auf dem Host. Ein späteres `docker compose up -d` findet alles wieder vor.
- **Datenlöschung** ist ein eigener, ausdrücklicher Schritt: `down --volumes` entfernt Verbrauchszähler, Jobzustand, Produktionen und Modelle, ein eingebundenes Archiv nur, wenn es selbst ein benanntes Volume ist. Ein Archiv in einem Hostordner (Abschnitt 10) bleibt unberührt.
- `config.json`, `.env` und selbst angelegte Lieferpakete auf dem Host werden nie automatisch gelöscht. `.env` enthält Zugangsdaten; löschen Sie sie bewusst und getrennt.
- Archivierte Videos werden nie automatisch gelöscht, siehe [Archiv](archiv.md).

## 15. Fehlerbehebung

- **Container startet nicht:** `docker compose logs pnh` lesen. Häufig ist `config.json` ungültig oder für UID 10001 nicht lesbar.
- **`unhealthy`:** Der Dienst schreibt seinen Zustand nicht mehr regelmäßig. `docker compose exec pnh python3 scripts/service.py status` zeigt Scheduler, HTTP-Status und Fehler.
- **Rechtefehler bei einem Bind-Mount:** Hostordner mit `sudo install -d -o 10001 -g 10001 <ordner>` vorbereiten.
- **Port belegt:** `PNH_PUBLISH` in `.env` auf einen freien Port ändern und `docker compose up -d` ausführen.
- **Keine Seite nach dem Start:** Zwei Ursachen. Vor der ersten Sendung existiert kein `out/public` (der Dienst bleibt bis dahin gesund); seit Q20 liefert der Container außerdem gar nichts aus, weil `openssl` fehlt und die Portfreigabe nicht gesetzt ist (Abschnitt 6). `status` zeigt unter `http.status` den Grund.
- **Verwaltung bleibt zu:** Fehlt `ADMIN_PASSWORD_HASH`, verweigert der Listener den Standardzugang über TLS; `status` zeigt dann `admin.status: unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; …`. Ist der Wert leer, ungültig oder durch falsches Quoting verkürzt, steht im Protokoll `Verwaltung nicht gestartet: …` und `admin.status` ist `disabled` (Abschnitt 4). Regeln und Prüfbefehl: [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitte 2, 4 und 5.
- **`archive_pending` im Archivindex:** Kein Archivpfad erreichbar. Lieferpaket holen und auf dem Betreiber-Rechner ablegen (Abschnitt 10).
- **Zertifikat, Ports und HTTPS-Fehler:** `curl: (60)`, `PermissionError`, belegte Ports, fehlende Namen im Zertifikat und die Abhilfen stehen in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitt 14.

## 16. Abnahme auf dem Docker-Host

Die folgenden Schritte sind die Abnahme für #53; sie sind **nicht live geprüft** und werden vom Betreiber auf einem frischen Docker-Host durchgeführt:

- [ ] `docker compose version` zeigt mindestens v2.24, `docker compose build` läuft auf einem frischen Checkout durch.
- [ ] `docker compose up -d` startet, `docker compose ps` zeigt `healthy`, `docker compose exec pnh python3 scripts/service.py status` zeigt Scheduler und Zustand. **Auslieferung:** nach dem Container-Folgeauftrag (Abschnitt 6) antwortet die veröffentlichte HTTPS-Adresse nach der ersten Sendung; bis dahin nennt `http.status` den Grund.
- [ ] **Verwaltung, erfolgreich** (nach dem Container-Folgeauftrag): Der Hash aus `.env` kommt unverändert an (Prüfbefehl in [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 5), die Anmeldung über die veröffentlichte Verwaltungsadresse gelingt mit dem zugehörigen Passwort, die Konfigurationsseite erscheint.
- [ ] **Verwaltung, abgewiesen** (nach dem Container-Folgeauftrag): falsches Passwort → `401` ohne Sitzung; `GET /admin/api/config` und `GET /config.json` ohne Anmeldung → `401`; sechster Fehlversuch in 15 Minuten → `429`; ein leerer `ADMIN_PASSWORD_HASH` schließt die Verwaltung mit Protokollzeile.
- [ ] `docker compose stop` und `docker compose start pnh` erhalten den Zustand; `docker compose down` und erneutes `up -d` ebenso.
- [ ] Ein Neustart des Hosts bringt den Container von selbst zurück.
- [ ] Sicherung nach Abschnitt 13 entsteht auf dem Host; Wiederherstellung stellt Verbrauchszähler, Jobzustand und Archiv wieder her, `config.json` kommt aus der Sicherung auf dem Host.
- [ ] `docker compose down` entfernt nur den Container, `down --volumes` löscht zusätzlich die Daten – der Unterschied ist im Ablauf deutlich.
- [ ] **HTTPS** (nach dem Container-Folgeauftrag): Abnahmeliste in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitt 13 – beide Ports, vertrautes Zertifikat, fremder Name abgewiesen, gleicher Fingerabdruck nach `down` und `up -d`.
