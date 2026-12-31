# Figuren und Bilder aus fal

Wer im eigenen Konto bei [fal.ai](https://fal.ai) Figuren gespeichert oder Bilder in Sammlungen gelegt hat, kann sie ins Redaktionssystem übernehmen und dort neue Bilder erzeugen. Der Bereich **Bilder aus fal** steht unter **Redaktion** neben **Team**. **Aus fal wählen** führt außerdem dorthin von:

| Stelle | Danach |
|---|---|
| Seite einer Person, bei den Bildern | Die Person ist vorgewählt, nach der Übernahme geht es zurück zu ihr |
| Studioseite, oben unter Hintergrund und Logo | Studio und Platz sind vorgewählt, danach zurück zum Studio |
| Sendung, Abschnitt **Studio** | Das Studio der Sendung ist vorgewählt |
| **Team**, **Mitglied hinzufügen** und **Anchor erstellen** | Eine neue Person oder eine aus der Liste |

Ohne eingeschaltete fal-Verbindung mit Schlüssel gibt es keinen dieser Einstiege.

**Nur die Administration** (WordPress-Recht `manage_options`) kann den Bereich öffnen, weil in einem fal-Konto oft Figuren verschiedener Projekte liegen. Übernommene Bilder gehören danach zur gewählten Redaktion und lassen sich dort wie jedes andere Bild verwenden.

## Voraussetzung

Eine eingeschaltete Verbindung vom Typ **fal.ai** unter **AutoNewsHost → Verbindungen**. Es ist dieselbe, die Bilder zu Meldungen erzeugt; gibt es mehrere, gilt die erste eingeschaltete mit Schlüssel. Der Schlüssel braucht bei fal das Recht, „Assets“ zu lesen; der Umfang „API“ genügt. Die Statusprüfung der Verbindung zeigt, ob Figuren und Sammlungen lesbar sind.

## Figur ins Team übernehmen

1. Figur auswählen, dann eine neue oder vorhandene Person.
2. Bilder einzeln an- oder abwählen (höchstens 8 auf einmal) und das erste Bild festlegen. Das erste Bild moderiert die Sendung.
3. Bei einer neuen Person Redaktion, Name und Aussehen prüfen. Das Aussehen ist die Beschreibung aus fal.
4. Nutzungsrecht bestätigen und dass keine reale Person ohne Einwilligung nachgebildet ist.

Bei einer vorhandenen Person kommen die Bilder dazu. Name und Aussehen ändern sich nur, wenn man sie ankreuzt; Stimme, Sendetage und alles andere bleiben.

**Neu laden** auf der Seite der Figur zeigt, was sich bei fal seit der Übernahme geändert hat. Von selbst wird nichts überschrieben.

## Bilder aus Sammlungen

Unter **Sammlungen** erscheinen nur Bilder, die bei fal in einer **Sammlung** liegen. Eine gespeicherte Szene oder ein Porträt muss man dort also zuerst in eine Sammlung legen. Man sieht die Sammlung zuerst an, wählt Bilder und entscheidet dann: **Für eine Person** oder **Für ein Studio**. Videos aus Sammlungen erscheinen nicht.

**Für eine Person:** bis zu 8 Bilder auf einmal, auch von mehreren Seiten der Sammlung, dazu das erste Bild. Bei einer vorhandenen Person kommen die Bilder dazu; Name, Stimme und alles andere bleiben. Eine neue Person braucht Redaktion und Name. Nutzungsrecht und Einwilligung sind wie bei Figuren zu bestätigen.

**Für ein Studio:** immer ein Bild. Dazu sind Quelle und Nutzungsrecht Pflicht. Ein Bild, das das Studio an diesem Platz schon verwendet, wird ersetzt und bleibt in der Mediathek.

## Herkunft

Am Bild in der Mediathek steht, woher es kommt: Figur oder Sammlung, die Kennung bei fal, die Adresse und die Zeit (Metafeld `_anh_fal`). An der Person steht, welche Figur und welche Bilder übernommen wurden (`_anh_fal_character`). Wählt man für dieselbe Person oder dasselbe Studio ein Bild noch einmal, verwendet ANH die vorhandene Kopie.

## Neues Bild erzeugen

- **Grenzen zuerst:** Ohne Tages- *und* Monatsgrenze in US-Dollar wird nichts erzeugt. Die Grenze der fal-Verbindung gilt zusätzlich. Tag und Monat richten sich nach der Zeitzone der Website, die Grenze der Verbindung zählt nach UTC.
- **Preis vor dem Klick:** fal rechnet den Preis kostenlos aus. Nennt fal keinen genauen Preis oder antwortet nicht, wird das Bild nicht erzeugt.
- **Vorlagenbilder** nimmt nur ein Modell an, dessen Preis fal auch mit Vorlagen im Voraus nennt (derzeit Nano Banana). Zur Auswahl stehen die letzten Bilder aus fal. Dazu kommen die Referenzbilder des Senderstils, siehe [Senderstil bei fal](#senderstil-bei-fal).
- **Im Hintergrund:** Der Auftrag läuft über WP-Cron, die Seite darf geschlossen werden. Mit `DISABLE_WP_CRON` braucht es den Cron-Aufruf aus der [Installation](installation.md).
- Der Auftragstext, das Modell und der Preis stehen am fertigen Bild (Metafeld `_anh_fal`), die Kosten in der Nutzungstabelle mit dem Zweck `fal_image`.

### Nichts doppelt bezahlen

Ein Auftrag wird genau einmal gesendet. Bricht die Verbindung dabei ab, weiß niemand, ob fal ihn angenommen hat: Er wird als **unklar** gezeigt, zählt als bezahlt und wird nicht noch einmal gesendet. Dann im fal-Konto nachsehen. Lässt sich nur das fertige Bild nicht laden, holt **Erneut abholen** es kostenlos.

Kosten zählen, sobald fal den Auftrag angenommen hat, auch wenn dort danach kein Bild entsteht. Lehnt fal ihn sofort ab, kostet er nichts.

### Aufträge über MCP

Preis, Bestellung, Stand, Ergebnis und Abbruch von Bildern, Videos und Ton laufen über den MCP-Server von fal (`Fal\McpJobs`), mit dem Schlüssel der fal-Verbindung. Vor jeder Bestellung vergleicht ANH die Werkzeuge mit dem, was es kennt.

| Aufruf | Werkzeug über MCP | Bisheriger Weg dahinter |
|---|---|---|
| Preis eines Bilds | `estimate_cost` | `api.fal.ai` |
| Bestellung | `submit_jobs`, nach verlorener Antwort `get_submission` | `queue.fal.run` |
| Stand und Ergebnis | `wait_for_jobs` | `queue.fal.run` |
| Abbruch | `cancel_job` | `queue.fal.run` |
| Frühere Töne | `search_request_history` | `api.fal.ai` |
| Dateien hochladen (Startbild, Ton, Vorlagen, LoRA) | keines: über MCP lässt sich kein Ablauf setzen | `rest.fal.ai` |

- Gelesen wird auf dem alten Weg, sobald MCP keine klare Antwort gibt.
- Welchen Weg eine Bestellung genommen hat, steht beim Bild auf der fal-Seite und unter dem Probevideo (`MCP` oder `queue.fal.run`, beim Video erst der Ton, dann das Bild). Ältere Aufträge zeigen nichts.
- Bestellt wird dort nur, wenn fal den Auftrag über MCP sicher nicht angenommen hat. Weiß es niemand, gilt er als unklar und bezahlt und wird nie neu bestellt.
- Aufträge, die beim Update laufen, werden wie bisher abgeholt.
- Vorlagenbilder liegen für diesen Weg einen Tag im Speicher von fal; ihre Adresse kann laden, wer sie kennt.
- **Freie Generierungen:** Meldet fal ein Ergebnis als `free: true`, zählt es nicht gegen die Grenzen. Bis dahin und wenn fal nichts meldet, zählt der volle Preis. ANH wechselt dafür nie das Modell.

**Noch nicht mit einem echten Konto geprüft:** Die Formen der Antworten dieser Werkzeuge beschreibt fal nicht. Sie sind nur mit nachgestellten Antworten getestet. Der erste bezahlte Lauf zeigt, ob sie stimmen.

## Szenen eines Studios

Im Bereich **Studioszenen** (siehe [studio.md](studio.md#szenen)) kann auch die Redaktion Bilder bestellen, wenn sie das Studio verwalten darf. Sie sieht dort weder die Figuren und Sammlungen des Kontos noch die Grenzen, nur den Preis und den Grund, falls etwas nicht geht. Es gelten dieselben Grenzen, die die Administration festlegt.

## Studio in der fal-Bibliothek

Unter `#/szenen/<Studio>` steht mit einer fal-Verbindung der Abschnitt **Studio in der fal-Bibliothek**. Dort werden auf Klick Einträge in der Bibliothek („Assets“) des fal-Kontos angelegt: die Umgebung des Studios (Bild der Totale, sonst des Pults) als `environment`, jede Szene mit Bild als `scene`. Das darf, wer das Studio verwalten darf (`anh_manage_studio`). Von dem Konto sieht diese Person nur den Namen, nicht seine Inhalte. Es wird kein Modell gestartet.

Ist in der fal-Verbindung der Schalter **Studios und Personen bei fal ablegen** an, geschieht das ohne Klick, siehe [Studios dauerhaft bei fal ablegen](#studios-dauerhaft-bei-fal-ablegen). Die drei Knöpfe hier gibt es dann nicht.

1. **Verbindung zur Bibliothek prüfen** liest nur: ob fal den Schlüssel annimmt, ob die Funktionen noch so aussehen, wie ANH sie kennt, und welche Einträge dieses Studios es gibt. Passt etwas nicht, steht dort der Grund, und die Knöpfe zum Anlegen fehlen. Die Prüfung gilt einen Tag und nur für diesen Schlüssel.
2. **Bei fal anlegen** überträgt Bild, Name und Beschreibung. Sie stehen vorher am Eintrag, ebenso das Konto. Namen und vorgegebene Blickwinkel sind englisch.
3. **Bei fal aktualisieren** erscheint, wenn sich Bild, Name oder Beschreibung bei ANH geändert hat. Es überschreibt diese Angaben bei fal; dort ergänzte Bilder bleiben.

- **ANH bleibt die Quelle.** Studios und Folgen brauchen die Einträge nicht, und nichts wird zurückgelesen. Fällt fal aus, ändert sich am Studio nichts.
- **Nichts doppelt:** Jeder Eintrag trägt in seinen Metadaten eine zufällige Markierung (`autonewshost`). Kommt auf das Anlegen keine klare Antwort, steht dort **unklar**, und ANH legt nichts noch einmal an. Erst die Prüfung sucht nach der Markierung; findet sie nach drei Minuten nichts, geht das Anlegen wieder.
- **Nur eigene Einträge:** Geändert wird ein Eintrag nur, wenn Kennung, Art und Markierung passen. Ein fremder Eintrag mit demselben Namen bleibt unberührt.
- **ANH löscht bei fal nichts.** Wer eine Szene oder das Studio entfernt, muss den Eintrag bei fal selbst löschen. Wurde er dort gelöscht, bietet ANH an, ihn neu anzulegen.
- **Haltbarkeit:** Ein Eintrag hält seine Bilddatei nicht am Leben. ANH lädt das Bild deshalb mit der Angabe „kein Ablauf“ hoch (`expiration_duration_seconds: null`). Nach der Dokumentation von fal bleibt es dann, bis jemand es löscht; eine Zusage auf Dauer ist das nicht. **Wer die Adresse des Bilds kennt, kann es laden**, sofern im fal-Konto nichts anderes eingestellt ist. ANH zeigt sie nicht und speichert sie verschlüsselt.

**Technischer Weg:** Studios, Szenen und alle anderen Zugriffe auf die Bibliothek laufen über den MCP-Server von fal, siehe [Weg in die Bibliothek](#weg-in-die-bibliothek).

## Weg in die Bibliothek

Personen, Studios, Szenen, Sammlungen und das Lesen der Bibliothek laufen über den MCP-Server `https://mcp.fal.ai/mcp-relay`, angemeldet mit dem Schlüssel der fal-Verbindung (`Fal\Relay`), ohne KI dazwischen. Dieser Server könnte auch Modelle starten und löschen; ANH sendet nur:

| Werkzeug | Operationen |
|---|---|
| `library_search` | `list_entities`, `get_entity`, `list_collections`, `search_assets` |
| `library_create` | `create_entity`, `create_collection`, `save_asset`, `set_collection_asset` (nur hinzufügen) |
| `library_update` | `update_entity`, `update_collection` |

Vor jedem Aufruf vergleicht ANH das Werkzeug mit dem, was es kennt. Hat fal es geändert, wird darüber nichts gesendet.

**Der bisherige Weg bleibt dahinter,** bis der neue mit einem echten Konto nachgewiesen ist (`https://api.fal.ai/v1/assets`):

- **Lesen:** Gibt MCP keine brauchbare Antwort, liest ANH über die öffentliche API. Eine Figur oder Sammlung gilt erst als fehlend, wenn beide Wege sie nicht finden.
- **Schreiben:** nur dann über die öffentliche API, wenn die Anfrage über MCP gar nicht abgegangen ist (Anmeldung dort abgelehnt, Server nicht erreichbar, Werkzeug verändert). Eine abgesendete Anfrage wird nie auf dem anderen Weg wiederholt.
- **Dateien hochladen** geht immer über den Speicher von fal (`rest.fal.ai`), denn das Hochladen über MCP kennt keine Angabe „kein Ablauf“.

Ob ein Konto über MCP oder über die öffentliche API bedient wird, zeigt ANH nicht an. Die Formen der Antworten stammen aus der [Dokumentation von fal](https://fal.ai/docs/documentation/agent/sdk/library) und sind erst zum Teil mit einem echten Konto geprüft: Am 30.12.2026 nahm fal den Schlüssel über MCP an, und Umgebung und Totale eines Studios wurden abgelegt. Figuren, Sammlungen und Bilder über MCP sind bisher nur mit nachgestellten Antworten geprüft.

## Personen dauerhaft bei fal ablegen

In der fal-Verbindung (**AutoNewsHost → Verbindungen**) gibt es den Schalter **Studios und Personen bei fal ablegen**. Er ist zunächst aus. Eingeschaltet legt ANH jede Person aller Redaktionen als **eine** Figur (`character`) in der Bibliothek des fal-Kontos ab, zu dem der Schlüssel gehört, und hält sie danach aktuell: Name, Aussehen und Bilder. Für Studios gilt [der nächste Abschnitt](#studios-dauerhaft-bei-fal-ablegen). Es wird kein Modell gestartet.

Gibt es mehrere fal-Verbindungen, gilt die erste eingeschaltete mit Schlüssel und diesem Schalter. Der Schlüssel muss bei fal Assets schreiben dürfen; der Umfang „API“ genügt.

**Ausschalten** beendet nur die Übertragung. Was bei fal liegt, bleibt dort, bis es jemand im fal-Konto löscht.

### Wie es abläuft

- **Speichern wartet nie auf fal.** ANH merkt die Person vor, die Übertragung läuft über WP-Cron. Mit `DISABLE_WP_CRON` braucht es den Cron-Aufruf aus der [Installation](installation.md).
- **Fehler:** ANH versucht es nach 1, 5 und 30 Minuten, nach 2 und nach 12 Stunden noch einmal. Danach, und sofort bei einer Absage wie einem falschen Schlüssel, wartet es auf **Noch einmal versuchen** oder das nächste Speichern.
- **Einmal am Tag** sieht ANH nach, ob bei fal etwas geändert oder gelöscht wurde. **Jetzt abgleichen** auf der Seite der Person tut das sofort.
- **Übernommene Figuren** gelten als abgelegt, es entsteht keine zweite. Weichen Name oder Aussehen beim ersten Abgleich ab, fragt ANH, welche Fassung gilt.
- **Bilder** lädt ANH je Verbindung einmal hoch und verwendet die Adresse wieder. Bilder, die jemand bei fal ergänzt hat, bleiben. Eine Figur hat höchstens 20 Bilder.
- **Ohne Bild** bleibt eine Person hier, denn fal verlangt mindestens eines. Deaktivierte Personen legt ANH nicht neu an.
- Biografie, Sendetage und die Stimme dieses Servers (Piper) gehen nicht an fal. Die Stimme des Avatar-Dienstes schon, siehe [Stimme einer Person](#stimme-einer-person).

### Vorhandene Figur verknüpfen

**Aus fal wählen** zeigt zuerst die Figuren, die mit Personen der Redaktion verknüpft sind, und unter **Sammlungen** die Sammlung der Redaktion. Von einer Person aus gilt deren Redaktion, sonst die oben gewählte. **Alle anzeigen** führt zum ganzen Konto. Das ordnet nur und ist keine Zugriffssperre. Gibt es die Sammlung bei fal nicht mehr, stehen ein Hinweis und alle Sammlungen da.

Eine gewählte Figur wird der Eintrag der Person, auch ohne neue Bilder. Hat die Person schon einen anderen, fragt ANH, ob gewechselt wird; der bisherige bleibt bei fal. Eine Figur kann zu mehreren Personen gehören und zeigt dann, was zuletzt gespeichert wurde. Umgebungen und Szenen lassen sich nicht mit einem Studio verknüpfen, nur Bilder aus der Sammlung in ein Studio übernehmen.

Gibt es mehrere fal-Verbindungen, zeigt die Auswahl das Konto der Verbindung mit eingeschaltetem Schalter.

### Stand an der Person

| Stand | Bedeutung |
|---|---|
| Wird übertragen | vorgemerkt oder unterwegs |
| Bei fal abgelegt | Figur und Bilder sind auf dem Stand von ANH |
| Fehlgeschlagen | mit Grund und, wenn vorgesehen, dem nächsten Versuch |
| Bei fal geändert | ANH überträgt nichts, bis jemand **Fassung von Autonewshost** oder **Fassung von fal** wählt |
| Bei fal gelöscht | ANH legt nur auf Klick eine neue Figur an |
| Bleibt hier | mit Grund, etwa fehlende Einwilligung |

Der Verweis führt zu <https://fal.ai/assets>. Eine Adresse für eine einzelne Figur beschreibt fal nicht.

### Echte Personen

Auf der Seite der Person steht die Frage **Wer ist diese Person?** Bilder einer echten Person gehen nur mit bestätigter Einwilligung an fal, die auch die Übertragung umfasst. Solange niemand geantwortet hat, bleibt die Person hier. Ausgenommen sind Personen, deren Bilder alle aus einer Figur oder Sammlung bei fal stammen, denn dort liegen sie schon. Bei erzeugten Bildern fragt ANH ebenfalls, weil die Vorlage ein echtes Foto gewesen sein kann. Wird die Einwilligung zurückgenommen, überträgt ANH nichts mehr; die Figur bei fal muss man dort selbst löschen.

### Stimme einer Person

Hat eine Moderation eine Stimme des Avatar-Dienstes fal ([avatare.md](avatare.md#stimme-je-person)), legt ANH sie mit demselben Schalter ab: als Sammlung „<Name>, voice“ innerhalb der Sammlung der Redaktion. In deren Beschreibung stehen lesbar Modell, Stimme, Tempo, Tonlage und Stimmung, dazu eine zufällige Kennung. Töne liegen dort nicht. Wer spricht, dieser Server oder der Dienst, steht nicht dort und wird nie übernommen, denn das verursacht Kosten.

- **Eigener Stand:** Bilder und Stimme warten nicht aufeinander. Scheitert oder ruht das eine, geht das andere trotzdem. Der Stand der Stimme steht auf der Seite der Person bei der Stimme, mit denselben Wörtern wie oben.
- **Eine Sammlung je Person:** Sie entsteht einmal und behält Namen und Ort, auch wenn die Person umbenannt wird, die Redaktion wechselt oder diese eine andere Sammlung bekommt. Wird die Stimme bei ANH entfernt, bleibt die Sammlung bei fal.
- **Echte Personen** brauchen eine eigene Einwilligung für die Stimme. Die für Bilder gilt nicht dafür, auch keine frühere. Ohne sie bleibt die Stimme hier.
- **Bei fal geändert:** ANH fragt, welche Fassung gilt. Ist die Angabe dort nicht lesbar, die Stimme unbekannt (etwa eine geklonte) oder ein Wert außerhalb der Grenzen, bleibt die bisherige Stimme, und nur die Fassung von Autonewshost lässt sich wählen.
- **Bei fal gelöscht:** ANH legt sie nur auf Klick neu an.

**Von fal übernehmen** darf nur die Administration:

- **Mit der Figur:** Wer eine Figur, die es schon als Person in einer anderen Redaktion gibt, für eine Moderation ohne Stimme übernimmt, bekommt deren Stimme samt Angaben mit. Danach hat jede der Personen ihre eigenen Angaben. Hat die Person schon eine Stimme, bleibt sie; ein Knopf übernimmt die andere. Das geht nur innerhalb derselben Installation.
- **Stimme aus fal wählen** zeigt die Töne, die in den letzten 90 Tagen mit dem fal-Konto und dem Modell `fal-ai/minimax/speech-2.8-hd` entstanden sind, auch durch andere Programme: Zeit, Anfang des Textes, Stimme, Angaben und den Ton zum Anhören. Geklonte und unbekannte Stimmen stehen dort als **nicht unterstützt**. Der Schlüssel braucht das Recht `models:requests:read`; der Umfang „API“ hat es. Die Liste wird jedes Mal frisch gelesen und weder gespeichert noch protokolliert.
- **Sonst** wählt man die Stimme aus der Liste des Dienstes. Das darf, wer die Einstellungen ändern darf.

Übernehmen ändert nie, wer spricht, startet kein Modell und kostet nichts. Geprüft ist das bisher nur mit nachgestellten Antworten.

### Sammlung je Redaktion

Beim Einschalten bekommt jede aktive Redaktion eine Sammlung mit ihrem Namen, in die ANH die Bilder ihrer Personen legt. Eine Figur selbst kann bei fal nicht in einer Sammlung liegen. Im Profil der Redaktion steht der Stand; nur die Administration kann dort eine andere vorhandene Sammlung zuordnen. Ein neuer Name der Redaktion ändert an der Sammlung nichts. Eine fremde Sammlung mit gleichem Namen verwendet ANH nie von selbst. Bilder, die eine Person nicht mehr hat, und Bilder in einer früheren Sammlung bleiben dort liegen.

Gehört dieselbe Figur zu Personen in mehreren Redaktionen, bleibt sie ein Eintrag, und ihre Bilder liegen in jeder der Sammlungen. Sie zeigt bei fal, was zuletzt gespeichert wurde.

**Startbilder je Sendung.** Übernommene Startbilder legt ANH in eine Sammlung mit dem Namen der Sendung, innerhalb der Sammlung ihrer Redaktion. Sie entsteht einmal und behält ihren Namen. Wechselt die Sendung die Redaktion oder die Redaktion ihre Sammlung, entsteht dort eine weitere, die bisherige bleibt. Bei fal gelöscht, legt ANH sie nicht neu an. Ersetzte Startbilder bleiben bei fal liegen. Beim Video verwendet ANH die abgelegten Bilder, siehe [avatare.md](avatare.md). Einen Stand dieser Sammlung zeigt ANH nirgends an.

### Löschen

ANH löscht bei fal nichts. Beim Löschen einer Redaktion mit abgelegten Personen fragt ANH, ob die Einträge bei fal bleiben sollen; das ist vorgewählt. Wer sie selbst löschen will, bekommt die Namen und den Verweis zur Bibliothek.

### Haltbarkeit und Kosten

Für die Dateien gilt dasselbe wie bei Studios: kein Ablauf, und **wer die Adresse kennt, kann das Bild laden**. **Ob und wie viel die Ablage bei fal kostet, steht nicht in der Dokumentation von fal** (Stand 30.12.2026). Das zeigt nur die Abrechnung im fal-Konto.

### Technischer Weg

`Fal\Shelf` nutzt den [Weg in die Bibliothek](#weg-in-die-bibliothek), nie zum Löschen. Jede Figur trägt eine eigene, zufällige Kennung (ihr `handle`, bei fal auch für @-Erwähnungen), jede Sammlung eine in ihrer Beschreibung. Bleibt offen, ob fal etwas angelegt hat, sucht ANH frühestens nach drei Minuten danach, bevor es noch einmal sendet.

| Baustein | Zweck |
|---|---|
| `Provider` | Was ein Dienst können muss; `McpShelf` ist die Umsetzung für fal, `FalShelf` der bisherige Weg dahinter |
| `Queue::add( $post )` | Merkt einen Beitrag vor. Weitere Arten meldet der Filter `anh_fal_shelf_handlers` an: Beitragstyp => Klasse mit der Schnittstelle `Handler` |
| `Shelf::connection()` | Verbindung mit eingeschaltetem Schalter, sonst `null` |
| `Pictures::address( $attachment, $connection )` | Adresse eines Bilds bei fal; lädt es nur hoch, wenn Bild oder Verbindung neu ist |
| `Pictures::place( $attachment, $connection, $collection )` | Legt das Bild in eine Sammlung, einmal |
| `Pictures::fitting( $attachment, $connection, $check )` | Wie `address()`, aber in einer Fassung, die jedes Videomodell nimmt |
| `Rooms::collection( $newsroom, $connection )` | Kennung der Sammlung einer Redaktion |
| `Shows` | Sammlung je Sendung mit ihren Startbildern |
| `Voice` | Sammlung je Person mit ihrer Stimme; `People` ruft sie auf |
| `StationStyle` | Der Senderstil als Eintrag `style`; er entsteht von selbst, siehe [Senderstil bei fal](#senderstil-bei-fal) |

Was ANH sich merkt: `_anh_fal_shelf` an Person, Redaktion und Sendung, `_anh_fal_shelf_voice` und `_anh_person_statement` an der Person und `_anh_fal_address` am Bild (verschlüsselt).

## Studios dauerhaft bei fal ablegen

Derselbe Schalter hält auch jedes Studio bei fal aktuell: den Raum als `environment`, jede Szene mit Bild als `scene`. Schalter, Speichern, Wiederholungen, der tägliche Abgleich und die Stände sind dieselben wie bei den Personen oben. Ohne Schalter bleibt der Weg auf Klick aus [Studio in der fal-Bibliothek](#studio-in-der-fal-bibliothek).

- **Auslöser:** Name, Umgebung, Stil, Szenentexte oder Bilder des Studios haben sich geändert, eine Sendung hat das Studio bekommen, oder jemand klickt auf **Jetzt abgleichen**.
- **Vorhandene Einträge** aus dem Weg auf Klick bleiben verknüpft. Auch nach einer unklaren Antwort oder einem Wechsel der Verbindung zum selben Konto entsteht kein zweiter Eintrag. Ein fremder Eintrag mit gleichem Namen bleibt unberührt.
- **Sammlungen:** Die Bilder liegen auch in der Sammlung jeder Redaktion, die eine Sendung in diesem Studio hat. Ein Studio ohne Sendung hat nur seine Einträge. Jedes Bild wird einmal hochgeladen.
- **Ohne Bild** bleibt ein Studio hier.

### Stand am Studio

Unter `#/szenen/<Studio>` steht der Stand des Studios und jedes Eintrags, dazu Grund, nächster Versuch und der Verweis zur Bibliothek.

- **Bei fal geändert:** ANH überträgt an diesen Eintrag nichts, bis jemand wählt. **Fassung von Autonewshost** überschreibt Name, Beschreibung und Bild bei fal; dort ergänzte Bilder bleiben. **Fassung von fal** übernimmt Name, Beschreibung und das erste Bild ins Studio. Ein anderes Bild braucht Quelle, Nutzungsrecht und die Bestätigung dazu.
- **Texte aus fal:** Die Beschreibung einer Szene endet bei fal mit Stil und Umgebung des Studios. Übernommen wird bei einer Szene nur der Teil davor; Umgebung und Stil ändern sich nur über den Raum. Der Name eines Studios kommt aus dem Namen der Szene nur, wenn dessen Zusatz (etwa „ – Desk“) noch da ist.
- **Bei fal gelöscht**, oder die Markierung fehlt dort: ANH legt nur auf Klick einen neuen Eintrag an.

### Löschen

ANH löscht bei fal nichts. Wer ein Studio oder das Bild einer Szene entfernt, wird gefragt, ob der Eintrag bei fal bleibt; das ist vorgewählt. Wer ihn selbst löschen will, bekommt die Namen und den Verweis zur Bibliothek. Die Frage kommt auch bei ausgeschaltetem Schalter, solange ANH Einträge kennt.

### Wenn fal den Weg ablehnt

Einträge für Studios gehen nur über den MCP-Server, siehe [Weg in die Bibliothek](#weg-in-die-bibliothek). Lehnt fal den Schlüssel dort ab, steht der Grund am Studio, und ANH versucht es erst nach **Noch einmal versuchen** oder dem nächsten Speichern wieder. Die Bilder in den Sammlungen, die Personen und die Videos haben einen anderen Weg und sind davon nicht betroffen.

Was ANH sich merkt: `_anh_fal_shelf` und `_anh_studio_fal_<Eintrag>` am Studio, je Verbindung. Zuständig ist `Studio\StudioShelf`, für die Einträge `Studio\FalEntries`.

## Senderstil bei fal

Derselbe Schalter hält auch die Referenzbilder des Senderstils bei fal aktuell, als einen Eintrag der Art `style`. ANH bleibt die Quelle; der Eintrag ist eine Kopie der aktiven Version. Zuständig ist `Fal\StationStyle`.

- **Auslöser:** Eine neue Version des Senderstils („Übernehmen“), eine geänderte Auswahl von Referenzbildern, oder der tägliche Abgleich.
- **Ein Stil je Sender:** Der Eintrag trägt eine zufällige Markierung in der Beschreibung, und was gesendet wird, ist vorher notiert. Auch nach einer unklaren Antwort entsteht kein zweiter Eintrag: ANH sucht zuerst nach der Markierung. Eine geänderte Version ändert den vorhandenen Eintrag.
- **Nur mit Bildern:** Ohne Referenzbilder legt ANH nichts an. Wer die Bilder entfernt, behält den Eintrag bei fal, denn ANH löscht dort nichts; er zeigt dann die letzte Fassung mit Bildern.
- **Was übertragen wird:** die Bilder (einmal hochgeladen, wie alle Bilder) und eine Beschreibung mit der Nummer der Version. Farben, Regeln und Verbote bleiben im Auftragstext, dafür braucht es keinen Eintrag bei fal.
- **Bei fal gelöscht:** ANH legt beim nächsten Abgleich einen neuen Eintrag an.
- **Ohne Schalter** oder wenn fal den Schlüssel ablehnt, bleibt der Senderstil hier; der Grund steht in `anh_fal_station_style` und der nächste Abgleich versucht es wieder.
- **Nicht sichtbar:** Einen Stand wie bei Studios zeigt ANH für den Senderstil nicht an.

## Moderation erstellen

Im Assistenten **Anchor erstellen** (siehe [moderation.md](moderation.md)) bestellt, wer das Personal der Redaktion verwalten darf, Bilder einer erfundenen Person. Figuren, Sammlungen und Grenzen des Kontos bleiben auch dort der Administration vorbehalten.

## LoRA einer Person

Eine LoRA ist eine kleine Datei, die einem Bildmodell eine erfundene Person beibringt. Wer das Personal der Redaktion verwalten darf, importiert sie auf der Seite einer Moderation oder im Assistenten **Anchor erstellen** (siehe [moderation.md](moderation.md)). Bestellt wird nur dort; Preis und Grenzen gelten wie für jedes andere Bild aus fal.

**Herkunft:** ein Name bei Hugging Face (`besitzer/name`, öffentlich und mit genau einer `.safetensors`-Datei), eine öffentliche `https`-Adresse oder eine Datei.

**Prüfung:** Nur `.safetensors` bis 1 GB. ANH liest den Kopf der Datei und vergleicht ihn mit der Größe; andere Formate wie `.ckpt` und `.pt` können Programmcode enthalten und werden abgelehnt, auch umbenannt. Ausgeführt oder entpackt wird nichts. Von einer Datei im Web liest ANH nur den Kopf und kopiert sie nicht. Interne Adressen sind gesperrt, auch nach einer Weiterleitung. Vor jedem Auftrag prüft ANH, ob Kopf und Größe noch dieselben sind; veränderte Zahlen in einer sonst gleichen Datei fallen dabei nicht auf.

**Basismodelle:**

| Basismodell | Endpunkt bei fal | Stand 30.12.2026 |
|---|---|---|
| FLUX.1 [dev] | `fal-ai/flux-lora` | fal nennt den Preis im Voraus, bestellbar |
| Z-Image Turbo | `fal-ai/z-image/turbo/lora` | fal nennt den Preis im Voraus, bestellbar |
| FLUX.2 [dev] | `fal-ai/flux-2/lora` | fal rechnet den Preis noch nicht im Voraus aus, deshalb nicht bestellbar. Sobald fal das tut, geht es ohne Update |
| anderes | keiner | wird gespeichert und als **noch nicht nutzbar** gezeigt |

Was die Datei selbst über ihr Basismodell sagt, ist nur ein Hinweis. ANH ändert die Auswahl nicht.

**Eigene Datei:** Sie liegt auf dem Server im gesperrten Ordner `uploads/anh-lora` unter einem zufälligen Namen und ist nirgends verlinkt. nginx beachtet die mitgelieferte `.htaccess` nicht; dort den Ordner in der Serverkonfiguration sperren. Ist die Datei größer als die Upload-Grenze des Servers, helfen ein Name bei Hugging Face, eine Adresse oder eine höhere Grenze (`upload_max_filesize` und `post_max_size`).

**Wer die Datei bei fal laden kann:** Erst mit dem ersten Auftrag lädt ANH sie in den Speicher von fal. Dort hat sie eine lange, zufällige Adresse, und **wer diese Adresse kennt, kann sie laden**. ANH zeigt sie niemandem, speichert sie verschlüsselt und bittet fal, die Datei nach 3 Stunden zu löschen. Weitere Aufträge nutzen dieselbe Kopie, solange sie noch eine Stunde hält. Das Hochladen kostet nichts und läuft im Hintergrund in Stücken; der bezahlte Auftrag geht erst danach hinaus. Bei Hugging Face und Adressen bekommt fal die Adresse und lädt selbst; wie lange fal davon eine Kopie behält, sagt fal nicht.

**Lizenzen:** Die Lizenz der LoRA und die des Basismodells stehen bei der Person. Viele LoRAs für FLUX dürfen nicht gewerblich genutzt werden. ANH prüft das nicht, sondern fragt nach dem Nutzungsrecht und speichert, wer es wann bestätigt hat.

**Entfernen** löscht die Datei und die Angaben bei ANH. Eine Kopie bei fal bleibt bis zu ihrem Ablauf, fertige Bilder bleiben ebenfalls.

## fal als Konnektor eines KI-Anbieters

Unter **AutoNewsHost → Verbindungen → Konnektoren** lässt sich **fal.ai** hinzufügen und einer KI-Verbindung zuordnen. Er meldet sich mit dem Schlüssel der fal-Verbindung an (der ersten eingeschalteten mit Schlüssel), eine eigene Anmeldung braucht er nicht. Ohne fal-Verbindung gelten wie bisher die Anmeldung im Browser oder ein eigenes Token; eine gespeicherte Anmeldung wird nicht gelöscht.

**Der Schlüssel geht an den KI-Anbieter**, dem der Konnektor zugeordnet ist. Der Anbieter ruft fal selbst auf und bekommt nur die erlaubten Werkzeuge genannt. Bei Ollama, Gemini und OpenAI-kompatiblen Anbietern ruft ANH fal selbst auf, der Schlüssel verlässt ANH dort nur in Richtung fal.

| KI-Anbieter | Anmeldung bei fal | Bezahlte Werkzeuge |
|---|---|---|
| Ollama, OpenAI-kompatible, Gemini, OpenRouter | `Authorization: Key …` von ANH | mit Schalter |
| OpenAI | `Authorization: Key …`, als eigene Kopfzeile im Auftrag | nie |
| Claude (Anthropic) | nur `Bearer …` möglich; ob fal den Schlüssel so annimmt, ist **nicht geprüft**. Lehnt fal ab, läuft die Prüfung ohne Werkzeuge. | nie |
| OpenHands | hat seine eigenen Server und Zugänge; ANH nennt nur die erlaubten Werkzeuge | nie |

**Werkzeuge abrufen.** Der Knopf am Konnektor (gilt für jeden Konnektor, nicht nur für fal) liest die Werkzeugliste vom Server, kostenlos und ohne Modellaufruf; nach einem neuen Token und nach einer Anmeldung geschieht das von selbst. Beim ersten Abruf werden alle Werkzeuge angekreuzt (bei fal ohne die gesperrten); eine selbst eingetragene Auswahl bleibt, ein späterer Abruf ändert nichts an ihr.

**Werkzeuge.** Bei einem Konnektor, dessen Adresse zu fal gehört, geht nur hinaus, was auf der Liste der erlaubten Werkzeuge steht **und** ANH kennt:

- ohne Schalter: `search_models`, `get_model_schema`, `get_pricing`, `estimate_cost`, `search_docs`, `recommend_model`, `library_search`, `check_job`, `get_job_result`, `check_account_status`;
- zusätzlich mit dem Schalter **Paid and changing tools** (nur Administration): `library_create`, `upload_file`, `run_model`, `submit_job`;
- nie: alles andere, auch `library_update`, weil dasselbe Werkzeug Einträge löschen kann.

**Bezahlte Läufe** (`run_model`, `submit_job`) starten nur dort, wo ANH den Aufruf selbst sendet, und nur, wenn für [Bilder aus fal](#neues-bild-erzeugen) eine Tages- und eine Monatsgrenze gesetzt ist. Vor jedem Lauf zählt der **höchste Preis je Lauf** des Konnektors gegen diese Grenzen, die Tagesgrenze des Konnektors und die Gesamtgrenze. Den wirklichen Preis kennt ANH dabei nicht; er kann höher oder niedriger sein.

## Was das Plugin mit fal tut und nicht tut

- Es löscht bei fal nichts und ändert nur Einträge der Bibliothek, die es selbst angelegt hat, und Figuren, die als Person übernommen wurden, wenn der Schalter an ist. Hochgeladen werden Vorlagenbilder und eigene LoRA-Dateien, nur mit einem Auftrag, und Studiobilder für die Bibliothek, nur auf Klick. Ist der Schalter **Studios und Personen bei fal ablegen** an, gehen die Bilder der Personen und Studios, die Startbilder und die Angaben zur Stimme von selbst dorthin. Die Übernahme startet kein Modell.
- Bilder lädt der Server nur über `https` von `fal.media` und dessen Subdomains, auch nach einer Weiterleitung. Erlaubt sind JPEG, PNG und WebP bis 20 MB; geprüft wird der Inhalt, nicht der Name. Bilder über 2048 Pixel Kantenlänge werden verkleinert.
- Die Bilder werden kopiert. Verschwindet die Figur oder das Konto, bleibt im Plugin alles erhalten.
- Listen aus fal werden fünf Minuten zwischengespeichert, die der Töne nie; **Neu laden** fragt sofort neu.
- Der Schlüssel verlässt den Server nur in Richtung fal.

Welche Daten an fal gehen: [datenschutz.md](datenschutz.md).

## Für die Entwicklung: der Baustein „Bild erzeugen“

`Autonewshost\Fal\ImageMaker` erzeugt Bilder auch für andere Bereiche. Rechte prüft der Aufrufer.

| Methode | Zweck |
|---|---|
| `estimate( $request )` | Preis und gegebenenfalls der Grund, warum es nicht geht. `$request`: `model`, `format`, `templates` (Anhang-Nummern, höchstens 4), `prompt`. Statt `model` und `templates` auch `lora` (Nummer aus `Fal\Loras`) und `count` (2 bis 4 Bilder in einem Auftrag) |
| `submit( $id, $request, $price, $user, $context, $style )` | Bestellt. `$id` ist eine selbst gewählte UUID; dieselbe Nummer liefert denselben Auftrag. `$price` ist der gezeigte Preis, ein höherer wird abgelehnt. Optional: `$context` sagt, wofür das Bild ist (etwa `studio` und `scene`), `$style` ist das Ergebnis von `Style\Prompt::snapshot()` und wird am Bild gespeichert |
| `poll( $id )` | Stand: `state`, `open`, `usd`, `error`, `again`, `image`, `images` (alle Bilder des Auftrags) |
| `store( $id )` | Holt das Ergebnis eines fehlgeschlagenen Auftrags kostenlos noch einmal |
| `stored( $id )` | Das fertige Bild eines Auftrags, auch wenn der Auftrag selbst schon aufgeräumt ist |
| `stored_all( $id )` | Alle fertigen Bilder eines Auftrags |
| `of_context( $key, $value )` | Aufträge mit diesem Kontext, auch fertige. `current()` lässt Aufträge mit Kontext weg |

Im Redaktionssystem gibt es dazu das Bedienfeld `anhRedaktion.PictureMaker` (`assets/redaktion/fal.js`, Eigenschaften im Kopf der Datei). Skript und REST-Routen unter `/fal` gibt es nur für die Administration; ein Bereich für andere Rollen braucht eigene Routen.
