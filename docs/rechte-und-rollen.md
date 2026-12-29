# Rechte, Rollen und Freigabe

## WordPress-Rollen

Das Plugin legt für Menschen diese Rollen an (Namen mit „Autonewshost: “ davor). Administratoren erhalten alle Rechte und Zugang zu jeder Redaktion.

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

Eine Rolle gilt nur in den Redaktionen, denen eine Person zugeordnet ist: **Redaktion → Team → Menschen (optional)**, Benutzername oder E-Mail-Adresse.

Dort lassen sich auch die Autonewshost-Rollen der Person setzen; sie gelten für die ganze Website. Das geht nur mit dem WordPress-Recht, Benutzerrollen zu ändern (in der Regel Administratoren); eine Redaktionsrolle allein kann keine Rechte vergeben. Andere WordPress-Rollen bleiben unberührt.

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
