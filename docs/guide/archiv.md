# Archiv

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Jede fertige Sendung kommt ins Archiv. Es gibt zwei Ebenen:

| Ebene | Ort | Inhalt | Aufbewahrung |
| --- | --- | --- | --- |
| Archivindex und Archivseite | `docs/archive.json`, `docs/archive.html` (öffentlich) | Metadaten: Datum, Uhrzeit, Show, Titel, Meldungen mit Artikelseite und Quellen, Videolink | dauerhaft |
| Dauerhafter Videospeicher | konfigurierter Archivpfad (nicht öffentlich) | Video, Transkript, Untertitel, `manifest.json` | dauerhaft, keine automatische Löschung |
| Veröffentlichungskopien | `docs/broadcasts/` | Video, Transkript, Untertitel der letzten zwei Sendungen für Playlist und Artikelseiten | temporär, rotieren |

## Archivpfad

Die dauerhafte Archivierung ist Pflicht (T260), läuft aber nach der Veröffentlichung (Entscheidung Peter, 25.12.2026, Q15). Die Sendung wird veröffentlicht, auch wenn die Ablage fehlt. Fehlt sie oder schlägt sie fehl, wird die Sendung als `archive_pending` markiert und ein ALARM ausgegeben.

Ablauf:
1. Die Sandbox erzeugt die Sendung und schreibt ein Lieferpaket nach `out/delivery/<titel>-<datum>-<uhrzeit>/` (außerhalb von `docs/`, also nie öffentlich). Es enthält `video.mp4`, `transcript.txt`, `subtitles.de.vtt`, `subtitles.de.srt` (sofern vorhanden), `manifest.json` und `SHA256SUMS`.
2. Die Sandbox lädt das Paket als GitHub-Artefakt oder Release `<titel>-<datum>-<uhrzeit>` in `ploeffler/autonewshost` hoch. Der Upload ist nicht Teil dieses Codes.
3. Ein Skript auf dem Rechner des Betreibers holt das Paket und ruft `python3 scripts/archive_store.py deliver <paket-ordner>` auf. Es prüft jede Datei gegen `SHA256SUMS`; nur bei Übereinstimmung wird abgelegt. Abweichung oder fehlende Datei: nichts wird abgelegt, Exit-Code 1 (ALARM).

Der Archivpfad wird so angegeben:

Der Archivpfad wird so angegeben:

```json
"archive": {
  "path": "/srv/pnh-archiv"
}
```

oder über die Umgebungsvariable `PNH_ARCHIVE_PATH` (hat Vorrang). Relative Pfade gelten ab dem Projektordner. In Docker/Portainer ist ein Archivvolume verpflichtend. In GitHub Actions ist der Runner nach jedem Lauf weg; dort braucht es einen eigenen Runner oder eingebundenen Speicher, sonst wird nicht veröffentlicht.

Ablage pro Produktion (Sendungs-ID ist die stabile Produktions-ID, Variante ist `main` für die Standardausgabe):

```
<archivpfad>/JJJJ/MM/TT/<show_id>/<produktions_id>/
    main.mp4  main.txt  main.vtt  main.srt  manifest.json
```

Weitere Varianten derselben Produktion (z. B. eine Kurzfassung) liegen als `<variante>.mp4` daneben und werden im `manifest.json` ergänzt, ohne bestehende Dateien zu überschreiben.

- Das Datum ist das lokale Datum in der Zeitzone der Show (`automation.timezone`); eine Sendung um 0:30 Uhr in Wien am 1. Jänner liegt also unter `JJJJ/01/01`, obwohl es in UTC noch der 31. Dezember ist. `manifest.json` enthält UTC-Zeit, Zeitzone, Meldungen, Quellen sowie Größe und SHA-256 jeder Datei.
- `show_id` ist `main` für die Standardsendung, sonst die Show-ID aus `produce_show.py`. Mehrere Sendungen am selben Tag liegen nebeneinander.
- Jede Datei wird zuerst als `.part` geschrieben, geprüft und dann ohne Überschreiben abgeschlossen. Wiederholt man denselben Schritt, passiert nichts. Weicht eine vorhandene Datei ab, bricht die Archivierung ab.
- Schlägt die Archivierung fehl (Speicher voll, keine Schreibrechte, Konflikt), wird die neue Ausgabe nicht veröffentlicht; die letzte Ausgabe bleibt bestehen.

## Nicht löschbar

Archivierte Videos werden nie automatisch gelöscht, und die Oberfläche (Konfigurationsseite, Sender-Stil-Server, Webseiten) bietet keine Funktion zum Löschen von Archivdateien. Löschen ist nur direkt auf dem Speicher durch den Betreiber möglich. Bereinigt werden ausschließlich temporäre Dateien: die Veröffentlichungskopien in `docs/broadcasts/`, Artikelordner der dort nicht mehr vorhandenen Sendungen, Render-Zwischendateien und Caches (`.cache/`).

## Archivseite

`archive.html` listet alle Sendungen nach Datum (neueste zuerst). Video- und Artikellinks erscheinen, solange die öffentliche Kopie existiert; dauerhaft archivierte Sendungen sind gekennzeichnet. Die Startseite verlinkt das Archiv.

## Größe

Der Archivindex wächst um etwa 1–2 kB pro Sendung, bei drei Sendungen am Tag also um rund 2 MB pro Jahr. Videos liegen nicht dauerhaft im Repository; GitHub empfiehlt Repositories unter 1 GB und begrenzt Pages-Sites auf 1 GB.
