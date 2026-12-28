# Feinplanung 1.1

Stand 28.12.2026. Umsetzungsvorlage zu [`planaenderung-1.1.md`](planaenderung-1.1.md), Abschnitt 8. Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md) (Pfade relativ zu `plugin/autonewshost/`, Sicherheit, Tests, Größen), außer dort, wo Factchecker als Voraussetzung genannt ist. Namen und Schnittstellen sind Vorschläge; der Code-Thread gleicht sie mit dem Ist-Stand ab und nennt Abweichungen im Issue.

Die Wellen 9 bis 11 werden zugeschnitten, sobald die Welle davor gemergt ist.

**Merge:** Die Dauerfreigabe galt bis Version 1.0. Seit 1.0.0 braucht jeder Merge Peters Einzelfreigabe, solange nichts anderes entschieden ist.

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
