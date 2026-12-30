# Feinplanung 1.2

**Abgeschlossen:** Alle Wellen (12 bis 18) sind gemergt, Version 1.2 ist seit dem 30.12.2026 veröffentlicht. Die Dauerfreigabe bis v1.2 ist damit ausgelaufen, und die Docker-Regel unten ist ersetzt: Images erst wieder zu 2.0. Was jetzt gilt, steht in [Stand und Entscheidungen](README.md). Der Text darunter ist der Planungsstand vor dem Release.

**Entschieden (Peter, 29.12.2026):** „danach feinplanen mit max 5 codern in claude, kein mischbetrieb / automerge bis ziel / v1.2 veröffentlichen“ und „bei diesen releases docker immer bauen, nur bei dreistelligen nicht“. Danach gilt:

- Gebaut wird mit höchstens fünf Code-Threads gleichzeitig, nur in Claude.
- ANH-MERGE mergt grüne PRs ohne Einzelfreigabe, bis v1.2 veröffentlicht ist oder Peter widerruft.
- Am Ende stehen das Release v1.2 und die Docker-Images dazu (Zeile R-A). Bei dreistelligen Versionen wie 1.2.1 entstehen keine Images.
- **Freigabe zum Veröffentlichen mit Bedingung** (Peter, 30.12.2026): „Wenn 338 gefixed ist, dann ist 1.2 frei“. Damit endet sein Halt vom selben Tag, sobald #338 behoben ist. Umfang, Wellen und Gesamtabnahme bleiben; R-A folgt danach.

Alle hier genannten Teile gehören verbindlich zu Version 1.2. Verbindlich ist der Umfang. Zuschnitt, Reihenfolge und Einzelheiten sind Planung; was noch entschieden werden muss, steht in Abschnitt 5.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit [Feinplanung 1.1](feinplanung-1.1.md) sie nicht geändert hat. Namen und Dateien sind Vorschläge; der Code-Thread gleicht sie mit dem Ist-Stand ab.

## 1. Umfang

| Teil | Zeilen | Einzelheiten |
|---|---|---|
| Sendungstypen, mehrere Moderatoren, virtuelle Diskussion, eigenes Video als Baustein (#112) | S-A bis S-G | [`sendungstypen.md`](sendungstypen.md); S-F und S-G in Abschnitt 4 |
| Start-Assistent, „Vom Webauftritt übernehmen“ (#125) | V-A bis V-E | [`start-assistent.md`](start-assistent.md) |
| Zugänge je Redaktion | Z-A, Z-B, Z-C | [`zugaenge-je-redaktion.md`](zugaenge-je-redaktion.md) |
| Avatar-Importe (LoRA, fal) | I-A bis I-C | [`avatar-importe.md`](avatar-importe.md) |
| Videos mit News-Anchor und Studio, Qualitätskontrolle (#49) | N-A bis N-H | Issues #288 und #49, Zuschnitt in Abschnitt 4 |
| Seiten für Videos, Nachrichten und Sendungsinhalte, Stil in Blocksy | M-A bis M-D | [`sendungsseiten.md`](sendungsseiten.md) |
| Permalinks im Docker-Image | P-A | Issue #289 |
| Fix: Sendungen finden keine Meldungen | F-A | Issue #338, Auftrag als Kommentar dort |
| Neue Quellen laden den Artikeltext | F-B | Issue #374 |
| Abschluss | X-A, X-B | Abschnitt 4 |

**Nachgetragen (Peter, 29.12.2026):** #49 als Zeile N-G, #112 als Zeilen S-F und S-G und #125 als Zeile V-E. Auch sie sind mit 1.2 zum Bauen freigegeben.

**Nicht in 1.2:** Agent SDK von fal, frei gebaute Studios mit Kameras, Licht und Plätzen (#91). #91 wird durch N-D nur zum Teil erfüllt und bleibt offen.

## 2. Wellen

| Welle | Zeilen | Größen | Start, wenn |
|---|---|---|---|
| 12 | S-A, S-B, Z-A, V-C, P-A | M, L, L, M, S | gemergt am 29.12.2026 |
| 13 | S-C, V-A, I-A, N-A, M-A | L, L, L, L, L | gemergt am 29.12.2026 |
| 14 | S-D, V-B, I-C, N-D, Z-B | L, L, L, L, L | gemergt am 30.12.2026 |
| 15 | S-E, N-B, N-C, M-B, M-C | L, L, L, M, L | gemergt am 30.12.2026 |
| Fix | F-A (#338) | M | gemergt am 30.12.2026 |
| 16 | N-E, N-G, I-B, M-D, Z-C | L, L, L, M, M | gemergt am 30.12.2026 |
| 17 | N-F, N-H, V-E, dann V-D | L, M, L, L | gemergt am 30.12.2026 |
| 18 | S-F und X-B, dann S-G, dann X-A, dann F-B, dann R-A | L, M, L, L, S, S | Welle 17 gemergt; S-G nach S-F; X-A nach S-G und X-B; F-B nach X-A; R-A nach F-B, bestandener Gesamtabnahme und behobenem #338 |

Innerhalb einer Welle laufen die Zeilen parallel, höchstens fünf. P-A hängt von nichts ab.

**Warum diese Reihenfolge**

- S-A und S-B kommen zuerst: Ohne zweite Stimme und ohne Sprecher im Sprechtext nützen neue Typen wenig.
- Z-A kommt vor I-A, weil beide die Verbindungen ändern.
- S-C kommt vor I-C und I-C vor N-B, weil alle drei am Rendern arbeiten.
- N-A kommt vor N-C und N-D: Ohne Senderstil fehlt den Prompts die oberste Ebene.
- N-C kommt vor I-B: Der LoRA-Import nutzt dieselbe Auswahl von Porträts.
- N-G kommt nach N-B: Geprüft und ersetzt werden einzelne Clips, die es erst dann gibt.
- N-H kommt nach N-D und N-E, weil sie dieselben Studio-Dateien ändert und deren Szenenbilder überträgt.
- S-F und S-G kommen nach allen anderen Bauzeilen, weil S-G Sprechtext, Sendung und Rendern zugleich ändert. X-B läuft neben S-F, weil sie nur Anleitungen, Bezeichnungen und Farben ändert.
- V-E kommt nach N-A, V-A und V-B, weil sie deren Felder ausfüllt, und vor V-D, das vom Assistenten ins Backend zu V-E verlinkt.
- V-D kommt fast zuletzt, weil der Assistent nur zusammensetzt, was die anderen Zeilen gebaut haben.

## 3. Gemeinsame Regeln für 1.2

- **Dateieigner:** Je Welle ändert nur eine Zeile dieselben Dateien.

| Bereich | Reihenfolge der Eigner |
|---|---|
| Sprechtext (`src/Script/`) | S-B, V-A, S-D, S-E, S-G |
| Sendungstypen und Sendung (`src/Show/`) | S-B, S-D, S-E, N-E, N-F, S-G |
| Rendern (`src/Render/`, `worker/anh_render/`) | S-A (nur Stimmen), S-C, I-C, N-B, N-G, N-F, S-G |
| Verbindungen (`src/Newsdesk/Connections/`) | Z-A, I-A, Z-B (ohne `Drivers/Avatar.php`, das gehört I-C), Z-C |
| Studio (`src/Studio/`) | I-A, N-D, N-E, N-H |
| Worker (`worker/`) | in Welle 14 nur N-D, in Welle 15 nur N-B, in Welle 17 nur N-F, in Welle 18 nur S-G |
| Folgenseite und Player (`src/Episode/`, `assets/player*`) | S-B, M-A, M-C, N-F, S-G |
| Stil des Redaktionssystems (`assets/redaktion/*.css`) | jede Zeile nur für ihre Seite; in Welle 16 allein M-D |
| Personen im Team (`src/Newsroom/`, Teamseite) | V-A, V-B, N-C, I-B |

  Berühren zwei Zeilen einer Welle doch dieselbe Datei, legt die Planung vor dem Start einen Eigner fest.
- **Übersetzungen:** `TranslationTest` verlangt neue Texte in Skripten sofort auf Deutsch. Jede Zeile ergänzt deshalb die drei deutschen JSON-Dateien ihres eigenen Skripts. `.pot`, `.po` und `.mo` ändert nur X-A und übernimmt die Texte aus den JSON-Dateien **vor** dem Neuerzeugen in die `.po`-Dateien, sonst gehen sie verloren. Das falsch übersetzte Auswahlfeld „Ändern“ (gemeint ist „Wechsel“, `mode` der Moderation) berichtigt X-A.
- **Kein Bezahlaufruf ohne Klick**, ohne vorherige Kostenanzeige und ohne gesetzte Grenze. Tests laufen mit nachgestellten Antworten.
- **Fakten:** Senderstil, Ton und Prompts ändern Aussehen und Vortrag, nie den geprüften Inhalt. Die KI-Kennzeichnung ist nicht abschaltbar.
- **Bestand:** Nach dem Update verhält sich jede Seite wie in 1.1, bis jemand etwas Neues einstellt.
- **Ohne fal nutzbar:** Alle Teile außer I-A bis I-C und dem Erzeugen in N-B bis N-F funktionieren ohne fal. Eigene Bilder sind überall möglich.

## 4. Neue Zeilen

Die Zeilen S-A bis S-E, V, Z, I und M stehen in ihren Dokumenten. Zwei davon ändern sich durch #288:

- **I-A** wird von M zu L. Dazu kommt ein gemeinsamer Baustein „Bild erzeugen“: Preis vorab, eigene Tages- und Monatsgrenze ohne Sendung, Warteschlange, Ergebnis in die Mediathek, Prompt dazu speichern. N-C, N-D, N-E und I-B benutzen ihn.
- **I-C** erweitert die Anfrage an Avatar-Dienste um Tondatei, Startbild und Sprech-Prompt. Die Aufteilung in Clips macht N-B.

### N-A Senderstil und zusammengesetzte Prompts
L · Abhängig: S-B, Z-A gemergt · Grundlage: #124

- **Ziel:** Der Sender hat einen eigenen Stil (Farben, Schrift, Logo, Bildsprache, Verbote) mit Versionen. Aus den Beschreibungen von Sender, Redaktion, Sendung, Studio, Person und Folge entsteht ein Prompt.
- Die Vorschau zeigt zu jedem Teil, aus welcher Ebene er stammt. Die speziellere Ebene gewinnt; Verbote des Senders bleiben.
- **Abnahme:** Eine Änderung beim Sender erscheint in allen neuen Prompts darunter. Eine neue Version ändert keine vorhandene Folge (Test). An den Anbieter gehen nur freigegebene Felder (Test).

### N-B Folge als Clips
L · Abhängig: S-C, S-D, I-C

- **Ziel:** Je Abschnitt entsteht ein Clip mit eigenem Auftrag, Status und Preis. Ein misslungener Clip wird einzeln wiederholt.
- Teilen nur an Satzgrenzen, wenn ein Abschnitt länger ist als die Grenze des Modells. Zusammenschnitt mit angeglichener Bildrate und Lautstärke; Artikelbild oder Einblendung kann über dem Schnitt liegen.
- Je Clip gilt die Stimme des Sprechers. Damit können auch Folgen mit mehreren Moderatoren über einen Avatar-Dienst laufen, solange je Clip nur eine Person spricht. Das ist nicht erprobt.
- **Abnahme:** Mit nachgestellten Antworten entsteht aus mehreren Clips ein Video. Ein fehlgeschlagener Clip wird wiederholt, ohne dass fertige neu bezahlt werden (Test).

### N-C Assistent „Anchor erstellen“
L · Abhängig: N-A, I-A, V-B

- **Ziel:** Von der Beschreibung bis zum Probevideo: Übersichtsbild mit mehreren Vorschlägen, Auswahl, Outfit, Stimme, Probevideo. Erstell-Prompt und Sprech-Prompt sind getrennt, sichtbar und änderbar.
- **Abnahme:** wie in #288 für Person, Übersichtsbild und Probevideo.

### N-D Studio und Szenen
L · Abhängig: N-A, I-A

- **Ziel:** Ein Studio hat Umgebung, Stil-Text und mehrere Szenen statt nur eines Hintergrundbilds. Jede Szene lässt sich einzeln erzeugen, ersetzen oder hochladen.
- Die Szenen heißen überall wie in der Tabelle „Szene je Abschnitt“ in `sendungstypen.md`. S-D ordnet sie zu, N-D liefert die Bilder. Fehlt eine Szene, gilt die Standardszene.
- ANH verwaltet Szenen selbst. Das Ablegen bei fal kommt mit N-H.
- **Abnahme:** Vorhandene Studios funktionieren unverändert mit ihrem einen Bild (Test). Das Erzeugen einer Szene ändert keine andere.

### N-E Einrichtung beim Anlegen
L · Abhängig: N-B, N-C, N-D, S-D

- **Ziel:** Beim Anlegen von Person und Sendung entstehen alle Startbilder je Person, Szene und Format (16:9 vorausgewählt, 9:16 angeboten). Eine Prüfliste zeigt Fehlendes mit Kosten, „Fehlendes erzeugen“ holt es nach.
- Prompt-Feld mit `@` für Person, Studio und Szene. ANH ersetzt die Bausteine selbst.
- Geänderte Beschreibungen markieren Bilder als veraltet; neu erzeugt wird nur auf Klick.
- Startbilder werden je Sendung eingeschaltet; vorhandene Sendungen bleiben unverändert.
- 9:16 dient in Kurzvideos als stehendes Hintergrundbild; Avatar-Videos im Hochformat gehören nicht dazu.
- **Abnahme:** Fehlt bei eingeschalteten Startbildern ein Bild, beginnt keine Videoproduktion, und ANH sagt, was fehlt (Test). Text- und Tonausgabe gehen trotzdem.

### N-F Eilmeldung vorbereiten
L · Abhängig: N-E

- **Ziel:** Eigene Szene, festgelegte Person mit Vertretung, Startbilder in beiden Formaten und eigene Kostengrenze liegen vor dem Ernstfall bereit.
- Für Eilmeldungen lässt sich ein Teil des Tageslimits zurückhalten; das Limit insgesamt steigt nicht.
- Nach einer einstellbaren Frist erscheint die freigegebene Eilmeldung als Ton oder Text. Dafür muss ANH erstmals Folgen ohne Mediendatei veröffentlichen, nur für Eilsendungen. Ein später fertiges Video ersetzt den Text ohne zweiten Versand.
- **Abnahme:** Das Auslösen erzeugt kein neues Bild (Test). Fällt der Videodienst aus, erscheint die freigegebene Eilmeldung als Text oder Ton (Test). Faktenprüfung und Freigabe bleiben gleich.

### N-G Qualitätskontrolle für Avatar-Clips
L · Abhängig: N-B · Grundlage: #49

- **Ziel:** Jeder fertige Clip wird vor dem Zusammenschnitt automatisch geprüft: Gesicht stabil, kein Flackern, keine Fehler am Mund, Lippen und Ton passen zusammen. Dazu dienen Stichproben aus Einzelbildern und der Versatz zwischen Bild und Ton.
- Fällt ein Clip durch, gilt sofort der Ersatz: derselbe Abschnitt mit Standbild und Ton. Neu erzeugt und bezahlt wird nur auf Klick mit Preis und innerhalb der Kostengrenze (Entscheidung 9), auch noch einige Tage nach Fertigstellung.
- Das Redaktionssystem zeigt je Clip Ergebnis, Grund und Einzelbilder. Schwellen sind einstellbar.
- Kann ein Merkmal nicht gemessen werden, steht dort „nicht geprüft“, nie „bestanden“. Die Kontrolle ersetzt keine Freigabe und keine Faktenprüfung.
- **Abnahme:** Ein absichtlich fehlerhafter Clip wird erkannt und ersetzt (Test). Ohne Klick wird kein Clip ein zweites Mal bezahlt (Test). Ist die Kostengrenze erreicht, entsteht die Folge mit dem Ersatz (Test).

### N-H Szenen auch bei fal anlegen
M · Abhängig: N-D, N-E · Entscheidung Peter, 29.12.2026: „Ja, auch bei fal“

- **Ziel:** Umgebung und Szenen eines Studios lassen sich auf Klick als echte Einträge in der fal-Bibliothek anlegen und aktualisieren.
- **Weg, geprüft am 30.12.2026 in der Dokumentation:** Der MCP-Server von fal (`mcp.fal.ai/mcp-relay`) kann alle fünf Arten anlegen und ändern und lässt sich aus PHP ansprechen; ein zusätzlicher Dienst ist nicht nötig. Die Anmeldung mit API-Schlüssel nennt fal nur an einer Stelle, sie ist nicht ausprobiert. ANH prüft sie deshalb lesend, bevor es etwas anlegt. Trägt der Weg nicht, entscheidet Peter neu.
- ANH bleibt die Quelle. Fällt fal aus oder ändert sich der Weg, laufen Studios und Folgen unverändert weiter.
- ANH löscht bei fal nichts und ändert nur Einträge, die es selbst angelegt hat.
- **Abnahme:** Ein zweiter Klick legt keinen doppelten Eintrag an (Test). Ein Fehler bei fal lässt das Studio unverändert (Test). Peter sieht eine Szene in seiner fal-Bibliothek.

### S-F Eigene Videos hochladen, prüfen und freigeben
L · Abhängig: Welle 17 · Issue #365, Grundlage #112

- **Ziel:** Eigene Videos liegen je Redaktion in einer gesperrten Ablage, sind geprüft und freigegeben. Zeile S-G setzt sie in Sendungen ein.
- **Prüfung ohne FFmpeg:** Das Docker-Image enthält keines. Format, Dauer, Auflösung und Ton liest WordPress; ist FFmpeg da, wird zusätzlich probeweise dekodiert.
- **Nicht in der Mediathek:** Deren Dateien sind öffentlich abrufbar. Die Vorschau verlangt Anmeldung und Recht.
- **Abnahme:** Defekte und falsch benannte Dateien werden abgelehnt (Test). Ohne Anmeldung ist kein Original abrufbar (Test). Geänderte Datei oder Rechteangabe hebt die Freigabe auf (Test).

### S-G Eigenes Video als Baustein in Sendung und Folge
L · Abhängig: S-F · Issue #367, Grundlage #112

- **Ziel:** Ein hochgeladenes Video läuft als eigener Abschnitt in einer Sendung, an beliebiger Stelle und auch mehrmals. Einsetzbar fest in der Sendung oder nur in einer Folge. Ein Avatar ist dafür nicht nötig.
- **Angaben:** Titel, Beschreibung, Quelle und Nutzungsrecht (Pflicht, wie bei Studiodateien), auf Wunsch Untertitel. Einstellbar sind Anfang und Ende, Ton an oder aus, Lautstärke und Einpassung mit Rand oder Zuschnitt.
- **Prüfung vor der Produktion:** echtes Format, Größe, Dauer, Auflösung und Tonspur, mit Grenzen für Zeit und Speicher. Das Original bleibt unverändert und ist nicht frei abrufbar. Die tatsächliche Dauer zählt zur Länge der Folge.
- **Redaktion:** Das Video braucht eine Freigabe und gilt nicht als Beleg für eine Meldung. ANH schreibt seinen Inhalt nicht um. Die Herkunft wird eingeblendet; die KI-Kennzeichnung der Sendung bleibt sichtbar und verdeckt keine vorhandene Kennzeichnung.
- **Fehlt das Video** oder ist es nicht freigegeben, sagt ANH das vor der Produktion. Je Baustein ist festgelegt, ob er entfällt oder die Folge wartet; still weggelassen wird nichts.
- Anders als Intro und Outro im Studio (höchstens 30 Sekunden, ohne Zuschnitt) gehört der Baustein zum Ablauf und steht in Kapiteln und Transkript.
- **Abnahme:** Eine Testfolge enthält den gewählten Ausschnitt mit richtiger Dauer, Ton und Kennzeichnung (Test). Defekte und nicht freigegebene Videos gelangen in keine Folge (Test). Sendungen ohne eigenes Video ergeben dasselbe wie vorher (Test).

### P-A Permalinks im Docker-Image
S · Abhängig: nichts · Inhalt und Abnahme: #289

- **Ziel:** `/redaktion/` geht auf einem neuen Stack ohne Handgriff. Vorhandene Installationen auf „Einfach“ werden einmal umgestellt, eigene Einstellungen bleiben.

### X-B Nacharbeiten vor der Gesamtabnahme
M · Abhängig: Welle 17 · Issue #366

- **Ziel:** Erledigt, was die gemergten Zeilen vorgemerkt haben und den Code von S-F und S-G nicht berührt: `docs/rest.md`, Datenschutz, `readme.txt`, Anleitung zu den Sendungstypen, Bezeichnungen in der Kostenauswertung, feste Farben in den Skripten.
- **Abnahme:** Jeder Weg im Code steht in `docs/rest.md`. Jeder Kostenzweck hat eine Bezeichnung (Test).

### X-A Abschluss
L · Abhängig: alle übrigen Bauzeilen · Issue #368

- **Ziel:** Übersetzungen, Rest der Anleitungen, Entwurf der Änderungsliste und Durchlauf der Abnahme aus Abschnitt 6 mit Bericht `docs/abnahme-1.2.md`. Tag und Veröffentlichung macht R-A.

### R-A Release v1.2
S · Abhängig: X-A, Gesamtabnahme bestanden, #338 behoben · Issue #369

- **Ziel:** v1.2 ist auf GitHub veröffentlicht, die Docker-Images dazu ebenso.
- Die Version heißt überall `1.2`, damit der Tag `v1.2` heißt. Ablauf in [`docs/release.md`](../../release.md): Der Merge des Versions-PR ist die Veröffentlichung. Danach die Images mit Tag `v1.2` und `latest`.
- Freigegeben von Peter am 29.12.2026; die Bedingung vom 30.12.2026 steht im Kopf dieses Plans. Weil der Merge des Versions-PR die Veröffentlichung ist, gilt die Dauerfreigabe zum Mergen für ihn nicht. Nicht umfasst ist WordPress.org.
- **Abnahme:** Eine Seite mit 1.1.0 bekommt 1.2 als Update angeboten. Ein frischer Stack und ein Umstieg laufen mit den veröffentlichten Images.

## 5. Offene Entscheidungen

**Von Peter zu entscheiden:** Von den nummerierten Fragen ist keine mehr offen.

**Artikeltext neuer Quellen** (Peter, 30.12.2026): „Einrichtung fragt, Ja vorausgewählt“. Beim Anlegen neuer Quellen ist die Wahl sichtbar und abschaltbar; vorhandene Quellen bleiben unverändert (F-B, #374).

Erledigt am 30.12.2026: Nr. 2: **ja**, eine eigene KI-Verbindung zum Schreiben je Redaktion wird gebaut (Z-C). Nr. 4: **ja**, Einrichtung und Eilmeldung wie in #288 (N-E, N-F). Nr. 9: **nein, nur auf Klick**; ANH bezahlt einen durchgefallenen Clip nie von selbst neu (N-G).

Erledigt am 29.12.2026: Nr. 1 (P-A läuft in Welle 12, die Images erscheinen mit v1.2) und Nr. 6 (Dauerfreigabe bis v1.2). Nr. 3: Peter gab einen Vergleich bis 5 USD frei; er kostete nach Listenpreis rund 2,30 USD. Danach wählte er **HeyGen Avatar 6 Turbo** als Standardmodell. Weitere bezahlte Aufrufe sind damit nicht freigegeben. Nr. 5: **ja**, Szenen erscheinen auch bei fal als echte Szenen (Zeile N-H, nach Welle 14). Nr. 7: **nein**, was nicht in der Sendung war, sieht nur die Redaktion. Nr. 8: **ja**, der Start-Assistent schlägt neuen Installationen den Autonewshost-Stil vor (M-C, V-D); bestehende Seiten bleiben unverändert. Ergebnis des Vergleichs: [`avatar-importe.md`](avatar-importe.md), Abschnitt 6.

**Durch Versuch oder Nachsehen zu klären**

| Frage | Wie | Betrifft |
|---|---|---|
| Bleiben Gesicht und Stimme über mehrere Clips gleich, und welcher Übergang fällt am wenigsten auf? | zwei bis drei Clips; im Vergleich vom 29.12.2026 nicht geprüft, braucht eine eigene Kostenfreigabe | N-B |
| Bleiben Gesicht und Studio beim Wechsel von 16:9 auf 9:16 gleich? | ein Startbild in beiden Formaten | N-E |
| Wie lange dauert eine Eilmeldung vom Auslösen bis zum Video? | messen, sobald N-B läuft | N-F |
| Womit lassen sich Gesicht, Flackern und Lippen ohne Grafikkarte messen, und ist die Lizenz geeignet? | Vorgabe: nur ffmpeg; an guten und schlechten Testclips messen, was nicht sicher trennt, wird nur angezeigt | N-G |
| Wie groß und wie lang darf ein eigenes Video sein, damit es über OpenHands und auf dem eigenen Server verarbeitet wird? | mit Testdateien messen; Vorschlag zum Start: 100 MB und 5 Minuten Ausschnitt | S-F |
| Welche Nutzungsrechte gelten für Ergebnisse je Modell? | Bedingungen lesen, bevor ein Modell angeboten wird | I-B, I-C |
| Lässt sich die Farbpalette von Blocksy über eine stabile Schnittstelle setzen? | im Code des Themes nachsehen | M-C |

Scheitert der Versuch mit mehreren Clips, bleibt der Avatar-Dienst auf kurze Beiträge beschränkt. Lange Folgen entstehen dann wie bisher; S, V und Z sind davon nicht betroffen.

## 6. Abnahme von 1.2

- Eine frische Seite kommt mit dem Assistenten bis zur ersten Folge.
- Je neuem Sendungstyp entsteht eine Folge, auch eine virtuelle Diskussion mit nur belegten Positionen.
- Zwei Redaktionen veröffentlichen über getrennte Telegram-Bots.
- Eine Figur und Studiobilder aus fal und eine LoRA-Datei sind übernommen und benutzt.
- Eine Sendung hat Anchor, Studio und Szenen in 16:9 und 9:16; eine Eilmeldung lässt sich ohne neues Bild auslösen.
- Ein fehlerhafter Avatar-Clip wird erkannt und ersetzt.
- Eine Folge enthält ein eigenes hochgeladenes Video mit Herkunft und Kennzeichnung.
- Aus der Adresse einer Testwebsite entstehen Vorschläge für die Einrichtung; übernommen wird nur, was bestätigt ist.
- Auf der Seite „Sendungen“ laufen Folgen und Kurzvideos aus einer Playlist; Nachrichten zeigen, in welcher Sendung sie waren.
- Der Autonewshost-Stil lässt sich in Blocksy auswählen und wieder abschalten. Vorbild ist das heutige Redaktionssystem. Die Farbschema-Auswahl in Blocksy wirkt auf die Website und auf Wunsch auch auf die Redaktion.
- `/redaktion/` geht auf einem frischen Docker-Stack sofort.
- Eine Seite mit 1.1.0 läuft nach dem Update unverändert weiter.

Release v1.2 und die zugehörigen Docker-Images hat Peter am 29.12.2026 freigegeben. Sie folgen, wenn diese Abnahme bestanden und #338 behoben ist (Peter, 30.12.2026). WordPress.org, Löschen, Secrets, Variablen, Schutzregeln und Hosting brauchen weiter je eine eigene Freigabe.

## 7. Verteilung auf fünf Code-Threads

Je Zeile ein eigener Thread, ein Issue, ein Branch, ein PR. Die Spalte nennt nur das Rollen-Label; ein Thread übernimmt nie eine zweite Zeile.

| Welle | ANH-CODE | ANH-CODE-2 | ANH-CODE-3 | ANH-CODE-4 | ANH-CODE-5 |
|---|---|---|---|---|---|
| 12 | S-B | Z-A | S-A | V-C | P-A |
| 13 | S-C | I-A | V-A | N-A | M-A |
| 14 | S-D | Z-B | V-B | N-D | I-C |
| 15 | S-E | N-B | N-C | M-C | M-B |
| 16 | N-E | N-G | I-B | M-D | Z-C |
| 17 | N-F | V-E, dann V-D | N-H | – | – |
| 18 | S-F, dann S-G, dann X-A, dann F-B, dann R-A | X-B | – | – | – |

Bei „dann“ beginnt die nächste Zeile in einem neuen Thread, sobald die vorige gemergt ist.

### Welle 12: gemergt

S-B (#293, PR #304), Z-A (#294, PR #301), S-A (#292, PR #299), V-C (#295, PR #300), P-A (#289, PR #298). Offen sind nur Handprüfungen von Peter, spätestens bei X-A: Bedienung mit zwei Moderatoren, Versand mit zwei echten Bots, Vorbereitungsliste, Start in Portainer mit dem Image von v1.2.

### Welle 13: gemergt

S-C (#306, PR #316), V-A (#307, PR #314), I-A (#308, PR #315), N-A (#309, PR #312), M-A (#310, PR #313). Offen sind Handprüfungen von Peter: die neuen Stimmen anhören (vor S-E in Welle 15), sonst spätestens bei X-A eine eigene Figur und ein Studiobild aus fal, zwei Töne mit echter KI, Senderstil mit Vorschau und die Seite „Sendungen“.

Für spätere Zeilen:

- **Stimmen:** Aus `de_DE-mls-medium` sind sechs Sprecher nur nach Messwerten ausgewählt. Das Modell verschluckt Blöcke aus einem einzigen kurzen Satz (wichtig für S-E).
- **Ton:** Ein in 1.1 gespeicherter Ton wirkt erst, wenn das Profil in 1.2 einmal gespeichert ist. Zielgruppe und Region sind nur Notizen.
- **Outfits** je Sendung kommen mit N-C.
- **Übergaben** stehen als Kommentare an den Issues #306 bis #310.

### Welle 14: gemergt

N-D (#320, PR #328), S-D (#317, PR #329), Z-B (#318, PR #325), V-B (#319, PR #327), I-C (#321, PR #323). Offen sind Handprüfungen von Peter, spätestens bei X-A: je neuem Sendungstyp eine Folge mit echter KI, zwei echte Konten eines Kanals, Schreibhilfe mit echter KI, eine Szene aus fal, eine kurze bezahlte Folge mit dem Avatar-Dienst.

Für spätere Zeilen:

- **Stimmen:** Peter hat die sechs Sprecher aus S-C mit Vorbehalt angenommen; sie bleiben leicht austauschbar.
- **Bezeichnungen in der Auswertung** (`writing_help`, `fal_image` und weitere Zwecke) ergänzt X-A gesammelt.
- **Übergaben** stehen als Kommentare an den Issues #317 bis #321.

### Welle 15: gemergt

S-E (#332, PR #341), N-B (#333, PR #342), N-C (#334, PR #343), M-C (#335, PR #340), M-B (#336, PR #339). Offen sind Handprüfungen von Peter, spätestens bei X-A: eine Diskussion mit echter KI, eine bezahlte Folge aus mehreren Clips, einmal „Anchor erstellen“ mit echtem fal-Konto, der Customizer auf der eigenen Website und die Seite „Meldungen“ zu einer echten Folge.

Für spätere Zeilen:

- **Schnittstellen aus Welle 15:** Feld `insert` je Block, Aktion `anh_selection_made`, Feld `anh_motion_prompt`, Bereich `#/clips/<Folge>`. Sie bleiben unverändert.
- **Gründe:** Ein neuer Wert in `Selection\Reason` braucht auch einen Text in `meldungen.js` samt den drei deutschen JSON-Dateien.
- **Tests:** Die WP-Tests der CI haben kein ffmpeg; Ersatz ist `tests/integration/Anchor/fake-ffmpeg.php`.
- **V-D** kann `anhRedaktion.anchor.Wizard` und `Design\Settings::apply()` benutzen.
- **X-A** (jetzt aufgeteilt auf X-B, S-F und X-A) übernimmt: Bezeichnungen für `writing_help`, `fal_image` und `anchor_test` in der Auswertung, `uploads/anh-clips` beim Deinstallieren, `docs/datenschutz.md`, `docs/rest.md`, und führt den Test der KI-Kennzeichnung im Probevideo lokal mit ffmpeg aus.
- **Übergaben** stehen als Kommentare an den Issues #332 bis #336.

### Fix F-A: gemergt

#338 (PR #350): Sendungen finden keine Meldungen, weil die Ressorts importierter Quellen im Profil nicht wählbar sind. Offen ist Peters Prüfung, dass in der Testinstallation aus importierten Quellen eine Folge entsteht. Die Frage nach dem Artikeltext neuer Quellen hat er am selben Tag entschieden, siehe Abschnitt 5 und F-B (#374).

### Welle 16: gemergt

N-E (#344, PR #355), N-G (#345, PR #354), I-B (#346, PR #353), M-D (#347, PR #352), Z-C (#348, PR #351). Offen sind Handprüfungen von Peter, spätestens bei X-A: echte Startbilder in beiden Formaten, eine bezahlte Folge mit Blick auf die Messwerte, eine eigene LoRA, der Schalter für den Stil im Redaktionssystem und zwei echte Schlüssel zum Schreiben.

Für spätere Zeilen:

- **Startbilder:** `Startbild\Pictures::find()` liefert Bild und Zustand. Ob Gesicht und Studio zwischen 16:9 und 9:16 gleich bleiben, ist nicht erprobt.
- **Messwerte:** Lippen und Gesicht werden nur angezeigt, weil bisher nur gezeichnete Figuren gemessen sind.
- **KI-Zwecke**, die für eine Redaktion schreiben, müssen in `Ai\Request::WRITING` stehen.
- **Datenbank:** Schema ist Version 2, die nächste Änderung nimmt 3.
- **Tests:** Bei Änderungen an `src/Render/`, `src/Reel/` und `src/Startbild/` lokal mit echtem ffmpeg prüfen; die CI überspringt rund 90 Tests.
- **LoRA:** FLUX.2 ist erst bestellbar, wenn fal dafür Preise im Voraus nennt.
- **Übergaben** stehen als Kommentare an den Issues #344 bis #348.

### Welle 17: gemergt

N-F (#356, PR #363), N-H (#357, PR #361), V-E (#358, PR #362), V-D (#359, PR #364). Offen sind Handprüfungen von Peter, spätestens bei X-A: eine echte Eilmeldung, die Verbindung zur fal-Bibliothek mit einer Szene, die eigene Website im Webauftritt und eine frische Installation bis zur ersten Folge.

Für spätere Zeilen:

- **fal-Bibliothek:** fal nimmt für diesen Weg Schlüssel an. Ob die Rechte des vorhandenen Schlüssels reichen, zeigt erst Peters Prüfung.
- **Folge ohne Mediendatei** gibt es nur für Eilsendungen (`Show\Breaking`).
- **Neue Installation** erkennt ANH an der Option `anh_setup_new`, gesetzt nur bei der ersten Aktivierung.
- **Übergaben** stehen als Kommentare an den Issues #356 bis #359.

### Welle 18: startklar

Abgeglichen mit `main` (`f6a4631`). S-F und X-B beginnen sofort, S-G nach dem Merge von S-F, X-A nach S-G und X-B, dann F-B, R-A zuletzt.

| Zeile | Issue | Ändert | Merge |
|---|---|---|---|
| S-F | #365 | `src/Video/` (neu), `src/Rest/Videos.php` (neu), `videos.js` (neu), `src/Plugin.php`, `uninstall.php`, `src/Maintenance/Uninstall.php`, `src/Studio/` und `sendungen.js` nur für den Link, `docs/eigene-videos.md` (neu) | vor S-G |
| X-B | #366 | `docs/rest.md`, `docs/README.md`, `docs/datenschutz.md`, `docs/sicherheitspruefung.md`, `docs/newsdesk/api.md`, Anleitung zu den Sendungstypen (neu), `readme.txt` ohne Version, `src/Newsdesk/Publish/Image/Fal.php`, `auswertung.js`, `anchor.js`, `fal.js`, `szenen.js`, `clips.js`, `startbilder.js`, `meldungen.js`, `einrichtung.js` | beliebig vor X-A |
| S-G | #367 | `src/Script/`, `src/Show/`, `src/Approval/`, `src/Render/`, `src/Episode/`, `src/Reel/`, `src/Video/`, `worker/`, `sendungen.js`, `heute.js` und weitere, siehe Issue | nach S-F |
| X-A | #368 | `languages/`, `docs/`, `readme.txt` ohne Version, `docs/abnahme-1.2.md` (neu), kleine Korrekturen | nach S-G und X-B |
| F-B | #374 | Formulare für neue Quellen in `einrichtung.js` und `redaktion.js`, `bausteine.js`, `src/Newsdesk/Sources/`, `src/Rest/RedaktionQuellen.php`, `docs/rest.md`, deutsche Texte | nach X-A |
| R-A | #369 | Versionsnummern, Änderungsliste, Doku zur Version | nur bei offenem Tor |

**Ergebnis des Abgleichs**

- **#112 wird geteilt** in S-F und S-G: Alle drei Wege zum Video bauen auf einer durchgehenden Tonspur auf, und jeder Block hat bisher Text. Ablage und Einbau zusammen wären für einen PR zu groß.
- **X-B ist neu** und nutzt die Zeit, in der S-F und S-G laufen. X-A wird L: rund 500 PHP-Texte und 870 Skripttexte fehlen in den Übersetzungsdateien, die Skripttexte sind auf Deutsch schon übersetzt.
- **Deinstallation:** `anh_setup_new` und `anh_setup_closed` werden schon mit allen `anh_`-Optionen entfernt. Offen ist nur `uploads/anh-clips` (S-F).
- **R-A:** Workflow und Updater kommen mit der Version `1.2` zurecht. Das Tor steht im Issue: X-A gemergt, #338 von Peter bestätigt, CI grün.

### Vor jeder weiteren Welle

Die Planung gleicht die Zeilen mit dem gemergten Stand ab, legt die Dateieigner fest und legt dann die Issues an. Issues auf Vorrat gibt es nicht, weil sich die Dateien bis dahin ändern. In Welle 18 sind sie für alle fünf Zeilen angelegt, weil danach keine Welle mehr folgt; S-G liest vor dem Start die Übergabe von S-F.
