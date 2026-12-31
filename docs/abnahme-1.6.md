# Gesamtabnahme für Version 1.6 (Zeile X-A)

Stand 31.12.2026, `main` mit allen Zeilen der Wellen 31 bis 38 (Basis `d711e44`, Merge von PR #550). Die Handprüfungen mit echten Diensten macht Peter mit dem Release; sie stehen unten als nicht geprüft. Version, Tag und Release gehören nicht hierher, sondern zu R-A.

## So wurde geprüft

Geprüft wurde der Stand, der in diesem PR liegt, auf einem Rechner mit PHP 8.4 (GD, ZIP, FFmpeg) und einer eigenen WordPress-Testinstallation mit MariaDB 11.8.

- **Prüfbericht:** `bin/verify.sh` mit eingerichteter WP-Testsuite (Lint, Unit-Tests, WP-Testsuite), vollständige Ausgabe im PR.
- **Übersetzungen:** `.pot` neu aus dem Quelltext erzeugt (5.317 Texte, davon 297 neu in 1.6), alle 25 Sprachen nachgezogen, die 89 neuen Texte des Nachrichtenteils in die 22 maschinellen Sprachen übersetzt, `.mo` und die 750 JSON-Dateien der Skripte neu gebaut; die Übersetzungstests der Unit-Suite prüfen Vollständigkeit und Kopfzeilen.
- **Doku gegen den Code:** `docs/rest.md` wurde gegen die in `src/Rest/` und `src/Newsdesk/` angemeldeten Wege abgeglichen, `docs/datenschutz.md` und `readme.txt` gegen die neuen Wege und Dienste der Wellen 31 bis 38.
- **Update von 1.5:** In einer eigenen WordPress-Installation (PHP 8.4, MariaDB 11.8) wurde das Release v1.5 von GitHub installiert und aktiviert, danach mit `wp plugin install autonewshost.zip --force` auf den Stand dieses PR gesetzt (ZIP aus `bin/build-release.sh`). Vor und nach dem Update abgezogen: alle Rollen mit ihren Rechten, alle Tabellen und alle Optionen mit dem Präfix `anh_`. Ergebnis: 13 Rollen, 32 Tabellen, 17 Optionen, die Rechte Wort für Wort gleich. Das Update lässt die Rechte also unverändert.
- **Ansichten in einer Installation:** In derselben Installation bauen `AutoNewsHost → Verbindungen` und `AutoNewsHost → Wartung` ohne PHP-Meldung auf (keine Zeile im `debug.log`); die Verbindungen zeigen die neuen Wege samt ElevenLabs und dem Hinweis „noch nicht erprobt“.

**Nicht geprüft wurden echte Dienste.** Kein Aufruf ging an Anthropic, OpenAI, ElevenLabs, fal, eine Suche, einen Avatar-Dienst, Telegram, OpenHands oder ein Newsletter-Plugin; es entstanden keine Kosten. Docker-Images gibt es in 1.6 nicht (Entscheidung Peter, 31.12.2026, Karte „Automerge samt Release“), also auch keinen Durchlauf des Stapels.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| Lint (PHPCS) | grün, 1.008 Dateien ohne Befund |
| Unit-Tests | grün: 498 Tests mit 106.043 Zusicherungen (Hauptsuite) und 1.794 Tests mit 17.176 Zusicherungen (Nachrichtenteil samt Übersetzungstests), eine Warnung aus einer Testvorgabe (`publisher_count` fehlt dort, seit 1.5 unverändert) |
| WP-Testsuite | grün: 2.907 Tests mit 26.537 Zusicherungen, 7 übersprungen (WordPress 7.2, MariaDB 11.8, mit FFmpeg), dazu die Suite des Nachrichtenteils mit 27 Tests und 327 Zusicherungen. Der vollständige Lauf gehört zu `9fa5972`; auf dem letzten Stand wurde er nach 732 von 2.907 Tests auf Anweisung von Peter abgebrochen (31.12.2026), weil die CI die Suite am PR fährt |
| Übersetzungen: `.pot` 5.317 Texte (297 neu), 25 Sprachen, 750 JSON-Dateien | Deutsch vollständig (5.317 Texte, keine Lücke); die 22 maschinellen Sprachen haben den ganzen Nachrichtenteil samt seinen 89 neuen Texten aus 1.6. Die 208 neuen Texte außerhalb des Nachrichtenteils bleiben dort englisch, wie schon in 1.5 |
| `docs/rest.md` gegen `src/Rest/` und `src/Newsdesk/` | alle in 1.6 neuen Wege eingetragen: `GET /oauth/client`, `POST /sendungen/folgen/{id}/video-neu`, `POST /sendungen/folgen/{id}/gegenpositionen`, `POST /redaktion/mitarbeiter/{id}/figur`, `POST /newsdesk/connectors/{id}/tools`; dazu die neuen Felder an Sendung, Folge, Meldung und Person |
| `readme.txt` und `docs/datenschutz.md` | neue Dienste und Datenflüsse eingetragen: Anthropic-Sandbox, OpenAI-Sandbox, ElevenLabs samt Anmeldedatei und Rücksprungseite, Senderstimme und Senderansage, Figur bei H3 Max, Stimme von fal auf allen Videowegen, Yep ohne Land |
| Update von 1.5 | grün: Rollen, Rechte, Tabellen und `anh_`-Optionen vor und nach dem Update gleich (13 Rollen, 32 Tabellen, 17 Optionen); Einstellungsseiten bauen ohne PHP-Meldung auf |
| Verhalten ohne neue Schalter | wie 1.5, außer: mit fal-Verbindung sprechen alle Videowege mit der fal-Stimme (kostet je Folge); beide Sandbox-Wege sind ab Werk aus |

## Was in 1.6 dazukam

Die Zeilen der Wellen 31 bis 38, wie sie in der Feinplanung 1.6 stehen, mit dem PR, der sie umgesetzt hat:

- **S-A** (#470): Symbol für laufende Aufträge im Redaktionssystem — PR #500.
- **I-A** (#472): FFmpeg und Piper im Docker-Image, Deutsch und Englisch — PR #501.
- **V-A** (#432): Kurzform der Eingabe, eigene Render-Skripte auf dem Server — PR #505.
- **V-B** (#432): gemeinsame Schicht „Sandbox-Auftrag“ — PR #511.
- **V-C** (#432): Treiber Anthropic, **unerprobt** — PR #521.
- **V-D** (#432): Treiber OpenAI, **unerprobt** — PR #527.
- **V-E** (#432): FFmpeg-Arbeit in der Sandbox, **unerprobt** — PR #540.
- **K-A** (#16): Sendungstyp „Kommentar und Analyse“ — PR #503.
- **K-B** (#16, #525): Kommentar als Abschnitt in anderen Sendungen — PR #531.
- **E-A** (#435): Anmeldung bei ElevenLabs mit Anmeldedatei im Plugin — PR #502; Rücksprungseite und gemeinsame Datei auf der Pages-Seite — PR #504.
- **E-B** (#435): ElevenLabs-Bilder, genau ein Bilddienst — PR #509.
- **T-A** (#444, #506): Referenzbilder im Senderstil — PR #510.
- **T-B** (#444): Senderansage mit Senderstimme — PR #518.
- **Z-A** (#463): Einstellung „abwechselnd“, „am Anfang und Ende“ oder „durchgehend“ — PR #508.
- **Z-B** (#463, #514): gemeinsames Startbild — PR #522.
- **Z-C** (#463): Video mit zwei Personen, **unerprobt** — PR #530.
- **F-A** (#465, #492): ganze digitale Figur, Mund-Einstellungen nur ohne Avatar-Dienst — PR #520.
- **M-A** (#482): Moderation „eingeblendet“ oder „in der Szene“, mit Platz — PR #543.
- **TO-A** (#498): alle Videowege sprechen mit fal oder ElevenLabs, Piper als Ersatz — PR #513.
- **P-A** (#305): `/redaktion/` als installierbare App — PR #519.
- **N-A** (#524, #526, #523): Suche und Gegenrecherche, Yep ohne Land, Sperre — PR #537.
- **N-B** (#516): Werkzeuge bei allen Konnektoren abrufen und eintragen — PR #547.
- **N-C** (#528): Reparaturseite zeigt Fortschritt und 0 Ergebnisse — PR #542.
- **N-D** (#529, #535): eigenes Bild der Moderation, Hinweis bei fehlendem Erscheinungsbild — PR #546.
- **N-E** (#533): kein stilles Ausweichen auf OpenHands, keine hängenden Aufträge — PR #549.
- **N-F** (#538): abgelehntes Video verständlich melden, nicht erneut abholen — PR #545.
- **N-G** (#541): Bildgröße je Modell mit eigenem Preis, Schnitt ab 720p, LTX-2.3 Distilled **unerprobt** — PR #550.
- Dazu außerhalb der Zeilenliste: #453 Titelbild einer fal-Figur richtig lesen — PR #512; #466 Bestellweg bei fal sichtbar — PR #507.

**Unerprobte Wege in 1.6:** die Sandbox-Treiber Anthropic (V-C) und OpenAI (V-D) samt der FFmpeg-Arbeit dort (V-E), das Video mit zwei Personen (Z-C) und das Modell LTX-2.3 Distilled (N-G). Alle sind ab Werk aus und in Oberfläche, Doku und Änderungsliste als unerprobt gekennzeichnet; der bezahlte Versuch folgt mit eigenem Ja von Peter, notfalls nach dem Release. Damit entfällt die Kennzeichnung.

## Nicht geprüft (nicht live)

- **Sandbox bei Anthropic und OpenAI:** kein echter Auftrag. Die Treiber entstanden nach der Dokumentation der Anbieter gegen nachgestellte Antworten; Sitzung, Upload, fester Befehl, Ergebnis und Aufräumen sind nur so geprüft. Die freigegebenen Versuche (je höchstens 1 USD) stehen noch aus.
- **FFmpeg in der Sandbox (V-E):** kein echter Lauf ohne FFmpeg auf dem Server; nur gegen nachgestellte Antworten.
- **Video mit zwei Personen (Z-C):** kein echter Auftrag beim Avatar-Dienst; ob das Modell zwei Stimmen und mehrere Wechsel sauber macht, ist offen.
- **LTX-2.3 Distilled (N-G):** kein bezahlter Versuch; Bildgröße, Preis und Schnitt sind aus der Dokumentation übernommen.
- **ElevenLabs:** Anmeldedatei und Rücksprungseite sind veröffentlicht, aber die Anmeldung wurde nicht gegen den echten Dienst durchgespielt. Offen ist auch, ob ElevenLabs die gemeinsame Datei und die Pages-Rücksprungseite annimmt, und ob die Namen der Werkzeuge stimmen; Peter prüft das nach dem Release („ich teste nach dem release“, 31.12.2026). Bis dahin ist offen, ob der ElevenLabs-Bilddienst überhaupt bestellt.
- **Senderstimme und Senderansage (T-A, T-B):** keine Folge mit einer echten Stimme des Dienstes gesprochen.
- **Alle Videowege mit fal-Stimme (TO-A):** kein bezahlter Lauf über OpenHands oder den eigenen Server mit einer Stimme von fal.
- **Suche und Gegenrecherche (N-A):** keine echte Suche; die echte Testsuche klickt Peter selbst.
- **Werkzeugliste bei Konnektoren (N-B):** kein echter MCP-Server außer fal.
- **Oberfläche im Browser:** nur die beiden Einstellungsseiten geladen (siehe oben). Nicht durchgeklickt sind Redaktion, Sendungen, Folgen, Moderatorinnen und die installierbare App, weil die Testinstallation keine Inhalte hat; Rechner und Handy, Safari, Polylang und WPML, Multisite und andere Themes sind nicht geprüft.
- **Update von 1.5 mit Inhalten:** durchgespielt ohne Sendungen, Moderatorinnen und Meldungen. Ein Update einer gefüllten Installation samt Rechten einzelner Redaktionen bleibt offen.

## Von Hand zu prüfen (Peter)

Diese Liste ist keine Bedingung für das Release (Peter, 31.12.2026: „wenn grün: veröffentlichen“). Vorher die Datenbank sichern. Wo Kosten entstehen können, vorher die Tagesgrenze eintragen.

**Ohne Kosten**

1. #470: eine Folge anstoßen und das Symbol im Redaktionssystem ansehen.
2. #305: `/redaktion/` auf dem Handy als App installieren und öffnen.
3. #16: eine Sendung „Kommentar und Analyse“ anlegen, Sprechtext schreiben lassen, Gegenpositionen prüfen; in einer anderen Sendung den Abschnitt Kommentar einschalten.
4. #444: Senderstimme und Ansage eintragen, eine Folge im Vorschau-Text ansehen (Begrüßung und Schluss enthalten die Ansage).
5. #463: „am Anfang und Ende“ und „durchgehend“ im Sprechtext prüfen, dazu das gemeinsame Startbild.
6. #465 und #492: an einer Moderation die Figur markieren; ist der Avatar-Dienst einsatzbereit, fehlen die Mund-Einstellungen.
7. #482: „eingeblendet“ und „in der Szene“ an einer Sendung wählen, Platz als Vorgabe und je Startbild.
8. #435: ElevenLabs als Bilddienst wählen und anmelden (öffentliche Website liefert die Datei selbst; im Heimnetz die Pages-Rücksprungseite); Plan und Preis ansehen, ohne zu bestellen.
9. #516: an einem Konnektor die Werkzeugliste abrufen und Suche, Seitentext und Adressen eintragen.
10. #528: die Reparaturseite öffnen, Fortschritt und „0 Ergebnisse“ ansehen.
11. #533: eine KI-Verbindung ohne Ausweichen auf OpenHands prüfen; der Fehler wird angezeigt und lässt sich je Verbindung einschalten.
12. #529 und #535: an einer Folge ein eigenes Bild der Moderation wählen; fehlt das Erscheinungsbild, steht der Hinweis im Verlauf.

**Mit Kosten; vorher Grenzen eintragen**

13. #498: eine Folge über OpenHands oder den eigenen Server mit einer Stimme von fal erzeugen.
14. #463: ein Video mit zwei Personen bestellen (unerprobt).
15. #541: ein Video mit LTX-2.3 Distilled bestellen (unerprobt, günstiger) und die Bildgröße je Modell prüfen.
16. #432: je einen Auftrag in der Anthropic- und in der OpenAI-Sandbox (je höchstens 1 USD, eigenes Ja).
17. #435: ein Bild über ElevenLabs bestellen, sobald die Werkzeugnamen stimmen.
18. #524: eine echte Testsuche und eine Gegenrecherche starten.
19. #538: eine Folge mit abgelehntem Video ansehen; der Grund steht an der Folge, ein neuer Auftrag ist möglich.

**Aus früheren Versionen:** siehe [abnahme-1.5.md](abnahme-1.5.md).

## Bekannte Grenzen

- **Senderstimme nur ohne Avatar-Dienst:** Senderstimme und Ansage sprechen auf dem eigenen Server und bei OpenHands. Im Video des Avatar-Dienstes spricht die Moderation mit ihrer eigenen Stimme (T-B, #518).
- **Stimmen bei fal:** die Ansicht „Stimme bei fal wählen“ listet nur MiniMax-Aufträge (#513).
- **Testvideo im Assistenten:** es zeigt die Figur nicht (#520).
- **Kurzvideo aus einem Kommentar-Abschnitt:** entsteht nicht, weil die Kennzeichnung im Bild eines Kurzfilms fehlt (K-B, #531).
- **H3 Max Lip Sync:** nicht gebaut und nicht entschieden (N-G, #550).
- **Kostenschätzung der Sendung:** enthält den Aufpreis der Figur nicht; die Grenzen rechnen ihn mit (#520).

## Offen

- **Maschinelle Übersetzungen:** die 22 Sprachen außer Deutsch sind maschinell übersetzt und nicht von Muttersprachlern geprüft; die Sprachdateien sagen das selbst. Sie decken den Nachrichtenteil ab; die 208 neuen Texte außerhalb (Einrichtung, Redaktionsoberfläche, Kosten) stehen dort noch englisch und fallen auf Englisch zurück. Eine Übersetzung dieser Texte braucht einen bezahlten Übersetzungsdienst und gehört nicht zu X-A; sie steht als #552 (1.6.5). Dasselbe Issue nimmt den Fehler im Skript `composer i18n` auf: `wp i18n make-mo` schreibt nur einen Teil der Texte in die `.mo` (in 1.5 fehlten dadurch rund 2.100 deutsche Texte zur Laufzeit), deshalb sind die `.mo` in diesem PR mit `msgfmt` gebaut.
- **Version:** R-A setzt `Stable tag`, Plugin-Kopf und `ANH_VERSION` mit dem Versions-PR auf 1.6. In diesem PR stehen sie noch auf 1.5.
- **Unerprobte Wege:** siehe oben; die Kennzeichnung entfällt erst nach dem jeweiligen Versuch.
- **Docker-Image:** I-A ändert `docker.yml`, löst es aber nicht aus; ein Image gibt es zu 1.6 nicht. Vor einem Image zu 2.0 sind die Lizenzpflichten zu klären.
- **Aus früheren Versionen:** was in [abnahme-1.5.md](abnahme-1.5.md) unter „Offen“ steht und nicht als behoben gekennzeichnet ist, gilt weiter.

## Nachtrag R-A: Rauchtest mit Inhalten (31.12.2026, #554)

Lokale Testinstallation (PHP 8.3, MariaDB, WordPress 7.2, Netz ohne Außenverbindung, alle Dienste nachgestellt) mit zwei Redaktionen, Personen, Studio, Sendungen, drei Meldungen und einer Folge. Angelegt mit dem veröffentlichten v1.5, dann mit dem ZIP dieses Stands auf 1.6 aktualisiert.

- **Rechte:** alle Rollen und die Rechte der Konten vor und nach dem Update gleich.
- **Ansichten:** die Ansichten unter `/redaktion/` und die Einstellungsseiten als Administrator (1280 px und 390 px) und eine Auswahl als Redakteur geöffnet. Keine PHP-Meldung des Plugins im `debug.log`, keine Skriptfehler auf Wegen, die die Oberfläche verlinkt. Die übrigen Meldungen der Konsole kommen aus der Testumgebung (gesperrte Bilder von gravatar und fal, Ladeabbrüche von CSS-Dateien am PHP-Testserver).
- **Fund, kein Hindernis:** Wer `#/sendungen/folgen` oder `#/sendungen/studios` ohne Nummer von Hand aufruft, bekommt eine leere Seite und den Skriptfehler „Cannot read properties of undefined (reading 'edit')“. Kein Link führt dorthin; die Wegewahl ist wie in 1.5.

Nicht geprüft: Bedienen der Formulare und echte Dienste.
