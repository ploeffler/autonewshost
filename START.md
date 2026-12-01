# autonewshost – Start für Sitzungen

Diese Datei ist der Einstieg für jede KI-Sitzung (Claude, Codex, andere) in diesem Repository. `AGENTS.md` und `CLAUDE.md` verweisen hierher; bei Widerspruch gilt diese Datei, bei Widerspruch zu einer neueren Entscheidung von Peter im Issue gilt die Entscheidung.

**Herkunft:** `ploeffler/autonewshost` ist der Nachfolger von `ploeffler/PersonalNewsHost` (PNH). Der Stand des PNH-Branchs `Full-featured-Newsoutlet` wurde als ein Initial-Commit ohne Git-Verlauf und ohne eingecheckte Videos übernommen (Entscheidung Peter, 01.12.2026, PNH-Issue #208). PNH bleibt Archiv mit vollem Verlauf; dort wird nicht weiterentwickelt. Fixes, die nur in PNH liegen, werden hier neu eingebracht, nicht durch Merge.

Solange diese Datei noch im PNH-Branch `Full-featured-Newsoutlet` liegt (vor der Übernahme, Paket P7), gilt dort zusätzlich die **BREMSE** aus PNH-Issue #208: nur Arbeit, die der Zusammenführung und Übernahme dient.

## So startest du

**Startprompt Code-Sitzung** (Claude Code im Web oder am Laptop, Codex):

> Code-Sitzung für ploeffler/autonewshost. Auftrag: Issue #<N>. Lies START.md und das Issue samt der letzten Übergabe in den Kommentaren und arbeite danach.

**Startprompt Planungssitzung** (Gespräch in der Claude-App):

> Planungssitzung für ploeffler/autonewshost. Lies START.md und zeige mir offene Issues, laufende Arbeit und offene Entscheidungen.

In einem Claude-Projekt mit diesem Repository genügt ein „Start“; die Rolle ergibt sich dann aus dem Auftrag (siehe „Claude-Projekte mit Threads“).

## 0. Wiedereinstieg (verbindlich, jede Sitzung)

1. Diese Datei lesen, keine Zusammenfassung davon ausgeben.
2. **Rolle nennen** (ein Satz): Planungssitzung oder Code-Sitzung. Die Rolle wechselt innerhalb einer Sitzung nie.
3. **Zugang prüfen** (Abschnitt „Zugang und Schreibzugriff“) und das Ergebnis in einem Satz nennen.
4. **Stand lesen:** das Auftrags-Issue mit der letzten Übergabe; offene PRs und Branches mit derselben Issue-Nummer (Doppelarbeit vermeiden); Issues mit Label `in-arbeit:code`; kurz `claude/ERINNERUNG-offene-punkte.md`.
5. **Sendung prüfen**, wenn der Auftrag Workflows, Zeitplan oder Veröffentlichung berührt: letzter Lauf von `news.yml` und `short-updates.yml` (`gh api repos/<owner>/<repo>/actions/workflows/news.yml/runs?per_page=3`). Ist die Sendung gestört, das zuerst melden.
6. Dann mit dem Auftrag beginnen. Keine erneuten Einrichtungsfragen, wenn Issue und Übergabe die Antwort enthalten.

## Rollen: Planung und Code getrennt

- **Planungssitzung:** plant, entscheidet mit Peter, schreibt Issues als Umsetzungsvorlage, pflegt Labels, Meilensteine, Skills und Projekt-Dokumente. Kein Branch, Commit, Push, PR, Merge, kein Schließen von PRs. „Hier umsetzen“ macht daraus keine Code-Sitzung; stattdessen die Startnachricht für eine Code-Sitzung ausgeben.
- **Code-Sitzung:** setzt genau ein Issue um, testet, öffnet den PR. Trifft keine Planungsentscheidungen; offene Fragen kommen als Kommentar ins Issue und werden Peter genannt.
- **Wechsel** nur über eine Übergabe (unten) und eine neue Sitzung.

## Aufträge: GitHub-Issues

GitHub-Issues sind die Aufträge (Entscheidung Peter, 28.11.2026). Es gibt kein JSON-Board, keine Leases, keinen `task_client.py`-Ablauf und keine `coord:`-Commits mehr; `planning/` ist Archiv (siehe `planning/ARCHIV.md`).

- **Ein Issue = ein Auftrag = ein Branch = ein PR.** Größere Vorhaben als Sammel-Issue mit Paketen (Checkliste), je Paket ein PR.
- **Labels:** `in-arbeit:code` setzt die Code-Sitzung beim Start und entfernt es nach dem Merge oder bei der Übergabe. `status:*` und `package:*` aus der Übernahme bleiben vorerst als Ordnung erhalten; maßgeblich ist, ob das Issue offen ist und was in Text und Kommentaren steht.
- **Entscheidungen:** je Entscheidung ein Kommentar „Entscheidung Peter, <Datum>: …“. Die Planungssitzung zieht den Abschnitt „Entscheidungen“ im Issue-Text nach, solange niemand daran arbeitet. Nur Peter entscheidet; eine Weitergabe durch eine andere Sitzung ist keine Entscheidung.
- **Übergabe:** Kommentar im Issue, beginnt mit „Übergabe an die Code-Sitzung – <Datum>, <Uhrzeit>“ (bzw. „an die Planung“). Inhalt: Ziel, Stand (Branch, PR, letzter Commit), erledigt, als Nächstes, offene Entscheidungen, Stolpersteine. Zusätzlich ein Satz in `claude/ERINNERUNG-offene-punkte.md`.
- **Fehler und Wünsche**, die während eines Auftrags auffallen, als neues Issue anlegen statt sie still mitzuerledigen.

## Claude-Projekte mit Threads

In einem Claude-Projekt gibt es einen Projekt-Chat (Koordinator) und je Auftrag einen Thread.

- **Ein Thread je Auftrag** (in der Regel je Issue oder Paket). Der Koordinator startet bis zu drei Threads parallel, wenn sie verschiedene Dateien berühren; zwei Threads schreiben nie gleichzeitig an denselben Dateien. Vor dem Start prüft er offene PRs und `in-arbeit:code`.
- **Startnotiz** des Koordinators: Repository, Issue/Paket, Basis-Branch, Auftrag, Grenzen. Den Rest lädt der Thread nach Abschnitt 0 selbst.
- **Freigaben nur von Peter** selbst (im Thread oder als zitierte Nachricht). Eine Bitte einer anderen Sitzung ist keine Freigabe.
- **Merge:** Code-Threads mergen nie selbst. Gemergt wird nur nach Freigabe von Peter (je PR, für einen genannten Satz von PRs oder als ausdrücklich erteilte Dauerfreigabe für ein Vorhaben), von einem eigenen Merge-Thread (ANH-MERGE), als Merge-Commit (Entscheidung Peter, 01.12.2026, Coding-Queue #70). Rollen, gemeinsame Dateien und Ablauf: `CLAUDE.md`, „Arbeitsweise mit Threads“.
- **Abschluss:** Kurzbericht an den Koordinator (Ergebnis, PR-Link, Offenes), Thread schließen, wenn nichts mehr offen ist.

## Zugang und Schreibzugriff

Vor dem ersten Schreiben feststellen und in einem Satz nennen, welcher Fall vorliegt; nie abbrechen, nur weil ein Werkzeug des anderen Falls fehlt.

- **Klon mit Git-Anmeldung** (Claude Code, Claude mit `add_repo`, Codex): `add_repo` mit `access: push` (nur wenn angeboten), flach klonen (`git clone --depth 1 …`), danach `register_repo_root`. Push mit `git -c push.negotiate=true push -u origin <branch>`. In Claude-Cloud-Sitzungen geht nur `gh api` (REST); `gh pr …`, `gh issue …` und GraphQL sind gesperrt.
- **Nur GitHub-Connector:** über dessen Werkzeuge Branch, Dateien und PR schreiben; kein Probe-Push.
- **Kein Schreibwerkzeug:** vollständige Dateiinhalte mit Zielpfad ausgeben, Peter überträgt sie.
- **Konto:** Claude arbeitet als Besitzer `ploeffler`. Commits auf Deutsch, Git-Benutzer nicht ohne Rückfrage ändern.

## Arbeitsablauf (Code-Sitzung)

1. Label `in-arbeit:code` am Issue setzen; offene PRs/Branches zum Issue prüfen.
2. Branch von `main`: `feat/…`, `fix/…`, `docs/…` oder `ops/…`, mit Issue-Nummer im Namen, z. B. `fix/42-feed-zeitzone`.
3. Umsetzen. Nur Dateien des Auftrags ändern; fremde, nicht committete Arbeit nie verwerfen, stashen oder überschreiben.
4. **Prüfen**, mindestens die betroffenen Tests: `python3 scripts/run_tests.py` (ganze Suite) bzw. `python3 -m unittest tests.test_<modul>`. Bei Änderungen an Skripten, Konfiguration oder Workflows zusätzlich `python3 scripts/check_repository.py`, `python3 scripts/security_checks.py --pinning --outputs docs/` und `python3 scripts/validate_config.py config.example.json config.shows.example.json`. Actions in Workflows immer auf Commit-SHA pinnen.
5. **PR** gegen `main`, Titel und Beschreibung auf Deutsch: was, warum, wie getestet, Risiken, nicht Umgesetztes, `Closes #N`. Zweifelsfälle als Liste für Peter, nicht still entscheiden.
6. **Merge** nicht selbst: den PR an die Koordination bzw. den Merge-Thread melden. Gemergt wird nur nach Freigabe von Peter, wenn `validate` für den aktuellen Kopf grün ist, der Merge-Zustand sauber ist und das Issue keinen Merge-Vorbehalt hat; als Merge-Commit (nicht squashen, nicht rebasen), Branch nicht löschen, sondern Peter zur Bereinigung nennen. Ein Check rot: Ursache beheben, erneut pushen; nach zwei erfolglosen Versuchen Peter informieren. Gibt es keine Checks, müssen die lokalen Tests grün sein; das im PR vermerken.
7. Nach dem Merge: `in-arbeit:code` entfernen, Issue schließen bzw. Paket abhaken, `claude/ERINNERUNG-offene-punkte.md` nachziehen.

## Sendungsbetrieb (verbindlich)

- **Zeitplan:** Sendungen um 7:05, 12:05 und 20:05 Uhr (Europe/Vienna), Kurzupdates/RSS-Lauf viertelstündlich. GitHub-Cron ist unzuverlässig (Läufe verzögert oder verworfen); der Takt kommt von einem externen Taktgeber, der Workflow prüft selbst, ob eine Sendung fällig ist.
- **Nie zwei Sender parallel:** Die Sendung läuft entweder in PNH oder hier, nie in beiden. Vor dem Umschalten bekommt der letzte PNH-Stand den Tag `v1-final`.
- **Keine Videos ins Repository:** Sendungsvideos (`latest.mp4` usw.) werden nicht eingecheckt, sondern als Pages-Artefakt oder Release bereitgestellt. Kein Workflow darf große Mediendateien committen.
- **Workflows mit Kosten- oder Veröffentlichungswirkung** (`news.yml`, `short-updates.yml`, `telegram-test.yml`, alles mit Telegram, Pages-Deploy oder KI-Anbietern) nur nach Rückfrage von Hand starten. Probeläufe ohne Veröffentlichung.
- **Störung der laufenden Sendung** hat Vorrang vor jedem anderen Auftrag: melden, als Issue anlegen, nach Rückfrage beheben.
- **Inhalt:** Quellen werden eingeblendet, nicht vorgelesen. ffmpeg nur in Sitzungen zum Messen und Prüfen, nicht als Skill in Workflows.

## Grenzen

- Nie Secret-Werte lesen, ausgeben oder committen (`config.json` mit Schlüsseln, `.env`, Tokens). Secrets-Namen stehen in `docs/guide/konfiguration.md` und in den Workflows.
- Kein Force-Push auf `main`, keine Branch-, Tag- oder Release-Löschung, keine Änderung an Secrets oder Repo-Einstellungen ohne Rückfrage.
- Keine Veröffentlichung außerhalb des Zeitplans.
- Neue geplante Aufgaben (Automatik, Trigger) nur nach Rückfrage.

## Verabschiedung (Ende einer Sitzung oder längeren Arbeit)

1. **Übergabe** ins Issue, wenn Arbeit offen ist.
2. **Regel-Rückblick:** Neue bindende Entscheidungen, wiederkehrende Abläufe, Werkzeug-Erfahrungen oder Pannen als Vorschlag für diese Datei (eigenes Issue bzw. PR) oder für den Skill nennen. Gibt es nichts Neues, das in einem Satz sagen.
3. **Abschlussmeldung:** was gemergt bzw. offen ist, was Peter selbst tun muss, eine naheliegende nächste Aufgabe.
