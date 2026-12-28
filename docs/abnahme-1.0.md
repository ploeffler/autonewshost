# Gesamtabnahme für Version 1.0 (Zeile W7-E)

Stand 28.12.2026, `main` mit allen Zeilen bis W7-D und dem Studio-Nachtrag, Factchecker 2.1.1. Die Version bleibt `0.3.0-dev`; ob und wann 1.0.0 erscheint, entscheidet Peter ([`release.md`](release.md)).

## So wurde geprüft

WordPress aus `docker/dev/` mit MariaDB, Factchecker und autonewshost, dazu FFmpeg und Piper im Container. Meldungen waren erfundene Testbeiträge. KI, Telegram und Mastodon wurden in WordPress nachgestellt (ein Filter beantwortet jede ausgehende Anfrage); es ging nichts an echte Dienste und es entstanden keine Kosten. Sprachausgabe, Video und WordPress-Oberfläche waren echt.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| PHPCS, Unit-Tests (197), WP-Testsuite (270) | bestanden |
| Render-Skriptpaket `worker/` (pytest) | bestanden |
| Lauf 1: ohne Menschen (Takt, Auswahl, Sprechtext, Freigabe, Video, Folge, Feeds, Telegram, Mastodon) | bestanden |
| Lauf 2: mit Menschen (Beobachter darf nicht, Freigeber gibt frei, Rücknahme) | bestanden; Folge wird Entwurf, Telegram- und Mastodon-Beitrag werden gelöscht |
| Lauf 3: Eilausgabe aus einer Eilmeldung | bestanden |
| Lauf 4a: KI nicht erreichbar | Auftrag wartet und läuft danach durch |
| Lauf 4b: kein Renderer (Piper fehlt) | Auftrag wartet und läuft danach durch |
| Lauf 4c: Factchecker deaktiviert | Seite, Anmeldung und Feed laufen ohne Fehler weiter, autonewshost pausiert |
| Lauf 5: Update (Stand W4-D und Factchecker 2.1.0 auf heutigen Stand und 2.1.1) | Folge, Aufträge und Protokoll unverändert, keine Fehler. Das Update war ein Austausch der Dateien, nicht über den GitHub-Updater |
| Verwaltungsseiten im Browser | alle laden ohne PHP- oder Skriptfehler; Freigabe und „Make reel“ per Klick |
| Folgenseite mit Blocksy, Desktop und Handy | lesbar, kein seitliches Scrollen |
| Kurzvideo | aus einem echten Auftrag mit dem Skriptpaket erzeugt: 720×1280, 17 s, Kennzeichnung im Bild |

Nicht in diesen Läufen: echter OpenHands-Auftrag (nur automatische Tests mit Nachbau), YouTube (nur automatische Tests), Polylang und WPML, PHP 8.1 und WordPress 6.5 (laufen in der CI).

## Dabei behoben

- Ein Reel ohne passenden Renderer stand dauerhaft auf „Being made“. Die Seite nennt jetzt den Grund darunter.
- `worker/`: Mit gesetztem `ANH_HOME` fand `anh-render` die von `install.sh` geladenen Stimmen nicht.

## Von Hand zu prüfen (Peter)

Vorher: Website-Sprache auf Deutsch stellen. Factchecker übernimmt sie für neue Beiträge, und eine deutsche Sendung nimmt nur deutsche Beiträge.

1. **KI:** echte Verbindung mit Tageslimit in Factchecker, eine Sendung laufen lassen, Sprechtext lesen.
2. **Stimme und Video:** eine deutsche Folge ansehen und anhören (Aussprache, Untertitel, Länge).
3. **OpenHands:** Tageslimit setzen, eine Folge erzeugen (mit Moderator im Bild), danach ein Reel.
4. **Telegram:** Bot-Token und Testkanal, Versand prüfen, Freigabe zurücknehmen, Nachricht muss verschwinden.
5. **Mastodon:** Testkonto, „Test connection“, Beitrag, Rücknahme.
6. **Bluesky:** Testkonto mit App-Passwort, „Test connection“, Beitrag, ein Reel, Rücknahme.
7. **YouTube:** Google-Cloud-Einrichtung nach [`social-treiber.md`](social-treiber.md), ein privater Upload; Löschen geht nur von Hand.
8. **Echter Server:** Takt per Cron läuft (Seite „Costs and operations“), Mails oder Hinweise zur Freigabe wie gewünscht.
9. **Rechtstexte:** [`datenschutz.md`](datenschutz.md) und Impressum ansehen; nicht anwaltlich geprüft.

## Was für 1.0 noch fehlt oder offen ist

- **Version:** `1.0.0`, `Stable tag` und Changelog. Der Merge des PR mit dieser Version nach `main` veröffentlicht die Release.
- **Deutsche Oberfläche:** Es gibt nur die Vorlage `languages/autonewshost.pot`, keine Übersetzung. Verwaltung und Teile der Folgenseite („Chapters“, „Sources“, Titel „… of December 28“) sind auch auf einer deutschen Seite englisch.
- **Weitere Kanäle:** Treiber gibt es für Mastodon, Bluesky (seit dem Nachtrag, nur mit Testdoppel geprüft) und YouTube.
- **Reels:** nur über OpenHands (oder einen nachgerüsteten Renderer). Versand an die Social-Kanäle seit dem Nachtrag, nur mit Testdoppel geprüft.
- **Renderer auf dem eigenen Server:** Standbild mit Titel, ohne Moderator und Quellen im Bild.
- **Avatar-Dienste:** nur die Schnittstelle, kein fertiger Treiber.
- **Datenschutz-Werkzeuge:** kein Anschluss an den WordPress-Export und die Löschung personenbezogener Daten.
- **WordPress.org:** *Plugin Check* auf `autonewshost-wporg.zip` meldet 5 Fehler: die zwei `.sh`-Dateien in `worker/`, `proc_open` im Server-Renderer und zweimal `suppress_filters`; dazu rund 90 Warnungen (vor allem Hook-Namen und Datenbankabfragen). Außerdem fehlen Screenshots, und das Konto `ploeffler` muss dort bestehen.
- **Stack und Image (W7-F):** laut Planung erst ab 1.0.
