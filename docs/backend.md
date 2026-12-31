# Backend: die Seite „AutoNewsHost“

Im WordPress-Backend gibt es einen Menüpunkt, **AutoNewsHost**, mit vier Reitern: **Verbindungen**, **Lauf**, **Website** und **Wartung**. Dort steht nur, was die ganze Website betrifft. Alles, was eine Redaktion täglich braucht, steht im [Redaktionssystem](rest.md) unter `/redaktion/`.

Jeder Reiter zeigt nur die Abschnitte, für die man das Recht hat; ohne ein passendes Recht erscheint der Menüpunkt nicht. Ist Cross-Source Fact Check noch aktiv, fehlen die Abschnitte des Nachrichtenteils.

Adressen: `admin.php?page=autonewshost&tab=<Reiter>&section=<Abschnitt>`. Im Code baut sie nur `Autonewshost\Admin\Backend::url()`, Adressen ins Redaktionssystem nur `Autonewshost\Redaktion\Address::url()`.

## Abschnitte

| Reiter (`tab`) | Abschnitte (`section`) | Recht |
|---|---|---|
| Verbindungen (`connections`) | Übersicht, KI-Anbieter mit Schlüssel, Modellen, Grenzen und OpenHands („Initialisieren“) (`ai`), Bilddienste, Bildersuche, Nachrichtensuche, Seitentext, Anzeige-Instanzen, Telegram und Social Media, Avatar-Dienst, Konnektoren, Währung | `manage_options` |
| | Verbrauch und Kosten je Verbindung (`costs`), Kosten je Modell (`models`), Laufzeiten und Fehler samt Fehlertexten der KI-Werkzeuge (`runs`), Qualität der KI-Prüfung (`quality`) | `manage_options` |
| | Avatar-Dienst: Nutzung und Grenze (`avatar-service`) | `anh_manage_settings` |
| Lauf (`run`) | Ablauf (`run`), Läufe mit „Jetzt abrufen“ (`runs`), Gruppierung und Prüfung (`check`) | `manage_options` |
| | Takt für Sendungen mit Prüfung und Cron-Adresse (`trigger`) | `anh_manage_schedule` |
| Website (`website`) | Beiträge, Ressorts, Rechte und Seiten, Bilder, Schwerpunkte, Filter, Eilmeldung, So funktioniert es | `manage_options` |
| | Senderstil (`style`), Vom Webauftritt übernehmen (`webauftritt`) | `manage_options` |
| | Feeds und Archiv (`feeds`), Social-Kanäle (`social`) | `anh_manage_distribution` |
| | Telegram (`telegram`) | `anh_manage_settings` |
| Wartung (`maintenance`) | Daten und Sicherung (`data`) | `anh_manage_settings` |
| | Reparatur (`repair`), Testmodus (`reset`), Deinstallation (`uninstall`) | `manage_options` |
| | Migration (`migration`) | `manage_options` |

## Senderstil

*Website › Senderstil* beschreibt, wie Bilder und Videos des Senders aussehen: Name, zwei bis fünf Farben, Schriften (nur Namen), Logo, bis zu vier Referenzbilder, Bildsprache, Grundregeln und Verbote. Alle Felder sind freiwillig, und nach einem Update ist nichts eingestellt. Der Stil ändert nur das Aussehen; geprüfte Inhalte, Bewertungen und die KI-Kennzeichnung bleiben davon unberührt.

- **Entwurf und Versionen:** „Entwurf speichern“ ändert noch keinen Prompt. „Übernehmen“ prüft die Angaben und legt eine neue Version an, die ab dann gilt. Eine Version ändert sich nie. Wer zu einer früheren zurückgeht, bekommt eine neue Version mit deren Inhalt. Alles leeren und übernehmen schaltet den Stil ab.
- **Aufbewahrung:** Es bleiben die letzten 20 Versionen und darüber hinaus alle, mit denen eine Folge oder ein Bild entstanden ist.
- **Prompt:** Er entsteht aus Sender, Redaktion (Beschreibung), Sendung (Titel), Studio (Farben), Person (Aussehen) und Folge. Sagen mehrere Ebenen etwas zu Umgebung, Kleidung, Licht, Farben, Stimmung oder Bildausschnitt, gilt die speziellere. Die Verbote des Senders stehen immer im Prompt. Die Farben eines Studios zählen erst, wenn sie von denen des Standardstudios abweichen.
- **Was nicht hineinkommt:** alles, was nicht in der festen Liste steht, also etwa Biografien, Namen von Personen, Zugangsdaten und das Logo. Auch die Referenzbilder kommen nicht in den Prompt; sie gehen als Vorlagen an den Bilddienst.
- **Referenzbilder:** bis zu vier Bilder aus der Mediathek, die den Stil zeigen, nicht den Inhalt. Sie gehören zur Version wie die anderen Felder. Bildaufträge (Szene eines Studios, Startbild, Bild einer Person, neues Bild im Bereich fal) schicken sie mit, wenn das Modell Vorlagen annimmt; Vorlagen aus Person und Studio haben Vorrang, wenn die Höchstzahl erreicht ist. Die KI-Bilder zu Meldungen bekommen sie nicht. Ein Bild, das inzwischen in der Mediathek gelöscht wurde, wird übergangen, damit kein Auftrag daran scheitert. Das Formular weist darauf hin, dass nur Bilder mit eigenen Rechten verwendet werden dürfen, weil sie an den gewählten Dienst gehen.
- **Vorschau:** Redaktion, Sendung und Person wählen; der Prompt erscheint mit der Herkunft jedes Teils. Dabei geht nichts nach außen.

Im Code: `Autonewshost\Style\Layers::of()` liest die Ebenen, `Prompt::compose()` setzt sie zusammen, `Prompt::snapshot()` liefert Text, Herkunft und Version zum Speichern am Ergebnis. Wer einen Schnappschuss speichert, meldet das mit `Store::keep()`, damit die Version erhalten bleibt. Neue Felder kommen nur über die Liste in `Prompt::FIELDS` in einen Prompt; die Referenzbilder stehen deshalb nicht dort, sondern in `Store::pictures()`. Das Feld `images` ist eine Liste von Anhängen und zählt zur Version; die Sicherung lässt es weg, weil Kennungen auf einer anderen Website nichts bedeuten.

## Vom Webauftritt übernehmen

*Website › Vom Webauftritt übernehmen* liest eine eigene Website und schlägt daraus Angaben für eine Redaktion oder für den Senderstil vor. Gespeichert wird erst, was angekreuzt und bestätigt ist.

1. **Adresse und Ziel wählen.** Ziel ist eine Redaktion (voreingestellt) oder **Ganzer Sender (Senderstil)**. Geladen werden die Startseite, bis zu drei Seiten über den Betreiber („Über uns“, nicht „Team“), bis zu drei Stylesheets, Logo und Vorschaubild. Nur öffentliche Adressen, jede Weiterleitung wird neu geprüft, `robots.txt` gilt, ohne Anmeldung, Cookies und Skripte, zusammen höchstens etwa eine Minute. Dabei wird keine KI gefragt.
2. **Vorschläge ansehen.** Die Liste zeigt nur die Felder des Ziels. Das Ziel lässt sich ohne neues Lesen umstellen.

   | Ziel | ohne KI | auf eigenen Klick mit KI | an die KI geht |
   |---|---|---|---|
   | Redaktion | Name, Beschreibung, Sprache | Ton, Zielgruppe, Region, Themen zuerst | Titel und Texte der gelesenen Seiten |
   | Ganzer Sender | Farben, Namen der Schriften, Logo, Vorschaubild | Bildsprache | Bilder der Startseite |

   Vor dem Klick stehen Dienst, Daten und erwartete Kosten. Für den ganzen Sender gilt die allgemeine KI-Verbindung, nicht die einer einzelnen Redaktion. Jeder Vorschlag zeigt den bisherigen Wert, Fundstelle und Datum und lässt sich ändern. Was sich nicht erkennen lässt, bleibt „unbekannt“.
3. **Übernehmen.** Bei einer Redaktion ändert sich nur diese Redaktion. Beim ganzen Sender kommen Farben, Schriften, Logo und Bildsprache in den **Entwurf** des Senderstils; auf Wunsch werden die ersten beiden Farben sofort das Farbschema der Website (Schema *Eigene Farben*). Ein Feld des anderen Ziels nimmt auch der Server nicht an. Ist eine Angabe ungültig, wird nichts gespeichert.

- **Logo und Vorschaubild** werden erst nach der Bestätigung der Rechte übernommen, neu geladen und wie Studiobilder geprüft (kein SVG). Das Vorschaubild landet nur in der Mediathek. Die Herkunft steht am Bild (Meta `_anh_webauftritt`). Schriftdateien werden nie geladen.
- **Bilder an die KI** gehen nur an Verbindungen von Anthropic und OpenAI, höchstens drei, verkleinert. Bei anderen Verbindungen bleibt die Bildsprache unbekannt.
- **Vorbehalt:** Texte von Seiten mit `tdm-reservation` gehen nicht an die KI.
- **Fremde Texte sind Daten:** Die Aufgabe an die KI ist fest, die Antwort hat eine feste Form mit Höchstlängen und läuft durch dieselben Prüfungen wie eine Eingabe von Hand.
- **Aufbewahrung:** Vorschläge gelten für den angemeldeten Benutzer und verfallen nach einem Tag.

Im Code: `Autonewshost\Webauftritt\Module::last()` sagt, ob und wann zuletzt etwas übernommen wurde (`time`, `url`, `newsroom`, `fields`; `newsroom` ist 0 für den ganzen Sender), sonst `null`. Verweis auf die Seite: `Backend::url( Backend::WEBSITE, Module::SECTION )`.

## KI-Anbieter verbinden

Unter **Verbindungen › KI-Anbieter** gibt es je Anbieter eine eigene Art von Verbindung. Was welcher Anbieter kostet und kann, steht im Vergleich [ki-anbieter.md](ki-anbieter.md).

Am einfachsten geht es über den Schritt **KI-Verbindung** der Einrichtung: Je Anbieter gibt es eine Karte mit Stand, Kosten und dem, was man vorher braucht, und hinter **Schlüssel holen** eine Anleitung in fünf Schritten. Sie öffnet hier genau die passende Verbindung und legt sie an, falls es sie nicht gibt; ein Hinweis oben führt zurück. Der Schlüssel wird nur hier eingetragen.

- **Beim Speichern** prüft ANH den Schlüssel von selbst und schreibt das Ergebnis in einem Satz an die Verbindung. Hat die Verbindung in Verwendung nie einen Schlüssel bekommen, tritt die neue an ihre Stelle, sobald deren Schlüssel angenommen ist. Sonst bleibt die Auswahl, wie sie ist.
- **Neue Verbindungen** zu OpenHands, Claude, OpenAI, Gemini und OpenRouter sind vorausgefüllt: Modelle und ein Tageslimit von 200 Aufrufen stehen schon da, es fehlt nur der Schlüssel. Limit und Modelle lassen sich ändern. Vorhandene Verbindungen bleiben unverändert.
- **OpenHands** beginnt mit einem Modell, das derzeit kostenlos ist; der Anbieter kann das jederzeit ändern. Ist der Schlüssel angenommen und gibt es noch keine Sitzung, bereitet ANH sie von selbst vor und zeigt den Fortschritt in drei Schritten. Neu laden oder doppelt klicken startet keine zweite. Bricht der Start ab, geht es mit **Noch einmal versuchen** weiter. **Neu aufbauen** braucht weiter die Bestätigung. Ein eigener Server, Werkzeuge und Wartezeiten stehen unter **Erweitert**.
- **Modell weg oder kostenpflichtig:** Meldet OpenHands, dass es das Modell nicht mehr gibt oder dass Guthaben fehlt, steht das an der Verbindung und auf der Karte, mit der Bitte, ein anderes zu wählen. ANH wechselt das Modell nie von selbst.
- **Google Gemini:** Für Websites mit Besuchern in der EU ist die bezahlte Stufe gedacht. ANH spricht Gemini über Googles OpenAI-kompatible Schnittstelle an; Google nennt sie Beta.
- **Bei OpenRouter anmelden** ist dort der Hauptknopf und ersetzt das Einfügen eines Schlüssels: anmelden, zustimmen, zurück in ANH. OpenRouter legt dabei einen Schlüssel an, den ANH verschlüsselt an der Verbindung speichert und nie anzeigt. Die Anmeldung gilt nur für die Person, die sie begonnen hat, zehn Minuten lang und einmal; bricht sie ab, bleibt alles, wie es war. Sie braucht eine Website mit `https`. Ein früherer Schlüssel bleibt bei OpenRouter bestehen, bis er dort gelöscht wird.
- **OpenRouter ist ein Vermittler:** Die Texte gehen an OpenRouter und von dort an den Anbieter des gewählten Modells.
- **Vorhandene Verbindungen** der Art „OpenAI-compatible“ bleiben unverändert, auch wenn sie auf Gemini oder OpenRouter zeigen.

**Schlüssel und Rechte prüfen** sagt bei OpenHands, Claude, OpenAI, Gemini und OpenRouter in einem Satz, was nicht stimmt. Die Prüfung liest nur und kostet nichts:

| Grund (`code`) | Bedeutung |
|---|---|
| `ok` | Schlüssel und Modelle passen |
| `no_key` | Es ist kein Schlüssel eingetragen |
| `wrong_kind` | Falsche Art von Schlüssel, etwa von einem anderen Anbieter, aus einem Abo oder zur Verwaltung des Kontos. Ein erkennbar fremder Schlüssel wird nicht verschickt |
| `rejected` | Der Anbieter lehnt den Schlüssel ab |
| `no_credit` | Kein Guthaben oder Ausgabengrenze des Schlüssels erreicht |
| `no_model` | Ein eingestelltes Modell ist nicht verfügbar |
| `unreachable` | Der Anbieter ist nicht erreichbar oder überlastet |

Ob Guthaben da ist, zeigen Claude, OpenAI und Gemini ohne bezahlten Aufruf meist nicht. Der Satz sagt das dann dazu.

Im Code: `Newsdesk\AI\Base::verify()` liefert `ok`, `code` und `text`, die Gründe stehen in `Newsdesk\AI\KeyCheck`. `Newsdesk\AI\Verdict` führt die Prüfung beim Speichern aus und merkt sich das Ergebnis, `Newsdesk\AI\OpenHandsStart` den Stand des ersten Starts. Die Karten baut `Redaktion\ProviderCards` aus `data/ki-anbieter.json`.

## Verbindungen je Redaktion

Für Telegram, Mastodon, Bluesky und YouTube sind mehrere Verbindungen möglich, also mehrere Bots oder Konten. Jede hat einen Namen und das Feld **Gilt für**: alle Redaktionen oder ausgewählte. Eintragen und zuteilen darf nur die Administration (`manage_options`). Bei der Verbindung für alle steht, welche Redaktionen eine eigene haben. KI-Verbindungen lassen sich zum Schreiben zuteilen, siehe unten. Alle anderen Dienste, auch OpenHands und der Avatar-Dienst, haben weiter eine Verbindung für die ganze Website.

Für Telegram gilt:

- **Welcher Bot sendet:** der einer Redaktion zugeteilte, sonst der für alle, sonst keiner. Je Redaktion gilt höchstens ein Bot; eine zweite Zuteilung wird abgelehnt.
- **Kein Ausweichen:** Ist der eigene Bot ausgeschaltet oder ohne Token, wird nicht über den gemeinsamen gesendet. Die Folge zeigt den Grund unter „Verteilung“ und geht hinaus, sobald der Bot wieder läuft, spätestens 24 Stunden nach der Freigabe.
- **Welcher Chat:** der Chat der Sendung, sonst der Standard-Chat der Redaktion (Redaktionssystem, *Redaktion › Profil*), sonst der Standard-Chat für alle (*Website › Telegram*). Der letzte gilt nur zusammen mit dem Bot für alle. **Telegram testen** neben jedem dieser Felder schickt über den geltenden Bot eine Testnachricht; das Recht ist dasselbe wie zum Speichern.
- **Löschen und Zurücknehmen** übernimmt immer der Bot, der gesendet hat, auch nach einer geänderten Zuteilung. „Erneut senden“ nimmt ebenfalls den Bot des ersten Versuchs, solange er für die Redaktion gelten darf. Vor dem Entfernen einer Verbindung steht dort, wie viele Beiträge sich danach nicht mehr löschen lassen.
- **Gelöschte Redaktion:** Ihre Zuteilung und ihr Chat verschwinden. Eine Verbindung ohne Redaktion gilt für keine, nicht für alle.

Für die sozialen Kanäle gelten dieselben Regeln für Zuteilung, Löschen und Erneut senden. Ein/Aus und Freigabestufe je Redaktion stehen im Redaktionssystem unter `#/kanaele`; **Website › Social-Kanäle** zeigt je Kanal, welche Redaktion welches Konto nutzt. Einzelheiten: [social-kanaele.md](social-kanaele.md).

### Eigene KI zum Schreiben

Eine Redaktion kann ihre Texte über eine eigene KI-Verbindung schreiben, mit eigenem Schlüssel, eigenem Tageslimit und eigener Abrechnung beim Anbieter. Geprüft wird weiter gemeinsam für alle.

- **Einrichten:** Verbindungen › KI, Verbindung hinzufügen, Schlüssel und Limit eintragen, bei „Gilt für“ *Nur zum Schreiben, für diese Redaktionen* wählen. Je Redaktion gilt höchstens eine KI, gleich welcher Anbieter; eine zweite Zuteilung wird abgelehnt.
- **Was sie schreibt:** die gesprochenen Texte der Sendungen sowie Entwürfe und Vorschau der Schreibhilfe und die Vorschläge aus einem Webauftritt (Zwecke in `Ai\Request::WRITING`). Prüfen, Gruppieren, Übersetzen, Einordnen und die zweite Prüfung vor der Freigabe laufen nie über sie, auch nicht als Reserve. Ein unbekannter Zweck zählt nicht als Schreiben.
- **Kein Ausweichen:** Ist die eigene Verbindung ausgeschaltet, gestört oder am Limit, wartet die Folge, und die Schreibhilfe nennt den Grund. Es wird nichts über die gemeinsame Verbindung geschrieben.
- **Die Verbindung in Verwendung** prüft für alle und kann deshalb keiner einzelnen Redaktion gehören. Zuerst eine andere in Verwendung nehmen. Mehrere KI-Verbindungen für alle bleiben möglich.
- **Kosten:** Tageslimit und Verbrauch zählen je Verbindung. Die Auswertung rechnet die Kosten der Redaktion zu, auch die der Schreibhilfe, die zu keiner Sendung gehören. Das Limit der Sendung gilt zusätzlich.
- **Im Redaktionssystem** sieht die Redaktion nur Namen und Zustand ihrer eigenen Verbindung.
- **Entfernen:** Ohne die Verbindung schreibt die Redaktion wieder über die gemeinsame. Nach dem Löschen einer Redaktion gilt deren Verbindung für keine.
- **Update:** Alle vorhandenen KI-Verbindungen gelten für alle Redaktionen. Solange Cross-Source Fact Check aktiv ist, schreibt alles über dessen Verbindungen.

## Alte Einstellung, neuer Ort

Bis Version 1.0 hatte jedes Thema eine eigene Seite. Kein gespeicherter Wert ändert sich; es ziehen nur die Felder um.

### Ins Backend

| Alte Seite | Einstellung | Neuer Ort |
|---|---|---|
| Einstellungen › Ablauf | Abstand der Läufe, Lauf durch Seitenaufrufe, Feeds und Artikelseiten je Lauf, Vorrang für Ereignisse mit mehreren Medien, Löschen alter Meldungen, externer Cron | Lauf › Ablauf |
| Einstellungen › Läufe | Länge der Historie, letzte Läufe | Lauf › Läufe |
| Ereignisse | „Jetzt abrufen“, Hinweis auf erreichte Prüfgrenze | Lauf › Läufe |
| Einstellungen › Gruppierung & Prüfung | Mindestzahl Medien, KI bei Grenzfällen, Sprachen zusammenführen, Zeitfenster, Grenzen je Lauf und Tag, gleiche Herkunft, Ähnlichkeitswerte | Lauf › Gruppierung & Prüfung |
| Zeitpläne | letzter Takt, Cron-Adresse, neuer Schlüssel | Lauf › Takt für Sendungen |
| Einstellungen › Beiträge | Veröffentlichung, Titellänge, Grenzen der Startseite, verwandte Meldungen, Stichwort-Aliase, Sprache, Länge, Darstellungsform, Autor, ClaimReview, Karten der Startseite | Website › Beiträge |
| Einstellungen › Ressorts | Ressorts, Mutterkategorie, Kategorie für Eilmeldungen, Ebenen, Unterrubriken, Standardnamen | Website › Ressorts |
| Einstellungen › Rechte & Seiten | Gruppen, Rechte und Standardseiten je Ressort | Website › Rechte & Seiten |
| Einstellungen › Bilder | Beitragsbild, Reihenfolge, Wikimedia, Personenregel, Standardbild | Website › Bilder |
| Einstellungen › Schwerpunkte | Zahl der Menüeinträge, kleine Bilder | Website › Schwerpunkte |
| Einstellungen › Filter | Regeln für alle Quellen | Website › Filter |
| Ordner | Regeln und gemeinsame Werte je Ordner | unverändert, Link unter Website › Filter |
| Einstellungen › Eilmeldung | Erkennung, Region, Ticker, Grenzen, Wortlisten | Website › Eilmeldung |
| So funktioniert es | Abschnitte und Text der öffentlichen Seite | Website › So funktioniert es |
| Feeds und Archiv | Feed-Adressen, Aufbewahrungstage, „Archivseite anlegen“ | Website › Feeds und Archiv |
| Telegram | Standard-Chat für alle Redaktionen, Löschfrist | Website › Telegram |
| Social-Kanäle | Kanal ein/aus und Freigabestufe für alle Redaktionen, Verbindung testen | Website › Social-Kanäle |
| Verbindungen | alle Abschnitte | Verbindungen |
| Kosten (Verbindungen) | Abrufe und Kosten je Verbindung | Verbindungen › Verbrauch und Kosten |
| Quellenauswertung | KI-Kosten je Modell, Laufzeiten und Fehler, Qualität der KI-Prüfung | Verbindungen › gleichnamige Abschnitte |
| Avatare | Grenze, Preis, Bestätigung | Verbindungen › Avatar-Dienst: Nutzung und Grenze |
| Wartung | Aufbewahrung, Export, Import | Wartung › Daten und Sicherung |
| Einstellungen › Reparatur | alle Reparaturen mit Vorschau | Wartung › Reparatur |
| Migration | Übernahme von Factchecker, Import der Python-Konfiguration | Wartung › Migration |
| Zurücksetzen und Schalter „Testmodus“ | Zurücksetzen eines Testsystems | Wartung › Testmodus |
| Ereignisse | Fehlertext gescheiterter Werkzeuge der KI | Verbindungen › Laufzeiten und Fehler; Administratoren führt ein Link an der Meldung (Prüfdetails) dorthin |
| Einstellungen (Plugin) | Daten beim Deinstallieren entfernen | Wartung › Deinstallation |

### Ins Redaktionssystem

| Alte Seite | Funktion | Neuer Ort |
|---|---|---|
| Ereignisse | Liste, Prüfdetails, Freigabe, neu prüfen, Bild, Zusammenlegen | Meldungen |
| Einstellungen › Schwerpunkte | „KI schlägt neue Schwerpunkte vor“ (jetzt je Redaktion), „automatische Beschreibungen“ (für alle Redaktionen gemeinsam) | Meldungen › Schwerpunkte › KI |
| Schwerpunkte | anlegen, Regeln, Bild, Zuordnung mit KI, Vorschläge | Meldungen › Schwerpunkte |
| Quellen, Import und Export | anlegen, Listen, Web-Quellen, Redaktion wechseln | Redaktion › Quellen |
| Redaktionen, Sprecher und Personen | Profil, virtuelle Mitarbeiter, Personen und Rollen, Freigaberegeln | Redaktion › Profil und Team |
| Sendungen, Zeitpläne, Studios, Reels, Folgen | Vorlage, Zeiten, Studio, Freigabe, Kurzvideos, Telegram-Chat und „Erneut senden“, Verteilprotokoll | Sendungen |
| Kosten und Betrieb, Statistik | Kosten, Grenzen je Sendung, Betrieb, Folgen, CSV | Auswertung › Übersicht |
| Quellenauswertung | Quellen (einzeln oder je Domain; Filter nach Ressort, Ordner, Land, Sprache und Art), Eilmeldungen, Bestätigung, Abdeckung, Verteilung, Bewertungen, Bilder, Zuverlässigkeit | Auswertung |

### Entfallen

- Der Filter `anh_admin_pages`. Eigene Erweiterungen melden ihre Seiten mit `add_submenu_page()` an.

## Alte Adressen

Lesezeichen und Links in alten E-Mails führen weiter ans Ziel (`Autonewshost\Admin\OldAddresses`): alle früheren `page=`-Adressen samt Reiter, Quelle, Folge oder Sendung sowie die WordPress-Listen der Quellen und Schwerpunkte. Der Menüpunkt *Folgen* entfällt; die WordPress-Liste der Folgen (`edit.php?post_type=anh_episode`) bleibt über ihre Adresse erreichbar.
