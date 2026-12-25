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
- **Zeitplan:** vorerst nur GitHub-Cron, kein externer Taktgeber (Entscheidung Peter, 01.12.2026). Bei verpassten Sendungen cron-job.org nach `docs/guide/betrieb-und-sicherheit.md` nachrüsten.
- **Übernahme:** `validate` und `foundation-ci` sind zusammengelegt (P7). Offen: Stichwortprüfung `assess()` in `scripts/breaking_news.py` kann entfallen (PR #209, Zweifelsfall 1).
- **Anzeigename** „PersonalNewsHost“ auf Seite/Telegram und `update_check.py` (Release-Marker aus PNH) noch nicht umgestellt.
- **`example-newsshow.yml`** pusht direkt auf `main`; mit Branch-Schutz scheitert das (Demo dann per PR).
- **`test_service`** scheitert im Offline-Lauf `check_repository.py` (Netzwerkschutz sperrt 127.0.0.1), vorbestehend.
- **Dienstbetrieb (T182):** Autostart nach echtem Neustart mit systemd auf Ubuntu 24.04 nicht getestet.
- **KI-Kennzeichnung im Videobild (T050/T280)** fehlt noch; **Abspann-Zeile „Bilder: …“ (T062)** nur im Render-Lauf, nicht visuell geprüft.
- **Abnahmen 22.–26.11.2026** (T021, T030, T022, T031, T032, T050, T062, T182) wurden nur selbst abgenommen; unabhängige Prüfung wäre sinnvoll.
- **Q15/#101 (25.12.2026):** Archivvolume im Container und Platzanzeige stehen in PR #158 (offen, nicht live geprüft). Vor dem Umschalten der Sendung muss PR #155 (Ablage nicht mehr blockierend) oder eine andere Lösung auf `main` sein; sonst endet der Sendungslauf ohne Archivpfad nach dem Rendern ohne Veröffentlichung. Die übrigen Videoarten (Shows, Eilmeldungen, Kurzupdates, Werbung) sind noch nicht im Archiv.
