# Konfiguration und Datenschutz

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

## Grundprinzip

PersonalNewsHost unterscheidet zwischen einer **öffentlichen Startkonfiguration** und einer **privaten Betriebskonfiguration**.

- `config.json` im Repository ist **öffentlich** und dient als Startwert und Fallback, solange kein privates Secret eingerichtet ist. Eine Kopie unter `docs/` gibt es seit Issue #61 nicht mehr: Die öffentliche Ausgabe (GitHub Pages, Vorschau) enthält weder eine Verwaltungs- oder Konfigurationsseite noch eine Konfigurationsdatei.
- `PERSONALNEWSHOST_CONFIG` ist ein **GitHub Actions Secret** im jeweiligen Repository. Es enthält die beim Speichern über die Weboberfläche übertragene JSON-Konfiguration. Der Produktionsworkflow liest es zur Laufzeit und bevorzugt es gegenüber der öffentlichen Datei.
- GitHub Actions Secrets sind nach dem Speichern **nicht auslesbar** – auch nicht durch die Weboberfläche. Eine spätere Bearbeitung benötigt einen zuvor heruntergeladenen JSON-Export oder eine erneute Eingabe.
- `TELEGRAM_BOT_TOKEN` und `TELEGRAM_CHAT_ID` bleiben getrennte GitHub Actions Secrets. Tokens und Passwörter gehören **niemals** in die Konfigurationsdatei.

## Erste Einrichtung

1. Öffne die Konfigurationsseite im lokalen Dienst: `https://127.0.0.1:8444/` (Port `PNH_ADMIN_PORT`, Bind `PNH_ADMIN_BIND`, immer HTTPS mit selbstsigniertem Zertifikat) und melde dich mit dem Benutzer `ADMIN_USER` und dem Passwort zum hinterlegten `ADMIN_PASSWORD_HASH` an. Hash, Anmeldung und Sitzung: [Verwaltung und Zugangsdaten](verwaltung.md). Auf GitHub Pages gibt es die Seite nicht.
2. Die Seite lädt die Konfiguration des Dienstes (`config.json`). Prüfe die RSS-Feeds und Einstellungen.
3. Lade über **Konfiguration herunterladen** eine lokale Sicherung herunter. Bewahre sie sicher auf, wenn du später dieselben Einstellungen bearbeiten möchtest.
4. Erstelle für dein Repository einen [Fine-grained GitHub Token](https://github.com/settings/personal-access-tokens/new) mit **Secrets: Read and write**. Für Bild-Uploads ist zusätzlich **Contents: Read and write** erforderlich.
5. Aktiviere die Speicherbestätigung und klicke **Direkt auf GitHub speichern**. Die Seite verschlüsselt die Konfiguration vor der Übertragung an die GitHub-API und speichert sie als `PERSONALNEWSHOST_CONFIG`.
6. Starte den Produktionsworkflow manuell. Er verwendet bei vorhandenem Secret die private Konfiguration; andernfalls die öffentliche Startkonfiguration.

**Wichtig:** Für den GitHub-Actions-Betrieb zeigt die Seite beim erneuten Öffnen nur die **öffentlichen Startwerte** aus `config.json`, nicht die zuletzt im Secret gespeicherten Werte. Für Änderungen die eigene Sicherung importieren. Das Secret kann nur überschrieben, nicht zurückgelesen werden. Der lokale Dienst liest und schreibt dagegen seine eigene `config.json` (Lesen `GET /admin/api/config`, Speichern `PUT /admin/api/config`, beides nur nach Anmeldung und mit CSRF-Token).

## Öffentliche Dateien und Forks

Ein Fork übernimmt die öffentlichen Dateien und ihre Git-Historie, **nicht** die GitHub Actions Secrets des Ursprungsprojekts. Die öffentliche `config.json` darf deshalb keine persönlichen Einstellungen oder Geheimnisse enthalten.

**Migrationshinweis:** In älteren Projektständen können `config.json` und eine frühere `docs/config.json` noch individuelle Einstellungen enthalten. Vor dem Ersetzen durch neutrale Defaults die bisherige Konfiguration zuerst als `PERSONALNEWSHOST_CONFIG` speichern und lokal sichern. Andernfalls kann die laufende Produktion ihre Einstellungen verlieren.

Hochgeladene Bilder in `assets/` werden als Repository-Dateien veröffentlicht und sind **nicht privat**.

## Wichtige Einstellungen

| Feld | Funktion |
| --- | --- |
| `feeds` | HTTPS-Adressen der RSS-Quellen |
| `max_items` | Meldungen pro Sendung |
| `editorial.style` | Nachrichtenstil, standardmäßig `classic` |
| `media.mode` | Medienverwendung, standardmäßig `images_and_videos` |
| `presenter_settings` | Moderation, Portrait, Szenen und Lip-Sync-Optionen |
| `automation.enabled` | Automatische Produktion aktivieren oder deaktivieren |
| `automation.interval_hours` | Stundenraster |
| `automation.timezone` | IANA-Zeitzone, z. B. `Europe/Vienna` |
| `telegram.enabled` | Telegram-Versand aktivieren |

Der GitHub-Actions-Zeitplan prüft um 7:05, 12:05 und 20:05 Uhr (Europe/Vienna), ob eine Produktion fällig ist; ohne externen Taktgeber entstehen so höchstens drei Sendungen am Tag. GitHub garantiert keine minutengenaue Ausführung. Verspätete oder ausgelassene Termine werden beim nächsten Lauf auf einem erlaubten Wochentag mit höchstens einer aktuellen Sendung nachgeholt; alte Sendungen werden nicht einzeln nachproduziert. Als Nachweis zählt das Veröffentlichungsdatum in `docs/feed.xml`, das erst nach erfolgreicher Produktion ins Repository übernommen wird. Fehlgeschlagene Versuche bleiben damit offen. Fehlt dieses Datum oder ist es unlesbar, erzeugt der nächste erlaubte Lauf eine Ausgabe. Bereits veröffentlichte Zeitfenster werden übersprungen. Nach dem Warten auf die gemeinsame Workflow-Sperre lädt der Produktionsworkflow den neuesten Branchstand, damit er auch zwischenzeitlich veröffentlichte Ausgaben berücksichtigt. Manuelle Starts sind unabhängig von der Automatik möglich. GitHub lässt Zeitplan-Läufe unter Last häufig aus; zuverlässiger wird der Ablauf mit einem [externen Taktgeber](betrieb-und-sicherheit.md#zuverlässiger-zeitplan-mit-externem-taktgeber-optional), der den Workflow mit `trigger=schedule` startet und dieselbe Fälligkeitsprüfung durchläuft.

## Listener und Zertifikate (`service`)

Der Block `service` legt die beiden HTTPS-Listener des Dienstes fest (Q20, Issue #63). Vollständige Vorlage: `config.example.json`; Schema: `config.schema.json`.

| Schlüssel | Bedeutung | Standard |
| --- | --- | --- |
| `service.public.port` | Port der öffentlichen Ausgabe | 443 |
| `service.public.bind` | Bind-Adresse der Ausgabe | `127.0.0.1` |
| `service.public.allow_public_bind` | Bindung außerhalb von Loopback erlaubt | `false` |
| `service.admin.port` | Port der Verwaltung | 8444 |
| `service.admin.bind` | Bind-Adresse der Verwaltung | `127.0.0.1` |
| `service.admin.allow_public_bind` | Bindung außerhalb von Loopback erlaubt | `false` |
| `service.tls.certificate` | Zertifikat (PEM) | `state/tls/server.crt` |
| `service.tls.key` | privater Schlüssel (PEM) | `state/tls/server.key` |
| `service.tls.hosts` | Namen im Zertifikat | `localhost`, `127.0.0.1`, `::1` |

Aufrufargumente und Umgebungsvariablen (`PNH_PORT`, `PNH_BIND`, `PNH_ADMIN_PORT`, `PNH_ADMIN_BIND`, `PNH_ALLOW_PUBLIC_BIND`, `PNH_ADMIN_ALLOW_PUBLIC_BIND`, `PNH_TLS_*`) haben Vorrang vor diesen Schlüsseln. `scripts/validate_config.py` lehnt gleiche Ports für Ausgabe und Verwaltung sowie eine öffentliche Bind-Adresse ohne `allow_public_bind` ab. Beide Listener sprechen ausschließlich HTTPS; die Verwaltung verlangt zusätzlich eigene Zugangsdaten (`ADMIN_PASSWORD_HASH`). Änderungen an `service` wirken erst nach einem Neustart des Dienstes, weil die Listener beim Start aufgebaut werden.

Diese Schlüssel enthalten keine Geheimnisse: Der private Schlüssel liegt als Datei mit Rechten `0600` neben dem Zertifikat, der Admin-Hash steht in der Laufzeitumgebung, nie in `config.json`. Einzelheiten: [Dienstbetrieb unter Linux](dienst.md), [Verwaltung und Zugangsdaten](verwaltung.md) und [HTTPS-Installation und Zugriffstests](https-installation.md).

## Sicherheit und Kosten

Die kostenlose CPU-Version ist für ein Budget von **0 € monatlichen Zusatzkosten** ausgelegt, unterliegt aber den GitHub-Freikontingenten und den Bedingungen externer Dienste. Die spätere GPU-Version mit kostenpflichtigen Diensten ist nicht automatisch aktiviert.

Verwende GitHub-Tokens nur auf einer vertrauenswürdigen Konfigurationsseite und niemals in Chats, Issues oder öffentlichen Dateien. Der Browser benötigt für das direkte Speichern einen Token; die Konfigurationsseite ist keine vollwertige Benutzerverwaltung.


## Konfigurationsvalidierung (Newsoutlet 0.1 in Arbeit)

`config.schema.json` beschreibt bekannte Felder. Zusätzliche Erweiterungsfelder bleiben während der Migration zulässig; sie sind dadurch nicht automatisch implementiert. Vor Produktion werden Konfiguration, endliche Zahlen und Zeitzone geprüft. Fehler enthalten Feldpfad und Regel, keine Konfigurationswerte.

```bash
python3 -m pip install -r requirements.txt
python3 scripts/validate_config.py
# Alternativ eine private Datei prüfen:
python3 scripts/validate_config.py /pfad/config.json
```

Beide Repositorykonfigurationen werden standardmäßig geprüft. Der reguläre News-Workflow validiert nach Laden des privaten Konfigurations-Secrets und vor Produktion; `generate.main()` prüft ebenfalls vor Feed-Abrufen und Dateiausgabe.
## Senderlogo in der Sendung

Unter **Bilder → Senderlogo hochladen** lässt sich ein PNG- oder JPEG-Bild
(maximal 4 MB, mindestens 32×16 Pixel) hochladen. Ein transparentes PNG eignet
sich für einen Sender-Identifier ohne rechteckigen Hintergrund. Danach die
Konfiguration speichern, damit der eingetragene Bildpfad übernommen wird.

Das optionale Feld `station_logo` enthält den Repository-Pfad, beispielsweise
`assets/station-logo.png`. Das Bild erscheint während der gesamten Sendung
oben rechts mit 30 Pixel Abstand zum Rand und wird proportional auf maximal
160×90 Pixel skaliert. Ein leerer Pfad deaktiviert die Einblendung. Bestehende
Konfigurationen ohne dieses Feld verwenden standardmäßig `assets/logo.png`.

## Sendungsbereiche vorbereiten

Unter `editorial.broadcast_sections` sind Allgemein, Wirtschaft und Lokales
vorbereitet. `enabled: false` lässt Reihenfolge und Ansagen unverändert.
Die Bereichskennung wird bereits beim nächsten Lauf in `story-groups.json`
und `timeline.json` ausgegeben.

Mit `enabled: true` werden die ausgewählten Meldungen in der Reihenfolge von
`sections` gruppiert. Vor der ersten Meldung jedes belegten Bereichs wird
„Nun zum Bereich …“ gesprochen. Leere Bereiche werden ausgelassen.
Die bestehende Auswahl und die Gesamtzahl der Meldungen bleiben erhalten;
Bereiche haben noch keine eigenen Kontingente oder grafischen Trenner.

`feed_sections` ordnet vollständige Feed-URLs einer Bereichskennung zu und
hat Vorrang vor den Schlagwörtern in `sections[].keywords`. Schlagwörter
werden ohne Beachtung der Großschreibung als ganze Wörter im Titel gesucht.
Ohne Treffer greift `default` (Allgemein). Polizei Steiermark und der
Steiermark-Feed der Kleinen Zeitung sind Lokales zugeordnet. Dies ist eine
regelbasierte Vorbereitung; die Zuordnung sollte redaktionell geprüft werden.

## RSS-Quellen auswählen

Im Tab **Sendung** zeigt der RSS-Bereich die veröffentlichten Recherche-Kataloge
als Checkbox-Liste. Die Einträge sind nach Nachrichten beziehungsweise Behörden
und Blaulicht, Land, Bundesland/Region und Thema gegliedert. Bei deutschen und
österreichischen Bundesländern erscheinen lokal gespeicherte Wappen-Icons.

Suche und Filter für Land, Bundesland, Sprache und Quellengruppe grenzen die
Liste ein. „Nur ausgewählte Quellen“ zeigt die aktuelle Auswahl. Bis zu 30
Quellen sind auswählbar. Feeds mit Prüfhinweis können zusätzlich eingeblendet
werden; bereits ausgewählte Einträge bleiben erhalten. Im aufklappbaren Bereich
für eigene Feed-Adressen lassen sich URLs ergänzen oder direkt bearbeiten.
Checkboxen und Adressliste sind synchron; gespeichert wird weiterhin `feeds`.

„Liste neu laden“ lädt die im Repository veröffentlichten Katalogdateien erneut.
Es startet keine neue Recherche. Eigene und bisherige Quellen bleiben auch
bei fehlenden Katalogdateien erhalten. Warnquellen ohne Sendungsadapter sowie
Web-/API-Angebote ohne RSS werden mit ihrem Status angezeigt und sind noch
nicht neu auswählbar. Bereits bestehende Konfigurationen werden nicht still
umgeschrieben; entsprechende Quellen können abgewählt werden.

Die Wappen dienen der geografischen Zuordnung. [Bildnachweise](../../legacy/docs/assets/regions/README.md).

Jeder Feed zeigt nach Möglichkeit das lokal gespeicherte Favicon seiner Quelle.
Fehlt es oder kann es nicht geladen werden, erscheinen Initialen. Bei gemeinsam
gehosteten Quellen kann es sich um das Plattformlogo handeln. Eigene neue
Domains verursachen keine automatischen externen Favicon-Anfragen im Browser.
[Bildnachweise der Quellenlogos](../../legacy/docs/assets/source-logos/README.md).

Der Recherche-Workflow aktualisiert die Quellenlogos automatisch in einem
anschließenden gemeinsamen Job. Neue oder fehlende Logos werden gesucht,
bestehende nach 30 Tagen geprüft. Die aktualisierten Dateien liegen im Artefakt
`feed-research-with-logos`; veröffentlicht werden sie nach ihrer Übernahme ins
Repository.


## Mehrere Shows

Die erste getrennte Showproduktion und Vererbung sind in [Shows](shows.md) beschrieben. `config.shows.example.json` enthält zwei Editionen; der alte Generator bleibt für Konfigurationen ohne explizite Shows verfügbar.
