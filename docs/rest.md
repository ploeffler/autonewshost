# REST-Schnittstelle des Redaktionssystems

Unter `/wp-json/autonewshost/v1` liegen die Wege, über die die Seiten im Frontend lesen und speichern. Prüfung und Speicherung stecken in Fachklassen; im WordPress-Backend steht nur noch, was die ganze Website betrifft ([backend.md](backend.md)). Die Wege des Nachrichtenteils unter `newsdesk/` stehen in [newsdesk/api.md](newsdesk/api.md).

## Grundregeln

- **Anmeldung:** nur für angemeldete Personen. Mit der WordPress-Anmeldung im Browser gehört der Kopf `X-WP-Nonce` dazu (Aktion `wp_rest`). Dienstkonten haben keinen Zugang.
- **Rechte:** Jeder Weg verlangt das Recht aus der Liste in mindestens einer Redaktion. Danach prüft die Fachklasse die Redaktion des Gegenstands. Listen enthalten nur, was die Person sehen darf.
- **Redaktionsübergreifend** sind Zeitpläne, Studios und Schwerpunkte. Zeitpläne und Studios ändert nur, wer das Recht in jeder Redaktion hat, deren Sendungen sie benutzen; fremde Sendungen erscheinen nur als Zahl (`other_shows`). `/auswertung/berechnen` gilt für die ganze Website und ist Administratoren vorbehalten.
- **Listen:** `page`, `per_page` (Vorgabe 20, höchstens 100); Gesamtzahl in `X-WP-Total` und `X-WP-TotalPages`. Die Filter stehen am Kopf der jeweiligen Methode in `src/Rest/`.
- **Ändern:** `POST` auf einen vorhandenen Gegenstand ändert nur die gesendeten Felder.
- **Bild hochladen:** `mitarbeiter/{id}/bild` nimmt die Datei als Formularfeld `file` (JPEG, PNG oder WebP) und hängt sie an die Bilder des Mitarbeiters an. Das Recht für die Mediathek ist dafür nicht nötig.
- **Quellen verschieben:** `ids` oder `filter` mit denselben Filtern wie die Liste der Quellen. Ein unbekannter Filter wird abgelehnt.
- **Quellen exportieren:** immer eine Redaktion (`newsroom`), `format` ist `json` oder `opml`, dazu die Filter der Liste. Die Antwort enthält Dateiname (`name`), Inhalt (`content`), die Zahl der Quellen (`sources`) und die Zahl der Quellen, aus deren Adressen Zugangsdaten entfernt wurden (`cleaned`). `/redaktion/quellen/import` liest beide Formate.
- **Meldung erneut prüfen:** Es gelten die Grenzen des Laufs. Ist eine erreicht oder läuft schon eine Prüfung, kommt 409, und die Meldung bleibt unverändert. Verbindung, Modell und Limit nennt keine Antwort. Für Administratoren enthält `GET` in `errors_url` die Adresse der Fehlertexte im Backend, sonst ist das Feld leer.
- **Bild erzeugen:** `GET` nennt die Gründe, warum es noch kein eigenes Bild gibt. `POST` mit `overrule` übergeht die Gründe, die `overridable` sind.
- **Schwerpunkte mit KI:** Jeder dieser Wege nennt genau eine Redaktion (`newsroom`), und das Recht muss in dieser Redaktion bestehen. Grundlage sind nur ihre Beiträge; der Schwerpunkt selbst gilt für die ganze Website. `ki` liefert den Stand von Vorschlägen, Zuordnung und Beschreibungen, und jede Änderung antwortet mit diesem Stand.
  - `vorschlaege/{key}`: `action` ist `accept` oder `reject`. `beitraege/{id}` (Nummer des Beitrags): `topic` und `action` (`confirm`, `reject`).
  - `{id}/zuordnung`: `from`, `to` (JJJJ-MM-TT oder leer) und `limit` (1 bis 1000). `GET` ist die Vorschau; `cost_usd` ist `null`, wenn der Preis nicht bekannt ist. `zuordnung` steuert den eigenen Lauf mit `action` (`cancel`, `resume`).
  - `schalter`: `proposals` (Vorschläge für neue Schwerpunkte, je Redaktion) und `descriptions` (automatische Beschreibungen, ganze Website), jeweils `true` oder `false`. Ein fehlendes Feld bleibt, wie es ist.
  - Je Website läuft höchstens eine Zuordnung und ein Lauf für Beschreibungen, sonst kommt 409. Andere Redaktionen sehen nur den Stand `elsewhere`. Ist die KI nicht bereit, kommt 503.
- **Entscheidungen zu Folgen** nennen in `hash` die Fassung des Sprechtexts; ist er inzwischen anders, kommt 409.
- **Auswertung:** Ohne Filter `newsroom` bekommen Administratoren die ganze Website, auch was keiner Redaktion gehört (`site` ist dann `true`), alle anderen die Summe ihrer Redaktionen. Eine Meldung aus Quellen mehrerer Redaktionen zählt in jeder. Zahlen je Verbindung, Anbieter oder Modell gibt es nur im WordPress-Adminbereich. Die Wege auf `/csv` antworten mit `name` und `csv` (Inhalt der Datei) und nehmen dieselben Filter wie die Liste. `/auswertung/quellen` fasst mit `group=domain` die Quellen einer Domain zu einer Zeile zusammen (einzeln in `sources`); die Datei hat immer eine Zeile je Quelle.
- **Sprechtext ändern:** `hash`, `segment` (Stelle ab 0) und `text`. Nur vor der Freigabe; jede Änderung ist eine neue Fassung, die ein Mensch freigibt. Die Sätze in `fixed` (KI-Kennzeichnung, Quellen und Bewertung) müssen bleiben, sonst kommt 400. Namen und Zahlen ohne Beleg nennt danach die Regel `guard`.
- **Versand:** `id` und `action` (`retry`, bei Social auch `release` mit `digest`, `reject`, `withdraw`). Ist `unclear` gesetzt, verlangt `retry` zusätzlich `confirmed`, sonst kommt 409.
- **Beträge** aus der Auswertung sind Millionstel der Währung (`cost_micro`), Zeiten sind Unix-Zeiten.

| Status | Bedeutung |
|---|---|
| 400 | Eingabe falsch; `data.errors` enthält die Meldungen einzeln |
| 401 | nicht angemeldet |
| 403 | Recht fehlt oder fremde Redaktion |
| 404 | gibt es nicht |
| 409 | Stand hat sich geändert, Adresse vergeben oder schon erledigt |
| 503 | Nachrichtenteil ruht, oder die KI ist nicht bereit bzw. hat nicht geantwortet |

## Alle Wege

| Methode | Weg | Recht |
|---|---|---|
| `GET` | `/heute` | `anh_view` |
| `GET` | `/meldungen` | `anh_view` |
| `GET` | `/meldungen/{id}` | `anh_view` |
| `POST` | `/meldungen/{id}/aussagen/{key}` | `anh_review_scripts` |
| `GET` | `/meldungen/{id}/pruefung` | `anh_view` |
| `POST` | `/meldungen/{id}/pruefung` | `anh_review_scripts` |
| `GET` | `/meldungen/{id}/bild` | `anh_manage_media` |
| `POST` | `/meldungen/{id}/bild` | `anh_manage_media` |
| `POST` | `/meldungen/{id}/freigabe` | `anh_approve_episodes` |
| `POST` | `/meldungen/{id}/eilmeldung` | `anh_trigger_breaking` |
| `GET` | `/meldungen/schwerpunkte` | `anh_view` |
| `GET` | `/meldungen/schwerpunkte/{id}` | `anh_view` |
| `POST` | `/meldungen/schwerpunkte` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/{id}` | `anh_manage_newsrooms` |
| `DELETE` | `/meldungen/schwerpunkte/{id}` | `anh_manage_newsrooms` |
| `GET` | `/meldungen/schwerpunkte/ki` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/vorschlaege` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/vorschlaege/{key}` | `anh_manage_newsrooms` |
| `GET` | `/meldungen/schwerpunkte/beitraege` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/beitraege/{id}` | `anh_manage_newsrooms` |
| `GET` | `/meldungen/schwerpunkte/{id}/zuordnung` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/{id}/zuordnung` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/zuordnung` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/beschreibungen` | `anh_manage_newsrooms` |
| `POST` | `/meldungen/schwerpunkte/schalter` | `anh_manage_newsrooms` |
| `GET` | `/sendungen` | `anh_view` |
| `GET` | `/sendungen/{id}` | `anh_view` |
| `POST` | `/sendungen` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/status` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/moderation` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/freigaberegeln` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/grenzen` | `anh_view_costs` |
| `POST` | `/sendungen/{id}/zeitplan` | `anh_manage_schedule` |
| `POST` | `/sendungen/{id}/studio` | `anh_manage_studio` |
| `POST` | `/sendungen/{id}/folge` | `anh_run_jobs` |
| `GET` | `/sendungen/zeitplaene` | `anh_view` |
| `GET` | `/sendungen/zeitplaene/{id}` | `anh_view` |
| `POST` | `/sendungen/zeitplaene` | `anh_manage_schedule` |
| `POST` | `/sendungen/zeitplaene/{id}` | `anh_manage_schedule` |
| `GET` | `/sendungen/studios` | `anh_view` |
| `GET` | `/sendungen/studios/{id}` | `anh_view` |
| `POST` | `/sendungen/studios` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}` | `anh_manage_studio` |
| `DELETE` | `/sendungen/studios/{id}` | `anh_manage_studio` |
| `GET` | `/sendungen/folgen` | `anh_view` |
| `GET` | `/sendungen/folgen/{id}` | `anh_view` |
| `POST` | `/sendungen/folgen/{id}/freigeben` | `anh_approve_episodes` |
| `POST` | `/sendungen/folgen/{id}/ablehnen` | `anh_approve_episodes` |
| `POST` | `/sendungen/folgen/{id}/zuruecknehmen` | `anh_approve_episodes` |
| `DELETE` | `/sendungen/folgen/{id}` | `anh_delete_episodes` |
| `POST` | `/sendungen/folgen/{id}/sprechtext` | `anh_edit_scripts` |
| `GET` | `/sendungen/folgen/{id}/versand` | `anh_manage_distribution` |
| `POST` | `/sendungen/folgen/{id}/versand` | `anh_manage_distribution` |
| `GET` | `/sendungen/folgen/{id}/reels` | `anh_view` |
| `POST` | `/sendungen/folgen/{id}/reels` | `anh_manage_media` |
| `GET` | `/redaktion` | `anh_view` |
| `GET` | `/redaktion/auswahl` | `anh_view` |
| `GET` | `/redaktion/{id}` | `anh_view` |
| `POST` | `/redaktion` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}` | `anh_manage_newsrooms` |
| `DELETE` | `/redaktion/{id}` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/status` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/freigaberegeln` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/{id}/personen` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/personen` | `anh_manage_newsrooms` |
| `DELETE` | `/redaktion/{id}/personen/{user}` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/mitarbeiter` | `anh_view` |
| `POST` | `/redaktion/mitarbeiter` | `anh_manage_staff` |
| `GET` | `/redaktion/mitarbeiter/{id}` | `anh_view` |
| `POST` | `/redaktion/mitarbeiter/{id}` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/status` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/aussehen` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/bild` | `anh_manage_staff` |
| `GET` | `/redaktion/quellen` | `anh_view` |
| `GET` | `/redaktion/quellen/auswahl` | `anh_view` |
| `GET` | `/redaktion/quellen/export` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/quellen/{id}` | `anh_view` |
| `POST` | `/redaktion/quellen` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/quellen/{id}` | `anh_manage_newsrooms` |
| `DELETE` | `/redaktion/quellen/{id}` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/quellen/{id}/abrufen` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/quellen/vorschau` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/quellen/import` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/quellen/pakete` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/quellen/pakete` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/quellen/verschieben` | `anh_manage_newsrooms` |
| `GET` | `/auswertung/kosten` | `anh_view_costs` |
| `GET` | `/auswertung/folgen` | `anh_view_costs` |
| `GET` | `/auswertung/betrieb` | `anh_view_costs` |
| `GET` | `/auswertung/folgen/csv` | `anh_view_costs` |
| `GET` | `/auswertung/quellen` | `anh_view_costs` |
| `GET` | `/auswertung/quellen/csv` | `anh_view_costs` |
| `GET` | `/auswertung/quellen/{id}` | `anh_view_costs` |
| `GET` | `/auswertung/eilmeldungen` | `anh_view_costs` |
| `GET` | `/auswertung/bestaetigung` | `anh_view_costs` |
| `GET` | `/auswertung/abdeckung` | `anh_view_costs` |
| `GET` | `/auswertung/verteilung` | `anh_view_costs` |
| `GET` | `/auswertung/bewertungen` | `anh_view_costs` |
| `GET` | `/auswertung/bilder` | `anh_view_costs` |
| `GET` | `/auswertung/zuverlaessigkeit` | `anh_view_costs` |
| `POST` | `/auswertung/berechnen` | `anh_view_costs` |
| `GET` | `/einrichtung` | Administrator |
| `POST` | `/einrichtung/lauf` | Administrator |
| `POST` | `/einrichtung/ende` | Administrator |
