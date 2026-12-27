# Datenschutz: welche Daten wohin gehen

Technische Beschreibung für Betreiber, Stand Version 0.3.0-dev. Keine Rechtsberatung. Impressum, Datenschutzerklärung und Verträge zur Auftragsverarbeitung sind Sache des Betreibers. Was Factchecker selbst abruft und speichert (Feeds, Artikel, Prüfungen), beschreibt dessen Dokumentation.

## Externe Dienste

| Dienst | Wann | Was übertragen wird |
|---|---|---|
| **KI-Verbindung aus Factchecker** (je nach Einrichtung z. B. OpenAI, Anthropic, ein OpenAI-kompatibler Dienst, Ollama auf eigenem Server, OpenHands). Gefragt wird die aktive Verbindung, ersatzweise die weiteren Prüf-Verbindungen. | Sprechtext schreiben; zweite virtuelle Prüfung (*Second review*) | Anweisungen; Titel, Zusammenfassung und Aussagen der Meldung samt Bewertung; bei der zweiten Prüfung der Sprechtext, Titel, Zusammenfassung, Aussagen und die Namen der Medien |
| **OpenHands** (app.all-hands.dev oder eigener Server), über Factchecker | Erzeugung mit dem Weg *openhands* | Auftragstext, die Render-Skripte und `job.json`: Sprechtext, Titel der Sendung, Sprache, Name (und Stimmkennung-Feld, leer) der Moderation, Quellenliste (Titel, Herausgeber, Adresse), Kennzeichnung, interne Nummern. Keine Schlüssel. OpenHands nutzt dafür sein eingestelltes Sprachmodell. |
| **Paketquellen der Linux-Distribution, PyPI, Hugging Face** | Einrichtung der Sandbox (erster Lauf) bzw. `worker/install.sh` auf dem eigenen Server | nur Abrufe von Paketen und Stimmen (IP-Adresse der Sandbox bzw. des Servers); keine Inhalte |
| **Externer Cron-Dienst** (freiwillig) | Aufruf der Takt-Adresse | der Dienst kennt die Adresse samt Schlüssel; sie kann auch in Server-Logs stehen |

Der Weg *local* (Piper und FFmpeg auf dem eigenen Server) überträgt nichts nach außen.

Telegram und soziale Netze werden in dieser Version **nicht** beliefert, auch wenn eine Sendung diese Kanäle angehakt hat.

## Besucher der Website

Player, Skripte und Medien kommen vom eigenen Server; das Plugin lädt für Besucher nichts von fremden Servern, setzt keine Cookies und zählt keine Zugriffe. Die Quellenlisten enthalten Links zu den Herausgebern; erst ein Klick baut dorthin eine Verbindung auf. Was Theme, andere Plugins und Hoster erheben, ist davon unberührt.

## Was in WordPress gespeichert wird

- **Inhalte:** Redaktionen, virtuelle Mitarbeiter (Name, Biografie, Stimme, Bilder), Sendungen, Zeitpläne, Sprechtexte, Folgen als Beiträge, Mediendateien und Untertitel in der Mediathek.
- **Über Menschen:** Zuordnung von Benutzern zu Redaktionen (Benutzer-Meta), wer eine Folge freigegeben oder geändert hat (Benutzer-ID in Folge und Protokoll).
- **Verbrauch:** je KI-Aufruf und Auftrag Zweck, Verbindung, Kosten, Sendung, Folge, Zeitpunkt.
- **Dienstkonten:** je Redaktion ein gesperrtes Konto mit der Adresse `anh_virtual_actor_<Nummer>@autonewshost.invalid`, an die nie Post geht.

Meldungen können Namen und Angaben zu Personen enthalten. Sie erscheinen in Sprechtext, Untertiteln, Beiträgen und bei den oben genannten Diensten.

## Aufbewahrung und Löschen

- Veröffentlichte Folgen, Medien, Protokoll und Verbrauch werden **nicht automatisch** gelöscht.
- Temporäre Arbeitsdateien des Wegs *local* werden nach Erfolg bzw. spätestens nach einem Tag gelöscht. Factchecker speichert Aufgabe und Eingaben eines OpenHands-Auftrags nur bis zum Start; die Unterhaltung selbst bleibt nach den Regeln des OpenHands-Kontos dort.
- **Delete** unter *Episodes* verwirft eine Folge und ihren gespeicherten Sprechtext. Einen bereits veröffentlichten Beitrag und seine Mediendateien zusätzlich in WordPress löschen.
- Deinstallation mit **Remove data when uninstalling the plugin** entfernt: die eigenen Tabellen (Aufträge, Folgen, Protokoll, Verbrauch), Rollen und Rechte, die Einstellungen und die gespeicherten Sprechtexte. **Es bleiben:** Redaktionen, Mitarbeiter, Sendungen, Zeitpläne und Folgen-Beiträge, Mediendateien, Dienstkonten, Benutzer-Zuordnungen sowie einzelne Optionen (Takt-Schlüssel und -Zustand). Diese von Hand löschen, **bevor** das Plugin deinstalliert wird.
