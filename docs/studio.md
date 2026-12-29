# Studios

Im Redaktionssystem in der Sendung unter **Studio** legt man fest, wie eine Folge aussieht. Ohne Einstellungen gilt das eingebaute **Standardstudio** (Farben des Render-Skriptpakets, Autonewshost-Logo mit heller Schrift (`assets/studio/logo-on-dark.png`), kein Hintergrundbild).

Der Assistent hat vier Schritte mit einer Vorschau-Skizze: Name und Farben, Bilder/Intro/Jingle, Anordnung, Sendungen. Zu jeder gewählten Datei sind **Quelle und Nutzungsrecht Pflicht**. Ein Studio gilt für alle Redaktionen; ändern darf es nur, wer in jeder Redaktion, deren Sendungen es nutzen, Studios verwalten darf (`anh_manage_studio`). Im Papierkorb liegende Studios fallen auf das Standardstudio zurück.

## Szenen

Ein Studio kann mehrere Bilder desselben Raums haben. Eine **Szene** zeigt das **leere** Studio aus einem Blickwinkel; die Personen stellt der Renderer davor. Verwaltet werden sie im Bereich **Studioszenen** des Redaktionssystems (`#/szenen/<Studio>`), mit dem Recht `anh_manage_studio` in jeder Redaktion, die das Studio nutzt.

| Schlüssel | Szene | Gedacht für |
|---|---|---|
| `total` | Totale | das ganze Studio, zum Einstieg |
| `desk` | Moderation am Pult | eine Person; springt auch für jede Szene ohne Bild ein |
| `screen` | Pult mit Bildschirm | Meldungen mit Bild |
| `pair` | Zwei am Pult | gemeinsame Moderation |
| `talk` | Gespräch zu zweit | Gespräch |
| `round` | Diskussionsrunde | alle Teilnehmer |
| `close` | Nahaufnahme | hinter der sprechenden Person im Gespräch |
| `breaking` | Eilmeldung | Eilausgaben |

- **Fehlt ein Bild**, gilt `desk`, dann der Hintergrund des Studios, dann die Hintergrundfarbe. Ein Studio ohne Szenen sieht aus wie bisher.
- Jedes Bild braucht **Quelle und Nutzungsrecht**, Typen und Größe wie beim Hintergrund. Am besten Querformat ab 1280 × 720; Videos im Hochformat zeigen die Mitte.
- **Umgebung** und **Stil** des Studios (je höchstens 1000 Zeichen) fließen mit dem Stil des Senders in den Auftragstext jedes neuen Bilds ein, auch bei Personen, deren Sendung dieses Studio nutzt. Vorhandene Bilder ändern sie nicht.
- **Neu erzeugen** geht mit einer fal-Verbindung: je Auftrag eine Szene, Preis vor dem Klick, mit den Grenzen aus [fal.md](fal.md). Eine vorhandene Szene oder der Hintergrund kann als Vorlage dienen, damit der Raum gleich bleibt. Ein fertiges Bild wird erst verwendet, wenn man es auswählt; ein vorhandenes wird nur nach Bestätigung ersetzt und bleibt in der Mediathek. Ohne fal bleibt das Hochladen.
- Der vollständige Auftragstext mit der Version des Senderstils steht am Bild (Metafeld `_anh_style_prompt`).
- Szenen wirken nur beim Weg OpenHands. Der Renderer auf dem eigenen Server und Kurzvideos zeigen weiter das eine Hintergrundbild.

**Export und Import** (Wartung) nehmen Studios mit Farben, Anordnung, Umgebung, Stil und den Blickwinkeln der Szenen mit, aber keine Dateien. Ein vorhandenes Studio mit demselben Namen wird überschrieben und behält seine Bilder.

## Übergabe an die Renderer

`RenderJob.studio` enthält `id`, `background_color`, `accent_color`, `station_name`, `logo_mode` (`plugin`, `own`, `none`), `presenter_position`, `source_position`, `subtitle_position` und `media` (je Platz `attachment_id`, `source`, `rights`). Für OpenHands legt `Studio\RenderData::bundle()` die Dateien neben `job.json` und nennt sie dort als `station.logo` bzw. `studio.background`, `studio.intro`, `studio.outro`, `studio.jingle`.

Hat das Studio Szenen, kommt `scenes` dazu (je Schlüssel `attachment_id`, `source`, `rights`). Welche Szene ein Block zeigt, steht im Auftrag als `scene` am Block. `bundle()` legt nur die Bilder bei, die der Auftrag braucht (`studio-scene-<Schlüssel>.*`), und nennt sie in `studio.scenes`. Fehlende oder unbrauchbare Dateien lässt es weg. Ohne `scene` an den Blöcken ist der Auftrag derselbe wie vor den Szenen.

## Wirkung im Video

| Einstellung | OpenHands (Skriptpaket) | Renderer auf dem eigenen Server |
|---|---|---|
| Farben, Sendername, Logo, Hintergrund | ja | ja |
| Szenen | ja, je Block | nein, immer der Hintergrund |
| Platz des Moderators | links, Mitte, rechts (Querformat; im Hochformat immer Mitte) | entfällt, kein Moderator im Bild |
| Platz der Quellen | unten links, oben links | entfällt, keine Quellen im Bild |
| Platz der Untertitel | Kurzvideos: eingebrannt oben oder unten; Folgen: Position in der VTT-Datei | Position in der VTT-Datei |
| Jingle | einmal vor dem ersten Satz, auch in reinem Audio | ebenso (nur mit FFmpeg) |
| Intro, Outro | vor und nach der Folge, nur im Video | ebenso |

Von Intro, Outro und Jingle werden höchstens 30 Sekunden verwendet. Intro und Outro dürfen 50 MB groß sein, Jingle und Bilder 20 MB. Die KI-Kennzeichnung steht auch auf jedem Bild von Intro und Outro. Kurzvideos haben weder Intro, Outro noch Jingle. Lässt sich eine Datei nicht lesen, entsteht die Folge ohne sie (`result.json`: `studio.skipped`). Zeiten der Untertitel und Abschnitte zählen ab Beginn der fertigen Datei.
