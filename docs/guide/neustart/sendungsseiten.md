# Seiten für Videos, Nachrichten und Sendungsinhalte

Stand 29.12.2026. Nur Planung, kein Code. Bau in Version 1.2, Reihenfolge: [Feinplanung 1.2](feinplanung-1.2.md).

## 1. Anlass

**Peter (29.12.2026):** „was auch zu 1.2 kommt: in der alten version gab es ein/zwei sehr gute html-seiten bzgl videos, nachrichten, sendungsinhalten, ... von dort ideen holen“.

Verstanden sind darunter diese beiden Seiten, die es in der Python-Fassung gibt (`legacy/docs/` und im Repository PersonalNewsHost). Eine Bestätigung durch Peter steht aus.

| Seite | Was sie zeigt |
|---|---|
| **Startseite** (`index.html`) | Player, daneben eine Playlist aus Sendungen und Kurzupdates, darunter alle Nachrichten der letzten 24 Stunden |
| **Redaktionsübersicht** (`redaktion.html`) | alle Ereignisse der letzten 24 Stunden mit der Angabe, ob sie in der Sendung waren |

Verwandt ist die Seite „Redaktion und Quellenprüfung“ (`editorial-pipeline.html`) mit Filter, Suche und Belegen je Satz.

## 2. Was daran gut war

**Startseite**

- Ein Klick in der Playlist spielt den Beitrag sofort, ohne Seitenwechsel. Der laufende Eintrag ist markiert.
- Sendungen und Kurzupdates stehen in **einer** zeitlichen Liste, jeweils mit „Video“, „Audio“ oder „Text“, Titel und Uhrzeit.
- Titel, Untertitel und Transkript wechseln mit dem gewählten Beitrag.
- Nachrichten tragen Kennzeichen: „Letzte Sendung · Beitrag 3“ oder „Kurzupdate seit letzter Sendung“. So sieht man, was gesendet wurde und was neu ist.
- Die Seite aktualisiert sich jede Minute selbst, ohne die Wiedergabe zu unterbrechen.
- Eilmeldungen erscheinen einige Stunden lang als Leiste oben.

**Redaktionsübersicht**

- Eine Zeile sagt alles: Stand, letzte Sendung, wie viele Ereignisse darin waren, wie viele nicht und wie viele zurückgestellt sind.
- Ereignisse mit mehreren Medien stehen oben, Einzelmeldungen sind eingeklappt.
- Je Ereignis: Kennzeichen, Kurzfassung, Zahl der Medien, letzte Uhrzeit, Links zu allen Quellen.

## 3. Stand in ANH

Gelesen am Stand von `main` (`48779d4`):

- Jede Folge hat eine Seite mit Player, Kapiteln, Transkript und Quellen (`Episode\View::player()`).
- Der Block „Episode archive“ ist eine einfache Liste mit Titel, Datum und Kennzeichnung. Er spielt nichts ab und zeigt kein Vorschaubild.
- Für Nachrichten gibt es Listen, Startseitenblock und Eilmeldungsleiste.
- Eine gemeinsame Seite für Sendungen, Kurzvideos und Nachrichten wurde nicht gefunden, ebenso kein Hinweis an der Nachricht, in welcher Folge sie vorkam.
- Die Auswahl kennt bereits den Grund, warum ein Ereignis nicht in der Sendung ist (`Selection\Reason`).

## 4. Was übernommen wird (Vorschlag)

**Seite „Sendungen“, öffentlich**

- Player links, Playlist rechts, Nachrichten darunter; am Handy untereinander.
- Die Playlist enthält Folgen und freigegebene Kurzvideos, mit Vorschaubild, Dauer und Art. Filter nach Redaktion und Sendung.
- Unter dem Player stehen die **Inhalte der gewählten Sendung**: die Meldungen in Reihenfolge. Ein Klick auf eine Meldung springt im Video an ihre Stelle, ein zweiter Link führt zum Beitrag.
- Nachrichten zeigen „In der Sendung um 19:00“; der Hinweis springt an die Stelle im Player. Dasselbe Kennzeichen steht auch am einzelnen Beitrag.
- Selbst aktualisierend, ohne die Wiedergabe zu stören. Ohne JavaScript bleibt eine normale Liste mit Links.
- Verfügbar als Block und als fertige Seite, die der Start-Assistent anlegen kann. Der bisherige Block bleibt unverändert.

**Übersicht „Was war in der Sendung?“, im Redaktionssystem**

- Im Bereich „Meldungen“: Kopfzeile mit Zahlen, Ereignisse mit mehreren Medien zuerst, Einzelmeldungen eingeklappt.
- Kennzeichen „In der Sendung“, „Nicht in der Sendung“ und „Zurückgestellt“, jeweils **mit Grund**, zum Beispiel „zu wenig Platz“ oder „schon gesendet“. Den Grund gab es in der alten Übersicht nicht.
- Filter nach Sendung und Folge, Suche, Belege aufklappbar.

**Nicht übernommen:** feste Dateien statt Datenbank, die Beschränkung auf zwei Sendungen und fünf Kurzupdates, technische Angaben wie Prüfsummen.

## 5. Aussehen in Blocksy

**Peter (29.12.2026):** „schaffen wir es, den jetzt sehr ansprechenden stil näher an das blocksy-theme zu bekommen (ähnlich der "Autonewshost" typischen einstellungen, die es dort schon gibt“.

**Vorbild (Peter, 29.12.2026):** „ich meine die heutige redaktion. die ist sehr ansprechend, aber ich glaube nicht blocksy“. Und: „das mit dem heranrücken gilt auch für die redaktion“.

Verstanden als: Der Stil des heutigen Redaktionssystems wird zum Autonewshost-Stil für die ganze Website, wählbar in Blocksy an derselben Stelle wie die vorhandenen Autonewshost-Einstellungen. Das Redaktionssystem behält seinen Charakter und rückt selbst näher an Blocksy. Aus den alten HTML-Seiten kommen nur Aufbau und Funktionen, nicht die Farben.

**Vorhanden** (gelesen am Stand von `main`):

- Im Customizer gibt es den Bereich „Autonewshost“ mit zwei Auswahlen: Startseite (Blocksy oder Autonewshost) und Einzelbeitrag (Blocksy oder Autonewshost). Voreingestellt ist jeweils Blocksy.
- Für die Kopfzeile gibt es eigene Elemente: Eilmeldungen, Ampel, Suche, Schwerpunkte, Sprachen.
- Prüfbericht und Listen übernehmen Schrift und Textfarbe vom Theme, haben aber eigene feste Farben für Bewertungen und reagieren auf die Hell/Dunkel-Einstellung des Geräts. Die Farbpalette von Blocksy nutzen sie nicht.
- Für Folgenseite und Folgenliste gibt es keine Auswahl; sie sehen aus wie normaler Theme-Text.
- Das Redaktionssystem (`/redaktion/`) ist eine eigene Seite, die weder das Theme noch dessen Farben lädt. Der Eindruck von Peter stimmt also: Es ist nicht Blocksy.
- Was seinen Stil ausmacht (`assets/redaktion/redaktion.css`): weiße Fläche, dunkles Nachtblau (`#0b1b2c`) für Navigation und Text, Türkis (`#1fd0ea`) als Akzent, Petrol (`#07647a`) für Links, kräftige enge Überschriften, viel Luft, feine Linien, runde Ecken und große Schaltflächen.

**Vorschlag**

- **Stil als Auswahl:** Im Bereich „Autonewshost“ kommt „Stil“ dazu: „Wie Blocksy“ (Voreinstellung) und „Autonewshost“. Vorlage ist das heutige Redaktionssystem. Der Stil bestimmt Formen, Abstände und Schrift.
- **Farbschema als eigene Auswahl** (Peter, 29.12.2026: „plus farb-schema-wahl in den blocksy einstellungen“), mit Farbfeldern als Vorschau und sofort sichtbar im Customizer. Auswahl und Wirkung wie unten beschrieben sind **bestätigt (Peter, 29.12.2026)**:

| Farbschema | Farben |
|---|---|
| Autonewshost | Nachtblau und Türkis wie heute in der Redaktion |
| Aus Blocksy | die Farbpalette des Themes |
| Rot, Grün, Violett, Neutral | fertige Paare aus dunkler Grundfarbe und Akzent; Farbwerte legt M-C fest |
| Farben des Senders | aus dem Senderstil (N-A), erscheint nur, wenn einer eingerichtet ist |
| Eigene Farben | dunkle Grundfarbe und Akzent selbst wählen; Linkfarbe und Flächen leitet ANH ab |

- **Wirkung des Farbschemas:** auf der Website für Startseite, Beiträge, Folgen, „Sendungen“, Player und die Elemente der Kopfzeile. In der Redaktion für Navigation, Akzente, Links und Schaltflächen, wenn „Auch in der Redaktion verwenden“ eingeschaltet ist; sonst behält sie ihre heutigen Farben.
- **Lesbarkeit:** Reicht der Kontrast eigener Farben nicht, warnt der Customizer und ANH nimmt für Text eine dunklere oder hellere Abstufung.
- **Weitere Auswahlen nach demselben Muster:** „Folgenseite“ und „Seite Sendungen“, jeweils mit Vorschaubild.
- **Gleiche Bausteine überall:** Karten, Kennzeichen, Playlist und Player verwenden gemeinsame Farbvariablen. Ihre Werte kommen aus dem gewählten Farbschema. Voreingestellt ist beim Stil „Wie Blocksy“ das Schema „Aus Blocksy“, beim Stil „Autonewshost“ das gleichnamige. Andere Themes bekommen feste Ersatzwerte.
- **Kopf- und Fußzeile** gehören Blocksy. Damit auch sie passen, bietet ANH an, die Farben in die Blocksy-Palette zu übernehmen, nur auf Klick, mit Sicherung der alten Farben und Rückweg.
- **Redaktionssystem:** Aufbau, Navigation und Aussehen bleiben in der Voreinstellung wie heute. Seine Farben, Schrift, Ecken und Schaltflächen kommen künftig aus denselben gemeinsamen Variablen wie die Website. Im Bereich „Autonewshost“ lässt sich wählen, ob es das Farbschema und die Schrift von Blocksy übernimmt. Es bleibt eine eigene Seite ohne Kopf- und Fußzeile des Themes, damit fremde Theme-Regeln nichts verschieben. Ein sichtbarer Link führt zur Website und zurück.
- **Bewertungsfarben bleiben fest**, in jedem Farbschema, damit ihre Bedeutung gleich bleibt.

**Grenzen:** Eine dunkle Fassung ist nicht vorgesehen. Ein Umschalter hell/dunkel für Besucher gehört in Blocksy zur kostenpflichtigen Pro-Version und wird nicht vorausgesetzt. Ob sich die Blocksy-Palette über eine stabile Schnittstelle setzen lässt, ist nicht geprüft; geht es nicht, bleibt eine Anleitung mit den Farbwerten.

## 6. Aufträge (Version 1.2)

| Zeile | Inhalt | Größe | Abhängig |
|---|---|---|---|
| **M-A** Seite „Sendungen“ | Player mit Playlist, Sendungsinhalte, Nachrichten mit Kennzeichen, Block und fertige Seite | L | S-B (nennt die Sprecher auf der Folgenseite) |
| **M-B** Übersicht im Redaktionssystem | Ereignisse mit Sendungsstatus und Grund, Filter, Suche | M | M-A |
| **M-C** Autonewshost-Stil in Blocksy | Stil, Farbschema mit Vorschau, Auswahlen für Folgenseite und Seite „Sendungen“, gemeinsame Farbvariablen, Übernahme in die Palette | L | M-A, N-A |
| **M-D** Stil im Redaktionssystem | `/redaktion/` auf die gemeinsamen Variablen umstellen, Wahl von Farbschema und Schrift, alle fünf Bereiche samt Anmeldung | M | M-B, M-C |

**Abnahme:** Ein Klick in der Playlist wechselt Video, Titel, Inhalte, Untertitel und Transkript ohne neues Laden der Seite. Eine neue Folge erscheint, ohne die laufende Wiedergabe zu unterbrechen (Test). Nicht freigegebene oder zurückgezogene Folgen und Kurzvideos erscheinen nie (Test). Die KI-Kennzeichnung steht bei jedem Eintrag und am Player (Test). Jede nicht gesendete Meldung nennt im Redaktionssystem einen Grund. Nach dem Update sieht eine bestehende Seite unverändert aus, bis jemand den Stil wählt (Test). Startseite, Beitrag, Folge und „Sendungen“ zeigen im gewählten Stil dieselben Karten und Kennzeichen wie `/redaktion/`. Ein anderes Farbschema ändert alle diese Seiten auf einmal; jedes fertige Schema hat ausreichend Kontrast (Test). In der Voreinstellung sieht `/redaktion/` aus wie vorher (Bildvergleich), auch mit einem anderen Theme als Blocksy; Schrift und Hintergrund haben überall ausreichend Kontrast. Die Seite ist mit Tastatur bedienbar und am Handy nutzbar.

## Quellen

Blocksy, gelesen am 29.12.2026, teils gespeicherte Fassungen: [Farbpalette](https://creativethemes.com/blocksy/docs/general-options/colors/), [Umschalter hell/dunkel](https://creativethemes.com/blocksy/docs/extensions/dark-mode/), [Namen der Farbvariablen](https://gist.github.com/sergiu-radu/e0c8fe3791ec69b6890f0f651ae83c24)
