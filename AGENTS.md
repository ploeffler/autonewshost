# autonewshost – Hinweise für KI-Assistenten

Automatisch erzeugte Nachrichtensendungen aus RSS-Quellen (Sprachausgabe, Quellenangaben, Moderatoren, Nachrichtenseite, Telegram). Nachfolger von `ploeffler/PersonalNewsHost`, das als Archiv bestehen bleibt.

## Immer

1. **Zuerst `START.md`:** vor der ersten Antwort lesen und Abschnitt 0 (Wiedereinstieg) befolgen. Bei Widerspruch gilt `START.md`, bei Widerspruch zu einer neueren Entscheidung von Peter im Issue gilt die Entscheidung.
2. **Rolle nennen:** Planungssitzung oder Code-Sitzung; sie wechselt in einer Sitzung nie.
3. **Aufträge sind GitHub-Issues:** ein Issue, ein Branch, ein PR. Label `in-arbeit:code` beim Start setzen, nach dem Merge entfernen. Entscheidungen als Kommentar „Entscheidung Peter, <Datum>“, Übergaben als Kommentar „Übergabe an die Code-Sitzung – <Datum>, <Uhrzeit>“.
4. **Kein JSON-Board mehr:** `planning/` ist Archiv (`planning/ARCHIV.md`). `scripts/task_client.py`, `planning/task-board.json`, Leases, `coord:`-Commits und der Abgleich `scripts/sync_github_tasks.py` werden nicht mehr benutzt.
5. **Prüfen vor dem PR:** betroffene Tests (`python3 -m unittest tests.test_<modul>`, ganze Suite `python3 scripts/run_tests.py`), bei Skripten/Workflows/Konfiguration zusätzlich `scripts/check_repository.py` und `scripts/security_checks.py --pinning --outputs docs/`. PR gegen `main` auf Deutsch mit `Closes #N`; Merge erst, wenn alle Checks grün sind und Peter freigegeben hat, als Merge-Commit und nie durch die Sitzung, die den PR geschrieben hat (Einzelheiten `START.md`, „Arbeitsablauf“).
6. **Sendung schützen:** Zeitplan 7:05, 12:05, 20:05 Uhr (Europe/Vienna), Kurzupdates viertelstündlich. Nie zwei Sender parallel, keine Videos ins Repository, Workflows mit Kosten- oder Veröffentlichungswirkung nur nach Rückfrage starten. Eine Störung der Sendung geht jedem anderen Auftrag vor.
7. **Grenzen:** nie Secret-Werte lesen, ausgeben oder committen; kein Force-Push auf `main`; keine Branch-, Tag- oder Release-Löschung und keine Änderung an Secrets oder Repo-Einstellungen ohne Rückfrage.
8. **Sprache:** Antworten, Commits, PRs, Issues und Doku auf Deutsch. Quellen in Sendungen einblenden, nicht vorlesen.
