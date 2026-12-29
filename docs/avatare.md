# Avatare: Figur, eigenes Bild und externe Dienste

Alles ist ab Werk aus. Die Einstellungen stehen unter **AutoNewsHost → Connections → Avatar service: use and limit**.

## Figur oder eigenes Bild je Moderation

Wer Mitarbeiter einer Redaktion verwalten darf, wählt je Moderation unter *Appearance in videos*:

- **No avatar (still picture)**: Standard, Folgen bleiben wie bisher.
- **Figure "Alex" / "Kim"**: eine gezeichnete Figur, deren Mund der Sprache folgt.
- **Own picture**: das erste Bild der Moderation. Mitte und Größe des Mundes werden als Anteile des Bildes angegeben (0 bis 1; Breite unter 0,5, Höhe unter 0,2). Passt das Rechteck nicht ins Bild, entsteht die Folge mit Standbild.

Die Bewegung entsteht im Render-Skriptpaket ([worker.md](worker.md), „Avatar und Lippenbewegung“), also auf dem Weg **openhands**. Der Weg **local** zeigt weiterhin ein Standbild.

## Externer Avatar-Dienst

Das Plugin bringt **keinen Treiber für einen bestimmten Anbieter** mit. Eine Erweiterung kann einen ergänzen; ohne Treiber lässt sich nichts einschalten.

Wer die Einstellungen verwalten darf, legt fest: Anbieter, Schlüssel, Tagesgrenze in US-Dollar, Preis je Videominute, Bestätigung des Datenschutzhinweises und „Videos bei diesem Dienst bestellen“.

- Ohne Schlüssel, Tagesgrenze und Preis über 0 wird nichts bestellt.
- Anbieter und Schlüssel stehen in **Verbindungen → Avatar-Dienst** und werden verschlüsselt gespeichert (Ableitung aus den Salts der Seite). Solange Factchecker aktiv ist, gibt es diese Seite nicht; dann werden sie hier eingetragen. Grenze, Preis und Bestätigung bleiben hier.
- Nach einem Wechsel des Anbieters wird der alte Schlüssel entfernt und nichts bestellt, bis der Datenschutzhinweis hier erneut bestätigt ist.
- Die Kosten werden beim Bestellen aus der Textlänge geschätzt (800 Zeichen je Minute) und unter **Auswertung → Kosten und Folgen** gezählt, auch wenn der Dienst die Bestellung danach ablehnt. Zusätzlich gilt die Grenze jeder Sendung.
- Der Dienst kommt vor den anderen Wegen, aber nur für Video. Ist seine Tagesgrenze erreicht, übernimmt der nächste Weg; würde eine einzelne Folge sie überschreiten, wartet diese.
- Nötig ist **FFmpeg mit `drawtext`** auf dem eigenen Server (wie beim Weg local): Die KI-Kennzeichnung wird nach dem Herunterladen in jedes Bild geschrieben, unabhängig davon, was der Dienst geliefert hat. Ohne FFmpeg wird der Dienst nicht benutzt.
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
