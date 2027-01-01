# Studios

Im Redaktionssystem in der Sendung unter **Studio** legt man fest, wie eine Folge aussieht. Ohne Einstellungen gilt das eingebaute **Standardstudio** (Farben des Render-Skriptpakets, Autonewshost-Logo mit heller Schrift (`assets/studio/logo-on-dark.png`), kein Hintergrundbild).

Der Assistent hat vier Schritte mit einer Vorschau-Skizze: Name und Farben, Bilder/Intro/Jingle, Anordnung, Sendungen. Zu jeder gewählten Datei sind **Quelle und Nutzungsrecht Pflicht**. Ein Studio gilt für alle Redaktionen; ändern darf es nur, wer in jeder Redaktion, deren Sendungen es nutzen, Studios verwalten darf (`anh_manage_studio`). Im Papierkorb liegende Studios fallen auf das Standardstudio zurück.

## Szenen

Ein Studio kann mehrere Bilder desselben Raums haben. Eine **Szene** zeigt das **leere** Studio aus einem Blickwinkel; die Personen stellt der Renderer davor. Verwaltet werden sie im Bereich **Studioszenen** des Redaktionssystems (`#/szenen/<Studio>`), mit dem Recht `anh_manage_studio` in jeder Redaktion, die das Studio nutzt.

| Schlüssel | Szene | Gedacht für |
|---|---|---|
| `total` | Totale | das ganze Studio, zum Einstieg |
| `desk` | Moderation am Pult | eine Person; springt auch für jede Szene ohne Bild ein |
| `screen` | Pult mit Bildschirm | Meldungen mit Bild |
| `pair` | Zwei am Pult | gemeinsame Moderation |
| `talk` | Gespräch zu zweit | Gespräch |
| `round` | Diskussionsrunde | alle Teilnehmer |
| `close` | Nahaufnahme | hinter der sprechenden Person im Gespräch |
| `breaking` | Eilmeldung | Eilausgaben |

- **Fehlt ein Bild**, gilt `desk`, dann der Hintergrund des Studios, dann die Hintergrundfarbe. Ein Studio ohne Szenen sieht aus wie bisher.
- Jedes Bild braucht **Quelle und Nutzungsrecht**, Typen und Größe wie beim Hintergrund. Am besten Querformat ab 1280 × 720; Videos im Hochformat zeigen die Mitte.
- **Umgebung** und **Stil** des Studios (je höchstens 1000 Zeichen) fließen mit dem Stil des Senders in den Auftragstext jedes neuen Bilds ein, auch bei Personen, deren Sendung dieses Studio nutzt. Vorhandene Bilder ändern sie nicht.
- **Neu erzeugen** geht mit einer fal-Verbindung: je Auftrag eine Szene, Preis vor dem Klick, mit den Grenzen aus [fal.md](fal.md). Eine vorhandene Szene oder der Hintergrund kann als Vorlage dienen, damit der Raum gleich bleibt. Ein fertiges Bild wird erst verwendet, wenn man es auswählt; ein vorhandenes wird nur nach Bestätigung ersetzt und bleibt in der Mediathek. Ohne fal bleibt das Hochladen.
- **Vorhandenes Bild wählen:** Statt hochzuladen, lässt sich ein Bild nehmen, das schon da ist: ein Bild desselben Studios oder eines aus der Mediathek (nur mit dem WordPress-Recht `upload_files`). Quelle und Nutzungsrecht sind bei Studiobildern schon bekannt und werden übernommen; bei Bildern aus der Mediathek müssen sie eingetragen werden. Nichts wird dabei gelöscht, und das Bild der Szene bleibt in der Mediathek.
- **Auch bei fal:** Umgebung und Szenen lassen sich auf Klick als Einträge in der Bibliothek des fal-Kontos anlegen und aktualisieren, siehe [fal.md](fal.md#studio-in-der-fal-bibliothek). Mit dem Schalter **Studios und Personen bei fal ablegen** geschieht das [ohne Klick](fal.md#studios-dauerhaft-bei-fal-ablegen). ANH braucht diese Einträge nicht und löscht sie nie: Wer eine Szene oder das Studio entfernt, löscht den Eintrag bei fal selbst.
- **Ohne Pult:** Für `total`, `desk`, `screen`, `pair` und `breaking` gibt es beim Erzeugen eine zweite Fassung. Sie hat einen eigenen Blickwinkel und verlangt, Pult und Tisch wegzulassen, auch wenn die Vorlage eines zeigt. Der gespeicherte Blickwinkel der Szene bleibt dabei unverändert.
- Der vollständige Auftragstext mit der Version des Senderstils steht am Bild (Metafeld `_anh_style_prompt`).
- Szenen wirken nur beim Weg OpenHands. Der Renderer auf dem eigenen Server und Kurzvideos zeigen weiter das eine Hintergrundbild.

**Export und Import** (Wartung) nehmen Studios mit Farben, Anordnung, Umgebung, Stil und den Blickwinkeln der Szenen mit, aber keine Dateien. Ein vorhandenes Studio mit demselben Namen wird überschrieben und behält seine Bilder.

## Startbilder

Ein **Startbild** zeigt eine Person der Sendung in einer Szene des Studios. Damit beginnen die Clips des Avatar-Dienstes statt mit dem Porträt. Verwaltet werden Startbilder je Sendung im Bereich **Startbilder** (`#/startbilder/<Sendung>`, verlinkt auf der Sendungsseite), mit dem Recht `anh_manage_shows`.

- **Einschalten** je Sendung. Vorhandene Sendungen bleiben aus und verhalten sich wie bisher; bei neuen ist es vorgeschlagen, wenn der Avatar-Dienst eingerichtet ist.
- **Welche Bilder:** jede Person, die nach der Moderationswahl der Sendung auf Sendung sein kann, in jeder Szene, in der sie dort spricht. 16:9 ist vorausgewählt, 9:16 (für Kurzvideos) wird angeboten.
- **Zwei Moderationen zusammen:** Sind zwei Moderierende gemeinsam zu sehen ([Sendungstypen](sendungstypen.md#zwei-moderationen-im-bild)), kommt je solcher Szene ein gemeinsames Bild in 16:9 dazu. Darauf steht immer dieselbe Person links und die andere rechts, damit im Video der richtige Mund aufgeht. Vorlagen sind beide Gesichter und das Studio (Bild 1 bis 3); die Beschreibung kennt zusätzlich `@partner`. Diese Bilder halten keine Folge auf: fehlt eines, läuft die Folge wie bisher abwechselnd. Kurzvideos in 9:16 behalten eine Person.
- **Zustände:** fertig, fehlt, veraltet, in Arbeit, neues Bild zum Ansehen, fehlgeschlagen. „Fehlendes erzeugen“ zeigt Anzahl und Gesamtpreis und bestellt entweder alle oder keines: Der Preis darf seit der Anzeige nicht gestiegen sein, und jede Grenze muss für alle reichen.
- **Je Bild:** übernehmen oder weglegen, mit einem Satz korrigieren, neu erzeugen oder ein eigenes hochladen. Ein neues Bild ersetzt das alte erst nach „Übernehmen“. Ohne fal geht alles mit eigenen Bildern.
- **Vorlagen** sind das Bild der Person (Outfit dieser Sendung, sonst das erste Bild) und das Szenenbild (sonst `desk`, sonst der Hintergrund des Studios). Ohne eines davon wird nichts bestellt.
- **Beschreibung mit Bausteinen:** `@person`, `@studio` und `@scene` (auch `@szene`) ersetzt Autonewshost selbst. Stil und Verbote des Senders kommen immer dazu. Ein unbekannter Baustein wird gemeldet, dann wird nichts bestellt.
- **Pose:** Wie die Szene (voreingestellt), stehend ohne Pult, stehend neben dem Bildschirm, sitzend im Sessel ohne Tisch, Nahaufnahme oder eigene Pose in wenigen Worten. Die Vorgabe der Sendung gilt für `total`, `desk`, `screen`, `pair` und `breaking`; jedes Bild kann davon abweichen, auch Gespräch, Runde und Nahaufnahme. Die Pose steht dort, wo die Beschreibung `@scene` enthält. Ohne `@scene` wirkt die Auswahl nicht.
- **Pult weglassen:** Bei „stehend“ und „sitzend im Sessel“ (bei eigener Pose mit Häkchen) darf das Bild Pult und Tisch des Szenenbilds weglassen; Raum, Farben und Licht bleiben. Ob das Modell sich daran hält, ist nicht mit bezahlten Bildern geprüft. Sicherer ist ein Raumbild ohne Pult.
- **Raumbild:** Statt des Szenenbilds kann ein anderes Bild desselben Studios (Szene oder Hintergrund) als Raum dienen, als Vorgabe der Sendung oder je Bild. Das Studio bleibt unverändert. Fehlt das gewählte Bild später, gilt wieder das Szenenbild.
- **Vorhandenes Bild wählen:** Statt ein Bild zu bestellen oder hochzuladen, lässt sich eines nehmen, das schon da ist, aus vier Quellen: die Startbilder derselben Person, die Bilder des Studios, die Mediathek (nur mit dem WordPress-Recht `upload_files`) und die Sammlung der Redaktion bei fal (nur Administration; das Bild wird dabei in die Mediathek geholt). Jede Wahl prüft der Server: Format (JPEG, PNG oder WebP), Größe, Hoch- oder Querformat, und ob das Bild dieser Person oder diesem Studio gehört. Das neue Bild ersetzt das alte erst nach „Übernehmen“. Vorhandene Dateien werden nie gelöscht, auch nicht nach einer gescheiterten Übernahme.
- **Pose aus einem Bild:** Statt einer festen Pose kann die Körperhaltung aus einem Bild kommen, aus denselben Quellen. Das Bild wird die dritte Vorlage (Bild 3) im Auftrag; übernommen wird nur, wie der Körper steht oder sitzt und wie die Kamera rahmt, nie Gesicht, Kleidung oder Raum. Bild 3 muss sich von Bild 1 und 2 unterscheiden, sonst fällt die Vorlage weg. Die Vorgabe der Sendung kennt diese Pose nicht, sie gilt je Bild.
- **Platz in der Szene:** Wie die Pose gilt der Platz für `total`, `desk`, `screen` und `breaking`, als Vorgabe der Sendung und je Bild abweichend; er wirkt nur bei einer Person, 9:16 kennt keinen Platz. Ob das Bildmodell den Platz einhält, ist nicht mit bezahlten Bildern geprüft; deshalb das Bild vor dem Übernehmen ansehen. Ohne eigene Wahl steht die Person dort, wo die Szene sie vorsieht.
- **Eingeblendet oder in der Szene:** Auf der Sendungsseite unter **Moderation im Bild** steht, wo die moderierende Person im Video steht. **Eingeblendet** (voreingestellt) stellt die Figur vor das Studiobild, das kann jeder Videoweg. **In der Szene** setzt die Person in den Raum, mit Licht und Schatten; das kann nur der Avatar-Dienst, und er braucht dafür ein Startbild jeder Person in 16:9. Fehlt eine Voraussetzung, bleibt „In der Szene“ gesperrt und nennt den Grund. Scheitert ein Weg, übernimmt der nächste eingerichtete die Folge und zeigt die Moderation, wie er kann; die KI-Kennzeichnung bleibt in jedem Fall im Bild. Wo die eingeblendete Figur steht, wird im Studio gewählt.
- **Veraltet** wird ein Bild, wenn sich Pose, Raumbild, Bild oder Outfit der Person, das Szenenbild, die Beschreibung von Person oder Studio oder der Stil des Senders ändert. Der Grund steht dabei. Es bleibt in Verwendung, neu erzeugt wird nur auf Klick.
- **Kosten:** Es gelten die Grenzen aus [fal.md](fal.md) und dazu eine Monatsgrenze je Sendung (Vorgabe 5 US-Dollar).

**In der Produktion** entsteht nie ein Bild. Fehlt eines, wartet das Video (Auftrag mit dem Grund `missing: start pictures: …`), bevor beim Dienst etwas bestellt wird; der Text der Folge entsteht trotzdem. „Heute“ nennt Person, Szene und Format und bietet zwei Wege: Bilder nachholen oder diese Folge mit dem Porträt produzieren. Wie bei jedem Wartegrund gibt der Auftrag nach sieben Tagen auf. Andere Renderer verwenden keine Startbilder und warten nicht darauf.

**Kurzvideos:** Gibt es zu Person und Szene der Meldung ein Bild in 9:16, füllt es den Hintergrund. Die Person darin steht still. Damit nichts das Gesicht verdeckt, liegt es in der unteren Bildhälfte, und die Untertitel stehen oben. Ohne Bild sieht das Kurzvideo aus wie bisher; es wartet nie.

Für andere Teile des Plugins liefert `Startbild\Pictures::find( $show, $scene, $format )` Person, Bild und Zustand, ohne Bild den Zustand `missing`.

## Das Bild im Formular

Die Seite eines Studios zeigt oben das Studiobild mit den Flächen für Figur, Überschrift, Quellen, Untertitel, Logo, Sendername und KI-Kennzeichnung. Ein Klick auf eine Fläche und dann auf einen der angebotenen Plätze setzt die Einstellung; Ziehen rastet auf denselben Plätzen ein. Darunter stehen dieselben Plätze noch einmal als Auswahlfelder, damit Tastatur und Screenreader ohne das Bild auskommen. Gespeichert wird wie bisher mit dem Formular: `presenter_position`, `source_position` und `subtitle_position` behalten ihre Namen und Werte, das Video ändert sich nicht.

Das Bild zeigt Szene und Format, oben umschaltbar (16:9, 9:16) und eine Sendung, die das Studio verwendet. Eine Fläche, die dort nicht wirkt, steht gestrichelt mit einem Grund: im Hochformat steht die Figur immer in der Mitte, bei einer Sendung mit „In der Szene“ gilt der Platz in der Szene, und der Renderer auf dem eigenen Server zeigt weder Figur noch Quellen. Bei „In der Szene“ führt ein Link zu den Startbildern der Sendung. Fest sind die KI-Kennzeichnung unten rechts, das Logo oben rechts und der Sendername oben links; sie tragen ein Schloss mit Grund. Überdeckt eine Fläche eine andere oder liegen Quellen oder Untertitel über dem Gesicht, nennt das Bild das als Hinweis; das Speichern bleibt möglich.

## Die Maßtabelle

`assets/studio-layout.json` hält die Maße, mit denen das Bild gezeichnet wird: Frames (1280 × 720 und 720 × 1280), Rand, Fläche der Figur je Platz, Band der Überschrift, Quellen, Untertitel, Logo, Sendername und KI-Kennzeichnung. `Studio\Layout` rechnet daraus die Flächen in Pixeln; die REST-Route `GET /autonewshost/v1/sendungen/studios/flaechen` liefert sie mit den Bildern des Studios, den Sendungen des Studios und dem eingerichteten Videoweg an die Vorschau.

Der Worker wird getrennt installiert und liest die Tabelle zur Laufzeit nicht; `worker/anh_render/cards.py` und `reel.py` behalten ihre Zahlen. Damit beide nicht auseinanderlaufen, vergleicht `worker/tests/test_layout.py` die Tabelle mit dem, was die Zeichenfunktionen wirklich tun, und schlägt bei einer Abweichung fehl. Wer eine Zahl im Worker ändert, ändert sie auch in der Tabelle.

Geschätzt ist nur die Breite der KI-Kennzeichnung: sie folgt aus der Länge des Textes (13,2 px je Zeichen bei 16 px Rand, höchstens bis zwischen die Ränder). Die Ränder stimmen genau; bei einer anderen Schrift kann die Breite um etwa ein Zehntel abweichen.

Nicht in der Vorschau: ein Rechteck für den Bildschirm je Szene. Solange es fehlt, warnt das Bild nicht davor, dass die Figur den Bildschirm verdeckt.

## Übergabe an die Renderer

`RenderJob.studio` enthält `id`, `background_color`, `accent_color`, `station_name`, `logo_mode` (`plugin`, `own`, `none`), `presenter_position`, `source_position`, `subtitle_position` und `media` (je Platz `attachment_id`, `source`, `rights`). Für OpenHands legt `Studio\RenderData::bundle()` die Dateien neben `job.json` und nennt sie dort als `station.logo` bzw. `studio.background`, `studio.intro`, `studio.outro`, `studio.jingle`.

Hat das Studio Szenen, kommt `scenes` dazu (je Schlüssel `attachment_id`, `source`, `rights`). Welche Szene ein Block zeigt, steht im Auftrag als `scene` am Block. `bundle()` legt nur die Bilder bei, die der Auftrag braucht (`studio-scene-<Schlüssel>.*`), und nennt sie in `studio.scenes`. Fehlende oder unbrauchbare Dateien lässt es weg. Ohne `scene` an den Blöcken ist der Auftrag derselbe wie vor den Szenen.

## Wirkung im Video

| Einstellung | OpenHands (Skriptpaket) | Renderer auf dem eigenen Server |
|---|---|---|
| Farben, Sendername, Logo, Hintergrund | ja | ja |
| Szenen | ja, je Block | nein, immer der Hintergrund |
| Startbilder | nein, nur bei Kurzvideos (9:16) | nein, nur beim Avatar-Dienst und bei Kurzvideos (9:16) |
| Platz der eingeblendeten Figur | links, Mitte, rechts (Querformat; im Hochformat immer Mitte) | entfällt, kein Moderator im Bild |
| Moderation in der Szene | nein, die Figur steht immer vor dem Studiobild | nur beim Avatar-Dienst; sonst eingeblendet |
| Platz der Quellen | unten links, oben links | entfällt, keine Quellen im Bild |
| Platz der Untertitel | Kurzvideos: eingebrannt oben oder unten; Folgen: Position in der VTT-Datei | Position in der VTT-Datei |
| Jingle | einmal vor dem ersten Satz, auch in reinem Audio | ebenso (nur mit FFmpeg) |
| Intro, Outro | vor und nach der Folge, nur im Video | ebenso |

Von Intro, Outro und Jingle werden höchstens 30 Sekunden verwendet. Intro und Outro dürfen 50 MB groß sein, Jingle und Bilder 20 MB. Die KI-Kennzeichnung steht auch auf jedem Bild von Intro und Outro. Kurzvideos haben weder Intro, Outro noch Jingle. Lässt sich eine Datei nicht lesen, entsteht die Folge ohne sie (`result.json`: `studio.skipped`). Zeiten der Untertitel und Abschnitte zählen ab Beginn der fertigen Datei.
