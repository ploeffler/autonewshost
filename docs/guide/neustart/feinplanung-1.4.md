# Feinplanung 1.4

**Abgeschlossen:** Alle Wellen (22 bis 25) sind gemergt, Version 1.4 ist seit dem 30.12.2026 veröffentlicht. Die Dauerfreigabe bis v1.4 ist damit ausgelaufen. Was jetzt gilt, steht in [Stand und Entscheidungen](README.md). Der Text darunter ist der Planungsstand vor dem Release.

**Stand:** freigegeben zum Bauen. Umfang nach Peter, 30.12.2026: „410 und 411 mit 1.4 fixen“, zu #412 „412 auch“, zu #414 „414 auch“, zu #426 „ja bitte“ (nachträglich, vorher für 1.5 vorgesehen). Danach, am selben Tag: „danach feinplanen“, „offene fragen hier einzeln hintereinander als karte“, „automerge bis zum ziel“, „v1.4 veröffentlichen“. Das ersetzt das frühere „Erst nur planen“ und heißt:

- Grüne PRs dieser Zeilen mergt ANH-MERGE ohne Einzelfreigabe, bis v1.4 veröffentlicht ist oder Peter das widerruft ([Arbeitsregeln](../arbeitsregeln.md), Abschnitt 6).
- Das Release v1.4 ist freigegeben, nach bestandener Gesamtabnahme (Abschnitt 6).
- Die offenen Fragen hat Peter am selben Tag beantwortet (Abschnitt 5). Bezahlte Aufrufe und Änderungen an echten Konten brauchen weiter Peters eigenes Ja.
- Docker-Images entstehen keine, erst wieder zu 2.0. Höchstens fünf Code-Threads gleichzeitig, nur in Claude.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit [1.1](feinplanung-1.1.md) und [1.2](feinplanung-1.2.md) (Abschnitt 3) sie nicht geändert haben. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`, gelesen am Stand `6c09f35` (v1.3). Namen neuer Dateien und Felder sind Vorschläge.

## 1. Umfang

| Teil | Issue | Zeilen |
|---|---|---|
| Prüfung des Avatar-Dienstes zeigt „OK“ oder „Fehler“ | #410 | P-A |
| Prüfung von Yep behält das letzte echte Ergebnis, Knopf „Testsuche“ | #411 | P-B |
| Telegram-Kanal wählen oder Link einfügen | #412 | T-A |
| Stimme je Person mit Tempo und Tonlage, bei fal abgelegt und von dort übernommen | #414 | H-A, H-B |
| Rolle je Redaktion statt für die ganze Website | #331 | Q-A, Q-B |
| Einladungslinks für Rollen | #330 | E-A, E-B |
| Darstellungsstile an Sendung und Person | #324 | D-A, D-B, D-C |
| OpenHands sperrt Videos nicht mehr wegen Guthaben, das Gratismodell nicht braucht | #426 | G-A |
| Abschluss und Release | – | X-A, R-A |

**Nicht in 1.4:** Newsletter (#326) ist für 1.5 vorgesehen, die Kurzvideoaufträge (#106 bis #108) für 1.7. Die installierbare App (#305) hat noch keine Version.

## 2. Wellen

| Welle | Zeilen | Größen | Start, wenn |
|---|---|---|---|
| 22 | P-A, P-B, Q-A, D-A | S, M, L, M | sofort, sobald dieser Plan gemergt ist |
| 23 | Q-B, E-A, D-B, T-A, H-A | M, L, M, M, M | Welle 22 gemergt |
| 24 | E-B, D-C, H-B, G-A | M, M, L, M | Welle 23 gemergt |
| 25 | X-A, dann R-A | L, S | Welle 24 gemergt; R-A nach bestandener Gesamtabnahme |

**Warum diese Reihenfolge**

- P-A und P-B hängen von nichts ab. Sie stehen in der ersten Welle, damit die Fehler früh behoben auf `main` liegen.
- Q-A kommt vor allem, was Rollen vergibt: Q-B und E-A schreiben in denselben neuen Speicher.
- T-A kommt nach Q-A, weil die Liste der Kanäle je Redaktion nach Rechten gefiltert wird, und nach P-B, weil sie beim Löschen einer Verbindung aufräumt.
- H-A kommt nach P-A, weil beide `FalDriver.php` ändern, und vor H-B, weil erst dort Tempo und Tonlage gespeichert werden.
- D-A legt Bibliothek, Felder und Prompt an; D-B und D-C bauen nur noch darauf auf.
- Q-B, E-B und D-C ändern alle den Reiter „Team“ (`assets/redaktion/redaktion.js`). Darum Q-B in Welle 23, und in Welle 24 gehört die Datei nur D-C; E-B und H-B arbeiten in je einer eigenen Datei, deren Einbindung Q-B vorbereitet.
- G-A hängt von keiner Zeile ab. Sie steht in Welle 24, weil in Welle 23 alle fünf Plätze belegt sind und `src/Render/` dort H-A gehört.

## 3. Dateieigner

| Bereich | Welle 22 | Welle 23 | Welle 24 |
|---|---|---|---|
| `src/Newsdesk/Connections/Drivers/Avatar.php` | P-A | – | – |
| `src/Render/`, `docs/avatare.md` | P-A (nur `Avatar/FalDriver.php`) | H-A | G-A (nur `Core/` und `OpenHands/`) |
| `src/Newsdesk/Api/Jobs.php`, `src/Newsdesk/AI/OpenHands.php`, `OpenHandsJobs.php` | – | – | G-A |
| `src/Fal/`, `src/Rest/Fal.php`, `assets/redaktion/fal.js`, `docs/fal.md`, `docs/moderation.md` | P-A (nur `Shelf/Queue.php`) | – | H-B |
| `src/Rest/Stimme.php`, `assets/redaktion/stimme.js` (neu) | – | Q-B (nur das Skript, leer eingebunden) | H-B |
| übriges `src/Newsdesk/Connections/`, `src/Newsdesk/Fetch/`, `src/Newsdesk/Admin/ConnectionsPage.php`, `assets/newsdesk/admin-connections.js` | P-B | T-A (nur `Connections/Repository.php`) | G-A |
| `src/Roles/`, `src/Newsroom/Membership.php`, `src/Staff/Access.php`, `src/Approval/`, `src/Redaktion/Areas.php`, `src/Newsdesk/Publish/Rights.php` | Q-A | – | – |
| `src/Maintenance/Uninstall.php` | Q-A | E-A; T-A nennt ihre Option im PR, E-A trägt sie ein | – |
| `src/Rest/Redaktion.php`, `src/Admin/StaffActions.php`, `src/Admin/NewsroomActions.php`, `assets/redaktion/redaktion.js`, `docs/rechte-und-rollen.md` | Q-A (nur PHP) | Q-B | D-C, nicht `NewsroomActions.php` und `rechte-und-rollen.md` |
| `src/Maintenance/Export.php`, `Import.php` | D-A (Stil) | Q-B (Rollen) | – |
| `src/Einladung/`, `src/Rest/Einladungen.php` (neu) | – | E-A | E-B |
| `src/Plugin.php`, `src/Rest/Module.php` | Q-A | E-A | H-B |
| `src/Redaktion/Page.php` | Q-A | Q-B | E-B |
| `assets/redaktion/einladungen.js` (neu) | – | Q-B (leer eingebunden) | E-B |
| `src/Publish/Telegram/`, `src/Rest/TelegramTests.php`, `assets/redaktion/telegram-test.js`, `docs/installation.md` | – | T-A | – |
| `src/Style/`, `src/Show/Template.php`, `src/Staff/Presenters.php`, `data/stile.json`, Beispielbilder | D-A | – | – |
| `src/Startbild/`, `src/Studio/`, `src/Rest/Sendungen.php`, `src/Rest/SendungenPlanung.php`, `src/Admin/ShowActions.php`, `assets/redaktion/sendungen.js`, `startbilder.js`, `szenen.js` | – | D-B | – |
| `assets/redaktion/stile.js` (neu, Auswahl mit Bildern) | – | D-B | D-C |
| `src/Anchor/`, `assets/redaktion/anchor.js` | – | H-A (nur `TestVideo.php`) | D-C |

Weitere Stellen, an denen Q-A eine Rechteprüfung ändern muss, gehören in Welle 22 ihr, solange sie nicht oben anders vergeben sind. `.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändert nur X-A; die Zeilen nennen ihre Texte im PR unter „Doku“ und ergänzen die deutschen JSON-Dateien ihrer eigenen Skripte sofort.

## 4. Zeilen

### P-A Avatar-Dienst wirklich prüfen
S · Welle 22 · Auftrag: #410

- **Ziel:** „Prüfen“ fragt fal kostenlos nach dem Preis des eingestellten Videomodells (`GET /v1/models/pricing`) und zeigt „OK“ oder den Grund. Benutzt wird der eigene Schlüssel des Dienstes, sonst der der fal-Verbindung.
- Anbieter und Schlüssel kommen aus der übergebenen Verbindung, nicht aus `Config::key()` und `Config::model()`: Beide lesen den in der Option bestätigten Anbieter und sind vor der Einrichtung der Avatare leer. Ohne gespeichertes Modell zählt das erste des Treibers.
- Eine Antwort ohne Preis für das Modell gilt als „Modell nicht gefunden“; die fal-Dokumentation sagt nicht, ob dann 404 kommt.
- „OK“ nennt Modell und Grenze der Prüfung (Guthaben und Startrecht ungeprüft). Der Text passt in das Feld `account` von `Status`, das die Seite schon zeigt; so bleibt `ConnectionsPage.php` bei P-B.
- Die Prüfung ist für Treiber aus Erweiterungen freiwillig. Fehlt sie, steht dort der Satz, dass der Anbieter keine anbietet.
- **Dazu ein wackliger Test:** `StudioShelfTest::test_one_refused_picture_does_not_hold_up_the_others` wird rot, wenn beim Vormerken die Sekunde umspringt, weil `Fal\Shelf\Queue::due()` dann ein Studio vor seine Redaktion stellt. Ursache und geprüfte Änderung stehen am PR #413. Sie kommt hier als eigener Commit mit Test hinein, damit die übrigen PRs nicht zufällig rot werden.
- **Abnahme:** wie in #410; `FalAvatarTest` erwartet heute „Nicht geprüft“ und wird angepasst.

### P-B Yep behält sein Ergebnis, „Testsuche“
M · Welle 22 · Auftrag: #411

- **Ziel:** Ein „OK“ oder „Fehler“ aus einer echten Suche überlebt „Prüfen“, „Alle prüfen“ und das Öffnen der Seite und erscheint mit Zeitpunkt. Ohne bisherige Suche steht dort, warum es keine Prüfung gibt.
- `StatusStore` merkt sich dafür, wann das Ergebnis aus einem echten Aufruf kam. `checked_at` reicht nicht, weil jede Prüfung es neu setzt. Die Regel gilt für Treiber ohne eigene Prüfung, nicht für alle: Bei den anderen ist die neue Prüfung die bessere Auskunft.
- Speichern einer Verbindung verwirft den Zustand schon heute (`StatusStore::forget()` in Seite und REST). `Services::store()` tut das nicht; das kommt dazu, sonst bliebe nach einem Schlüsselwechsel dort ein altes „OK“ stehen.
- **„Testsuche“** ist ein eigener Knopf mit Preis und eigener Aktion, läuft über `Gate::call()` und zählt so gegen Limit und Kosten. Ohne Limit nennt er den Grund, statt zu suchen.
- **Preis:** `Yep::cost()` und die Schätzung in `Fetch/Providers.php` rechnen mit 0,001 USD. Laut Dokumentation kostet eine Suche mit bis zu 20 Treffern 0,004 USD (balanced, voreingestellt). Beide Stellen bekommen denselben Wert; `Check/ExternalSearch.php` liest ihn mit.
- **Abnahme:** wie in #411, dazu: Öffnen der Seite und „Alle prüfen“ senden keine Suche.

### Q-A Rolle je Redaktion: Speicher, Prüfung, Umstellung
L · Welle 22 · Auftrag: #415, Grundlage: #331 Punkte 2 bis 5

- **Ziel:** Je Person und Redaktion ist mindestens eine Rolle gespeichert, und `Matrix::allowed()` wertet genau diese aus. Administratoren behalten alles.
- **Ohne Redaktion** (`null`, `current_user_can( 'anh_…' )`) zählt, was die Person in irgendeiner Redaktion darf. Das liefert ein Filter auf `user_has_cap` aus dem neuen Speicher. So laufen die vielen direkten Abfragen weiter, ohne dass jede umgebaut wird.
- **WordPress-Rollen bleiben eingefroren:** Die Umstellung kopiert sie je Redaktion und ändert sie danach nicht mehr. Als Vereinigung aller Redaktionen nachgeführt, gäbe ein Rollback auf 1.3 jemandem die höchste Rolle überall; #331 verbietet das. Auch `anh_newsrooms` bekommt nach der Umstellung keine neuen Zuordnungen, sonst gälte die eingefrorene Rolle nach einem Rollback in Redaktionen, in denen sie vorher nicht galt. Entzogene Zuordnungen werden dort auch entzogen.
- **Stellen, die WordPress-Rollen direkt lesen** und darum eigens entschieden werden: `Approval\Engine::notify()` (`get_users( capability )` sieht den Filter nicht), `Newsdesk\Publish\Rights` (Rechte je Ressort nach WordPress-Rolle), `Staff\Access`, `Redaktion\Areas`, `map_meta_cap`. Eine Suche am Stand v1.3 findet über 100 Zeilen mit Rechteabfragen; die meisten verlangen `manage_options` oder ein anderes WordPress-Recht und bleiben.
- Wer heute eine Rolle des Plugins hat, aber keiner Redaktion zugeordnet ist, behält sie nur für Fragen ohne Redaktion.
- Rechte, die jemand nicht über eine Rolle des Plugins hat (eigene WordPress-Rolle, Filter `anh_roles`), müssen die Umstellung überstehen; der Test dafür kommt zuerst.
- Die Umstellung läuft einmal, ist wiederholbar und bricht bei großen Websites nicht ab. Wer die letzte Rolle in einer Redaktion verliert, verliert dort den Zugang sofort.
- **Abnahme:** Tests je Rolle mit zwei Redaktionen, auch über REST (`RouteRightsTest`); Bestandsdaten vor und nach der Umstellung mit gleichen Rechten; ein Rollback gibt niemandem mehr als vorher.

### Q-B Rolle je Redaktion: Team, Export, Doku
M · Welle 23 · Abhängig: Q-A · Grundlage: #331 Punkte 1 und 6

- **Ziel:** Unter **Redaktion → Team → Menschen** steht je Person die Rolle in dieser Redaktion und lässt sich ändern. Zuordnen ohne Rolle geht nicht mehr.
- **Freischaltung für die Chefredaktion:** ein Schalter je Redaktion, voreingestellt aus, nur für Administratoren. Er gilt für Einladungen und für das Ändern von Rollen (Entscheidung 2). Vergeben lässt sich nie mehr, als man in dieser Redaktion selbst hat, und nie die eigene Rolle.
- Export und Import lassen Menschen heute bewusst weg (`Maintenance\Export`: „no users“); #331 verlangt die Rolle je Redaktion. Q-B ergänzt die Rollen je Redaktion, zugeordnet über die E-Mail-Adresse und nur für vorhandene Konten; angelegt wird niemand. Der Export enthält damit E-Mail-Adressen, das steht am Knopf und für X-A im PR.
- **Abnahme:** Wer das Recht nicht hat, kann auch über REST keine Rolle ändern (Test).

### E-A Einladungen: Speicher, Regeln, Annahme
L · Welle 23 · Abhängig: Q-A · Grundlage: #330 „Absicherung“

- **Ziel:** Einladung anlegen, senden, erneut senden, zurückziehen, annehmen, ablaufen lassen; alles ohne Oberfläche testbar.
- Link einmal nutzbar, 7 Tage gültig, nur als Hash gespeichert, an die E-Mail-Adresse gebunden. Die Annahme geschieht per Knopf (POST), nie beim Öffnen. Über den kopierten Link kommt ein Code an die Adresse dazu.
- Beim Annehmen prüft E-A erneut: Recht der einladenden Person, Redaktion, Rolle. Administrator ist nie möglich. Antworten verraten nicht, ob es ein Konto gibt; Versuche und Einladungen sind begrenzt.
- Neue Konten bekommen in WordPress nur die niedrigste Rolle (Abonnent), die Rechte kommen aus Q-A. Das geht auch bei abgeschalteter Registrierung.
- Abgelaufene Einladungen samt Adresse löscht die Wartung nach 30 Tagen; Datenschutz-Export und Deinstallation kennen sie. Den Schalter aus Q-B liest E-A nur; solange er fehlt, gilt „aus“.
- **Abnahme:** benutzter, abgelaufener, widerrufener und veränderter Link werden abgelehnt; ohne Recht keine Einladung, auch nicht über REST (Tests).

### T-A Telegram-Kanal wählen oder Link einfügen
M · Welle 23 · Abhängig: P-B, Q-A · Auftrag: #412

- **Ziel:** An allen drei Feldern (Standard, Redaktion, Sendung) gehen öffentlicher Link und Beitragslink; „Kanäle suchen“ zeigt, wovon der Bot erfahren hat.
- Alle drei Felder benutzen schon das Bauteil `telegram-test.js`. Suche und Hinweise kommen dort hinein, `redaktion.js` und `sendungen.js` bleiben unberührt. Umgewandelt wird auf dem Server, vor `Config::is_chat()`, damit REST und „Telegram testen“ dasselbe annehmen.
- **Grenze von `getUpdates`:** Ohne `offset` liefert Telegram höchstens die 100 ältesten offenen Ereignisse. Bei einem Bot mit vielen Ereignissen fehlt der neue Kanal dann; der Hinweis nennt dafür den Beitragslink. Bestätigt wird nie etwas, auch nicht über ein negatives `offset`.
- Die Liste richtet sich nach dem Bot, der an diesem Feld gilt. Kanäle des gemeinsamen Bots sieht nur, wer Einstellungen verwalten darf.
- **Abnahme:** wie in #412. Den Versuch mit einem echten Bot und privaten Kanal macht Peter im Release.

### H-A Stimme mit Tempo, Tonlage und Stimmung
M · Welle 23 · Abhängig: P-A · Grundlage: #414 Punkte 1 und 4

- **Ziel:** Zu jeder fal-Stimme sind Tempo, Tonlage und Stimmung gespeichert und kommen im Tonauftrag an, auch im Testvideo. Ein Schalter je Person lässt sie sprechen, obwohl der Server Piper hat.
- `SoundDriver::speak()` ist die Schnittstelle für Erweiterungen und behält ihre Parameter. Die Einstellungen gehen über eine freiwillige Ergänzung; ein Treiber ohne sie spricht wie bisher.
- `voices` in der Option `anh_avatar` bleibt eine Liste aus Person und Stimme, die Einstellungen kommen in ein eigenes Feld. So läuft die Seite auch nach einem Rollback auf 1.3.
- Der Vorrang von Piper steckt an mehreren Stellen (`Clip`, `Pieces`, `Production`, `TestVideo::speaks_here()`). Eine gemeinsame Auskunft entscheidet, und dieselbe zeigt an, wer wirklich spricht. Der Schalter ist aus; weil er Kosten auslöst, setzt ihn nur die Administration, wie heute die fal-Stimme.
- **Abnahme:** Ohne Angaben ist der Auftrag wie in 1.3; mit eingeschaltetem Schalter gelten Preis, Tagesgrenze und Reserve unverändert (Tests).

### H-B Stimme bei fal ablegen und übernehmen
L · Welle 24 · Abhängig: H-A, Q-B · Grundlage: #414 Punkte 2, 3 und 5

- **Ziel:** Je Person eine Untersammlung in der Sammlung der Redaktion, deren Beschreibung die Stimme trägt; Übernehmen von dort, sonst über „Stimme aus fal wählen“.
- **Geprüft am 30.12.2026, nur lesend:** `GET /v1/models/requests/by-endpoint` mit `expand=payloads` liefert mit einem API-Schlüssel die Tonaufträge samt `voice_id`, `speed`, `pitch`, `emotion` und `vol`. `start` muss gesetzt sein, sonst kommen nur die letzten 24 Stunden. fal verlangt dafür das Recht `models:requests:read`; fehlt es dem Schlüssel, steht das dort.
- **Geprüft am selben Tag, mit Peters Ja:** Die Beschreibung einer Sammlung lässt sich mit dem Schlüssel ändern (`PATCH /v1/assets/collections/{id}`) und kommt unverändert zurück, auch mit Zeilenumbruch, Umlauten und JSON. Eine Untersammlung wurde nicht eigens geprüft; angelegt wird sie schon heute über `parent_collection_id`.
- Abgelegte Werte gelten als fremde Eingabe: nur bekannte Stimmen und erlaubte Bereiche, sonst bleibt die bisherige Stimme mit Hinweis. Die Auftragsliste sieht nur die Administration, mit gekürztem Text, und nichts davon wird gespeichert.
- **Einwilligung:** Die heute gespeicherte Bestätigung für echte Personen (`Fal\Shelf\Statement`) wurde nur für Bilder gegeben und zählt nicht für die Stimme. Ohne eigene Bestätigung, die Stimme und Übertragung an fal umfasst, wird die Stimme einer echten Person nicht abgelegt (Test).
- Die Oberfläche an der Person liegt in `stimme.js`, damit `redaktion.js` in dieser Welle bei D-C bleibt.
- **Abnahme:** wie in #414; Ablegen und Übernehmen starten nie ein Modell und löschen nichts (Test).

### E-B Einladungen: Oberfläche
M · Welle 24 · Abhängig: E-A, Q-B · Grundlage: #330 „Ablauf“

- **Ziel:** „Person einladen“ und die Liste offener Einladungen unter **Redaktion → Team**; dazu die Seite, auf der die eingeladene Person Website, Redaktion, Rolle und Einladende sieht und annimmt.
- Schlägt der E-Mail-Versand fehl, steht das dort. Der Link zum Kopieren erscheint genau einmal.
- **Abnahme:** Eine Person ohne Konto kommt vom Link bis in die Redaktion, am Handy und am Desktop (Bilder im PR).

### D-A Stilbibliothek und Prompt
M · Welle 22 · Auftrag: #416, Grundlage: #324 Punkte 1 bis 4

- **Ziel:** `data/stile.json` mit allen 14 Stilen unter neutralem Namen (Entscheidung 1): Name, Prompt-Text und kleinem Beispielbild; Felder für den Stil an Sendung und Person samt „Eigener Stil“; der Prompt kennt beide.
- Die Beispiele liegen unter `assets/style-examples/` (Wurzel des Repositorys, 36 MB). Ins Plugin kommen nur verkleinerte Fassungen; der gemeinsame Motivteil der Prompts (Reporterin am Fluss) bleibt weg, nur der Stilteil zählt.
- `Style\Prompt` braucht zwei getrennte Angaben, eine für die Szene, eine für die Figur: Der Stil der Person gilt nur für die Figur und darf den der Sendung nicht verdrängen. Verbote des Senders bleiben immer.
- `Anchor\Prompts` und `Startbild\Prompts` verlangen fest „photorealistic“, das widerspricht einem gezeichneten Stil; D-A legt fest, wie ein Stil sie ersetzt, D-B und D-C wenden es an.
- **Abnahme:** Ohne Auswahl ist jeder Prompt Zeichen für Zeichen wie in 1.3 (Test); mit Auswahl nennt der Prompt die Herkunft des Stils.

### D-B Stil an der Sendung
M · Welle 23 · Abhängig: D-A · Grundlage: #324 Punkte 2 und 5

- **Ziel:** Feld „Darstellungsstil“ mit Beispielbildern in der Sendung; er wirkt auf Studioszenen und Startbilder.
- Ein Studio kann mehreren Sendungen dienen, und `Layers::studio()` kennt darum keine Sendung. Der Stil kommt beim Erzeugen aus der Sendung, von der aus man es öffnet; öffnet man das Studio für sich, gilt keiner.
- `Startbild\Material` meldet veraltete Bilder schon heute. Der Stil kommt als weiterer Grund dazu; vorhandene Bilder ohne Angabe gelten nicht als veraltet, solange kein Stil gewählt ist. Erzeugt wird nur auf Klick mit Preis.

### D-C Stil an der Person
M · Welle 24 · Abhängig: D-A, D-B, Q-B · Grundlage: #324 Punkt 3

- **Ziel:** Freiwilliger eigener Stil im Reiter „Team“ und im Assistenten „Anchor erstellen“. Er begleitet die Person in jede Sendung.
- Ob Lippen und Bewegung zu einem Stil passen, etwa bei der Holzfigur ohne Mund, ist nicht belegt; der Hinweis steht am Stil. Der Versuch mit drei echten Clips folgt nach dieser Zeile, mit genauem Preis vorab (Entscheidung 4).

### G-A OpenHands: Guthaben und Wahl für Videos
M · Welle 24 · Abhängig: – · Auftrag: #426

- **Ziel:** Guthaben wird nur für kostenpflichtige `openhands/`-Modelle verlangt, nach derselben Regel wie bei der Prüfung der Verbindung. Fehlt es wirklich, übernimmt sofort der nächste Weg, der ein Video erzeugen kann.
- An der OpenHands-Verbindung steht ein Schalter „Für Videos verwenden“, unabhängig von „in Verwendung“. Vorhandene Verbindungen behalten ihr Verhalten.
- **Grenze:** Der schnellere Wechsel löst keine Kosten aus, die es heute nicht gäbe.
- **Abnahme:** wie in #426, mit nachgestellten Antworten.

### X-A Abschluss
L · Welle 25 · Abhängig: alle Bauzeilen

- **Ziel:** Übersetzungen, `docs/rest.md`, `docs/datenschutz.md`, `readme.txt`, Entwurf der Änderungsliste und Bericht `docs/abnahme-1.4.md` mit Peters Liste der Handprüfungen.

### R-A Release v1.4
S · Welle 25 · Abhängig: X-A, bestandene Gesamtabnahme. Die Freigabe für genau dieses Release liegt vor (Peter, 30.12.2026: „v1.4 veröffentlichen“)

- **Ziel:** v1.4 ist auf GitHub veröffentlicht, ohne Docker-Images. Der Merge des Versions-PR ist die Veröffentlichung ([`docs/release.md`](../../release.md)). Derselbe PR nimmt die Dauerfreigabe wieder aus den Regeldateien.

## 5. Entscheidungen

Von Peter am 30.12.2026 im Projektchat beantwortet:

| Nr. | Frage | Antwort |
|---|---|---|
| 1 | Welche der 14 Stile kommen ins Plugin (#324)? | Alle 14, umbenannt. Das Risiko der Nachahmung stand auf der Karte. Namen und Prompts beschreiben nur die Machart, ohne Werktitel, Studios, Marken, Figuren oder deren Erkennungsmerkmale. |
| 2 | Was darf die Chefredaktion mit Rollen in ihrer Redaktion (#331)? | Einladen und ändern, erst nach Freischaltung durch einen Administrator, nie mehr Rechte als sie selbst hat. |
| 3 | Darf am fal-Konto von Peter eine Test-Sammlung angelegt werden (#414)? | Ja, einmal. Erledigt am 30.12.2026: Die Beschreibung lässt sich mit dem Schlüssel ändern. Peter löscht die Sammlung selbst. |
| 4 | Stile mit echten, bezahlten Clips testen (#324)? | Drei Stile (Holzfigur, flächige Grafik, japanischer Zeichentrick), grob 1 USD, nach D-C. Der genaue Preis wird vorher genannt. |

## 6. Gesamtabnahme

- Avatar-Dienst und Yep zeigen mit nachgestellten Antworten „OK“ oder den Grund; Öffnen der Seite und „Alle prüfen“ kosten nichts.
- Ein Beitragslink aus einem privaten Telegram-Kanal wird an allen drei Feldern zur richtigen ID; die Suche löscht nie einen Webhook und zeigt keine Kanäle anderer Redaktionen.
- Eine Stimme mit geänderter Tonlage liegt nach dem Speichern bei fal und lässt sich in einer zweiten Redaktion übernehmen; Piper spricht weiter, bis der Schalter an ist.
- Eine Seite mit 1.3 hat nach dem Update für jede Person dieselben Rechte. Danach kann dieselbe Person in Redaktion A freigeben und in B nur ansehen.
- Eine eingeladene Person ohne Konto landet in genau einer Redaktion mit genau einer Rolle.
- Eine Sendung mit Stil liefert Prompts mit diesem Stil, eine Person mit eigenem behält ihn; ohne Auswahl ist alles wie in 1.3.
- Eine Folge mit Gratismodell startet bei OpenHands auch mit Guthaben 0.
- Echte Konten (fal, Yep, Telegram, OpenHands) und den E-Mail-Versand prüft Peter im Release; Fehler werden neue Issues.

## 7. Verteilung

| Welle | ANH-CODE | ANH-CODE-2 | ANH-CODE-3 | ANH-CODE-4 | ANH-CODE-5 |
|---|---|---|---|---|---|
| 22 | P-A | P-B | Q-A | D-A | – |
| 23 | Q-B | E-A | D-B | T-A | H-A |
| 24 | E-B | D-C | H-B | G-A | – |
| 25 | X-A, dann R-A | – | – | – | – |

Je Zeile ein eigener Thread, ein Issue, ein Branch, ein PR. Für P-A, P-B, T-A und G-A sind #410, #411, #412 und #426 die Aufträge, für Q-A #415, D-A #416, Q-B #421, E-A #422, D-B #423 und H-A #424. #414 ist die Grundlage für H-A und H-B. Die übrigen Issues entstehen vor dem Start ihrer Welle, am dann gemergten Code. Weicht ein Issue vom Plan ab, gilt das Issue.
