# Gesamtabnahme für Version 1.5 (Zeile X-A)

Stand 31.12.2026, `main` mit allen Zeilen der Wellen 26 bis 29 (Basis `62caae6`). Die Handprüfungen mit echten Diensten macht Peter mit dem Release; sie stehen unten als nicht geprüft. Version, Tag und Release gehören nicht hierher, sondern zu R-A.

## So wurde geprüft

Geprüft wurde der Stand, der in diesem PR liegt, auf einem Rechner mit PHP 8.4, MariaDB 11.8 und FFmpeg; die WP-Testsuite lief gegen WordPress 7.2 (Testbibliothek in `/tmp`).

- **Prüfbericht:** `bin/verify.sh` mit gesetzter `WP_TESTS_DIR` (Lint, Unit-Tests, WP-Testsuite). Die vollständige Ausgabe steht im PR.
- **Übersetzungen:** `.pot` neu aus dem Quelltext erzeugt, alle 25 Sprachen nachgezogen, `.mo` und die 750 JSON-Dateien der Skripte neu gebaut; die Übersetzungstests der Unit-Suite prüfen Vollständigkeit und Kopfzeilen.
- **Doku gegen den Code:** `docs/rest.md` wurde gegen die in `src/Rest/` angemeldeten Wege abgeglichen, `docs/datenschutz.md` und `readme.txt` gegen die neuen Wege und Dienste der Wellen 26 bis 29.

**Nicht geprüft wurden echte Dienste.** Kein Aufruf ging an fal, an eine Suche, an einen Avatar-Dienst, an Telegram, an OpenHands oder an ein Newsletter-Plugin; es entstanden keine Kosten. Docker-Images gibt es in 1.5 nicht (Entscheidung Peter, 30.12.2026), also auch keinen Durchlauf des Stapels.

## Ergebnisse

| Prüfung | Ergebnis |
|---|---|
| Lint (PHPCS) | siehe Prüfbericht im PR |
| Unit-Tests | siehe Prüfbericht im PR |
| WP-Testsuite (WordPress 7.2, mit FFmpeg) | siehe Prüfbericht im PR |
| Übersetzungen: `.pot` 5.035 Einträge, 25 Sprachen, 750 JSON-Dateien | Deutsch vollständig; die 22 maschinellen Sprachen mit allen Texten des Nachrichtenteils und allen neuen Texten, der Rest fällt auf Englisch zurück |
| `docs/rest.md` gegen `src/Rest/` | alle in 1.5 neuen Wege eingetragen: Gegenrecherche, Clip einer Meldung, Newsletter, Szene und Startbild aus einem vorhandenen Bild, öffentliche Dateien eines Clips |
| `readme.txt` und `docs/datenschutz.md` | neue Dienste und Datenflüsse eingetragen: Newsletter-Plugins, Clips an den Kanälen, Gegenrecherche, vorhandene Bilder und Haltung aus einem Bild bei fal, fal über MCP |

## Was in 1.5 dazukam

Die Zeilen der Wellen 26 bis 29, wie sie in der Feinplanung 1.5 stehen:

- **B-A** (#436): OpenAI-Bilder auf `gpt-image-2.5-flare`, einmalige Umstellung von `gpt-image-1`, Statusprüfung nennt ein abgeschaltetes Modell.
- **N-A** (#446): Sendername statt „autonewshost“ links oben in `/redaktion/`.
- **W-A** (#448): „Vom Webauftritt übernehmen“ zeigt nur Felder, die für die gewählte Redaktion gelten.
- **F-A, F-B, F-C** (#434): fal über MCP – Bibliothek, Personen, Studios und Szenen; Videos, Ton und Bilder; der Konnektor fal für jeden KI-Anbieter, voreingestellt nur Nachschlagen.
- **D-A, D-B** (#451): Gegenrecherche mit Suche je Meldung, Primärquelle als zweitem Schritt, Domains je Redaktion, Tagesgrenzen, Rolle „Deep-Search“, zwei Schaltern und „Gegenrecherche starten“ an der Meldung.
- **C-A, C-B** (#425): Clip an einer Meldung – Sprechtext, Preis, Bestellung, Freigabe, Beitrag und Kanäle.
- **L-A, L-B** (#326): Newsletter als Wochenrückblick mit Freigabe, Seite und Feed, Übergabe an MailPoet, Newsletter oder FluentCRM.
- **P-A, P-B** (#460): Haltung je Sendung und je Bild, Raumbild, Startbild und Studioszene aus einem vorhandenen Bild, Haltung aus einem Bild.

## Nachtrag R-A: Update von 1.4 und Oberfläche im Browser

31.12.2026, in einer lokalen Testinstallation (WordPress 7.2, PHP 8.3, MariaDB, deutsch), im Netz abgeschottet: fal, Suche, KI, GitHub und Kanäle waren nachgestellt, Mails wurden abgefangen. Die Newsletter-Plugins waren die echten kostenlosen Fassungen (Newsletter 9.6.2, FluentCRM 3.3.7, MailPoet 5.48.0).

| Prüfung | Ergebnis |
|---|---|
| Update vom veröffentlichten 1.4 über den Updater des Plugins | 1.5 wird angeboten und installiert; danach laufen die Zeitaufgaben, Sendungen, Studio, Personen und Verbindungen sind da, keine PHP-Fehler aus dem Plugin beim Update |
| Rechte vor und nach dem Update (24 Personen, je Redaktion) | gleich bis auf die neuen Rechte `anh_counter_research` und `anh_manage_newsletter` |
| Gegenrecherche | Schalter, Rückfrage, Start von Hand, gefundener Bericht an der Meldung |
| Clip einer Meldung | Sprechtext, Freigabe mit Rückfrage, Video im Beitrag, Zurückziehen angeboten; das fertige Video war eingesetzt, nicht bestellt |
| Newsletter | Plugin-Wahl für alle drei, Ausgabe freigeben, Seite und Feed, Übergabe an FluentCRM mit Liste und Vermerk an der Ausgabe |
| Vorhandene Bilder und Pose | Szene aus der Mediathek übernommen, Startbild aus der Mediathek gewählt, Pose „Aus einem Bild“ |
| Rechner (1280) und Handy (390) | keine Skriptfehler und kein seitlicher Überlauf auf den Seiten des Durchgangs |

**Gefunden und behoben:** Meldungen ohne veröffentlichten Beitrag zeigten im Abschnitt „Clip zu dieser Meldung“ die Fehlermeldung „Nicht gefunden.“. Der Abschnitt erscheint jetzt nur noch bei Meldungen mit veröffentlichtem Beitrag.

**Gefunden, offen (nur Optik):** Auf der Seite eines Startbilds ist die Auswahl vorhandener Bilder ungestaltet (Aufzählungspunkt, grauer Standardknopf).

Screenshots liegen in den Projektdateien unter `anh/r-a-1.5/`.

## Nicht geprüft (nicht live)

- **fal über MCP:** keine echte Bibliothek, kein echtes Bild, kein Ton und kein Video. Die Grenzen vor jedem Auftrag, das Verhalten bei Zeitüberschreitung und die Umstellung laufender Aufträge beim Update sind nur gegen nachgestellte Antworten geprüft.
- **Gegenrecherche:** keine echte Suche, keine echten Artikeltexte, damit auch keine Messung, wie oft ein zweites Medium gefunden wird.
- **Clip:** kein echter Avatar-Auftrag, keine echte Veröffentlichung auf einem Kanal.
- **Newsletter:** die Übergabe an MailPoet, Newsletter und FluentCRM wurde laut PR #489 (Zeile L-B) in einer Testinstallation mit den echten kostenlosen Plugins geprüft, nicht nur gegen nachgestellte Antworten. Offen bleibt: keine Prüfung auf Peters Installation und keine Mail an fremde Adressen.
- **Startbilder und Szenen aus vorhandenen Bildern:** kein echter Auftrag bei fal, auch nicht mit einer Haltung aus einem Bild; ob das Modell die zusätzliche Vorlage annimmt und was sie kostet, ist offen.
- **Oberfläche im Browser:** von X-A nicht durchgeklickt; nachgeholt von R-A, siehe [unten](#nachtrag-r-a-update-von-14-und-oberfläche-im-browser).
- **Safari, Polylang und WPML, Multisite, andere Themes:** nicht geprüft; PHP 8.1 und WordPress 6.5 laufen in der CI.

## Von Hand zu prüfen (Peter)

Diese Liste ist keine Bedingung für das Release (Peter, 31.12.2026: „für prüfugen nicht warten“). Vorher die Datenbank sichern. Wo Kosten entstehen können, vorher die Tagesgrenze eintragen.

**Ohne Kosten**

1. #446: `/redaktion/` öffnen – links oben steht der Sendername.
2. #448: „Vom Webauftritt übernehmen“ mit zwei Redaktionen – nur passende Felder.
3. #460: an einer Sendung Haltung und Raum wählen, ein vorhandenes Startbild nehmen und übernehmen; danach prüfen, dass das alte Bild noch da ist.
4. #451: die Schalter der Gegenrecherche und die Rolle „Deep-Search“ in einer Redaktion ansehen; ohne Verbindung nennt die Seite den Grund.
5. #326: eine Ausgabe erzeugen lassen, lesen, freigeben und die Seite und den Feed öffnen.
6. #434: die fal-Verbindung prüfen und die Bibliothek ansehen; der Konnektor steht voreingestellt nur auf Nachschlagen.

**Mit Kosten; vorher Grenzen eintragen**

7. #451: eine echte Gegenrecherche an einer Meldung starten.
8. #425: einen Clip bestellen, Sprechtext ändern, freigeben und auf einem Kanal veröffentlichen.
9. #460: ein Startbild mit einer Haltung aus einem Bild bestellen.
10. #434: ein Video oder ein Bild über MCP bestellen.
11. #436: ein Bild mit dem Standardmodell bestellen.

**Aus früheren Versionen:** siehe [abnahme-1.4.md](abnahme-1.4.md).

## Offen

- **Maschinelle Übersetzungen:** die 22 Sprachen außer Deutsch sind maschinell übersetzt und nicht von Muttersprachlern geprüft; die Sprachdateien sagen das selbst.
- **Version:** R-A setzt `Stable tag`, Plugin-Kopf und `ANH_VERSION` mit dem Versions-PR auf 1.5.
- **Haltung aus einem Bild:** ob das Modell die zusätzliche Vorlage annimmt und was sie kostet, ist nicht nachgeprüft (siehe oben).
- **Aus früheren Versionen:** was in [abnahme-1.4.md](abnahme-1.4.md) unter „Offen“ steht und nicht als behoben gekennzeichnet ist, gilt weiter.
