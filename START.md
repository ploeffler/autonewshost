# autonewshost – Start für Sitzungen

Diese Datei ist der Einstieg für jede KI-Sitzung (Claude, Codex, andere) in diesem Repository. `AGENTS.md` und `CLAUDE.md` verweisen hierher; bei Widerspruch gilt diese Datei, bei Widerspruch zu einer neueren Entscheidung von Peter im Issue gilt die Entscheidung. Die ausführlichen Arbeitsregeln (Rollen, Queues, Labels, Übernahme und Übergabe, PR, Prüfbericht, Merge, Releases, Messung) stehen in [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md) und gelten zusammen mit dieser Datei.

**Herkunft:** `ploeffler/autonewshost` ist der Nachfolger von `ploeffler/PersonalNewsHost` (PNH). Der Stand des PNH-Branchs `Full-featured-Newsoutlet` wurde als ein Initial-Commit ohne Git-Verlauf und ohne eingecheckte Videos übernommen (Entscheidung Peter, 01.12.2026, PNH-Issue #208). PNH bleibt Archiv mit vollem Verlauf; dort wird nicht weiterentwickelt. Fixes, die nur in PNH liegen, werden hier neu eingebracht, nicht durch Merge.

Solange diese Datei noch im PNH-Branch `Full-featured-Newsoutlet` liegt (vor der Übernahme, Paket P7), gilt dort zusätzlich die **BREMSE** aus PNH-Issue #208: nur Arbeit, die der Zusammenführung und Übernahme dient.

## So startest du

**Startprompt Code-Sitzung** (Claude Code im Web oder am Laptop, Codex):

> Code-Sitzung (ANH-CODE) für ploeffler/autonewshost. Auftrag: Coding-Queue #70, Q<n> (bzw. Issue #<N>). Lies START.md, den Issue samt letzter Übergabe und arbeite danach. Nicht mergen.

Für die Agent-Queue „(ANH-AGENT)“ und „Agent-Queue #71, A<n>“; weitere Startnachrichten in `docs/guide/arbeitsregeln.md`, Abschnitt 2.

**Startprompt Planungssitzung** (Gespräch in der Claude-App):

> Planungssitzung für ploeffler/autonewshost. Lies START.md und zeige mir offene Issues, laufende Arbeit und offene Entscheidungen.

In einem Claude-Projekt mit diesem Repository genügt ein „Start“; die Rolle ergibt sich dann aus dem Auftrag (siehe „Claude-Projekte mit Threads“).

## 0. Wiedereinstieg (verbindlich, jede Sitzung)

1. Diese Datei lesen, keine Zusammenfassung davon ausgeben.
2. **Rolle nennen** (ein Satz): Planungssitzung oder Code-Sitzung. Die Rolle wechselt innerhalb einer Sitzung nie.
3. **Zugang prüfen** (Abschnitt „Zugang und Schreibzugriff“) und das Ergebnis in einem Satz nennen.
4. **Stand lesen:** das Auftrags-Issue mit der letzten Übergabe; die Queues (Coding-Queue #70, Agent-Queue #71, Planungs-Queue #132) samt neuester Kommentare; offene PRs und Branches mit derselben Issue-Nummer (Doppelarbeit vermeiden); Issues mit Label `in-arbeit:code`; kurz `claude/ERINNERUNG-offene-punkte.md`.
5. **Sendung prüfen**, wenn der Auftrag Workflows, Zeitplan oder Veröffentlichung berührt: letzter Lauf von `news.yml` und `short-updates.yml` (`gh api repos/<owner>/<repo>/actions/workflows/news.yml/runs?per_page=3`). Ist die Sendung gestört, das zuerst melden.
6. Dann mit dem Auftrag beginnen. Keine erneuten Einrichtungsfragen, wenn Issue und Übergabe die Antwort enthalten.

## Rollen: Planung und Code getrennt

- **Planungssitzung:** plant, entscheidet mit Peter, schreibt Issues als Umsetzungsvorlage, pflegt Labels, Meilensteine, Skills und Projekt-Dokumente. Kein Branch, Commit, Push, PR, Merge, kein Schließen von PRs. „Hier umsetzen“ macht daraus keine Code-Sitzung; stattdessen die Startnachricht für eine Code-Sitzung ausgeben.
- **Code-Sitzung:** setzt genau ein Issue um, testet, öffnet den PR. Trifft keine Planungsentscheidungen; offene Fragen kommen als Kommentar ins Issue und werden Peter genannt.
- **Wechsel** nur über eine Übergabe (unten) und eine neue Sitzung.
- **Rollen in Threads** mit Präfix `ANH-`: ANH-PLAN (als Koordinator ANH-CODEBOSS) plant; ANH-CODE, ANH-CODE-2 bis ANH-CODE-5 (-4 und -5 einzurichten) und ANH-AGENT setzen um; ANH-MERGE bzw. der Merge-Wächter (einzurichten) mergt freigegebene PRs; ANH-KALK misst, nur lesend. Mischbetrieb (OpenHands mit Wecker-Thread, einzurichten), Rollenregister und Sandbox-Regel: `docs/guide/arbeitsregeln.md`, Abschnitt 1. Rechte und Grenzen je Rolle: `docs/guide/arbeitsregeln.md`, Abschnitt 1.

## Aufträge: GitHub-Issues

GitHub-Issues sind die Aufträge (Entscheidung Peter, 28.11.2026). Es gibt kein JSON-Board, keine Leases und keine `coord:`-Commits mehr (der frühere Board-Code ist entfernt, #54); `planning/` ist Archiv (siehe `planning/ARCHIV.md`).

- **Ein Issue = ein Auftrag = ein Branch = ein PR.** Größere Vorhaben als Sammel-Issue mit Paketen (Checkliste), je Paket ein PR.
- **Queues:** Code-Aufträge stehen in der Coding-Queue #70 (Q1, Q2, …, für ANH-CODE, -CODE-2 bis -CODE-5) bzw. der Agent-Queue #71 (A1, A2, …, für ANH-AGENT), Planungspakete in der Planungs-Queue #132 (P1, P2, …). Nur Aufträge mit Stand „bereit“ nehmen; in der Tabelle nur die eigene Zeile ändern.
- **Labels:** `in-arbeit:code` und das Rollen-Label (`in-arbeit:anh-code`, `-anh-code-2`, `-anh-code-3`, `-anh-code-4`, `-anh-code-5`, `-anh-agent`; die Labels für -4 und -5 sowie `merge-bereit` sind einzurichten) setzt die Code-Sitzung gemeinsam mit dem Kommentar „Übernahme Qn“ bzw. „Übernahme An“ und entfernt beide gemeinsam nach dem Merge, der das Issue abschließt. `status:*` und `package:*` aus der Übernahme bleiben vorerst als Ordnung erhalten; maßgeblich ist, ob das Issue offen ist und was in Text und Kommentaren steht.
- **Entscheidungen:** je Entscheidung ein Kommentar „Entscheidung Peter, <Datum>: …“. Die Planungssitzung zieht den Abschnitt „Entscheidungen“ im Issue-Text nach, solange niemand daran arbeitet. Nur Peter entscheidet; eine Weitergabe durch eine andere Sitzung ist keine Entscheidung.
- **Übergabe:** Kommentar „Übergabe Qn“ bzw. „Übergabe An“ im Queue-Issue, Link im Ziel-Issue (Vorlage mit Verbrauch: `docs/guide/arbeitsregeln.md`, Abschnitt 5.5). Für Aufträge außerhalb der Queues ein Kommentar im Issue, beginnt mit „Übergabe an die Code-Sitzung – <Datum>, <Uhrzeit>“ (bzw. „an die Planung“). Inhalt: Ziel, Stand (Branch, PR, letzter Commit), erledigt, als Nächstes, offene Entscheidungen, Stolpersteine. Zusätzlich ein Satz in `claude/ERINNERUNG-offene-punkte.md`, wenn Arbeit offen bleibt.
- **Fehler und Wünsche**, die während eines Auftrags auffallen, als neues Issue anlegen statt sie still mitzuerledigen.

## Claude-Projekte mit Threads

In einem Claude-Projekt gibt es einen Projekt-Chat (Koordinator) und je Auftrag einen Thread.

- **Ein Thread je Auftrag** (in der Regel je Issue oder Paket). Der Koordinator (ANH-CODEBOSS) startet bis zu fünf Code-Threads plus ANH-MERGE parallel, wenn sie verschiedene Dateien berühren; zwei Threads schreiben nie gleichzeitig an denselben Dateien. Vor dem Start prüft er offene PRs und `in-arbeit:code`.
- **Startnotiz** des Koordinators: Repository, Issue/Paket, Basis-Branch, Auftrag, Grenzen. Den Rest lädt der Thread nach Abschnitt 0 selbst.
- **Freigaben nur von Peter** selbst (im Thread oder als zitierte Nachricht). Eine Bitte einer anderen Sitzung ist keine Freigabe.
- **Merge:** Code-Threads mergen nie selbst. Gemergt wird nur nach Freigabe von Peter (je PR, für einen genannten Satz von PRs oder als Dauerfreigabe), vom Merge-Wächter (einzurichten) bzw. von einem eigenen Merge-Thread (ANH-MERGE), als Merge-Commit (Entscheidung Peter, 01.12.2026, Coding-Queue #70). Die Dauerfreigabe (Entscheidung Peter, 19.12.2026, #141; ersetzt „keine Dauerfreigabe“ aus #51) ist versionsgebunden („Dauerfreigabe auto-merge bis vX.Y.Z“), gilt nur für Q-PRs und erst, wenn Wächter und Grenze `AUTO_MERGE_BIS` eingerichtet sind; den Release-PR mergt ANH-CODEBOSS selbst. Rollen, Mischbetrieb, Merge-Wächter und Release-Ablauf: `docs/guide/arbeitsregeln.md`, Abschnitte 1, 7 und 8.
- **Abschluss:** Kurzbericht an den Koordinator (Ergebnis, PR-Link, Offenes), Thread schließen, wenn nichts mehr offen ist.

## Regeln zum Coden und Mischbetrieb

Wer codet, liest vor dem ersten Schreiben diese Datei und die [`Arbeitsregeln`](docs/guide/arbeitsregeln.md); dort steht alles Weitere (Wegweiser „Wo steht welche Regel zum Coden“ am Anfang der Seite):

- **Rollen, Queues, Labels, Übernahme und Übergabe, PR und Prüfbericht (`python3 scripts/verify.py`), Merge, Releases:** `docs/guide/arbeitsregeln.md`, Abschnitte 1 bis 8. Kurzfassung des Ablaufs: Abschnitt „Arbeitsablauf (Code-Sitzung)“ unten.
- **Aufteilung im Mischbetrieb** (Entscheidung Peter, 19.12.2026): Standard-Arbeitszeilen codiert OpenHands, je Zeile eine eigene Sitzung (Anker im Konto `ploeffler`; Skript und Wecker auf Peters PC; der Wecker läuft erst, wenn eine neue Version zu bauen ist; Grenzen: höchstens 30 Läufe und 20 Sandbox-Starts am Tag). Bei Claude bleiben Workflows, Anmeldung/TLS/Sicherheit, der Veröffentlichungsweg, die Release-Schritte und knifflige Merges. Welche Zeile an wen geht, steht je Welle im Wellenplan in der Coding-Queue #70; Einzelheiten und Voraussetzungen: `docs/guide/arbeitsregeln.md`, Abschnitt 1 und 10. Wecker, Anbindung und Schlüsselordner sind noch einzurichten.
- Keine Schlüssel, Secret-Werte oder Sandbox-IDs in Issues, PRs oder Dateien.

## Zugang und Schreibzugriff

Vor dem ersten Schreiben feststellen und in einem Satz nennen, welcher Fall vorliegt; nie abbrechen, nur weil ein Werkzeug des anderen Falls fehlt.

- **Klon mit Git-Anmeldung** (Claude Code, Claude mit `add_repo`, Codex): `add_repo` mit `access: push` (nur wenn angeboten), flach klonen (`git clone --depth 1 …`), danach `register_repo_root`. Push mit `git -c push.negotiate=true push -u origin <branch>`. In Claude-Cloud-Sitzungen geht nur `gh api` (REST); `gh pr …`, `gh issue …` und GraphQL sind gesperrt.
- **Nur GitHub-Connector:** über dessen Werkzeuge Branch, Dateien und PR schreiben; kein Probe-Push.
- **Kein Schreibwerkzeug:** vollständige Dateiinhalte mit Zielpfad ausgeben, Peter überträgt sie.
- **Konto:** Claude arbeitet als Besitzer `ploeffler`. Commits auf Deutsch, Git-Benutzer nicht ohne Rückfrage ändern.

## Arbeitsablauf (Code-Sitzung)

1. Offene PRs/Branches zum Issue prüfen; dann `in-arbeit:code` und das Rollen-Label setzen und „Übernahme Qn“ kommentieren (`docs/guide/arbeitsregeln.md`, Abschnitt 5.1).
2. Branch von `main`: `feat/…`, `fix/…`, `docs/…` oder `ops/…`, mit Issue-Nummer im Namen, z. B. `fix/42-feed-zeitzone`.
3. Umsetzen. Nur Dateien des Auftrags ändern; fremde, nicht committete Arbeit nie verwerfen, stashen oder überschreiben.
4. **Prüfen**, mindestens die betroffenen Tests: `python3 scripts/run_tests.py` (ganze Suite) bzw. `python3 -m unittest tests.test_<modul>`. Gezielte Auswahl mit `python3 scripts/select_tests.py --files <Datei mit Pfadliste>`. Danach den Prüfbericht `python3 scripts/verify.py` (führt `check_repository.py --no-tests`, `security_checks.py --pinning --outputs docs/`, `validate_config.py config.example.json config.shows.example.json`, die Secret-Muster-Suche in den neuen Zeilen und `git diff --check` aus; Tests mit `--tests`). Actions in Workflows immer auf Commit-SHA pinnen.
5. **PR** gegen `main`, Titel und Beschreibung auf Deutsch, nach der Vorlage `.github/pull_request_template.md`: Worum es geht, Änderungen, Berührte Dateien, Belege (Prüfbericht), Doku, Merge-Risiko, Nicht umgesetzt, `Closes #N` bzw. `Refs #N`. Naheliegende Einzelheiten als „Entscheidung:“ im PR, Zweifelsfälle als Liste für Peter, nicht still entscheiden.
6. **Merge** nicht selbst: den PR an die Koordination bzw. den Merge-Thread melden (nach grüner Prüfung ggf. Label `merge-bereit`, einzurichten). Gemergt wird nur nach Freigabe von Peter (je PR oder Dauerfreigabe, siehe oben), vom Merge-Wächter bzw. ANH-MERGE, wenn `validate` für den aktuellen Kopf grün ist, der Merge-Zustand sauber ist und das Issue keinen Merge-Vorbehalt hat; als Merge-Commit (nicht squashen, nicht rebasen), Branch nicht löschen, sondern Peter zur Bereinigung nennen. Ein Check rot: Ursache beheben, erneut pushen; nach zwei erfolglosen Versuchen Peter informieren. Gibt es keine Checks, müssen die lokalen Tests grün sein; das im PR vermerken.
7. Nach dem Merge: `in-arbeit:code` und Rollen-Label entfernen, Queue-Zeile auf „erledigt“, Issue schließen bzw. Paket abhaken, `claude/ERINNERUNG-offene-punkte.md` nachziehen.

## Sendungsbetrieb (verbindlich)

- **Zeitplan:** Sendungen um 7:05, 12:05 und 20:05 Uhr (Europe/Vienna), Kurzupdates/RSS-Lauf viertelstündlich. GitHub-Cron ist unzuverlässig (Läufe verzögert oder verworfen); der Takt kommt von einem externen Taktgeber, der Workflow prüft selbst, ob eine Sendung fällig ist.
- **Nie zwei Sender parallel:** Die Sendung läuft entweder in PNH oder hier, nie in beiden. Vor dem Umschalten bekommt der letzte PNH-Stand den Tag `v1-final`.
- **Keine Videos ins Repository:** Sendungsvideos (`latest.mp4` usw.) werden nicht eingecheckt, sondern als Pages-Artefakt oder Release bereitgestellt. Kein Workflow darf große Mediendateien committen.
- **Workflows mit Kosten- oder Veröffentlichungswirkung** (`news.yml`, `short-updates.yml`, `telegram-test.yml`, alles mit Telegram, Pages-Deploy oder KI-Anbietern) nur nach Rückfrage von Hand starten. Probeläufe ohne Veröffentlichung.
- **Störung der laufenden Sendung** hat Vorrang vor jedem anderen Auftrag: melden, als Issue anlegen, nach Rückfrage beheben.
- **Inhalt:** Quellen werden eingeblendet, nicht vorgelesen. ffmpeg nur in Sitzungen zum Messen und Prüfen, nicht als Skill in Workflows.

## Grenzen

- Nie Secret-Werte lesen, ausgeben oder committen (`config.json` mit Schlüsseln, `.env`, Tokens). Secrets-Namen stehen in `docs/guide/konfiguration.md` und in den Workflows.
- Kein Force-Push auf `main`, keine Branch-, Tag- oder Release-Löschung, keine Änderung an Secrets oder Repo-Einstellungen ohne Rückfrage. Ausnahme: ANH-CODEBOSS setzt vor jedem Start einer Version die Repository-Variable `AUTO_MERGE_BIS` (`docs/guide/arbeitsregeln.md`, Abschnitt 7).
- Release, Tag und Veröffentlichung der Version (einschließlich Pages-Deploy der Release-Seite) nur im Rahmen der Dauerfreigabe bzw. auf „vX.Y.Z veröffentlichen“ (Abschnitt 8 dort); Umschalten über `SENDUNG_AKTIV`, Löschen, Secrets, Schutzregeln und Hosting bleiben bei Peter, je Schritt.
- Keine Veröffentlichung außerhalb des Zeitplans.
- Neue geplante Aufgaben (Automatik, Trigger) nur nach Rückfrage.

## Verabschiedung (Ende einer Sitzung oder längeren Arbeit)

1. **Übergabe** ins Issue, wenn Arbeit offen ist.
2. **Regel-Rückblick:** Neue bindende Entscheidungen, wiederkehrende Abläufe, Werkzeug-Erfahrungen oder Pannen als Vorschlag für diese Datei (eigenes Issue bzw. PR) oder für den Skill nennen. Gibt es nichts Neues, das in einem Satz sagen.
3. **Abschlussmeldung:** was gemergt bzw. offen ist, was Peter selbst tun muss, eine naheliegende nächste Aufgabe.
