# Gesamtabnahme für Version 1.4 (Zeile X-A)

Stand 30.12.2026, `main` mit allen Zeilen der Wellen 22 bis 24 (Merge 3fe954f) samt den Korrekturen unter „Dabei behoben“. Die Handprüfungen mit echten Diensten macht Peter mit dem Release. Version, Tag und Release gehören nicht hierher, sondern zu #447.

## So wurde geprüft

Zwei WordPress-Seiten (WordPress 7.2, PHP 8.3, MariaDB, deutsch, Standard-Theme) mit dem Release-ZIP dieses Stands: eine frische Installation und eine mit dem veröffentlichten ZIP von 1.3, die über den Updater aktualisiert wurde. Dafür stand im neuen ZIP die Versionsnummer 1.3.99, nur im ZIP. Die Korrekturen, die während der Abnahme entstanden, wurden in die frische Installation nachgezogen und dort erneut geprüft. FFmpeg und Piper mit deutschen Stimmen liefen echt.

**Nachgestellt waren alle Dienste:** fal (Bibliothek, Bilder, Avatar-Clips, Stimmen), Yep, Telegram, OpenHands, die KI-Anbieter und die Release-Abfrage bei GitHub. Ein Filter in WordPress beantwortete jede ausgehende Anfrage; E-Mails landeten nur in einer lokalen Datei. Zusätzlich liefen die Seiten und der Browser in einem Netzbereich ohne Verbindung nach außen; vor dem ersten Lauf war gezeigt, dass von dort weder das Internet noch der Proxy der Umgebung erreichbar ist. Es ging nichts an echte Dienste, und es entstanden keine Kosten. Meldungen, Personen und Adressen waren erfunden, die Figuren gezeichnet. Ob die Dienste sich wirklich so verhalten, folgt daraus nicht. Wartezeiten bis zum nächsten Takt wurden zum Teil abgekürzt.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| PHPCS, Unit-Tests (447 und 1.757), Tests des Render-Pakets (181) | bestanden |
| WP-Testsuite mit FFmpeg und Piper | 2.539 bestanden, keiner ausgelassen |
| WP-Testsuite ohne FFmpeg (`ANH_FFMPEG` leer) | bestanden; 154 Tests werden dann wie vorgesehen ausgelassen |
| Docker-Stack, frischer Start und Umstieg (`docker/test/test-stack.sh`) | bestanden, mit lokal gebauten Images |
| **Verbindungen** | |
| Seite öffnen, „Alle prüfen“ | nur kostenlose Abfragen, nichts an Yep; der Avatar-Dienst zeigt „OK“, OpenHands und fal nennen den Grund, wenn etwas fehlt |
| „Testsuche“ bei Yep | genau eine Suche; ihr Ergebnis bleibt auch nach „Alle prüfen“ stehen |
| **Telegram** | |
| Beitragslink aus einem privaten Kanal an den drei Feldern (Sendung, Redaktion, alle Redaktionen) | überall die richtige Nummer; die Testnachricht geht dorthin. Ein Einladungslink wird mit Erklärung abgelehnt |
| „Kanäle suchen“ | findet Kanal und Gruppe, auch einen, in dem der Bot nicht schreiben darf; ein vorhandener Webhook bleibt; keine Nachricht und kein Privatchat wird gespeichert |
| Bot, der für mehrere Redaktionen arbeitet | wer nur eine davon betreut, sieht keine Kanäle, und es geht keine Anfrage hinaus |
| **Stimme** | |
| Tonlage ändern und speichern, Ablage bei fal an | Speichern wartet nicht; genau eine Änderung bei fal, der tägliche Abgleich schreibt nichts noch einmal |
| Person in einer zweiten Redaktion übernehmen | Stimme und Tonlage kommen mit, der Schalter ist dort aus |
| Wer spricht | Piper, bis *Diese Stimme verwenden, auch wenn der Server selbst sprechen kann* eingeschaltet ist |
| Echte Person ohne eigene Einwilligung für die Stimme | nichts geht hinaus, der Grund steht da |
| **Rollen** | |
| Dieselbe Person mit Freigabe in A und Beobachtung in B, über REST | gibt in A frei und lehnt ab; in B sieht sie die Folge, Freigeben und Ändern sind gesperrt |
| Chefredaktion | Schalter aus: vergibt nichts. An: nur Rollen, deren Rechte sie selbst hat, nie die eigene, nie die eines Administrators, nur in ihrer Redaktion; den Schalter ändert sie nicht |
| Export und Import mit Rollen | kein Konto für eine fremde Adresse; ohne Häkchen bleiben die Rollen unverändert; ein Export ohne Administrationsrecht enthält keine Adressen |
| **Einladung** | |
| Person ohne Konto | landet in genau einer Redaktion mit genau einer Rolle |
| Person mit Konto, falsches Konto | muss sich anmelden; mit dem falschen Konto abgelehnt |
| Link benutzt, abgelaufen, zurückgezogen, ersetzt | abgelehnt, mit Erklärung; mehrmaliges Ansehen verbraucht nichts |
| Einladende Person verliert das Recht | die Einladung verfällt, es entsteht kein Konto |
| Sprache der E-Mail | Deutsch vollständig. **In Sprachen ohne diese Texte (geprüft: Französisch, Polnisch, Spanisch) kommt die E-Mail vollständig auf Englisch an**; das Formular sagt es vorher |
| **Stile** | |
| Sendung mit Stil, Person mit eigenem Stil, eigener Text | stehen im Prompt des Startbilds; die Person behält ihren Stil, die Umgebung hat den der Sendung |
| Ohne Auswahl | nach dem Entfernen des Stils wieder genau der Prompt wie vorher; dass er dem von 1.3 gleicht, prüfen die Tests |
| Auswahl | alle 14 Bilder erscheinen |
| **OpenHands** | |
| Kostenloses Modell bei Guthaben 0 | die Folge startet |
| Bezahltes Modell ohne Guthaben | startet nicht; Modell, Grund und Abhilfe stehen an der Folge |
| „Für Videos verwenden“ aus | keine Folge geht an OpenHands |
| **Update von 1.3** | |
| 25 Personen, je Rolle und Redaktion, auch ohne Redaktion | alle 376 geprüften Rechte vorher und nachher gleich |
| Stimmen, Verbindungen, Sendungen | unverändert |
| Halb fertige Folge | wird fertig, fünf Clips, keiner zweimal bestellt |
| Was die Seite verlässt, Ablage bei fal **aus** | nichts Neues |
| Was die Seite verlässt, Ablage bei fal **an** | **neu:** Der erste tägliche Lauf legt die beim Avatar-Dienst gewählte Stimme erfundener Personen bei fal ab. Das gehört zur Ablage; wer es nicht will, schaltet sie vor dem Update aus. Es kostet nichts und startet kein Modell. Von echten Personen geht ohne eigene Einwilligung keine Stimme hinaus |
| **Deinstallation** | |
| Mit „Daten entfernen“ | keine Reste: Tabellen, Optionen, Einladungen, Rollen je Redaktion, Telegram-Kanäle, technische Konten, Termine und Dateien der Folgen sind weg. Selbst hochgeladene Bilder bleiben |
| Ohne | alles bleibt |
| **Browser** | |
| Team, Einladung, Annahme ohne Anmeldung, Person, Stimme, Stile, Startbilder, Szenen, Bilder aus fal, Verbindungen, Telegram-Felder, je 1280 und 390 Pixel breit | keine Skriptfehler, nichts zu breit, Texte deutsch; Einladen und Annehmen bis zum fertigen Konto durchgeklickt |

## Dabei behoben

- **Übersetzungen:** Deutsch ist vollständig (4.766 Einträge; `de_DE` und `de_AT` mit „du“, `de_DE_formal` mit „Sie“), die 22 weiteren Sprachen beim Nachrichtenteil (1.658 → 1.678). Keine Übersetzung ging verloren.
- **Englische Antworten nach einer Einladung:** Nach dem Versand der E-Mail war der Rest der Antwort auf einer deutschen Seite englisch.
- **Guthaben von Yep** stand auf einer deutschen Seite englisch da.
- **Bereitschaft einer Sendung:** Bei mehreren OpenHands-Verbindungen zählte auch eine, die keine Videos machen soll.
- **Holzfigur:** Der Hinweis sagt jetzt, dass die Figur kein Gesicht hat und nur der Kopf leicht mitgeht.
- **Telegram:** Die Hilfetexte nennen den Beitragslink.
- **Doku:** neue Wege in `rest.md` (225, mit den angemeldeten Wegen verglichen), `datenschutz.md`, `lizenzen.md`, `sprachen.md`, `website-stil.md`, externe Dienste in `readme.txt`.

## Nicht geprüft

- echte Dienste. **Alles zu fal, Yep, Telegram und OpenHands ist nur gegen nachgestellte Antworten geprüft.** Ausnahme sind die drei Stil-Clips aus #438; sie wurden außerhalb des Plugins mit dessen Texten bestellt
- die Zustellung einer echten E-Mail
- Safari, Polylang und WPML, Multisite, andere Themes; PHP 8.1 und WordPress 6.5 laufen in der CI

## Von Hand zu prüfen (Peter)

Peter, 30.12.2026: „ich teste dann im release. sollte es fehler geben, wird ein issue aufgemacht“. Die Liste ist also keine Bedingung für das Release. Vorher die Datenbank sichern.

**Ohne Kosten**

1. #410: beim Avatar-Dienst auf „Prüfen“ klicken.
2. #412: „Kanäle suchen“ mit dem echten Bot und einem privaten Kanal.
3. #415: nach dem Update die eigenen Rechte ansehen.
4. #421: eine Person mit zwei Rollen in zwei Redaktionen.
5. #437: eine echte Einladung schicken, annehmen und mit der Rolle arbeiten.
6. #426: OpenHands mit Guthaben 0 und einem kostenlosen Modell.
7. #439: eine Stimme bei fal ablegen, in einer zweiten Redaktion übernehmen, einen Ton aus fal wählen.

**Mit Kosten; vorher Grenzen eintragen**

8. #411: „Testsuche“ mit dem echten Schlüssel von Yep.
9. #423: ein Startbild und eine Szene mit Stil.
10. #424: ein Probevideo mit geänderter Tonlage.

**Aus früheren Versionen:** siehe [abnahme-1.3.md](abnahme-1.3.md).

## Offen

- **Tonprobe:** In der Sammlung bei fal liegt keine Tonprobe der Stimme, nur ihre Einstellungen (#443).
- **Grenzen der Einladungen:** 20 je Tag, 7 Tage gültig, Passwort ab 12 Zeichen. Diese Werte hat die Bauzeile gewählt, nicht Peter.
- **Aus früheren Versionen:** Was dort unter „Offen“ steht und nicht als behoben gekennzeichnet ist, gilt weiter.
