# Betrieb mit Portainer

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Diese Anleitung richtet sich an Betreiber, die autonewshost als Container über die Portainer-Oberfläche verwalten statt über die Kommandozeile. Sie beschreibt den Weg von #57: Image auf dem Docker-Zielhost bauen, Stack in Portainer aus einem Compose-Text anlegen, prüfen, sichern, aktualisieren, zurückrollen und wieder entfernen. Grundlage sind `Dockerfile`, `compose.yaml` und die Anleitung [Betrieb mit Docker CLI](docker-cli.md) im Repository (Entwicklungsstand T185 / 0.2).

Portainer baut keine Images und liest keine Dateien aus dem Projektordner des Hosts; beides wird vorbereitet, bevor der Stack angelegt wird. Wer den Weg ohne Portainer will, nimmt [Betrieb mit Docker CLI](docker-cli.md); ohne Container führen [Repository-Installation unter Linux](linux-installation.md) und [Dienstbetrieb unter Linux](dienst.md). Die Hintergründe zu Sicherung, Update und Rollback stehen in [Betrieb und Sicherheit](betrieb-und-sicherheit.md), die Ablage der Videos in [Archiv](archiv.md), die Zugangsdaten der Anbieter in [Provider einrichten](provider-einrichtung.md), Verwaltung und Zugangsdaten in [Verwaltung und Zugangsdaten](verwaltung.md), Ports, Zertifikat und Zugriffstests in [HTTPS-Installation und Zugriffstests](https-installation.md).

**Stand der Prüfung:** Die Schritte sind im Sandkasten ohne Docker-Daemon, ohne Netz und ohne Portainer-Instanz entstanden und **nicht live geprüft**. Geprüft wurden nur Dateien, Compose-Felder und Befehle gegen `Dockerfile`, `compose.yaml` und `scripts/` auf `main`. Die Abnahme auf einem echten Docker-Host mit Portainer macht der Betreiber (Abschnitt 18); sie hält auch die tatsächlich verwendete Portainer-Fassung fest.

## 1. Voraussetzungen

- **Docker Engine** auf dem Zielhost; vorgesehen ist `x86_64`, andere Architekturen sind nicht geprüft.
- **Portainer CE ab 2.21 LTS**, an die Docker-Umgebung dieses Hosts angebunden (lokale Umgebung). Neuere CE-Fassungen sollten ebenso gehen, sind aber nicht geprüft; ältere Oberflächen heißen anders.
- **Git** und **Netz** auf dem Host für den einmaligen Checkout und den Imagebau (Basisimage, Systempakete, Pythonpakete). Danach braucht nur noch der Sendebetrieb Netz (RSS-Quellen, Provider).
- **Freier Platz:** rund 2 GB für Image und Build, dazu Platz für Archiv und Lieferpakete.
- Ein Benutzer, der `docker` ausführen darf (Gruppe `docker` oder `sudo`). Die Befehle unten stehen ohne `sudo`; wer nicht in der Gruppe `docker` ist, stellt es voran. Das Compose-Plugin auf dem Host ist für den Stack **nicht** nötig, weil Portainer den Stack selbst bereitstellt; für den Build genügt `docker build`.
- **Ein Registry-Image gibt es nicht.** Das Image wird immer lokal auf dem Docker-Host gebaut; `docker pull` ist nicht vorgesehen, und Portainer kann es deshalb auch nicht beim Bereitstellen nachholen.

```bash
docker version
git --version
```

**Sicherheitshinweis:** Portainer läuft selbst als Container mit Zugriff auf den Docker-Socket. Wer Portainer bedienen darf, kann auf diesem Host praktisch alles; Zugang, TLS und Firewall von Portainer gehören deshalb zur Absicherung des Hosts. Ohne TLS gehört weder Portainer noch die Instanz ins offene Internet.

## 2. Was Portainer anders macht

| Thema | Docker CLI (`compose.yaml`) | Portainer-Stack |
| --- | --- | --- |
| Image | `build: context: .`, Tag `personalnewshost:local` | **kein** `build:`; ein bereits gebautes Image mit festem Tag |
| Konfiguration | `./config.json` relativ zum Projektordner | absoluter Hostpfad, zum Beispiel `/srv/pnh/config.json` |
| Zugangsdaten | `env_file: .env` neben `compose.yaml` | Umgebungsvariablen des Stacks; Portainer schreibt sie in die `.env` **seines** Stapelverzeichnisses |
| Volumes | Projektname aus `name: personalnewshost` | Stack-Name; er bestimmt die Namen der Volumes mit |
| Zusatzdateien | `compose.override.yaml` wird automatisch mitgelesen | gibt es nicht; der Stack-Text wird bearbeitet |

Relative Pfade im Stack zeigen nicht auf den Projektordner des Hosts, sondern auf den Dateibereich des Portainer-Containers. Bind-Mounts im Stack brauchen deshalb **absolute Hostpfade**. `build:` wird beim Bereitstellen nicht ausgeführt: Fehlt das Image, bricht der Stack ab, statt zu bauen.

## 3. Image auf dem Docker-Host bauen

```bash
git clone https://github.com/ploeffler/autonewshost.git "$HOME/pnh-quellen"
cd "$HOME/pnh-quellen"
cat VERSION
git rev-parse --short HEAD
docker build -t personalnewshost:0.2-<commit> .
docker image ls personalnewshost
```

- **Tag-Schema:** `<Version aus VERSION>-<kurzer Commit>`, zum Beispiel `personalnewshost:0.2-a904937`. Der Tag macht sichtbar, welche Fassung im Stack läuft; er wird im Stack-Text (Abschnitt 5) eingetragen.
- Das Basisimage ist im `Dockerfile` mit Digest gepinnt; ein Basisupdate ist eine bewusste Änderung des Digests. Der Build installiert dieselben Systempakete wie die Linux-Installation (`ffmpeg`, `espeak-ng`, Schriftarten) und die gepinnten Pythonabhängigkeiten.
- `.dockerignore` hält `.env`, `config.json`, Laufzeitdaten und Medien aus dem Image. Ein Image mit Zugangsdaten entsteht dadurch nicht.
- Für den eigenen Fork die Clone-URL ersetzen.

## 4. Host vorbereiten

Datenordner und Konfiguration liegen auf dem Host, nicht in Portainer:

```bash
sudo install -d -o 10001 -g 10001 /srv/pnh
sudo install -m 644 -o 10001 -g 10001 "$HOME/pnh-quellen/config.json" /srv/pnh/config.json
```

- **`config.json`** ist die öffentliche Grundkonfiguration aus dem Repository; `config.example.json` ist die vollständige Vorlage, `config.shows.example.json` zeigt mehrere Shows, Einzelheiten in [Konfiguration](konfiguration.md) und [Shows](shows.md). Die Datei wird vom Stack **nur lesend** eingebunden. `644` genügt, weil sie keine Geheimnisse enthält; ein restriktives `600` macht sie für den Containerbenutzer unlesbar.
- **Keine Zugangsdaten in `config.json`.** Telegram-Token und Admin-Hash gehören in die Umgebungsvariablen des Stacks (Abschnitt 6).
- **Zeitzone:** Der Zeitplan kommt aus `automation.timezone` in `config.json`, nicht aus der Systemzeit des Containers. Der Container läuft in UTC; für den Sendebetrieb in Wien bleibt `automation.timezone` auf `Europe/Vienna`. Der Zeitstempel im Archiv folgt derselben Zeitzone.
- **Optional Archivordner** für ein dauerhaftes Videoarchiv: `sudo install -d -o 10001 -g 10001 /srv/pnh-archiv` (Abschnitt 10).
- **Optional Sicherungsordner:** `sudo install -d -o 10001 -g 10001 /srv/pnh-sicherungen` (Abschnitt 14).

Die Konfiguration lässt sich ohne Stack prüfen:

```bash
docker run --rm \
  -v /srv/pnh/config.json:/app/config.json:ro \
  personalnewshost:0.2-<commit> \
  python3 scripts/validate_config.py /app/config.json
```

## 5. Stack anlegen

In Portainer: **Stacks → Add stack**, Name **`personalnewshost`**, Bauart **Web editor** (Web-Editor), dann diesen Text einfügen:

```yaml
services:
  pnh:
    image: personalnewshost:0.2-<commit>
    restart: unless-stopped
    init: true
    stop_grace_period: 120s
    stop_signal: SIGTERM
    environment:
      PNH_BIND: 0.0.0.0
      PNH_PORT: "8080"
      PNH_TICK_SECONDS: "60"
      # Nur ergänzen, wenn der Wert als Umgebungsvariable des Stacks hinterlegt ist (Abschnitt 6):
      # TELEGRAM_BOT_TOKEN: "${TELEGRAM_BOT_TOKEN}"
      # TELEGRAM_ADMIN_CHAT_ID: "${TELEGRAM_ADMIN_CHAT_ID}"
      # ADMIN_USER: "${ADMIN_USER}"
      # ADMIN_PASSWORD_HASH: "${ADMIN_PASSWORD_HASH}"
    ports:
      - "127.0.0.1:8080:8080"
    volumes:
      - /srv/pnh/config.json:/app/config.json:ro
      - state:/app/state
      - out:/app/out
      - models:/app/models

volumes:
  state:
  out:
  models:
```

Was gegenüber `compose.yaml` fehlt und warum:

- **`build:`** und `image: personalnewshost:local`: Portainer baut nicht (Abschnitt 2); der Tag verweist auf das gebaute Image. Er muss **genau** so lauten wie in Abschnitt 3.
- **`name: personalnewshost`:** Portainer setzt den Projektnamen aus dem Stack-Namen. Der Stack heißt deshalb ebenso; die Volumes heißen damit `personalnewshost_state`, `personalnewshost_out` und `personalnewshost_models` wie im CLI-Betrieb. Ein anderer Stack-Name legt neue, leere Volumes an und sieht wie Datenverlust aus.
- **`env_file`:** Die Objektform (`path`, `required`) verlangt Compose ab v2.24 und eine Datei im Zugriff des Compose-Laufs. In Portainer kommen die Werte aus den Umgebungsvariablen des Stacks (Abschnitt 6).
- **`PNH_TICK_SECONDS` und `PNH_PUBLISH`** aus `compose.yaml` sind hier feste Werte: Ein nicht gesetzter Platzhalter ergibt einen leeren Wert, und mit leerem `PNH_TICK_SECONDS` bricht der Dienst ab. Der Port steht deshalb direkt in `ports:` (Abschnitt 8).
- **`version:`** gehört nicht in den Text; die Angabe ist seit Compose v2 überflüssig.

Portainer zeigt den Stack zusätzlich als Formular an und kann dabei Felder umsortieren; maßgeblich ist der Text im **Web editor**. Meldet die Oberfläche, dass sie den Text nicht als Formular darstellen kann, bleibt es beim Editor.

## 6. Umgebungsvariablen und Zugangsdaten

Im Stack unter **Environment variables** je Zeile Name und Wert eintragen. Portainer legt die Werte in der `.env` des Stacks ab und ersetzt `${…}` im Stack-Text. Nur Variablen eintragen, die tatsächlich einen Wert haben; nicht benötigte `environment:`-Zeilen im Stack-Text löschen statt leer lassen.

- **`PNH_TICK_SECONDS`** ist das Prüfintervall des Dienstes in Sekunden (5 bis 3600, Standard 60). Der Wert steht im Stack-Text, nicht in der Variablenliste.
- **Telegram** (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_ADMIN_CHAT_ID`) ist optional; ohne Token wird nichts gesendet. Einrichtung: [Betrieb und Sicherheit](betrieb-und-sicherheit.md).
- **Admin-Zugang** (`ADMIN_USER`, `ADMIN_PASSWORD_HASH`): Ohne `ADMIN_PASSWORD_HASH` gilt der Standardzugang `admin`/`admin` – **im Container startet die Verwaltung damit nicht**, weil sie TLS spricht und eigene Zugangsdaten verlangt; `status` zeigt unter `admin.status` `unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; ADMIN_PASSWORD_HASH setzen`. Ein leerer oder ungültiger Wert führt dagegen zu `Verwaltung nicht gestartet: …` im Log und `disabled` im Status. Setzen Sie den Hash rechtzeitig; Regeln, Anmeldung und Sitzung stehen in [Verwaltung und Zugangsdaten](verwaltung.md). Der Verwaltungslistener liegt im Container auf `127.0.0.1:8444` und ist im Stack **nicht** veröffentlicht; erreichbar ist er derzeit nicht, weil dem Image `openssl` fehlt (Abschnitt 7).

Hash erzeugen (das Passwort wird verdeckt abgefragt, ausgegeben wird nur der Argon2id-Hash):

```bash
docker run --rm -it personalnewshost:0.2-<commit> python3 /app/scripts/admin_hash.py
```

**Der `$`-Zeichen wegen – zwei Wege, nicht derselbe:**

- **Docker CLI mit `.env` auf dem Host:** Wert in **einfache Anführungszeichen** setzen, damit die `$` erhalten bleiben: `ADMIN_PASSWORD_HASH='$argon2id$…'` (so in [Betrieb mit Docker CLI](docker-cli.md), Abschnitt 4).
- **Portainer:** Wert in der Variablenliste **ohne** Anführungszeichen eintragen; Anführungszeichen werden sonst Teil des Werts und der Hash ist ungültig. Compose ersetzt `${ADMIN_PASSWORD_HASH}` durch den gespeicherten Wert und deutet `$` darin nicht erneut. **Nicht live geprüft:** ob Portainer den Wert unverändert weitergibt, prüft die Abnahme (Abschnitt 18); der Prüfbefehl aus [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 5, zeigt in der Console vorher, was der Prozess sieht (nur „Hash gültig“ samt Benutzer, nie den Wert).

Ein gesetzter, aber leerer `ADMIN_USER` oder `ADMIN_PASSWORD_HASH` ist ein Konfigurationsfehler: Der Container startet weiter, die Verwaltung bleibt zu, und im Protokoll steht `Verwaltung nicht gestartet: …`. Ein ungültiger Hash führt zum selben Verhalten. Deshalb keine leeren Platzhalter anlegen.

Umgebungsvariablen sind kein verschlüsselter Tresor: Wer Portainer bedienen darf, sieht sie. Zugang zur Stack-Verwaltung beschränken; `.env`-Dateien und Portainer-Daten gehören auf geschützte Medien.

## 7. Starten und prüfen

**Deploy the stack** (Stack bereitstellen). Danach:

- **Container-Liste:** Portainer zeigt den Container des Stacks mit dem Namen `<Stack>_<Dienst>_<Nummer>`, hier `personalnewshost_pnh_1`. Die Schreibweise aus dieser Liste gilt für alle Befehle unten (Abschnitt 14, 15). Der Zustand steht samt Health-Spalte (`healthy`) daneben. Der Healthcheck stammt aus dem Image und prüft, ob der Dienst seinen Zustand regelmäßig schreibt; die Startphase ist 120 s lang kulant.
- **Logs:** Container → **Logs** (`docker logs personalnewshost_pnh_1`). Ein unterbrochener Produktionslauf wird beim nächsten Start vorgemerkt und wiederholt.
- **Console:** Container → **Console**, Befehl `/bin/sh`, dann `python3 scripts/service.py status`. Das zeigt Scheduler, HTTP-Status, Verwaltungsstatus, laufende und unterbrochene Aufträge.
- **Vom Host aus:**

  ```bash
  docker ps --filter name=personalnewshost
  docker inspect --format '{{.State.Health.Status}}' personalnewshost_pnh_1
  curl -I http://127.0.0.1:8080/   # antwortet erst nach dem Container-Folgeauftrag
  ```

Die lokale Auslieferung ist unter `http://127.0.0.1:8080/` erreichbar; die erste Seite entsteht erst mit der ersten Sendung. Bis dahin bleibt der Dienst gesund.

**Ausgeliefert wird im Stack derzeit nichts.** Seit Q20 (#63 Teil B) spricht der Dienst ausschließlich HTTPS und braucht dafür `openssl`; das Image installiert es nicht, der Stack veröffentlicht weiterhin nur `8080` und setzt kein `PNH_ALLOW_PUBLIC_BIND`. Der Container läuft, der Healthcheck bleibt `healthy`, der Scheduler produziert – die Auslieferung bleibt aber zu, und `curl -I http://127.0.0.1:8080/` antwortet nicht. In der Console nennt `python3 scripts/service.py status` den Grund unter `http.status` (`unavailable: TLS: …` bzw. `Bindung an 0.0.0.0 nur mit allow_public_bind`), unter `admin.status` dasselbe für die Verwaltung. Die Lücke schließt ein Folgeauftrag für `Dockerfile` und `compose.yaml` (`openssl`, unprivilegierter HTTPS-Port, Portfreigaben, Erlaubnisse, `ADMIN_PASSWORD_HASH` zwingend); Einzelheiten in [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 11, und die nötigen Einstellungen samt Zertifikatsvolume in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitt 12.

## 8. Ports, Netz und Verwaltungszugang

- **Auslieferung:** Standard ist `127.0.0.1:8080:8080`, also nur auf dem Docker-Host erreichbar. Für ein anderes Netz im Stack-Text auf `0.0.0.0:8080:8080` ändern und den Stack aktualisieren. Port nur in einem vertrauenswürdigen Netz und nur mit passender Firewall öffnen.
- **Verwaltung:** Der Dienst führt einen zweiten Listener auf `127.0.0.1:8444` **innerhalb** des Containers, immer mit TLS und nur nach Anmeldung. Er ist im Stack bewusst nicht veröffentlicht und derzeit auch nicht erreichbar, weil das Image kein `openssl` hat (Abschnitt 7). Regeln für Ports, Bind-Adressen und Erlaubnisse sowie Anmeldung und Sitzung: [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitte 6 bis 9.
- **Ohne TLS** gehört die Instanz nicht ins offene Internet. Ein vorgeschalteter Reverse Proxy mit TLS ist nicht Teil dieser Anleitung (Abschnitt 17).
- **Adressen im Zielbild:** `https://HOST` für die Nachrichten, `https://HOST:8444` für die Verwaltung. Host-Port (in `ports:`) und Container-Port (im Dienst) sind verschieden; `PNH_TLS_HOSTS` muss den Namen enthalten, den der Browser aufruft. Ableitung und Beispiele in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitte 1 bis 4.

## 9. Daten, Volumes und Dateirechte

| Einbindung | Typ | Inhalt | Lebensdauer |
| --- | --- | --- | --- |
| `/srv/pnh/config.json` | Bind, nur lesend | Konfiguration vom Host | bleibt beim Entfernen des Stacks |
| `personalnewshost_state` | benanntes Volume | Jobzustand, Verbrauchszähler, Protokolle | bleibt bei Stopp und Neuerstellung; erst ausdrückliches Löschen entfernt sie |
| `personalnewshost_out` | benanntes Volume | Produktionen, öffentliche Dateien, Lieferpakete | wie `state` |
| `personalnewshost_models` | benanntes Volume | Sprachmodelle | wie `state` |

- Die Volumes stehen in Portainer unter **Volumes**; in neueren Fassungen lässt sich ihr Inhalt im **Volume browser** ansehen. Für das Herausholen von Dateien ist `docker cp` (Abschnitt 10) der verlässliche Weg.
- Das Image läuft als unprivilegierter Benutzer mit fester **UID/GID 10001** (`pnh`). Neue benannte Volumes übernehmen die Rechte aus dem Image und sind sofort beschreibbar. **Bind-Mounts vom Host** müssen vorbereitet werden (`sudo install -d -o 10001 -g 10001 …`). Ohne diese Vorbereitung schreibt der Container nicht und meldet einen Rechtefehler.
- **Stack-Namen nicht ändern.** Er bestimmt die Volume-Namen; ein neuer Name legt neue, leere Volumes an.

## 10. Lieferpaket und dauerhaftes Archiv

Die Sendung wird auch dann veröffentlicht, wenn keine dauerhafte Ablage eingerichtet ist. Dann steht sie im Archivindex als `archive_pending`, und im Protokoll erscheint eine `ALARM`-Zeile. Die Produktion schreibt ein Lieferpaket nach `out/delivery/<titel>-<datum>-<uhrzeit>/` mit Video, Transkript, Untertiteln, `manifest.json` und `SHA256SUMS` – im Volume `personalnewshost_out`.

Lieferpaket vom Host holen und auf dem Betreiber-Rechner ablegen:

```bash
docker cp personalnewshost_pnh_1:/app/out/delivery ./lieferpakete
PNH_ARCHIVE_PATH=/srv/pnh-archiv python3 scripts/archive_store.py deliver ./lieferpakete/delivery/<paket-ordner>
```

`deliver` braucht nur Python 3 ohne Zusatzpakete sowie einen Archivpfad aus `config.json` (`archive.path`) oder der Umgebungsvariable `PNH_ARCHIVE_PATH`. Es prüft jede Datei gegen `SHA256SUMS`; nur bei Übereinstimmung wird abgelegt. Einzelheiten und die Ablagestruktur: [Archiv](archiv.md). Lieferpakete sind kein Ersatz für eine Sicherung.

**Archiv am Docker-Host (optional):** Im Stack-Text je eine Zeile in die bestehenden Blöcke `environment:` und `volumes:` ergänzen – `compose.override.yaml` gibt es in Portainer nicht:

```yaml
      PNH_ARCHIVE_PATH: /app/archive
```

```yaml
      - /srv/pnh-archiv:/app/archive
```

Den Hostordner vorher mit `sudo install -d -o 10001 -g 10001 /srv/pnh-archiv` anlegen und den Stack aktualisieren. Mit gesetztem Archivpfad schreibt der Dienst direkt in dieses Verzeichnis, und `scripts/backup.py` kann das Archiv mitsichern. Ein Archivvolume in `compose.yaml` selbst ist derzeit nicht enthalten; ob es dazukommt, ist ein eigener kleiner Auftrag.

## 11. Start nach einem Neustart des Hosts

`restart: unless-stopped` sorgt dafür, dass der Container nach einem Neustart des Docker-Dienstes wieder läuft – außer er wurde vorher von Hand gestoppt (Stack **Stop**). Damit Docker selbst beim Booten startet:

```bash
sudo systemctl enable --now docker
```

Laufende Container brauchen Portainer nicht, um weiterzulaufen; Portainer braucht aber eine eigene Neustartregel (`--restart=always` bzw. `unless-stopped` seines eigenen Containers), sonst lässt sich der Stack nach einem Neustart nicht mehr bedienen. Nach einem Neustart prüfen: Container-Liste, **Logs** der letzten Minuten und den Status in der Console (`python3 scripts/service.py status`).

Der Dienst wartet beim Beenden bis 90 s auf laufende Produktionsläufe und beendet sie danach selbst; Docker lässt ihm dafür 120 s (`stop_grace_period`).

## 12. Update

Ein Update tauscht die Software, nicht die Daten. Volumes bleiben erhalten; `config.json` liegt auf dem Host und wird von der Stack-Aktualisierung nicht angefasst.

1. **Auf dem Host bauen** (Abschnitt 3), vorher das laufende Image als Rollback-Punkt markieren:

   ```bash
   cd "$HOME/pnh-quellen"
   docker image tag personalnewshost:0.2-<alter-commit> personalnewshost:vorher
   git pull --ff-only
   cat VERSION
   docker build -t personalnewshost:0.2-<neuer-commit> .
   ```

2. **In Portainer** den Stack öffnen, im **Editor** den Tag in `image:` austauschen und **Update the stack** ausführen.
   - **„Re-pull image“ bleibt aus.** Das Image ist lokal gebaut und liegt nicht in einer Registry; ein Pull endet mit `pull access denied` (nicht live geprüft, siehe Abnahme).
   - Der Container wird dabei neu erstellt; die Volumes bleiben.
3. **Prüfen:** Container-Liste `healthy`, **Logs**, in der Console `python3 scripts/service.py status`.

**Nicht während einer Sendung aktualisieren.** Updates zwischen den Sendungen ausführen (7:05, 12:05 und 20:05 Uhr Europe/Vienna); ein unterbrochener Lauf wird beim nächsten Start wiederholt, die Sendung selbst ist dann aber verspätet.

**Konfiguration nachziehen:** Bringt die neue Version Schlüssel in `config.example.json`, die eigene `config.json` von Hand ergänzen (Datei bleibt auf dem Host) und den Container neu starten. Danach im Container prüfen:

```bash
docker run --rm -v /srv/pnh/config.json:/app/config.json:ro \
  personalnewshost:0.2-<neuer-commit> python3 scripts/validate_config.py /app/config.json
```

Ohne Sicherung kein Update; der allgemeine Ablauf steht in [Betrieb und Sicherheit](betrieb-und-sicherheit.md).

## 13. Rollback

```bash
docker image tag personalnewshost:vorher personalnewshost:0.2-<alter-commit>
```

Danach im Stack-Editor den alten Tag eintragen und **Update the stack** ausführen, „Re-pull image“ dabei aus. Verbrauchszähler, Jobzustand und Archiv bleiben auf dem aktuellen Stand; nur die Software geht zurück. Sollen auch die Daten zurück, siehe Abschnitt 14.

## 14. Sicherung und Wiederherstellung

`scripts/backup.py` sichert `config.json`, Verbrauchszähler, Jobzustand und das Videoarchiv in eine Datei außerhalb des Repositorys. Es braucht einen konfigurierten Archivpfad (Abschnitt 10); ohne Archiv bricht es bewusst ab, damit keine Sicherung ohne Archiv entsteht. Portainer hat keinen `compose run`; die Sicherung läuft als eigener Container mit denselben Volumes.

**Sicherung:**

```bash
docker stop personalnewshost_pnh_1
docker run --rm \
  -v personalnewshost_state:/app/state \
  -v personalnewshost_out:/app/out \
  -v /srv/pnh/config.json:/app/config.json:ro \
  -v /srv/pnh-archiv:/app/archive \
  -v /srv/pnh-sicherungen:/sicherungen \
  -e PNH_ARCHIVE_PATH=/app/archive \
  personalnewshost:0.2-<commit> \
  python3 /app/scripts/backup.py sichern --ziel /sicherungen
docker start personalnewshost_pnh_1
```

Die Sicherung liegt danach als `/srv/pnh-sicherungen/autonewshost-sicherung-<Zeit>.tar.gz` auf dem Host, mit `manifest.json` und Prüfsummen je Datei. Sie gehört dem Containerbenutzer 10001 und hat die Dateirechte `600`; auf dem Host lesen Sie sie mit `sudo`. Sie enthält die Konfiguration und gehört deshalb auf geschützte Medien. `state` und `out` werden dabei nur gelesen; für einen konsistenten Stand ist der Container vorher gestoppt.

**Wiederherstellung:** Zuerst nur den Plan ansehen, dann ausführen.

```bash
docker stop personalnewshost_pnh_1
docker run --rm -v /srv/pnh-sicherungen:/sicherungen -v personalnewshost_state:/app/state \
  -v personalnewshost_out:/app/out -v /srv/pnh-archiv:/app/archive \
  -e PNH_ARCHIVE_PATH=/app/archive personalnewshost:0.2-<commit> \
  python3 /app/scripts/backup.py wiederherstellen /sicherungen/<sicherung>.tar.gz
docker run --rm -v /srv/pnh-sicherungen:/sicherungen -v personalnewshost_state:/app/state \
  -v personalnewshost_out:/app/out -v /srv/pnh-archiv:/app/archive \
  -e PNH_ARCHIVE_PATH=/app/archive personalnewshost:0.2-<commit> \
  python3 /app/scripts/backup.py wiederherstellen /sicherungen/<sicherung>.tar.gz \
  --nur verbrauch --nur zustand --nur archiv --ausfuehren --ersetzen
docker start personalnewshost_pnh_1
```

`config.json` wird **nicht** aus dem Container zurückgeschrieben: Die Datei liegt auf dem Host. Holen Sie sie direkt aus der Sicherung:

```bash
sudo tar -xzf /srv/pnh-sicherungen/<sicherung>.tar.gz -O config.json > /tmp/config.json.neu
sudo install -m 644 -o 10001 -g 10001 /tmp/config.json.neu /srv/pnh/config.json
```

Vorhandene Dateien werden nur mit `--ersetzen` ersetzt und bleiben als `*.vor-wiederherstellung-<Zeit>` liegen. Ohne Archiv (Abschnitt 10) gibt es keine `backup.py`-Sicherung; dann sichern Sie die Konfiguration auf dem Host und legen die Lieferpakete beiseite.

## 15. Anhalten, Entfernen und Datenlöschung

- **Anhalten und Starten:** Stack **Stop** und **Start** in Portainer, oder `docker stop personalnewshost_pnh_1` und `docker start personalnewshost_pnh_1`. Der Container bleibt dabei bestehen.
- **Stack entfernen (Delete this stack):** Entfernt Container und Netz des Stacks. Die benannten Volumes `personalnewshost_state`, `personalnewshost_out` und `personalnewshost_models` bleiben in der Regel erhalten; prüfen Sie beim Entfernen die angebotenen Optionen und im Zweifel die Liste unter **Volumes** (in der Abnahme zu bestätigen). `config.json`, `.env`-Dateien und eigene Lieferpakete auf dem Host werden nie automatisch gelöscht.
- **Datenlöschung** ist ein eigener, ausdrücklicher Schritt: die drei Volumes unter **Volumes** entfernen (oder `docker volume rm personalnewshost_state personalnewshost_out personalnewshost_models`). Ein Archiv in einem Hostordner (Abschnitt 10) bleibt dabei unberührt.
- Archivierte Videos werden nie automatisch gelöscht, siehe [Archiv](archiv.md).

## 16. Fehlerbehebung

- **Stack bricht mit „image not found“ oder „No such image“ ab:** Das Image fehlt auf diesem Docker-Host. Abschnitt 3 auf demselben Host ausführen; der Tag im Stack muss genau passen. Portainer baut nicht.
- **„pull access denied“ beim Aktualisieren:** „Re-pull image“ ist eingeschaltet. Ausschalten; das Image ist lokal.
- **Container startet nicht:** **Logs** lesen. Häufig ist `config.json` ungültig oder für UID 10001 nicht lesbar.
- **Rechtefehler bei einem Bind-Mount:** Hostordner mit `sudo install -d -o 10001 -g 10001 <ordner>` vorbereiten.
- **`unhealthy`:** Der Dienst schreibt seinen Zustand nicht mehr regelmäßig. In der Console `python3 scripts/service.py status` zeigt Scheduler, HTTP-Status und Fehler.
- **Daten „verschwunden“ nach einer Änderung:** Meist wurde der Stack umbenannt oder mit einem anderen Namen neu angelegt; die alten Volumes liegen unter dem alten Namen weiter. Stack-Namen unverändert lassen (Abschnitt 9).
- **Verwaltung bleibt zu:** Fehlt `ADMIN_PASSWORD_HASH`, verweigert der Listener den Standardzugang über TLS; `admin.status` zeigt `unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; …`. Ist der Wert leer, ungültig oder durch falsches Quoting verkürzt, steht im Log `Verwaltung nicht gestartet: …` und `admin.status` ist `disabled` (Abschnitt 6). Der Sendebetrieb läuft weiter. Steht dort ein TLS-Fehler, fehlt `openssl` im Image (Abschnitt 7). Regeln und Prüfbefehl: [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitte 2, 4 und 5.
- **Port belegt:** Im Stack-Text die Hostseite des Ports ändern und den Stack aktualisieren.
- **Keine Seite nach dem Start:** Vor der ersten Sendung existiert kein `out/public`. Die Startseite entsteht mit dem ersten Produktionslauf.
- **`archive_pending` im Archivindex:** Kein Archivpfad erreichbar. Lieferpaket holen und auf dem Betreiber-Rechner ablegen (Abschnitt 10).

## 17. Nicht Teil dieser Anleitung

Registry-Betrieb und automatisches Ziehen von Images, ein echtes TLS-Zertifikat statt des selbstsignierten (die Installation mit HTTPS und Zugriffstests ist #64), ein vorgeschalteter Reverse Proxy, Docker Swarm und Portainer Business Edition. Für diese Themen gelten die jeweiligen Aufträge. Der Container-Folgeauftrag aus Abschnitt 7 (openssl im Image, Portfreigaben, Erlaubnisse) gehört ebenfalls nicht zu dieser Anleitung.

## 18. Abnahme bei Peter (nicht live geprüft)

Diese Schritte sind die Abnahme für #57. Sie sind **nicht live geprüft** und werden auf einem frischen Docker-Host mit Portainer durchgeführt:

- [ ] Verwendete Fassungen notieren: `docker version`, Portainer-Fassung (in der Oberfläche unter „About“ bzw. in der Fußzeile), Commit des Checkouts.
- [ ] Abschnitt 3: `docker build` läuft auf einem frischen Checkout durch; `personalnewshost:0.2-<commit>` erscheint in `docker image ls`.
- [ ] Abschnitt 5: Der Stack lässt sich mit dem Text **ohne Änderung am Anwendungscode** bereitstellen (Abnahmekriterium aus #57).
- [ ] Der Container ist `healthy`; Status und Logs sind in Portainer nachvollziehbar. **Auslieferung:** nach dem Container-Folgeauftrag (Abschnitt 7) antwortet die veröffentlichte HTTPS-Adresse nach der ersten Sendung; bis dahin nennt `http.status` in der Console den Grund.
- [ ] Der Stack übernimmt absolute Hostpfade für `config.json`; ein relativer Pfad schlägt nachweislich fehl (Verständnis der Pfadregel).
- [ ] **Verwaltung, Übergabe des Hashs:** `ADMIN_USER` und `ADMIN_PASSWORD_HASH` aus der Variablenliste kommen unverändert im Container an (Hash mit `$` prüfen, Prüfbefehl in [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 5), ein leerer Wert führt zur geschlossenen Verwaltung mit Protokollzeile.
- [ ] **Verwaltung, erfolgreich** (nach dem Container-Folgeauftrag): Anmeldung über die Verwaltungsadresse gelingt mit genau diesem Passwort; die Konfigurationsseite erscheint.
- [ ] **Verwaltung, abgewiesen** (nach dem Container-Folgeauftrag): falsches Passwort → `401`; `GET /admin/api/config` ohne Anmeldung → `401`; fremder `Origin` → `403`.
- [ ] Stack **Stop**/**Start**, Host-Neustart und **Update the stack** erhalten Daten und Konfiguration; ein Update mit ausgeschaltetem „Re-pull“ funktioniert, mit eingeschaltetem scheitert es erwartungsgemäß.
- [ ] Rollback nach Abschnitt 13 bringt die vorherige Fassung zurück, ohne Daten zu verlieren.
- [ ] Sicherung nach Abschnitt 14 entsteht auf dem Host; Wiederherstellung stellt Verbrauchszähler, Jobzustand und Archiv wieder her, `config.json` kommt aus der Sicherung auf dem Host.
- [ ] Entfernen des Stacks: Volumes bleiben erhalten (oder werden nur nach ausdrücklicher Wahl gelöscht) – Verhalten notieren und diese Anleitung bei Abweichung nachziehen.
- [ ] **HTTPS** (nach dem Container-Folgeauftrag): Abnahmeliste in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitt 13 – beide Ports im Stack, Zertifikat im Volume `state` mit gleichem Fingerabdruck nach **Recreate**, Browserwarnung mit passendem Fingerabdruck.
