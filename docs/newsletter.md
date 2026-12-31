# Newsletter

Einmal pro Woche werden die Meldungen einer Redaktion zu einer Ausgabe. ANH erstellt nur den Inhalt und speichert **keine Adressen**: Anmeldung, Empfängerliste, Abmeldung und Versand bleiben bei einem Newsletter-Plugin (Anbindung folgt).

## Einschalten

Unter *Redaktion → Profil → Newsletter*, je Redaktion, ab Werk aus. Dafür braucht es das Recht „Newsletter betreuen“ (`anh_manage_newsletter`): Chefredaktion, Redaktion und Administration. Einstellbar sind Wochentag und Uhrzeit (Zeitzone der Website), Sprache, höchste und niedrigste Zahl der Themen und ob virtuelle Mitarbeiter freigeben dürfen.

Die erste Ausgabe entsteht zum ersten Termin **nach** dem Einschalten. Ein stündlicher Lauf (`anh_newsletter`) legt sie an; sie kann also bis zu eine Stunde nach der Uhrzeit erscheinen. Ruht der eigene Nachrichtenteil, ruht auch der Newsletter.

## Inhalt

- Themen: geprüfte Meldungen der Redaktion, deren Beitrag in den sieben Tagen bis zum Termin veröffentlicht wurde. Zuerst die mit mehr Medien, dann Eilmeldungen, dann die neueren. Zurückgehaltene Meldungen und solche mit einer als falsch beurteilten Aussage fehlen.
- Je Thema: Titel mit Link zum Beitrag, Einordnung, kurze Zusammenfassung (Auszug des Beitrags) und Quellen.
- Dazu die veröffentlichten Folgen der Woche.
- Der KI-Hinweis steht in jeder Ausgabe und ist nicht abschaltbar.

Unter der Mindestzahl entfällt die Ausgabe dieser Woche; die Redaktion zeigt das an. Je Redaktion und Kalenderwoche gibt es höchstens eine Ausgabe.

## Freigabe

Ohne Freigabe geht nichts hinaus. Wer das Recht hat, liest die wartende Ausgabe und gibt sie frei oder verwirft sie. Ist inzwischen ein Beitrag zurückgezogen, wird das Thema entfernt und die Ausgabe muss noch einmal freigegeben werden. Darf das virtuelle Team freigeben (ab Werk aus), gibt die virtuelle Chefredaktion oder Redaktion sofort frei; die Kennzeichnung nennt dann die automatische Freigabe.

## Seite und Feed

Eine freigegebene Ausgabe ist eine öffentliche Seite (`?anh_newsletter=…`) und steht im Feed der Redaktion (`?feed=anh-newsletter&anh_newsroom=<ID>`). Die Ausgaben sind Beiträge vom Typ `anh_newsletter`; sie gehen mit „Daten beim Deinstallieren entfernen“. Export und Import nehmen die Einstellungen mit, nicht die Ausgaben.

## Für die Anbindung von Newsletter-Plugins

- Aktion `anh_newsletter_released( $ausgabe, $redaktion )` nach jeder Freigabe.
- `Autonewshost\Newsletter\Editions::output( $ausgabe )` liefert `id`, `newsroom_id`, `week`, `subject`, `html` und `url`, nur für freigegebene Ausgaben.
