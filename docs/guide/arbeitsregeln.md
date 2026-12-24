# Arbeitsregeln für Sitzungen und Threads

Diese Seite ist die eine Stelle für die Arbeitsregeln in `ploeffler/autonewshost`: Rollen, Queues, Labels, Übernahme und Übergabe, Pull Requests, Prüfbericht, Merge, Planung, Releases und Messung. Sie gilt für jede KI-Sitzung (Claude im Projekt mit Threads, Claude Code, Codex) und für Peter als Betreiber.

- **Einstieg** bleibt [`START.md`](../../START.md) (Wiedereinstieg, Zugang, Sendungsbetrieb, Grenzen). `AGENTS.md` und `CLAUDE.md` verweisen hierher und pflegen die Regeln nicht doppelt.
- **Rangfolge:** Eine neuere Entscheidung von Peter im Issue geht vor; sonst gelten `START.md` und diese Seite gemeinsam. Der Sendungsschutz und die Grenzen in `START.md` bleiben in jedem Fall unverändert.
- **Grundlage:** Entscheidung Peter, 01.12.2026 (Coding-Queue #70): Merge-Commit statt Squash, kein Selbst-Merge durch Code-Threads, Rollenpräfix `ANH-`. Entscheidung Peter, 01.12.2026: Planungspakete in einer eigenen Planungs-Queue (#132). Entscheidung Peter, 19.12.2026 (#141, Coding-Queue #70, Q19; Quelle: Coding-Regeln, Abschnitte 3, 6, 13 und 14): Die Entscheidung vom 01.12.2026 (#51, „keine Dauerfreigabe“) ist durch die versionsgebundene Dauerfreigabe nach Abschnitt 7 ersetzt; sie gilt bis zum Erreichen der jeweiligen Version und nur für die Q-PRs (Aufträge der Coding-Queue). Den Release-PR mergt ANH-CODEBOSS selbst. Der echte Release-Lauf darf die Seite per Pages-Deploy bereitstellen (gedeckt durch „vX.Y.Z veröffentlichen“ bzw. die Dauerfreigabe); Umschalten über `SENDUNG_AKTIV`, Löschen, Secrets, Schutzregeln und Hosting bleiben bei Peter, je Schritt.
- **Einzurichten:** Werkzeuge, die diese Regeln voraussetzen und im Repository noch fehlen, stehen mit dem Zusatz „einzurichten“ (Verzeichnis: Abschnitt 10). Die jeweilige Regel gilt erst, wenn das Werkzeug da ist; bis dahin gilt der bisherige Ablauf (Merge je PR nach ausdrücklicher Freigabe von Peter, Release auf Ansage).
- **Herkunft:** übernommen aus dem Arbeitssystem von GhostWriter (Übergabe-Datei „Arbeitssystem aus GhostWriter für autonewshost“, Kommentar in #70) und auf autonewshost zugeschnitten.

## Wo steht welche Regel zum Coden

Wegweiser für neue Sitzungen; die Regeln selbst stehen nur an der genannten Stelle.

| Thema | Wo |
|---|---|
| Wiedereinstieg, Rolle, Zugang, Sendungsbetrieb, Grenzen | [`START.md`](../../START.md), Abschnitt 0 und folgende |
| Rollen, Rechte, Mischbetrieb (OpenHands und Claude), Sandbox-Regel, Lebenszeit einer Sitzung | Abschnitt 1 |
| Queues Q/A/P, Stände, Startnachrichten | Abschnitt 2 |
| Labels `in-arbeit:*`, `merge-bereit` | Abschnitt 3 |
| Gemeinsame Dateien, Parallelität | Abschnitt 4 |
| Übernehmen, Branch und Commits, Prüfen (`verify.py`, Tests), PR-Aufbau, Übergabe, Konflikte, Verbote | Abschnitt 5 |
| Umsetzungsvorlage, Freigabe eines Auftrags, Wellenplanung, Vorabprüfung | Abschnitt 6 |
| Merge, Dauerfreigabe, Merge-Wächter, `AUTO_MERGE_BIS` | Abschnitt 7 |
| Release vorbereiten und veröffentlichen | Abschnitt 8 |
| Messung, Verbrauch, CI-Analyse | Abschnitt 9 |
| Werkzeuge, die noch einzurichten sind | Abschnitt 10 |
| Verteilung der einzelnen Zeilen auf OpenHands oder Claude (je Welle) | Wellenplan in der Coding-Queue #70 (Kommentare „Wellenplan“ und „Nachtrag“); hier nicht abgeschrieben |

## 1. Rollen

Präfix **`ANH-`**, damit die Threads nicht mit den GhostWriter-Rollen (`GW-…`) im selben Konto verwechselt werden.

| Rolle | Wo | Aufgabe | Darf | Darf nicht |
|---|---|---|---|---|
| **ANH-PLAN** | Projekt-Chat oder Planungs-Thread | planen, mit Peter entscheiden, Aufträge als Umsetzungsvorlage im Issue schreiben, die Queues pflegen, Stand „bereit“ nach Peters Freigabe setzen | lesen, Issues anlegen und kommentieren, Labels, Meilensteine | Branch, Commit, Push, PR, Merge, PR schließen; Regeldateien im Repository selbst ändern (die schreibt sie als Auftrag) |
| **ANH-CODEBOSS** | eigener Thread bei Anthropic, Koordinator des Claude-Projekts (startet die Threads; zugleich ANH-PLAN); stärkeres Modell | Aufträge auf Threads verteilen, Übersicht führen (Aufträge, Wellen, offene PRs, Entscheidungen), Vorabprüfung vor jeder Welle, pausierte Worker wecken, freigegebene PRs an ANH-MERGE geben; im Rahmen der Dauerfreigabe (Abschnitt 7) Wellen verteilen, `AUTO_MERGE_BIS` setzen, den Release-PR selbst mergen sowie Tag und Release veröffentlichen | wie ANH-PLAN | Freigaben erteilen, Aufträge selbst umsetzen, Q-PRs selbst mergen |
| **ANH-CODE**, **ANH-CODE-2** bis **ANH-CODE-5** | Threads im Claude-Projekt (oder Claude Code, Codex, OpenHands); ANH-CODE-4 und -5 sind einzurichten | genau einen Auftrag der Coding-Queue umsetzen, testen, PR öffnen und melden (Spalte „Bearbeiter“) | Branch, Commit, Push, PR | mergen, Planungsentscheidungen, in der Queue mehr als die eigene Zeile ändern |
| **ANH-AGENT** | Thread im Claude-Projekt | Aufträge der Agent-Queue umsetzen | wie ANH-CODE | wie ANH-CODE; Produkt-, Meilenstein- oder Prioritätsentscheidungen |
| **ANH-MERGE** | Thread im Auftrag von ANH-CODEBOSS; daneben der Merge-Wächter (Abschnitt 7, einzurichten) | einen freigegebenen PR (Freigabe je PR, für einen Satz von PRs oder Dauerfreigabe nach Abschnitt 7) als Merge-Commit mergen (Bedingungen in Abschnitt 7) | mergen, nur freigegebene PRs | PRs ändern oder nachbessern; bei Rot oder Konflikt mergen statt melden |
| **ANH-KALK** | Kalkulations-Thread, nur lesend | Messprotokoll führen (Abschnitt 9) | lesen, Kommentar oder Text im Kalkulations-Issue | Queues ändern, Zeilen mit `in-arbeit:code` anfassen, mergen |

Grundregeln für alle:

- Jede Sitzung nennt in ihrer ersten Antwort in einem Satz ihre Rolle. Die Rolle wechselt innerhalb einer Sitzung nie; ein Wechsel geht nur über eine Übergabe und eine neue Sitzung. Ein „mach das hier gleich“ macht aus einer Planungssitzung keine Code-Sitzung.
- Verlangt jemand etwas, das zu einer anderen Rolle gehört, sagt die Sitzung das in einem Satz und hält den Auftrag als Kommentar bzw. Übergabe im Issue fest, statt ihn selbst auszuführen.
- **Freigaben gibt nur Peter**, ausdrücklich: im Thread, als zitierte Nachricht oder per Klick auf eine Entscheidungskarte. Eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Ein PR, ein Upload oder ein grüner Check ist keine Freigabe.
- In einem Claude-Projekt: ein Thread je Auftrag (Issue bzw. Paket), bis zu fünf Code-Threads (ANH-CODE bis ANH-CODE-5) plus ANH-MERGE parallel, nie zwei an denselben Dateien. ANH-CODE-4 und -5 sind einzurichten (Rollen-Labels `in-arbeit:anh-code-4`, `in-arbeit:anh-code-5`).
- **ANH-CODEBOSS** ist ein eigener Thread bei Anthropic, nicht über den Wecker. Er verteilt freie Zeilen an freie Coder, zeigt die Auftragsliste in jedem Bericht, plant die Wellen bis zur Veröffentlichung und meldet nur Ergebnisse und echte Blocker. Er ersetzt Peters Auftrag nie durch einen eigenen Plan und weckt pausierte Worker aktiv. Für ANH-CODEBOSS und das Release wird ein stärkeres Modell verwendet; Release-Schritte und knifflige Merges macht Claude.
- **Mischbetrieb zur Schonung der Limits (einzurichten):** Standard-Arbeitszeilen codiert OpenHands, je Zeile eine eigene Sitzung. Geweckt wird über einen Wecker-Thread auf Peters Rechner; der Wecker weckt nur.
  - **Aufteilung (Entscheidung Peter, 19.12.2026: „ANH-CODEs laufen bei OpenHands“):**
    - **OpenHands:** Standard-Arbeitszeilen mit klar umrissenen Dateien, Tests und Doku (Stufe gering oder mittel). Je Zeile eine eigene Sitzung; Spur und Rollen-Label (ANH-CODE bis -5) bleiben wie in der Queue-Tabelle. Der Anker der Sitzungen liegt im Konto `ploeffler`. Das Skript und der Wecker laufen auf Peters PC. Der Wecker läuft erst, wenn eine neue Version zu bauen ist; ohne offene Version weckt er nicht.
    - **Claude:** Workflows, Anmeldung, TLS und Sicherheit, der Veröffentlichungsweg der Sendung (einschließlich Pages-Ausgabe), die Release-Schritte sowie knifflige Merges und Konfliktbehebung. Merges, die die Sendung berühren, nur zwischen den Sendungen (Abschnitt 7).
    - **Welche Zeile an wen geht,** steht je Welle im Wellenplan in der Coding-Queue #70 (Nachträge); diese Seite schreibt die Zeilenliste nicht ab. Im Zweifel gilt Claude. Ein Wechsel der Ausführung ist eine Entscheidung von Peter, nicht der Planung.
    - Für OpenHands gelten dieselben Regeln wie für jede Code-Sitzung (Abschnitt 5): kein Merge, PR mit Prüfbericht, Übergabe über die Queue. Docker-Daemon und Netz sind in deren Sandbox nicht vorausgesetzt; Nicht-live-Geprüftes steht im PR als „nicht live geprüft“.
    - Bis Wecker, Anbindung und Schlüsselordner eingerichtet sind (Abschnitt 10, Nr. 5), laufen OpenHands-Zeilen nicht; ob sie bis dahin als Claude-Threads starten, entscheidet Peter.
  - Takt: alle 5 Minuten. Grenzen: höchstens 30 Läufe am Tag, hart höchstens 20 Sandbox-Starts am Tag. Stopp, sobald die Kosten über 0 liegen.
  - Ablauf je Weckruf: `POST /api/v1/sandboxes/{id}/resume`, dann `POST /api/v1/app-conversations/{id}/send-message` mit `run: true` (vollständige UUID; bei `409` vorher `resume`). Die Antwort kommt über `/api/v1/conversation/{id}/events/search`. Die Queue ist ein Protokoll, kein Wecker.
  - Der Schlüssel steht nur in der Datei `.OPENHANDS_API_KEY` im Projektordner. Sein Wert wird nie gezeigt, geloggt, committet oder in Issues genannt.
  - Peters Entscheidungen zu Coderzahl, Takt und Grenzen werden sofort umgesetzt.
  - Einzurichten: Wecker-Thread, OpenHands-Anbindung für autonewshost, Ordner mit `.OPENHANDS_API_KEY`.
- **Rollenregister (einzurichten):** eine kurze Liste (Rolle, Sitzungs-UUID, Stand) als Kommentar in der Coding-Queue #70. Ist ein Gespräch beendet, wird nur die betroffene Zeile getauscht; Auftrag, Wecker und Karte ändern sich nicht.
- **Sandbox-Regel:** Jeder Worker-Thread hat eine eigene Sandbox. Nur ANH-CODEBOSS entfernt sie (nicht nur pausieren, nicht der Worker selbst), sobald alle Aufträge des Workers beendet, die Übergabe gesichert und kein Anschlussauftrag offen ist. ANH-CODEBOSS selbst bleibt bestehen. Pausierte Sandboxes werden beim Senden fortgesetzt, ohne neue Sandbox.
- **Lebenszeit einer Sitzung:** Der Chat ist nicht der Speicher; was gilt, steht im Repository (Auftrags-Issue, PR, Queue-Zeile, letzte Übergabe). Ein Thread je Auftrag, Neustart ist der Normalfall. Eine Sitzung übergibt sofort, wenn der Verlauf verdichtet wurde oder der Kontext fast voll ist, der Chat dem Repository widerspricht, zwei Weckversuche gescheitert sind, zwei Stunden ohne Fortschritt vergingen oder Peter es verlangt. Widersprechen sich Meldung und Repository, gilt das Repository; der Widerspruch steht in der Übergabe. Kurzbefehl `stop, gesichert übergeben` (nur von Peter): sofort anhalten, Stand sichern (Branch gepusht, Entwurf-PR oder PR-Kommentar), Übergabe mit `Weiter:` ins Auftrags-Issue, drei Zeilen an Peter. Der Befehl ist keine Freigabe und kein Merge.
- Neue Threads bekommen ihre Rolle bei der Übergabe ausdrücklich genannt.

## 2. Queues

Drei dauerhaft offene Issues. Ein Auftrag steht **nur in einer** Queue; verschoben wird nur durch ANH-PLAN. Nummern laufen fortlaufend und werden nie wiederverwendet.

| Queue | Issue | Nummern | Für |
|---|---|---|---|
| Coding-Queue | #70 | Q1, Q2, … | ANH-CODE, ANH-CODE-2 bis ANH-CODE-5 (Branch, PR) |
| Agent-Queue | #71 | A1, A2, … | ANH-AGENT (Branch, PR) |
| Planungs-Queue | #132 | P1, P2, … | ANH-PLAN; Ergebnis ist Planung, kein Branch, kein PR |

Jede Queue führt eine Tabelle mit den Spalten Nr, Auftrag, Hängt ab von, Parallel, Stand, Bearbeiter, Übergabe.

- **Stände:** `angelegt, nicht freigegeben` → `bereit` (setzt nur ANH-PLAN nach Peters Freigabe) → `in Arbeit (Rolle, Branch)` → `PR #… offen` → `erledigt (PR #…, Merge sha)`; außerdem `wartet (auf …)`, `bereit, gebündelt (mit …)`, `zurückgestellt (bis …)`.
- **Parallel:** „ja“ = berührt andere Dateien als die übrigen laufenden Aufträge; „nein zu Qx“ = nur nacheinander; „Welle n, Spur X“ = Planung nach Wellen.
- **Auftrag nehmen:** den in der Startnachricht genannten, sonst den obersten mit Stand „bereit“, dessen Abhängigkeiten erledigt sind und dessen Spalte „Bearbeiter“ zur eigenen Rolle passt. Aufträge mit Stand „angelegt, nicht freigegeben“ nie nehmen.
- In der Tabelle ändert eine Code-Sitzung **nur die eigene Zeile** und liest den Issue-Text vorher frisch.
- **Startnachrichten:**
  - Code: „Code-Sitzung (ANH-CODE) für ploeffler/autonewshost. Auftrag: Coding-Queue #70, Q<n>. Lies START.md, den Issue samt letzter Übergabe und arbeite danach. Nicht mergen.“
  - Agent: dasselbe mit „(ANH-AGENT)“ und „Agent-Queue #71, A<n>“.
  - Planung: „Planungssitzung (ANH-PLAN) für ploeffler/autonewshost. Auftrag: Planungs-Queue #132, P<n>. Lies START.md und den Issue samt letzter Übergabe und arbeite danach. Kein Branch, kein PR.“

## 3. Labels

| Label | Bedeutung |
|---|---|
| `in-arbeit:code` | wird gerade in einer Code-Sitzung umgesetzt; Issue-Text nicht mehr umschreiben, nur kommentieren |
| `in-arbeit:anh-code`, `in-arbeit:anh-code-2`, `in-arbeit:anh-code-3`, `in-arbeit:anh-code-4` (einzurichten), `in-arbeit:anh-code-5` (einzurichten), `in-arbeit:anh-agent` | Rollen-Label: welcher Thread den Auftrag hat |
| `merge-bereit` (einzurichten) | PR ist zum Merge bereit; setzen Code-Threads nach grüner Prüfung, ANH-CODEBOSS nach Freigabe und Peter jederzeit; der Merge-Wächter wertet es aus (Abschnitt 7) |
| `braucht-entscheidung` | wartet auf eine Entscheidung von Peter |
| `auto-ok` | ohne Rückfragen umsetzbar; wird nicht über die Queues bearbeitet |
| `chore`, `bug`, `enhancement`, `test` | Art des Auftrags (Wartung und Regeln, Fehler, neue Funktion, Testdaten und Abnahme) |

- `in-arbeit:code` und **genau ein** Rollen-Label werden **gemeinsam** mit dem Übernahme-Kommentar gesetzt und **gemeinsam** nach dem Merge entfernt, der das Issue abschließt. Bei Teilumsetzung bleiben sie, solange weitergearbeitet wird.
- Trägt ein Issue `in-arbeit:code`, wird sein Text nicht mehr umgeschrieben; Ergänzungen nur als Kommentar. ANH-PLAN und ANH-KALK fassen solche Zeilen in den Queues nicht an.
- Labels werden mit `gh api repos/ploeffler/autonewshost/labels` (REST) angelegt; `gh label` ist in Claude-Cloud-Sitzungen gesperrt. Die Labels `status:*` und `package:*` aus der Übernahme aus PNH sind davon unabhängig.

## 4. Gemeinsame Dateien und Parallelität

Gemeinsame Dateien werden nie gleichzeitig von zwei Threads geändert. Der zweite Thread wartet auf den Merge des ersten oder meldet das an ANH-CODEBOSS; er verteilt sich nie selbst um. Geprüfte Liste (Stand 01.12.2026):

- **Konfiguration und Schema:** `config.schema.json`, `config.json`, `config.example.json`, `config.shows.example.json`, `scripts/validate_config.py`
- **Abhängigkeiten und Pins:** `requirements*.txt` (mit `requirements-constraints.txt`), `planning/action-pins.json`
- **Workflows:** `.github/workflows/validate.yml`, `news.yml`, `short-updates.yml` (Sendung) sowie die übrigen Workflows, die auf `main` committen; dazu `.github/workflows/merge-watch.yml`, `release-prepare.yml` und `release.yml` (alle einzurichten)
- **Zentrale Module:** `scripts/produce_show.py`, `scripts/generate.py`, `scripts/collect_news.py`, `scripts/run_tests.py`, `scripts/select_tests.py`, `scripts/merge_watch.py` und `scripts/release.py` (beide einzurichten)
- **Regeln:** `START.md`, `AGENTS.md`, `CLAUDE.md`, `docs/guide/arbeitsregeln.md`, `.github/pull_request_template.md`, `scripts/verify.py`, `claude/ERINNERUNG-offene-punkte.md`, `docs/guide/index.md`
- **Erzeugte Dateien, die Workflows auf `main` committen:** `docs/` (von `news.yml`, darunter `docs/index.html`, `docs/*.json`, `docs/feed.xml`), `.state/`, `demos/newsshow-demo.*`

Regeln dazu:

- Jeder Auftrag und jeder PR nennt die Dateien, Schemas und Konfigurationen, die er berührt.
- Vor einem eigenen Änderungspaket mit `gh api repos/ploeffler/autonewshost/compare/main...<branch>` nachsehen, welche Dateien parallele Branches berühren.
- Erzeugte Dateien werden nach einem Merge neu erzeugt, nie von Hand aufgelöst.

## 5. Regeln für Code-Sitzungen (ANH-CODE, -CODE-2 bis -CODE-5, ANH-AGENT)

### 5.1 Übernehmen

- Vorher die Queues samt neuester Kommentare lesen, offene PRs und Branches mit der Issue-Nummer prüfen, Issues mit `in-arbeit:code` und die Dateien laufender Branches beachten. Gibt es schon `in-arbeit:code`, einen offenen PR oder Branch mit der Nummer: nicht nehmen, in der Queue kurz begründen.
- Kommentar **„Übernahme Qn“** bzw. „Übernahme An“ im Ziel-Issue: Rolle, Thread bzw. Sitzung, Branch, vorgesehene Dateien, Startzeit (Wien). Zugleich `in-arbeit:code` und das Rollen-Label setzen und die eigene Queue-Zeile auf „in Arbeit“.
- Danach erneut auf konkurrierende Übernahme prüfen. Bei Konkurrenz: stoppen, ANH-PLAN informieren, nichts selbst umverteilen.

### 5.2 Branch und Commits

- Ein Thread = ein Branch = ein offener PR. Vom aktuellen `main` abzweigen; Namen `feat/`, `fix/`, `docs/`, `ops/`, `chore/` mit Issue-Nummer und Kurzname, z. B. `fix/42-feed-zeitzone`. Baut der Auftrag auf einem offenen PR auf: von dessen Branch abzweigen und im PR „Baut auf #N auf“ nennen.
- Commits, PR-Texte und Issues auf Deutsch. Commit-Titel beginnt mit `#<Issue>:` (z. B. `#42: Zeitzone der Feeds korrigiert`). Git-Benutzer nicht ohne Rückfrage ändern.
- Nur Dateien des Auftrags ändern; fremde, nicht committete Arbeit nie verwerfen, stashen oder überschreiben. Branches nicht löschen, sondern die Liste Peter nennen.

### 5.3 Prüfen vor dem PR

- **Gezielte Tests:** `python3 scripts/select_tests.py --files <Datei mit Pfadliste>` zeigt die betroffenen Module, dann `python3 -m unittest tests.test_<modul>`. Die ganze Suite (`python3 scripts/run_tests.py`) im Release-PR, beim Handstart oder im Zweifel. Tests nie überspringen oder abschalten.
- **Prüfbericht:** nach dem Commit `python3 scripts/verify.py` ausführen und den vollständigen Bericht unter „Belege“ in den PR übernehmen. Das Skript führt nacheinander `check_repository.py --no-tests`, `security_checks.py --pinning --outputs docs/`, `validate_config.py config.example.json config.shows.example.json`, die Secret-Muster-Suche in den hinzugefügten Zeilen gegenüber `origin/main` (meldet nur Muster und Fundstelle, nie den Wert) und `git diff --check` aus und bricht beim ersten harten Fehler ab. Tests laufen nur mit `--tests` (dann `run_tests.py`). Gesamturteil „bereit für PR“ oder „nicht bereit“; `--out <datei>` schreibt den Bericht zusätzlich in eine Datei, `--base <ref>` ändert die Vergleichsbasis.
- Actions in Workflows auf Commit-SHA pinnen. Einen Build-Schritt gibt es nicht.
- Den Diff von Hand durchsehen: unerwünschte Änderungen, Fehlerbehandlung, Randfälle.
- `validate` auf GitHub muss für den aktuellen Kopf grün sein; er läuft bei jedem Push in einen PR neu und fasst die Teilprüfungen zusammen (`scope`, `policy`, `python-tests`, `browser-tests`, `mark-validated`). Die Code-Sitzung wartet nicht darauf, sondern bessert bei Rot nach.
- **Sendung:** Workflows mit Kosten- oder Veröffentlichungswirkung (`news.yml`, `short-updates.yml`, `telegram-test.yml`, Pages-Deploy, KI-Anbieter) nie zum Testen starten. Nur live oder am Gerät Prüfbares steht im PR als „nicht live geprüft“ bzw. unter Handprüfung und wird nie als bestanden gemeldet.

### 5.4 Pull Request

Titel auf Deutsch. Die Beschreibung hat **diese Teile in dieser Reihenfolge**; gibt es zu einem Teil nichts, steht „keine“. Die Vorlage [`.github/pull_request_template.md`](../../.github/pull_request_template.md) bietet GitHub beim Anlegen eines PR an.

1. **Worum es geht** – Auswirkung für Zuschauer, Betreiber oder Peter; Auftrag (Issue, Qn/An)
2. **Änderungen**
3. **Berührte Dateien** – Dateien, Schemas, Konfigurationen, Workflows; gemeinsame Dateien ausdrücklich
4. **Belege** – Prüfbericht von `verify.py`, gezielte Tests mit Ergebnis, was nicht lief bzw. nicht live geprüft ist
5. **Doku** – betroffene Anleitungen; Vermerk für das nächste Release oder „keine“
6. **Merge-Risiko** – niedrig, mittel oder hoch mit Begründung; Auswirkung auf die laufende Sendung
7. **Nicht umgesetzt** – Punkt mit Grund oder „keine“
8. `Closes #N` nur, wenn nichts mehr zu prüfen ist; folgt eine Abnahme oder Handprüfung, `Refs #N`

- Offene Einzelheiten entscheidet die Code-Sitzung mit der naheliegenden Lösung und nennt sie im PR als **„Entscheidung: …“**. Nur bei teurem oder mehrdeutigem Umfang nachfragen, als Kommentar im Issue.
- Keine Planungsentscheidungen (Meilensteine, Reihenfolge der Queue, Umsetzungsvorlagen umschreiben).
- **Aufwandsstufe:** Die Code-Sitzung arbeitet mit der von ANH-PLAN je Zeile eingetragenen Stufe (gering, mittel, hoch) und hebt sie nicht selbst an. Zeigt sich eine unklare Ursache oder eine versteckte Wechselwirkung, meldet sie das in der Übergabe und fragt Peter. Die Stufe steht in der Übergabe neben dem Verbrauch.
- Code-Threads setzen nach grüner Prüfung das Label `merge-bereit` (einzurichten, Abschnitt 7).
- Den offenen PR melden (Nummer, Auftrag, berührte Dateien) an ANH-CODEBOSS bzw. ANH-MERGE, nicht auf die CI warten und den nächsten Auftrag ohne gemeinsame Dateien nehmen. Bei roter CI bessert der Thread nach, der den PR geschrieben hat.

### 5.5 Übergabe

Kommentar **„Übergabe Qn“** bzw. „Übergabe An“ im Queue-Issue, Link im Ziel-Issue; auch wenn der Auftrag nicht fertig ist:

```markdown
**Übergabe Q<n>** – <Rolle>, <Datum, Uhrzeit Wien>
- Branch: `<branch>` · PR: #<n> · letzter Commit: `<sha>`
- Prüfbericht: <Urteil, Link zum PR>
- Stand: <fertig / Teilumsetzung: was fehlt>
- Offene Punkte / Handprüfung: <…>
- Nächster Schritt: <wer, was>
- Weiter: <ein Satz, nur bei Wechsel der Sitzung>
- Verbrauch: Start <Zeit>, Ende <Zeit>, Laufzeit <h:mm> (davon Tests/Warten <…>), Anläufe <n> (Wiederholungen: Grund), Kosten/Limitverbrauch <Wert oder „nicht verfügbar“>, Aufwandsstufe <gering/mittel/hoch>
```

- **Verbrauch messen ist Pflicht:** Start, Ende, Laufzeit, Anläufe immer; Kosten und Anteil am Sitzungs- oder Wochenlimit, soweit die Umgebung sie zeigt. Nicht Verfügbares als „nicht verfügbar“, **nichts schätzen**.
- Bleibt Arbeit offen, zusätzlich ein Satz in `claude/ERINNERUNG-offene-punkte.md`.

### 5.6 Konflikte

1. Zuerst `main` normal in den eigenen PR-Branch mergen. Nie Force-Push, nie fremde Branches ändern, nie einen leeren Commit oder Schließen und Öffnen des PR, um die CI anzustoßen.
2. Erzeugte Dateien nach dem Merge neu erzeugen, nie von Hand auflösen.
3. Für den neuen Kopf muss `validate` grün sein; eine alte grüne CI zählt nicht. Ein Push mit `GITHUB_TOKEN` löst keine Folgeworkflows aus.
4. Geht es nicht: Patch samt Basis-SHA und Blocker sichern, an ANH-PLAN übergeben, mit unabhängiger freigegebener Arbeit weitermachen.

### 5.7 Nie

Selbst mergen (auch bei Dauerfreigabe: gemergt wird nur vom Merge-Wächter bzw. ANH-MERGE, den Release-PR mergt ANH-CODEBOSS), Tags oder Releases anlegen (das tut nur ANH-CODEBOSS im Rahmen der Dauerfreigabe, Abschnitt 8), Pages oder Website veröffentlichen, Workflows mit Kosten- oder Veröffentlichungswirkung starten, Force-Push, Tests überspringen, Secret-Werte lesen oder ausgeben, Repo-Einstellungen, Rulesets, Secrets oder Variablen ändern (Ausnahme: ANH-CODEBOSS setzt vor jedem Start einer Version die Repository-Variable `AUTO_MERGE_BIS`, Abschnitt 7), Branches, Tags oder Releases löschen, andere Repositories anfassen (PNH nur lesen und nur, wenn der Auftrag es nennt).

## 6. Regeln für ANH-PLAN

### 6.1 Umsetzungsvorlage im Issue

Jedes Ziel-Issue enthält alles, was die Umsetzung braucht, ohne Chatverlauf:

```markdown
## Ziel
<aus Sicht von Zuschauer oder Betreiber>

## Entscheidungen
- Entscheidung Peter, <Datum>: …
- offen: … (ausdrücklich als offen)

## Umsetzung
<betroffene Stellen, Datenmodell mit Beispiel, Befehle, Dateien und Workflows>

## Grenzen
<Sendung, Kosten, Netz: live testen erlaubt oder nur Attrappe, wer live abnimmt>

## Tests
## Doku (für das nächste Release vormerken)
## Abnahme
- [ ] <Kriterium> (wer: Peter / Code-Sitzung; live oder lokal)

## Nicht in diesem Issue
## Bezüge
```

Entscheidungen stehen als Kommentar „Entscheidung Peter, <Datum>: …“ im Issue. ANH-PLAN zieht den Abschnitt „Entscheidungen“ im Issue-Text nach, **solange niemand daran arbeitet** (kein `in-arbeit:code`).

### 6.2 Vor der Freigabe eines Auftrags muss feststehen

1. Alle Entscheidungen, die den Zuschnitt ändern, sind in **einer** Runde getroffen; Offenes steht im Auftrag als „offen“, nicht als Annahme.
2. Abhängigkeiten und gemeinsame Dateien sind benannt; serielle Ketten sind als solche markiert.
3. Die Nummer ist frei, Doppelbearbeitung ist ausgeschlossen (Labels, Kommentare, offene PRs, alle Queues).
4. Netzzugriff und Sendung sind geklärt: live testen oder nur Attrappe, wer live abnimmt. Nicht live Geprüftes steht im PR als „nicht live geprüft“.
5. Die Abnahme ist beschrieben (Kriterien, wer, wo).
6. `Closes #N` nur, wenn nichts mehr zu prüfen ist; folgt eine Abnahme, steht `Refs #N`.
7. Der Aufwand steht als Spanne (Abschnitt 9: Menge durch Anzahl paralleler Threads, mindestens die längste Kette, Aufschlag für Rückläufer und gemeinsame Dateien) mit Annahmen zu Threads und Merge-Freigabe, nicht als Termin oder Zusage.
8. Die Queue-Zeile nennt Issue, betroffene Dateien (bzw. Bereich) und Stufe. Ohne diese Angaben setzt ANH-PLAN die Zeile nicht auf „bereit“. Fehlt eine Angabe, fragt die Code-Sitzung einmal nach, statt das Projekt zu durchsuchen.
9. **Aufwandsstufe:** ANH-PLAN trägt je Zeile die empfohlene Stufe (gering, mittel, hoch) mit kurzer Begründung ein. Standard ist gering, höchstens mittel; hoch nur auf ausdrückliches Wort von Peter für diese eine Aufgabe.

### 6.3 Parallel planen

Aufträge so zuschneiden, dass mehrere Code-Threads gleichzeitig arbeiten können. Aufträge ohne gemeinsame Dateien gelten als parallel (eine Welle); die Übersicht führt Wellen und Spuren je Thread. Ketten über gemeinsame Dateien gezielt entzerren (die Änderung an der gemeinsamen Datei zuerst, klein und früh) oder in einen Auftrag legen. Große Vorhaben in Teile mit je eigenem Issue schneiden. Vor dem Coden eines neuen Releases die Planung nochmals ansehen und offene Fehler und Fixes einem Release zuordnen, so früh wie möglich; Zurückstellen nur mit kurzer inhaltlicher Begründung.

### 6.5 Vorabprüfung und Blocker

Vor jedem Beginn (jeder Welle, jedes Auftrags) und immer, wenn Peter nicht da ist, prüft ANH-CODEBOSS:

1. Jede Zeile ist einem Coder zugewiesen.
2. Die Dauerfreigaben von Peter sind im jeweiligen Thread selbst eingeholt. Die Weitergabe über die Koordination zählt für Threads nicht.
3. Mindestens ein Coder arbeitet tatsächlich.
4. Es gibt keine offenen Blocker.

Blocker löst ANH-CODEBOSS zuerst selbst. Was er nicht selbst lösen kann, legt er Peter einzeln und nacheinander als Entscheidungskarte vor, nicht gesammelt. Gestartet wird erst, wenn keine Blocker mehr offen sind. Die Einzelkarten-Regel gilt für Blocker; die Bündelung (Abschnitt 6.4) gilt für Entscheidungen über Zuschnitt und Ziel.

### 6.4 Entscheidungen bündeln

Entscheidungen, die den Zuschnitt oder das Ziel ändern, werden in einer Runde gesammelt und Peter mit wenigen Optionen und einer Empfehlung vorgelegt, nicht einzeln über den Tag verteilt. Bis zur Antwort wird an der empfohlenen Option weitergearbeitet, solange nichts Unumkehrbares ansteht. Naheliegende Einzelheiten entscheidet die Code-Sitzung selbst (Abschnitt 5.4). Blocker sind davon getrennt (Abschnitt 6.5).

## 7. Merge

- **Freigabe:** Gemergt wird nur mit Freigabe von Peter. Sie hat eine von zwei Formen: ausdrücklich je PR bzw. für einen genannten Satz von PRs, oder als Dauerfreigabe (unten). Ein bloßes „ok“, ein PR, ein Upload oder ein grüner Check ist keine Freigabe.
- Ausgeführt vom **Merge-Wächter** (einzurichten, unten) oder von **ANH-MERGE** im Auftrag von ANH-CODEBOSS, nie vom Thread, der den PR geschrieben hat. Den Release-PR mergt ANH-CODEBOSS selbst.
- Bedingungen: `validate` für den aktuellen Kopf grün, der Merge-Zustand ist sauber, im Issue steht kein offener Merge-Vorbehalt (Handprüfung), kein Label `braucht-entscheidung`, kein offener Änderungswunsch. `validate` ist im Ruleset „main schützen“ **nicht** als Pflicht-Check eingetragen (der Sendungs-Bot committet direkt auf `main`); das Ergebnis für den aktuellen Kopf deshalb vor dem Merge nachweisen, nicht annehmen. Bei Rot, Konflikt oder unbekanntem Zustand mergt niemand, es wird gemeldet.
- Methode: immer **Merge-Commit**; nie squashen oder rebasen, nie Force-Push. Je Wächterlauf höchstens ein Merge.
- Merges, die die Sendung berühren (Workflows, Zeitplan, Produktion), nur zwischen den Sendungen, nicht kurz vor 7:05, 12:05 oder 20:05 Uhr (Europe/Vienna).
- Nach dem Merge: beide Labels entfernen, Queue-Zeile auf „erledigt (PR #…, Merge sha)“, Übergabe aktualisieren, `claude/ERINNERUNG-offene-punkte.md` nachziehen, Issue schließen bzw. Paket abhaken; Branches nicht löschen, sondern die Liste zur Bereinigung an Peter nennen.
- **Dauerfreigabe Peters (Entscheidung Peter, 19.12.2026; ersetzt „keine Dauerfreigabe“, Entscheidung vom 01.12.2026, #51):** ANH-CODEBOSS darf Wellen verteilen, Branches und PRs anlegen und die Q-PRs (Aufträge der Coding-Queue) bei grünen Prüfungen automatisch mergen lassen. Sie ist versionsgebunden und steht im Auftrag von ANH-CODEBOSS an ANH-MERGE im Wortlaut „Dauerfreigabe auto-merge bis vX.Y.Z“. Sie gilt nur, solange die Programmversion die Grenze nicht überschreitet; nach dem Erreichen der Version endet sie, und der Wächter mergt nur noch ausdrücklich gelabelte PRs. Sie gilt **nur für Q-PRs**: Den Release-PR mergt ANH-CODEBOSS selbst. Die Veröffentlichung der Version deckt sie nach Abschnitt 8 mit ab. Die Dauerfreigabe ist eine ausdrückliche Freigabe von Peter; sie ersetzt keine Freigabe für Umschalten, Löschen, Secrets, Schutzregeln oder Hosting (Abschnitt 8, Grenzen). Sie ist erst in Kraft, wenn die Regeln mit diesem Stand im Repository stehen und der Merge-Wächter samt Grenze (`AUTO_MERGE_BIS`) eingerichtet ist; bis dahin gilt: Merge je PR nach ausdrücklicher Freigabe.
- **Merge-Wächter (einzurichten):** Ein Workflow `.github/workflows/merge-watch.yml` mit Skript `scripts/merge_watch.py` (Parameter `--repo`, `--check validate`, `--queue-issue`, `--version-repo`, `dry_run`; Test `tests/test_merge_watch.py`) übernimmt grüne PRs bei Ereignissen: nach abgeschlossenem `validate`, bei Label-Ereignissen, auf Zuruf mit `dry_run`. Zeitpläne (Cron) werden nicht verwendet.
  - Er mergt nur PRs, die kein Entwurf sind, gegen `main` gehen, am aktuellen Kopf `validate` grün haben, weder `braucht-entscheidung` noch einen offenen Änderungswunsch tragen und deren Kopf-Commit mindestens fünf Minuten ruht. Das Label `merge-bereit` setzt er dafür selbst.
  - **Entwürfe, `release/*`-PRs und Releases fasst er nie an.** Auch mit `merge-bereit` übernimmt er einen `release/*`-PR nicht; den mergt ANH-CODEBOSS selbst.
  - Danach räumt er die `in-arbeit:*`-Labels ab und schreibt eine Zeile ins Queue-Issue.
  - Das Label `merge-bereit` (einzurichten) setzen die Code-Threads nach grüner Prüfung, ANH-CODEBOSS nach Freigabe und Peter jederzeit.
- **Grenze als Repository-Variable:** Die Grenze steht in der Repository-Variable `AUTO_MERGE_BIS` (einzurichten; Settings → Secrets and variables → Actions → Variables). ANH-CODEBOSS setzt sie vor jedem Start einer Version per API auf die Programmversion aus `VERSION`; das Programm selbst muss dafür nicht geändert werden. Fehlt die Variable, gilt der Rückfall im Skript (`AUTO_MERGE_BIS` in `scripts/merge_watch.py`); der Lauf nennt Grenze und Quelle in seiner Ausgabe. Ohne angepasste Grenze startet keine Version. Das Setzen dieser einen Variable ist die einzige Ausnahme von der Regel, dass Variablen nur Peter ändert. Die Grenze liegt je Repository in dessen Variable; weitere Repositories der Release-Automatik gibt es derzeit keine, die Regeln gelten aber auch für künftige (z. B. Plugins oder Skins).
- Merges und Veröffentlichung unterliegen weiter dem Sendungsschutz und den Grenzen in `START.md`.

## 8. Releases

- **Start:** Die nächste Version beginnt ANH-CODEBOSS im Rahmen der Dauerfreigabe (Abschnitt 7), sobald die Vorabprüfung (Abschnitt 6.5) ohne Blocker durch ist und `AUTO_MERGE_BIS` auf die Version gesetzt ist. Solange die Dauerfreigabe nicht in Kraft ist (Werkzeuge nach Abschnitt 10 fehlen), wird die Version nur auf Ansage von Peter begonnen. Aktuelle Version: Datei `VERSION`. Zwischen zwei Releases steht dort `X.Y.Z-dev.N`, nie `-rc.N`.
- Release-Schritte und knifflige Merges macht Claude. Release-Aufträge sind exklusiv (keine parallelen Änderungen).

**Vor dem Release (Koordination):**

1. Rechte und Einmalschritte stehen als Liste bei Peter: Release-Branch schützen, Secrets, Variablen wie `SENDUNG_AKTIV`.
2. Die Abnahme-Checklisten aller Aufträge sind gesammelt; nicht live Geprüftes ist ein eigener Punkt mit Zuständigem.
3. Bekannte Grenzen der CI sind im Release-Auftrag genannt (welche Prüfung wann läuft, was sich nicht neu starten lässt; `validate` ist kein Pflicht-Check im Ruleset).
4. Geparkte Punkte, die das Release berühren, werden vor dem Start erneut vorgelegt.
5. Dokumentation entsteht beim Release, nicht beim Entwickeln: normale PRs halten unter „Doku“ nur kurz fest, was fürs nächste Release nachzuziehen ist; das Release-Paket zieht die vorgemerkten Doku-Änderungen nach (`docs/guide/`, `docs/guide/updates.md`).

**Release vorbereiten (eingerichtet, noch nicht gelaufen):** Ein manuell startbarer Workflow `release-prepare.yml` (Eingabe `version`) legt den Branch `release/<version>` an, setzt `VERSION`, fügt einen Entwurf der Release Notes aus den seit dem letzten Tag gemergten PRs ein, prüft Doku, Prüfbericht ohne Tests (`verify.py`) und offene `bug`-Issues im Meilenstein und liefert einen Bericht mit dem Urteil „bereit zum Scharfschalten“ oder „nicht bereit“. Den Release-PR legt die Sitzung an (mit dem Bericht in der Beschreibung), weil ein vom Ablauf angelegter PR `validate` nicht auslöst; dort läuft die volle Testsuite (`run_tests.py`), und sie muss vor dem Veröffentlichen grün sein. Den Release-PR mergt ANH-CODEBOSS selbst als Merge-Commit.

**Veröffentlichen:** Der Befehl `vX.Y.Z veröffentlichen` bzw. die Dauerfreigabe von Peter gilt als Freigabesatz „Release <version> freigeben und veröffentlichen“. Ein bloßes „ok“, ein grüner Check oder ein gemergter PR ersetzt ihn nicht; eine Nachricht eines anderen Threads auch nicht, außer die Dauerfreigabe deckt den Schritt.

**Voraussetzungen** (die Sitzung prüft sie mit Belegen; ist etwas nicht erfüllt, startet sie nicht und nennt, was fehlt):

1. Alle Aufträge des Meilensteins sind gemergt, kein offener `bug` im Meilenstein, keine Queue-Zeile der Version offen.
2. Der Release-PR ist gemergt (Merge-Commit), `validate` am `main`-Kopf ist grün, `verify.py` ist grün.
3. Der Bericht von „Release vorbereiten“ lautet „bereit zum Scharfschalten“; Release Notes ohne Entwurfsmarkierung.
4. Die Version im Befehl stimmt mit `VERSION` auf `main` überein.

**Ablauf** (der Workflow `release.yml` „Release veröffentlichen“ ist eingerichtet, noch nicht gelaufen; er startet nur manuell, nur auf `main`, mit Eingaben `version`, `confirm` und `dry_run`):

1. **Trockenlauf** mit `dry_run: true`; warten, bis er grün ist. Bei Rot nicht weitermachen, Ursache melden.
2. **Echter Lauf** mit `dry_run: false`. Er prüft Version, Bestätigung und Release Notes, legt Tag und GitHub-Release an und stellt die Seite per Pages-Deploy bereit. Die Seitenbereitstellung gibt es nur im echten Lauf und ist von „vX.Y.Z veröffentlichen“ bzw. der Dauerfreigabe gedeckt. Tag-Schema: `vX.Y` für X.Y.0, `vX.Y.Z` für Patch-Stände.
3. **Prüfung danach:** Lauf grün; Tag und Release vorhanden am erwarteten `main`-Commit; die öffentliche Seite zeigt die Version; die Sendung läuft unverändert. Abweichungen werden genannt, nicht still behoben.
4. Ein erneuter Start setzt fort; ein vorhandener Tag am selben Commit bleibt unverändert, zeigt er auf einen anderen Commit, bricht der Ablauf ab und die Sitzung meldet es, ohne Tags zu ändern.
5. **Meldung** in der Kurzvorlage: Version, Tag, Release-Link, Stand der Seite. Meilenstein schließen und weitere Admin-Schritte bleiben bei Peter und stehen als offener Punkt in der Meldung.

**Grenzen:** Umschalten der Sendung über `SENDUNG_AKTIV`, Löschen, Änderung von Secrets, Schutzregeln oder Hosting bleiben außerhalb der Dauerfreigabe und brauchen die ausdrückliche Freigabe von Peter im Chat, getrennt für jeden Schritt. Das Deployment der Release-Seite im echten Release-Lauf gehört nicht dazu (siehe oben). Nach einer Veröffentlichung wird nichts als Erfolg gemeldet, was nachweislich nicht wirkt; der offene Punkt wird im Release benannt und als Issue festgehalten.

**Bestehende Prüfung:** `scripts/check_documentation_release.py` und `planning/documentation-release.json` verweisen noch auf den früheren Branch `Full-featured-Newsoutlet` und das archivierte JSON-Board und sind für den neuen Ablauf anzupassen (einzurichten, Abschnitt 10).

## 9. Messung: Verbrauch, Fortschritt, CI

### 9.1 Kalkulation und Messprotokoll

Für ein Vorhaben mit mehreren Aufträgen führt ANH-KALK ein eigenes Issue „Kalkulation <Vorhaben/Version>: Fortschritt und Restzeit (Messprotokoll)“, nur lesend. Das Issue wird erst angelegt, wenn es ein solches Vorhaben gibt. Messung stündlich zu einer festen Minute; eine neue Tabellenzeile nur bei Änderung; messen, bis das Vorhaben veröffentlicht bzw. abgeschlossen ist.

Methode (fest, damit Messungen vergleichbar bleiben):

- **Umfang** = die Liste der Aufträge (Qn/An) des Vorhabens, einmal festgelegt; der Release- bzw. Abschlussauftrag zählt mit und kommt zuletzt.
- **Erledigt** = PR gemergt (nicht: PR offen, CI grün).
- **Aufwand:** S = 1, M = 2, L = 3, je Auftrag einmal festgelegt.
- **Zuordnung zum Thread** nach der Rolle im Übernahme- bzw. Übergabe-Kommentar.
- **Durchsatz** = gemergte Punkte je Arbeitstag, gleitender Mittelwert über zwei Arbeitstage; Arbeitstag = Kalendertag (Wien) mit mindestens einem Merge oder einer Übernahme.
- **Wartezeit** = Öffnen des PR bis Merge (Median); Näherung für das Warten auf Freigabe und ANH-MERGE, die CI-Laufzeit steckt darin.
- **Verbrauch:** nur Werte aus Übergaben und PRs; fehlt einer, „nicht verfügbar“, nichts geschätzt.
- **Restzeit** = offene Punkte je Thread geteilt durch dessen Durchsatz; der langsamere bestimmt. Ohne Messwert: Durchsatz von ANH-CODE als untere, dessen Hälfte als obere Grenze. Nicht enthalten: Freigaben und Handgriffe bei Peter.

Erfahrungswert aus GhostWriter 1.8: geschätzt 2 Arbeitstage (1,5–3), tatsächlich 3 h 46 min mit bis zu drei Coding-Threads und kurzen Merge-Wartezeiten (Median 16 min). Die Prognose nach den ersten Messungen neu eichen.

### 9.2 CI regelmäßig analysieren

Nach jeder Version und bei Auffälligkeiten (mehr als 20 % rote PR-Läufe, Median der Zeit bis grün über 15 Minuten, mehr als 10 abgebrochene Läufe an einem Tag; Startwerte, nach den ersten Versionen neu eichen) macht die Koordination eine kurze Analyse und gibt Vorschläge, ohne etwas umzusetzen:

- welche Prüfung wann ausgelöst wird (`validate` mit Testauswahl über `scripts/select_tests.py`, volle Suite, Pfadfilter, Trigger) und welche nötig ist,
- was sie an Zeit kostet, auch je Schritt, und was das Actions-Kontingent neben den Sendungsläufen belastet (`planning/workflow-minutes.json`),
- wo kleine Aufträge sinnvoll in einen PR gebündelt werden können (nur innerhalb einer Welle und eines Bereichs),
- Wartezeiten und Rückläufer; rote und abgebrochene Läufe getrennt gezählt.

Ergebnis als Kommentar im Sammelissue für die CI-Analyse. Das Issue wird erst zur ersten Version angelegt, und nur nach Peters Ja (Entscheidung Peter, 01.12.2026, #51). `[zu klären]`: die Nummer des Sammelissues (offener Punkt für Peter). Die Zeitprognose wird dabei gegen die tatsächliche Dauer geprüft und neu geeicht.

## 10. Einzurichtende Werkzeuge (Verzeichnis)

Die Regeln oben setzen diese Werkzeuge voraus. Sie sind im Repository (Stand 19.12.2026) noch nicht vorhanden; die jeweilige Regel gilt erst, wenn das Werkzeug da ist. Sie laufen als eigene Aufträge in der Coding-Queue #70, in dieser Reihenfolge: Wächter und Grenze vor der Dauerfreigabe, Release-Workflows vor der ersten Veröffentlichung. Dieser Abschnitt ändert nur Regeltexte; er richtet nichts ein.

| Nr | Werkzeug | Regel |
|---|---|---|
| 1 | `.github/workflows/merge-watch.yml` und `scripts/merge_watch.py` (Merge-Wächter) mit Test `tests/test_merge_watch.py`; keine Zeitpläne | Abschnitt 7 |
| 2 | Repository-Variable `AUTO_MERGE_BIS` (Rückfall im Skript) | Abschnitt 7 |
| 3 | Label `merge-bereit` | Abschnitte 3 und 7 |
| 4 | Rollen ANH-CODE-4 und -5 mit Labels `in-arbeit:anh-code-4`, `in-arbeit:anh-code-5` | Abschnitte 1 und 3 |
| 5 | Wecker-Thread auf Peters Rechner und OpenHands-Anbindung für autonewshost (Schlüssel nur in `.OPENHANDS_API_KEY`) | Abschnitt 1 |
| 6 | Rollenregister als Kommentar in #70 | Abschnitt 1 |
| 7 | `.github/workflows/release-prepare.yml` und `scripts/release.py` (`prepare`, `check`, Prüfung der Release Notes; Entwurfsmarkierung in `docs/guide/release-notes.md`, Test `tests/test_release.py`) | Abschnitt 8; eingerichtet, noch nicht gelaufen |
| 8 | `.github/workflows/release.yml` „Release veröffentlichen“ (manuell, `version`, `confirm`, `dry_run`; nur auf `main`; Pages-Deploy nur im echten Lauf und nur bei `SENDUNG_AKTIV=true`) | Abschnitt 8; eingerichtet, noch nicht gelaufen |
| 9 | Anpassung von `scripts/check_documentation_release.py` und `planning/documentation-release.json` | Abschnitt 8 |
| 10 | Tag-Schema und Versionsführung (`VERSION` mit `-dev.N` zwischen Releases) | Abschnitt 8 |
