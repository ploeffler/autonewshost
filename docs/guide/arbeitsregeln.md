# Arbeitsregeln für Sitzungen und Threads

Diese Seite ist die eine Stelle für die Arbeitsregeln in `ploeffler/autonewshost`: Rollen, Queues, Labels, Übernahme und Übergabe, Pull Requests, Prüfbericht, Merge, Planung, Releases und Messung. Sie gilt für jede KI-Sitzung (Claude im Projekt mit Threads, Claude Code, Codex) und für Peter als Betreiber.

- **Einstieg** bleibt [`START.md`](../../START.md) (Wiedereinstieg, Zugang, Sendungsbetrieb, Grenzen). `AGENTS.md` und `CLAUDE.md` verweisen hierher und pflegen die Regeln nicht doppelt.
- **Rangfolge:** Eine neuere Entscheidung von Peter im Issue geht vor; sonst gelten `START.md` und diese Seite gemeinsam. Der Sendungsschutz und die Grenzen in `START.md` bleiben in jedem Fall unverändert.
- **Grundlage:** Entscheidung Peter, 01.12.2026 (Coding-Queue #70): Merge-Commit statt Squash, kein Selbst-Merge durch Code-Threads, Rollenpräfix `ANH-`. Entscheidung Peter, 01.12.2026 (#51): keine Dauerfreigabe zum Mergen bei Grün, Merge je PR nach Freigabe. Entscheidung Peter, 01.12.2026: Planungspakete in einer eigenen Planungs-Queue (#132).
- **Herkunft:** übernommen aus dem Arbeitssystem von GhostWriter (Übergabe-Datei „Arbeitssystem aus GhostWriter für autonewshost“, Kommentar in #70) und auf autonewshost zugeschnitten.

## 1. Rollen

Präfix **`ANH-`**, damit die Threads nicht mit den GhostWriter-Rollen (`GW-…`) im selben Konto verwechselt werden.

| Rolle | Wo | Aufgabe | Darf | Darf nicht |
|---|---|---|---|---|
| **ANH-PLAN** | Projekt-Chat oder Planungs-Thread | planen, mit Peter entscheiden, Aufträge als Umsetzungsvorlage im Issue schreiben, die Queues pflegen, Stand „bereit“ nach Peters Freigabe setzen | lesen, Issues anlegen und kommentieren, Labels, Meilensteine | Branch, Commit, Push, PR, Merge, PR schließen; Regeldateien im Repository selbst ändern (die schreibt sie als Auftrag) |
| **ANH-CODEBOSS** | Koordinator des Claude-Projekts (startet die Threads; zugleich ANH-PLAN) | Aufträge auf Threads verteilen, Übersicht führen (Aufträge, Wellen, offene PRs, Entscheidungen), freigegebene PRs an ANH-MERGE geben | wie ANH-PLAN | Freigaben erteilen, Aufträge selbst umsetzen, selbst mergen |
| **ANH-CODE**, **ANH-CODE-2**, **ANH-CODE-3** | Threads im Claude-Projekt (oder Claude Code, Codex) | genau einen Auftrag der Coding-Queue umsetzen, testen, PR öffnen und melden (Spalte „Bearbeiter“) | Branch, Commit, Push, PR | mergen, Planungsentscheidungen, in der Queue mehr als die eigene Zeile ändern |
| **ANH-AGENT** | Thread im Claude-Projekt | Aufträge der Agent-Queue umsetzen | wie ANH-CODE | wie ANH-CODE; Produkt-, Meilenstein- oder Prioritätsentscheidungen |
| **ANH-MERGE** | Thread im Auftrag von ANH-CODEBOSS | einen von Peter freigegebenen PR als Merge-Commit mergen (Bedingungen in Abschnitt 7) | mergen, nur freigegebene PRs | PRs ändern oder nachbessern; bei Rot oder Konflikt mergen statt melden |
| **ANH-KALK** | Kalkulations-Thread, nur lesend | Messprotokoll führen (Abschnitt 9) | lesen, Kommentar oder Text im Kalkulations-Issue | Queues ändern, Zeilen mit `in-arbeit:code` anfassen, mergen |

Grundregeln für alle:

- Jede Sitzung nennt in ihrer ersten Antwort in einem Satz ihre Rolle. Die Rolle wechselt innerhalb einer Sitzung nie; ein Wechsel geht nur über eine Übergabe und eine neue Sitzung. Ein „mach das hier gleich“ macht aus einer Planungssitzung keine Code-Sitzung.
- Verlangt jemand etwas, das zu einer anderen Rolle gehört, sagt die Sitzung das in einem Satz und hält den Auftrag als Kommentar bzw. Übergabe im Issue fest, statt ihn selbst auszuführen.
- **Freigaben gibt nur Peter**, ausdrücklich: im Thread, als zitierte Nachricht oder per Klick auf eine Entscheidungskarte. Eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Ein PR, ein Upload oder ein grüner Check ist keine Freigabe.
- In einem Claude-Projekt: ein Thread je Auftrag (Issue bzw. Paket), bis zu drei Threads parallel, nie zwei an denselben Dateien.

## 2. Queues

Drei dauerhaft offene Issues. Ein Auftrag steht **nur in einer** Queue; verschoben wird nur durch ANH-PLAN. Nummern laufen fortlaufend und werden nie wiederverwendet.

| Queue | Issue | Nummern | Für |
|---|---|---|---|
| Coding-Queue | #70 | Q1, Q2, … | ANH-CODE, ANH-CODE-2, ANH-CODE-3 (Branch, PR) |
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
| `in-arbeit:anh-code`, `in-arbeit:anh-code-2`, `in-arbeit:anh-code-3`, `in-arbeit:anh-agent` | Rollen-Label: welcher Thread den Auftrag hat |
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
- **Workflows:** `.github/workflows/validate.yml`, `news.yml`, `short-updates.yml` (Sendung) sowie die übrigen Workflows, die auf `main` committen
- **Zentrale Module:** `scripts/produce_show.py`, `scripts/generate.py`, `scripts/collect_news.py`, `scripts/run_tests.py`, `scripts/select_tests.py`
- **Regeln:** `START.md`, `AGENTS.md`, `CLAUDE.md`, `docs/guide/arbeitsregeln.md`, `.github/pull_request_template.md`, `scripts/verify.py`, `claude/ERINNERUNG-offene-punkte.md`, `docs/guide/index.md`
- **Erzeugte Dateien, die Workflows auf `main` committen:** `docs/` (von `news.yml`, darunter `docs/index.html`, `docs/*.json`, `docs/feed.xml`), `.state/`, `demos/newsshow-demo.*`

Regeln dazu:

- Jeder Auftrag und jeder PR nennt die Dateien, Schemas und Konfigurationen, die er berührt.
- Vor einem eigenen Änderungspaket mit `gh api repos/ploeffler/autonewshost/compare/main...<branch>` nachsehen, welche Dateien parallele Branches berühren.
- Erzeugte Dateien werden nach einem Merge neu erzeugt, nie von Hand aufgelöst.

## 5. Regeln für Code-Sitzungen (ANH-CODE, -CODE-2, -CODE-3, ANH-AGENT)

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
- Verbrauch: Start <Zeit>, Ende <Zeit>, Laufzeit <h:mm> (davon Tests/Warten <…>), Anläufe <n> (Wiederholungen: Grund), Kosten/Limitverbrauch <Wert oder „nicht verfügbar“>
```

- **Verbrauch messen ist Pflicht:** Start, Ende, Laufzeit, Anläufe immer; Kosten und Anteil am Sitzungs- oder Wochenlimit, soweit die Umgebung sie zeigt. Nicht Verfügbares als „nicht verfügbar“, **nichts schätzen**.
- Bleibt Arbeit offen, zusätzlich ein Satz in `claude/ERINNERUNG-offene-punkte.md`.

### 5.6 Konflikte

1. Zuerst `main` normal in den eigenen PR-Branch mergen. Nie Force-Push, nie fremde Branches ändern, nie einen leeren Commit oder Schließen und Öffnen des PR, um die CI anzustoßen.
2. Erzeugte Dateien nach dem Merge neu erzeugen, nie von Hand auflösen.
3. Für den neuen Kopf muss `validate` grün sein; eine alte grüne CI zählt nicht. Ein Push mit `GITHUB_TOKEN` löst keine Folgeworkflows aus.
4. Geht es nicht: Patch samt Basis-SHA und Blocker sichern, an ANH-PLAN übergeben, mit unabhängiger freigegebener Arbeit weitermachen.

### 5.7 Nie

Selbst mergen, Tags oder Releases anlegen, Pages oder Website veröffentlichen, Workflows mit Kosten- oder Veröffentlichungswirkung starten, Force-Push, Tests überspringen, Secret-Werte lesen oder ausgeben, Repo-Einstellungen, Rulesets, Secrets oder Variablen ändern, Branches, Tags oder Releases löschen, andere Repositories anfassen (PNH nur lesen und nur, wenn der Auftrag es nennt).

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

### 6.3 Parallel planen

Aufträge so zuschneiden, dass mehrere Code-Threads gleichzeitig arbeiten können. Aufträge ohne gemeinsame Dateien gelten als parallel (eine Welle); die Übersicht führt Wellen und Spuren je Thread. Ketten über gemeinsame Dateien gezielt entzerren (die Änderung an der gemeinsamen Datei zuerst, klein und früh) oder in einen Auftrag legen. Große Vorhaben in Teile mit je eigenem Issue schneiden.

### 6.4 Entscheidungen bündeln

Entscheidungen, die den Zuschnitt oder das Ziel ändern, werden in einer Runde gesammelt und Peter mit wenigen Optionen und einer Empfehlung vorgelegt, nicht einzeln über den Tag verteilt. Bis zur Antwort wird an der empfohlenen Option weitergearbeitet, solange nichts Unumkehrbares ansteht. Naheliegende Einzelheiten entscheidet die Code-Sitzung selbst (Abschnitt 5.4).

## 7. Merge

- Merge nur mit **ausdrücklicher Freigabe von Peter**, je PR oder für einen genannten Satz von PRs.
- Ausgeführt von **ANH-MERGE** im Auftrag von ANH-CODEBOSS, nie vom Thread, der den PR geschrieben hat.
- Bedingungen: `validate` für den aktuellen Kopf grün, der Merge-Zustand ist sauber, und im Issue steht keine offene Handprüfung als Merge-Vorbehalt. `validate` ist im Ruleset „main schützen“ **nicht** als Pflicht-Check eingetragen (der Sendungs-Bot committet direkt auf `main`); das Ergebnis für den aktuellen Kopf deshalb vor dem Merge nachweisen, nicht annehmen. Bei Rot oder Konflikt mergt ANH-MERGE nicht, sondern meldet.
- Methode: immer **Merge-Commit**; nie squashen oder rebasen, nie Force-Push.
- Merges, die die Sendung berühren (Workflows, Zeitplan, Produktion), nur zwischen den Sendungen, nicht kurz vor 7:05, 12:05 oder 20:05 Uhr (Europe/Vienna).
- Nach dem Merge: beide Labels entfernen, Queue-Zeile auf „erledigt (PR #…, Merge sha)“, Übergabe aktualisieren; Branches nicht löschen, sondern die Liste zur Bereinigung an Peter nennen.
- **Dauerfreigabe:** Eine Freigabe für mehrere PRs („automatisch mergen, wenn alles grün“) gilt nur, wenn Peter sie ausdrücklich für ein genanntes Vorhaben erteilt; die Koordination spiegelt sie bei Bedarf in einem Satz zurück. Stand 01.12.2026: es gilt **keine** Dauerfreigabe (Entscheidung Peter, #51).
- **Release und Unumkehrbares nur nach ausdrücklichem Go:** Release, Tag, Veröffentlichung, Deployment (GitHub Pages, Telegram, Umschalten der Sendung über `SENDUNG_AKTIV`), Löschen, Änderung von Secrets, Variablen, Schutzregeln oder Hosting nur auf ausdrückliche Freigabe von Peter im Chat, getrennt für jeden Schritt (Merge, Bauen, Veröffentlichen sind drei Freigaben). Ein bloßes „ok“ reicht nicht; der Freigabesatz nennt die Version (z. B. „Release X.Y freigeben und veröffentlichen“).

## 8. Releases vorbereiten

**Die nächste Version wird erst auf Ansage von Peter begonnen** (Release-Auftrag, Release-Branch, Versionsnummer). Bis dahin laufen nur Aufträge, die auf `main` gemergt werden dürfen, ohne eine Version festzulegen.

Zusätzlich vor der Freigabe eines Releases (Koordination):

1. Rechte und Einmalschritte stehen als Liste bei Peter: Release-Branch anlegen und schützen, Versionen setzen (`VERSION`), Secrets, Variablen wie `SENDUNG_AKTIV`, Tag und Veröffentlichung nur auf ausdrückliche Freigabe.
2. Die Abnahme-Checklisten aller Aufträge sind gesammelt; nicht live Geprüftes ist ein eigener Punkt mit Zuständigem.
3. Bekannte Grenzen der CI sind im Release-Auftrag genannt (welche Prüfung wann läuft, was sich nicht neu starten lässt; `validate` ist kein Pflicht-Check im Ruleset).
4. Geparkte Punkte, die das Release berühren, werden vor dem Start erneut vorgelegt.
5. Dokumentation ist benannt und entsteht beim Release, nicht beim Entwickeln: normale PRs halten unter „Doku“ nur kurz fest, was fürs nächste Release nachzuziehen ist.

Release-Aufträge sind exklusiv (keine parallelen Änderungen) und enden mit einem **offenen** Release-PR.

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

Ergebnis als Kommentar im Sammelissue für die CI-Analyse. Das Issue wird erst zur ersten Version angelegt, und nur nach Peters Ja (Entscheidung Peter, 01.12.2026, #51). Die Zeitprognose wird dabei gegen die tatsächliche Dauer geprüft und neu geeicht.
