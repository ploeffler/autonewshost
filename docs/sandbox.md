# Videos in der Sandbox eines Anbieters

Zweiter Weg neben OpenHands: Ein Anbieter führt in einer abgeschotteten Umgebung das Render-Skript aus, ohne Agent. Diese Seite beschreibt die gemeinsame Schicht (`plugin/autonewshost/src/Render/Sandbox/`, #432). **Noch gibt es keinen Anbieter-Treiber:** Ohne Treiber ändert sich am Plugin nichts.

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
$handle  = $sandbox->start( $driver, new Task( 'ffmpeg', $files, $command, 'out/result.zip', $max_bytes, $timeout ) );
// Später, bis done oder failed:
$status = $sandbox->state( $handle );
$file   = $sandbox->fetch( $handle ); // Lokale Datei, die der Aufrufer löscht.
$sandbox->close( $handle );
```

`cancel()` beendet einen Auftrag, der nicht mehr gebraucht wird.
