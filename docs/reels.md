# Kurzvideos (Reels)

Ein Reel ist ein Hochformatvideo (9:16, 720×1280) von 15 bis 60 Sekunden zu **einer** Meldung einer freigegebenen Folge: große Überschrift, Moderationsfigur bzw. Studio, eingebrannte Untertitel, Quellen und die KI-Kennzeichnung im Bild.

## Bedienung

Im Redaktionssystem listet eine freigegebene Folge unter **Sendungen** ihre Meldungen. „Reel erstellen“ (Recht `anh_manage_media` in der Redaktion) stellt den Auftrag ein; er läuft beim nächsten Takt. Danach steht dort der Link zum Video. Reels entstehen nur auf Anforderung, nie von selbst.

## Versand

Ein fertiges Reel wird für jeden eingeschalteten Social-Kanal (Mastodon, Bluesky, YouTube) als eigener Beitrag eingereiht, wenn die Sendung den Verteilkanal *Social Media* hat: Text mit Schlagzeile, Link zur Folge und KI-Kennzeichnung, dazu das Video. Ob ein Kanal eingeschaltet ist und über welches Konto er sendet, richtet sich nach der Redaktion der Sendung. Den Mindestabstand (15 Minuten) hält jedes Konto für sich ein: Beiträge zweier Konten desselben Kanals bremsen sich nicht. Es gelten Freigabestufe, Protokoll und Rücknahme des [Kanalmoduls](social-kanaele.md); voreingestellt gibt **ein Mensch jeden Beitrag frei**. Bei Sendungen mit Website wartet der Beitrag, bis die Seite öffentlich ist. Was 24 Stunden nach dem Fertigstellen noch nicht eingereiht werden konnte (kein Kanal eingeschaltet, Seite nicht öffentlich), wird nicht nachgeholt.

## Woher der Inhalt kommt

- **Text:** der freigegebene Sprechtext der Meldung, ohne die Überleitung davor. Ab 110 Wörtern (mit Kennzeichnung) fallen Sätze aus der Mitte weg; der erste Satz, die Quellennennung und die Einordnung bleiben immer. Umformuliert wird nichts. Passt auch das nicht, gibt es kein Reel.
- **Bild, Stimme, Moderation:** wie bei der Folge (Studio und Moderationsfigur). Fotos aus den Beiträgen werden nicht übernommen.
- **Freigabe:** Ein Reel gilt für genau eine Freigabe der Folge. Wird sie zurückgenommen oder geändert, wird der Auftrag abgebrochen bzw. das Video nicht mehr angeboten.

## Technik

- Aufträge vom Typ `reel` in der Auftragstabelle, Hintergrundlauf `anh_reel`. Das Video liegt mit Untertiteldatei in der Mediathek (`_anh_episode_id`, `_anh_reel_event_id`); Aufräumen, Zurückziehen und Deinstallation behandeln es wie andere Folgen-Dateien. Ein Reel, das kein veröffentlichter Beitrag zeigt, räumt die Aufbewahrungsfrist für ungenutzte Dateien weg.
- Erzeugt wird mit dem Render-Skriptpaket über OpenHands. Der Renderer auf dem eigenen Server und Avatar-Dienste machen keine Reels. Weitere Renderer, die `job.json` mit den Skripten verarbeiten, meldet der Filter `anh_reel_renderers` an.
- Für andere Bausteine: `Autonewshost\Reel\Reels::media( $episode_id, $event_id )` liefert das fertige Video, die Aktion `anh_reel_rendered` meldet es. Vor einer Veröffentlichung ist `Approval\Engine::is_releasable()` zu fragen.
