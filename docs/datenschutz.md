# Datenschutz: welche Daten wohin gehen

Technische Beschreibung für Betreiber, Stand Version 0.3.0-dev. Keine Rechtsberatung. Impressum, Datenschutzerklärung und Verträge zur Auftragsverarbeitung sind Sache des Betreibers. Was Factchecker selbst abruft und speichert (Feeds, Artikel, Prüfungen), beschreibt dessen Dokumentation.

## Externe Dienste

| Dienst | Wann | Was übertragen wird |
|---|---|---|
| **KI-Verbindung aus Factchecker** (je nach Einrichtung z. B. OpenAI, Anthropic, ein OpenAI-kompatibler Dienst, Ollama auf eigenem Server, OpenHands). Gefragt wird die aktive Verbindung, ersatzweise die weiteren Prüf-Verbindungen. | Sprechtext schreiben; zweite virtuelle Prüfung (*Second review*) | Anweisungen; Titel, Zusammenfassung und Aussagen der Meldung samt Bewertung; bei der zweiten Prüfung der Sprechtext, Titel, Zusammenfassung, Aussagen und die Namen der Medien |
| **OpenHands** (app.all-hands.dev oder eigener Server), über Factchecker | Erzeugung mit dem Weg *openhands* | Auftragstext, die Render-Skripte und `job.json`: Sprechtext, Titel der Sendung, Sprache, Name (und Stimmkennung-Feld, leer) der Moderation, gewählte Figur bzw. Bild der Moderation mit Mundposition, Quellenliste (Titel, Herausgeber, Adresse), Kennzeichnung, interne Nummern. Keine Schlüssel. OpenHands nutzt dafür sein eingestelltes Sprachmodell. |
| **Externer Avatar-Dienst** (ab Werk aus; nur mit installiertem Treiber, Schlüssel, Grenze und Bestätigung), siehe [avatare.md](avatare.md) | Erzeugung von Video | Schlüssel des Kontos, gesamter Sprechtext, Sprache, Sendungstitel, Name und Stimmkennung der virtuellen Moderation, ggf. deren Bild, Kennzeichnung |
| **Telegram** (api.telegram.org, Bot API), nur für Sendungen mit dem Kanal *Telegram* und mit hinterlegtem Token und Chat | Versand einer freigegebenen Folge; Löschen einer Nachricht | Bot-Token, Chat-Kennung, Mediendatei (ist sie zu groß zum Hochladen: ein Link), Sendungstitel mit Uhrzeit, Schlagzeilen, Namen der Medien, Link zur Folge, KI-Kennzeichnung |
| **Paketquellen der Linux-Distribution, PyPI, Hugging Face** | Einrichtung der Sandbox (erster Lauf) bzw. `worker/install.sh` auf dem eigenen Server | nur Abrufe von Paketen und Stimmen (IP-Adresse der Sandbox bzw. des Servers); keine Inhalte |
| **Externer Cron-Dienst** (freiwillig) | Aufruf der Takt-Adresse | der Dienst kennt die Adresse samt Schlüssel; sie kann auch in Server-Logs stehen |

Der Weg *local* (Piper und FFmpeg auf dem eigenen Server) überträgt nichts nach außen.

Soziale Netze werden in dieser Version **nicht** beliefert, auch wenn eine Sendung den Kanal *Social media* angehakt hat.

## Feeds und Archiv

Hat eine Sendung den Kanal *Feed*, sind ihr Podcast- und Video-Feed **öffentlich** abrufbar. Ein Eintrag enthält Titel, Zeitpunkt, KI-Kennzeichnung, Schlagzeilen, Quellen mit Adresse, Mediendatei und Vorschaubild. Das Plugin meldet die Feeds bei keinem Verzeichnis an; wer das tut oder sie abonniert, ruft die Dateien vom eigenen Server ab.

## Besucher der Website

Player, Skripte und Medien kommen vom eigenen Server; das Plugin lädt für Besucher nichts von fremden Servern, setzt keine Cookies und zählt keine Zugriffe. Auch das Standard-Vorschaubild liegt im Plugin. Die Quellenlisten enthalten Links zu den Herausgebern; erst ein Klick baut dorthin eine Verbindung auf. Was Theme, andere Plugins und Hoster erheben, ist davon unberührt.

## Was in WordPress gespeichert wird

- **Inhalte:** Redaktionen, virtuelle Mitarbeiter (Name, Biografie, Stimme, Bilder), Sendungen, Zeitpläne, Sprechtexte, Folgen als Beiträge, Mediendateien und Untertitel in der Mediathek.
- **Über Menschen:** Zuordnung von Benutzern zu Redaktionen (Benutzer-Meta), wer eine Folge freigegeben oder geändert hat (Benutzer-ID in Folge und Protokoll).
- **Telegram:** Bot-Token (verschlüsselt mit den Schlüsseln aus `wp-config.php`; ändern sich diese, neu eingeben), Chat-Kennungen, je Folge der Versandstand mit Chat und Nachrichtennummer.
- **Verbrauch:** je KI-Aufruf und Auftrag Zweck, Verbindung, Kosten, Sendung, Folge, Zeitpunkt.
- **Dienstkonten:** je Redaktion ein gesperrtes Konto mit der Adresse `anh_virtual_actor_<Nummer>@autonewshost.invalid`, an die nie Post geht.

Meldungen können Namen und Angaben zu Personen enthalten. Sie erscheinen in Sprechtext, Untertiteln, Beiträgen und bei den oben genannten Diensten.

## Aufbewahrung und Löschen

Unter **Autonewshost → Maintenance** (Recht `anh_manage_settings`) läuft einmal täglich das Aufräumen. Gelöschtes lässt sich nicht wiederherstellen; `0` bewahrt dauerhaft auf.

| Feld | Standard | kleinster Wert außer 0 |
|---|---|---|
| *Finished jobs (days)* | 30 | 8 |
| *Log entries (days)* | 365 | 8 |
| *Usage records (days)* | 400 | 62 |
| *Media that no published episode shows (days)* | 0 (aus) | 8 |
| *Media of published episodes: Delete them when an episode leaves archive and feeds* | aus | |

- Unter **Feeds and archive** legt *Days an episode stays in archive and feeds (0 = permanently)* fest, wie lange eine Folge in Archiv und Feeds steht (Standard: dauerhaft). Ist zusätzlich *Delete them …* an, wird der Beitrag nach dieser Zeit (mindestens 8 Tage) auf Entwurf gesetzt und seine Mediendateien werden gelöscht.
- Wird ein veröffentlichter Beitrag zurückgenommen, werden seine Mediendateien auf privat gesetzt und umbenannt, sodass die alte Adresse nicht mehr funktioniert.
- Telegram: *Delete messages after (hours)* 1 bis 47, `0` behält die Nachrichten. Wird eine Folge zurückgenommen oder eine Meldung darin als falsch bewertet, versucht das Plugin die Nachricht zu löschen. Bots dürfen das nur 48 Stunden lang; danach bleibt sie im Chat. Was Telegram selbst speichert, richtet sich nach dessen Regeln.
- Temporäre Arbeitsdateien des Wegs *local* werden nach Erfolg bzw. spätestens nach einem Tag gelöscht. Factchecker speichert Aufgabe und Eingaben eines OpenHands-Auftrags nur bis zum Start; die Unterhaltung selbst bleibt nach den Regeln des OpenHands-Kontos dort.
- **Delete** unter *Episodes* verwirft eine Folge und ihren gespeicherten Sprechtext. Einen bereits veröffentlichten Beitrag und seine Mediendateien zusätzlich in WordPress löschen.
- Sprechtexte und Folgen werden nicht automatisch gelöscht.
- Deinstallation mit **Remove data when uninstalling the plugin** (unter *Settings*) entfernt: die eigenen Tabellen, Rollen und Rechte, alle Optionen (auch Bot-Token und Sprechtexte), Redaktionen, Mitarbeiter, Sendungen, Zeitpläne, Folgen-Beiträge, die vom Plugin erzeugten Mediendateien, die Dienstkonten und die Benutzer-Zuordnungen. Selbst hochgeladene Bilder und eine angelegte Archivseite bleiben. Ohne das Häkchen bleibt alles erhalten.

## Export und Sicherung

Administratoren können unter **Maintenance** die Einstellungen der Aufbewahrung, Redaktionen mit virtuellen Mitarbeitern, Zeitpläne und Sendungen als JSON-Datei herunterladen und wieder einlesen. Sie enthält keine Schlüssel, Benutzer, Medien oder Folgen und ist **keine Sicherung**.
