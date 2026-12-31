# Datenschutz: welche Daten wohin gehen

Technische Beschreibung und Hinweise für Betreiber, Stand Version 1.5. **Keine Rechtsberatung.** Impressum, Datenschutzerklärung und Verträge zur Auftragsverarbeitung sind Sache des Betreibers; lassen Sie sie prüfen. Solange noch Factchecker aktiv ist, sammelt und prüft dieses Plugin die Meldungen; dann gelten für diesen Teil dessen Verbindungen und Dokumentation.

Einen Textvorschlag für die Datenschutzerklärung (englisch, mit Platzhaltern in eckigen Klammern) zeigt WordPress unter **Einstellungen → Datenschutz → Leitfaden** im Abschnitt *Autonewshost*. Veröffentlicht wird davon nichts von selbst.

## Externe Dienste

| Dienst | Wann | Was übertragen wird |
|---|---|---|
| **Websites der Quellen**, die der Betreiber einträgt | Abruf der Feeds, der `robots.txt`, der Artikelseiten für Volltext und Bild; auch der Seiten, die eine Websuche findet | Abrufe mit der IP-Adresse des Servers und der Kennung „Autonewshost“; Zugangsdaten nur, wenn sie in der Feed-Adresse stehen |
| **KI-Verbindung** unter *AutoNewsHost → Verbindungen* (OpenAI, Anthropic, Google Gemini, OpenRouter, ein OpenAI-kompatibler Dienst, Ollama auf eigenem Server oder OpenHands) | Meldungen gruppieren, prüfen, einordnen und zusammenfassen; Schwerpunkte; Sprechtext schreiben; zweite virtuelle Prüfung | Schlüssel; Titel und Texte der gesammelten Meldungen, Namen der Medien; Titel, Zusammenfassung und Aussagen samt Bewertung; bei der zweiten Prüfung der Sprechtext. **OpenRouter gibt das alles an den Anbieter des gewählten Modells weiter**, es bekommt also ein Unternehmen mehr |
| **Einrichten einer KI-Verbindung** (OpenAI, Anthropic, Google Gemini, OpenRouter, OpenHands), beim selben Anbieter | Speichern der Verbindung; Anmeldung bei OpenRouter; Vorbereiten von OpenHands | Beim Speichern geht der Schlüssel an den Anbieter, damit er geprüft wird, ohne Meldungen. Bei der **Anmeldung bei OpenRouter** öffnet der Browser dessen Seite und übergibt die Rücksprungadresse dieser Website. **OpenHands** legt nach dem Speichern von selbst eine Sitzung an; auch dabei gehen keine Meldungen hinaus |
| **Websuche und Daten:** Tavily, Yep, Apify, eigene Konnektoren (MCP), nur mit eingerichteter Verbindung | Weitere Berichte und Belege zu einer Meldung oder Quelle suchen | Schlüssel; Adressen von Artikel- und Startseiten; bei Quellen vom Typ Nachrichtensuche deren Suchbegriffe, Sprache, Land und Domains; bei Konnektoren die Suchbegriffe, die der KI-Dienst bildet; bei der *Testsuche* von Yep nur das feste Suchwort „news“. Bei der **Gegenrecherche** (eigene Verbindung für die Suche und für Artikeltexte, je Redaktion einschaltbar) dazu Wörter der Schlagzeile, Namen und Zahlen der Meldung und, wenn die Redaktion es einschaltet, auch Entwürfe |
| **Bilderzeugung** über OpenAI, einen kompatiblen Dienst oder fal.ai, nur mit eingerichteter Verbindung | Beitrag ohne passendes Bild | Schlüssel; Bildbeschreibung, gebildet aus Schlagzeile und Ressort |
| **fal.ai: Figuren, Sammlungen und neue Bilder** (api.fal.ai, queue.fal.run, fal.media), nur auf Klick einer Administration und mit derselben fal-Verbindung, siehe [fal.md](fal.md) | Ansehen und Übernehmen von Figuren und Bildern; Preis abfragen; neues Bild erzeugen | Schlüssel; beim Ansehen nur Abrufe, wobei der Browser die Vorschaubilder direkt von fal.media lädt (IP-Adresse der ansehenden Person); für den Preis nur Modell, Format und Zahl der Vorlagen; für ein neues Bild die eingegebene Beschreibung und die ausgewählten Vorlagenbilder |
| **fal.ai: Studioszenen, Startbilder und Bilder von Moderationsfiguren** (queue.fal.run, fal.media), nur auf Klick und mit derselben fal-Verbindung. Bestellen darf auch die Redaktion, wenn sie das Studio, die Sendungen bzw. das Personal verwalten darf | Szene eines Studios, Startbild einer Sendung oder Bild einer erfundenen Person erzeugen; Preis abfragen | Schlüssel; der gewählte Darstellungsstil, bei einem eigenen Stil der selbst geschriebene Text; **Szene:** Senderstil, Umgebung und Stil des Studios, Blickwinkel und auf Wunsch ein vorhandenes Studiobild als Vorlage; **Startbild:** Senderstil, Beschreibung von Person, Studio und Szene, dazu das Bild der Person und das Studiobild; **Bild einer Person:** Senderstil und die Beschreibung aus dem Assistenten (etwa Alter, Haare, Kleidung), bei neuer Kleidung oder einem Porträt das gewählte Bild. Wird ein **vorhandenes Bild** als Startbild oder Studiobild genommen, geht es als Vorlage an fal; wird eine **Haltung aus einem Bild** übernommen, geht dieses Bild als zusätzliche Vorlage mit, und fal bekommt die Anweisung, nur die Körperhaltung zu übernehmen (Gesicht, Kleidung und Raum werden nicht übernommen) |
| **fal.ai: LoRA einer Moderationsfigur** (rest.fal.ai, fal.media), nur wenn eine importiert ist | mit dem ersten Bildauftrag | eine eigene Datei wird hochgeladen, fal soll sie nach 3 Stunden löschen; bei Hugging Face oder einer Adresse bekommt fal **nur die Adresse** und lädt selbst. Zur Prüfung ruft das Plugin den Kopf der Datei dort auch selbst ab (IP-Adresse des Servers) |
| **fal.ai: Bibliothek des Kontos** (mcp.fal.ai, rest.fal.ai, fal.media), auf Klick, siehe [fal.md](fal.md#studio-in-der-fal-bibliothek) | Umgebung und Szenen eines Studios als Einträge anlegen oder aktualisieren | Schlüssel; Bild, Name und Beschreibung der Szene, eine zufällige Markierung. Das Bild wird **ohne Ablaufdatum** hochgeladen: Es bleibt bei fal, bis es dort jemand löscht, und **jeder, der die Adresse kennt, kann es öffnen**. Das Plugin löscht bei fal nichts |
| **fal.ai: dauerhafte Ablage** (api.fal.ai, mcp.fal.ai, rest.fal.ai, fal.media), nur mit dem Schalter *Studios und Personen bei fal ablegen* in der fal-Verbindung; er ist zunächst aus | ohne weiteren Klick beim Einschalten, nach jeder Änderung und beim täglichen Abgleich | Schlüssel; Namen, Aussehen und Bilder der Personen; Namen, Beschreibungen und Bilder der Studios und Szenen; Startbilder; Stimme der Moderationsfiguren beim Avatar-Dienst; Namen der Redaktionen und Sendungen. Einzelheiten unter [Dauerhafte Ablage bei fal](#dauerhafte-ablage-bei-fal) |
| **fal.ai: Stimme aus fal wählen** (api.fal.ai, fal.media), nur auf Klick einer Administration | Stimme einer Moderationsfigur aussuchen | Schlüssel; nur Abrufe. Angezeigt werden die Töne, die das fal-Konto in den letzten 90 Tagen bestellt hat, samt ihrem Text; gespeichert wird davon nichts. Beim Anhören lädt der Browser den Ton direkt von fal (IP-Adresse der Person) |
| **Eigener Webauftritt** (die eingegebene Adresse und die Domains ihrer Stylesheets und Bilder), nur auf Klick einer Administration, siehe [backend.md](backend.md#vom-webauftritt-übernehmen) | Vorschläge für Stil und Redaktion | nur Abrufe, ohne Anmeldung und Cookies; in der Kennung der Name des Plugins |
| **KI-Verbindung für Vorschläge aus dem Webauftritt**, nur auf eigenen Klick | Ton, Zielgruppe, Region, Themen und Bildsprache beschreiben | Schlüssel; Texte der gelesenen Seiten; bei Anthropic und OpenAI dazu das Vorschaubild und bis zu zwei weitere Bilder, verkleinert. Darauf können Personen zu sehen sein |
| **Wikimedia Commons und Wikidata** | Bildsuche, soweit unter *Lauf* eingeschaltet | Suchbegriffe (nur Ort und Einrichtung); in der Kennung die Adresse der Website und die Kontaktadresse für Bilder, **ohne Angabe die E-Mail-Adresse der Administration** |
| **Anzeige-Instanzen** (andere eigene WordPress-Seiten), nur wenn eingerichtet | Übertragen der Beiträge | Beiträge mit Bild, Quellen und Bewertung; Anmeldung der Verbindung |
| **OpenHands** (app.all-hands.dev oder eigener Server) | Erzeugung mit dem Weg *openhands* | Auftragstext, die Render-Skripte und `job.json`: Sprechtext, Titel der Sendung, Sprache, Name (und Stimmkennung-Feld, leer) der Moderation, gewählte Figur bzw. Bild der Moderation mit Mundposition, Quellenliste (Titel, Herausgeber, Adresse), Kennzeichnung, interne Nummern. **Enthält die Folge ein eigenes Video,** dazu der gewählte Ausschnitt (ohne FFmpeg auf diesem Server die ganze Datei) mit Untertiteln und Quellenangabe. Keine Schlüssel. OpenHands nutzt dafür sein eingestelltes Sprachmodell. Steht *Für Videos verwenden* an der Verbindung auf *Aus*, gehen keine Folgen dorthin |
| **Externer Avatar-Dienst** (ab Werk aus; nur mit Schlüssel, Grenze, Preis und Bestätigung), Treiber einer Erweiterung, siehe [avatare.md](avatare.md) | Erzeugung von Video | Schlüssel des Kontos, gesamter Sprechtext, Sprache, Sendungstitel, Name und Stimmkennung der virtuellen Moderation, ggf. deren Bild, Kennzeichnung |
| **Avatar-Dienst fal.ai** (queue.fal.run, rest.fal.ai, api.fal.ai, fal.media), unter denselben Voraussetzungen | Erzeugung von Video; auch der Sprache, wenn Piper auf dem eigenen Server fehlt oder scheitert oder an der Person *Diese Stimme verwenden, auch wenn der Server selbst sprechen kann* eingeschaltet ist; *Prüfen* der Verbindung | Beim Prüfen nur Schlüssel und Name des Modells, sonst: Schlüssel; Tondatei mit dem gesamten Sprechtext, Bild der Moderation, Beschreibung der Bewegung mit der Sprache; für die Sprachausgabe und beim Modell MiniMax H3 Max auch der Sprechtext selbst; gewählte Stimme, Tempo, Tonlage und Stimmung. fal gibt die Daten an den Anbieter des Modells weiter (HeyGen, Kling oder MiniMax). **Hochgeladene und erzeugte Dateien kann jeder öffnen, der ihre Adresse kennt;** für Bild und Ton verlangt das Plugin die Löschung nach einem Tag (Ausnahme: Bilder bei eingeschalteter [Ablage](#dauerhafte-ablage-bei-fal)), für die erzeugten Dateien gilt die Einstellung des fal-Kontos |
| **Telegram** (api.telegram.org, Bot API), nur für Sendungen mit dem Kanal *Telegram* und mit hinterlegtem Token und Chat | Versand einer freigegebenen Folge; Löschen einer Nachricht; auf Klick eine Testnachricht (Name der Website oder Redaktion); auf Klick die Suche nach den Kanälen des Bots | Bot-Token; bei der Suche sonst nichts: Das Plugin liest die offenen Ereignisse des Bots aus den letzten 24 Stunden, darunter auch Beiträge und Nachrichten, und behält davon nur Nummer, Name und Art der Kanäle und Gruppen. Beim Versand Chat-Kennung, Mediendatei (ist sie zu groß zum Hochladen: ein Link), Sendungstitel mit Uhrzeit, Schlagzeilen, Namen der Medien, Link zur Folge, KI-Kennzeichnung |
| **Mastodon** (oder kompatibler Server, Adresse vom Betreiber), nur für Sendungen mit *Social Media* und mit eingeschaltetem Kanal | Verbindungstest; Veröffentlichen und Löschen eines Beitrags | Zugriffstoken, Beitragstext (Sendungstitel mit Uhrzeit, Schlagzeilen, Hashtags, KI-Kennzeichnung), Link zur Folge, Sichtbarkeit, Sprache |
| **Bluesky** (Server vom Betreiber, meist bsky.social; Videos über video.bsky.app), unter denselben Voraussetzungen | Verbindungstest; Veröffentlichen und Löschen eines Beitrags | Handle und App-Passwort (nur an den eigenen Server), Beitragstext, Link, Sprache, bei Kurzvideos die Videodatei |
| **YouTube / Google** (oauth2.googleapis.com, www.googleapis.com), unter denselben Voraussetzungen | Verbindungstest; Upload eines Videos | Client-ID, Client-Geheimnis, Aktualisierungstoken; Videodatei, Titel, Beschreibung mit Schlagzeilen, Link und KI-Kennzeichnung, Sichtbarkeit, Angabe *synthetisches Medium*, „nicht speziell für Kinder“ |
| **Paketquellen der Linux-Distribution, PyPI, Hugging Face** | Einrichtung der Sandbox (erster Lauf) bzw. `worker/install.py` auf dem eigenen Server | nur Abrufe von Paketen und Stimmen (IP-Adresse der Sandbox bzw. des Servers); keine Inhalte |
| **E-Mail-Versand der Website** (Server oder Dienst, den WordPress dafür benutzt) | Einladung in eine Redaktion; Code zu einem kopierten Einladungslink | Adresse der eingeladenen Person, Name der einladenden Person, der Website und der Redaktion, Rolle, die Nachricht und der Link bzw. der Code |
| **Externer Cron-Dienst** (freiwillig) | Aufruf der Takt-Adresse | der Dienst kennt die Adresse samt Schlüssel; sie kann auch in Server-Logs stehen |

Der Weg *local* (Piper und FFmpeg auf dem eigenen Server) überträgt nichts nach außen.

Die Sprachausgabe (Piper) läuft im Plugin-eigenen Skriptpaket, also in der OpenHands-Sandbox oder auf dem eigenen Server; ein eigener TTS-Dienst wird nicht angesprochen (außer beim Avatar-Dienst: fal.ai spricht mit der gewählten Stimme, wenn Piper auf dem eigenen Server fehlt oder scheitert oder wenn das an der Person so eingeschaltet ist).

Social-Beiträge gehen ab Werk erst hinaus, nachdem ein Mensch sie freigegeben hat (siehe [social-kanaele.md](social-kanaele.md)). Reels veröffentlicht das Plugin nirgends.

**Clips an einer Meldung** ([clips-meldung.md](clips-meldung.md)) werden über denselben Avatar-Dienst erzeugt wie eine Folge und gehen über dieselben Kanäle hinaus (Telegram, Mastodon, Bluesky, YouTube), aber erst nach der Freigabe durch einen Menschen. Übertragen wird die Videodatei mit Sprechtext, Quellenangabe und KI-Kennzeichnung; für die Kanäle gilt dasselbe wie bei einer Folge. Ein freigegebener Clip ist auf der eigenen Website ohne Anmeldung abrufbar.

**Newsletter-Ausgaben** gehen an kein externes System des Plugins. Die Redaktion wählt ein Newsletter-Plugin auf derselben Website (MailPoet, Newsletter oder FluentCRM) und eine Liste; das Plugin übergibt Titel, Text, Bilder, Links und KI-Kennzeichnung dorthin und **liest und speichert keine Empfängeradressen**. Was das Newsletter-Plugin erhebt, speichert und an welche Dienste es versendet, steht in dessen eigener Dokumentation und ist Sache des Betreibers. Der Feed der Ausgaben ist öffentlich wie der einer Sendung.

## Dauerhafte Ablage bei fal

Ist in der fal-Verbindung der Schalter **Studios und Personen bei fal ablegen** an, hält das Plugin die Bibliothek des fal-Kontos, zu dem der Schlüssel gehört, von selbst aktuell ([fal.md](fal.md#personen-dauerhaft-bei-fal-ablegen)). Der Schalter ist zunächst aus, auch nach einem Update.

- **Übertragen werden:** Name, Aussehen und Bilder der virtuellen Mitarbeiter aller Redaktionen; Name, Beschreibung und Bilder aller Studios und ihrer Szenen; die Startbilder der Sendungen und der Clips; die Namen der Redaktionen und der Sendungen als Namen der Sammlungen; ist fal.ai der Avatar-Dienst, auch die dort gewählte Stimme jeder Moderationsfigur mit Tempo, Tonlage und Stimmung, in einer eigenen Sammlung mit ihrem Namen. Biografie, Piper-Stimme und Sprechtexte gehören nicht dazu. War die Ablage schon in Version 1.3 eingeschaltet, geht die Stimme erfundener Moderationsfiguren beim ersten täglichen Abgleich nach dem Update dorthin, ohne weiteren Klick; wer das nicht will, schaltet die Ablage vor dem Update aus.
- **Echte Personen:** Ihre Bilder gehen nur mit bestätigter Einwilligung in die Ablage, die auch die Übertragung an fal umfassen muss. Gespeichert wird, wer sie wann bestätigt hat. Solange niemand angegeben hat, ob eine Person erfunden oder echt ist, bleibt sie hier; ausgenommen sind Personen, deren Bilder alle aus fal stammen. **Die Stimme** einer echten Person braucht eine eigene Einwilligung; die für Bilder gilt dafür nicht. Bestellt jemand ohne die Einwilligung für Bilder ein Video, geht das Startbild wie ohne Schalter nur mit Ablauf nach einem Tag an fal.
- **Dauer:** Die Bilder haben kein Ablaufdatum. **Wer die Adresse eines Bilds kennt, kann es laden.** Der Ton eines Videos läuft immer nach einem Tag ab.
- **Vorhandene Figur:** Wird eine Person mit einer Figur verknüpft, die es bei fal schon gibt, gehen Name, Aussehen und Bilder der Person an diese Figur. Für echte Personen gilt dieselbe Einwilligung.
- **Löschen:** Das Plugin löscht bei fal nichts, auch nicht, wenn hier etwas gelöscht, die Einwilligung zurückgenommen oder der Schalter ausgeschaltet wird. Das muss im fal-Konto geschehen. Beim Löschen einer Redaktion oder eines Studios nennt das Plugin die Namen der Einträge.

## Auftragsverarbeiter und andere Empfänger

Die Einordnung hängt vom Vertrag und von der Nutzung ab und ist vom Betreiber zu prüfen. Üblich ist:

| Empfänger | Vermutliche Rolle | Zu klären |
|---|---|---|
| KI-Dienst, OpenHands, Websuche, Bilderzeugung, Avatar-Dienst, Hoster, externer Cron-Dienst | Auftragsverarbeiter (arbeiten im Auftrag) | Vertrag zur Auftragsverarbeitung (Art. 28 DSGVO), Unterauftragnehmer (OpenHands nutzt ein Sprachmodell eines Anbieters, OpenRouter den Anbieter des gewählten Modells, fal.ai die Anbieter der Videomodelle), Speicherdauer (bei der [Ablage bei fal](#dauerhafte-ablage-bei-fal) ohne Ende), Nutzung zum Training |
| Telegram, Mastodon-Server, Bluesky, YouTube/Google | meist eigene Verantwortliche, teils gemeinsame Verantwortung für den eigenen Kanal | Nutzungsbedingungen, Hinweis in der Datenschutzerklärung |
| eigener Server mit Ollama, Piper, OpenHands | kein Empfänger | Zugriffe und Protokolle des eigenen Servers |

Sitzt ein Dienst außerhalb von EU/EWR (bei den US-Anbietern möglich), braucht die Übermittlung eine Grundlage (Art. 44 ff. DSGVO). Für YouTube verlangen die Regeln der API, dass die Datenschutzerklärung auf die [Nutzungsbedingungen von YouTube](https://www.youtube.com/t/terms) und die [Datenschutzerklärung von Google](https://policies.google.com/privacy) verweist. Der Zugriff lässt sich unter [myaccount.google.com/permissions](https://myaccount.google.com/permissions) widerrufen.

## Hinweise für Betreiber

### Impressum

Vor der öffentlichen Nutzung braucht die Website ein Impressum und eine Datenschutzerklärung. Welche Angaben Pflicht sind, hängt vom Land und davon ab, ob die Seite gewerblich betrieben wird (zum Beispiel Österreich: § 5 ECG, §§ 24 und 25 MedienG; Deutschland: § 5 DDG, § 18 MStV). Gerüst zum Ausfüllen:

> **Betreiber:** [Name bzw. Firma], [Anschrift], [E-Mail], [ggf. Telefon]
> **Verantwortlich für den Inhalt:** [Name], [Anschrift]
> **Unternehmensangaben, falls zutreffend:** [Rechtsform, Register und Nummer, UID bzw. USt-IdNr., Aufsichtsbehörde]
> **Grundlegende Richtung (Blattlinie):** [Beschreibung]
> **Korrekturen und Beschwerden:** [E-Mail oder Formular]
> **Hinweis:** Die Nachrichtensendungen dieser Seite werden automatisch mit KI-Unterstützung erstellt. Stimmen und Moderationsfiguren sind synthetisch.

Auch Kanäle bei Telegram, Mastodon, Bluesky und YouTube brauchen in der Regel ein Impressum oder einen Link darauf.

### Kennzeichnungspflichten

- Das Plugin kennzeichnet jede Ausgabe als KI-erzeugt, nicht abschaltbar ([ki-kennzeichnung.md](ki-kennzeichnung.md)). Die Kennzeichnung nicht durch Theme, Nachbearbeitung oder Kürzen entfernen.
- Eigene Pflichten bleiben beim Betreiber, etwa die Transparenzpflichten nach [Art. 50 der KI-Verordnung](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-50) (anwendbar seit 2. August 2026) und in Deutschland die Kennzeichnung automatisierter Beiträge in sozialen Netzen (§ 18 Abs. 3 MStV).
- Regeln der Plattformen (etwa zu synthetischen Medien und automatisierten Konten) gelten zusätzlich.
- Wer von Hand etwas außerhalb des Plugins veröffentlicht (zum Beispiel ein Reel), kennzeichnet es selbst.

### Nutzungsrichtlinie

Die [Nutzungsrichtlinie](../NUTZUNGSRICHTLINIE.md) ist ein Hinweis zur verantwortungsvollen Nutzung und keine Lizenzbedingung. Die Software steht unter der GPL-3.0-or-later.

## Feeds und Archiv

Hat eine Sendung den Kanal *Feed*, sind ihr Podcast- und Video-Feed **öffentlich** abrufbar. Ein Eintrag enthält Titel, Zeitpunkt, KI-Kennzeichnung, Schlagzeilen, Quellen mit Adresse, Mediendatei und Vorschaubild. Das Plugin meldet die Feeds bei keinem Verzeichnis an; wer das tut oder sie abonniert, ruft die Dateien vom eigenen Server ab.

## Besucher der Website

Player, Skripte und Medien kommen vom eigenen Server; das Plugin lädt für Besucher nichts von fremden Servern, setzt keine Cookies und zählt keine Zugriffe. Auch das Standard-Vorschaubild liegt im Plugin. Die Quellenlisten enthalten Links zu den Herausgebern; erst ein Klick baut dorthin eine Verbindung auf. Was Theme, andere Plugins und Hoster erheben, ist davon unberührt.

Die Seite, auf der jemand eine **Einladung** annimmt, merkt sich Link und Code im `sessionStorage` des Browsers, bis die Einladung angenommen oder beendet ist oder der Tab geschlossen wird. Sie setzt selbst keine Cookies und lädt nichts von anderen Servern; erst die Anmeldung setzt die üblichen Cookies von WordPress.

## Was in WordPress gespeichert wird

- **Quellen und Meldungen:** Adressen der Quellen, Titel und Texte der abgerufenen Artikel, Ereignisse, Aussagen mit Belegen und Bewertungen, Korrekturen der Redaktion, veröffentlichte Beiträge mit Bild und Quellenliste, Kennzahlen je Quelle.
- **Verbindungen:** Schlüssel verschlüsselt mit den Schlüsseln aus `wp-config.php`; nach deren Wechsel neu eingeben.
- **Inhalte:** Redaktionen, virtuelle Mitarbeiter (Name, Biografie, Stimme, Bilder), Sendungen, Zeitpläne, Sprechtexte, Folgen als Beiträge, Mediendateien und Untertitel in der Mediathek.
- **Ablage bei fal:** je Redaktion, Person, Studio und Sendung der Stand und die Kennung des Eintrags, je Bild dessen Adresse bei fal (verschlüsselt); an der Person die Angabe, ob sie erfunden oder echt ist, die Einwilligung und wer das wann angegeben hat (Benutzer-ID).
- **Über Menschen:** wer in welcher Redaktion welche Rollen hat (Benutzer-Meta), wer eine Folge freigegeben oder geändert hat (Benutzer-ID in Folge und Protokoll).
- **Einladungen:** E-Mail-Adresse, Redaktion, Rolle, Nachricht, Sprache, Zeitpunkte und wer eingeladen hat (Benutzer-ID). Links und Codes liegen nur als Hash vor. Nimmt jemand ohne Konto an, entsteht ein WordPress-Konto mit dem gewählten Benutzernamen und der eingeladenen Adresse.
- **Social-Kanäle und Avatar-Dienst:** Zugangsdaten und Schlüssel (verschlüsselt aus den Salts der Seite; nach deren Wechsel neu eingeben); je Folge und Kanal Text, Stand, Adresse des Beitrags und wer ihn freigegeben hat (Benutzer-ID); welche Meldungen kürzlich je Netz genannt wurden.
- **Telegram:** Bot-Token (verschlüsselt mit den Schlüsseln aus `wp-config.php`; ändern sich diese, neu eingeben), Chat-Kennungen, je Folge der Versandstand mit Chat und Nachrichtennummer; je Verbindung die gefundenen Kanäle und Gruppen (Nummer, Name, Art), bis die Verbindung gelöscht wird oder einen anderen Bot oder andere Redaktionen bekommt.
- **Eigene Videos** ([eigene-videos.md](eigene-videos.md)): die hochgeladenen Dateien unter `uploads/anh-videos/`, nicht in der Mediathek, dazu Titel, Quelle, Untertitel und Rechteangabe je Fassung; wer sie wann hochgeladen, freigegeben oder abgelehnt hat (Benutzer-ID, auch im Protokoll). Auf nginx den Ordner von Hand sperren. In den Videos können Personen zu sehen und zu hören sein; ob sie gezeigt werden dürfen, klärt der Betreiber.
- **Clips an Meldungen** ([clips-meldung.md](clips-meldung.md)): die Videodateien unter `uploads/anh-meldungsclips`, nicht in der Mediathek, dazu Sprechtext, Untertitel, Quelle und Rechteangabe je Fassung und wer freigegeben oder zurückgenommen hat (Benutzer-ID, auch im Protokoll). Ein freigegebener, aktueller Clip ist ohne Anmeldung abrufbar; nach dem Zurücknehmen oder einer neuen Fassung antwortet die alte Adresse nicht mehr. Auch hier können Personen zu sehen und zu hören sein.
- **Newsletter:** je Redaktion die Einstellungen (Plugin, Liste, Sprache, Wochentag, Zeit, Zahl der Meldungen), je Ausgabe der Beitrag mit dem Text und der Stand der Übergabe an das Newsletter-Plugin samt Absage. Empfängeradressen speichert das Plugin nicht.
- **Gegenrecherche:** je Redaktion die Schalter, erlaubte und gesperrte Domains und die Tagesgrenze; die Ergebnisse stehen als Belege an der Meldung, die Protokolle wie oben.
- **Verbrauch:** je KI-Aufruf und Auftrag Zweck, Verbindung, Kosten, Sendung, Folge, Zeitpunkt.
- **Vorschläge aus einem Webauftritt:** Texte, Bildadressen und Vorschaubilder je Benutzer für einen Tag; nach der Übernahme Zeitpunkt, Adresse, Redaktion und übernommene Felder, an übernommenen Bildern Herkunft und wer die Rechte bestätigt hat (Benutzer-ID).
- **Dienstkonten:** je Redaktion ein gesperrtes Konto mit der Adresse `anh_virtual_actor_<Nummer>@autonewshost.invalid`, an die nie Post geht.

Meldungen können Namen und Angaben zu Personen enthalten. Sie erscheinen in Sprechtext, Untertiteln, Beiträgen und bei den oben genannten Diensten.

## Aufbewahrung und Löschen

Einmal täglich läuft das Aufräumen. Eingestellt wird es unter **AutoNewsHost → Wartung → Daten und Sicherung** (Recht `anh_manage_settings`). Gelöschtes lässt sich nicht wiederherstellen; `0` bewahrt dauerhaft auf.

| Feld | Standard | kleinster Wert außer 0 |
|---|---|---|
| *Abgeschlossene Aufträge (Tage)* | 30 | 8 |
| *Protokolleinträge (Tage)* | 365 | 8 |
| *Verbrauchsdaten (Tage)* | 400 | 62 |
| *Medien, die keine veröffentlichte Folge zeigt (Tage)* | 0 (aus) | 8 |
| *Medien veröffentlichter Folgen: Löschen, sobald eine Folge aus Archiv und Feeds herausfällt* | aus | |

- Meldungen, aus denen kein Beitrag wurde, löscht der Nachrichtenteil nach 14 Tagen (einstellbar unter **AutoNewsHost → Lauf → Ablauf**), Prüfprotokolle nach 90 Tagen (Option `anh_nd_log_days`) und eigene Beiträge nach 90 Tagen im Papierkorb samt ihren Bildern (Option `anh_nd_trash_days`). Veröffentlichte Beiträge, ihre Artikeltexte und Prüfungen bleiben.
- Unter **AutoNewsHost → Website → Feeds und Archiv** legt *Tage, die eine Folge in Archiv und Feeds bleibt (0 = dauerhaft)* fest, wie lange eine Folge in Archiv und Feeds steht (Standard: dauerhaft). Ist zusätzlich *Löschen, sobald …* an, wird der Beitrag nach dieser Zeit (mindestens 8 Tage) auf Entwurf gesetzt und seine Mediendateien werden gelöscht.
- Wird ein veröffentlichter Beitrag zurückgenommen, werden seine Mediendateien auf privat gesetzt und umbenannt, sodass die alte Adresse nicht mehr funktioniert.
- Telegram: *Nachrichten löschen nach (Stunden)* 1 bis 47, `0` behält die Nachrichten. Wird eine Folge zurückgenommen oder eine Meldung darin als falsch bewertet, versucht das Plugin die Nachricht zu löschen. Bots dürfen das nur 48 Stunden lang; danach bleibt sie im Chat. Was Telegram selbst speichert, richtet sich nach dessen Regeln.
- Temporäre Arbeitsdateien des Wegs *local* werden nach Erfolg bzw. spätestens nach einem Tag gelöscht. Das Plugin speichert Aufgabe und Eingaben eines OpenHands-Auftrags nur bis zum Start; die Unterhaltung selbst bleibt nach den Regeln des OpenHands-Kontos dort.
- Social-Beiträge: Wird die Freigabe zurückgenommen, die Seite zurückgezogen oder eine Meldung als falsch bewertet, verwirft das Plugin offene Beiträge und löscht veröffentlichte bei Mastodon und Bluesky. Bei YouTube kann es nicht löschen: solche Videos von Hand entfernen. Kopien auf anderen Servern oder bei Lesern bleiben unberührt.
- Einladungen gelten 7 Tage. 30 Tage nach Annahme, Widerruf oder Ablauf löscht das Aufräumen den Eintrag samt Adresse.
- Auskunft und Löschung: Die WordPress-Werkzeuge *Personenbezogene Daten exportieren* und *löschen* schließen Einladungen ein, sonst nichts vom Plugin. Alles Übrige beantwortet der Betreiber von Hand (Rollen je Redaktion, Protokoll, Freigaben).
- **Löschen** an einer Folge verwirft eine Folge und ihren gespeicherten Sprechtext. Einen bereits veröffentlichten Beitrag und seine Mediendateien zusätzlich in WordPress löschen.
- Eigene Videos bleiben, bis sie jemand löscht. Ausschnitte für OpenHands (`uploads/anh-excerpts/`) werden spätestens nach 7 Tagen gelöscht.
- Clips an Meldungen bleiben, bis die Meldung oder die Redaktion gelöscht wird; das Aufräumen entfernt sie dann samt Dateien. Ein Clip, der nie freigegeben wurde, erscheint nirgends öffentlich.
- Newsletter-Ausgaben sind Beiträge und bleiben wie diese. Empfängerlisten führt allein das Newsletter-Plugin; dort gelten dessen Fristen.
- Sprechtexte und Folgen werden nicht automatisch gelöscht.
- Deinstallation mit **Beim Deinstallieren des Plugins die Daten entfernen** (unter *AutoNewsHost → Wartung → Deinstallation*) entfernt: die eigenen Tabellen, Rollen und Rechte, alle Optionen (auch Bot-Token und Sprechtexte), Redaktionen, Mitarbeiter, Sendungen, Zeitpläne, Folgen-Beiträge, Newsletter-Ausgaben, die Clips an Meldungen samt Dateien, die vom Plugin erzeugten Mediendateien, die hochgeladenen eigenen Videos, die Dienstkonten, Einladungen, die Rollen je Redaktion und die gefundenen Telegram-Kanäle. Konten, die durch eine Einladung entstanden sind, bleiben, haben aber keine Rechte des Plugins mehr. Bilder in der Mediathek (selbst hochgeladene, aus fal übernommene oder dort bestellte), die Beiträge und eine angelegte Archivseite bleiben. Ohne das Häkchen bleibt alles erhalten.

## Export und Sicherung

Administratoren können unter **AutoNewsHost → Wartung → Daten und Sicherung** die Einstellungen der Aufbewahrung, Redaktionen mit virtuellen Mitarbeitern, Zeitpläne und Sendungen als JSON-Datei herunterladen und wieder einlesen. Läuft der Nachrichtenteil, stehen auch die Quellen mit ihrer Redaktion, die Schwerpunkte und die Einstellungen des Nachrichtenteils darin; Verbindungen, Zugangsdaten in Feed-Adressen, die Kontaktadresse für Bilder und Verweise auf diese Website (Kategorien, Autor, Standardbild) fehlen. Eine Quelle, deren Adresse Zugangsdaten enthielt, wird abgeschaltet eingelesen. Exportiert ein Administrator, enthält die Datei je Redaktion auch die **E-Mail-Adressen der Menschen mit einer Rolle** und diese Rollen; sie ist entsprechend zu schützen. Beim Einlesen werden sie nur auf eigenen Wunsch und nur für vorhandene Konten übernommen; Konten entstehen dabei nicht. Schlüssel, Passwörter, Medien und Folgen enthält die Datei nicht, sie ist **keine Sicherung**.
