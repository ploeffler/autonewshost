# Rechte, Rollen und Freigabe

## Rollen

Menschen haben **je Redaktion** ihre Rollen: Dieselbe Person kann in einer Redaktion freigeben und in einer anderen nur ansehen. Administratoren haben alle Rechte in jeder Redaktion.

| Rolle | Darf |
|---|---|
| Chefredaktion | alles Redaktionelle: Redaktionen, Team, Quellen, Schwerpunkte, Sendungen und Zeiten, Studios, Sprechtexte, Prüfung, Eilmeldungen, Freigeben, Veröffentlichen, Löschen, Protokoll, Kosten, Gegenrecherche starten, [Newsletter](newsletter.md) betreuen |
| Redakteur/in | Sendungen und Zeiten, Sprechtexte, Aussagen beurteilen und neu prüfen lassen, Eilmeldungen, Bilder, Protokoll, Gegenrecherche starten, [Newsletter](newsletter.md) betreuen |
| Skriptredaktion | Sprechtexte ändern, Aussagen beurteilen und neu prüfen lassen, Gegenrecherche starten |
| Produktion | Folgen anfordern, Studios, Bilder, Protokoll |
| Freigabe | Folgen und Beiträge freigeben und ablehnen, Freigabe zurückziehen |
| Beobachter/in | ansehen, Protokoll |
| Betrieb | Folgen anfordern, Protokoll, Kosten; im Backend *Wartung*, Avatar-Grenze, Telegram, Feeds und Social-Media-Kanäle. Zugangsdaten trägt nur ein Administrator unter *Verbindungen* ein. Die Adresse des externen Takts sieht nur, wer auch das Recht für Zeitpläne hat |
| Deep-Search | ansehen, Gegenrecherche starten; keine Aussagen beurteilen, keine Texte ändern, nichts freigeben |

Ansehen dürfen alle Rollen.

Gearbeitet wird im Redaktionssystem unter `/redaktion/`; welcher Weg welches Recht verlangt, steht in [rest.md](rest.md). Ins WordPress-Backend kommen von diesen Rollen nur Betrieb und wer sonst Inhalte der Website bearbeiten darf; alle anderen landen nach der Anmeldung im Redaktionssystem. **Verbindungen** und die meisten übrigen Abschnitte unter **AutoNewsHost** verlangen das WordPress-Recht `manage_options` ([backend.md](backend.md)). Zugangsdaten in Feed-Adressen sieht nur, wer die Quelle ändern darf. Virtuelle Mitarbeiter brauchen die Skriptrechte für Freigabe und zweite Prüfung. Die Rollen lassen sich mit dem Filter `anh_roles` ändern.

Die vergebenen Rechte heißen `anh_view`, `anh_manage_settings`, `anh_manage_newsrooms`, `anh_manage_staff`, `anh_manage_shows`, `anh_edit_scripts`, `anh_review_scripts`, `anh_approve_episodes`, `anh_publish_episodes`, `anh_delete_episodes`, `anh_manage_schedule`, `anh_trigger_breaking`, `anh_run_jobs`, `anh_view_costs`, `anh_manage_distribution`, `anh_view_log`, `anh_manage_studio`, `anh_manage_media`, `anh_counter_research`.

### Gegenrecherche und die Rolle „Deep-Search“

- Gesucht wird nur, wenn eine Redaktion **Einzelmeldungen gegenprüfen** unter **Redaktion → Profil → Gegenrecherche** einschaltet. Sie bekommt dabei ein virtuelles Teammitglied mit der Rolle *Deep-Search*, falls sie noch keines hat. Name und Beschreibung lassen sich im Team ändern. Neue Redaktionen haben von sich aus keines.
- Ist dieses Mitglied deaktiviert, wartet die Gegenrecherche, auch die von Hand gestartete. Die Einstellung nennt den Grund.
- An der Meldung stehen Suchwörter, Treffer, Gründe, Kosten und wer gesucht hat, mit dem Hinweis „virtuell“; das Protokoll hält beides fest.
- **Gegenrecherche starten** verlangt das Recht `anh_counter_research` in einer Redaktion der Meldung, die den Schalter an hat. Rechte je Ressort für das Prüfen gelten auch hier. Das Update auf 1.5 gibt das Recht allen, die bisher `anh_review_scripts` hatten.
- Einen Entwurf, zu dem niemand sonst berichtet, gibt nur ein Mensch frei, kein virtuelles Teammitglied.

## Zuordnung zu Redaktionen

Unter **Redaktion → Team → Menschen (optional)** wird eine Person mit Benutzername oder E-Mail-Adresse zugeordnet und bekommt dort mindestens eine Rolle für diese Redaktion. Die Liste zeigt je Person ihre Rollen in dieser Redaktion; aufgeklappt lassen sie sich ändern. Wer aus früheren Versionen ohne Rolle zugeordnet ist, steht dort mit „ohne Rolle, kein Zugang“ und kann eine Rolle bekommen oder entfernt werden.

### Wer Rollen vergeben darf

- **Administratoren** immer, in jeder Redaktion. Ebenso, wer die Redaktion verwaltet und das WordPress-Recht hat, Benutzerrollen zu ändern.
- **Die Chefredaktion** erst, wenn ein Administrator in dieser Redaktion **Chefredaktion darf Menschen zuordnen und Rollen ändern** einschaltet (voreingestellt aus, nur für Administratoren sichtbar). Genau genommen gilt das für alle, die das Recht haben, diese Redaktion zu verwalten.

Die Chefredaktion vergibt nie mehr Rechte, als sie in dieser Redaktion selbst hat; *Betrieb* gehört darum nicht zu ihren Rollen. Nicht ändern oder entfernen kann sie sich selbst, Administratoren und Menschen mit Rechten, die ihr fehlen. Virtuelle Mitarbeiter vergeben keine Rollen. Dieselben Regeln gelten für Einladungen und über REST.

### Was sonst gilt

- **Aus der Redaktion entfernt:** Der Zugang zu dieser Redaktion endet sofort.
- **Was zu keiner Redaktion gehört** (etwa Zeitpläne ohne Sendung oder *Wartung*): Hier zählt, was jemand in irgendeiner Redaktion darf.
- **Neue Redaktion:** Wer sie anlegt, hat dort die Rolle, die das erlaubt.
- **Rechte je Ressort** (**AutoNewsHost → Website**) kennen keine Redaktion. Dort zählt eine Rolle, wenn jemand sie in irgendeiner Redaktion hat.
- **Rechte aus anderen Quellen**, also `anh_…`-Rechte einer eigenen WordPress-Rolle oder direkt am Konto, gelten in jeder Redaktion, der die Person zugeordnet ist. Ein am Konto ausdrücklich verweigertes Recht bleibt verweigert.

### Export und Import

Die Exportdatei (**AutoNewsHost → Wartung → Daten und Sicherung**) enthält je Redaktion die E-Mail-Adressen der Menschen und ihre Rollen, wenn ein Administrator exportiert. Der Import übernimmt sie nur mit dem Häkchen **Auch die Rollen von Menschen übernehmen** und nur für Konten, die es schon gibt; sie ersetzen die bisherigen Rollen in der Redaktion. Er legt niemanden an und meldet, wie viele Adressen kein Konto haben. Der Schalter für die Chefredaktion ist nicht in der Datei.

### WordPress-Rollen „Autonewshost: …“

Bis Version 1.3 standen die Rollen am WordPress-Konto und galten in allen Redaktionen der Person. Seit 1.4 stehen sie je Redaktion. Das Update übernimmt sie von selbst: Jede Person bekommt in jeder ihrer Redaktionen, auch in deaktivierten, die Rollen, die sie hatte. Niemand hat danach mehr oder weniger Rechte. Wer eine Rolle, aber keine Redaktion hatte, behält sie für das, was zu keiner Redaktion gehört, bis ihm eine Rolle in einer Redaktion gegeben wird.

- Die alten WordPress-Rollen bleiben am Konto stehen, geben aber keine Rechte mehr. Eine solche Rolle unter **Benutzer** zu vergeben, ändert für übernommene Personen nichts; Rollen werden unter **Redaktion → Team** vergeben.
- Wird eine solche Rolle unter **Benutzer** entzogen, endet sie in allen Redaktionen.
- **Zurück auf 1.3:** Dann gelten wieder die WordPress-Rollen und die Zuordnungen von damals, ohne die inzwischen entzogenen. Niemand hat mehr als vor dem Update; neue Zuordnungen und Rollen fehlen dort. Nach einem erneuten Update auf 1.4 gelten wieder die Rollen aus 1.4.

Für Entwickler: `Autonewshost\Roles\Assignments` liest und schreibt die Rollen, `Matrix::allowed()` prüft ein Recht in einer Redaktion, und `current_user_can( 'anh_…' )` fragt ohne Redaktion.

## Virtuelle Mitarbeiter

Sie haben eine Rolle in ihrer Redaktion (dazu *Moderation* ohne Rechte und *Deep-Search* nur für die Gegenrecherche) und handeln über ein internes Dienstkonto je Redaktion. Dieses Konto hat keine WordPress-Rolle und kein nutzbares Passwort; Anmeldung, Passwort-Reset und Anwendungspasswörter sind gesperrt, auch solange der Nachrichtenteil ruht.

## Moderation

Moderationsfiguren sind virtuelle Mitarbeiter mit der Rolle *Moderation*.

- **Redaktion → Team:** anlegen, umbenennen, Bilder, *Stimme*, *Erscheinungsbild in Videos*, *Beschreibung des Aussehens*, *Sendetage*, deaktivieren.
- **Sendungen → Moderationsfiguren:** je Sendung die Personen und der Wechsel: *Immer die erste* oder *Abwechselnd, Folge für Folge*. Ohne Auswahl gelten alle der Redaktion.

Wer deaktiviert ist oder an dem Tag nicht auftritt, wird ersetzt; kann keine der ausgewählten Personen, springt eine andere der Redaktion ein. Die Folgenseite nennt Moderation und Redaktion. Die Stimme wirkt beim Weg *local*; der Weg *openhands* nutzt eine Stimme je Sprache. Die Beschreibung des Aussehens wird noch nicht an die Erzeugung übergeben, und *Export* enthält diese Angaben noch nicht.

## Ton und Bild je Redaktion

Unter **Redaktion → Team → Produktion** stehen zwei Karten, die für die ganze Redaktion gelten; jede Sendung kann davon abweichen. Es gilt: Sendung vor Redaktion vor Website. Die Wahl einer Redaktion zählt nur, solange sie ein aktives Mitglied *Produktion* hat.

- **Stimme:** *Wie die Website* (der Sprachdienst der Verbindungen, Piper springt ein, wenn er nicht kann), *Sprachdienst* (kostenpflichtig, Piper springt ein) oder *Piper auf diesem Server* (es wird nie Sprache bestellt, auch nicht nach einem Fehler). Ohne Piper-Stimme hat die Folge dann keinen Ton. Ein Video des Avatardienstes bringt seinen eigenen Ton mit.
- **Bilddienst:** *Wie die Website*, *kein Bilddienst* (es wird kein Bild bestellt) oder einer der eingerichteten Bilddienste. Es wird nie stillschweigend gewechselt: Ist der gewählte Dienst weg oder am Limit, sagt die Meldung das, statt einen anderen zu nehmen. Gehört eine Meldung zu mehreren Redaktionen, gilt deren Wahl nur, solange sie übereinstimmen.
- Startbilder einer Sendung entstehen mit fal. Eine Redaktion ohne eigene Wahl behält fal; *kein Bilddienst* bestellt auch keine Startbilder, und ein anderer Bilddienst kann sie nicht machen, weil er sie nicht baut.

Eine Wahl, die Geld kostet, schaltet nur ein Administrator ein; ändern dürfen sie, wer das Team verwaltet, an der Sendung, wer die Sendungen verwaltet.

## Freigabestufen

Feld *Freigabe* der Sendung, Abschnitt *Freigeben*:

| Stufe | Wirkung |
|---|---|
| Vollautomatisch | virtuelle Freigabe, nur die zwingenden Regeln |
| Automatisch mit Prüfregeln (Standard) | virtuelle Freigabe, alle Regeln |
| Entwurf für Menschen | bleibt Entwurf, ein Mensch entscheidet |
| Freigabe durch eine Person erforderlich | wartet auf Freigabe durch einen Menschen |

Unter **Redaktion → Profil → Freigabe der Folgen** kann eine Redaktion eine strengere Mindeststufe und eine eigene Stufe für Eilmeldungen setzen; es gilt immer die strengere. Im Abschnitt *Freigeben* der Sendung stehen außerdem: *Stufe für Eilmeldungen*, *Wenn eine Regel nicht erfüllt ist* (*Als Entwurf behalten*, *Verwerfen und weitermachen*, *Neu schreiben, danach als Entwurf behalten*), die zweite Prüfung durch ein weiteres virtuelles Teammitglied und die *Höchstzahl freigegebener Folgen pro Tag*. Das *Tageslimit in USD* steht unter *Budget*.

Die Regeln *Sprechtext vollständig und unverändert*, *KI-Kennzeichnung vorhanden*, *Sendung und Redaktion aktiv* und *keine als falsch bewertete Aussage* kann auch ein Mensch nicht übergehen. Freigaben gelten für genau eine Fassung des Sprechtexts. Beurteilt die Redaktion eine Aussage später als *falsch*, wird die Folge nicht mehr erzeugt bzw. ihr Beitrag wieder auf Entwurf gesetzt (geprüft werden die 100 neuesten veröffentlichten Folgen).

Das Protokoll je Folge zeigt, ob eine Entscheidung virtuell oder von einer Person kam.
