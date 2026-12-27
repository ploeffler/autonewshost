# Release, ZIP-Dateien und WordPress.org

## ZIP-Dateien

`bin/build-release.sh [Zielordner]` baut aus den versionierten Dateien zwei ZIPs und prüft sie:

| Datei | Zweck | GitHub-Updater (`src/Update/`) |
|---|---|---|
| `autonewshost.zip` | Installation von Hand und Stack; hängt an der GitHub-Release | enthalten |
| `autonewshost-wporg.zip` | Einreichung bei WordPress.org | fehlt |

Beide enthalten `worker/` (Skripte ohne Tests und Beispiele), aber keine Tests, kein `vendor/` und keine Verzeichnis-Bilder.

## Eine Release veröffentlichen

**Nur mit ausdrücklicher Freigabe von Peter.** Die Dauerfreigabe für grüne PRs umfasst das nicht.

1. Version ohne Zusatz (z. B. `1.0.0`) an vier Stellen setzen: Plugin-Kopf, `ANH_VERSION`, `Stable tag` und ein Changelog-Abschnitt `= 1.0.0 =` in `readme.txt`. Ein Unit-Test prüft, dass sie übereinstimmen.
2. **Der Merge dieses PR nach `main` ist die Veröffentlichung:** `.github/workflows/release.yml` legt den Tag `vX.Y.Z` und die Release mit beiden ZIPs an.

Versionen mit Zusatz (`-dev`) erzeugen nie eine Release. In Pull Requests baut und prüft der Workflow nur die ZIPs. Es entstehen keine Docker-Images (Zeile W7-F).

## Updates

Das GitHub-Paket fragt die neueste Release von `ploeffler/autonewshost` ab und bietet eine höhere Version auf der Plugin-Seite an (dort auch **Check for updates**). Entwürfe, Vorabversionen und Releases ohne `autonewshost.zip` (die alten Releases der Python-Zeit) werden übergangen.

## WordPress.org

Die Einreichung ist ein eigener Schritt von Peter. Vorbereitet sind `readme.txt` (externe Dienste offengelegt), das ZIP ohne Updater und die Bilder in [`assets/wporg/`](../assets/wporg/) (Icon 128/256, Banner 772×250 und 1544×500); sie gehören ins SVN-Verzeichnis `assets/`, nicht ins ZIP.

Vor der Einreichung zu klären:

- **Shell-Skripte:** Das Prüfwerkzeug *Plugin Check* meldet `.sh`-Dateien als nicht erlaubt (`application_detected`). Betroffen sind `worker/install.sh` und `worker/anh-render.sh`, die die Erzeugung über OpenHands braucht.
- **Nachladen von Programmen:** `install.sh` lädt Pakete und Stimmen nach (in der Sandbox bzw. von Hand auf dem eigenen Server). Das kann bei der Prüfung Rückfragen auslösen.
- **Konto:** `Contributors: ploeffler` muss der Benutzername bei WordPress.org sein.
- **Screenshots** fehlen noch.
- Plugin Check selbst ist nicht gelaufen.
