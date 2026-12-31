# Anchor erstellen: vom Text zur sprechenden Person

Der Assistent **Anchor erstellen** führt in sechs Schritten von einer Beschreibung zu einer erfundenen Person mit Bild, Kleidung, Stimme und Probevideo. Man muss keinen Text für die KI schreiben, kann ihn aber überall ansehen und ändern.

**Zu finden** unter **Redaktion → Team** über **Anchor erstellen**, auf der Seite **Mitglied hinzufügen** und bei einer vorhandenen Moderation über **Neues Bild, Kleidung oder Probevideo**. Nötig ist das Recht, das virtuelle Personal der Redaktion zu verwalten (siehe [rechte-und-rollen.md](rechte-und-rollen.md)).

## Voraussetzungen

| Für | Nötig |
|---|---|
| Bilder erzeugen | eine fal-Verbindung sowie Tages- und Monatsgrenze, beides von der Administration eingerichtet ([fal.md](fal.md)) |
| Hörprobe | Piper mit einer Stimme in der Sprache der Redaktion auf dem Server ([sprachen.md](sprachen.md)) |
| Probevideo | der Avatar-Dienst fal mit Modell, Preis und Tageslimit ([avatare.md](avatare.md)) und ffmpeg mit `drawtext` |

Ohne fal bleiben eigenes Bild und Stimme.

Die Administration kann statt eines neuen Bilds auch **Aus fal wählen**: eine gespeicherte Figur oder Bilder aus einer Sammlung ([fal.md](fal.md#bilder-aus-sammlungen)). Sie gehen direkt an eine neue oder vorhandene Person im Team, nicht in den Entwurf. Von der Seite der Person aus geht es mit **Neues Bild, Kleidung oder Probevideo** weiter.

Ist in der fal-Verbindung **Studios und Personen bei fal ablegen** eingeschaltet, stehen dort zuerst die Figuren, die mit Personen der Redaktion verknüpft sind, und die Bilder aus der Sammlung der Redaktion. **Alle anzeigen** führt zum ganzen Konto. Eine gewählte Figur wird mit der Person **verknüpft**, auch ohne neue Bilder: Sie ist danach der Eintrag der Person bei fal, und ANH legt keinen zweiten an. Hat die Person schon einen anderen Eintrag, fragt ANH, ob gewechselt wird; der bisherige bleibt bei fal abgelegt. Name, Aussehen und Bilder der Person gehen danach an die verknüpfte Figur. Weichen Name oder Aussehen ab, fragt ANH vorher auf der Seite der Person, welche Fassung gilt. Ist die Figur schon eine Person in einer anderen Redaktion, kommt deren Stimme des Avatar-Dienstes mit, wenn die Person noch keine hat ([fal.md](fal.md#stimme-einer-person)).

## Die Schritte

1. **Beschreiben:** Name, Alter, Person, Haare, Kleidung, Ausstrahlung, Licht und Format. Zu jedem Feld gibt es Vorschläge zum Anklicken, eigene Worte gehen auch.
2. **Bild:** Ein Auftrag liefert **ein** Übersichtsbild mit drei oder vier Vorschlägen. Ein Klick auf die Nummer setzt den Rahmen, der kostenlos ausgeschnitten wird. Sind die Vorschläge nicht sauber getrennt, lässt sich der Rahmen verschieben. Danach kann man die Person als eigenes, großes Bild **ausarbeiten** lassen. Stattdessen geht ein eigenes Bild.
3. **Kleidung:** Aus dem gewählten Bild entsteht eines mit anderer Kleidung, das Gesicht bleibt. Je Sendung lässt sich ein anderes Bild wählen. Ohne Auswahl gilt das Bild der Person, ebenso, wenn das gewählte Bild gelöscht wurde.
4. **Stimme:** dieselbe Auswahl wie auf der Teamseite, mit Hörprobe. Die Stimme des Avatar-Dienstes ändert nur, wer die Einstellungen ändern darf. Sie spricht, wenn der Server nicht selbst sprechen kann oder wenn sie für die Person eingeschaltet ist. Tempo, Tonlage, Stimmung und diesen Schalter gibt es nach dem Übernehmen auf der Seite der Person ([avatare.md](avatare.md#stimme-je-person)).
5. **Probevideo:** Der Text **Ausdruck und Bewegung** bestimmt, wie die Person beim Sprechen wirkt. Das Video dauert 5 bis 10 Sekunden.
6. **Übernehmen:** Erst dieser Klick legt die Person an oder ändert sie. Ist der Avatar-Dienst nicht einsatzbereit, danach auf der Seite der Person prüfen, ob der Mund richtig sitzt. Fehlen Seitenansicht oder ganze Figur, lassen sie sich im Schritt „Bild“ als Übersichtsbild bestellen und ausschneiden (siehe [Digitale Figur](avatare.md#digitale-figur-mehrere-bilder-bei-minimax-h3-max)).

Bis dahin ist alles ein **Entwurf**. Man kann die Seite jederzeit schließen und unter **Anchor erstellen** weitermachen. Je Redaktion sind 20 Entwürfe möglich. **Entwurf verwerfen** löscht das Probevideo; Bilder bleiben in der Mediathek.

## Mit einer LoRA beginnen

Wer eine erfundene Person schon als LoRA-Datei hat, beginnt auf der Startseite des Assistenten mit **Mit einer LoRA beginnen** oder importiert sie bei einer vorhandenen Moderation im Abschnitt **LoRA**.

1. **Importieren:** Name bei Hugging Face, Adresse oder Datei, dazu Basismodell, Auslösewort, Stärke und beide Lizenzen. Ohne Bestätigung des Nutzungsrechts wird nichts gespeichert.
2. **Porträts erstellen:** Im Schritt **Bild** entstehen zwei bis vier Vorschläge in einem Auftrag. Der gezeigte Preis gilt für alle zusammen. Die Beschreibung kommt aus den Feldern und dem Senderstil, das Auslösewort stellt ANH voran.
3. **Wählen:** Danach geht es weiter wie sonst. Bis zum letzten Schritt ändert sich an der Person nichts.

Jede Moderation hat höchstens eine LoRA; eine neue ersetzt die alte. **LoRA entfernen** und das Löschen der Person entfernen auch die Datei bei ANH, das Verwerfen eines Entwurfs nur die einer neuen Person. Übernommene Bilder bleiben. Unbekannte Basismodelle werden gespeichert, sind aber **noch nicht nutzbar**. Einzelheiten zu Dateien, Basismodellen und dem Speicher von fal: [fal.md](fal.md#lora-einer-person).

## Was es kostet

- Jeder bezahlte Schritt zeigt vorher seinen Preis und braucht einen eigenen Klick. Ist der Preis unbekannt oder inzwischen höher, keine Grenze gesetzt oder eine erreicht, wird nichts bestellt.
- **Bilder** zählen zu den Grenzen für Bilder aus fal, das **Probevideo** zum Tageslimit des Avatar-Dienstes und zur Grenze der fal-Verbindung. In der Nutzung steht es mit dem Zweck `anchor_test`.
- Beim Probevideo ist der gezeigte Preis der höchste für 10 Sekunden. Abgerechnet wird nach der Länge des Tons.
- Ausschneiden, eigenes Bild, Hörprobe und Kleidung je Sendung kosten nichts.
- **Nichts wird doppelt bezahlt:** Ein Auftrag geht genau einmal hinaus. Ist unklar, ob fal ihn angenommen hat, zählt er als bezahlt und wird nicht wiederholt. Fehlt nur das fertige Bild oder Video, holt **Erneut abholen** es kostenlos.

## Nur erfundene Personen

Die Felder und Texte dürfen niemanden Echten nennen oder zum Vorbild nehmen; „sieht aus wie …“ mit einem Namen wird abgelehnt. Jeder Auftrag endet mit „Not resembling any real person.“, auch wenn man den Text selbst geändert hat. Wer ein eigenes Bild hochlädt, bestätigt die Rechte und dass keine reale Person ohne Einwilligung zu sehen ist.

Ist in der fal-Verbindung **Studios und Personen bei fal ablegen** eingeschaltet, fragt die Seite der Person, ob sie erfunden oder echt ist. Erst mit der Antwort kommt sie in die Bibliothek von fal, eine echte Person nur mit Einwilligung, für die Stimme mit einer eigenen ([fal.md](fal.md#personen-dauerhaft-bei-fal-ablegen)).

Das Probevideo trägt die sichtbare KI-Kennzeichnung und einen Vermerk in der Datei. Beides lässt sich nicht abschalten. Es erscheint nie öffentlich und liegt nicht in der Mediathek.

## Tipps für gute Texte

- Englisch wirkt am besten. Die Vorschläge setzen von selbst englische Wendungen ein.
- Ein geänderter **Text für die KI** folgt den Feldern nicht mehr. **Wieder aus den Feldern bauen** macht das rückgängig.
- Der Senderstil kommt immer dazu, bei neuer Kleidung nur seine Regeln und Verbote.
- Der Mund soll auf dem Bild geschlossen, das Gesicht ganz sichtbar sein.
- **Ausdruck und Bewegung** beschreibt nur Mimik und Bewegung, etwa: *Warm, slight smile, relaxed head movement, eyebrows lift softly on emphasis.* Kleidung und Hintergrund stehen schon im Bild.

## Für die Entwicklung

- Klassen in `src/Anchor/`: `Wizard` (Rechte und Ablauf), `Draft`, `Prompts`, `Pictures`, `TestVideo`, `Outfits`, `Lora`. Routen unter `/redaktion/anchor`.
- **`anh_motion_prompt`** am Teammitglied: Ausdruck und Bewegung beim Sprechen, höchstens 600 Zeichen. Lesen mit `Newsroom\Repository::motion_prompt( $id )`.
- **`_anh_outfits`** am Teammitglied: Sendung => Anhang. `Outfits` setzt es über `anh_render_presenter` und `anh_render_co_presenters` mit Priorität 30 in den Auftrag, nach `Looks`.
- **`_anh_lora`** am Teammitglied: Nummer der LoRA. Die Angaben stehen in der Option `anh_lora_<nummer>`, siehe `Fal\Loras`.
- Wiederverwenden: `anhRedaktion.anchor.Lora( { member, onSaved } )` zeigt die LoRA einer Person. Verweis auf `#/anchor`, `#/anchor/person/<id>`, oder die Schritte selbst mit `anhRedaktion.anchor.Wizard( { id, step, href, onDone, onDiscard, header } )`.

## Wenn die Inhaltsprüfung ablehnt

fal und manche Modelle prüfen Bild, Text und Ton selbst. Lehnen sie ab, antwortet fal mit HTTP 422 und `content_policy_violation` ([Fehler bei fal](https://fal.ai/docs/documentation/model-apis/errors#content_policy_violation)). ANH schaltet diese Prüfung nicht ab und umgeht sie nicht.

- **Endgültig:** Das Ergebnis wird nicht erneut abgeholt, es gibt kein **Erneut abholen**, und nichts wird von selbst neu bestellt.
- **Wer abgelehnt hat:** Bei `model_moderated` nennt die Meldung das Modell, sonst fal.ai. Gründe nennt sie, soweit fal welche liefert. Dazu steht die Auftragsnummer bei fal, etwa für eine Rückfrage beim Dienst.
- **Was man tun kann:** Bild oder Text ändern, ein anderes Modell einstellen oder beim Dienst nachfragen. Beim Probevideo weist ANH darauf hin, solange Bild, Text, Stimme, Bewegung und Modell unverändert sind.
- **Kosten:** Wurde der Auftrag angenommen und erst danach abgelehnt, rechnet ANH den Preis vorsichtshalber an, auch an den Grenzen. Ob fal ihn berechnet, steht in der Abrechnung bei fal. Wird schon die Bestellung abgelehnt, zählt nichts.

Das gilt für Probevideo, Folgen, Clips zu einer Meldung, Sprachausgabe und Bilder über fal.
