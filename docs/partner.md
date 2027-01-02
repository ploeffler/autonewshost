# Partnerredaktion: Texte anderer Redaktionen

Eine Partnerredaktion ist eine andere Redaktion, ein Verein oder ein Faktencheck-Dienst, dessen
Texte eine Redaktion mitbenutzen darf. Nichts davon kommt von selbst in die Redaktion: jede
Meldung eines Partners entscheidet ein Mensch. Der Bereich heißt **Partner** (Bereich `partner`).

## Was mit einem Partner vereinbart wird

| Feld | Bedeutung |
|---|---|
| `name`, `site`, `contact` | Name, Website und Ansprechpartner |
| `use` | was erlaubt ist: `accept` (übernehmen), `material` (als Material verwenden) oder `link` (nur verlinken) |
| `note` | was sonst vereinbart ist |
| `active` | aus heißt: es kommt nichts mehr herein und nichts geht hinaus |
| `agreement_until` | bis wann die Vereinbarung gilt; danach gilt der Partner als nicht vereinbart |
| `confirms` | ob seine Berichte eine Aussage bestätigen dürfen |
| `images`, `image_credit` | ob seine Bilder mitkommen und wie sie zu nennen sind |

Ohne Angabe ist ein neuer Partner nur verlinkt (`link`) und eingeschaltet. Ein Partner, der
ausgeschaltet ist oder dessen Vereinbarung abgelaufen ist, wird wie „nur verlinken“ behandelt.

## Der Eingang

Der Eingang zeigt, was die Partner in den letzten 30 Tagen geliefert haben, mit dem Stand der
Entscheidung: `new` (offen), `accepted` (übernommen), `worked_in` (eingearbeitet), `linked` (nur
verlinkt) und `rejected` (liegengelassen).

Vier Entscheidungen, ein Weg: `POST /partner/eingang/{id}` mit `action` = `accept`, `work_in`,
`link` oder `reject`, dazu Notiz, Bildautor und Lizenz.

- **Übernehmen** (`accept`) legt einen Entwurf an, der den Partner als Herkunft nennt. Es entsteht
  nie ein veröffentlichter Beitrag; freigegeben wird wie jeder andere Entwurf.
- **Einarbeiten** (`work_in`) schreibt den Text mit der KI der Redaktion in ihrer eigenen Struktur
  neu. Ohne KI-Verbindung, über der Grenze oder bei einer leeren Antwort bleibt der Text als
  Material im Entwurf, und der Grund steht an der Meldung.
- **Nur verlinken** (`link`) legt einen Entwurf an, der auf den Text verweist.
- **Liegenlassen** (`reject`) legt nichts an und merkt sich nur die Entscheidung samt Notiz.

Eine Entscheidung gilt je Redaktion und Meldung: zwei Redaktionen dürfen über denselben Text
verschieden entscheiden. **Über eine Meldung, über die schon entschieden wurde, entscheidet
niemand ein zweites Mal.** Ein zweiter Aufruf antwortet mit 409 und `anh_partner_decided`; es
entsteht kein zweiter Entwurf und kein zweiter KI-Aufruf. Die vier Knöpfe zeigt die Oberfläche
deshalb nur an offenen Meldungen. Eine Entscheidung, die die Vereinbarung nicht deckt, ist
`anh_partner_use` (etwa „übernehmen“ bei einem Partner, der nur verlinkt werden darf).

## Wo die Entscheidungen liegen

In der eigenen Tabelle `anh_partner_items`: Redaktion, Partner, Meldung, Stand, Entwurf, Art und
Grund des Umbaus, Notiz und wer wann entschieden hat. Gelöscht wird sie mit der Redaktion oder beim
Deinstallieren des Plugins; siehe [datenschutz.md](datenschutz.md#was-in-wordpress-gespeichert-wird).

## Material und Sendungen

Nur Texte, über die ein Mensch entschieden hat, stehen einer Sendung als Material zur Verfügung,
und jede mit dem Partner als Herkunft. Die Sendung einer anderen Redaktion sieht die Partner der
einen Redaktion nie.

## Rechte und Wege

- Sehen: `anh_view`; entscheiden: `anh_edit_scripts`; Partner anlegen und Quellen zuweisen:
  `anh_manage_staff`. Ein virtueller Aufruf darf nicht entscheiden.
- Wege und Felder: [rest.md](rest.md#partnerredaktion).
