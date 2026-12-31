# Sendungstypen: Themensendung, Presseschau, Fachgespräch, Diskussion

Der Sendungstyp legt fest, wie eine Folge aufgebaut ist, wie lang sie wird und wie viele Personen sprechen. Man wählt ihn beim Anlegen einer Sendung; Länge und Zahl der Meldungen lassen sich danach je Sendung ändern. Diese Seite beschreibt die vier Typen, die mehr tun, als Meldungen der Reihe nach vorzulesen.

| Sendungstyp | Wofür | Personen | Länge | Meldungen |
|---|---|---|---|---|
| **Themensendung** | ein Schwerpunkt im Überblick | 1 bis 2 | 8 Min. | bis 5 |
| **Presseschau** | was Medien gleich und was sie verschieden berichten | 1 bis 2 | 5 Min. | bis 4 |
| **Fachgespräch** | eine Meldung mit Fragen und Antworten erklären | 2 | 6 Min. | bis 2 |
| **Virtuelle Diskussion** | belegte, gegensätzliche Positionen gegenüberstellen | 3 bis 4 | 10 Min. | 1 |

## Was sie brauchen

- **Themensendung:** einen Schwerpunkt, den man in der Sendung wählt. Gesucht wird in den Meldungen der letzten sieben Tage. Ohne Schwerpunkt oder ohne passende Meldung entfällt die Folge.
- **Presseschau:** Meldungen, über die mindestens zwei Medien berichten.
- **Fachgespräch:** zwei aktive Moderationsfiguren mit verschiedenen Stimmen.
- **Virtuelle Diskussion:** drei oder vier aktive Moderationsfiguren mit verschiedenen Stimmen und eine Meldung der letzten sieben Tage, zu der Medien mindestens zwei verschiedene Positionen im Wortlaut vertreten. Ein Schwerpunkt ist möglich, aber nicht nötig. Was amtlich bestätigt oder mehrfach unabhängig belegt ist, gilt nicht als Streitfrage.

**Sprachen:** Deutsch, Englisch, Französisch, Spanisch und Italienisch.

**Fehlt etwas,** nennt „Heute“ den Grund. Gibt es keine passende Meldung, entfällt die Folge. Fehlt einem Fachgespräch oder einer Diskussion eine Person oder eine eigene Stimme, wartet die Folge darauf; kommt sie nicht, entfällt die Folge.

**Erzeugung:** Folgen mit mehreren Personen entstehen über OpenHands oder den Avatar-Dienst fal.ai, nicht auf dem eigenen Server allein ([renderer.md](renderer.md#mehrere-sprecher)).

## Was gesagt wird

- **Themensendung:** zuerst, was belegt ist, dann, was umstritten oder offen ist, zuletzt Termine, die in den Meldungen stehen.
- **Presseschau:** je Meldung erst, worin die Medien übereinstimmen, dann, worin sie sich unterscheiden.
- **Fachgespräch:** Die erste Person fragt, die zweite antwortet. Zu Beginn wird gesagt, dass beide virtuell sind.
- **Virtuelle Diskussion:** Die Gesprächsleitung nennt den Stand der Fakten und fragt nach höchstens drei strittigen Aussagen. Die übrigen geben je eine Position wieder und nennen die Medien, die sie vertreten. Am Ende steht eine Zusammenfassung. Zu Beginn wird gesagt, dass alle Personen virtuell sind und das Gespräch von einer KI stammt.

Für alle gilt: Umstrittene Aussagen kommen im Wortlaut der Meldung vor und werden als umstritten bezeichnet. Die KI formuliert nur, was die Meldungen hergeben, und jeder ihrer Texte wird mit ihnen verglichen. In der Diskussion spricht niemand für sich selbst oder als reale Person; eigene Argumente der KI gibt es nicht. Die KI-Kennzeichnung lässt sich nicht abschalten ([ki-kennzeichnung.md](ki-kennzeichnung.md)).

## Analyse oder Kommentar als Abschnitt

Jede Sendung außer Kurzupdate und Eilausgabe kann unter **Sendungen › Inhalt** einen Abschnitt einschalten: **Analyse oder Kommentar nach den Meldungen**. Er ist ab Werk aus.

- **Wo er steht:** nach der letzten Meldung und vor der Verabschiedung.
- **Was er aufnimmt:** die erste Meldung der Folge, die nicht allein auf einer einzigen Quelle beruht. Beruhen alle Meldungen der Folge auf einer Quelle allein, entfällt der Abschnitt; die Folge sagt, warum.
- **Analyse oder Kommentar:** Die Analyse ordnet ein, was die Meldungen hergeben. Statt ihrer kann eine benannte Person den Kommentar schreiben; ihre Worte werden je Folge in den Sprechtext eingetragen. Der Abschnitt eines Kommentars wird nur von Menschen freigegeben: Die Sendung braucht dafür **Entwurf für Menschen** oder **Freigabe durch einen Menschen**.
- **Er sagt, was er ist:** „Es folgt eine Analyse.“ beziehungsweise „Es folgt ein Kommentar von …“ steht am Anfang des Abschnitts, und dieser Satz lässt sich nicht wegschreiben. Titel und Kennzeichnung der Folge bleiben die einer Sendung; im Bild steht am Anfang des Abschnitts das Studio.
- **Kein Kurzfilm:** Ein Kurzfilm einer Analyse oder eines Kommentars verlöre die Kennzeichnung im Bild, deshalb gibt es keinen.
- **Kosten:** Der Abschnitt ist ein KI-Aufruf wie eine Analyse; es gelten dieselben Grenzen der Sendung.

## Zwei Moderationen im Bild

Sprechen in einer Sendung zwei Personen (Hauptausgabe, Wochenrückblick, Themensendung, Presseschau, Kommentar und Analyse, Fachgespräch), steht unter **Sendungen › Moderation** eine Einstellung dafür:

- **Abwechselnd** (voreingestellt): wie bisher.
- **Gemeinsam bei Begrüßung und Schluss**: Die erste Person beginnt die Begrüßung mit der KI-Kennzeichnung, die zweite nennt den Sender (und den Schwerpunkt). Beim Schluss sagt die erste den Abschlusssatz, die zweite die Kennzeichnung und die Verabschiedung.
- **Durchgehend gemeinsam**: im Sprechtext dasselbe.

Es kommt kein Satz dazu, und es spricht immer nur eine Person. Ohne Sendernamen und Schwerpunkt bleibt die Begrüßung ein Block; bei Kommentar und Analyse und in Sprachen ohne Abschlusssatz bleibt der Schluss ein Block. Diskussion, Kurzupdate und Eilausgabe haben die Einstellung nicht. Sind Startbilder eingeschaltet, braucht auch die zweite Person eines in der Szene von Begrüßung und Schluss. Zusätzlich gibt es je Szene, in der beide zu sehen sind, ein gemeinsames Bild; es hält keine Folge auf ([studio.md](studio.md#startbilder)).

## Freigabe und Kosten

Neue Diskussionen verlangen ab Werk die Freigabe durch einen Menschen und nehmen auch umstrittene Meldungen auf; beides lässt sich in der Sendung ändern. Gespräche und Diskussionen brauchen mehr KI-Aufrufe als eine Nachrichtensendung. Es gelten dieselben Grenzen der Sendung.
