# Feinplanung 1.1

Stand 28.12.2026. Umsetzungsvorlage zu [`planaenderung-1.1.md`](planaenderung-1.1.md), Abschnitt 8. Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md) (Pfade relativ zu `plugin/autonewshost/`, Sicherheit, Tests, Größen), außer dort, wo Factchecker als Voraussetzung genannt ist. Namen und Schnittstellen sind Vorschläge; der Code-Thread gleicht sie mit dem Ist-Stand ab und nennt Abweichungen im Issue.

Welle 8 ist zugeschnitten (#233, #234). Die Wellen 9 bis 11 sind vorab feingeplant, gelesen am Stand von PR #235 (`73dd59e`, W8-A, noch nicht gemergt). W8-B ist noch nicht gebaut. Vor dem Start jeder Welle gleicht die Planung deren Zeilen mit dem gemergten Stand ab. Issues entstehen je Welle nach diesem Abgleich und Peters Freigabe der Welle.

**Merge:** Bis Version 1.1 gilt eine Dauerfreigabe: ANH-MERGE mergt grüne PRs ohne Einzelfreigabe (Entscheidung Peter, 28.12.2026). Tags, Releases, Veröffentlichen und Löschen brauchen weiter Peters Freigabe je Schritt. Bedingungen: [Arbeitsregeln](../arbeitsregeln.md), Abschnitt 6.

## Übersicht

| Welle | Zeilen | Größen | Ablauf | Start, wenn |
|---|---|---|---|---|
| 8 | W8-A, W8-B | L, M | nacheinander | Plan gemergt |
| 9 | W9-A bis W9-E | M, M, L, L, M | parallel, Merge in der Reihenfolge B, C, A, D, E | Welle 8 gemergt |
| 10 | W10-A bis W10-E | L, L, L, M, M | parallel | Welle 9 gemergt |
| 10, Nachtrag | W10-F bis W10-K | M, L, L, M, S, M | F, H, J sofort; I nach PR #257; G nach F; K nach J | je Zeile, siehe dort |
| 11 | W11-A bis W11-D | M, L, M, M | A und B parallel, dann C, dann D | W11-A nach dem Nachtrag, W11-B schon nach PR #257 |

## Regeln, die für die Wellen 9 bis 11 zusätzlich gelten

- **Übersetzungen:** Keine Zeile der Wellen 9 und 10 ändert `languages/`, sonst kollidieren alle parallelen PRs. Neue Texte sind englisch und über die Textdomain übersetzbar; W11-C übersetzt gesammelt. Bis dahin ist Neues auf der deutschen Oberfläche englisch.
- **Umstieg ohne Ausfall:** Der GitHub-Updater bringt bestehende 1.0.0-Seiten auf 1.1, auf denen Factchecker noch läuft. Solange Factchecker aktiv ist, muss dort alles weiter wie in 1.0.0 laufen. Erst nach Übernahme und Deaktivieren arbeitet der eigene Nachrichtenteil.
- **Regeldateien** (`START.md`, `AGENTS.md`, `CLAUDE.md`, `docs/guide/arbeitsregeln.md`) nennen Factchecker noch als Voraussetzung. Eigner ist W11-C.

## Welle 8: Nachrichtenteil in ANH (nacheinander)

### W8-A Factchecker-Code kopieren und lauffähig machen
L · Abhängig: Plan gemergt · Quelle: `ploeffler/factchecker`, `plugin/cross-source-fact-check/`, Stand `3af440b` (2.2.2) oder neuer; der verwendete Commit steht im PR

Dateien: neu `src/Newsdesk/`, `assets/newsdesk/`, `data/feeds/`, `tests/unit/Newsdesk/`; geändert `autonewshost.php`, `src/Plugin.php`, `uninstall.php`, `phpcs.xml.dist`, `languages/`

- **Ziel:** Der Nachrichtenteil läuft in ANH, ohne dass Factchecker installiert ist. Verhalten wie in Factchecker, noch kein Umbau.
- **Kopie per Skript, nicht von Hand:** Ein Skript unter `bin/` kopiert und benennt um, damit die Kopie nachvollziehbar und bei Bedarf wiederholbar ist. Handänderungen kommen in getrennte Commits. Nicht kopiert wird nur `src/Update/`.
- **Umbenennungen:**

| Factchecker | ANH |
|---|---|
| Namensraum `Factchecker\` | `Autonewshost\Newsdesk\` |
| Tabellen `fc_*` | `anh_nd_*` |
| Optionen, Transients, Cron-Hooks `factchecker_*` | `anh_nd_*` |
| Aktionen und Filter `factchecker_*` | `anh_nd_*` |
| Beitrags- und Begriffsfelder `_fc_*`, `fc_*` | `_anh_nd_*`, `anh_nd_*` |
| Post-Type `fc_source`, Taxonomien `fc_folder`, `fc_source`, `fc_focus` | `anh_source`, `anh_folder`, `anh_source_tag`, `anh_focus`; öffentliche URL-Bestandteile bleiben gleich |
| Konstanten `FACTCHECKER_*` | `ANH_ND_*`; `FACTCHECKER_VERSION` darf ANH **nie** setzen, sonst gilt Factchecker als aktiv |
| REST-Namensraum | eigener Pfad `newsdesk` unter `autonewshost/v1` |
| Textdomain `cross-source-fact-check` | `autonewshost`, vorhandene Übersetzungen zusammenführen |

- **Unverändert bleiben** die Namen der Shortcodes und Blöcke, zum Beispiel `factchecker_breaking`, und deren CSS-Klassen. Bestehende Seiten verwenden sie.
- **Start:** `Newsdesk\Module::register()` startet nur, wenn Factchecker nicht aktiv ist, unabhängig von der Voraussetzungsprüfung für Sendungen. Diese bleibt bis W9-B bestehen. Ist Factchecker aktiv, legt der Nachrichtenteil keine Tabellen an, plant keine Läufe und registriert weder Shortcodes noch Blöcke.
- **Admin-Seiten** werden vorübergehend mitkopiert und hängen unter dem Menü von ANH.
- **Deinstallieren:** wie bisher in ANH, Daten werden nur mit gesetzter Option entfernt. Nie `fc_*` oder `factchecker_*` löschen.
- **Nicht tun:** Daten übernehmen (W9-A), Adapter umstellen (W9-B), Verbindungen zusammenlegen (W9-C), Oberfläche ändern, `ploeffler/factchecker` ändern.
- **Abnahme:**
  - Ohne Factchecker: Aktivieren, Quelle anlegen, Lauf mit festen Testdaten und Test-KI ergibt Meldung mit Bewertung und Beitrag.
  - Mit aktivem Factchecker: ANH verhält sich wie 1.0.0, es gibt keine `anh_nd_*`-Tabellen und keine doppelten Läufe (Test).
  - Suche nach `fc_` und `factchecker` in `src/Newsdesk/` findet nur die Einträge einer im PR begründeten Ausnahmeliste.
  - Übernommene Unit-Tests und die Prüfsammlung `tests/faktencheck` laufen in ANH; weggelassene Tests sind einzeln begründet.
  - Einstellungen bleiben bei der Installation leer: keine KI ohne gesetztes Limit.
  - `bin/verify.sh` grün.

### W8-B Quellen je Redaktion
M · Abhängig: W8-A · Dateien: `src/Newsdesk/Sources/`, `src/Newsdesk/Data/`, `src/Source/Event.php`, `src/Source/Filter.php`, `src/Selection/`, `src/Newsroom/`, Tests dazu

- **Ziel:** Jeder Feed gehört genau einer Redaktion, und eine Redaktion bekommt nur Meldungen, über die mindestens eine ihrer Quellen berichtet.
- **Eindeutigkeit in der Datenbank:** Tabelle `anh_nd_feeds` mit Quelle, Redaktion und eindeutigem Schlüssel aus der normalisierten Adresse. Eine Prüfung nur im Formular reicht nicht, weil Import und gleichzeitige Anfragen sie umgehen.
- **Normalisieren:** `http`/`https`, `www.`, Groß- und Kleinschreibung des Hosts und Schrägstrich am Ende gelten als gleich. Pfad und Abfrageteil bleiben unterscheidend.
- **Pflichtzuordnung:** Anlegen ohne Redaktion ist nicht möglich. Gibt es nur eine Redaktion, wird sie ohne Rückfrage gesetzt. Import und Quellenpakete verlangen eine Redaktion für den ganzen Vorgang.
- **Doppelte Adresse:** Fehlermeldung mit dem Namen der Redaktion, die den Feed hat. Beim Import wird die Zeile übersprungen und im Bericht genannt.
- **Verschieben** in eine andere Redaktion, einzeln und als Sammelaktion nach Ordner, Land oder Ressort. Rechte: beide Redaktionen.
- **Redaktion löschen:** Quellen gehen nach Bestätigung an die Standardredaktion „Allgemein“, die selbst nicht gelöscht werden kann.
- **Meldungen:** `Event` bekommt die Liste der beteiligten Redaktionen, abgeleitet aus den Quellen seiner Artikel, nicht gespeichert. `Filter` bekommt `newsroom`. Die Auswahl filtert zuerst danach, dann nach Ressort. Liefert ein Adapter keine Angabe (Factchecker 2.x), gilt das bisherige Verhalten.
- **Prüfung bleibt übergreifend:** Zusammenfassen und Bewerten nutzen weiter alle Quellen. Eine gemeinsame Meldung hat einen Beitrag und wird einmal geprüft.
- **Nicht tun:** Ordner aus der Oberfläche entfernen (W10-C), Frontend, Datenübernahme (W9-A).
- **Abnahme:**
  - Zwei gleichzeitige Anlagen derselben Adresse ergeben genau eine Quelle.
  - Eine Meldung aus Quellen zweier Redaktionen erscheint in beiden, mit einem Beitrag und einem Prüfvorgang.
  - Eine Meldung ohne Quelle der Redaktion kommt nicht in deren Folge, zählt aber fremde Quellen als Beleg.
  - Nach dem Verschieben einer Quelle folgt die Auswahl der neuen Zuordnung.
  - `bin/verify.sh` grün.

## Welle 9: Umstieg, Anbindung, Unterbau des Frontends (parallel)

Gemeinsame Dateien: `autonewshost.php` und `src/Plugin.php` gehören W9-B. W9-B trägt die neuen Module `Rest\Module` und `Redaktion\Module` in die vorhandene `class_exists`-Liste ein, damit W9-D und W9-E die Datei nicht anfassen. Das Tabellenschema des Nachrichtenteils gehört W9-A; keine andere Zeile legt Tabellen an.

### W9-A Daten aus Factchecker übernehmen
M · Abhängig: W8-B · Dateien: `src/Migration/`, `src/Newsdesk/Module.php`, `src/Maintenance/`, Tests dazu

- **Ziel:** Eine bestehende Seite behält nach dem Umstieg Quellen, Meldungen, Verbindungen, Schwerpunkte, Beiträge und Einstellungen.
- **Ablauf:** Seite „Migration“ mit Trockenlauf (Zahlen je Art) und Übernahme in Schritten, die nach einem Abbruch weiterlaufen. Kopiert wird, nichts wird gelöscht oder überschrieben; ein zweiter Lauf ergänzt nur Fehlendes.
- **Umfang:**
  - 13 Tabellen `fc_*` nach `anh_nd_*` mit gleichen Ids, damit Folgen und Protokolle ihre Meldungen behalten.
  - Optionen `factchecker_*` nach `anh_nd_*`, Verbindungen und OAuth über die Repository-Klassen.
  - Quellen (`fc_source` nach `anh_source`) und Ordner, alle zunächst in die Redaktion „Allgemein“. Doppelte Adressen werden übersprungen und im Bericht genannt.
  - Beitragsfelder `_fc_*` nach `_anh_nd_*`, Begriffe und Zuordnungen der Taxonomien `fc_focus`, `fc_source` (nach `anh_source_tag`), `fc_rating`, `fc_region`.
  - Widgets und Theme-Einstellungen mit umbenannten Kennungen (Merge-Risiko in PR #235).
- **Bericht „von Hand zu erledigen“:** neue Adresse des externen Cron-Aufrufs, Anzeige-Instanzen neu koppeln (REST-Pfad heißt anders), OAuth-Anmeldungen, die wegen der neuen Rücksprungadresse neu nötig sind.
- **Sicherung:** Export und Import in `src/Maintenance/` umfassen auch Quellen mit Redaktion, Schwerpunkte und Einstellungen des Nachrichtenteils, keine Schlüssel.
- **Schutz:** Solange Factchecker aktiv ist, startet der Nachrichtenteil nicht; der Hinweis führt zur Übernahme. Die Übernahme legt die Tabellen auch in diesem Zustand an. Erst nach vollständigem Lauf sagt die Seite, dass Factchecker deaktiviert und gelöscht werden darf.
- **Nicht tun:** Factchecker deaktivieren oder dessen Daten ändern.
- **Abnahme:**
  - Testbestand aus Factchecker 2.2.2: Zahlen vorher und nachher gleich, zweiter Lauf ändert nichts.
  - Danach Factchecker löschen (mit dessen `uninstall.php`): in ANH fehlt nichts (Test).
  - Eine Folge aus 1.0.0 zeigt weiter ihre Meldungen und Quellen.
  - `bin/verify.sh` grün.

### W9-B Sendungen an den eigenen Nachrichtenteil anbinden
M · Abhängig: W8-B · Dateien: `autonewshost.php`, `src/Plugin.php`, `src/Source/`, `src/Ai/`, `src/Render/OpenHands/`, `src/Usage/`, `src/Approval/Producer.php`, `src/Social/Text/Builder.php`, `src/Publish/Telegram/Sender.php`, `src/Admin/CostsPages.php`

- **Ziel:** Sendungen und Folgen laufen ohne Factchecker. Die Voraussetzung entfällt samt Hinweis und `ANH_MIN_FACTCHECKER_VERSION`.
- **Umfang:** `Source\NewsdeskSource`, `Ai\NewsdeskAi`, `Render\OpenHands\NewsdeskJobs` hinter den vorhandenen Schnittstellen (`EventSource`, `Gateway`, `Jobs`); `Source\Bridge` hört auf `anh_nd_*`; Kostenanzeige liest den eigenen Zähler. Die drei Stellen, die `FactcheckerAi` fest erzeugen, holen die KI über eine Fabrik. `NewsdeskSource` liefert die Redaktionen je Meldung (W8-B).
- **Übergang:** Die Factchecker-Adapter bleiben und werden genau dann gewählt, wenn Factchecker aktiv ist.
- **Abnahme:**
  - Ohne Factchecker: mit Testquelle und Test-KI von der Meldung bis zum Folgenentwurf, auch ein Datei-Auftrag mit Testdoppel.
  - Mit aktivem Factchecker: vorhandene Tests für 1.0.0 unverändert grün.
  - Kein KI-Aufruf ohne gesetztes Limit (Test).
  - `bin/verify.sh` grün.

### W9-C Eine Verbindungsverwaltung
L · Abhängig: W8-B · Dateien: `src/Newsdesk/Connections/`, `src/Newsdesk/Connectors/`, `src/Newsdesk/Admin/ConnectionsPage.php`, `src/Publish/Telegram/{Config,Vault,Page}.php`, `src/Social/Core/{Config,Credentials,Page}.php`, `src/Render/Avatar/{Config,Page}.php`

- **Ziel:** Alle Zugangsdaten an einer Stelle: KI, Bilder, Suche, OpenHands, MCP, Avatar-Dienst, Telegram, Social.
- **Umfang:** Verbindungsarten um Telegram, Social und Avatar-Dienst erweitern; die bisherigen Klassen lesen von dort. Vorhandene 1.0.0-Zugänge werden beim Update einmal umgezogen, Zuordnung je Sendung (Telegram-Chat) bleibt bei der Sendung. Schlüssel verschlüsselt speichern, nie ausgeben, in Meldungen maskieren; die bisher im Klartext gespeicherten Verbindungen des Nachrichtenteils werden dabei umgestellt. REST-Fähigkeit für den Backend-Reiter aus W11-A.
- **Mitnehmen:** PHP-Warnung `connectors` bei Ollama und OpenAI-kompatiblen Verbindungen (Factchecker #536) in der Kopie beheben.
- **Nicht tun:** `Sender.php` (W9-B).
- **Abnahme:**
  - Nach dem Update funktionieren vorhandene Telegram-, Social- und Avatar-Zugänge ohne neue Eingabe (Test).
  - Kein Schlüssel steht im Klartext in der Datenbank, im HTML oder in REST-Antworten (Test).
  - `bin/verify.sh` grün.

### W9-D Fachklassen und REST für die Redaktion
L · Abhängig: W8-B · Dateien: neu `src/Rest/`, `src/Admin/*Actions.php`, `src/Admin/NewsroomGuard.php`, neue Dienstklassen für Meldungen, Quellen und Schwerpunkte in `src/Newsdesk/`, die betroffenen Seiten in `src/Newsdesk/Admin/` (ohne `ConnectionsPage.php`)

- **Ziel:** Jede Prüfung und jedes Speichern liegt in einer Fachklasse, die Admin-Seite und REST gemeinsam nutzen.
- **Umfang:** Ein Controller je Frontend-Bereich unter `autonewshost/v1` (`Heute`, `Meldungen`, `Sendungen`, `Redaktion`, `Auswertung`), damit die Zeilen der Welle 10 getrennte Dateien haben. Lesen mit Seitenwahl und Filtern; Schreiben für Meldungen (Korrektur, Freigabe, Eilmeldung), Schwerpunkte, Quellen samt Import und Verschieben, Team, Sendungen mit Zeitplan, Studios, Folgen, Reels.
- **Rechte:** jede Route prüft `anh_`-Recht und Redaktion; eine Liste aller Routen mit Recht steht im PR.
- **Nicht tun:** Zugangsdaten (W9-C), Kostenseiten (W9-B), Oberfläche.
- **Abnahme:**
  - Je Route ein Test für erlaubt, ohne Recht und fremde Redaktion.
  - Die vorhandenen Admin-Seiten verhalten sich unverändert.
  - `bin/verify.sh` grün.

### W9-E Frontend-Rahmen
M · Abhängig: W8-B · Dateien: neu `src/Redaktion/`, `assets/redaktion/`

- **Ziel:** Eigene Adresse `/redaktion/` mit Anmeldung, fünf Bereichen und Handytauglichkeit, noch ohne Inhalte.
- **Umfang:** eigene Seite ohne Theme, Admin-Leiste und `wp-admin` für Redaktionsrollen; Anmelden und Abmelden über WordPress; Navigation nach Planänderung Abschnitt 4; Bereiche ohne Recht sind ausgeblendet; Auswahl der Redaktion nur bei mehr als einer; gemeinsame Bausteine (Liste, Formular, Meldungen, Laden, Fehler); KI-Hinweis fest. Je Bereich eine leere Datei `assets/redaktion/<bereich>.js`, die Welle 10 füllt.
- **Technik:** mitgeliefertes `wp-element`, `wp-components`, `wp-api-fetch`, ohne Build-Schritt wie die vorhandenen Skripte, keine Fremddienste.
- **Abnahme:**
  - Eine Redaktionsrolle landet nach der Anmeldung in `/redaktion/` und kommt nicht nach `wp-admin`.
  - Ohne Anmeldung nur die Anmeldeseite.
  - Bildschirmfotos Desktop und 390 Pixel Breite im PR.
  - `bin/verify.sh` grün.

## Welle 10: Die fünf Bereiche (parallel)

Jede Zeile ändert ihre Skripte unter `assets/redaktion/` und ihren Controller aus W9-D. Gemeinsame Bausteine aus W9-E ändert keine Zeile; Fehlendes bleibt in der eigenen Datei und wird im PR genannt. Je Zeile gilt: am Handy bedienbar, Bildschirmfotos im PR, ein Durchlauf im Browser gegen `docker/dev`, `bin/verify.sh` grün.

| Zeile | Größe | Dateien | Inhalt | Abnahme zusätzlich |
|---|---|---|---|---|
| **W10-A** Sendungen | L | `sendungen.js`, `Rest/Sendungen*` | Liste; in der Sendung alles auf einer Seite: Inhalt, Zeiten, Moderation, Studio, Freigabe, Kanäle, Budget, Folgen mit Sprechtext, Video und Reels. Sendername steht nur noch im Studio | Sendung anlegen, Folge erzeugen, freigeben, zurücknehmen ohne `wp-admin` |
| **W10-B** Meldungen | L | `meldungen.js`, `Rest/Meldungen*` | Liste mit Bewertung, Aussagen, Belegen, Korrektur, Freigabe, Eilmeldung; Reiter Schwerpunkte | Korrektur wirkt im veröffentlichten Beitrag |
| **W10-C** Redaktion | L | `redaktion.js`, `Rest/Redaktion*` | Reiter Quellen (eigene Feeds, Quellenpakete, Import, Verschieben), Team (Karte mit Rolle, Aussehen, Stimme), Profil. Ordnerbaum entfällt, Land, Art und Sprache sind Filter | Redaktion mit Quellenpaket und Moderator vollständig anlegen |
| **W10-D** Heute und Auswertung | M | `heute.js`, `auswertung.js`, `Rest/Heute*`, `Rest/Auswertung*` | laufend, wartet auf Freigabe, nächste Folgen, Fehler; Kosten, Abrufe, Quellenqualität in einer Ansicht mit Zeitraum | Kostensumme gleich wie in den alten Seiten |
| **W10-E** Einrichtung | M | `einrichtung.js`, `src/Redaktion/Setup*` | ein Durchgang: KI-Verbindung mit Limit, Quellenpaket, Moderator, erste Sendung; jederzeit abbrechbar und wiederholbar | frische Seite bis zur ersten Folge nur mit diesem Durchgang |

## Welle 10, Nachtrag: Funktionen aus den alten Seiten

Entscheidung Peter, 28.12.2026: Alles, was es bisher nur in den alten Admin-Seiten gibt, kommt vor deren Entfernen ins neue Frontend, je Redaktion. Grundlage sind die Abschnitte „Nicht umgesetzt“ der PRs #253 bis #257 und ein Abgleich mit den alten Seiten am Stand `d22a6e2`.

**Ausnahme (Entscheidung Peter, 28.12.2026):** „Die ganze KI-Verbindungs-Thematik bleibt auch im Backend.“ Gelesen als: Verbindungen, Schlüssel, Modelle, Limits, OpenHands und alle Zahlen je Verbindung, Anbieter oder Modell gibt es nur im Backend. Kosten und Budget je Sendung und Folge bleiben im Frontend. Zwei schon gebaute Teile werden deshalb zurückgebaut: das Verbindungsformular der Einrichtung (PR #256, in W10-J) und „Abrufe je Verbindung“ in der Auswertung (PR #253, in W10-H).

**Was „je Redaktion“ hier heißt:**

- Zahlen, Listen und Aktionen umfassen nur Meldungen und Quellen der eigenen Redaktionen; die Auswahl oben grenzt weiter ein. Die Zuordnung kommt aus den Quellen (`Feeds::newsrooms_of_events()`, `Feeds::sources_of()`), gerechnet wird sie auf dem Server.
- Eine Meldung aus Quellen mehrerer Redaktionen zählt in jeder. Ohne Auswahl zählt sie einmal, Summen über Redaktionen sind deshalb größer als die Gesamtzahl.
- Wer etwas darf, regeln die `anh_`-Rechte in der jeweiligen Redaktion, nicht mehr `manage_options` oder die WordPress-Rechte der alten Seiten.
- Was sich keiner Redaktion zuordnen lässt, sehen nur Administratoren, und es ist so beschriftet.

| Zeile | Größe | Start | Dateien |
|---|---|---|---|
| **W10-F** Meldungen: Prüfung und Bild | M | sofort | `meldungen.js`, `Rest/Meldungen.php`, Dienstklassen in `src/Newsdesk/Check/` und `src/Newsdesk/Publish/` |
| **W10-G** Schwerpunkte mit KI | L | nach Merge von W10-F (gleiches Skript) | `meldungen.js`, neu `Rest/MeldungenSchwerpunkte.php`, `src/Newsdesk/Focus/` |
| **W10-H** Auswertung vollständig | L | sofort | `auswertung.js`, `Rest/Auswertung.php`, `src/Newsdesk/Stats/`, `src/Stats/` |
| **W10-I** Sendungen: Versand und Sprechtext | M | nach Merge von PR #257 | `sendungen.js`, `Rest/Sendungen*.php`, `src/Approval/`, `src/Script/` |
| **W10-J** Quellen-Export, Einrichtung ohne KI-Formular | S | sofort | `redaktion.js`, `Rest/RedaktionQuellen.php`, `einrichtung.js`, `src/Redaktion/Setup*`, `docs/installation.md` |
| **W10-K** Start-Assistent vervollständigen | M | nach Merge von W10-J (gleiche Dateien) | `einrichtung.js`, `src/Redaktion/Setup*`, `docs/installation.md` |

Es gelten die Regeln der Welle 10 (Handy, Bildschirmfotos, Browser-Durchlauf, `bin/verify.sh`, kein `languages/`). Die Fachlogik wandert aus den alten Seiten in Dienstklassen, die alte Seite ruft sie bis W11-A weiter auf. `docs/rest.md`, `RouteRightsTest.php`, `RestBehaviourTest.php` und `SecurityTest.php` ergänzt jede Zeile nur um ihre eigenen Einträge; wer später gemergt wird, holt vorher `main`. `src/Rest/Module.php` ändert nur W10-G. Jede neue Route bekommt einen Test für erlaubt, ohne Recht und fremde Redaktion.

### W10-F Meldungen: Prüfung und Bild

- **Erneut prüfen** je Meldung. Recht `anh_review_scripts`. Rückfrage vorher, weil es ein KI-Aufruf ist und das Ergebnis in jeder beteiligten Redaktion gilt. Tageslimits wirken wie im Lauf; läuft schon eine Prüfung, wird abgelehnt.
- **Prüfdetails** aufklappbar: Bildauswahl mit Begründung, genutzte KI-Werkzeuge und Abrufe, Textähnlichkeit der Berichte. Verbindung, Modell und Limits werden nicht genannt; ist ein Limit erreicht, steht nur, dass die Prüfung wartet. Ähnlichkeit nur, wenn sie wie bisher eingeschaltet ist. Schlüssel und Adressen mit Zugangsdaten bleiben maskiert (`mask_all`).
- **Bild erzeugen** mit den Gründen, warum es noch keines gibt (bisher in der WordPress-Beitragsliste, die Redaktionsrollen nicht mehr erreichen). Recht `anh_manage_media`.
- **Abnahme:** erneute Prüfung ändert Bewertung und Beitrag mit Test-KI; ohne Limit oder über dem Limit kein Aufruf; kein Schlüssel in der Antwort (Test).

### W10-G Schwerpunkte mit KI

- **Vorschläge für neue Schwerpunkte:** erzeugen, annehmen, ablehnen. Stand und abgelehnte Namen werden je Redaktion gespeichert (heute einmal für die ganze Website), Grundlage sind nur Meldungen der Redaktion.
- **Vorgeschlagene Beiträge** bestätigen oder verwerfen, nur Beiträge der eigenen Redaktion.
- **Nachträglich zuordnen** mit Vorschau, geschätzten Kosten (ohne Modell), Start, Abbruch und Fortschritt; **Beschreibungen jetzt schreiben**. Je Website läuft weiter höchstens ein solcher Lauf; andere Redaktionen sehen, dass gerade einer läuft.
- **Bleibt gemeinsam:** Der Schwerpunkt selbst ist eine öffentliche Seite der ganzen Website und gehört keiner Redaktion. Recht zum Ändern wie bisher `anh_manage_newsrooms`.
- **Abnahme:** Vorschläge zweier Redaktionen beeinflussen sich nicht; ein Lauf fasst keinen Beitrag einer fremden Redaktion an (Test).

### W10-H Auswertung vollständig

- **Filter** der Quellen nach Ressort, Land, Sprache und Art. Der Ordnerfilter entfällt mit den Ordnern.
- **Einzelansicht einer Quelle:** Verlauf, übereinstimmende Quellen, Erstmeldungen, Vergleich zweier Zeiträume.
- **Reiter je Redaktion:** Eilmeldungen, schwache Bestätigung, Abdeckung der Ressorts, Länder und Eigentümer, Bewertungen im Verlauf, Bilder, Zuverlässigkeit der Quellen (Testreihe, nur eigene Quellen).
- **Bleibt im Backend:** KI-Kosten je Modell, „Laufzeiten und Fehler“ und „Qualität der KI-Prüfung“ (beide je Anbieter und Modell). „Abrufe je Verbindung“ und der Weg `/auswertung/abrufe` verschwinden aus dem Frontend; die Zahlen stehen auf der Kostenseite der Verbindungen.
- **Nur für Administratoren:** „Statistik jetzt berechnen“, weil es die ganze Website betrifft.
- **CSV-Download** für Folgen und Quellen mit denselben Filtern und derselben Eingrenzung wie die Ansicht; Schutz vor Formeln bleibt.
- **Umsetzung:** Die Abfragen haben feste Obergrenzen. Die Redaktion muss vor der Obergrenze eingegrenzt werden, sonst fehlen kleinen Redaktionen Daten. Quoten weiter erst ab 20 Prüfungen.
- **Abnahme:** ohne Eingrenzung dieselben Zahlen wie auf den alten Seiten; CSV und REST enthalten keine Daten fremder Redaktionen (Test).

### W10-I Sendungen: Versand und Sprechtext

- **Versand je Folge:** Stand für Telegram und jeden Social-Kanal mit Link, Fehler und „Erneut senden“; Bestätigung bei unklarem Stand wie bisher, damit nichts doppelt erscheint. Recht `anh_manage_distribution`.
- **Feed-Adressen** der Sendung (Podcast, Video) zum Kopieren.
- **Sprechtext ändern** (Entscheidung Peter, 28.12.2026: in 1.1): Das gab es auch in den alten Seiten nicht, nur das Recht `anh_edit_scripts` ist vorhanden. Je Abschnitt änderbar, solange die Folge nicht freigegeben ist. Der Abgleich mit den Belegen (`Script\Guard`) läuft erneut, Kennzeichnung und Quellenangabe sind nicht entfernbar. Jede Änderung ergibt eine neue Fassung, die neu freigegeben werden muss, mit Eintrag im Protokoll; die Automatik gibt eine von Hand geänderte Fassung nicht selbst frei.
- **Abnahme:** erneuter Versand sendet genau einmal; eine Freigabe für die alte Fassung wird nach einer Änderung abgelehnt (409, Test).

### W10-J Quellen-Export, Einrichtung ohne KI-Formular

- **Export** der Quellen als JSON und OPML, nur die eigene Redaktion, mit den Filtern der Liste, ohne Zugangsdaten in Adressen. Recht `anh_manage_newsrooms`.
- **Einrichtung:** Der erste Schritt zeigt nur noch, ob eine KI-Verbindung mit Limit bereit ist, und führt sonst zur Seite „Verbindungen“ im Backend und von dort zurück. Formular und Weg `/einrichtung/ki` entfallen. OpenHands kommt nicht in die Einrichtung, sondern bleibt mit „Initialisieren“ im Backend.
- **Abnahme:** Export wieder importierbar; frische Seite kommt über das Backend und zurück bis zur ersten Folge; kein Skript unter `assets/redaktion/` ruft `newsdesk/connections` auf (Test).

### W10-K Start-Assistent vervollständigen

Wunsch von Peter, 29.12.2026: ein Start-Assistent. Der Durchgang aus W10-E (PR #256) führt schon in fünf Schritten von der KI-Verbindung bis zur ersten Folge. Der folgende Zuschnitt der Lücken ist ein Vorschlag.

- **Öffnet sich selbst:** Nach dem Aktivieren auf einer neuen Seite einmal zum Assistenten weiterleiten, nur für Administratoren. Nicht bei Sammelaktivierung, WP-CLI, Netzwerkaktivierung oder Aktualisierung. Heute gibt es nur einen Hinweis auf dem Dashboard.
- **Neuer erster Schritt „Deine Redaktion“:** Name, Sprache, Ton und Land. Das Land wählt im Schritt Quellen passende Listen vor.
- **Moderator mit Aussehen:** Figur oder eigenes Bild statt nur eines Beschreibungstextes, mit Vorschau. Hörprobe nur, wenn die Stimme auf dem Server liegt.
- **Sendung mit Aussehen und Kanälen:** Sendername, Farben oder Logo und die Kanäle Website und Feed. Telegram und Social bleiben außerhalb, mit Verweis auf „Verbindungen“.
- **Neuer Schritt „Video“:** zeigt, ob Videos erzeugt werden können und was fehlt, mit Link ins Backend und zurück. Keine Zugangsdaten im Frontend. Ohne Videoweg lässt sich der Assistent abschließen; die Folge entsteht dann als Text und wartet auf die Erzeugung.
- **Factchecker vorhanden:** Statt der leeren Einrichtung bietet der Assistent die Datenübernahme (W9-A) an. Heute gibt es ihn neben aktivem Factchecker gar nicht.
- **Wieder auffindbar:** solange etwas fehlt, eine Zeile „Einrichtung fortsetzen“ unter „Heute“; kein neuer Menüpunkt.
- **Abnahme:** Eine frische Seite kommt vom Aktivieren bis zur ersten Folge, ohne die Anleitung zu lesen, am Desktop und am Handy. Jeder Schritt lässt sich überspringen und später fortsetzen. Eine bestehende Seite wird nie umgeleitet (Test).

## Welle 11: Aufräumen und Abnahme

### W11-A Backend auf eine Seite
M · Abhängig: Welle 10 samt Nachtrag · Dateien: `src/Admin/`, `src/Newsdesk/Admin/`, die `Page`- und `Module`-Klassen mit eigenem Menüpunkt

- **Ziel:** eine Seite „AutoNewsHost“ mit den Reitern Verbindungen, Lauf, Website, Wartung. Alte Seiten und der Filter `anh_admin_pages` entfallen; Links kommen aus einer Stelle. Vorher eine Liste: jede alte Einstellung und ihr neuer Ort, keine geht verloren. Der Reiter Verbindungen enthält die ganze KI-Verbindungs-Thematik: Schlüssel, Modelle, Limits, OpenHands mit „Initialisieren“, Abrufe je Verbindung, Kosten je Modell sowie Laufzeiten, Fehler und Qualität der KI-Prüfung je Anbieter. Der Link aus der Einrichtung (W10-J) zeigt dorthin.
- **Abnahme:** ein Menüpunkt; alte Adressen und Links in E-Mails oder Hinweisen führen ans neue Ziel; `bin/verify.sh` grün.

### W11-B Eigener Docker- und Portainer-Stack
L · Abhängig: W10-A bis W10-E · Dateien: `docker/`, `.github/workflows/` (in diesem Auftrag genannt), `docs/portainer.md`

- **Ziel:** eigenes Image (WordPress, autonewshost, Blocksy, Auto-Update, HTTPS) statt des Factchecker-Images; ersetzt W7-F.
- **Grenzen:** Veröffentlichen des Images nur nach Peters Freigabe. Bestehende Volumes bleiben nutzbar, damit die Übernahme (W9-A) darauf laufen kann.
- **Abnahme:** frischer Start und Umstieg vom 1.0.0-Stack mit vorhandenen Daten; Zugriff per Name und IP.

### W11-C Sicherheit, Datenschutz, Übersetzung, Doku
M · Abhängig: W11-A, W11-B · Dateien: `languages/`, `docs/`, `readme.txt`, `README.md`, Regeldateien, Sicherheitskorrekturen

- **Umfang:** Sicherheitsprüfung über den ganzen neuen Code (Routen, AJAX, Uploads, abgerufene fremde Inhalte); Datenschutztext und Liste externer Dienste in `readme.txt`; deutsche Übersetzungen vollständig; Regeldateien ohne Factchecker als Voraussetzung; WordPress.org-Prüfung (*Plugin Check*).
- **Abnahme:** keine offenen Funde mit hoher Schwere, keine Fehler im *Plugin Check*, `bin/verify.sh` grün.

### W11-D Gesamtabnahme
M · Abhängig: W11-C · Dateien: `docs/abnahme-1.1.md`, Fehlerkorrekturen

- **Läufe:** Neuinstallation nur mit ANH ohne Menschen bis zur Folge; Update von 1.0.0 mit Factchecker samt Übernahme und Löschen von Factchecker; mit Menschen (Rechte, Freigabe, Rücknahme); Ausfälle wie in der 1.0-Abnahme.
- **Von Hand (Peter):** die offenen Prüfungen aus [`abnahme-1.0.md`](../../abnahme-1.0.md) mit echten Diensten, zusätzlich echte Feeds und echte KI im eigenen Nachrichtenteil.
- **Grenzen:** Tag und Release 1.1.0 nur nach Peters Freigabe.
