# Arbeitsregeln für Sitzungen und Threads

Diese Seite ist die eine Stelle für die Arbeitsregeln in `ploeffler/autonewshost`: Rollen, Aufträge und Wellen, Labels, Übernahme und Übergabe, Pull Requests, Prüfbericht, Planung, Merge und Releases. Sie gilt für jede KI-Sitzung (Claude im Projekt mit Threads, Claude Code, Codex) und für Peter als Betreiber.

- **Einstieg** bleibt [`START.md`](../../START.md) (Wiedereinstieg, Zugang, Grenzen). `AGENTS.md` und `CLAUDE.md` verweisen hierher und pflegen die Regeln nicht doppelt.
- **Rangfolge:** Eine neuere Entscheidung von Peter geht vor; sonst gelten `START.md` und diese Seite gemeinsam.
- **Grundlage des Neustarts:** Entscheidung Peter, 27.12.2026: autonewshost wird ein WordPress-Plugin auf Factchecker-Basis (seit der Planänderung vom 28.12.2026 ohne Factchecker als Voraussetzung); „Wellen und fünf Coder gelten weiter, alles als Threads, kein Mischbetrieb“. Pläne: [Gesamtplan](neustart/plan-autonewshost-wp-plugin.md), [Feinplanung bis 1.0](neustart/feinplanung-wp-plugin-bis-1.0.md) (dort „Gemeinsame Regeln für jede Zeile“ und die Zeilen je Welle), [Startaufträge Welle 0](neustart/startauftraege-welle-0.md), [Stand und Entscheidungen](neustart/README.md). Widerspricht diese Seite der Feinplanung, gilt die Feinplanung für den Inhalt einer Zeile und diese Seite für den Ablauf.
- **Beibehalten aus dem früheren Arbeitssystem** (Entscheidung Peter, 01.12.2026): Merge-Commit statt Squash, kein Selbst-Merge durch Code-Threads, Rollenpräfix `ANH-`, Übergabe, Prüfbericht, Verabschiedung. **Entfallen** mit dem Neustart: Mischbetrieb mit OpenHands samt Wecker, Merge-Wächter, Variable `AUTO_MERGE_BIS` und die frühere, an sie gebundene Dauerfreigabe (zu den späteren: Abschnitt 6), Agent-Queue, Rolle ANH-KALK, die Python-Prüfskripte (`verify.py`, `select_tests.py`, `run_tests.py`) und der Sendungsbetrieb der Python-Zeit. Das alte Regelwerk steht im Git-Verlauf (vor W0-F).

## Wo steht welche Regel

| Thema | Wo |
|---|---|
| Wiedereinstieg, Rolle, Zugang, Grenzen, Verabschiedung | [`START.md`](../../START.md) |
| Rollen und Rechte | Abschnitt 1 |
| Wellen, Zeilen, Aufträge, gemeinsame Dateien | Abschnitt 2 |
| Labels | Abschnitt 3 |
| Übernehmen, Branch, Prüfen, PR, Übergabe, Konflikte, Verbote | Abschnitt 4 |
| Planung, Umsetzungsvorlage, Entscheidungen, Vorabprüfung | Abschnitt 5 |
| Merge | Abschnitt 6 |
| Releases | Abschnitt 7 |
| Inhalt einer Zeile (Dateien, Abnahme, Sicherheit) | Feinplanung bis 1.0 |

## 1. Rollen

Präfix **`ANH-`**, damit die Threads nicht mit Rollen anderer Projekte im selben Konto verwechselt werden. Bis 1.6 waren alle Rollen Claude-Threads bzw. gemischt; ab Welle 40 (1.6.5) gilt die Verteilung unten.

| Rolle | Aufgabe | Darf | Darf nicht |
|---|---|---|---|
| **ANH-PLAN** (Koordinator: **ANH-CODEBOSS**) | planen, mit Peter entscheiden, Aufträge als Umsetzungsvorlage schreiben, Zeilen einer Welle auf Code-Threads verteilen, Übersicht führen (Wellen, offene PRs, Entscheidungen), Vorabprüfung vor jeder Welle, Merge-Thread beauftragen | lesen, Issues anlegen und kommentieren, Labels; mit ausdrücklichem Auftrag einen Planungs-Thread für Regel- und Plan-Dokumente starten | Code schreiben, Freigaben erteilen, Aufträge selbst umsetzen, mergen |
| **ANH-CODE**, **ANH-CODE-2** bis **ANH-CODE-5** | genau eine Zeile bzw. ein Issue umsetzen, testen, PR öffnen und melden | Branch, Commit, Push, PR | mergen, Planungsentscheidungen, Dateien anderer Zeilen ändern |
| **ANH-MERGE** | einen von Peter freigegebenen PR als Merge-Commit mergen (Bedingungen: Abschnitt 6) | mergen, nur freigegebene PRs | PRs ändern oder nachbessern; bei Rot oder Konflikt mergen statt melden |

Grundregeln für alle:

- Jede Sitzung nennt in ihrer ersten Antwort in einem Satz ihre Rolle. Die Rolle wechselt innerhalb einer Sitzung nie; ein Wechsel geht nur über eine Übergabe und einen neuen Thread. Ein „mach das hier gleich“ macht aus einem Planungs-Thread keinen Code-Thread.
- Verlangt jemand etwas, das zu einer anderen Rolle gehört, sagt die Sitzung das in einem Satz und hält den Auftrag als Kommentar bzw. Übergabe im Issue fest, statt ihn selbst auszuführen.
- **Freigaben gibt nur Peter**, ausdrücklich: im Thread, als zitierte Nachricht oder per Klick auf eine Entscheidungskarte. Eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Ein PR, ein Upload oder ein grüner Check ist keine Freigabe.
- In einem Claude-Projekt: ein Thread je Zeile bzw. Issue, bis zu fünf Code-Threads plus ANH-MERGE parallel, nie zwei an denselben Dateien. Ab Welle 40 sind Coder und Merger OpenHands-Unterhaltungen (unten). Die OpenHands-Umgebung zum Rendern im Plugin ist davon unabhängig.
- **OpenHands baut und mergt ab Welle 40** (Entscheidung Peter, 01.01.2027: „5 coder, alle bei openhands, merge auch dort. codeboss in claude“). Das ersetzt den Mischbetrieb der Wellen 28 bis 39.
  - **Claude** ist ANH-CODEBOSS und ANH-PLAN: planen, Issues, Labels, Stand, Rückfragen, Peter fragen. Kein Code, kein Merge. Claude-Code-Threads nur, wenn Peter es verlangt.
  - **OpenHands** stellt bis zu fünf Coder, je Zeile eine eigene Unterhaltung mit dem Issue als Auftrag, und **ANH-MERGE** in einer weiteren Unterhaltung, die nie an einer Zeile gearbeitet hat.
  - Für sie gelten dieselben Regeln wie für jeden Thread dieser Rolle: Coder mit eigenem Branch und PR samt Prüfbericht; kein bezahlter Aufruf; nicht live Geprüftes steht im PR.
  - Der Merger liest Freigaben nur aus Abschnitt 6 auf `main`. Ein Issue-Kommentar ist keine Freigabe von Peter.
  - Nur das voreingestellte kostenlose Modell; sobald Kosten über 0 entstehen, anhalten. Höchstens 30 Läufe und 20 Sandbox-Starts am Tag. Scheitert eine Zeile zweimal, hält sie an und Peter entscheidet.
  - Der Schlüssel kommt nur aus der Umgebung (`ALL_HANDS_KEY`) bzw. beim Wecker aus der Datei `.OPENHANDS_API_KEY` auf Peters PC. Sein Wert wird nie gezeigt, geloggt, committet oder in Issues genannt.
  - **Wachhalten** (Entscheidung Peter, 01.01.2027: „3 minuten-takt“): ANH-CODEBOSS ist dafür verantwortlich, dass weder ein Coder noch der Merger schläft. Solange eine Welle läuft, prüft er alle 3 Minuten und weckt aus der Cloud. Einzelheiten: [Feinplanung 1.6.5](neustart/feinplanung-1.6.5.md), Abschnitt 6. Der Wecker auf Peters PC wird dabei nicht verwendet.
- **Lebenszeit einer Sitzung:** Der Chat ist nicht der Speicher; was gilt, steht im Repository (Auftrags-Issue, PR, letzte Übergabe). Ein Thread je Auftrag, Neustart ist der Normalfall. Eine Sitzung übergibt sofort, wenn der Verlauf verdichtet wurde oder der Kontext fast voll ist, der Chat dem Repository widerspricht oder Peter es verlangt. Widersprechen sich Meldung und Repository, gilt das Repository; der Widerspruch steht in der Übergabe. Kurzbefehl `stop, gesichert übergeben` (nur von Peter): sofort anhalten, Stand sichern (Branch gepusht, Entwurf-PR oder PR-Kommentar), Übergabe mit `Weiter:` ins Auftrags-Issue, drei Zeilen an Peter. Der Befehl ist keine Freigabe und kein Merge.

## 2. Wellen, Zeilen und Aufträge

- **Wellen:** Die Feinplanung gliedert die Arbeit in Wellen (bisher 0 bis 25) mit je bis zu fünf Zeilen (z. B. `W1-A`). Zeilen einer Welle berühren verschiedene Verzeichnisse und laufen parallel; eine Welle beginnt erst, wenn die vorige gemergt ist. Ausnahme 1.7 (Entscheidung Peter, 02.01.2027): jede Zeile startet, sobald ihre Vorgänger gemergt sind ([Feinplanung 1.7](neustart/feinplanung-1.7.md), Abschnitt 4).
- **Aufträge sind GitHub-Issues.** Ein Issue je Zeile (Umsetzungsvorlage: Abschnitt 5.1), ein Thread, ein Branch, ein PR. Größere Vorhaben werden in Zeilen mit je eigenem Issue geschnitten. Die Übersicht der Wellen führt der Koordinator (ANH-CODEBOSS), etwa als Tabelle in einem Sammel-Issue je Welle (Zeile, Issue, Thread, Stand, PR); er ändert sie, die Code-Threads nur die eigene Zeile. Aufträge ohne Freigabe von Peter werden nicht begonnen.
- **Stände einer Zeile:** `angelegt, nicht freigegeben` → `bereit` (nach Freigabe von Peter) → `in Arbeit (Rolle, Branch)` → `PR #… offen` → `erledigt (PR #…, Merge sha)`; außerdem `wartet (auf …)` und `zurückgestellt (bis …)`.
- **Größen** S, M, L (1, 2, 3 Punkte) ohne Zeitangabe, wie in der Feinplanung; keine Terminzusagen.
- **Gemeinsame Dateien** gehören je Welle genau einer Zeile (dem „Eigner“): Plugin-Hauptdatei, `composer.json`, Menü-Registry, Einstellungs-Schema, Capabilities-Liste (Eigner W1-F), Tabellen-Schema (Eigner W1-D). Dazu die Regeldateien (`START.md`, `AGENTS.md`, `CLAUDE.md`, diese Seite, `.github/pull_request_template.md`) und Workflows unter `.github/workflows/`. Ein Thread ändert eine gemeinsame Datei nur, wenn seine Zeile Eigner ist; sonst wartet er auf den Merge des Eigners oder meldet es an ANH-CODEBOSS und verteilt sich nie selbst um.
- Jeder Auftrag und jeder PR nennt die Dateien, die er berührt. Vor einem eigenen Änderungspaket mit `gh api repos/ploeffler/autonewshost/compare/main...<branch>` nachsehen, welche Dateien parallele Branches berühren.

## 3. Labels

| Label | Bedeutung |
|---|---|
| `in-arbeit:code` | wird gerade in einem Code-Thread umgesetzt; Issue-Text nicht mehr umschreiben, nur kommentieren |
| `in-arbeit:anh-code`, `-anh-code-2`, `-anh-code-3`, `-anh-code-4`, `-anh-code-5` | Rollen-Label: welcher Thread den Auftrag hat (fehlende Labels legt ANH-CODEBOSS an) |
| `braucht-entscheidung` | wartet auf eine Entscheidung von Peter |
| `bug`, `enhancement`, `chore`, `test` | Art des Auftrags |

- `in-arbeit:code` und **genau ein** Rollen-Label werden **gemeinsam** mit dem Übernahme-Kommentar gesetzt und **gemeinsam** nach dem Merge entfernt, der das Issue abschließt. Bei Teilumsetzung bleiben sie, solange weitergearbeitet wird.
- Labels werden mit `gh api repos/ploeffler/autonewshost/labels` (REST) angelegt; `gh label` ist in Claude-Cloud-Sitzungen gesperrt.

## 4. Regeln für Code-Threads (ANH-CODE, -CODE-2 bis -CODE-5)

### 4.1 Übernehmen

- Vorher offene PRs und Branches mit der Issue-Nummer prüfen, Issues mit `in-arbeit:code` und die Dateien laufender Branches beachten. Gibt es schon `in-arbeit:code`, einen offenen PR oder Branch zur Zeile: nicht nehmen, dem Koordinator kurz begründen.
- Kommentar **„Übernahme <Zeile>“** im Ziel-Issue: Rolle, Thread, Branch, vorgesehene Dateien, Startzeit. Zugleich `in-arbeit:code` und das Rollen-Label setzen und die eigene Zeile in der Wellenübersicht auf „in Arbeit“.
- Danach erneut auf konkurrierende Übernahme prüfen. Bei Konkurrenz: stoppen, ANH-CODEBOSS informieren, nichts selbst umverteilen.

### 4.2 Branch und Commits

- Ein Thread = ein Branch = ein offener PR. Vom aktuellen `main` abzweigen; Namen `feat/`, `fix/`, `docs/`, `chore/` mit Issue-Nummer und Kurzname, z. B. `fix/375-haengende-folge`; gibt die Umgebung einen Branch vor, gilt dieser. Baut der Auftrag auf einem offenen PR auf: von dessen Branch abzweigen und im PR „Baut auf #N auf“ nennen.
- Commits, PR-Texte und Issues auf Deutsch. Commit-Titel beginnt mit `#<Issue>:` (z. B. `#375: Hängende Gesprächsfolge läuft weiter`). Git-Benutzer nicht ohne Rückfrage ändern.
- Nur Dateien des Auftrags ändern; fremde, nicht committete Arbeit nie verwerfen, stashen oder überschreiben. Branches nicht löschen, sondern die Liste Peter nennen.

### 4.3 Prüfen vor dem PR

- **Prüfbericht:** `bin/verify.sh` fährt Lint und Unit-Tests; die vollständige Ausgabe kommt unter „Belege“ in den PR. Gezielte Tests laufen mit `composer test -- --filter <Name>` in `plugin/autonewshost`. Die ganze Suite nicht am Stück mit `phpunit` starten und nicht wiederholen, wenn sich seit dem letzten grünen Lauf nichts geändert hat; bei reinen Dokumenten zusätzlich Verweise und Widersprüche von Hand prüfen. Was nicht lief, steht im PR als „nicht gelaufen“, nie als bestanden.
- **Keine volle WP-Testsuite lokal** (Entscheidung Peter, 02.01.2027: „Je PR nur Lint und Unit-Tests“): `bin/verify.sh` lässt sie ohne `ANH_VOLLPROBE=1` aus. Einzelne Fälle laufen gezielt mit `composer test:wp -- --filter <Name>`; die WP-Testsuite läuft auf mehreren Prozessen (`bin/test-wp.sh`, je Prozess eigene Datenbank und eigenes WordPress, `ANH_TEST_PROCESSES` setzt die Zahl).
- **Vollprobe nur vor dem Release:** Die volle WP-Testsuite, `docker/dev` und der Portainer-Stack laufen in der CI nur als Vollprobe – auf Anruf (`workflow_dispatch`) und im Versions-PR, also bei reiner Versionsnummer ohne Tag `v<Version>`; die Bedingung prüft `bin/vollprobe.sh`. Vor dem Merge des Versions-PR muss sie grün sein ([`docs/release.md`](../release.md)).
- **Tests:** PHPUnit: Unit-Tests mit Brain Monkey und die WP-Testsuite. Tests nie überspringen oder abschalten.
- Actions in Workflows auf Commit-SHA pinnen. Workflow-Dateien zu ändern ist sensibel und im PR ausdrücklich zu nennen.
- Den Diff von Hand durchsehen: unerwünschte Änderungen, Fehlerbehandlung, Randfälle, keine Secret-Werte.
- Die CI auf GitHub muss für den aktuellen Kopf grün sein; je PR prüft sie Lint, React-Hooks, Unit-Tests und das Render-Skriptpaket. Der Code-Thread wartet nicht darauf, sondern bessert bei Rot nach.
- **Sicherheit** in jeder Zeile nach der Feinplanung: Eingaben bereinigen, Ausgaben escapen, Nonce plus Capability bei jeder Aktion und REST-Route, `$wpdb->prepare`, keine Schlüssel im Quelltext, gespeicherte nur verschlüsselt (KI und andere Dienste nur über die Verbindungen des Plugins), KI-Kennzeichnung nie abschaltbar. Nicht live oder am Gerät Prüfbares steht im PR als „nicht live geprüft“ und wird nie als bestanden gemeldet.

### 4.4 Pull Request

Titel auf Deutsch. Die Beschreibung hat **diese Teile in dieser Reihenfolge**; gibt es zu einem Teil nichts, steht „keine“. Die Vorlage [`.github/pull_request_template.md`](../../.github/pull_request_template.md) bietet GitHub beim Anlegen eines PR an.

1. **Worum es geht** – Auftrag (Issue, Zeile) und Wirkung
2. **Änderungen**
3. **Berührte Dateien** – gemeinsame Dateien und Workflows ausdrücklich
4. **Belege** – Prüfbericht (`bin/verify.sh`), gezielte Tests mit Ergebnis, was nicht lief bzw. nicht live geprüft ist
5. **Doku** – betroffene Anleitungen oder „keine“
6. **Merge-Risiko** – niedrig, mittel oder hoch mit Begründung
7. **Nicht umgesetzt** – Punkt mit Grund oder „keine“
8. `Closes #N` nur, wenn nichts mehr zu prüfen ist; folgt eine Abnahme oder Handprüfung, `Refs #N`

- Offene Einzelheiten entscheidet der Code-Thread mit der naheliegenden Lösung und nennt sie im PR als **„Entscheidung: …“**. Nur bei teurem oder mehrdeutigem Umfang nachfragen, als Kommentar im Issue. Abweichungen der Feinplanung vom Ist-Stand (Schnittstellen, Dateinamen) stehen als Kommentar im Issue.
- Keine Planungsentscheidungen (Wellen, Reihenfolge, Umsetzungsvorlagen umschreiben).
- Den offenen PR melden (Nummer, Zeile, berührte Dateien) an ANH-CODEBOSS bzw. ANH-MERGE und den nächsten Auftrag ohne gemeinsame Dateien nehmen. Bei roter CI bessert der Thread nach, der den PR geschrieben hat.

### 4.5 Übergabe

Kommentar **„Übergabe <Zeile>“** im Ziel-Issue, auch wenn der Auftrag nicht fertig ist:

```markdown
**Übergabe <Zeile>** – <Rolle>, <Datum, Uhrzeit>
- Branch: `<branch>` · PR: #<n> · letzter Commit: `<sha>`
- Prüfbericht: <Urteil, Link zum PR>
- Stand: <fertig / Teilumsetzung: was fehlt>
- Offene Punkte / Handprüfung: <…>
- Nächster Schritt: <wer, was>
- Weiter: <ein Satz, nur bei Wechsel der Sitzung>
```

Nicht Verfügbares als „nicht verfügbar“ angeben, **nichts schätzen**.

### 4.6 Konflikte

1. Zuerst `main` normal in den eigenen PR-Branch mergen. Nie Force-Push, nie fremde Branches ändern, nie einen leeren Commit oder Schließen und Öffnen des PR, um die CI anzustoßen.
2. Geht es nicht: Patch samt Basis-SHA und Blocker sichern, an ANH-CODEBOSS übergeben, mit unabhängiger freigegebener Arbeit weitermachen.

### 4.7 Nie

Selbst mergen, Tags oder Releases anlegen, Pages oder Website veröffentlichen, Force-Push, Tests überspringen, Secret-Werte lesen oder ausgeben, Repo-Einstellungen, Rulesets, Secrets oder Variablen ändern, Branches, Tags oder Releases löschen, andere Repositories ändern (Factchecker nur über dessen Issues, es sei denn, der Auftrag nennt es ausdrücklich).

## 5. Regeln für Planung (ANH-PLAN, ANH-CODEBOSS)

### 5.1 Umsetzungsvorlage im Issue

Jedes Ziel-Issue enthält alles, was die Umsetzung braucht, ohne Chatverlauf:

```markdown
## Ziel
## Entscheidungen
- Entscheidung Peter, <Datum>: …
- offen: … (ausdrücklich als offen)
## Umsetzung
<Zeile der Feinplanung, Dateien, Schnittstellen, Eigner gemeinsamer Dateien>
## Grenzen
## Tests
## Abnahme
- [ ] <Kriterium> (wer: Peter / Code-Thread)
## Nicht in diesem Issue
## Bezüge
```

Entscheidungen stehen als Kommentar „Entscheidung Peter, <Datum>: …“ im Issue. Der Abschnitt „Entscheidungen“ wird nur nachgezogen, solange niemand am Issue arbeitet (kein `in-arbeit:code`).

### 5.2 Vor der Freigabe eines Auftrags muss feststehen

1. Alle Entscheidungen, die den Zuschnitt ändern, sind in **einer** Runde getroffen; Offenes steht als „offen“, nicht als Annahme.
2. Abhängigkeiten und gemeinsame Dateien (mit Eigner) sind benannt; serielle Ketten sind als solche markiert.
3. Doppelbearbeitung ist ausgeschlossen (Labels, Kommentare, offene PRs).
4. Die Abnahme ist beschrieben (Kriterien, wer, wo); was sich nur live oder von Hand prüfen lässt, ist ein eigener Punkt mit Zuständigem.
5. Peter hat den Auftrag freigegeben.

### 5.3 Parallel planen

Aufträge so zuschneiden, dass bis zu fünf Code-Threads gleichzeitig arbeiten. Ketten über gemeinsame Dateien entzerren: die Änderung an der gemeinsamen Datei zuerst, klein und früh, oder in eine Zeile legen. Größen und Reihenfolge der Wellen stehen in der Feinplanung; Änderungen daran sind Planungsentscheidungen und gehen über Peter.

### 5.4 Vorabprüfung und Blocker

Vor jeder Welle und immer, wenn Peter nicht da ist, prüft ANH-CODEBOSS:

1. Jede Zeile der Welle ist einem Code-Thread zugewiesen.
2. Die vorige Welle ist gemergt; die Freigaben von Peter sind im jeweiligen Thread selbst eingeholt (die Weitergabe über die Koordination zählt nicht).
3. Es gibt keine offenen Blocker.

Blocker löst ANH-CODEBOSS zuerst selbst. Was er nicht lösen kann, legt er Peter einzeln als Entscheidungskarte vor. Entscheidungen über Zuschnitt und Ziel werden in einer Runde gebündelt, mit wenigen Optionen und einer Empfehlung; bis zur Antwort wird an der empfohlenen Option weitergearbeitet, solange nichts Unumkehrbares ansteht.

## 6. Merge

- **Dauerfreigabe nur bis 1.7** (Entscheidung Peter, 02.01.2027, im Projekt: „mergen / v1.6.8 als zwischenrelease herausbringen, danach gleich weitermachen bis 1.7 / automerge bis zum ziel / v1.7 dann auch veröffentlichen“): ANH-MERGE mergt grüne PRs von 1.6.8 und 1.7 ohne Rückfrage, und v1.6.8 und v1.7 werden ohne Rückfrage veröffentlicht, wenn alles grün ist (das deckt die beiden Versions-PRs nach bestandener Vollprobe, bei 1.7 auch nach der Gesamtabnahme). Umfasst sind die Zeilen der [Feinplanung 1.7](neustart/feinplanung-1.7.md) samt ihren Regel- und Dokument-PRs. Nicht umfasst: PRs außerhalb davon, bezahlte Läufe und Versuche am echten Konto, Löschen, Docker-Images, GitHub Pages, Secrets, Variablen, Schutzregeln und Hosting. Sie endet mit dem Release v1.7. Der Bau ist damit freigegeben.
- **Sonst keine Dauerfreigabe.** Die für 1.6.7 ist mit dem Release v1.6.7 ausgelaufen, ebenso die früheren bis 1.0, 1.1, 1.2, v1.2.5, v1.3, v1.4, v1.5, v1.6 und v1.6.5. Außerhalb von 1.6.8 und 1.7 mergt ANH-MERGE nur, was Peter freigegeben hat.
- **Von einer Freigabe zum Mergen nicht umfasst:** PRs mit roten, fehlenden oder laufenden Prüfungen und alle unumkehrbaren Schritte außerhalb des Merges (Tags, Releases, Veröffentlichung, Löschen, Secrets, Variablen, Schutzregeln, Hosting). Dafür braucht es weiter die ausdrückliche Freigabe von Peter, je PR bzw. je Schritt; ein bloßes „ok“, ein Upload oder ein grüner Check ist dafür keine Freigabe.
- Es gibt keinen Merge-Wächter und keinen Merge-Workflow; der Merge bleibt ein Schritt von ANH-MERGE.
- Ausgeführt von **ANH-MERGE** (ab Welle 40 eine eigene OpenHands-Unterhaltung), nie von der Sitzung, die den PR geschrieben hat.
- **Bedingungen:** die CI (`.github/workflows/ci.yml`) für den aktuellen Kopf ist grün, der Merge-Zustand ist sauber, kein offener Änderungswunsch, kein Label `braucht-entscheidung`, im Issue steht kein offener Merge-Vorbehalt. Das Ergebnis für den aktuellen Kopf wird vor dem Merge nachgewiesen, nicht angenommen. Bei Rot, Konflikt oder unbekanntem Zustand mergt niemand, es wird gemeldet.
- **Methode:** immer **Merge-Commit**; nie squashen oder rebasen, nie Force-Push.
- **Reihenfolge:** Eine Welle wird vollständig gemergt, bevor die nächste beginnt (nicht bei 1.7, Abschnitt 2); PRs einer Welle in der Reihenfolge, die Eigner gemeinsamer Dateien zuerst.
- **Nach dem Merge:** beide Labels entfernen, Zeile in der Wellenübersicht auf „erledigt (PR #…, Merge sha)“, Übergabe aktualisieren, Issue schließen; Branches nicht löschen, sondern die Liste zur Bereinigung an Peter nennen.

## 7. Releases

- Tag, Release und Veröffentlichung nur auf ausdrückliche Freigabe von Peter („vX.Y.Z veröffentlichen“), je Schritt. Ablauf: [`docs/release.md`](../release.md).
- **Der Merge des Versions-PR ist die Veröffentlichung:** `release.yml` legt danach Tag und Release mit den ZIPs an. Auch eine Dauerfreigabe deckt diesen PR allein nicht, es braucht Peters Freigabe für genau dieses Release.
- **Docker-Images** erst wieder zu Version 2.0, zu keiner Version 1.x mehr (Entscheidung Peter, 30.12.2026). Sie entstehen nur von Hand über `docker.yml` und mit eigener Freigabe.
- Umschalten, Löschen, Secrets, Variablen, Schutzregeln und Hosting bleiben bei Peter, getrennt je Schritt.
- **GitHub-Pages-Seite:** `pages.yml` veröffentlicht den Ordner `seite/` nach jedem Merge, der ihn ändert. Ein solcher PR braucht deshalb Peters Freigabe; eine Dauerfreigabe allein deckt ihn nicht.
