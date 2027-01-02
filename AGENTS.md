# autonewshost – Hinweise für KI-Assistenten

WordPress-Plugin: Meldungen sammeln, quellenübergreifend prüfen und veröffentlichen, virtuelle Redaktionen, Sendungen und Sendungsplanung. Der Nachrichtenteil (`src/Newsdesk/`) stammt aus dem Factchecker-Plugin (`ploeffler/factchecker`), das keine Voraussetzung mehr ist. Nachfolger der früheren Python-Pipeline (Altbestand unter `legacy/`, Tag `python-0.2`). Grundlage: Pläne unter `docs/guide/neustart/`.

## Immer

1. **Zuerst `START.md`:** vor der ersten Antwort lesen und Abschnitt 0 (Wiedereinstieg) befolgen. Bei Widerspruch gilt `START.md`, bei Widerspruch zu einer neueren Entscheidung von Peter die Entscheidung.
2. **Rolle nennen:** Planung, Code oder Merge; sie wechselt in einer Sitzung nie.
3. **Aufträge:** eine Zeile der Feinplanung (zuletzt `docs/guide/neustart/feinplanung-1.7.md`) bzw. ein GitHub-Issue; ein Thread = ein Issue = ein Branch = ein PR. Wellen mit bis zu fünf Code-Threads (ANH-CODE bis ANH-CODE-5) plus ANH-MERGE; eine Welle beginnt erst, wenn die vorige gemergt ist; nie zwei Threads an denselben Dateien. Ab Welle 40 (1.6.5) sind Coder und ANH-MERGE OpenHands-Unterhaltungen, Planung und Koordination (ANH-CODEBOSS) bleiben bei Claude (`docs/guide/arbeitsregeln.md`, Abschnitt 1). Rollen und Einzelheiten: `docs/guide/arbeitsregeln.md`.
4. **Prüfen vor dem PR:** `bin/verify.sh` (Lint und Unit-Tests); keine volle WP-Testsuite lokal, gezielt `composer test:wp -- --filter <Name>`; die Vollprobe läuft nur vor dem Release. Ergebnis als Prüfbericht in den PR, nicht auf die CI warten. PR gegen `main` auf Deutsch nach `.github/pull_request_template.md`.
5. **Merge:** als Merge-Commit, durch ANH-MERGE und nie durch den Thread, der den PR geschrieben hat. Nur nach Freigabe von Peter; eine Dauerfreigabe gilt nur für 1.6.8 und 1.7. Bedingungen: `docs/guide/arbeitsregeln.md`, Abschnitt 6.
6. **Sicherheit in jeder Zeile:** Eingaben bereinigen, Ausgaben escapen, Nonce plus Capability bei jeder Aktion und REST-Route, `$wpdb->prepare`, keine Schlüssel im Quelltext, gespeicherte nur verschlüsselt (KI und andere Dienste nur über die Verbindungen des Plugins, `AutoNewsHost → Verbindungen`). KI-Kennzeichnung ist nie abschaltbar.
7. **Grenzen:** nie Secret-Werte lesen, ausgeben oder committen; kein Force-Push auf `main`; keine Branch-, Tag- oder Release-Löschung, keine Änderung an Secrets, Variablen oder Repo-Einstellungen, kein Tag, Release oder Veröffentlichen ohne ausdrückliche Freigabe von Peter, je Schritt.
8. **Sprache:** Antworten, Commits, PRs, Issues und Doku auf Deutsch; Quelltexte im Plugin englisch (Textdomain `autonewshost`).
