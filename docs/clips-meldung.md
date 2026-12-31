# Clip aus einer Meldung

Ein kurzer Clip zu **einer** Meldung, ohne Sendung und Folge: gesprochener KI-Hinweis, Kernsatz, Quelle und Einordnung, eingebrannte Untertitel, Quellen und die KI-Kennzeichnung im Bild. 9:16 (Vorgabe) oder 16:9, Zieldauer 15 Sekunden (10 bis 20, der Hinweis zählt mit). Erzeugt und freigegeben wird an der Meldung im Redaktionsbereich („Clip zu dieser Meldung“); mit den Clips einer Folge hat er nichts zu tun.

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

## Freigabe und Veröffentlichung

Ohne Freigabe sieht den Clip nur die Redaktion; für Besucher ist auch die Datei nicht abrufbar. Freigeben und zurückziehen darf, wer Folgen freigeben darf (`anh_approve_episodes`) und im Ressort veröffentlichen darf. Freigegeben wird genau das angesehene Video; die Meldung braucht einen Beitrag.

- **Beitrag:** Der Clip wird mit KI-Kennzeichnung und Quellen unter dem Text ausgegeben (Filter `the_content`), der gespeicherte Beitrag bleibt unverändert. Er erscheint erst, wenn der Beitrag veröffentlicht ist.
- **Kanäle:** nur die angehakten, über die vorhandenen Versandwege (Mastodon, Bluesky, YouTube, Telegram). Gesendet wird im Hintergrund (`anh_clip_send`). Ein Fehlschlag wird nicht von selbst wiederholt. Ist unklar, ob ein Post angekommen ist, wird er nicht noch einmal gesendet.
- **Zurückziehen:** Der Clip verschwindet aus dem Beitrag, Posts werden gelöscht, soweit der Kanal das kann; sonst zeigt die Meldung, was von Hand zu löschen ist.

## Nach der Korrektur einer Meldung

Ändern sich Text, Einordnung, Belege oder Quellen der Meldung, ist ein fertiger Clip als **veraltet** markiert, und ein geschriebener Text muss neu geschrieben werden. Ein veralteter Clip ist sofort nicht mehr öffentlich, und seine Posts werden wie beim Zurückziehen gelöscht. Dasselbe gilt, wenn der Beitrag nicht mehr veröffentlicht ist.

## Technik

- Datensatz je Redaktion und Meldung in der Option `anh_clip_{redaktion}_{meldung}`, Vorgaben in `anh_clip_settings_{redaktion}`. Aufträge vom Typ `clip`, Hintergrundlauf `anh_clip`.
- Fertige Dateien liegen geschützt in `uploads/anh-meldungsclips` (Filter `anh_meldung_clips_dir`), nicht in der Mediathek, und sind nur über REST mit Anmeldung abrufbar. Aufräumen entfernt Clips gelöschter Redaktionen und Meldungen, die Deinstallation alle.
- REST unter `autonewshost/v1`: `GET/POST /redaktion/{newsroom}/clip`, `GET /redaktion/{newsroom}/meldungen/{id}/clip`, `POST …/clip/text`, `…/clip/sprechtext`, `…/clip/bestellen`, `GET …/clip/datei`, `…/clip/untertitel`.
- Für Freigebende: `POST …/meldungen/{id}/clip/freigeben` (`video`, `channels`) und `…/clip/zuruecknehmen`. Öffentlich, aber nur bei freigegebenem, aktuellem Clip mit veröffentlichtem Beitrag: `GET /meldungsclip/{newsroom}/{id}/video` und `…/untertitel`.
- Der Beitrag trägt das Meta `_anh_clip` (`redaktion:meldung`), jeder Kanal-Post steht in der Option `anh_clip_post_{redaktion}_{meldung}_{kanal}`.
