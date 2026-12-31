# Avatare: Figur, eigenes Bild und externe Dienste

Alles ist ab Werk aus. Die Einstellungen stehen unter **AutoNewsHost → Verbindungen → Avatar-Dienst: Nutzung und Grenze**.

## Figur oder eigenes Bild je Moderation

Wer Mitarbeiter einer Redaktion verwalten darf, wählt je Moderation unter *Erscheinungsbild in Videos*:

- **Kein Avatar (Standbild)**: Standard, Folgen bleiben wie bisher.
- **Figur „Alex“ / „Kim“**: eine gezeichnete Figur, deren Mund der Sprache folgt.
- **Eigenes Bild**: das erste Bild der Moderation. Mitte und Größe des Mundes werden als Anteile des Bildes angegeben (0 bis 1; Breite unter 0,5, Höhe unter 0,2). Passt das Rechteck nicht ins Bild, entsteht die Folge mit Standbild.

### Mund-Einstellungen bei einsatzbereitem Avatar-Dienst

Ist der Avatar-Dienst **einsatzbereit** (eingeschaltet, Schlüssel, Tagesgrenze und Preis gesetzt und FFmpeg mit `drawtext` auf dem Server oder eine eingeschaltete [Sandbox](sandbox.md#ohne-ffmpeg-auf-dem-eigenen-server--unerprobt), unerprobt), bewegt er die Lippen. Die Markierung im Bild, die vier Regler, der Knopf in der Einrichtung und der Hinweis im Assistenten entfallen dann. Eine erreichte Tagesgrenze oder ein Ausfall ändert daran nichts. Gespeicherte Werte bleiben; wird der Dienst abgeschaltet, sind die Felder wieder da.

Die Lage gilt als **eingestellt**, wenn sie zum aktuellen ersten Bild gehört (ältere Einträge: jeder Wert außer dem Startwert, gültig für das damalige erste Bild). Ist sie nicht eingestellt, gilt bei einsatzbereitem Dienst:

- Die Clip-Prüfung misst Lippen und Gesicht nicht („nicht geprüft“, nie ein Ersatz). Der Zeitversatz wird dann nur an der Tonspur gemessen. Ein Mund, der sich nicht oder zu spät bewegt, muss beim Ansehen vor der Freigabe auffallen.
- Springt OpenHands ein, entsteht ein **Standbild** statt einer Bewegung an einer geratenen Stelle.

Wer den Mund für diesen Fall einstellen will, schaltet den Dienst kurz ab.

Die Bewegung entsteht im Render-Skriptpaket ([worker.md](worker.md), „Avatar und Lippenbewegung“), also auf dem Weg **openhands**. Der Weg **local** zeigt weiterhin ein Standbild.

## Externer Avatar-Dienst

Das Plugin bringt einen Treiber für **fal.ai** mit; eine Erweiterung kann weitere ergänzen. Ab Werk ist der Dienst aus.

Wer die Einstellungen verwalten darf, legt fest: Anbieter, Schlüssel, Tagesgrenze in US-Dollar, Preis je Videominute, Bestätigung des Datenschutzhinweises und „Videos bei diesem Dienst bestellen“.

- Ohne Schlüssel, Tagesgrenze und Preis über 0 wird nichts bestellt.
- Anbieter und Schlüssel stehen in **Verbindungen → Avatar-Dienst** und werden verschlüsselt gespeichert (Ableitung aus den Salts der Seite). Solange Factchecker aktiv ist, gibt es diese Seite nicht; dann werden sie hier eingetragen. Grenze, Preis und Bestätigung bleiben hier.
- Nach einem Wechsel des Anbieters wird der alte Schlüssel entfernt und nichts bestellt, bis der Datenschutzhinweis hier erneut bestätigt ist.
- Der Dienst kommt vor den anderen Wegen, aber nur für Video. Folgen mit mehreren Personen macht er nur, wenn der Treiber fertigen Ton annimmt wie fal.ai.
- Nötig ist **FFmpeg mit `drawtext`** auf dem eigenen Server (wie beim Weg local): Die KI-Kennzeichnung wird nach dem Herunterladen in jedes Bild geschrieben, unabhängig davon, was der Dienst geliefert hat. Ohne FFmpeg übernimmt das eine eingeschaltete [Sandbox](sandbox.md#ohne-ffmpeg-auf-dem-eigenen-server--unerprobt) (unerprobt); ohne beides wird der Dienst nicht benutzt.

### fal.ai einrichten

1. Unter **Verbindungen → Avatar-Dienst** den Anbieter *fal.ai* wählen. Bleibt der Schlüssel leer, gilt der Schlüssel der eingeschalteten fal-Verbindung; dann zählen die Kosten auch dort, und deren Grenze gilt zusätzlich. Die Seite nennt den benutzten Schlüssel.
2. Unter **Verbindungen → Avatar-Dienst: Nutzung und Grenze** Modell, Preise und Tagesgrenze prüfen und speichern. Die Preise sind mit den Listenpreisen vorbelegt und änderbar. Maßgeblich ist, was gespeichert ist.
3. Je Moderation, die mit fal sprechen soll, eine Stimme des Dienstes wählen. Ohne gewählte Stimme spricht Piper; hat der Server keines, wird nichts bestellt. Tempo, Tonlage, Stimmung und wer spricht: [Stimme je Person](#stimme-je-person).
4. Je Moderation unter *Erscheinungsbild in Videos* **Eigenes Bild** wählen. Dieses Bild ist das Startbild; ohne es wird nichts bestellt. In Folgen mit mehreren Personen braucht jede, die spricht, ein eigenes Bild und eine eigene Stimme. Fehlt bei einer etwas, wird für die ganze Folge nichts bestellt, und der nächste Weg übernimmt.

**Prüfen** (Verbindungen → Avatar-Dienst) liest bei fal den Preis des eingestellten Modells. Das kostet nichts, startet kein Modell und lädt nichts hoch.

- **OK:** Der benutzte Schlüssel ist gültig, und fal kennt das Modell. Ob das Guthaben reicht und ob der Schlüssel Modelle starten darf, zeigt erst eine Bestellung.
- **Fehler:** mit Grund, zum Beispiel Schlüssel abgelehnt, Modell unbekannt oder fal nicht erreichbar.
- **Nicht eingerichtet:** Es fehlt der Anbieter oder ein Schlüssel.

| Modell | Listenpreis je Minute | Längster Ton | Gewerbliche Nutzung laut fal |
|---|---|---|---|
| **HeyGen Avatar 6 Turbo** (Standard) | 3,00 USD (1080p) | 300 s, vorsichtiger Wert: fal nennt keine Grenze, HeyGen selbst [600 s](https://developers.heygen.com/docs/usage-limits.md) | [„Commercial use“, „Partner“](https://fal.ai/models/heygen/avatar-6/turbo/image-to-video) |
| **Kling AI Avatar v2 Standard** (erste Alternative) | 3,372 USD | 100 s, vorsichtiger Wert: fal nennt keine Grenze, Kling selbst [300 s und 5 MB](https://kling.ai/document-api/api/video/avatar.md) | [„Commercial use permitted (Partner)“](https://fal.ai/models/fal-ai/kling-video/ai-avatar/v2/standard) |
| **MiniMax H3 Max** | 4,80 USD (768P) | 15 s laut fal | [„Commercial use“](https://fal.ai/models/minimax/h3-max/reference-to-video) |
| **LTX-2.3 22B Distilled** (**unerprobt**) | 0,72 USD (480p) | 20 s (höchstens 481 Bilder bei 24 je Sekunde) | [„Commercial use“](https://fal.ai/models/fal-ai/ltx-2.3-22b/distilled/audio-to-video), siehe [unten](#ltx-23-distilled-unerprobt) |
| Sprache: **MiniMax Speech 2.8 HD** | 0,10 USD je 1000 Zeichen | 10.000 Zeichen | [„Commercial use“, „Partner“](https://fal.ai/models/fal-ai/minimax/speech-2.8-hd) |
| Sprache: **ElevenLabs Eleven v4** (über fal) | 0,08 USD je 1000 Zeichen (gelesen am 31.12.2026) | 5.000 Zeichen | siehe [Modellseite](https://fal.ai/models/elevenlabs/tts/eleven-v4) |

Preise, Grenzen und Nutzungsrechte: **gelesen am 29.12.2026**, Bildgrößen und LTX am 31.12.2026. Sie können sich jederzeit ändern. Jedes Modell hat eigene Bedingungen; maßgeblich sind die Modellseite und die [Nutzungsbedingungen von fal](https://fal.ai/legal/terms-of-service) (Abschnitt 14 zu Modellen Dritter). Das ist keine Rechtsberatung.

### Bildgröße

Neben dem Modell steht **Bildgröße** mit dem Listenpreis je Minute. Angeboten wird nur, was das Modell kann (gelesen am 31.12.2026 bei fal):

| Modell | Größen (USD je Minute) |
|---|---|
| HeyGen Avatar 6 Turbo | 1080p (3,00). Kleiner nicht möglich; 2K (teurer) wird nicht angeboten |
| Kling AI Avatar v2 Standard | nicht wählbar |
| MiniMax H3 Max | 768P (4,80, wie bisher) · 480P (3,00) · 1080P (9,60) |
| LTX-2.3 22B Distilled | 480p, 864 × 480 (0,72) · 720p, 1280 × 720 (1,60) |

- **Der Preis gehört zu Modell und Größe.** Er wird je Größe gespeichert; ohne bestätigten Preis für die gewählte Größe wird nichts bestellt. Er gilt für Höchstpreis, Grenzen, Bereitschaft der Sendung, Probevideo und Clip zu einer Meldung.
- Ein Auftrag merkt sich seine Größe. Wer später umstellt, ändert die Kosten laufender Aufträge nicht. Bestehende Installationen behalten Modell, Größe und Preis.
- **Das fertige Video hat an der kurzen Seite mindestens 720 Pixel** (die lange höchstens 1920). Kleinere Clips werden beim ohnehin nötigen Schnitt vergrößert, damit KI-Kennzeichnung, Namen und Einblendungen lesbar bleiben. Details entstehen dabei keine.

### LTX-2.3 Distilled (unerprobt)

**Dieses Modell wurde noch nie mit diesem Plugin bezahlt ausgeführt.** Ob Lippen, deutscher Ton und Gesicht gut genug sind, ist offen. Vor dem Einsatz ein Probevideo ansehen. HeyGen bleibt Standard.

- Es ist ein allgemeines Ton-zu-Video-Modell, kein Avatar-Modell. Höchstens 20 Sekunden je Auftrag; längere Blöcke werden öfter geteilt.
- Das Plugin schickt Bild, Ton und Text, ruhige Kamera, keine Umschreibung des Prompts und eine eigene Ausschlussliste (die des Modells schließt „news broadcast“ aus). Das Bild behält die Form des Startbilds und hat nie mehr Pixel, als der Preis der Größe deckt.
- fal kann für das Modell keinen Preis vorab schätzen. Die Grenzen rechnen mit dem gespeicherten Preis je Minute; abgerechnet wird nach Megapixeln.
- **Bedingungen:** Lightricks veröffentlicht LTX-2 unter der [LTX-2 Community License](https://github.com/Lightricks/LTX-2/blob/main/LICENSE-2) (gelesen am 31.12.2026; ob sie auch 2.3 bei fal erfasst, nennt fal nicht). Danach braucht eine Organisation ab 10 Mio. USD Jahresumsatz eine bezahlte Lizenz, Erzeugtes muss als maschinell erzeugt gekennzeichnet sein, und Nachahmen von Personen ohne Einwilligung ist verboten. Das ist keine Rechtsberatung.

### Ablauf und Kosten bei fal.ai

- **Zuerst der Ton:** die Stimme des Dienstes, wenn der Dienst eingerichtet ist und für die Person eine gewählt ist. Gibt er keinen Ton (Ausfall, Grenze, Guthaben, Ablehnung), springt Piper ein, und die Folge sagt es ([Stimme auf allen Videowegen](#stimme-auf-allen-videowegen)). Ohne gewählte Stimme spricht Piper.
- **Dann der Preis:** Aus der Länge des Tons (auf ganze Sekunden aufgerundet) ergeben sich die Kosten, bevor das Video bestellt wird. Geprüft werden die Tagesgrenze des Dienstes sowie Tages- und Monatsgrenze der Sendung. Passt die Folge heute nicht mehr, wartet sie. Ist sie allein teurer als eine Grenze, übernimmt der nächste Weg. Auch der bezahlte Ton zählt.
- **Fehlt eine Einstellung** (Stimme des Dienstes, eigenes Bild oder Preis der Sprachausgabe), wird nichts bestellt, und der nächste Weg übernimmt. Gibt es keinen, wartet die Folge höchstens 7 Tage; „Heute“ nennt den Grund. Nach dem Speichern der Einstellungen des Dienstes läuft sie mit dem nächsten Hintergrundlauf weiter, nach einer Änderung an der Person spätestens nach 15 Minuten. Fertige Clips einer früheren Freigabe bleiben dabei erhalten.
- **Zu lang:** Ein Block, der länger ist als beim Modell erlaubt, wird an Satzgrenzen geteilt, nie mitten im Satz. Passt ein einzelner Satz nicht, wird gar nichts bestellt, und der nächste Weg übernimmt.
- **Über MCP:** Bestellt, abgefragt, abgeholt und abgebrochen wird über den MCP-Server von fal, sonst über die Warteschlange ([Aufträge über MCP](fal.md#aufträge-über-mcp)). Meldet fal ein Ergebnis als kostenlos, zählt es nicht gegen die Grenzen (ausgenommen Testvideos einer Person).
- **Nie doppelt bezahlen:** Der Stand jedes Clips wird vor jeder bezahlten Bestellung gespeichert. Fertige Clips werden nie neu bestellt, auch nicht nach einem Neustart. Bricht die Verbindung beim Bestellen ab, ist unklar, ob fal den Auftrag hat: Er zählt als bezahlt und wird nicht von selbst wiederholt. Eine klare Ablehnung (HTTP 4xx) zählt nicht.
- **Abgelehnt von der Inhaltsprüfung:** Lehnt fal oder das Videomodell den Auftrag ab (`content_policy_violation`), ist das endgültig. Es wird nicht noch einmal abgeholt und nichts von selbst neu bestellt ([Wenn die Inhaltsprüfung ablehnt](moderation.md#wenn-die-inhaltsprüfung-ablehnt)).
- **Ergebnis abholen:** Das Plugin geht davon aus, dass fal Ergebnisse der Warteschlange eine Stunde vorhält. Steht der regelmäßige Aufruf (Cron) länger still, kann ein bezahltes Video verloren sein.
- Die Kosten stehen unter **Auswertung → Kosten und Folgen**. Es sind Rechenwerte aus den gespeicherten Preisen; die Rechnung stellt fal.
- Die Untertitel haben mit Piper genaue Zeiten. Spricht fal, werden die Sätze nach ihrer Länge verteilt.

### Digitale Figur: mehrere Bilder bei MiniMax H3 Max

An der Person lassen sich unter **Digitale Figur** bis zu drei ihrer Bilder kennzeichnen: Gesicht von vorn, Gesicht seitlich, ganze Figur. Der Moderations-Assistent bietet dafür auf Klick, mit Preis vorher, ein Übersichtsbild an, aus dem die Ansichten kostenlos ausgeschnitten werden.

- Nur **MiniMax H3 Max** bekommt diese Bilder (als weitere `reference_image_urls`, das Startbild bleibt `image_url` und erste Referenz), dazu die auf 300 Zeichen gekürzte Beschreibung. HeyGen, Kling und LTX bekommen wie bisher ein Bild. Ohne Kennzeichnung ist jeder Auftrag unverändert.
- Kleidung, Tisch und Studio kommen immer aus dem Startbild; die weiteren Bilder zählen nur für Gesicht, Haare und Körperbau. Laut einem Versuch vom 31.12.2026 bringen mehrere Bilder bei frontaler Moderation keinen sichtbaren Vorteil.
- **Aufpreis:** 4.096 Referenz-Einheiten je Auftrag sind enthalten, danach 0,02 USD je 1.000 (gelesen am 31.12.2026 bei fal). Ein Bild zählt nach seinem Seitenverhältnis: 1:1 1.024, 4:3 oder 3:4 1.376, 16:9 oder 9:16 1.824, bis 5:2 2.560; dazu das erste Bild des Videos (16:9 rund 1.008). Der Aufpreis steht vor der Bestellung fest und zählt in alle Grenzen.
- Bilder echter Personen gehen nur mit bestätigter Einwilligung in die Übertragung zu fal hinaus. Ein Bild, das fehlt, ein Seitenverhältnis jenseits von 5:2 hat, sich nicht hochladen lässt oder nicht hinaus darf, wird weggelassen; der Clip trägt dann einen Hinweis.
- Das Testvideo im Assistenten verwendet weiter nur ein Bild.

### Stimme je Person

Auf der Seite der Person unter **Redaktion → Team** und für alle zusammen auf der Seite des Avatar-Dienstes unter **Stimmen des Dienstes** stehen je Moderation die Stimme und dazu:

| Angabe | Werte | Ohne Angabe |
|---|---|---|
| Tempo | 0,5 bis 2 | 1 |
| Tonlage | ganze Zahl von -12 bis 12 | 0 |
| Stimmung | neutral, fröhlich, traurig, wütend, ängstlich, angewidert, überrascht | neutral |

Werte und Grenzen laut [fal](https://fal.ai/models/fal-ai/minimax/speech-2.8-hd/api), gelesen am 30.12.2026. Sie gelten nur für die Stimme des Dienstes, nicht für Piper. Ohne Angaben klingt jede Stimme wie bisher.

- **Langsamer heißt teurer:** Bei halbem Tempo dauert der Ton etwa doppelt so lange, und das Video kostet entsprechend mehr. Schätzung und Aufteilung in Clips berücksichtigen das Tempo.
- **Kosten:** Jeder Text, den der Dienst spricht, kostet den Preis der Sprachausgabe (ein Preis für MiniMax und ElevenLabs, der gespeicherte), zusätzlich zum Video. Alle Tages- und Monatsgrenzen gelten.
- **ElevenLabs-Stimmen** (in der Liste mit „(ElevenLabs)“) kennen kein Tempo, keine Tonlage und keine Stimmung.
- **Wer spricht**, steht bei jeder Person: dieser Server, der Dienst oder niemand, weil etwas fehlt. Im Weg über den Avatar-Dienst darf in einem Gespräch eine Person mit Piper und die andere über den Dienst sprechen.
- **Begonnene Folgen** behalten die Stimme, mit der sie geplant wurden. Nach einer Änderung gelten fertige Clips bei einer neuen Freigabe als andere Clips und werden neu bestellt, auch wenn Piper sie gesprochen hat.
- **Testvideo** im Assistenten „Anchor erstellen“: Es verwendet die Angaben der Person ebenso. Der Assistent ändert sie nicht.

- **Bereitschaft einer Eilsendung:** Soll der Dienst sprechen und fehlt Stimme oder Preis, steht dort, dass die Stimme fehlt. Die geschätzten Kosten berücksichtigen langsames Sprechen; schnelles senkt sie vorsichtshalber nicht.

Einstellen darf das nur, wer die Einstellungen verwalten darf. Alle anderen in der Redaktion sehen auf der Seite der Person, wer spricht. Stimme und Angaben lassen sich bei fal ablegen und von dort übernehmen, siehe [fal.md](fal.md#stimme-einer-person).

### Stimme auf allen Videowegen

Die Stimme des Dienstes gilt für alle Videowege und reinen Tonfassungen: Avatar-Dienst, eigener Server und OpenHands. Das Bild entsteht wie bisher dort, wo es entsteht.

- **Voraussetzung:** Der Dienst ist eingeschaltet und vollständig eingerichtet (Datenschutz bestätigt, Schlüssel, Grenze, Preis je Minute und Preis der Sprachausgabe), und für jede Person, die spricht, ist eine Stimme gewählt. Ist der Dienst nicht eingeschaltet, bleibt alles wie bisher.
- **Vor dem Rendern** bestellt die Website den Ton je Textblock. An die Sandbox von OpenHands gehen nur fertige WAV-Dateien, nie ein Schlüssel. Untertitel und Kapitel richten sich nach der Länge der Dateien; die Sätze eines Blocks teilen sich seine Zeit nach ihrer Länge.
- **Ersatz:** Fehlt eine Stimme, ist eine Grenze erreicht, lehnt fal ab oder fällt aus, spricht Piper die **ganze** Folge (im Weg über den Avatar-Dienst den einzelnen Clip). Die Folge nennt den Grund.
- **Unklare Bestellung** (Verbindung beim Bestellen abgebrochen): zählt als bezahlt, wird nicht wiederholt, Piper spricht.
- Fertiger Ton wird unter Text und Stimme aufbewahrt (14 Tage) und bei einer neuen Freigabe und auf den anderen Wegen wiederverwendet.

### Bei fal abgelegte Bilder verwenden

Ist in der fal-Verbindung **Studios und Personen bei fal ablegen** eingeschaltet ([fal.md](fal.md)), lädt das Plugin das Startbild eines Clips nicht jedes Mal neu hoch, sondern gibt fal die Adresse des abgelegten Bilds. Der Ton des Clips geht weiter je Clip an fal und läuft dort nach einem Tag ab. Ohne den Schalter gilt das auch für das Bild, wie bisher.

- **Dasselbe Konto:** Die Adresse wird nur verwendet, wenn das Video mit dem Schlüssel der Verbindung bestellt wird, in der der Schalter an ist. Sonst wird wie bisher hochgeladen.
- **Echte Personen:** Ohne bestätigte Einwilligung an der Person, und solange niemand gesagt hat, ob sie echt oder erfunden ist, wird nichts dauerhaft abgelegt. Das gilt auch für Startbilder mit dieser Person. Das Video entsteht trotzdem, das Bild läuft dann nach einem Tag ab.
- **Größe:** Bilder über 1920 Pixel und andere Formate als JPEG und PNG nimmt nicht jedes Modell. Für sie legt das Plugin einmal eine verkleinerte JPEG-Fassung ab.
- **Vor jeder bezahlten Bestellung** sieht das Plugin nach, ob das Bild unter der Adresse noch zu laden ist. Wenn nicht, lädt es das Bild neu hoch. Gelingt auch das nicht, scheitert der Clip mit dem Grund, bevor etwas bestellt ist. Auch ein geändertes Bild wird neu hochgeladen.
- **Startbilder einer Sendung** (Person im Studio) legt das Plugin im Hintergrund ab, sobald sie übernommen sind: je Person, Szene und Format eines, in einer Sammlung mit dem Namen der Sendung innerhalb der Sammlung ihrer Redaktion. Sie entsteht nur einmal und behält ihren Namen, auch wenn die Sendung umbenannt wird. Wechselt die Sendung die Redaktion oder die Redaktion ihre Sammlung, entsteht dort eine weitere; die bisherige bleibt. Eine bei fal gelöschte Sammlung legt das Plugin nicht neu an. Ersetzte Startbilder bleiben bei fal liegen, bis sie dort jemand löscht.

### Folge aus einzelnen Clips

Je Block entsteht mindestens ein Clip, immer mit einer Person. Der eigene Server setzt die Clips zusammen.

- **Kosten vorher:** Vor der ersten Bestellung wird die ganze Folge geschätzt und gegen alle Grenzen geprüft, danach noch einmal jeder Clip mit seinem genauen Preis. Ist eine Grenze mittendrin erreicht, warten die übrigen Clips; fertige bleiben.
- **Höchstens zwei Bestellungen gleichzeitig.** Mehr nimmt fal von neuen Konten nicht sofort an.
- **Reserve für Eilmeldungen:** Ein Teil der Tagesgrenze lässt sich für Eilmeldungen zurückhalten ([eilmeldung.md](eilmeldung.md)). Ist für andere Folgen nur noch die Reserve übrig, übernimmt der nächste Weg oder die Folge wartet.
- **Fehlschlag:** Von selbst wiederholt das Plugin nur, was sicher nichts gekostet hat. Misslingt ein bezahlter Clip oder besteht er die Prüfung nicht, läuft an seiner Stelle das Standbild der Person mit demselben Ton (siehe [Prüfung jedes Clips](#prüfung-jedes-clips)). Trifft das mehr als die Hälfte der Clips, oder fehlen Ton oder Bild dafür, wartet die Folge drei Stunden auf einen Klick, danach übernimmt der nächste Weg. Ist noch kein Clip fertig, übernimmt er sofort. Gibt es keinen anderen Weg, wartet die Folge weiter.
- **Neu erzeugen:** Im Redaktionssystem zeigt `#/clips/<Folge>` je Clip Abschnitt, Person, Stand, Länge, Preis, Fehler, Prüfergebnis und einige Bilder. Wer Folgen freigeben darf, kann dort einen fertigen oder misslungenen Clip zum angezeigten Preis neu bestellen, solange die Folge in Arbeit ist. Clips, für die das Standbild läuft, lassen sich auch danach noch 7 Tage lang neu erzeugen.
- **Schnitt:** Größe, Bildrate und Lautheit (-18 LUFS) werden angeglichen, und jeder Clip wird auf die Länge seines Tons gekürzt. Über einem Schnitt innerhalb einer Meldung liegt kurz das Artikelbild, wenn es eines gibt; sonst wird hart geschnitten. Untertitel und Kapitel gehören zum fertigen Video.
- **Zwischenbild:** Setzt ein Block `insert`, liegt dieses Studiobild rund 2,5 Sekunden über seinem Anfang. Der Ton läuft weiter ([worker.md](worker.md)).
- **Eigene Videos** ([eigene-videos.md](eigene-videos.md)) sind keine Clips: Sie werden hier eingeschnitten, kosten nichts, stehen nicht in der Liste der Clips und lassen die Kostenschätzung unverändert. Der Ton der Folge ist auf diesem Weg einkanalig, auch der des Videos.
- **Kennzeichnung:** In jedem Clip mit einer Person stehen ihr Name und „virtuell“, zusätzlich zur KI-Kennzeichnung.
- **Dateien:** Ton und Clips liegen bis zum Ende der Folge unter `uploads/anh-clips/` in einem Ordner mit zufälligem Namen (Ort änderbar mit dem Filter `anh_avatar_clips_dir`). Sie werden gelöscht, wenn die Folge fertig oder verworfen ist, spätestens nach 14 Tagen ohne Änderung. Läuft in einer fertigen Folge ein Standbild als Ersatz, bleiben sie 7 Tage; die Frist steht bei den Clips. Auf nginx wirkt die mitgelieferte `.htaccess` nicht; dort schützt nur der Name.
- **Ausdruck und Bewegung:** Das Feld `anh_motion_prompt` an der Person (Englisch, höchstens 600 Zeichen) ersetzt die üblichen Sätze zu Ausdruck und Bewegung. Die festen Regeln zu Mund, Kamera und Bild bleiben.

### Zwei Moderationen in einem Clip (unerprobt)

Ist in der Sendung „Gemeinsam bei Begrüßung und Schluss“ oder „Durchgehend gemeinsam“ gewählt ([Sendungstypen](sendungstypen.md#zwei-moderationen-im-bild)), sind Startbilder eingeschaltet und gibt es das [gemeinsame Bild](studio.md#startbilder) der Szene, bekommt der Dienst dieses Bild mit beiden. Fehlt es, läuft der Block wie bisher mit einer Person.

- **Eine Tonspur, zwei Stimmen.** Aufeinanderfolgende Blöcke mit demselben Bild werden ein Clip, solange der Text in das Modell passt, etwa die geteilte Begrüßung. Die Stimmen sprechen nacheinander; bestellt wird jeder Teil einzeln und nur einmal. Dem Modell wird gesagt, wer links oder rechts wann spricht.
- **Gleicher Preis wie eine Person**, mit denselben Grenzen.
- **Ob der richtige Mund aufgeht, prüft niemand.** Die Prüfung der Clips misst bei zwei Personen weder Mund noch Gesicht. **Dieser Weg ist unerprobt:** Er wurde noch nie mit diesem Plugin bezahlt bei fal ausgeführt, vor allem nicht mit ähnlichen Stimmen und mehreren Wechseln. Der Versuch folgt später; die Probefolge selbst ansehen.
- **Neu erzeugen macht zwei Hälften.** Wird ein fertiger Clip mit zwei Personen noch einmal bestellt, entsteht je Bildhälfte ein eigenes Video mit der eigenen Stimme (die andere ist still); der Server setzt beide nebeneinander. Damit steht fest, wer spricht. Das kostet zwei Videos, und der angezeigte Preis nennt beide. Bei unruhigem Hintergrund kann in der Mitte eine Naht zu sehen sein. Ein Clip, den der Dienst gar nicht geliefert hat, wird wie vorher bestellt.
- Im Bild stehen beide Namen mit „virtuell“. OpenHands und der eigene Server bleiben unverändert.

### Prüfung jedes Clips

Jeder Clip wird nach dem Herunterladen auf dem eigenen Server gemessen, nur mit ffmpeg und ohne KI. Das kostet nichts und dauert je Clip rund eine Sekunde. Die Prüfung ersetzt weder die Freigabe noch den Faktencheck.

| Merkmal | Was gemessen wird | Vorgabe | Bei Verstoß |
| --- | --- | --- | --- |
| Schwarzes Bild | längste schwarze Strecke | höchstens 0,5 s | ersetzen |
| Eingefrorenes Bild | längste Strecke ohne jede Bewegung | höchstens 1,5 s | ersetzen |
| Flackern | Helligkeitssprünge hin und her in einer Sekunde | höchstens 5 | ersetzen |
| Länge | was am Ende zum Ton fehlt | höchstens 0,3 s | ersetzen |
| Ton | Lautstärkeverlauf der Tonspur gegen den bestellten Ton | mindestens 70 % | ersetzen |
| Zeitversatz | um wie viel Mund oder Tonspur zu früh oder zu spät sind | höchstens 0,3 s | ersetzen |
| Lippen | Mundöffnung gegen Lautstärke | mindestens 35 % | nur anzeigen |
| Gesicht | Ähnlichkeit mit dem Startbild an neun Stellen | mindestens 50 % | nur anzeigen |

Schwelle und Verhalten je Merkmal stehen auf der Seite des Avatar-Dienstes im Backend unter **Prüfung jedes Clips** („Clip ersetzen“ oder „Nur anzeigen“). Das Ergebnis je Merkmal ist eines von vier:

- **bestanden**
- **auffällig:** nahe an der Schwelle, oder darüber hinaus bei „Nur anzeigen“. Auch eine fehlende Tonspur ist nur auffällig, denn im fertigen Video läuft ohnehin der bestellte Ton.
- **durchgefallen:** Der Clip wird ersetzt.
- **nicht geprüft:** Es ließ sich nicht messen, zum Beispiel weil ffmpeg den Clip nicht lesen kann oder der Ton keinen Rhythmus hat. Das führt nie zu einem Ersatz. Lippen und Gesicht werden nur gemessen, wenn der Clip mit dem ersten Bild der Person beginnt, für das die Lage des Mundes eingestellt ist, und dessen Seitenverhältnis behält.

**Ersatz.** Das Startbild der Person steht still, dazu läuft der vorhandene Ton. Länge, Untertitel, Kapitel, Name und KI-Kennzeichnung bleiben gleich, und es wird nichts bestellt. Eine neue Freigabe derselben Worte übernimmt den Ersatz, ohne neu zu bestellen.

**Neu erzeugen nach Fertigstellung.** Vor dem Klick steht der Preis da. Es gelten dieselben Rechte und Grenzen wie sonst. Besteht der neue Clip die Prüfung, wird die Folge neu geschnitten und das Video auf der Website ausgetauscht; sonst bleibt der Ersatz. Bereits verschickte Beiträge auf anderen Kanälen behalten das alte Video, und nichts wird erneut verschickt. Das alte Video bleibt in der Mediathek, weil Beiträge darauf verweisen können. Wird die Freigabe zurückgezogen, endet auch die Neuerzeugung.

**Woher die Vorgaben kommen.** Gemessen an 108 selbst erzeugten Clips (zwei gezeichnete Figuren, drei Texte, 640 × 360): 18 gute mit wenig bis viel Bewegung, 90 mit je einem Fehler.

| Testclips | Messwert | Gute Clips | Ersetzt |
| --- | --- | --- | --- |
| 1 s schwarz / ganz schwarz | 1,04 s / 6,2 bis 7,9 s | 0 s | 12 von 12 |
| 3 s / ab 1,5 s eingefroren | 2,4 bis 3,0 s / 4,4 bis 6,4 s | 0 bis 0,24 s | 12 von 12 |
| Flackern | 25 | 0 | 6 von 6 |
| 1,6 s zu kurz | 1,59 bis 1,62 s | 0 bis 0,02 s | 6 von 6 |
| anderer Ton | 8 bis 67 % | 100 % | 6 von 6 |
| Mund 0,4 s zu früh oder zu spät | 0,36 bis 0,44 s | 0 bis 0,04 s | 12 von 12 |
| Mund und Ton 0,4 s zu spät | 0,40 bis 0,44 s | 0 bis 0,04 s | 6 von 6 |
| Mund 0,24 s zu spät | 0,24 bis 0,28 s | 0 bis 0,04 s | 0 von 6, auffällig |
| ohne Tonspur | keine Tonspur | 100 % | 0 von 6, auffällig |
| Mund bewegt sich nicht / zufällig | 1 bis 17 % / 7 bis 23 % | 70 bis 89 % | 0 von 12, auffällig |
| nach 2 s eine andere Person | 78 bis 82 % | 84 bis 91 % | 0 von 6, nicht erkannt |

Von den 18 guten Clips wurde keiner ersetzt. Zwei Merkmale stehen bewusst auf „nur anzeigen“:

- **Gesicht** trennt nicht sicher: Zwischen der schlechtesten guten und der besten falschen Person liegen kaum zwei Prozentpunkte. Die Vorgabe von 50 % meldet nur ganz andere Bilder.
- **Lippen** trennen bei den gezeichneten Figuren klar. Echte Gesichter mit Bart, Zähnen oder Schatten hat aber noch niemand gemessen. Die Messung sieht nur, ob sich der Mund im Takt der Worte bewegt, nicht ob er die richtigen Laute formt.

Echte Clips eines Dienstes waren nicht dabei, weil sie Geld kosten. Nach den ersten echten Folgen lohnt ein Blick auf die angezeigten Werte.

### Andere Treiber

- Die Kosten werden beim Bestellen aus der Textlänge geschätzt (800 Zeichen je Minute) und gezählt, auch wenn der Dienst die Bestellung danach ablehnt. Zusätzlich gilt die Grenze jeder Sendung.
- Ist die Tagesgrenze erreicht, übernimmt der nächste Weg; würde eine einzelne Folge sie überschreiten, wartet diese.
- Folgen mit eigenen Videos übernimmt der nächste Weg.
- Die Untertitel verteilen die Sätze nach ihrer Länge auf die Videodauer; der Dienst liefert keine Zeitmarken.

Welche Daten an den Dienst gehen: [datenschutz.md](datenschutz.md).

## Treiber schreiben

Ein Treiber erfüllt `Autonewshost\Render\Avatar\Driver` (`id`, `label`, `privacy_url`, `submit`, `poll`, `download`, `cancel`) und meldet sich an:

```php
add_filter( 'anh_avatar_drivers', function ( array $drivers ) {
	$drivers[] = new My_Avatar_Driver();
	return $drivers;
} );
```

`submit()` erhält eine `Request` (Sprechtext, Sprache, Titel, Name und Stimme der Moderation, Bilddatei, Kennzeichnung) und den Schlüssel. `download()` schreibt ein MP4 mit Bild und Ton. Netzaufrufe laufen über die HTTP-API von WordPress. Eine erreichte Nutzungsgrenze meldet der Treiber mit `RenderLimit`, jeden anderen Fehler mit `RenderException`.

Braucht ein Dienst eine fertige Tondatei, erfüllt der Treiber zusätzlich `SoundDriver` (`models`, `speech`, `prices_from`, `speak`). Dann macht das Plugin den Ton, rechnet den Preis aus seiner Länge und füllt in der `Request` auch `sound`, `seconds`, `start_picture`, `motion` und `model`. Für ihn gilt der Ablauf wie bei fal.ai, auch die Aufteilung in Clips und Folgen mit mehreren Personen; `submit()` wird je Clip einmal aufgerufen. `attachment` und `person` nennen dazu den Anhang des Startbilds und die Person darauf (0, wenn unbekannt); sie sind nur für Treiber gedacht, die Bilder beim Dienst wiederverwenden. Hat der Dienst eine Bestellung sicher nicht angenommen, wirft der Treiber `Rejected`; jeder andere Fehler beim Bestellen zählt als bezahlt. `FalDriver` ist das Vorbild.

Kann der Dienst eine Stimme schneller, höher oder in anderer Stimmung sprechen, erfüllt der Treiber zusätzlich `Expressive` (`voice_limits`, `speak_as`). `speak_as()` erhält nur, was von der unveränderten Stimme abweicht. Auch das ist freiwillig: Ohne die Schnittstelle, und wenn nichts eingestellt ist, wird `speak()` aufgerufen.

Lässt sich der Schlüssel kostenlos prüfen, erfüllt der Treiber zusätzlich `Checkable` (`check`) und gibt einen `Autonewshost\Newsdesk\Connections\Status` zurück. Die Prüfung darf nichts starten, nichts hochladen und nichts kosten. Das ist freiwillig: Ohne sie steht bei der Verbindung „Nicht geprüft“ mit dem Hinweis, dass dieser Anbieter keine Prüfung anbietet.
