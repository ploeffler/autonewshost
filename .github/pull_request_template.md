<!-- Aufbau nach docs/guide/arbeitsregeln.md, „Pull Request“. Alle Teile in dieser Reihenfolge; gibt es zu einem Teil nichts: „keine“. Titel auf Deutsch, Commit-Titel beginnen mit #<Issue>:. -->

## Worum es geht
<!-- Auswirkung für Zuschauer, Betreiber oder Peter; Auftrag (Issue, Qn/An). -->

## Änderungen
- <Änderung>

## Berührte Dateien
<!-- Dateien, Schemas, Konfigurationen und Workflows; gemeinsame Dateien (siehe Arbeitsregeln) ausdrücklich nennen. -->
- <Datei>

## Belege
Prüfbericht (`python3 scripts/verify.py`):
```
<vollständige Ausgabe>
```
Gezielte Tests: <!-- python3 scripts/select_tests.py --files … und python3 -m unittest tests.test_<modul>, mit Ergebnis -->
Nicht gelaufen / nicht live geprüft: <!-- was, warum, wer prüft von Hand -->

## Doku
<!-- Betroffene Anleitungen; für das nächste Release vorgemerkt oder „keine“. -->

## Merge-Risiko
<!-- niedrig, mittel oder hoch mit Begründung; Auswirkung auf die laufende Sendung. Entscheidungen der Code-Sitzung als „Entscheidung: …“. -->

## Nicht umgesetzt
<!-- Punkt mit Grund oder „keine“. -->

<!-- Closes #N nur, wenn nichts mehr zu prüfen ist; folgt eine Abnahme oder Handprüfung: Refs #N. Kein Selbst-Merge: Merge nur nach Freigabe von Peter durch ANH-MERGE, als Merge-Commit. -->
Closes #
