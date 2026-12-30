# Stil und Farben der Website

Im Customizer (**Design → Customizer → Autonewshost**) lässt sich wählen, wie Startseite, Beiträge, Folgen, die Seite „Sendungen“, der Player und die Autonewshost-Elemente der Kopfzeile aussehen. Nach der Installation und nach einem Update ist nichts gewählt; die Website sieht dann aus, wie das Theme es vorgibt.

## Auswählen

| Bereich | Auswahl | Wirkung |
|---|---|---|
| Stil und Farben | **Stil:** Wie Blocksy, Autonewshost | Formen, Abstände und Schrift. „Autonewshost“ entspricht dem Redaktionssystem. |
| Stil und Farben | **Farbschema:** Autonewshost, Aus Blocksy, Rot, Grün, Violett, Neutral, Farben des Senders, Eigene Farben | Farben von Text, Links, Flächen, Linien und Kennzeichen |
| Stil und Farben | **Auch in der Redaktion verwenden:** aus, ein | Das Redaktionssystem übernimmt das Farbschema, siehe [unten](#redaktionssystem) |
| Stil und Farben | **Schrift in der Redaktion:** Autonewshost, Schrift der Website | erscheint nur, wenn der Schalter darüber an ist |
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

## Redaktionssystem

Ohne den Schalter **Auch in der Redaktion verwenden** sieht `/redaktion/` aus wie bisher, auch wenn die Website ein Farbschema hat. Mit ihm gilt das gewählte Farbschema für alle Bereiche, die Anmeldung und die Seite ohne Zugang. Die Vorschau des Customizers zeigt nur die Website; nach dem Veröffentlichen das Redaktionssystem neu laden.

- **„Aus Blocksy“** nimmt die Palette des Themes, auch beim Stil „Wie Blocksy“. In anderen Themes gilt das Schema „Autonewshost“, also das bisherige Aussehen.
- **Dunkle Website:** Der Grund bleibt hell. Nur Navigation, Akzent und Links folgen.
- **Lesbarkeit:** Text hat überall mindestens 4,5 : 1, Rahmen von Feldern und der Akzent in der Navigation mindestens 3 : 1. Reicht eine Farbe nicht, gilt eine passende Abstufung.
- **Immer gleich** bleiben die Farben für belegt, umstritten, falsch, Warnung und Fehler.
- **Schrift der Website:** Sie kommt aus Blocksys Typografie bzw. aus `theme.json`. Von fremden Servern wird nichts geladen, auch nicht von Google Fonts. Schriftdateien aus dem Theme oder der Schriftbibliothek von WordPress werden mitgeladen; sonst erscheint die Schrift nur auf Geräten, auf denen sie installiert ist, und überall sonst die Systemschrift.
- **Hin und zurück:** Ist der Schalter an, steht der Link „Website ansehen“ sichtbar in der Navigation (am Handy oben links anstelle des Namens), sonst wie bisher im Kontomenü. Auf der Website sehen nur Angemeldete mit Zugang den Link „Redaktion“: in der Werkzeugleiste oder, ohne diese, unten links.

## Kopfzeile, Fußzeile und übrige Website

Diese Teile gehören Blocksy und folgen dessen Farbpalette. **Farben nach Blocksy kopieren** trägt das gewählte Schema dort ein, **Bisherige Farben zurückholen** stellt die alte Palette genau wieder her. Beides zeigt zuerst nur die Vorschau; für Besucher gilt es erst nach **Veröffentlichen**. Gesichert wird die Palette von vor der ersten Übernahme, je Theme.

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

## Variablen des Redaktionssystems

`Design\Workspace` schreibt sie an `.anh-r`, solange der Schalter an ist. Neue Farben in `assets/redaktion/` stehen immer als `var(--name, bisheriger Wert)`; feste Farben gibt es nur für Bewertungen, Warnungen und Fehler (`ColorsTest` prüft das). `redaktion.css` selbst setzt nur `--ink`, `--ink-soft`, `--line`, `--field`, `--link` und `--accent`. Die übrigen haben dort keinen Wert, damit bei ausgeschaltetem Schalter der Ersatzwert jeder Stelle gilt.

| Variable | Verwendung | Bisheriger Wert |
|---|---|---|
| `--ink`, `--ink-soft` | Text, Nebentext | `#0b1b2c`, `#4b5d70` |
| `--line`, `--field` | feine Linien, Rahmen von Feldern | `#d5dde5`, `#7d8d9d` |
| `--link`, `--focus` | Links und Schaltflächen, Fokusrahmen | `#07647a`, `#0a7f99` |
| `--paper` | Seitengrund | `#fff` |
| `--surface` | Karten | `#fff` |
| `--active`, `--active-ink` | gewählte Zeile und Hinweis, Text darauf | `#cfeff5`, `#064a5a` |
| `--soft`, `--soft-ink` | leicht abgesetzte Fläche, Text darauf | `#edf1f5`, `#3a4c5f` |
| `--hover` | Zeile unter dem Mauszeiger | `#f3f6f9` |
| `--base`, `--on-base` | Navigation und gefüllte Flächen, Text darauf (immer weiß) | `#0b1b2c`, `#fff` |
| `--accent`, `--on-accent` | Akzent, Text darauf | `#1fd0ea`, `#0b1b2c` |
| `--side-ink`, `--side-line` | Text und Linie in der Navigation | `#d5dfe9`, `#2b435c` |
| `--side-hover`, `--side-menu-hover` | Eintrag der Navigation und des Kontomenüs unter dem Mauszeiger | `#17304a`, `#24435f` |
| `--font` | Schrift | Systemschrift |

## Für Entwickler

- Alle Auswahlen stehen in der Option `anh_design`: `style`, `scheme`, `base`, `accent`, `episode`, `shows`, `newsroom`, `font`. `Design\Settings::get()` liefert sie geprüft; unbekannte Werte werden zur Voreinstellung.
- `Design\Settings::apply( array( 'style' => 'autonewshost', 'scheme' => 'autonewshost' ) )` setzt die genannten Werte und gibt den vorigen Stand zurück. Derselbe Aufruf mit diesem Stand macht die Änderung rückgängig. Recht und Nonce prüft der Aufrufer.
- `Design\Output::variables()` liefert die Variablen mit Werten, leer ohne Auswahl.
- `newsroom` ist die Wahl „Auch in der Redaktion verwenden“ (Voreinstellung: aus), `font` die Schrift dort: `autonewshost` (Voreinstellung) oder `blocksy` für die Schrift der Website, in jedem Theme.

## Darstellungsstile für Bilder und Videos

Davon getrennt gibt es eine feste Bibliothek von 14 Darstellungsstilen für Sendungen und Moderatoren. Sie bestimmt, wie erzeugte Bilder aussehen, nicht die Website. An der Sendung wird der Stil im Redaktionssystem unter **Darstellungsstil** gewählt. Er gilt für neue Startbilder der Sendung und für neue Bilder ihres Studios, wenn die Szenen von dieser Sendung aus geöffnet werden. Für sich geöffnet hat ein Studio keinen Stil. Nach einer Änderung gelten vorhandene Startbilder als veraltet und bleiben in Gebrauch; bestellt wird nur auf Klick.

Eine Person mit der Rolle Moderation kann einen eigenen Stil haben: im Reiter **Team** auf ihrer Seite unter **Darstellungsstil** oder im Assistenten **Anchor erstellen** beim Beschreiben.

- **Wirkung:** Er begleitet sie in jede Sendung und gilt nur für sie, die Umgebung behält den Stil der Sendung. Mit „Wie die Sendung“ hat sie keinen eigenen Stil.
- **Nach einem Wechsel:** Vorhandene Bilder bleiben, ihre Startbilder gelten als veraltet. Neue Bilder entstehen nur auf Klick, der Preis steht vorher da. Speichern bestellt nichts.
- **Im Assistenten** bleibt die Wahl im Entwurf, bis die Person übernommen wird. Solange dort nichts gewählt ist, gilt der Stil, den die Person gerade hat; ein alter Entwurf nimmt ihn also nicht zurück.
- **Bilder des Assistenten:** Der Stil ersetzt „photorealistic“, das Objektiv und das übliche Studiolicht; gewähltes Licht und selbst geschriebene Texte bleiben. Ein Wechsel der Kleidung behält den Stil des Ausgangsbilds. Ohne eigenen Stil entstehen fotorealistische Bilder.
- **Im Video erprobt** (30.12.2026, je ein Clip bei fal mit den Texten des Plugins): Bei *Flächige Grafik* und *Japanischer Zeichentrick* wechselt der Mund seine Form und schließt sich am Ende, die Augen blinzeln, der Stil bleibt gleich. Die Figur aus *Holzfigur, Stop-Motion* hat kein Gesicht: Lippen bewegen sich nicht, nur der Kopf leicht, die Arme stehen still; das steht auch an der Auswahl. Die übrigen gezeichneten Stile sind im Video nicht erprobt.

- **Bibliothek:** `data/stile.json`, gelesen und geprüft von `Style\Styles`. Jeder Stil hat Kennung, Name, Bild (`assets/style-library/`, 480 × 270 Pixel), Alternativtext, Hinweis und zwei Texte für den Prompt: `scene` für die Szene und `figure` für die Person. Namen und Texte beschreiben nur die Machart, ohne Werke, Studios, Marken oder Figuren; `StylesTest` prüft das.
- **Felder:** `style` (Kennung, `own` für einen eigenen Stil oder leer) und `style_text` (nur bei `own`, höchstens 500 Zeichen). Bei der Sendung stehen sie in `Show\Template`, bei der Person liefert sie `Staff\Presenters::style( $id )`, gesetzt mit `save_style( $id, $style, $text )`. `POST /redaktion/mitarbeiter/<id>` und `POST /redaktion/anchor/<Entwurf>` nehmen beide Felder an und lehnen unbekannte Stile, einen eigenen ohne Beschreibung und reale Personen als Vorbild ab (`StaffActions::look()`); die Antwort nennt dazu `style_name`. Unbekannte Kennungen gelten als leer.
- **Prompt:** Der Stil der Sendung gilt für Szene und Person, ein eigener Stil der Person verdrängt ihn nur bei der Person. Verbote des Senders bleiben immer. `Style\Layers::of()` liest beide, `Layers::studio( $id, $show_id )` nur den der Szene.
- **Statt „photorealistic“:** `Styles::word( $show, $person )` liefert das passende Wort, ohne Stil genau `photorealistic`.
- **Auswahl:** `Styles::choices()` liefert Kennung, Name, Bildadresse, Alternativtext und Hinweis in der Sprache des Benutzers.
- **Neuer Stil:** Eintrag in `data/stile.json`, Bild in `assets/style-library/` und dieselben Texte in `Styles::labels()`, damit sie übersetzt werden.
