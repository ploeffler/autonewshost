# Sendungstypen, mehrere Moderatoren, virtuelle Diskussion

Stand 29.12.2026. Nur Planung, kein Code. Gelesen am Stand von `main` (`25ea93b`), nicht gestartet.

## 1. Entschieden

**Wunsch von Peter (29.12.2026):** neue Sendungstypen, wählbare Anzahl der Moderatoren, „virtuelle Diskussion“.

**Entschieden (Peter, 29.12.2026):** gebaut wird in Version 1.2, zusammen mit dem [Start-Assistenten](start-assistent.md).

**Entschieden (Peter, 29.12.2026):** In der virtuellen Diskussion gibt es „nur belegte positionen“ (Abschnitt 4), und „die neu geplanten typen kommen in den nächsten rel.“, also in 1.2.

Der Umfang ist damit verbindlich, die Einzelheiten sind Planung. Reihenfolge mit den übrigen Teilen: [Feinplanung 1.2](feinplanung-1.2.md).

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

### Szene je Abschnitt

Vorgabe je Sendungstyp, wie in Issue #288 beschrieben; in der einzelnen Folge ändert man nur Ausnahmen. Die Zuordnung ist ein Vorschlag und nicht erprobt.

Szenen: **T** Totale des leeren Studios · **P** Moderation am Pult · **B** Pult mit Bildschirm · **Z** zwei Personen am Pult · **I** Gespräch zu zweit · **R** Runde mit allen Teilnehmern · **N** Teilnehmer nah · **E** Eilmeldung

Namen im Render-Auftrag (Feld `scene`, seit Welle 14): T `total`, P `desk`, B `screen`, Z `pair`, I `talk`, R `round`, N `close`, E `breaking`.

| Sendungstyp | Beginn | Hauptteil | Schluss |
|---|---|---|---|
| Hauptausgabe | Begrüßung T, dann P; Schlagzeilen B | Meldung mit Bild B, ohne Bild P | P |
| Kurzupdate | P | Meldung mit Bild B, ohne Bild P | P |
| Wochenrückblick | Begrüßung T, dann P; Schlagzeilen B | Meldung mit Bild B, ohne Bild P; Rückblick B | P |
| Eilausgabe | Ankündigung E | E | E |
| Themensendung | Einführung T, dann P | was belegt ist B; was offen ist P; Ausblick B | P |
| Presseschau | P | je Meldung: Übereinstimmung B, Unterschiede P | P |
| Fachgespräch | T, dann I | Frage und Antwort: N des Sprechenden, dazwischen I | I |
| Virtuelle Diskussion | T, dann R; Stand der Fakten: N der Gesprächsleitung | Beiträge: N des Sprechenden, zu Beginn jeder Runde R | Zusammenfassung N der Gesprächsleitung, dann R |

- **Zwei Moderatoren in Nachrichtensendungen:** Begrüßung und Schluss in Z, die Meldungen einzeln in P oder B mit dem jeweils Sprechenden.
- **Warum Nahaufnahmen im Gespräch:** Die Avatar-Modelle bewegen aus einem Bild nur eine Person zuverlässig; das ist eine Annahme und vor S-C zu prüfen. In I und R spricht deshalb niemand, diese Bilder sind kurze Zwischenbilder.
- **T, I und R** sind Standbilder mit leichter Kamerafahrt, von ANH beim Schneiden erzeugt, ohne Videokosten.
- **Hochformat:** gleiche Zuordnung. Statt R werden zwei Teilnehmer gezeigt, wenn nicht alle ins Bild passen.
- **Kennzeichnung:** Name und „virtuell“ blendet ANH in jeder Szene mit Personen ein.
- **Ersatz, wenn eine Szene fehlt:** T, B und Z werden P; E wird P mit der Einblendung „Eilmeldung“; I wird N. Für N und R gibt es in der Diskussion keinen Ersatz, dort wartet die Folge mit Hinweis.
- **Startbilder:** Jede Szene mit Personen braucht je Person und Format eines, Z, I und R je Besetzung. Sie entstehen beim Anlegen der Sendung, nicht beim Produzieren.

## 4. Virtuelle Diskussion

**Aufbau:** Eine Gesprächsleitung und zwei bis drei Teilnehmer. Einstieg mit dem Stand der Fakten, zwei bis drei Fragerunden, Schluss mit einer Zusammenfassung: Was ist belegt, was ist umstritten, was ist offen.

**Nur belegte Positionen (Entscheidung Peter, 29.12.2026):** Jeder Teilnehmer vertritt eine Sicht, die in den Quellen vorkommt, und nennt, von wem sie stammt. Eigene Argumente der KI gibt es nicht, auch nicht als Einstellung. Themen ohne belegte Gegenposition eignen sich nicht für eine Diskussion.

Weitere Regeln (Vorschlag):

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
| **S-D** Neue Typen | Themensendung, Presseschau, Fachgespräch: Abläufe, Auswahl des Stoffs, Sprechtext; Szene je Abschnitt für alle Typen (mit #288); Umbenennung in „Sendungstyp“ | L |
| **S-E** Virtuelle Diskussion | Eignung des Themas, Positionen aus den Belegen, Gespräch, Prüfung, Kennzeichnung | L |
| **S-F, S-G** Eigenes Video als Baustein | hochgeladenes Video als Abschnitt einer Sendung (#112); Einzelheiten in der [Feinplanung 1.2](feinplanung-1.2.md), Abschnitt 4 | L |

Reihenfolge: A und B parallel, dann C, dann D, dann E; F ganz am Ende von 1.2 ([Feinplanung 1.2](feinplanung-1.2.md): D wartet auf C, weil V-A dazwischen denselben Sprechtext ändert).

**Grenzen:** Mehrere Stimmen gibt es zunächst nur beim Erzeugen über OpenHands. Der Direktweg in WordPress und externe Avatar-Dienste kennen eine Stimme und bekommen diese Folgen nicht zugeteilt. Kurzvideos entstehen weiter aus einer Meldung mit einem Sprecher.

**Kosten:** Eine Diskussion braucht mehr KI-Aufrufe als eine Nachrichtensendung, weil jede Runde geschrieben und geprüft wird. Die Limits je Sendung gelten unverändert. Gemessen ist noch nichts.

**Abnahme:** Eine Folge jedes neuen Typs entsteht mit Testdaten bis zum fertigen Video. In einer Diskussion sind Sprecher an Stimme, Bild und Namen unterscheidbar. Ein Test belegt, dass eine nicht belegte Tatsache abgelehnt wird und dass die Kennzeichnung nicht entfernbar ist. Bestehende Sendungen ergeben denselben Sprechtext wie vorher.

Der Start-Assistent ([start-assistent.md](start-assistent.md)) bietet neue Typen von selbst an, weil er die Liste der Typen vom Server liest.

## 6. Zeitpunkt

Version 1.2, nach der Abnahme von 1.1 (Entscheidung Peter, 29.12.2026). Sprechtext und Sendungsseite werden in 1.1 noch in W10-I geändert, dieselben Dateien wie in S-B und S-D.
