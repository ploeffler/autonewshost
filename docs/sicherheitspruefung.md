# Sicherheitsprüfung

## Vor Version 1.1 (W11-C)

Stand: 29.12.2026, Basis `main` nach W11-B und PR #277. Geprüft wurde der seit 1.0 neue Code in `plugin/autonewshost/` durch Lesen und mit Tests: der Nachrichtenteil (`src/Newsdesk/`), die REST-Wege und Skripte des Redaktionssystems, das neue Backend und die Übernahme aus Factchecker. Nicht geprüft: ein laufender Server mit echten Diensten. Es gab keinen Angriffstest (Penetrationstest).

Kein Fund der Stufe **hoch**. Behoben:

| Nr. | Stufe | Fund | Korrektur |
|---|---|---|---|
| S1 | mittel | Texte aus Quellen oder von der KI, die wie ein Shortcode aussehen (`[gallery]`), führte WordPress in Beiträgen aus. Wer eine Quelle beliefert, konnte so Shortcodes anderer Plugins auslösen. | Eckige Klammern aus fremden Texten werden maskiert, auch in vorhandenen Beiträgen, die niemand von Hand geändert hat (`Newsdesk\Publish\Brackets`). |
| S2 | mittel | Zugangsdaten in Feed-Adressen (`https://name:passwort@…`, Schlüssel als Parameter) sahen alle, die Quellen ansehen dürfen, auch in Fehlertexten. Fehlte einem CAP-Eintrag der Link, stand die volle Adresse im Beitrag. | Ohne das Recht, die Quelle zu ändern, kommt die bereinigte Adresse; der Ersatzlink ist immer bereinigt. |
| S3 | niedrig | Bilder fremder Server wurden ohne Größengrenze geladen und erst danach geprüft. | Der Abruf bricht an der Obergrenze ab. |

Geprüft ohne Fund:

- **Formulare und AJAX:** jeder Handler verlangt Nonce und Recht. `SecurityTest` ruft auch die Formulare des Nachrichtenteils ohne Nonce auf.
- **REST:** jeder Weg hat eine Rechteprüfung, dazu die Redaktion des Gegenstands. Ohne Anmeldung offen ist im Nachrichtenteil nur die Rückgabe von Dateiaufträgen; sie verlangt ein Token, das nur als Prüfsumme gespeichert ist und einmal gilt.
- **Öffentliche Lesewege (seit 1.2):** `/public/sendungen` und `/public/sendungen/{key}` sind ohne Anmeldung offen. Sie nehmen nur `GET` an, prüfen jeden Parameter gegen ein festes Muster und liefern das HTML, das auch die Seite „Sendungen“ zeigt: nur veröffentlichte Folgen ohne Passwort und freigegebene Kurzvideos, nichts Internes. Zurückgezogene Folgen und ihre Kurzvideos fehlen; `BroadcastsTest` prüft beides.
- **Ausgehende Aufrufe:** Adressen von Quellen, Bildern und Konnektoren laufen über `wp_safe_remote_*` oder eine eigene Prüfung auf öffentliche Adressen; MCP und OAuth nur mit `https` und ohne Weiterleitung.
- **Geheimnisse:** Schlüssel der Verbindungen liegen verschlüsselt, keine Antwort gibt sie aus. XML wird ohne Netzzugriff gelesen, SQL läuft über `$wpdb->prepare`.
- **Ausgaben:** Die Skripte des Redaktionssystems setzen kein ungeprüftes HTML ein; JSON-LD maskiert spitze Klammern.
- **Plugin Check** (WordPress.org, 29.12.2026) auf `autonewshost-wporg.zip`: keine Fehler. Die Warnungen betreffen vor allem Datenbankabfragen mit eingesetzten Tabellennamen und Namen von Hooks, die von Hand durchgesehen sind.

Bleibt so (niedrig):

- KI-Verbindungen und Anzeige-Instanzen folgen Weiterleitungen und dürfen auf interne Adressen zeigen (Ollama im eigenen Netz). Ihre Adresse trägt nur ein Administrator ein.
- Vorschaubilder einer Anzeige-Instanz werden ohne Größengrenze geladen; der Absender ist die verbundene eigene Website.
- Wer Personen einer Redaktion zuordnen darf, erfährt Benutzernamen.
- `/newsdesk/events` ist mit dem Recht `edit_posts` lesbar, ohne Trennung nach Redaktion.
- Der Schlüssel für den externen Cron des Nachrichtenteils steht in der Adresse und damit in Server-Protokollen. Eine Sperre verhindert parallele Läufe, eine Begrenzung der Aufrufe gibt es nicht.

## Vor Version 1.0 (W7-A)

Stand: 27.12.2026, Basis `main` nach Welle 6 (`0ac7c11`). Geprüft wurde `plugin/autonewshost/` durch Lesen des Quelltexts und mit den Tests; `worker/` nur auf Programmaufrufe, Dateinamen und Nachladen. Nicht geprüft: ein laufender Server mit echtem Factchecker, OpenHands, Telegram, Mastodon und YouTube, das Factchecker-Plugin selbst und die Fremdbibliotheken der Sandbox. Es gab keinen Angriffstest (Penetrationstest).

### Ergebnis

Kein Fund der Stufe **hoch**. Zwei Funde der Stufe mittel und drei der Stufe niedrig sind behoben, der Rest steht unter „Bleibt so“.

### Behobene Funde

| Nr. | Stufe | Fund | Korrektur |
|---|---|---|---|
| F1 | mittel | Medien einer abgelehnten, zurückgezogenen oder gelöschten Folge blieben öffentlich, wenn die Folge nie als Beitrag veröffentlicht war (auch Sendungen ohne Kanal „website“): abrufbar und in der REST-Medienliste aufgeführt. | Die Aktion `anh_episode_unapproved` benennt die Dateien sofort um und setzt sie auf privat (`Maintenance\Withdrawal::hide_episode`). |
| F2 | mittel | Wer die Social-Kanäle verwalten darf, konnte die Mastodon-Serveradresse ändern und so das gespeicherte, sonst nie angezeigte Token an einen eigenen Server schicken lassen. | Ändert sich die Adresse, wird das gespeicherte Token verworfen und muss neu eingegeben werden (Feldmerkmal `target`). |
| F3 | niedrig | Beim Wechsel des Avatar-Anbieters ging der Schlüssel des alten an den neuen Treiber. | Ohne neu eingegebenen Schlüssel wird der alte beim Wechsel entfernt. |
| F4 | niedrig | Die Takt-Route `autonewshost/v1/tick` hatte keine Begrenzung. | Höchstens ein Lauf alle 20 Sekunden, sonst HTTP 429. |
| F5 | niedrig | Unmögliche Monats- oder Tageswerte in der Archiv-Adresse gelangten in die Datenbankabfrage (PHP-Hinweise, keine Einschleusung). | Werte außerhalb des Kalenders werden verworfen. |

### Geprüft ohne Fund

- **Formulare (`admin-post.php`):** jeder Handler verlangt Nonce und Recht; bei Objekten einer Redaktion zählt die Redaktion des gespeicherten Objekts, nicht die Angabe im Formular. Es gibt keine `nopriv`- und keine AJAX-Handler. `SecurityTest` ruft jeden Handler ohne Nonce auf.
- **Rechte:** Die Matrix Rolle × Recht × (Person, virtuell) prüft `tests/integration/Roles/RolesTest.php` aus W1-F. Dienstkonten können sich auf keinem Weg anmelden. Rollen vergibt nur, wer in WordPress Benutzerrollen ändern darf.
- **REST:** zwei Routen. `tick` verlangt den Schlüssel (Vergleich in gleichbleibender Zeit). `job/<id>/result` verlangt ein Token, das nur als Prüfsumme gespeichert ist, zu Auftrag und Freigabe gehört, abläuft und nur einmal ein Ergebnis annimmt.
- **Inhaltstypen:** Redaktionen, Personal, Sendungen, Studios und Zeitpläne sind nicht öffentlich und nicht in der REST-API; Metadaten sind dort nicht angemeldet.
- **Ausgaben:** PHPCS prüft das Escapen; Ausnahmen (JSON-LD mit `JSON_HEX_TAG`, CSV mit Schutz vor Formeln, RSS mit XML-Escapen, Untertitel als Daten-Adresse) einzeln nachgesehen. Die Skripte im Browser setzen kein HTML ein.
- **SQL:** Werte laufen über `$wpdb->prepare`; eingesetzt werden nur Tabellennamen, Ganzzahlen und Spalten aus festen Listen.
- **Dateien und Programme:** Programme starten ohne Shell, Pfade zu ffmpeg und Piper kommen nie aus der Datenbank, Stimmen nur aus der Liste der installierten. ZIP-Pakete werden nur unter festen Namen und mit Größengrenze gelesen. Medien passieren Typ-, Größen- und Kennzeichnungsprüfung.
- **Ausgehende Aufrufe:** Adressen aus Eingaben nur mit `wp_safe_remote_*`, nur `https`, ohne Weiterleitung; die Upload-Adresse von YouTube muss zu `googleapis.com` gehören.
- **Geheimnisse:** Telegram-, Kanal- und Avatar-Schlüssel liegen verschlüsselt (AES-256-GCM), werden nie angezeigt, aus Fehlermeldungen entfernt und nicht exportiert. Export und Import verlangen `manage_options`.

### Bleibt so (niedrig)

- Medien **freigegebener** Folgen und Reels sind über ihre Adresse erreichbar und in der Medienliste aufgeführt, auch ohne Kanal „website“; Feeds, Telegram und Social brauchen das.
- Entzieht nicht eine Person die Freigabe, sondern wird die Sendung abgeschaltet oder eine Meldung nachträglich als falsch bewertet, werden Dateien erst mit dem Beitrag verborgen, ohne Beitrag bleiben sie bis zum Aufräumen alter Dateien, falls dieses eingestellt ist.
- Der Takt-Schlüssel steht in der Adresse und damit im Zugriffsprotokoll des Webservers. Er löst nur den Takt aus und lässt sich unter **AutoNewsHost → Lauf → Takt für Sendungen** erneuern.
- Die Upload-Route hat keine eigene Begrenzung; das Token ist nicht erratbar.
- Personen mit Rechten an Folgen sehen in der Beitragsliste auch Entwürfe anderer Redaktionen; Ändern und Löschen bleibt auf die eigene beschränkt.
- Wer Redaktionen verwaltet, erfährt beim Zuordnen, ob es ein Konto zu einer E-Mail-Adresse gibt.
- `worker/install.py` legt die Versionen der Python-Pakete fest, aber keine Prüfsummen (bei den Stimmen schon).
