# Social-Kanäle: Freigabe, Protokoll und Schnittstelle

Das Kanalmodul (`src/Social/Core/`) veröffentlicht Beiträge zu freigegebenen Sendungen auf sozialen Netzen. Es bringt selbst **keinen Kanal** mit; Treiber kommen dazu und melden sich beim Modul an.

## Für den Betrieb

Abschnitt **AutoNewsHost → Website → Social-Media-Kanäle** (Recht `anh_manage_distribution`):

- je Kanal: Ein/Aus, Freigabestufe, **Verbindung testen**. Geheime Felder werden verschlüsselt gespeichert, nie angezeigt und stehen weder im Protokoll noch im Export. Nach einem Wechsel der WordPress-Salts sind sie neu einzugeben. Die Zugangsdaten stehen in **Verbindungen → Telegram und Social Media**; nur solange Factchecker aktiv ist, und für Kanäle aus Erweiterungen, werden sie auf dieser Seite eingetragen.
- Freigabestufen: **Eine Person gibt jeden Beitrag frei** (Voreinstellung), **Automatisch, wenn eine Person die Folge freigegeben hat**, **Automatisch für jede freigegebene Folge**.

Darunter steht je Redaktion, welche Verbindung gilt, ob veröffentlicht wird und mit welcher Freigabestufe.

Beiträge freigeben, ablehnen, erneut senden und am Kanal löschen: im Redaktionssystem an der Folge.

### Je Redaktion

Jede Redaktion kann auf Mastodon, Bluesky und YouTube ein eigenes Konto, einen eigenen Schalter und eine eigene Freigabestufe haben. Ohne eigene Werte gilt, was für alle eingestellt ist; nach dem Update sendet jede Website wie vorher.

- **Konto:** Die Administration trägt es unter **Verbindungen → Telegram und Social Media** ein und wählt unter **Gilt für** die Redaktionen. Je Redaktion und Kanal gilt höchstens eine Verbindung.
- **Ein/Aus und Freigabestufe:** im Redaktionssystem unter `#/kanaele`, mit dem Recht `anh_manage_distribution` für die Redaktion. „Wie für alle Redaktionen“ nimmt den eigenen Wert zurück. Zugangsdaten sind dort nie zu sehen. Die eigenen Werte zählen auch, wenn der Kanal für alle aus ist.
- **Kein Ausweichen:** Ist das eigene Konto ausgeschaltet oder unvollständig, geht nichts über das gemeinsame. Der Grund steht im Bereich Kanäle, auf der Seite im Backend und am Beitrag der Folge; der Beitrag geht hinaus, sobald das Konto wieder läuft, spätestens nach einem Tag.
- **Löschen und erneut senden:** Gelöscht wird immer mit dem Konto, das gesendet hat, auch nach einer geänderten Zuteilung. Nach unklarem Ausgang sendet „Erneut senden“ über das Konto des ersten Versuchs, solange es für die Redaktion gelten darf; nach einer klaren Ablehnung über das jetzt gültige. Beiträge von vor Version 1.2 gehören zur ersten Verbindung des Kanals. Fehlt die Verbindung, bleibt der Beitrag online und ist von Hand zu löschen. Vor dem Entfernen steht dort, wie viele Beiträge das betrifft (außer YouTube, wo das Plugin nie löschen kann).
- **Grenzen des Dienstes** (Quota) und die Pause vor Wiederholungen derselben Meldung gelten je Konto. Kurzvideos halten den Mindestabstand über alle Konten eines Kanals ein.
- **Gelöschte Redaktion:** Ihre Werte und Zuteilungen verschwinden. Eine Verbindung ohne Redaktion gilt für keine.

Kanäle aus Erweiterungen haben eigene Schalter und Stufen je Redaktion. Eigene Konten brauchen eine Verbindungsart `social-<id>` im Filter `anh_nd_connection_drivers`.

Gesendet wird nur, wenn die Folge freigegeben ist und die Freigabe noch gilt, die Sendung den Verteilkanal „Social media“ hat, eine etwaige Seite der Folge öffentlich ist und der Text die KI-Kennzeichnung trägt. Wird die Freigabe zurückgenommen, die Seite zurückgezogen oder eine Meldung als falsch bewertet, werden offene Beiträge verworfen und veröffentlichte gelöscht. Kann ein Kanal nicht löschen, steht der Beitrag als „Still online: delete it by hand“ in der Liste.

Ein Beitrag wird einmal gesendet. Ist der Ausgang unklar (Zeitüberschreitung), sendet nur ein Mensch erneut, nach Blick in den Kanal. Was mehr als einen Tag überfällig ist (Kanal aus, Zugangsdaten fehlen), wird verworfen. Jeder Schritt steht im Protokoll (`social_*` an der Folge).

## Für Treiber

Eine Klasse setzt `Autonewshost\Social\Core\Channel` um (`id`, `label`, `fields`, `test`, `publish`, `delete`) und meldet sich an:

```php
add_filter( 'anh_social_channels', static function ( array $channels ): array {
	$channels[] = new MyChannel();
	return $channels;
} );
```

Was ein Treiber sich merkt (Sitzung, Quota), trennt er nach Konto: `$credentials->account` ist die Nummer der Verbindung.

Die Regeln für Treiber stehen am Interface (`Channel.php`): Text unverändert und vollständig senden oder ablehnen, bei unklarem Ausgang `Result::unknown()`, Quotagrenzen über `Result::failed( …, $retry_after )`. Freigabe, Kennzeichnung, Wiederholschutz und Protokoll erledigt das Modul; Tests nutzen ein Testdoppel (`tests/integration/Social/Core/MockChannel.php`).

## Für Texte, Planung und Reels

```php
$publisher = Autonewshost\Social\Core\Publisher::create(); // null, solange es keine Quelle für Meldungen gibt
$publisher->submit( new Autonewshost\Social\Core\Post( $episode_id, 'mastodon', $text, $link, $attachment_id ) );
```

`$text` muss den Kurztext aus `Disclosure\Label::for( $kind, array( 'language' => …, 'auto_approved' => … ) )['short']` enthalten. Eine Mediendatei muss zur Folge gehören (Meta `_anh_episode_id`). `$part` unterscheidet mehrere Beiträge einer Folge (etwa Reels), `$not_before` setzt den geplanten Zeitpunkt. Rückgabe ist der Name des Eintrags oder ein `WP_Error`, auch wenn der Kanal für die Redaktion der Sendung aus ist (`anh_social_off`).

Fertige Reels reicht `Reel\Dispatch` ein, je Kanal, der für die Redaktion eingeschaltet ist, mit Teil `r<Meldung>` (Filter `anh_social_reel_channels`).

Die Texte selbst baut `Social\Text` (W6-B): Für jede freigegebene Folge und jeden eingeschalteten Kanal, dessen Id ein bekanntes Netz ist (`mastodon`, `bluesky`, `youtube`; weitere über den Filter `anh_social_text_networks`), reicht der Planer einen Beitrag ein. Verzögerung, Mindestabstand (15 Minuten) und Ruhezeiten ändert der Filter `anh_social_timing`. Eine unveränderte Meldung wird je Konto sieben Tage lang nicht noch einmal genannt.
