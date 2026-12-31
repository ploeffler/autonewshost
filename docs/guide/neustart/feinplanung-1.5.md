# Feinplanung 1.5

**Abgeschlossen:** Alle Wellen (26 bis 30) sind gemergt, Version 1.5 ist seit dem 31.12.2026 veröffentlicht. Die Dauerfreigabe bis v1.5 ist damit ausgelaufen. Was jetzt gilt, steht in [Stand und Entscheidungen](README.md). Der Text darunter ist der Planungsstand vor dem Release.

**Stand:** **zum Bauen freigegeben** (Entscheidung Peter, 30.12.2026, Karte „Automerge samt Release“): Plan mergen, bauen, grüne PRs ohne Rückfrage mergen und v1.5 nach bestandener Gesamtabnahme veröffentlichen, ohne Docker-Images. Die Freigabe endet mit dem Release v1.5 (`../arbeitsregeln.md`, Abschnitt 6). Bezahlte Aufrufe, Änderungen an `seite/` und andere unumkehrbare Schritte sind nicht umfasst. Auftrag zur Planung: „v1.5 feinplanen“, „fragen einzeln hintereinander als karten bitte“.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit [1.1](feinplanung-1.1.md) und [1.2](feinplanung-1.2.md) (Abschnitt 3) sie nicht geändert haben. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`, gesichtet am Stand `0905445` (v1.4). Namen neuer Dateien, Felder und Zeilen sind Vorschläge. Höchstens fünf Coder gleichzeitig, bis Welle 27 nur in Claude, ab Welle 28 im Mischbetrieb (Abschnitt 2), keine Docker-Images (erst wieder zu 2.0).

## 1. Umfang

| Teil | Issue | Zeilen |
|---|---|---|
| Voreingestelltes Modell bei „OpenAI Images“ ist abgeschaltet | #436 | B-A |
| Sendername statt „autonewshost“ in `/redaktion/` | #446 | N-A |
| „Vom Webauftritt übernehmen“ zeigt nur passende Felder | #448 | W-A |
| fal nur noch über MCP, samt Videos, Ton und Bildern | #434 | F-A, F-B, F-C |
| Gegenrecherche „Deep-Search“ | #451 | D-A, D-B |
| „Clip erzeugen“ bei einer Meldung | #425 | C-A, C-B |
| Newsletter je Redaktion | #326 | L-A, L-B |
| Startbilder mit wählbarer Pose und Auswahl vorhandener Bilder | #460 | P-A, P-B |
| Abschluss und Release | – | X-A, R-A |

**Nicht in 1.5:** ElevenLabs als Bilddienst samt der Wahl genau eines Bilddienstes (#435, Entscheidung 7) ist auf 1.6 verschoben. Die Zeile E-A entfällt. Senderstil mit Referenzbildern und Senderstimme (#444) und der zweite Weg für Videos (#432) sind für 1.6 vorgesehen, die Kurzvideoaufträge (#106 bis #108) für 1.7. Die installierbare App (#305) hat noch keine Version.

## 2. Wellen

| Welle | Zeilen | Größen | Start, wenn |
|---|---|---|---|
| 26 | B-A, N-A, W-A, F-A, D-A | S, S, M, L, L | dieser Plan gemergt |
| 27 | F-B, F-C, D-B, C-A, P-A | L, M, M, L, M | Welle 26 gemergt |
| 28 | C-B, L-A, P-B | M, L, L | Welle 27 gemergt |
| 29 | L-B | M | Welle 28 gemergt |
| 30 | X-A, dann R-A | L, S | Welle 29 gemergt; R-A nach bestandener Gesamtabnahme |

**Ausführung ab Welle 28** (Entscheidung Peter, 31.12.2026: „die nächsten wellen schon im mischbetrieb“; Regeln: `../arbeitsregeln.md`, Abschnitt 1). Die Zuteilung ist ein Vorschlag der Planung.

| Zeile | Wer | Warum |
|---|---|---|
| P-B | OpenHands | Umfang und Prüfungen stehen in #460 |
| L-B | OpenHands | klar umrissene Anbindung an drei Plugins |
| X-A | OpenHands | Übersetzungen, Doku, Abnahmetests |
| C-B | Claude | Freigabe und Veröffentlichung |
| L-A | Claude | neue Rechte, Freigabe, öffentliche Ausgabe |
| R-A | Claude | Release |

**Warum diese Reihenfolge**

- B-A, N-A und W-A hängen von nichts ab. B-A behebt einen Fehler und steht darum vorn.
- F-A legt den Weg über MCP an; F-B (Aufträge, die Geld kosten) und F-C (KI-Anbieter) bauen darauf.
- D-B, C-B und L-A ändern Rollen, die Seite der Meldung oder das Profil der Redaktion. Je Welle gehört jede dieser Dateien nur einer Zeile.
- L-B braucht den fertigen Inhalt aus L-A.
- P-B ändert dieselben Dateien wie P-A und liest die Bibliothek von fal über den Weg aus F-A.

## 3. Dateieigner

| Bereich | Welle 26 | Welle 27 | Welle 28 |
|---|---|---|---|
| `src/Newsdesk/Publish/Image/OpenAIImage.php` | B-A | – | – |
| `src/Newsdesk/Publish/Image/Fal.php` | – | F-B | – |
| `src/Fal/` | F-A | F-B (nur `ImageMaker.php`, `SoundOrders.php`, `LoraUpload.php`) | – |
| `src/Render/Avatar/` | – | F-B | – |
| `src/Newsdesk/Connectors/`, `src/Newsdesk/AI/Connectors.php` | – | F-C | – |
| `src/Newsdesk/Check/`, `Grouping/`, `Data/`, `Run/`, `Fetch/` | D-A | – | – |
| `src/Roles/`, `src/Newsroom/` | – | D-B | L-A |
| `assets/redaktion/meldungen.js`, `src/Rest/Meldungen.php` | – | D-B | C-B |
| `assets/redaktion/redaktion.js`, `src/Rest/Redaktion.php` | – | D-B | L-A |
| `src/Clip/` (neu) | – | C-A | C-B |
| `src/Redaktion/Page.php`, `assets/redaktion/app.js`, `src/Style/` | N-A | – | L-A (nur `Redaktion/Page.php`) |
| `src/Startbild/`, `src/Studio/`, `src/Rest/Startbilder.php`, `src/Rest/SendungenPlanung.php`, `assets/redaktion/startbilder.js`, `szenen.js`, `docs/studio.md` | – | P-A | P-B |
| `src/Fal/Takeover.php`, `src/Rest/Fal.php`, `assets/redaktion/fal.js` | F-A | – | P-B |
| `src/Webauftritt/`, `src/Redaktion/SetupSteps.php`, `docs/backend.md` | W-A | – | – |
| `src/Plugin.php`, `src/Rest/Module.php`, `src/Maintenance/` | D-A | C-A | L-A |

Neue Tabellen oder Spalten legt je Welle nur die Zeile an, die `Data/` bzw. `Maintenance/` besitzt; braucht eine andere Zeile derselben Welle welche, stimmt sie das im Issue ab. `.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändert nur X-A; die Zeilen nennen ihre Texte im PR unter „Doku“ und ergänzen die deutschen JSON-Dateien ihrer eigenen Skripte sofort.

## 4. Zeilen

### B-A OpenAI Images auf ein laufendes Modell
S · Welle 26 · #436

- Neue Voreinstellung `gpt-image-2.5-flare`. **Entscheidung der Planung:** Nach [einer Zusammenstellung von Dritten](https://apidog.com/blog/gpt-image-2-5-flare-vs-sunburst-vs-gpt-image-2/) kostet es je Bild gleich viel wie `sunburst` und ist schneller. Preis (`PRICE`), Größe, Qualität und Antwortform vor dem Bau auf der Preisseite von OpenAI prüfen.
- Gespeicherte `gpt-image-1` wird einmalig umgestellt, andere Einträge bleiben. Die Statusprüfung nennt ein abgeschaltetes Modell.

### N-A Sendername in der Redaktion
S · Welle 26 · #446, wie dort beschrieben

### W-A Nur passende Felder beim Übernehmen
M · Welle 26 · #448, wie dort beschrieben

### F-A fal über MCP: eine Verbindung, Bibliothek
L · Welle 26 · #434 · Abhängig: –

- Personen, Studios, Szenen, Sammlungen und das Lesen der Bibliothek laufen über den MCP-Server mit der fal-Verbindung, ohne KI dazwischen. `Fal\Shelf\Provider` bleibt die Schnittstelle.
- Zuerst prüft die Zeile, welche Werkzeuge der Server anbietet (Bibliothek, Hochladen, Aufträge, Status, Preise). Fehlt eines, das ein bisheriger Aufruf braucht, kommt das vor dem Weiterbauen als Kommentar ins Issue und an Peter.
- Vorhandene Verknüpfungen bleiben, es entsteht kein zweiter Eintrag. Gelöscht wird bei fal nie.

### F-B fal über MCP: Videos, Ton und Bilder
L · Welle 27 · #434 · Abhängig: F-A

- Avatar-Videos, Ton, Bilder zu Meldungen, Studio- und Startbilder und LoRA laufen über MCP (Entscheidung 2).
- Preis vor dem Klick, Tages- und Monatsgrenzen und „unklar wird nie neu bestellt“ gelten unverändert. Beim Update laufende Aufträge werden zu Ende abgeholt.
- Der bisherige Weg wird erst entfernt, wenn der neue nachweislich läuft; der erste echte, bezahlte Lauf braucht Peters Ja.
- Freie Generierungen wie in #434: „voraussichtlich kostenlos“ anzeigen, Grenze erst bei `free: true` freigeben, nie das Modell wechseln.

### F-C fal-Verbindung für jeden KI-Anbieter
M · Welle 27 · #434 · Abhängig: F-A

- Der Konnektor fal benutzt die fal-Verbindung, ohne eigene Anmeldung. Voreingestellt nur Nachschlagen; Bezahltes und Ändern schaltet die Administration frei, Löschen nie.

### D-A Gegenrecherche: Suchen, prüfen, zählen
L · Welle 26 · #451

- `Check/ExternalSearch` wird angeschlossen und so umgebaut, dass die sieben Punkte unter „Warum Anschließen allein nicht reicht“ erledigt sind.
- Was zählt (Entscheidung 4): jede öffentliche Seite außer sozialen Netzwerken, Foren und Pressemitteilungsportalen, nur mit vollem Text; je Redaktion erlaubte und gesperrte Domains. Eigene Website, Meinungsartikel und dieselbe Agenturmeldung zählen nie.
- Übrige Vorschläge aus #451 gelten: eine Suche je Meldung nach 60 Minuten, Primärquelle als zweiter Schritt, Tagesgrenze je Redaktion und gesamt.
- Ohne Schalter keine Suche und keine Kosten. Der Probelauf zum Messen braucht Peters eigenes Ja.

### D-B Gegenrecherche: Rolle, Schalter, Anzeige
M · Welle 27 · #451 · Abhängig: D-A

- Virtuelle Rolle „Deep-Search“, die zwei Schalter je Redaktion, „Gegenrecherche starten“ an der Meldung, Prüfdetails. Entwürfe ohne Fund gibt nur ein Mensch frei.

### C-A Clip: Datensatz, Sprechtext, Bestellung
L · Welle 27 · #425

- Eigener Datensatz an der Meldung, ohne Sendung und Folge. Ablauf: Sprechtext, lesen und ändern, Preis, Klick. Vorgabe je Redaktion für Person, Studio und Format; eigene Tagesgrenze, ohne Grenze gesperrt.
- **Länge (Entscheidung 3):** Vorgabe 15 Sekunden, möglich 10 bis 20, der gesprochene KI-Hinweis zählt mit. Format 9:16, 16:9 wählbar.
- Zuerst der Avatar-Dienst, sonst OpenHands. Nichts wird doppelt bestellt.

### C-B Clip: Seite der Meldung, Freigabe, Veröffentlichung
M · Welle 28 · #425 · Abhängig: C-A, D-B

- Schaltfläche und Stand an der Meldung. **Freigabe (Entscheidung 5):** Wer Folgen freigeben darf, gibt frei; dann kommt der Clip in den Beitrag, auf soziale Kanäle nur, wenn man sie dabei anhakt. Eine Korrektur der Meldung macht den Clip veraltet.

### L-A Newsletter: Inhalt, Freigabe, Seite und Feed
L · Welle 28 · #326 · Abhängig: D-B

- Schalter und Termin je Redaktion, Wochenrückblick nur aus veröffentlichten Beiträgen, Mindestzahl an Themen, Recht „Newsletter betreuen“, Freigabe durch einen Menschen (virtuell nur, wenn eigens eingeschaltet), KI-Hinweis und Quellen fest. Ausgabe auch ohne Plugin als Seite und Feed.

### L-B Newsletter: MailPoet, Newsletter, FluentCRM
M · Welle 29 · #326 · Abhängig: L-A

- Alle drei (Entscheidung 6). Je Plugin zuerst in einer Testinstallation prüfen, ob Entwurf oder geplanter Versand mit der kostenlosen Fassung gehen; geht es nicht, meldet die Zeile das vor dem Bau.

### P-A Startbilder: Pose und Raumbild wählen
M · Welle 27 · #460, Teil A · Abhängig: –

- Pose als Vorgabe je Sendung und als Abweichung je Bild, auch ohne Pult; dazu ein anderes Bild desselben Studios als Raum. Szenenbilder bekommen eine Fassung „ohne Pult“.
- Ohne Auswahl bleibt jeder Prompt Zeichen für Zeichen gleich, und kein vorhandenes Bild wird veraltet. Keine bezahlten Aufrufe.

### P-B Startbilder und Studioszenen: vorhandene Bilder wählen
L · Welle 28 · #460, Teil B · Abhängig: P-A, F-A

- Quellen: Startbilder derselben Person, Studiobilder, Mediathek (nur mit `upload_files`), fal (nur Administration). Ein gewähltes Startbild gilt erst nach dem Übernehmen; die Prüfung wie beim Hochladen läuft auf dem Server, vorhandene Dateien werden nie gelöscht.
- Dazu die Wahl eines vorhandenen Bilds als Raum (#460, A4).
- **Pose aus einem Bild** (#460, A8; Peter: „ja, plus pose aus einem bild aus der collection übernehmen“): Nur die Körperhaltung wird übernommen, aus denselben Quellen. Vor dem Bau prüfen, ob das Modell die zusätzliche Vorlage annimmt und was sie kostet.

### X-A Abschluss
L · Welle 30 · Übersetzungen, `docs/rest.md`, `docs/datenschutz.md`, `readme.txt`, Entwurf der Änderungsliste, Bericht `docs/abnahme-1.5.md` mit Peters Handprüfungen.

### R-A Release v1.5
S · Welle 30 · Peters Freigabe liegt vor (30.12.2026), erst nach bestandener Gesamtabnahme. Der Halt vom 30.12.2026 („vor dder veröffentlichung noch auf ein issue warten bitte“, #460) ist aufgehoben: P-A und P-B sind gemergt, und Peter schrieb am 31.12.2026 „für prüfugen nicht warten“. Das Release wartet nicht auf seine Handprüfungen; sie stehen in Abnahmebericht und Changelog als nicht geprüft. CI und Gesamtabnahme bleiben Bedingung. Der Versions-PR nimmt die Dauerfreigabe wieder aus den Regeldateien.

## 5. Entscheidungen (Peter, 30.12.2026, Karten)

| Nr. | Frage | Antwort |
|---|---|---|
| 1 | Was kommt neben den fünf festen Punkten hinein? | Alle drei dazu: #446, #448, #435. |
| 2 | Auch die Videos bei fal über MCP? | Alles in 1.5. |
| 3 | Länge eines Clips (#425)? | 15 Sekunden, möglich 10 bis 20. 30 Sekunden waren ihm „viel zu lange“. |
| 4 | Welche Funde zählen als zweites Medium (#451)? | Alle außer Netzwerke, Foren und PR-Portale. |
| 5 | Wer veröffentlicht einen Clip? | Mit Freigabe. |
| 6 | Welche Newsletter-Plugins (#326)? | Alle drei. |
| 7 | ElevenLabs-Bilder (#435), da die Anmeldung scheitert? | Nach 1.6 verschieben; die andere Anmeldeart wird dort geplant. |
| 8 | Soll 1.5 jetzt gebaut werden, und wie wird gemergt? | Automerge samt Release. |
| 9 | Soll das Release v1.5 auf das Startbild-Issue (#460) warten? | Ja, das ist das Issue. Es kommt in 1.5, veröffentlicht wird erst, wenn P-A und P-B gebaut sind. |
| 10 | Reicht die Liste der Posen (#460)? | „ja, plus pose aus einem bild aus der collection übernehmen“. |
| 11 | Aus welchen Quellen darf man vorhandene Bilder wählen, auch für die Pose? | Wie vorgeschlagen: Startbilder der Person, Studiobilder, Mediathek mit Hochladerecht, fal nur Administration. |
| 12 | Wie wird weitergebaut? (Nachricht, keine Karte) | „die nächsten wellen schon im mischbetrieb“. |
| 13 | Wer startet und überwacht die OpenHands-Unterhaltungen? | Wecker auf deinem PC. |

## 6. Noch offen

| Was | Wer | Wirkt auf |
|---|---|---|
| Jeder bezahlte Lauf (Probelauf D-A, erster echter Lauf F-B), je einzeln | Peter | D-A, F-B |
| Wecker auf Peters PC einrichten (vor Welle 28) | Claude-Thread mit Zugriff auf den PC, Peter gibt den Zugriff frei | P-B, L-B, X-A |

**Geklärt (30.12.2026, installierte 1.4 mit Peters Konto):** fal nimmt den Schlüssel über MCP an. Nach einem hochgeladenen Szenenbild standen Umgebung und Totale auf „Bei fal abgelegt“. Daneben meldete das Studio eine Zeitüberschreitung nach 30 Sekunden; nach den Zeitgrenzen im Code stammt sie eher von der öffentlichen Schnittstelle (`Fal\Shelf\FalShelf`) als von MCP, das ist nicht nachgeprüft. F-A sieht sich das mit an. Die Werkzeuge für Videos, Ton und Bilder sind damit noch nicht geprüft.

**Geklärt (30.12.2026, ElevenLabs):** Die Anmeldung aus 1.4 scheitert mit „Der Anmeldeserver hat die Registrierung dieser Website nicht angenommen“. Die [Angaben des Anmeldeservers](https://api.us.elevenlabs.io/.well-known/oauth-authorization-server) nennen keine `registration_endpoint`, sondern nur `client_id_metadata_document_supported`. ANH meldet sich bisher nur mit dynamischer Registrierung an (`Newsdesk\OAuth\Link`). Für 1.6 ist zu klären, wie das bei nicht öffentlich erreichbaren Websites gehen kann.

## 7. Gesamtabnahme

- Ohne neue Schalter verhält sich 1.5 wie 1.4; Update von 1.4 mit unveränderten Rechten.
- fal: Person, Studio, Sammlung, Bild, Ton und Video über MCP mit nachgestellten Antworten; vorhandene Einträge bleiben die einzigen.
- Gegenrecherche, Clip und Newsletter: die Abnahmepunkte aus #451, #425 und #326. Startbilder: die aus #460. Keine bezahlten Aufrufe beim Bauen und Prüfen.
