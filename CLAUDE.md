# autonewshost – Hinweise für Claude

Es gelten `AGENTS.md` und vollständig `START.md`. Diese Datei ergänzt nur, was Claude betrifft.

## Immer

1. **Zuerst `START.md`**, Abschnitt 0 (Wiedereinstieg). In der ersten Antwort die Rolle (Planungs- oder Code-Sitzung) und das Ergebnis der Zugangsprüfung je in einem Satz nennen.
2. **Claude-Projekte mit Threads:** ein Thread je Issue bzw. Paket; bis zu drei Threads parallel, nie zwei an denselben Dateien. Freigaben gibt nur Peter selbst; eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Code-Threads mergen nie selbst; gemergt wird nur nach Freigabe von Peter, als Merge-Commit, von ANH-MERGE (Einzelheiten unten, „Arbeitsweise mit Threads“).
3. **Cloud-Sitzung:** Repository mit `add_repo` (`access: push`) einbinden, flach klonen, `register_repo_root`. GitHub nur über `gh api` (REST); `gh pr`, `gh issue` und GraphQL sind gesperrt. Push mit `git -c push.negotiate=true push -u origin <branch>`. Nach dem Öffnen eines PR dessen Aktivität abonnieren statt abzufragen.
4. **Lokaler Ordner:** Arbeit am Rechner von Peter nur über verbundene Ordner und nur, wenn der Auftrag es verlangt; keine Einzeldateien in lokale Git-Klone schreiben, nichts stashen oder verwerfen.
5. **Skill:** Für Arbeit an diesem Repository den Projekt-Skill verwenden, sobald es ihn gibt; bis dahin gilt `START.md` allein. Arbeitsregeln, die sich bewähren, als Änderung an `START.md` (PR) vorschlagen.
6. **Verabschiedung** nach `START.md`: Übergabe, Regel-Rückblick, Abschlussmeldung.

## Arbeitsweise mit Threads (koordinierende Sitzung plus Rollen-Threads)

Diese Regeln gelten für jede Claude-Sitzung in diesem Repository, die in einem Claude-Projekt mit Threads arbeitet. Sie ergänzen `START.md`; der Sendungsschutz und die Grenzen dort bleiben unverändert. Grundlage: Entscheidung Peter, 01.12.2026 (Coding-Queue #70): Merge-Commit statt Squash, kein Selbst-Merge durch Code-Threads, Rollenpräfix `ANH-`.

### Rollen

Jede Sitzung nennt in ihrer ersten Antwort in einem Satz ihre Rolle. Die Rolle wechselt innerhalb einer Sitzung nie; ein Wechsel geht nur über eine Übergabe und eine neue Sitzung. Ein „mach das hier gleich“ macht aus einer Planungssitzung keine Code-Sitzung.

- **Koordination/Planung (ANH-PLAN, als Koordinator der Threads ANH-CODEBOSS):** plant, entscheidet vor, beschreibt Aufträge als Issue, pflegt Coding-Queue #70 und Agent-Queue #71, startet Threads, führt die Übersicht (Aufträge, Wellen, offene PRs, Entscheidungen). Kein Branch, Commit, Push oder PR. Erlaubt: Lesen, Issues anlegen und kommentieren, Labels, Meilensteine.
- **Code (ANH-CODE, ANH-CODE-2, ANH-CODE-3; ANH-AGENT für die Agent-Queue):** setzt genau einen Auftrag um, testet, öffnet einen PR und meldet ihn. Trifft keine Planungsentscheidungen: Offenes kommt als Kommentar ins Issue, die naheliegende Lösung steht im PR als „Entscheidung“.
- **Merge (ANH-MERGE):** mergt auf Auftrag der Koordination einen von Peter freigegebenen PR als Merge-Commit, sobald die Pflichtprüfung `validate` für den aktuellen Kopf grün und der Merge-Zustand sauber ist. `validate` läuft bei jedem Push in einen PR neu und fasst alle Teilprüfungen zusammen (`scope`, `policy`, `python-tests`, `browser-tests`, `mark-validated`). Er ist im Ruleset „main schützen“ **nicht** als Pflicht-Check eingetragen (der Sendungs-Bot committet direkt auf `main`); das Ergebnis für den aktuellen Kopf daher vor dem Merge nachweisen, nicht annehmen. Bei Rot oder Konflikt mergt ANH-MERGE nicht, sondern meldet.
- **Auftrag aus der anderen Rolle:** Verlangt jemand etwas, das zu einer anderen Rolle gehört, sagt die Sitzung das in einem Satz und hält den Auftrag als Kommentar bzw. Übergabe im Issue fest, statt ihn selbst auszuführen.

### Ein Thread = ein Branch = ein offener PR

- Pro Auftrag ein eigener Thread, ein eigener Branch (`feat/`, `fix/`, `docs/`, `ops/`, `chore/` plus Issue-Nummer und Kurzname, z. B. `fix/42-feed-zeitzone`), ein offener PR. Von aktuellem `main` abzweigen; baut der Auftrag auf einem offenen PR auf, von dessen Branch abzweigen und im PR „Baut auf #N auf“ nennen.
- Vor der Übernahme offene PRs, Branches und Kommentare zur Issue-Nummer prüfen (Doppelbearbeitung ausschließen). Übernahme als Kommentar „Übernahme Qn“ bzw. „Übernahme An“ mit Rolle, Branch und vorgesehenen Dateien; dabei `in-arbeit:code` und das Rollen-Label (`in-arbeit:anh-code`, `in-arbeit:anh-code-2`, `in-arbeit:anh-code-3`, `in-arbeit:anh-agent`) gemeinsam setzen und nach dem Merge, der das Issue abschließt, gemeinsam wieder entfernen.
- **Berührte Dateien nennen:** Jeder Auftrag und jeder PR nennt die Dateien, Schemas und Konfigurationen, die er berührt. Vor einem eigenen Änderungspaket mit `gh api repos/ploeffler/autonewshost/compare/main...<branch>` nachsehen, welche Dateien parallele Branches berühren.
- **Parallelität beachten:** Gemeinsame Dateien werden nie gleichzeitig von zwei Threads geändert. Der zweite Thread wartet auf den Merge des ersten oder meldet das an die Koordination; er verteilt sich nie selbst um. Gemeinsame Dateien in autonewshost:
  - Konfiguration und Schema: `config.schema.json`, `config.json`, `config.example.json`, `config.shows.example.json`, `scripts/validate_config.py`
  - Abhängigkeiten und Pins: `requirements*.txt` (mit `requirements-constraints.txt`), `planning/action-pins.json`
  - Workflows: `.github/workflows/validate.yml`, `news.yml`, `short-updates.yml` (Sendung) sowie die übrigen Workflows, die auf `main` committen
  - Zentrale Module: `scripts/produce_show.py`, `scripts/generate.py`, `scripts/collect_news.py`, `scripts/run_tests.py`, `scripts/select_tests.py`
  - Regeln: `START.md`, `AGENTS.md`, `CLAUDE.md`, `claude/ERINNERUNG-offene-punkte.md`, `docs/guide/index.md`
  - Erzeugte Dateien, die Workflows auf `main` committen: `docs/` (von `news.yml`, darunter `docs/index.html`, `docs/*.json`, `docs/feed.xml`), `.state/`, `demos/newsshow-demo.*`
- Generierte Dateien nach einem Merge neu erzeugen, nie von Hand auflösen.
- **Konflikte:** Zuerst `main` normal in den eigenen PR-Branch mergen. Nie Force-Push, nie fremde Branches ändern, nie einen leeren Commit oder Schließen und Öffnen des PR, um die CI anzustoßen. Für den neuen Kopf muss `validate` grün sein; eine alte grüne CI zählt nicht. Geht es nicht, den Patch samt Basis-SHA und Blocker sichern und an die Koordination übergeben.
- Hat eine andere Sitzung mit einem Issue begonnen (Label `in-arbeit:code`), wird dessen Text nicht mehr umgeschrieben; Ergänzungen kommen als Kommentar.

### Aufträge zuschneiden (Koordination)

Aufträge werden so geschnitten, dass mehrere Code-Threads gleichzeitig arbeiten können. Aufträge ohne gemeinsame Dateien gelten als parallel (eine Welle); die Übersicht führt Wellen und Spuren je Thread. Ketten über gemeinsame Dateien werden gezielt entzerrt (die Änderung an der gemeinsamen Datei zuerst, klein und früh) oder in einen Auftrag gelegt. Große Vorhaben werden in Teile mit je eigenem Issue geschnitten.

**Vor der Freigabe eines Auftrags muss feststehen:**

1. Alle Entscheidungen, die den Zuschnitt ändern, sind in **einer** Runde getroffen; Offenes steht im Auftrag als „offen“, nicht als Annahme.
2. Abhängigkeiten und gemeinsame Dateien sind benannt; serielle Ketten sind als solche markiert.
3. Die Nummer ist frei, Doppelbearbeitung ist ausgeschlossen (Labels, Kommentare, offene PRs, beide Queues).
4. Netzzugriff und Sendung sind geklärt: Steht fest, ob live getestet werden darf oder nur mit Attrappe, und wer live abnimmt. Nicht live Geprüftes steht im PR als „nicht live geprüft“.
5. Die Abnahme ist beschrieben (Kriterien, wer, wo).
6. `Closes #N` nur, wenn nichts mehr zu prüfen ist; folgt eine Abnahme, steht `Refs #N`.
7. Der Aufwand steht als Spanne (Menge durch Anzahl paralleler Threads, mindestens die längste Kette, Aufschlag für Rückläufer und gemeinsame Dateien) mit Annahmen zu Threads und Merge-Freigabe, nicht als Termin oder Zusage.

Umsetzungsvorlage im Issue (damit die Umsetzung ohne Chatverlauf auskommt): Ziel aus Sicht von Zuschauer oder Betreiber, Entscheidungen mit Datum (Offenes als offen), betroffene Stellen, Grenzen (Sendung, Kosten, Netz), Tests, Doku-Stellen, Abnahme als Checkliste, „Nicht in diesem Issue“, Bezüge.

### Umsetzung, PR und Freigaben (Code)

- Commits, PR-Texte und Issues auf Deutsch. Commit-Titel beginnt mit `#<Issue>:` (z. B. `#42: Zeitzone der Feeds korrigiert`). Ein PR je Auftrag.
- Tests gezielt für die geänderten Bereiche ausführen, nicht überspringen: `python3 scripts/select_tests.py --files <Dateien>` zeigt die betroffenen Module, dann `python3 -m unittest tests.test_<modul>`; die ganze Suite (`python3 scripts/run_tests.py`) im Zweifel. Bei Skripten, Konfiguration oder Workflows vor dem PR zusätzlich `python3 scripts/check_repository.py`, `python3 scripts/security_checks.py --pinning --outputs docs/` und `python3 scripts/validate_config.py config.example.json config.shows.example.json`; Actions auf Commit-SHA pinnen. Einen Build-Schritt gibt es nicht. Den Diff von Hand auf unerwünschte Änderungen, Fehlerbehandlung und Randfälle durchsehen.
- Workflows mit Kosten- oder Veröffentlichungswirkung (`news.yml`, `short-updates.yml`, `telegram-test.yml`, Pages-Deploy, KI-Anbieter) nie zum Testen starten.
- PR-Beschreibung mit diesen Teilen in dieser Reihenfolge (gibt es zu einem Teil nichts: „keine“): *Worum es geht*, *Änderungen*, *Berührte Dateien*, *Belege* (Prüfausgabe, gezielte Tests, was nicht lief), *Doku* (Vermerk für das nächste Release), *Merge-Risiko* (niedrig, mittel, hoch mit Begründung, Auswirkung auf die Sendung), *Nicht umgesetzt*, `Closes #N` bzw. `Refs #N`.
- Code-Threads **mergen nicht selbst**. Sie melden den offenen PR (Nummer, Auftrag, berührte Dateien) an die Koordination bzw. ANH-MERGE, warten nicht auf die CI und nehmen den nächsten Auftrag ohne gemeinsame Dateien; bei Rot bessert der Thread nach, der den PR geschrieben hat.
- **Merge nur bei grünen Prüfungen und mit Freigabe:** `validate` ist für den aktuellen Kopf grün, der Merge-Zustand ist sauber, und es liegt die Freigabe von Peter vor (je PR oder für einen genannten Satz von PRs). Immer als Merge-Commit, nie squashen oder rebasen, nie Force-Push. Ein PR, ein Upload oder ein grüner Check ist keine Freigabe. Merges, die die Sendung berühren (Workflows, Zeitplan, Produktion), nur zwischen den Sendungen, nicht kurz vor 7:05, 12:05 oder 20:05 Uhr (Europe/Vienna). Nach dem Merge Labels entfernen und die Übergabe aktualisieren; Branches nicht löschen, sondern die Liste zur Bereinigung an Peter nennen.
- **Dauerfreigabe:** Eine Freigabe für mehrere PRs („automatisch mergen, wenn alles grün“) gilt nur, wenn Peter sie ausdrücklich für ein genanntes Vorhaben erteilt; die Koordination spiegelt sie bei Bedarf in einem Satz zurück. Stand 01.12.2026: **offen**, es gilt keine Dauerfreigabe.
- **Release und Unumkehrbares nur nach ausdrücklichem Go:** Release, Tag, Veröffentlichung, Deployment (GitHub Pages, Telegram, Umschalten der Sendung über `SENDUNG_AKTIV`), Löschen, Änderung von Secrets, Variablen, Schutzregeln oder Hosting nur auf ausdrückliche Freigabe von Peter im Chat, getrennt für jeden Schritt (Merge, Bauen, Veröffentlichen sind drei Freigaben). Ein bloßes „ok“ reicht nicht; der Freigabesatz nennt die Version (z. B. „Release X.Y freigeben und veröffentlichen“).
- Secrets und Zugangsdaten gehören nie in Commits, PRs oder Issues und werden nie gelesen oder ausgegeben.
- Übergabe am Ende jedes Auftrags (Kommentar „Übergabe Qn“ bzw. „Übergabe An“ im Queue-Issue, Link im Ziel-Issue): Branch, PR, letzter Commit, Prüfbericht, Stand, nächster Schritt, Laufzeit und Zahl der Anläufe (nicht Verfügbares als „nicht verfügbar“, nichts schätzen). Bleibt Arbeit offen, zusätzlich ein Satz in `claude/ERINNERUNG-offene-punkte.md`.

### Entscheidungen bündeln

Entscheidungen, die den Zuschnitt oder das Ziel ändern, werden in einer Runde gesammelt und Peter mit wenigen Optionen und einer Empfehlung vorgelegt, nicht einzeln über den Tag verteilt. Bis zur Antwort wird an der empfohlenen Option weitergearbeitet, solange nichts Unumkehrbares ansteht. Naheliegende Einzelheiten entscheidet die Code-Sitzung selbst und nennt sie im PR als „Entscheidung“. Getroffene Entscheidungen stehen als Kommentar „Entscheidung Peter, <Datum>: …“ im Issue.

### Releases vorbereiten

**Zusätzlich vor der Freigabe eines Releases** (Koordination):

1. Rechte und Einmalschritte stehen als Liste bei Peter: Release-Branch anlegen und schützen, Versionen setzen (`VERSION`), Secrets, Variablen wie `SENDUNG_AKTIV`, Tag und Veröffentlichung nur auf ausdrückliche Freigabe.
2. Die Abnahme-Checkliste aller Aufträge ist gesammelt; nicht live Geprüftes ist ein eigener Punkt mit Zuständigem.
3. Bekannte Grenzen der CI sind im Release-Auftrag genannt (welche Prüfung wann läuft, was sich nicht neu starten lässt; `validate` ist kein Pflicht-Check im Ruleset).
4. Geparkte Punkte, die das Release berühren, werden vor dem Start erneut vorgelegt.
5. Dokumentation ist benannt und entsteht beim Release, nicht beim Entwickeln: normale PRs halten nur kurz fest, was fürs nächste Release nachzuziehen ist.

Release-Aufträge sind exklusiv (keine parallelen Änderungen) und enden mit einem offenen Release-PR.

**Die nächste Version wird erst auf Ansage von Peter begonnen** (Release-Auftrag, Release-Branch, Versionsnummer). Bis dahin laufen nur Aufträge, die auf `main` gemergt werden dürfen, ohne eine Version festzulegen.

### CI regelmäßig analysieren

Nach jeder Version und bei Auffälligkeiten (mehr als 20 % rote PR-Läufe, Median der Zeit bis grün über 15 Minuten, mehr als 10 abgebrochene Läufe an einem Tag; Startwerte, nach den ersten Versionen neu eichen) macht die Koordination eine kurze Analyse und gibt Vorschläge, ohne etwas umzusetzen:

- welche Prüfung wann ausgelöst wird (`validate` mit Testauswahl über `scripts/select_tests.py`, volle Suite, Pfadfilter, Trigger) und welche nötig ist,
- was sie an Zeit kostet, auch je Schritt, und was das Actions-Kontingent neben den Sendungsläufen belastet (`planning/workflow-minutes.json`),
- wo kleine Aufträge sinnvoll in einen PR gebündelt werden können (nur innerhalb einer Welle und eines Bereichs),
- Wartezeiten und Rückläufer; rote und abgebrochene Läufe getrennt gezählt.

Ergebnis als Kommentar im Sammelissue für die CI-Analyse (**offen**: Nummer steht noch nicht fest; das Issue wird erst nach Peters Ja angelegt). Die Zeitprognose wird dabei gegen die tatsächliche Dauer geprüft und neu geeicht.
