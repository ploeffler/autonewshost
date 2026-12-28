# Planänderung für 1.1: Factchecker in ANH, Redaktion im Frontend, schlankes Backend

Stand 28.12.2026. Nur Planung, kein Code. Geprüft an autonewshost 1.0.0 (`773ff50`) und Factchecker 2.2.2 (`3af440b`), jeweils im Code gelesen, nicht gestartet. Diese Datei geht dem [Gesamtplan](plan-autonewshost-wp-plugin.md) und der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md) vor, wo sie abweicht.

## 1. Was entschieden ist und was nicht

**Entschieden (Peter, 28.12.2026):**

1. Factchecker ist keine Voraussetzung mehr. ANH enthält dessen ganze Funktionalität selbst: dort herauslösen, in ANH integrieren.
2. Das für 1.5 vorgesehene Redaktionssystem im Frontend wird vorgezogen. Diese Datei ersetzt damit PR #198.
3. Beim Integrieren wird die Quellenliste umgebaut, sodass es eindeutige Feeds je Redaktion gibt. Gelesen als: Jeder Feed gehört genau einer Redaktion.
4. Factchecker ist ein eigenes Projekt und gehört ebenfalls Peter. Sein Code darf 1:1 kopiert werden.
5. Begriffsmodell (Abschnitt 3) und Navigation (Abschnitt 4) gelten, freigegeben anhand des [Klickmusters](https://claude.ai/artifact/MzSLreNE5Sm58D7eAvRJTE), ausdrücklich auch der Teil, der im Backend bleibt. Das Klickmuster zeigt auch die beiden Regeln zu geteilten Quellen (Abschnitt 3, „Quellen je Redaktion“).

**Anlass (Kritik von Peter):** zu viele Einstellungsseiten, und der Zusammenhang von Redaktion, Sendung, Avatar und Newshost ist nicht erkennbar.

**Planung, von Peter nicht einzeln bestätigt:** Technik im Frontend (Abschnitt 5), Art der Übernahme (6), Wellen und Versionsnummer 1.1 (8). Die Aufträge der Wellen 8 bis 11 stehen in der [Feinplanung 1.1](feinplanung-1.1.md).

## 2. Befund: warum es unübersichtlich ist

Beide Plugins zusammen haben **25 Menüseiten**. Dazu kommen 31 Reiter und Bereiche innerhalb der Factchecker-Seiten (Einstellungen 11, Quellenauswertung 11, Verbindungen 9), die Schwerpunkte unter „Beiträge“ und im Testbetrieb die Seite „Reset“.

| Plugin | Menüseiten |
|---|---|
| autonewshost (16) | Einstellungen, Redaktionen, Sendungen, Sendeplan, Folgen, Moderatoren und Personen, Studios, Reels, Avatare, Kosten und Betrieb, Statistik, Feeds und Archiv, Telegram, Social-Kanäle, Wartung, Migration |
| Factchecker (9) | Ereignisse, Quellen, Ordner, Import/Export, Verbindungen, Kosten, Quellenauswertung, So funktioniert es, Einstellungen |

Die Seiten folgen den Code-Modulen, nicht der Arbeit. Dadurch liegt Zusammengehöriges verstreut:

| Wer das einstellen will | muss heute auf diese Seiten |
|---|---|
| **eine Moderatorin** | Redaktionen (Name, Bilder, Biografie), Moderatoren und Personen (Stimme, Sendetage, Sendung), Avatare (Figur und Mundbewegung) |
| **eine Sendung** | Sendungen (Inhalt, Freigabe, Kanäle), Sendeplan (Zeiten), Moderatoren und Personen (wer moderiert), Studios (Aussehen), Kosten und Betrieb (Limit), Telegram (Chat der Sendung) |
| **Kosten sehen** | Kosten und Betrieb, Statistik, Factchecker-Kosten, Quellenauswertung (Reiter KI-Kosten) |
| **Zugangsdaten eintragen** | Factchecker-Verbindungen, Avatare, Telegram, Social-Kanäle |

Außerdem steht der Sendername doppelt, in der Redaktion und im Studio. Und **zwischen Quellen und Redaktionen gibt es heute gar keine Verbindung**: Eine Redaktion filtert nur über Ressortnamen, alle Quellen liegen in einer gemeinsamen Liste mit Ordnern.

## 3. Begriffsmodell

Ein Satz: **Die Redaktion macht aus Meldungen Sendungen. Eine Sendung erscheint als Folge, und eine Folge wird ausgespielt.**

```mermaid
flowchart LR
  subgraph R[Redaktion]
    Q[eigene Quellen]
    T[Team, darin die Moderatoren]
    S[Sendung]
  end
  Q --> M[Meldungen, geprüft über alle Quellen]
  M --> S
  T -->|moderiert| S
  ST[Studio] -->|Kulisse| S
  S -->|je Termin| F[Folge]
  F --> A[Ausspielung: Website, Feed, Telegram, Social, Reel]
```

| Begriff | Bedeutung | Gehört zu | Fällt als eigener Begriff weg |
|---|---|---|---|
| **Quelle** | Feed, Website oder Suche, aus der Artikel kommen | genau eine Redaktion | Ordner; Import wird eine Funktion der Quellenliste |
| **Meldung** | ein Ereignis mit allen Artikeln, Aussagen, Belegen, Bewertung und dem Beitrag dazu | jede Redaktion, deren Quellen darüber berichten | Ereignis, Artikel, Beitrag als getrennte Listen |
| **Redaktion** | eigene Quellen, Team, Sendungen, Ressorts, Sprache und Ton | Installation | |
| **Moderator** | Mitglied des Teams, das im Bild ist; hat Aussehen **und** Stimme | Redaktion | „Newshost“, „Presenter“ und „Avatar“ |
| **Sendung** | das wiederkehrende Format: Inhalt, Zeitplan, Moderator, Studio, Freigabe, Kanäle, Budget | genau eine Redaktion | Sendeplan als eigenes Objekt |
| **Studio** | Kulisse, Farben, Logo, Einblendungen, Jingles; für mehrere Sendungen nutzbar | Installation, gewählt in der Sendung | |
| **Folge** | eine konkrete Ausgabe einer Sendung mit Sprechtext, Freigabe und Video | Sendung | |
| **Ausspielung** | wohin die Folge geht; ein Reel ist ein Kurzvideo aus einer Folge | Folge | Reels, Feeds und Telegram als eigene Seiten |

Regeln dazu:

- **Avatar ist kein eigenes Ding**, sondern das Aussehen eines Moderators. „AutoNewsHost“ bleibt nur der Produktname.
- **Virtuell oder Mensch** ist eine Eigenschaft eines Teammitglieds. Der Betrieb ohne Menschen bleibt vollständig möglich.
- **Gibt es nur eine Redaktion**, blendet die Oberfläche die Auswahl aus. Die Sendung ist dann die oberste Ebene, mit der man arbeitet.
- **Das Datenmodell bleibt weitgehend.** Intern gibt es Redaktion, Mitarbeiter, Sendung, Studio und Folge schon passend; es ändern sich Oberfläche und Texte. Der Zeitplan bleibt intern ein eigener Datensatz, erscheint aber nur in der Sendung. Der Sendername steht künftig nur noch im Studio.

### Quellen je Redaktion

- **Ein Feed, eine Redaktion.** Die Zuordnung ist Pflicht. Dieselbe Feed-Adresse lässt sich kein zweites Mal anlegen; die Oberfläche nennt dann die Redaktion, die sie schon hat.
- **Geprüft wird über alle Quellen.** Die Zuordnung bestimmt, welche Meldungen eine Redaktion bekommt, nicht, was als Beleg zählt. Sonst hätte eine kleine Redaktion oft nur eine Quelle, und fast nichts wäre „mehrfach belegt“.
- **Berichten Quellen mehrerer Redaktionen über dasselbe Ereignis,** ist es eine gemeinsame Meldung mit einem Beitrag. Jede dieser Redaktionen sieht sie und kann sie senden. So wird nichts doppelt geprüft oder bezahlt.
- **Ressort bleibt das Thema,** Redaktion ist die Zuständigkeit. Eine Redaktion kann ihre Meldungen weiter auf Ressorts eingrenzen.
- **Quellenpakete** (mitgeliefert: 678 Einträge zu Agenturen, Sendern und Behörden) werden beim Hinzufügen einer Redaktion zugeordnet. Der Ordnerbaum entfällt, Land, Art und Sprache werden Filter.
- **Bestehende Quellen** kommen bei der Übernahme zunächst in die Standardredaktion „Allgemein“. Eine Sammelaktion verschiebt sie nach Ordner, Land oder Ressort.

## 4. Navigation

### Frontend: fünf Bereiche für die tägliche Arbeit

| Bereich | Inhalt | Ersetzt |
|---|---|---|
| **Heute** | was gerade läuft, was auf Freigabe wartet, nächste Folgen, Fehler | Folgen (Übersicht), Betriebsteil von Kosten und Betrieb |
| **Meldungen** | Liste mit Bewertung, Korrektur, Freigabe, Eilmeldung; Reiter Schwerpunkte | Ereignisse, Schwerpunkte |
| **Sendungen** | Liste; in der Sendung alles auf einer Seite: Inhalt, Zeiten, Moderation, Studio, Freigabe, Kanäle, Budget, Folgen mit Reels | Sendungen, Sendeplan, Folgen, Reels, Studios, Feeds und Archiv, sendungsbezogene Teile von Telegram und Kosten |
| **Redaktion** | Reiter Quellen (nur die eigenen Feeds, mit Import), Team (je Mitglied eine Karte mit Rolle, Aussehen, Stimme), Profil (Ressorts, Sprache, Ton) | Redaktionen, Moderatoren und Personen, Avatare (Aussehen), Quellen, Ordner, Import/Export |
| **Auswertung** | Kosten, Abrufe, Quellenqualität in einer Ansicht mit Zeitraum | Statistik, beide Kostenseiten, Quellenauswertung |

### Backend: eine Seite „AutoNewsHost“ mit vier Reitern für den Betrieb

| Reiter | Inhalt |
|---|---|
| **Verbindungen** | alle Zugangsdaten an einer Stelle: KI, Bilder, Suche, OpenHands, MCP, Avatar-Dienst, Telegram, Social, Anzeige-Instanzen; Limits und Währung |
| **Lauf** | Takt, Grenzen je Lauf, Prüfregeln, Laufprotokoll |
| **Website** | Ressortseiten, Rechte, Anzeige, Bilder, Eilmeldungsbanner |
| **Wartung** | Sicherung, Aufräumen, Reparatur, Import aus Python und aus Factchecker, Reset im Testbetrieb |

Aus 25 Menüseiten werden damit fünf Bereiche im Frontend und eine Seite im Backend.

### Regeln, damit es schlank bleibt

- Jede Einstellung hat genau einen Ort, nämlich dort, wo sie wirkt.
- Sichtbar ist nur, was man regelmäßig ändert. Der Rest steht unter „Erweitert“ mit funktionierendem Standardwert.
- Eine neue Funktion bekommt keinen neuen Menüpunkt. Der Filter `anh_admin_pages` entfällt.
- Der erste Start führt in einem Durchgang: KI-Verbindung, Quellenpaket, Moderator, erste Sendung.

## 5. Redaktionssystem im Frontend (vorgezogen aus 1.5)

- **Umfang:** die fünf Bereiche aus Abschnitt 4, auch am Handy bedienbar.
- **Eigene Adresse und Anmeldeseite**, Vorschlag `/redaktion/`. Redaktionsrollen sehen weder Admin-Leiste noch `wp-admin`. Administration und Schlüssel bleiben im Backend.
- **Rechte prüft der Server**, wie bisher über die `anh_`-Rechte und die Zuordnung je Redaktion. Das Verbergen von WordPress dient der Bedienung und ist kein Schutz.
- **Schnittstelle:** REST unter `autonewshost/v1`. Heute gibt es dort nur zwei Routen (Takt und Hochladen von Ergebnissen). Prüfen und Speichern steckt zum Teil in den Admin-Seiten (`src/Admin/`, `Telegram/Page.php`, `Avatar/Page.php`, `Social/Core/Page.php`) und muss in die Fachklassen, damit nichts doppelt entsteht.
- **Technik (Vorschlag):** das mit WordPress gelieferte React (`wp-element`, `wp-components`, `wp-api-fetch`), keine Fremddienste.
- Die KI-Kennzeichnung bleibt Pflicht und ist auch im Frontend nicht abschaltbar.

## 6. Factchecker übernehmen

### Inventar

Factchecker 2.2.2 umfasst rund 60.000 Zeilen PHP unter `src/`, davon 7.600 für Admin-Seiten; autonewshost rund 31.000. Übernommen wird der gesamte Funktionsumfang; neu gebaut wird nur die Oberfläche.

| Baustein (`src/…`) | Zeilen | Was er tut | Umgang in ANH |
|---|---|---|---|
| Fetch, Sources | 5.300 | RSS, Sitemap, Webseiten, Volltext, robots.txt, CAP-Alarme, Nachrichtensuche, Quellenkatalog (`data/feeds`), Import/Export | übernehmen; Quellenliste umbauen auf eine Redaktion je Feed |
| Grouping | 1.800 | Artikel zu Ereignissen zusammenfassen, KI bei Grenzfällen | übernehmen |
| Check | 3.600 | Aussagen, Belege, Bewertung, Unabhängigkeit, Gegenrecherche, redaktionelle Korrektur | übernehmen |
| Breaking | 1.100 | Eilmeldungen, Banner, Ticker | übernehmen |
| Publish | 9.400 | Beiträge, Ressorts, Bilder mit Rechten, ClaimReview, Freigabe, Reparatur | übernehmen |
| Focus, Related, Keywords | 4.800 | Schwerpunkte, verwandte Beiträge, Schlagwörter | übernehmen |
| AI, Mcp, OAuth, Connections, Connectors | 10.200 | KI-Anbieter, OpenHands mit Dateiaufträgen, MCP, verschlüsselte Schlüssel, Limits, Kosten | übernehmen; wird die einzige Verbindungsverwaltung, auch für Telegram, Social und Avatar-Dienst |
| Mirror | 2.900 | Anzeige-Instanzen, Übersetzungen (Polylang, WPML) | übernehmen; mit `src/I18n/` von ANH abgleichen |
| Display, Frontend, Help | 6.000 | Blöcke, Shortcodes, Startseite, Blocksy-Anpassungen, Hilfeseite | übernehmen; Namen der Shortcodes und Blöcke beibehalten, sonst brechen bestehende Seiten |
| Stats | 2.800 | Auswertung, Quellenqualität | übernehmen; Anzeige in „Auswertung“ |
| Run, Data, Settings, Maintenance, Lang, Api | 4.200 | Lauf, 13 Tabellen `fc_*`, Reset, Zielsprache, Schnittstelle | übernehmen; `Api` nur, soweit Dritte sie brauchen |
| Admin | 7.600 | WP-Seiten | nur vorübergehend mitkopieren, damit der Nachrichtenteil von Anfang an bedienbar ist; die Logik wandert in W9-D in die Fachklassen, die Seiten entfallen in W11-A |
| Update | 340 | GitHub-Updater | entfällt, ANH hat einen eigenen |

Dazu kommen 150 Testdateien unter `tests/unit`, die Prüfsammlung `tests/faktencheck`, Übersetzungen und `docs/hooks.md`.

### Wo ANH heute an Factchecker hängt

Die Kopplung ist schmal: `Source\FactcheckerApi`, `Source\Bridge`, `Ai\FactcheckerAi`, `Render\OpenHands\FactcheckerJobs`, die Kostenanzeige (`Usage\Report`) sowie die Voraussetzungsprüfung in `Plugin.php` und im Plugin-Kopf. Auswahl, Sprechtext, Freigabe und Erzeugung laufen über eigene Schnittstellen und müssen dafür kaum geändert werden.

### Vorgehen (Vorschlag)

1. Code 1:1 kopieren (Entscheidung 4), unter `src/Newsdesk/` mit Namensraum `Autonewshost\Newsdesk`, mit den Tests. Erst unverändert zum Laufen bringen, dann umbauen.
2. **Eigene Namen mit `anh_nd_`** für Tabellen, Optionen und Beitragsfelder. Der Grund: Wird Factchecker in WordPress gelöscht, entfernt dessen `uninstall.php` die Kerntabellen `fc_*`, die Einstellungen samt Verbindungen und die Schwerpunkte. Nutzte ANH dieselben Namen, wären die Daten danach weg.
3. **Übernahme vorhandener Daten** per Knopf mit Trockenlauf: kopiert Tabellen, Einstellungen, Verbindungen, Schwerpunkte, Quellen und die Beitragsfelder `_fc_*`, überschreibt nichts. Beiträge bleiben, wo sie sind. Erst danach darf Factchecker gelöscht werden; ANH sagt das ausdrücklich.
4. **Nie beide gleichzeitig.** Ist Factchecker aktiv, startet der Nachrichtenteil von ANH nicht und bietet die Übernahme an. Sonst würden Quellen doppelt abgerufen, Beiträge doppelt erzeugt und KI-Kosten doppelt anfallen.

## 7. Auswirkung auf M0 bis M7

Die Meilensteine sind nicht mehr offen: Die Wellen 0 bis 7 sind bis auf das eigene Docker-Image (W7-F) gemergt, 1.0.0 ist seit dem 28.12.2026 veröffentlicht. Die Änderung ist also ein Umbau an fertigem Code.

| Meilenstein | Bleibt | Muss geändert werden |
|---|---|---|
| **M0** Fundament | Gerüst, Lizenz GPL-3.0 (beide Repos gleich), CI | `Requires Plugins`, Mindestversion und Hinweis entfallen; Test-Stack ohne Factchecker-Plugin |
| **M1** Redaktionen, Auswahl | Datenmodell, Auswahlregeln | Auswahl geht zuerst nach den Quellen der Redaktion, dann nach Ressort; Adapter liest direkt aus dem eigenen Nachrichtenteil; Seiten für Redaktion und Sendung neu im Frontend |
| **M2** Sprechtext, Freigabe | Sprechtext, Abgleich, Freigabestufen | KI-Aufruf ohne Umweg über die Factchecker-API; Vorschau und Freigabe ins Frontend |
| **M3** Erzeugung | Auftragskern, Skriptpaket, Player | OpenHands-Dateiaufträge kommen aus dem eigenen Code |
| **M4** Zeitplan, Verteilung | Takt, Feeds, Archiv, Aufräumen | eigener Lauf für Nachrichten und Sendungen; Sicherung umfasst auch Quellen; Zeitplan wandert in die Sendung |
| **M5** Studio, Moderatoren | Studio, Avatar im Skriptpaket | drei Seiten für Moderatoren werden eine Karte in der Redaktion |
| **M6** Reels, Social, Kosten | Treiber, Protokoll, Statistikdaten | Zugangsdaten in „Verbindungen“, Kosten in „Auswertung“ |
| **M7** Stabilisierung | Python-Import, Release-Ablauf | Sicherheitsprüfung, Datenschutztext, Übersetzung, WP.org-Prüfung und Abnahme neu, weil sich der Code mehr als verdoppelt |

Überholt sind damit im Gesamtplan die Entscheidungen „Factchecker ist Voraussetzung“ und „KI-Modelle nur über die Factchecker-API“ sowie der Docker-Teil, soweit er zwei Plugins vorsieht. „Keine KI ohne gesetztes Limit“ gilt weiter.

## 8. Wellen bis 1.1 (Vorschlag)

Regeln wie bisher: ein Thread je Zeile, nie zwei an denselben Dateien, nächste Welle erst nach dem Merge der vorigen. Größen S/M/L wie in der Feinplanung.

| Welle | Zeile | Inhalt | Größe |
|---|---|---|---|
| **8** nacheinander | W8-A | Factchecker-Code samt Tests nach `src/Newsdesk/`, eigene Tabellen- und Optionsnamen, läuft ohne Factchecker | L |
| | W8-B | Quellen je Redaktion: Pflichtzuordnung, eindeutige Feed-Adresse, Auswahl der Meldungen danach | M |
| **9** parallel | W9-A | Übernahme vorhandener Daten samt Quellenzuordnung, Schutz gegen Doppelbetrieb | M |
| | W9-B | Adapter, KI, Dateiaufträge und Kosten direkt anbinden, Voraussetzung entfernen | M |
| | W9-C | eine Verbindungsverwaltung für alle Zugangsdaten | L |
| | W9-D | Logik aus den Admin-Seiten in Fachklassen, REST für die Redaktion | L |
| | W9-E | Frontend-Rahmen: Adresse, Anmeldung, Navigation, Rechte, Handy | M |
| **10** parallel | W10-A | Bereich Sendungen mit Folgen, Studio, Reels | L |
| | W10-B | Bereich Meldungen mit Schwerpunkten | L |
| | W10-C | Bereich Redaktion mit Quellen, Team und Moderator-Karte | L |
| | W10-D | Bereiche Heute und Auswertung | M |
| | W10-E | Einrichtung beim ersten Start | M |
| **11** nacheinander | W11-A | Backend auf eine Seite, alte Seiten entfernen, Links zentral | M |
| | W11-B | Docker- und Portainer-Stack mit eigenem Image statt Factchecker-Image (ersetzt W7-F) | L |
| | W11-C | Sicherheit, Datenschutz, Übersetzung, Dokumentation | M |
| | W11-D | Gesamtabnahme: Neuinstallation und Übernahme aus 1.0.0 mit Factchecker | M |

**Abnahme von 1.1:** Eine frische WordPress-Seite nur mit ANH kommt ohne Menschen von der Quelle bis zur fertigen Folge. Eine bestehende Seite behält nach der Übernahme Quellen, Meldungen, Verbindungen, Sendungen und Folgen. Jeder Feed gehört genau einer Redaktion, und eine Folge enthält nur Meldungen, über die mindestens eine Quelle ihrer Redaktion berichtet. Eine Sendung samt Moderator lässt sich vollständig im Frontend anlegen, ohne `wp-admin`.

## 9. Laufende Arbeit

| Arbeit | Empfehlung |
|---|---|
| PR #198 (Frontend als Ziel für 1.5) | nicht mergen, durch diese Datei ersetzt |
| PR #231 (Portainer-Zugriff per IP) | darf fertig werden, hilft der laufenden 1.0.0 |
| Eigenes Docker-Image (W7-F) und weitere Arbeit am Portainer-Stack | pausieren bis W11-B |
| Neue oder geänderte Admin-Seiten in autonewshost | pausieren, sie werden ersetzt |
| Einreichung bei WordPress.org | pausieren, bis 1.1 ohne Voraussetzung steht |
| Neue Funktionen in `ploeffler/factchecker` | unabhängig von ANH, eigenes Projekt. Nach der Kopie in W8-A gibt es keinen automatischen Abgleich; Fehlerkorrekturen, die beide betreffen, werden in ANH einzeln nachgezogen |
| Issues #127 bis #130 (Redaktions-Web-App, noch aus der Python-Zeit) | nicht umsetzen, inhaltlich durch Abschnitt 5 ersetzt |
| Fehlerkorrekturen an Rendern, Sprechtext, Feeds, Social-Treibern | laufen weiter |

## 10. Offen

1. Start der Welle 8.
2. Die Wellen 9 bis 11 sind in der [Feinplanung 1.1](feinplanung-1.1.md) vorab feingeplant; vor jeder Welle wird mit dem gemergten Stand abgeglichen.
3. Nicht geprüft: offene Issues und PRs im Factchecker-Repository, Laufzeitverhalten beider Plugins zusammen, Aufwand in Zeit.
