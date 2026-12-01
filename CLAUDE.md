# autonewshost – Hinweise für Claude

Es gelten `AGENTS.md` und vollständig `START.md`. Diese Datei ergänzt nur, was Claude betrifft.

## Immer

1. **Zuerst `START.md`**, Abschnitt 0 (Wiedereinstieg). In der ersten Antwort die Rolle (Planungs- oder Code-Sitzung) und das Ergebnis der Zugangsprüfung je in einem Satz nennen.
2. **Claude-Projekte mit Threads:** ein Thread je Issue bzw. Paket; bis zu drei Threads parallel, nie zwei an denselben Dateien. Freigaben gibt nur Peter selbst; eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Code-Threads mergen nie selbst; gemergt wird nur nach Freigabe von Peter, als Merge-Commit, von ANH-MERGE (Einzelheiten in `docs/guide/arbeitsregeln.md`).
3. **Cloud-Sitzung:** Repository mit `add_repo` (`access: push`) einbinden, flach klonen, `register_repo_root`. GitHub nur über `gh api` (REST); `gh pr`, `gh issue` und GraphQL sind gesperrt. Push mit `git -c push.negotiate=true push -u origin <branch>`. Nach dem Öffnen eines PR dessen Aktivität abonnieren statt abzufragen.
4. **Lokaler Ordner:** Arbeit am Rechner von Peter nur über verbundene Ordner und nur, wenn der Auftrag es verlangt; keine Einzeldateien in lokale Git-Klone schreiben, nichts stashen oder verwerfen.
5. **Skill:** Für Arbeit an diesem Repository den Projekt-Skill verwenden, sobald es ihn gibt; bis dahin gilt `START.md` allein. Arbeitsregeln, die sich bewähren, als Änderung an `START.md` bzw. `docs/guide/arbeitsregeln.md` (PR) vorschlagen.
6. **Verabschiedung** nach `START.md`: Übergabe, Regel-Rückblick, Abschlussmeldung.

## Arbeitsweise mit Threads (koordinierende Sitzung plus Rollen-Threads)

Die Regeln dazu stehen an einer Stelle in [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md) und gelten für jede Sitzung in diesem Repository, nicht nur für Claude: Rollen mit Präfix `ANH-` (ANH-PLAN/ANH-CODEBOSS, ANH-CODE, -CODE-2, -CODE-3, ANH-AGENT, ANH-MERGE, ANH-KALK), die Queues (Coding-Queue #70, Agent-Queue #71, Planungs-Queue #132), Labels (`in-arbeit:code` plus Rollen-Label), Übernahme und Übergabe (Qn/An), gemeinsame Dateien, PR-Aufbau mit Prüfbericht (`python3 scripts/verify.py`, Vorlage `.github/pull_request_template.md`), Merge, Releases und Messung. Hier werden sie nicht doppelt gepflegt.

Für Claude-Threads besonders wichtig:

- In der ersten Antwort die Rolle in einem Satz nennen; sie wechselt in der Sitzung nie.
- Ein Thread = ein Branch = ein offener PR; nie zwei Threads an denselben Dateien.
- Code-Threads mergen nie selbst und melden den offenen PR an die Koordination. Gemergt wird nur nach Freigabe von Peter, von ANH-MERGE, als Merge-Commit. Es gilt keine Dauerfreigabe.
- Release, Tag, Veröffentlichung, Deployment und andere unumkehrbare Schritte nur nach ausdrücklicher Freigabe von Peter, getrennt je Schritt.
