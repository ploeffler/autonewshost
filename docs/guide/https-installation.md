# HTTPS-Installation und Zugriffstests

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Diese Seite beschreibt, wie autonewshost über HTTPS erreichbar wird: die beiden Ports, das Zertifikat mit seinen Namen, die Dateirechte, die Prüfung mit einem Client, der das Zertifikat ausdrücklich vertraut, die Browserwarnung bei selbstsignierten Zertifikaten, die Erneuerung und die Sicherung. Grundlage sind `scripts/service.py` (Listener, Zustand), `scripts/tls_certs.py` (Zertifikat), `scripts/local_runtime.py` (`public_server`) und `scripts/admin_server.py` (Verwaltung); Aufträge Q16, Q17, Q20 und Q18 (#63, #62, #64).

Für den Zugang selbst (Hash, Anmeldung, Sitzung, CSRF) gilt [Verwaltung und Zugangsdaten](verwaltung.md); für den Dienst, seine Skripte und den Zustand [Dienstbetrieb unter Linux](dienst.md); für die Betriebswege [Betrieb mit Docker CLI](docker-cli.md) und [Betrieb mit Portainer](docker-portainer.md).

**Stand der Prüfung:** Alles hier ist gegen Code und Tests auf `main` geprüft, dazu ein Probelauf des Dienstes auf Loopback mit selbstsigniertem Zertifikat: `curl --cacert` liefert `200`, ein fremder Hostname wird abgewiesen, unverschlüsselte Anfragen werden zurückgesetzt, eine Verwaltungsroute ohne Sitzung antwortet `401`. **Nicht live geprüft** sind Container- und Portainer-Betrieb (kein Docker-Daemon in der Sandbox), Bindung an Port 443 als normaler Benutzer und die Abnahme im Browser; die Abnahmeliste steht in Abschnitt 13.

## 1. Zwei Listener, kein unverschlüsselter Ersatz

Der Dienst hat zwei getrennte Listener, beide ausschließlich HTTPS:

| Listener | Konfiguration | Umgebungsvariable | Standard |
| --- | --- | --- | --- |
| Öffentliche Ausgabe (Nachrichtenseite) | `service.public.port` | `PNH_PORT` | 443 |
| Verwaltung (Konfigurationsseite und Konfig-API) | `service.admin.port` | `PNH_ADMIN_PORT` | 8444 |

Beide Bind-Adressen stehen standardmäßig auf `127.0.0.1` und sind nur mit `service.public.allow_public_bind` bzw. `service.admin.allow_public_bind` (Umgebung: `PNH_ALLOW_PUBLIC_BIND`, `PNH_ADMIN_ALLOW_PUBLIC_BIND`) außerhalb von Loopback erlaubt. Die Ports müssen sich unterscheiden; `scripts/validate_config.py` lehnt gleiche Ports und eine öffentliche Bindung ohne Erlaubnis ab.

Fehlt ein gültiges Zertifikat, ist der Port zu und `python3 scripts/service.py status` nennt unter `http.status` bzw. `admin.status` den Grund (`unavailable: TLS: …`). Einen Rückfall auf HTTP gibt es nicht: `tests/test_service.py` prüft, dass eine unverschlüsselte Anfrage keine Antwort der öffentlichen Ausgabe erhält.

## 2. Adressen: `https://HOST` für die Nachrichten, `https://HOST:8444` für die Verwaltung

- **Nachrichten:** `https://HOST/` – Port 443, der Standardport von HTTPS, wird im Browser nicht mitgeschrieben.
- **Verwaltung:** `https://HOST:8444/` – der eigene Port, weil die Verwaltung ein zweiter Listener ist und nie auf demselben Port wie die Ausgabe läuft.
- **Lokal am Rechner des Betreibers:** `https://127.0.0.1:8443/` und `https://127.0.0.1:8444/`, wenn `PNH_PORT=8443` gesetzt ist (Abschnitt 3).

Weicht ein Port ab, ändert sich nur die Adresse, nicht der Aufbau:

| Fall | Beispiel | Adresse im Browser |
| --- | --- | --- |
| Ausgabe auf 443, Verwaltung auf 8444 (Zielbild) | `PNH_PORT=443`, `PNH_ADMIN_PORT=8444` | `https://HOST/`, `https://HOST:8444/` |
| Ausgabe auf 8443 (normaler Benutzer, Abschnitt 3) | `PNH_PORT=8443`, `PNH_ADMIN_PORT=8444` | `https://HOST:8443/`, `https://HOST:8444/` |
| Container: Host-Port weicht vom Container-Port ab | Host `443` → Container `8443`, Host `8444` → Container `8444` | `https://HOST/`, `https://HOST:8444/` |

**Host-Port und Container-Port sind verschieden.** Im Container bindet der Dienst die Ports aus `PNH_PORT` und `PNH_ADMIN_PORT`; veröffentlicht wird über die Portzuordnung des Containers (`ports:` in `compose.yaml` bzw. im Portainer-Stack). Die Adresse im Browser nennt immer den **Host-Port**; `status` im Container nennt den **Container-Port**. Der Name im Zertifikat muss der Name sein, den der Browser aufruft (Abschnitt 4).

## 3. Port 443 und Ports ab 1024

Port 443 ist ein privilegierter Port. Ob ein normaler Benutzer ihn binden darf, hängt von der Systemeinstellung `net.ipv4.ip_unprivileged_port_start` ab; der Dienst prüft das nicht und meldet nur den Bindefehler (`http.status: unavailable: PermissionError: …`). Verlässlich ohne Systemeinstellung ist ein Port ab 1024:

```bash
export PNH_PORT=8443        # öffentliche Ausgabe
export PNH_ADMIN_PORT=8444  # Verwaltung (Standard)
```

Die vom Dienst erzeugte systemd-Benutzer-Unit (`python3 scripts/service.py install-systemd`, Vorlage `deploy/personalnewshost.service`) setzt `NoNewPrivileges=true` und gibt keine Rechte für privilegierte Ports; für Port 443 ist deshalb eine eigene Unit mit mehr Rechten oder ein vorgeschalteter Proxy nötig – beides ist nicht Teil dieser Seite. Eine Bindung außerhalb von Loopback braucht zusätzlich die Erlaubnis aus Abschnitt 1, zum Beispiel:

```bash
export PNH_BIND=0.0.0.0 PNH_ALLOW_PUBLIC_BIND=1
export PNH_ADMIN_BIND=0.0.0.0 PNH_ADMIN_ALLOW_PUBLIC_BIND=1
export PNH_PORT=8443 PNH_ADMIN_PORT=8444
```

Nur in einem vertrauenswürdigen Netz und mit passender Firewall. Die Verwaltung ist zwar immer hinter der Anmeldung, ihre Erreichbarkeit aus dem Internet ist trotzdem eine eigene Entscheidung.

## 4. Zertifikat und Namen (SAN)

Beim Start prüft der Dienst das Paar aus `PNH_TLS_CERT` und `PNH_TLS_KEY` (`service.tls.certificate`, `service.tls.key`; Standard `state/tls/server.crt` und `state/tls/server.key`). Fehlen beide Dateien, erzeugt `scripts/tls_certs.py` ein selbstsigniertes Zertifikat mit dem Kommandozeilenwerkzeug `openssl`; fehlt `openssl`, bleibt die Auslieferung zu. Vorhandene Dateien werden weiterverwendet.

Die Namen im Zertifikat (Subject Alternative Names, SAN) stehen in `PNH_TLS_HOSTS` bzw. `service.tls.hosts`, Standard `localhost,127.0.0.1,::1`. **Jeder Name und jede IP-Adresse, unter der der Dienst im Browser aufgerufen wird, muss dort stehen** – sonst warnt der Browser zusätzlich zur Selbstsignatur über einen falschen Namen (`SSL: no alternative certificate subject name matches target hostname`).

```bash
# Repository-Installation
export PNH_TLS_HOSTS=news.example.org,192.168.1.20,127.0.0.1
.venv-pnh/bin/python scripts/tls_certs.py sicherstellen --host news.example.org --host 192.168.1.20 --host 127.0.0.1
.venv-pnh/bin/python scripts/tls_certs.py pruefen
```

`sicherstellen` erzeugt nur, wenn das Paar fehlt, und verwendet ein vorhandenes Paar weiter. Für einen neuen Namen ist `erneuern` nötig (Abschnitt 10), weil ein vorhandenes Zertifikat nicht nachträglich erweitert wird. Gültigkeit bei der Erzeugung: 365 Tage (`PNH_TLS_DAYS`, 1 bis 3650), Ablaufhinweis ab 30 restlichen Tagen (`PNH_TLS_WARN_DAYS`).

Die Ausgabe von `pruefen` (Probelauf):

```text
Zertifikat: /srv/autonewshost/state/tls/server.crt
Schlüssel:  /srv/autonewshost/state/tls/server.key
Subject:    CN=news.example.org
SHA256:     3268b3b95ddcf38476500619d5b5ff1a3bdfaf0a95d89e2eba5a3d3a27c30500
Gültig:     2026-12-27T09:07:41+00:00 bis 2027-12-27T09:07:41+00:00 (364 Tage)
Namen:      DNS news.example.org, IP 192.168.1.20, IP 127.0.0.1
```

Der SHA-256-Wert ist der Fingerabdruck, der in Abschnitt 8 mit dem Browser verglichen wird. Beide Listener nutzen dasselbe Paar; TLS ab Version 1.2.

## 5. Dateirechte und Ablage

| Datei | Rechte | Wer braucht Zugriff |
| --- | --- | --- |
| `state/tls/server.key` (privater Schlüssel) | `0600` | nur der Dienstbenutzer (Repository: der eigene Benutzer; Container: UID/GID 10001 `pnh`) |
| `state/tls/server.crt` (Zertifikat) | `0644` | Dienst und, für Prüfung und optionales Vertrauen, der Betreiber |
| `state/tls/` (Verzeichnis) | `0700` | Dienstbenutzer |

Der Dienst setzt die Rechte des Schlüssels bei jeder Prüfung auf `0600` (Test: `tests/test_tls_certs.py`, `test_offene_rechte_des_schluessels_werden_begrenzt`). Im Zustand (`status`, Feld `tls`) stehen nur Zertifikatspfad, Fingerabdruck, Restlaufzeit und ein Fehlertext – **nie der Schlüssel**; `tests/test_service.py` prüft, dass der Schlüssel weder ausgeliefert noch in den Zustand geschrieben wird.

Der Schlüssel ist ein Geheimnis: nicht in Exportpakete, nicht in Sicherungen an fremde Orte, nicht in Issues, PRs oder Chats. Wer ein eigenes Paar an anderer Stelle ablegt (etwa auf einem Hostordner für den Container), schützt den Ordner entsprechend und übergibt ihn an den Dienstbenutzer – Beispiel in Abschnitt 11.

## 6. Dienst starten und prüfen

```bash
export PNH_PORT=8443 PNH_ADMIN_PORT=8444
export PNH_TLS_HOSTS=news.example.org,127.0.0.1
export ADMIN_PASSWORD_HASH='…'   # siehe Verwaltung und Zugangsdaten, Abschnitt 3 und 4
./stop.sh && ./start.sh
./status.sh
```

`status` zeigt die beiden Listener und das Zertifikat:

```json
"http":  {"port": 8443, "bind": "0.0.0.0", "tls": true, "status": "ok"},
"admin": {"port": 8444, "bind": "127.0.0.1", "tls": true, "status": "ok"},
"tls":   {"certificate": "…/state/tls/server.crt", "enabled": true,
          "fingerprint": "3268b3b9…c30500", "days_left": 364}
```

Nützliche Felder bei Problemen: `http.status` und `admin.status` nennen den Grund (`unavailable: TLS: …`, `Bindung an 0.0.0.0 nur mit allow_public_bind`, `unavailable: OSError: Address already in use`, `disabled` bei fehlenden Verwaltungs-Zugangsdaten); `tls.error` nennt den Zertifikatsfehler; `log_tail` zeigt die letzten Protokollzeilen ([Dienstbetrieb unter Linux](dienst.md), Abschnitt „Fehlerdiagnose“).

## 7. Zugriffstests mit einem Client, der ausdrücklich vertraut

Der Testclient bekommt das erzeugte Zertifikat **als Vertrauensanker** und prüft zusätzlich den Hostnamen. Zertifikatsprüfung abschalten ist kein Prüfweg: `curl -k` bzw. `verify=False` beweisen nur, dass ein Port offen ist, nicht dass das richtige Zertifikat ausgeliefert wird.

**Mit `curl` (Linux, macOS):**

```bash
CERT=state/tls/server.crt

# Nachrichtenseite: 200 erst nach der ersten Sendung (out/public muss existieren)
curl --cacert "$CERT" -sS -o /dev/null -w '%{http_code}\n' https://news.example.org:8443/

# Verwaltung: Anmeldeseite, 200 auch ohne Sitzung
curl --cacert "$CERT" -sS -o /dev/null -w '%{http_code}\n' https://127.0.0.1:8444/

# Verwaltungsroute ohne Sitzung: 401
curl --cacert "$CERT" -sS -i https://127.0.0.1:8444/admin/api/config

# Unverschlüsselt: keine Antwort (Verbindung wird zurückgesetzt)
curl -sS -o /dev/null http://127.0.0.1:8443/
```

Steht der Name noch nicht im DNS, prüft man denselben Weg mit fester Zuordnung, ohne die Namensprüfung abzuschalten:

```bash
curl --cacert "$CERT" --resolve news.example.org:8443:192.168.1.20 \
  -sS -o /dev/null -w '%{http_code}\n' https://news.example.org:8443/
```

**Gegenproben**, die fehlschlagen müssen:

```bash
# Fremder Name: das Zertifikat passt nicht
curl --cacert "$CERT" --resolve falsch.example:8443:127.0.0.1 https://falsch.example:8443/
# -> curl: (60) SSL: no alternative certificate subject name matches target hostname 'falsch.example'

# Ohne den Vertrauensanker (Systemvorrat kennt das selbstsignierte Zertifikat nicht)
curl -sS https://127.0.0.1:8444/
# -> curl: (60) SSL certificate problem: self-signed certificate
```

Die Gegenprobe ohne Vertrauensanker ist an der Verwaltung ab dem ersten Start möglich. Für die Nachrichtenseite
gilt sie erst nach der ersten Sendung – vorher ist der öffentliche Listener geschlossen und `curl` meldet
`Failed to connect`.

**Mit Python** (dieselbe Prüfung ohne Zusatzpakete, Beispiel in `tests/test_tls_certs.py`, Klasse `ClientTrustTests`):

```python
import ssl, urllib.request
context = ssl.create_default_context(cafile='state/tls/server.crt')  # prüft Kette und Hostnamen
with urllib.request.urlopen('https://127.0.0.1:8444/', context=context, timeout=10) as answer:
    print(answer.status)  # 200
```

**Belegter Probelauf** (Loopback, selbstsigniertes Zertifikat, SAN `news.example.org` und `127.0.0.1`): Nachrichtenseite `200`, Verwaltung `200`, fremder Hostname `curl: (60) … no alternative certificate subject name`, unverschlüsselt `curl: (56) Recv failure: Connection reset by peer`, `/admin/api/config` ohne Sitzung `401`.

## 8. Browserwarnung und optionales lokales Vertrauen

Selbstsignierte Zertifikate sind für den Browser nicht bestätigt; er zeigt beim ersten Aufruf eine Warnung („Verbindung ist nicht privat“ o. ä.). Das ist bei einem selbstsignierten Zertifikat erwartbar und **kein Fehler des Dienstes**.

**Richtig weitergehen:**

1. In der Warnung die Zertifikatsangaben öffnen und den **SHA-256-Fingerabdruck** anzeigen lassen.
2. Mit dem Wert aus `python3 scripts/tls_certs.py pruefen` (Abschnitt 4) vergleichen. Stimmen beide überein, ist es das Zertifikat der eigenen Instanz.
3. Ausnahme für genau diese Adresse bestätigen („Erweitert“ → „Weiter“) oder – besser – das Zertifikat lokal als vertrauenswürdig eintragen (unten).

Stimmen die Fingerabdrücke **nicht** überein, nicht weitergehen: Dann liefert jemand anderes aus (Proxy, falscher Host, anderer Container) oder das Zertifikat wurde unbemerkt ersetzt.

**Optionales lokales Vertrauen** (nur für den eigenen Rechner, nur mit dem überprüften Zertifikat):

```bash
# Debian/Ubuntu, Systemvorrat (Wirkung für Clients, die den Systemvorrat nutzen)
sudo cp state/tls/server.crt /usr/local/share/ca-certificates/pnh-server.crt
sudo update-ca-certificates
# Rücknahme
sudo rm /usr/local/share/ca-certificates/pnh-server.crt && sudo update-ca-certificates --fresh
```

- **Firefox** führt einen eigenen Zertifikatsspeicher: Einstellungen → Datenschutz & Sicherheit → Zertifikate → Zertifikate anzeigen → „Zertifizierungsstellen“ → Importieren, dieselbe Datei.
- Der Name in der Adresszeile muss in den SANs stehen (Abschnitt 4), sonst bleibt eine Namenswarnung.
- Nur das **Zertifikat** eintragen, **nie den privaten Schlüssel** weitergeben oder importieren.

**Nicht empfohlen und hier bewusst nicht beschrieben:** die globale Abschaltung der Zertifikatsprüfung im Browser oder in Werkzeugen, dauerhafte Ausnahmen für alle Seiten und `curl -k` als Dauerlösung. Damit verlöre man genau die Prüfung, die den richtigen Host bestätigt.

## 9. HTTPS-Healthchecks

Es gibt zwei Ebenen, und sie prüfen Verschiedenes:

- **Dienst-Healthcheck (Zustand):** `python3 scripts/service.py health` prüft, ob der Dienst seinen Zustand regelmäßig schreibt (Takt mal drei). Diesen Befehl nutzt der Container-Healthcheck im `Dockerfile`. Er beweist, dass der Scheduler läuft – nicht, dass HTTPS ausliefert.
- **HTTPS-Probe (Zugriff):** ein Aufruf mit vertrautem Zertifikat (Abschnitt 7). Die **Verwaltung** antwortet ohne Sitzung mit `200` (Anmeldeseite) und taugt deshalb als Probe ab dem ersten Start. Die **Nachrichtenseite** antwortet erst, wenn `out/public` existiert, also nach der ersten Sendung; vorher bleibt der öffentliche Listener geschlossen und `http.status` nennt `Public preview directory does not exist`.

```bash
# Verwaltung (ab dem Start):
curl --cacert state/tls/server.crt -fsS -o /dev/null -w 'Verwaltung %{http_code}\n' https://127.0.0.1:8444/

# Nachrichtenseite (nach der ersten Sendung):
curl --cacert state/tls/server.crt -fsS -o /dev/null -w 'Ausgabe %{http_code}\n' https://127.0.0.1:8443/
```

`-f` lässt `curl` bei `401`/`404`/`500` mit Fehlercode enden; das ist für eine Überwachung gewollt. Einen eigenen HTTP-Endpunkt für Healthchecks gibt es nicht; eine Überwachung von außen nimmt die Probe aus Abschnitt 7.

## 10. Zertifikat erneuern

Ein neues Paar entsteht mit `erneuern`. Das alte Paar bleibt als `<Name>.vor-erneuerung-<UTC>` liegen und wird zurückgestellt, wenn die Erzeugung scheitert.

```bash
.venv-pnh/bin/python scripts/tls_certs.py erneuern --host news.example.org --host 127.0.0.1
./stop.sh && ./start.sh
.venv-pnh/bin/python scripts/tls_certs.py pruefen     # neuer Fingerabdruck, neue Laufzeit
```

- Der Dienst liest das Zertifikat beim Start; ohne Neustart läuft er mit dem alten Paar weiter.
- Nach erfolgreicher Prüfung im Browser die Dateien `server.key.vor-erneuerung-<UTC>` und `server.crt.vor-erneuerung-<UTC>` löschen – sie enthalten den alten privaten Schlüssel.
- Wird nur ein Name ergänzt, ist ebenfalls `erneuern` nötig (mit **allen** Namen, die gelten sollen); `sicherstellen` verwendet ein vorhandenes Paar unverändert weiter.
- Nach der Erneuerung meldet der Browser wieder die Selbstsignatur-Warnung, solange das neue Zertifikat nicht erneut lokal eingetragen ist (Abschnitt 8).

## 11. Sicherung und Wiederherstellung

- **`scripts/backup.py` sichert den privaten Schlüssel nicht.** Die Sicherung enthält `config.json`, die Verbrauchszähler (`state/usage.sqlite`), den Jobzustand (`state/service/state.json`) und das Videoarchiv – nicht `state/tls/` ([Betrieb und Sicherheit](betrieb-und-sicherheit.md)). Der Schlüssel bleibt damit aus jedem Sicherungsarchiv heraus; das ist gewollt, weil die Sicherung an fremde Orte wandern darf.
- **Nach einer Wiederherstellung auf einem neuen Rechner** fehlt das Paar. Der Dienst erzeugt dann beim Start ein neues selbstsigniertes Zertifikat mit den Namen aus `PNH_TLS_HOSTS`; Fingerabdruck und Browser-Ausnahme sind neu. Wer den Fingerabdruck behalten will, legt das Paar von Hand an dieselben Pfade zurück – dann bitte über einen geschützten Weg, nicht über ein Archiv, das weitergegeben wird.
- **Lieferpakete** (`out/delivery/…`) enthalten Video, Transkript, Untertitel, `manifest.json` und `SHA256SUMS`; das Zertifikat und den Schlüssel nicht. Sie dürfen deshalb weitergegeben werden.
- **Zustand:** `status` und `state/service/state.json` führen den Fingerabdruck (öffentlich) – das genügt, um nach einer Wiederherstellung zu prüfen, ob noch dasselbe Zertifikat aktiv ist.

## 12. Containerbetrieb: Docker CLI und Portainer

**Stand `main`:** `Dockerfile` und `compose.yaml` sind noch nicht auf HTTPS umgestellt. Das Image installiert `openssl` nicht, veröffentlicht nur Port `8080` und setzt kein `PNH_ALLOW_PUBLIC_BIND`; seither liefert der Container bewusst nichts aus, der Scheduler läuft weiter (`http.status`/`admin.status` nennen den Grund). **Ein HTTPS-Betrieb im Container ist deshalb derzeit nicht möglich** – unabhängig davon, was im Stack eingetragen wird. Der Folgeauftrag für `Dockerfile` und `compose.yaml` (openssl, unprivilegierter interner HTTPS-Port, Portfreigaben, Erlaubnisse, `ADMIN_PASSWORD_HASH` zwingend) ist in [Verwaltung und Zugangsdaten](verwaltung.md), Abschnitt 11, und in [Betrieb mit Docker CLI](docker-cli.md), Abschnitt 6, vermerkt.

Was der Container danach braucht – die Einstellungen selbst existieren bereits im Code, es fehlt nur die Verdrahtung im Image:

| Thema | Einstellung | Hinweis |
| --- | --- | --- |
| Ausgabe im Container | `PNH_PORT` | unprivilegierter Port ab 1024, zum Beispiel `8443` |
| Verwaltung im Container | `PNH_ADMIN_PORT` | Standard `8444` |
| Bindung im Container | `PNH_BIND=0.0.0.0`, `PNH_ALLOW_PUBLIC_BIND=1` | ohne Erlaubnis bleibt der Listener zu |
| Verwaltung von außen | `PNH_ADMIN_BIND=0.0.0.0`, `PNH_ADMIN_ALLOW_PUBLIC_BIND=1` | nur in einem vertrauenswürdigen Netz |
| Namen im Zertifikat | `PNH_TLS_HOSTS` | Hostname und IP, unter denen der Browser aufruft |
| Veröffentlichung | `ports:` → Host `443` auf Container `8443`, Host `8444` auf Container `8444` | Host-Ports sind die Adressen im Browser (Abschnitt 2) |
| Zertifikatsablage | Volume `state` → `/app/state`, dort `state/tls/` | bleibt bei `docker compose down` erhalten, erst `--volumes` löscht es |

**Zertifikatsvolume:** Standardmäßig liegt das Paar im Volume `state` und übersteht damit die Neuerstellung des Containers. Wer das Paar auf dem Host halten will, legt einen Ordner an, gibt ihn an UID/GID 10001 und bindet ihn ein; `PNH_TLS_CERT` und `PNH_TLS_KEY` zeigen dann auf die Pfade im Container:

```bash
sudo install -d -o 10001 -g 10001 -m 700 /srv/pnh-tls
sudo install -o 10001 -g 10001 -m 600 state/tls/server.key /srv/pnh-tls/server.key
sudo install -o 10001 -g 10001 -m 644 state/tls/server.crt /srv/pnh-tls/server.crt
```

```yaml
# compose.override.yaml (Docker CLI) – wird von Compose automatisch mitgelesen
services:
  pnh:
    environment:
      PNH_TLS_CERT: /app/tls/server.crt
      PNH_TLS_KEY: /app/tls/server.key
      PNH_TLS_HOSTS: news.example.org,192.168.1.20
    volumes:
      - /srv/pnh-tls:/app/tls:ro
```

Im Portainer-Stack stehen dieselben Variablen in `environment:` und die Einbindung in `volumes:` mit absoluten Hostpfaden ([Betrieb mit Portainer](docker-portainer.md), Abschnitt 5). Ein `compose.override.yaml` gibt es dort nicht.

**Nicht live geprüft** (kein Docker-Daemon, kein Netz in der Sandbox): Bindung im Container, Veröffentlichung beider Ports, Rechte an einem Bind-Mount, Anmeldung im Browser über die veröffentlichte Adresse. Abnahmeliste in Abschnitt 13.

## 13. Abnahme (für den Betreiber, nicht live geprüft)

Die Schritte werden von Peter am jeweiligen Gerät durchgeführt; sie sind so gehalten, dass sie in die Testmatrix der Gesamtabnahme (#59, T187) passen. Je Weg mindestens: erfolgreicher Zugriff mit vertrautem Zertifikat, abgewiesener Zugriff, übereinstimmender Fingerabdruck und der getrennte Verwaltungsport.

**Repository-Installation unter Linux** (voller Weg, heute lauffähig):

- [ ] `export PNH_PORT=8443 PNH_ADMIN_PORT=8444 PNH_TLS_HOSTS=HOST,127.0.0.1`, `ADMIN_PASSWORD_HASH` gesetzt, dann `./stop.sh && ./start.sh`.
- [ ] `./status.sh` zeigt `http.status: ok`, `admin.status: ok`, `tls.enabled: true` und einen Fingerabdruck.
- [ ] `curl --cacert state/tls/server.crt -sS -o /dev/null -w '%{http_code}' https://127.0.0.1:8444/` → `200`.
- [ ] Nach der ersten Sendung: derselbe Aufruf auf `https://127.0.0.1:8443/` → `200`; davor nennt `http.status` `Public preview directory does not exist`.
- [ ] Fremder Name (`curl --cacert … --resolve falsch.example:8443:127.0.0.1 …`) → `curl: (60)`.
- [ ] `curl -sS http://127.0.0.1:8443/` → keine HTTP-Antwort (`Recv failure`).
- [ ] `curl --cacert … https://127.0.0.1:8444/admin/api/config` → `401`.
- [ ] Browser: Warnung erscheint, Fingerabdruck im Dialog stimmt mit `pruefen` überein; nach Bestätigung erscheint die Anmeldeseite.
- [ ] Optional: Zertifikat lokal eingetragen (Abschnitt 8), Warnung erscheint danach nicht mehr; Adresse mit einem Namen, der **nicht** in den SANs steht, warnt weiterhin.
- [ ] `tls_certs.py erneuern`, Dienst neu starten, `pruefen` zeigt einen neuen Fingerabdruck; im Browser nach erneutem Eintragen wieder `200`.

**Docker CLI** (erst nach dem Container-Folgeauftrag, Abschnitt 12):

- [ ] Container startet mit `PNH_PORT=8443`, `PNH_ADMIN_PORT=8444`, beiden `allow_public_bind`-Erlaubnissen und `PNH_TLS_HOSTS` mit dem Hostnamen.
- [ ] `docker compose ps` → `healthy`; `docker compose exec pnh python3 scripts/service.py status` zeigt `http.status: ok` und `admin.status: ok`.
- [ ] `docker compose port pnh 8443` und `… 8444` zeigen die veröffentlichten Host-Ports; `https://HOST/` und `https://HOST:8444/` antworten nach Abschnitt 7.
- [ ] Zertifikat übersteht `docker compose down` und `up -d` (Volume `state`): gleicher Fingerabdruck wie vorher.
- [ ] Bind-Mount für `/app/tls`: Schlüssel `0600` für UID 10001, Container liest ihn, `status` nennt den Pfad `/app/tls/server.crt`.
- [ ] Absichtlich falsche Rechte (Schlüssel `644` oder fremder Eigentümer): der Dienst meldet einen klaren Fehler statt einer stillen Auslieferung.

**Portainer** (erst nach dem Container-Folgeauftrag):

- [ ] Stack-Text enthält beide Portzuordnungen, `PNH_TLS_HOSTS` und die Erlaubnisse; Aktion **Update the stack** übernimmt sie.
- [ ] `https://HOST/` und `https://HOST:8444/` erreichbar; Anmeldung gelingt mit dem Passwort zum Hash aus der Variablenliste.
- [ ] Nach **Recreate** des Containers bleibt der Fingerabdruck gleich (Volume `state`).
- [ ] Zertifikat im Browser: Warnung mit passendem Fingerabdruck, danach Konfigurationsseite.

**Deckt der Code bereits ab** (`tests/test_tls_certs.py`, `tests/test_service.py`, `tests/test_admin_server.py`, `tests/test_config_validation.py`): Erzeugung mit SANs aus DNS-Namen und IP-Adressen, Dateirechte, Weiterverwendung des Paars, gleicher Fingerabdruck nach Neustart, Ablaufhinweis, kaputtes und unvollständiges Paar, fremder Schlüssel, TLS ab 1.2, beide Listener getrennt, keine Antwort auf unverschlüsselte Anfragen, Verwaltungsrouten auf dem öffentlichen Port `404`, fremder Ursprung `403`, privater Schlüssel weder ausgeliefert noch im Zustand, Client mit vertrautem Zertifikat und passendem Namen `200`, fremder Name und unbekannte CA abgewiesen.

## 14. Fehlerbehebung

| Anzeige | Ursache | Abhilfe |
| --- | --- | --- |
| `http.status: unavailable: TLS: …` | Zertifikat fehlt, ist kaputt oder passt nicht zum Schlüssel | `python3 scripts/tls_certs.py pruefen`; bei Bedarf `erneuern` |
| `HTTPS nicht verfügbar: … openssl fehlt` | `openssl` nicht installiert (Ubuntu: `sudo apt-get install openssl`; im Image: Folgeauftrag) | installieren, Dienst neu starten |
| `Bindung an 0.0.0.0 nur mit allow_public_bind` | Bind-Adresse außerhalb Loopback ohne Erlaubnis | `PNH_ALLOW_PUBLIC_BIND=1` bzw. `PNH_ADMIN_ALLOW_PUBLIC_BIND=1` setzen – nur in einem vertrauenswürdigen Netz |
| `unavailable: OSError: Address already in use` | Port belegt (auch: beide Listener auf demselben Port) | freien Port wählen; Ports müssen sich unterscheiden |
| `unavailable: PermissionError: …` | privilegierter Port ohne Recht | Port ab 1024 (`PNH_PORT=8443`) |
| `admin.status: unavailable: ValueError: Standardzugang admin/admin ist nur an Loopback ohne TLS zulässig` | `ADMIN_PASSWORD_HASH` fehlt | Hash erzeugen und setzen ([Verwaltung und Zugangsdaten](verwaltung.md)) |
| `admin.status: disabled`, Protokoll `Verwaltung nicht gestartet: …` | Hash leer oder ungültig | Hash erneuern, `$`-Quoting prüfen (dort Abschnitt 4) |
| `curl: (60) … self-signed certificate` | Client vertraut dem Zertifikat nicht | `--cacert state/tls/server.crt` verwenden (Abschnitt 7) |
| `curl: (60) … no alternative certificate subject name matches target hostname` | Name fehlt in den SANs | Namen in `PNH_TLS_HOSTS` aufnehmen und `erneuern` |
| `curl: (56) Recv failure: Connection reset by peer` bei `http://` | richtig so: der Listener spricht nur HTTPS | `https://` im Aufruf verwenden |
| `http.status: unavailable: Public preview directory does not exist` | vor der ersten Sendung gibt es `out/public` nicht | erste Sendung abwarten bzw. produzieren lassen |
| Browser warnt trotz lokalem Vertrauen | Zertifikat nach Erneuerung nicht erneut eingetragen, oder falscher Namensspeicher (Firefox) | Zertifikat erneut eintragen (Abschnitt 8) |

## Verwandte Seiten

- [Verwaltung und Zugangsdaten](verwaltung.md): Hash, Anmeldung, Sitzung, `$`-Quoting je Übergabeweg
- [Dienstbetrieb unter Linux](dienst.md): Skripte, Zustand, Logrotation, Zertifikate
- [Repository-Installation unter Linux](linux-installation.md), [Betrieb mit Docker CLI](docker-cli.md), [Betrieb mit Portainer](docker-portainer.md)
- [Konfiguration und Datenschutz](konfiguration.md): Block `service`
- [Betrieb, Telegram und Sicherheit](betrieb-und-sicherheit.md): Sicherung, Update, Rollback
