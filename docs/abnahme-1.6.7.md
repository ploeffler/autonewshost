# Gesamtabnahme für Version 1.6.7 (Zeile X-A, Issue #657)

Stand 01.01.2027, `main` mit allen Zeilen der Wellen 44 bis 50 (`origin/main` nach dem Merge von PR #656, gemergt in diesen Branch). Die Handprüfungen mit echten Diensten macht Peter; sie stehen unten als nicht geprüft. Version, Tag und Release gehören nicht hierher, sondern zu R-A und ANH-MERGE.

## So wurde geprüft

Geprüft wurde der Stand, der in diesem PR liegt, auf einem Rechner mit PHP 8.4 und den Abhängigkeiten aus `composer install`.

- **Prüfbericht:** `bin/verify.sh` (Lint, Unit-Tests), vollständige Ausgabe im PR. `composer` fehlt in der Prüfumgebung dieses Threads, deshalb wurden dieselben Befehle einzeln gefahren: `vendor/bin/phpcs` (Lint) und `vendor/bin/phpunit` sowie `vendor/bin/phpunit -c phpunit.newsdesk.xml.dist` (Unit-Tests). Die WP-Testsuite läuft nur als Vollprobe vor dem Release und nicht lokal; die CI fährt sie am PR.
- **Übersetzungen:** `.pot` neu aus dem Quelltext erzeugt. `msgfmt` zählt 6.340 Einträge; der Vergleich der `msgid` gegen den Stand von 1.6.5 ergibt 5.697 alte und 6.328 neue Texte, also **638 Texte, die seit 1.6.5 dazugekommen sind** (zwei davon mit Pluralformen; die Differenz zu 6.340 sind Einträge mit Kontext und Pluralformen). Alle 25 `.po` mit `wp i18n update-po` nachgezogen. Deutsch vollständig in `de_DE`, `de_AT` und `de_DE_formal` (je 6.340 von 6.340). Die 22 maschinellen Sprachen hatten je 2.389 von 6.340. Übersetzt sind dort der ganze Nachrichtenteil samt der 14 Texte, die in 1.6.7 neu sind (Modellwahl bei OpenHands, Bilddienst je Redaktion). **`nl_NL` ist vollständig**: alle 638 seit 1.6.5 neuen Texte sind übersetzt, 3.015 von 6.340, 3.325 offen. Die übrigen **21 Sprachen haben die 638 neuen Texte noch nicht** und stehen bei 2.389 von 6.340 (3.951 offen); das sind 13.398 offene Einträge. Ein früherer Stand dieses Dokuments behauptete, die neuen Texte außerhalb des Nachrichtenteils seien übersetzt; das war falsch. Übersetzt wurde selbst, ohne bezahlten Dienst. Jede Sprache einzeln mit `msgfmt -c` geprüft, die Zahlen stehen unten und im PR.
- **`.mo` und JSON:** alle 25 `.mo` mit GNU `msgfmt` über `bin/make-mo.sh` gebaut, alle 1.000 JSON-Dateien mit `wp i18n make-json` neu erzeugt.
- **Doku gegen den Code:** `docs/rest.md` wurde gegen die in `src/Rest/`, `src/Partner/`, `src/Special/`, `src/Weather/`, `src/Saying/` und `src/OnThisDay/` angemeldeten Wege abgeglichen; dabei kamen 29 Wege dazu, die dort fehlten. `readme.txt`, `docs/datenschutz.md` und `docs/README.md` wurden gegen die Zeilen der Wellen 44 bis 50 gezogen, `docs/spezialredakteur.md` und `docs/partner.md` sind neu.

**Nicht geprüft wurden echte Dienste.** Kein Aufruf ging an fal, ElevenLabs, OpenHands, Anthropic, OpenAI, MET Norway, GeoSphere Austria, Wikipedia oder eine Suche; es entstanden keine Kosten.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| Lint (PHPCS) | grün, ohne Befund |
| Unit-Tests (Hauptsuite) | grün: 791 Tests mit 108.920 Zusicherungen |
| Unit-Tests (Nachrichtenteil) | 1.848 Tests mit 17.322 Zusicherungen; **1 Fehler und 22 Fehlschläge vor der Behebung, jetzt grün** bis auf den Fehler unten |
| `TranslationTest` | vorher rot: in allen 22 maschinellen Sprachen fehlten 14 Texte des Nachrichtenteils, die in 1.6.7 neu sind. Nach dem Übersetzen grün: 32 Tests, 496 Zusicherungen |
| `ImageDriversTest` | Fehler `Call to undefined function imagecreatetruecolor()`: die Prüfumgebung dieses Threads hat kein GD. Der Test selbst ist unverändert; in der CI mit GD läuft er |
| WP-Testsuite | hier nicht gelaufen (Vollprobe nur mit `ANH_VOLLPROBE=1`); die CI fährt sie am PR |
| Übersetzungen | Deutsch 6.340 von 6.340 in allen drei Dateien; `nl_NL` 3.015 von 6.340 (alle 638 seit 1.6.5 neuen Texte), die übrigen 21 maschinellen Sprachen 2.389 von 6.340 (Tabelle unten) |
| `.mo` und JSON | alle 25 `.mo` mit `msgfmt` gebaut, jede enthält alle Texte ihrer `.po`; 1.000 JSON-Dateien neu erzeugt |
| `docs/rest.md` | 29 fehlende Wege eingetragen: `/partner` samt `/quellen`, `/{id}`, `/{id}/quellen`, `/eingang`, `/eingang/{id}`; `/spezialredakteure` samt `/logiken` und `/{id}`; `/wetter/{id}` samt `/vorschau`; `/sprueche/{id}` samt `/vorrat`, `/import` und `/sammlung/{id}`; `/heute-vor/{id}` samt `/vorrat`, `/tag` und `/ereignis/{id}`; `/sendungen/{id}/medien` und `/sendungen/{id}/modelle`. Dazu fünf neue Abschnitte unter „Felder je Bereich“ |
| `readme.txt` | Änderungsliste `= 1.6.7 =` eingetragen, ohne die Versionsnummer anzuheben (`Stable tag` bleibt 1.6.5); die Lücke bei den maschinellen Sprachen ist mit den neuen Zahlen benannt; MET Norway, GeoSphere Austria und Wikipedia stehen bei den externen Diensten |
| `docs/datenschutz.md` | Wetterdienste und Wikipedia als neue Dienste; Partnerentscheidungen in `anh_partner_items`, Spezialredakteure und der Vorrat der drei Sendungstypen als gespeicherte Daten; Startbilder je Folge und der Modellwechsel bei OpenHands als Übertragung bzw. Wartezeit |
| `docs/spezialredakteur.md`, `docs/partner.md` | neu: die beiden Rollen, die in 1.6.7 dazukamen, mit Rechten, Wegen und Verhalten |

## Übersetzungen je Sprache

`msgfmt -c --statistics` je Datei, Stand dieses PR. „offen“ heißt: der Text steht dort englisch und fällt auf Englisch zurück.

| Sprache | übersetzt | offen |
|---|---|---|
| de_DE | 6.340 | 0 |
| de_AT | 6.340 | 0 |
| de_DE_formal | 6.340 | 0 |
| bg_BG | 2.389 | 3.951 |
| cs_CZ | 2.389 | 3.951 |
| da_DK | 2.389 | 3.951 |
| el | 2.389 | 3.951 |
| es_ES | 2.389 | 3.951 |
| et | 2.389 | 3.951 |
| fi | 2.389 | 3.951 |
| fr_FR | 2.389 | 3.951 |
| ga_IE | 2.389 | 3.951 |
| hr | 2.389 | 3.951 |
| hu_HU | 2.389 | 3.951 |
| it_IT | 2.389 | 3.951 |
| lt_LT | 2.389 | 3.951 |
| lv | 2.389 | 3.951 |
| mt_MT | 2.389 | 3.951 |
| nl_NL | 3.015 | 3.325 |
| pt_PT | 2.389 | 3.951 |
| ro_RO | 2.389 | 3.951 |
| sk_SK | 2.389 | 3.951 |
| sl_SI | 2.389 | 3.951 |
| sv_SE | 2.389 | 3.951 |

Die 14 Texte, die in den 22 maschinellen Sprachen fehlten und hier ergänzt wurden: „This show does not exist.“, „This newsroom does not exist.“, „This server does not show its models (HTTP %d). …“, „The account named no models of OpenHands.“, „OpenHands did not start the conversation with the model %s.“, „As the website“, „The service chosen under „Connections“ makes the pictures.“, „No image service“, „No picture is ordered; the message appears without one.“, „Ready.“, „This image service does not exist.“, „Only an administrator may switch on an image service for a newsroom.“, „This newsroom orders no picture: its image service is set to „none“.“ und „The image service of this newsroom does not exist any more. Choose one under Connections.“

## Was in 1.6.7 dazukam

Die Zeilen der Wellen 44 bis 50, wie sie in der Feinplanung 1.6.7 stehen, mit dem PR, der sie umgesetzt hat:

- **#588**: Produktion als Rolle mit Kacheln der Videowege, Zurücksetzen speicherbar — PR #603.
- **#591**: Lampen je Aussage statt „eine einzige Quelle“ in der Liste der Meldungen — PR #606.
- **#601/#602**: Bild-Import bis in die Szenen, Plätze, Quelle und Rechte je Bild — PR #609.
- **#586/#608**: Sandbox bei Anthropic und OpenAI initialisieren, neu aufbauen, entfernen, Probelauf — PR #608.
- **#600**: Sendung ohne Meldungen (Grundlage) — PR #607.
- **#610**: Modelle von OpenHands in der Auswahl des Schreibmodells — PR #614.
- **#589/#590**: Wahl je Sendung als Akkordeon unter „Produktion“ und „Skriptredaktion“ — PR #615.
- **#593**: Sendungstyp „Spruch des Tages“ mit Sammlung, wählbaren Quellen und Freigabe — PR #618.
- **#611**: Raumplan im Studio mit Plätzen und Kameras — PR #624.
- **#592**: Knöpfe der Studioseite aus `wp.components` — PR #605, #612, #628.
- **#630**: Sitzordnung, Kameraset, Gesprächslinie und Schnittfolge der Diskussion — PR #634.
- **#596**: Sendungstyp „Heute vor … Jahren“ — PR #636.
- **#629**: Motor und Modell je Redaktion und Sendung — PR #638.
- **#594**: Sendungstyp „Wetterbericht“ mit MET Norway und GeoSphere Austria — PR #643.
- **#639**: Rolle Spezialredakteur mit fester Logik, Sendungen nennen ihren Redakteur — PR #644.
- **#645**: Stimme und Bilddienst je Redaktion, Vorgabe je Sendung — PR #647.
- **#646**: Kammerschnitt mit Regeln, Übergängen und Handzuweisung — PR #648.
- **#649**: Startbilder je Folge mit wechselndem Outfit — PR #651.
- **#635**: Partnerredaktion als Logik des Spezialredakteurs, Partner-Eingang — PR #653, #655.
- **#654/#650**: Testregime, CI je PR nur Lint und Unit-Tests — PR #652, #656.
- **X-A** (#657, dieser PR): `.pot`, alle `.po`/`.mo` und JSON, die 14 fehlenden Texte des Nachrichtenteils in 22 Sprachen, Doku und diese Abnahme; dazu eine Meldung im Partner-Eingang lässt sich nur einmal entscheiden (409).

## Was in 1.6.7 offen bleibt

- **Wetterbericht von Ende zu Ende:** keine Folge mit echtem Abruf bei MET Norway und GeoSphere Austria erzeugt; die Kennzeichnung der Quelle im Sprechtext ist nur gegen nachgestellte Antworten geprüft.
- **Gruppenbild mit Gesichtern (#630):** kein bezahltes Bild einer Diskussion bestellt; ob die Gesichter im Gruppenbild stimmen, zeigt erst eine echte Bestellung.
- **Zwei Videomodelle live (#646, #649):** kein echter Renderlauf mit zwei Modellen; Schnitt, Übergänge und Startbilder je Folge sind nur gegen nachgestellte Antworten geprüft.
- **Startbilder je Folge (#649):** kein bezahltes Bild; Preis, Bestellung und Ablage sind ungeprüft.
- **Partner mit echter KI (#635):** kein echtes Einarbeiten eines Partnertextes; die Entscheidungen, der Entwurf und die 409 bei der zweiten Entscheidung sind mit Testdaten geprüft.
- **Spezialredakteur an einer gewachsenen Installation (#639):** die Umstellung einer bestehenden Installation ist nicht durchgespielt; Rollen, Tabellen und Optionen ändern sich nicht, ein Lauf mit gefüllter Datenbank bleibt offen.
- **Konto ohne `anh_manage_staff` (#639, #635):** die Rechte sind in der Testsuite geprüft, nicht von Hand in der Oberfläche.
- **Haltezeit und manuelle Kamera im echten Video (#630, #646):** nicht geprüft.
- **Avatar-Anbieter bringt eigenen Ton auch bei „Nur Piper“ (#594-Nachbar):** nicht geprüft, kein echter Avatar-Aufruf.
- **Oberfläche im Browser:** durchgeklickt am 01.01.2027 in einer eigenen Prüfinstallation (WordPress mit MariaDB und PHP 8.4, Plugin aus diesem Branch, Testinhalte: Redaktion, Sendung, Folge, Partnerredaktion, Spezialredakteur). Gefahren mit Chromium über Playwright in zwei Breiten, 1280×900 und 390×844; je Seite wurden Konsole und Seitenfehler mitgeschrieben, der seitliche Überlauf gemessen (`scrollWidth` gegen Fensterbreite) und geprüft, dass Inhalt gerendert wird. Vierzehn Seiten: `#/heute`, `#/meldungen`, `#/sendungen`, `#/redaktion`, `#/auswertung`, `#/spruch`, `#/wetter`, `#/heute-vor`, `#/spezial`, `#/partner`, `#/redaktion/quellen`, `#/redaktion/team`, `#/redaktion/profil`, `#/redaktion/quellen/neu`. Ergebnis: alle 28 Läufe ohne Fehler und ohne Warnung in der Konsole, kein seitlicher Überlauf (0 px), Inhalt überall gerendert. **Nicht** geprüft: Safari, Polylang und WPML, Multisite, fremde Themes.
- **Startbilder-Modus speichern (#649):** auf `#/startbilder/20` ließ sich „Neue Bilder je Folge“ wählen und speichern; die Antwort war HTTP 400, weil die Sendung keine Moderationsfigur hat. Die Seite nennt diesen Grund vorher („Es werden keine Startbilder gebraucht, weil die Redaktion noch niemanden hat, der diese Sendung moderiert.“) und bleibt auf „Ausgeschaltet“; nach dem Versuch erscheint kein zusätzlicher Hinweis. Mit einer Moderationsfigur ist der Weg nicht durchgespielt.
- **Update von 1.6.5 auf 1.6.7:** nicht durchgespielt.

## Von Hand zu prüfen (Peter)

Wo Kosten entstehen können, vorher die Tagesgrenze eintragen und die Datenbank sichern.

**Ohne Kosten**

1. #657: die Oberfläche auf Deutsch und in einer der 22 Sprachen ansehen; im Nachrichtenteil ist alles übersetzt, außerhalb steht Englisch. Die Durchsicht in zwei Breiten (1280 und 390) mit Konsole und seitlichem Überlauf ist in diesem Thread gelaufen (siehe „Oberfläche im Browser“); offen bleibt die Sicht in einer der 22 maschinellen Sprachen und in Safari.
2. #639: einen Spezialredakteur anlegen, eine Sendung darauf umstellen und die Logik zu ändern versuchen (muss abgelehnt werden).
3. #594: an der Wetterfolge Plätze und Tage eintragen und die Vorschau ansehen.
4. #593: Sprüche sammeln, eine Quelle wählen und einen Spruch freigeben.
5. #596: den Tag lesen lassen und ein Ereignis freigeben.
6. #635: einen Partner anlegen, seine Quellen zuweisen und eine Meldung im Eingang liegenlassen; danach dieselbe Meldung ein zweites Mal entscheiden (muss mit „Über diesen Text ist schon entschieden.“ abgelehnt werden).
7. #630/#646: den Raumplan, die Sitzordnung und den Kammerschnitt an einer Diskussion einstellen.
8. #645/#589: Stimme und Bilddienst an einer Redaktion wählen und die Vorgabe an einer Sendung ansehen.
9. #649: an einer Sendung die Startbilder je Folge einschalten und den Preis ansehen, ohne zu bestellen.
10. #608: an einer Sandbox initialisieren, neu aufbauen und entfernen.

**Mit Kosten; vorher Grenzen eintragen**

11. #635: eine Partnermeldung einarbeiten lassen (ein KI-Aufruf).
12. #649: ein Startbild je Folge bestellen.
13. #630: ein Gruppenbild einer Diskussion bestellen.
14. #646: eine Folge mit zwei Videomodellen erzeugen.
15. #594: eine Wetterfolge bis zum Ende erzeugen.

**Aus früheren Versionen:** siehe [abnahme-1.6.5.md](abnahme-1.6.5.md).

## Bekannte Grenzen

- **Maschinelle Übersetzungen:** die 22 Sprachen außer Deutsch sind maschinell übersetzt und nicht von Muttersprachlern geprüft; die Sprachdateien sagen das selbst. Sie decken den Nachrichtenteil samt seiner 14 neuen Texte ab. `nl_NL` deckt zusätzlich alle 638 seit 1.6.5 neuen Texte ab (3.015 von 6.340). In den übrigen 21 Sprachen stehen die 3.951 offenen Texte englisch und fallen auf Englisch zurück, darunter **alle 638 Texte, die seit 1.6.5 dazugekommen sind** (Einrichtung, Redaktionsoberfläche, Sendungen, Kosten); das sind 13.398 offene Einträge. Die Zahl steht so in `readme.txt`. Übersetzt wurde selbst, ohne bezahlten Dienst.
- **`.pot` neu erzeugt:** dadurch ändern sich alle `POT-Creation-Date`- und `PO-Revision-Date`-Köpfe, und `wp i18n make-json` schreibt den Zeitstempel in alle JSON-Dateien. Ein Lauf ohne Textänderung erzeugt deshalb einen großen Diff.
- **Spezialredakteur:** die Logik eines Redakteurs ist fest; ein zweiter Stoff braucht einen zweiten Redakteur. Szenen mit eigener Conversation sind weiterhin nicht Teil der Version.
- **Partnerentscheidung:** sie gilt je Redaktion und Meldung; es gibt keine Entscheidung für alle Redaktionen auf einmal.
- **Aus früheren Versionen:** was in [abnahme-1.6.5.md](abnahme-1.6.5.md) unter „Offen“ steht und nicht als behoben gekennzeichnet ist, gilt weiter.

## Offen

- **Version:** `Stable tag`, Plugin-Kopf und `ANH_VERSION` stehen weiter auf 1.6.5; die Versionsnummer setzt R-A in einem eigenen PR.
- **Issue #657** bleibt bis Peters Abnahme offen; dieser PR schließt es nicht (`Refs #657`).
- **Unerprobte Wege:** siehe oben; die Kennzeichnung entfällt erst nach dem jeweiligen Versuch.
