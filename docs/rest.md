# REST-Schnittstelle des Redaktionssystems

Unter `/wp-json/autonewshost/v1` liegen die Wege, über die die Seiten im Frontend lesen und speichern. Prüfung und Speicherung stecken in Fachklassen; im WordPress-Backend steht nur noch, was die ganze Website betrifft ([backend.md](backend.md)). Die Wege des Nachrichtenteils unter `newsdesk/` stehen in [newsdesk/api.md](newsdesk/api.md).

## Grundregeln

- **Anmeldung:** nur für angemeldete Personen, mit den Ausnahmen unter [Ohne Anmeldung](#ohne-anmeldung). Mit der WordPress-Anmeldung im Browser gehört der Kopf `X-WP-Nonce` dazu (Aktion `wp_rest`). Dienstkonten haben keinen Zugang.
- **Rechte:** Jeder Weg verlangt das Recht aus der Liste in mindestens einer Redaktion. Danach prüft die Fachklasse die Redaktion des Gegenstands. Listen enthalten nur, was die Person sehen darf.
- **Redaktionsübergreifend** sind Zeitpläne, Studios und Schwerpunkte. Zeitpläne und Studios ändert nur, wer das Recht in jeder Redaktion hat, deren Sendungen sie benutzen; fremde Sendungen erscheinen nur als Zahl (`other_shows`). `/auswertung/berechnen` gilt für die ganze Website und ist Administratoren vorbehalten.
- **Listen:** `page`, `per_page` (Vorgabe 20, höchstens 100); Gesamtzahl in `X-WP-Total` und `X-WP-TotalPages`. Die Filter stehen am Kopf der jeweiligen Methode in `src/Rest/`.
- **Ändern:** `POST` auf einen vorhandenen Gegenstand ändert nur die gesendeten Felder.
- **Bild hochladen:** `mitarbeiter/{id}/bild` nimmt die Datei als Formularfeld `file` (JPEG, PNG oder WebP) und hängt sie an die Bilder des Mitarbeiters an. Das Recht für die Mediathek ist dafür nicht nötig.
- **Bilder gemeinsam importieren:** `/bilder/import` nimmt bis zu 40 Bilder (JPEG, PNG, WebP, zusammen höchstens 100 MB) oder ein ZIP mit denselben Bildern, prüft sie und ordnet sie über feste Dateinamen einem Platz zu (`desk.png`, `desk-2.jpg` und `12-desk-quer.webp` fragen alle den Platz `desk`). `group` ist `studio` oder `person`, `source` und `rights` gelten für alle Bilder, jedes darf eigene tragen. Das Token gehört der Person, die den Import begonnen hat. `/zuordnen` setzt Plätze von Hand, `/uebernehmen` prüft jedes Bild noch einmal so wie einen einzelnen Upload und legt es in der Mediathek ab, `/verwerfen` räumt den Zwischenspeicher. Was nicht geprüft ist, ist nicht zugeordnet.
- **Schreibmodell:** `redaktion/mitarbeiter/{id}/schreiben` und `sendungen/{id}/schreiben` nennen die Wahl der Redaktion bzw. der Sendung, die Wahl der Redaktion, die ohne eigene gilt, und die Modelle aller eingeschalteten Verbindungen (`refresh=1` liest die Listen neu statt aus dem Tageszwischenspeicher). `POST` mit `model` setzt die Wahl, ein leeres `model` nimmt sie zurück; dann gilt wieder die Wahl der Redaktion bzw. der Seite „Verbindungen“.
- **Flächen im Studiobild:** `sendungen/studios/flaechen` nennt mit `studio` (0 für das Standardstudio) und `show` die gespeicherten Plätze (`positions`), Farben, Bilder, die Sendungen des Studios und die Flächen beider Formate (`formats.landscape`, `formats.portrait`) samt Maßtabelle (`frames`). Nur lesend; gespeichert wird wie bisher über `sendungen/studios/{id}`.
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
| 410 | die Einladung gilt nicht mehr; `data.state` nennt den Grund |
| 429 | zu viele Telegram-Tests, Kanalsuchen oder Versuche bei einer Einladung |
| 503 | Nachrichtenteil ruht, die KI bzw. fal ist nicht bereit oder hat nicht geantwortet, oder eine E-Mail ließ sich nicht senden |

## Alle Wege

„Administrator“ heißt: WordPress-Recht `manage_options`. Was die Felder bedeuten, steht unter [Felder je Bereich](#felder-je-bereich).

| Methode | Weg | Recht |
|---|---|---|
| `GET` | `/heute` | `anh_view` |
| `GET` | `/meldungen` | `anh_view` |
| `GET` | `/meldungen/{id}` | `anh_view` |
| `POST` | `/meldungen/{id}/aussagen/{key}` | `anh_review_scripts` |
| `GET` | `/meldungen/{id}/pruefung` | `anh_view` |
| `POST` | `/meldungen/{id}/pruefung` | `anh_review_scripts` |
| `POST` | `/meldungen/{id}/gegenrecherche` | `anh_counter_research` |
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
| `GET` | `/meldungen/folgen/{id}` | `anh_view` |
| `GET` | `/meldungen/folgen/{id}/meldungen` | `anh_view` |
| `GET` | `/sendungen` | `anh_view` |
| `GET` | `/sendungen/formate` | `anh_view` |
| `GET` | `/sendungen/schwerpunkte` | `anh_view` |
| `GET` | `/sendungen/stile` | `anh_view` |
| `GET` | `/sendungen/{id}` | `anh_view` |
| `POST` | `/sendungen` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}` | `anh_manage_shows` |
| `GET` | `/sendungen/{id}/schreiben` | `anh_view` |
| `POST` | `/sendungen/{id}/schreiben` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/status` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/moderation` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/eilmeldung` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/videos` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/freigaberegeln` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/grenzen` | `anh_view_costs` |
| `POST` | `/sendungen/{id}/zeitplan` | `anh_manage_schedule` |
| `POST` | `/sendungen/{id}/studio` | `anh_manage_studio` |
| `POST` | `/sendungen/{id}/telegram` | `anh_manage_distribution` |
| `POST` | `/sendungen/{id}/telegram/test` | `anh_manage_distribution` |
| `DELETE` | `/sendungen/{id}/telegram/test` | `anh_manage_distribution` |
| `POST` | `/sendungen/{id}/telegram/chats` | `anh_manage_distribution` |
| `POST` | `/sendungen/{id}/folge` | `anh_run_jobs` |
| `GET` | `/sendungen/{id}/medien` | `anh_view` |
| `POST` | `/sendungen/{id}/medien` | `anh_manage_shows` |
| `POST` | `/sendungen/{id}/modelle` | `anh_manage_shows` |
| `GET` | `/wetter/{id}` | `anh_view` |
| `POST` | `/wetter/{id}` | `anh_manage_shows` |
| `GET` | `/wetter/{id}/vorschau` | `anh_view` |
| `GET` | `/sprueche/{id}` | `anh_view` |
| `POST` | `/sprueche/{id}` | `anh_manage_shows` |
| `GET` | `/sprueche/{id}/vorrat` | `anh_view` |
| `POST` | `/sprueche/{id}/import` | `anh_manage_shows` |
| `POST` | `/sprueche/sammlung/{id}` | `anh_manage_shows` |
| `GET` | `/heute-vor/{id}` | `anh_view` |
| `POST` | `/heute-vor/{id}` | `anh_manage_shows` |
| `GET` | `/heute-vor/{id}/vorrat` | `anh_view` |
| `POST` | `/heute-vor/{id}/tag` | `anh_manage_shows` |
| `POST` | `/heute-vor/ereignis/{id}` | `anh_manage_shows` |
| `GET` | `/sendungen/zeitplaene` | `anh_view` |
| `GET` | `/sendungen/zeitplaene/{id}` | `anh_view` |
| `POST` | `/sendungen/zeitplaene` | `anh_manage_schedule` |
| `POST` | `/sendungen/zeitplaene/{id}` | `anh_manage_schedule` |
| `GET` | `/sendungen/studios` | `anh_view` |
| `GET` | `/sendungen/studios/{id}` | `anh_view` |
| `POST` | `/sendungen/studios` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}` | `anh_manage_studio` |
| `DELETE` | `/sendungen/studios/{id}` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/dateien` | `anh_manage_studio` |
| `GET` | `/sendungen/studios/{id}/szenen` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}/szenen/preis` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}/szenen/bilder` | `anh_manage_studio` |
| `GET` | `/sendungen/studios/{id}/szenen/bilder/{job}` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}/szenen/bilder/{job}` | `anh_manage_studio` |
| `GET` | `/sendungen/studios/{id}/szenen/vorhanden` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}/szenen/wahl` | `anh_manage_studio` |
| `GET` | `/sendungen/studios/{id}/ablage` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}/ablage` | `anh_manage_studio` |
| `POST` | `/sendungen/studios/{id}/ablage/{entry}` | `anh_manage_studio` |
| `GET` | `/sendungen/folgen` | `anh_view` |
| `GET` | `/sendungen/folgen/{id}` | `anh_view` |
| `POST` | `/sendungen/folgen/{id}/freigeben` | `anh_approve_episodes` |
| `POST` | `/sendungen/folgen/{id}/ablehnen` | `anh_approve_episodes` |
| `POST` | `/sendungen/folgen/{id}/zuruecknehmen` | `anh_approve_episodes` |
| `POST` | `/sendungen/folgen/{id}/video-neu` | `anh_approve_episodes` |
| `DELETE` | `/sendungen/folgen/{id}` | `anh_delete_episodes` |
| `POST` | `/sendungen/folgen/{id}/sprechtext` | `anh_edit_scripts` |
| `POST` | `/sendungen/folgen/{id}/gegenpositionen` | `anh_edit_scripts` |
| `POST` | `/sendungen/folgen/{id}/videos` | `anh_edit_scripts` |
| `GET` | `/sendungen/folgen/{id}/versand` | `anh_manage_distribution` |
| `POST` | `/sendungen/folgen/{id}/versand` | `anh_manage_distribution` |
| `GET` | `/sendungen/folgen/{id}/reels` | `anh_view` |
| `POST` | `/sendungen/folgen/{id}/reels` | `anh_manage_media` |
| `GET` | `/startbilder` | `anh_manage_shows` |
| `GET` | `/startbilder/{id}` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}/preis` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}/bilder` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}/bilder/{cell}` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}/bilder/{cell}/vorschau` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}/bilder/{cell}/datei` | `anh_manage_shows` |
| `GET` | `/startbilder/{id}/vorhanden` | `anh_manage_shows` |
| `POST` | `/startbilder/{id}/bilder/{cell}/wahl` | `anh_manage_shows` |
| `POST` | `/startbilder/folgen/{id}` | `anh_approve_episodes` |
| `GET` | `/sendungen/studios/flaechen` | `anh_view` |
| `POST` | `/bilder/import` | `anh_manage_media` |
| `POST` | `/bilder/import/{token}/zuordnen` | `anh_manage_media` |
| `POST` | `/bilder/import/{token}/uebernehmen` | `anh_manage_media` |
| `POST` | `/bilder/import/{token}/verwerfen` | `anh_manage_media` |
| `GET` | `/videos` | `anh_view` |
| `POST` | `/videos` | `anh_manage_studio` |
| `GET` | `/videos/{id}` | `anh_view` |
| `POST` | `/videos/{id}` | `anh_manage_studio` |
| `DELETE` | `/videos/{id}` | `anh_manage_studio` |
| `POST` | `/videos/{id}/fassungen` | `anh_manage_studio` |
| `POST` | `/videos/{id}/freigabe` | `anh_approve_episodes` |
| `GET` | `/videos/{id}/fassungen/{version}/datei` | `anh_view` |
| `GET` | `/videos/{id}/fassungen/{version}/untertitel` | `anh_view` |
| `GET` | `/clips/{id}` | `anh_view` |
| `POST` | `/clips/{id}/{clip}` | `anh_approve_episodes` |
| `GET` | `/clips/{id}/{clip}/frames` | `anh_view` |
| `GET` | `/redaktion` | `anh_view` |
| `GET` | `/redaktion/auswahl` | `anh_view` |
| `GET` | `/redaktion/{id}` | `anh_view` |
| `POST` | `/redaktion` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}` | `anh_manage_newsrooms` |
| `DELETE` | `/redaktion/{id}` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/status` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/{id}/gegenrecherche` | `anh_view` |
| `POST` | `/redaktion/{id}/gegenrecherche` | `anh_manage_newsrooms` |
| `GET` | `/spezialredakteure` | `anh_view` |
| `POST` | `/spezialredakteure` | `anh_manage_staff` |
| `GET` | `/spezialredakteure/logiken` | `anh_view` |
| `GET` | `/spezialredakteure/{id}` | `anh_view` |
| `POST` | `/spezialredakteure/{id}` | `anh_manage_staff` |
| `GET` | `/partner` | `anh_view` |
| `POST` | `/partner` | `anh_manage_staff` |
| `GET` | `/partner/quellen` | `anh_view` |
| `GET` | `/partner/{id}` | `anh_view` |
| `POST` | `/partner/{id}` | `anh_manage_staff` |
| `POST` | `/partner/{id}/quellen` | `anh_manage_staff` |
| `GET` | `/partner/eingang` | `anh_view` |
| `POST` | `/partner/eingang/{id}` | `anh_edit_scripts` |
| `GET` | `/redaktion/{id}/newsletter` | `anh_manage_newsletter` |
| `POST` | `/redaktion/{id}/newsletter` | `anh_manage_newsletter` |
| `POST` | `/redaktion/{id}/newsletter/{edition}/freigeben` | `anh_manage_newsletter` |
| `POST` | `/redaktion/{id}/newsletter/{edition}/verwerfen` | `anh_manage_newsletter` |
| `GET` | `/redaktion/{id}/clip` | `anh_view` |
| `POST` | `/redaktion/{id}/clip` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/{id}/meldungen/{story}/clip` | `anh_view` |
| `POST` | `/redaktion/{id}/meldungen/{story}/clip/text` | `anh_manage_media` |
| `POST` | `/redaktion/{id}/meldungen/{story}/clip/sprechtext` | `anh_manage_media` |
| `POST` | `/redaktion/{id}/meldungen/{story}/clip/bestellen` | `anh_manage_media` |
| `GET` | `/redaktion/{id}/meldungen/{story}/clip/datei` | `anh_view` |
| `GET` | `/redaktion/{id}/meldungen/{story}/clip/untertitel` | `anh_view` |
| `POST` | `/redaktion/{id}/meldungen/{story}/clip/freigeben` | `anh_approve_episodes` |
| `POST` | `/redaktion/{id}/meldungen/{story}/clip/zuruecknehmen` | `anh_approve_episodes` |
| `POST` | `/redaktion/{id}/freigaberegeln` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/{id}/ablage` | Administrator |
| `POST` | `/redaktion/{id}/ablage` | Administrator |
| `POST` | `/redaktion/{id}/telegram` | `anh_manage_distribution` |
| `POST` | `/redaktion/{id}/telegram/test` | `anh_manage_distribution` |
| `DELETE` | `/redaktion/{id}/telegram/test` | `anh_manage_distribution` |
| `POST` | `/redaktion/{id}/telegram/chats` | `anh_manage_distribution` |
| `POST` | `/telegram/test` | `anh_manage_settings` |
| `DELETE` | `/telegram/test` | `anh_manage_settings` |
| `POST` | `/telegram/chats` | `anh_manage_settings` |
| `GET` | `/redaktion/{id}/schreibhilfe` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/schreibhilfe/entwurf` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/schreibhilfe/vorschau` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/schreibhilfe/hoerprobe` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/{id}/personen` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/personen` | `anh_manage_newsrooms` |
| `DELETE` | `/redaktion/{id}/personen/{user}` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/rollenvergabe` | Administrator |
| `GET` | `/redaktion/{id}/einladungen` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/einladungen` | `anh_manage_newsrooms` |
| `POST` | `/redaktion/{id}/einladungen/{invitation}/senden` | `anh_manage_newsrooms` |
| `DELETE` | `/redaktion/{id}/einladungen/{invitation}` | `anh_manage_newsrooms` |
| `GET` | `/redaktion/mitarbeiter` | `anh_view` |
| `POST` | `/redaktion/mitarbeiter` | `anh_manage_staff` |
| `GET` | `/redaktion/mitarbeiter/{id}` | `anh_view` |
| `POST` | `/redaktion/mitarbeiter/{id}` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/status` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/aussehen` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/bild` | `anh_manage_staff` |
| `GET` | `/redaktion/mitarbeiter/{id}/schreiben` | `anh_view` |
| `POST` | `/redaktion/mitarbeiter/{id}/schreiben` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/figur` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/herkunft` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/ablage` | `anh_manage_staff` |
| `GET` | `/redaktion/mitarbeiter/{id}/stimme` | `anh_view` |
| `POST` | `/redaktion/mitarbeiter/{id}/stimme` | `anh_manage_settings` |
| `POST` | `/redaktion/mitarbeiter/{id}/stimme/ablage` | `anh_manage_settings` |
| `POST` | `/redaktion/mitarbeiter/{id}/stimme/einwilligung` | `anh_manage_staff` |
| `GET` | `/redaktion/mitarbeiter/{id}/stimme/auftraege` | Administrator |
| `POST` | `/redaktion/mitarbeiter/{id}/lora` | `anh_manage_staff` |
| `DELETE` | `/redaktion/mitarbeiter/{id}/lora` | `anh_manage_staff` |
| `GET` | `/redaktion/mitarbeiter/{id}/schreibhilfe` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/schreibhilfe/entwurf` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/schreibhilfe/vorschau` | `anh_manage_staff` |
| `POST` | `/redaktion/mitarbeiter/{id}/schreibhilfe/hoerprobe` | `anh_manage_staff` |
| `GET` | `/redaktion/anchor` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor` | `anh_manage_staff` |
| `GET` | `/redaktion/anchor/{draft}` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}` | `anh_manage_staff` |
| `DELETE` | `/redaktion/anchor/{draft}` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/preis` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/bilder` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/bilder/{job}` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/ausschnitt` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/hochladen` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/lora` | `anh_manage_staff` |
| `DELETE` | `/redaktion/anchor/{draft}/lora` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/hoerprobe` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/video` | `anh_manage_staff` |
| `GET` | `/redaktion/anchor/{draft}/video` | `anh_manage_staff` |
| `POST` | `/redaktion/anchor/{draft}/uebernehmen` | `anh_manage_staff` |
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
| `GET` | `/fal` | Administrator |
| `GET` | `/fal/figuren` | Administrator |
| `GET` | `/fal/figuren/{id}` | Administrator |
| `POST` | `/fal/figuren/{id}` | Administrator |
| `GET` | `/fal/redaktionen/{id}/figuren` | Administrator |
| `GET` | `/fal/redaktionen/{id}/sammlung` | Administrator |
| `GET` | `/fal/sammlungen` | Administrator |
| `GET` | `/fal/sammlungen/{id}` | Administrator |
| `POST` | `/fal/sammlungen/{id}` | Administrator |
| `POST` | `/fal/studios/{studio}` | Administrator |
| `POST` | `/fal/grenzen` | Administrator |
| `POST` | `/fal/preis` | Administrator |
| `POST` | `/fal/bilder` | Administrator |
| `GET` | `/fal/bilder/{job}` | Administrator |
| `POST` | `/fal/bilder/{job}` | Administrator |
| `POST` | `/fal/bibliothek/{studio}` | `anh_manage_studio` |
| `POST` | `/fal/bibliothek/{studio}/{entry}` | `anh_manage_studio` |
| `GET` | `/kanaele/{id}` | `anh_manage_distribution` |
| `POST` | `/kanaele/{id}/{channel}` | `anh_manage_distribution` |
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
| `GET` | `/einrichtung/video` | Administrator |
| `POST` | `/einrichtung/ki` | Administrator |
| `POST` | `/einrichtung/land` | Administrator |
| `POST` | `/einrichtung/stil` | Administrator |
| `POST` | `/einrichtung/lauf` | Administrator |
| `POST` | `/einrichtung/ende` | Administrator |

## Ohne Anmeldung

| Methode | Weg | Zugang |
|---|---|---|
| `GET` | `/public/sendungen` | öffentlich, nur lesend |
| `GET` | `/public/sendungen/{key}` | öffentlich, nur lesend |
| `GET` | `/oauth/client` | öffentlich, nur lesend |
| `GET`, `POST` | `/tick` | Schlüssel der Takt-Adresse als `key` |
| `POST` | `/job/{id}/result` | einmaliges Token des Render-Auftrags in der Kopfzeile `X-Anh-Token` |
| `POST` | `/einladung/ansehen` | Geheimnis des Einladungslinks als `secret` |
| `POST` | `/einladung/code` | wie oben |
| `POST` | `/einladung/annehmen` | wie oben |
| `GET` | `/meldungsclip/{newsroom}/{id}/video` | öffentlich, nur ein freigegebener, aktueller Clip |
| `GET` | `/meldungsclip/{newsroom}/{id}/untertitel` | wie oben |

- **`/public/sendungen`** liefert den Inhalt des Bausteins **Sendungen mit Wiedergabeliste**: `keys` (Kennungen der Einträge) und fertige HTML-Teile. Parameter: `newsroom`, `show`, `limit` (1 bis 50, Vorgabe 10), `reels` (Vorgabe `true`), `lang` und `locale`. `/public/sendungen/{key}` liefert `key`, `title` und `html` (Player) eines Eintrags; mit `uid` bekommen die Elemente eigene Kennungen. Es erscheint nur, was auch die Seite zeigt: veröffentlichte Folgen ohne Passwort und freigegebene Kurzvideos. Gibt es den Eintrag nicht mehr, kommt 404. Die Antwort darf kurz zwischengespeichert werden.
- **`/oauth/client`** ist die Anmeldedatei dieser Website für einen Anbieter, der statt einer Registrierung eine öffentliche Datei liest (ElevenLabs, siehe [datenschutz.md](datenschutz.md#externe-dienste)). Sie enthält nur die Adresse der Website, ihren Namen und die Rücksprungadresse; der Anmeldeserver liest sie ohne Konto. Sie ist die Kennung (`client_id`) und damit selbst die Adresse, die bei der Registrierung angegeben wird.
- **`/tick`** stößt fällige Aufträge an und antwortet mit `jobs` und `complete`. Höchstens ein Lauf alle 20 Sekunden, sonst 429.
- **`/job/{id}/result`** nimmt das Ergebnis eines Render-Auftrags als ZIP im Formularfeld `file` an.
- **`/einladung/…`** stehen hinter der Annahmeseite. Das Geheimnis gehört in den Inhalt der Anfrage, nie in die Adresse; siehe [Einladungen](#einladungen).
- **`/meldungsclip/{newsroom}/{id}/…`** liefern Video und Untertitel eines Clips an der Meldung, ohne Anmeldung, aber nur solange er freigegeben und aktuell ist. Sie antworten ohne Zwischenspeicher, damit eine Korrektur alle sofort erreicht, und nehmen `Range` für Teilstücke. Siehe [clips-meldung.md](clips-meldung.md).

## Felder je Bereich

Genannt ist, was sich nicht von selbst versteht. Beträge bei fal, Clips und Startbildern sind US-Dollar.

### Heute

- `newsroom` filtert auf eine Redaktion. `stories` ist `null`, solange der Nachrichtenteil ruht; `problems` und `tick` sind `null` ohne das Recht auf das Protokoll.
- `episodes`: `waiting`, `running` und `skipped`, das ist je Sendung die zuletzt ausgefallene Folge der letzten zwei Tage mit dem Grund in `why`.
- `problems[].needs` sagt, was einer wartenden Folge fehlt. `problems[].start` nennt fehlende Startbilder; `can.pictures` (Bilder nachholen, `anh_manage_shows`) und `can.portrait` (mit dem Porträt produzieren, `anh_approve_episodes`) sagen, was die Person tun darf. `problems[].videos` nennt eigene Videos, auf die eine Folge wartet: `id`, `title`, `reason`, `message`, `missing`; `refused` sagt, warum kein Weg der Produktion sie zeigen kann. `problems[].avatar` nennt, was dem Avatar-Dienst fehlt: `what` (`voice`, `picture`, `price`) und `name` der Person.
- `setup`: offene Schritte der Einrichtung (`ki`, `quellen`, `sendung`, `folge`), nur für Administratoren und nur, bis die Einrichtung beendet ist, sonst `null`.

### Meldungen

- `GET /meldungen/{id}`: `episodes` nennt die Folgen, in denen die Meldung vorkommt (`id`, `show`, `time`, `start` in Sekunden, `url`).
- `research` ist der Stand der Gegenrecherche oder `null`, solange keine Redaktion der Meldung sie eingeschaltet hat und nie nachgesehen wurde. Neu ist `detail`: welcher Dienst warum nicht geantwortet hat, und bei einer abgeschalteten Suche, ab wann sie wieder läuft. `reason` bleibt der kurze Grund.
- `/meldungen/folgen/{id}` beschreibt, was einer Folge zur Auswahl stand: `episode`, `counts` (`in`, `held`, `out`), `recorded`, `cut`, `gone`, `days`. `…/meldungen` listet die Meldungen mit `state`, `reason` und `detail`; Filter sind `state`, `media` (`several`, `single`) und `search`.
- `POST /meldungen/{id}/gegenrecherche` startet die Gegenrecherche von Hand und antwortet mit der Meldung wie `GET`. Sie braucht das Recht `anh_counter_research` in ihrer Redaktion, eine eingerichtete Suche und einen freien Platz im Tageslimit; sonst kommt 409, und die Meldung bleibt, wie sie ist.

### Gegenrecherche

- `GET /redaktion/{id}/gegenrecherche`: `enabled`, `drafts` (auch Entwürfe durchsuchen), `allow` und `block` (erlaubte und gesperrte Domains, je eine Liste), `daily_cost` (Grenze der Redaktion je Tag, in der Währung der Website), dazu `unavailable` (Grund, warum sie sich nicht einschalten lässt, leer wenn nicht), `total_daily_cost` und `currency` (Grenze der ganzen Website), `researcher` (`name`, `active` der virtuellen Person, die sucht, sonst `null`) und `can.edit`.
- `POST /redaktion/{id}/gegenrecherche` nimmt dieselben Felder; ein fehlendes bleibt, wie es ist. Antwort ist der neue Stand. Ohne Verbindung für die Suche und für Artikeltexte nennt `unavailable` den Grund.

### Newsletter

- `GET /redaktion/{id}/newsletter`: `settings` (`enabled`, `weekday` 1 bis 7, `time`, `language`, `max_stories`, `min_stories`, `virtual`, `plugin`, `list`, `send`), `languages` (mögliche Sprachen), `plugins` (gefragte Newsletter-Plugins mit `active`), `lists` (ihre Listen), `editions` (die letzten Ausgaben mit `handover`), `skipped` (Wochen ohne Ausgabe) und `feed` (Adresse des Feeds).
- `POST /redaktion/{id}/newsletter` nimmt dieselben Felder; ein fehlendes bleibt, wie es ist. Antwort ist der neue Stand.
- `POST …/newsletter/{edition}/freigeben` verlangt `version`, die Fassung, die gelesen wurde; ist sie nicht mehr die aktuelle, kommt 409. `…/verwerfen` braucht kein Feld. Beide antworten mit dem Stand der Redaktion. Siehe [newsletter.md](newsletter.md).

### Clip einer Meldung

- `GET /redaktion/{id}/clip`: Vorgaben der Redaktion für Clips: `person`, `studio`, `format`, `seconds`, `daily_usd`. `POST` nimmt dieselben Felder; ein fehlendes bleibt, wie es ist. Siehe [clips-meldung.md](clips-meldung.md).
- `GET /redaktion/{id}/meldungen/{story}/clip`: `locked` (Grund, warum nichts geht, leer wenn nicht), `defaults`, `choices` (`people`, `studios`, `formats`, `seconds`), `clip` (`text`, `length`, `too_long`, `stale_text`, `quote`, `video`, `release`, `posts`) oder `null`, `reels`, `post` (ob es einen Beitrag gibt), `channels` (mögliche Kanäle, nur mit dem Recht zum Freigeben), `settings` und `can` (`make`, `release`, `settings`).
- `…/clip/text` schreibt den Text neu und nennt den Preis dafür; Felder sind `person`, `studio`, `format` und `seconds`. `…/clip/sprechtext` nimmt einen geänderten Text (`core`) samt Wahl an und prüft ihn gegen die Meldung; Wörter und Zahlen ohne Beleg kommen als 400 zurück. `…/clip/bestellen` bestellt das gezeigte Angebot: `quote` (Kennung des Angebots) und `again` (noch einmal bestellen, obwohl es einen Clip dazu gibt oder er gescheitert ist). Alle drei antworten mit dem Fenster wie `GET`.
- `…/clip/datei` und `…/clip/untertitel` liefern Video und Untertitel mit Anmeldung; `…/clip/freigeben` nimmt `video` (Kennung der gesehenen Fassung) und `channels`, `…/clip/zuruecknehmen` nimmt den Clip aus dem Beitrag und von den Kanälen. Beide antworten mit dem Fenster.

### Sendungen

- `/sendungen/formate`: je Sendungstyp `id`, `label`, `duration` (Sekunden), `max_items`, `presenters` (`min`, `max`), `focus` (Schwerpunkt ist Pflicht), `focus_optional`, `roles` (Abschnitte je Meldung) und `positions` (wie viele belegte Positionen eine Meldung braucht). Siehe [sendungstypen.md](sendungstypen.md).
- `/sendungen/schwerpunkte`: `slug` und `name` der wählbaren Schwerpunkte. In der Sendung steht der gewählte in `focus`.
- `/sendungen/stile`: die 14 Darstellungsstile, je `id`, `name`, `image`, `alt` und `note`. `style` (Kennung, `own` oder leer) und `style_text` (nur bei `own`, höchstens 500 Zeichen) nehmen `POST /sendungen` und `POST /sendungen/{id}` an. Siehe [website-stil.md](website-stil.md#darstellungsstile-für-bilder-und-videos).
- `/sendungen/{id}/moderation`: `presenters`, `mode` und `count`, die Zahl der Personen je Folge. Passt sie nicht zum Sendungstyp, kommt 400. In der Sendung steht sie in `presenters.count`.
- `together` gilt bei zwei Moderationen: `alternate` (wie bisher abwechselnd), `ends` (zusammen bei Begrüßung und Schluss) oder `always` (durchgehend). Ohne Einstellung bleibt es bei `alternate`. Siehe [sendungstypen.md](sendungstypen.md).
- `announcement`, `announcement_opening` und `announcement_closing`: die Ansage des Senders vor und nach jeder Folge, ein- oder ausgeschaltet und ihre zwei Texte (je höchstens 300 Zeichen, leer heißt nichts an diesem Ende). Nur lesbar ist `station_voice`, der Name der Stimme, die die Ansage spricht; leer, wenn der Senderstil keine Stimme des Dienstes nennt oder kein Stimmendienst eingerichtet ist, dann spricht die Moderation.
- `makes` sagt, womit die Sendung arbeitet: `texts` (die Dienste für Sprechtexte), `video` (der Renderweg, der jetzt zur Verfügung steht, leer wenn keiner) und `settings` (Adresse der Verbindungen, nur mit dem Recht auf Einstellungen).
- `commentary_section` schaltet den Abschnitt „Analyse oder Kommentar“ ein; er ist ab Werk aus. `/sendungen/formate` nennt je Typ `commentary`, ob er Analyse oder Kommentar aufnehmen kann. Siehe [sendungstypen.md](sendungstypen.md).
- `/sendungen/{id}/telegram`: `chat` (Kanalname, Nummer oder Link zu einem Beitrag im Kanal), leer für den Chat der Redaktion. In der Sendung nennt `telegram.default`, woher der Chat sonst käme (`newsroom`, `general` oder leer); ohne das Recht zum Versand fehlt die Angabe.
- `/sendungen/{id}/eilmeldung`: `on`, `minutes` (1 bis 1440), `person`, `deputy`. Die einzelne Sendung zeigt unter `eilmeldung` dazu, was geprüft wurde; bei anderen Sendungstypen ist es `null`, Beträge gibt es nur mit dem Recht auf Kosten. Siehe [eilmeldung.md](eilmeldung.md).
- `/sendungen/{id}/videos`: `videos`, die ganze Liste der eigenen Videos in ihrer Reihenfolge, je `id`, `place` (`start`, `intro`, `headlines`, `story_1` bis `story_20`, `close`, `end`), `start` und `end` in Sekunden (`end` 0: bis zum Schluss), `sound`, `volume` (1 bis 150), `fit` (`pad`, `crop`) und `missing` (`wait`, `skip`). In der Sendung steht unter `videos` neben `list` und `problems`, was möglich ist: `most`, `longest` (Sekunden), `loudest`, `places`, `may_wait` und `openhands` (was an OpenHands ginge: `excerpt`, `file` oder leer). Siehe [eigene-videos.md](eigene-videos.md#in-sendungen-und-folgen).
- Die einzelne Sendung zeigt unter `startbilder` den Stand: `on`, `total`, `ready`, `stale`, `waits`. `POST /sendungen` nimmt `startbilder` beim Anlegen an.
- `/sendungen/{id}/modelle` (`POST`): `models` nennt für jeden Weg ein Modell; fehlt das Feld oder ist ein Weg unbekannt, kommt 400. Was jetzt gilt, steht in der Sendung unter `models`, die Vorgabe der Redaktion in `/redaktion/mitarbeiter/{id}/wege`.
- `/sendungen/{id}/medien` (`GET` und `POST`): Stimme und Bilddienst dieser einen Sendung als Karten wie auf der Seite „Produktion“ (`sound`, `picture`, je mit Wert, Herkunft und `can`). `POST` nimmt `sound` und `picture`; was fehlt, bleibt. Die Vorgabe der Redaktion steht in `/redaktion/mitarbeiter/{id}/medien`.

### Spezialredakteur

- `GET /spezialredakteure`: die Redakteure mit fester Logik, je `id`, `name`, `newsroom_id`, `logic`, `logic_label`, `active`, `settings` und `can.edit`; nur die Redaktionen, in denen die Person das Recht `anh_view` hat.
- `GET /spezialredakteure/logiken`: die wählbaren Logiken, je `id`, `label` und `source` (die Quelle in der Auswahl der Meldungen: `saying`, `weather` oder `on_this_day`).
- `POST /spezialredakteure`: `newsroom_id`, `name`, `logic` und `settings`. Die Logik bleibt für das Leben des Redakteurs; ein `POST /spezialredakteure/{id}` mit einer anderen `logic` kommt als `anh_special_logic_fixed` zurück. Derselbe Weg ändert sonst `name`, `active` und `settings`; ein fehlendes Feld bleibt.
- Ein Spezialredakteur ist eine virtuelle Person, keine Anmeldung: er hat kein Passwort und steht nicht in der Liste der Menschen. Die Sendung nennt ihren Redakteur.

### Partnerredaktion

- `GET /partner`: die Partner der Redaktionen, die die Person sieht; je `id`, `newsroom_id`, `name`, `site`, `contact`, `use` (`accept`, `material` oder `link`), `use_label`, `note`, `active`, `confirms`, `images`, `image_credit`, `agreement_until`, `sources` und `can`. Filter: `newsroom`.
- `POST /partner` legt einen Partner an (`newsroom_id`, `name`, `site`, `contact`, `use`, `note`, `active`, `confirms`, `images`, `image_credit`, `agreement_until`); `POST /partner/{id}` ändert dieselben Felder, ein fehlendes bleibt. Ohne Angabe ist `use` = `link` und der Partner eingeschaltet. `POST /partner/{id}/quellen` weist Quellen zu (`sources`), `GET /partner/quellen` nennt die Quellen, die zur Wahl stehen.
- `GET /partner/eingang`: was die Partner in den letzten 30 Tagen geliefert haben, je Meldung `id`, `partner`, `use`, `confirms`, `title`, `text`, `url`, `publisher`, `published_at`, `state` (`new`, `accepted`, `worked_in`, `linked`, `rejected`), `state_label`, `post_id`, `rewrite` (`ai` oder `material`), `rewrite_reason`, `note`, `decided_at` und `can.decide`. Filter: `newsroom`.
- `POST /partner/eingang/{id}` entscheidet über eine Meldung: `action` ist `accept`, `work_in`, `link` oder `reject`, dazu `note`, `author`, `license` und `image_url`. Jede Entscheidung außer `reject` legt einen Entwurf an und nie einen veröffentlichten Beitrag; `work_in` schreibt ihn mit der KI der Redaktion neu, ohne Verbindung oder über der Grenze bleibt der Text als Material. Die Entscheidung gilt je Redaktion und Meldung. **Über eine Meldung, über die schon entschieden wurde, entscheidet niemand ein zweites Mal:** die Antwort ist 409 mit `anh_partner_decided`, und es entsteht kein zweiter Entwurf und kein zweiter KI-Aufruf. Eine Entscheidung, die der Partner nicht erlaubt, ist `anh_partner_use`.

### Wetterbericht

- `GET /wetter/{id}` (Nummer der Sendung): `settings` (`places`, `days`), `offer` (`places` zur Wahl, `days` = 1, 2 oder 3, `max` = 12 Plätze), `last` (`time`, `service`, `blocks`) und `can.edit`.
- `POST /wetter/{id}` nimmt `places` (Liste der Plätze) und `days`; ein fehlendes Feld bleibt. Ohne Platz wird nichts gespeichert.
- `GET /wetter/{id}/vorschau` fragt die Dienste jetzt ab und antwortet mit `places` (`name`, `temp`, `tmin`, `tmax`, `rain`, `wind`, `symbol`, `stamp`) und `days`. Nichts wird dabei gespeichert und nichts bestellt.

### Spruch des Tages

- `GET /sprueche/{id}`: `settings` (`sources`, `selection`, `repeat_days`, `explanation`, `dialect`, `style`, `ai`), `offer` (`sources`, `selection`, `dialects`, `styles`), `stock` (`counts`, `waiting`, `used`) und `can.edit`.
- `POST /sprueche/{id}` speichert dieselben Felder; `explanation` und `ai` sind Schalter.
- `GET /sprueche/{id}/vorrat` ist die Sammlung mit Stand und Freigabe. `POST /sprueche/{id}/import` nimmt eigene Sprüche an, `POST /sprueche/sammlung/{id}` gibt einen Spruch frei oder nimmt die Freigabe zurück.

### Heute vor … Jahren

- `GET /heute-vor/{id}`: `settings` (`tone`, `repeat_years`, `ai`), die Ereignisse des Tages mit Stand, Prüfung und Freigabe, `can.edit`.
- `POST /heute-vor/{id}` speichert `tone`, `repeat_years` und den Schalter `ai`; ein fehlendes Feld bleibt.
- `POST /heute-vor/{id}/tag` liest den Tagesartikel jetzt, behält seine Ereignisse und prüft die ersten gegen ihre Artikel; die Antwort nennt `read` (`events`, `added`) und `checked` (je Ereignis `ok` und `reason`).
- `GET /heute-vor/{id}/vorrat` ist der Vorrat des Tages; `POST /heute-vor/ereignis/{id}` gibt ein Ereignis frei, nimmt die Freigabe zurück, legt es weg oder schreibt seinen Wortlaut.

### Telegram testen und Kanäle suchen

- Drei Wege für die drei Felder: `/telegram/test` (Standard-Chat für alle), `/redaktion/{id}/telegram/test`, `/sendungen/{id}/telegram/test`. Alle nutzen `Publish\Telegram\ChatTest`; gespeichert wird nichts.
- `POST …/test`: `chat` (Inhalt des Felds, auch ein Link; leer für den Chat, der stattdessen gilt) und `confirmed`. Antwort ist `state` und `message` (fertiger Satz mit dem nächsten Schritt). `state` ist `sent` (mit `key` zum Löschen), `confirm` (ein Kanal: mit `confirmed` erneut senden), `no_chat`, `not_found`, `forbidden`, `token` (für Administratoren mit `link`), `moved` (mit `new_chat`, wenn das Feld selbst getestet wurde), `later`, `unclear` (vielleicht angekommen) oder `refused`.
- `DELETE …/test`: `key`. Löscht nur die eigene Testnachricht am selben Feld, bis 47 Stunden danach; `state` ist `deleted`, `gone`, `token`, `later` oder `refused`.
- `POST …/chats` sucht an denselben drei Feldern die Kanäle und Gruppen des Bots, ohne Eingabe. `state` ist `found`, `nothing`, `shared` (der Bot arbeitet auch für Redaktionen, deren Versand die Person nicht verwalten darf; Kanäle werden dann nicht genannt), `token` oder `later`, dazu `message`. Nach einer Suche: `chats` mit `chat`, `name`, `type` (`channel`, `group`) und `writes` (ob der Bot dort schreiben darf) und `add`, der Link zum Hinzufügen des Bots. Ein Webhook des Bots bleibt unberührt.
- Höchstens 6 Tests und 6 Suchen je Person und Minute, die Rückfrage bei einem Kanal zählt als Test; danach kommt 429.

### Folgen

- Je Abschnitt `speaker` und `speaker_name`, in einer Diskussion auch `claims` (die Aussagen, auf die sich der Beitrag stützt).
- `/sendungen/folgen/{id}/videos`: `hash` der gezeigten Fassung und `order`, die ganze Folge als Liste. Eine Zahl ist ein vorhandener Abschnitt mit seiner jetzigen Stelle (ab 0), ein Objekt ein Video mit den Feldern wie bei der Sendung ohne `place`; mit `segment` ändert es ein vorhandenes. Gesprochene Abschnitte müssen alle in ihrer Reihenfolge vorkommen, sonst kommt 400. Antwort ist die Folge mit der neuen Fassung.
- `videos`: was möglich ist wie bei der Sendung, dazu `problems` (jetzt nicht verwendbare Videos mit ihrem `segment`) und `left_out` (Abschnitte, die in der fertigen Tonfassung fehlen, mit dem Grund). In `script.notes` steht, was beim Schreiben entfallen ist (`video_left_out`) oder an anderer Stelle kommt (`video_moved`).
- `work`: Stand der Arbeit; wartet die Folge, dazu `start` und `can`, `videos`, `avatar` oder `needs` wie unter [Heute](#heute).
- `needs`: was der Folge fehlt. `why`: warum eine Folge ausgefallen ist.
- `voice_note`: warum dieser Server spricht statt des Stimmendienstes, sonst leer. Siehe [avatare.md](avatare.md).
- `can.retry`: das Video ist gescheitert und darf neu angestoßen werden. `POST /sendungen/folgen/{id}/video-neu` startet es neu und nimmt `hash` (die gelesene Fassung); ohne gescheitertes Video oder mit altem `hash` kommt 503. Siehe [renderer.md](renderer.md#reihenfolge-weitergabe-und-ersatz-bei-texten).
- `POST /sendungen/folgen/{id}/gegenpositionen` schreibt den Block der Gegenpositionen neu, ohne den übrigen Sprechtext anzurühren: `hash` (die gelesene Fassung) und `event_id` (die Meldung, deren Gegenpositionen gemeint sind). Antwort ist die Folge. Ändern sich dadurch Bewertungen, meldet die Freigaberegel „Material unverändert“ das.
- `eilmeldung`: `text` (erschienen als Text) und `times` mit `triggered`, `approved`, `published` und `video`; siehe [eilmeldung.md](eilmeldung.md).
- `freigeben` antwortet auch dann mit 409, wenn eine Moderation der Folge inzwischen deaktiviert ist.

### Studios und Szenen

- Studio: `environment`, `style_text` und `scenes` (je Szene Datei, `source`, `rights` und Blickwinkel). Nicht gesendete Dateien und Szenenfelder bleiben, wie sie sind. Szenen: [studio.md](studio.md#szenen).
- `/sendungen/studios/dateien`: Formular mit `file` und `slot` (Platz im Studio oder `scene`); Antwort `id`, `name`, `url`.
- `…/szenen` nennt zusätzlich, was sich erzeugen lässt (`make` mit `models` und `jobs`, sonst `null`) und die Einträge der fal-Bibliothek (`library`, sonst `null`). `library` ist auch `null`, solange die [Ablage bei fal](#ablage-bei-fal) eingeschaltet ist; dafür stehen dort `shelf`, `kept` und `link` wie bei `…/ablage`.
- `…/szenen/preis`: `scene`, `prompt` (Blickwinkel), `model`, `template` (Schlüssel einer Szene, `background` oder leer). `…/szenen/bilder` bestellt; dazu `id` (selbst gewählte UUID) und `usd` (der gezeigte Preis). `GET …/bilder/{job}` liest den Stand, `POST` holt ein fertiges Bild kostenlos noch einmal ab. Ins Studio kommt ein Bild erst mit dem Speichern des Studios.

- Mit `show` (Nummer einer Sendung, die dieses Studio benutzt) gilt für neue Bilder der Darstellungsstil dieser Sendung: bei `GET …/szenen` in der Abfrage, bei `…/szenen/preis` und `…/szenen/bilder` im Inhalt. Die Antwort nennt sie in `show` (`id`, `title`, `style`, `style_name`, `style_text`), sonst `null`.
- `GET …/szenen/vorhanden`: was eine Quelle an Bildern für eine Szene anbietet. Abfrage: `picker` (`studio`, `mediathek` oder `fal`) und `search`. Die Mediathek nur mit dem WordPress-Recht `upload_files`, `fal` nur für Administratoren. Nichts wird gespeichert.
- `POST …/szenen/wahl`: nimmt ein vorhandenes Bild für eine Szene. `scene`, `picker` (`studio` oder `mediathek`), `id` (Anhang), `source` und `rights` (dürfen fehlen, wo das Bild sie kennt), dazu `show` für den Stil. Antwort sind die Szenen wie `GET …/szenen`. Ins Studio kommt das Bild erst mit dem Speichern des Studios.

### Startbilder

- `GET /startbilder` ohne Nummer liefert nur den Vorschlag für neue Sendungen (`suggested`).
- `GET /startbilder/{id}`: `settings` (`on`, `landscape`, `portrait`, `limit`, `spent`), `service`, `fal`, `studio`, `people`, `cells`, `waiting`, `can`. Eine Zelle heißt `{Person}-{Szene}-{landscape|portrait}` und hat in `state` einen dieser Werte: `missing`, `present`, `stale` (mit Grund in `changed`), `working`, `failed`, `review`.
- `POST /startbilder/{id}`: `on`, `landscape`, `portrait`, `limit` (US-Dollar im Monat; nur mit dem Recht auf Kosten), dazu `pose`, `own`, `nodesk` und `room` für die Haltung und den Raum.
- `…/preis`: `cells`, bei einer Korrektur `fix`; Antwort `count`, `usd`, `refusal` (warum nicht bestellt werden kann). `…/bilder`: `orders` (Zelle → selbst gewählte UUID), `usd`, `fix`.
- `…/bilder/{cell}`: `text` ändert die Beschreibung, `pose` die Haltung, `action` ist `take` oder `drop` (mit `image`) oder `again`. `…/vorschau` baut aus `text` und der Wahl von Haltung und Raum den ganzen Auftragstext und nennt unbekannte Bausteine in `unknown`. `…/datei`: Formular mit `file` und `confirmed`.
- Haltung (`pose`): `scene` (die Haltung der Szene), `standing`, `beside`, `chair`, `close`, `own` (mit `own`, höchstens 200 Zeichen) oder `picture` (aus einem Bild, mit `pose_image` und `pose_source`). `picture` gilt nur für eine Zelle, nicht für die ganze Sendung, und `pose_source` ist `startbilder`, `studio` oder `mediathek`. `nodesk` lässt Pult und Tisch weg. Siehe [sendungstypen.md](sendungstypen.md).
- `GET /startbilder/{id}/vorhanden`: was eine Quelle für eine Zelle anbietet. Abfrage: `cell`, `source` (`startbilder`, `studio`, `mediathek`, `fal`; die Mediathek nur mit dem Recht `upload_files`, `fal` nur für Administratoren) und `search`. Nichts wird gespeichert und nichts bestellt.
- `POST /startbilder/{id}/bilder/{cell}/wahl`: nimmt ein vorhandenes Bild. `source` wie oben mit `id` (Anhang) oder, für `fal`, `picture` (Kennung bei fal) und `cursor` (die Seite, auf der es stand), dazu `confirmed`, dass das Bild verwendet werden darf und die gezeigte Person einverstanden ist. Ein gewähltes Bild gilt erst mit dem Übernehmen; das bisherige bleibt bis dahin, und gelöscht wird nichts.
- `POST /startbilder/folgen/{id}` lässt diese eine Folge mit dem Porträt produzieren.

### Clips

- `/clips/{id}` (Nummer der Folge): `state` ist `none`, `working`, `waiting`, `finished`, `remaking` oder `stopped`, dazu `message` und `until`. Je Clip `id` (ab 1), `text`, `person`, `state`, `seconds`, `round`, `check` (gemessene Merkmale mit Wert und Grenze) und `frames` (Zahl der Bilder). `paid` und `price` sieht nur, wer freigeben oder Kosten sehen darf.
- `POST /clips/{id}/{clip}` bestellt einen Clip neu: `round` und `price` wie angezeigt, sonst kommt 409.
- `…/frames`: Bilder aus dem Clip als Daten-Adressen (JPEG).

### Redaktion

- Senderstil: `tone`, `orientation`, `audience`, `region`, `topics_first`, `topics_never`, `knowledge`. `tone_confirmed` ist nur lesbar und wird gesetzt, sobald `tone` gesendet wird.
- `telegram`: `connection`, `problem`, `chat`, `default`, `can_edit`; `null` ohne das Recht zum Versand oder zum Verwalten der Redaktion. `POST …/telegram` nimmt `chat`.
- `/redaktion/auswahl`: `voices` ist je Sprache eine Liste, die erste ist die Vorgabe. Dazu `figures` (die Rollen der digitalen Figur: `front`, `side`, `full`) und `lips_by_service`, ob der Avatar-Dienst die Lippen bewegt (nur ja oder nein, auch für alle, die die Einstellungen des Dienstes nicht sehen dürfen).
- `/redaktion/quellen/auswahl` nennt mit `newsroom` in `used_sections` die Ressorts, die ihre Quellen und Meldungen wirklich haben. `/redaktion/quellen/import` nennt in `sections` die Ressorts der neu angelegten Quellen.
- `fulltext` (`true`, `false`) legt für neue Quellen fest, ob der Artikeltext geladen wird. Vorhandene Quellen ändert das Feld nie.
  - `POST /redaktion/quellen/pakete`: gilt für alle neuen Quellen der Listen. Ohne das Feld gilt die Angabe der Liste (in den mitgelieferten Listen: nein).
  - `POST /redaktion/quellen/import`: gilt für Adressen und für Einträge der Datei ohne eigene Angabe. Eine Angabe in der Datei geht vor. Ohne das Feld: nein.
  - `POST /redaktion/quellen`: Feld der Quelle wie die übrigen, ohne Angabe nein.
- `/kanaele/{id}` (Nummer der Redaktion): je Kanal `connection`, `problem`, `own` (eigene Einstellung der Redaktion) und `shared` (für alle). `POST …/{channel}`: `enabled` (`true`, `false`) und `level` (`manual`, `person_approved`, `auto`); `null` übernimmt die Einstellung für alle.

### Menschen und Rollen

- `GET /redaktion/{id}/personen`: `people` (je `id`, `name`, `login`, `roles`, `access`, `can_edit_roles`, `refusal`), `roles` (Rollen, die die anfragende Person vergeben darf), `refusal` (warum sie keine vergeben darf, sonst leer) und `delegated` (Stand des Schalters, `null` für alle außer Administratoren). `roles` sind immer die Rollen in **dieser** Redaktion; `access` ist auch ohne Rolle `true`, wenn das WordPress-Konto selbst Rechte gibt.
- `POST` ordnet zu und setzt die Rollen: `user_id` oder `login` (Benutzername oder E-Mail-Adresse) und `roles` mit mindestens einer. `DELETE` beendet den Zugang. Beide antworten wie `GET`.
- `…/rollenvergabe`: `active` erlaubt der Chefredaktion dieser Redaktion, Rollen zu vergeben und einzuladen, nie mit mehr Rechten als ihren eigenen. Regeln: [rechte-und-rollen.md](rechte-und-rollen.md).

### Einladungen

- Neben dem Recht gelten die Regeln der Rollenvergabe: Wer eine Rolle nicht vergeben darf, kann auch nicht dazu einladen (403).
- `GET …/einladungen`: `invitations` (offene und abgelaufene: `id`, `email`, `role`, `role_name`, `message`, `language`, `inviter`, `sent`, `expires`, `expired`, `mailed`, `can_change`), `roles`, `languages`, `message_length` und `days` (Gültigkeit). `DELETE` antwortet ebenso.
- `POST …/einladungen`: `email`, `role`, dazu `message` und `language`. Antwort hier und bei `…/senden` (neue Links, der alte gilt nicht mehr): `invitation`, `mailed`, `message` und `link`, der Link zum Kopieren. Er steht nur in dieser Antwort.
- **Ohne Anmeldung:** alle drei Wege nehmen `secret` und `language` (Sprache der Antwort). `ansehen` sagt, wozu eingeladen wird, und verbraucht nichts. `code` sendet zum kopierten Link einen Code an die eingeladene Adresse. `annehmen` braucht beim kopierten Link `code`, ohne Konto `login` und `password`; Antwort `user_id`, `created`, `login`, `newsroom`, `link`.
- **Fehler** in `code`: `anh_invitation_unknown` (404), `anh_invitation_over` (410, `data.state`), `anh_invitation_code` (403), `anh_invitation_login` (401: erst anmelden), `anh_invitation_account` (403: mit einem anderen Konto angemeldet), `anh_invitation_mail` (503), `anh_too_many` (429) und `anh_invalid` (400, `data.params` mit der Meldung je Feld).

### Personen

- `style`, `style_text` und nur lesbar `style_name`: der eigene Darstellungsstil einer Moderation, auch an den Entwürfen von **Anchor erstellen**. Werte wie bei der [Sendung](#sendungen).
- **Stimme beim Avatar-Dienst:** `GET …/stimme` liefert `voice`, `speed`, `pitch`, `emotion`, `prefer` (diese Stimme auch dann, wenn der Server selbst sprechen kann), `speaker` (wer jetzt spricht), `voices`, `limits`, `usd`, `shelf` (Stand bei fal oder `null`) und `can`. Ohne Avatar-Dienst mit Sprache und für andere Rollen steht dort nur `available: false`. `POST` speichert die ersten fünf Felder; was fehlt, bleibt. Alle Wege außer `auftraege` antworten so.
- `…/stimme/ablage`: `action` ist `check` (jetzt abgleichen), `take` (die bei fal abgelegte Stimme übernehmen), `anh` oder `fal` (welche Fassung gilt, mit der angezeigten `version`) oder `new`. Weil der Dienst allen Redaktionen gehört, muss das Recht in allen bestehen; `take` und `fal` sind Administratoren vorbehalten.
- `…/stimme/einwilligung`: `consent`, nur bei einer echten Person. `…/stimme/auftraege`: eine Seite der Töne, die das fal-Konto in den letzten 90 Tagen bestellt hat, weiter mit `cursor`.
- `speaking_style` (Sprechweise), `motion_prompt` (Ausdruck und Bewegung), `lora` und `lora_form` (nur bei einer Moderation und mit dem Recht, das Personal zu verwalten).
- **Digitale Figur:** bei einer Moderation steht `figure` mit `roles` (die markierten Bilder: `front`, `side`, `full`, je eine Bildnummer oder 0), `model` (Name des Videomodells), `all` (ob das Modell mehr als ein Bild aufnimmt), `ready` (ob der Avatar-Dienst eingerichtet ist), `voice` (wer spricht) und `left_out` (wie viele markierte Bilder das Modell nicht mitnimmt). `POST …/figur` setzt die Markierung: `front`, `side` und `full`, je eine Bildnummer aus der Galerie der Person; eine Zahl, die nicht zu ihren Bildern gehört, fällt weg. Siehe [avatare.md](avatare.md#figur-oder-eigenes-bild-je-moderation).
- `…/lora`: `source` ist `hub`, `url` oder `file`, dazu `address` oder das Formularfeld `file`, `base`, `base_name`, `trigger`, `scale`, `licence`, `base_licence` und `confirmed`. Ohne `source` ändern sich nur die Angaben.
- `…/herkunft`: `kind` (`invented` oder `real`) und `consent`, die Einwilligung einer echten Person, die auch die Übertragung an fal umfasst. Antwort ist die Person.
- **Anchor erstellen** ([moderation.md](moderation.md)): `GET /redaktion/anchor?newsroom=` listet die Entwürfe, `POST` beginnt einen (`newsroom_id` oder `member_id`). `POST …/{draft}` speichert `fields`, `prompts`, `picture`, `shows`, `voice`, `motion_prompt`, `appearance` und `text`; `service_voice` nur mit `anh_manage_settings`. `…/preis` braucht `kind` (Art des Bilds oder `video`), `…/bilder` dazu `id` (UUID) und `usd`. `…/ausschnitt`: `order`, `x`, `y`, `width`, `height` und `role` (`front`, `side` oder `full`), welche Stelle der digitalen Figur das ausgeschnittene Bild einnimmt; ohne Angabe `front`. `…/hochladen`: Formular mit `file` und `confirmed`. `…/video` bestellt das Probevideo mit `id` und `usd` oder holt es mit `again` erneut ab. `…/uebernehmen` antwortet mit `member_id`.

### Schreibhilfe

- `GET` liefert `ai` und den Mustertext `sample`. `ai.ready` sagt, ob die KI bereit ist, `ai.services` nennt die Dienste, `ai.problem` den Grund. `ai.own` ist die eigene Verbindung der Redaktion (`name`, `failed`) oder `null`.
- `entwurf`: `area` (bei der Redaktion `tone` oder `orientation`, bei einer Person `speaking` oder `looks`) und `answers`; Antwort `fields` und `suggestions`.
- `vorschau`: die Fassung, die probiert werden soll (`tone` und `knowledge` bzw. `speaking_style`); Antwort `text`, `rejected`, `source`. `hoerprobe`: `text`; Antwort `type` und `data`.
- Nichts davon wird gespeichert. Die KI-Aufrufe zählen in der Auswertung unter dem Zweck `writing_help`.

### fal

- Alle Wege unter `/fal` außer `/fal/bibliothek` sind Administratoren vorbehalten. Ohne fal-Verbindung kommt 503. Ablauf und Grenzen: [fal.md](fal.md).
- `/fal/figuren` und `/fal/sammlungen`: `page`, und `fresh` liest an der Zwischenspeicherung vorbei; `/fal/sammlungen/{id}` blättert mit `cursor`. `POST /fal/figuren/{id}` übernimmt eine Figur und antwortet mit `member`. Hat die Person bei eingeschalteter Ablage schon einen anderen Eintrag, ist `entry` Pflicht: `switch` wechselt zu dieser Figur, `keep` behält den bisherigen.
- `GET /fal` nennt mit `shelf`, ob die Ablage eingeschaltet ist, und je Person in `entry` die Figur, mit der sie verknüpft ist (sonst leer).
- `/fal/redaktionen/{id}/figuren`: `items`, die Figuren, die mit Personen der Redaktion verknüpft sind; `fresh` wie oben. `…/sammlung`: `collection`, die Sammlung der Redaktion oder `null`, und `gone`, wenn es sie bei fal nicht mehr gibt.
- `POST /fal/sammlungen/{id}` übernimmt Bilder für eine Person: `pictures` (höchstens 8, je `id` und `cursor` der Seite, auf der das Bild stand), `first` (`id` des ersten Bilds), `confirmed` und `member`. Mit `member` 0 entsteht eine neue Person aus `newsroom_id`, `name` und `appearance`; bei einer vorhandenen werden diese Felder nicht beachtet. Antwort: `member`.
- `/fal/studios/{studio}`: `slot`, `source`, `rights`, `confirmed` und entweder `collection`, `cursor`, `picture` oder `attachment`.
- `/fal/grenzen`: `day` und `month`. `/fal/preis`: `model`, `format`, `templates`; Antwort `usd` und `refusal`. `/fal/bilder`: dazu `id` (UUID), `prompt` und `usd`.
- `/fal/bibliothek/{studio}` prüft nur und liest. `…/{entry}` (`environment` oder eine Szene) mit `action` `create` oder `update` überträgt Bild, Name und Beschreibung. Ist die Ablage eingeschaltet, lehnen beide Wege ab, weil die Übertragung dann von selbst läuft.

### Ablage bei fal

Der Schalter steht in der fal-Verbindung, siehe [fal.md](fal.md#personen-dauerhaft-bei-fal-ablegen). Keiner dieser Wege wartet auf eine Übertragung; sie läuft im Hintergrund.

- `shelf` steht an der Redaktion, an der Person und am Studio und ist `null`, solange der Schalter aus ist. `state` ist `pending`, `stored`, `failed`, `changed` (bei fal geändert), `gone` (bei fal gelöscht), `held` (bleibt hier) oder leer; `reason` nennt den Grund, `again` den nächsten Versuch. An der Person stehen dazu `linked`, `theirs` (die Fassung bei fal samt `version`, sonst `null`) und `statement` (`kind`, `consent`, `at`), am Studio in `entries` der Stand jedes Eintrags, an der Redaktion `id` und `name` der Sammlung.
- `GET /redaktion/{id}/ablage` listet die Sammlungen des Kontos, die Bilder aufnehmen können. `POST` ordnet der Redaktion mit `collection` eine davon zu, leer steht für die eigene.
- `POST /redaktion/mitarbeiter/{id}/ablage`: `action` ist `check` (jetzt abgleichen oder noch einmal versuchen), `anh` oder `fal` (welche Fassung gilt) oder `new` (neu anlegen, wenn die Figur bei fal gelöscht wurde). `anh` und `fal` brauchen die angezeigte `version`; `fal` mit neuen Bildern dazu `confirmed`.
- `GET /sendungen/studios/{id}/ablage`: `shelf`, `kept` (Namen der Einträge, die bei fal liegen, auch bei ausgeschaltetem Schalter) und `link` zur Bibliothek. `POST` ohne `{entry}` gleicht jetzt ab. `…/{entry}` (`environment` oder eine Szene) nimmt `action` (`anh`, `fal`, `new`) und `version`; `fal` mit einem anderen Bild dazu `source`, `rights` und `confirmed`.
- `DELETE /redaktion/{id}` antwortet zusätzlich mit `fal`: `names` der Einträge, die bei fal liegen bleiben, und `link`.

### Auswertung

- `/auswertung/kosten`: `by_show`, `by_purpose` und die übrigen Listen enthalten auch Kosten, die zu keiner Sendung gehören, etwa die Schreibhilfe; sie zählen bei ihrer Redaktion. `by_purpose[].id` ist der Zweck: `script_story`, `approval_review`, `episode`, `speech`, `fal_image`, `anchor_test`, `writing_help` oder `website_style`.

### Einrichtung

- `GET /einrichtung` nimmt `newsroom` und `show` und liefert den Stand jedes Schritts: `connection`, `preparation`, `newsroom` (mit `country` und `countries`), `website` (zuletzt übernommener Webauftritt), `style` (`active` oder `null`), `sources`, `presenter`, `fal`, `show`, `episode` und `progress`. `connection.url` ist leer, wenn die Person keine Verbindungen verwalten darf. `providers` enthält die Karten der KI-Anbieter: `manage`, `texts` und `groups` mit `cards`. Je Karte ist `state` `none`, `key` (Schlüssel fehlt), `wait` (OpenHands wird vorbereitet), `open` (Grund in `problem`) oder `done`; `facts` nennt zu jeder Angabe `text`, `confirmed`, `source` und `checked`. Ein Schlüssel steht nie darin. `choices` enthält die Auswahllisten (`voices`, `language`, `formats`, `cast`, `sources`, `terms`). `progress.selection` erklärt, warum für die erste Folge noch keine Meldung passt, und ist sonst `null`.
- Solange der Nachrichtenteil ruht, enthält die Antwort nur `takeover`; die übrigen Wege antworten mit 503.
- `/einrichtung/video?newsroom=`: auf welchem Weg Video möglich ist (`way`, `audio`, `figure`, `avatar`) und die Adressen zum Einrichten (`urls`).
- `/einrichtung/ki`: `provider` (`openhands`, `anthropic`, `openai`, `gemini` oder `openrouter`). Legt die Verbindung an, falls es noch keine gibt, und antwortet mit `url`, ihrer Adresse im Backend. Dort wird der Schlüssel eingegeben. Unbekannter Anbieter: 404, ohne Recht für Verbindungen: 403.
- `/einrichtung/land`: `newsroom`, `country`. `/einrichtung/stil`: `active`. `/einrichtung/ende`: die Einrichtung öffnet sich nicht mehr von selbst; mit `later` bietet „Heute“ sie weiter an. Antwort `closed`.

## Konnektoren des Nachrichtenteils

Diese Wege liegen unter `/wp-json/autonewshost/v1/newsdesk`; das Übrige steht in [newsdesk/api.md](newsdesk/api.md#verbindungen-verwalten-rest-nur-administratoren).

- `POST /connectors/{id}/tools` holt die Werkzeugliste des Servers und speichert sie am Konnektor. Der Abruf kostet nichts und ruft kein Modell auf; er spricht den Server des Konnektors an, nachdem Token oder Anmeldung aufgelöst sind. Antwort ist der Konnektor mit `status`: `ok`, `empty` (der Server bietet nichts an), `rejected` (Token oder Anmeldung abgelehnt), `unreachable`, `unusable`, `not_https` oder `no_token`. Ein Fehlschlag lässt Liste und Auswahl stehen.
- Neu am Konnektor sind `search_tool`, `fetch_tool` und `map_tool`: welche Werkzeuge AutoNewsHost selbst für Suche, Seitentext und die Adressen einer Website nimmt (leer: keines gewählt, dann sucht ein eigener Konnektor nicht). Nur lesbar ist `offered`, die zuletzt geholte Liste mit `name`, `description`, `read` und `destructive`; `null`, solange nichts geholt wurde.

## Aktionen

| Aktion | Argumente | Wann |
|---|---|---|
| `anh_selection_made` | `$episode_id, $selection, $show` | die Meldungen einer Folge sind ausgewählt, auch wenn keine passt |
| `anh_render_run` | `$runner` | am Ende eines Render-Laufs, solange kein anderer Lauf an einer Folge arbeiten kann |
| `anh_episode_media_replaced` | `$episode_id, $media` | Video oder Ton einer fertigen Folge wurde ersetzt, oder eine Textfolge hat ihr Video bekommen. `$media`: `attachment_id`, `subtitles_id`, `checksum`, `mime`, `bytes` |

Die Aktionen des Nachrichtenteils stehen in [newsdesk/api.md](newsdesk/api.md#aktionen).
