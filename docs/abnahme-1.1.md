# Gesamtabnahme für Version 1.1 (Zeile W11-D)

Stand 29.12.2026, `main` mit allen Zeilen bis W11-C (Merge f29d150) samt den Korrekturen unter „Dabei behoben“. Die CI auf diesem Stand war grün. Die Handprüfungen mit echten Diensten und die Freigabe von Tag und Release 1.1.0 stehen noch aus.

## So wurde geprüft

Drei WordPress-Seiten (WordPress 7.2, PHP 8.3, MariaDB 11.8, deutsch, Theme Blocksy) mit dem Release-ZIP dieses Stands, dessen Versionsnummer für die Probe auf 1.1.0 gesetzt war; Korrekturen kamen während der Läufe als geänderte Dateien dazu. Factchecker in Version 2.2.2, FFmpeg und Piper im Container.

Meldungen und Medien waren erfunden. Feeds, KI, Telegram, Mastodon und die Release-Abfrage bei GitHub waren in WordPress nachgestellt (ein Filter beantwortet jede ausgehende Anfrage). Es ging nichts an echte Dienste, und es entstanden keine Kosten. Echt waren WordPress, Datenbank, Sprachausgabe, Video und Browser. Manche Wartezeiten bis zum nächsten Takt wurden abgekürzt.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| PHPCS, Unit-Tests (220 und 1.683), WP-Testsuite (936 und 27) | bestanden |
| **Lauf 1: Neuinstallation nur mit autonewshost** | |
| Installation aus dem ZIP, Hinweis auf die Einrichtung, die fünf Schritte im Browser | bestanden; ohne Tageslimit gilt die KI-Verbindung zu Recht als nicht bereit, der Schlüssel steht nicht im HTML |
| Ohne Menschen: Feeds, Prüfung, Beiträge, Takt, Sprechtext, virtuelle Freigabe, Video, Folge, Podcast-Feed, Telegram, Mastodon | bestanden |
| Eilmeldung aus zwei Medien bis zur Eilausgabe | bestanden |
| **Lauf 2: Update von 1.0.0 mit Factchecker** | |
| Update über den Updater im Plugin (Klick unter „Plugins“) | bestanden; Folge, Zeitplan und Zugangsdaten bleiben, Sendungen laufen mit aktivem Factchecker weiter wie in 1.0 |
| Übernahme im Browser: 20.004 Beiträge, 303 Quellen, 40.008 Meldungen, 20.005 Ereignisse, 200.050 Prüfdaten | vollständig, Daten von Factchecker unverändert; ein Abbruch mittendrin ging an derselben Stelle weiter |
| Übernahme auf der Kommandozeile | 35 Sekunden; ein zweiter Lauf ändert nichts und braucht höchstens 72 MB Speicher |
| Factchecker deaktivieren und löschen | bestanden; alle Zahlen bleiben, kein Beitrag entsteht doppelt, KI und Telegram laufen ohne neue Eingabe, kein Schlüssel mehr im Klartext in der Datenbank |
| **Lauf 3: mit Menschen** | |
| Rechte | Beobachter sieht, darf aber nicht freigeben oder ändern; Freigeber einer anderen Redaktion hat keinen Zugriff |
| Text ändern und freigeben | bestanden; die Freigabe der alten Fassung wird abgelehnt, die KI-Kennzeichnung lässt sich nicht entfernen |
| Rücknahme | bestanden; Player und Feed-Eintrag verschwinden sofort, die Seite beim nächsten Takt, Telegram- und Mastodon-Beitrag werden gelöscht |
| **Lauf 4: Ausfälle** | |
| KI nicht erreichbar | Auftrag wartet und läuft danach durch |
| Kein Renderer (Piper fehlt) | Auftrag wartet und läuft danach durch |
| Feeds nicht erreichbar | Fehler steht bei der Quelle, veröffentlichte Beiträge bleiben, danach wieder in Ordnung |
| Telegram und Mastodon lehnen ab | Folge erscheint trotzdem; der Grund steht im Versand, der spätere Versand gelingt |
| Factchecker vor der Übernahme deaktiviert | Seite, Feed und Anmeldung laufen, der Nachrichtenteil wartet, ein Hinweis führt zur Übernahme |
| **Browser** | |
| 30 Ansichten unter `/redaktion/`, 14 im Backend, Startseite und Folgenseite; 1280 und 390 Pixel breit | keine Skriptfehler, keine fehlgeschlagenen Aufrufe, kein seitliches Scrollen |
| Dieselben Ansichten auf der Seite mit 20.000 Beiträgen (nur 1280 Pixel) | keine Fehler |

## Dabei behoben

- **Erste Folge ohne OpenHands:** Ohne eingerichtete OpenHands-Verbindung scheiterte der erste Versuch, und die Folge wartete fünf Minuten auf den Renderer des eigenen Servers. Jetzt übernimmt der nächste Renderer sofort, und es zählt nicht als Fehlversuch.
- **Übernahme auf großen Seiten:** Die Seite „Migration“ brauchte bei 20.000 Beiträgen rund 15 Sekunden je Aufruf, auch zwischen den Schritten. Jetzt sind es knapp drei Sekunden.
- **Einrichtung:** Die Namen der Formate („Hauptausgabe“, „Kurzupdate“) standen dort englisch.
- **Uhrzeiten:** Meldungen und Quellen zeigten die Zeitzone des Browsers, alle anderen Ansichten die der Website. Jetzt gilt überall die der Website.

## Nicht geprüft

- echte Dienste: KI, OpenHands, Telegram, Mastodon, Bluesky, YouTube, Bildersuche und Bilderzeugung, echte Feeds
- Bluesky, YouTube, Reels, Avatar-Dienst und OpenHands liefen auch nicht mit Nachbau in diesen Läufen, nur in den automatischen Tests
- der Updater gegen ein echtes Release 1.1.0 (es gibt noch keines)
- der Start des Portainer-Stacks (#263)
- eine große Seite auf schwachem Webspace; die Zeiten oben stammen von einem schnellen Rechner
- Polylang und WPML, Multisite, andere Themes; PHP 8.1 und WordPress 6.5 laufen in der CI

## Von Hand zu prüfen (Peter)

Vorher die Datenbank sichern und möglichst mit einer Testseite beginnen.

1. **Echte Feeds und echte KI:** Verbindung mit Tageslimit anlegen, zwei bis drei Feeds mit gleichen Themen eintragen, einen Beitrag mit seinen Belegen und den Sprechtext lesen.
2. **Stimme und Video:** eine deutsche Folge ansehen und anhören (Aussprache, Untertitel, Länge).
3. **OpenHands:** Tageslimit setzen, eine Folge mit Moderationsfigur erzeugen, danach ein Reel.
4. **Telegram:** Bot-Token und Testkanal, Versand, Freigabe zurückziehen; die Nachricht muss verschwinden.
5. **Mastodon:** Testkonto, Verbindung prüfen, Beitrag, Rücknahme.
6. **Bluesky:** Testkonto mit App-Passwort, Beitrag, ein Reel, Rücknahme.
7. **YouTube:** Einrichtung nach [`social-treiber.md`](social-treiber.md), ein privater Upload; Löschen geht nur von Hand.
8. **Echter Server:** Cron nach [`installation.md`](installation.md#cron-und-takt) einrichten. Der Abruf der Quellen hängt sonst an Seitenaufrufen; ohne Besucher braucht er die Adresse unter „Lauf → Ablauf“.
9. **Übernahme auf der echten Seite:** nach [`installation.md`](installation.md#von-factchecker-wechseln), Factchecker erst nach der Meldung „Alles ist übernommen“ löschen.
10. **Rechtstexte:** [`datenschutz.md`](datenschutz.md) und Impressum ansehen; nicht anwaltlich geprüft.

## Offen

- **Tag und Release 1.1.0:** nur nach Freigabe von Peter. Die Versionsnummer im Plugin ist noch 1.0.0, die Änderungen stehen in der `readme.txt` unter „Unreleased“.
- **Bildersuche bei Wikimedia:** ab Werk eingeschaltet. Ohne eigene Kontaktadresse geht die E-Mail-Adresse der Verwaltung mit. Ob das so bleibt, entscheidet Peter.
- **Einrichtung, letzter Schritt:** Gibt es nur Meldungen aus einer Quelle, sagt der Hinweis nicht, dass eine Sendung mindestens zwei unabhängige Quellen verlangt.
- **Heute:** Ein abgelehnter Versand an Telegram steht nur bei der Folge, nicht unter „Fehler und wartende Aufträge“.
- **Kommandozeile:** `wp autonewshost takeover` mischt deutsche Bezeichnungen mit englischen Meldungen.
