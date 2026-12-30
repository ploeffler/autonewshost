# Stil und Farben der Website

Im Customizer (**Design → Customizer → Autonewshost**) lässt sich wählen, wie Startseite, Beiträge, Folgen, die Seite „Sendungen“, der Player und die Autonewshost-Elemente der Kopfzeile aussehen. Nach der Installation und nach einem Update ist nichts gewählt; die Website sieht dann aus, wie das Theme es vorgibt.

## Auswählen

| Bereich | Auswahl | Wirkung |
|---|---|---|
| Stil und Farben | **Stil:** Wie Blocksy, Autonewshost | Formen, Abstände und Schrift. „Autonewshost“ entspricht dem Redaktionssystem. |
| Stil und Farben | **Farbschema:** Autonewshost, Aus Blocksy, Rot, Grün, Violett, Neutral, Farben des Senders, Eigene Farben | Farben von Text, Links, Flächen, Linien und Kennzeichen |
| Startseite, Einzelbeitrag | Blocksy oder Autonewshost | Aufbau der Seite, siehe [blocksy-startseite.md](newsdesk/blocksy-startseite.md) und [blocksy-einzelseite.md](newsdesk/blocksy-einzelseite.md) |
| Sendungen | **Folgenseite:** wie Blocksy, oder Kapitel neben dem Player | Aufbau der Folgenseite |
| Sendungen | **Seite „Sendungen“:** wie Blocksy, oder volle Breite ohne Seitenleiste | Aufbau der Seite mit dem Block „Sendungen“ |

- Stil und Farbschema wirken in jedem Theme. Die Auswahlen zum Aufbau wirken nur in Blocksy (und seinen Child-Themes). Die Autonewshost-Layouts zeigen keine Kommentare.
- Wechselt der Stil, wechselt das gleichnamige Farbschema mit, solange niemand ein anderes gewählt hat.
- „Aus Blocksy“ ändert beim Stil „Wie Blocksy“ nichts. Beim Stil „Autonewshost“ nimmt es die Palette des Themes; in anderen Themes gelten die Farben von „Autonewshost“.
- „Farben des Senders“ erscheint nur, wenn im Senderstil Farben eingetragen sind: Die dunkelste wird Grundfarbe, die kräftigste der übrigen Akzent.
- **Eigene Farben:** Ist eine Farbe für Text zu hell oder zu dunkel, warnt der Customizer, und für Text gilt eine passende Abstufung (Kontrast mindestens 4,5 : 1).
- **Immer gleich** bleiben die Farben der Bewertungen und das Rot der Eilmeldung. Die KI-Kennzeichnung bleibt in jedem Stil sichtbar.
- Eine dunkle Fassung gibt es nicht. Mit einem gewählten Farbschema bleiben die Farben auch auf Geräten mit dunkler Einstellung hell.

## Kopfzeile, Fußzeile und übrige Website

Diese Teile gehören Blocksy und folgen dessen Farbpalette. **Farben in Blocksy übernehmen** trägt das gewählte Schema dort ein, **Frühere Farben zurückholen** stellt die alte Palette genau wieder her. Beides zeigt zuerst nur die Vorschau; für Besucher gilt es erst nach **Veröffentlichen**. Gesichert wird die Palette von vor der ersten Übernahme, je Theme.

Blocksy speichert die Palette als Customizer-Einstellung `colorPalette` (gelesen in Version 2.1.66). Das Plugin setzt sie über die Schnittstelle des Customizers, sodass Blocksy die Werte selbst prüft und seine Stile neu schreibt. Kennt eine künftige Version die Einstellung nicht mehr, bleiben die Schaltflächen grau. Dann lassen sich die Farben von Hand eintragen, unter **Design → Customizer** in Blocksys Bereich für die Farben („Global Color Palette“):

| Blocksy | Bedeutung | Variable | Schema „Autonewshost“ |
|---|---|---|---|
| Farbe 1 | Links, Schaltflächen | `--anh-link` | `#07647a` |
| Farbe 2 | dieselben beim Überfahren | `--anh-base` | `#0b1b2c` |
| Farbe 3 | Text | `--anh-muted` | `#4b5d70` |
| Farbe 4 | Überschriften | `--anh-text` | `#0b1b2c` |
| Farbe 5 | Linien | `--anh-line` | `#d5dde5` |
| Farbe 6 | Flächen | `--anh-surface` | `#edf1f5` |
| Farbe 7 | Hintergrund der Website | zwischen `--anh-background` und `--anh-surface` | `#fafbfc` |
| Farbe 8 | Karten | `--anh-background` | `#ffffff` |

Die Werte der anderen Schemas stehen im Quelltext jeder Seite in den Variablen.

## Gemeinsame Variablen

Alle Bausteine verwenden dieselben CSS-Variablen. `Design\Output` schreibt sie an `:root`, sobald ein Stil oder Farbschema gewählt ist. Ohne Auswahl fehlen sie; deshalb hat jede Verwendung einen Ersatzwert: `var(--anh-line, …)`. Nur `assets/newsdesk/design.css` kommt ohne aus, weil es nur zusammen mit den Variablen geladen wird.

| Variable | Verwendung |
|---|---|
| `--anh-base` | dunkle Grundfarbe, gefüllte Flächen und Schaltflächen |
| `--anh-on-base` | Text darauf |
| `--anh-accent` | Akzent: Markierungen, kleine gefüllte Flächen; nicht für Text |
| `--anh-on-accent` | Text darauf |
| `--anh-background` | Hintergrund von Karten und Bausteinen |
| `--anh-surface` | leicht abgesetzte Fläche |
| `--anh-active` | gewählter Eintrag, Hinweis, Kennzeichen |
| `--anh-line` | feine Linien und Rahmen |
| `--anh-text` | Text |
| `--anh-muted` | Nebentext |
| `--anh-link` | Links und Fokusrahmen |
| `--anh-radius` | Ecken, nur beim Stil „Autonewshost“ |
| `--anh-font` | Schrift, nur beim Stil „Autonewshost“ |

`--anh-text`, `--anh-muted` und `--anh-link` sind auf `--anh-background`, `--anh-surface` und `--anh-active` lesbar. Wer Text einfärbt, setzt am selben Baustein auch den Hintergrund; nur so bleibt er in jedem Theme lesbar.

Am `body` stehen die Klassen `anh-colors` (Variablen sind gesetzt), `anh-style` (Stil „Autonewshost“) und bei einer dunklen Blocksy-Palette `is-dark-theme`.

## Für Entwickler

- Alle Auswahlen stehen in der Option `anh_design`: `style`, `scheme`, `base`, `accent`, `episode`, `shows`, `newsroom`. `Design\Settings::get()` liefert sie geprüft; unbekannte Werte werden zur Voreinstellung.
- `Design\Settings::apply( array( 'style' => 'autonewshost', 'scheme' => 'autonewshost' ) )` setzt die genannten Werte und gibt den vorigen Stand zurück. Derselbe Aufruf mit diesem Stand macht die Änderung rückgängig. Recht und Nonce prüft der Aufrufer.
- `Design\Output::variables()` liefert die Variablen mit Werten, leer ohne Auswahl.
- `newsroom` ist die Wahl „Auch in der Redaktion verwenden“ (Voreinstellung: aus). Sie wird gespeichert, hat aber noch keine Wirkung und erscheint deshalb nicht im Customizer.
