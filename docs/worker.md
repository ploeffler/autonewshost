# Render-Skriptpaket (`worker/`)

`anh-render` macht aus einem Auftrag (`job.json`) eine Folge: Video oder Audio, Untertitel und `result.json`. Es läuft in der OpenHands-Sandbox oder auf jedem Linux mit Python ab 3.10, FFmpeg und den DejaVu-Schriften. Beim Rendern gibt es keinen Netzzugriff; das Paket kennt keine Schlüssel und lädt nichts hoch. Lizenzen: [`lizenzen.md`](lizenzen.md), Abschnitt 6.

## Aufruf

```bash
python3 install.py              # einmalig, braucht Netz: FFmpeg, Piper, Pillow, Stimmen
python3 anh-render.py doctor       # meldet fehlende Werkzeuge, Exit-Code 1
python3 anh-render.py brief examples/brief.de.json --out job.json   # Kurzform, siehe unten
python3 anh-render.py job.json --out work --zip episode.zip --progress progress.json
```

`install.py` legt alles unter `~/.local/share/anh-render/` ab (änderbar mit `ANH_HOME`) und prüft die Stimmen gegen feste SHA-256-Summen. Ohne Angabe holt es die deutsche und die englische Standardstimme; `python3 install.py fr es` holt die Standardstimmen weiterer Sprachen, `python3 install.py de_DE-kerstin-medium` eine freigegebene Stimme nach Namen (Liste: [`sprachen.md`](sprachen.md)). Eine Sprechernummer wie `#148` hinter dem Namen ist erlaubt; das Modell wird nur einmal geladen. Liegen die Stimmen woanders: `--voices <Ordner>` oder `ANH_VOICES_DIR`.

Fehler stehen als eine Zeile auf stderr (`anh-render: …`), Exit-Code 1 (Auftrag oder Werkzeug) bzw. 2 (Python-Paket fehlt).

## Lange Folgen: Abschnitte und Zusammensetzen

Ein langer Auftrag lässt sich in Abschnitten rendern und danach zusammensetzen. Beides braucht dieselbe `job.json`:

```bash
python3 anh-render.py job.json --out work --part 1/2 --first 0 --last 3 --zip teil-1.zip
python3 anh-render.py job.json --out work --part 2/2 --first 4 --last 7 --zip teil-2.zip
python3 anh-render.py join job.json --parts teil-1.zip teil-2.zip --out fertig --zip episode.zip
```

`--part` ist die Nummer und die Zahl der Abschnitte (`1/2`), `--first` und `--last` sind der erste und der letzte Block, von 0 gezählt; ohne beide bricht der Aufruf mit „A section needs --first and --last.“ ab. `join` nimmt die Abschnitte in der Reihenfolge, in der sie aneinander gehören, und schreibt die ganze Folge samt Untertiteln und `result.json`.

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
| `segments[]` | ja | 1 bis 200 Blöcke (kurze Wortwechsel brauchen viele; die Textmenge begrenzen 5000 Zeichen je Block und 60000 insgesamt): `type` (`intro`, `alert`, `headlines`, `story`, `recap`, `outro`), `text`, `event_id`; optional `headline`, `image`, `scene` (Blickwinkel des Studios: `total`, `desk`, `screen`, `pair`, `talk`, `round`, `close`, `breaking`; ein anderer Wert ist ein Fehler), `insert` (Zwischenbild: `total`, `talk` oder `round`, siehe „Zwischenbilder“), `presenter` (wer spricht: `0` = `presenter`, `1` = erster aus `co_presenters`), `audio` (fertiger Ton des Blocks als WAV, 16 Bit, höchstens 100 MB, Dateiname neben `job.json`; dann spricht Piper diesen Block nicht, Untertitel und Kapitel richten sich nach der Länge des Tons); dazu Blöcke mit `type` `video`, siehe „Eigene Videos“ |
| `sources[]` | nein | `event_id`, `title`, `publisher`, `url`: Herausgeber werden beim Block eingeblendet; der erste Titel dient als Überschrift, wenn `headline` fehlt |
| `presenter` | nein | `name`, `voice` (Piper-Stimme, bei Modellen mit mehreren Sprechern mit Nummer wie `de_DE-mls-medium#148`; leer oder andere Sprache = Standard der Sprache), `speaker` (Nummer, falls nicht in `voice`), `length_scale` (0,5 bis 2), `image` (Dateiname neben `job.json`, beim Plugin `presenter.png`, `presenter-2.png` und so weiter), `figure`, `mouth`, `eyes` (siehe „Avatar und Lippenbewegung“) |
| `co_presenters[]` | nein | bis zu 4 weitere Personen mit denselben Feldern wie `presenter`, siehe „Mehrere Personen“ |
| `station` | nein | `name`, `logo` |
| `breaking` | nein | Wörter der Einblendung für Eilmeldungen, höchstens 40 Zeichen; setzt sie oben links in jedes Bild und stellt einen Vorspann von 1,6 Sekunden davor (nach dem Intro). Bei `audio` ohne Wirkung; ein Kurzvideo, das sonst zu lang würde, bekommt keinen Vorspann |
| `studio` | nein | `background` (Bild), `scenes` (Bilder je `scene`, zum Beispiel `{"desk": "pult.png"}`; fehlt eines, gilt `desk`, dann `background`, dann die Farbe), `background_color`, `accent_color` (`#rrggbb`), `presenter_position` (`right`, `left`, `center`), `source_position` (`bottom_left`, `top_left`), `subtitle_position` (`bottom`, `top`), `intro`, `outro` (MP4 oder WebM, höchstens 50 MB), `jingle` (MP3, M4A, WAV, Ogg, höchstens 20 MB); Wirkung: [`studio.md`](studio.md) |

Bilder sind nur Dateinamen (PNG, JPEG, WebP, höchstens 20 MB) neben `job.json`, ebenso die Dateien des Studios; Pfade und Verknüpfungen werden abgelehnt. Der Auftrag enthält weder Token noch Schlüssel.

## Kurzform der Eingabe

Wer nur wenige Angaben machen will, schreibt eine Kurzform und lässt daraus `job.json` bauen:

```bash
python3 anh-render.py brief examples/brief.de.json --out job.json
python3 anh-render.py job.json --out work --zip episode.zip
```

Beispiel: [`worker/examples/brief.de.json`](../worker/examples/brief.de.json). Ohne `--out` gibt der Befehl den vollständigen Auftrag aus. Die Kurzform schreibt keine Nachrichten: Auswahl, Texte, Faktenprüfung und Freigabe bleiben im Plugin; sie ergänzt nur, was zu jeder Folge gehört.

| Feld | Pflicht | Bedeutung |
|---|---|---|
| `language` | ja | Sprachkürzel wie `de` oder `fr` ([`sprachen.md`](sprachen.md)) |
| `title` | ja | Überschrift der Folge |
| `auto_approved` | ja | `true` oder `false`, **wird nie geraten**: `true` heißt, dass keine Person die Folge freigegeben hat |
| `stories[]` | ja | 1 bis 20 Blöcke mit `text` (Pflicht), `source` (Herausgeber, wird eingeblendet), `headline` und `url` (beides freiwillig) |
| `presenter` | nein | Figur als Text (`"alex"` oder `"kim"`) oder Objekt mit `name`, `voice`, `figure` |
| `station` | nein | Name des Senders |
| `format` | nein | `video` (Standard) oder `audio` |
| `orientation` | nein | `landscape` (Standard) oder `portrait` |

Was die Kurzform ergänzt:

- **Begrüßung, Abschied und die KI-Kennzeichnung** in der Sprache der Kennzeichnung (deutsch oder englisch), mit den Texten aus `disclosure.py`. Der gesprochene Hinweis steht am Anfang und am Ende, damit er auch in reinem Ton und in den Untertiteln steht.
- **Die Kennzeichnung selbst** unverändert aus `disclosure.py`; sie ist Pflicht und nicht abschaltbar. Ein eigener Block `disclosure` in der Kurzform wird abgelehnt.
- **`sources[]`** aus den Angaben zu den Meldungen; ohne `headline` dient der Anfang des Textes als Titel.
- **Die Stimme** der Sprache, wenn keine genannt ist.

Geprüft wird zweimal: die Kurzform selbst (unbekannte Felder sind ein Fehler, damit ein Tippfehler nicht still verschwindet) und danach der fertige Auftrag mit `job.py`, also mit denselben Grenzen wie jeder andere Auftrag. Was dort abgelehnt würde, kommt hier nicht heraus.

## Ausgabe

Im Ordner `--out` und gleich benannt im ZIP (`--zip`, unkomprimiert, ohne Unterordner):

- `media.mp4` (H.264, AAC) oder `media.mp3`
- `subtitles.vtt` und `subtitles.srt`, aus den Pausen der Sprachausgabe getaktet
- `result.json`: `disclosure`, `auto_approved`, `spoken`, `overlay`, `description`, `metadata` (so, dass `Disclosure\Gate::assert()` sie direkt prüfen kann), `job_id`, `episode_id`, `script_hash`, `script_version`, `voice`, bei mehreren Personen `voices[]`, `duration`, `segments[]` mit `start`/`end` in Sekunden (Kapitelmarken), `avatar` (`status`: `none`, `animated` oder `still` mit `reason`), mit eigenen Videos `videos[]`, `files[]` mit `kind`, `bytes`, `sha256`

`result.json` entsteht zuletzt. Fehlt es, ist der Lauf gescheitert.

## Zwischenbilder

Setzt ein Block `insert`, liegt das Bild dieser Szene aus `studio.scenes` 2,5 Sekunden über seinem Anfang und kommt dabei langsam näher. Der Ton läuft weiter; Untertitel, Kapitel und Länge ändern sich nicht. Die KI-Kennzeichnung steht auch darin. Fehlt das Bild, ist der Wert unbekannt oder der Block zu kurz, entfällt das Zwischenbild ohne Fehler. In Kurzvideos gibt es keines.

## Eigene Videos

Ein Block mit `type` `video` hat keinen Text, sondern `video`: `file` (Dateiname neben `job.json`, MP4 oder WebM), `start` und `end` (Ausschnitt in Sekunden), `sound`, `volume` (1 bis 150, Prozent der Sprache), `fit` (`pad` mit Rand, `crop` zugeschnitten), `title`, `label` (Herkunft, wird eingeblendet) und `cues` (Untertitel mit `start`, `end`, `text`, gezählt ab Anfang des Ausschnitts).

Die Folge entsteht zuerst ohne die Videos; danach werden Bild und Ton an ganzen Bildern geschnitten und die Ausschnitte eingesetzt. `segments[]` und Untertitel sind danach verschoben. Herkunft und KI-Kennzeichnung stehen während des Videos unten im Bild; mit Rand liegt das Video darüber und verdeckt nichts. `result.json` nennt in `videos[]` je Video `segment` (Nummer in `job.json`, ab 0) mit `start` und `end`, oder `left_out: "silent"`, wenn es in einer reinen Tonfassung keinen Ton hat. Lässt sich ein Video nicht lesen, scheitert der Lauf. In Kurzvideos ist es ein Fehler.

## Szene mit großem Bildschirm

In der Szene `screen` im Querformat stehen Überschrift und Quellen zusammen in einem schmalen Band weiter unten, damit der Bildschirm frei bleibt: bei mehreren Personen oder einer Person in der Mitte direkt über den Köpfen, sonst auf Höhe des Pults. `source_position` wirkt dort nicht. Andere Szenen und das Hochformat bleiben, wie sie sind.

## Avatar und Lippenbewegung

Ohne Modelle und ohne Netz, nur mit Pillow (`worker/anh_render/avatar.py`). Der Mund folgt der Lautstärke der Sprachausgabe; das ist eine Näherung, kein lautgenaues Lipsync. Dazu blinzelt die Figur, und der Kopf bewegt sich um wenige Pixel. Nur bei `format: video`.

- **Mitgelieferte Figuren:** `"figure": "alex"` oder `"kim"`. Eigene Zeichnungen aus getrennten, transparenten Ebenen (Körper, Kopf, Augen, Mund), keine realen Personen und keine Vorlagen Dritter.
- **Eigenes Bild:** `image` (am besten freigestellt) plus `mouth` als Rechteck `{"x", "y", "width", "height"}`, jeweils Anteil am Bild, `x`/`y` die Mundmitte. Optional `eyes`, bis zu zwei solche Rechtecke, zum Blinzeln. Ohne `mouth` bleibt das Bild ein Standbild. Ein `image` hat Vorrang vor `figure`.
- **Rückfall:** Scheitert die Animation (etwa weil das Rechteck nicht ins Bild passt), entsteht die Folge mit Standbild; `result.json` nennt `avatar.status: "still"` und den Grund.
- **Kennzeichnung:** „KI-erzeugt“ steht wie immer in jedem Bild, vor der Figur.

**Rechenzeit** (gemessen am 27.12.2026 auf 4 Kernen, Testton statt Piper): Eine Videofolge mit Figur braucht je Sendeminute rund 17 CPU-Sekunden im Querformat und 21 im Hochformat, mit Standbild 15 und 18. Die Sprachausgabe kommt in beiden Fällen dazu.

## Mehrere Personen

Mit `co_presenters` spricht jede Person die Blöcke, die ihre Nummer tragen, mit ihrer eigenen Stimme und ihrem Tempo. Ohne `co_presenters` ist alles wie bei einer Person.

- **Bild:** Alle mit Bild oder Figur stehen gemeinsam im Bild, im Querformat nebeneinander, im Hochformat zu zweit je Reihe; ausgelegt für bis zu vier. Nur wer spricht, bewegt sich und trägt ein Schild mit Namen und „virtuell“. Wer weder Bild noch Figur hat, bekommt einen eigenen Platz mit einem neutralen Platzhalter; das Schild steht immer über dem eigenen Platz und nie über einer anderen Person, damit niemand unter fremdem Namen erscheint. Das Schild steht über der KI-Kennzeichnung und verdeckt sie nie. `presenter_position` und `source_position` wirken hier nicht: Die Quellen stehen oben.
- **Untertitel:** Beim Wechsel steht der Name in `subtitles.srt` und `subtitles.vtt` vor dem Text. Die Folgenseite des Plugins erkennt ihn und setzt ihn nicht noch einmal davor.
- **Ton:** Jedes Modell wird einmal geladen. Alle Stimmen werden auf die Lautstärke der leisesten gesenkt, nie angehoben, damit nichts übersteuert.
- **`de_DE-mls-medium`** spricht mehrere Sätze am Stück. Das Modell kennt nur lange Aufnahmen; einzelne kurze Sätze spricht es undeutlich. Das betrifft auch Blöcke, die nur aus einem kurzen Satz bestehen.
- **Prüfen:** `anh-render.py doctor --voice 'de_DE-mls-medium#148'` prüft Modell und Sprechernummer.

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

Der erste Lauf einer Sandbox lädt Pakete und rund 130 MB Stimmen. Braucht eine Folge andere freigegebene Stimmen, hängt der Renderer die Namen der Modelle an `install.py` und je Stimme `--voice …` an den Prüfbefehl; sie werden dann einmalig nachgeladen (je rund 63 MB, `de_DE-mls-medium` 77 MB). Nicht freigegebene oder fremdsprachige Stimmen ersetzt er durch die Standardstimme.

Das Plugin (`Render\OpenHands\Package`) baut das Archiv selbst aus den Quellen und gibt alle drei Dateien als `text` mit: Der Nachrichtenteil hält die Dateien eines wartenden Auftrags in einer Option, Binärinhalt geht dort verloren. Das Archiv reist deshalb als `anh-render-pyz.b64` und wird im Prüfbefehl ausgepackt. Gesucht wird `worker/` im Plugin-Ordner, in einem Klon des Repositorys auch daneben (Filter `anh_worker_dir`). Das Plugin-Zip bringt `worker/` im Plugin-Ordner mit; fehlt der Ordner, meldet sich der Renderer als nicht verfügbar.

## Entwicklung

```bash
pip install pillow pytest
python -m pytest worker/tests     # offline, ohne Piper (Testtöne); braucht FFmpeg
```
