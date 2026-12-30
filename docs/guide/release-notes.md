# Release Notes

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Neueste Version zuerst. Ein Abschnitt mit Entwurfsmarkierung ist noch nicht freigegeben.

## Version 0.2

Betrieb als Dienst und im Container, geschützte Verwaltung und Arbeitsregeln für die Entwicklung.

**Betrieb und Installation**
- Docker-Image und Compose-Betrieb, Basisimage mit Digest gepinnt (#50).
- Installationsanleitungen für Docker CLI (#53) und Portainer (#57), HTTPS-Installation, Zertifikate und Zugriffstests (#64).
- Sicherung und Wiederherstellung, Jobzustand sichern, Update und Rollback, Logrotation, Speichergrenzen und Fehlerdiagnose im Dienst (#58).
- Pflicht-Videoarchiv; Veröffentlichen ohne Ablagepflicht, Lieferpaket mit SHA256SUMS (#101).

**Verwaltung und Sicherheit**
- Admin-Zugang über Laufzeitvariablen, Mindestlänge 8 Zeichen (#60); Anmeldung, Sitzung und CSRF-Schutz (#61).
- Konfigurationsseite und Konfig-API nur hinter der Anmeldung (#61).
- Selbstsigniertes TLS-Zertifikat mit SAN, Ablaufhinweis und Dateirechten (#63); zwei HTTPS-Listener mit Ports und Bind-Adressen aus der Konfiguration (#63).
- Betreiberdoku zu Verwaltung und Zugangsdaten (#62).

**Entwicklung und Regeln**
- Arbeitsregeln, PR-Vorlage, Prüfbericht `verify.py`, Coding-Regeln und Mischbetrieb (#51, #141, #145).
- Merge-Wächter (#143), Release-Workflows und `release.py` (#148), Trockenlauf-Modus für `news.yml` und `short-updates.yml` (#52).
- Update-Prüfung auf autonewshost-Releases umgestellt (#56), Archiv-Reste des Aufgaben-Boards entfernt (#54), Versionsdoku auf Meilensteine 0.1 bis 1.1 (#138).

**Noch offen (bei Peter)**
- Nicht live geprüft: Docker-Build, Compose, Portainer-Stack, HTTPS im Browser, Update und Rollback im Container. Die Handabnahmen stehen in den Issues #50, #53, #57, #58, #62, #63, #64 und #101.
- Trockenlauf der Sendung mit privater Konfiguration steht aus (Q15).
