# Sicherheitsprüfung vor Version 1.0 (W7-A)

Stand: 27.12.2026, Basis `main` nach Welle 6 (`0ac7c11`). Geprüft wurde `plugin/autonewshost/` durch Lesen des Quelltexts und mit den Tests; `worker/` nur auf Programmaufrufe, Dateinamen und Nachladen. Nicht geprüft: ein laufender Server mit echtem Factchecker, OpenHands, Telegram, Mastodon und YouTube, das Factchecker-Plugin selbst und die Fremdbibliotheken der Sandbox. Es gab keinen Angriffstest (Penetrationstest).

## Ergebnis

Kein Fund der Stufe **hoch**. Zwei Funde der Stufe mittel und drei der Stufe niedrig sind behoben, der Rest steht unter „Bleibt so“.

## Behobene Funde

| Nr. | Stufe | Fund | Korrektur |
|---|---|---|---|
| F1 | mittel | Medien einer abgelehnten, zurückgezogenen oder gelöschten Folge blieben öffentlich, wenn die Folge nie als Beitrag veröffentlicht war (auch Sendungen ohne Kanal „website“): abrufbar und in der REST-Medienliste aufgeführt. | Die Aktion `anh_episode_unapproved` benennt die Dateien sofort um und setzt sie auf privat (`Maintenance\Withdrawal::hide_episode`). |
| F2 | mittel | Wer die Social-Kanäle verwalten darf, konnte die Mastodon-Serveradresse ändern und so das gespeicherte, sonst nie angezeigte Token an einen eigenen Server schicken lassen. | Ändert sich die Adresse, wird das gespeicherte Token verworfen und muss neu eingegeben werden (Feldmerkmal `target`). |
| F3 | niedrig | Beim Wechsel des Avatar-Anbieters ging der Schlüssel des alten an den neuen Treiber. | Ohne neu eingegebenen Schlüssel wird der alte beim Wechsel entfernt. |
| F4 | niedrig | Die Takt-Route `autonewshost/v1/tick` hatte keine Begrenzung. | Höchstens ein Lauf alle 20 Sekunden, sonst HTTP 429. |
| F5 | niedrig | Unmögliche Monats- oder Tageswerte in der Archiv-Adresse gelangten in die Datenbankabfrage (PHP-Hinweise, keine Einschleusung). | Werte außerhalb des Kalenders werden verworfen. |

## Geprüft ohne Fund

- **Formulare (`admin-post.php`):** jeder Handler verlangt Nonce und Recht; bei Objekten einer Redaktion zählt die Redaktion des gespeicherten Objekts, nicht die Angabe im Formular. Es gibt keine `nopriv`- und keine AJAX-Handler. `SecurityTest` ruft jeden Handler ohne Nonce auf.
- **Rechte:** Die Matrix Rolle × Recht × (Person, virtuell) prüft `tests/integration/Roles/RolesTest.php` aus W1-F. Dienstkonten können sich auf keinem Weg anmelden. Rollen vergibt nur, wer in WordPress Benutzerrollen ändern darf.
- **REST:** zwei Routen. `tick` verlangt den Schlüssel (Vergleich in gleichbleibender Zeit). `job/<id>/result` verlangt ein Token, das nur als Prüfsumme gespeichert ist, zu Auftrag und Freigabe gehört, abläuft und nur einmal ein Ergebnis annimmt.
- **Inhaltstypen:** Redaktionen, Personal, Sendungen, Studios und Zeitpläne sind nicht öffentlich und nicht in der REST-API; Metadaten sind dort nicht angemeldet.
- **Ausgaben:** PHPCS prüft das Escapen; Ausnahmen (JSON-LD mit `JSON_HEX_TAG`, CSV mit Schutz vor Formeln, RSS mit XML-Escapen, Untertitel als Daten-Adresse) einzeln nachgesehen. Die Skripte im Browser setzen kein HTML ein.
- **SQL:** Werte laufen über `$wpdb->prepare`; eingesetzt werden nur Tabellennamen, Ganzzahlen und Spalten aus festen Listen.
- **Dateien und Programme:** Programme starten ohne Shell, Pfade zu ffmpeg und Piper kommen nie aus der Datenbank, Stimmen nur aus der Liste der installierten. ZIP-Pakete werden nur unter festen Namen und mit Größengrenze gelesen. Medien passieren Typ-, Größen- und Kennzeichnungsprüfung.
- **Ausgehende Aufrufe:** Adressen aus Eingaben nur mit `wp_safe_remote_*`, nur `https`, ohne Weiterleitung; die Upload-Adresse von YouTube muss zu `googleapis.com` gehören.
- **Geheimnisse:** Telegram-, Kanal- und Avatar-Schlüssel liegen verschlüsselt (AES-256-GCM), werden nie angezeigt, aus Fehlermeldungen entfernt und nicht exportiert. Export und Import verlangen `manage_options`.

## Bleibt so (niedrig)

- Medien **freigegebener** Folgen und Reels sind über ihre Adresse erreichbar und in der Medienliste aufgeführt, auch ohne Kanal „website“; Feeds, Telegram und Social brauchen das.
- Entzieht nicht eine Person die Freigabe, sondern wird die Sendung abgeschaltet oder eine Meldung nachträglich als falsch bewertet, werden Dateien erst mit dem Beitrag verborgen, ohne Beitrag bleiben sie bis zum Aufräumen alter Dateien, falls dieses eingestellt ist.
- Der Takt-Schlüssel steht in der Adresse und damit im Zugriffsprotokoll des Webservers. Er löst nur den Takt aus und lässt sich unter „Schedule“ erneuern.
- Die Upload-Route hat keine eigene Begrenzung; das Token ist nicht erratbar.
- Personen mit Rechten an Folgen sehen in der Beitragsliste auch Entwürfe anderer Redaktionen; Ändern und Löschen bleibt auf die eigene beschränkt.
- Wer Redaktionen verwaltet, erfährt beim Zuordnen, ob es ein Konto zu einer E-Mail-Adresse gibt.
- `worker/install.py` legt die Versionen der Python-Pakete fest, aber keine Prüfsummen (bei den Stimmen schon).
