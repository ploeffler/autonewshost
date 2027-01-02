# autonewshost – Start für Sitzungen

Diese Datei ist der Einstieg für jede KI-Sitzung (Claude, Codex, andere) in diesem Repository. `AGENTS.md` und `CLAUDE.md` verweisen hierher; bei Widerspruch gilt diese Datei, bei Widerspruch zu einer neueren Entscheidung von Peter gilt die Entscheidung. Die ausführlichen Arbeitsregeln (Rollen, Aufträge, Wellen, PR, Prüfbericht, Merge, Übergabe) stehen in [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md) und gelten zusammen mit dieser Datei.

**Was autonewshost ist:** ein WordPress-Plugin unter `plugin/autonewshost/`, dazu das Render-Skriptpaket `worker/` und der Docker-Stack `docker/`. Veröffentlicht sind die Versionen auf der [Release-Seite](https://github.com/ploeffler/autonewshost/releases). Der Nachrichtenteil (`src/Newsdesk/`) stammt aus dem Factchecker-Plugin (`ploeffler/factchecker`), das seit 1.1.0 nicht mehr nötig ist; gearbeitet wird im Redaktionssystem im Frontend (`/redaktion/`). Lizenz GPL-3.0-or-later.

**Altbestand:** Die frühere Python-Anwendung („PersonalNewsHost“) ist abgebrochen. Sie liegt unter `legacy/` und im Tag `python-0.2`, ihre Anleitungen unter `docs/guide/` tragen einen Hinweis. Dort wird nicht weiterentwickelt.

Grundlage der Arbeit:

- [Stand und Entscheidungen](docs/guide/neustart/README.md): was gilt und was veröffentlicht ist, mit Links zu allen Plänen. Vor jeder neuen Arbeit lesen
- [`feinplanung-1.7.md`](docs/guide/neustart/feinplanung-1.7.md): die laufende Feinplanung (wird gebaut); [`feinplanung-1.6.7.md`](docs/guide/neustart/feinplanung-1.6.7.md): die letzte abgeschlossene; [`planaenderung-1.1.md`](docs/guide/neustart/planaenderung-1.1.md): Begriffe und Navigation des Redaktionssystems
- [`feinplanung-wp-plugin-bis-1.0.md`](docs/guide/neustart/feinplanung-wp-plugin-bis-1.0.md): daraus gelten weiter die „Gemeinsamen Regeln für jede Zeile“
- [Dokumentation des Plugins](docs/README.md)

## So startest du

**Code-Thread** (Claude-Projekt, Claude Code, Codex):

> Code-Thread (ANH-CODE) für ploeffler/autonewshost. Auftrag: Issue #<N> (bei einer Welle dazu die Zeile der Feinplanung). Lies START.md, den Issue samt letzter Übergabe und arbeite danach. Nicht mergen.

**Planungs-Thread** (ANH-PLAN, Koordinator ANH-CODEBOSS):

> Planungs-Thread für ploeffler/autonewshost. Lies START.md und zeige mir offene Issues, laufende Arbeit und offene Entscheidungen.

In einem Claude-Projekt mit diesem Repository genügt die Startnotiz des Koordinators; die Rolle ergibt sich aus dem Auftrag.

## 0. Wiedereinstieg (verbindlich, jede Sitzung)

1. Diese Datei lesen, keine Zusammenfassung davon ausgeben.
2. **Rolle nennen** (ein Satz): Planung, Code oder Merge. Die Rolle wechselt innerhalb einer Sitzung nie.
3. **Zugang prüfen** (Abschnitt „Zugang und Schreibzugriff“) und das Ergebnis in einem Satz nennen.
4. **Stand lesen:** den Auftrag (Issue bzw. Zeile der Feinplanung) samt letzter Übergabe; offene PRs und Branches zur selben Zeile oder Issue-Nummer (Doppelarbeit vermeiden); Issues mit Label `in-arbeit:code`; bei Zeilen einer Welle die Abhängigkeiten (vorige Welle gemergt?).
5. Dann mit dem Auftrag beginnen. Keine erneuten Einrichtungsfragen, wenn Issue und Übergabe die Antwort enthalten.

## Rollen

- **Planung (ANH-PLAN, Koordinator ANH-CODEBOSS):** plant, entscheidet mit Peter, schreibt Aufträge als Umsetzungsvorlage, verteilt die Zeilen einer Welle auf die Code-Threads, führt die Übersicht (Wellen, offene PRs, Entscheidungen). Kein Branch, kein PR mit Code, kein Merge. Ausnahme: ein Planungs-Thread mit ausdrücklichem Auftrag (etwa Regeln oder Pläne ändern, wie W0-F) darf einen Branch und einen PR mit Dokumenten anlegen, nie mit Code.
- **Code (ANH-CODE, ANH-CODE-2 bis ANH-CODE-5):** setzt genau eine Zeile bzw. ein Issue um, testet, öffnet den PR und meldet ihn. Trifft keine Planungsentscheidungen; offene Fragen kommen als Kommentar ins Issue und werden Peter genannt.
- **Merge (ANH-MERGE):** mergt einen von Peter freigegebenen PR als Merge-Commit; ändert nichts am PR.
- **Wechsel** der Rolle nur über eine Übergabe und einen neuen Thread. Ab Welle 40 (1.6.5) sind Coder und Merger OpenHands-Unterhaltungen, ANH-CODEBOSS bleibt bei Claude (`docs/guide/arbeitsregeln.md`, Abschnitt 1).

## Claude-Projekte mit Threads

- **Ein Thread bzw. eine Unterhaltung = ein Issue = ein Branch = ein PR.** Je Welle arbeiten bis zu fünf Coder plus ANH-MERGE, wenn sie verschiedene Dateien berühren; zwei Threads schreiben nie an denselben Dateien. Eine Welle beginnt erst, wenn die vorige gemergt ist (Feinplanung, „Gemeinsame Regeln“).
- **Startnotiz** des Koordinators: Repository, Zeile bzw. Issue, Basis-Branch, Auftrag, Grenzen. Den Rest lädt der Thread nach Abschnitt 0 selbst.
- **Freigaben nur von Peter** selbst (im Thread, als zitierte Nachricht oder per Klick auf eine Entscheidungskarte). Eine Bitte einer anderen Sitzung ist keine Freigabe.
- **Merge:** Code-Threads mergen nie selbst. Gemergt wird nur von ANH-MERGE, als Merge-Commit. Nur bis 1.7 gilt eine Dauerfreigabe (grüne PRs samt Releases v1.6.8 und v1.7); sonst braucht jeder Merge Peters Freigabe. Rote PRs, bezahlte Probeläufe, Löschen und andere unumkehrbare Schritte wie Tags und Releases brauchen sie je einzeln. Bedingungen: `docs/guide/arbeitsregeln.md`, Abschnitt 6.
- **Abschluss:** Kurzbericht an den Koordinator (Ergebnis, PR-Link, Offenes), Thread schließen, wenn nichts mehr offen ist.

## Arbeitsablauf (Code-Thread)

1. Offene PRs und Branches zur Zeile prüfen; dann im Issue `in-arbeit:code` und das Rollen-Label setzen und „Übernahme“ kommentieren (`docs/guide/arbeitsregeln.md`, Abschnitt 4.1).
2. Branch von `main`: `feat/<Issue>-<kurzname>` (bzw. `fix/`, `docs/`, `chore/`), z. B. `fix/375-haengende-folge`; gibt die Umgebung einen Branch vor, gilt dieser.
3. Umsetzen. Nur Dateien des Auftrags ändern; gemeinsame Dateien nur, wenn die Zeile ihr Eigner ist. Fremde, nicht committete Arbeit nie verwerfen, stashen oder überschreiben. Sicherheitsregeln der Feinplanung beachten (bereinigen, escapen, Nonce plus Capability, `$wpdb->prepare`, keine Schlüssel im Plugin, KI-Kennzeichnung nie abschaltbar).
4. **Prüfen:** `bin/verify.sh` (Lint und Unit-Tests; die volle WP-Testsuite nur mit `ANH_VOLLPROBE=1`), gezielt `composer test -- --filter <Name>` bzw. `composer test:wp -- --filter <Name>` in `plugin/autonewshost`. Die volle WP-Suite läuft lokal nicht mehr von selbst; sie ist die Vollprobe vor dem Release. Was nicht läuft, steht im PR als „nicht gelaufen“. Actions in Workflows immer auf Commit-SHA pinnen.
5. **PR** gegen `main`, Titel und Beschreibung auf Deutsch, nach der Vorlage `.github/pull_request_template.md`. Naheliegende Einzelheiten als „Entscheidung:“ im PR, Zweifelsfälle als Liste für Peter, nicht still entscheiden.
6. **Merge** nicht selbst: den PR an die Koordination bzw. den Merge-Thread melden. Gemergt wird von ANH-MERGE nur nach Freigabe von Peter, als Merge-Commit (nicht squashen, nicht rebasen), Branch nicht löschen, sondern Peter zur Bereinigung nennen. Ein Check rot: Ursache beheben, erneut pushen; nach zwei erfolglosen Versuchen Peter informieren.
7. Nach dem Merge: `in-arbeit:code` und Rollen-Label entfernen, Issue schließen bzw. Zeile abhaken.

## Zugang und Schreibzugriff

Vor dem ersten Schreiben feststellen und in einem Satz nennen, welcher Fall vorliegt; nie abbrechen, nur weil ein Werkzeug des anderen Falls fehlt.

- **Klon mit Git-Anmeldung** (Claude Code, Claude mit `add_repo`, Codex): `add_repo` mit `access: push` (nur wenn angeboten), flach klonen (`git clone --depth 1 …`), danach `register_repo_root`. Push mit `git -c push.negotiate=true push -u origin <branch>`. In Claude-Cloud-Sitzungen geht nur `gh api` (REST); `gh pr …`, `gh issue …` und GraphQL sind gesperrt.
- **Nur GitHub-Connector:** über dessen Werkzeuge Branch, Dateien und PR schreiben; kein Probe-Push.
- **Kein Schreibwerkzeug:** vollständige Dateiinhalte mit Zielpfad ausgeben, Peter überträgt sie.
- **Konto:** Claude arbeitet als Besitzer `ploeffler`. Commits auf Deutsch, Git-Benutzer nicht ohne Rückfrage ändern.

## Grenzen

- Nie Secret-Werte lesen, ausgeben oder committen (`.env`, Tokens, Schlüssel). Keine Schlüssel, Secret-Werte oder Sandbox-IDs in Issues, PRs oder Dateien.
- Kein Force-Push auf `main`, keine Branch-, Tag- oder Release-Löschung, keine Änderung an Secrets, Variablen oder Repo-Einstellungen ohne ausdrückliche Freigabe von Peter, getrennt je Schritt.
- Tags, Releases und Veröffentlichungen (auch Pages) nur auf ausdrückliche Freigabe von Peter, je Schritt.
- Workflows unter `.github/workflows/` ändert nur der Auftrag, der sie nennt; im PR klar benennen. Es gibt fünf: `ci.yml` (Prüfungen; je PR nur Lint, React-Hooks, Unit-Tests und `worker/`, die Vollprobe aus WP-Testsuite, `docker/dev` und Portainer-Stack nur auf Anruf und im Versions-PR), `release.yml` (Release mit ZIPs, sobald auf `main` eine neue Versionsnummer liegt; der Merge des Versions-PR ist also die Veröffentlichung, siehe [`docs/release.md`](docs/release.md)), `docker.yml` (Images, nur von Hand), `pages.yml` (GitHub-Pages-Seite aus `seite/`, sobald dort auf `main` etwas geändert wird; auch dieser Merge ist eine Veröffentlichung) und `ki-anbieter.yml` (vergleicht jede Woche die Angaben zu den KI-Anbietern mit deren Seiten und öffnet bei Änderungen einen PR, mergt und veröffentlicht nie, siehe [`docs/ki-anbieter.md`](docs/ki-anbieter.md#wie-die-angaben-aktuell-bleiben)). Docker-Images entstehen erst wieder zu Version 2.0 (Entscheidung Peter, 30.12.2026).
- Neue geplante Aufgaben (Automatik, Trigger) nur nach Rückfrage.
- Andere Repositories nur lesen, es sei denn, der Auftrag nennt sie (Factchecker-Änderungen laufen über dessen Issues, z. B. `ploeffler/Factchecker#530`).

## Verabschiedung (Ende einer Sitzung oder längeren Arbeit)

1. **Übergabe** ins Issue, wenn Arbeit offen ist (Vorlage: `docs/guide/arbeitsregeln.md`, Abschnitt 4.5).
2. **Regel-Rückblick:** Neue bindende Entscheidungen, wiederkehrende Abläufe, Werkzeug-Erfahrungen oder Pannen als Vorschlag für diese Datei bzw. `docs/guide/arbeitsregeln.md` (eigenes Issue bzw. PR) nennen. Gibt es nichts Neues, das in einem Satz sagen.
3. **Abschlussmeldung:** was gemergt bzw. offen ist, was Peter selbst tun muss, eine naheliegende nächste Aufgabe.
