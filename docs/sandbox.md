# Videos in der Sandbox eines Anbieters

Zweiter Weg neben OpenHands: Ein Anbieter führt in einer abgeschotteten Umgebung das Render-Skript aus. Diese Seite beschreibt die gemeinsame Schicht (`plugin/autonewshost/src/Render/Sandbox/`, #432) und den Treiber für Anthropic. Alle Treiber sind von Haus aus ausgeschaltet; ohne Einschalten ändert sich am Plugin nichts.

## Anthropic (Managed Agents) – unerprobt

> **Unerprobt:** Dieser Weg lief noch nie mit einem echten Anthropic-Konto. Er ist nach der Dokumentation gebaut und nur mit nachgestellten Antworten getestet (Entscheidung Peter, 31.12.2026: als unerprobt in 1.6).

Einschalten: WordPress-Backend, Autonewshost → Verbindungen → „Videos in der Anthropic-Sandbox“. Nötig sind eine eingeschaltete Verbindung zu Anthropic mit Schlüssel und das bestätigte Datenschutzwort. Voreingestellt: Modell `claude-haiku-5-5`, höchstens 0,50 USD je Lauf (Budget der Sitzung, ganze Cent), dazu die Grenzen unten und die Tagesgrenze der Verbindung.

Je Auftrag entstehen eine Sitzung und die hochgeladenen Dateien; beides wird danach gelöscht. Umgebung und Agent werden einmal angelegt und wiederverwendet. Der Agent hat nur die Shell und führt genau den festen Befehl aus.

Offen bis zum ersten echten Lauf:

- ob der Befehl in einem Aufruf unverändert läuft und die Zeitgrenze der Shell reicht,
- ob `install.py` mit den freigegebenen Hosts alles bekommt und FFmpeg mit `drawtext`, `libx264`, `aac` da ist,
- ob Fortschritt und Ergebnis als Dateien der Sitzung erscheinen,
- wie lange ein Lauf dauert und was er kostet.

Grenzen: je Mediendatei höchstens 100 MB. Fällt die fal- oder ElevenLabs-Stimme aus, spricht Piper, wie bei den anderen Wegen. Beim Deinstallieren werden offene Sitzungen beim Anbieter nicht gelöscht.

## Ablauf

1. Dateien hinein: `in/job.json` samt Medien, `setup/` mit dem Render-Skript (dasselbe Paket wie bei OpenHands, siehe [`worker.md`](worker.md)).
2. Ein fester Befehl: entpacken, `install.py`, `anh-render.py`. Er besteht nur aus festen Teilen und Stimmnamen aus der Liste des Plugins.
3. Stand abfragen. Antwortet der Anbieter nicht, gilt der Lauf weiter als laufend, damit nicht doppelt bezahlt wird; die Zeitgrenze des Renderers beendet ihn.
4. Ergebnis holen: eine ZIP-Datei. Die KI-Kennzeichnung darin wird geprüft wie bei jedem anderen Weg.
5. Aufräumen: Sitzung und Dateien werden beim Anbieter gelöscht, sobald die Medien gespeichert sind, der Lauf gescheitert ist oder abgebrochen wird. Klappt das Löschen nicht, versucht es der nächste Lauf wieder. Fragt einen Tag lang niemand nach einem Auftrag, wird er beendet und gelöscht.

## Kostengrenzen

| Grenze | Voreinstellung | Wenn sie erreicht ist |
|---|---|---|
| je Folge | 1 USD | Der Versuch scheitert; Warten hilft nicht |
| je Tag, alle Sandboxen zusammen | 5 USD | Der Auftrag wartet |
| Tages- und Monatsgrenze der Sendung | wie eingestellt | Der Auftrag wartet |

Vor dem Start zählt der Höchstpreis eines Laufs, danach der tatsächliche Preis, soweit der Anbieter ihn nennt. Gezählt wird in der Verbrauchsliste mit der Art `sandbox`. Die zwei eigenen Grenzen stehen in der Option `anh_sandbox` (`max_episode_usd`, `max_day_usd`); 0 sperrt alles. Ein Restguthaben fragt das Plugin nicht ab.

## Einen Treiber hinzufügen

Ein Treiber erfüllt `Render\Sandbox\Driver` und kommt über den Filter `anh_sandbox_drivers` dazu. Je Treiber entsteht der Renderer `sandbox-<id>`; in der Reihenfolge der Wege steht er hinter OpenHands und dem eigenen Server (Filter `anh_renderer_order`). Treiber sind von Haus aus ausgeschaltet.

Eigene Arbeit ohne Folge, etwa nur FFmpeg, läuft direkt über `Render\Sandbox\Sandbox`:

```php
$sandbox = new Sandbox();
$handle  = $sandbox->start( $driver, new Task( $files, $command, 'out/result.zip', $max_bytes, $timeout ) );
// Später, bis done oder failed:
$status = $sandbox->state( $handle );
$file   = $sandbox->fetch( $handle ); // Lokale Datei, die der Aufrufer löscht.
$sandbox->close( $handle );
```

`cancel()` beendet einen Auftrag, der nicht mehr gebraucht wird.
