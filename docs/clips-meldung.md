# Clip aus einer Meldung

Ein kurzer Clip zu **einer** Meldung, ohne Sendung und Folge: gesprochener KI-Hinweis, Kernsatz, Quelle und Einordnung, eingebrannte Untertitel, Quellen und die KI-Kennzeichnung im Bild. 9:16 (Vorgabe) oder 16:9, Zieldauer 15 Sekunden (10 bis 20, der Hinweis zählt mit). Veröffentlicht wird hier nichts.

## Wann ein Clip möglich ist

Die Meldung ist geprüft und nicht zurückgehalten, ihre Einordnung lässt sich in der Sprache der Redaktion sagen, und die Redaktion hat eine eigene Tagesgrenze in US-Dollar gesetzt. Ohne Grenze ist gesperrt; der Grund wird angezeigt. Ansehen darf, wer die Redaktion sieht (`anh_view`); Text, Preis und Bestellung brauchen `anh_manage_media`, die Vorgaben der Redaktion `anh_manage_newsrooms`.

## Ablauf

1. **Text schreiben:** Die KI schreibt den Kernsatz nur aus der Meldung; Hinweis, Quelle und Einordnung setzt das Plugin dazu. Passt die Antwort nicht zur Meldung, wird die Zusammenfassung oder die Überschrift genommen.
2. **Ändern:** Nur der Kernsatz ist änderbar. Er wird erneut gegen die Meldung geprüft; unbelegte Zahlen und Namen werden abgelehnt. Person, Studio, Format und Länge sind wählbar (Vorgabe je Redaktion).
3. **Preis:** Das Angebot nennt Weg, erwarteten und höchsten Preis.
4. **Bestellen:** Nur mit der Nummer des angezeigten Angebots. Ein Doppelklick bestellt nichts doppelt; dasselbe Angebot wird erst auf ausdrücklichen Wunsch (`again`) ein zweites Mal bestellt.

## Wege

- **Avatar-Dienst**, wenn er eingerichtet ist, die Person ein Bild und eine Stimme hat und FFmpeg da ist. Bild: das Startbild der Person aus einer Sendung der Redaktion mit dem gewählten Studio im Format des Clips, sonst ihr eigenes Bild. Kosten zählen für die Redaktion, die Tagesgrenze des Dienstes und die fal-Verbindung. Der Clip kostet nie mehr als der bestätigte Höchstpreis.
- Sonst **OpenHands** mit dem Render-Skriptpaket. Dafür nennt niemand einen Preis; es gelten die Grenzen der Verbindung. Unter 15 Sekunden füllt das Skript bei 9:16 mit Stille auf.

Ein gescheiterter Clip wird nie von selbst neu bezahlt. Ist unklar, ob eine bezahlte Bestellung angekommen ist, zählt sie als bezahlt und wird nicht wiederholt.

## Nach der Korrektur einer Meldung

Ändern sich Text, Einordnung, Belege oder Quellen der Meldung, ist ein fertiger Clip als **veraltet** markiert, und ein geschriebener Text muss neu geschrieben werden.

## Technik

- Datensatz je Redaktion und Meldung in der Option `anh_clip_{redaktion}_{meldung}`, Vorgaben in `anh_clip_settings_{redaktion}`. Aufträge vom Typ `clip`, Hintergrundlauf `anh_clip`.
- Fertige Dateien liegen geschützt in `uploads/anh-meldungsclips` (Filter `anh_meldung_clips_dir`), nicht in der Mediathek, und sind nur über REST mit Anmeldung abrufbar. Aufräumen entfernt Clips gelöschter Redaktionen und Meldungen, die Deinstallation alle.
- REST unter `autonewshost/v1`: `GET/POST /redaktion/{newsroom}/clip`, `GET /redaktion/{newsroom}/meldungen/{id}/clip`, `POST …/clip/text`, `…/clip/sprechtext`, `…/clip/bestellen`, `GET …/clip/datei`, `…/clip/untertitel`.
- Für die Freigabe (Folgezeile): `Autonewshost\Clip\Actions::file( $newsroom, $event, Files::VIDEO )` liefert das Video, `Actions::outdated()` sagt, ob es veraltet ist.
