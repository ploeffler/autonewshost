# Erzeugung: OpenHands und eigener Server

Aus dem freigegebenen Sprechtext entstehen Ton oder Video mit Untertiteln. Das Plugin kennt zwei Wege und versucht sie in dieser Reihenfolge:

1. **openhands**: über die OpenHands-Verbindung unter **AutoNewsHost → Verbindungen**,
2. **local**: auf dem eigenen Server mit Piper.

Ist ein Weg nicht verfügbar, wird der nächste genommen. Nach zwei Fehlversuchen wird ein Weg für diese Freigabe nicht mehr benutzt. Sind beide ausgeschöpft, oder wartet eine Folge länger als 7 Tage, gilt sie als gescheitert; eine erneute Freigabe beginnt von vorn.

**Guthaben bei OpenHands** ist nur für kostenpflichtige Modelle nötig, deren Name mit `openhands/` beginnt. Kostenlose Modelle, Modelle mit eigenem Schlüssel und ein leeres Modellfeld (Kontostandard) starten immer. Fehlt das Guthaben wirklich, übernimmt sofort der nächste Weg in der Reihenfolge, wenn er die Folge im gewünschten Format erzeugen kann; der Avatar-Dienst, der davor steht, bekommt sie dadurch nicht. Kann der eigene Server nur Ton oder gibt es keinen anderen Weg, wartet die Folge und nennt Modell und Abhilfe. Eigene Renderer melden fehlendes Guthaben mit `Status::NO_CREDIT` als viertem Wert von `Status`.

Vorbereitete **Eilmeldungen** warten nicht: Jeder Weg wird sofort einmal versucht, und wenn keiner kann oder die Frist um ist, erscheint die Folge als Text ([eilmeldung.md](eilmeldung.md)).

Der **Avatar-Dienst** (ab Werk aus, mitgeliefert für fal.ai) kommt vor beiden, wenn er eingerichtet ist. Kann er eine Folge nicht machen (ein Satz zu lang, kein Bild, keine Stimme, zu teuer), übernimmt der nächste Weg sofort. Er macht die Folge aus einzelnen Clips und prüft jeden. Für einen misslungenen Clip läuft das Standbild mit demselben Ton; bezahlte Bestellungen wiederholt er nur auf Klick. Einzelheiten: [avatare.md](avatare.md).

## Lange Folgen in Abschnitten

Eine lange Folge wird in bis zu vier Abschnitte geteilt, und jeder Abschnitt läuft in einer eigenen Conversation unter „Video“. Das Zusammensetzen läuft ebenfalls unter „Video“. Jeder Abschnitt bekommt `--part`, `--first` und `--last` (siehe [worker.md](worker.md)); „Video“ setzt die fertigen Teile mit `anh-render join` zusammen. Ist der Zustand eines Abschnitts nach einem Neustart des Plugins weg, gilt die Folge als gescheitert; ein halbfertiger Abschnitt wird nicht wieder aufgenommen. Ein Abschnitt, der keine Datei liefert, wird als solcher gemeldet. Die Zahl der gleichzeitig laufenden Sitzungen bleibt bei zwei.

## Mehrere Sprecher

Eine Folge, in der mehrere Personen sprechen, geht nur an Wege, die jeder eine eigene Stimme geben: heute **openhands** und der Avatar-Dienst, wenn sein Treiber fertigen Ton annimmt (fal.ai). **local** bekommt sie nicht. Ist kein passender Weg verfügbar, wartet die Folge, und der Auftrag nennt den Grund (`local: only makes episodes with one speaker`).

- **Stimmen:** Jede Person spricht mit der Stimme, die bei ihr eingetragen ist. Fehlt sie, ist sie für die Sprache nicht freigegeben oder hat sie schon jemand anderer in der Folge, vergibt ANH für diesen Auftrag eine andere freigegebene Stimme der Sprache; gespeichert wird das nicht. Reichen die Stimmen der Sprache nicht für alle, spricht eine Stimme alles, und das Protokoll der Folge hält es fest (`render_one_voice`).
- **Kurzvideos** spricht die Person, die die Meldung in der Folge spricht, mit derselben Stimme.
- **Eigene Renderer** (Filter `anh_renderers`) laufen für Folgen mit einem Sprecher unverändert weiter. Wer mehrere Sprecher kann, implementiert `Render\Core\SeveralSpeakers` statt `Renderer`: `RenderJob::people()` nennt alle Personen, `segments[]['presenter']` die Nummer der Person je Block. Der Filter `anh_render_co_presenters` ändert die weiteren Personen.

## Eigene Videos

Alle drei Wege setzen [eigene Videos](eigene-videos.md#in-sendungen-und-folgen) an ihrer Stelle ein, in Größe und Bildrate der Folge, und verschieben Untertitel und Kapitel danach. Der eigene Server und der Avatar-Dienst brauchen dafür FFmpeg; ohne FFmpeg entfällt der Abschnitt in einer reinen Tonfassung, und die Folge sagt das. Ein Avatar-Treiber, der keinen fertigen Ton annimmt, gibt solche Folgen an den nächsten Weg ab.

**Eigene Renderer** (Filter `anh_renderers`) bekommen Folgen mit eigenen Videos nur, wenn sie `Render\Core\ShowsVideos` implementieren. Der Block hat dann `type` `video`, keinen Text und die Angaben in `video`; `Render\Core\OwnVideos` liefert die Datei dazu. Im `Result` steht je Video `segment` mit `start` und `end` oder mit `left_out` (`silent`, `no_ffmpeg`). Fehlt eine Angabe, gilt das Ergebnis als Fehler.

## Reihenfolge, Weitergabe und Ersatz bei Texten

- **Reihenfolge der Videowege:** unter **AutoNewsHost → Verbindungen**, Übersicht, *Reihenfolge der Wege zum Video*. Ab Werk zuerst OpenHands, dann der eigene Server, dann die übrigen. Ein eingerichteter Avatar-Dienst steht immer davor. Wer einen bezahlten Weg nach vorn stellt, bezahlt ihn für jedes Video.
- **OpenHands antwortet nicht:** Kann der eigene Server das Video im gewünschten Format machen, übernimmt er schon nach dem ersten Versuch. Ein bezahlter Weg rückt dadurch nicht vor.
- **Kein Weg mehr:** Ist nach einem Fehlschlag kein anderer Weg verfügbar, gilt das Video sofort als gescheitert, mit Grund.
- **Texte:** Scheitert die Verbindung in Verwendung, fragt das Plugin die übrigen KI-Verbindungen nur, wenn an ihnen *Als Ersatz für Texte verwenden* angehakt ist. Bei OpenHands ist der Haken ab Werk und nach dem Update aus, bei den anderen an. Nach zwei Tagen ohne Antwort wird die Folge nicht mehr geschrieben.

## Vor dem ersten echten OpenHands-Lauf

Ein Lauf verbraucht Kontingent bzw. Geld im OpenHands-Konto. Vorher:

1. **Render-Skripte:** Das ZIP der Release bringt `worker/` mit. Wer aus einem Klon kopiert, legt den Ordner nach `wp-content/plugins/autonewshost/worker`; in einem Klon des Repositorys wird auch `worker/` neben `plugin/` gefunden.
2. **OpenHands-Verbindung** unter **AutoNewsHost → Verbindungen** anlegen (Server-Adresse, API-Schlüssel), **Initialisieren** ausführen und mit **Prüfen** testen. Solange Factchecker aktiv ist, gilt dessen Verbindung. Eine eingeschaltete Verbindung erzeugt auch Videos, selbst wenn für Texte eine andere in Verwendung ist; *Für Videos verwenden* schaltet das an der Verbindung ab. Kurzvideos entstehen dann keine, weil nur OpenHands sie macht.
3. **Tagesgrenze an dieser Verbindung setzen:** *Limit: Aufrufe pro Tag*. Jeder Erzeugungsauftrag zählt als ein Aufruf, ebenso jeder KI-Aufruf über diese Verbindung. Für OpenHands ist die Grenze nicht Pflicht; ohne sie begrenzt nichts die Zahl der Läufe außer der Zahl freigegebener Folgen. Beispiel zur Orientierung: erwartete Folgen pro Tag plus Reserve für Wiederholungen.
4. **Werkzeuge der Verbindung:** Die Einstellung *Werkzeuge: den Agenten die in OpenHands eingerichteten Connectors nutzen lassen* wird für die Erzeugung nicht gebraucht; ausgeschaltet lassen, wenn sonst nichts sie braucht.
5. **Geheimnisse im OpenHands-Konto prüfen:** Die Sandbox gehört zum Konto und kann dort hinterlegte Geheimnisse und Dienste sehen. Der Auftrag untersagt ihre Nutzung, technisch erzwingen lässt sich das nicht. Am besten ein Konto ohne fremde Geheimnisse verwenden.
6. **Probelauf:** eine Sendung auf *Freigabe durch eine Person erforderlich* oder *Entwurf für Menschen* stellen, eine Folge freigeben und ihren Zustand an der Folge verfolgen.

### Was in der Sandbox passiert

Das Plugin gibt dem Auftrag `job.json` (Sprechtext, Titel, Sprache, Name der Moderation, Quellenliste, Kennzeichnung), Bilder, eigene Videos und das Render-Skriptpaket mit. Beim ersten Lauf installiert `install.py`, was fehlt (FFmpeg, Schriften, Python-Umgebung über `apt-get`, Piper und Pillow von PyPI) und lädt die beiden Stimmen von Hugging Face (rund 130 MB, mit fester Prüfsumme). Das Rendern selbst braucht kein Netz. Das Ergebnis, ein ZIP, kommt über einen einmaligen Upload zurück oder wird abgeholt; das Plugin entpackt es, prüft die Kennzeichnung und löscht das ZIP.

Grenzen: höchstens 3600 Sekunden je Lauf, Ergebnis höchstens 500 MB (Filter `anh_render_max_bytes`). Ist keine OpenHands-Verbindung eingerichtet, pausiert der Weg 10 Minuten. Ist die Grenze der Verbindung erreicht, wartet die Folge.

Benutzt werden nur freigegebene Stimmen ([sprachen.md](sprachen.md)). Steht im Feld *Stimme* eine andere, spricht die Standardstimme der Sprache.

### Stimme aus dem Avatar-Dienst

Ist der Avatar-Dienst eingerichtet und für jede sprechende Person eine Stimme gewählt, bestellt die Website den Ton vor dem Rendern bei fal (MiniMax oder ElevenLabs). OpenHands und der eigene Server bekommen fertige WAV-Dateien, nie einen Schlüssel. Gibt der Dienst keinen Ton, spricht Piper, und die Folge sagt es. Einzelheiten: [avatare.md](avatare.md#stimme-auf-allen-videowegen).

## Eigener Server (local)

Nötig:

- PHP darf Programme starten (`proc_open`),
- **Piper** (`pip install piper-tts==1.9.2`) und mindestens eine Stimme (`<name>.onnx` mit `<name>.onnx.json`),
- für MP3 oder Video **FFmpeg**; für Video zusätzlich `drawtext`, `libx264`, `aac` und die Schrift DejaVu Sans Bold.

Ergebnis: Video mit Standbild und eingeblendeter Kennzeichnung, sonst MP3, ohne FFmpeg WAV; dazu Untertitel (VTT).

**Mit den Render-Skripten** (`worker/`, eingerichtet mit `worker/install.py`) und Python 3 geht die Folge durch dasselbe Skriptpaket wie in der Sandbox: dann zeichnet der Worker Moderationsfiguren, schreibt die Untertitel aus dem Sprechtext und liefert Kapitelmarken und `result.json`; das Ergebnis ist `media.mp4` bzw. `media.mp3` mit `subtitles.vtt` wie oben. Der Weg wird einmal je Folge versucht; scheitert er (Skripte fehlen, Python fehlt, keine Stimme, Fehler im Lauf), macht der Weg von diesem Server wie bisher weiter. Das eigene Bild der Moderation reicht das Plugin als Datei neben `job.json` mit, wie bei OpenHands; ohne Bild zeichnet der Worker die Figur. Im Verlauf der Folge steht, wer im Video nicht zu sehen ist und warum: kein Erscheinungsbild, das eigene Bild fehlt oder ist nicht lesbar (#535), oder dieser Weg zeichnet die Moderation gar nicht, also `local` ohne Skriptpaket (#529). Die KI-Kennzeichnung setzt auch dort das Skriptpaket selbst und nicht abschaltbar; ein Auftrag ohne sie wird abgelehnt.

Pfade werden nur in `wp-config.php` oder per Filter festgelegt, nie in der Datenbank:

```php
define( 'ANH_PIPER', '/opt/piper/bin/piper' );
define( 'ANH_PIPER_VOICES', '/opt/piper/voices' );
define( 'ANH_FFMPEG', '/usr/bin/ffmpeg' );
define( 'ANH_PYTHON', '/usr/bin/python3' );
```

`ANH_PYTHON` braucht nur, wer die Render-Skripte nutzt; die Filter heißen `anh_piper_path`, `anh_piper_voices_dir`, `anh_ffmpeg_path` und `anh_python_path`, der Ordner der Skripte `anh_worker_dir`.

Ohne Angabe werden die Programme im `PATH`, in `/usr/local/bin` und `/usr/bin` gesucht, die Stimmen in `~/.local/share/anh-render/voices` des PHP-Benutzers (dorthin legt sie `worker/install.py`). Arbeitsdateien liegen im temporären Ordner und werden nach Erfolg bzw. spätestens nach einem Tag gelöscht; nötig sind mindestens 200 MB freier Platz.

**Mehrere Sprecher** bekommt `local` weiterhin nicht: Der Kern gibt Folgen mit mehreren Personen nur Wegen, die jeder eine eigene Stimme geben, und das sind heute `openhands` und der Avatar-Dienst ([Mehrere Sprecher](#mehrere-sprecher)).

Stimmen und ihre Lizenzen: [lizenzen.md](lizenzen.md), Abschnitt 6.
