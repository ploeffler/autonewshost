# Render-Skriptpaket (`worker/`)

`anh-render` macht aus einem Auftrag (`job.json`) eine Folge: Video oder Audio, Untertitel und `result.json`. Es läuft in der OpenHands-Sandbox oder auf jedem Linux mit Python ab 3.10, FFmpeg und den DejaVu-Schriften. Beim Rendern gibt es keinen Netzzugriff; das Paket kennt keine Schlüssel und lädt nichts hoch. Lizenzen: [`lizenzen.md`](lizenzen.md), Abschnitt 6.

## Aufruf

```bash
python3 install.py              # einmalig, braucht Netz: FFmpeg, Piper, Pillow, Stimmen
python3 anh-render.py doctor       # meldet fehlende Werkzeuge, Exit-Code 1
python3 anh-render.py job.json --out work --zip episode.zip --progress progress.json
```

`install.py` legt alles unter `~/.local/share/anh-render/` ab (änderbar mit `ANH_HOME`) und prüft die Stimmen gegen feste SHA-256-Summen. Ohne Angabe holt es die deutsche und die englische Standardstimme; `python3 install.py fr es` holt die Standardstimmen weiterer Sprachen, `python3 install.py de_DE-kerstin-medium` eine freigegebene Stimme nach Namen (Liste: [`sprachen.md`](sprachen.md)). Liegen die Stimmen woanders: `--voices <Ordner>` oder `ANH_VOICES_DIR`.

Fehler stehen als eine Zeile auf stderr (`anh-render: …`), Exit-Code 1 (Auftrag oder Werkzeug) bzw. 2 (Python-Paket fehlt).

## Eingabe: `job.json`

Beispiel: [`worker/examples/job.de.json`](../worker/examples/job.de.json). Unbekannte Felder werden ignoriert.

| Feld | Pflicht | Bedeutung |
|---|---|---|
| `version` | ja | `1` |
| `job_id`, `episode_id`, `script_hash`, `script_version` | nein | gehen unverändert in `result.json` |
| `language` | ja | Sprachkürzel wie `de`, `en` oder `fr` ([`sprachen.md`](sprachen.md)) |
| `disclosure` | ja | unverändert das Ergebnis von `Disclosure\Label::for()` (Art `episode` oder `reel`) |
| `format` | nein | `video` (Standard) oder `audio` |
| `orientation` | nein | `landscape` (1280×720, Standard) oder `portrait` (720×1280) |
| `title` | nein | Überschrift für Blöcke ohne eigene |
| `segments[]` | ja | 1 bis 60 Blöcke: `type` (`intro`, `alert`, `headlines`, `story`, `recap`, `outro`), `text`, `event_id`; optional `headline`, `image` |
| `sources[]` | nein | `event_id`, `title`, `publisher`, `url`: Herausgeber werden beim Block eingeblendet; der erste Titel dient als Überschrift, wenn `headline` fehlt |
| `presenter` | nein | `voice` (Piper-Stimme, leer oder andere Sprache = Standard der Sprache), `speaker`, `length_scale` (0,5 bis 2), `image`, `figure`, `mouth`, `eyes` (siehe „Avatar und Lippenbewegung“) |
| `co_presenters[]` | nein | bis zu 4 weitere Moderationsbilder mit `image`, `figure`, `mouth`, `eyes`; `segments[].presenter` wählt sie (`0` = `presenter`, `1` = erster weiterer). Die Stimme bleibt die von `presenter` |
| `station` | nein | `name`, `logo` |
| `studio` | nein | `background` (Bild), `background_color`, `accent_color` (`#rrggbb`), `presenter_position` (`right`, `left`, `center`), `source_position` (`bottom_left`, `top_left`), `subtitle_position` (`bottom`, `top`), `intro`, `outro` (MP4 oder WebM, höchstens 50 MB), `jingle` (MP3, M4A, WAV, Ogg, höchstens 20 MB); Wirkung: [`studio.md`](studio.md) |

Bilder sind nur Dateinamen (PNG, JPEG, WebP, höchstens 20 MB) neben `job.json`, ebenso die Dateien des Studios; Pfade und Verknüpfungen werden abgelehnt. Der Auftrag enthält weder Token noch Schlüssel.

## Ausgabe

Im Ordner `--out` und gleich benannt im ZIP (`--zip`, unkomprimiert, ohne Unterordner):

- `media.mp4` (H.264, AAC) oder `media.mp3`
- `subtitles.vtt` und `subtitles.srt`, aus den Pausen der Sprachausgabe getaktet
- `result.json`: `disclosure`, `auto_approved`, `spoken`, `overlay`, `description`, `metadata` (so, dass `Disclosure\Gate::assert()` sie direkt prüfen kann), `job_id`, `episode_id`, `script_hash`, `script_version`, `voice`, `duration`, `segments[]` mit `start`/`end` in Sekunden (Kapitelmarken), `avatar` (`status`: `none`, `animated` oder `still` mit `reason`), `files[]` mit `kind`, `bytes`, `sha256`

`result.json` entsteht zuletzt. Fehlt es, ist der Lauf gescheitert.

## Avatar und Lippenbewegung

Ohne Modelle und ohne Netz, nur mit Pillow (`worker/anh_render/avatar.py`). Der Mund folgt der Lautstärke der Sprachausgabe; das ist eine Näherung, kein lautgenaues Lipsync. Dazu blinzelt die Figur, und der Kopf bewegt sich um wenige Pixel. Nur bei `format: video`.

- **Mitgelieferte Figuren:** `"figure": "alex"` oder `"kim"`. Eigene Zeichnungen aus getrennten, transparenten Ebenen (Körper, Kopf, Augen, Mund), keine realen Personen und keine Vorlagen Dritter.
- **Eigenes Bild:** `image` (am besten freigestellt) plus `mouth` als Rechteck `{"x", "y", "width", "height"}`, jeweils Anteil am Bild, `x`/`y` die Mundmitte. Optional `eyes`, bis zu zwei solche Rechtecke, zum Blinzeln. Ohne `mouth` bleibt das Bild ein Standbild. Ein `image` hat Vorrang vor `figure`.
- **Rückfall:** Scheitert die Animation (etwa weil das Rechteck nicht ins Bild passt), entsteht die Folge mit Standbild; `result.json` nennt `avatar.status: "still"` und den Grund.
- **Kennzeichnung:** „KI-erzeugt“ steht wie immer in jedem Bild, vor der Figur.

**Rechenzeit** (gemessen am 27.12.2026 auf 4 Kernen, Testton statt Piper): Eine Videofolge mit Figur braucht je Sendeminute rund 17 CPU-Sekunden im Querformat und 21 im Hochformat, mit Standbild 15 und 18. Die Sprachausgabe kommt in beiden Fällen dazu.

Das Plugin setzt diese Felder noch nicht; Folgen aus WordPress bleiben bis dahin unverändert.

## Kurzvideos (Reels)

Hat `disclosure` die Art `reel`, entsteht ein Kurzvideo ([`reels.md`](reels.md)): immer `video` in `portrait` (anderes wird abgelehnt), Untertitel in kurzen Zeilen ins Bild eingebrannt und gleich in `subtitles.*`. Unter 15 Sekunden wird mit Stille aufgefüllt, über 60 Sekunden bricht der Lauf ab. Beispiel: [`worker/examples/reel.de.json`](../worker/examples/reel.de.json).

## KI-Kennzeichnung

Nicht abschaltbar:

- Der Worker bildet die Texte selbst (ein Test hält sie mit `Label.php` gleich) und lehnt einen Auftrag mit fehlender oder veränderter `disclosure` ab.
- Der gesprochene Text muss den Hinweis enthalten (`Script\Writer` setzt ihn an Anfang und Ende), damit er auch in reinem Audio und in den Untertiteln steht.
- Im Video steht er auf jedem Bild rechts unten.
- Mediendatei (Metadaten) und `result.json` tragen ihn ebenfalls.

## Über Dateiaufträge des Nachrichtenteils

`python3 worker/build.py` legt nach `worker/dist/` die drei Dateien, die ein Auftrag als `setup.files` mitgibt. Eingaben liegen flach in `in/`, genau eine Ergebnisdatei kommt zurück, deshalb das ZIP. Das Hochladen übernimmt der Nachrichtenteil ([newsdesk/api.md](newsdesk/api.md)).

```php
\Autonewshost\Newsdesk\Api::job_create( array(
	'caller'  => 'autonewshost',
	'task'    => 'Run exactly: python3 setup/anh-render.py in/job.json --out work --zip out/episode.zip --progress out/progress.json',
	'inputs'  => array( array( 'name' => 'job.json', 'text' => wp_json_encode( $job ) ) ),
	'output'  => array( 'filename' => 'episode.zip' ),
	'setup'   => array(
		'check'   => 'python3 setup/anh-render.py doctor',
		'install' => 'python3 setup/install.py',
		'files'   => $files, // install.py, anh-render.py, anh-render.pyz
	),
	'timeout' => 3600,
) );
```

Der erste Lauf einer Sandbox lädt Pakete und rund 130 MB Stimmen. Spricht der Moderator mit einer anderen freigegebenen Stimme, hängt der Renderer deren Namen an `install.py` und `--voice …` an den Prüfbefehl; sie wird dann einmalig nachgeladen (rund 63 MB). Nicht freigegebene oder fremdsprachige Stimmen ersetzt er durch die Standardstimme.

Das Plugin (`Render\OpenHands\Package`) baut das Archiv selbst aus den Quellen und gibt alle drei Dateien als `text` mit: Der Nachrichtenteil hält die Dateien eines wartenden Auftrags in einer Option, Binärinhalt geht dort verloren. Das Archiv reist deshalb als `anh-render-pyz.b64` und wird im Prüfbefehl ausgepackt. Gesucht wird `worker/` im Plugin-Ordner, in einem Klon des Repositorys auch daneben (Filter `anh_worker_dir`). Das Plugin-Zip bringt `worker/` im Plugin-Ordner mit; fehlt der Ordner, meldet sich der Renderer als nicht verfügbar.

## Entwicklung

```bash
pip install pillow pytest
python -m pytest worker/tests     # offline, ohne Piper (Testtöne); braucht FFmpeg
```
