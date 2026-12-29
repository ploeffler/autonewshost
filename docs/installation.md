# Installation und erste Sendung

## Voraussetzungen

| Was | Hinweis |
|---|---|
| WordPress 6.5 oder neuer, PHP 8.1 oder neuer | mit der PHP-Erweiterung `zip` |
| Factchecker (`cross-source-fact-check`) 2.1.0 oder neuer | nicht mehr nötig: Ohne Factchecker sammelt, prüft und veröffentlicht autonewshost Meldungen selbst und versorgt damit die Sendungen. Solange Factchecker aktiv ist, ruht dieser Teil, und die Sendungen bekommen ihre Meldungen von dort. Der Wechsel steht unter [Von Factchecker wechseln](#von-factchecker-wechseln). |
| Eine KI-Verbindung in Factchecker | für Sprechtexte und die zweite virtuelle Prüfung |
| Ein Weg zur Erzeugung | OpenHands-Verbindung in Factchecker oder Piper auf dem eigenen Server, siehe [renderer.md](renderer.md) |
| Ein verlässlicher Cron | siehe unten |

Für Sendungen werden die Schlüssel in Factchecker eingetragen. Ist Factchecker nicht aktiv, werden die Verbindungen für die Prüfung in autonewshost eingetragen; ohne Verbindung und Tageslimit läuft keine kostenpflichtige KI.

## Installieren

1. Factchecker installieren, aktivieren, Quellen und eine KI-Verbindung einrichten.
2. `autonewshost.zip` unter **Plugins → Installieren → Plugin hochladen** einspielen. Es enthält die Render-Skripte (`worker/`) und aktualisiert sich aus den GitHub-Releases. Solange es noch keine Release gibt: das ZIP mit `bin/build-release.sh` selbst bauen ([release.md](release.md)) oder `plugin/autonewshost` nach `wp-content/plugins/autonewshost` und `worker/` in diesen Ordner kopieren.
3. Das Plugin **Autonewshost** aktivieren.

Beim ersten Aufruf legt das Plugin seine Datenbanktabellen, die Rollen und die Redaktion **General** an, mit je einem virtuellen Mitarbeiter pro Rolle.

Ohne Factchecker führt danach der Durchgang **Setup** zur ersten Folge: KI-Verbindung mit Tageslimit, Quellen, Moderator, Sendung, Folge. Die KI-Verbindung wird im Backend unter **Connections** eingetragen; der erste Schritt zeigt ihren Stand und führt dorthin, ein Hinweis auf der Seite führt zurück. Der Hinweis auf dem Dashboard öffnet ihn, später der Link **Setup** in der Liste der Plugins. Er ist Administratoren vorbehalten, lässt sich jederzeit verlassen und wiederholen und liegt unter `/redaktion/#/einrichtung`.

Als fertiger Server mit HTTPS läuft alles im [Portainer-Stack](portainer.md).

Für Entwicklung und Test gibt es einen fertigen Stack: [`docker/dev/compose.yaml`](../docker/dev/compose.yaml) (Aufruf steht oben in der Datei).

## Erste Sendung

Redaktionen, Sendungen und Zeitpläne legt man im Redaktionssystem unter `/redaktion/` an. Was die ganze Website betrifft, steht im Backend unter **AutoNewsHost**; [backend.md](backend.md) nennt zu jeder früheren Seite den neuen Ort. Die Feldnamen unten gelten an beiden Stellen.

1. **Newsrooms:** die Redaktion *General* prüfen oder mit **Add newsroom** eine eigene anlegen. Felder: *Name*, *Description*, *Sections* (Ressorts aus Factchecker, eines je Zeile, leer = alle), *Language* (`de` oder `en`), *Station name*, *Tone*, *Greeting*, *Sign-off*. *Station name*, *Greeting* und *Sign-off* werden gesprochen; *Tone* wird gespeichert, aber noch nicht ausgewertet.
2. **Shows → Add show:** *Title*, *Newsroom*, *Format*, *Length in seconds*, *Maximum number of stories*, *Sections and weights*, *Blocked sources*, *Blocked terms*, *Language*, *Distribution channels*. Unter **Release rules**: *Approval*, *Minimum rating*, *Contradictory*, *Not verifiable*.
3. **Schedule → Add schedule:** *Title*, *Active*, *Fixed times* oder *Every … minutes* mit *Interval from* / *to*, *Weekdays*, *Days without a show*, und unter *Shows* die Sendung auswählen. Zeiten gelten in der Zeitzone der Website.
4. Die Erzeugung einrichten ([renderer.md](renderer.md)).

Formate:

| Format | Ziellänge (Spanne) in Sekunden | höchstens Meldungen | Meldungen aus den letzten |
|---|---|---|---|
| Main edition | 300 (120–900) | 8 | 24 Stunden |
| Short update | 90 (30–180) | 3 | 24 Stunden |
| Breaking news edition | 60 (15–180) | 1 | 6 Stunden |
| Weekly review | 600 (300–1800) | 12 | 7 Tagen |

Eine Sendung im Format *Breaking news edition* entsteht, sobald Factchecker eine Eilmeldung meldet. Sie braucht keinen Zeitplan; ein zugeordneter, abgeschalteter Zeitplan pausiert sie.

Wirkung der *Distribution channels*:

- **Website:** die fertige Folge wird veröffentlicht; ohne sie bleibt der Beitrag ein Entwurf.
- **Feed:** Podcast- und Video-Feed der Sendung, siehe unten. Er listet nur veröffentlichte Folgen, braucht also auch *Website*.
- **Telegram:** Versand an einen Chat, siehe unten.
- **Social media:** noch ohne Wirkung.

## Feeds und Archiv

Der Abschnitt **AutoNewsHost → Website → Feeds and archive** (Recht `anh_manage_distribution`) zeigt die Feed-Adressen je Sendung, legt mit **Create archive page** eine Archivseite mit dem Shortcode `[anh_archive]` an und bestimmt mit *Days an episode stays in archive and feeds*, wie lange Folgen dort stehen (`0` = dauerhaft).

## Telegram

1. Bei Telegram mit *@BotFather* einen Bot anlegen und ihm im Zielchat das Schreiben erlauben.
2. *Bot token* eintragen: unter **Connections → Telegram and social media** (nur Administratoren), solange Factchecker aktiv ist unter **AutoNewsHost → Website → Telegram**. Dort *Default chat* (`@name` oder Zahl) eintragen, den Chat einer Sendung in der Sendung selbst, optional *Delete messages after (hours)*. Token, Standard-Chat und Löschfrist darf nur ändern, wer auch Einstellungen verwalten darf. Der Server braucht die PHP-Erweiterung `openssl`, damit das Token verschlüsselt gespeichert werden kann.
3. In der Sendung den Kanal *Telegram* anhaken.

Mit dem Kanal *Website* wird erst gesendet, wenn die Folge veröffentlicht ist. Freigaben, die älter als 24 Stunden sind, werden nicht nachgeholt. An der Folge steht der Stand; bei Fehlern gibt es **Send again**. Vor erneutem Senden bei *Unclear* den Chat prüfen, sonst kann die Nachricht doppelt erscheinen.

## Cron und Takt

Der **Takt** (WP-Cron-Ereignis `anh_tick`, jede Minute) legt fällige Aufträge an. Schreiben, Erzeugen und Veröffentlichen laufen danach als eigene WP-Cron-Ereignisse. Auf Seiten mit wenig Besuch läuft WP-Cron selten, deshalb einen System-Cron einrichten, der jede Minute dies ausführt:

```bash
wp cron event run --due-now
```

Zusätzlich stoßen den Takt an:

- der Veröffentlichungsschritt von Factchecker,
- `wp autonewshost tick` (legt nur Aufträge an),
- ein externer Cron-Dienst über die Adresse unter **AutoNewsHost → Run → Trigger for shows**. Sie enthält einen geheimen Schlüssel und wird nur Personen gezeigt, die Einstellungen **und** Zeitpläne verwalten dürfen (Standard: Administratoren); **Create a new key** macht die alte Adresse ungültig.

Derselbe Abschnitt zeigt den letzten Takt und warnt, wenn seit mehr als 10 Minuten keiner lief. Verpasste Zeiten werden bis 24 Stunden zurück nachgeholt, je Sendung höchstens eine. Zeiten vor der letzten Änderung eines Zeitplans werden nicht nachgeholt.

## Virtueller Betrieb

Eine Redaktion kommt ohne Menschen aus. Voraussetzungen:

- virtuelle Mitarbeiter für die Rollen (bei *General* vorhanden, bei neuen Redaktionen das Häkchen *Virtual staff*),
- *Approval* der Sendung auf **Fully automatic** oder **Automatic with check rules** (Standard),
- ein Zeitplan, ein funktionierender Takt, eine KI-Verbindung und ein Weg zur Erzeugung.

Ablauf: Takt → Auswahl der Meldungen → Sprechtext → virtuelle Freigabe → Erzeugung → Folge als Beitrag. Findet sich nichts Berichtenswertes, endet die Folge als *Skipped: nothing to report*.

Grenzen je Sendung stehen unter **Episodes → Release settings**: *Approved episodes per day at most* (Standard 24) und *AI costs per day at most (USD)* (Standard 5). Die Kostengrenze zählt nur die KI-Aufrufe, die Factchecker mit Preis meldet, **nicht** die Erzeugung. Dafür ist die Tagesgrenze an der Verbindung nötig, siehe [renderer.md](renderer.md).

## Kosten und Betrieb

Die Seite **Costs and operations** (Recht `anh_view_costs`) zeigt Kosten je Sendung, Folge und Zweck, eine Vorschau der nächsten Läufe, den letzten Takt sowie Fehler und wartende Aufträge. Unter *Limits per show* lassen sich Tages- und Monatsgrenze in USD setzen (Recht für Kosten und zusätzlich für Einstellungen oder Sendungen). Ist eine Grenze erreicht, warten die Aufträge bis zum nächsten Tag; nach zwei Tagen Wartezeit wegen einer Grenze werden sie verworfen. Tagesgrenze `0` pausiert die Sendung, eine leere Monatsgrenze bedeutet keine.

Menschen können jederzeit unter **Episodes** eingreifen: *Approve*, *Reject*, *Withdraw approval*, *Delete*.

## Beiträge und Einbettung

Folgen erscheinen als eigener Beitragstyp unter `/episodes/`. Zum Einbetten gibt es die Blöcke **Episode player** und **Episode archive** sowie die Shortcodes `[anh_episode id="123"]` und `[anh_episodes limit="10" show="45"]`.

## Von Factchecker wechseln

autonewshost übernimmt die Daten eines vorhandenen Factcheckers ab Version 2.2.2. Es kopiert nur; die Daten von Factchecker bleiben unverändert.

1. Datenbank sichern und Factchecker auf 2.2.2 aktualisieren. Factchecker bleibt vorerst **aktiv**.
2. **AutoNewsHost → Maintenance → Migration** öffnen (nur Administratoren). Die Tabelle zeigt je Art, was da ist und was noch fehlt; das Öffnen der Seite schreibt nichts.
3. **Take over now** wählen. Die Seite arbeitet in kurzen Schritten und macht von selbst weiter; nach einem Abbruch geht es mit **Continue** an derselben Stelle weiter. Auf der Kommandozeile: `wp autonewshost takeover` (Probelauf), mit `--apply` zum Kopieren.
4. Meldet die Seite, dass alles übernommen ist, Factchecker gleich deaktivieren und danach löschen. Hat Factchecker inzwischen weitergearbeitet, vorher **Take over again** wählen: Bis zum ersten Start des Nachrichtenteils bringt jeder weitere Lauf die Kopien auf den neuesten Stand; was in autonewshost eingestellt wurde, bleibt.
5. Die Liste **To be done by hand** abarbeiten: neue Adresse für einen externen Cron, Anzeige-Instanzen, neue Anmeldungen (OAuth) unter **Connections**.

Übernommen werden Quellen mit Ordnern (alle in die Redaktion *General*), Ereignisse, Meldungen und Prüfungen mit denselben Nummern, die Prüfdaten der Beiträge, Schwerpunkte, Quellenarchive, Einstellungen, Zähler, Widgets, Theme-Einstellungen sowie Verbindungen und Konnektoren mit ihren Schlüsseln (verschlüsselt). Gibt es eine Feed-Adresse schon, wird die zweite Quelle ausgelassen und in der Liste **Sources left out** genannt.

Wird Factchecker deaktiviert, bevor alles übernommen ist, wartet der Nachrichtenteil und ein Hinweis führt zur Seite **Migration**. Wer die alten Daten nicht braucht, wählt dort **Start without the data**. Sobald der Nachrichtenteil einmal gelaufen ist, lässt sich nichts mehr übernehmen, weil neue Ereignisse sonst dieselben Nummern bekämen wie alte.

## Migration aus der Python-Version

Die Seite **AutoNewsHost → Maintenance → Migration** (nur Administratoren) liest die `config.json` der früheren Python-Version. Ohne Häkchen ist der Lauf ein Trockenlauf, der nichts schreibt und berichtet, was entstehen würde und welche Einstellungen nicht übernommen werden. Zum Importieren die Datei erneut wählen und das Häkchen setzen. Auf der Kommandozeile: `wp autonewshost migrate config.json` (Trockenlauf), mit `--apply` zum Schreiben.

Übernommen werden Redaktion (Name, Sprache, Begrüßung, Abschied), Moderatoren, Sendungen (Titel, Länge, Anzahl der Meldungen, Ressorts, Sperrlisten, Kanäle) und Zeitpläne. Vorhandenes mit gleichem Namen bleibt unverändert. Importierte Zeitpläne sind **ausgeschaltet** und gelten in der Zeitzone der Website; nach der Prüfung in der Sendung einschalten. Feeds verwaltet Factchecker; Studios, Bilder, Telegram-Ziel, Anbieter, Schlüssel und Passwörter werden nicht übernommen.

## Deaktivieren und Deinstallieren

Die Aufbewahrungsfristen sowie Export und Import stehen unter **AutoNewsHost → Maintenance → Data and backup**. Unter **Uninstall** gibt es eine Einstellung: **Remove data when uninstalling the plugin** (Standard: aus). Was sie löscht und was bleibt, steht in [datenschutz.md](datenschutz.md#aufbewahrung-und-löschen).
