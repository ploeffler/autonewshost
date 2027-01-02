# Release, ZIP-Dateien und WordPress.org

## ZIP-Dateien

`bin/build-release.sh [Zielordner]` baut aus den versionierten Dateien zwei ZIPs und prüft sie:

| Datei | Zweck | GitHub-Updater (`src/Update/`) |
|---|---|---|
| `autonewshost.zip` | Installation von Hand und Stack; hängt an der GitHub-Release | enthalten |
| `autonewshost-wporg.zip` | Einreichung bei WordPress.org | fehlt |

Beide enthalten `worker/` (Skripte ohne Tests und Beispiele), aber keine Tests, kein `vendor/` und keine Verzeichnis-Bilder.

## Eine Release veröffentlichen

**Nur mit ausdrücklicher Freigabe von Peter.** Eine Dauerfreigabe für grüne PRs umfasst das nicht.

1. Version ohne Zusatz, zweistellig (z. B. `1.2`, nicht `1.2.0`) oder dreistellig für Korrekturen (z. B. `1.2.1`), an vier Stellen setzen: Plugin-Kopf, `ANH_VERSION`, `Stable tag` und ein Changelog-Abschnitt `= 1.2 =` in `readme.txt`. Ein Unit-Test prüft, dass sie übereinstimmen.
2. **Die Vollprobe vorher:** Der Versions-PR löst in `ci.yml` die Vollprobe aus (reine Versionsnummer ohne Tag `v<Version>`, Bedingung `bin/vollprobe.sh`): WP-Testsuite, `docker/dev` und Portainer-Stack. Erst mergen, wenn sie grün ist; sonst steht die Veröffentlichung auf einem ungeprüften Stand.
3. **Der Merge dieses PR nach `main` ist die Veröffentlichung:** `.github/workflows/release.yml` legt den Tag (`v1.2` bzw. `v1.2.1`) und die Release mit beiden ZIPs an.

Versionen mit Zusatz (`-dev`) erzeugen nie eine Release. In Pull Requests baut und prüft der Workflow nur die ZIPs. Docker-Images entstehen dabei nicht, sie sind ein [eigener Schritt](portainer.md#images-veröffentlichen): das nächste Mal zu Version 2.0, zu keiner Version 1.x mehr (Entscheidung Peter, 30.12.2026).

## Updates

Das GitHub-Paket fragt die neueste Release von `ploeffler/autonewshost` ab und bietet eine höhere Version auf der Plugin-Seite an (dort auch **Check for updates**). Entwürfe, Vorabversionen und Releases ohne `autonewshost.zip` (die alten Releases der Python-Zeit) werden übergangen.

## WordPress.org

Die Einreichung ist ein eigener Schritt von Peter. Vorbereitet sind `readme.txt` (externe Dienste offengelegt), das ZIP ohne Updater und die Bilder in [`assets/wporg/`](../assets/wporg/) (Icon 128/256, Banner 772×250 und 1544×500, drei Screenshots zum Abschnitt „Screenshots“ der `readme.txt`); sie gehören ins SVN-Verzeichnis `assets/`, nicht ins ZIP.

Vor der Einreichung zu klären:

- **Plugin Check:** Auf `autonewshost-wporg.zip` meldet es keine Fehler mehr, aber noch Warnungen (vor allem Hook-Namen und Datenbankabfragen). Shell-Skripte sind nicht erlaubt (`application_detected`), deshalb sind die Skripte in `worker/` in Python geschrieben; `bin/build-release.sh` bricht ab, wenn eine `.sh`-Datei im ZIP liegt.
- **`proc_open`:** Der Renderer auf dem eigenen Server startet damit Piper und FFmpeg (Befehl als Liste, ohne Shell). Plugin Check verbietet die Funktion allgemein; die Zeile in `src/Render/Local/Process.php` ist mit Begründung davon ausgenommen. Verlangt die Prüfung bei WordPress.org mehr, bliebe als Ausweg, diesen Renderer wie den Updater aus dem WordPress.org-ZIP zu nehmen.
- **Nachladen von Programmen:** `install.py` lädt Pakete und Stimmen nach (in der Sandbox bzw. von Hand auf dem eigenen Server). Das kann bei der Prüfung Rückfragen auslösen.
- **Konto:** `Contributors: ploeffler` muss der Benutzername bei WordPress.org sein.
- **Screenshots:** aus `docker/dev/` mit erfundenen Meldungen; bei sichtbaren Änderungen an den gezeigten Seiten neu aufnehmen.
