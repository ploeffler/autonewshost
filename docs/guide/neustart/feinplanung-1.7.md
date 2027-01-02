# Feinplanung 1.7

**Stand:** 02.01.2027, **wird gebaut**. Entscheidung Peter, 02.01.2027: „mergen / v1.6.8 als zwischenrelease herausbringen, danach gleich weitermachen bis 1.7 / automerge bis zum ziel / v1.7 dann auch veröffentlichen“. Bau, Automerge und die Releases v1.6.8 und v1.7 sind damit freigegeben ([Arbeitsregeln](../arbeitsregeln.md), Abschnitt 6). Bezahlte Läufe und Löschen sind nicht freigegeben.

Grundlage: `main` mit v1.6.7 (`a957363`). Der Code wurde nur gelesen, nichts ausprobiert. Dateinamen neuer Teile sind Vorschläge und werden vor jeder Welle erneut geprüft. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md) und die [Arbeitsregeln](../arbeitsregeln.md), soweit diese Datei nichts anderes sagt. Die Issues sind die Auftragsbeschreibung; wo sie Fragen offen lassen, gilt bis zu einer Entscheidung von Peter ihr eigener Vorschlag.

## 1. Umfang

| Block | Issues | Zeilen |
|---|---|---|
| Fehler | #619, #620, #664, #667 | F |
| Vorarbeit: große Skripte teilen | – | U |
| Redaktion, Produktion, Spezialredakteure | #665, #666, #670, #673 | R, P, S, A |
| Wetter | #671, #672 (ohne Großwetterlage) | W |
| Auswertung Ressorts | #674 | E |
| Senderkennung, eigene Medien | #668, #669 | K, M |
| Neue Sendung mit Assistent | #627 | N |
| Eigene Stimme | #616 | T |
| Diskussion | #621, #622, #623, #626 | D, G |
| Kurzvideo zu einem Thema | #106, #107, #108 | H |
| Beitragsarten und Schnittplan | #617, Teile A und A2 | B, C |
| Abschluss | – | X, R-A |

**Entscheidung Peter, 02.01.2027:** Alles Vorgemerkte gehört in 1.7 (Karte „Gehört wirklich alles Vorgemerkte in Version 1.7?“, Antwort **„Ja, alles in 1.7“**). Das gilt auch für #666, #668 bis #671 und #673, wo „1.7“ bis dahin nur angenommen war.

**Nicht in 1.7:** #617 Teile B und C (fal-Workflows, erst nach einem bezahlten Versuch), #594, #595, #597, #637 und die Großwetterlage aus #672 (1.8); #625, #631, #632, #633, #640, #641 (ohne Version). Aus 1.6.7 offen und hier nicht enthalten: Schnittstelle zum Anliefern und weitere Bildfunktionen der Partnerredaktion (#635), Handprüfungen.

## 2. Wie geschnitten ist

1. **Eine Zeile, eine Sache:** eine Unterhaltung, ein Issue, ein PR. Nur Größe S oder M, nie L.
2. **Richtwert je Zeile:** höchstens etwa vier Quelldateien samt Tests. Wird es mehr, teilt der Codeboss die Zeile vor dem Start.
3. **Erst Logik, dann Oberfläche:** Jede Zeile lässt sich allein mergen. Vor der Oberflächenzeile ist nichts Halbes sichtbar, und bestehende Sendungen verhalten sich unverändert (Test).
4. **Reine Verschiebungen sind eigene Zeilen** (U), ohne jede Änderung am Verhalten.
5. **Dateien je Welle disjunkt.** `.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändern nur die X-Zeilen. Jede Zeile ergänzt die deutschen JSON-Dateien ihrer eigenen Skripte sofort.
6. **Prüfen je PR:** Lint, Unit-Tests und die gezielten Tests der Zeile; keine volle WP-Suite (Arbeitsregeln 4.3). Neue Tests sind Unit-Tests, wo es geht, und rendern kein Video, wenn das Bild nicht geprüft wird.
7. **Kein bezahlter Aufruf.** Nachgestellte Antworten; Ungeprüftes steht im PR als „nicht live geprüft“.

## 3. Zeilen

### Fehler und Vorarbeit

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| F-1 (#619) | Leerraum und BOM vor `<?xml` entfernen, auch bei der Feed-Suche | `src/Newsdesk/Fetch/Fetcher.php`, Quellensuche | S |
| F-2 (#620) | Abfrageteile ohne `=` gehören zur Kennung; alle anderen Kennungen bleiben gleich | `src/Newsdesk/Fetch/Url.php` | S |
| F-3 (#664) | OpenAI-Sandbox: die drei Feldnamen, neue Kennung, strengere Tests | `src/Render/Sandbox/OpenAi.php` | S |
| F-4 (#667) | Block zeigt nur Sendungen der gewählten Redaktion | `src/Episode/Broadcasts.php`, `assets/player-blocks.js` | S |
| U-1 | `sendungen.js` teilen: Liste, Sendung, Folge | `assets/redaktion/sendungen.js`, neu `sendung.js`, `folge.js`, `src/Redaktion/Page.php` | M |
| U-2 | `redaktion.js` teilen: Quellen, Team, Profil | `assets/redaktion/redaktion.js`, neu `quellen.js`, `team.js`, `profil.js`, `src/Redaktion/Page.php` | M |

U-1 und U-2 ziehen auch die deutschen JSON-Dateien um (sie hängen am Dateinamen des Skripts).

### Redaktion, Produktion, Spezialredakteure

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| P-1 (#666) | Überschrift „Sendungen“, Kopfzeile je Sendung, Einrückung, kompakte Zeilen | `rollen.js`, `redaktion.css` | S |
| P-2 (#666) | Modell und Bildgröße im Block des Wegs, ein Speichern je Bereich | `rollen.js`, `src/Rest/Produktion.php` | M |
| R-1 (#670) | Reiter „Meldungen“ mit der vorhandenen Liste | `redaktion.js`, `meldungen.js` | S |
| R-2 (#670) | Reiter „Folgen“, seitenweise | `redaktion.js`, neu `folgen.js`, `src/Rest/SendungenFolgen.php` | S |
| S-1 (#665) | Art auf der Teamseite wählen bzw. einmal nachtragen; Stelle, an der jede Logik ihre Einstellungen einhängt | `team.js`, `spezial.js`, `src/Special/` | M |
| S-2 (#665) | Wetter und Sprüche auf der Seite des Redakteurs, Menüeinträge weg, alte Links leiten um | `wetter.js`, `spruch.js`, `src/Weather/Module.php`, `src/Saying/Module.php` | S |
| S-3 (#665) | Dasselbe für „Heute vor“ und Partner; Eintrag „Spezialredakteure“ weg | `heute-vor.js`, `partner.js`, `src/OnThisDay/Module.php`, `src/Partner/Module.php`, `src/Special/Module.php` | S |
| A-1 (#673) | Knopf „Abrufen“ nur für die Partnerquellen der Redaktion, mit Sperre | `src/Partner/Api.php`, `partner.js` | S |

### Wetter

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| W-1 (#671) | Ersatztext sprechbar: Wochentage, gerundet, feste Wörter je Schwelle, ähnliche Orte gemeinsam | `src/Weather/Speech.php`, `Material.php` | S |
| W-2 (#671) | Skriptredaktion formuliert; Zahlen, Orte und Wertwörter werden geprüft, sonst Ersatztext | `src/Weather/`, Anschluss in `src/Script/` | M |
| W-3 (#672) | Liste Kontinent, Land, Bundesland bzw. Kanton mit Orten; Quelle und Lizenz im PR | neue Datendatei, `src/Weather/Places.php` | S |
| W-4 (#672) | Gebiet in Stufen wählen, Vorauswahl Landeshauptstädte, Dienst je Gebiet | `wetter.js`, `src/Weather/Settings.php`, `Api.php` | M |
| W-5 (#672) | Grafiken ankreuzen; bestehende Sendungen behalten ihre zwei | `wetter.js`, `src/Weather/Settings.php`, `Material.php` | S |
| W-6 (#672) | Neue Grafiken zeichnen: Niederschlag, Wind, Temperaturverlauf | `worker/anh_render/weather.py`, `cards.py` | M |

### Auswertung Ressorts (#674)

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| E-1 | „Noch nicht geprüft“ getrennt von „ohne Ressort“; vorläufiges Ressort ohne KI | `src/Newsdesk/Stats/` | M |
| E-2 | Nach späterer Prüfung neu zählen; Rubriken der Quellen den Ressorts zuordnen | `src/Newsdesk/Stats/`, `Publish/Sections.php` | M |
| E-3 | Knopf „Ressorts nachziehen“ unter Wartung › Reparatur, ohne KI; alte Tage nur umbuchen | Wartungsseite, neue Reparaturklasse | S |
| E-4 | Anzeigen, wie viele Ereignisse an Medienzahl, Tageslimit oder 48 Stunden hängen | `src/Newsdesk/Stats/`, Anzeige | S |

### Senderkennung (#669) und eigene Medien (#668)

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| K-1 | Block „Kennung“ im Profil der Redaktion: Bild oder Text, Ecke, Größe | `src/Newsroom/`, `src/Rest/Redaktion.php`, `profil.js` | M |
| K-2 | Je Sendung „Wie die Redaktion“, „Eigene“ oder „Keine“; eine Stelle, die die Kennung bestimmt | `src/Show/`, `src/Rest/Sendungen.php`, `sendung.js` | S |
| K-4 | Eigener Server und Render-Skripte zeichnen die Kennung, Pflichtangaben bleiben frei | `src/Render/Local/`, `src/Studio/RenderData.php`, `worker/` | M |
| K-3 | Vorhandene Studio-Logos übernehmen, Logo-Felder im Studio entfernen | `src/Studio/`, `studio-seite.js` | M |
| K-5 | Beide Wege des Avatar-Dienstes zeichnen die Kennung | `src/Render/Avatar/` | M |
| M-1 | Bild mit Anzeigedauer, Quelle und Recht; daraus ein kurzes Video | `src/Show/Videos.php`, `src/Script/OwnVideo.php`, `src/Rest/Videos.php` | M |
| M-2 | „Eigene Medien“: Bild wählen, Dauer, Pfeile, Hinweis beim Weg ohne eigene Medien | `videos.js`, `sendung.js`, `folge.js` | M |

### Neue Sendung mit Assistent (#627)

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| N-1 | Fragen zu Typ, Takt, Länge, Moderation; vor „Anlegen“ wird nichts gespeichert | `sendungen.js`, neu `sendung-neu.js` | M |
| N-2 | Übersicht mit Kostenschätzung oder „unbekannt“ | `src/Usage/Forecast.php`, REST, `sendung-neu.js` | S |
| N-3 | Feld „frei eintippen“; KI füllt nur vorhandene Werte | `sendung-neu.js`, REST | S |
| N-4 | Start-Assistent nutzt denselben Ablauf | `src/Redaktion/Setup*.php`, `einrichtung.js` | S |

### Eigene Stimme (#616)

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| T-1 | Eigene Stimmen speichern; **eine** Stelle sagt, welche Stimmen eine Person hat | `src/Render/Avatar/` und die Abfragen laut Issue | M |
| T-2 | Vorhandene Stimme aus fal übernehmen (Aufträge oder Kennung), mit Einwilligung | `stimme.js`, `src/Rest/Stimme.php`, `src/Fal/` | S |
| T-3 | Aufnahme prüfen, Einwilligung, Preis, Klon-Auftrag genau einmal | neue Klassen in `src/Render/Avatar/`, REST | M |
| T-4 | Hörprobe mit dem Sprechmodell, übernehmen oder verwerfen, Aufnahme löschen | `stimme.js`, Klassen aus T-3 | M |

### Diskussion

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| D-1 (#623) | Reihung der drei Themen ohne KI | `src/Selection/` | S |
| D-2 (#623) | Wahl unter „Heute“ mit Frist, Einstellung je Sendung | `src/Rest/Heute.php`, `heute.js`, `sendung.js` | M |
| D-3 (#621) | Einstellung „als Grafik mit Stimme“; für Faktenstand und Zusammenfassung nur Ton bestellen | `src/Script/Discussion.php`, `src/Render/Core/JobFactory.php` | M |
| D-4 (#621) | Tafeln mit Quellen zeichnen | `worker/anh_render/cards.py`, `src/Render/Local/` | M |
| D-5 (#626) | Deep-Search sucht Positionen, je Sendung einschaltbar | `src/Newsroom/DeepSearch.php`, `src/Newsdesk/Check/` | M |
| G-1 (#622) | Gastantwort einer Frage zuordnen und in der Runde einsetzen (Upload durch die Redaktion) | `src/Script/`, `src/Show/Videos.php`, `folge.js` | M |
| G-2 (#622) | Übliche Handyvideos annehmen oder vorher klar sagen, was zu tun ist | `src/Video/` | S |
| G-3 (#622) | Einladung mit persönlichem, befristetem Link und Mail | neu `src/Guest/` | M |
| G-4 (#622) | Seite zum Hochladen mit Einwilligung | `src/Guest/` | M |
| G-5 (#622) | Frist ohne Antwort, Widerruf, Löschfristen, nie automatische Freigabe | `src/Guest/`, `src/Approval/` | S |

### Kurzvideo zu einem Thema (#106 bis #108)

Die Texte von #107 und #108 stammen aus der Python-Fassung. Vor Welle 60 überträgt der Codeboss sie auf das Plugin.

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| H-1 (#106) | Auftrag „Thema an Mitarbeiter“ als Datensatz ohne Folge, mit Stand | `src/Clip/`, `src/Reel/` | M |
| H-2 (#106) | Skript aus geprüften Meldungen mit Quellen; ohne Belege hält der Auftrag an | `src/Clip/Text.php`, Anschluss `src/Selection/` | M |
| H-3 (#106) | Video über den Clip-Weg, getrennte Freigabe, Kosten und Limits | `src/Clip/` | M |
| H-4 (#106) | Oberfläche: beauftragen, ansehen, freigeben | neu `auftrag.js`, REST | M |
| H-5 (#107) | Fertiges Kurzvideo in eine Sendung übernehmen | `src/Script/OwnVideo.php`, `folge.js` | S |
| H-6 (#108) | Themengruppe als Eingang | `src/Clip/`, `auftrag.js` | S |
| H-7 (#108) | Eigener Beitrag als Eingang, ohne vorgetäuschte Bestätigung | Eingang, REST, `auftrag.js` | M |
| H-8 (#107) | Weitere Ausgabeformate | `src/Reel/` | S |

### Beitragsarten und Schnittplan (#617)

| Zeile | Inhalt | Dateien | Gr. |
|---|---|---|---|
| B-1 | Fünf Beitragsarten als Dateien, mit Prüfung; noch keine Oberfläche | neu `src/Piece/`, `assets/piece-types/` | S |
| B-2 | Formular mit fünf Angaben und Preisanzeige | neu `beitrag.js`, REST | M |
| B-3 | Ausführen mit vorhandenen Bausteinen, nichts doppelt bestellen | `src/Piece/`, `src/Clip/Way.php` | M |
| C-1 | Schnittplan als Datensatz, aus dem Skript nach Vorlage, ohne KI | neu `src/Plan/` | M |
| C-2 | Ansicht mit Clips, Bildern, Längen, Gesamtpreis | neu `schnittplan.js`, REST | M |
| C-3 | Modell je Clip nach festen Regeln, Eigenschaften je Modell an einer Stelle | `src/Plan/`, `src/Render/Core/Models.php` | S |
| C-4 | Bilder einmal bestellen, erst nach „Übernehmen“ Videos | `src/Plan/`, `src/Render/Core/` | M |
| C-5 | Endbild bei den Modellen, die eines annehmen | `src/Render/Avatar/`, `src/Plan/` | S |
| C-6 | KI-Vorschlag mit Prüfung, sonst Vorlage | `src/Plan/`, `src/Ai/` | M |
| C-7 | Von Hand ändern und als Vorlage speichern | `schnittplan.js`, `src/Plan/` | M |

### Abschluss

| Zeile | Inhalt | Gr. |
|---|---|---|
| X-1 | `.pot`, Deutsch (alle drei), `readme.txt` | M |
| X-2, X-3, X-4 | Neue Texte in den maschinellen Sprachen, je ein Drittel | M |
| X-5 | `docs/`, Browserprüfung, Gesamtabnahme `docs/abnahme-1.7.md` | M |
| R-A | Versions-PR 1.7.0, Vollprobe | S |

## 4. Wellen

**Laufender Start** (Entscheidung Peter, 02.01.2027, Karte „Zeilen laufend starten oder Wellen beibehalten?“: „Laufend starten“): Jede Zeile startet, sobald ihre Vorgänger gemergt sind und keine laufende Zeile dieselben Dateien ändert; höchstens fünf Coder und der Merger. Die Wellen unten geben nur noch die Reihenfolge an, und welche Zeilen Vorgänger sein können.

| Welle | Zeilen |
|---|---|
| 52 | F-1, F-2, F-3, F-4, U-1 |
| 53 | U-2, P-1, W-1, E-1, D-1 |
| 54 | R-1, S-1, P-2, W-2, E-2 |
| 55 | R-2, S-2, S-3, W-3, E-3 |
| 56 | A-1, W-4, K-1, M-1, E-4 |
| 57 | W-5, K-2, T-1, N-1 |
| 58 | W-6, K-4, M-2, T-2, N-2 |
| 59 | K-3, K-5, D-2, N-3, G-2 |
| 60 | D-3, H-1, B-1, T-3, N-4 |
| 61 | D-4, H-2, B-2, T-4, C-1 |
| 62 | D-5, H-3, B-3, C-2, C-3 |
| 63 | G-1, H-4, H-6, C-4, C-5 |
| 64 | G-3, H-5, H-7, C-6 |
| 65 | G-4, H-8, C-7 |
| 66 | G-5 |
| 67 | X-1 |
| 68 | X-2, X-3, X-4, X-5 |
| 69 | R-A |

Das sind 73 Zeilen. **Nach Welle 52 kommt das Zwischenrelease 1.6.8** mit den vier Fehlern (Entscheidung Peter, 02.01.2027): eine Zeile R-B setzt die Version, ihr Merge ist nach grüner Vollprobe die Veröffentlichung. Welle 53 wartet darauf nicht.

## 5. Ablauf und Grenzen

- **Annahme:** gebaut wird wie bei 1.6.7: Coder und Merger bei OpenHands, Codeboss bei Claude, nur das kostenlose Modell.
- **Engpass:** höchstens 20 Sandbox-Starts und 30 Läufe am Tag (Arbeitsregeln, Abschnitt 1). 73 Zeilen brauchen damit mindestens vier Tage, mit Nachbesserungen mehr.
- **Gegenlesen** durch den Codeboss: alle Zeilen mit Rechten, Kosten, Bestellungen, Uploads oder Freigaben (F-3, M-1, T-2 bis T-4, D-3, D-5, G-3 bis G-5, H-3, H-7, B-3, C-4, C-6).
- **Je Zeile ein eigenes Issue**, angelegt vom Codeboss, wenn die Welle fällig ist, mit Dateiliste und Abnahmepunkten aus dem Sammelissue.
- **Merge und Release:** Dauerfreigabe bis v1.7 ([Arbeitsregeln](../arbeitsregeln.md), Abschnitt 6).

## 6. Was Peter vor dem jeweiligen Schritt entscheidet

Jede Frage kommt einzeln, wenn sie fällig ist.

| Wann | Entscheidung | Vorschlag |
|---|---|---|
| vor Welle 52 | Bau freigeben, mit oder ohne Automerge und Release | entschieden: ja, mit beidem |
| vor Welle 52 | Fehlerrelease 1.6.8 nach Welle 52? | entschieden: ja |
| vor Welle 52 | Wellen beibehalten oder jede Zeile starten, sobald ihre Vorgänger gemergt sind | entschieden: laufend starten |
| vor Welle 56 | Kennung ohne Einstellung: keine oder weiter das Autonewshost-Logo | Logo wie heute |
| vor Welle 58 | Bestehen „Intro“ und „Outro“ am Studio weiter, neben #109 bis #111 | bestehen lassen |
| vor Welle 60 | Bezahlter Versuch zur eigenen Stimme (rund 1,60 USD) | ja, vor T-3 |
| vor Welle 60 | Kurzvideo auch zu einem Thema ohne Meldungen | erst recherchieren, ohne Belege kein Video |
| vor Welle 63 | Bezahlter Versuch zum Endbild und Modellwechsel (rund 0,60 USD) | ja |
| jederzeit | OpenAI-Sandbox am echten Konto bestätigen (F-3) | mit Höchstbetrag |
