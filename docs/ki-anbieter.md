# KI-Anbieter und Kosten

AutoNewsHost braucht für das Prüfen der Meldungen und das Schreiben der Sprechtexte ein Konto bei einem KI-Anbieter. Diese Seite vergleicht fünf Anbieter. Eingetragen wird der Schlüssel im Backend unter **AutoNewsHost → Verbindungen**, siehe [Installation](installation.md#verbindungen). Google Gemini und OpenRouter haben ab Version 1.3 eine eigene Verbindung.

- **Preise:** in US-Dollar ohne Steuern. Beim Modell steht zuerst der Preis für eine Million Token Eingabe, dann für eine Million Token Ausgabe.
- **Abo:** Ein Abo ist bei keinem dieser Anbieter nötig. Unter *Abo* steht, welches Guthaben für die Schnittstelle (API) manche Abos je Monat enthalten.
- **Stand:** Jede Angabe nennt ihre offizielle Quelle und den Tag, an dem sie dort nachgesehen wurde. Was sich dort nicht belegen ließ, steht als „nicht bestätigt“ da. Es gilt immer, was der Anbieter auf seiner Seite nennt.
- **Tageslimit:** Kostenpflichtige KI läuft in AutoNewsHost nur mit einem Tageslimit an der Verbindung.

Welche Daten ein Anbieter bekommt, steht in [datenschutz.md](datenschutz.md).

## Vergleich

<!-- ki-anbieter:start (erzeugt von bin/ki-anbieter.py, nicht von Hand ändern) -->

| Anbieter | Deckt ab | Mindestaufladung | Kostenlos | Vorausgewähltes Modell | EU |
| --- | --- | --- | --- | --- | --- |
| **OpenHands** | Texte, Videos | offen (nicht bestätigt) | freie Modelle<br>`openhands/deepseek-v4.1-flash`<br>`openhands/deepseek-v4-flash` | `openhands/deepseek-v4.1-flash`<br>kostenlos | offen (nicht bestätigt) |
| **Claude (Anthropic)** | Texte | 5 USD | nein | `claude-sonnet-5-5`<br>2 USD / 10 USD | nutzbar |
| **OpenAI** | Texte | 5 USD | offen (nicht bestätigt) | `gpt-6.1-terra`<br>1 USD / 5 USD | nutzbar |
| **Google Gemini** | Texte | 5 USD | Gratisstufe<br>`gemini-helium`<br>`gemini-4-hydrogen`<br>`gemini-3.8-flash` | `gemini-helium`<br>1,50 USD / 7,50 USD | nur bezahlte Stufe |
| **OpenRouter** | Texte | 5 USD | freie Modelle<br>`openrouter/free` | `openai/gpt-6.1-terra`<br>1 USD / 5 USD | Verarbeitung in Europa nur mit Business |

### OpenHands

| Angabe | Wert | Erklärung | Stand | Quelle, geprüft am |
| --- | --- | --- | --- | --- |
| Deckt ab | Texte, Videos | Meldungen prüfen, Sprechtexte schreiben, Ton, Video und Kurzvideos erzeugen. | bestätigt | [Quelle](https://github.com/ploeffler/autonewshost/blob/main/docs/renderer.md), 30.12.2026 |
| Mindestaufladung | offen | Für den API-Schlüssel, den AutoNewsHost braucht, nennt die Dokumentation keine Mindestaufladung. 10 USD verlangt sie nur für den „LLM Key“, den AutoNewsHost nicht braucht. Ob ein neues Konto ganz ohne Guthaben auskommt, ist nicht belegt. | **nicht bestätigt** | [Quelle](https://docs.openhands.dev/openhands/usage/settings/api-keys-settings), 30.12.2026 |
| Kostenlos | freie Modelle<br>`openhands/deepseek-v4.1-flash`<br>`openhands/deepseek-v4-flash` | Zwei Modelle sind kostenlos, aber nur über OpenHands Cloud (app.all-hands.dev), nicht auf eigenen Servern. Der Anbieter kann das jederzeit ändern. | bestätigt | [Quelle](https://docs.openhands.dev/openhands/usage/llms/openhands-llms), 30.12.2026 |
| Vorausgewähltes Modell | `openhands/deepseek-v4.1-flash`<br>kostenlos | Kostenlos über OpenHands Cloud. Andere Modelle kosten Guthaben. | bestätigt | [Quelle](https://docs.openhands.dev/openhands/usage/llms/openhands-llms), 30.12.2026 |
| Abo | kein Guthaben enthalten | Die Preisseite nennt kein Abo für einzelne Personen in OpenHands Cloud, nur die kostenlose Fassung zum Selbstbetreiben, Teams und Enterprise. | bestätigt | [Quelle](https://www.openhands.dev/pricing), 30.12.2026 |
| EU | offen | Keine Angabe zu Einschränkungen in der EU gefunden. | **nicht bestätigt** | [Quelle](https://docs.openhands.dev/openhands/usage/cloud/openhands-cloud), 30.12.2026 |
| Schlüssel | <https://app.all-hands.dev/settings/api-keys> | Settings → API Keys → Create API Key. Nicht den „LLM Key“ auf derselben Seite nehmen. | bestätigt | [Quelle](https://docs.openhands.dev/openhands/usage/cloud/cloud-api), 30.12.2026 |
| Guthaben | <https://app.all-hands.dev/settings/billing> | Settings → Billing. | bestätigt | [Quelle](https://docs.openhands.dev/openhands/usage/settings/api-keys-settings), 30.12.2026 |
| Basisadresse | <https://app.all-hands.dev> | Adresse von OpenHands Cloud. Ein eigener Server hat eine eigene Adresse. | bestätigt | [Quelle](https://docs.openhands.dev/openhands/usage/cloud/cloud-api), 30.12.2026 |

### Claude (Anthropic)

| Angabe | Wert | Erklärung | Stand | Quelle, geprüft am |
| --- | --- | --- | --- | --- |
| Deckt ab | Texte | Meldungen prüfen und Sprechtexte schreiben. Ton und Video brauchen einen eigenen Weg. | bestätigt | [Quelle](https://github.com/ploeffler/autonewshost/blob/main/docs/installation.md), 30.12.2026 |
| Mindestaufladung | 5 USD | Guthaben wird im Voraus gekauft, mindestens 5 USD. | bestätigt | [Quelle](https://platform.claude.com/docs/en/about-claude/pricing), 30.12.2026 |
| Kostenlos | nein | Keine Gratisstufe, keine Probezeit und kein Startguthaben für neue Konten. | bestätigt | [Quelle](https://platform.claude.com/docs/en/about-claude/pricing), 30.12.2026 |
| Vorausgewähltes Modell | `claude-sonnet-5-5`<br>2 USD / 10 USD | Voreinstellung für die Prüfung. | bestätigt | [Quelle](https://platform.claude.com/docs/en/about-claude/pricing), 30.12.2026 |
| Abo | Max: 100 USD<br>Ultra: 200 USD<br>Team, Standard-Platz: 20 USD<br>Team, Premium-Platz: 100 USD | Monatliches API-Guthaben, das man in den Einstellungen von claude.ai mit der Console verknüpfen muss; bei Team zusammen höchstens 500 USD. Free, Pro und Enterprise enthalten keines. Ein Abo ist nicht nötig. | bestätigt | [Quelle](https://platform.claude.com/docs/en/about-claude/api-credits-for-subscribers), 30.12.2026 |
| EU | nutzbar | Alle EU-Länder stehen auf der Liste der unterstützten Länder. | bestätigt | [Quelle](https://platform.claude.com/docs/en/api/supported-regions), 30.12.2026 |
| Schlüssel | <https://platform.claude.com/keys/api-keys> | Der Schlüssel wird nur einmal vollständig angezeigt. | bestätigt | [Quelle](https://platform.claude.com/docs/en/get-api-key), 30.12.2026 |
| Guthaben | <https://platform.claude.com/spending/billing> | Nötig ist die Rolle Admin oder Billing. Guthaben verfällt nach einem Jahr und wird nicht erstattet. | bestätigt | [Quelle](https://support.claude.com/en/articles/8977456-how-do-i-pay-for-my-claude-api-usage), 30.12.2026 |
| Basisadresse | <https://api.anthropic.com> | Im Plugin fest eingestellt. | bestätigt | [Quelle](https://platform.claude.com/docs/en/api/overview), 30.12.2026 |

### OpenAI

| Angabe | Wert | Erklärung | Stand | Quelle, geprüft am |
| --- | --- | --- | --- | --- |
| Deckt ab | Texte | Meldungen prüfen und Sprechtexte schreiben. Ton und Video brauchen einen eigenen Weg. | bestätigt | [Quelle](https://github.com/ploeffler/autonewshost/blob/main/docs/installation.md), 30.12.2026 |
| Mindestaufladung | 5 USD | Guthaben wird im Voraus gekauft, mindestens 5 USD. Es verfällt nach einem Jahr. Die automatische Aufladung ist beim Einrichten eingeschaltet und lässt sich dort abschalten. | bestätigt | [Quelle](https://help.openai.com/en/articles/8264644-setting-up-and-managing-prepaid-api-billing), 30.12.2026 |
| Kostenlos | offen | Die Dokumentation nennt eine Stufe „Free“, aber nicht, welche Modelle sie umfasst. | **nicht bestätigt** | [Quelle](https://developers.openai.com/api/docs/guides/rate-limits), 30.12.2026 |
| Vorausgewähltes Modell | `gpt-6.1-terra`<br>1 USD / 5 USD | Voreinstellung für die Prüfung. | bestätigt | [Quelle](https://developers.openai.com/api/docs/models/gpt-6.1-terra), 30.12.2026 |
| Abo | ChatGPT Pro (100 USD): 100 USD<br>ChatGPT Pro (200 USD): 200 USD<br>ChatGPT Pro (500 USD): 500 USD<br>ChatGPT Business, Standard-Platz: 20 USD<br>ChatGPT Business, Premium-Platz: 100 USD | Monatliches API-Guthaben, das man einmal mit einer API-Organisation verknüpfen muss; bei Business zusammen höchstens 500 USD. Für andere Abos nennt die Seite keines. Ein Abo ist nicht nötig. | bestätigt | [Quelle](https://developers.openai.com/api/docs/guides/chatgpt-api-credits), 30.12.2026 |
| EU | nutzbar | Alle EU-Länder stehen auf der Liste der unterstützten Länder. | bestätigt | [Quelle](https://developers.openai.com/api/docs/supported-countries), 30.12.2026 |
| Schlüssel | <https://platform.openai.com/api-keys> | Für den ersten Schlüssel wird eine Handynummer zur Bestätigung verlangt. | bestätigt | [Quelle](https://developers.openai.com/api/docs/quickstart), 30.12.2026 |
| Guthaben | <https://platform.openai.com/settings/organization/billing/overview> | Einstellungen der Organisation → Billing. | bestätigt | [Quelle](https://developers.openai.com/api/docs/quickstart), 30.12.2026 |
| Basisadresse | <https://api.openai.com/v1> | Im Plugin fest eingestellt. | bestätigt | [Quelle](https://developers.openai.com/api/docs/quickstart), 30.12.2026 |

### Google Gemini

| Angabe | Wert | Erklärung | Stand | Quelle, geprüft am |
| --- | --- | --- | --- | --- |
| Deckt ab | Texte | Meldungen prüfen und Sprechtexte schreiben. Ton und Video brauchen einen eigenen Weg. | bestätigt | [Quelle](https://github.com/ploeffler/autonewshost/blob/main/docs/installation.md), 30.12.2026 |
| Mindestaufladung | 5 USD | Für die bezahlte Stufe wird im Voraus gekauft, meist mindestens 5 USD; Google kann beim ersten Kauf mehr verlangen. | bestätigt | [Quelle](https://aistudio.google.com/docs/billing), 30.12.2026 |
| Kostenlos | Gratisstufe<br>`gemini-helium`<br>`gemini-4-hydrogen`<br>`gemini-3.8-flash` | Gratisstufe mit niedrigeren Grenzen für bestimmte Modelle, hier eine Auswahl. Für die EU siehe dort. | bestätigt | [Quelle](https://aistudio.google.com/docs/pricing), 30.12.2026 |
| Vorausgewähltes Modell | `gemini-helium`<br>1,50 USD / 7,50 USD | Preis der bezahlten Stufe. | bestätigt | [Quelle](https://aistudio.google.com/docs/pricing), 30.12.2026 |
| Abo | Google AI Pro: 10 USD<br>Google AI Ultra 5x: 40 USD<br>Google AI Ultra 20x: 100 USD | Monatliches Guthaben, das man in AI Studio einlösen muss; nur für persönliche Google-Konten und nur, solange auch bezahltes Guthaben vorhanden ist. Ein Abo ist nicht nötig. | bestätigt | [Quelle](https://aistudio.google.com/learn/claim-google-ai-plan-credits-in-ai-studio), 30.12.2026 |
| EU | nur bezahlte Stufe | Wer eine Anwendung für Personen im EWR, in der Schweiz oder im Vereinigten Königreich bereitstellt, darf nur die bezahlte Stufe verwenden. | bestätigt | [Quelle](https://aistudio.google.com/docs/terms), 30.12.2026 |
| Schlüssel | <https://aistudio.google.com/api-keys> | Schlüssel in Google AI Studio. | bestätigt | [Quelle](https://aistudio.google.com/docs/billing), 30.12.2026 |
| Guthaben | <https://aistudio.google.com/billing> | Abrechnung in Google AI Studio. | bestätigt | [Quelle](https://aistudio.google.com/docs/billing), 30.12.2026 |
| Basisadresse | <https://generativelanguage.googleapis.com/v1beta/openai/> | OpenAI-kompatible Schnittstelle, laut Google noch Beta. | bestätigt | [Quelle](https://aistudio.google.com/docs/openai), 30.12.2026 |

### OpenRouter

| Angabe | Wert | Erklärung | Stand | Quelle, geprüft am |
| --- | --- | --- | --- | --- |
| Deckt ab | Texte | Meldungen prüfen und Sprechtexte schreiben. Ton und Video brauchen einen eigenen Weg. | bestätigt | [Quelle](https://github.com/ploeffler/autonewshost/blob/main/docs/installation.md), 30.12.2026 |
| Mindestaufladung | 5 USD | Mindestens 5 USD je Kauf, dazu eine Gebühr. | bestätigt | [Quelle](https://openrouter.ai/terms), 30.12.2026 |
| Kostenlos | freie Modelle<br>`openrouter/free` | Freie Modelle mit zusammen 50 Anfragen am Tag, ab 10 gekauften Credits 1000. Laut OpenRouter meist nicht für den Dauerbetrieb geeignet. | bestätigt | [Quelle](https://openrouter.ai/docs/faq), 30.12.2026 |
| Vorausgewähltes Modell | `openai/gpt-6.1-terra`<br>1 USD / 5 USD | Dasselbe Modell wie bei OpenAI, zum selben Preis. OpenRouter vermittelt viele weitere. | bestätigt | [Quelle](https://openrouter.ai/api/v1/models), 30.12.2026 |
| Abo | kein Guthaben enthalten | Kein Abo mit enthaltenem Guthaben, bezahlt wird nach Verbrauch. | bestätigt | [Quelle](https://openrouter.ai/pricing), 30.12.2026 |
| EU | Verarbeitung in Europa nur mit Business | Verarbeitung nur in Europa gibt es über eu.openrouter.ai mit dem Tarif Business (8 % Gebühr auf Guthaben). | bestätigt | [Quelle](https://openrouter.ai/business/eu), 30.12.2026 |
| Schlüssel | <https://openrouter.ai/keys> | Seite „API Keys“. | bestätigt | [Quelle](https://openrouter.ai/docs/api_reference/authentication), 30.12.2026 |
| Guthaben | <https://openrouter.ai/settings/credits> | Bei Kartenzahlung kommen 5,5 % Gebühr dazu, mindestens 0,80 USD. | bestätigt | [Quelle](https://openrouter.ai/docs/faq), 30.12.2026 |
| Basisadresse | <https://openrouter.ai/api/v1> | OpenAI-kompatible Schnittstelle. | bestätigt | [Quelle](https://openrouter.ai/docs/quickstart), 30.12.2026 |

<!-- ki-anbieter:ende -->

## Angaben ändern

Die Tabellen entstehen aus [`data/ki-anbieter.json`](../plugin/autonewshost/data/ki-anbieter.json); das Plugin liest dieselbe Datei. Nach einer Änderung dort `bin/ki-anbieter.py` ausführen. `bin/ki-anbieter.py --check` meldet, wenn Datei und Seite nicht zusammenpassen; die Unit-Tests führen das mit aus.
