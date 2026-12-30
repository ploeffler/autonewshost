# betrieb und sicherheit

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

## Funktionsstand

| Funktion | Status |
| --- | --- |
| Konfigurierbare RSS-Quellen | Produktiv |
| Regelbasierte Auswahl von Meldungen | Produktiv |
| Deutsche Sprachausgabe mit Piper `de_DE-thorsten-high` | Produktiv |
| eSpeak-NG als Fallback bei fehlendem Piper-Modell | Produktiv |
| MP4, Webseite, Transkript und Video-RSS | Produktiv |
| GitHub-Zeitplan | Sendung um 7:05, 12:05 und 20:05 Uhr (Europe/Vienna), RSS-/Kurzupdate-Lauf viertelstündlich; best effort. Optional zusätzlicher externer Taktgeber (siehe unten) |
| Konfigurierbares Portrait und Hintergrund | Standbilder produktiv; Hintergrunddatei optional |
| RSS-Themenanalyse und vorsichtiges Clustering | Experimentell |
| Sieben parallele Segmente: Intro, fünf Meldungen, Outro | Experimentell |
| MuseTalk 1.5 mit Piper, 10 neuronale FPS und 25 Ausgabe-FPS | Einzeltests erfolgreich |
| MuseTalk für vollständiges Intro und Outro | Vollständiger 7-Segment-Test erfolgreich; noch nicht produktiv |
| Individuelle Nachrichtentafeln | Im Testworkflow implementiert, noch nicht neu getestet |
| Externe Nachrichtenfotos / Fremdvideos | Noch nicht implementiert |
| Redaktionelle Faktenprüfung und automatische Freigabe | Noch nicht implementiert |

**Wichtig:** Die produktive Sendung verwendet derzeit **keinen sprechenden KI-Avatar**. MuseTalk ist ausschließlich in manuell gestarteten Testworkflows aktiv. Ein erfolgreicher Testlauf bedeutet nicht automatisch, dass dessen Video öffentlich erscheint.


## Kosten, Grenzen und Verantwortung

- **0 € ist ein Ziel unter Bedingungen, keine Kosten- oder Verfügbarkeitsgarantie.** GitHub Actions und GitHub Pages unterliegen Kontingenten, Nutzungsregeln und möglichen Änderungen. Besonders CPU-lastige MuseTalk-Tests können viel Actions-Laufzeit verbrauchen.
- Keine kostenpflichtige OpenAI-API ist in den aktuellen Workflows eingebunden. Die Texte werden regelbasiert aus RSS-Metadaten erstellt; dies ist **keine** KI-gestützte Recherche oder unabhängige Faktenprüfung.
- Automatische Übernahme fremder Fotos oder Videos ist nicht implementiert. Für Portraits, Bilder, Audio, RSS-Inhalte und verwendete Modelle sind Urheber-, Persönlichkeits- und Lizenzrechte zu prüfen.
- Keine Zugangsdaten in `config.json` oder das öffentliche Repository schreiben. RSS-Inhalte sind fremde, nicht vertrauenswürdige Eingaben.
- Für Inhalt, sachliche Richtigkeit und Veröffentlichung der Sendung bleibt der Betreiber verantwortlich.


## Zuverlässiger Zeitplan mit externem Taktgeber (optional)

GitHub startet Zeitplan-Läufe (`schedule`) nur nach Möglichkeit. Bei hoher Last werden viele Auslöser verzögert oder ganz ausgelassen. Im November 2026 lief der stündliche Sendungsworkflow so nur drei- bis fünfmal am Tag, der viertelstündliche Kurzupdate-Workflow teilweise nur viermal am Tag. Der externe Taktgeber ist optional; `ploeffler/autonewshost` sendet vorerst nur mit dem GitHub-Zeitplan (Entscheidung Peter, 01.12.2026). Abhilfe schafft ein kostenloser externer Cron-Dienst, zum Beispiel [cron-job.org](https://cron-job.org), der die Workflows über die GitHub-API startet. Der GitHub-Zeitplan bleibt aktiv: Er startet die Sendung um 7:05, 12:05 und 20:05 Uhr (Europe/Vienna) und den RSS-/Kurzupdate-Lauf viertelstündlich. Ohne externen Taktgeber erscheinen damit höchstens drei Sendungen am Tag; mit stündlichem externem Auslöser gilt der in `automation.interval_hours` eingestellte Takt (derzeit alle 3 Stunden).

**Doppelte Sendungen entstehen dabei nicht:** Der externe Taktgeber startet die Sendung mit `trigger=schedule`. Dann prüft `scripts/check_schedule.py` wie beim GitHub-Zeitplan, ob ein Zeitfenster fällig und noch nicht veröffentlicht ist. Ein manueller Start in der Actions-Oberfläche (Standard `trigger=manual`) produziert weiterhin immer. Kurzupdates erkennen bereits veröffentlichte Meldungen selbst; zusätzliche Läufe erzeugen keine Duplikate.

### 1. Eingeschränkten GitHub-Token anlegen

1. Auf GitHub **Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token** öffnen.
2. **Repository access:** *Only select repositories* und ausschließlich das eigene Repository wählen (hier `ploeffler/autonewshost`).
3. **Permissions → Repository permissions → Actions:** *Read and write*. Alle anderen Rechte bleiben auf *No access* (Metadata ist automatisch lesend).
4. Ablaufdatum setzen (z. B. 1 Jahr) und sich daran erinnern, den Token rechtzeitig zu erneuern.

Dieser Token kann nur Workflows starten, abbrechen oder Läufe verwalten. Er kann keinen Code ändern und keine Secrets lesen. Trotzdem gilt: nur beim Cron-Dienst hinterlegen, nie in das Repository, `config.json`, Issues oder Screenshots. Bei Verdacht auf Offenlegung auf GitHub widerrufen.

### 2. Zwei Cron-Jobs anlegen

Für beide Jobs gilt: Methode **POST**, Zeitzone beliebig, und diese HTTP-Header:

```
Accept: application/vnd.github+json
Authorization: Bearer <TOKEN>
X-GitHub-Api-Version: 2022-11-28
Content-Type: application/json
```

| Job | URL | Body | Zeitplan |
| --- | --- | --- | --- |
| Sendung | `https://api.github.com/repos/<OWNER>/<REPO>/actions/workflows/news.yml/dispatches` | `{"ref":"main","inputs":{"trigger":"schedule"}}` | stündlich, Minute 17 |
| Kurzupdates | `https://api.github.com/repos/<OWNER>/<REPO>/actions/workflows/short-updates.yml/dispatches` | `{"ref":"main"}` | Minute 7, 22, 37 und 52 |

`<OWNER>/<REPO>` durch das eigene Repository ersetzen, z. B. `ploeffler/autonewshost`. GitHub antwortet bei Erfolg mit **HTTP 204** (ohne Inhalt). Den Job im Cron-Dienst so einstellen, dass er bei Fehlern benachrichtigt. Test von der Kommandozeile:

```
curl -X POST -H "Accept: application/vnd.github+json" -H "Authorization: Bearer <TOKEN>" \
  -H "X-GitHub-Api-Version: 2022-11-28" \
  https://api.github.com/repos/<OWNER>/<REPO>/actions/workflows/news.yml/dispatches \
  -d '{"ref":"main","inputs":{"trigger":"schedule"}}'
```

Im Log des Schritts „Check configured production schedule“ steht danach `Production enabled …` oder `Production skipped …: latest due slot already published`.

### Grenzen

- Beide Workflows teilen sich die Sperre `personalnewshost-publish`. GitHub hält je Sperre nur einen wartenden Lauf; kommt ein weiterer hinzu, wird der ältere wartende abgebrochen. Die versetzten Minuten (Sendung :17, Kurzupdates :07/:22/:37/:52) halten Überschneidungen gering. Eine ausgefallene Sendung holt der nächste Lauf nach.
- Zusätzliche Läufe verbrauchen Actions-Minuten. Für öffentliche Repositories sind Standard-Runner kostenlos; private Forks verbrauchen ihr Freikontingent. Der Prüfschritt einer nicht fälligen Sendung dauert nur wenige Sekunden.
- Der externe Dienst ist ein weiterer Anbieter mit eigenen Nutzungsbedingungen und Verfügbarkeit.


### Sendung freigeben (`SENDUNG_AKTIV`)

`news.yml` und `short-updates.yml` laufen nur, wenn die Repository-Variable `SENDUNG_AKTIV` den Wert `true` hat (**Settings → Secrets and variables → Actions → Variables**). Ohne die Variable überspringen beide Workflows jeden Auslöser, auch den externen Taktgeber. So senden nie zwei Repositories gleichzeitig: In `autonewshost` wird die Variable erst beim Umschalten gesetzt, nachdem die Zeitpläne in PersonalNewsHost abgeschaltet sind. Forks setzen sie einmalig, sobald Secrets und Pages eingerichtet sind.


## Medienablage außerhalb von Git

Sendungsvideos (`docs/latest.mp4`, `docs/broadcasts/*.mp4`), Kurzupdate-Audio und -Video (`docs/short-update-audio/`, `docs/short-update-video/`) und das Demo-Video (`demos/newsshow-demo.mp4`) werden **nicht eingecheckt** (`.gitignore`). Sie liegen als Anhänge im Release `medien` des Repositories, verwaltet von `scripts/media_store.py`:

1. Vor der Produktion holt `media_store.py pull` alle Medien in den Arbeitsbaum, damit Archiv-Rotation und Seiten wie bisher arbeiten.
2. Nach der Produktion legt `media_store.py push --scope broadcast` (Sendung) bzw. `--scope short` (Kurzupdates) neue und geänderte Dateien ab und entfernt rotierte. Gelöscht wird nur, was beim `pull` vorhanden war; ohne `pull` wird nichts gelöscht.
3. Die Seite wird samt Medien als **Pages-Artefakt** veröffentlicht (`actions/upload-pages-artifact`, `actions/deploy-pages`). Dafür muss unter **Settings → Pages → Build and deployment → Source** „GitHub Actions“ gewählt sein.

Der Dateiname eines Anhangs ist der Pfad mit `--` statt `/`, z. B. `docs--broadcasts--20261201T085725Z.mp4`. Bestand ansehen: `GITHUB_REPOSITORY=<owner>/<repo> GITHUB_TOKEN=<token> python3 scripts/media_store.py list`. Den Release `medien` nicht von Hand ändern oder als „latest“ markieren.


## Telegram für eigene Forks (optional)

**Sicherheit bei Forks:** GitHub kopiert beim Forken **keine Repository- oder Actions-Secrets**. Ein Fork kann deshalb weder den Bot-Token noch die Chat-ID des ursprünglichen PersonalNewsHost-Repositories lesen oder verwenden. `${{ secrets.TELEGRAM_BOT_TOKEN }}` und `${{ secrets.TELEGRAM_CHAT_ID }}` beziehen sich immer auf die Secrets des Repositories, in dem der Workflow läuft. Ohne eigene Secrets ist der Telegram-Versand nicht möglich; bei aktivierter Telegram-Option meldet der Versand einen Fehler, ohne die Website-Veröffentlichung rückgängig zu machen. Jeder Fork-Betreiber benötigt einen **eigenen Bot-Token und ein eigenes Ziel**. Es gibt keine gemeinsamen oder fest im Quellcode hinterlegten Telegram-Zugangsdaten.

**Schutz des Originalprojekts:** Tokens niemals in `config.json`, Workflow-Dateien, Commits, Issues, Pull Requests, Screenshots oder Logs eintragen. Ausschließlich **Settings → Secrets and variables → Actions** verwenden. GitHub-Secrets werden zwar in Logs nach Möglichkeit maskiert, aber die Maskierung ist keine vollständige Sicherheitsgrenze. Wer Schreibzugriff auf Workflows im Originalrepository hat, kann potenziell dessen Secrets missbrauchen; deshalb Schreibrechte und Workflow-Änderungen streng begrenzen. Bei Verdacht auf Offenlegung den Token über BotFather widerrufen und ersetzen.

**Telegram-Ablaufzeit:** Die Aufbewahrung und Löschung werden direkt im Telegram-Ziel eingestellt. PersonalNewsHost löscht keine Nachrichten.

Jeder Fork kann Telegram unabhängig aktivieren. In der Web-Konfiguration unter „Telegram-Veröffentlichung“ sind Empfängerart (Kanal, privater Chat, Gruppe) und Versandart (automatisch, nur Video, nur Link) wählbar. Standardmäßig ist Telegram **ausgeschaltet**.

1. Über [@BotFather](https://t.me/BotFather) einen eigenen Bot erstellen.
2. Den Bot als Administrator mit Veröffentlichungsrechten zum eigenen Kanal hinzufügen oder für einen privaten Chat den Bot zunächst starten.
3. In **Settings → Secrets and variables → Actions** des eigenen GitHub-Forks die Secrets `TELEGRAM_BOT_TOKEN` und `TELEGRAM_CHAT_ID` anlegen (Chat-ID oder `@kanalname`).
4. Telegram in `config.json` bzw. auf der Web-Konfigurationsseite aktivieren und speichern.

Nach der erfolgreichen Veröffentlichung unter GitHub Pages versendet der reguläre Produktionsworkflow optional das Video oder einen Link. Bei „Automatisch“ wird bei einem fehlgeschlagenen Video-Upload ein Link gesendet. Telegram-Fehler verhindern nicht die Website-Veröffentlichung. Videos über 49 MiB werden im Automatikmodus nur verlinkt. **Zugangsdaten niemals in `config.json` speichern.**

Hinweis: Die experimentelle parallele MuseTalk-Pipeline veröffentlicht noch nicht automatisch; Telegram hängt vorerst am regulären Produktionsworkflow. Der Versand ist noch nicht mit einem echten Telegram-Bot end-to-end getestet.



### Zielwahl und optionale Löschung

In den Telegram-Einstellungen steht jetzt „Zielkanal“ zur Verfügung:
`default` verwendet das Actions-Secret `TELEGRAM_CHAT_ID`, `secondary` das
Secret `TELEGRAM_CHAT_ID_SECONDARY`. Beide Ziele verwenden denselben Bot aus
`TELEGRAM_BOT_TOKEN`. Bot-Token und Chat-IDs niemals in JSON oder HTML eintragen.
Der Bot benötigt im jeweiligen Kanal die Berechtigung zum Veröffentlichen
seiner Nachrichten. Die vorhandene Empfängerart ist nur eine Beschreibung.

Die Löschfrist wird direkt im Telegram-Ziel definiert. PersonalNewsHost plant
keine Löschungen und ruft keine Telegram-Löschfunktion auf. Der bisherige
Cleanup-Workflow wurde entfernt; der alte Skript-Einstieg bleibt ohne Löschwirkung.
Bereits vorhandene Löschlisten bleiben unverändert und werden nicht ausgeführt.
Das alte Konfigurationsfeld `telegram.auto_delete` wird ignoriert.

Der Produktionsworkflow entfernt das alte Video vor der Generierung und prüft
anschließend mit ffprobe auf eine Videospur. Erst nach erfolgreicher Generierung
und Git-Veröffentlichung folgt der optionale Versand. Bei unklarem Upload-Ergebnis
(z. B. Timeout) erfolgt kein automatischer Link-Nachversand, um Doppelposts zu vermeiden.
Ein manueller Start des Produktionsworkflows kann bei aktiviertem Telegram senden.

Es werden keine kostenpflichtigen Dienste oder zusätzlichen Pakete benötigt.
Standard-Ubuntu-Runner sind für öffentliche Repositories kostenlos; bei privaten
Forks gelten die GitHub-Freikontingente. Quellen:
[GitHub Actions Abrechnung](https://docs.github.com/en/billing/concepts/product-billing/github-actions),
[Telegram deleteMessage](https://core.telegram.org/bots/api#deletemessage).

Offline-Prüfung: `python3 -m unittest discover -s tests -p test_telegram.py -v`.
Diese Tests ersetzen alle Telegram-Netzwerkaufrufe durch Mocks.
Ein echter Versandtest erfordert eine ausdrückliche Freigabe.

## Sicherung und Wiederherstellung

Das Skript `scripts/backup.py` sichert Archiv, Konfiguration und Verbrauchszähler in eine Datei außerhalb des Repositorys (Q13, #58).

```bash
python3 scripts/backup.py sichern --ziel ~/Sicherungen
python3 scripts/backup.py wiederherstellen ~/Sicherungen/autonewshost-sicherung-<Zeit>.tar.gz            # nur Plan
python3 scripts/backup.py wiederherstellen ~/Sicherungen/autonewshost-sicherung-<Zeit>.tar.gz --ausfuehren
```

- **Inhalt:** `config.json`, `state/usage.sqlite` (Verbrauchszähler und Reservierungen, als konsistente Momentaufnahme), `state/service/state.json` (Jobzustand des Dienstes: zuletzt produzierte Slots, laufende und unterbrochene Aufträge, sofern vorhanden) und das Videoarchiv unter `archive.path` bzw. `PNH_ARCHIVE_PATH`. Dazu ein `manifest.json` mit SHA-256 und Größe je Datei. Ohne konfiguriertes Archiv bricht die Sicherung ab, damit keine Sicherung ohne Archiv entsteht.
- **Zugangsdaten:** `config.json` kann Zugangsdaten enthalten. Die Sicherung ist deshalb nur auf geschützten Medien abzulegen. Das Skript verweigert ein Ziel im Repository.
- **Konfiguration je Betriebsweg:** Beim lokalen Betrieb (Dienst, Docker, CLI) ist `config.json` im Projektordner die Konfiguration; sie liegt in der Sicherung. Läuft die Sendung über GitHub Actions, kommt die private Konfiguration aus dem Secret `PERSONALNEWSHOST_CONFIG`; Secrets sind nicht Teil der Sicherung und werden nie in Dateien, Issues oder Pull Requests ausgegeben.
- **Vor dem Sichern:** Sendung und Dienst nicht laufen lassen, damit `usage.sqlite` und das Archiv nicht während des Kopierens geschrieben werden.
- **Wiederherstellung:** Zuerst werden alle Dateien in Teildateien neben ihrem Ziel geschrieben und geprüft (Namen, Prüfsummen, Größen, SQLite-Integrität, Jobzustand als JSON). Erst danach wird umbenannt. Schlägt eine Prüfung fehl, bleibt alles unverändert. Vorhandene Dateien werden nur mit `--ersetzen` ersetzt; die alte Fassung bleibt als `<Name>.vor-wiederherstellung-<Zeit>` liegen.
- **Einzelne Bereiche:** `--nur config`, `--nur verbrauch`, `--nur zustand`, `--nur archiv` (mehrfach oder mit Komma) spielt nur diese Bereiche ein. Nach einem Update ist das der Weg, nur die eigene Konfiguration zurückzuholen; eine vollständige Wiederherstellung setzt Verbrauchszähler und Archiv auf den Stand der Sicherung zurück.
- **Ältere Sicherungen:** Fehlt `state/service/state.json` in einer Sicherung (Stand vor Q13), wird nur wiederhergestellt, was darin ist; der Dienst legt den Jobzustand beim nächsten Start neu an.
- **Verbrauchszähler und mehrere Worker:** `scripts/provider_budget.py` hält Reservierungen und Anfragen in `state/usage.sqlite` und sperrt die Datenbank je Reservierung (`BEGIN IMMEDIATE`), sodass gleichzeitige Worker die Monats- und Laufgrenze nicht überschreiten. Nachweis: `tests/test_provider_budget.py` (Threads und eigene Prozesse halten die Grenze ein). Das Modul bleibt unverändert (Ist-Stand).
- **Archiv-Ziel:** Das Archiv wird in den aktuell konfigurierten Archivpfad eingespielt. Ist dort keiner konfiguriert, bricht die Wiederherstellung ab, wenn die Sicherung ein Archiv enthält; `--nur config` funktioniert auch ohne konfiguriertes Archiv.
- **Vor einem Update:** Erst sichern, dann aktualisieren. Schlägt die Migration fehl, lässt sich der bisherige Stand mit `wiederherstellen … --ausfuehren --ersetzen` zurückholen. Der Ablauf steht im Abschnitt „Update und Rollback“.

Prüfung ohne Netz und ohne echte Daten: `python3 -m unittest tests.test_backup -v`.


## Update und Rollback

Ein Update tauscht die Software, nicht die Daten. Softwareupdate und Datenmigration sind getrennt vom Forkabgleich: `scripts/fork_check.py` und `scripts/fork_sync.py` ([fork-sync.md](fork-sync.md)) vergleichen Branches, `scripts/update_check.py` ([updates.md](updates.md)) meldet nur veröffentlichte Releases. Beide installieren nichts und ändern keine Daten. Das Update führt der Betreiber von Hand aus.

**Wo die Benutzerdaten liegen und was ein Update damit macht:**

| Ort | Inhalt | Beim Update |
| --- | --- | --- |
| `config.json` | eigene Konfiguration im lokalen Betrieb (bei Actions-Betrieb: Secret `PERSONALNEWSHOST_CONFIG`) | **versioniert**: ein neuer Stand kann die Datei ersetzen. Vorher sichern, danach zurückholen (Schritt 3) |
| `state/usage.sqlite` | Verbrauchszähler und Reservierungen | nicht versioniert (`.gitignore`), bleibt liegen |
| `state/service/state.json` | Jobzustand des Dienstes | nicht versioniert, bleibt liegen |
| Archiv (`archive.path`) | Sendungen und Manifeste | nicht versioniert, bleibt liegen |
| `docs/`-Medien, `out/` | Videos, Audio, Arbeitsdateien | nicht versioniert, bleiben liegen; `out/` wird neu erzeugt |

**Ablauf**

1. Dienst anhalten und sichern; die bisherige Version notieren:

   ```bash
   python3 scripts/service.py stop
   python3 scripts/backup.py sichern --ziel ~/Sicherungen
   cat VERSION
   ```

2. Neuen Stand einspielen (git-Checkout oder neues Container-Image) und die Abhängigkeiten erneuern:

   ```bash
   git pull --ff-only
   pip install -r requirements.txt
   ```

3. Eigene Konfiguration prüfen und zurückholen, wenn das Update `config.json` ersetzt hat:

   ```bash
   python3 scripts/backup.py wiederherstellen ~/Sicherungen/autonewshost-sicherung-<Zeit>.tar.gz --nur config
   python3 scripts/backup.py wiederherstellen ~/Sicherungen/autonewshost-sicherung-<Zeit>.tar.gz --nur config --ausfuehren --ersetzen
   ```

   Die vom Update gelieferte Fassung bleibt als `config.json.vor-wiederherstellung-<Zeit>` liegen. Nur `--nur config` einspielen: eine vollständige Wiederherstellung würde Verbrauchszähler und Archiv auf den Stand der Sicherung zurücksetzen.

4. Prüfen und starten:

   ```bash
   python3 scripts/validate_config.py config.json
   python3 scripts/service.py start
   python3 scripts/service.py status
   ```

   Der Dienst nimmt beim Start die Sperre, liest den Jobzustand und merkt unterbrochene Aufträge vor. Danach die nächste Sendung bzw. das nächste Kurzupdate abwarten und den Status erneut ansehen.

**Rollback**

1. `python3 scripts/service.py stop`
2. Software auf den vorigen Stand bringen: den vorher notierten Tag oder Commit auschecken bzw. das vorige Image starten.
3. Sicherung vollständig einspielen:

   ```bash
   python3 scripts/backup.py wiederherstellen ~/Sicherungen/autonewshost-sicherung-<Zeit>.tar.gz --ausfuehren --ersetzen
   ```

   Damit stehen Archiv, Verbrauchszähler, Jobzustand und Konfiguration wieder auf dem Stand der Sicherung; die ersetzten Fassungen bleiben als `*.vor-wiederherstellung-<Zeit>` liegen.
4. `python3 scripts/validate_config.py config.json`, Dienst starten, `status` prüfen.

**Fehlgeschlagene Migration:** Ein Update bringt derzeit keinen Migrationsschritt an `state/` mit; die Datenformate von `usage.sqlite` und `state.json` bleiben unverändert. Kommt ein solcher Schritt hinzu, gilt dasselbe Muster wie bei der Wiederherstellung: erst alles schreiben und prüfen, dann ersetzen, und den Dienst erst nach erfolgreicher Prüfung starten. Bricht er ab, bleibt der bisherige Stand unverändert liegen; Rollback wie oben. Ohne Sicherung kein Update.

**Grenzen:** Der Ablauf ist nicht auf einem echten Betriebsrechner durchgespielt (in der Sandbox fehlen Docker-Daemon und Netz) und steht im PR als „nicht live geprüft“; die Prüfung von Hand macht Peter.
