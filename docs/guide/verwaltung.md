# Verwaltung und Zugangsdaten

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Diese Seite beschreibt den Zugang zur Verwaltung (Konfigurationsseite und Konfig-API) so, wie er im Code von `main` steht: `scripts/admin_auth.py` (Zugangsdaten), `scripts/admin_hash.py` (Hash erzeugen), `scripts/admin_server.py` (Anmeldung, Sitzung, CSRF, Listener) und `scripts/service.py` (Betrieb, Ports, TLS). Grundlage sind die Aufträge Q10, Q14, Q16, Q20, Q21 und Q22; die Anleitungen der Betriebswege stehen in [Dienstbetrieb unter Linux](dienst.md), [Betrieb mit Docker CLI](docker-cli.md) und [Betrieb mit Portainer](docker-portainer.md).

**Stand der Prüfung:** Alles hier ist gegen Code und Tests auf `main` geprüft, dazu ein Probelauf des Dienstes auf Loopback mit selbstsigniertem Zertifikat (Anmeldung, abgewiesener Zugriff, CSRF, Abmelden, Sitzungsende nach Neustart). **Nicht live geprüft** sind Container- und Portainer-Betrieb (kein Docker-Daemon in der Sandbox) und die Abnahme am echten Gerät; die Abnahmeliste steht in Abschnitt 12.

## 1. Was die Verwaltung ist

Der Dienst hat zwei getrennte HTTPS-Listener:

- **Öffentliche Ausgabe** (`service.public`): liefert nur `out/public` aus – die Seiten, die Zuschauer sehen. Sie enthält **keine** Verwaltungsseite und keine Konfigurationsdatei.
- **Verwaltung** (`service.admin`): Konfigurationsseite und Konfig-API, immer hinter der Anmeldung.

Beide Listener sprechen ausschließlich HTTPS. Einen unverschlüsselten Ersatz gibt es nicht; fehlt ein gültiges Zertifikat, bleibt der Port zu und `python3 scripts/service.py status` nennt unter `http.status` bzw. `admin.status` den Grund.

Die Verwaltungsseite liegt in `admin/settings.html`, also außerhalb von `docs/`. Die öffentliche Ausgabe (GitHub Pages, Vorschau) enthält deshalb weder die Seite noch eine `config.json`; das prüft `tests/test_admin_server.py` (`PublicOutputTests`).

| Route | Methode | Zugang | Zweck |
| --- | --- | --- | --- |
| `/`, `/settings.html`, `/admin/`, `/admin/settings.html` | GET | ohne Sitzung die Anmeldeseite, mit Sitzung die Konfigurationsseite | Einstieg |
| `/admin/api/login` | POST | offen (JSON, Ursprungsprüfung) | Anmelden |
| `/admin/api/session` | GET | Sitzung | Benutzer, CSRF-Token, `default_password`, `expires_in` |
| `/admin/api/logout` | POST | Sitzung **und** CSRF | Abmelden |
| `/admin/api/config` | GET, PUT | Sitzung; PUT zusätzlich CSRF | Konfiguration lesen und schreiben |
| `/config.json` | GET | Sitzung | dieselbe Konfiguration für die Seite |
| Begleitdateien (`feed-picker.js`, `feed-picker.css`, `i18n.js`, `provider-research.json`, `assets/…`) | GET | Sitzung | nur diese Namen, ohne `..` und ohne Symlinks |

Beim Speichern prüft der Dienst die Konfiguration gegen `config.schema.json` (`scripts/validate_config.py`) und ersetzt `config.json` atomar; bei einem Fehler bleibt die Datei unverändert. Alle Antworten tragen `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` und eine enge Content-Security-Policy.

## 2. Die beiden Zugangsvariablen

| Variable | Bedeutung | Standard |
| --- | --- | --- |
| `ADMIN_USER` | Benutzername der Verwaltung | `admin` |
| `ADMIN_PASSWORD_HASH` | Argon2id-Hash im PHC-Format (`$argon2id$v=19$m=65536,t=3,p=4$…`) | nicht gesetzt |

Regeln aus `scripts/admin_auth.py`:

- **Ohne `ADMIN_PASSWORD_HASH`** gilt der Standardzugang `admin`/`admin`. Er ist eine Produktvorgabe, kein Betriebszustand: Die API meldet ihn in der Sitzung als `default_password: true`, und `python3 scripts/admin_server.py` warnt beim Start auf der Fehlerausgabe.
- **Der Standardzugang ist nur am Loopback ohne TLS zulässig.** Über den Dienst – der immer TLS spricht – startet die Verwaltung ohne eigenen Hash **gar nicht**; `status` zeigt unter `admin.status` dann `unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; ADMIN_PASSWORD_HASH setzen`. Ein Testhandbetrieb ohne TLS ist `python3 scripts/admin_server.py --port 8444`; er warnt beim Start mit `Achtung: Standardzugang admin/admin aktiv; ADMIN_PASSWORD_HASH setzen.`
- **Ein gesetzter, aber leerer Wert ist ein Konfigurationsfehler** (`ADMIN_USER ist gesetzt, aber leer` bzw. `ADMIN_PASSWORD_HASH ist gesetzt, aber leer`). Deshalb in `.env` und in Stacks nur auskommentierte Platzhalter anlegen, nie leere Zeilen.
- **Ein ungültiger Hash ist ein Konfigurationsfehler**, ohne Rückfall auf `admin`/`admin`. Gültig ist nur Argon2id im PHC-Format mit `v=19` und lesbaren Parametern; fremde Hashes (bcrypt, `$argon2i`, abgeschnittene Zeichenketten) werden abgewiesen.
- **Fehlermeldungen nennen die Variable, nie den Wert.** Hash und Passwort werden weder ausgegeben noch geloggt; die Repräsentation der Zugangsdaten verbirgt den Hash.
- **Neue Passwörter brauchen mindestens 8 Zeichen.** `scripts/admin_hash.py` lehnt kürzere und leere Eingaben ab (`Fehler: Passwort ist kürzer als 8 Zeichen.`). Der Standard `admin` ist davon ausgenommen, weil er nicht über dieses Skript entsteht.

Der Hash ist ein Geheimnis wie ein Passwort: abgelegt in einer lokalen Laufzeitdatei (Umgebungsdatei des Dienstes, `.env` für Compose, Stack-Variablen) mit Rechten `600`, nie im Repository, nie in Issues, PRs oder Chats.

## 3. Hash erzeugen

`scripts/admin_hash.py` liest das Passwort **ohne Kommandozeilenargument** – verdeckt am Terminal (zweimal zur Kontrolle) oder, wenn keine Eingabe angeschlossen ist, aus der ersten Zeile der Standardeingabe. Ausgegeben wird nur der Hash; Hinweise gehen auf die Fehlerausgabe.

**Repository-Installation (Linux):**

```bash
.venv-pnh/bin/python scripts/admin_hash.py
```

Ohne Terminal, etwa in einem Skript:

```bash
printf '%s\n' "$PASSWORT" | .venv-pnh/bin/python scripts/admin_hash.py
```

Das Passwort steht dabei nicht in der Prozessliste, wohl aber in der Shell-Variablen; auf einem gemeinsam genutzten Rechner ist die verdeckte Eingabe der bessere Weg.

**Docker CLI** (aus dem Projektordner mit `compose.yaml`):

```bash
docker compose run --rm pnh python3 /app/scripts/admin_hash.py
```

`docker compose run` vergibt ein Terminal, die verdeckte Abfrage funktioniert also. Ohne Terminal geht es über die Standardeingabe:

```bash
docker compose run --rm -T pnh sh -c 'python3 /app/scripts/admin_hash.py' <<< "$PASSWORT"
```

**Portainer:** Container → **Console**, Befehl `/bin/sh`, dann `python3 scripts/admin_hash.py`. Die Console muss interaktiv sein, sonst wie oben über die Standardeingabe. Der Container braucht dafür nur das Paket `argon2-cffi` aus `requirements.txt`; ein laufender Dienst ist nicht nötig, es entsteht ein eigener kurzlebiger Container (CLI) bzw. eine Sitzung in der Console (Portainer).

Den erzeugten Hash notieren bzw. direkt in die Laufzeitdatei übernehmen; das Passwort selbst wird nirgends gespeichert.

## 4. Das Dollarzeichen: jeder Übergabeweg hat seine eigene Regel

Der PHC-Hash enthält mehrere `$` (`$argon2id$v=19$m=65536,t=3,p=4$…`). Shell und Compose lesen `$name` als Variable. Wird der Hash an einer solchen Stelle ungeschützt eingesetzt, verschwinden Teile davon, und der Dienst meldet `ADMIN_PASSWORD_HASH ist kein gültiger Argon2id-Hash im PHC-Format`. Die Wege werden deshalb getrennt behandelt; sie sind **nicht** identisch.

| Weg | Wo der Wert steht | Regel |
| --- | --- | --- |
| Shell, Dienst direkt (Repository) | `export ADMIN_PASSWORD_HASH='…'` in der Shell oder `EnvironmentFile=` einer systemd-Unit | **einfache Anführungszeichen**; ohne sie ersetzt die Shell `$argon2id`, `$v`, `$m`, `$p` durch leere Werte. `start.sh` liest **keine** `.env`-Datei – die Variablen müssen in der Umgebung stehen |
| `.env` neben `compose.yaml` (Compose) | `ADMIN_PASSWORD_HASH='…'` | **einfache Anführungszeichen sind Pflicht**: ohne sie liest Compose `$argon2id`, `$v`, `$m`, `$p` als Variablennamen (aus der Compose-Syntax abgeleitet, **nicht live geprüft**) |
| Compose `environment:` | `ADMIN_PASSWORD_HASH: ${ADMIN_PASSWORD_HASH}` | nur den Variablennamen einsetzen; Compose ersetzt ihn durch den gespeicherten Wert und wertet `$` in diesem Wert nicht erneut aus |
| Docker CLI ohne Datei | `-e ADMIN_PASSWORD_HASH='…'` | einfache Anführungszeichen wie in der Shell |
| Portainer-Stack | Variablenliste des Stacks, Wert **ohne** Anführungszeichen | Anführungszeichen werden sonst Teil des Werts; der Stack-Text verweist nur über `${ADMIN_PASSWORD_HASH}` darauf. **Nicht live geprüft** – die Abnahme (Abschnitt 12) hält fest, ob Portainer den Wert unverändert durchreicht |
| systemd (falls eigene Unit) | `EnvironmentFile=` | systemd führt keine Shell-Auswertung aus, der Wert bleibt wörtlich |

Beispiel für `.env`:

```ini
ADMIN_USER=admin
ADMIN_PASSWORD_HASH='$argon2id$v=19$m=65536,t=3,p=4$…$…'
```

Zwei typische Fehler und ihre Meldung (beide aus dem Code, am Loopback nachgestellt):

- Shell-Expansion, Wert ohne Anführungszeichen: `ADMIN_PASSWORD_HASH ist kein gültiger Argon2id-Hash im PHC-Format`
- Zeile mit leerem Wert: `ADMIN_PASSWORD_HASH ist gesetzt, aber leer`

Im Dienst erscheinen beide als eine Zeile im Protokoll (`Verwaltung nicht gestartet: …`); die öffentliche Ausgabe und der Scheduler laufen weiter, die Verwaltung bleibt zu, und `status` zeigt unter `admin.status` `disabled`. Ein **fehlender** Hash ist etwas anderes: Dann sind die Zugangsdaten ladbar, aber der Listener verweigert den Standardzugang über TLS – `status` zeigt `unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; ADMIN_PASSWORD_HASH setzen`, und im Protokoll steht keine `Verwaltung nicht gestartet`-Zeile.

## 5. Prüfen, dass der Hash unverändert ankommt

Ob der Prozess einen gültigen Hash sieht, lässt sich ohne Login prüfen. Das Skript liest dieselbe Umgebung wie der Dienst und gibt nur die Bewertung aus, nie den Wert:

```bash
.venv-pnh/bin/python - <<'PY'
import sys
sys.path.insert(0, 'scripts')
from admin_auth import AdminConfigError, load_admin_credentials
try:
    c = load_admin_credentials()
except AdminConfigError as e:
    print('FEHLER:', e)
else:
    print('Hash gültig; Benutzer', c.username,
          '| Standardpasswort aktiv' if c.is_default_password else '| eigenes Passwort')
PY
```

Im Container genauso, nur mit `docker compose exec -T pnh python3 - <<'PY'` und `sys.path.insert(0, '/app/scripts')`; in Portainer über die Console.

Da der Hash nur als vollständiges PHC-Muster akzeptiert wird, beweist die Antwort „Hash gültig“ zugleich, dass unterwegs kein `$` verloren gegangen ist. Der zweite Beweis ist die Anmeldung selbst: Nur der unveränderte Hash passt zum Passwort.

Für die Prüfung **ohne Anmeldung** genügen diese Aufrufe (abgewiesener Zugriff):

```bash
curl -k -i https://127.0.0.1:8444/admin/api/config   # 401 {"error": "Bitte anmelden"}
curl -k -i https://127.0.0.1:8444/config.json        # 401 {"error": "Bitte anmelden"}
curl -k -i http://127.0.0.1:8444/                    # keine Antwort: der Listener spricht nur HTTPS
```

`-k` ist bei selbstsignierten Zertifikaten nötig.

## 6. Anmelden

1. Verwaltungsadresse im Browser öffnen: `https://127.0.0.1:8444/` (Standard; Port `PNH_ADMIN_PORT` bzw. `service.admin.port`, Bind `PNH_ADMIN_BIND`).
2. Die Zertifikatswarnung des Browsers bestätigen (selbstsigniertes Zertifikat, siehe Abschnitt 10).
3. Benutzer und Passwort eingeben. Die Seite schickt beides als JSON an `/admin/api/login` und lädt danach die Konfigurationsseite.

Was dabei im Hintergrund passiert:

- Die Sitzung entsteht serverseitig; das Cookie heißt `pnh_admin`, ist `HttpOnly`, `SameSite=Strict`, `Path=/`, `Secure` (weil der Listener TLS spricht) und gilt 8 Stunden (`Max-Age=28800`).
- Gespeichert wird nur ein HMAC-Fingerabdruck der Sitzungskennung mit einem Schlüssel, der bei jedem Start neu entsteht. Ein Neustart entwertet damit alle Sitzungen.
- Jede Anmeldung erneuert die Sitzungskennung und entwertet die bisherige.
- Gezählt werden Fehlversuche je Gegenstelle der TCP-Verbindung: nach **5 Fehlversuchen in 15 Minuten** antwortet der Dienst mit `429` und `Retry-After` (höchstens 60 s); die Seite zeigt „Zu viele Anmeldeversuche; später erneut versuchen.“ Eine erfolgreiche Anmeldung setzt den Zähler zurück. Hinter einem Reverse Proxy ist die Gegenstelle der Proxy, die Grenze gilt dann für alle zusammen.
- Bei falschen Zugangsdaten antwortet der Dienst mit `401` ohne Unterschied, ob Benutzer oder Passwort falsch war; die Seite zeigt „Anmeldung fehlgeschlagen (HTTP 401).“.
- Nur `POST` braucht den passenden `Origin`-Kopf, und der `Host` muss zum Listener passen (Schutz gegen DNS-Rebinding und fremde Formulare). Anfragen mit fremdem Ursprung enden mit `403`.

## 7. Abmelden und Sitzungsende

Die Sitzung endet auf vier Wegen:

| Auslöser | Wirkung |
| --- | --- |
| Abmelden (`POST /admin/api/logout`, mit CSRF-Token) | Sitzung serverseitig gelöscht, Cookie mit `Max-Age=0` verworfen |
| 8 Stunden nach der Anmeldung | Sitzung läuft ab; die nächste Anfrage führt wieder zur Anmeldeseite |
| Neustart des Dienstes oder Neuerstellung des Containers | alle Sitzungen weg (Schlüssel nur im Arbeitsspeicher) |
| Wechsel von `ADMIN_PASSWORD_HASH` oder `ADMIN_USER` mit Neustart | neue Zugangsdaten, alte Sitzungen weg |

Das Schließen des Browsertabs beendet die Sitzung **nicht**; das Cookie gilt bis zu seinem Ablauf. Auf einem gemeinsam genutzten Rechner deshalb abmelden.

Die Konfigurationsseite hat derzeit **keinen Abmelden-Knopf**; das Abmelden läuft über die API. Wer den CSRF-Token aus der Seite (`<meta name="pnh-csrf" …>`) oder aus `GET /admin/api/session` hat, kann die Sitzung so beenden:

```bash
curl -k -s -b cookies -c cookies -o /dev/null -w '%{http_code}\n' \
  -X POST https://127.0.0.1:8444/admin/api/logout \
  -H "X-CSRF-Token: $CSRF" -H 'Origin: https://127.0.0.1:8444'
```

Der Dienst antwortet mit `204`; danach führt jede Anfrage wieder zur Anmeldeseite. `cookies` ist die Cookie-Datei der Sitzung, `CSRF` der Token aus derselben Sitzung. Für die Handprüfung im Browser ist der Weg über diese API die einzige Möglichkeit abzumelden; ein Knopf auf der Seite ist ein eigener Auftrag.

**Ohne Browser anmelden und abmelden** (setzt voraus, dass die Seite noch nicht erreichbar ist oder die Sitzung in einem Skript geprüft wird):

```bash
read -rs -p 'Passwort: ' PW; echo
PW="$PW" python3 -c 'import json,os;print(json.dumps({"username":"admin","password":os.environ["PW"]}))' \
  | curl -k -s -c cookies -o /dev/null -w 'Anmeldung %{http_code}\n' \
      -X POST https://127.0.0.1:8444/admin/api/login \
      -H 'Content-Type: application/json' -H 'Origin: https://127.0.0.1:8444' --data-binary @-
CSRF=$(curl -k -s -b cookies https://127.0.0.1:8444/admin/api/session \
  | python3 -c 'import json,sys;print(json.load(sys.stdin)["csrf"])')
curl -k -s -b cookies -c cookies -o /dev/null -w 'Abmeldung %{http_code}\n' \
  -X POST https://127.0.0.1:8444/admin/api/logout \
  -H "X-CSRF-Token: $CSRF" -H 'Origin: https://127.0.0.1:8444'
```

Das Passwort steht dabei nur in der Shell-Variablen und in der Umgebung des kurzen `python3`-Aufrufs, nie in einer Kommandozeile. Die `Origin`-Kopfzeile ist bei `POST` Pflicht und muss genau zur aufgerufenen Adresse passen.

## 8. Passwort oder Benutzer wechseln

1. Neuen Hash erzeugen (Abschnitt 3).
2. Den Wert in der Laufzeitdatei ersetzen, je nach Betriebsweg: Umgebungsdatei der systemd-Unit oder `export` in der Shell (Repository, `chmod 600` auf die Datei), `.env` neben `compose.yaml` (Docker CLI), Variablenliste des Stacks (Portainer). Leere Zeilen vermeiden.
3. Dienst neu starten, damit der neue Prozess die Umgebung liest:
   - Repository: `./stop.sh && ./start.sh`
   - Docker CLI: `docker compose up -d` (der Container wird neu erstellt)
   - Portainer: **Update the stack**
4. Prüfen: Abschnitt 5 („Hash gültig“), dann anmelden. Alle alten Sitzungen sind mit dem Neustart beendet.
5. Den alten Hash nicht aufbewahren; die Sicherung der Konfiguration enthält ihn ohnehin nicht, weil er nie in `config.json` steht.

Nur den Benutzernamen ändern: identischer Ablauf mit `ADMIN_USER`.

## 9. Ports und Listener

| Einstellung | Umgebungsvariable | Konfiguration | Standard |
| --- | --- | --- | --- |
| Port der öffentlichen Ausgabe | `PNH_PORT` | `service.public.port` | 443 |
| Bind-Adresse der Ausgabe | `PNH_BIND` | `service.public.bind` | `127.0.0.1` |
| Öffentliche Bindung der Ausgabe erlaubt | `PNH_ALLOW_PUBLIC_BIND` | `service.public.allow_public_bind` | nein |
| Port der Verwaltung | `PNH_ADMIN_PORT` | `service.admin.port` | 8444 |
| Bind-Adresse der Verwaltung | `PNH_ADMIN_BIND` | `service.admin.bind` | `127.0.0.1` |
| Öffentliche Bindung der Verwaltung erlaubt | `PNH_ADMIN_ALLOW_PUBLIC_BIND` | `service.admin.allow_public_bind` | nein |

Aufrufargumente (`--port`, `--bind`, `--admin-port`, `--admin-bind`, `--allow-public-bind`, `--admin-allow-public-bind`, `--no-admin`) haben Vorrang vor der Umgebung, diese vor der Konfiguration, diese vor dem Standard. Regeln, die der Dienst beim Start und `scripts/validate_config.py` beim Speichern prüfen:

- Die beiden Ports müssen sich unterscheiden.
- Eine Bind-Adresse außerhalb von Loopback (`127.0.0.1`, `::1`, `localhost`) ist nur mit der jeweiligen Erlaubnis zulässig; sonst bleibt der Listener zu und `status` nennt `Bindung an … nur mit allow_public_bind`.
- Die Verwaltung verlangt an einem TLS-Listener eigene Zugangsdaten (`ADMIN_PASSWORD_HASH`).
- `--no-admin` startet nur die Ausgabe und den Scheduler.

Port 443 ist ein privilegierter Port: Ohne passende Systemeinstellung darf ihn ein normaler Benutzer nicht binden. Für den Repository-Betrieb ist deshalb ein Port ab 1024 (`PNH_PORT=8443`) oder ein Start mit den passenden Rechten nötig; die Varianten, die Adressen und die Prüfung stehen in [HTTPS-Installation und Zugriffstests](https-installation.md), Abschnitte 2 und 3. Im Container ist der interne Port ein unprivilegierter (siehe Abschnitt 11).

Den Zustand beider Listener zeigt `python3 scripts/service.py status` unter `http` und `admin` (Port, Bind-Adresse, `tls`, `status`).

## 10. Zertifikate

- Beim Start prüft der Dienst das Paar aus `PNH_TLS_CERT` / `PNH_TLS_KEY` (Standard `state/tls/server.crt` und `state/tls/server.key`). Fehlen beide, erzeugt `scripts/tls_certs.py` ein selbstsigniertes Zertifikat; vorhandene Dateien werden weiterverwendet, `status` zeigt denselben SHA-256-Fingerabdruck. Fehlt nur eine der beiden Dateien, bricht der Start mit einem Hinweis auf `python3 scripts/tls_certs.py erneuern` ab.
- Namen im Zertifikat: `PNH_TLS_HOSTS` bzw. `service.tls.hosts`, Standard `localhost,127.0.0.1,::1`. Für den Zugriff über einen anderen Rechnernamen oder eine IP-Adresse diesen Namen eintragen – sonst warnt der Browser zusätzlich zur Selbstsignatur.
- Gültigkeit 365 Tage (`PNH_TLS_DAYS`, 1 bis 3650), Ablaufhinweis ab 30 restlichen Tagen (`PNH_TLS_WARN_DAYS`). Der Start warnt, liefert aber weiter aus.
- Dateirechte: Schlüssel `0600`, Zertifikat `0644`, Verzeichnis `0700`; der Zustand nennt nie den Schlüssel, nur Pfad und Fingerabdruck.
- Beide Listener nutzen dasselbe Paar; TLS ab Version 1.2, kein Rückfall auf HTTP.
- Werkzeuge: `python3 scripts/tls_certs.py pruefen` (Zustand, Ablauf, Fingerabdruck), `sicherstellen [--host NAME]… [--tage N]` (erzeugen, wenn nötig), `erneuern [--host NAME]… [--tage N]` (neues Paar; das alte bleibt als `<Name>.vor-erneuerung-<UTC>` liegen und wird bei einem Fehler zurückgestellt).
- Erzeugt wird mit dem Kommandozeilenwerkzeug `openssl`. Fehlt es, meldet der Dienst `HTTPS nicht verfügbar: …` und liefert nichts aus. Beim Repository-Betrieb ist `openssl` auf Ubuntu üblicherweise vorhanden; der Installer `scripts/install_linux.py` prüft es nicht.
- Browser zeigen bei selbstsignierten Zertifikaten eine Warnung. Ein echtes Zertifikat oder ein vorgeschalteter Proxy ist nicht Teil dieser Seite.

Einzelheiten zu Pfaden, Rotation und Zustandsfeldern: [Dienstbetrieb unter Linux](dienst.md), Abschnitt „Zertifikate“. Erzeugen, Vertrauen im Browser, Zugriffstests und Erneuerung Schritt für Schritt: [HTTPS-Installation und Zugriffstests](https-installation.md).

## 11. Die drei Betriebswege im Vergleich

| | Repository (Linux) | Docker CLI | Portainer |
| --- | --- | --- | --- |
| Wo der Hash liegt | Umgebung des Dienstes (Shell-Export, `EnvironmentFile=`); `start.sh` liest keine `.env` | `.env` neben `compose.yaml` | Variablenliste des Stacks |
| Übergabe | Umgebung des Prozesses | `env_file` und `environment` in `compose.yaml` | `${ADMIN_PASSWORD_HASH}` im Stack-Text |
| Anmeldung im Browser | `https://127.0.0.1:8444/` | derzeit nicht erreichbar (siehe unten) | derzeit nicht erreichbar (siehe unten) |
| Anleitung | [Dienstbetrieb unter Linux](dienst.md), [Linux-Installation](linux-installation.md) | [Betrieb mit Docker CLI](docker-cli.md) | [Betrieb mit Portainer](docker-portainer.md) |

**Bekannte Lücke im Containerbetrieb (Stand `main`, nach Q20):** Der Dienst spricht seit Q20 nur noch HTTPS und braucht dafür `openssl`. Das Image installiert `openssl` nicht, `Dockerfile` und `compose.yaml` veröffentlichen weiterhin nur `8080`, setzen kein `PNH_ALLOW_PUBLIC_BIND` und haben keinen zweiten Port für die Verwaltung. Folge im Container: Der Scheduler läuft und produziert, **ausgeliefert wird nichts**, und die Verwaltung ist nicht erreichbar; `status` nennt unter `http.status` und `admin.status` den Grund (`TLS: …` bzw. `Bindung an 0.0.0.0 nur mit allow_public_bind`). Das ist Absicht (kein unverschlüsselter Rückfall), aber noch nicht fertig gebaut: Es fehlt ein Folgeauftrag für `Dockerfile` und `compose.yaml` (`openssl`, `EXPOSE 8443`/`8444`, Portfreigaben, `PNH_ALLOW_PUBLIC_BIND`, `PNH_ADMIN_ALLOW_PUBLIC_BIND`, `ADMIN_PASSWORD_HASH` zwingend). Bis dahin gelten die Container-Anleitungen nur für den Scheduler-Teil; die Abnahmepunkte der Verwaltung sind dort als „nach dem Folgeauftrag“ gekennzeichnet.

## 12. Abnahme (nicht live geprüft)

Die Abnahme für #62 prüft je Betriebsweg einen **erfolgreichen** und einen **abgewiesenen** Zugriff. Sie wird von Peter am jeweiligen Gerät durchgeführt; in der Sandbox lief nur der Loopback-Probelauf des Repository-Betriebs.

**Repository-Installation (Linux):**

- [ ] `ADMIN_PASSWORD_HASH` in der Umgebung des Dienstes gesetzt (Shell-Export oder `EnvironmentFile=` der systemd-Unit, Datei `600`) und mit einfachen Anführungszeichen geschützt.
- [ ] Abschnitt 5: „Hash gültig; Benutzer admin | eigenes Passwort“.
- [ ] `https://127.0.0.1:8444/` zeigt die Anmeldeseite; Anmeldung mit Passwort öffnet die Konfigurationsseite.
- [ ] Falsches Passwort: „Anmeldung fehlgeschlagen (HTTP 401).“, keine Sitzung.
- [ ] `curl -k -i https://127.0.0.1:8444/admin/api/config` → `401`; `curl -k -i https://127.0.0.1:8444/config.json` → `401`.
- [ ] Sechster Fehlversuch in 15 Minuten: `429` mit `Retry-After`.
- [ ] Abmelden (Abschnitt 7) führt wieder zur Anmeldeseite; Neustart des Dienstes entwertet eine offene Sitzung.
- [ ] `status` zeigt `admin.status: ok`. Gegenprobe ohne Hash: `admin.status` wird `unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig; …`. Gegenprobe mit leerem Wert: Protokollzeile `Verwaltung nicht gestartet: ADMIN_PASSWORD_HASH ist gesetzt, aber leer` und `admin.status: disabled`.

**Docker CLI** (nach dem Container-Folgeauftrag, Abschnitt 11):

- [ ] Der Hash kommt unverändert an: Abschnitt 5 im Container meldet „Hash gültig“; die Anmeldung über die veröffentlichte Verwaltungsadresse gelingt mit genau diesem Passwort.
- [ ] Ein `$`-Zeichen geht nicht verloren (Vergleich mit einem absichtlich falsch gequoteten Wert: dort erscheint `kein gültiger Argon2id-Hash im PHC-Format`).
- [ ] Abgewiesen: falsches Passwort → `401`; ohne Anmeldung `GET /config.json` → `401`; Aufruf über `http://` → keine Antwort.

**Portainer** (nach dem Container-Folgeauftrag):

- [ ] Hash in der Variablenliste **ohne** Anführungszeichen; `docker exec … env` bzw. die Console zeigt keinen verkürzten Wert (Prüfung wie oben, ohne Ausgabe des Werts).
- [ ] Anmeldung gelingt mit dem zugehörigen Passwort; falsches Passwort → `401`.
- [ ] Abgewiesen: ohne Anmeldung `GET /admin/api/config` → `401`; `Host`/`Origin` einer fremden Adresse → `403`.
- [ ] Ein leerer Wert in der Variablenliste führt zu einer geschlossenen Verwaltung mit Protokollzeile, nicht zu `admin`/`admin`.

**Deckt der Code bereits ab** (statt Handprüfung, `tests/test_admin_auth.py`, `tests/test_admin_server.py`): Standardzugang `admin`/`admin`; eigener Zugang ersetzt ihn; ungültiger und leerer Hash werden abgewiesen; Hash erscheint in keiner Ausgabe; Anmeldung erneuert die Sitzungskennung; Sitzungsende nach Ablauf und nach Neustart; CSRF-Pflicht für Schreibzugriffe; direkte Konfigurations-URLs ohne Sitzung `401`; Anmeldebegrenzung; Sicherheitsköpfe; Verwaltungsrouten und Begleitdateien auf dem öffentlichen Listener nicht erreichbar; keine Verwaltungsseite und keine `config.json` in der öffentlichen Ausgabe.

## Verwandte Seiten

- [Dienstbetrieb unter Linux](dienst.md): Listener, Zustand, Logrotation, Zertifikate
- [Konfiguration und Datenschutz](konfiguration.md): `config.json`, Abschnitt `service`
- [Betrieb mit Docker CLI](docker-cli.md) und [Betrieb mit Portainer](docker-portainer.md)
- [Betrieb, Telegram und Sicherheit](betrieb-und-sicherheit.md): Sicherung, Update, Rollback
