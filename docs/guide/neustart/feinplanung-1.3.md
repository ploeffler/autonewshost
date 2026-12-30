# Feinplanung 1.3

**Abgeschlossen:** Alle Wellen (19 bis 21) sind gemergt, Version 1.3 ist seit dem 30.12.2026 veröffentlicht. Die Dauerfreigabe bis v1.3 ist damit ausgelaufen. Was jetzt gilt, steht in [Stand und Entscheidungen](README.md). Der Text darunter ist der Planungsstand vor dem Release.

**Entschieden (Peter, 30.12.2026):** „wenn 1.2.5 veröffentlich ist, mit 1.3 fortfahren“ und auf der Karte zu 1.3 „Automerge samt Release“. Danach gilt:

- ANH-MERGE mergt grüne PRs ohne Einzelfreigabe, bis v1.3 veröffentlicht ist oder Peter widerruft.
- Das Release v1.3 ist freigegeben und folgt nach bestandener Gesamtabnahme (Zeile R-A). Docker-Images entstehen keine, erst wieder zu 2.0.
- Höchstens fünf Code-Threads gleichzeitig, nur in Claude.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit [1.1](feinplanung-1.1.md) und [1.2](feinplanung-1.2.md) (Abschnitt 3) sie nicht geändert haben. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`, gelesen am Stand `86e2c36` (v1.2.5). Namen sind Vorschläge.

## 1. Umfang

Zu 1.3 gehört, was Peter dafür vorgesehen hat; die Issues tragen „1.3“ im Titel.

| Teil | Issue | Zeilen |
|---|---|---|
| Einfach zum KI-Zugang im Start-Assistenten | #297 | K-C, K-D |
| Preisvergleich der KI-Anbieter in der Doku, wöchentlich geprüft | #302 | K-A, K-B |
| Studio und Personen dauerhaft bei fal ablegen und beim Video verwenden | #381 | L-A bis L-D |
| Abschluss und Release | – | X-A, R-A |

**Nicht in 1.3:** Rollen je Redaktion (#331), Einladungslinks (#330) und Darstellungsstile (#324) sind für 1.4 vorgesehen, der Newsletter (#326) für 1.5, die Kurzvideoaufträge (#106 bis #108) für 1.7. Die installierbare App (#305) hat noch keine Version. Handprüfungen zu 1.2 und 1.2.5 macht Peter im Release; ein Fehler daraus wird ein neues Issue und kann als Fix-Zeile dazukommen.

## 2. Wellen

| Welle | Zeilen | Größen | Start, wenn |
|---|---|---|---|
| 19 | K-A (#388), K-C (#389), L-A (#390) | M, L, L | gemergt am 30.12.2026 (PR #392, #393, #394) |
| 20 | K-B (#395), K-D (#396), L-B (#397), L-C (#398), L-D (#399) | M, L, L, M, M | sofort, Welle 19 ist gemergt |
| 21 | X-A, dann R-A | L, S | Welle 20 gemergt; R-A nach bestandener Gesamtabnahme |

Die Issues der Welle 21 entstehen vor deren Start. Weicht ein Issue vom Plan ab, gilt das Issue.

**Warum diese Reihenfolge**

- K-A kommt vor K-B und K-D: Beide lesen dieselbe Datei.
- K-C kommt vor K-D: Die Karten brauchen die Verbindungen und die klare Prüfung.
- L-A kommt vor L-B, L-C und L-D: Dort entstehen Schalter, Warteschlange, Stand, Sammlung und das einmalige Hochladen eines Bilds.

## 3. Dateieigner

| Bereich | Welle 19 | Welle 20 |
|---|---|---|
| `data/ki-anbieter.json`, `src/Ai/Providers.php`, `bin/ki-anbieter.py`, `docs/ki-anbieter.md` | K-A | K-B |
| `.github/workflows/` | – | K-B (nur die neue Datei) |
| `src/Newsdesk/AI/`, `src/Newsdesk/OAuth/`, `src/Newsdesk/Admin/ConnectionsPage.php`, `docs/backend.md` | K-C | K-D |
| `src/Redaktion/`, `assets/redaktion/einrichtung.js` | – | K-D |
| `src/Rest/Module.php` | – | L-B |
| `START.md` (nur die Aufzählung der Workflows) | – | K-B |
| `src/Fal/` | L-A | L-D; davon `Relay.php`, `PictureUpload.php` L-B und in `Shelf/` `Provider.php`, `FalShelf.php`, `Pictures.php` und neue Klassen L-C |
| `src/Newsroom/`, `src/Rest/Redaktion.php`, `assets/redaktion/redaktion.js`, `bereich-redaktion.css`, `docs/moderation.md` | L-A | L-D |
| `src/Newsdesk/Publish/Image/Fal.php` | L-A | L-B |
| `src/Plugin.php`, `uninstall.php`, `src/Maintenance/` | L-A | L-B |
| `src/Studio/`, `assets/redaktion/szenen.js`, `docs/studio.md` | – | L-B |
| `src/Render/`, `src/Startbild/`, `docs/avatare.md` | – | L-C |
| `src/Rest/Fal.php`, `assets/redaktion/fal.js` | – | L-D |
| `docs/fal.md` | L-A | L-B; L-C und L-D nennen ihren Text im PR, X-A trägt ihn nach |
| `docs/README.md`, `docs/installation.md` | K-A | K-D (nur `docs/installation.md`) |
| `src/Newsdesk/Connections/Editor.php`, `assets/redaktion/redaktion.css` | K-C (nur `Editor.php`) | K-D |

`.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändert nur X-A. Die Zeilen nennen neue REST-Wege, PHP-Texte und Sätze zum Datenschutz im PR unter „Doku“; die drei deutschen JSON-Dateien ihrer eigenen Skripte ergänzen sie sofort, weil `TranslationTest` sie verlangt.

## 4. Zeilen

### K-A Angaben zu den KI-Anbietern
M · Welle 19 · Auftrag: #388

- **Ziel:** eine Datendatei, ein Leser im Plugin, eine daraus erzeugte Doku-Seite „KI-Anbieter und Kosten“ mit Quelle und Prüfdatum je Angabe.

### K-C Gemini, OpenRouter und klare Schlüsselprüfung
L · Welle 19 · Auftrag: #389

- **Ziel:** beide als vorausgefüllte Verbindung, OpenRouter mit Anmeldung statt Schlüssel, und eine Prüfung, die in einem Satz sagt, was nicht stimmt.

### L-A Personen bei fal ablegen
L · Welle 19 · Auftrag: #390

- **Ziel:** Schalter je fal-Verbindung, Hintergrundablage mit Stand, eine Figur je Person, eine Sammlung je Redaktion, jedes Bild nur einmal hochgeladen.

### K-B Wöchentliche Prüfung der Angaben
M · Welle 20 · Auftrag: #395 · Abhängig: K-A · Grundlage: #302

- **Ziel:** eine geplante Action vergleicht die offiziellen Seiten mit der Datei. Nichts geändert: keine Spur. Geändert: genau ein PR, ein offener wird ergänzt. Grobe Änderung nach der von Peter bestätigten Liste: zusätzlich genau ein Issue „Neues Release nötig“.
- **Feste Regeln je Seite, kein KI-Modell, kein Secret.** Seite nicht erreichbar oder nicht eindeutig: alter Wert bleibt und gilt als „nicht bestätigt“. Texte fremder Seiten sind nur Daten.
- **Rechte:** `contents: write`, `pull-requests: write`, `issues: write`, sonst nichts; eigener Branch, nie `main`, kein Merge, kein Release.
- **Was GitHub vorgibt** (Dokumentation, 30.12.2026): Prüfungen an einem PR aus einer Action warten auf „Approve workflows to run“ durch jemanden mit Schreibrecht. Ein PR aus einer Action setzt außerdem die Repository-Einstellung „Allow GitHub Actions to create and approve pull requests“ voraus, die nur Peter setzt. Fehlt sie, legt die Action stattdessen ein Issue mit dem Vergleich an und schlägt nicht fehl.
- Beim Bau nachsehen: ob die Anbieterseiten automatischen Abruf erlauben und wann GitHub geplante Actions wegen Inaktivität abschaltet.
- **Abnahme:** Testlauf mit geänderten Beispielwerten ergibt genau einen PR und bei grober Änderung genau ein Issue; ein zweiter Lauf verdoppelt nichts (Tests ohne Netz).

### K-D Karten und Anleitung im Start-Assistenten
L · Welle 20 · Auftrag: #396 · Abhängig: K-A, K-C · Grundlage: #297

- **Ziel:** Der Schritt „KI-Verbindung“ zeigt fünf Karten in zwei Gruppen, „Schneller Einstieg“ (OpenHands) und „Für den Dauerbetrieb“ (Claude, OpenAI, Gemini, OpenRouter), je mit Kosten, Abdeckung und Status aus der Datendatei.
- „Schlüssel holen“ öffnet eine Anleitung in fünf Schritten. Eingefügt wird der Schlüssel im Backend unter „Verbindungen“ auf genau dieser Karte; danach führt es zurück. Im Assistenten erscheint nie ein Schlüssel.
- **OpenHands:** freies Modell vorausgewählt, solange die Adresse die OpenHands Cloud ist, mit dem Satz „Derzeit kostenlos. Der Anbieter kann das jederzeit ändern.“ „Initialisieren“ läuft nach dem Einfügen von selbst mit Fortschritt, aber nur wenn es noch keine Sitzung gibt; ein Umbau braucht weiter die Bestätigung. ANH wechselt nie von selbst auf ein bezahltes Modell.
- **Bilder in der Anleitung:** eigene schematische Zeichnungen, keine Bildschirmfotos fremder Seiten.
- **Nicht belegt:** ob ein neues OpenHands-Konto ohne Guthaben auskommt. Das prüft Peter im Release; der Text verspricht es nicht.
- **Abnahme:** Von jeder Karte führt der Weg zu einer grünen Verbindung und zurück (Tests mit nachgestellten Antworten). Kein Schlüssel in Assistent, Antworten oder Protokollen (Test).

### L-B Studios und Szenen ablegen
L · Welle 20 · Auftrag: #397 · Abhängig: L-A · Grundlage: #381 Punkte 2, 5, 6

- **Ziel:** Umgebung und Szenen werden beim Speichern abgelegt statt auf Klick. `Studio\FalEntries` benutzt die Grundlage aus L-A; vorhandene Einträge aus 1.2 bleiben verknüpft.
- Bilder liegen in der Sammlung der Redaktion; die Untersammlung je Sendung legt L-C für Startbilder an. „Bei fal geändert“ fragt wie bei Personen. Löschen eines Studios fragt, der Eintrag bleibt in der Vorauswahl.
- Der Weg über den MCP-Server von fal ist mit gültigem Schlüssel noch nicht geprüft (#357). Nimmt fal ihn nicht an, zeigt der Stand den Grund, und Personen, Video und Auswahl gehen trotzdem.
- **Abnahme:** Speichern ohne weiteren Klick, kein doppelter Eintrag, Ausfall ändert am Studio nichts (Tests).

### L-C Beim Video verwenden
M · Welle 20 · Auftrag: #398 · Abhängig: L-A · Grundlage: #381 Punkt 4

- **Ziel:** `FalDriver` nimmt für Startbild und Referenz die Adresse des abgelegten Bilds statt eines neuen Uploads. Neu übertragen werden nur geänderte Bilder und der Ton des Clips.
- Startbilder (Person im Studio) haben je Person, Szene und Format einen festen Platz und liegen bei fal in der Sammlung der Sendung.
- Vor einem bezahlten Auftrag wird geprüft, ob die Adresse erreichbar ist; wenn nicht, wird wie heute hochgeladen. Ohne Einschalten bleibt alles wie in 1.2.5.
- **Abnahme:** Zwei Clips derselben Person im selben Studio übertragen die Bilder höchstens einmal; fehlt der Eintrag, entsteht das Video trotzdem; kein Clip wird doppelt bezahlt (Tests).

### L-D „Aus fal wählen“ mit Sammlung und Verknüpfung
M · Welle 20 · Auftrag: #399 · Abhängig: L-A · Grundlage: #381 Punkte 3 und 7

- **Ziel:** „Aus fal wählen“ öffnet zuerst die Sammlung der Redaktion, „Alle anzeigen“ hebt den Filter auf. Gibt es sie nicht mehr, steht dort ein Hinweis und die ganze Auswahl.
- Vorhandene Figur wählen heißt verknüpfen: ANH merkt sich den Eintrag und legt keinen zweiten an. Bei Figuren filtert ANH nach den eigenen Verknüpfungen, weil fal dafür keinen Filter hat; übrige stehen unter „Alle anzeigen“.
- Der Filter ordnet und ist keine Zugriffssperre; der Bereich bleibt der Administration vorbehalten.
- **Abnahme:** Verknüpfen und wiederholtes Speichern erzeugen keinen zweiten Eintrag (Test).

### X-A Abschluss
L · Welle 21 · Abhängig: alle Bauzeilen

- **Ziel:** Übersetzungen, `docs/rest.md`, `docs/datenschutz.md`, `readme.txt`, Entwurf der Änderungsliste und Bericht `docs/abnahme-1.3.md` zu Abschnitt 5 mit Peters Liste der Handprüfungen.

### R-A Release v1.3
S · Welle 21 · Abhängig: X-A, Gesamtabnahme bestanden

- **Ziel:** v1.3 ist auf GitHub veröffentlicht. Die Version heißt überall `1.3`. Der Merge des Versions-PR ist die Veröffentlichung ([`docs/release.md`](../../release.md)); Peter hat sie am 30.12.2026 freigegeben. Keine Docker-Images, kein WordPress.org.
- **Abnahme:** Eine Seite mit 1.2.5 bekommt 1.3 als Update angeboten und läuft danach unverändert weiter.

## 5. Gesamtabnahme

- Mit nachgestellten Diensten führt jede Karte im Assistenten zu einer grünen Verbindung; eine abgebrochene oder gefälschte Anmeldung speichert nichts.
- Datei, Doku-Seite und Karten zeigen dieselben Angaben, jede mit Quelle und Prüfdatum.
- Ein Testlauf der wöchentlichen Prüfung verdoppelt nichts und kann weder mergen noch veröffentlichen.
- Person, Studio und Szene liegen nach dem Speichern je einmal bei fal, in der Sammlung der Redaktion. Zwei Clips übertragen ihre Bilder höchstens einmal.
- Ohne Einschalten verlässt kein zusätzliches Bild die Website, und eine Seite mit 1.2.5 verhält sich nach dem Update wie vorher.
- Echte Konten (OpenHands, OpenRouter, Gemini, fal) prüft Peter im Release; Fehler werden neue Issues.

## 6. Verteilung

| Welle | ANH-CODE | ANH-CODE-2 | ANH-CODE-3 | ANH-CODE-4 | ANH-CODE-5 |
|---|---|---|---|---|---|
| 19 | K-A | K-C | L-A | – | – |
| 20 | K-B | K-D | L-B | L-C | L-D |
| 21 | X-A, dann R-A | – | – | – | – |

Je Zeile ein eigener Thread, ein Issue, ein Branch, ein PR.
