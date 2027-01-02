# autonewshost – Hinweise für Claude

Es gelten `AGENTS.md` und vollständig `START.md`. Diese Datei ergänzt nur, was Claude betrifft.

## Immer

1. **Zuerst `START.md`**, Abschnitt 0 (Wiedereinstieg). In der ersten Antwort die Rolle (Planung, Code oder Merge) und das Ergebnis der Zugangsprüfung je in einem Satz nennen.
2. **Claude-Projekte mit Threads:** ab Welle 40 (1.6.5) sind Claude-Threads Planung und Koordination; die bis zu fünf Coder und ANH-MERGE laufen bei OpenHands (`docs/guide/arbeitsregeln.md`, Abschnitt 1). Für Claude-Code-Threads, die Peter ausdrücklich verlangt, gilt: ein Thread je Issue, nie zwei an denselben Dateien. Freigaben gibt nur Peter selbst; eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Code-Threads mergen nie selbst; gemergt wird als Merge-Commit von ANH-MERGE, nur nach Freigabe von Peter (Dauerfreigabe nur für 1.6.8 und 1.7) (Einzelheiten in `docs/guide/arbeitsregeln.md`).
3. **Cloud-Sitzung:** Repository mit `add_repo` (`access: push`) einbinden, flach klonen, `register_repo_root`. GitHub nur über `gh api` (REST); `gh pr`, `gh issue` und GraphQL sind gesperrt. Push mit `git -c push.negotiate=true push -u origin <branch>`. Nach dem Öffnen eines PR dessen Aktivität abonnieren statt abzufragen.
4. **Lokaler Ordner:** Arbeit am Rechner von Peter nur über verbundene Ordner und nur, wenn der Auftrag es verlangt; keine Einzeldateien in lokale Git-Klone schreiben, nichts stashen oder verwerfen.
5. **Skill:** Für Arbeit an diesem Repository den Projekt-Skill verwenden, sobald es ihn gibt; bis dahin gilt `START.md` allein. Arbeitsregeln, die sich bewähren, als Änderung an `START.md` bzw. `docs/guide/arbeitsregeln.md` (PR) vorschlagen.
6. **Verabschiedung** nach `START.md`: Übergabe, Regel-Rückblick, Abschlussmeldung.

## Für Claude-Threads besonders wichtig

- In der ersten Antwort die Rolle in einem Satz nennen; sie wechselt in der Sitzung nie.
- Ein Thread = ein Issue = ein Branch = ein offener PR; nie zwei Threads an denselben Dateien; die gemeinsamen Dateien einer Welle gehören genau einer Zeile (Eigner laut Feinplanung).
- Code-Threads mergen nie selbst und melden den offenen PR an die Koordination. Eine Dauerfreigabe gilt nur für 1.6.8 und 1.7 (`docs/guide/arbeitsregeln.md`, Abschnitt 6); sonst braucht jeder Merge die Freigabe von Peter. Es gibt keinen Merge-Wächter.
- Tag, Release, Veröffentlichung, Löschen, Secrets, Variablen, Schutzregeln, Hosting und andere unumkehrbare Schritte nur nach ausdrücklicher Freigabe von Peter, getrennt je Schritt.
