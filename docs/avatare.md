# Avatare: Figur, eigenes Bild und externe Dienste

Alles ist ab Werk aus. Die Einstellungen stehen unter **AutoNewsHost → Connections → Avatar service: use and limit**.

## Figur oder eigenes Bild je Moderation

Wer Mitarbeiter einer Redaktion verwalten darf, wählt je Moderation unter *Appearance in videos*:

- **No avatar (still picture)**: Standard, Folgen bleiben wie bisher.
- **Figure "Alex" / "Kim"**: eine gezeichnete Figur, deren Mund der Sprache folgt.
- **Own picture**: das erste Bild der Moderation. Mitte und Größe des Mundes werden als Anteile des Bildes angegeben (0 bis 1; Breite unter 0,5, Höhe unter 0,2). Passt das Rechteck nicht ins Bild, entsteht die Folge mit Standbild.

Die Bewegung entsteht im Render-Skriptpaket ([worker.md](worker.md), „Avatar und Lippenbewegung“), also auf dem Weg **openhands**. Der Weg **local** zeigt weiterhin ein Standbild.

## Externer Avatar-Dienst

Das Plugin bringt einen Treiber für **fal.ai** mit; eine Erweiterung kann weitere ergänzen. Ab Werk ist der Dienst aus.

Wer die Einstellungen verwalten darf, legt fest: Anbieter, Schlüssel, Tagesgrenze in US-Dollar, Preis je Videominute, Bestätigung des Datenschutzhinweises und „Videos bei diesem Dienst bestellen“.

- Ohne Schlüssel, Tagesgrenze und Preis über 0 wird nichts bestellt.
- Anbieter und Schlüssel stehen in **Verbindungen → Avatar-Dienst** und werden verschlüsselt gespeichert (Ableitung aus den Salts der Seite). Solange Factchecker aktiv ist, gibt es diese Seite nicht; dann werden sie hier eingetragen. Grenze, Preis und Bestätigung bleiben hier.
- Nach einem Wechsel des Anbieters wird der alte Schlüssel entfernt und nichts bestellt, bis der Datenschutzhinweis hier erneut bestätigt ist.
- Der Dienst kommt vor den anderen Wegen, aber nur für Video. Folgen mit mehreren Personen macht er nur, wenn der Treiber fertigen Ton annimmt wie fal.ai.
- Nötig ist **FFmpeg mit `drawtext`** auf dem eigenen Server (wie beim Weg local): Die KI-Kennzeichnung wird nach dem Herunterladen in jedes Bild geschrieben, unabhängig davon, was der Dienst geliefert hat. Ohne FFmpeg wird der Dienst nicht benutzt.

### fal.ai einrichten

1. Unter **Verbindungen → Avatar-Dienst** den Anbieter *fal.ai* wählen. Bleibt der Schlüssel leer, gilt der Schlüssel der eingeschalteten fal-Verbindung; dann zählen die Kosten auch dort, und deren Grenze gilt zusätzlich. Die Seite nennt den benutzten Schlüssel.
2. Unter **Connections → Avatar service: use and limit** Modell, Preise und Tagesgrenze prüfen und speichern. Die Preise sind mit den Listenpreisen vorbelegt und änderbar. Maßgeblich ist, was gespeichert ist.
3. Hat der Server kein Piper: je Moderation eine Stimme des Dienstes wählen. Ohne gewählte Stimme wird nichts bestellt.
4. Je Moderation unter *Appearance in videos* **Own picture** wählen. Dieses Bild ist das Startbild; ohne es wird nichts bestellt. In Folgen mit mehreren Personen braucht jede, die spricht, ein eigenes Bild und eine eigene Stimme. Fehlt bei einer etwas, wird für die ganze Folge nichts bestellt, und der nächste Weg übernimmt.

| Modell | Listenpreis je Minute | Längster Ton | Gewerbliche Nutzung laut fal |
|---|---|---|---|
| **HeyGen Avatar 6 Turbo** (Standard) | 3,00 USD (1080p) | 300 s, vorsichtiger Wert: fal nennt keine Grenze, HeyGen selbst [600 s](https://developers.heygen.com/docs/usage-limits.md) | [„Commercial use“, „Partner“](https://fal.ai/models/heygen/avatar-6/turbo/image-to-video) |
| **Kling AI Avatar v2 Standard** (erste Alternative) | 3,372 USD | 100 s, vorsichtiger Wert: fal nennt keine Grenze, Kling selbst [300 s und 5 MB](https://kling.ai/document-api/api/video/avatar.md) | [„Commercial use permitted (Partner)“](https://fal.ai/models/fal-ai/kling-video/ai-avatar/v2/standard) |
| **MiniMax H3 Max** | 4,80 USD (768P) | 15 s laut fal | [„Commercial use“](https://fal.ai/models/minimax/h3-max/reference-to-video) |
| Sprache: **MiniMax Speech 2.8 HD** | 0,10 USD je 1000 Zeichen | 10.000 Zeichen | [„Commercial use“, „Partner“](https://fal.ai/models/fal-ai/minimax/speech-2.8-hd) |

Preise, Grenzen und Nutzungsrechte: **gelesen am 29.12.2026**. Sie können sich jederzeit ändern. Jedes Modell hat eigene Bedingungen; maßgeblich sind die Modellseite und die [Nutzungsbedingungen von fal](https://fal.ai/legal/terms-of-service) (Abschnitt 14 zu Modellen Dritter). Das ist keine Rechtsberatung.

### Ablauf und Kosten bei fal.ai

- **Zuerst der Ton:** Piper auf dem eigenen Server, sonst die Sprachausgabe von fal. Scheitert Piper und ist eine Stimme des Dienstes gewählt, spricht der Dienst.
- **Dann der Preis:** Aus der Länge des Tons (auf ganze Sekunden aufgerundet) ergeben sich die Kosten, bevor das Video bestellt wird. Geprüft werden die Tagesgrenze des Dienstes sowie Tages- und Monatsgrenze der Sendung. Passt die Folge heute nicht mehr, wartet sie. Ist sie allein teurer als eine Grenze, übernimmt der nächste Weg. Auch der bezahlte Ton zählt.
- **Zu lang:** Ein Block, der länger ist als beim Modell erlaubt, wird an Satzgrenzen geteilt, nie mitten im Satz. Passt ein einzelner Satz nicht, wird gar nichts bestellt, und der nächste Weg übernimmt.
- **Nie doppelt bezahlen:** Der Stand jedes Clips wird vor jeder bezahlten Bestellung gespeichert. Fertige Clips werden nie neu bestellt, auch nicht nach einem Neustart. Bricht die Verbindung beim Bestellen ab, ist unklar, ob fal den Auftrag hat: Er zählt als bezahlt und wird nicht von selbst wiederholt. Eine klare Ablehnung (HTTP 4xx) zählt nicht.
- **Ergebnis abholen:** Das Plugin geht davon aus, dass fal Ergebnisse der Warteschlange eine Stunde vorhält. Steht der regelmäßige Aufruf (Cron) länger still, kann ein bezahltes Video verloren sein.
- Die Kosten stehen unter **Auswertung → Kosten und Folgen**. Es sind Rechenwerte aus den gespeicherten Preisen; die Rechnung stellt fal.
- Die Untertitel haben mit Piper genaue Zeiten. Spricht fal, werden die Sätze nach ihrer Länge verteilt.

### Folge aus einzelnen Clips

Je Block entsteht mindestens ein Clip, immer mit einer Person. Der eigene Server setzt die Clips zusammen.

- **Kosten vorher:** Vor der ersten Bestellung wird die ganze Folge geschätzt und gegen alle Grenzen geprüft, danach noch einmal jeder Clip mit seinem genauen Preis. Ist eine Grenze mittendrin erreicht, warten die übrigen Clips; fertige bleiben.
- **Höchstens zwei Bestellungen gleichzeitig.** Mehr nimmt fal von neuen Konten nicht sofort an.
- **Fehlschlag:** Von selbst wiederholt das Plugin nur, was sicher nichts gekostet hat. Misslingt ein bezahlter Clip und ist schon ein anderer fertig, wartet die Folge drei Stunden auf einen Klick, danach übernimmt der nächste Weg. Ist noch keiner fertig, übernimmt er sofort. Gibt es keinen anderen Weg, wartet die Folge weiter.
- **Neu erzeugen:** Im Redaktionssystem zeigt `#/clips/<Folge>` je Clip Abschnitt, Person, Stand, Länge, Preis und Fehler. Wer Folgen freigeben darf, kann dort einen fertigen oder misslungenen Clip zum angezeigten Preis neu bestellen, solange die Folge in Arbeit ist.
- **Schnitt:** Größe, Bildrate und Lautheit (-18 LUFS) werden angeglichen, und jeder Clip wird auf die Länge seines Tons gekürzt. Über einem Schnitt innerhalb einer Meldung liegt kurz das Artikelbild, wenn es eines gibt; sonst wird hart geschnitten. Untertitel und Kapitel gehören zum fertigen Video.
- **Zwischenbild:** Setzt ein Block `insert`, liegt dieses Studiobild rund 2,5 Sekunden über seinem Anfang. Der Ton läuft weiter ([worker.md](worker.md)).
- **Kennzeichnung:** In jedem Clip mit einer Person stehen ihr Name und „virtuell“, zusätzlich zur KI-Kennzeichnung.
- **Dateien:** Ton und Clips liegen bis zum Ende der Folge unter `uploads/anh-clips/` in einem Ordner mit zufälligem Namen (Ort änderbar mit dem Filter `anh_avatar_clips_dir`). Sie werden gelöscht, wenn die Folge fertig oder verworfen ist, spätestens nach 14 Tagen ohne Änderung. Auf nginx wirkt die mitgelieferte `.htaccess` nicht; dort schützt nur der Name.
- **Ausdruck und Bewegung:** Das Feld `anh_motion_prompt` an der Person (Englisch, höchstens 600 Zeichen) ersetzt die üblichen Sätze zu Ausdruck und Bewegung. Die festen Regeln zu Mund, Kamera und Bild bleiben.

### Andere Treiber

- Die Kosten werden beim Bestellen aus der Textlänge geschätzt (800 Zeichen je Minute) und gezählt, auch wenn der Dienst die Bestellung danach ablehnt. Zusätzlich gilt die Grenze jeder Sendung.
- Ist die Tagesgrenze erreicht, übernimmt der nächste Weg; würde eine einzelne Folge sie überschreiten, wartet diese.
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

Braucht ein Dienst eine fertige Tondatei, erfüllt der Treiber zusätzlich `SoundDriver` (`models`, `speech`, `prices_from`, `speak`). Dann macht das Plugin den Ton, rechnet den Preis aus seiner Länge und füllt in der `Request` auch `sound`, `seconds`, `start_picture`, `motion` und `model`. Für ihn gilt der Ablauf wie bei fal.ai, auch die Aufteilung in Clips und Folgen mit mehreren Personen; `submit()` wird je Clip einmal aufgerufen. Hat der Dienst eine Bestellung sicher nicht angenommen, wirft der Treiber `Rejected`; jeder andere Fehler beim Bestellen zählt als bezahlt. `FalDriver` ist das Vorbild.
