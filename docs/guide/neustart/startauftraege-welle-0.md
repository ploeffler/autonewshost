# Startaufträge Welle 0 (autonewshost als WP-Plugin)

Pläne: `/mnt/project-files/anh/plan-autonewshost-wp-plugin.md` und `/mnt/project-files/anh/feinplanung-wp-plugin-bis-1.0.md` (Abschnitt „Welle 0“ und „Gemeinsame Regeln“ lesen). Repo `ploeffler/autonewshost`, Basis `main`, Branch `feat/<Issue>-<kurzname>`, ein Thread = ein Branch = ein PR, nicht selbst mergen, Merge nur nach Freigabe von Peter. Zuerst `START.md` Abschnitt 0 lesen und Rolle nennen. Kein Mischbetrieb.

**Reihenfolge:** W0-A zuerst. W0-B beginnt nach dem Merge von W0-A. W0-C und W0-F beginnen nach dem Merge von W0-B beziehungsweise W0-A, parallel zueinander. W0-A und W0-F berühren zum Teil dieselben Verzeichnisse (`docs/guide`, `START.md` liegen nach W0-A noch an alter Stelle): W0-F erst nach dem Merge von W0-A starten.

## W0-A Altbestand sichern, Lizenz wechseln (M)
Ziel: Python-Stand sichern, `main` für den Neuaufbau freimachen, Lizenz GPL-3.0-or-later.
Aufgabe: (1) Tag `python-0.2` auf den aktuellen `main` vorschlagen. (2) Alle Python-Skripte, Tests, alte Website (`docs/` außer `docs/guide`), `planning/`, `research/`, `scripts/` mit `git mv` nach `legacy/` verschieben; `docs/guide` und `START.md`, `CLAUDE.md`, `AGENTS.md` bleiben vorerst (W0-F ändert sie). (3) `LICENSE` durch GPL-3.0 ersetzen, `README.md` neu (Zweck: WP-Plugin auf Factchecker-Basis, Voraussetzung Factchecker, Lizenz, Status), Nutzungsrichtlinie als Hinweis zur Nutzung der Inhalte, nicht als Lizenzbedingung. (4) `docs/lizenzen.md`: Liste aller Drittbibliotheken und Modelle (Piper, Avatar-Modelle, Python-Pakete) mit Lizenz und GPL-Verträglichkeit.
**Ausdrückliche Freigabe von Peter, je Schritt einzeln, vor der Ausführung einholen (über den Koordinator mit zitierter Nachricht):** Tag setzen, Verschieben nach `legacy/`, Lizenzwechsel. Vorher nur vorbereiten und im PR beschreiben; den Tag nicht ohne Freigabe pushen.
Nicht tun: Code löschen, Workflows ändern (macht W0-C), Konfigurationsdateien ändern.
Abnahme: Tag zeigt auf den alten Stand; `legacy/` enthält alle verschobenen Dateien mit Verlauf; `LICENSE` ist GPL-3.0; README beschreibt die neue Richtung; Lizenzliste vollständig.

## W0-B Plugin-Gerüst (M), nach W0-A
Ziel: installierbares leeres Plugin unter `plugin/autonewshost/`.
Dateien: `autonewshost.php`, `src/Plugin.php`, `src/Settings/`, `src/Admin/Menu.php`, `uninstall.php`, `readme.txt`, `composer.json`, `languages/`.
Aufgabe: Plugin-Kopf mit `Requires Plugins: cross-source-fact-check`, WP 6.5, PHP 8.1, GPL-3.0-or-later; Autoloader nach Muster von `ploeffler/factchecker` (`plugin/cross-source-fact-check/cross-source-fact-check.php`); `Plugin::boot()` auf `plugins_loaded` prüft Factchecker aktiv und Mindestversion, sonst Admin-Hinweis und keine weitere Initialisierung; Menü „Autonewshost“ mit Filter `anh_admin_pages`; Einstellungsgerüst (`anh_settings`, `Settings\Schema::defaults()`, `Settings\Store::get()`); `uninstall.php` löscht nur mit Option „Daten beim Deinstallieren entfernen“; i18n-Grundlage (englische Quelltexte, Textdomain `autonewshost`). Namensraum `Autonewshost\`, Präfix `anh_`.
Abnahme: Aktivierung ohne Factchecker zeigt Hinweis ohne Fehler; mit Factchecker erscheint das Menü; Aktivieren/Deaktivieren verändert keine Daten; PHPCS sauber; Tests für beide Fälle (Brain Monkey genügt, CI folgt in W0-C). Eigner von Plugin-Hauptdatei, `composer.json`, Menü-Registry, Einstellungs-Schema.

## W0-C CI und Test-Stack (S), nach W0-B
Ziel: CI und lokale Testumgebung.
Dateien: `.github/workflows/ci.yml`, `docker/dev/`, `phpunit.xml.dist`, `phpcs.xml.dist`, `tests/bootstrap.php`, `bin/verify.sh`.
Aufgabe: PHPUnit mit WP-Testsuite (Matrix PHP 8.1/8.3, WP 6.5/neueste), PHPCS mit WPCS wie in Factchecker (`phpcs.xml.dist` dort als Vorlage), Composer-Skripte `test`, `lint`, `i18n`; `docker/dev/compose.yaml` (WordPress, MariaDB, Plugins Factchecker und autonewshost per Volume, Blocksy) nur für Entwicklung, **kein Image-Build, kein Release-Workflow**; `bin/verify.sh` (lint plus test) als Prüfbericht für PRs.
Abnahme: CI grün auf `main`; `docker compose -f docker/dev/compose.yaml up` startet eine Seite mit beiden Plugins; ein Beispieltest läuft in CI. Hinweis: Workflow-Dateien ändern ist laut Regeln sensibel, im PR klar benennen.

## W0-F Arbeitsregeln bereinigen (S, Planungs-Thread, kein Code), nach W0-A
Ziel: Regeln für den Neustart: alles Threads, kein Mischbetrieb.
Dateien: `START.md`, `CLAUDE.md`, `AGENTS.md`, `docs/guide/arbeitsregeln.md`.
Aufgabe: OpenHands-Wecker, Mischbetrieb, Merge-Wächter-Teile und Python-spezifische Prüfungen (`verify.py`) streichen oder durch `bin/verify.sh` ersetzen; beibehalten: Wellen mit bis zu fünf Coder-Threads, Merge nur nach Freigabe von Peter als Merge-Commit, Prüfbericht, Übergabe, Verabschiedung; Verweis auf die beiden Pläne. Rollen: Planung, Code-Threads, Merge-Thread.
Abnahme: keine Widersprüche, keine Verweise auf entfernte Skripte; Peter hat gelesen und freigegeben (vor dem Merge).
