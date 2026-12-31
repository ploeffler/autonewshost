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

## Übergabe an ein Newsletter-Plugin

Unter *Redaktion → Profil → Newsletter* stehen **Newsletter-Plugin**, **Liste** und **Gleich versenden**. Angeboten werden nur Plugins, die installiert und aktiv sind: **MailPoet**, **Newsletter** (The Newsletter Plugin) und **FluentCRM**. Ohne gewähltes Plugin bleibt alles wie ohne Anbindung.

- Nach jeder Freigabe legt ANH die Ausgabe im gewählten Plugin **als Entwurf** in der gewählten Liste an. Versendet wird nur, wenn die Redaktion **Gleich versenden** eingeschaltet hat; dann stößt ANH den Versandweg des Plugins an (FluentCRM schickt die Kampagne damit sofort los).
- **Höchstens einmal:** Je Ausgabe wird die Übergabe einmal versucht. Ein zweiter Versuch, auch nach einem Fehler, findet den Eintrag und tut nichts mehr.
- **Fehler brechen die Freigabe nicht ab.** Lehnt das Plugin ab (kein Versanddienst bei MailPoet, keine Adresse in der Liste bei FluentCRM, Liste gelöscht), steht der Grund an der Ausgabe in der Redaktion; der Entwurf bleibt beim Plugin.
- **Keine Adressen:** ANH liest und speichert nur Kennung und Namen der Liste. Anmeldung, Abmeldung und Versand bleiben beim Plugin; jede Ausgabe bekommt dessen eigenen Abmeldeplatzhalter (MailPoet `[link:unsubscribe]`, Newsletter `{unsubscription_url}`, FluentCRM `{{crm.unsubscribe_url}}`). Ein selbst gebauter Abmeldelink kommt nicht vor.
- **Eingerichtet sein muss:** Bei MailPoet eine Versandmethode (der kostenlose MailPoet Sending Service genügt), bei FluentCRM mindestens ein Kontakt in der Liste. Beides ist Einrichtung, keine Bezahlschranke.
- Der KI-Hinweis und die Quellen stehen in der Ausgabe selbst und gehen so mit.

## Für die Anbindung von Newsletter-Plugins

- Aktion `anh_newsletter_released( $ausgabe, $redaktion )` nach jeder Freigabe.
- `Autonewshost\Newsletter\Editions::output( $ausgabe )` liefert `id`, `newsroom_id`, `week`, `subject`, `html` und `url`, nur für freigegebene Ausgaben.
- Filter `anh_newsletter_handover_targets` nimmt weitere Ziele auf: eine Klasse, die `Autonewshost\Newsletter\Handover\Target` erfüllt (`id`, `label`, `installed`, `lists`, `hand`), als Wert unter ihrer Kennung. `hand()` bekommt die Ausgabe aus `output()`, die Kennung der Liste und ob gleich versendet werden soll, und gibt `Outcome::ok()` oder `Outcome::failed()` zurück. Ein Ziel legt einen Entwurf an, liest keine Adressen und lässt das Plugin den Abmeldelink setzen.

