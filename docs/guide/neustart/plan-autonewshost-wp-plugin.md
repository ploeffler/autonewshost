# Plan: autonewshost als WordPress-Plugin auf Basis von Factchecker

> **Teilweise überholt (28.12.2026):** Factchecker ist keine Voraussetzung mehr, und die Redaktion kommt früher ins Frontend. Es gilt [`planaenderung-1.1.md`](planaenderung-1.1.md), wo sie abweicht.

Stand 27.12.2026. Nur Planung; im Repo wurde nichts geändert. Grundlage: `ploeffler/factchecker` (Plugin „Cross-Source Fact Check“ 2.0.8, GPL-3.0, PHP 8.1, WP 6.5) und der Stand von `ploeffler/autonewshost` (Release 0.2, Python-Skripte).

## 1. Was Factchecker schon liefert

| Bereich | Stand in Factchecker | Für autonewshost |
|---|---|---|
| Quellen | Quellenverwaltung (Post-Type, Ordner), RSS, Sitemap, Web-Links, OPML-Import, Nachrichtensuche (Yep), Abruf mit robots.txt, Paywall-Stufen, CAP/Alarm-Feeds, Quellenlisten (Behörden, Agenturen, Sender) | ersetzt `collect_news.py`, `feed_resilience`, Feed-Katalog |
| Gruppierung | Artikel -> Ereignisse (Regeln plus KI-Paarentscheid, mehrsprachig) | ersetzt `editorial_pipeline.py` (Gruppierung) |
| Prüfung | Aussagen mit wörtlichen Belegen, Bewertung je Aussage und Ereignis (Mehrfach belegt, Amtlich bestätigt, Einzelquelle, Widersprüchlich, Nicht prüfbar), Unabhängigkeit der Quellen, Kostenbremse | ersetzt Quellenprüfung und Gegenrecherche |
| Eilmeldungen | Detektor mit Bremsen, Banner, Ticker | ersetzt `breaking_news.py` |
| Veröffentlichung | Ereignis -> WP-Beitrag (Ressorts als Kategorien, Schlagwörter, Bewertungs- und Länder-Taxonomie, Beitragsbild mit Nachweis, ClaimReview-Markup, Mehrsprachigkeit) | ersetzt Nachrichtenseite und Artikelseiten |
| KI und Verbindungen | Anbieter-Registry (Ollama, Anthropic, OpenAI, OpenAI-kompatibel, OpenHands), Bild-Dienste, Limits je Dienst, Währung, Statusprüfung, MCP-Connectoren, Secrets verschlüsselt | ersetzt `provider_runtime`/`provider_budget`/Provider-Einrichtung |
| Lauf | Stufen `fetch, group, breaking, check, publish` (Action `factchecker_stage_<stufe>`), Lock, WP-CLI `wp factchecker run`, REST `factchecker/v1/run`, Docker-Stack mit Caddy/HTTPS | ersetzt Zeitplan/Dienst-Teil |
| Anzeige | Blöcke und Shortcodes (Ereignisliste, Startseite, Schwerpunkte, Ticker, Suche), Blocksy-Anpassungen | ersetzt `docs/` Website |

Datenmodell (eigene Tabellen mit Präfix `fc_`, Schema-Version 13): `articles` (Text, Stufe, Bild, Quelle, `event_id`), `events` (Schlagzeile, Titel, Zusammenfassung, Status, Bewertung, `post_id`, Eilmeldungs-Zeit), `checks`, `claims` (Aussage, Bewertung, Flags), `evidence` (Aussage x Artikel, Haltung, Zitat), `claim_reviews`/`claim_log` (redaktionelle Korrekturen), dazu Statistiktabellen. Beiträge tragen u. a. `_fc_event_id`, `_fc_summary`, `_fc_article_count`, `_fc_breaking_until`.

Erweiterungspunkte heute (dokumentiert in `docs/hooks.md`, im Code gefunden):
- Actions: `factchecker_stage_*`, `factchecker_event_checked( $event_id, $result )`, `factchecker_breaking( $event_id, $reason )`.
- Filter: `factchecker_ai_providers`, `factchecker_connection_drivers`, `factchecker_connector_catalog`, `factchecker_repair_tasks`, `factchecker_translation_adapter`, `factchecker_source_*`, `factchecker_section_*` und weitere.
- REST: nur Lauf-Trigger, Mirror-Receiver/-Pickup und Bildwerkzeug; **keine** öffentliche Lese-API für Ereignisse und Aussagen.
- Eine PHP-Klasse `Factchecker\Data\Store` liest Ereignisse, Artikel, Aussagen; sie ist aber intern, nicht als stabile Schnittstelle zugesagt.

## 2. Zielbild (angepasst nach Peters Präzisierung vom 27.12.2026)

autonewshost ist ein eigenes Plugin, das **Factchecker um virtuelle Redaktionen, Sendungen und Sendungsplanung erweitert**, fachlich alles, was bisher geplant war. Beim Aktivieren prüft es, ob `cross-source-fact-check` aktiv ist (`Requires Plugins`-Kopfzeile ab WP 6.5 plus eigene Laufzeitprüfung).

Aufgabenteilung:
- **Factchecker:** Meldungen sammeln, gruppieren, prüfen, als WP-Beitrag veröffentlichen.
- **autonewshost:** Die Sendung gewinnt ihre Nachrichten **aus den Beiträgen, die Factchecker erstellt** (Beitrag plus `_fc_event_id` verweist auf Ereignis, Aussagen und Quellen), und erzeugt daraus **sprechbare Meldungen** (Sprechtext ohne Klammern, Zahlen und Abkürzungen ausgeschrieben, mit Quellen- und KI-Kennzeichnung). Dazu kommen virtuelle Redaktionen (Ressort, Moderatoren/Mitarbeiter, Senderstil, Quellen- und Rubrikenregeln), Sendungen (Länge, Rubriken, Format), Sendungsplanung (Zeitplan, Eilausgaben, Kurzmeldungen), Verteilung (Telegram, Social, Feed, Archivseite).

Architektur:

1. **Plugin (PHP):** Admin-Seiten, Post-Types `anh_redaktion`, `anh_show`, `anh_episode`, Tabelle `anh_jobs`, Zeitplanung (Action Scheduler/WP-Cron), Auswahl der Beiträge, Sprechtext-Entwurf über die Factchecker-KI-Verbindung, Freigaben, Protokoll, Blöcke/Shortcodes für Archiv und Player. Zugriff auf Factchecker nur über eine Adapterklasse (`Source\Factchecker`).
2. **Erzeugung der Sendung, zwei Wege über eine gemeinsame Auftragsschnittstelle (`Renderer`-Interface):**
   - **Standard: OpenHands-Umgebung von Factchecker.** Factchecker hat bereits einen OpenHands-Treiber (V1-App-Server-API, eine Sandbox und eine dauerhafte „Anker“-Unterhaltung, Antworten kommen als JSON, Wartezeiten, Limits `MAX_RUNNING` 5, Verbrauchs- und Startzähler). autonewshost nutzt dieselbe Verbindung und dieselben Limits. Das Plugin schickt einen Auftrag (Sprechtexte, Stil, Studio-/Moderatorendaten, Ziel-URL), die Sandbox führt die vorhandenen Render-Skripte aus (Piper, FFmpeg, Untertitel) und lädt das Ergebnis per REST zurück in die Mediathek. Vorteil: kein eigener Render-Server, Last nicht auf dem Webhost, bestehende Skripte bleiben nutzbar.
   - **Alternative: direkt in der WP-Installation.** Für Sprechtext, Audio über externe TTS und einfache Folgen; Video nur, wenn FFmpeg/Piper auf dem Host vorhanden sind (Prüfung beim Einrichten).
3. **Verteilung:** Logik, Freigaben und Protokoll im Plugin.

Wichtig für den OpenHands-Weg: Der heutige Factchecker-Treiber ist auf **Textantworten (JSON)** ausgelegt, nicht auf Dateien und lange Rechenläufe. Er braucht eine kleine Erweiterung (Aufträge mit Dateiübergabe, Rückruf/Hochladen mit Einmal-Token, längere Laufzeit, Sandbox mit FFmpeg/Piper vorbereitet). Außerdem erreicht die Sandbox WordPress nur, wenn die Seite von außen per HTTPS erreichbar ist; bei rein lokalen Installationen (Docker-Stack auf `localhost`) geht dort nur der Weg „Plugin holt Ergebnis ab“ (Pull).

Schlüssel bleiben bei Factchecker. Die Sandbox bekommt nur Auftragsdaten und ein kurzlebiges Upload-Token.

## 3. Was vom bisherigen autonewshost brauchbar ist

**Weiterverwenden (laufen künftig in der OpenHands-Sandbox oder als Vorlage):**
- Rendering: `render_segment.py`, `assemble_segments.py`, `produce_show.py`, `story_card.py`, `video_branding.py`, `short_update_video.py`, `lipsync.py`, Untertitel (`subtitle_alignment.py`), Reel-/Avatar-Skripte, `motion_graphics.py`.
- KI-Kennzeichnung (`ai_disclosure.py`, `docs/guide/ki-kennzeichnung.md`), Senderstil (`sender_style*.py`), Mediarechte (`media_rights.py`, `media_store.py`).
- Sendungs-Konzept: Shows, Rubriken, Sendungsplan (`shows.py`, `show_schedule.py`, `check_schedule.py`), Kurzmeldungen (`short_updates.py`).
- Archiv-Logik (`archive_store.py`, `broadcast_archive.py`), Backup, Sicherheitsprüfungen (Konzepte; Umsetzung auf WP-Mittel).
- Pläne mit Substanz: Wellen- und Feinplanung 0.3 bis 1.0 (Avatare, Studio, Shows, Kurzvideos, Social, Kosten) und die Ergänzungen unter `planning/` für Studio-Wizard, Sendungsplugins, Social Media, Mitarbeiterzugang, Videoarchiv, Kostenvorschau, Mehrsprachigkeit. Diese Themen bleiben fachlich gültig; neu zuzuschneiden sind nur die Schnittstellen zur Meldungsgewinnung.
- Dokumentation zu Betrieb, Datenschutz, Nutzungsrichtlinie.

**Entfällt:**
- `collect_news.py`, `feed_resilience.py`, Feed-Katalog und Recherche-Skripte (`research/`), `editorial_pipeline.py`, `analyze_topics.py`, `article_enrichment.py`, `breaking_news.py`, `llm_pair_judge.py`, `news_policy.py` (Teile), `search_index.py`, `homepage.py`, `section_pages.py`, `article_pages.py`, `site_meta.py` und die statische Website unter `docs/` (Nachrichtenübersicht, Suche, Startseite).
- Eigene Admin-Oberfläche in Python (`admin_server.py`, `admin_auth.py`, `admin_hash.py`) samt Anmeldung/HTTPS/TLS (`tls_certs.py`): WordPress übernimmt Anmeldung, Rollen, HTTPS (Caddy-Stack von Factchecker).
- Provider-Registry/-Runtime/-Budget (`provider_*.py`, `processing_location.py`) im Kern: ersetzt durch die Factchecker-Verbindungen; nur Render-spezifische Anbieter (z. B. Avatar-Dienste) brauchen eigene Treiber.
- GitHub-Actions-Betrieb als Sendungsmotor (`news.yml`, `short-updates.yml`, Pages-Deploy), `service.py`, Dockerfile/compose in heutiger Form, `merge_watch.py`/`release.py` in der jetzigen Gestalt.
- Die Koordinationsregeln (Queues, Wellen) bleiben für die Arbeitsweise, die Aufgaben-Issues der Meilensteine 0.3 bis 1.0 müssen aber neu geschnitten werden (viele fallen weg oder verschieben sich).

## 4. Meilensteine (Vorschlag, keine Terminschätzung)

- **M0 Fundament:** Tag `python-0.2` setzen, Lizenzwechsel auf GPL-3.0-or-later, neues Plugin-Gerüst (Header, `Requires Plugins`, Autoloader, Aktivierungsprüfung auf Factchecker mit Mindestversion), Repo-Struktur festlegen, CI (PHPUnit mit WP-Testsuite, PHPCS wie in Factchecker), Entwicklungsumgebung: einfacher Compose-Stack nur für Tests (Abschnitt 6a), kein Image-Build.
- **M1 Redaktionen, Lesen und Auswählen:** virtuelle Redaktionen (Ressorts, Mitarbeiter, Stil), Adapter auf Factchecker-Beiträge (Beitrag, Ereignis, Aussagen, Bewertung, Quellen), Sendungsvorlagen (Ressorts, Länge, Gewichtung, Sperrlisten), Auswahl-Algorithmus für eine Folge (nur Ereignisse ab bestimmter Bewertung, Eilmeldungen vorrangig), Vorschau im Admin ohne Rendering.
- **M2 Sprechbare Meldungen:** Umwandlung der Beiträge in Sprechtext, Textentwurf je Ereignis und Gesamtablauf über Factchecker-KI-Verbindung, Quellennennung und KI-Kennzeichnung im Text, Freigabe-Stufen (automatisch, Entwurf, Redaktion), Kostenvorschau.
- **M3 Erzeugung:** Job-Tabelle, `Renderer`-Interface, OpenHands-Renderer (Auftrag, Sandbox-Vorbereitung mit Render-Skripten, Rückgabe per Upload-Token oder Abholung), einfacher Direktweg in WP; erste Folge als Audio und Video mit Untertiteln, Ablage in der Mediathek, Episode als WP-Inhalt mit Player und Quellenliste.
- **M4 Zeitplan und Verteilung:** Sendungsplan, Kurzmeldungen, Telegram, Video-/Podcast-Feed, Archiv (Jahr/Monat/Tag), Aufräumen und Backup.
- **M5 Studio, Moderatoren, Avatare:** Studiogestaltung, Moderatorenverwaltung, Lippenbewegung/Avatar-Dienste, Mitarbeiterzugang über WP-Rollen.
- **M6 Kurzvideos und Social:** Reels, Social-Kanäle mit Freigabe und Protokoll, Kosten- und Betriebsübersicht.
- **M7 Stabilisierung und Veröffentlichung:** Datenschutz, Sicherheit (Nonces, Capabilities, Secrets), Migration aus der Python-Welt (config.json -> Einstellungen), Release-Zip, ggf. WordPress.org-Einreichung.

### 4a. Ziel für Version 1.5: Redaktionssystem im Frontend (Vorgabe Peter, 27.12.2026)

**Ziel:** Ab 1.5 läuft die gesamte Redaktionsarbeit in einer eigenen Oberfläche im Frontend. WordPress bleibt die technische Grundlage, tritt für die Redaktion aber möglichst nicht in Erscheinung. Bis 1.0 bleibt die Bedienung im WP-Backend wie geplant; an den Wellen 3 bis 7 ändert sich der Umfang nicht.

**Umfang (Vorschlag, Feinplanung nach 1.0):**
- Redaktionen, virtuelle Mitarbeiter, Sendungen, Sprechtexte, Vorschau, Freigabe, Zeitplan, Folgen und Übersichten im Frontend, auch am Handy bedienbar.
- Eigene Anmeldeseite und eigene Adresse; Redaktionsrollen sehen weder Admin-Leiste noch `wp-admin`. Administration und Betrieb (Verbindungen, Schlüssel, Updates) bleiben im Backend.
- Das Verschleiern dient der Bedienung und ist kein Schutz: Rechte werden weiter auf dem Server geprüft, und WordPress bleibt technisch erkennbar. Die KI-Kennzeichnung bleibt sichtbar.

**Schon bis 1.0 beachten, damit kein Umbau nötig wird (Vorschlag, noch nicht entschieden):**
- **Logik getrennt von den Admin-Seiten:** `src/Admin/` nimmt nur Eingaben entgegen und zeigt an. Prüfen, Speichern und Freigeben liegen in den Fachklassen (`src/Newsroom/`, `src/Show/`, `src/Approval/`, `src/Schedule/`).
- **Über REST erreichbar machen können:** Fachklassen nehmen einfache Daten entgegen und geben Ergebnisse oder Fehler zurück, ohne `$_POST`, Weiterleitung oder HTML. Die REST-Routen selbst entstehen erst mit 1.5, soweit eine Zeile sie nicht früher braucht.
- **Rechte nur über `anh_`-Capabilities** und die Zuordnung je Redaktion (Abschnitt 6c), nie über „ist im Backend“ oder `manage_options` für Redaktionsarbeit.
- **Keine festen Links auf `wp-admin`** in Benachrichtigungen und Protokoll; Adressen über eine zentrale Stelle erzeugen.

## 5. Entscheidungen und offene Punkte

**Entschieden (Peter, 27.12.2026):**
- **Repo:** gleiches Repo `ploeffler/autonewshost`. Der Python-Stand wird vor dem Umbau als Tag gesichert (Vorschlag `python-0.2`), `main` wird neu aufgebaut (`plugin/autonewshost/`, Render-Skripte als Paket für die Sandbox). Das Umsetzen braucht einen eigenen Auftrag.
- **Lizenz:** Umstellung auf GPL-3.0-or-later (wie Factchecker). Folgen: `LICENSE` ersetzen, Lizenzhinweise in README/Plugin-Kopf, Nutzungsrichtlinie als separater Hinweis zur Nutzung der erzeugten Inhalte beibehalten (nicht als Lizenzbedingung), Rechtegeber-Hinweis prüfen (Beiträge fremder Mitwirkender unter PolyForm bisher? Quelle: Alleinurheber ploeffler, daher unkritisch), Drittbibliotheken und Modelle (Piper, Avatar-Modelle) auf GPL-Vereinbarkeit prüfen.
- **Rendern:** Standard OpenHands-Umgebung von Factchecker, Direktweg in WP als Alternative.
- **Factchecker-API:** Issue angelegt: https://github.com/ploeffler/Factchecker/issues/530 (Lese-API, KI-Aufrufe, Dateiaufträge mit Upload-Token).

**Noch offen:**
1. Gelten die Queue- und Wellenregeln (`START.md`, `docs/guide/arbeitsregeln.md`) für den Neustart weiter? Der Wellenplan 0.3 bis 1.0 müsste neu geschrieben werden.
2. Treiber-Erweiterung in Factchecker (Empfehlung, im Issue vermerkt) oder eigener OpenHands-Client.

## 6a. Docker-Image: WordPress-Stack nach dem Factchecker-Vorbild (Vorgabe Peter, 27.12.2026)

**Ziel:** eine fertige WP-Installation (Stack) mit den Plugins **Factchecker** und **autonewshost** und dem Theme **Blocksy**, alles mit Auto-Update.

**So ist das Vorbild in `ploeffler/factchecker` gebaut:**
- `docker/Dockerfile`: Basis `wordpress:php8.3-apache`, WP-CLI eingebaut, das Plugin liegt im Image unter `/usr/src/...` (wp-content ist ein Volume und wird beim Start befüllt).
- `docker/factchecker-setup.sh` (Entrypoint): wartet auf WP, **kopiert das Plugin aus dem Image, wenn es fehlt oder älter ist**, installiert WP beim ersten Start (`wp core install`, Sprache de_DE), aktiviert das Plugin, schreibt Optionen aus der `.env` (KI-Anbieter, Schlüssel), schaltet Besuchs-Trigger aus. Danach **aktualisiert sich das Plugin selbst aus den GitHub-Releases** (Updater im Plugin, im WP-Update-Dialog, auch automatisch). Rolle `cron`: eigener Container startet alle N Minuten `wp factchecker run` und jede Minute `wp cron event run --due-now`; WP-Cron per Seitenaufruf ist abgeschaltet.
- `docker-compose.yml`: Dienste `caddy` (HTTPS, einziger mit offenen Ports; Betriebsarten lokal / eigene Domain / DNS-Challenge, eigenes Caddy-Image `factchecker-caddy`), `db` (MariaDB 11), `wordpress`, `cron`, `ollama` (lokales Modell); dazu `docker/portainer/docker-compose.yml` ohne Build, alles aus der Registry. Konfiguration über `.env`.
- Release-Workflow baut bei Versionen x.y (nicht bei Patch-Releases) die Images `ghcr.io/ploeffler/factchecker` und `...-caddy` als `:latest` und `:vX.Y.Z`.
- Blocksy: im Factchecker-Stack **nicht** installiert; nur Doku (`docs/blocksy-*.md`) und Anpassungen im Plugin (`src/Frontend/Blocksy*`). Das Installieren und Auto-Update des Themes ist neu.

**Vorschlag für den neuen Stack (Image `ghcr.io/ploeffler/autonewshost`):**
1. Basis: das Factchecker-Image oder dieselbe Basis wie dort; **Factchecker bleibt eigene Quelle** (wird beim Start aus der aktuellen Release geholt bzw. aus dem Image kopiert), autonewshost kommt als zweites Plugin dazu. Kein Fork des Factchecker-Codes.
2. Setup-Skript nach Vorbild erweitert: installiert Blocksy (`wp theme install blocksy --activate`, Quelle wordpress.org) und aktiviert es, aktiviert beide Plugins (Factchecker zuerst), schreibt die Verbindungsoptionen (inklusive OpenHands für die Erzeugung).
3. **Auto-Update für alle drei:** Plugins über ihre GitHub-Updater, Theme über wordpress.org; zusätzlich `wp option update`-gesteuerte Auto-Update-Schalter beziehungsweise Filter `auto_update_plugin`/`auto_update_theme` für diese drei (per `.env` abschaltbar; Standard an auf Wunsch von Peter). Core-Updates: nur Nebenversionen automatisch.
4. Cron-Container wie im Vorbild, zusätzlich Aufruf der Sendungsplanung (`wp cron event run --due-now` reicht, da sie über Action Scheduler läuft).
5. Caddy/HTTPS, Portainer-Compose, `.env.example` und Doku wie im Vorbild; Images nur bei x.y-Releases.
6. Offene Punkte: Image-Tag-Kopplung (feste Version von Factchecker und autonewshost im Image gegenüber „immer neueste“, Auto-Update überschreibt sonst die Pinning-Absicht), Blocksy ist GPL-3.0 und mit dem Stack vereinbar, Ollama weiter Standardmodell oder nur OpenHands/Anbieter.

**Entschieden (Peter, 27.12.2026):** Das Docker-Image wird **erst ab Version 1.0** gebaut; bis dahin gibt es keinen Image-Build und keinen Image-Release-Workflow. **KI-Modelle laufen ausschließlich über die Factchecker-API:** kein eigener Ollama-Dienst, keine eigenen KI-Provider und keine Schlüssel im autonewshost-Stack oder -Plugin (die Punkte 4 und 6 zu Ollama und zum Cron unten sind entsprechend zu lesen: kein Ollama-Container, Modelle stellt Factchecker bereit). Bis 1.0 genügt für Entwicklung und Tests ein einfacher Compose-Stack (WordPress, MariaDB, beide Plugins, Blocksy) in W0-C; Caddy/Portainer/Release-Images folgen in W7-F.

**Einordnung in die Wellen (überholt, siehe Entscheidung oben):** Zeile W0-C (CI und Entwicklungsstack) bleibt klein; neu **W0-G** „Stack und Image“ (Dockerfile, Setup-Skript, Compose, Portainer, Caddy-Nutzung, Release-Workflow für Images; Dateien `docker/`, `docker-compose.yml`, `.env.example`, `.github/workflows/release*.yml`). W7-F übernimmt die Docker- und Release-Dateien allein; bis dahin liegen nur `docker/dev/` (W0-C) vor.

## 6b. Auslöser: reicht der Remote-Cron von Factchecker? (Frage Peter, 27.12.2026)

**Befund im Factchecker-Code (`src/Run/Triggers.php`, `Runner.php`):**
- Der Remote-Cron ist `GET|POST /wp-json/factchecker/v1/run?key=...` (Schlüssel aus der Option `factchecker_cron_key`). Er ruft nur `Runner::run()` auf. Das nimmt eine Sperre (Transient) und feuert nacheinander die Aktionen `factchecker_stage_fetch|group|breaking|check|publish`. Weitere Auslöser: `wp factchecker run`, Seitenaufrufe (Hook `shutdown`, nur wenn das Intervall, Standard 15 Minuten, vorbei ist, per Loopback-Aufruf an dieselbe Route) und der Backend-Knopf.
- Er stößt **weder WP-Cron noch Action Scheduler an.** Factchecker plant eigene Folgeaufgaben mit `wp_schedule_single_event` (WP-Cron); Action Scheduler nutzt es gar nicht. Im Docker-Stack ist WP-Cron per Seitenaufruf abgeschaltet und der Cron-Container ruft jede Minute `wp cron event run --due-now` auf, dazu alle N Minuten `wp factchecker run`.
- Wer nur die Remote-Cron-URL aufruft (externer Dienst), bekommt also die Factchecker-Stufen, aber **keine fälligen WP-Cron-Ereignisse**. Läuft WP-Cron nicht anderweitig (Seitenaufrufe oder System-Cron), bleiben auch Factchecker-eigene Folgeaufgaben liegen.

**Antwort:** Der Factchecker-Cron reicht als Takt **nicht allein** und ist auch nicht das richtige Werkzeug für Sendungen. Er läuft nur etwa alle 15 Minuten, nur bei fälligem Intervall, nur wenn kein anderer Lauf die Sperre hält, und er startet nichts, was autonewshost per WP-Cron oder Action Scheduler plant.

**Folgerung für den Zeitplan der Sendungen (Zeile W2-E, Ergänzung):**
1. autonewshost hat **eine idempotente Tick-Funktion** (`Schedule::tick()`): prüft alle Sendungsvorlagen, ob eine Folge fällig ist (auch verspätete oder verpasste, nach dem Vorbild von `check_schedule.py`), legt fehlende Aufträge an und stößt wartende an. Zustand liegt in der Datenbank, nicht im Aufrufer, daher ist mehrfacher Aufruf unschädlich.
2. Der Tick wird von **mehreren Wegen** aufgerufen, damit ein Ausfall eines Weges nicht schadet: (a) Aktion `factchecker_stage_publish` (läuft bei jedem Factchecker-Lauf, nutzt den vorhandenen Remote-Cron mit, spätestens nach dem Veröffentlichen neuer Beiträge, ohne neue Abhängigkeit von dessen Sperre; Tick darf nur kurz sein und nur Aufträge anlegen); (b) WP-Cron/Action Scheduler-Ereignis jede Minute; (c) `wp autonewshost tick`; (d) eigene REST-Route mit eigenem Schlüssel für externe Cron-Dienste, damit autonewshost auch ohne laufendes WP-Cron und ohne Factchecker-Lauf getaktet werden kann.
3. **Schwere Arbeit nie im Factchecker-Lauf:** Sprechtext erzeugen, rendern, verteilen laufen als eigene Aufträge (`anh_jobs`, Action Scheduler oder OpenHands-Rückruf), nicht in der Factchecker-Sperre. Der Tick legt sie nur an.
4. **Eilausgaben:** über Aktion `factchecker_breaking` (feuert beim Erkennen einer Eilmeldung) einen Auftrag anlegen; Tick holt nach, wenn die Aktion verpasst wurde.
5. **Einrichtung:** Doku und Gesundheitsprüfung im Admin: zeigt, wann der letzte Tick lief und über welchen Weg, warnt bei „kein Tick seit X Minuten“ und empfiehlt System-Cron (`wp cron event run --due-now` jede Minute) oder den externen Aufruf von (d). Im späteren Docker-Stack (W7-F) übernimmt der Cron-Container das, wie im Factchecker-Vorbild.
6. Gewünschte Gegenseite (in Issue #530 ergänzbar, optional): Factchecker könnte seinen Lauf so erweitern, dass er nach den Stufen `do_action( 'factchecker_run_finished' )` und fällige WP-Cron-Ereignisse anstößt; nicht nötig, wenn Punkt 2 umgesetzt ist.

## 6c. Redaktionsrechte (Vorgabe Peter, 27.12.2026: „autonewshost bietet den ganzen redaktions-rechte-*.*“)

**Lesart:** autonewshost liefert den **vollständigen Satz an Redaktionsrechten** (Wildcard gemeint: alle Rechte der Redaktions- und Sendungsarbeit, keine Lücken). Im Repo und in Factchecker gibt es keine Datei oder Rechtegruppe dieses Namens; gefunden habe ich nur die bisherige Planung T220/T221 (zwei Zugänge: gemeinsamer Redaktionszugang und Konfigurationszugang, keine Einzelkonten) und in Factchecker nur `manage_options`, `edit_post`, `manage_categories` sowie die Rechte-Tabelle im Tab „Rechte & Seiten“ (Filter `factchecker_public_roles`). **Abweichung zur alten Planung:** In WordPress gibt es echte Benutzer, also wird aus „zwei Zugängen“ ein Rollen- und Capability-Konzept; virtuelle Mitarbeiter (Moderatoren) bleiben Inhalte ohne Login.

**Vorschlag:**
- **Capabilities mit Präfix `anh_`**, je Objekt und Aktion, vollständig über alle Aktionen: `anh_manage_settings`, `anh_manage_connections_link` (nur Verweis; Schlüssel bleiben bei Factchecker), `anh_manage_newsrooms`, `anh_manage_staff` (virtuelle Mitarbeiter), `anh_manage_shows`, `anh_edit_scripts`, `anh_review_scripts`, `anh_approve_episodes` (Freigabe einer konkreten Version), `anh_publish_episodes`, `anh_delete_episodes`, `anh_manage_schedule`, `anh_trigger_breaking`, `anh_run_jobs`, `anh_view_costs`, `anh_manage_distribution` (Telegram, Social, Feeds), `anh_view_log`, `anh_manage_studio`, `anh_manage_media`. Dazu Meta-Capabilities je Redaktion (`anh_edit_newsroom` mit Prüfung, ob der Benutzer dieser Redaktion zugeordnet ist).
- **Rollen:** Redaktionsleitung, Redakteur, Moderationsredakteur (Sprechtexte), Produktion (Rendern, Medien), Freigeber (nur Freigabe), Beobachter (nur lesen), und Betrieb/Konfiguration (Verteilung, Kosten, Einstellungen). Administratoren bekommen alle. Rollen werden bei Aktivierung angelegt und bei Deaktivierung nicht gelöscht; `uninstall` entfernt sie nur auf Wunsch.
- **Zuordnung je Redaktion:** Benutzer sind einer oder mehreren Redaktionen zugeordnet; Rechte gelten nur dort (Mehrredaktionsbetrieb, ohne Mandantensystem).
- **Grundsätze aus der alten Planung bleiben:** Betrieb/Geheimnisse getrennt von Redaktion (Redaktionsrollen sehen keine Schlüssel, die liegen ohnehin bei Factchecker), Freigabe nur für eine konkrete Version und bei Änderung erneuert, konkurrierende Entscheidungen atomar, menschliche Entscheidung getrennt von automatischer KI-Entscheidung, Freigabe ist nie ein Nebeneffekt einer anderen Rolle (kein Recht „Konfiguration“ schließt „Freigabe“ ein). Jede REST-Route und jede Admin-Aktion prüft Capability und Nonce; Tests prüfen die Matrix Rolle × Aktion vollständig, damit keine Lücke bleibt.
- **Zusammenspiel mit Factchecker:** eigene Rechte gelten nur für autonewshost-Objekte; Factchecker-Beiträge, -Quellen und -Verbindungen bleiben bei Factchecker (`manage_options` bzw. dessen Rechte). Lesen von Factchecker-Daten über die Fassade (Issue #530) setzt ein Factchecker-Recht oder eine Rolle `anh_*` mit ausdrücklicher Abbildung voraus; Vorschlag dort: eigenes Lese-Recht `factchecker_read_events`.
- **Entschieden (Peter, 27.12.2026):** feste Standardrollen plus Filter `anh_roles`, keine eigene Rollenverwaltung vor 1.0.

**Wellen:** neu **W1-F** „Rollen und Capabilities“ (Dateien `src/Roles/`, Aktivierung/Deinstallation, Testmatrix); W2-C, W2-D, W3-A, W4-A..D und alle Admin-Zeilen nutzen die Capabilities aus W1-F und dürfen keine eigenen anlegen.

### 6d. Vollständig virtueller Betrieb (Vorgabe Peter, 27.12.2026)

**Entschieden:** Rollen = feste Standardrollen plus Filter `anh_roles` bis 1.0 (Empfehlung angenommen). **Zusätzlich muss alles auch 100 % virtuell laufen**, ohne einen realen Mitarbeiter. Menschliche Beteiligung ist immer optional.

- **Virtuelle Rollen:** Jede Redaktionsrolle (Redakteur, Moderationsredakteur, Produktion, Freigeber, Redaktionsleitung) kann von einem **virtuellen Mitarbeiter** besetzt sein, der kein WP-Login hat. Er handelt über ein internes Dienstkonto je Redaktion (`anh_virtual_actor`, nur im Plugin benutzbar, nicht anmeldbar, ohne Passwort), das nur die Capabilities seiner Rolle hat. Jede Handlung wird mit dem virtuellen Mitarbeiter als Urheber und dem Vermerk „automatisch“ protokolliert.
- **Automatische Freigabe je Sendung einstellbar:** Stufen „alles automatisch“, „automatisch mit Prüfregeln“, „Entwurf für Menschen“, „Freigabe durch Menschen erforderlich“. Standard für neue Sendungen: automatisch mit Prüfregeln; pro Sendung und pro Redaktion überschreibbar, auch einzeln für Eilausgaben.
- **Prüfregeln für die virtuelle Freigabe (die automatische Freigabe ist kein Freibrief):** nur Ereignisse mit Factchecker-Bewertung über einer einstellbaren Schwelle, Quellen und Belege vorhanden, Sprechtext enthält nur Aussagen aus dem Beitrag (Abgleich), Längen- und Wortlistenprüfung (Sperrlisten), Kosten- und Mengenlimits, keine Freigabe, wenn Factchecker die Bewertung „Widersprüchlich“ oder „Nicht prüfbar“ führt, außer es steht ausdrücklich in der Sendungsvorlage. Zweite virtuelle Prüfstufe als eigene Rolle möglich (Vier-Augen auch ohne Menschen: Autor und Freigeber sind verschiedene virtuelle Mitarbeiter, möglichst mit anderer KI-Verbindung/Modell, soweit Factchecker das anbietet).
- **Eskalation:** Fällt eine Prüfregel durch, geht die Folge je Einstellung in „Entwurf“, wird verworfen oder wiederholt; Benachrichtigung nur, wenn Menschen zugeordnet sind. Fehlt jede menschliche Rolle, bleibt der Vorgang protokolliert und nicht veröffentlicht, außer die Sendung erlaubt „verwerfen und weiter“.
- **Menschen optional:** Sind reale Benutzer in Rollen eingetragen, haben sie Vorrang und können jede automatische Entscheidung übersteuern (Veto, Rücknahme, Löschen); die menschliche Freigabe gilt nur für die konkrete Version, die virtuelle ebenso.
- **KI-Kennzeichnung bleibt Pflicht** und lässt sich nicht abschalten: Folgen, Kurzvideos und Beiträge tragen sichtbare KI-Kennzeichnung (Bild/Ton/Text, Avatar als KI-erzeugt), Quellenangabe und Hinweis „automatisch erstellt und freigegeben“, wenn kein Mensch beteiligt war. Tests prüfen, dass kein Pfad (auch Direktweg, Feed, Telegram, Social) ohne Kennzeichnung veröffentlicht.
- **Betriebsbereitschaft ohne Menschen:** Standardredaktion „Allgemein“ mit vollständig virtueller Besetzung wird bei der Einrichtung angelegt (stabile ID `allgemein`); Einrichtungsassistent fragt Menschen nur optional ab. Gesundheitsprüfung warnt, wenn eine Sendung vollautomatisch veröffentlicht, aber keine Obergrenzen für Kosten und Menge gesetzt sind (ohne Limit läuft nichts, wie bei Factchecker).
- **Wellen:** W1-B (Redaktionen/Mitarbeiter) enthält die virtuellen Mitarbeiter und das Dienstkonto; W1-F die Matrix auch für virtuelle Akteure; W2-D (Freigabe-Stufen) setzt die vier Stufen und die Prüfregeln um; W2-E und W3 laufen ohne menschliche Auslöser; Test „100 % virtuell“ (Ende-zu-Ende ohne reale Benutzer) gehört in die Abnahme von W4 und W7.

## 7. Wellen für bis zu 5 parallele Coder-Threads

Regeln: je Zeile ein Thread, ein Branch, ein PR; Zeilen einer Welle berühren **verschiedene Verzeichnisse** (Spalte „Dateien“), gemeinsame Dateien (Hauptdatei des Plugins, `composer.json`, Einstellungs-Schema, Menü-Registry) gehört je Welle genau einer Zeile. Eine Welle beginnt erst, wenn die vorige gemergt ist. Aufwand S/M/L ohne Zeitangabe. Jede Zeile braucht Tests und Prüfbericht. Verzeichnisse relativ zu `plugin/autonewshost/`.

| Welle | Zeile | Inhalt | Dateien | Größe |
|---|---|---|---|---|
| **0** (Fundament, nacheinander) | W0-A | Tag `python-0.2`, Altbestand in `legacy/` verschieben, Lizenzwechsel GPL-3.0-or-later, README/Plugin-Kopf | Repo-Wurzel, `LICENSE`, `legacy/` | M |
| | W0-B | Plugin-Gerüst, Autoloader, Aktivierungsprüfung Factchecker (Mindestversion), Menü-Registry, Einstellungs-Schema | `autonewshost.php`, `src/Plugin.php`, `src/Settings/` | M |
| | W0-C | CI: PHPUnit/WP-Testsuite, PHPCS-Workflow, einfacher Test-Stack (Compose) | `.github/workflows/ci.yml`, `docker/dev/`, `composer.json`, `phpunit.xml.dist`, `phpcs.xml.dist` | S |
| **1** (Daten, 5 parallel) | W1-A | Adapter `Source\Factchecker` (Beiträge, Ereignisse, Aussagen, Quellen) mit Testdoppel | `src/Source/` | M |
| | W1-B | Redaktionen: Post-Type `anh_redaktion`, Ressorts, Mitarbeiter/Moderatoren, Stil | `src/Newsroom/` | M |
| | W1-C | Sendungen: Post-Type `anh_show`, Vorlagen (Länge, Rubriken, Gewichtung, Sperren) | `src/Show/` | M |
| | W1-D | Datenbank: `anh_jobs`, `anh_episodes`-Meta, Migrationen | `src/Data/` | S |
| | W1-F | Rollen und Capabilities (Abschnitt 6c), Testmatrix Rolle × Aktion | `src/Roles/`, `tests/Roles/` | M |
| | W1-E | KI-Kennzeichnung und Nutzungsrichtlinie als Text-/Metabausteine (aus `ai_disclosure.py`) | `src/Disclosure/` | S |
| **2** (Inhalt) | W2-A | Auswahl-Algorithmus je Folge (Bewertung, Eilmeldungen, Rubriken) | `src/Selection/` | L |
| | W2-B | Sprechtext: Beitrag -> sprechbare Meldung (Zahlen, Abkürzungen, Quellennennung), Prompts | `src/Script/` | L |
| | W2-C | Admin: Redaktionen und Sendungen bearbeiten | `src/Admin/Newsroom*`, `src/Admin/Show*` | M |
| | W2-D | Vorschau und Freigabe-Stufen (automatisch, Entwurf, Redaktion), Kostenvorschau | `src/Admin/Preview*`, `src/Approval/` | M |
| | W2-E | Sendungsplanung: Zeitplan, Eilausgaben, Kurzmeldungen; Tick mit vier Auslösern und Gesundheitsprüfung (Abschnitt 6b) | `src/Schedule/` | M |
| **3** (Erzeugung) | W3-A | `Renderer`-Interface, Auftragsablauf, Upload/Abholung, Mediathek-Ablage | `src/Render/Core/` | L |
| | W3-B | OpenHands-Renderer; Texte und KI nur über die Factchecker-API (setzt Factchecker #530 Teil 3 oder eigenen Client voraus) | `src/Render/OpenHands/` | L |
| | W3-C | Direktweg in WP (Audio über TTS, FFmpeg wenn vorhanden), Hostprüfung | `src/Render/Local/` | M |
| | W3-D | Render-Skriptpaket für die Sandbox (aus `render_segment`, `assemble_segments`, `subtitle_alignment`, `video_branding`), Tests | `worker/` | L |
| | W3-E | Episode als WP-Inhalt: Player, Quellenliste, Untertitel, Archivblock | `src/Episode/`, `blocks/` | M |
| **4** (Verteilung) | W4-A | Telegram | `src/Publish/Telegram/` | M |
| | W4-B | Video-/Podcast-Feed, Archivseite Jahr/Monat/Tag | `src/Publish/Feed/` | M |
| | W4-C | Aufräumen, Backup, Aufbewahrung | `src/Maintenance/` | S |
| | W4-D | Kosten- und Betriebsübersicht (nutzt Factchecker-Verbindungen) | `src/Admin/Costs*` | M |
| | W4-E | Dokumentation Betrieb/Datenschutz (aus `docs/guide`) | `docs/` | S |
| **5** (Studio und Avatare) | W5-A | Studiogestaltung und Wizard | `src/Studio/` | L |
| | W5-B | Moderatoren, Mitarbeiterzugang über WP-Rollen | `src/Staff/` | M |
| | W5-C | Lippenbewegung/Avatar im Skriptpaket | `worker/avatar/` | L |
| | W5-D | Avatar-Dienste als Treiber | `src/Render/Avatar/` | M |
| | W5-E | Mehrsprachigkeit der Sendungen (an Factchecker-Zielsprache gekoppelt) | `src/I18n/` | M |
| **6** (Kurzvideos, Social) | W6-A..E | Reels, Social-Kanäle mit Freigabe und Protokoll, Social-Texte, Kanal-Treiber (je 1 Kanal), Statistik | `src/Reel/`, `src/Social/` | M bis L |
| | W7-F | Stack und Image (siehe 6a), Bau erst jetzt, Release 1.0 | `docker/`, `docker-compose.yml`, `.env.example`, `.github/workflows/release.yml` | L |
| **7** (Stabilisierung) | W7-A..E | Sicherheitsprüfung (Nonces, Capabilities, Secrets), Datenschutz, Migration `config.json` -> Einstellungen, Release-Zip, Gesamtabnahme | quer, daher nacheinander | M |

Querzeile **W0-F:** `START.md`, `CLAUDE.md`, `AGENTS.md`, `docs/guide/arbeitsregeln.md` von Mischbetrieb, OpenHands-Wecker und Merge-Wächter-Teilen bereinigen; nur Planungs-Thread, kein Code.

Hinweise: Wellen 3 und 5 hängen an Factchecker #530 (Teil 3) beziehungsweise an der Entscheidung für den eigenen Client. Zeilen, die im Plan als „(a/b)“ zu groß werden, werden beim Anlegen geteilt. Issues und Threads werden erst nach Freigabe von Peter angelegt.

## 6. Was ich nicht geprüft habe

- Laufzeitverhalten von Factchecker 2.0.8 (nicht gestartet); die README nennt mehrere Funktionen „nicht live getestet“.
- Ob die Factchecker-KI-Verbindungen für fremde Plugins sauber aufrufbar sind (im Code nur als „intern“ erkennbar; Gegenstand von Issue 530).
- Aufwandsschätzung: ohne Durchsatzmessung keine Zeitangaben.
