# Videos in der Sandbox eines Anbieters

Zweiter Weg neben OpenHands: Ein Anbieter führt in einer abgeschotteten Umgebung das Render-Skript aus. Diese Seite beschreibt die gemeinsame Schicht (`plugin/autonewshost/src/Render/Sandbox/`, #432) und die Treiber für Anthropic und OpenAI. Alle Treiber sind von Haus aus ausgeschaltet; ohne Einschalten ändert sich am Plugin nichts.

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

## OpenAI (Agents API) – unerprobt

> **Unerprobt:** Dieser Weg lief noch nie mit einem echten OpenAI-Konto. Er ist nach der Dokumentation (Stand 31.12.2026) gebaut und nur mit nachgestellten Antworten getestet.

Einschalten: WordPress-Backend, Autonewshost → Verbindungen → „Videos in der OpenAI-Sandbox“. Nötig sind eine eingeschaltete Verbindung zu OpenAI mit einem Projekt-Schlüssel (Rechte `api.agents.read`, `api.agents.write`, `api.responses.write`, `api.files.write` bzw. alle) und das bestätigte Datenschutzwort. Voreingestellt: Modell `gpt-6-luna` (0,10 USD je Million Eingabe- und 0,50 USD je Million Ausgabe-Token), höchstens 0,50 USD je Lauf, mindestens 0,40 USD.

Kosten: Der Container (2 vCPU, 4 GB) kostet 0,12 USD je 20 Minuten, minutengenau, mindestens 5 Minuten. Die eine Stunde Zeitgrenze (0,36 USD) wird vom Höchstbetrag je Lauf abgezogen; der Rest ist die Grenze der Sitzung für das Modell. OpenAI nennt diese Grenze selbst nur „nach Möglichkeit“: Sie kann überschritten werden. Gezählt wird nach dem Lauf der von OpenAI genannte Modellverbrauch, auf den nächsten Cent aufgerundet, plus Containerzeit; nennt OpenAI nichts, zählt der Höchstbetrag.

Je Auftrag entstehen eine Sitzung und hochgeladene Dateien; Sitzung, Ergebnisdateien und Dateien werden danach gelöscht. Die Dateien verfallen beim Anbieter ohnehin nach einem Tag, die Sitzung nicht. Pakete `ffmpeg`, Schrift und `python3-venv` werden beim Einrichten der Sandbox installiert. Das Netz ist auf die nötigen Hosts beschränkt; Platzhalter nimmt OpenAI nicht an, deshalb stehen die Weiterleitungsziele von Hugging Face einzeln im Treiber.

Offen bis zum ersten echten Lauf:

- ob der Befehl unverändert läuft und die Shell lange genug wartet,
- ob die Pakete installiert werden und FFmpeg `drawtext`, `libx264`, `aac` kann,
- ob die Liste der Hosts für die Stimmen genügt,
- ob die Ergebnisse als Artefakte erscheinen,
- ob der genannte Verbrauch den Container enthält (dann würde er doppelt gezählt, nie zu wenig),
- wie lange ein Lauf dauert und was er kostet.

Grenzen: je Mediendatei höchstens 50 MB, Ergebnis höchstens 200 MB; ab 51 Dateien reisen die kleinsten gemeinsam in einem Archiv. Während des Laufs gibt es keinen Fortschritt in Prozent, weil OpenAI Ergebnisdateien erst am Ende veröffentlicht. Beim Deinstallieren werden offene Sitzungen beim Anbieter nicht gelöscht.

Sind beide Sandboxen eingeschaltet, kommt Anthropic zuerst (Filter `anh_renderer_order` ändert das).

## Ohne FFmpeg auf dem eigenen Server – unerprobt

> **Unerprobt:** Auch dieser Weg lief noch nie bei einem echten Anbieter. Er ist mit dem Skript auf einem Rechner und mit nachgestellter API getestet.

Fehlt auf dem Server ein FFmpeg mit `drawtext`, `libx264` und `aac`, und ist eine der beiden Sandboxen eingeschaltet, laufen die FFmpeg-Schritte des Avatar-Dienstes dort: die KI-Kennzeichnung im **Probevideo** einer Person und der Zusammenschnitt einer **Avatar-Folge** (Kennzeichnung, Metadaten, Namen, Bilder, Vorspann für Eilmeldungen, eigene Videos). Nötig sind außerdem die PHP-Erweiterungen GD und ZIP. Mit eigenem FFmpeg oder ohne eingeschaltete Sandbox ändert sich nichts.

Das Plugin zeichnet dafür die FFmpeg-Aufrufe auf, die es sonst selbst ausführt (`Render/Sandbox/Recorder.php`), und das feste Skript `Render/Sandbox/ffmpeg.py` führt sie in der Sandbox aus. Ein Netz braucht der Lauf nicht; FFmpeg und die Schrift DejaVu bringt die Sandbox mit.

**Kennzeichnung prüfen.** Vor dem Speichern verlangt das Plugin, sonst verwirft es das Video:

1. den Beleg mit der Prüfsumme genau des gesendeten Auftrags,
2. den Kennzeichnungstext in den Metadaten der MP4-Datei,
3. in fünf Standbildern unten rechts den dunklen Kasten mit heller Schrift.

H.264 kann PHP nicht selbst lesen: Die Standbilder kommen aus der Sandbox, ihrem Lauf wird wie beim Weg über OpenHands vertraut.

**Kosten.** Ein Lauf je Probevideo und je Zusammenschnitt. Der gezeigte Höchstpreis des Probevideos und die Kostenschätzung der Sendung enthalten ihn; die Grenzen unten gelten. Vor der Bestellung der Clips wird geprüft, ob der Lauf noch hineinpasst. Scheitert er, wird nur der Zusammenschnitt wiederholt, kein Clip neu bestellt; beim Probevideo geschieht das mit „erneut holen“, und der Lauf kostet noch einmal.

**Was so nicht geht:** Die Qualitätsprüfung der Clips entfällt (ein Clip gilt dann nie als durchgefallen), zwei Moderationen sprechen abwechselnd statt gemeinsam im Bild, und der Clip zu einer Meldung sowie andere Videoschnitte verlangen weiter eigenes FFmpeg. Eine Stimme, die der Dienst nur als MP3 liefert, kann nicht verwendet werden (fal liefert PCM).

## Ablauf

1. Dateien hinein: `in/job.json` samt Medien, `setup/` mit dem Render-Skript (dasselbe Paket wie bei OpenHands, siehe [`worker.md`](worker.md)).
2. Ein fester Befehl: entpacken, `install.py`, `anh-render.py`. Er besteht nur aus festen Teilen und Stimmnamen aus der Liste des Plugins.
3. Stand abfragen. Antwortet der Anbieter nicht, gilt der Lauf weiter als laufend, damit nicht doppelt bezahlt wird; die Zeitgrenze des Renderers beendet ihn.
4. Ergebnis holen: eine ZIP-Datei. Die KI-Kennzeichnung darin wird geprüft wie bei jedem anderen Weg.
5. Aufräumen: Sitzung und Dateien werden beim Anbieter gelöscht, sobald die Medien gespeichert sind, der Lauf gescheitert ist oder abgebrochen wird. Klappt das Löschen nicht, versucht es der nächste Lauf wieder. Fragt einen Tag lang niemand nach einem Auftrag, wird er beendet und gelöscht.

## Vorbereiten (Initialisieren)

Wer nicht auf den ersten Auftrag warten will, richtet die Sandbox vorher ein: in den Einstellungen des Anbieters unter „Sandbox vorbereiten“. Vier Knöpfe, jeder mit eigenem Nonce und `manage_options`:

- **Initialisieren** legt in kurzen Schritten an, was bleibt: bei Anthropic Umgebung und Agent, bei OpenAI das Skriptpaket als Vorlage und daraus eine vorgewärmte Sandbox. Ein Doppelklick legt nichts doppelt an: eine Sperre je Anbieter hält den zweiten Klick ab, und jeder Schritt prüft erst, was schon da ist. Nach den Schritten öffnet sich eine Sitzung ohne Auftrag, die zeigt, dass Umgebung und Agent zusammen arbeiten; sie wird sofort wieder geschlossen. Das kostet nach der Doku der Anbieter nichts (kein Modellaufruf, kein Container), ist an einem echten Konto aber noch nicht bestätigt.
- **Neu aufbauen** entfernt das Alte und baut es neu auf; dafür und für das Entfernen braucht es das Kästchen zur Bestätigung. Läuft gerade ein Auftrag dieses Anbieters, verweigert das Plugin beides, damit kein Lauf ohne Umgebung bleibt.
- **Entfernen** löscht nur, was dieses Plugin angelegt hat: Umgebung, Agent, Vorlage und die vorgewärmte Sandbox. Was Menschen dort selbst gebaut haben, bleibt.
- **Probelauf** schickt einen festen Befehl durch die Sandbox: `install.py`, dann FFmpeg mit `drawtext`, libx264 und aac, die Schrift, die Stimme (piper) und die KI-Kennzeichnung in Bild und Metadaten. Er geht durch `Sandbox`, also gelten Grenzen und Kostenzählung; er steht als `sandbox_probe` in der Verbrauchsliste.

Kein Klick lässt eine Seite warten: ein Klick macht einen kurzen Schritt, und die Seite fragt den nächsten selbst an, bis der Lauf fertig ist. Solange etwas läuft, steht an den Knöpfen „Weiter“ (und ein zweiter Klick oder ein Neuladen setzt fort, statt neu zu beginnen). Der Probelauf läuft genauso in Schritten: der erste Schritt startet den Auftrag, die nächsten fragen seinen Zustand ab, holen das Ergebnis und prüfen es. So bleibt keine Sitzung offen, wenn ein Aufruf abbricht.

Der Zustand steht an der Einstellung und in der Liste der Videowege: nicht initialisiert, wird eingerichtet, bereit seit …, veraltet, fehlgeschlagen mit Grund. „Veraltet“ heißt: Modell, Skript, Pakete oder Verbindung haben sich geändert. Die Signatur der Render-Skripte kommt über den Inhalt, nicht über die Änderungszeit: ein Update, das nur die Zeit der Dateien mitbringt, macht nichts veraltet.

Ein Auftrag scheitert nie an der Vorbereitung und wartet nie darauf. Ist etwas veraltet, macht er höchstens einen Schritt in Richtung Neuaufbau und startet dann; gelingt der Neuaufbau nicht, läuft die Folge wie früher ohne Vorlage, und der Grund steht an der Einstellung.

Ohne Initialisieren ändert sich nichts: der erste Auftrag richtet weiterhin selbst ein, was er braucht. Fehlt beim Anbieter später eines der Objekte (etwa nach einer Aufräumaktion dort), legt der Auftrag es einmal neu an und öffnet die Sitzung noch einmal; ein zweites Scheitern wird gemeldet. Grenzen und Preise bleiben, wie sie sind.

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
