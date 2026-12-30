# Figuren und Bilder aus fal

Wer im eigenen Konto bei [fal.ai](https://fal.ai) Figuren gespeichert oder Bilder in Sammlungen gelegt hat, kann sie ins Redaktionssystem übernehmen und dort neue Bilder erzeugen. Der Bereich **Bilder aus fal** hat keinen Eintrag in der Navigation. Er ist über die Studioseite (**Aus fal holen** bei Hintergrund und Logo) oder die Adresse `#/fal` erreichbar.

**Nur die Administration** (WordPress-Recht `manage_options`) kann den Bereich öffnen, weil in einem fal-Konto oft Figuren verschiedener Projekte liegen. Übernommene Bilder gehören danach zur gewählten Redaktion und lassen sich dort wie jedes andere Bild verwenden.

## Voraussetzung

Eine eingeschaltete Verbindung vom Typ **fal.ai** unter **AutoNewsHost → Verbindungen**. Es ist dieselbe, die Bilder zu Meldungen erzeugt; gibt es mehrere, gilt die erste eingeschaltete mit Schlüssel. Der Schlüssel braucht bei fal das Recht, „Assets“ zu lesen; der Umfang „API“ genügt. Die Statusprüfung der Verbindung zeigt, ob Figuren und Sammlungen lesbar sind.

## Figur ins Team übernehmen

1. Figur auswählen, dann eine neue oder vorhandene Person.
2. Bilder einzeln an- oder abwählen (höchstens 8 auf einmal) und das erste Bild festlegen. Das erste Bild moderiert die Sendung.
3. Bei einer neuen Person Redaktion, Name und Aussehen prüfen. Das Aussehen ist die Beschreibung aus fal.
4. Nutzungsrecht bestätigen und dass keine reale Person ohne Einwilligung nachgebildet ist.

Bei einer vorhandenen Person kommen die Bilder dazu. Name und Aussehen ändern sich nur, wenn man sie ankreuzt; Stimme, Sendetage und alles andere bleiben.

**Erneut holen** zeigt, was sich bei fal seit der Übernahme geändert hat. Von selbst wird nichts überschrieben.

## Bild ins Studio übernehmen

Es erscheinen nur Bilder, die bei fal in einer **Sammlung** liegen. Eine gespeicherte Szene muss man dort also zuerst in eine Sammlung legen. Zu jedem Bild sind Quelle und Nutzungsrecht Pflicht. Ein Bild, das das Studio an diesem Platz schon verwendet, wird ersetzt und bleibt in der Mediathek.

## Neues Bild erzeugen

- **Grenzen zuerst:** Ohne Tages- *und* Monatsgrenze in US-Dollar wird nichts erzeugt. Die Grenze der fal-Verbindung gilt zusätzlich. Tag und Monat richten sich nach der Zeitzone der Website, die Grenze der Verbindung zählt nach UTC.
- **Preis vor dem Klick:** fal rechnet den Preis kostenlos aus. Nennt fal keinen genauen Preis oder antwortet nicht, wird das Bild nicht erzeugt.
- **Vorlagenbilder** nimmt nur ein Modell an, dessen Preis fal auch mit Vorlagen im Voraus nennt (derzeit Nano Banana). Zur Auswahl stehen die letzten Bilder aus fal.
- **Im Hintergrund:** Der Auftrag läuft über WP-Cron, die Seite darf geschlossen werden. Mit `DISABLE_WP_CRON` braucht es den Cron-Aufruf aus der [Installation](installation.md).
- Der Auftragstext, das Modell und der Preis stehen am fertigen Bild (Metafeld `_anh_fal`), die Kosten in der Nutzungstabelle mit dem Zweck `fal_image`.

### Nichts doppelt bezahlen

Ein Auftrag wird genau einmal gesendet. Bricht die Verbindung dabei ab, weiß niemand, ob fal ihn angenommen hat: Er wird als **unklar** gezeigt, zählt als bezahlt und wird nicht noch einmal gesendet. Dann im fal-Konto nachsehen. Lässt sich nur das fertige Bild nicht laden, holt **Erneut abholen** es kostenlos.

Kosten zählen, sobald fal den Auftrag angenommen hat, auch wenn dort danach kein Bild entsteht. Lehnt fal ihn sofort ab, kostet er nichts.

## Szenen eines Studios

Im Bereich **Studioszenen** (siehe [studio.md](studio.md#szenen)) kann auch die Redaktion Bilder bestellen, wenn sie das Studio verwalten darf. Sie sieht dort weder die Figuren und Sammlungen des Kontos noch die Grenzen, nur den Preis und den Grund, falls etwas nicht geht. Es gelten dieselben Grenzen, die die Administration festlegt.

## Moderation erstellen

Im Assistenten **Anchor erstellen** (siehe [moderation.md](moderation.md)) bestellt, wer das Personal der Redaktion verwalten darf, Bilder einer erfundenen Person. Figuren, Sammlungen und Grenzen des Kontos bleiben auch dort der Administration vorbehalten.

## Was das Plugin mit fal tut und nicht tut

- Es ändert und löscht bei fal nichts. Die Übernahme startet kein Modell.
- Bilder lädt der Server nur über `https` von `fal.media` und dessen Subdomains, auch nach einer Weiterleitung. Erlaubt sind JPEG, PNG und WebP bis 20 MB; geprüft wird der Inhalt, nicht der Name. Bilder über 2048 Pixel Kantenlänge werden verkleinert.
- Die Bilder werden kopiert. Verschwindet die Figur oder das Konto, bleibt im Plugin alles erhalten.
- Listen aus fal werden fünf Minuten zwischengespeichert; **Neu laden** und **Erneut holen** fragen sofort neu.
- Der Schlüssel verlässt den Server nur in Richtung fal.

Welche Daten an fal gehen: [datenschutz.md](datenschutz.md).

## Für die Entwicklung: der Baustein „Bild erzeugen“

`Autonewshost\Fal\ImageMaker` erzeugt Bilder auch für andere Bereiche. Rechte prüft der Aufrufer.

| Methode | Zweck |
|---|---|
| `estimate( $request )` | Preis und gegebenenfalls der Grund, warum es nicht geht. `$request`: `model`, `format`, `templates` (Anhang-Nummern, höchstens 4), `prompt` |
| `submit( $id, $request, $price, $user, $context, $style )` | Bestellt. `$id` ist eine selbst gewählte UUID; dieselbe Nummer liefert denselben Auftrag. `$price` ist der gezeigte Preis, ein höherer wird abgelehnt. Optional: `$context` sagt, wofür das Bild ist (etwa `studio` und `scene`), `$style` ist das Ergebnis von `Style\Prompt::snapshot()` und wird am Bild gespeichert |
| `poll( $id )` | Stand: `state`, `open`, `usd`, `error`, `again`, `image` |
| `store( $id )` | Holt das Ergebnis eines fehlgeschlagenen Auftrags kostenlos noch einmal |
| `stored( $id )` | Das fertige Bild eines Auftrags, auch wenn der Auftrag selbst schon aufgeräumt ist |
| `of_context( $key, $value )` | Aufträge mit diesem Kontext, auch fertige. `current()` lässt Aufträge mit Kontext weg |

Im Redaktionssystem gibt es dazu das Bedienfeld `anhRedaktion.PictureMaker` (`assets/redaktion/fal.js`, Eigenschaften im Kopf der Datei). Skript und REST-Routen unter `/fal` gibt es nur für die Administration; ein Bereich für andere Rollen braucht eigene Routen.
