# Spezialredakteur: eine feste Logik je Sendungstyp

Ein Spezialredakteur ist eine virtuelle Person einer Redaktion, die genau eine Art von Stoff
pflegt: Sprüche, Wetter oder Ereignisse von „Heute vor … Jahren“. Er ist kein Konto: er hat kein
Passwort, erscheint nicht in der Liste der Menschen und meldet sich nirgends an. Die Redaktion
findet ihn im Arbeitsbereich unter **Spezialredakteur** (Bereich `spezial`).

## Was er festlegt

- **Die Logik bleibt.** Wer einen Redakteur anlegt, wählt seine Logik; danach lässt sie sich nicht
  mehr ändern. Ein Aufruf, der eine andere Logik nennt, wird mit `anh_special_logic_fixed`
  abgelehnt. Wer eine zweite Art von Stoff braucht, legt einen zweiten Redakteur an.
- **Die Quellen und Worte hängen an der Sendung, nicht am Redakteur.** Jede Sendung, die den
  Redakteur nennt, hat ihre eigenen Einstellungen: Plätze und Tage beim Wetterbericht, Quellen,
  Auswahl, Wiederholung und Dialekt beim Spruch des Tages, Ton und Wiederholungsjahre bei „Heute
  vor … Jahren“. Ändert die Redaktion eine dieser Einstellungen, gilt sie für alle Sendungen, die
  diesen Redakteur nennen — es gibt keine zweite Stelle, an der dasselbe noch einmal steht.
- **Ohne Sendung kein Stoff.** Ein Redakteur ohne Sendung sammelt nichts ein und kostet nichts.

## Die drei Logiken

| Logik | Quelle | Sendungstyp |
|---|---|---|
| Spruch des Tages (`saying`) | eigene Sammlung und die eingetragenen Spruchquellen | „Spruch des Tages“ |
| Wetterbericht (`weather`) | MET Norway und, für Plätze in Österreich, GeoSphere Austria | „Wetterbericht“ |
| Heute vor … Jahren (`on_this_day`) | der Tagesartikel der Wikipedia in der Sprache der Sendung | „Heute vor … Jahren“ |

Die Logik legt fest, woher der Stoff kommt; sie sagt nichts über die Form der Folge. Diese kommt
wie bei jeder anderen Sendung aus dem Sendungstyp, siehe [sendungstypen.md](sendungstypen.md).

## Rechte

- Sehen: `anh_view` in der Redaktion.
- Anlegen, umbenennen, ein- und ausschalten: `anh_manage_staff` in der Redaktion.
- Die Einstellungen einer Sendung ändern: `anh_manage_shows`.
- Ein virtueller Aufruf (Dienstkonto, KI) darf keinen Redakteur anlegen oder ändern.

## Wege

`GET /spezialredakteure`, `GET /spezialredakteure/logiken`, `POST /spezialredakteure`,
`GET /spezialredakteure/{id}` und `POST /spezialredakteure/{id}`; die Felder stehen in
[rest.md](rest.md#spezialredakteur). Die Einstellungen der drei Sendungstypen stehen unter
`/wetter/{id}`, `/sprueche/{id}` und `/heute-vor/{id}`.
