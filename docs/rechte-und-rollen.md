# Rechte, Rollen und Freigabe

## WordPress-Rollen

Das Plugin legt für Menschen diese Rollen an (Namen mit „Autonewshost: “ davor). Administratoren erhalten alle Rechte und Zugang zu jeder Redaktion.

| Rolle | Darf |
|---|---|
| Editor-in-chief | alles Redaktionelle: Redaktionen, Mitarbeiter, Sendungen, Zeitpläne, Freigeben, Veröffentlichen, Löschen, Protokoll, Kosten |
| Editor | Sendungen, Zeitpläne, Protokoll |
| Script editor | ansehen |
| Producer | ansehen, Protokoll |
| Approver | ansehen, Folgen freigeben, ablehnen, Freigabe zurückziehen |
| Observer | ansehen, Protokoll |
| Operations | ansehen, Protokoll, Einstellungen (*Maintenance*; Telegram-Token nur, solange Factchecker aktiv ist, sonst trägt Zugangsdaten nur ein Administrator unter *Connections* ein), Kosten, Verbreitung (Telegram, Feeds); Adresse des externen Takts nur zusammen mit dem Recht für Zeitpläne |

Die Rollendefinitionen enthalten weitere Rechte (Skripte bearbeiten und prüfen, Aufträge ausführen, Studio, Medien, Eilmeldung auslösen). Für Menschen gibt es zu diesen Rechten noch keine Arbeitsoberfläche; virtuelle Mitarbeiter brauchen die Skriptrechte für Freigabe und zweite Prüfung. Die Seite **Settings** verlangt das WordPress-Recht `manage_options`. Die Rollen lassen sich mit dem Filter `anh_roles` ändern.

Die vergebenen Rechte heißen `anh_view`, `anh_manage_settings`, `anh_manage_newsrooms`, `anh_manage_staff`, `anh_manage_shows`, `anh_edit_scripts`, `anh_review_scripts`, `anh_approve_episodes`, `anh_publish_episodes`, `anh_delete_episodes`, `anh_manage_schedule`, `anh_trigger_breaking`, `anh_run_jobs`, `anh_view_costs`, `anh_manage_distribution`, `anh_view_log`, `anh_manage_studio`, `anh_manage_media`.

## Zuordnung zu Redaktionen

Eine Rolle gilt nur in den Redaktionen, denen eine Person zugeordnet ist: **Newsrooms → Redaktion → People (optional)**, Benutzername oder E-Mail-Adresse, **Assign user**.

Unter **Presenters and people → Roles of people** lässt sich eine Person zuordnen und zugleich ihre Autonewshost-Rollen setzen. Das geht nur mit dem WordPress-Recht, Benutzerrollen zu ändern (in der Regel Administratoren); eine Redaktionsrolle allein kann keine Rechte vergeben. Andere WordPress-Rollen bleiben unberührt.

## Virtuelle Mitarbeiter

Sie haben eine Rolle in ihrer Redaktion (dazu *Presenter* ohne Rechte) und handeln über ein internes Dienstkonto je Redaktion. Dieses Konto hat keine WordPress-Rolle und kein nutzbares Passwort; Anmeldung, Passwort-Reset und Anwendungspasswörter sind gesperrt, auch wenn autonewshost wegen fehlendem Factchecker pausiert.

## Moderation

Moderatorinnen und Moderatoren sind virtuelle Mitarbeiter mit der Rolle *Presenter*. Anlegen, Umbenennen, Bilder und Deaktivieren: **Newsrooms → Redaktion**. Unter **Presenters and people**:

- je Person *Voice identifier*, *Appearance* (Beschreibung) und *Days on air*,
- je Sendung die Personen und der Wechsel: *Always the first one* oder *Take turns, episode by episode*. Ohne Auswahl gelten alle der Redaktion.

Wer deaktiviert ist oder an dem Tag nicht auftritt, wird ersetzt; kann keine der ausgewählten Personen, springt eine andere der Redaktion ein. Die Folgenseite nennt Moderation und Redaktion. Die Stimmkennung wirkt beim Weg *local*; der Weg *openhands* nutzt eine Stimme je Sprache. *Appearance* wird noch nicht an die Erzeugung übergeben, und *Export* enthält diese Angaben noch nicht.

## Freigabestufen

Feld *Approval* der Sendung:

| Stufe | Wirkung |
|---|---|
| Fully automatic | virtuelle Freigabe, nur die zwingenden Regeln |
| Automatic with check rules (Standard) | virtuelle Freigabe, alle Regeln |
| Draft for people | bleibt Entwurf, ein Mensch entscheidet |
| Approval by a person required | wartet auf Freigabe durch einen Menschen |

Unter **Episodes → Release settings** kann eine Redaktion eine strengere Mindeststufe und eine eigene Stufe für Eilmeldungen setzen; es gilt immer die strengere. Dort je Sendung außerdem: *Level for breaking news*, *If a rule fails* (*Keep as draft*, *Discard and go on*, *Write again, then keep as draft*), *Second review*, *Approved episodes per day at most*, *AI costs per day at most (USD)*.

Die Regeln *Sprechtext vollständig und unverändert*, *KI-Kennzeichnung vorhanden*, *Sendung und Redaktion aktiv* und *keine als falsch bewertete Aussage* kann auch ein Mensch nicht übergehen. Freigaben gelten für genau eine Fassung des Sprechtexts. Ändert die Redaktion in Factchecker später ein Urteil auf *falsch*, wird die Folge nicht mehr erzeugt bzw. ihr Beitrag wieder auf Entwurf gesetzt (geprüft werden die 100 neuesten veröffentlichten Folgen).

Das Protokoll je Folge zeigt, ob eine Entscheidung virtuell oder von einer Person kam.
