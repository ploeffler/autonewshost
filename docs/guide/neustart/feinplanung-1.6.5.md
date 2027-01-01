# Feinplanung 1.6.5

**Stand:** **wird gebaut** (Entscheidung Peter, 01.01.2027). Dauerfreigabe zum Mergen samt Release: [Arbeitsregeln](../arbeitsregeln.md), Abschnitt 6. Auftrag (Peter, 01.01.2027): „bis zu 1.6.5 feinplanen lassen. 5 coder, alle bei openhands, merge auch dort. codeboss in claude“.

Es gelten die gemeinsamen Regeln der [Feinplanung bis 1.0](feinplanung-wp-plugin-bis-1.0.md), soweit [1.1](feinplanung-1.1.md), [1.2](feinplanung-1.2.md) (Abschnitt 3), [1.5](feinplanung-1.5.md) und diese Datei sie nicht ändern. Pfade ohne Zusatz sind relativ zu `plugin/autonewshost/`, gesichtet am Stand `bb7c679` (v1.6 mit schnelleren Tests); vor jeder Welle erneut prüfen. Namen neuer Dateien und Zeilen sind Vorschläge.

## 1. Umfang

| Zeile | Inhalt | Issue | Größe |
|---|---|---|---|
| S-A | `composer i18n` baut vollständige `.mo` (mit `msgfmt`), Test vergleicht `.po` und `.mo` | #552, Teil 1 | S |
| S-B | Konnektor-Prüfung nennt den wahren Grund, Sitzung wird beendet | #558 | M |
| P-A | Rolle „Produktion“: Videowege je Redaktion, je Sendung abweichend | #563, Teil A | L |
| I-A | Gemeinsamer Bild-Import: mehrere Dateien oder ZIP, Prüfung, Zuordnung | aus #559 und #560 | M |
| F-A | Studio: Flächen im Bild statt Auswahllisten | #562, Teil A | L |
| R-B | Rolle „Skriptredaktion“: Sprachmodell je Redaktion, mit Ersatzmodell, je Sendung abweichend; Oberfläche an der Sendung für beide Rollen | #564 | L |
| ST-A | Assistent „Studio erstellen“, samt Probe mit Person | #559 | L |
| O-A | Outfit-Assistent und Garderobe | #561, Punkte 2 und 3 | L |
| A-A | „Anchor erstellen“ ergänzen | #560 | M |
| OH-A | OpenHands: drei feste Conversations (Prüfen, Schreiben, Video), Namen, Aufräumen | #557, Umsetzung 1, 2, 4 bis 7 | L |
| OH-B | OpenHands: eigene Conversations je Szene, Abschnitte einzeln rendern und zusammensetzen | #557, Umsetzung 3 | L |
| GR-A | Gegenrecherche: alle Grenzen einstellbar, Hinweis verlinkt die sperrende Grenze (nachgetragen, Entscheidung Peter, 01.01.2027) | #576 | M |
| X-A | Übersetzungen (auch die in 1.6 offenen 208 Texte in 22 Sprachen), Doku, Gesamtabnahme | #552, Teil 2 | L |
| R-A | Versions-PR 1.6.5 | – | S |

**Nicht in 1.6.5:** die Punkte, die Peter auf 1.6.7 gelegt hat (#561 Startbilder je Folge, #562 Raumplan und Diskussion, #563 Ton und Bild). Handprüfungen aus 1.5 und 1.6 an offenen Issues bleiben bei Peter.

#557 gehört dazu (Entscheidung Peter, 01.01.2027, Karte „Ja, in 1.6.5“).

#558 ist im Issue als „1.6.1“ vorgeschlagen. Hier ist es Teil von 1.6.5; eine eigene Version 1.6.1 ist nicht geplant.

## 2. Wellen

| Welle | Zeilen | Start, wenn |
|---|---|---|
| 40 | S-A, S-B, P-A, I-A, F-A | Bau freigegeben, dieser Plan gemergt, Zugang geprüft (Abschnitt 6) |
| 41 | OH-A, ST-A, O-A | Welle 40 gemergt, Versuch zu #557 bestanden (Abschnitt 4) |
| 42 | R-B, A-A, OH-B, GR-A | Welle 41 gemergt |
| 43 | X-A | Welle 42 gemergt |
| 44 | R-A | Gesamtabnahme bestanden, Peters Ja zum Release |

Fünf Coder arbeiten nur in Welle 40 gleichzeitig. Danach begrenzen gemeinsame Dateien: R-B baut auf der Karte aus P-A und auf den Conversations aus OH-A auf, OH-B auf OH-A, ST-A auf I-A und F-A, A-A auf I-A, ST-A (Probe im Studio) und O-A (`anchor.js`).

## 3. Dateieigner

| Zeile | Dateien |
|---|---|
| S-A | `composer.json`, `languages/*.mo`, neuer Test |
| S-B | `src/Newsdesk/Connectors/ToolList.php`, `src/Newsdesk/Mcp/` |
| P-A | `src/Render/Core/`, `src/Render/Avatar/Module.php`, `src/Clip/Way.php`, `src/Newsroom/`, neue Karte `assets/redaktion/rollen.js` samt Einbindung in `redaktion.js` |
| I-A | neu `src/Import/`, neu `assets/redaktion/bild-import.js` |
| F-A | `assets/redaktion/sendungen.js`, `szenen.js`, `startbilder.js`, neu `studio-vorschau.js`, `src/Studio/`, `worker/anh_render/cards.py` |
| OH-A | `src/Newsdesk/AI/OpenHands*.php`, `src/Newsdesk/Api/Jobs.php`, `src/Newsdesk/Admin/ConnectionsPage.php` |
| R-B | `src/Newsroom/`, `src/Ai/`, `src/Newsdesk/AI/` (ohne `OpenHandsJobs.php`), `src/Script/`, `src/Clip/Text.php`, `src/Show/`, `src/Rest/Sendungen*.php`, `assets/redaktion/rollen.js`, `sendungen.js` |
| ST-A | `src/Studio/`, `src/Startbild/Prompts.php`, neu `assets/redaktion/studio-assistent.js`, `sendungen.js` |
| OH-B | `src/Render/OpenHands/`, `worker/`, `src/Newsdesk/AI/OpenHandsJobs.php` |
| GR-A | `src/Newsdesk/Check/`, `src/Newsdesk/Connectors/Budget.php`, `src/Newsdesk/Admin/ConnectionsPage.php`, `src/Rest/Gegenrecherche.php`, `src/Rest/Meldungen.php`, `assets/redaktion/meldungen.js`; `redaktion.js` nur für das Sprungziel am Grenzfeld der Redaktion und erst nach dem Merge von A-A |
| O-A | `src/Anchor/`, `assets/redaktion/anchor.js`, `redaktion.js` |
| A-A | `src/Anchor/`, `assets/redaktion/anchor.js`, `redaktion.js` |

`.pot`, `.po`, `.mo`, `readme.txt`, `docs/rest.md` und `docs/datenschutz.md` ändert nach S-A nur X-A. Jede Zeile nennt ihre Texte im PR unter „Doku“ und ergänzt die deutschen JSON-Dateien ihrer eigenen Skripte sofort.

## 4. Zusätze zu den Issues

Die Issues sind die Auftragsbeschreibung. Wo sie Fragen offen lassen, gilt bis zu einer anderen Entscheidung von Peter ihr eigener Vorschlag:

- **#563 und #564, je Sendung** (Entscheidung Peter, 01.01.2027: „je sendung konfigurierbar machen“): Die Auswahl gilt je Redaktion als Vorgabe und ist je Sendung abweichend einstellbar (Sendung vor Redaktion vor Website). Rechte und Kostenregeln gelten wie je Redaktion. P-A baut die Auflösung samt Vorgabe je Sendung ein, aber keine Oberfläche an der Sendung, weil `sendungen.js` in Welle 40 bei F-A liegt; R-B baut sie in Welle 42 für beide Rollen.
- **#560:** Bildprüfung nur zum Abhaken, keine KI.
- **#561:** Die eingerichtete Text-KI beschreibt das Kleidungsbild, sofern sie Bilder lesen kann, sonst schreibt man selbst.
- **#562:** Der Platz der eingebetteten Figur bleibt im Studio.
- **#564:** R-B kommt nach OH-A; bei OpenHands gibt es ein Schreibmodell für alle Redaktionen an der Conversation „Schreiben“.
- **#557:** Die drei Conversations gelten je Sender. Die festen werden wie im Issue vorgeschlagen erneuert. Vor Welle 41 zeigt ein Versuch am echten Konto mit dem kostenlosen Modell, ob `title`, `parent_conversation_id` mit `sandbox_id` und Löschen wie beschrieben wirken; dafür fragt der Codeboss Peter. Gelöscht wird dabei nur, was der Versuch selbst angelegt hat.
- **#559:** #91 bleibt offen, Peter entscheidet später.

**Nachtrag GR-A** (Peter, 01.01.2027, auf die Frage, ob beide Grenzen der Gegenrecherche in die Oberfläche sollen): „Ja. Und beim Hinweis auch einen link zu dem Limit, das sperrt“. Entschieden von Peter auf einer Karte (01.01.2027, 08:54 UTC): „Soll die Gegenrecherche-Grenzen-Zeile noch in Version 1.6.5?“, Antwort: **„Ja, in 1.6.5“**.

Für alle Zeilen: nachgestellte Antworten, **kein bezahlter Aufruf** (auch keine Bilder bei fal). Was sich nur mit echtem Dienst prüfen lässt, steht im PR als „nicht live geprüft“ und in der Gesamtabnahme bei Peter. X-A übersetzt ohne bezahlten Dienst, mit dem kostenlosen Modell.

## 5. Ablauf mit OpenHands

- **Coder:** je Zeile eine Unterhaltung, höchstens fünf gleichzeitig, Branch `openhands/<Issue>-<zeile>`. Jede Zeile hat ein **eigenes offenes Issue** (S-A und I-A bekommen neue Issues; #552 bleibt für X-A). ANH-CODEBOSS legt sie an, wenn die Welle fällig ist.
- **Merger:** eine weitere OpenHands-Unterhaltung (ANH-MERGE), die nie selbst an einer Zeile gearbeitet hat. Bedingungen: Arbeitsregeln, Abschnitt 6. Sie mergt nur, was eine in `main` stehende Freigabe deckt.
- **Freigabe:** ANH-CODEBOSS fragt Peter vor dem Bau per Karte und trägt die Antwort in Abschnitt 6 der Arbeitsregeln ein. Ein Kommentar im Issue ist keine Freigabe, weil alle Sitzungen unter demselben GitHub-Konto schreiben. Ohne Dauerfreigabe nennt Peter jeden PR.
- **Codeboss (Claude):** legt Issues an, setzt die Labels, verfolgt Stand und PRs, beantwortet Rückfragen mit „AN-OPENHANDS:“, weckt sie (Abschnitt 6), schreibt keinen Code und mergt nicht.
- **Gegenlesen (Vorschlag):** Die PRs von I-A (fremde Archive), P-A, R-B und GR-A (Rechte, Kosten) liest ANH-CODEBOSS vor dem Merge und kommentiert Befunde. Der Merger wartet bei diesen vier auf den Kommentar „Gegengelesen“.
- **Scheitern:** Nach zwei erfolglosen Versuchen hält die Zeile an und Peter entscheidet. Kein stiller Wechsel zu Claude.
- **Grenzen:** nur das kostenlose Modell, Halt bei Kosten über 0, höchstens 30 Läufe und 20 Sandbox-Starts am Tag. Reicht das nicht, verschiebt sich die Welle.

## 6. Wachhalten: der Codeboss im 3-Minuten-Takt

Entscheidung Peter, 01.01.2027: „wenn der codeboss bei claude läuft, ist er davür verantwortlich, dass kein coder und der merge schläft. 3 minuten-takt“.

- **Takt:** Solange eine Welle läuft, prüft ANH-CODEBOSS alle 3 Minuten jede Coder-Unterhaltung und den Merger. Er plant dafür jeweils die nächste einmalige Erinnerung (`send_later`, 3 Minuten); ein wiederkehrender Zeitplan ist in der Regel erst ab einer Stunde möglich. Kein `sleep` und keine Schleife im Zug.
- **Schläft eine Unterhaltung** (pausierte Sandbox oder Stillstand ohne Ergebnis), weckt er sie und sagt ihr, wo sie weitermacht. Eine Unterhaltung, die gerade arbeitet, stört er nicht.
- **Merger:** Er weckt ihn, sobald ein PR einer Zeile offen und grün ist und eine Freigabe ihn deckt, bei I-A, P-A, R-B und GR-A erst nach „Gegengelesen“.
- **Wellen:** Die nächste Welle startet er erst, wenn die vorige gemergt ist.
- **Ende:** Der Takt endet, wenn die Welle gemergt ist oder nur noch Peter fehlt. Das meldet er; er meldet nicht jede Prüfung.
- **Zugang:** aus der Cloud mit `ALL_HANDS_KEY` (nur der Name). Geprüft ist das Wecken einer Sandbox (30.12.2026). Das Anlegen einer Unterhaltung und das Senden einer Nachricht aus der Cloud sind nicht ausprobiert und kommen vor Welle 40 dran.
- **Wecker auf Peters PC:** wird für 1.6.5 nicht verwendet, damit nicht zwei wecken. Der PC muss nicht laufen.
- **Aufwand:** bis zu 480 kurze Prüfungen am Tag auf der Claude-Seite. Die Grenzen bei OpenHands (30 Läufe, 20 Sandbox-Starts am Tag) gelten auch für das Wecken.

Vorab zu prüfen: ob eine OpenHands-Unterhaltung mit ihrem GitHub-Zugang mergen darf. Nicht ausprobiert. Geht es nicht, entscheidet Peter über den Weg, bevor Welle 40 beginnt.

## 7. Release

R-A erstellt den Versions-PR. Sein Merge ist die Veröffentlichung und braucht Peters eigenes Ja („v1.6.5 veröffentlichen“), auch bei einer Dauerfreigabe zum Mergen. Keine Docker-Images.
