# Erinnerung – offene Punkte (Stand 01.12.2026)

Kurzer Projektstand für den Wiedereinstieg. Regeln: `START.md`. Aufträge, Entscheidungen und Übergaben stehen in den GitHub-Issues; diese Datei verweist nur darauf.

## Laufend
- **Zusammenführung und Neustart** (PersonalNewsHost-Issue #208, BREMSE in PNH): alles auf `Full-featured-Newsoutlet` bündeln (P2: PR #209 `main` → `Full-featured-Newsoutlet`), Regeln neu (P5: `START.md`, `AGENTS.md`, `CLAUDE.md`, `planning/` als Archiv), dann Initial-Commit ohne Verlauf und ohne Videos in `ploeffler/autonewshost` (P7) und Umschalten der Sendung (P8, vorher Tag `v1-final` in PNH).

## Entscheidungen
- **01.12.2026:** `autonewshost` startet frisch ohne Git-Verlauf mit dem Stand von `Full-featured-Newsoutlet`; PNH bleibt Archiv. Videos kommen nicht mehr ins Repository.
- **28.11.2026:** GitHub-Issues sind die Aufträge; Rollen Planung/Code getrennt; JSON-Board, `task_client.py`, `task-sync` und `coord:`-Commits entfallen.
- `media.license_policy` ist standardmäßig `strict`: Publisher-Bilder nur mit Freigabe (`media.licensed_sources`), sonst Commons (PD/CC0) oder erzeugte Tafel. Auf `record_only` stellen, um frühere Bildnutzung beizubehalten.
- Abrufzeit auf Artikelseiten = Zeit der Sendung (keine Zeit je Quelle in den Daten).

## Offen / zu prüfen (für P7/P8 und danach)
- **Zeitplan:** GitHub-Cron hielt 7:05/12:05/20:05 und viertelstündlich nicht ein; für `autonewshost` externen Taktgeber einrichten (#208, Befunde 01.12.).
- **Übernahme:** 24 Versuchs-Workflows (`musetalk-*`, `avatar-test` …) und ungenutzte Skripte nicht übernehmen; `validate` und `foundation-ci` zu einem Prüflauf zusammenlegen (PR #209, Zweifelsfall 2); Stichwortprüfung `assess()` in `scripts/breaking_news.py` kann entfallen (PR #209, Zweifelsfall 1).
- **Archiv-Reste:** `task-sync.yml`, `scripts/task_client.py`, `scripts/sync_github_tasks.py` und ihre Tests in `autonewshost` entfernen oder bewusst behalten (eigenes Issue).
- **`test_service`** scheitert im Offline-Lauf `check_repository.py` (Netzwerkschutz sperrt 127.0.0.1), vorbestehend.
- **Dienstbetrieb (T182):** Autostart nach echtem Neustart mit systemd auf Ubuntu 24.04 nicht getestet.
- **KI-Kennzeichnung im Videobild (T050/T280)** fehlt noch; **Abspann-Zeile „Bilder: …“ (T062)** nur im Render-Lauf, nicht visuell geprüft.
- **Abnahmen 22.–26.11.2026** (T021, T030, T022, T031, T032, T050, T062, T182) wurden nur selbst abgenommen; unabhängige Prüfung wäre sinnvoll.
