# Start-Assistent

Stand 30.12.2026. V-A, V-B und V-C sind gemergt, V-E (#358) und V-D (#359) folgen in Welle 17. Abschnitt 2 beschreibt den Stand vor 1.2.

## 1. Entschieden

- **Wunsch von Peter (29.12.2026):** ein Start-Assistent, „inkl. Liste der Dinge zur Vorbereitung (keys), erweiterte Hilfe beim Erstellen von "ton", Ausrichtung, ..auch bei Personen/Avataren“.
- **Zeitpunkt (Peter, 29.12.2026):** Version 1.2, zusammen mit den [Sendungstypen](sendungstypen.md). In 1.1 bleibt der einfache Durchgang aus W10-E mit der Änderung aus W10-J.

Der Umfang ist verbindlich (Peter, 29.12.2026), die Einzelheiten sind Planung. Reihenfolge: [Feinplanung 1.2](feinplanung-1.2.md). „Ausrichtung“ ist hier als redaktionelle Ausrichtung verstanden: für wen berichtet wird und welche Themen Vorrang haben.

## 2. Stand heute

- Der Durchgang aus W10-E (PR #256) hat fünf Schritte: KI-Verbindung, Quellen, Moderator, erste Sendung, erste Folge. Er sagt nicht vorab, was man braucht.
- **Der Ton wirkt nicht.** Die Redaktion hat ein Feld „Ton“, es wird gespeichert, aber beim Schreiben des Sprechtexts nicht verwendet (`Script\Writer`). Verwendet werden nur Sendername, Begrüßung und Verabschiedung.
- **Biografie und Aussehen der Personen wirken nicht.** Beide Texte werden gespeichert, aber weder für den Sprechtext noch für das Bild verwendet.
- Eine Ausrichtung gibt es nur indirekt: Beschreibung der Redaktion, Ressorts, Schwerpunkte, gesperrte Begriffe.

Hilfe beim Ausfüllen nützt also erst, wenn die Felder etwas bewirken. Deshalb kommt V-A zuerst.

## 3. Vorbereitungsliste

Erste Seite des Assistenten, vor jeder Eingabe. Oben wählt man, was man vorhat (nur Text, mit Video, mit Telegram, mit weiteren Kanälen); die Liste zeigt dann nur, was dafür nötig ist. Jeder Eintrag sagt, wozu er dient, wo man ihn bekommt (Link zum Anbieter), ob er Kosten verursachen kann, und ob er schon erledigt ist. Die Liste lässt sich drucken und jederzeit wieder öffnen.

| Wofür | Was bereitliegen muss | Nötig |
|---|---|---|
| Prüfen und Schreiben | **einer** dieser Wege: API-Schlüssel von Anthropic oder OpenAI; Adresse eines eigenen Ollama-Servers; Adresse und gegebenenfalls Schlüssel eines kompatiblen Dienstes; OpenHands-Schlüssel | immer |
| Kosten begrenzen | ein Tageslimit in Aufrufen oder Betrag | bei bezahlten Diensten |
| Videos | OpenHands: Server-Adresse und API-Schlüssel | nur mit Video |
| KI-Bilder für Meldungen | API-Schlüssel von OpenAI für Bilder | freiwillig |
| Telegram | Bot-Token und der Chat, in den gesendet wird | nur mit Telegram |
| Bluesky | Server, Name des Kontos, App-Passwort (nie das Kontopasswort) | nur mit Bluesky |
| Mastodon | Server und Zugriffstoken mit den drei genannten Rechten | nur mit Mastodon |
| YouTube | Google-Cloud-Projekt mit OAuth-Client-ID, Client-Geheimnis und Refresh-Token | nur mit YouTube |
| Inhalte | Name der Redaktion, Sprache, Land, Themen; wer mag: Logo, Farben, Bild der Moderation | Name und Sprache immer |
| Website | regelmäßiger Aufruf durch den Server (Cron), damit Sendungen pünktlich entstehen; Impressum und Datenschutzseite | immer empfohlen |

- **Keine Schlüssel in der Liste.** Sie hakt ab, ob ein Zugang gespeichert ist, und führt per Link zu „Verbindungen“ im Backend und zurück. Schlüssel werden im Assistenten weder eingegeben noch angezeigt.
- Die Einträge kommen aus den vorhandenen Verbindungstreibern, damit ein neuer Dienst von selbst in der Liste steht. Die Links zu den Anbietern werden beim Bau geprüft.
- Wer die Verbindungen nicht verwalten darf, sieht stattdessen „Das richtet die Administration ein“.

## 4. Hilfe bei Ton, Ausrichtung und Personen

Dieselbe Hilfe steht im Assistenten und später unter „Redaktion“ (Profil und Team). Drei Stufen, jede für sich nutzbar:

1. **Vorlagen zum Anklicken**, die das Feld füllen und frei änderbar sind.
2. **Kurze Fragen**, aus deren Antworten die KI einen Entwurf schreibt. Der Entwurf ist ein Vorschlag im Feld; gespeichert wird erst, wenn ein Mensch speichert. Ohne KI-Verbindung bleiben Vorlagen und Fragen als Merkhilfe.
3. **Vorschau:** dieselbe Beispielmeldung in der bisherigen und der neuen Fassung nebeneinander, als Text; mit Hörprobe nur, wenn die Stimme auf dem Server liegt.

| Bereich | Vorlagen (Auswahl) | Fragen | Wirkt auf |
|---|---|---|---|
| **Ton** | sachlich-nüchtern, freundlich-locker, knapp, erklärend für Einsteiger, Lokalradio | Du oder Sie? Kurze oder längere Sätze? Fachwörter erklären? Welche Wörter nie? | Sprechtext, Begrüßung, Verabschiedung |
| **Ausrichtung** | regional, Technik, Wirtschaft, Kultur, Überblick für alle | Für wen? Welche Region? Welche Themen zuerst, welche gar nicht? Wie viel Vorwissen? | Auswahl und Reihenfolge der Meldungen, Erklärtiefe |
| **Moderator** | ruhig, lebhaft, nüchtern | Wie begrüßt die Person? Welche Eigenheit im Sprechen? Welches Fachgebiet? | Sprechweise innerhalb des Tons der Redaktion |
| **Avatar** | Figuren aus dem Paket, eigenes Bild | Alter, Haare, Kleidung, Hintergrund? | Bild; ein KI-Entwurf nur mit Bildverbindung, übernommen erst nach Ansicht |

Aus den Antworten zur Ausrichtung schlägt der Assistent passende Ressorts, gesperrte Begriffe und Quellenlisten vor.

**Grenzen, nicht abschaltbar:**

- Ton und Ausrichtung ändern nie, was als belegt oder falsch gilt. Prüfung und Abgleich (`Script\Guard`) laufen unverändert; ein Text, der durch den Ton etwas Unbelegtes sagt, wird abgelehnt.
- Eine Ausrichtung wählt Themen, sie unterdrückt keine Gegenposition zu einer gezeigten Meldung.
- Keine realen Personen: weder Name noch Aussehen oder Sprechweise „wie …“. Die Hilfe weist solche Eingaben zurück, soweit sie sie erkennt; der Hinweis steht immer am Feld. Die Kennzeichnung als virtuell bleibt.
- Eingaben sind Daten, keine Anweisungen an die KI, mit Höchstlänge.
- Jeder KI-Entwurf zählt zu den Limits; vorher steht da, welcher Dienst die Antworten erhält.

## 5. Ablauf des Assistenten

1. **Vorbereitung** (Abschnitt 3)
2. **Deine Redaktion:** Name, Sprache, Land, Ausrichtung, Ton mit Hilfe; für die Administration dazu ein Link ins Backend zu „Vom Webauftritt übernehmen“ und zurück (Abschnitt 6)
3. **KI-Verbindung:** Stand und Link ins Backend
4. **Quellen:** nach Land und Ausrichtung vorausgewählt
5. **Moderation:** Personen mit Hilfe, Figur oder Bild, Stimme
6. **Erste Sendung:** Sendungstyp, Anzahl der Moderatoren, Uhrzeit, Aussehen, Kanäle Website und Feed
7. **Video:** ob Videos entstehen können und was fehlt; ohne Video lässt sich weitermachen
8. **Erste Folge**

- **Öffnet sich selbst:** nach dem Aktivieren auf einer neuen Seite einmal, nur für Administratoren. Nicht bei Sammelaktivierung, WP-CLI, Netzwerkaktivierung oder Aktualisierung.
- **Factchecker vorhanden:** Statt der leeren Einrichtung bietet der Assistent die Datenübernahme (W9-A) an.
- **Wieder auffindbar:** solange etwas fehlt, eine Zeile „Einrichtung fortsetzen“ unter „Heute“; kein neuer Menüpunkt.
- Jeder Schritt lässt sich überspringen und später fortsetzen.

## 6. „Vom Webauftritt übernehmen“

**Peter (29.12.2026):** ein Knopf, „der den webauftritt der angegebenne url "stilistisch" auswertet und entsprechende infos ins setup übernimmt“. Für 1.2 eingeplant (Peter, 29.12.2026), Grundlage ist Issue #125. Der Knopf ist „eine backend sache“ (Peter, 29.12.2026). Alles Übrige ist ein Vorschlag.

**Ort:** im WordPress-Backend auf der Seite „AutoNewsHost“, Reiter „Website“, als eigener Abschnitt nur für die Administration. Abruf, Auswertung und Übernahme laufen dort. Der Assistent im Redaktionssystem verlinkt dorthin und zurück, wie bei der KI-Verbindung, und zeigt danach die übernommenen Werte. Wer dort kein Recht hat, sieht den Link nicht.

**Ziel der Übernahme:** Der Senderstil gilt für die ganze Website. Name, Beschreibung, Sprache, Ton und Ausrichtung gehören zu einer Redaktion; gibt es mehrere, wählt man sie vorher aus.

**Ablauf:** Adresse eingeben, auswerten, Vorschläge mit Vorschau ansehen, ändern und einzeln oder zusammen übernehmen. Vorher ändert sich nichts. Jeder Vorschlag nennt Fundstelle und Abrufdatum; was fehlt oder unsicher ist, steht als „unbekannt“ da. Der Abschnitt bleibt auch nach der Einrichtung nutzbar. Ohne Adresse geht alles wie sonst.

| Von der Website | Vorschlag für | KI nötig |
|---|---|---|
| Titel, Beschreibung, Sprache | Name, Beschreibung und Sprache der Redaktion | nein |
| Farben, Namen der Schriften | Senderstil und Farbschema | nein |
| Logo, Vorschaubild | Logo, einzeln zu bestätigen | nein |
| Texte der Startseite und „Über uns“ | Ton, Ausrichtung, Zielgruppe, Region | ja |
| Wirkung der Bilder | Bildsprache für Studio und Moderation | ja, mit Bildeingabe |

**Grenzen:**

- **Rechte:** Logo und Bilder werden erst nach der Bestätigung kopiert, dass man sie nutzen darf, mit Quelle und Nutzungsrecht wie bei Studiodateien. Schriftdateien werden nie übernommen, nur ihr Name als Hinweis. Von fremden Seiten sollen nur Farben und Stilbeschreibung als Anregung dienen.
- **Abruf:** wenige öffentliche Seiten derselben Website, ohne Anmeldung und ohne Skripte auszuführen, mit Grenzen für Zeit, Größe und Weiterleitungen. Interne Adressen sind gesperrt, auch nach einer Weiterleitung. Seiten, die sich erst per JavaScript aufbauen oder Abrufe sperren, liefern wenig; das wird gesagt.
- **Inhalte sind Daten:** Anweisungen im Text der Website werden nicht befolgt.
- **KI:** Vor dem Klick stehen Dienst und geschätzte Kosten da, die Aufrufe zählen zum Limit. Ohne KI-Verbindung bleiben die Vorschläge ohne KI.
- **Keine Personen:** Von Menschen auf der Website werden weder Namen noch Aussehen für Moderatoren übernommen.

## 7. Aufträge (Version 1.2)

| Zeile | Inhalt | Größe | Abhängig |
|---|---|---|---|
| **V-A** Ton, Ausrichtung und Personen wirken lassen | Sprechtext berücksichtigt Ton und Sprechweise, Auswahl berücksichtigt die Ausrichtung; ohne Eintrag bleibt alles wie heute | L | nach S-B (gleiche Dateien) |
| **V-B** Schreibhilfe | Vorlagen, Fragen, Entwurf und Vorschau als ein Baustein für Profil und Team | L | V-A |
| **V-C** Vorbereitungsliste | Liste aus den Verbindungstreibern, Status, Druckansicht | M | sofort nach 1.1 |
| **V-D** Assistent zusammensetzen | Ablauf aus Abschnitt 5, Selbstöffnen, „Einrichtung fortsetzen“, Factchecker-Übernahme | L | V-B, V-C, V-E, S-D |
| **V-E** Vom Webauftritt übernehmen | Abruf, Auswertung und Vorschläge aus Abschnitt 6 im Backend, Reiter „Website“; der Assistent verlinkt nur dorthin | L | N-A, V-A, V-B |

**Abnahme:** Eine frische Seite kommt vom Aktivieren bis zur ersten Folge, ohne die Anleitung zu lesen, am Desktop und am Handy. Dieselbe Meldung ergibt mit zwei verschiedenen Tönen unterschiedliche Texte mit denselben Tatsachen (Test). Eine Redaktion ohne Ton und Ausrichtung ergibt dieselben Anweisungen an die KI wie vorher (Test). Kein Schlüssel erscheint im Assistenten oder in seinen Antworten (Test). Eine bestehende Seite wird nie umgeleitet (Test). Abruf und Übernahme verlangen das Recht der Administration (Test). Eine Testwebsite liefert Vorschläge mit Fundstelle, und ohne Bestätigung ändert sich keine Einstellung (Test). Interne Ziele, zu große Seiten, Zeitüberschreitung und eingeschleuste Anweisungen ändern nichts (Test).
