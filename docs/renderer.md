# Erzeugung: OpenHands und eigener Server

Aus dem freigegebenen Sprechtext entstehen Ton oder Video mit Untertiteln. Das Plugin kennt zwei Wege und versucht sie in dieser Reihenfolge:

1. **openhands**: in der OpenHands-Umgebung von Factchecker,
2. **local**: auf dem eigenen Server mit Piper.

Ist ein Weg nicht verfügbar, wird der nächste genommen. Nach zwei Fehlversuchen wird ein Weg für diese Freigabe nicht mehr benutzt. Sind beide ausgeschöpft, oder wartet eine Folge länger als 7 Tage, gilt sie als gescheitert; eine erneute Freigabe beginnt von vorn.

## Vor dem ersten echten OpenHands-Lauf

Ein Lauf verbraucht Kontingent bzw. Geld im OpenHands-Konto. Vorher:

1. **`worker/` in den Plugin-Ordner kopieren** (`wp-content/plugins/autonewshost/worker`). Ohne ihn meldet der Weg „The render scripts (folder worker/) are not installed.“ (In einem Klon des Repositorys wird auch `worker/` neben `plugin/` gefunden.)
2. **OpenHands-Verbindung in Factchecker** unter **Factchecker → Connections** anlegen (Server-Adresse, API-Schlüssel), **Initialize** ausführen und mit **Check** prüfen.
3. **Tagesgrenze an dieser Verbindung setzen:** *Limit: calls per day*. Jeder Erzeugungsauftrag zählt als ein Aufruf, ebenso jeder KI-Aufruf über diese Verbindung. Factchecker verlangt für OpenHands keine Grenze; ohne sie begrenzt nichts die Zahl der Läufe außer der Zahl freigegebener Folgen. Beispiel zur Orientierung: erwartete Folgen pro Tag plus Reserve für Wiederholungen.
4. **Werkzeuge der Verbindung:** Die Einstellung *Tools: let the agent use the connectors set up in OpenHands* wird für die Erzeugung nicht gebraucht; ausgeschaltet lassen, wenn sonst nichts sie braucht.
5. **Geheimnisse im OpenHands-Konto prüfen:** Die Sandbox gehört zum Konto und kann dort hinterlegte Geheimnisse und Dienste sehen. Der Auftrag untersagt ihre Nutzung, technisch erzwingen lässt sich das nicht. Am besten ein Konto ohne fremde Geheimnisse verwenden.
6. **Probelauf:** eine Sendung auf *Approval required by a person* oder *Draft for people* stellen, eine Folge freigeben und ihren Zustand unter **Episodes** und in Factchecker verfolgen.

### Was in der Sandbox passiert

Das Plugin gibt dem Auftrag `job.json` (Sprechtext, Titel, Sprache, Name der Moderation, Quellenliste, Kennzeichnung) und das Render-Skriptpaket mit. Beim ersten Lauf installiert `install.py`, was fehlt (FFmpeg, Schriften, Python-Umgebung über `apt-get`, Piper und Pillow von PyPI) und lädt die beiden Stimmen von Hugging Face (rund 130 MB, mit fester Prüfsumme). Das Rendern selbst braucht kein Netz. Das Ergebnis, ein ZIP, kommt über den einmaligen Upload von Factchecker zurück oder wird abgeholt; das Plugin entpackt es, prüft die Kennzeichnung und löscht das ZIP.

Grenzen: höchstens 3600 Sekunden je Lauf, Ergebnis höchstens 500 MB (Filter `anh_render_max_bytes`). Meldet Factchecker, dass keine OpenHands-Verbindung eingerichtet ist, pausiert der Weg 10 Minuten. Ist die Grenze der Verbindung erreicht, wartet die Folge.

Die Stimme steht für OpenHands fest (`de_DE-thorsten-medium` bzw. `en_US-joe-medium`); das Feld *Voice identifier* der Mitarbeiter wirkt hier nicht.

## Eigener Server (local)

Nötig:

- PHP darf Programme starten (`proc_open`),
- **Piper** (`pip install piper-tts==1.9.2`) und mindestens eine Stimme (`<name>.onnx` mit `<name>.onnx.json`),
- für MP3 oder Video **FFmpeg**; für Video zusätzlich `drawtext`, `libx264`, `aac` und die Schrift DejaVu Sans Bold.

Ergebnis: Video mit Standbild und eingeblendeter Kennzeichnung, sonst MP3, ohne FFmpeg WAV; dazu Untertitel (VTT).

Pfade werden nur in `wp-config.php` oder per Filter festgelegt, nie in der Datenbank:

```php
define( 'ANH_PIPER', '/opt/piper/bin/piper' );
define( 'ANH_PIPER_VOICES', '/opt/piper/voices' );
define( 'ANH_FFMPEG', '/usr/bin/ffmpeg' );
```

Ohne Angabe werden die Programme im `PATH`, in `/usr/local/bin` und `/usr/bin` gesucht, die Stimmen in `~/.local/share/anh-render/voices` des PHP-Benutzers (dorthin legt sie `worker/install.py`). Arbeitsdateien liegen im temporären Ordner und werden nach Erfolg bzw. spätestens nach einem Tag gelöscht; nötig sind mindestens 200 MB freier Platz.

Stimmen und ihre Lizenzen: [lizenzen.md](lizenzen.md), Abschnitt 6.
