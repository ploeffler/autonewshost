# autonewshost – Hinweise für Claude

Es gelten `AGENTS.md` und vollständig `START.md`. Diese Datei ergänzt nur, was Claude betrifft.

## Immer

1. **Zuerst `START.md`**, Abschnitt 0 (Wiedereinstieg). In der ersten Antwort die Rolle (Planungs- oder Code-Sitzung) und das Ergebnis der Zugangsprüfung je in einem Satz nennen.
2. **Claude-Projekte mit Threads:** ein Thread je Issue bzw. Paket; bis zu fünf Code-Threads plus ANH-MERGE parallel, nie zwei an denselben Dateien. Freigaben gibt nur Peter selbst; eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Code-Threads mergen nie selbst; gemergt wird nur nach Freigabe von Peter (je PR oder als versionsgebundene Dauerfreigabe nur für Q-PRs), als Merge-Commit, vom Merge-Wächter bzw. ANH-MERGE; den Release-PR mergt ANH-CODEBOSS selbst (Einzelheiten in `docs/guide/arbeitsregeln.md`).
3. **Cloud-Sitzung:** Repository mit `add_repo` (`access: push`) einbinden, flach klonen, `register_repo_root`. GitHub nur über `gh api` (REST); `gh pr`, `gh issue` und GraphQL sind gesperrt. Push mit `git -c push.negotiate=true push -u origin <branch>`. Nach dem Öffnen eines PR dessen Aktivität abonnieren statt abzufragen.
4. **Lokaler Ordner:** Arbeit am Rechner von Peter nur über verbundene Ordner und nur, wenn der Auftrag es verlangt; keine Einzeldateien in lokale Git-Klone schreiben, nichts stashen oder verwerfen.
5. **Skill:** Für Arbeit an diesem Repository den Projekt-Skill verwenden, sobald es ihn gibt; bis dahin gilt `START.md` allein. Arbeitsregeln, die sich bewähren, als Änderung an `START.md` bzw. `docs/guide/arbeitsregeln.md` (PR) vorschlagen.
6. **Verabschiedung** nach `START.md`: Übergabe, Regel-Rückblick, Abschlussmeldung.

## Arbeitsweise mit Threads (koordinierende Sitzung plus Rollen-Threads)

Die Regeln dazu stehen an einer Stelle in [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md) und gelten für jede Sitzung in diesem Repository, nicht nur für Claude: Rollen mit Präfix `ANH-` (ANH-PLAN/ANH-CODEBOSS, ANH-CODE, -CODE-2 bis -CODE-5, ANH-AGENT, ANH-MERGE bzw. Merge-Wächter, ANH-KALK), Mischbetrieb (OpenHands, Wecker), die Queues (Coding-Queue #70, Agent-Queue #71, Planungs-Queue #132), Labels (`in-arbeit:code` plus Rollen-Label, `merge-bereit`), Übernahme und Übergabe (Qn/An), gemeinsame Dateien, PR-Aufbau mit Prüfbericht (`python3 scripts/verify.py`, Vorlage `.github/pull_request_template.md`), Dauerfreigabe und Merge, Releases und Messung. Werkzeuge, die dort noch „einzurichten“ sind (Wächter, `AUTO_MERGE_BIS`, `merge-bereit`, Release-Workflows, Wecker, ANH-CODE-4/-5), gelten erst, wenn sie eingerichtet sind. Hier werden sie nicht doppelt gepflegt.

Für Claude-Threads besonders wichtig:

- In der ersten Antwort die Rolle in einem Satz nennen; sie wechselt in der Sitzung nie.
- Ein Thread = ein Branch = ein offener PR; nie zwei Threads an denselben Dateien.
- Code-Threads mergen nie selbst und melden den offenen PR an die Koordination. Gemergt wird nur nach Freigabe von Peter (je PR oder als versionsgebundene Dauerfreigabe „auto-merge bis vX.Y.Z“, nur für Q-PRs, in Kraft erst mit eingerichtetem Wächter und `AUTO_MERGE_BIS`; Entscheidung Peter, 19.12.2026, #141), vom Merge-Wächter bzw. ANH-MERGE, als Merge-Commit. Den Release-PR mergt ANH-CODEBOSS selbst.
- Release, Tag und Veröffentlichung der Version (einschließlich Pages-Deploy der Release-Seite) nur im Rahmen der Dauerfreigabe bzw. auf „vX.Y.Z veröffentlichen“. Umschalten über `SENDUNG_AKTIV`, Löschen, Secrets, Schutzregeln, Hosting und andere unumkehrbare Schritte nur nach ausdrücklicher Freigabe von Peter, getrennt je Schritt.
