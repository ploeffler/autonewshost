# Rechte, Rollen und Freigabe

## Rollen

Menschen haben **je Redaktion** ihre Rollen: Dieselbe Person kann in einer Redaktion freigeben und in einer anderen nur ansehen. Administratoren haben alle Rechte in jeder Redaktion.

| Rolle | Darf |
|---|---|
| Chefredaktion | alles Redaktionelle: Redaktionen, Team, Quellen, Schwerpunkte, Sendungen und Zeiten, Studios, Sprechtexte, Prüfung, Eilmeldungen, Freigeben, Veröffentlichen, Löschen, Protokoll, Kosten |
| Redakteur/in | Sendungen und Zeiten, Sprechtexte, Aussagen beurteilen und neu prüfen lassen, Eilmeldungen, Bilder, Protokoll |
| Skriptredaktion | Sprechtexte ändern, Aussagen beurteilen und neu prüfen lassen |
| Produktion | Folgen anfordern, Studios, Bilder, Protokoll |
| Freigabe | Folgen und Beiträge freigeben und ablehnen, Freigabe zurückziehen |
| Beobachter/in | ansehen, Protokoll |
| Betrieb | Folgen anfordern, Protokoll, Kosten; im Backend *Wartung*, Avatar-Grenze, Telegram, Feeds und Social-Media-Kanäle. Zugangsdaten trägt nur ein Administrator unter *Verbindungen* ein. Die Adresse des externen Takts sieht nur, wer auch das Recht für Zeitpläne hat |

Ansehen dürfen alle Rollen.

Gearbeitet wird im Redaktionssystem unter `/redaktion/`; welcher Weg welches Recht verlangt, steht in [rest.md](rest.md). Ins WordPress-Backend kommen von diesen Rollen nur Betrieb und wer sonst Inhalte der Website bearbeiten darf; alle anderen landen nach der Anmeldung im Redaktionssystem. **Verbindungen** und die meisten übrigen Abschnitte unter **AutoNewsHost** verlangen das WordPress-Recht `manage_options` ([backend.md](backend.md)). Zugangsdaten in Feed-Adressen sieht nur, wer die Quelle ändern darf. Virtuelle Mitarbeiter brauchen die Skriptrechte für Freigabe und zweite Prüfung. Die Rollen lassen sich mit dem Filter `anh_roles` ändern.

Die vergebenen Rechte heißen `anh_view`, `anh_manage_settings`, `anh_manage_newsrooms`, `anh_manage_staff`, `anh_manage_shows`, `anh_edit_scripts`, `anh_review_scripts`, `anh_approve_episodes`, `anh_publish_episodes`, `anh_delete_episodes`, `anh_manage_schedule`, `anh_trigger_breaking`, `anh_run_jobs`, `anh_view_costs`, `anh_manage_distribution`, `anh_view_log`, `anh_manage_studio`, `anh_manage_media`.

## Zuordnung zu Redaktionen

Unter **Redaktion → Team → Menschen (optional)** wird eine Person mit Benutzername oder E-Mail-Adresse zugeordnet und bekommt dort ihre Rollen für diese Redaktion. Rollen vergeben geht nur mit dem WordPress-Recht, Benutzerrollen zu ändern (in der Regel Administratoren); eine Redaktionsrolle allein kann keine Rechte vergeben. Wer ohne dieses Recht jemanden zuordnet, ordnet ohne Rolle zu.

- **Letzte Rolle entzogen oder aus der Redaktion entfernt:** Der Zugang zu dieser Redaktion endet sofort.
- **Was zu keiner Redaktion gehört** (etwa Zeitpläne ohne Sendung oder *Wartung*): Hier zählt, was jemand in irgendeiner Redaktion darf.
- **Neue Redaktion:** Wer sie anlegt, hat dort die Rolle, die das erlaubt.
- **Rechte je Ressort** (**AutoNewsHost → Website**) kennen keine Redaktion. Dort zählt eine Rolle, wenn jemand sie in irgendeiner Redaktion hat.
- **Rechte aus anderen Quellen**, also `anh_…`-Rechte einer eigenen WordPress-Rolle oder direkt am Konto, gelten in jeder Redaktion, der die Person zugeordnet ist. Ein am Konto ausdrücklich verweigertes Recht bleibt verweigert.

### WordPress-Rollen „Autonewshost: …“

Bis Version 1.3 standen die Rollen am WordPress-Konto und galten in allen Redaktionen der Person. Seit 1.4 stehen sie je Redaktion. Das Update übernimmt sie von selbst: Jede Person bekommt in jeder ihrer Redaktionen, auch in deaktivierten, die Rollen, die sie hatte. Niemand hat danach mehr oder weniger Rechte. Wer eine Rolle, aber keine Redaktion hatte, behält sie für das, was zu keiner Redaktion gehört, bis ihm eine Rolle in einer Redaktion gegeben wird.

- Die alten WordPress-Rollen bleiben am Konto stehen, geben aber keine Rechte mehr. Eine solche Rolle unter **Benutzer** zu vergeben, ändert für übernommene Personen nichts; Rollen werden unter **Redaktion → Team** vergeben.
- Wird eine solche Rolle unter **Benutzer** entzogen, endet sie in allen Redaktionen.
- **Zurück auf 1.3:** Dann gelten wieder die WordPress-Rollen und die Zuordnungen von damals, ohne die inzwischen entzogenen. Niemand hat mehr als vor dem Update; neue Zuordnungen und Rollen fehlen dort. Nach einem erneuten Update auf 1.4 gelten wieder die Rollen aus 1.4.

Für Entwickler: `Autonewshost\Roles\Assignments` liest und schreibt die Rollen, `Matrix::allowed()` prüft ein Recht in einer Redaktion, und `current_user_can( 'anh_…' )` fragt ohne Redaktion.

## Virtuelle Mitarbeiter

Sie haben eine Rolle in ihrer Redaktion (dazu *Moderation* ohne Rechte) und handeln über ein internes Dienstkonto je Redaktion. Dieses Konto hat keine WordPress-Rolle und kein nutzbares Passwort; Anmeldung, Passwort-Reset und Anwendungspasswörter sind gesperrt, auch solange der Nachrichtenteil ruht.

## Moderation

Moderationsfiguren sind virtuelle Mitarbeiter mit der Rolle *Moderation*.

- **Redaktion → Team:** anlegen, umbenennen, Bilder, *Stimme*, *Erscheinungsbild in Videos*, *Beschreibung des Aussehens*, *Sendetage*, deaktivieren.
- **Sendungen → Moderationsfiguren:** je Sendung die Personen und der Wechsel: *Immer die erste* oder *Abwechselnd, Folge für Folge*. Ohne Auswahl gelten alle der Redaktion.

Wer deaktiviert ist oder an dem Tag nicht auftritt, wird ersetzt; kann keine der ausgewählten Personen, springt eine andere der Redaktion ein. Die Folgenseite nennt Moderation und Redaktion. Die Stimme wirkt beim Weg *local*; der Weg *openhands* nutzt eine Stimme je Sprache. Die Beschreibung des Aussehens wird noch nicht an die Erzeugung übergeben, und *Export* enthält diese Angaben noch nicht.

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
