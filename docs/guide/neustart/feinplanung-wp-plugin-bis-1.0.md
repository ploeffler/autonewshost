# Feinplanung autonewshost als WP-Plugin bis Version 1.0

> **Teilweise überholt (28.12.2026):** Factchecker ist keine Voraussetzung mehr, und die Redaktion kommt früher ins Frontend. Es gilt [`planaenderung-1.1.md`](planaenderung-1.1.md), wo sie abweicht.

Stand 27.12.2026. Ergänzung zu [plan-autonewshost-wp-plugin.md](plan-autonewshost-wp-plugin.md) (Abschnitte 5 bis 7). **Nur Planung: keine Issues, Threads, Branches oder Repo-Änderungen. Nichts ist freigegeben.** Schnittstellen, Dateinamen und Testfälle sind Vorschläge; die Code-Thread-Sitzung gleicht sie mit dem Ist-Stand ab und legt Abweichungen als Kommentar im Issue ab.

## Gemeinsame Regeln für jede Zeile

- **Ein Thread = ein Issue = ein Branch = ein PR.** Bis zu 5 Zeilen je Welle parallel, nie zwei an denselben Dateien. Eine Welle beginnt erst, wenn die vorige gemergt ist. Kein Mischbetrieb, kein OpenHands-Coding; alle Zeilen sind Claude-Threads (ANH-CODE, -CODE-2 bis -CODE-5). Merge durch ANH-MERGE, bis Version 1.0 mit Dauerfreigabe für grüne PRs (`docs/guide/arbeitsregeln.md`, Abschnitt 6).
- Branch `feat/<Issue>-<kurzname>`; Pfade sind relativ zu `plugin/autonewshost/`, sofern nicht anders genannt. Namensraum PHP `Autonewshost\`, Präfix `anh_`, Textdomain `autonewshost`, PHP 8.1, WP 6.5, WPCS/PHPCS wie Factchecker.
- **Sicherheit in jeder Zeile:** Eingaben bereinigen, Ausgaben escapen, Nonce plus Capability bei jeder Aktion und REST-Route, `$wpdb->prepare`, keine Schlüssel im Plugin (KI und Verbindungen nur über Factchecker, Issue #530). **KI-Kennzeichnung ist nie abschaltbar.**
- **Tests:** PHPUnit mit WP-Testsuite (ab W0-C); Zeilen vor W0-C testen mit Brain Monkey. Jede Zeile nennt Befehle `composer test -- --filter <Name>` und `composer lint`; Prüfbericht im PR.
- **Abhängigkeit von Factchecker:** bis #530 gemergt ist, nutzt `Source\Factchecker` die interne `Store`-Klasse hinter einer Schnittstelle (`Source\EventSource`) mit Testdoppel; Wechsel auf die öffentliche API ist dann nur ein Austausch der Implementierung.
- **Größen:** S = 1, M = 2, L = 3 Punkte. Keine Zeitschätzung (kein Durchsatz gemessen).
- **Gemeinsame Dateien** gehören je Welle genau einer Zeile (genannt als „Eigner“): Plugin-Hauptdatei, `composer.json`, Menü-Registry, Einstellungs-Schema, Capabilities-Liste (Eigner W1-F), Tabellen-Schema (Eigner W1-D).

## Welle 0: Fundament (nacheinander, dann parallel)

### W0-A Altbestand sichern, Lizenz wechseln
M · Abhängig: – · Dateien: Repo-Wurzel, `LICENSE`, `README.md`, `legacy/`, `NUTZUNGSRICHTLINIE.md`

- **Ziel:** Python-Stand mit Tag `python-0.2` sichern, `main` für den Neuaufbau frei machen, Lizenz auf GPL-3.0-or-later.
- **Umfang:** Tag setzen (nach Freigabe); Python-Skripte, Tests, `docs/` (alte Website), `planning/`, `research/`, `scripts/` nach `legacy/` verschieben (Verlauf bleibt über `git mv`); `LICENSE` durch GPL-3.0 ersetzen; Plugin-Kopf-Hinweis vorbereiten; README neu (Zweck, Voraussetzung Factchecker, Lizenz, Status); Nutzungsrichtlinie bleibt als Hinweis zur Nutzung der Inhalte, nicht als Lizenzbedingung; Prüfen der Drittbibliotheken/Modelle (Piper, Avatar-Modelle) auf GPL-Vereinbarkeit als Liste in `docs/lizenzen.md`.
- **Schnittstellen:** keine. **Nicht tun:** Code löschen (nur verschieben), Workflows ändern (macht W0-C).
- **Abnahme:** Tag existiert und zeigt auf den alten Stand; `legacy/` enthält alle alten Dateien; `LICENSE` ist GPL-3.0; README beschreibt die neue Richtung; Lizenzliste vollständig.
- **Hinweis:** Löschen, Tag und Lizenzwechsel sind unumkehrbare Schritte und brauchen Peters ausdrückliche Freigabe je Schritt (Tag, Verschieben, Lizenz).

### W0-B Plugin-Gerüst
M · Abhängig: W0-A · Dateien: `autonewshost.php`, `src/Plugin.php`, `src/Settings/`, `src/Admin/Menu.php`, `uninstall.php`, `readme.txt`, `composer.json`, `languages/`

- **Ziel:** installierbares leeres Plugin mit Voraussetzungsprüfung.
- **Umfang:** Kopf mit `Requires Plugins: cross-source-fact-check`, `Requires at least 6.5`, `Requires PHP 8.1`; Autoloader wie Factchecker; `Plugin::boot()` auf `plugins_loaded`, prüft Factchecker aktiv und Mindestversion (Konstante), sonst Admin-Hinweis und keine weitere Initialisierung; Menü „Autonewshost“ (Registry, andere Zeilen hängen sich über Filter `anh_admin_pages` an); Einstellungs-Gerüst (Option `anh_settings`, Schema-Klasse, Defaults); `uninstall.php` (löscht nichts ohne Option „Daten beim Deinstallieren entfernen“); i18n-Grundlage (englische Quelltexte, `composer i18n`).
- **Schnittstellen:** `Plugin::requirements_met(): bool`; Filter `anh_admin_pages`; `Settings\Schema::defaults(): array`, `Settings\Store::get( string $key )`.
- **Abnahme:** Aktivierung ohne Factchecker zeigt Hinweis und bricht nicht mit Fehler ab; mit Factchecker erscheint das Menü; Deaktivieren/Aktivieren verändert keine Daten; PHPCS sauber; Test für beide Fälle.

### W0-C CI und Test-Stack
S · Abhängig: W0-B · Dateien: `.github/workflows/ci.yml`, `docker/dev/`, `phpunit.xml.dist`, `phpcs.xml.dist`, `tests/bootstrap.php`

- **Ziel:** CI und lokale Testumgebung.
- **Umfang:** PHPUnit mit WP-Testsuite (Matrix PHP 8.1/8.3, WP 6.5/neueste), PHPCS (WPCS wie Factchecker), Composer-Skripte `test`, `lint`, `i18n`; einfacher Compose-Stack `docker/dev/` (WordPress, MariaDB, Plugins Factchecker und autonewshost per Volume, Blocksy) nur für Entwicklung und Tests, **kein Image-Build**; Prüfbericht-Skript (`bin/verify.sh`: lint + test).
- **Abnahme:** CI läuft grün auf `main`; `docker compose -f docker/dev/compose.yaml up` startet eine Seite mit beiden Plugins; ein Beispieltest läuft in CI.

### W0-F Regeln bereinigen (Planungs-Thread, kein Code)
S · Abhängig: W0-A · Dateien: `START.md`, `CLAUDE.md`, `AGENTS.md`, `docs/guide/arbeitsregeln.md`

- **Ziel:** Arbeitsregeln für den Neustart: alles Threads, kein Mischbetrieb.
- **Umfang:** OpenHands-Wecker, Mischbetrieb, Merge-Wächter-Abschnitte und Python-spezifische Prüfungen (`verify.py`) streichen oder ersetzen; Wellenregeln und fünf Coder, Merge nach Freigabe, Prüfbericht mit `bin/verify.sh`, Verabschiedung beibehalten; Verweis auf Plan und Feinplanung.
- **Abnahme:** Regeln widersprechen sich nicht; keine Verweise auf entfernte Skripte; Peter hat gelesen und freigegeben.

## Welle 1: Daten und Rechte (5 parallel, nach Welle 0)

### W1-A Adapter auf Factchecker
M · Abhängig: W0-B · Dateien: `src/Source/`, `tests/Source/`

- **Ziel:** einzige Stelle, an der autonewshost Factchecker-Daten liest.
- **Schnittstelle:** `interface EventSource { events_since( int $ts, array $filter ): array; event( int $id ): ?Event; claims( int $event_id ): array; sources( int $event_id ): array; post_for( int $event_id ): ?int; }` mit Wertobjekten `Event`, `Claim`, `SourceRef` (nur Daten, keine Factchecker-Klassen nach außen); Implementierungen `FactcheckerStore` (interner Zugriff, bis #530 gemergt) und `FactcheckerApi` (später), Testdoppel `ArrayEventSource`. Filter: Zeitraum, Ressort, Sprache, Mindestbewertung, Eilmeldung, Limit/Offset. Aktionen-Anbindung: `factchecker_event_checked`, `factchecker_breaking`, `factchecker_stage_publish` werden in autonewshost-eigene Aktionen `anh_event_ready`, `anh_breaking`, `anh_tick_hint` übersetzt.
- **Abnahme:** Lesetests gegen eine Testdatenbank mit Factchecker-Schema (Fixtures); fehlende Felder führen zu Standardwerten statt Fehlern; keine Schreibzugriffe auf `fc_*`-Tabellen; Test, dass bei fehlendem Factchecker nichts geladen wird.

### W1-B Redaktionen und virtuelle Mitarbeiter
M · Abhängig: W0-B · Dateien: `src/Newsroom/`, `tests/Newsroom/`

- **Ziel:** Datenmodell der virtuellen Redaktionen.
- **Umfang:** Post-Type `anh_newsroom` (Name, Beschreibung, Ressorts (Factchecker-Ressorts), Sprache, Senderstil-Felder) und `anh_staff` (virtueller Mitarbeiter: Name, Rolle, Biografie, Stimme-Kennung, Bild(er), Zuständigkeiten, aktiv); Dienstkonto je Redaktion (`anh_virtual_actor`, nicht anmeldbar, ohne Passwort, nur intern nutzbar); Standardredaktion `allgemein` mit vollständiger virtueller Besetzung bei Aktivierung (Idempotent); Zuordnung echter Benutzer optional (Benutzer-Meta `anh_newsrooms`).
- **Schnittstellen:** `Newsroom\Repository::all()/find()/staff( $id, $role )`; `Newsroom\Actor::acting_as( StaffId )` (setzt Urheber im Protokoll); Filter `anh_default_newsroom`.
- **Abnahme:** `allgemein` entsteht genau einmal; virtuelles Konto kann sich nicht anmelden (Test auf `authenticate`); jede Rolle hat mindestens einen virtuellen Mitarbeiter; Mitarbeiter ohne Login haben keine Passwortfelder; Deaktivieren entfernt sie aus der Auswahl, löscht keine Folgen.

### W1-C Sendungsvorlagen
M · Abhängig: W0-B · Dateien: `src/Show/`, `assets/show-formats/*.json`, `tests/Show/`

- **Ziel:** Sendungen als Vorlagen.
- **Umfang:** Post-Type `anh_show` (Redaktion, Format, Länge, Rubriken mit Gewichten, Sperrlisten (Quellen, Begriffe), Mindestbewertung, Sprache, Studio-Verweis, Zeitplan-Verweis, Freigabestufe, Verteilkanäle); Format-Katalog (JSON) mit mindestens drei Formaten (z. B. Hauptausgabe, Kurzupdate, Wochenrückblick) und Prüfung (`validate_format()` gibt Fehlerliste); Importer für alte Konfigurationen (`config.json` → Sendungen, nur Funktion, Aufruf in W7-C).
- **Schnittstellen:** `Show\Template::get( $id ): array`, `Show\Formats::load()/validate()`.
- **Abnahme:** Alle Formate gültig; ungültige (doppelte id, unbekannter Segmenttyp) melden Fehler; Vorlage ohne Redaktion wird abgelehnt; Eilausgabe-Format vorhanden.

### W1-D Datenbank für Aufträge und Folgen
S · Abhängig: W0-B · Dateien: `src/Data/`, `tests/Data/`

- **Ziel:** Tabellen und Migrationen. **Eigner des Tabellen-Schemas.**
- **Umfang:** `anh_jobs` (id, type, episode_id, payload, status, attempts, started_at, finished_at, error, renderer), `anh_episodes` (id, show_id, planned_at, status, version, script_hash, media_ids, approved_by, approved_at, auto_approved), `anh_log` (id, object, action, actor_type virtuell/real, actor_id, details, created_at), `anh_usage` (Aufruf, Kosten, Verbindung, Zweck); Schema-Version-Option, `dbDelta`, Migrationsrahmen, Aufräumen.
- **Schnittstellen:** `Data\Jobs::enqueue/claim/complete/fail`, `Data\Log::add()`.
- **Abnahme:** Installation und Update ohne Fehler; Claim ist atomar (zwei parallele `claim` holen nie denselben Auftrag; Test); Uninstall-Option entfernt Tabellen.

### W1-E KI-Kennzeichnung
S · Abhängig: W0-B · Dateien: `src/Disclosure/`, `tests/Disclosure/`

- **Ziel:** Pflicht-Kennzeichnung als Baustein (aus `legacy/scripts/ai_disclosure.py` und `docs/guide/ki-kennzeichnung.md`).
- **Schnittstelle:** `Disclosure\Label::for( Episode|Reel|Post, array $facts ): array` (Texte für Beschreibung, Untertitel/Einblendung, Metadaten, „automatisch erstellt und freigegeben“ wenn `auto_approved`), `Disclosure\Gate::assert( $payload )` (wirft, wenn Kennzeichnung fehlt).
- **Abnahme:** Es gibt keinen Weg, die Kennzeichnung abzuschalten (kein Filter ändert sie auf leer; Test); alle Ausgabepfade müssen `Gate::assert` aufrufen (wird in W3-E, W4-A, W4-B, W6 geprüft); Texte in Deutsch und Englisch.

### W1-F Rollen und Capabilities
M · Abhängig: W0-B · Dateien: `src/Roles/`, `tests/Roles/` (**Eigner der Capability-Liste**)

- **Ziel:** vollständiges Rechtekonzept (Plan 6c, 6d).
- **Umfang:** Capabilities `anh_manage_settings`, `anh_manage_newsrooms`, `anh_manage_staff`, `anh_manage_shows`, `anh_edit_scripts`, `anh_review_scripts`, `anh_approve_episodes`, `anh_publish_episodes`, `anh_delete_episodes`, `anh_manage_schedule`, `anh_trigger_breaking`, `anh_run_jobs`, `anh_view_costs`, `anh_manage_distribution`, `anh_view_log`, `anh_manage_studio`, `anh_manage_media`; Rollen Redaktionsleitung, Redakteur, Moderationsredakteur, Produktion, Freigeber, Beobachter, Betrieb; Administratoren alle; Meta-Capability je Redaktion; Filter `anh_roles`; virtuelle Akteure erhalten dieselbe Rollenmatrix über das Dienstkonto aus W1-B.
- **Schnittstelle:** `Roles\Matrix::allowed( Actor $a, string $cap, ?int $newsroom ): bool`.
- **Abnahme:** Testmatrix Rolle × Capability × (reale/virtuelle Akteure) vollständig und grün; „Konfiguration schließt Freigabe nicht ein“ ist ein eigener Test; Deaktivieren löscht Rollen nicht; Deinstallation entfernt sie nur mit Option.

## Welle 2: Inhalt und Steuerung (5 parallel, nach Welle 1)

### W2-A Auswahl der Meldungen je Folge
L · Abhängig: W1-A, W1-C, W1-D · Dateien: `src/Selection/`, `tests/Selection/`

- **Ziel:** deterministische Auswahl und Reihenfolge der Beiträge für eine Folge.
- **Schnittstelle:** `Selection\Selector::select( Show $show, \DateTimeInterface $until ): Selection` mit `items: list<Item>`, `skipped: list<Reason>`. Regeln: nur Ereignisse mit Beitrag; Mindestbewertung der Vorlage; Sperrlisten; Rubrikengewichte; Eilmeldungen zuerst; keine Wiederholung bereits gesendeter Ereignisse (Verlauf, Wiederaufnahme nur bei neuen Meldungen/Aktualisierung); Mindest-/Höchstlänge in Sekunden (Schätzung aus Wortzahl); Bewertung „Widersprüchlich“/„Nicht prüfbar“ nur, wenn Vorlage erlaubt.
- **Abnahme:** Fixtures mit 30 Ereignissen liefern erwartbare, reproduzierbare Reihenfolge; Begründung für jede Auslassung; Wiederholungen werden verhindert; Eilmeldung kommt vor Rubrik; Länge wird eingehalten.

### W2-B Sprechtext
L · Abhängig: W1-A, W1-E, W1-D · Dateien: `src/Script/`, `tests/Script/`

- **Ziel:** aus Beitrag und Aussagen sprechbare Meldungen.
- **Umfang:** Normalisierung für Sprache (Zahlen, Datums-/Zeitangaben, Abkürzungen, Klammern, URLs, Fachzeichen; Wörterbuch je Sprache de/en), Aufbau der Meldung (Einleitung, Kern, Quellenhinweis „laut …“, Einordnung der Bewertung), Gesamtablauf der Folge (Begrüßung, Übergänge, Schluss, Kennzeichnung), KI-Aufruf **nur über** `Ai\Gateway` (Interface mit Implementierungen `FactcheckerAi` (nutzt #530; bis dahin Platzhalter, der „nicht verfügbar“ meldet) und `FakeAi` für Tests), Abgleich: Sprechtext darf keine Zahlen, Namen oder Orte enthalten, die nicht im Beitrag stehen (`Script\Guard`), Wiederholungsversuch mit Korrektur, Versionsstand (Hash).
- **Schnittstellen:** `Script\Writer::write( Selection $s, Show $show ): Script`; `Ai\Gateway::complete( Request ): Response` (Zweck-Kennung, Antwortformat, Limitfehler als eigene Ausnahme).
- **Abnahme:** Für 20 Beispielbeiträge (de/en) entstehen Texte ohne Klammern/URLs; Guard fängt eingefügte Zahlen/Namen ab (negativer Test); Limitfehler führt zu „wartend“, nicht zu Abbruch; kein Netzzugriff in Tests.

### W2-C Admin: Redaktionen, Mitarbeiter, Sendungen
M · Abhängig: W1-B, W1-C, W1-F · Dateien: `src/Admin/Newsroom*`, `src/Admin/Show*`, `assets/admin-newsroom.*`

- **Ziel:** Bedienoberfläche für Redaktionen, virtuelle Mitarbeiter, Sendungsvorlagen.
- **Umfang:** Listen, Bearbeiten, Deaktivieren, Rollen je Redaktion, Zuordnung realer Benutzer (optional), Vorlagen-Editor mit Formatwahl; alle Aktionen mit Nonce und Capability; Hinweis „vollständig virtuell“ im Assistenten (Menschen optional).
- **Abnahme:** Funktion mit Rolle Redaktionsleitung, Redakteur (eingeschränkt) und virtuellem Konto getestet; Beobachter sieht, ändert nichts (Test); Eingaben validiert; Texte übersetzbar.

### W2-D Vorschau und Freigabe
M · Abhängig: W2-A, W2-B, W1-F, W1-D · Dateien: `src/Approval/`, `src/Admin/Preview*`, `tests/Approval/`

- **Ziel:** Freigabestufen und virtuelle Freigabe (Plan 6d).
- **Umfang:** Stufen `auto`, `auto_rules`, `human_draft`, `human_required` je Sendung/Redaktion/Eilausgabe; Prüfregeln für virtuelle Freigabe (Bewertungsschwelle, Belege, Guard-Ergebnis, Sperrlisten, Kosten-/Mengenlimit, Widersprüchlich/Nicht prüfbar gesperrt); optionale zweite virtuelle Prüfstufe (anderer virtueller Mitarbeiter); Freigabe gilt nur für eine Version (`script_hash`), Änderung erneuert; konkurrierende Entscheidungen atomar; Eskalation (Entwurf, verwerfen, wiederholen); Menschen mit Veto/Rücknahme; Vorschau im Admin (Text, Ablauf, Kostenvorschau, Prüfregel-Ergebnis).
- **Schnittstellen:** `Approval\Engine::decide( Episode $e ): Decision`, `Approval\Decision` (Status, Begründung, Akteur).
- **Abnahme:** Testmatrix Stufe × Prüfergebnis; „100 % virtuell“-Test ohne reale Benutzer erreicht Freigabe oder begründete Ablehnung; Version geändert ⇒ Freigabe ungültig; Doppelentscheidung (Rennen) nur eine wirksam; Protokoll nennt Akteurtyp.

### W2-E Zeitplanung und Takt
M · Abhängig: W1-C, W1-D · Dateien: `src/Schedule/`, `tests/Schedule/`

- **Ziel:** Sendungsplan und Takt (Plan 6b).
- **Umfang:** Zeitpläne je Sendung (feste Zeiten, Wochentage, Zeitzone der Seite, Ausnahmen), Eilausgaben, Kurzmeldungen im Intervall; `Schedule::tick()` idempotent (legt fehlende/verpasste Aufträge an, mit Obergrenze „Aufholen höchstens N Folgen“), Auslöser: Aktion `factchecker_stage_publish`, WP-Cron/Action-Scheduler jede Minute, `wp autonewshost tick`, REST `autonewshost/v1/tick?key=…` (eigener Schlüssel); Gesundheitsprüfung im Admin (letzter Tick, Weg, Warnung).
- **Abnahme:** wiederholter Tick legt nie doppelte Aufträge an (Test); verpasste Folge wird einmal nachgeholt; Zeitzonen und Sommerzeitwechsel getestet; Tick bricht nach kurzer Laufzeit ab (Zeitgrenze); Aktion `anh_breaking` legt Eilauftrag an.

## Welle 3: Erzeugung (5 parallel, nach Welle 2)

Voraussetzung für W3-B: Factchecker #530 Teil 3 (Dateiaufträge) oder Entscheidung für eigenen OpenHands-Client; W3-A, W3-C, W3-D und W3-E laufen unabhängig davon.

### W3-A Auftragskern und Mediathek
L · Abhängig: W2-D, W2-E, W1-D · Dateien: `src/Render/Core/`, `tests/Render/Core/`

- **Ziel:** gemeinsamer Ablauf aller Renderer.
- **Schnittstelle:** `interface Renderer { id(): string; available(): Availability; submit( RenderJob $job ): string; poll( string $remote ): Status; fetch( string $remote ): Result; cancel(); }`; `Render\Runner` (holt Aufträge atomar, Zeit-/Wiederholungsgrenzen, Rückfall auf zweiten Renderer, Abbruch bei Limit), `RenderJob` (Skript, Studio, Stimme, Formate, Untertitel, Kennzeichnung), Mediathek-Ablage (Anhang, Metadaten, Prüfsumme, Größen-/Typgrenze), Upload-Route `autonewshost/v1/job/<id>/result` mit einmaligem, befristetem Token (an Auftrag und Zweck gebunden), Abholweg für nicht erreichbare Installationen.
- **Abnahme:** Mock-Renderer liefert Datei; Token funktioniert einmal, läuft ab, passt nur zu seinem Auftrag; zu große/falsche Typen abgelehnt; Wiederholung/Rückfall getestet; `Disclosure\Gate::assert` wird vor Ablage aufgerufen.

### W3-B OpenHands-Renderer
L · Abhängig: W3-A, W3-D, Factchecker #530 (Teil 3) · Dateien: `src/Render/OpenHands/`, `tests/Render/OpenHands/`

- **Ziel:** Standardweg zur Erzeugung (Plan 2).
- **Umfang:** Auftrag an die OpenHands-Umgebung (über die Factchecker-Verbindung, nicht über eigene Schlüssel), Vorbereitung der Sandbox (Skriptpaket aus W3-D bereitstellen, Werkzeuge prüfen), Rückgabe per Upload-Token oder Abholung, Fortschritt, Abbruch, Zeitgrenzen, Verbrauch in `anh_usage`.
- **Abnahme:** mit simuliertem OpenHands-Server (lokaler Mock): Auftrag, Fortschritt, Rückgabe, Fehler, Timeout; Sandbox ohne Werkzeuge ⇒ klare Meldung; Limit ⇒ wartend; kein Schlüssel in Auftrag/Log.

### W3-C Direktweg in WordPress
M · Abhängig: W3-A · Dateien: `src/Render/Local/`, `tests/Render/Local/`

- **Ziel:** Audio und einfache Folgen ohne Sandbox.
- **Umfang:** Hostprüfung (`ffmpeg`, `piper` vorhanden? Prozessfunktionen erlaubt? Speicher/Zeit), Audio über TTS-Dienst oder lokales Piper, einfache Video-Komposition (Standbild + Ton + Untertitel) wenn FFmpeg vorhanden, sonst nur Audio-Folge; ausgeführt in Hintergrundaufträgen, nie in Seitenaufrufen.
- **Abnahme:** `available()` meldet korrekt; ohne FFmpeg entsteht Audio-Folge; keine Shell-Injektion (alle Argumente über `escapeshellarg`/Array-Aufruf, Test mit bösen Eingaben); Zeitgrenze greift.

### W3-D Render-Skriptpaket
L · Abhängig: W0-A · Dateien: `worker/`, `worker/tests/`, `docs/worker.md`

- **Ziel:** das, was in der Sandbox läuft (aus `legacy/scripts`: `render_segment`, `assemble_segments`, `subtitle_alignment`, `video_branding`, `story_card`, `short_update_video`).
- **Umfang:** schlankes Python-Paket mit einem Einstieg `anh-render job.json --out dir` (Eingabe: Skripte, Studio-Daten, Stimme, Formate, Kennzeichnung; Ausgabe: Medien + `result.json`), Piper-Sprachausgabe, FFmpeg-Komposition, Untertitel (SRT/VTT), Quellen-/Kennzeichnungseinblendung, Prüfsumme; keine Netzaufrufe außer zum Hochladen mit dem Token; Selbstprüfung der Werkzeuge (`anh-render doctor`).
- **Abnahme:** Beispielauftrag erzeugt Audio, Video und Untertitel offline; `doctor` meldet fehlende Werkzeuge; Kennzeichnung ist im Video und in `result.json` vorhanden (Test); Python-Tests grün; keine Schlüssel im Paket.

### W3-E Folge als WP-Inhalt
M · Abhängig: W3-A, W1-E · Dateien: `src/Episode/`, `blocks/`, `assets/player.*`, `tests/Episode/`

- **Ziel:** fertige Folge auf der Seite.
- **Umfang:** Post-Type `anh_episode` (öffentlich), Player-Block (Video/Audio, Untertitel, Kapitelmarken je Meldung), Quellenliste mit Link auf die Factchecker-Beiträge und deren Bewertung, KI-Kennzeichnung sichtbar, Archivblock/Shortcode `[anh_episodes]`, strukturierte Daten (`VideoObject`), Schemata ohne Fremdabruf.
- **Abnahme:** Folge ohne Kennzeichnung lässt sich nicht veröffentlichen (Test); Player ohne JavaScript zeigt Link; Quellenliste vollständig; Barrierefreiheit (Untertitel, Tastatur) geprüft; Darstellung im Blocksy-Theme geprüft.

## Welle 4: Verteilung und Betrieb (5 parallel, nach Welle 3)

### W4-A Telegram
M · Abhängig: W3-E, W1-E · Dateien: `src/Publish/Telegram/`, `tests/Publish/Telegram/`

- **Umfang:** Versand von Folge/Kurzmeldung mit Kennzeichnung, zweiphasig (Versuch erst speichern, dann senden, damit nichts doppelt geht), Aufbewahrung/Löschung, Bot-Token als Einstellung (verschlüsselt gespeichert wie in Factchecker `Connections\Secrets`; Hinweis: ob Factchecker dafür eine Schnittstelle anbietet, klärt Issue #530), Freigabe je Sendung.
- **Abnahme:** Mock-API; Neustart zwischen Versuch und Senden führt nicht zu Doppelsendung; ohne Kennzeichnung kein Versand; Löschfrist wirksam.

### W4-B Feeds und Archiv
M · Abhängig: W3-E · Dateien: `src/Publish/Feed/`, `tests/Publish/Feed/`

- **Umfang:** Podcast- und Video-Feed je Sendung (RSS mit Enclosure, Kennzeichnung in Beschreibung), Archivseite Jahr/Monat/Tag, dauerhafte Aufbewahrung nach Einstellung, Sitemap-Eintrag.
- **Abnahme:** Feed validiert (Beispielvalidator in Test); Archiv zeigt alle freigegebenen Folgen; gelöschte Folge verschwindet aus Feed.

### W4-C Aufräumen und Sicherung
S · Abhängig: W3-A · Dateien: `src/Maintenance/`, `tests/Maintenance/`

- **Umfang:** Aufbewahrungsregeln für Medien, Aufträge, Protokoll, `anh_usage`; Export/Import der Einstellungen, Redaktionen, Sendungen (JSON, ohne Geheimnisse); Hinweis zur Datensicherung.
- **Abnahme:** Aufräumen entfernt nur Abgelaufenes; Export enthält keine Schlüssel (Test); Import erkennt Versionen.

### W4-D Kosten- und Betriebsübersicht
M · Abhängig: W3-A, W2-B · Dateien: `src/Admin/Costs*`, `src/Usage/`, `tests/Usage/`

- **Umfang:** Verbrauch und Kosten je Sendung/Folge/Zweck (aus `anh_usage` und den Angaben von Factchecker), Vorschau vor dem Lauf, Tages-/Monatsgrenzen je Sendung, Pausieren bei Limit, Übersicht Aufträge/Fehler/Tick-Gesundheit.
- **Abnahme:** Grenzen wirken (Test: Limit erreicht ⇒ Aufträge warten); ohne Limit läuft keine kostenpflichtige Erzeugung; Zahlen stimmen mit Testdaten.

### W4-E Dokumentation Betrieb und Datenschutz
S · Abhängig: W3-E · Dateien: `docs/` (neu), `readme.txt`

- **Umfang:** Installation, Voraussetzungen, Cron/Tick, OpenHands-Einrichtung, Rechte und Rollen, virtueller Betrieb, KI-Kennzeichnung, Datenschutz (welche Daten wohin gehen), aus `legacy/docs/guide` übernommen und angepasst.
- **Abnahme:** jede beschriebene Einstellung existiert; keine Verweise auf entfernte Skripte; Datenschutztext nennt alle externen Dienste.

Abnahme Welle 4: Ende-zu-Ende „100 % virtuell“ (Beitrag aus Factchecker-Fixture ⇒ Auswahl ⇒ Sprechtext ⇒ virtuelle Freigabe ⇒ Erzeugung (Mock) ⇒ Folge ⇒ Feed/Telegram (Mock)) ohne reale Benutzer, mit Kennzeichnung.

## Welle 5: Studio und Avatare (5 parallel, nach Welle 4)

### W5-A Studiogestaltung und Wizard
L · Abhängig: W3-E, W1-F · Dateien: `src/Studio/`, `src/Admin/Studio*`, `assets/studio/`, `tests/Studio/`

- **Umfang:** Studio-Post-Type (Hintergrund/Kulisse, Platz des Moderators, Logo, Einblendungen für Quellen/Untertitel, Farben, Intro/Outro, Jingles), Standardstudio, Wizard mit Vorschau, Zuordnung zu Sendungen; Übergabe als Daten an den Renderer (`RenderJob.studio`).
- **Abnahme:** Standardstudio rendert ohne Einstellungen; Wizard speichert gültige Daten; Medienrechte und Quellen der Bilder werden erfasst (Pflichtfeld).

### W5-B Moderatoren und Mitarbeiterzugang
M · Abhängig: W1-B, W1-F · Dateien: `src/Staff/`, `src/Admin/Staff*`, `tests/Staff/`

- **Umfang:** Moderatorenverwaltung (Aussehen, Stimme, Auftrittsregeln, Wechsel je Sendung), Zuordnung von Benutzern zu Redaktionen und Rollen, Urheber-/Sprecherangabe in Folgen; bleibt vollständig ohne reale Benutzer nutzbar.
- **Abnahme:** Folgen nennen Sprecher; Deaktivierter Moderator wird ersetzt; Rechte laut Matrix.

### W5-C Lippenbewegung und Avatar im Skriptpaket
L · Abhängig: W3-D · Dateien: `worker/avatar/`, `worker/tests/`

- **Umfang:** audiogetriebene Mundanimation (aus `lipsync.py`), Blinzeln/Kopfbewegung einfach, mehrere Moderatoren-Bilder, transparente Ebenen; optional Anbindung weiterer Modelle als Treiber (Experimente aus `legacy/` nur übernehmen, wenn lizenzverträglich).
- **Abnahme:** Beispielfolge mit Avatar offline; Kennzeichnung „KI-erzeugt“ im Bild; CPU-Zeit je Minute dokumentiert; Ausfall ⇒ Rückfall auf Standbild.

### W5-D Avatar-Dienste als Treiber
M · Abhängig: W3-A, W5-C · Dateien: `src/Render/Avatar/`, `tests/Render/Avatar/`

- **Umfang:** Treiber-Schnittstelle für externe Avatar-/Video-Dienste (Schlüssel und Limits über die Factchecker-Verbindungen, soweit #530 das trägt; sonst eigenes verschlüsseltes Feld mit Limit), Kosten in `anh_usage`, Standard aus.
- **Abnahme:** Mock-Dienst; ohne Limit nichts; Datenschutzhinweis im Admin; Kennzeichnung erzwungen.

### W5-E Mehrsprachigkeit
M · Abhängig: W2-B, W3-E · Dateien: `src/I18n/`, `tests/I18n/`

- **Umfang:** Sendungen in der Zielsprache der Redaktion (Sprache je Redaktion/Sendung), Sprechtext-Wörterbücher für weitere Sprachen, Stimmenwahl je Sprache, Anbindung an Factchecker-Übersetzungsverknüpfung (Polylang/WPML) für Archiv und Player.
- **Abnahme:** de und en vollständig, weitere Sprachen laufen mit neutralem Profil ohne Abbruch; Folgen einer Sprache erscheinen im Sprachwechsler.

## Welle 6: Kurzvideos und Social (5 parallel, nach Welle 5)

### W6-A Reels (Kurzvideos)
L · Abhängig: W3-A, W5-A · Dateien: `src/Reel/`, `worker/reel/`, `tests/Reel/`

- **Umfang:** Format 9:16, 15 bis 60 s, aus einer Meldung (Sprechtext kurz, Bild, Untertitel eingebrannt, Quelle/Kennzeichnung), Auftrag über `Renderer`.
- **Abnahme:** Beispielreel offline; Länge und Format stimmen; Kennzeichnung eingebrannt.

### W6-B Social-Texte und Planung
M · Abhängig: W2-B, W2-E · Dateien: `src/Social/Text/`, `tests/Social/Text/`

- **Umfang:** Beitragstexte je Kanal (Länge, Hashtags, Link, Kennzeichnung), Planung im Sendungsplan, Wiederholsperren.
- **Abnahme:** Textlängen je Kanal eingehalten; Kennzeichnung nie abgeschnitten.

### W6-C Kanalmodul mit Freigabe und Protokoll
M · Abhängig: W2-D, W1-F · Dateien: `src/Social/Core/`, `tests/Social/Core/`

- **Umfang:** `interface Channel`, Kanal-Einstellungen (Zugangsdaten verschlüsselt, Capability `anh_manage_distribution`), Freigabestufe je Kanal, Protokoll jeder Veröffentlichung, Testverbindung, Löschung/Rücknahme.
- **Abnahme:** Mock-Kanal; Zugangsdaten erscheinen nie in Log/Export; Veröffentlichung nur nach Freigabeentscheidung.

### W6-D Kanal-Treiber
M · Abhängig: W6-C · Dateien: `src/Social/Drivers/` (ein Treiber je Thread-Teil, a/b)

- **Umfang:** erster Treiber Mastodon-kompatibel, zweiter YouTube (Data API, einmalige Einrichtung, nur Upload); weitere später.
- **Abnahme:** je Treiber Mock-Tests; Quotagrenzen beachtet; ohne Kennzeichnung kein Upload.

### W6-E Wirkung und Statistik
S · Abhängig: W6-C, W4-D · Dateien: `src/Admin/Stats*`, `src/Stats/`

- **Umfang:** einfache Übersichten (Folgen, Abrufe soweit verfügbar, Kosten je Folge, Ausfälle), Export CSV.
- **Abnahme:** Zahlen stimmen mit Testdaten; keine personenbezogenen Daten gespeichert.

## Welle 7: Stabilisierung und Version 1.0 (teils nacheinander)

### W7-A Sicherheitsprüfung
M · Abhängig: Welle 6 · Dateien: quer, nur Korrekturen

- Prüfung aller Routen/Aktionen auf Nonce und Capability (Testbericht aus der Matrix W1-F), Escapen, SQL, Dateizugriffe, Token-Handling, Geheimnisse in Logs/Export, Rate-Limits der eigenen REST-Routen; Ergebnis als Bericht und Korrekturen.
- **Abnahme:** keine offenen Funde mit Stufe hoch; Bericht liegt im Repo.

### W7-B Datenschutz und Rechtstexte
S · Dateien: `docs/datenschutz.md`, Texte im Plugin

- Datenflüsse, Auftragsverarbeiter (OpenHands, TTS, Social), Hinweistexte für Betreiber (Impressum, Kennzeichnungspflichten), Nutzungsrichtlinie als Hinweis.

### W7-C Migration aus der Python-Welt
M · Dateien: `src/Migration/`, `tests/Migration/`

- Import von `config.json`, `config.shows.example.json`, Show-/Redaktionsdaten aus `legacy/` in Redaktionen/Sendungen/Einstellungen (Trockenlauf mit Bericht, nichts überschreiben).
- **Abnahme:** Beispielkonfiguration wird vollständig oder mit klarer Liste „nicht übernommen“ importiert.

### W7-D Release und WP.org-Vorbereitung
M · Dateien: `.github/workflows/release.yml`, `readme.txt`, `assets/` (Banner, Icons)

- Release-Zip (mit GitHub-Updater für den Stack, ohne Updater für WordPress.org), Versionsabgleich (Kopf, Konstante, `Stable tag`), `readme.txt` nach WP.org-Regeln, Bilder, externe Dienste offengelegt, automatische Release-Erzeugung nach Muster von Factchecker (Tag/Release nur im Rahmen der Freigabe).

### W7-E Gesamtabnahme
M · Abhängig: W7-A bis W7-D

- Ende-zu-Ende-Läufe: (1) 100 % virtuell, (2) mit realen Benutzern und Veto, (3) Eilausgabe, (4) Ausfall von Factchecker/OpenHands, (5) Aktualisierung von Plugin und Factchecker; Abnahmeliste, Handabnahme durch Peter gebündelt.

### W7-F Stack und Image (erst ab 1.0)
L · Abhängig: W7-E · Dateien: `docker/`, `docker-compose.yml`, `docker/portainer/`, `.env.example`, Release-Workflow

- Image/Stack nach Factchecker-Vorbild (Plan 6a): WordPress, Factchecker, autonewshost, Blocksy, Auto-Update, Cron-Container (`wp cron event run --due-now`, Tick), Caddy/HTTPS, Portainer-Variante, **ohne Ollama**: Modelle nur über die Factchecker-API; Images nur bei Releases x.y.
- **Abnahme:** frische Installation startet mit beiden Plugins und Theme, `allgemein` vollständig virtuell lauffähig, Auto-Update getestet.

## Übersicht der Abhängigkeiten

| Welle | Zeilen (parallel) | Muss vorher gemergt sein |
|---|---|---|
| 0 | A → B → C, F nach A | – |
| 1 | A, B, C, D, E, F | W0-B (C-Test-Stack: W0-C) |
| 2 | A, B, C, D, E | Welle 1; D: A, B; B: A, E |
| 3 | A, B, C, D, E | Welle 2; B braucht Factchecker #530 Teil 3 und W3-D |
| 4 | A, B, C, D, E | Welle 3 |
| 5 | A, B, C, D, E | Welle 4; D nach C |
| 6 | A, B, C, D, E | Welle 5; D nach C |
| 7 | A, B, C, D nebeneinander, E, F nacheinander | Welle 6 |

Gesamtumfang: 41 Zeilen (Punkte nach Größen: 9 L, 24 M, 8 S → 27 + 48 + 8 = 83 Punkte). Anmerkungen zu Risiken: (1) Welle 3 hängt an Factchecker #530; ohne Treiber-Erweiterung bleibt der Direktweg als Rückfall. (2) Die Lizenzverträglichkeit von Piper und Avatar-Modellen ist in W0-A zu klären, bevor W3-D/W5-C Code übernehmen. (3) Der Zugriff auf Factchecker-Interna in W1-A ist bis #530 ein Wartungsrisiko.
