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

## 5. Aufträge (Version 1.2)

| Zeile | Inhalt | Größe | Abhängig |
|---|---|---|---|
| **M-A** Seite „Sendungen“ | Player mit Playlist, Sendungsinhalte, Nachrichten mit Kennzeichen, Block und fertige Seite | L | S-B (nennt die Sprecher auf der Folgenseite) |
| **M-B** Übersicht im Redaktionssystem | Ereignisse mit Sendungsstatus und Grund, Filter, Suche | M | M-A |

**Abnahme:** Ein Klick in der Playlist wechselt Video, Titel, Inhalte, Untertitel und Transkript ohne neues Laden der Seite. Eine neue Folge erscheint, ohne die laufende Wiedergabe zu unterbrechen (Test). Nicht freigegebene oder zurückgezogene Folgen und Kurzvideos erscheinen nie (Test). Die KI-Kennzeichnung steht bei jedem Eintrag und am Player (Test). Jede nicht gesendete Meldung nennt im Redaktionssystem einen Grund. Die Seite ist mit Tastatur bedienbar und am Handy nutzbar.
