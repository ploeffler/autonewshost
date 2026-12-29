# Avatare importieren: LoRA und fal

Stand 29.12.2026. Nur Planung, kein Code. fal-Angaben aus der öffentlichen Dokumentation (Abschnitt 6); es wurde kein fal-Konto benutzt und nichts aufgerufen.

## 1. Wunsch

**Peter (29.12.2026):** „es braucht noch importe für moderator-avatare (LoRA)“ und „den zugriff auf in FAL gespeicherte avatare/szenen...“.

Umfang, Reihenfolge und Version unten sind ein Vorschlag.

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
| Szenen und Umgebungen per API lesen? | **Nicht über die öffentliche API**, sie kennt nur Characters. Das TypeScript-SDK des fal-Agenten kann alle fünf Arten lesen; für ein PHP-Plugin ist das nicht direkt nutzbar. |
| Umweg für Szenen? | **Ja:** Die Bilder in fal in eine Sammlung (Collection) legen. `GET /v1/assets?collection_id=…` liefert sie mit Adresse, Größe und Typ. |
| Figur mit `@handle` direkt in einem API-Aufruf nutzen? | **Nicht belegt.** Beschrieben ist das nur für den fal-Agenten und die Eingabefelder auf fal. ANH gibt deshalb die Bilder selbst mit. |
| Voraussetzung? | „Assets“ muss im selben Konto eingeschaltet sein, zu dem der Schlüssel gehört. Persönliches Konto und Team haben getrennte Bibliotheken. |
| Bleiben die Bilder erhalten? | **Nicht garantiert.** Eine gespeicherte Figur hält ihre Dateien nicht am Leben; abgelaufene Dateien sind weg. ANH muss die Bilder kopieren, nicht verlinken. |
| Eigene LoRA per API verwenden? | **Ja**, bei Modellen mit Feld `loras`: `path` ist eine Internetadresse oder eine Hugging-Face-Kennung, `scale` 0 bis 4. Belegt für FLUX.2 (Bild, höchstens 3) und MiniMax H3 (Video aus Referenzen). |
| Bei fal trainierte LoRA übernehmen? | **Ja, über ihre Adresse:** Das Training liefert `diffusers_lora_file` mit einer URL. Eine API, die alle früher trainierten LoRAs auflistet, habe ich nicht gefunden. fal rät, die Datei selbst zu sichern. |
| LoRA bei OmniHuman oder Fabric? | Nicht gefunden. Der Weg führt über ein Bild (Abschnitt 5). |

Das berichtigt die Recherche vom 01.12.2026, die gespeicherte Figuren bei fal nicht gefunden hatte.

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

## 6. Aufträge (Vorschlag: Version 1.2)

| Zeile | Inhalt | Größe | Abhängig |
|---|---|---|---|
| **I-A** fal-Verbindung und Import | Verbindung, Figuren ins Team, Sammlungen ins Studio | M | – |
| **I-B** LoRA-Import | Datei oder Adresse an der Person, Porträts erzeugen und auswählen, Limit je Tag | L | I-A |
| **I-C** fal als Avatar-Dienst | Treiber für OmniHuman 1.5 und/oder Fabric 1.0 über die vorhandene Schnittstelle | L | I-A; Kostentest nur nach Freigabe von Peter |

I-C ist nicht ausdrücklich gewünscht, gehört aber dazu: Ohne den Treiber nutzt ANH importierte Figuren nur als Standbild oder mit der einfachen Mundbewegung.

**Vor dem Bau mit einem echten fal-Konto prüfen** (nur lesend, kostenlos erwartet, nicht belegt): ob die Figuren von Peter in „fal Assets“ liegen und nicht in einem älteren Werkzeug, und ob die Bildadressen abrufbar sind.

**Abnahme:** Mit nachgestellten fal-Antworten wird eine Figur mit Bildern ins Team und ein Sammlungsbild ins Studio übernommen; beide bleiben nutzbar, wenn die Quelle verschwindet. Eine `.ckpt`-Datei und eine als `.safetensors` getarnte andere Datei werden abgelehnt. Der Schlüssel erscheint nirgends im Frontend. Ohne Limit wird kein Bild erzeugt.

## Quellen

Gelesen am 29.12.2026 über einen Abrufdienst, teils gespeicherte Fassungen von Oktober und November 2026:

- https://fal.ai/docs/documentation/assets/entities und `/assets/entities/using`, `/assets/api`, `/assets/access`, `/assets/retention`
- https://fal.ai/docs/platform-apis/v1/assets und `/assets/characters`, `/assets/characters/get`
- https://fal.ai/docs/documentation/agent/sdk/library
- https://fal.ai/docs/documentation/model-apis/media-expiration
- https://fal.ai/models/fal-ai/flux-2/lora/api, https://fal.ai/models/fal-ai/flux-2-trainer/api, https://fal.ai/models/minimax/h3/reference-to-video/lora/api
- https://fal.ai/learn/serverless/how-to-deploy-a-lora-as-an-api
