# Zusätzlicher Release-Versionscheck

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Stand: 01.12.2026 (#56: Quelle ist ploeffler/autonewshost, Release-Marker ist der GitHub-Release).
Für den konkretisierten T195/T196-Auftrag siehe [täglicher Fork-/Branch-Abgleich](fork-sync.md).
Dieses Hilfsprogramm bleibt separat erhalten und ersetzt keine Ahead-/Behind-Prüfung aller Branches. **Prüfung implementiert, Installation
noch nicht implementiert.** Kein automatisches git pull, kein Imagewechsel und
keine Migration werden durch diese Befehle ausgeführt.

## Starten

```bash
python3 scripts/local_runtime.py check-updates
python3 scripts/local_runtime.py watch-updates
```

`check-updates` prüft, sobald das gespeicherte Intervall abgelaufen ist.
`watch-updates` prüft beim Start, soweit fällig, und danach automatisch weiter.
Es meldet nur neue Prüfversuche, keine identischen Statuszeilen im Minutentakt.
Stoppen mit Strg+C. Für eigene Parameter den direkten Einstieg verwenden:

```bash
python3 scripts/update_check.py --force
python3 scripts/update_check.py --watch --interval 86400
python3 scripts/update_check.py --watch --channel development
python3 scripts/update_check.py --force --repository DEIN-NAME/autonewshost
```

Standard: stabiler Kanal und 24 Stunden; Intervall 60 Sekunden bis 7 Tage.
`--force` umgeht beim ersten Versuch die gespeicherte Wartezeit. Bei API-Limits
nicht wiederholt erzwingen. Der Entwicklungskanal lässt auch Versions-Tags mit
Vorabkennung zu, verlangt aber ebenfalls einen veröffentlichten GitHub-Release.
Bewegungen von `main` oder anderen Branches sind keine verfügbaren Updates.

Ein dauerhaft startender systemd-/Containerdienst folgt mit dem Betriebsunterbau.
Jetzt muss der Watch-Prozess explizit gestartet werden; er wird nicht heimlich
installiert oder beim Rendern einer Sendung gestartet. Eine vorhandene private
Statusdatei wird nach Neustart weiterverwendet. Eine geänderte installierte
Identität oder ein Kanalwechsel erzwingt eine neue Prüfung statt alter Verfügbarkeit.

## Quelle und Freigabe

Standardquelle ist `ploeffler/autonewshost`, auch in Forks und Klonen: ein
eigener Fork-origin wird nicht als Original behandelt. Wer stattdessen die
Releases eines eigenen Forks prüfen will, nennt ihn ausdrücklich mit
`--repository OWNER/REPO` oder der Umgebungsvariablen
`AUTONEWSHOST_UPDATE_REPOSITORY` (die Option hat Vorrang). Der Checker verwendet
öffentliche GitHub-Anfragen ohne Token und ohne Upload eigener Konfiguration,
Secrets, Medien oder Prompts. Die
[Tags-API](https://docs.github.com/en/rest/repos/repos#list-repository-tags)
liefert Versions-Tags und Commitzuordnung. Tags werden numerisch/semantisch
sortiert: 0.10 folgt auf 0.9, Vorabversionen liegen vor der fertigen Version.

**Release-Marker:** Ein Update ist nur ein Versions-Tag `v<Version>` (z. B.
`v0.2`), zu dem ein veröffentlichter
[GitHub-Release](https://docs.github.com/en/rest/releases/releases) existiert.
Entwürfe zählen nie, Vorabreleases nur im Entwicklungskanal. Ein reiner Tag ohne
Release und Tags ohne Versionsform (etwa der Medien-Release `medien`) zählen
nicht. Die Datei VERSION am Commit des Tags muss zur Version des Tags passen,
sonst meldet die Prüfung `release_version_mismatch`. Der frühere Marker
`planning/documentation-release.json` aus PersonalNewsHost wird nicht mehr gelesen.

**Noch kein Release:** Gibt es keinen solchen Release, ist das kein Fehler. Der
Status lautet `no_release`, `update_available` ist falsch und `error` leer.
Fehlt das Repository selbst (HTTP 404, z. B. Tippfehler in `--repository`),
meldet die Prüfung `repository_not_found`.

Bereits beobachtete Tag-Commit-Zuordnungen bleiben gespeichert. Eine spätere
Änderung ergibt `tag_changed`; auch ein verschobener installierter Tag wird bei
bekanntem installiertem Commit abgewiesen. Beim ersten Kontakt kann der Checker
keine frühere unbekannte Tagzuordnung rekonstruieren. Es ist keine kryptografische
Signaturprüfung und noch keine Bestätigung der Installationskompatibilität.

## Status und installierte Identität

`state/updates/check.json` enthält Quelle (`repository`), Kanal, installierte Version,
Commit/Tag soweit bekannt, neueste bestätigte Version, Notizentext/-Link,
Zeitpunkte des letzten Versuchs und Erfolgs, nächsten Versuch und Fehlerklasse.
`update_available` ist nur bei erfolgreicher Prüfung und einer neueren Version
wahr. `status` ist `update_available`, `current_or_development` (Release
gefunden, nicht neuer), `no_release` oder `check_failed`. Wechselt die Quelle
(etwa ein Status aus PersonalNewsHost-Zeiten), werden gespeicherte Tag-Zuordnungen
und Ergebnisse der alten Quelle verworfen und sofort neu geprüft.
Bei Fehlern sind alte erfolgreiche Informationen noch sichtbar, aber nicht
als installierbares Update markiert. Kompatibilität lautet ausdrücklich
`requires_installation_preflight`; T196 muss sie vor Installation prüfen.

Ein Checkout liefert VERSION, HEAD, exakten Versionstag und einen booleschen
Hinweis auf lokale Änderungen. Ist HEAD keinem Versionstag zugeordnet, zeigt
das keinen offiziell installierten Release an. Ein laufender Entwicklungsstand
0.2 wird beispielsweise nicht auf den älteren Release 0.1 zurückgestuft.
Ohne Git stehen nur VERSION und entsprechend unvollständige Identität bereit.

Für spätere Containerbuilds kann `/app/build-info.json` diese Struktur bereitstellen:

```json
{
  "version": "0.1",
  "commit": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "tag": "v0.1",
  "image_digest": "sha256:dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd"
}
```

Dies sind synthetische Platzhalter. Der Imagebuild muss echte Werte erzeugen;
dieser Checker ermittelt keinen Digest vom Dockerdaemon. Version muss zu VERSION
passen, Commit und Digest müssen gültige Formate haben. Der Manifestinhalt ist
lokale Buildmetadaten, keine unabhängig verifizierte Herkunftsbescheinigung.

## Offlinebetrieb und Grenzen

Netzwerkanfragen haben 10 Sekunden Timeout und 2 MB Antwortlimit. Discovery ist
auf fünf Tagseiten und zwanzig Releasekandidaten begrenzt; bei Überschreitung
wird ein Fehler gemeldet statt fälschlich „aktuell“. Sperrdatei und atomarer
privater Status verhindern konkurrierende Statusschreiber. Neue Statusdateien
haben Modus 0600. Private Zustandsverzeichnisse müssen vom Betreiber geschützt sein.

Fehler verändern keine Installation und keine Produktionsdatei. Wiederholungen
verwenden persistenten exponentiellen Backoff bis maximal 24 Stunden;
Rate-Limit-Header können die Wartezeit verlängern. Das öffentliche API-Limit ist
endlich; siehe [GitHub-Limits](https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api).
Ungültiger lokaler Status oder unlesbare Pfade führen zu einer redigierten
CLI-Fehlermeldung, nicht zu einem Reset der gespeicherten Taghistorie.

Automatisches Einspielen, Datenmigration, Wartungsfenster, Produktionssperre und
Rollback sind **T196**, abhängig von Persistenz und Deployment. Kein positives
Prüfergebnis ermächtigt diesen Checker, lokale Codeänderungen zu überschreiben.
