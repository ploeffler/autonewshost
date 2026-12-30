# Gesamtabnahme für Version 1.2 (Zeile X-A)

Stand 30.12.2026, `main` mit allen Zeilen bis S-G (Merge 03f3e41) samt den Korrekturen unter „Dabei behoben“. Die Handprüfungen mit echten Diensten macht Peter mit dem Release. Version, Tag und Release gehören nicht hierher, sondern zu #369.

## So wurde geprüft

Drei WordPress-Seiten (WordPress 7.2, PHP 8.3, MariaDB, deutsch, Theme Blocksy) mit einem Release-ZIP dieses Stands, dessen Versionsnummer nur im ZIP auf 1.1.99 gesetzt war. FFmpeg 6.1.1 und Piper mit deutschen Stimmen liefen echt.

**Nachgestellt waren alle Dienste:** Feeds, KI, fal (Bilder, Figuren, LoRA, Avatar-Clips, Bibliothek), Telegram, Mastodon, eine Test-Website und die Release-Abfrage bei GitHub. Ein Filter in WordPress beantwortet jede ausgehende Anfrage; es ging nichts an echte Dienste, und es entstanden keine Kosten. Meldungen und Bilder waren erfunden, die Figuren gezeichnet. Aussagen über Bildqualität, Ähnlichkeit oder echte Antwortzeiten folgen daraus nicht. Wartezeiten bis zum nächsten Takt wurden zum Teil abgekürzt.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| PHPCS, Unit-Tests (381 und 1.692), Tests des Render-Pakets (181) | bestanden |
| WP-Testsuite mit FFmpeg und Piper | 1.835 bestanden, keiner ausgelassen |
| WP-Testsuite ohne FFmpeg (`ANH_FFMPEG` leer) | bestanden; 132 Tests werden dann wie vorgesehen ausgelassen |
| Docker-Stack, frischer Start und Umstieg (`docker/test/test-stack.sh`) | läuft in der CI bei jedem PR, Jobs `docker-stack` |
| **Lauf 1: Neuinstallation** | |
| Installation aus dem ZIP, `/redaktion/` sofort erreichbar, acht Schritte im Browser bis zur ersten Folge mit Video | bestanden; der Schlüssel steht nicht im HTML |
| „Vom Webauftritt übernehmen“ | bestanden; ohne Bestätigung der Rechte wird nichts gespeichert, übernommen werden nur angehakte Felder |
| Quellen aus Paketen und eigene Adressen | 28 und 4 Quellen angelegt, die Adresse einer Website findet ihren Feed |
| **Lauf 2: Sendungen, Bilder und Video** | |
| Figur und Studiobild aus fal, LoRA-Datei, Assistent „Anchor erstellen“ mit Testvideo | bestanden; ohne eingetragene Grenze wird nichts bestellt, „KI-erzeugt“ steht im Testvideo im Bild |
| Studioszenen, Startbilder in 16:9 und 9:16, Eintrag in die fal-Bibliothek | bestanden |
| Hauptausgabe, Kurzupdate, Presseschau, Themensendung, Fachgespräch, virtuelle Diskussion | je eine Folge mit Avatar-Clips. Die Diskussion hat vier Personen mit eigenen Stimmen; jede gibt nur wieder, was eine genannte Quelle sagt, und die Folge wartet auf eine Freigabe |
| Eigenes Video | bestanden; mit Quelle und „KI-erzeugt“ im Bild |
| Fehlerhafter Clip (schwarz) | erkannt und durch das Standbild ersetzt |
| Eilmeldung | entsteht von selbst; als Video mit Startbild (ohne neue Bildbestellung), als Ton und als Text. Text wird später an derselben Adresse durch Ton oder Video ersetzt, ohne zweite Nachricht an Telegram |
| **Lauf 3: Update von 1.1.0** | |
| Update über den Updater im Plugin auf einer Seite mit Sendung, Folge, Telegram, Mastodon und eigenem Design | bestanden; Schema von 1 auf 2, keine Zeile und keine Einstellung verändert, sieben Seiten unverändert, der neue Stil bleibt aus |
| Neue Folge nach dem Update | entsteht und wird über den alten Bot gesendet |
| **Lauf 4: zwei Redaktionen** | |
| Eigene Telegram-Bots, Mastodon-Konten und eigene KI zum Schreiben | bestanden; jede Redaktion sendet über ihren Bot und ihr Konto, der Text kommt von ihrer KI |
| Trennung | Nutzer sehen nur die eigene Redaktion; Aufrufe für die andere werden abgelehnt (403), lesend und schreibend |
| **Lauf 5: Ausfälle und Rechte** | |
| Feeds nicht erreichbar | Fehler steht bei der Quelle, danach wieder in Ordnung |
| KI nicht erreichbar | Auftrag wartet, es erscheint nichts, danach läuft er durch |
| Telegram lehnt ab | Folge erscheint trotzdem, der Grund steht im Versand, „Erneut senden“ gelingt |
| Avatar-Dienst nicht erreichbar oder Tagesgrenze erreicht | keine Bestellung, der eigene Server übernimmt |
| Kostengrenze der Sendung erreicht | Folge bleibt Entwurf |
| Rückzug | Seite sofort nicht mehr öffentlich, Telegram-Nachricht gelöscht, wartender Mastodon-Beitrag verworfen |
| **Lauf 6: Website und Deinstallation** | |
| Seite „Sendungen“ mit Playlist, Hinweis am Beitrag „In der Sendung …“ | bestanden |
| Autonewshost-Stil und Farbschema an und aus, auch im Redaktionssystem | bestanden; die KI-Kennzeichnung bleibt in jedem Stil |
| Deinstallation ohne Entfernen der Daten, danach neu installiert | alles ist noch da |
| Deinstallation mit Entfernen der Daten | Tabellen, Optionen, Rollen, Termine und eigene Ordner sind weg; zwei kleine Reste sind behoben |
| **Browser** | |
| 75 Ansichten unter `/redaktion/` und 53 im Backend, je 1280 und 390 Pixel breit | keine Skriptfehler, keine fehlgeschlagenen Aufrufe; eine zu breite Tabelle ist behoben |

## Dabei behoben

- **Übersetzungen:** Deutsch ist vollständig (`de_DE` und `de_AT` mit „du“, `de_DE_formal` mit „Sie“), die 22 weiteren Sprachen beim Nachrichtenteil.
- **Einrichtung, Schritt „Video“:** Eine Figur galt auch dann als fertig, wenn nur der eigene Server rendert. Der zeigt aber ein Standbild; das steht jetzt dort.
- **Hinweis am Beitrag:** „In der Sendung bei 07:27“ heißt jetzt „um 07:27“.
- **Deinstallation:** Der Zwischenspeicher der Release-Abfrage und Notizen an Bildern in der Mediathek blieben zurück.
- **Backend, Website → Feeds:** Die Tabelle war auf schmalen Bildschirmen zu breit.
- **`bin/verify.sh`:** Composer brach nach fünf Minuten ab.
- **Doku:** toter Link in `newsdesk/hooks.md`, fehlende Wege unter `/videos` in `rest.md`, eigene Videos in `datenschutz.md` und mehrere Verweise.

## Nicht geprüft

- echte Dienste: KI, fal und Avatar-Dienst, OpenHands, Telegram, Mastodon, Bluesky, YouTube, echte Feeds und Websites
- eine Folge aus Quellen, die aus einem Paket importiert wurden (#338): In den Läufen kamen die Folgen aus erfundenen Feeds, weil die echten hier nicht erreichbar sind
- ob Gesicht und Studio über mehrere Clips und zwischen 16:9 und 9:16 gleich bleiben
- Reels und Kurzvideos in der Playlist, OpenHands, Bluesky, YouTube, eine Ablehnung durch Mastodon, der Wochenrückblick: nur in den automatischen Tests
- der Start in Portainer auf Peters Rechner
- Safari, Polylang und WPML, Multisite, andere Themes; PHP 8.1 und WordPress 6.5 laufen in der CI

## Von Hand zu prüfen (Peter)

Peter, 30.12.2026: „ich teste dann im release. sollte es fehler geben, wird ein issue aufgemacht“. Die Liste ist also keine Bedingung für das Release; was dabei auffällt, wird ein Issue. Vorher die Datenbank sichern und möglichst mit einer Testseite beginnen.

**Zuerst**

1. #338: Quellen aus einem Paket importieren („Alle übernehmen“, speichern) und eine Folge daraus entstehen lassen.

**Ohne Kosten**

2. #289: den Stack in Portainer starten; `/redaktion/` muss sofort gehen.
3. #295: die Vorbereitungsliste der Einrichtung durchgehen.
4. #293: eine Sendung mit mehreren Moderatoren anlegen.
5. #310 und #336: Seite „Sendungen“ und „Was war in der Sendung?“ ansehen.
6. #335 und #347: Autonewshost-Stil und Farbschema ein- und ausschalten, auch für das Redaktionssystem.
7. #309: Senderstil ansehen.
8. #365 und #367: ein eigenes Video hochladen, freigeben und in einer Folge ansehen.

**Mit echten Konten**

9. #294: zwei Redaktionen über zwei Telegram-Bots senden lassen.
10. #318: zwei Konten desselben Kanals.
11. #357: fal-Verbindung prüfen und eine Szene in der Bibliothek anlegen.
12. #308: eine eigene Figur und ein Studiobild aus fal übernehmen.

**Mit Kosten; vorher Grenzen eintragen**

13. KI: #307 (zwei Tonlagen vergleichen), #317, #319, #332, #348 (zwei Schlüssel), #358 („Vom Webauftritt übernehmen“), #359 (Einrichtung bis zur ersten Folge).
14. fal: #320, #321, #333, #334, #344 (Startbilder), #345 (Prüfwerte echter Clips), #346 (eigene LoRA-Datei), #356 (Eilmeldung).

## Offen

- **Stimmen aus `de_DE-mls-medium`:** Die Sprecher dieses Modells gehen auf dem eigenen Server und in der Hörprobe nicht. In Gesprächen braucht so eine Person eine Stimme des Avatar-Dienstes. Fehlt sie, bleibt die Folge in 1.2 auch nach dem Nachtragen hängen; dann eine neue Folge anlegen. Behoben mit 1.2.5 (#375).
- **Heute:** Aufträge zeigen dort technische Gründe zum Teil auf Englisch, und ein abgelehnter Versand an Telegram steht nur bei der Folge (so schon in 1.1).
- **Sprechtext:** Eine ausgeschriebene Zahl am Satzanfang beginnt klein („zweihundert Aussteller …“).
- **Export:** Kleidung, Szenen und Videodateien sind nicht enthalten.
- **LoRA mit FLUX.2:** nicht bestellbar, solange fal den Preis nicht vorab nennt. FLUX.1 und Z-Image Turbo gehen.
- **Prüfwert „Lippen“:** wird nur angezeigt. Er wurde bisher nur an gezeichneten Figuren gemessen.
- **CI:** Browserprüfungen laufen dort nicht, und ohne FFmpeg entfallen die Videotests.
- **Aus 1.1:** Wikimedia bekommt ohne eigene Kontaktadresse die E-Mail-Adresse der Verwaltung; die Einrichtung sagt im letzten Schritt nicht, dass eine Sendung zwei unabhängige Quellen braucht; `wp autonewshost takeover` mischt Sprachen.
