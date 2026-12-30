# Eilmeldungen vorbereiten

Eine Sendung im Format *Eilmeldungsausgabe* kann so vorbereitet werden, dass im Ernstfall nichts mehr fehlt und notfalls ein Text erscheint. Der Schalter ist **ab Werk aus**, auch für bestehende Sendungen; ohne ihn bleibt alles wie bisher. Auslösung, Faktenprüfung, Freigabe und KI-Kennzeichnung ändern sich nie: **Ohne Freigabe erscheint auch kein Text.**

## Einrichten

Auf der Seite der Sendung, Abschnitt **Eilmeldung**:

1. **Diese Sendung für Eilmeldungen bereithalten** einschalten.
2. **Person** und **Vertretung** wählen. Die Reihenfolge ist fest. Hat die erste Person am Sendetag frei, spricht die Vertretung.
3. **Minuten von der Freigabe, bis der Text erscheint:** Vorschlag 15, möglich 1 bis 1440.

Der Schalter gilt für Freigaben ab diesem Zeitpunkt.

Der Abschnitt zeigt, ob eine Folge jetzt entstehen könnte, und verlinkt, was fehlt:

| Zeile | Geprüft wird |
| --- | --- |
| Person, Vertretung | Bild (beim Avatar-Dienst mit eingeschalteten Startbildern: alle Startbilder im Querformat) und eine Stimme in der Sprache der Sendung |
| Dienst | der erste Weg, der gerade verfügbar ist |
| Kosten | ob eine Folge üblicher Länge in alle Grenzen passt; Beträge sieht nur, wer Kosten sehen darf |

Darunter steht, was im Ernstfall in welcher Reihenfolge versucht wird. Die Anzeige bestellt nichts.

**Startbilder:** Für eine vorbereitete Sendung verlangt die Seite *Startbilder* Bilder beider Personen in den gewählten Formaten. Beim Auslösen wird kein Bild erzeugt.

## Ablauf

1. **Auslösen:** Fehlt der ersten Person Bild, Startbild oder Stimme, übernimmt die Vertretung, **bevor der Text geschrieben wird**. Wer dann feststeht, bleibt es auch nach einer Änderung des Textes von Hand. Fehlt beiden etwas, bleibt die erste Person.
2. **Freigabe** wie bei jeder Sendung.
3. **Video:** Jeder Weg wird einmal versucht, bevor einer ein zweites Mal drankommt: Avatar-Dienst, OpenHands, dieser Server (ohne passendes FFmpeg nur Ton). Fehlt ein Startbild, ist eine Grenze erreicht oder fällt ein Dienst aus, geht es sofort mit dem nächsten Weg weiter. Ist die Kostengrenze der Sendung nach der Freigabe erreicht, bleibt der eigene Server.
4. **Text:** Geht gerade gar nichts, erscheint die Folge sofort als Text, sonst spätestens nach der eingestellten Frist. Der Auftrag für das Video läuft weiter, höchstens einen Tag.
5. **Video fertig:** Es ersetzt den Text auf derselben Seite. Nichts wird ein zweites Mal gesendet, und ein bestellter Clip wird nicht noch einmal bezahlt.

Den genauen Moment bestimmt der regelmäßige Aufruf (Cron). Läuft er nur alle fünf Minuten, kann der Text so viel später kommen.

Die Tagesgrenze an Folgen und die Kostengrenze der Sendung gelten auch vor dem Schreiben des Textes, wie bei allen Sendungen. Ist eine davon beim Auslösen erreicht, entsteht keine Folge.

## Folge als Text

| Stelle | Text ohne Video | sobald das Video fertig ist |
| --- | --- | --- |
| Seite der Folge | Text, Quellen, Einstufung, KI-Hinweis; keine Moderation genannt | Video oder Ton an derselben Adresse |
| Liste der Sendungen | Eintrag „Text“ | Eintrag mit Länge |
| Podcast- und Videofeed | fehlt dort | erscheint |
| Strukturierte Daten | `NewsArticle` | `VideoObject` oder `AudioObject` |
| Telegram | eine Nachricht mit Link zur Seite | nichts Neues |
| Soziale Netze | Beiträge wie sonst; Kanäle, die ein Video hochladen (YouTube), warten darauf | Video-Kanäle senden es erstmals |
| Kurzvideo | unabhängig davon, wie sonst | unverändert |
| Rücknahme | Seite und Nachricht werden zurückgenommen | ein später fertiges Video wird nicht öffentlich |

## Einblendung und Vorspann

Jedes Bild trägt oben links die Einblendung „Eilmeldung“, davor läuft ein roter Vorspann von 1,6 Sekunden. Beides zeichnet AutoNewsHost selbst, auf dem Server und im Render-Paket, nicht das Bildmodell. KI-Hinweis und Untertitel stehen unten und bleiben frei. Die Wörter folgen der Sprache der Folge (de, en, es, fr, it, nl, pl, pt, sv; sonst Englisch). Kurzvideos bekommen beides; würden sie mit dem Vorspann länger als 60 Sekunden, entfällt nur er. Reiner Ton bleibt unverändert.

## Kostenreserve

**AutoNewsHost → Verbindungen → Avatar-Dienst**, Feld **Für Eilmeldungen zurückgehalten**: Dieser Teil der Tagesgrenze steht nur vorbereiteten Eilmeldungen offen. Ab Werk 0. Die Tagesgrenze selbst und die der fal-Verbindung steigen nicht. Eilmeldungen verbrauchen zuerst die Reserve, danach den Rest. Auch das Testvideo im Moderations-Assistenten lässt die Reserve unberührt.

## Zeiten

Auf der Seite der Folge steht unter **Zeiten**: ausgelöst, freigegeben, erstmals veröffentlicht, Video fertig. Im Protokoll heißen die Einträge `triggered`, `published` (als Text mit `as: text`), `rendered` und `media_added`; dazu kommen `render_passed_on` (ein anderer Weg übernimmt) und `text_instead` (der Text erscheint, mit Grund).

## Für Entwickler

- Einstellungen: `Show\Breaking` (Post-Meta `_anh_breaking`), Bereitschaft: `Show\Readiness`, Text: `Render\Core\Fallback`.
- `anh_episode_as_text` meldet, dass für eine Folge gerade nur der Text bleibt. `anh_episode_published` feuert je Freigabe einmal; für das nachgereichte Video feuert `anh_episode_media_replaced`.
- Der Render-Auftrag trägt `breaking` mit den Wörtern der Einblendung, nur bei vorbereiteten Eilmeldungen ([worker.md](worker.md)). Eigene Renderer können das Feld ignorieren.
