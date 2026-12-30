# Dienstbetrieb unter Linux (Scheduler und lokale Auslieferung)

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

`scripts/service.py` ist ein Dauerdienst: Er prüft regelmäßig, ob eine Sendung fällig ist (Zeitplan aus `automation`, wie `local_runtime.py due`), startet fällige Produktionsläufe als eigene Kindprozesse und liefert `out/public` lokal aus. Die Auslieferung und die Verwaltung laufen auf **zwei getrennten HTTPS-Listenern** (Standard 443 und 8444, beide auf `127.0.0.1`). Ein unverschlüsselter Ersatz existiert nicht: Fehlt ein gültiges Zertifikat, bleibt der Port zu und `status` nennt den Grund. Voraussetzung ist die Installation nach [Linux-Installation](linux-installation.md); Anmeldung, Zugangsdaten und Sitzung: [Verwaltung und Zugangsdaten](verwaltung.md).

## Skripte

```bash
./start.sh     # startet im Hintergrund; ein zweiter Aufruf meldet „läuft bereits"
./status.sh    # JSON-Bericht; Exitcode 0 = läuft, 3 = läuft nicht
./stop.sh      # beendet den Dienst; ohne laufenden Dienst ein sicherer No-op
```

## Einstellungen

Aufrufargumente haben Vorrang vor Umgebungsvariablen, diese vor der Konfiguration, diese vor dem Standard.

| Einstellung | Umgebungsvariable | Konfiguration | Standard |
| --- | --- | --- | --- |
| Port der öffentlichen Ausgabe | `PNH_PORT` | `service.public.port` | 443 |
| Bind-Adresse der Ausgabe | `PNH_BIND` | `service.public.bind` | `127.0.0.1` |
| Öffentliche Bindung erlaubt | `PNH_ALLOW_PUBLIC_BIND` | `service.public.allow_public_bind` | nein |
| Port der Verwaltung | `PNH_ADMIN_PORT` | `service.admin.port` | 8444 |
| Bind-Adresse der Verwaltung | `PNH_ADMIN_BIND` | `service.admin.bind` | `127.0.0.1` |
| Öffentliche Bindung der Verwaltung erlaubt | `PNH_ADMIN_ALLOW_PUBLIC_BIND` | `service.admin.allow_public_bind` | nein |
| Prüfintervall in Sekunden | `PNH_TICK_SECONDS` | – | 60 (5–3600) |
| Zertifikat und Schlüssel | `PNH_TLS_CERT`, `PNH_TLS_KEY` | `service.tls.certificate`, `service.tls.key` | `state/tls/server.crt`, `state/tls/server.key` |
| Namen im Zertifikat | `PNH_TLS_HOSTS` | `service.tls.hosts` | `localhost,127.0.0.1,::1` |
| Gültigkeit und Warnfrist | `PNH_TLS_DAYS`, `PNH_TLS_WARN_DAYS` | – | siehe Abschnitt „Zertifikate“ |
| Loggrenze in Bytes | `PNH_LOG_MAX_BYTES` | – | 5 MiB; `0` schaltet die Rotation ab |
| Aufbewahrte Logfassungen | `PNH_LOG_KEEP` | – | 3; `0` behält keine Fassung |
| Zugang zur Verwaltung | `ADMIN_USER`, `ADMIN_PASSWORD_HASH` | – | Benutzer `admin`; ohne Hash startet die Verwaltung nicht |

Die Ports müssen sich unterscheiden; eine öffentliche Bind-Adresse ist nur mit der jeweiligen Erlaubnis zulässig. Die Konfigurationsschlüssel prüft `scripts/validate_config.py`. Alle Variablen kommen aus der Umgebung des Dienstes (`export` in der Shell, `EnvironmentFile=` in der systemd-Unit); `start.sh` liest keine `.env`-Datei. Hash erzeugen, `$`-Quoting, Anmeldung und Sitzungsende: [Verwaltung und Zugangsdaten](verwaltung.md).

Logdatei: `state/service/service.log`; Zustand: `state/service/state.json`.

## Garantien

* **Genau eine Instanz:** exklusive Sperre `state/service/service.lock`. Sie endet mit dem Prozess, es bleibt keine veraltete Sperre zurück.
* **Nur eigene Prozesse:** `stop.sh` signalisiert nur den geprüften Dienstprozess (gleicher Benutzer, Projektordner in der Befehlszeile). Hält ein fremder Prozess die Sperre, wird nichts beendet.
* **Geordnetes Beenden:** Der Dienst stoppt den Scheduler und die Auslieferung und wartet bis 90 s auf laufende Produktionsläufe. Danach werden sie samt eigener Prozessgruppe beendet (SIGTERM, nach 10 s SIGKILL) und als `interrupted` im Zustand vermerkt.
* **Wiederaufnahme ohne Doppelsendung:** Der Zustand merkt sich je Sendung den zuletzt produzierten Slot. Nach einem Neustart wird nur produziert, wenn ein Slot fällig und noch nicht produziert ist; ein unterbrochener Lauf wird dann wiederholt. Ein fehlgeschlagener Lauf wird beim nächsten Prüfintervall erneut versucht.

## Logrotation und Speichergrenzen

* **Rotation:** Übersteigt `service.log` die Grenze `PNH_LOG_MAX_BYTES`, wird die Datei beim nächsten Prüfintervall kopiert und geleert (Copy-Truncate). Die Kopien bleiben als `service.log.1` bis `service.log.N` liegen, `N` ist `PNH_LOG_KEEP`. Copy-Truncate statt Umbenennen ist Absicht: Ein laufender Produktionslauf hält das Protokoll über sein offenes Dateiende und schriebe sonst in die weggeräumte Fassung weiter. Der Preis ist ein kleines Zeitfenster, in dem Zeilen während des Kopierens verloren gehen können.
* **Speicherplatz insgesamt:** Die Rotation gilt nur für das Dienstprotokoll. Ausgabe (`out/`), Videoarchiv und `state/usage.sqlite` werden nie automatisch gelöscht. Platz schafft der Betreiber von Hand; das Archiv sichert vorher `scripts/backup.py` ([Sicherung und Wiederherstellung](betrieb-und-sicherheit.md)).
* **Zustandsdatei:** Die Liste `interrupted` bleibt auf die letzten 50 Einträge begrenzt, `errors` auf die letzten fünf, jeder Fehlertext auf 300 Zeichen. Die Zustandsdatei wächst dadurch nicht mit der Laufzeit.
* **Warnungen:** Der Zustand führt unter `storage` die Größe von Protokoll und Zustandsdatei, die Grenzen, den freien Platz (`disk_free_bytes`, `disk_total_bytes`) und `warnings`. Gewarnt wird, wenn das Protokoll über seiner Grenze liegt, die Zustandsdatei größer als 256 KiB ist oder weniger als 500 MiB frei sind. Eine unbrauchbare Umgebungsvariable fällt auf ihren Standard zurück; der Grund steht ebenfalls in `warnings`.

## Fehlerdiagnose

`./status.sh` gibt JSON aus (`python3 scripts/service.py status`). Wichtige Felder:

* `scheduler`: `ok` oder `error`; `errors` nennt Art und Ursache des letzten Takts (etwa `Konfiguration: JSONDecodeError: …`), gekürzt und ohne Inhalte der Konfiguration.
* `http`, `admin`: Port, Bind-Adresse und ob TLS aktiv ist; `unavailable: …` nennt den Grund (fehlendes Zertifikat, belegter Port, fehlende Erlaubnis).
* `tls`: Zertifikatspfad, SHA-256-Fingerabdruck und `days_left`; nie der private Schlüssel.
* `jobs`, `last_production`, `interrupted`: laufende Aufträge, letzter Lauf und unterbrochene Läufe.
* `storage`: Größen, Grenzen, freier Platz und Warnungen (Abschnitt oben).
* `log_rotation`: Zeitpunkt, freigegebene Bytes und Anzahl der Fassungen der letzten Rotation.
* `log_tail`: die letzten Zeilen von `service.log` (Standard 10; `--log-lines 0` schaltet sie ab, `--log-lines N` ändert die Anzahl). Der Rest steht in der Logdatei und in `service.log.1` bis `.N`.

`python3 scripts/service.py health` prüft nur, ob der Dienst seinen Zustand regelmäßig schreibt (Container-Healthcheck). Bleibt `updated_at` länger als das Dreifache des Takts stehen, gilt der Dienst als ausgefallen.

Nach einem Fehler: `status.sh` lesen, `log_tail` bzw. die Logfassungen prüfen, Ursache beheben und den Dienst neu starten. Schlägt die Migration einer neuen Fassung fehl, gilt der Ablauf „Update und Rollback“ in [Sicherung und Wiederherstellung](betrieb-und-sicherheit.md).

## Zertifikate

Fehlt das Zertifikatspaar beim Start, erzeugt `scripts/tls_certs.py` ein selbstsigniertes Zertifikat in `state/tls` (Dateirechte nur für den Dienstbenutzer). Es wird beim nächsten Start weiterverwendet; `status` zeigt denselben Fingerabdruck. Läuft es ab, warnt der Start vorher, der Dienst läuft mit dem alten Zertifikat weiter. Ein neues Paar entsteht mit `python3 scripts/tls_certs.py erneuern` (das alte bleibt als `.vor-erneuerung-<UTC>` liegen) oder wenn die Dateien entfernt und der Dienst neu gestartet wird. Browser zeigen bei selbstsignierten Zertifikaten eine Warnung; im Containerbetrieb muss `openssl` vorhanden sein ([Docker CLI](docker-cli.md), [Portainer](docker-portainer.md)). Namen im Zertifikat (SAN), Dateirechte, Fingerabdruck-Vergleich im Browser, Zugriffstests mit vertrautem Zertifikat und die Erneuerung im Ablauf: [HTTPS-Installation und Zugriffstests](https-installation.md).

## Autostart mit systemd (optional)

```bash
python3 scripts/service.py install-systemd     # schreibt ~/.config/systemd/user/personalnewshost.service
systemctl --user daemon-reload
systemctl --user enable --now personalnewshost.service
loginctl enable-linger "$USER"                 # einmalig: Start nach Neustart auch ohne Anmeldung
```

Die Unit verwendet `run --managed systemd`. Läuft der Dienst unter systemd, verweisen `start.sh` und `stop.sh` auf `systemctl --user start|stop personalnewshost.service` und ändern nichts. Entfernen: `python3 scripts/service.py uninstall-systemd`, danach `systemctl --user disable --now personalnewshost.service`. Eine abweichende vorhandene Unit wird nur mit `--force` überschrieben. Es wird kein sudo verwendet.

Geprüft ist die Syntax der Unit mit `systemd-analyze verify` und der Ablauf start/status/stop/erneuter Start mit echten Prozessen. Ein Test des Autostarts nach einem echten Neustart auf Ubuntu 24.04 steht noch aus.
