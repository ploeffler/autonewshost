# Erinnerung – offene Punkte (Stand 01.12.2026)

Kurzer Projektstand für den Wiedereinstieg. Regeln: `START.md`. Aufträge, Entscheidungen und Übergaben stehen in den GitHub-Issues; diese Datei verweist nur darauf.

## Laufend
- **Neustart** (PersonalNewsHost-Issue #208): P2, P5, P6 erledigt (PNH-PRs #209–#211). **P7 Übernahme** in `autonewshost`: Import ohne Verlauf und ohne Videos, Medien im Release `medien`, `validate` als einziger Prüflauf, Sendung gesperrt bis `SENDUNG_AKTIV=true`. **P8 Umschalten** nur mit Peter: Tag `v1-final` in PNH, Zeitpläne in PNH aus, Secrets/Pages/Taktgeber hier, Variable setzen.

## Vor dem Umschalten (P8) einzurichten – Peter
- Secrets: `PERSONALNEWSHOST_CONFIG` (ggf. `base_url` auf `https://ploeffler.github.io/autonewshost/`), `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`, `TELEGRAM_CHAT_ID_SECONDARY`, `TELEGRAM_ADMIN_CHAT_ID`.
- Erledigt 01.12.: Pages-Quelle „GitHub Actions“; Ruleset „main schützen“ (Löschen/Force-Push gesperrt). Kein Pflicht-Check `validate`, weil der Sendungs-Bot direkt auf `main` committet und GitHub Actions in der Oberfläche nicht als Ausnahme wählbar ist.
- Medienstand der letzten PNH-Sendung in den Release `medien` übernehmen (sonst fehlen die Archivvideos der letzten zwei Sendungen).

## Entscheidungen
- **01.12.2026:** `autonewshost` startet frisch ohne Git-Verlauf mit dem Stand von `Full-featured-Newsoutlet`; PNH bleibt Archiv. Videos kommen nicht mehr ins Repository.
- **28.11.2026:** GitHub-Issues sind die Aufträge; Rollen Planung/Code getrennt; JSON-Board, Board-Code, Abgleich-Workflow und `coord:`-Commits entfallen (Code entfernt mit #54).
- `media.license_policy` ist standardmäßig `strict`: Publisher-Bilder nur mit Freigabe (`media.licensed_sources`), sonst Commons (PD/CC0) oder erzeugte Tafel. Auf `record_only` stellen, um frühere Bildnutzung beizubehalten.
- Abrufzeit auf Artikelseiten = Zeit der Sendung (keine Zeit je Quelle in den Daten).

## Offen / zu prüfen (für P7/P8 und danach)
- **Q11 (#53) Docker-CLI-Anleitung:** PR #162 offen, Seite `docs/guide/docker-cli.md` fertig; die Abnahme mit `docker compose` auf einem frischen Docker-Host steht bei Peter aus (nicht live geprüft).
- **Q12 (#57) Portainer-Anleitung:** PR #165 offen, Seite `docs/guide/docker-portainer.md` fertig; nicht live geprüft (kein Docker-Daemon, kein Netz, keine Portainer-Instanz), Abnahme mit Portainer auf einem Docker-Host steht bei Peter aus. Zweifelsfälle im PR: Zielmarke „Portainer CE ab 2.21 LTS“, Übergabe des Argon2-Hash über die Variablenliste (mit #62/Q17 prüfen), Volume-Verhalten beim Löschen des Stacks.
- **Zeitplan:** vorerst nur GitHub-Cron, kein externer Taktgeber (Entscheidung Peter, 01.12.2026). Bei verpassten Sendungen cron-job.org nach `docs/guide/betrieb-und-sicherheit.md` nachrüsten.
- **Übernahme:** `validate` und `foundation-ci` sind zusammengelegt (P7). Offen: Stichwortprüfung `assess()` in `scripts/breaking_news.py` kann entfallen (PR #209, Zweifelsfall 1).
- **Anzeigename** „PersonalNewsHost“ auf Seite/Telegram und `update_check.py` (Release-Marker aus PNH) noch nicht umgestellt.
- **`example-newsshow.yml`** pusht direkt auf `main`; mit Branch-Schutz scheitert das (Demo dann per PR).
- **`test_service`** scheitert im Offline-Lauf `check_repository.py` (Netzwerkschutz sperrt 127.0.0.1), vorbestehend.
- **Dienstbetrieb (T182):** Autostart nach echtem Neustart mit systemd auf Ubuntu 24.04 nicht getestet.
- **KI-Kennzeichnung im Videobild (T050/T280)** fehlt noch; **Abspann-Zeile „Bilder: …“ (T062)** nur im Render-Lauf, nicht visuell geprüft.
- **Abnahmen 22.–26.11.2026** (T021, T030, T022, T031, T032, T050, T062, T182) wurden nur selbst abgenommen; unabhängige Prüfung wäre sinnvoll.
- **Q20 (#63 Teil B, PR #167):** Dienst liefert öffentliche Ausgabe und Verwaltung nur noch über zwei HTTPS-Listener (Standard 443/8444, Zertifikat in `state/tls`). Offen: Container-Folgeauftrag (`Dockerfile` mit `openssl` und `PNH_ALLOW_PUBLIC_BIND=1`, `compose.yaml` mit Ports 443/8444 und Zertifikatsbereich; beide Dateien durch Q15 belegt), Doku in `docs/guide/konfiguration.md` (Abschnitt `service`; `docs/guide/dienst.md` ist mit Q22 nachgezogen); Handprüfung Browser-Anmeldung über HTTPS und Port-Bind-Recht für 443 bei Peter.
- **Q22 (#58 Teil B, PR #168):** Dienst begrenzt `state/service/service.log` per Copy-Truncate (`PNH_LOG_MAX_BYTES`, `PNH_LOG_KEEP`), hält `interrupted` kurz und meldet Speicherlage und Logende in `status`. Offen: Handprüfung über Tage und im Container (Rotation unter echter Schreiblast, freier Platz, `log_tail`), Abnahme durch Peter; Logrotation bleibt Teil von #58.
- **Q18 (#64, PR #170):** Neu `docs/guide/https-installation.md` (zwei Listener, Adressen `https://HOST` und `https://HOST:8444`, SAN, Dateirechte, Testclient mit vertrautem Zertifikat, Browserwarnung und Fingerabdruck, HTTPS-Probe, Erneuerung, Sicherung ohne Schlüssel, Abnahmelisten für Linux/Docker CLI/Portainer). Offen: Containerbetrieb über HTTPS ist ohne Folgeauftrag für `Dockerfile`/`compose.yaml` (`openssl`, Ports, Erlaubnisse) nicht möglich; Abnahme bei Peter (Linux-Weg heute prüfbar, Container und Portainer erst danach); drei Zweifelsfälle im PR (Reihenfolge zum Container-Auftrag, Standardport 443 oder 8443, optionales lokales Vertrauen).
