# Avatare importieren: LoRA und fal

Stand 29.12.2026. Nur Planung, kein Code. fal-Angaben aus der öffentlichen Dokumentation (Abschnitt 6); dazu ein lesender Blick in ein bestehendes Konto über den fal-Connector (Abschnitt 3). Es wurde nichts erzeugt.

## 1. Wunsch

**Peter (29.12.2026):** „es braucht noch importe für moderator-avatare (LoRA)“ und „den zugriff auf in FAL gespeicherte avatare/szenen...“.

Verbindlich für Version 1.2 eingeplant (Peter, 29.12.2026), zum Bauen freigegeben. Umfang und Einzelheiten unten sind Planung, Reihenfolge: [Feinplanung 1.2](feinplanung-1.2.md).

## 2. Stand heute

- Eine Person im Team hat Bilder und eine Darstellung: Standbild, Figur oder eigenes Bild mit bewegtem Mund. Ein Studio hat eigene Bilder.
- Es gibt keinen Import aus anderen Diensten und keinen Umgang mit LoRA-Dateien.
- Für Avatar-Dienste gibt es eine Schnittstelle (`Render\Avatar\Driver`), aber **keinen Treiber für fal**.
- Entscheidung Peter (03.12.2026, fal-Recherche): Moderator als Avatar aus Bild und eigenem Ton, mit OmniHuman 1.5 und/oder VEED Fabric 1.0.

## 3. Was bei fal belegt ist

| Frage | Ergebnis |
|---|---|
| Gibt es gespeicherte Figuren und Szenen? | **Ja**, „fal Assets“ mit fünf Arten: Character, Prop, Environment, Style, Scene. Je 1 bis 20 Referenzbilder, Name und `@handle`. |
| Figuren (Character) per API lesen? | **Ja.** `GET https://api.fal.ai/v1/assets/characters` und `…/characters/{id}` liefern Name, Beschreibung, Titelbild und die Adressen der Referenzbilder. Der Schlüssel braucht `assets:read`; das ist in der Voreinstellung „API“ enthalten. |
| Szenen und Umgebungen per API lesen? | **Nicht über die öffentliche API**, sie kennt nur Characters. Das TypeScript-SDK des fal-Agenten kann alle fünf Arten lesen; für ein PHP-Plugin ist das nicht direkt nutzbar. Nachtrag 30.12.2026: Der MCP-Server von fal kann alle fünf Arten lesen und anlegen; Einzelheiten in #357. |
| Umweg für Szenen? | **Ja:** Die Bilder in fal in eine Sammlung (Collection) legen. `GET /v1/assets?collection_id=…` liefert sie mit Adresse, Größe und Typ. |
| Figur mit `@handle` direkt in einem API-Aufruf nutzen? | **Nicht belegt.** Beschrieben ist das nur für den fal-Agenten und die Eingabefelder auf fal. ANH gibt deshalb die Bilder selbst mit. |
| Voraussetzung? | „Assets“ muss im selben Konto eingeschaltet sein, zu dem der Schlüssel gehört. Persönliches Konto und Team haben getrennte Bibliotheken. |
| Bleiben die Bilder erhalten? | **Nicht garantiert.** Eine gespeicherte Figur hält ihre Dateien nicht am Leben; abgelaufene Dateien sind weg. ANH muss die Bilder kopieren, nicht verlinken. |
| Eigene LoRA per API verwenden? | **Ja**, bei Modellen mit Feld `loras`: `path` ist eine Internetadresse oder eine Hugging-Face-Kennung, `scale` 0 bis 4. Belegt für FLUX.2 (Bild, höchstens 3) und MiniMax H3 (Video aus Referenzen). |
| Bei fal trainierte LoRA übernehmen? | **Ja, über ihre Adresse:** Das Training liefert `diffusers_lora_file` mit einer URL. Eine API, die alle früher trainierten LoRAs auflistet, habe ich nicht gefunden. fal rät, die Datei selbst zu sichern. |
| LoRA bei OmniHuman oder Fabric? | Nicht gefunden. Der Weg führt über ein Bild (Abschnitt 5). |

Das berichtigt die Recherche vom 01.12.2026, die gespeicherte Figuren bei fal nicht gefunden hatte.

### Blick auf ein echtes Konto (lesend, 29.12.2026)

- Gespeicherte Figuren und Sammlungen sind lesbar, samt Bildadressen, Maßen und Beschreibung.
- Typisch sind mehrere Outfits derselben Person als einzelne Bilder; das Studio steckt oft nur im Bild der Person und nicht als eigene Szene.
- Die Bilder waren hochkant (1817 × 2272) und 5 bis 7 MB groß.

Der Connector liest auf einem anderen Weg als ANH. Dass ANH mit einem API-Schlüssel dasselbe sieht, folgt aus der Dokumentation, ist aber nicht ausprobiert.

Folgen für den Import:

- **Nie alles übernehmen.** In einem Konto liegen Figuren verschiedener Vorhaben; ausgewählt wird einzeln. Eine Verbindung lässt sich auf bestimmte Sammlungen eingrenzen. Figuren gehören bei fal zu keiner Sammlung und werden deshalb einzeln freigegeben.
- **Outfits:** Eine Person bekommt mehrere benannte Bilder. Die Sendung wählt eines fest oder wechselt je Folge.
- **Hochkant:** Für 16:9 wird die Person freigestellt vor das Studio gesetzt oder das Bild mit Rand gezeigt, nie verzerrt. Für Kurzvideos passt das Format fast unverändert.
- **Größe:** Beim Kopieren wird verkleinert; das Original wird nicht gebraucht.
- Fertige Videos aus einer Sammlung werden nicht als Folge übernommen, höchstens später als Vorspann.

## 4. Import aus fal

- **Backend, „Verbindungen“:** neue Verbindung „fal“ mit API-Schlüssel und Prüfung. Zuteilung an Redaktionen wie in [zugaenge-je-redaktion.md](zugaenge-je-redaktion.md).
- **Frontend, Team:** „Aus fal übernehmen“ zeigt die gespeicherten Figuren mit Vorschau. Übernommen werden Name (änderbar), Beschreibung als Aussehen und ausgewählte Referenzbilder; eines wird das Moderationsbild.
- **Frontend, Studio:** „Aus fal übernehmen“ zeigt Sammlungen und deren Bilder; gewählt wird je Bildplatz des Studios. Ein Hinweis erklärt, dass Szenen dafür in fal in einer Sammlung liegen müssen.
- **Kopie statt Link:** Bilder kommen in die Mediathek, mit Vermerk zu Herkunft und Datum. „Erneut holen“ zeigt Änderungen, überschreibt aber nichts von selbst. ANH ändert und löscht bei fal nichts.
- Der Import liest nur und startet kein Modell.

## 5. LoRA importieren

Eine LoRA ist eine kleine Zusatzdatei, die einem **bestimmten** Bild- oder Videomodell ein Gesicht oder einen Stil beibringt. Sie ist selbst kein Bild, und WordPress kann sie nicht ausführen. Sie braucht einen Dienst mit dem passenden Grundmodell.

- **Import an der Person:** Hugging-Face-Kennung, Adresse einer `.safetensors`-Datei oder Hochladen. Dazu Grundmodell, Auslösewort und Stärke.
- **Nutzung, erster Schritt:** Aus LoRA und Beschreibung entstehen über fal mehrere Porträts zur Auswahl. Das gewählte Bild wird das Moderationsbild. Ab da läuft alles wie bei jedem eigenen Bild, auch mit Avatar-Dienst. Kosten entstehen nur beim Erzeugen der Bilder, nicht in jeder Folge.
- **Später möglich:** LoRA direkt im Video (MiniMax H3), für Szenen ohne genaue Lippenbewegung.
- **Nur `.safetensors`.** Formate wie `.ckpt` und `.pt` können Programmcode enthalten und werden abgelehnt. Kopf der Datei und Größe werden geprüft, nichts wird ausgeführt.
- **Nicht öffentlich:** Die Datei liegt nicht in der Mediathek und hat keine frei abrufbare Adresse. Wie fal eine nicht öffentliche Datei bekommt (Hochladen zu fal mit kurzer Ablaufzeit), wird beim Bau geprüft. Private Hugging-Face-Dateien sind nicht belegt.
- **Rechte:** Vor dem Speichern bestätigt man, dass man die Datei nutzen darf und dass sie keine reale Person ohne deren Einwilligung nachbildet. Lizenz der LoRA und des Grundmodells werden notiert. Die Kennzeichnung als virtuell bleibt.
- Passt das Grundmodell zu keinem eingerichteten Dienst, wird gespeichert, aber deutlich gesagt, dass die LoRA noch nicht nutzbar ist.

## 6. Aufträge (Version 1.2)

| Zeile | Inhalt | Größe | Abhängig |
|---|---|---|---|
| **I-A** fal-Verbindung und Import | Verbindung, Figuren ins Team, Sammlungen ins Studio; gemeinsamer Baustein „Bild erzeugen“ mit Preis und Grenze | L | Z-A |
| **I-B** LoRA-Import | Datei oder Adresse an der Person, Porträts erzeugen und auswählen, Limit je Tag | L | I-A, N-C |
| **I-C** fal als Avatar-Dienst | Treiber über die vorhandene Schnittstelle; Modell einstellbar, siehe unten | L | I-A, S-C |

I-C ist nicht ausdrücklich gewünscht, gehört aber dazu: Ohne den Treiber nutzt ANH importierte Figuren nur als Standbild oder mit der einfachen Mundbewegung.

**Modell für I-C:** Standard ist HeyGen Avatar 6 Turbo (Entscheidung Peter, 29.12.2026), das Modell bleibt einstellbar. Erste Alternative ist Kling Avatar v2 Standard (Peter: „auch nicht schlecht“). Grundlage ist ein Vergleich vom selben Tag mit gleichem Bild und gleichem deutschem Ton (11,8 Sekunden), je ein Clip:

| Modell | Bild | USD je Minute (Liste) | Dauer der Erzeugung | Beobachtung |
|---|---|---|---|---|
| HeyGen Avatar 6 Turbo (`heygen/avatar-6/turbo/image-to-video`) | 1920 × 1080 | 3,00 | gut 1 Minute | schärfstes Bild, Haut natürlich |
| MiniMax H3 Max (`minimax/h3-max/reference-to-video`) | 1344 × 768 | 4,80 | unter 1 Minute | Mund und Haut überzeichnet; höchstens 15 Sekunden je Clip |
| Kling Avatar v2 Standard (`fal-ai/kling-video/ai-avatar/v2/standard`) | 1280 × 720 | 3,37 | über 6 Minuten | bewegt auch die Hände |

HeyGen und Kling ersetzten die früheren Kandidaten VEED Fabric 1.0 (4,80 USD je Minute) und OmniHuman 1.5 (9,60 USD), weil sie weniger kosten. Die Planung beurteilte Einzelbilder, nicht das laufende Bild. Nicht geprüft: ob Gesicht und Stimme über mehrere Clips gleich bleiben (N-B) und welche Nutzungsrechte gelten (I-C).

**Vor dem Bau prüfen** (nur lesend, mit einem API-Schlüssel statt des Connectors): ob `GET /v1/assets/characters` die Figur liefert und ob die Bildadressen vom Server der Website abrufbar sind.

**Abnahme:** Mit nachgestellten fal-Antworten wird eine Figur mit Bildern ins Team und ein Sammlungsbild ins Studio übernommen; beide bleiben nutzbar, wenn die Quelle verschwindet. Eine `.ckpt`-Datei und eine als `.safetensors` getarnte andere Datei werden abgelehnt. Der Schlüssel erscheint nirgends im Frontend. Ohne Limit wird kein Bild erzeugt.

## Quellen

Gelesen am 29.12.2026 über einen Abrufdienst, teils gespeicherte Fassungen von Oktober und November 2026:

- https://fal.ai/docs/documentation/assets/entities und `/assets/entities/using`, `/assets/api`, `/assets/access`, `/assets/retention`
- https://fal.ai/docs/platform-apis/v1/assets und `/assets/characters`, `/assets/characters/get`
- https://fal.ai/docs/documentation/agent/sdk/library
- https://fal.ai/docs/documentation/model-apis/media-expiration
- https://fal.ai/models/fal-ai/flux-2/lora/api, https://fal.ai/models/fal-ai/flux-2-trainer/api, https://fal.ai/models/minimax/h3/reference-to-video/lora/api
- https://fal.ai/learn/serverless/how-to-deploy-a-lora-as-an-api
- fal-Connector: Eingabefelder und Grundpreise der drei Modelle in Abschnitt 6
