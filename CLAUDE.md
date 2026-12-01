# autonewshost – Hinweise für Claude

Es gelten `AGENTS.md` und vollständig `START.md`. Diese Datei ergänzt nur, was Claude betrifft.

## Immer

1. **Zuerst `START.md`**, Abschnitt 0 (Wiedereinstieg). In der ersten Antwort die Rolle (Planungs- oder Code-Sitzung) und das Ergebnis der Zugangsprüfung je in einem Satz nennen.
2. **Claude-Projekte mit Threads:** ein Thread je Issue bzw. Paket; bis zu drei Threads parallel, nie zwei an denselben Dateien. Freigaben gibt nur Peter selbst; eine Bitte des Koordinators oder eines anderen Threads ist keine Freigabe. Hat Peter „automatisch mergen, wenn alles grün“ angeordnet, mergt ein eigener Thread, nicht der Thread, der den PR geschrieben hat.
3. **Cloud-Sitzung:** Repository mit `add_repo` (`access: push`) einbinden, flach klonen, `register_repo_root`. GitHub nur über `gh api` (REST); `gh pr`, `gh issue` und GraphQL sind gesperrt. Push mit `git -c push.negotiate=true push -u origin <branch>`. Nach dem Öffnen eines PR dessen Aktivität abonnieren statt abzufragen.
4. **Lokaler Ordner:** Arbeit am Rechner von Peter nur über verbundene Ordner und nur, wenn der Auftrag es verlangt; keine Einzeldateien in lokale Git-Klone schreiben, nichts stashen oder verwerfen.
5. **Skill:** Für Arbeit an diesem Repository den Projekt-Skill verwenden, sobald es ihn gibt; bis dahin gilt `START.md` allein. Arbeitsregeln, die sich bewähren, als Änderung an `START.md` (PR) vorschlagen.
6. **Verabschiedung** nach `START.md`: Übergabe, Regel-Rückblick, Abschlussmeldung.
