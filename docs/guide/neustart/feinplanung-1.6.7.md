# Feinplanung 1.6.7

**Stand:** **wird gebaut** (Welle 45 seit dem 01.01.2027). Bau, Merge grüner PRs und Release sind freigegeben, siehe [Arbeitsregeln](../arbeitsregeln.md), Abschnitt 6. Umfang: Entscheidung Peter, 01.01.2027 (Karte „Wie soll der Umfang von 1.6.7 aussehen?“, Antwort: **„Alles Vorgemerkte, Fehler zuerst“**).

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit die späteren Feinplanungen und diese Datei sie nicht ändern. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`, gesichtet am Stand `c637752` (v1.6.5), nichts ausprobiert. Vor jeder Welle erneut prüfen. Namen neuer Dateien und Zeilen sind Vorschläge.

## 1. Umfang

| Zeile | Inhalt | Issue | Größe |
|---|---|---|---|
| FX-A | Studioseite öffnet sich wieder; Studioseite in eigene Datei; Erweiterungsstelle für Einstellungen je Sendungstyp; Prüfregel für React-Hooks | #592 | M |
| PB-A | „Produktion“: Boxen der Videowege, Zurücksetzen auf die Wahl der Website speicherbar | #588 | M |
| ML-A | Meldungen: eine Lampe je Aussage | #591 | M |
| SB-A | „Initialisieren“ für die Sandbox von Anthropic und OpenAI, samt „Probelauf“, „Neu aufbauen“, „Entfernen“ | #586 | L |
| OM-A | Grundlage „Folge ohne Meldungen“ für die neuen Sendungstypen | aus #593 | L |
| SP-A | Sendungstyp „Spruch des Tages“ | #593 | L |
| PR-A | Akkordeon je Sendung bei „Produktion“ und „Skriptredaktion“, Einstellung an der Sendung entfällt | #589, #590 (Vorschlag A) | L |
| OH-C | Modelle von OpenHands in der Auswahl der Skriptredaktion | #590 (Vorschlag B) | M |
| RP-A | Studio: Raumplan mit Plätzen und Kameras, samt Kamera-Einstellungen und Vorschau je Kamera | #562, Teil B; #92 (Kameras) | L |
| WE-A | Sendungstyp „Wetterbericht“ (GeoSphere Austria und MET Norway) | #594 | L |
| HV-A | Sendungstyp „Heute vor … Jahren“ | #596 | M |
| PR-B | Videomodell und Bildgröße je Redaktion und Sendung | #589 | L |
| DK-A | Diskussion: Sitzordnung, Gruppenbild, Schnittfolge | #562, Teil C | L |
| TB-A | Ton und Bild je Redaktion | #563, Teil B | L |
| SF-A | Startbilder je Folge mit wechselndem Outfit | #561, Punkte 1, 4, 5 und 6 | L |
| IM-A | Bild-Import: Bilder kommen in die Szenen, gewählte Plätze sowie Quelle und Rechte je Bild gelten (Entscheidung Peter, 01.01.2027: „601 und 602 bitte auch noch mitnehmen“) | #601, #602 | M |
| KS-A | Kameraschnitt: Schnittregeln je Abschnittsart und Sprecherwechsel, Mindestdauer, Übergänge, manuelle Kamerazuweisung (Entscheidung Peter, 01.01.2027, Karte: „#92 ganz mit in 1.6.7“) | #92 | L |
| SR-A | **Vorrang:** Grundbau der Rolle „Spezialredakteur“ (Entscheidung Peter, 01.01.2027: „wichttig ist, dass der grundbau noch in 1.6.7 kommt“) | #639 | L |
| Q-A | Warteschlange der Produktion: Vorrang, Verfallszeit, Anzeige | #640 | M |
| FC-A | Sendungstyp „Faktencheck der Woche“ | #595 | L |
| WR-A | Sendungstyp „Warnungen und Rückrufe“ | #597 | L |
| PA-A | Partnerredaktion als Logik des Spezialredakteurs (Entscheidung Peter, 01.01.2027: „partner gehören auch dazu“) | #635 | L |
| X-A | Übersetzungen, Doku, Gesamtabnahme | neu | L |
| R-A | Versions-PR 1.6.7 | – | S |

**Nachtrag 01.01.2027:** SR-A, Q-A, FC-A, WR-A und PA-A. #595 und #597 standen vorher auf 2.0.0. SR-A geht den vier anderen Nachträgen vor; wird die Zeit knapp, entscheidet Peter, ob sie in 1.6.7 bleiben.

**Nicht in 1.6.7:** die weiteren Logiken aus #641 (später); bei #594 weitere Wetterdienste und Flächenkarten aus GRIB-Daten (2.0.0). Handprüfungen aus 1.5 bis 1.6.5 bleiben bei Peter.

**Vorab:** [PR #565](https://github.com/ploeffler/autonewshost/pull/565) (FFmpeg in der CI) ist offen, grün und konfliktfrei. Er gehört vor Welle 45, damit die Videotests in der CI laufen, und braucht Peters eigenes Ja zum Mergen.

## 2. Wellen

| Welle | Zeilen | Start, wenn |
|---|---|---|
| 45 | FX-A, PB-A, ML-A, SB-A, OM-A, IM-A (sobald einer der fünf Coder frei ist) | Bau freigegeben, dieser Plan gemergt, PR #565 gemergt oder von Peter zurückgestellt |
| 46 | SP-A, PR-A, OH-C, RP-A | Welle 45 gemergt |
| 47 | WE-A, HV-A, PR-B, DK-A | Welle 46 gemergt |
| 47a | SR-A | Welle 47 gemergt |
| 48 | TB-A, KS-A | Welle 47a gemergt |
| 49 | SF-A | Welle 48 gemergt |
| 49a | Q-A, FC-A, WR-A, PA-A (nacheinander, wo sie Dateien teilen) | Welle 49 gemergt |
| 50 | X-A | Welle 49a gemergt |
| 51 | R-A | Gesamtabnahme bestanden, Peters Ja zum Release |

TB-A und SF-A laufen nacheinander: Sie ändern beide, welcher Bilddienst Startbilder und Outfits erzeugt, und SF-A hängt am Videoweg, den PR-B und TB-A ändern.

HV-A baut laut #596 auf dem Clip ohne Meldungen auf. Das ist hier OM-A (Welle 45), nicht SP-A.

## 3. Dateieigner

| Zeile | Dateien |
|---|---|
| FX-A | `assets/redaktion/sendungen.js`, neu `studio-seite.js`, `src/Redaktion/Page.php`, `.github/workflows/ci.yml`, neue Lint-Konfiguration |
| PB-A | `assets/redaktion/rollen.js`, `redaktion.css` |
| ML-A | `src/Rest/Meldungen.php`, `assets/redaktion/meldungen.js`, neuer Baustein mit eigenem Stylesheet, eingebunden über den Filter `anh_redaktion_parts` |
| SB-A | `src/Render/Sandbox/`, `src/Newsdesk/Admin/ConnectionsPage.php`, `uninstall.php`, `docs/sandbox.md` |
| OM-A | `src/Show/Formats.php`, `src/Selection/`, `src/Script/`, `src/Approval/`, `src/Rest/Sendungen*.php`, `src/Plugin.php` |
| IM-A | `assets/redaktion/studio-assistent.js`, `bild-import.js`, `src/Import/` |
| SP-A | neu `src/Saying/` (Sammlung, Quellen, Auswahl, Regeln, Import, Sprechtext, `Api.php`, `Module.php`), neu `assets/show-formats/saying.json`, neu `assets/redaktion/spruch.js` samt deutscher JSON, `worker/`, Tests `tests/unit/Saying/`, `tests/integration/Saying/`, `tests/integration/Rest/SpruchTest.php` |
| PR-A | `assets/redaktion/rollen.js`, `sendungen.js`, `src/Rest/Produktion.php`, `Schreiben.php`, `Sendungen*.php`, `src/Render/Core/Ways.php`, `src/Ai/Writing.php`, `src/Newsroom/` |
| OH-C | `src/Newsdesk/AI/OpenHands.php`, `OpenHandsConversations.php`, `docs/ki-anbieter.md` |
| RP-A | `src/Studio/`, `src/Startbild/Prompts.php`, `assets/redaktion/studio-seite.js`, `studio-vorschau.js`, `assets/studio-layout.json` |
| WE-A | neu `src/Weather/`, neu `assets/show-formats/weather.json`, neu `assets/redaktion/wetter.js`, `worker/anh_render/cards.py`, neu `weather.py`, `pipeline.py` |
| HV-A | neu `src/OnThisDay/`, neu `assets/show-formats/on_this_day.json`, neu `assets/redaktion/heute-vor.js` |
| PR-B | `src/Render/Core/`, `src/Render/Avatar/`, `src/Render/Sandbox/`, `src/Clip/Way.php`, `src/Anchor/TestVideo.php`, `src/Show/Readiness.php`, `src/Rest/Produktion.php`, `assets/redaktion/rollen.js` |
| DK-A | `src/Show/Scenes.php`, `src/Startbild/`, `src/Studio/`, `assets/show-formats/discussion.json`, `assets/redaktion/studio-seite.js`, `worker/anh_render/studio.py`, `sections.py` |
| TB-A, KS-A, SF-A, SR-A, Q-A, FC-A, WR-A, PA-A | Dateien vor dem Start festlegen; TB-A und KS-A dürfen sich keine Datei teilen |

- **`src/Plugin.php`:** OM-A trägt die Module der drei neuen Sendungstypen schon ein (mit Prüfung, ob die Klasse da ist). SP-A, WE-A und HV-A ändern die Datei nicht.
- **Gemeinsame Dateien der neuen Sendungstypen:** `tests/unit/Show/FormatsTest.php` prüft jede ausgelieferte Formatdatei. Ein Typ mit eigener Stoffquelle meldet seine Quelle dort an; SP-A hat das für `saying.json` getan, WE-A und HV-A ergänzen ihre Quelle in derselben Prüfung. Die Kostenstelle eines neuen Typs braucht einen Namen in `assets/redaktion/auswertung.js` samt deutscher JSON; SP-A hat `saying_writing` dort eingetragen.
- **`worker/anh_render/pipeline.py`:** Braucht DK-A eine Änderung darin, wartet sie auf den Merge von WE-A.
- **`src/Newsdesk/AI/`:** Braucht SP-A für fortune eine Änderung darin, wartet sie auf den Merge von OH-C.
- `.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändert nur X-A. Jede Zeile nennt ihre Texte im PR unter „Doku“ und ergänzt die deutschen JSON-Dateien ihrer eigenen Skripte sofort.

## 4. Zusätze zu den Issues

Die Issues sind die Auftragsbeschreibung. Wo sie Fragen offen lassen, gilt bis zu einer anderen Entscheidung von Peter ihr eigener Vorschlag.

- **#592 (FX-A):** Der Hook `useState` für den Entwurf steht in `StudioPage()` nach dem frühen `return`. Das Repo hat keine JavaScript-Tests. Statt des im Issue genannten Tests prüft die CI die Regel `react-hooks/rules-of-hooks` über `assets/redaktion/` (feste Versionen, Actions auf SHA), sie muss am heutigen Stand scheitern. Die Seite wird zusätzlich im Browser mit verzögerten Daten geöffnet; Ergebnis in den PR. Die übrigen Skripte der Redaktion werden mit derselben Regel geprüft und Funde behoben; Funde in Dateien anderer Zeilen gehen an den Codeboss.
- **#592, Aufteilung:** Die Studioseite zieht ohne sonstige Änderung nach `studio-seite.js`. Erst der Fehlerbehebungs-Commit, dann das Verschieben, damit der Fehler nachvollziehbar bleibt.
- **#593, Aufteilung:** OM-A baut den Weg „Folge ohne Meldungen“ (Abschnittsart, Stoffquelle je Sendungstyp, eigene Freigaberegeln, ausgeblendete Felder) mit Filtern, an die sich die Typen hängen. Alle vorhandenen Sendungstypen ergeben denselben Sprechtext und dieselben Prüfungen wie vorher (Test). Die KI-Kennzeichnung bleibt Pflicht.
- **#593 (SP-A):** Erste Fassung mit eigener Liste, Bauernregeln-API, Beleidigungs-API (nur mit eigener Einschaltung und Freigabe je Spruch), KI (abschaltbar), Import einer fortune-Datei und Abruf über die OpenHands-Sandbox. Die Auswahl aus alten Sprichwortsammlungen braucht eine Person, die sie prüft; bis Peter jemanden nennt, wird sie nicht mitgeliefert.
- **#589 und #590 (PR-A):** zuerst nur das Akkordeon mit den heutigen Einstellungen. Das Modell je Sendung beim Video ist PR-B.
- **#590, Vorschlag B (OH-C):** Die offenen Punkte zum echten Konto klärt ein Versuch mit dem kostenlosen Modell vor Welle 46, nur mit Peters Ja.
- **#586 (SB-A):** nur nachgestellte Antworten. Die Versuche am echten Konto brauchen Peters Ja samt Höchstbetrag und stehen bis dahin als „nicht live geprüft“.
- **#562, Teil B und C:** #92 kommt ganz in 1.6.7 (Entscheidung Peter, 01.01.2027). Das Gruppenbild mit drei oder vier Personen braucht einen bezahlten Versuch mit Peters Ja; ohne ihn bleibt die Totale leer wie heute.
- **#92 (RP-A, KS-A):** RP-A baut die Kameras (ID, Name, Einstellungsart, Ausschnitt und Zoom für 2D/2.5D, Vorschau, Abweisen ungültiger Werte), KS-A den Schnitt auf Grundlage von DK-A. 3D-Kameras werden nur angeboten, wenn es einen passenden Renderweg gibt; ohne ihn kennzeichnet die Oberfläche das.
- **#561 (SF-A):** Neue Bilder kommen zuerst nur nach Ansehen in eine Sendung; ein durchgefallenes Bild führt ohne automatisches Nachbestellen zu den festen Startbildern; das Outfit wird der Reihe nach aus der Garderobe gewählt.
- **#594 (WE-A):** Vor dem Bau die Parameternamen bei GeoSphere Austria prüfen und einige Orte mit MET Norway vergleichen (kostenlos).
- **#596 (HV-A):** Vor dem Bau den Abruf des Tagesartikels prüfen (kostenlos).
- **#639 (SR-A):** Der Grundbau ist: mehrere Spezialredakteure je Redaktion, Logik beim Anlegen fest, jede Sondersendung nennt ihren. Die Logiken Spruch, Wetter und „Heute vor … Jahren“ werden angehängt, ob ihre Sendungstypen schon gemergt sind oder nicht. Bestehende Sendungen laufen nach dem Update ohne Handgriff weiter (Test). FC-A, WR-A und PA-A melden ihre Logik an derselben Stelle an.
- **#595 (FC-A):** Die Ausnahme für falsche Aussagen gilt nur für diesen Typ; alle anderen Ausgaben sperren sie weiter (Test).
- **#640 (Q-A):** Punkt 3 (Sperre für Wetter-Skriptläufe) wird erst mit #637 gebraucht.
- **#591:** Die Lampen erscheinen zuerst nur in der Redaktion.

Für alle Zeilen: nachgestellte Antworten, **kein bezahlter Aufruf**. Was sich nur mit echtem Dienst prüfen lässt, steht im PR als „nicht live geprüft“ und in der Gesamtabnahme bei Peter.

## 5. Ablauf

Annahme, bis Peter etwas anderes sagt: wie bei 1.6.5 ([Feinplanung 1.6.5](feinplanung-1.6.5.md), Abschnitte 5 und 6). Coder und Merger bei OpenHands, Codeboss bei Claude, 3-Minuten-Takt, nur das kostenlose Modell.

- **Je Zeile ein eigenes offenes Issue.** Wo eine Zeile nur einen Teil eines Issues baut (OM-A, OH-C, PR-B, RP-A, DK-A, TB-A, SF-A) legt der Codeboss es an, wenn die Welle fällig ist.
- **Gegenlesen** durch den Codeboss vor dem Merge: SB-A, OM-A, PR-A, PR-B, TB-A, SF-A, SR-A, FC-A, PA-A (Rechte, Kosten, Freigaberegeln).
- **Große Zeilen:** Das kostenlose Modell meldet große Aufträge teils mit Lücken als fertig (Erfahrung 1.6.5). Der Codeboss prüft die Abnahmeliste des Issues, bevor er „Gegengelesen“ schreibt, und die Zahlen bei X-A selbst.
- **Freigaben:** Mergen und Release sind nicht freigegeben. Der Codeboss fragt Peter vor dem Bau per Karte und trägt die Antwort in den Arbeitsregeln, Abschnitt 6, ein.
- **Release:** R-A erstellt den Versions-PR. Sein Merge ist die Veröffentlichung. Keine Docker-Images.

## 6. Was Peter vor dem jeweiligen Schritt entscheidet

| Wann | Entscheidung |
|---|---|
| jetzt | Merge dieses Plans; Merge von PR #565 |
| vor Welle 45 | Bau freigeben, mit oder ohne Dauerfreigabe zum Mergen |
| vor Welle 46 | Versuch mit den OpenHands-Modellen (kostenloses Modell); Was bleibt bei #92 (beides entschieden) |
| vor Welle 47 | bezahlter Versuch für das Gruppenbild (#562) |
| vor dem Merge dieses Nachtrags | ob Q-A, FC-A, WR-A und PA-A mit in 1.6.7 gebaut werden |
| jederzeit, ohne Eile | Versuche am echten Konto für die Sandboxen (#586); wer die Sprichwörter prüft (#593) |
