# Gesamtabnahme für Version 1.6.5 (Zeile X-A, Issue #552)

Stand 01.01.2027, `main` mit allen Zeilen der Wellen 40 bis 43 (Basis `7e65997`, Merge von PR #584). Die Handprüfungen mit echten Diensten macht Peter; sie stehen unten als nicht geprüft. Version, Tag und Release gehören nicht hierher, sondern zu R-A und ANH-MERGE.

## So wurde geprüft

Geprüft wurde der Stand, der in diesem PR liegt, auf einem Rechner mit PHP 8.4 (GD, ZIP, gettext/`msgfmt`, WP-CLI 3.0.1) und den Abhängigkeiten aus `composer install`.

- **Prüfbericht:** `bin/verify.sh` (Lint, Unit-Tests), vollständige Ausgabe im PR. Letzter Lauf: Lint ok, Unit-Tests ok, WP-Testsuite nicht gelaufen, weil `WP_TESTS_DIR` nicht gesetzt ist; die CI fährt sie am PR.
- **Übersetzungen:** `.pot` neu aus dem Quelltext erzeugt: 5.709 Texte (1.6: 5.317). Gegenüber 1.6 sind 308 Texte neu und 9 entfallen. Die 308 neuen Texte wurden von Hand ins Deutsche übersetzt („du“ für `de_DE`/`de_AT`, „Sie“ für `de_DE_formal`). Dazu kam die Liste der 556 Texte, die seit dem Release 1.5 neu sind und in den 22 maschinellen Sprachen fehlten (`.pot` von v1.5 gegen das jetzige); davon haben inzwischen alle 22 Sprachen den Nachrichtenteil und den Rest. Übersetzt wurde selbst, ohne bezahlten Dienst. Jede Sprache wurde einzeln mit `msgfmt -c` geprüft, danach committet und gepusht.
- **`.mo` und JSON:** alle 25 `.mo` mit GNU `msgfmt` über `bin/make-mo.sh` gebaut, alle 850 JSON-Dateien mit `wp i18n make-json` neu erzeugt.
- **Doku gegen den Code:** `docs/rest.md` wurde gegen die in `src/Rest/`, `src/Import/` und `src/Studio/` angemeldeten Wege abgeglichen; `readme.txt`, `docs/sprachen.md` und `docs/datenschutz.md` gegen die Zeilen der Wellen 40 bis 43.

**Nicht geprüft wurden echte Dienste.** Kein Aufruf ging an Anthropic, OpenAI, fal, ElevenLabs, Apify, einen Avatar-Dienst, eine Suche oder OpenHands; es entstanden keine Kosten.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| Lint (PHPCS) | grün, ohne Befund |
| Unit-Tests | grün: 596 Tests mit 107.356 Zusicherungen (Hauptsuite) und 1.834 Tests mit 17.397 Zusicherungen (Nachrichtenteil samt Übersetzungstests). Eine Warnung: `Undefined property: stdClass::$publisher_count` in `src/Newsdesk/Check/CounterResearch.php`, seit 1.5 unverändert |
| WP-Testsuite | hier nicht gelaufen (`WP_TESTS_DIR` nicht gesetzt); die CI fährt sie am PR. Was sie in der CI überspringt (kein FFmpeg, vor allem Video), bleibt wie in 1.6 |
| Übersetzungen: `.pot` 5.709 Texte, 25 Sprachen | Deutsch vollständig in allen drei Dateien: 5.709 von 5.709. Jede der 22 maschinellen Sprachen trägt den ganzen Nachrichtenteil samt allen neuen Texten und alle 556 Texte, die seit 1.5 außerhalb des Nachrichtenteils neu sind: je 2.382 von 5.709. Die 3.327 Texte, die älter als 1.6 sind, stehen dort englisch; die Zahl steht so in `readme.txt` |
| `.mo` und JSON | alle 25 `.mo` mit `msgfmt` gebaut, jede enthält alle Texte ihrer `.po`; 850 JSON-Dateien neu erzeugt |
| `docs/rest.md` gegen den Code | neue Wege eingetragen: `POST /bilder/import` samt `/zuordnen`, `/uebernehmen`, `/verwerfen`, `GET /sendungen/studios/flaechen`, `GET`/`POST /sendungen/{id}/schreiben`, `GET`/`POST /redaktion/mitarbeiter/{id}/schreiben` |
| `readme.txt` | Änderungsliste `= 1.6.5 =` eingetragen, ohne die Versionsnummer anzuheben (`Stable tag` bleibt 1.6); die Lücke bei den maschinellen Sprachen ist benannt |
| `docs/sprachen.md` | Zahlen und Lücke auf 1.6.5 nachgezogen (5.709 Texte, 1.826 je maschineller Sprache, 3.883 englisch) |
| `docs/datenschutz.md` | keine Änderung nötig: die Zeilen der Wellen 40 bis 43 bringen keinen neuen Dienst und keine neue Datenart. Grenzen der Gegenrecherche und Schreibmodell bleiben bei den vorhandenen Diensten |

## Was in 1.6.5 dazukam

Die Zeilen der Wellen 40 bis 43, wie sie in der Feinplanung 1.6.5 stehen, mit dem PR, der sie umgesetzt hat:

- **S-A** (#569, Teil 1 von #552): `composer i18n` baut die `.mo` mit GNU `msgfmt`; `MoFilesTest` meldet fehlende Texte — PR #571.
- **X-A** (#552, Teil 2): `.pot` neu, Deutsch vollständig, 22 maschinelle Sprachen mit allen neuen Texten, `.mo` und JSON neu, Doku und diese Abnahme — dieser PR.
- **#558**: Konnektor-Prüfung nennt Statuszahl und Worte des Servers, versucht es bei 429 und 5xx genau einmal erneut und beendet die Sitzung — PR #573.
- **I-A** (#570): gemeinsamer Bild-Import für Studio und Person, mehrere Bilder oder ZIP, Prüfung, Zuordnung über feste Dateinamen — PR #574.
- **F-A** (#562, Teil A): Flächen im Studiobild statt Auswahllisten — PR #572.
- **#563, Teil A**: Videowege je Redaktion, Vorgabe je Sendung folgt mit Teil B — PR #575.
- **A-A** (#559): Assistent „Studio erstellen“, von der Beschreibung bis zu allen Szenen — PR #579.
- **O-A** (#561, Punkte 2 und 3): Garderobe und Outfit-Assistent — PR #580.
- **I-B/I-C** (#560): „Anchor erstellen“ mit mehreren eigenen Bildern, Bildprüfung, „Was fehlt noch“, Probe im Studio — PR #581.
- **#564**: Schreibmodell je Redaktion und je Sendung — PR #582.
- **OH-A** (#557): drei feste Conversations je Sender — PR #578.
- **OH-B** (#557): Abschnitte einer Folge einzeln rendern und zusammensetzen — PR #583.
- **GR-A** (#576): Grenzen der Gegenrecherche einstellbar, der Hinweis verlinkt die sperrende Grenze — PR #584.
- Außerhalb der Zeilenliste: #556 Testregime — WP-Testsuite, PHPCS und Worker-Tests laufen parallel — PR #556.

**Unerprobt bleiben** die Abschnitte einer langen Folge mit einem echten Lauf, die Videowege einer Redaktion an einem echten Dienst, der Studio-Assistent und der Bild-Import mit einer bezahlten Bestellung oder einem echten ZIP, der Garderoben- und Outfit-Assistent und das Schreibmodell an einem echten Dienst. Alle sind in Oberfläche, Doku und Änderungsliste als ungeprüft gekennzeichnet.

## Nicht geprüft (nicht live)

- **Abschnitte einer Folge (OH-B, #583):** kein echter Lauf mit `anh-render job.json --part …` und `join`; nur gegen nachgestellte Antworten. Ob zwei Abschnitte aneinander liegen wie gedacht, ist offen.
- **Drei feste Conversations (OH-A, #578):** kein echter OpenHands-Lauf; Initialisieren, Stand und Aufräumen sind nur gegen nachgestellte Antworten geprüft.
- **Videowege je Redaktion (#563):** keine Folge über einen echten Weg erzeugt.
- **Grenzen der Gegenrecherche (GR-A, #576):** keine echte Suche; ob die Grenzen bei Yep und den anderen Diensten greifen, zeigt erst eine bezahlte Suche.
- **Schreibmodell je Redaktion und Sendung (#564):** keine Liste von Modellen von einem echten Dienst gelesen.
- **Konnektor-Prüfung (#558):** kein echter MCP-Server; die Fälle 429, 5xx, 404 und Protokollfehler sind nachgestellt.
- **Studio-Assistent (A-A, #559), Bild-Import (I-A, #570), „Anchor erstellen“ (I-B/I-C, #560), Garderobe und Outfit (O-A, #580):** keine bezahlte Bestellung, kein echtes ZIP. Die Prüfung der Bilder und die Zuordnung über Dateinamen sind nur mit Testdateien durchgespielt.
- **Oberfläche im Browser:** nicht durchgeklickt; die Testumgebung dieses PR hat keine Inhalte. Rechner und Handy, Safari, Polylang und WPML, Multisite und fremde Themes sind nicht geprüft.
- **Update von 1.6 auf 1.6.5:** nicht durchgespielt. Die Zeilen ändern Rollen, Tabellen und Optionen nicht, deshalb ist kein eigener Update-Test vorgesehen; ein Lauf mit einer gefüllten Installation bleibt offen.

## Von Hand zu prüfen (Peter)

Wo Kosten entstehen können, vorher die Tagesgrenze eintragen und die Datenbank sichern.

**Ohne Kosten**

1. #552: die Oberfläche auf Deutsch und in einer der 22 Sprachen ansehen; im Nachrichtenteil ist alles übersetzt, außerhalb steht Englisch.
2. #576: unter „Gegenrecherche“ Grenzen eintragen (leer oder 0 = keine Grenze), den Stand von heute ansehen und an einer Meldung den Hinweis prüfen, der die sperrende Grenze verlinkt.
3. #564: an einer Redaktion und an einer Sendung ein Schreibmodell wählen und wieder zurücknehmen.
4. #563: an einer Redaktion die Videowege wählen und an einer Sendung die Vorgabe ansehen.
5. #562: an einem Studio die Flächen im Bild verschieben und speichern; das gespeicherte Video bleibt wie vorher.
6. #559: den Assistenten „Studio erstellen“ bis zum Ende durchgehen, ohne zu bestellen.
7. #561: Garderobe und Outfit an einer Moderation durchspielen.
8. #560: „Anchor erstellen“ mit mehreren eigenen Bildern und mit einem ZIP öffnen, „Was fehlt noch“ und die Probe im Studio ansehen.
9. #570: den gemeinsamen Bild-Import mit mehreren Bildern und mit einem ZIP öffnen, Plätze zuordnen, prüfen und übernehmen.
10. #558: an einem Konnektor die Prüfung anstoßen; der Grund steht im Text, die Sitzung ist danach beendet.
11. #557: unter „OpenHands“ initialisieren, die drei Conversations und die Liste der letzten Aufträge ansehen.

**Mit Kosten; vorher Grenzen eintragen**

12. #557: eine lange Folge in Abschnitten rendern und zusammensetzen lassen.
13. #563: eine Folge über einen Weg erzeugen, den die Redaktion vorgibt.
14. #576: eine echte Suche und eine Gegenrecherche starten, bis eine Grenze greift.
15. #559 und #560: je eine Bestellung aus dem Assistenten, mit vorher genanntem Preis.
16. #564: mit dem gewählten Modell einen Sprechtext schreiben lassen.

**Aus früheren Versionen:** siehe [abnahme-1.6.md](abnahme-1.6.md).

## Bekannte Grenzen

- **Maschinelle Übersetzungen:** die 22 Sprachen außer Deutsch sind maschinell übersetzt und nicht von Muttersprachlern geprüft; die Sprachdateien sagen das selbst. Sie decken den Nachrichtenteil und alle seit 1.5 neuen Texte ab (je 2.382 von 5.709). Die 3.327 Texte, die älter als 1.6 sind (Einrichtung, Redaktionsoberfläche, Kosten), stehen dort noch englisch; die Zahl steht so in `readme.txt`. Übersetzt wurde selbst, ohne bezahlten Dienst und ohne lokales Übersetzungsmodell.
- **`.pot` neu erzeugt:** dadurch ändern sich alle `POT-Creation-Date`- und `PO-Revision-Date`-Köpfe, und `composer i18n` schreibt bei jedem Lauf den Zeitstempel in alle JSON-Dateien. Ein Lauf ohne Textänderung erzeugt deshalb einen großen Diff; das ist eine Beobachtung aus S-A, keine Änderung in diesem PR.
- **Drei feste Conversations:** „Check“, „Write“ und „Video“ sind fest. Szenen mit eigener Conversation sind nicht Teil von 1.6.5; die Stellen dafür sind vorbereitet.
- **Grenzen der Gegenrecherche** erscheinen nicht in der Redaktionskarte, nur der Hinweis auf die Grenze der Website (GR-A, #576).
- **Fremde Grenznamen:** die neuen Grenznamen der Gegenrecherche kommen aus PHP und sind übersetzt; die Beschreibung des GR-A-PR vergleicht sie mit der Redaktionsgrenze, bei der 0 „keine Suche“ heißt. Hier heißt 0 „keine Grenze“.
- **Aus früheren Versionen:** was in [abnahme-1.6.md](abnahme-1.6.md) unter „Offen“ steht und nicht als behoben gekennzeichnet ist, gilt weiter.

## Offen

- **Version:** `Stable tag`, Plugin-Kopf und `ANH_VERSION` stehen mit dem Versions-PR #587 (R-A) auf 1.6.5; Tag `v1.6.5` und Release legt `release.yml` beim Merge dieses PR an.
- **Issue #552** bleibt bis Peters Abnahme offen; dieser PR schließt es nicht (`Refs #552`).
- **Unerprobte Wege:** siehe oben; die Kennzeichnung entfällt erst nach dem jeweiligen Versuch.

## Nachtrag R-A: Version gesetzt (01.01.2027, PR #587)

- `1.6.5` an den vier Stellen: Plugin-Kopf, `ANH_VERSION`, `Stable tag` und der Changelog-Abschnitt `= 1.6.5 =`.
- `Project-Id-Version: Autonewshost 1.6.5` im `.pot` und in allen 25 `.po`; alle `.mo` mit GNU `msgfmt` über `bin/make-mo.sh` neu gebaut.
- Prüfbericht `bin/verify.sh`: Lint und Unit-Tests grün; die WP-Testsuite läuft in der CI, weil `WP_TESTS_DIR` lokal nicht gesetzt ist.
- Nicht geprüft: ein Update einer gefüllten Installation von 1.6 auf 1.6.5 (siehe „Bekannte Grenzen“) und alle echten Dienste.
- Die Veröffentlichung selbst (Tag `v1.6.5`, Release mit beiden ZIPs) macht der Merge dieses PR über `release.yml`, nicht der PR.
