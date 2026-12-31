# Eigene Videos

Eigene Videos hochladen, prüfen und freigeben, damit Sendungen dieser Redaktion sie zeigen können. Der Bereich **Eigene Videos** steht unter `/redaktion/#/videos` und ist auf der Seite eines Studios verlinkt. Wie ein Video in eine Sendung oder Folge kommt, steht unter [In Sendungen und Folgen](#in-sendungen-und-folgen).

## Hochladen

Pflicht sind **Titel**, **Urheber oder Quelle** und **Nutzungsrecht**, freiwillig sind Beschreibung und Untertitel (VTT oder SRT, mit Sprache). Die Datei wird unverändert gespeichert. Von den Untertiteln werden nur Text und Zeiten übernommen, Formatierungen fallen weg.

| Was | Möglich |
| --- | --- |
| Formate | MP4 mit H.264 und AAC oder MP3; WebM mit VP8 oder VP9 und Opus oder Vorbis; auch ohne Ton |
| Datei | höchstens 100 MB, auf Servern mit kleinerer Upload-Grenze deren Wert |
| Länge | 1 Sekunde bis 30 Minuten |
| Ausschnitt in einer Folge | höchstens 5 Minuten |
| Bild | Seiten von 120 bis 3840 Pixel, höchstens 60 Bilder je Sekunde, quer und hoch |

Nicht angenommen werden HEVC (H.265) und AV1, MOV und MKV (auch umbenannt), Abspiellisten, Dateien mit Verweisen auf andere Dateien sowie Aufzeichnungen ohne feste Länge (fragmentiertes MP4, Live-WebM). Abhilfe ist immer: als MP4 mit H.264 neu speichern.

Rechnung zu 100 MB: 5 Minuten passen bis rund 2,7 Mbit/s. Telefone nehmen oft mit 10 bis 20 Mbit/s auf; dann reichen 100 MB nur für 40 bis 80 Sekunden, und das Video muss vorher kleiner gerechnet werden.

## Prüfung

Beim Hochladen wird jede Datei geprüft, bevor sie gespeichert wird:

1. **Ohne FFmpeg** liest WordPress Format, Bild- und Tonspuren, Länge, Bildgröße und Bildrate aus der Datei. Inhalt und Endung müssen zusammenpassen, und die Datei muss vollständig sein.
2. **Mit FFmpeg** auf dem Server wird das Video zusätzlich einmal ganz abgespielt, mit festem Leseverfahren je Endung, ohne Netz und mit Grenzen für Zeit (45 Sekunden) und Speicher.

Was sich nicht feststellen lässt, steht als **nicht geprüft** mit dem Grund auf der Seite des Videos. Das Docker-Image bringt FFmpeg ab Version 1.6 mit (bis Version 2.0 nur selbst gebaut, [portainer.md](portainer.md#images-selbst-bauen)). Bleibt „Einmal ganz abgespielt“ ungeprüft, das Video vor der Freigabe ganz ansehen.

## Freigabe und Fassungen

- Hochladen, ändern und löschen darf, wer Studios verwalten darf (`anh_manage_studio`), freigeben, wer Folgen freigeben darf (`anh_approve_episodes`). Ansehen darf jede Person mit Zugang zur Redaktion.
- Zustände: noch nicht freigegeben, freigegeben, abgelehnt. Person und Zeit stehen im Protokoll. Eine Freigabe lässt sich zurückziehen.
- Eine neue Datei ist eine neue **Fassung** mit eigener Freigabe. Geänderte Quelle, Rechte oder Untertitel heben die Freigabe ebenfalls auf, Titel und Beschreibung nicht.
- Hat jemand das Video geändert, während eine andere Person es ansah, wird deren Freigabe abgewiesen.
- Eine alte Fassung bleibt, solange eine offene Folge sie verwendet; die zuletzt freigegebene bleibt, bis eine neuere freigegeben ist. Danach wird ihre Datei gelöscht.
- Löschen geht nur, wenn keine Sendung und keine offene Folge das Video verwendet; sonst nennt die Meldung die Stellen. Mit einer Redaktion werden auch ihre Videos gelöscht.

## In Sendungen und Folgen

Ein freigegebenes Video läuft als eigener Abschnitt zwischen den gesprochenen Teilen. Höchstens 10 je Folge, auch mehrmals dasselbe.

- **In jeder Folge:** auf der Seite der Sendung unter **Eigene Videos** einfügen, mit einer Stelle im Ablauf (ganz am Anfang, nach der Begrüßung, nach den Schlagzeilen, nach Meldung 1 bis 20, vor dem Schluss, ganz am Ende). Hat eine Folge die Stelle nicht, gilt die nächste davor; das steht dann in der Folge.
- **Nur in einer Folge:** auf der Seite der Folge unter **Sprechtext**, solange sie sich ändern lässt. Jede Änderung ergibt eine neue Fassung, die ein Mensch freigeben muss.

| Einstellung | Bedeutung |
| --- | --- |
| Anfang, Ende | Ausschnitt in Sekunden; leeres Ende heißt bis zum Schluss |
| Ton, Lautstärke | der Ton wird an die Lautheit der Sprache angeglichen; 100 % ist so laut wie sie, möglich sind 1 bis 150 % |
| Bild | ganz zeigen, nötigenfalls mit Rand (Vorgabe), oder zuschneiden. Zuschneiden kann eine Kennzeichnung am Rand des Videos abschneiden |
| Wenn das Video nicht verwendbar ist | die Folge wartet (Vorgabe) oder entsteht ohne das Video. Eilmeldungen warten nie |

Beim Schreiben hält die Folge die freigegebene Fassung fest. Geprüft wird beim Schreiben und noch einmal direkt vor der Produktion, dann auch der Inhalt der Datei. Fehlt etwas, stehen Grund und Link auf der Seite der Folge und unter **Heute**. Entfällt ein Video erst nach der Freigabe, entsteht eine neue Fassung, die nach den Regeln der Sendung neu freigegeben wird; hatte ein Mensch freigegeben, entscheidet wieder ein Mensch. Dasselbe gilt, wenn Quelle oder Untertitel geändert und neu freigegeben wurden.

**Regeln:**

- Ein eigenes Video zählt nie als Beleg. Bewertung, Quellenliste, Faktenprüfung, Beiträge für Telegram und soziale Medien sowie Kurzvideos übergehen es.
- Seine Dauer zählt zur Länge der Folge; für Meldungen bleibt entsprechend weniger Zeit.
- Die gesprochene KI-Kennzeichnung steht im ersten gesprochenen Teil. Während des Videos bleibt die eingeblendete KI-Kennzeichnung stehen, dazu „Eigenes Video, Quelle: …“ in der Sprache der Folge.
- Auf der Folgenseite ist es ein Kapitel mit Titel und Quelle. Untertitel des Videos kommen, auf den Ausschnitt gekürzt, in Untertitel und Transkript; ohne sie steht dort der Titel.
- In einer reinen Tonfassung läuft der Ton des Videos mit. Ist er aus oder fehlt er, entfällt der Abschnitt dort, und die Folge sagt das.

**Welche Daten das Haus verlassen:** Der eigene Server und der Avatar-Dienst schneiden das Video hier ein; der Avatar-Dienst bekommt es nicht zu sehen und berechnet nichts dafür. Macht OpenHands die Folge, geht das Video in dessen Umgebung: mit FFmpeg auf diesem Server nur der gewählte Ausschnitt (bei ausgeschaltetem Ton ohne Ton), sonst die ganze Datei. Das steht auch vor dem Einfügen da. Die Ausschnitte liegen dafür bis zu 7 Tage unter `uploads/anh-excerpts/`.

**Export und Import** (Wartung) nehmen Titel, Stelle und Einstellungen mit, aber keine Videodateien. Nach dem Import nennt die Sendung die Lücke, bis dort ein Video ausgewählt ist.

Nicht möglich sind eigene Videos in Kurzvideos, andere Bearbeitungen als der Ausschnitt und automatisch erzeugte Untertitel.

## Ablage und Schutz

Die Dateien liegen unter `uploads/anh-videos/` mit zufälligen Namen, nicht in der Mediathek. Keine Seite und keine Antwort nennt diese Namen. Die Vorschau läuft über eine eigene Adresse, die Anmeldung und Zugang zur Redaktion verlangt.

Auf Apache sperrt die mitgelieferte `.htaccess` den Ordner. **nginx beachtet sie nicht**; dort schützt nur der zufällige Name. Den Ordner deshalb in der Serverkonfiguration sperren:

```nginx
location ^~ /wp-content/uploads/anh-videos/ {
	deny all;
}
location ^~ /wp-content/uploads/anh-excerpts/ {
	deny all;
}
```

Beim Löschen des Plugins verschwinden Ordner, Einträge und der Ordner der Avatar-Clips (`uploads/anh-clips` oder der Ort aus `anh_avatar_clips_dir`). Entfernt wird nur, was das Plugin angelegt hat; fremde Dateien bleiben, ebenso ein selbst gewählter Clip-Ordner.

## Grenzen des Servers

PHP muss die Datei annehmen: `upload_max_filesize` mindestens 100 MB, `post_max_size` etwas mehr, auf nginx auch `client_max_body_size`. Das Docker-Image erlaubt 512 MB.

Gemessen am 30.12.2026 mit selbst erzeugten Testbildern (4 Prozessorkerne, PHP 8.3, FFmpeg 6.1):

| Messung | Ergebnis |
| --- | --- |
| OpenHands, Übergabe einer Datei mit 50 / 100 / 200 MB | 100 / 200 / 400 MB Speicher zusätzlich zu rund 60 MB für WordPress |
| Prüfung ohne FFmpeg, 60 bis 92 MB | unter 0,1 Sekunden, höchstens 34 MB Speicher |
| Abspielen mit FFmpeg: 1080p, 5 Minuten, 92 MB | 7 Sekunden |
| Abspielen mit FFmpeg: 720p, 30 Minuten, 85 MB | 15 Sekunden |
| Abspielen mit FFmpeg: 4K mit 60 Bildern, 1 Minute, 86 MB | 8 Sekunden |
| Umrechnen von 5 Minuten 1080p nach 720p auf diesem Server | 37 Sekunden, 117 Sekunden Rechenzeit (Grenze: 900 Sekunden) |

Daraus folgt: 100 MB brauchen auf dem Weg über OpenHands rund 260 MB. Das passt in die 512 MB des Docker-Images, aber nicht in 256 MB; dort `memory_limit` erhöhen oder `anh_video_max_bytes` senken. Mehr als 200 MB passen auch in 512 MB nicht. Der Worker rechnet mit demselben FFmpeg-Aufruf auf eigener Hardware und hat 1800 Sekunden je Schritt; er wurde nicht eigens gemessen.

## Für Entwickler

| Filter | Zweck |
| --- | --- |
| `anh_video_max_bytes`, `anh_video_max_seconds` | größte Datei, längstes Video |
| `anh_video_max_excerpt` | längster Ausschnitt in einer Folge, Sekunden |
| `anh_video_decode_seconds` | Zeit für das Abspielen mit FFmpeg |
| `anh_video_uses` | meldet, wo ein Video verwendet wird: `( array $uses, int $id )`, Einträge mit `type` (`show`, `episode`), `id`, `title`, `version` (null: die aktuelle) |

`Autonewshost\Video\Library::usable( $id, $newsroom, $version )` liefert ein freigegebenes Video mit Pfad, Maßen, Quelle, Rechten und Untertiteln oder einen `WP_Error` mit dem Grund. Der Pfad ist nur für den Server bestimmt und gehört in keine Antwort.
