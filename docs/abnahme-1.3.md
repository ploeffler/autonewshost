# Gesamtabnahme für Version 1.3 (Zeile X-A)

Stand 30.12.2026, `main` mit allen Zeilen der Wellen 19 und 20 (Merge 8c4ab82) samt den Korrekturen unter „Dabei behoben“. Die Handprüfungen mit echten Diensten macht Peter mit dem Release. Version, Tag und Release gehören nicht hierher, sondern zu #407.

## So wurde geprüft

Zwei WordPress-Seiten (WordPress 7.2, PHP 8.3, MariaDB, deutsch, Standard-Theme) mit dem Release-ZIP dieses Stands: eine frische Installation und eine mit dem veröffentlichten ZIP von 1.2.5, die über den Updater aktualisiert wurde. Dafür stand im neuen ZIP die Versionsnummer 1.2.99, nur im ZIP. FFmpeg und Piper mit deutschen Stimmen liefen echt.

**Nachgestellt waren alle Dienste:** Feeds, die KI-Anbieter, OpenHands, fal (Bibliothek, Bilder, Avatar-Clips) und die Release-Abfrage bei GitHub. Ein Filter in WordPress beantwortete jede ausgehende Anfrage. Zusätzlich liefen die Seiten und der Browser in einem Netzbereich ohne Verbindung nach außen; vorab war gezeigt, dass von dort weder das Internet noch der Proxy der Umgebung erreichbar ist. Es ging nichts an echte Dienste, und es entstanden keine Kosten. Meldungen, Personen und Bilder waren erfunden, die Figuren gezeichnet. Ob fal, OpenRouter, Gemini oder OpenHands sich wirklich so verhalten, folgt daraus nicht. Wartezeiten bis zum nächsten Takt wurden zum Teil abgekürzt.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| PHPCS, Unit-Tests (401 und 1.757), Tests des Render-Pakets (181) | bestanden |
| WP-Testsuite mit FFmpeg und Piper | 2.034 bestanden, keiner ausgelassen |
| WP-Testsuite ohne FFmpeg (`ANH_FFMPEG` leer) | bestanden; 138 Tests werden dann wie vorgesehen ausgelassen |
| Docker-Stack, frischer Start und Umstieg (`docker/test/test-stack.sh`) | bestanden, mit lokal gebauten Images |
| **KI-Zugang** | |
| Alle fünf Karten im Browser: Anleitung, Backend, Schlüssel, Rückkehr zur grünen Karte | bestanden; ein falscher Schlüssel wird mit Grund gemeldet |
| Anmeldung bei OpenRouter | gelingt; abgebrochen, gefälscht, abgelaufen oder zweimal verwendet: der alte Schlüssel bleibt, ein Satz sagt, warum |
| Schlüssel | steht in keiner Seite, keiner Antwort und keinem Protokoll, in der Datenbank nur verschlüsselt |
| OpenHands einrichten | Doppelklick und Neuladen ergeben genau einen Start; ein weggefallenes oder kostenpflichtiges Modell wird gemeldet, nie von selbst gewechselt; das Ansehen der Seite startet nichts |
| **Angaben** | |
| `data/ki-anbieter.json`, [ki-anbieter.md](ki-anbieter.md) und Karten | stimmen überein; jede Angabe hat Quelle und Datum |
| **Wöchentliche Prüfung** | |
| Nur offline (38 Tests); der Workflow wurde nicht gestartet | bestanden; ein zweiter Lauf legt nichts doppelt an. Das Skript enthält keinen Aufruf zum Mergen oder Veröffentlichen |
| **Ablage bei fal** | |
| Einschalten auf einer Seite mit Einträgen aus 1.2 | Speichern wartet nicht; vorhandene Einträge bleiben verknüpft, je Person eine Figur, je Redaktion eine Sammlung |
| Mehrmals speichern, aus- und einschalten, unklare Antwort | keine doppelten Einträge; ausgeschaltet geht nichts hinaus |
| Bei fal geändert oder gelöscht | geändert: Autonewshost fragt zuerst; gelöscht: neu nur auf Klick, einmal |
| Reale Person | ohne Einwilligung geht nichts in die Ablage; nach dem Widerruf keine Änderung mehr, der Eintrag bleibt bei fal |
| Studio oder Redaktion löschen | nichts wird bei fal gelöscht; beim Löschen der Redaktion nennt die Antwort die Einträge, die bei fal bleiben |
| **Video** | |
| Folge mit abgelegtem Bild | das abgelegte Bild wird benutzt, kein neuer Upload; der Ton läuft nach einem Tag ab |
| Abgelegte Adresse nicht mehr erreichbar | Bild einmal neu hochgeladen, kein Clip doppelt bestellt, Folge fertig |
| Reale Person ohne Einwilligung | Bilder nur mit Ablauf nach einem Tag |
| **Zusammenspiel** | |
| Studios, Startbilder und „Aus fal wählen“ auf einer Seite mit zwei Redaktionen und einem gemeinsamen Studio | bestanden; Startbilder liegen in der Untersammlung der Sendung, die Studiobilder in den Sammlungen beider Redaktionen, fünf Bilder je einmal hochgeladen |
| Vorhandene Figur verknüpfen | danach gibt es weiter nur einen Eintrag |
| **Ausfälle** | |
| fal nicht erreichbar | Speichern bleibt sofort fertig, neuer Versuch nach einer Minute |
| Schlüssel abgelehnt | Grund steht da, keine Wiederholung |
| fal nimmt den Schlüssel für Studios nicht an | Studio zeigt den Grund, Personen gehen weiter, keine Schleife |
| **Update von 1.2.5** | |
| Über den Updater, mit zwei Redaktionen, zwei Sendungen, fal, OpenHands und Claude | bestanden; keine Einstellung verändert, die Ablage ist aus, Wartung und Speichern senden nichts an fal |
| Halb fertige Folge | wird nach dem Update fertig, kein Clip zweimal bestellt |
| **Deinstallation** | |
| Ohne Entfernen der Daten, danach neu installiert | alles ist noch da |
| Mit Entfernen der Daten | Tabellen, Optionen, Notizen, Rollen, Termine und eigene Ordner sind weg; zwei kleine Reste sind behoben. Bilder in der Mediathek bleiben |
| **Browser** | |
| 25 Ansichten unter `/redaktion/` und 5 im Backend, je 1280 und 390 Pixel breit | keine Skriptfehler, nichts zu breit, alle Texte deutsch |

## Dabei behoben

- **Übersetzungen:** Deutsch ist vollständig (`de_DE` und `de_AT` mit „du“, `de_DE_formal` mit „Sie“), die 22 weiteren Sprachen beim Nachrichtenteil.
- **KI-Karten:** Die Namen der Abo-Plätze standen auch auf Englisch als „Standard-Platz“ da.
- **Hinweis zu fal in der Liste der externen Dienste:** Startbilder und Namen der Sendungen fehlten.
- **Deinstallation mit Entfernen der Daten:** Die Merkzeit der Update-Abfrage blieb zurück, und beim Löschen über WP-CLI je Person ein Vermerk der Ablage.
- **Doku:** neue Wege in `rest.md` (mit den angemeldeten Wegen verglichen), Ablage, Gemini und OpenRouter in `datenschutz.md` und `readme.txt`, Startbilder und Verknüpfen in `fal.md`.

## Nicht geprüft

- echte Dienste: fal, OpenRouter, Gemini, OpenAI, Anthropic, OpenHands. **Alles zu fal ist nur gegen nachgestellte Antworten geprüft**, auch ob fal den Schlüssel für Studios annimmt
- der erste echte Lauf der wöchentlichen Prüfung. Von den 45 Angaben zu den Anbietern sind 16 nur von Hand prüfbar (#403)
- Safari, Polylang und WPML, Multisite, andere Themes; PHP 8.1 und WordPress 6.5 laufen in der CI

## Von Hand zu prüfen (Peter)

Peter, 30.12.2026: „ich teste dann im release. sollte es fehler geben, wird ein issue aufgemacht“. Die Liste ist also keine Bedingung für das Release; was dabei auffällt, wird ein Issue. Vorher die Datenbank sichern.

**Ohne Kosten**

1. #395: auf GitHub „Allow GitHub Actions to create and approve pull requests“ einschalten und den ersten Lauf ansehen (Montag, 4.1.2027).
2. #389: einen Schlüssel von Gemini eintragen und sich bei OpenRouter anmelden.
3. #396: OpenHands mit einem neuen Konto ohne Guthaben einrichten.
4. #390: die Ablage einschalten, eine Person speichern, sie bei fal ändern und den Hinweis ansehen.
5. #397: ein Studio ablegen. Nimmt fal den Schlüssel auf diesem Weg an?
6. #399: eine vorhandene Figur verknüpfen; danach darf es bei fal nur einen Eintrag geben.

**Mit Kosten; vorher Grenzen eintragen**

7. #398: eine kurze Folge mit eingeschalteter Ablage.

**Aus früheren Versionen**

8. #379 (Telegram) und #380 (Bilder aus fal), dazu die Liste in [abnahme-1.2.md](abnahme-1.2.md).

## Offen

- **Studio verknüpfen:** Vorhandene Umgebungen und Szenen bei fal lassen sich nicht mit einem Studio verknüpfen, nur Figuren mit Personen (#401).
- **Untersammlung einer Sendung:** Ihr Stand steht nirgends in der Oberfläche (#402).
- **Unvollständige Adressen:** `#/sendungen/studios` und `#/sendungen/folgen` ohne Nummer zeigen eine Fehlerseite. Kein Link führt dorthin.
- **Aus 1.2:** Was in [abnahme-1.2.md](abnahme-1.2.md) unter „Offen“ steht und nicht als behoben gekennzeichnet ist, gilt weiter.
