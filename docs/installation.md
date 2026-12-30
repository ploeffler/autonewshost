# Installation und erste Sendung

## Voraussetzungen

| Was | Hinweis |
|---|---|
| WordPress 6.5 oder neuer, PHP 8.1 oder neuer | mit den PHP-Erweiterungen `zip` und `openssl` (Schlüssel werden nur verschlüsselt gespeichert) |
| Eine KI-Verbindung mit Tageslimit | prüft die Meldungen und schreibt die Sprechtexte, siehe [Verbindungen](#verbindungen) |
| Ein Weg zur Erzeugung | OpenHands-Verbindung oder Piper auf dem eigenen Server, siehe [renderer.md](renderer.md) |
| Ein verlässlicher Cron | siehe unten |

Ein weiteres Plugin ist nicht nötig. Ist noch Factchecker (`cross-source-fact-check`) aktiv, ruht der Nachrichtenteil von autonewshost, und die Sendungen bekommen ihre Meldungen von dort (ab Version 2.1.0). Der Wechsel steht unter [Von Factchecker wechseln](#von-factchecker-wechseln).

## Installieren

1. `autonewshost.zip` unter **Plugins → Installieren → Plugin hochladen** einspielen. Es enthält die Render-Skripte (`worker/`) und aktualisiert sich aus den GitHub-Releases. Wer den neuesten Stand ohne Release will, baut das ZIP mit `bin/build-release.sh` selbst ([release.md](release.md)).
2. Das Plugin **Autonewshost** aktivieren.

Beim ersten Aufruf legt das Plugin seine Datenbanktabellen, die Rollen und die Redaktion **General** an, mit je einem virtuellen Mitarbeiter pro Rolle.

Danach führt die **Einrichtung** in acht Schritten zur ersten Folge:

| Schritt | Was dort geschieht |
|---|---|
| Vorbereitung | Liste der Dinge, die man bereitlegt, mit dem Stand; zum Ausdrucken |
| Deine Redaktion | Name, Sprache, Land, Tonfall und Ausrichtung, mit Vorlagen und Schreibhilfe. Von dort geht es auch zu **Vom Webauftritt übernehmen** und zurück |
| KI-Verbindung | Je Anbieter eine Karte mit Stand, Kosten und Voraussetzungen, dazu eine Anleitung in fünf Schritten vom Konto bis zum Tageslimit. Der Schlüssel selbst wird im Backend eingetragen |
| Quellen | Quellenlisten, nach Land und Ausrichtung vorausgewählt; hinzugefügt wird erst mit einem Klick. **Artikeltext laden** ist angehakt und lässt sich abschalten |
| Moderation | Name, Stimme, Sprechweise, Figur oder eigenes Bild; mit einer fal-Verbindung auch der Assistent für Porträts |
| Erste Sendung | Sendungstyp, Zahl der Personen, Uhrzeit, Aussehen, Website und Feed. Fehlen Personen oder Stimmen, steht es dort |
| Video | was eingerichtet ist und was fehlt; ohne Video geht es weiter |
| Erste Folge | Quellen abrufen, Meldungen prüfen, Folge schreiben |

Jeder Schritt lässt sich überspringen und später nachholen. Wird das Plugin auf einer neuen Website einzeln in der Plugin-Liste aktiviert, öffnet sich die Einrichtung einmal von selbst, nur für die Person, die aktiviert hat. Nach einer Sammel- oder Netzwerkaktivierung, über WP-CLI, nach einer Aktualisierung und auf bestehenden Websites öffnet sie sich nicht. Unter **Heute** steht **Einrichtung fortsetzen**, solange etwas Nötiges fehlt und niemand die Zeile geschlossen hat; außerdem führen der Hinweis auf dem Dashboard und der Link **Einrichtung** in der Liste der Plugins dorthin. Die Einrichtung ist Administratoren vorbehalten und liegt unter `/redaktion/#/einrichtung`.

Auf neuen Websites mit dem Theme Blocksy schlägt der Schritt *Deine Redaktion* den [Autonewshost-Stil](website-stil.md) vor. Er wird nur mit einem Klick eingeschaltet, **Rückgängig** stellt das vorige Aussehen wieder her. Bestehende Websites bleiben unverändert.

Sind Daten von Factchecker vorhanden, führt die Einrichtung zuerst zur Datenübernahme, siehe [Von Factchecker wechseln](#von-factchecker-wechseln).

Als fertiger Server mit HTTPS läuft alles im [Portainer-Stack](portainer.md).

Für Entwicklung und Test gibt es einen fertigen Stack: [`docker/dev/compose.yaml`](../docker/dev/compose.yaml) (Aufruf steht oben in der Datei).

## Verbindungen

Alles zu KI und anderen Diensten steht im Backend unter **AutoNewsHost → Verbindungen** und nur für Administratoren. Eine KI-Verbindung braucht einen Schlüssel und ein Tageslimit; ohne beides läuft keine kostenpflichtige KI. Der Schritt *KI-Verbindung* der Einrichtung zeigt für OpenHands, Claude, OpenAI, Gemini und OpenRouter je eine Karte, erklärt, wie man zu einem Schlüssel kommt, und öffnet hier die passende Verbindung, der Schritt *Video* zu OpenHands und zum Avatar-Dienst; ein Hinweis auf der Seite führt zurück. Was die Anbieter kosten und was es kostenlos gibt, vergleicht [KI-Anbieter und Kosten](ki-anbieter.md). Was jeder Dienst bekommt, steht in [datenschutz.md](datenschutz.md).

## Erste Sendung

Gearbeitet wird im Redaktionssystem unter `/redaktion/`. Was die ganze Website betrifft, steht im Backend unter **AutoNewsHost**; [backend.md](backend.md) nennt zu jeder früheren Seite den neuen Ort.

1. **Redaktion → Profil:** die Redaktion *General* prüfen oder mit **Neue Redaktion** eine eigene anlegen. Felder: *Name*, *Beschreibung*, *Ressorts* (ohne Auswahl alle; Ressorts, die nur die eigenen Quellen haben, stehen darunter unter *Aus deinen Quellen*), *Sprache*, *Sendername*, *Tonfall*, *Begrüßung*, *Verabschiedung*. *Sendername*, *Begrüßung* und *Verabschiedung* werden gesprochen; *Tonfall* wird gespeichert, aber noch nicht ausgewertet.
2. **Redaktion → Quellen → Quellen hinzufügen:** ein Quellenpaket, eigene Feeds oder eine Datei. Jede Adresse gehört nur zu einer Redaktion. Das Häkchen für den Artikeltext ist gesetzt, weil viele Feeds nur Anrisse liefern und Sendungen genug Text brauchen; es gilt nur für neue Quellen, vorhandene ändert man in der Quellenliste. Je Lauf wird nur eine begrenzte Zahl von Artikelseiten geladen (**AutoNewsHost → Lauf → Ablauf**, Vorgabe 12). Seiten hinter einer Bezahlschranke werden nicht gelesen. Bringt eine Datei Ressorts mit, die die Website nicht hat, nennt das Ergebnis sie. Sind im Profil Ressorts angehakt, dort auch diese anhaken, sonst kommen ihre Meldungen nicht auf Sendung.
3. **Sendungen → Sendung hinzufügen:** *Titel* und *Format* genügen. Alles andere steht danach in den Abschnitten der Sendung: *Inhalt* (Länge, Ressorts und Gewichtung, gesperrte Quellen und Begriffe, Sprache), *Zeiten*, *Moderationsfiguren*, *Studio*, *Freigeben*, *Kanäle* und *Budget*.
4. **Zeiten:** *Feste Uhrzeiten* oder *Abstand in Minuten* mit *Intervall ab* und *bis*, Wochentage und *Tage ohne Folge*. Sie gelten in der Zeitzone der Website und wirken, solange *Folgen zu diesen Zeiten produzieren* an ist.
5. Die Erzeugung einrichten ([renderer.md](renderer.md)).

Formate:

| Format | Ziellänge (Spanne) in Sekunden | höchstens Meldungen | Meldungen aus den letzten |
|---|---|---|---|
| Hauptausgabe | 300 (120–900) | 8 | 24 Stunden |
| Kurzupdate | 90 (30–180) | 3 | 24 Stunden |
| Eilmeldungsausgabe | 60 (15–180) | 1 | 6 Stunden |
| Wochenrückblick | 600 (300–1800) | 12 | 7 Tagen |

Eine Sendung im Format *Eilmeldungsausgabe* entsteht, sobald eine Meldung zur Eilmeldung wird. Sie braucht keine Zeiten; abgeschaltete Zeiten pausieren sie.

Wirkung der *Kanäle*:

- **Website:** die fertige Folge wird veröffentlicht; ohne sie bleibt der Beitrag ein Entwurf.
- **Feed:** Podcast- und Video-Feed der Sendung, siehe unten. Er listet nur veröffentlichte Folgen, braucht also auch *Website*.
- **Telegram:** Versand an einen Chat, siehe unten.
- **Social Media:** Beiträge auf Mastodon, Bluesky und YouTube, soweit eingerichtet und freigegeben, siehe [social-kanaele.md](social-kanaele.md).

## Feeds und Archiv

Der Abschnitt **AutoNewsHost → Website → Feeds und Archiv** (Recht `anh_manage_distribution`) zeigt die Feed-Adressen je Sendung, legt mit **Archivseite anlegen** eine Archivseite mit dem Shortcode `[anh_archive]` an und bestimmt mit *Tage, die eine Folge in Archiv und Feeds bleibt*, wie lange Folgen dort stehen (`0` = dauerhaft).

## Telegram

1. Bei Telegram mit *@BotFather* einen Bot anlegen und ihm im Zielchat das Schreiben erlauben.
2. *Bot-Token* unter **AutoNewsHost → Verbindungen → Telegram und Social Media** eintragen (nur Administratoren). Unter **AutoNewsHost → Website → Telegram** den *Standard-Chat* (`@name`, Zahl oder Link, siehe Punkt 4) eintragen, optional *Nachrichten löschen nach (Stunden)*. Eine Sendung kann in *Kanäle* einen eigenen Chat haben. Solange Factchecker aktiv ist, steht auch das Token unter *Website → Telegram*. Token, Standard-Chat und Löschfrist darf nur ändern, wer auch Einstellungen verwalten darf. Der Server braucht die PHP-Erweiterung `openssl`, damit das Token verschlüsselt gespeichert werden kann.
3. In der Sendung den Kanal *Telegram* anhaken.
4. **Kanal finden:** An jedem Feld für einen Chat gibt es drei Wege. Gespeichert wird immer `@name` oder die Nummer.
   - **Kanäle suchen** zeigt unter *Gefundene Kanäle* die Kanäle und Gruppen, in denen der Bot ist, zum **Übernehmen**. Telegram meldet dem Bot nur, was in den letzten 24 Stunden geschehen ist. Fehlt ein Kanal, dort einen Beitrag schreiben und erneut suchen. Einmal gefundene merkt sich das Plugin. Über **Bot zu einem Kanal hinzufügen** kommt er in einen neuen Kanal. Verwendet ein anderes Programm denselben Bot (Webhook), geht die Suche nicht; der Webhook bleibt, wie er ist.
   - **Link einfügen:** bei einem Beitrag im Kanal *Link kopieren* wählen und einfügen, etwa `https://t.me/c/1234567890/5` aus einem privaten oder `https://t.me/name/5` aus einem öffentlichen Kanal. Ein Einladungslink (`t.me/+…`) reicht nicht, weil der Bot daraus den Kanal nicht erkennt.
   - `@name` oder die Nummer von Hand eintragen.

   Die Kanäle eines Bots sieht nur, wer den Versand aller Redaktionen verwalten darf, für die er arbeitet, beim gemeinsamen Bot außerdem die Einstellungen. Alle anderen fügen einen Link ein.
5. Neben jedem Feld für einen Chat (*Standard-Chat*, Chat der Redaktion, Chat der Sendung) prüft **Telegram testen** den eingetragenen Wert, auch vor dem Speichern. Der Bot schickt eine kurze Nachricht ohne Ton, darunter steht das Ergebnis mit dem nächsten Schritt. Ist das Feld leer, wird der Chat getestet, der stattdessen gilt. In einem Kanal sehen alle Abonnenten die Testnachricht, deshalb wird vorher gefragt. **Testnachricht löschen** nimmt sie wieder zurück.

Mit dem Kanal *Website* wird erst gesendet, wenn die Folge veröffentlicht ist. Freigaben, die älter als 24 Stunden sind, werden nicht nachgeholt. An der Folge steht der Stand; bei Fehlern gibt es **Erneut senden**. Ist unklar, ob die Nachricht angekommen ist, vorher den Chat prüfen, sonst kann die Nachricht doppelt erscheinen.

## Cron und Takt

Der **Takt** (WP-Cron-Ereignis `anh_tick`, jede Minute) legt fällige Aufträge an. Schreiben, Erzeugen und Veröffentlichen laufen danach als eigene WP-Cron-Ereignisse. Auf Seiten mit wenig Besuch läuft WP-Cron selten, deshalb einen System-Cron einrichten, der jede Minute dies ausführt:

```bash
wp cron event run --due-now
```

Zusätzlich stoßen den Takt an:

- der Veröffentlichungsschritt des Nachrichtenteils,
- `wp autonewshost tick` (legt nur Aufträge an),
- ein externer Cron-Dienst über die Adresse unter **AutoNewsHost → Lauf → Takt für Sendungen**. Sie enthält einen geheimen Schlüssel und wird nur Personen gezeigt, die Einstellungen **und** Zeitpläne verwalten dürfen (Standard: Administratoren); **Neuen Schlüssel erzeugen** macht die alte Adresse ungültig.

Derselbe Abschnitt zeigt den letzten Takt und warnt, wenn seit mehr als 10 Minuten keiner lief. Verpasste Zeiten werden bis 24 Stunden zurück nachgeholt, je Sendung höchstens eine. Zeiten vor der letzten Änderung der Zeiten werden nicht nachgeholt.

Wie oft der Nachrichtenteil selbst Quellen abruft, prüft und veröffentlicht, steht unter **AutoNewsHost → Lauf → Ablauf**; dort steht auch die Adresse für einen externen Cron.

## Virtueller Betrieb

Eine Redaktion kommt ohne Menschen aus. Voraussetzungen:

- virtuelle Mitarbeiter für die Rollen (bei *General* vorhanden, bei neuen Redaktionen das Häkchen *Für jede Rolle ein virtuelles Teammitglied anlegen*),
- *Freigabe* der Sendung auf **Vollautomatisch** oder **Automatisch mit Prüfregeln** (Standard),
- Zeiten, ein funktionierender Takt, eine KI-Verbindung und ein Weg zur Erzeugung.

Ablauf: Takt → Auswahl der Meldungen → Sprechtext → virtuelle Freigabe → Erzeugung → Folge als Beitrag. Findet sich nichts Berichtenswertes, endet die Folge als *Übersprungen: nichts zu melden*.

Grenzen je Sendung stehen in der Sendung: unter *Freigeben* die *Höchstzahl freigegebener Folgen pro Tag* (Standard 24), unter *Budget* das *Tageslimit in USD* (Standard 5). Das Tageslimit zählt nur KI-Aufrufe mit bekanntem Preis, **nicht** die Erzeugung. Dafür ist die Tagesgrenze an der Verbindung nötig, siehe [renderer.md](renderer.md).

## Kosten und Betrieb

**Auswertung → Kosten und Folgen** (Recht `anh_view_costs`) zeigt Kosten je Sendung und Zweck, eine Vorschau und die Folgen des Zeitraums. **Heute** zeigt den letzten Takt, nächste Folgen, laufende und wartende Aufträge. Tages- und Monatsgrenze in USD stehen in der Sendung unter *Budget* (Recht für Kosten und zusätzlich für Einstellungen oder Sendungen). Ist eine Grenze erreicht, warten die Aufträge bis zum nächsten Tag; nach zwei Tagen Wartezeit wegen einer Grenze werden sie verworfen. Tagesgrenze `0` pausiert die Sendung, eine leere Monatsgrenze bedeutet keine.

Menschen können jederzeit an der Folge eingreifen (**Heute** oder **Sendungen → Folgen**): *Freigeben*, *Ablehnen*, *Freigabe zurückziehen*, *Löschen*, vor der Freigabe auch *Text ändern*.

## Beiträge und Einbettung

Folgen erscheinen als eigener Beitragstyp unter `/episodes/`. Zum Einbetten gibt es die Blöcke **Folgenplayer** und **Folgenarchiv** sowie die Shortcodes `[anh_episode id="123"]` und `[anh_episodes limit="10" show="45"]`.

## Von Factchecker wechseln

autonewshost übernimmt die Daten eines vorhandenen Factcheckers ab Version 2.2.2. Es kopiert nur; die Daten von Factchecker bleiben unverändert.

1. Datenbank sichern und Factchecker auf 2.2.2 aktualisieren. Factchecker bleibt vorerst **aktiv**.
2. **AutoNewsHost → Wartung → Migration** öffnen (nur Administratoren). Die Tabelle zeigt je Art, was da ist und was noch fehlt; das Öffnen der Seite schreibt nichts.
3. **Jetzt übernehmen** wählen. Die Seite arbeitet in kurzen Schritten und macht von selbst weiter; nach einem Abbruch geht es mit **Weiter** an derselben Stelle weiter. Auf der Kommandozeile: `wp autonewshost takeover` (Probelauf), mit `--apply` zum Kopieren.
4. Meldet die Seite, dass alles übernommen ist, Factchecker gleich deaktivieren und danach löschen. Hat Factchecker inzwischen weitergearbeitet, vorher **Noch einmal übernehmen** wählen: Bis zum ersten Start des Nachrichtenteils bringt jeder weitere Lauf die Kopien auf den neuesten Stand; was in autonewshost eingestellt wurde, bleibt.
5. Die Liste **Von Hand zu erledigen** abarbeiten: neue Adresse für einen externen Cron, Anzeige-Instanzen, neue Anmeldungen (OAuth) unter **Verbindungen**.

Übernommen werden Quellen mit Ordnern (alle in die Redaktion *General*), Ereignisse, Meldungen und Prüfungen mit denselben Nummern, die Prüfdaten der Beiträge, Schwerpunkte, Quellenarchive, Einstellungen, Zähler, Widgets, Theme-Einstellungen sowie Verbindungen und Konnektoren mit ihren Schlüsseln (verschlüsselt). Gibt es eine Feed-Adresse schon, wird die zweite Quelle ausgelassen und in der Liste **Ausgelassene Quellen** genannt.

Wird Factchecker deaktiviert, bevor alles übernommen ist, wartet der Nachrichtenteil und ein Hinweis führt zur Seite **Migration**. Wer die alten Daten nicht braucht, wählt dort **Ohne die Daten beginnen**. Sobald der Nachrichtenteil einmal gelaufen ist, lässt sich nichts mehr übernehmen, weil neue Ereignisse sonst dieselben Nummern bekämen wie alte.

## Migration aus der Python-Version

Die Seite **AutoNewsHost → Wartung → Migration** (nur Administratoren) liest die `config.json` der früheren Python-Version. Ohne Häkchen ist der Lauf ein Trockenlauf, der nichts schreibt und berichtet, was entstehen würde und welche Einstellungen nicht übernommen werden. Zum Importieren die Datei erneut wählen und das Häkchen setzen. Auf der Kommandozeile: `wp autonewshost migrate config.json` (Trockenlauf), mit `--apply` zum Schreiben.

Übernommen werden Redaktion (Name, Sprache, Begrüßung, Abschied), Moderatoren, Sendungen (Titel, Länge, Anzahl der Meldungen, Ressorts, Sperrlisten, Kanäle) und Zeitpläne. Vorhandenes mit gleichem Namen bleibt unverändert. Importierte Zeitpläne sind **ausgeschaltet** und gelten in der Zeitzone der Website; nach der Prüfung in der Sendung einschalten. Quellen legt man in der Redaktion an; Studios, Bilder, Telegram-Ziel, Anbieter, Schlüssel und Passwörter werden nicht übernommen.

## Deaktivieren und Deinstallieren

Die Aufbewahrungsfristen sowie Export und Import stehen unter **AutoNewsHost → Wartung → Daten und Sicherung**. Unter **Deinstallation** gibt es eine Einstellung: **Beim Deinstallieren des Plugins die Daten entfernen** (Standard: aus). Was sie löscht und was bleibt, steht in [datenschutz.md](datenschutz.md#aufbewahrung-und-löschen).
