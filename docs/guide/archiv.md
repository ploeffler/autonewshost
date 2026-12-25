# Archiv

Jede fertige Sendung kommt ins Archiv. Es gibt zwei Ebenen:

| Ebene | Ort | Inhalt | Aufbewahrung |
| --- | --- | --- | --- |
| Archivindex und Archivseite | `docs/archive.json`, `docs/archive.html` (öffentlich) | Metadaten: Datum, Uhrzeit, Show, Titel, Meldungen mit Artikelseite und Quellen, Videolink | dauerhaft |
| Dauerhafter Videospeicher | konfigurierter Archivpfad (nicht öffentlich) | Video, Transkript, Untertitel, `manifest.json` | dauerhaft, keine automatische Löschung |
| Veröffentlichungskopien | `docs/broadcasts/` | Video, Transkript, Untertitel der letzten zwei Sendungen für Playlist und Artikelseiten | temporär, rotieren |

## Archivpfad

Die dauerhafte Archivierung ist Pflicht und nicht abschaltbar (T260). Jede fertige Sendung wird vor der Veröffentlichung in den Archivpfad geschrieben. Ohne Archivpfad oder bei einem Speicherfehler wird die neue Ausgabe nicht veröffentlicht; die letzte gültige Ausgabe bleibt stehen.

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

## Betrieb im Container (Docker, Portainer)

Für Docker und Portainer ist das Archivvolume Pflicht. `compose.yaml` legt es als eigenes benanntes Volume `archive` an, hängt es auf `/app/archive` ein und setzt `PNH_ARCHIVE_PATH` entsprechend:

```yaml
    environment:
      PNH_ARCHIVE_PATH: /app/archive
    volumes:
      - archive:/app/archive
```

Damit überstehen Videos und Manifeste Neustart, Update und Neuerstellung des Containers (`docker compose up -d --force-recreate`). Der Ordner gehört im Image dem Dienstbenutzer (UID 10001), ein neues Volume ist sofort beschreibbar.

- Ohne Volume liegt das Archiv in der Containerschicht und ist beim nächsten Update weg. Ein Lauf ohne Archivpfad veröffentlicht nicht.
- Pfad prüfen: `docker compose exec pnh printenv PNH_ARCHIVE_PATH` und `docker compose exec pnh ls /app/archive`.
- Volume ansehen: `docker volume inspect personalnewshost_archive` (Name je nach Projektname).
- Das Volume wächst nur; es gibt keine automatische Löschung. Platz schaffen heißt, ganze Sendungen bewusst zu verschieben.

## Speicherverbrauch und freier Platz

Jede Produktion gibt eine Zeile ins Protokoll, solange ein Archivpfad gesetzt ist:

```
Archiv /app/archive: 12.40 GB in 480 Dateien, frei 210.05 GB von 250.00 GB
```

Dieselbe Auskunft von Hand:

```bash
python3 -c "from scripts.archive_store import usage_line; print(usage_line({}))"
```

Vor jedem Ablegen prüft `store_file`, ob die Dateigröße plus 64 MB Reserve frei sind. Reicht der Platz nicht, bricht die Archivierung mit einer Meldung ab, statt eine halbe Datei zu hinterlassen. Die Reserve deckt die Zwischendatei und das Manifest ab.

## Sicherung und Wiederherstellung

Sicherung und Wiederherstellung macht `scripts/backup.py` (Q13): `python3 scripts/backup.py sichern --ziel ~/Sicherungen` packt das Archiv samt `manifest.json`-Prüfsummen in eine Sicherungsdatei, `python3 scripts/backup.py wiederherstellen DATEI` prüft zuerst Namen, Größen, SHA-256 und die Integrität der Verbrauchsdatenbank und legt erst dann ab. Einzelheiten: [`betrieb-und-sicherheit.md`](betrieb-und-sicherheit.md).

Beim Zurückkopieren von Hand gilt dasselbe wie beim Ablegen: nie über vorhandene Dateien schreiben, sonst weicht der Inhalt von der Prüfsumme im `manifest.json` ab.

## Nicht löschbar

Archivierte Videos werden nie automatisch gelöscht, und die Oberfläche (Konfigurationsseite, Sender-Stil-Server, Webseiten) bietet keine Funktion zum Löschen von Archivdateien. Löschen ist nur direkt auf dem Speicher durch den Betreiber möglich. Bereinigt werden ausschließlich temporäre Dateien: die Veröffentlichungskopien in `docs/broadcasts/`, Artikelordner der dort nicht mehr vorhandenen Sendungen, Render-Zwischendateien und Caches (`.cache/`).

## Archivseite

`archive.html` listet alle Sendungen nach Datum (neueste zuerst). Video- und Artikellinks erscheinen, solange die öffentliche Kopie existiert; dauerhaft archivierte Sendungen sind gekennzeichnet. Die Startseite verlinkt das Archiv.

## Größe

Der Archivindex wächst um etwa 1–2 kB pro Sendung, bei drei Sendungen am Tag also um rund 2 MB pro Jahr. Videos liegen nicht dauerhaft im Repository; GitHub empfiehlt Repositories unter 1 GB und begrenzt Pages-Sites auf 1 GB.
