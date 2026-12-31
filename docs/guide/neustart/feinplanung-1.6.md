# Feinplanung 1.6

**Stand:** **zum Bauen freigegeben** (Entscheidung Peter, 31.12.2026: „Nach 1.5 gleich 1.6 veröffentlichen“, Karte „Automerge samt Release“): bauen ab dem Release v1.5, grüne PRs ohne Rückfrage mergen und v1.6 nach bestandener Gesamtabnahme veröffentlichen, ohne Docker-Images. Bezahlte Probeläufe, Änderungen an `seite/` und Löschen sind nicht umfasst (`../arbeitsregeln.md`, Abschnitt 6). Auftrag zur Planung: „in claude die feinplanung für v1.6 machen lassen“, „fragen einzeln nacheinander mit karte“.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit [1.1](feinplanung-1.1.md), [1.2](feinplanung-1.2.md) (Abschnitt 3) und [1.5](feinplanung-1.5.md) sie nicht geändert haben. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`, gesichtet am Stand `74387d9` (vor dem Release v1.5). Vor dem Bau jeder Welle die Pfade erneut prüfen. Namen neuer Dateien, Felder und Zeilen sind Vorschläge. Höchstens fünf Coder gleichzeitig, im Mischbetrieb, keine Docker-Images (erst wieder zu 2.0).

## 1. Umfang

| Teil | Issue | Zeilen |
|---|---|---|
| Animiertes Symbol, solange ein Auftrag läuft | #470 | S-A |
| `/redaktion/` als installierbare App | #305 | P-A |
| FFmpeg und Piper im Docker-Image | #472 | I-A |
| Zweiter Weg für Videos: eigenes Skript, Sandbox bei Anthropic und OpenAI, auch für Websites ohne FFmpeg | #432 | V-A bis V-E |
| Sendungstyp „Kommentar und Analyse“ | #16 | K-A, K-B |
| ElevenLabs als Bilddienst | #435 | E-A, E-B |
| Senderstil mit Referenzbildern und Senderstimme | #444 | T-A, T-B |
| Zwei Moderatoren gemeinsam im Bild | #463 | Z-A bis Z-C |
| Ganze digitale Figur beim Video | #465 | F-A |
| Mund-Einstellungen beim Avatar-Dienst ausblenden (nachgeplant am 31.12.2026) | #492 | F-A |
| Moderation „eingeblendet“ oder „in der Szene“, mit Platz | #482 | M-A |
| Alle Videowege sprechen mit fal oder ElevenLabs, Piper als Ersatz (nachgeplant am 31.12.2026) | #498 | TO-A |
| Suche und Gegenrecherche: Yep, angemeldete Konnektoren, Sperre (bisher 1.6.1) | #524, #526, #523 | N-A |
| Werkzeuge bei allen Konnektoren abrufen (bisher 1.6.1) | #516 | N-B |
| Reparaturseite zeigt Fortschritt und 0 Ergebnisse (bisher 1.6.1) | #528 | N-C |
| Moderation im Video: eigenes Bild, fehlendes Erscheinungsbild (bisher 1.6.1) | #529, #535 | N-D |
| Kein stilles Ausweichen auf OpenHands (bisher 1.6.1) | #533 | N-E |
| Abgelehntes Video (Inhaltsprüfung) verständlich melden (bisher 1.6.1) | #538 | N-F |
| Avatar-Dienst: kleinere Bildgröße und günstigeres Modell | #541 | N-G |
| Abschluss und Release | – | X-A, R-A |

## 2. Wellen

Die Nummern schließen an 1.5 an.

| Welle | Zeilen | Größen | Start, wenn |
|---|---|---|---|
| 31 | S-A, I-A, V-A, E-A, K-A | S, M, M, M, L | v1.5 veröffentlicht, Bau freigegeben, dieser Plan gemergt |
| 32 | TO-A, E-B, T-A, Z-A, V-B | L, L, M, M, M | Welle 31 gemergt |
| 33 | P-A, T-B, Z-B, V-C, F-A | S, M, L, M, L | Welle 32 gemergt |
| 34 | Z-C, V-D, K-B | L, M, M | Welle 33 gemergt |
| 35 | V-E, M-A | L, M | Welle 34 gemergt |
| 36 | N-A, N-C | M, S | sofort, neben Welle 35 (eigene Dateien) |
| 37 | N-B, N-D, N-E, N-F | L, M, L, M | Wellen 35 und 36 gemergt |
| 38 | N-G | L | Welle 37 gemergt |
| 39 | X-A, dann R-A | L, S | Welle 38 gemergt; R-A nach bestandener Gesamtabnahme |

**Warum diese Reihenfolge**

- TO-A kommt früh, weil T-B und Z-C auf der fertigen Stimme aufbauen. P-A ist dafür in Welle 33.
- S-A berührt viele Skripte der Redaktion und läuft deshalb zuerst.
- E-B braucht die Anmeldung aus E-A.
- V-C und V-D bauen auf der gemeinsamen Schicht V-B auf. V-E ändert `Render/Avatar/` und kommt nach Z-C.
- M-A ändert `src/Startbild/` und `sendungen.js` und kommt deshalb nach Z-B und K-B. Teil B von #460 (#481) muss vorher gemergt sein.
- F-A und Z-C ändern beide `Render/Avatar/` und laufen nacheinander.
- K-A, Z-A, T-B und K-B ändern `Script/` und liegen in verschiedenen Wellen.

## 3. Dateieigner

| Bereich | 31 | 32 | 33 | 34 | 35 |
|---|---|---|---|---|---|
| `assets/redaktion/` (mehrere Skripte ohne `sendungen.js`, `redaktion.css`) | S-A | – | – | – | – |
| `assets/redaktion/sendungen.js`, `src/Rest/Sendungen*.php` | K-A | Z-A | T-B | K-B | M-A |
| `assets/redaktion/startbilder.js`, `src/Startbild/`, `src/Rest/Startbilder.php` | S-A (nur Skript) | – | Z-B | – | M-A |
| `assets/redaktion/app.js`, `src/Redaktion/` | – | P-A | – | – | – |
| `assets/redaktion/redaktion.js`, `src/Newsroom/` | – | – | F-A | – | – |
| `assets/redaktion/einrichtung.js`, `anchor.js`, `src/Redaktion/SetupSteps.php`, `src/Rest/Redaktion.php` | S-A (nur Skripte) | – | F-A | – | – |
| `src/Anchor/`, `src/Clip/` | – | – | F-A | – | V-E |
| `src/Script/`, `src/Show/`, `assets/show-formats/` | K-A | Z-A | T-B | K-B | – |
| `src/Newsdesk/OAuth/`, `seite/` | E-A | – | – | – | – |
| `src/Newsdesk/Publish/`, `src/Stats/` | – | E-B | – | – | – |
| `src/Style/`, `src/Fal/` (ohne `SoundOrders.php`) | – | T-A | T-B (`Style/`) | – | – |
| `src/Render/Avatar/` | – | – | F-A | Z-C | V-E |
| `src/Render/Local/`, `worker/` | V-A | – | – | Z-C (`worker/`) | V-E (`Local/Composer.php`) |
| `src/Render/Sandbox/` (neu), `src/Render/OpenHands/Package.php` (in Welle 32 bei TO-A) | – | V-B | V-C | V-D | V-E |
| `docker/`, `.github/workflows/docker.yml` | I-A | – | – | – | – |
| `src/Render/Core/`, `src/Render/Local/`, `worker/`, `src/Render/OpenHands/` (samt `Package.php`), `src/Render/Avatar/` (`FalDriver`, `PersonVoice`), `src/Fal/SoundOrders.php`, `src/Rest/Stimme.php`, `assets/redaktion/stimme.js`, `redaktion.js` | – | TO-A | – | – | – |

Wellen 36 und 37 (Pfade unter `src/`):

| Zeile | Dateien |
|---|---|
| N-A | `Newsdesk/Fetch/`, `Newsdesk/Connectors/`, `Newsdesk/Connections/`, `tests/faktencheck/` |
| N-B | `Newsdesk/Connectors/`, `Newsdesk/AI/`, `Newsdesk/Mcp/`, `Newsdesk/Fetch/` (ohne `Drivers/Http.php`), `Newsdesk/Publish/Image/ElevenLabs.php`, `Fal/` (nur Konnektorliste) |
| N-C | `Newsdesk/Publish/Repair.php`, `StoryRepair.php`, `Newsdesk/Admin/SettingsPage.php`, `assets/newsdesk/admin-repair.js`, `admin.css` |
| N-D | `worker/`, `Render/Local/`, `Render/Avatar/Looks.php`, Sendungs- und Teamseite |
| N-E | `Render/Core/`, `Newsdesk/Api/`, `Newsdesk/Connections/`, `Approval/` |
| N-F | `Newsdesk/Fetch/Drivers/Http.php`, `Anchor/`, `Clip/`, `Render/Avatar/` (ohne `Looks.php`), `docs/moderation.md`, `docs/avatare.md` |

`.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändert nur X-A; die Zeilen nennen ihre Texte im PR unter „Doku“ und ergänzen die deutschen JSON-Dateien ihrer eigenen Skripte sofort.

## 4. Zeilen

Die Issues sind die Auftragsbeschreibung. Hier steht nur, was dazukommt oder abweicht.

### S-A Symbol für laufende Aufträge
S · Welle 31 · #470, wie dort beschrieben, samt den weiteren Stellen aus Punkt 3. `sendungen.js` gehört in Welle 31 K-A; das Symbol dort ergänzt Z-A.

### TO-A Stimme von fal auf allen Videowegen
L · Welle 32 · #498 (Entscheidungen 10 bis 12). Die Website bestellt den Ton bei fal, OpenHands und der eigene Server bauen daraus weiter selbst das Bild. ElevenLabs-Stimmen über fal. Ohne Stimme vom Dienst spricht Piper, mit Hinweis an der Folge. Kein Schlüssel geht an OpenHands. I-A und V-A bleiben, wie sie sind.

### P-A Redaktion als App
S · Welle 33 · #305. Manifest, Symbole 192 und 512 Pixel und für iPhones, „Als App installieren“ im Kontomenü. Kein Service Worker, keine Offline-Seite.

### I-A FFmpeg und Piper im Image
M · Welle 31 · #472, wie dort vorgeschlagen (Deutsch und Englisch eingebaut). `docker.yml` wird geändert, aber nicht ausgelöst. Vor einem Image zu 2.0 sind die Lizenzpflichten zu klären.

### V-A Kurzform der Eingabe, eigenes Skript auf dem Server
M · Welle 31 · #432, Schritte 1 und 2 · KI-Kennzeichnung bleibt Pflicht, `auto_approved` wird nie geraten.

### V-B Gemeinsame Schicht „Sandbox-Auftrag“
M · Welle 32 · #432, Schritt 4. Dateien hinein, fester Befehl, Stand, Ergebnis, Abbruch, Aufräumen; Grenze je Folge und je Tag.

### V-C Treiber Anthropic · V-D Treiber OpenAI
M · Wellen 33 und 34 · #432, Schritte 5 und 7 (Entscheidung 5: beide). Standard aus. **V-C wartet nicht auf den bezahlten Versuch** (Peter, 31.12.2026: „Den sanbox-versuch von anthropic später durchführen“, „(Guthaben kommt erst in ein paar Tagen- mit 1.6 nicht darauf warten)“). Der Treiber entsteht nach Dokumentation mit nachgestellter API, ist ab Werk aus und in der Oberfläche, der Doku und der Änderungsliste als **unerprobt** gekennzeichnet. Der freigegebene Versuch (höchstens 1 USD) folgt, sobald Guthaben da ist, notfalls nach dem Release; erst danach entfällt die Kennzeichnung. **V-D ebenso** (Peter, 31.12.2026, Karte „Ja, auch unerprobt“): ab Werk aus, unerprobt, der Versuch mit höchstens 1 USD und eigenem Ja folgt später.

### V-E FFmpeg-Arbeit in der Sandbox
L · Welle 35 · #432, Schritt 6 und Abschnitt „Ohne FFmpeg auf dem eigenen Server“ (Entscheidung 9). Ohne passendes FFmpeg laufen Kennzeichnung, Metadaten und Schnitte in der Sandbox, für Avatar-Folgen und für das Probevideo einer Person. Braucht V-B und mindestens einen Treiber.

- Vor dem Bau prüfen, ob die Umwandlung des Tons vor der Videobestellung ohne FFmpeg geht, ebenso, ob der Clip zu einer Meldung (#425) denselben Weg braucht.
- Nie ein Video ohne Kennzeichnung zeigen oder speichern; wie das Plugin das ohne FFmpeg prüft, legt die Zeile vor dem Bau fest.
- Die Sandbox zählt im gezeigten Höchstpreis und in den Grenzen.
- „Einsatzbereit“ beim Avatar-Dienst schließt dann die Sandbox ein, damit die Anzeige aus #492 folgt.
- `ffmpeg-skill` ist nur vermerkt, nicht entschieden.

### K-A Sendungstyp „Kommentar und Analyse“
L · Welle 31 · #16. Eigener Katalog, Regeln 1 bis 3 und 5 bis 7, Gegenpositionen aus den eigenen Quellen und auf Klick über die Gegenrecherche aus #451 (Regel 8). Vorgabe 4 Minuten, 1 bis 2 Moderatoren, je Sendung änderbar (Entscheidung 7).

### K-B Kommentar als Abschnitt in anderen Sendungen
M · Welle 34 · #16, Regel 4.

### E-A Anmeldung bei ElevenLabs
M · Welle 31 · #435 (Entscheidung 2). ElevenLabs registriert keine Anwendungen, sondern liest eine öffentlich abrufbare Anmeldedatei (nachgeprüft am 31.12.2026: `client_id_metadata_document_supported`, keine `registration_endpoint`).

- Öffentlich erreichbare Websites liefern die Datei selbst aus.
- Private Websites verwenden **eine** gemeinsame Datei und eine Rücksprungseite auf unserer GitHub-Pages-Seite (`seite/`), die zur eigenen Website weiterleitet. Die Seite zeigt das Ziel an und leitet erst nach einem Klick weiter; ohne den Prüfwert der Website ist der Code wertlos (PKCE).
- **Zuerst erproben**, ob ElevenLabs beide Wege annimmt (kostet nichts). Dafür müssen die Dateien veröffentlicht sein: eigenes Ja von Peter. Lehnt ElevenLabs ab, geht die Frage zurück an Peter.

### E-B ElevenLabs-Bilder und genau ein Bilddienst
L · Welle 32 · #435, Umsetzung 1 bis 8 samt „Kontingent und freie Bilder“.

### T-A Referenzbilder im Senderstil
M · Welle 32 · #444, Teil A. Höchstens vier Bilder, nur für den Sender, nicht für die KI-Bilder zu Meldungen.

### T-B Senderansage mit Senderstimme
M · Welle 33 · #444, Teil B (Entscheidung 4): kurze Ansage am Anfang und am Ende, Text frei, je Sendung einschaltbar, voreingestellt aus. Die Stimme gilt für den Sender; die KI-Kennzeichnung gilt auch für die Ansage. Ohne Schalter bleiben Sprechtext und Ton unverändert.

### Z-A Einstellung und Doppelmoderation im Text
M · Welle 32 · #463, Teil A (Entscheidung 3): „abwechselnd“ (voreingestellt), „gemeinsam bei Begrüßung und Schluss“, „durchgehend gemeinsam“, auch im Fachgespräch. Ergänzt in `sendungen.js` das Symbol aus S-A.

### Z-B Gemeinsames Startbild
L · Welle 33 · #463, Teil B.

### Z-C Video mit zwei Personen
L · Welle 34 · #463, Teil C. Gemeinsames Bild an das heutige Standardmodell, beide Stimmen in einer Tonspur; Rückfall: zwei Clips zusammengesetzt. **Ohne vorherigen Versuch** (Peter, 31.12.2026): Der Weg geht als **unerprobt** gekennzeichnet in 1.6 mit; der zweite kleine Versuch (zwei ähnliche Stimmen, mehrere Wechsel) folgt später mit eigenem Ja von Peter. Er läuft nur bei Sendungen mit „gemeinsam“ (ab Werk „abwechselnd“).

### F-A Ganze digitale Figur
M · Welle 33 · #465, Vorschlag A bis C. Das Startbild entsteht wie heute aus einem Bild der Person. Fehlen Seitenansicht oder ganze Figur, bietet der Assistent auf Klick ein Übersichtsbild an, mit Preis vorher (Entscheidung 6).

Dieselbe Zeile setzt #492 um, Vorschlag A bis D: Ist der Avatar-Dienst einsatzbereit, entfallen die Mund-Einstellungen. Gespeicherte Werte bleiben. Springt OpenHands ein und wurde der Mund nie eingestellt, erscheint ein Standbild. „Einsatzbereit“ kommt aus einer gemeinsamen Funktion, die V-E erweitern kann.

### M-A Moderation im Bild
M · Welle 35 · #482 (Entscheidung 8). Auswahl bei der Studioauswahl der Sendung, Platz in der Szene als Vorgabe und je Startbild, klarer Name für den Platz der eingeblendeten Figur. „In der Szene“ nur beim Avatar-Dienst; Renderer und `worker/` bleiben unverändert.

### N-A bis N-E Nachtrag aus 1.6.1
Peter, 31.12.2026: „Es gibt issues zu 1.6.1 / Können wir die noch an 1.6 hängen?“. Die Issues sind die Auftragsbeschreibung.

- N-A (M, Welle 36): #524, #526, #523. Land bei Yep weglassen (Planung: ein Filter schlösse Seiten ohne Ortsangabe aus). Die echte Testsuche klickt Peter selbst.
- N-B (L, Welle 37): #516, nach N-A. Die Namen der Werkzeuge bei ElevenLabs prüft Peter erst nach dem Release („ich teste nach dem release“, 31.12.2026); das hält nichts auf. Bis dahin ist offen, ob der ElevenLabs-Bilddienst bestellt; X-A nennt das als nicht geprüft.
- N-C (S, Welle 36): #528.
- N-D (M, Welle 37): #529 und #535, eine gemeinsame Stelle für den Hinweis im Verlauf.
- N-E (L, Welle 37): #533. Entschieden (Peter, 31.12.2026, Karte „Ja, abschalten mit Hinweis“): Das stille Ausweichen auf OpenHands bei Texten ist auch bei bestehenden Installationen aus; der Fehler wird angezeigt, je Verbindung wieder einschaltbar.

### N-F Abgelehntes Video verständlich melden
M · Welle 37 · #538 (Peter, 31.12.2026: „538 bitte auch noch“). Nach V-E und N-A, weil beide dieselben Dateien ändern. Die Inhaltsprüfung wird nicht gelockert, nichts wird von selbst neu bestellt.

### N-G Bildgröße und Videomodell beim Avatar-Dienst
L · Welle 38 · #541 (Peter, 31.12.2026: „#541 auch noch?“). Nach N-F, weil beide `Render/Avatar/`, `Anchor/` und `Clip/` ändern; dazu `Show/Readiness.php`. Teil A (Bildgröße je Modell mit eigenem Preis) und C (Schnitt mit mindestens 720p). Teil B ebenso (Peter, 31.12.2026, Karte „Ja, unerprobt mit“): LTX-2.3 Distilled als wählbares, **unerprobt** gekennzeichnetes Modell; HeyGen bleibt Standard. Kein bezahlter Versuch in dieser Zeile.

### X-A Abschluss
L · Welle 39 · Übersetzungen, `docs/rest.md`, `docs/datenschutz.md` (neu: Anthropic, OpenAI, ElevenLabs), `readme.txt`, Entwurf der Änderungsliste, Bericht `docs/abnahme-1.6.md` mit Peters Handprüfungen.

### R-A Release v1.6
S · Welle 39 · Peters Freigabe liegt vor (31.12.2026), erst nach bestandener Gesamtabnahme. Der Halt vom 31.12.2026 ist aufgehoben (Peter, 16:54 UTC: „jetzt haben wir dann alles drinnen. wenn grün: veröffentlichen“): Nach allen Zeilen und X-A wird bei grünen Prüfungen veröffentlicht. Neues kommt nur auf Peters Wunsch dazu.

## 5. Ausführung im Mischbetrieb

Vorschlag der Planung; Regeln in [`../arbeitsregeln.md`](../arbeitsregeln.md), Abschnitt 1. Für jede OpenHands-Zeile braucht der Wecker ein eigenes offenes Issue.

| Wer | Zeilen | Warum |
|---|---|---|
| OpenHands | S-A, P-A, V-A, T-A, Z-B, K-B, M-A, X-A | klar umrissene Dateien und Prüfungen |
| Claude | TO-A | Kosten und Renderwege |
| Claude | I-A | Workflow und Image |
| Claude | E-A, E-B | Anmeldung, Veröffentlichung, Kosten |
| Claude | K-A, T-B, Z-A | Regeln am Sprechtext, Kennzeichnung |
| Claude | V-B bis V-E, Z-C, F-A | Schlüssel und Kosten |
| OpenHands | N-C, N-D | klar umrissene Dateien und Prüfungen |
| Claude | N-A, N-B, N-E, N-F, N-G | Zugänge und Kosten |
| Claude | R-A | Release |

## 6. Entscheidungen (Peter, 31.12.2026, Karten)

| Nr. | Frage | Antwort |
|---|---|---|
| 1 | Was kommt in Version 1.6? | „Dazu die App (#305)“: die acht vorgemerkten Issues und #305. |
| 2 | Wie meldet sich ANH bei ElevenLabs an (#435)? | Anmeldedatei auch im Heimnetz. |
| 3 | Wann sind zwei Moderatoren gemeinsam im Bild (#463)? | Auch durchgehend. |
| 4 | Wo spricht die Senderstimme (#444)? | Ansage am Anfang und Ende. |
| 5 | Welche Sandbox beim zweiten Videoweg (#432)? | Anthropic und OpenAI. |
| 6 | Fehlende Ansichten der Figur erzeugen (#465)? | Ja, auf Klick mit Preis. |
| 7 | Länge und Moderatoren bei „Kommentar und Analyse“ (#16)? | 4 Minuten, 1 bis 2 Personen. |
| 8 | Moderation „in der Szene“ (#482): In welche Version, und für welche Videowege? | „1.6, nur Avatar-Dienst“, zusätzlich zu Entscheidung 1. |
| 9 | #432 und #492 in 1.6? (Nachricht, keine Karte) | „bitte 432 und 492 mitnehmen nach 1.6“. |
| 10 | Soll jeder Videoweg fal oder ElevenLabs nutzen? | „Ja, in 1.6“. |
| 11 | Was kommt von dort, und was ohne Stimme vom Dienst? (zwei Karten) | „Die Stimme“; „Piper springt von selbst ein“. |
| 12 | ElevenLabs auch direkt als Stimmdienst? | „Über fal, auch ElevenLabs-Stimmen“. |

## 7. Vor und während des Baus von Peter nötig

Jeweils einzeln, erst wenn es so weit ist:

| Was | Vor Zeile |
|---|---|
| Anmeldedatei und Rücksprungseite veröffentlichen | E-A |
| Bezahlter Versuch Anthropic, höchstens 1 USD (freigegeben; sobald Guthaben da ist, hält nichts auf) | – |
| Bezahlter Versuch OpenAI, höchstens 1 USD (später, hält nichts auf) | – |
| Zweiter Versuch mit zwei Stimmen (später, hält nichts auf) | – |
| Probefolgen ansehen (#463, #465) | Gesamtabnahme |
| Freiwillig: erste bezahlte Folge mit fal-Stimme auf OpenHands oder eigenem Server | TO-A |
| Freiwillig: bezahlter Versuch, ob das Bildmodell den Platz in der Szene trifft (#482) | M-A |

## 8. Gesamtabnahme

- Ohne neue Schalter verhält sich 1.6 wie 1.5; Update mit unveränderten Rechten. **Ausnahme:** Mit fal-Verbindung sprechen alle Videowege mit der fal-Stimme, das kostet je Folge.
- Die Abnahmepunkte aus #498.
- Die Abnahmepunkte aus #516, #523, #524, #526, #528, #529, #533, #535, #538 und #541.
- Ein unerprobter Sandbox-Treiber ist ab Werk aus und als „unerprobt“ gekennzeichnet; X-A nennt ihn im Abnahmebericht.
- Die Abnahmepunkte aus #16, #305, #432, #435, #444, #463, #465, #470, #472, #482 und #492, mit nachgestellten Antworten und ohne bezahlte Aufrufe.
