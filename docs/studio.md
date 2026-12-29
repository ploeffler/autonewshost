# Studios

Im Redaktionssystem in der Sendung unter **Studio** legt man fest, wie eine Folge aussieht. Ohne Einstellungen gilt das eingebaute **Standardstudio** (Farben des Render-Skriptpakets, Autonewshost-Logo mit heller Schrift (`assets/studio/logo-on-dark.png`), kein Hintergrundbild).

Der Assistent hat vier Schritte mit einer Vorschau-Skizze: Name und Farben, Bilder/Intro/Jingle, Anordnung, Sendungen. Zu jeder gewählten Datei sind **Quelle und Nutzungsrecht Pflicht**. Ein Studio gilt für alle Redaktionen; ändern darf es nur, wer in jeder Redaktion, deren Sendungen es nutzen, Studios verwalten darf (`anh_manage_studio`). Im Papierkorb liegende Studios fallen auf das Standardstudio zurück.

## Übergabe an die Renderer

`RenderJob.studio` enthält `id`, `background_color`, `accent_color`, `station_name`, `logo_mode` (`plugin`, `own`, `none`), `presenter_position`, `source_position`, `subtitle_position` und `media` (je Platz `attachment_id`, `source`, `rights`). Für OpenHands legt `Studio\RenderData::bundle()` die Dateien neben `job.json` und nennt sie dort als `station.logo` bzw. `studio.background`, `studio.intro`, `studio.outro`, `studio.jingle`.

## Wirkung im Video

| Einstellung | OpenHands (Skriptpaket) | Renderer auf dem eigenen Server |
|---|---|---|
| Farben, Sendername, Logo, Hintergrund | ja | ja |
| Platz des Moderators | links, Mitte, rechts (Querformat; im Hochformat immer Mitte) | entfällt, kein Moderator im Bild |
| Platz der Quellen | unten links, oben links | entfällt, keine Quellen im Bild |
| Platz der Untertitel | Kurzvideos: eingebrannt oben oder unten; Folgen: Position in der VTT-Datei | Position in der VTT-Datei |
| Jingle | einmal vor dem ersten Satz, auch in reinem Audio | ebenso (nur mit FFmpeg) |
| Intro, Outro | vor und nach der Folge, nur im Video | ebenso |

Von Intro, Outro und Jingle werden höchstens 30 Sekunden verwendet. Intro und Outro dürfen 50 MB groß sein, Jingle und Bilder 20 MB. Die KI-Kennzeichnung steht auch auf jedem Bild von Intro und Outro. Kurzvideos haben weder Intro, Outro noch Jingle. Lässt sich eine Datei nicht lesen, entsteht die Folge ohne sie (`result.json`: `studio.skipped`). Zeiten der Untertitel und Abschnitte zählen ab Beginn der fertigen Datei.
