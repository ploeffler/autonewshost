# Studios

Unter **Autonewshost → Studios** legt man fest, wie eine Folge aussieht. Ohne Einstellungen gilt das eingebaute **Standardstudio** (Farben des Render-Skriptpakets, Autonewshost-Logo mit heller Schrift (`assets/studio/logo-on-dark.png`), kein Hintergrundbild).

Der Assistent hat vier Schritte mit einer Vorschau-Skizze: Name und Farben, Bilder/Intro/Jingle, Anordnung, Sendungen. Zu jeder gewählten Datei sind **Quelle und Nutzungsrecht Pflicht**. Ein Studio gilt für alle Redaktionen; ändern darf es nur, wer in jeder Redaktion, deren Sendungen es nutzen, Studios verwalten darf (`anh_manage_studio`). Im Papierkorb liegende Studios fallen auf das Standardstudio zurück.

## Übergabe an die Renderer

`RenderJob.studio` enthält `id`, `background_color`, `accent_color`, `station_name`, `logo_mode` (`plugin`, `own`, `none`), `presenter_position`, `source_position`, `subtitle_position` und `media` (je Platz `attachment_id`, `source`, `rights`). Für OpenHands legt `Studio\RenderData::bundle()` Hintergrund und Logo neben `job.json` und nennt sie dort als `studio.background` bzw. `station.logo`.

Noch ohne Wirkung im Bild: Anordnung (`*_position`), Intro, Outro und Jingle (werden gespeichert und übergeben, vom Skriptpaket aber nicht gelesen). Der Renderer auf dem eigenen Server (Standbild) nutzt das Studio noch nicht.
