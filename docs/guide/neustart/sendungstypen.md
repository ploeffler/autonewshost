# Sendungstypen, mehrere Moderatoren, virtuelle Diskussion

Stand 29.12.2026. Nur Planung, kein Code. Gelesen am Stand von `main` (`25ea93b`), nicht gestartet.

## 1. Entschieden und offen

**Wunsch von Peter (29.12.2026):** neue Sendungstypen, wählbare Anzahl der Moderatoren, „virtuelle Diskussion“.

**Offen, Entscheidung bei Peter:**

1. Was die Teilnehmer einer virtuellen Diskussion sagen dürfen (Abschnitt 4).
2. Wann gebaut wird (Abschnitt 6).

Alles Übrige ist ein Vorschlag.

## 2. Stand heute

- Sendungstypen gibt es als „Format“: Hauptausgabe, Kurzupdate, Wochenrückblick, Eilausgabe. Sie sind fest eingebaut (`assets/show-formats/`) und legen Länge, Zahl der Meldungen und Ablauf fest.
- Eine Sendung kann mehrere Moderatoren haben, aber nur im Wechsel von Folge zu Folge. In einer Folge spricht immer genau einer (`Staff\Speaker`).
- Der Sprechtext ist eine Folge von Abschnitten ohne Angabe, wer spricht (`Script\Segment`).
- Das Render-Skript kann schon bis zu fünf Moderationsbilder je Folge, zeigt aber je Abschnitt nur eines und spricht alles mit **einer** Stimme.
- Für Deutsch ist nur **eine** Stimme lizenzrechtlich geklärt (`docs/lizenzen.md`, Abschnitt 6).

## 3. Sendungstypen

Der Begriff in der Oberfläche wird „Sendungstyp“ statt „Format“. Er bleibt eine Eigenschaft der Sendung, ohne eigenen Bereich und ohne neuen Menüpunkt. Er liefert Standardwerte; Länge und Zahl der Meldungen bleiben je Sendung änderbar.

| Sendungstyp | Moderatoren | Länge | Stoff | Ablauf |
|---|---|---|---|---|
| Hauptausgabe (vorhanden) | 1 bis 2 | 5 Min. | bis 8 Meldungen | wie bisher |
| Kurzupdate (vorhanden) | 1 | 1,5 Min. | bis 3 Meldungen | wie bisher |
| Wochenrückblick (vorhanden) | 1 bis 2 | 10 Min. | bis 12 Meldungen | wie bisher |
| Eilausgabe (vorhanden) | 1 | 1 Min. | 1 Meldung | wie bisher |
| **Themensendung** (neu) | 1 bis 2 | 8 Min. | ein Schwerpunkt, bis 5 Meldungen dazu | Einführung, was belegt ist, was offen ist, Ausblick auf bekannte Termine |
| **Presseschau** (neu) | 1 bis 2 | 5 Min. | bis 4 Meldungen mit mehreren Quellen | je Meldung: worin die Quellen übereinstimmen und worin nicht |
| **Fachgespräch** (neu) | 2 | 6 Min. | 1 bis 2 Meldungen | Moderator fragt, virtueller Fachredakteur antwortet |
| **Virtuelle Diskussion** (neu) | 3 bis 4 | 10 Min. | eine Meldung oder ein Schwerpunkt | siehe Abschnitt 4 |

Nicht vorgesehen: eine Wettersendung, weil ANH nur amtliche Warnungen und keine Vorhersagedaten hat, und frei baubare Abläufe in der Oberfläche.

### Anzahl der Moderatoren

- In der Sendung wählbar, im Rahmen des Typs. Standard bleibt eins; bestehende Sendungen ändern sich nicht.
- Ausgewählt wird aus dem Team der Redaktion. Hat sie zu wenige aktive Moderatoren, sagt die Oberfläche das beim Einstellen, mit Link zum Team.
- Bei zwei Moderatoren in Nachrichtensendungen sprechen sie die Meldungen abwechselnd. Beim Übergang wird nichts erfunden, also kein Geplauder.
- Fällt ein Moderator aus (deaktiviert), sprechen die übrigen. Bleiben weniger als der Typ braucht, wartet die Folge mit Hinweis unter „Heute“.
- Verschiedene Sprecher brauchen verschiedene Stimmen. Fehlt eine, wartet eine Diskussion; eine Nachrichtensendung läuft mit einem Moderator.

## 4. Virtuelle Diskussion

**Aufbau:** Eine Gesprächsleitung und zwei bis drei Teilnehmer. Einstieg mit dem Stand der Fakten, zwei bis drei Fragerunden, Schluss mit einer Zusammenfassung: Was ist belegt, was ist umstritten, was ist offen.

**Offene Entscheidung: Was dürfen die Teilnehmer sagen?**

| Möglichkeit | Bedeutung | Folge |
|---|---|---|
| **A. Nur belegte Positionen (Vorschlag)** | Jeder Teilnehmer vertritt eine Sicht, die in den Quellen vorkommt, und nennt, von wem sie stammt | passt zur Faktenprüfung; Themen ohne belegte Gegenposition eignen sich nicht |
| B. Auch eigene Argumente der KI | Teilnehmer argumentieren frei, erkennbar als KI-Meinung | lebhafter; die Argumente sind nicht belegbar, und der Abgleich mit den Quellen greift dafür nicht |

Regeln, die in beiden Fällen gelten:

- **Keine realen Personen.** Teilnehmer sind virtuelle Mitglieder des Teams mit eigenem Namen. Aussehen, Stimme und Rolle ahmen niemanden nach. Aussagen realer Personen werden nur als Zitat aus der Quelle wiedergegeben, nie von einem Teilnehmer in Ich-Form.
- **Kennzeichnung:** Zu Beginn und am Ende wird gesagt, dass die Teilnehmer virtuell sind und das Gespräch von KI erstellt wurde. Name und „virtuell“ stehen bei jedem Sprecher im Bild. Beides ist nicht abschaltbar.
- **Tatsachen nur aus den Meldungen.** Jeder Beitrag verweist intern auf die Aussagen, auf die er sich stützt, und läuft durch den bestehenden Abgleich (`Script\Guard`). Als falsch bewertete Aussagen kommen nicht vor, umstrittene nur als umstritten.
- **Keine falsche Ausgewogenheit.** Ist etwas amtlich bestätigt oder mehrfach belegt, wird es nicht als offene Streitfrage dargestellt.
- **Eignung:** Die Automatik nimmt nur Themen mit mindestens zwei belegten, unterschiedlichen Positionen. Gibt es keines, entfällt die Folge mit Grund.
- **Freigabe:** Standard ist „Mensch gibt frei“. Die übrigen Stufen bleiben wählbar, damit der Betrieb ohne Menschen möglich bleibt.

## 5. Was dafür gebaut werden muss

| Zeile | Inhalt | Größe |
|---|---|---|
| **S-A** Stimmen | weitere deutsche und englische Stimmen mit geklärter Lizenz finden, Eintrag in `docs/lizenzen.md`; Installation im Skriptpaket. **Zuerst**, weil ohne zweite Stimme alles Weitere nutzlos ist | M |
| **S-B** Sprecher im Sprechtext | `Segment` nennt den Sprecher; `Speaker` vergibt mehrere je Folge; Anzahl und Auswahl in der Sendung; Prüfsumme, Untertitel und Folgenseite nennen die Sprecher | L |
| **S-C** Rendern | Stimme je Abschnitt, mehrere Personen gleichzeitig im Bild, der Sprechende bewegt den Mund, Namenseinblendung; Grenze von 60 Abschnitten anheben | L |
| **S-D** Neue Typen | Themensendung, Presseschau, Fachgespräch: Abläufe, Auswahl des Stoffs, Sprechtext; Umbenennung in „Sendungstyp“ | L |
| **S-E** Virtuelle Diskussion | Eignung des Themas, Positionen aus den Belegen, Gespräch, Prüfung, Kennzeichnung | L |

Reihenfolge: A und B parallel, dann C und D parallel, dann E.

**Grenzen:** Mehrere Stimmen gibt es zunächst nur beim Erzeugen über OpenHands. Der Direktweg in WordPress und externe Avatar-Dienste kennen eine Stimme und bekommen diese Folgen nicht zugeteilt. Kurzvideos entstehen weiter aus einer Meldung mit einem Sprecher.

**Kosten:** Eine Diskussion braucht mehr KI-Aufrufe als eine Nachrichtensendung, weil jede Runde geschrieben und geprüft wird. Die Limits je Sendung gelten unverändert. Gemessen ist noch nichts.

**Abnahme:** Eine Folge jedes neuen Typs entsteht mit Testdaten bis zum fertigen Video. In einer Diskussion sind Sprecher an Stimme, Bild und Namen unterscheidbar. Ein Test belegt, dass eine nicht belegte Tatsache abgelehnt wird und dass die Kennzeichnung nicht entfernbar ist. Bestehende Sendungen ergeben denselben Sprechtext wie vorher.

Der Start-Assistent (W10-K in der [Feinplanung 1.1](feinplanung-1.1.md)) bietet neue Typen von selbst an, weil er die Liste der Typen vom Server liest.

## 6. Zeitpunkt

**Vorschlag: Version 1.2, direkt nach der Abnahme von 1.1.** Sprechtext und Sendungsseite werden gerade in W10-I geändert, dieselben Dateien wie in S-B und S-D. Außerdem würde 1.1, das den Umstieg von Factchecker bringt, um fünf Aufträge länger dauern. Vorziehen lässt sich S-A, weil es nichts davon berührt.
