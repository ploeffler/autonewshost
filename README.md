# autonewshost

WordPress-Plugin, das aus den geprüften Meldungen des Plugins [Factchecker (Cross-Source Fact Check)](https://github.com/ploeffler/factchecker) automatisch erzeugte Nachrichtensendungen macht: Skripte, Sprachausgabe, Untertitel und Quellenangaben, mit sichtbarer KI-Kennzeichnung.

**Status:** Neuaufbau in Entwicklung (Version 0.3.0-dev), noch ohne Release. Die Wellen 0 bis 4 der [Feinplanung](docs/guide/neustart/feinplanung-wp-plugin-bis-1.0.md) sind umgesetzt: Redaktionen, Sendungen, Freigabe, Erzeugung, Folgenseiten, Telegram und Feeds. Einrichtung und Bedienung: [docs/](docs/README.md). Der frühere Python-Stand ist unter dem Tag `python-0.2` gesichert und liegt im Ordner `legacy/`.

## Voraussetzungen

- WordPress 6.5 oder neuer, PHP 8.1 oder neuer
- Das Plugin **Factchecker** (`cross-source-fact-check`) muss installiert und aktiv sein. Ohne es startet autonewshost nicht und zeigt einen Hinweis.

## Lizenz

[GPL-3.0-or-later](LICENSE). Drittkomponenten und Modelle: [docs/lizenzen.md](docs/lizenzen.md).

Die [Nutzungsrichtlinie](NUTZUNGSRICHTLINIE.md) ist ein Hinweis zur verantwortungsvollen Nutzung der erzeugten Inhalte (keine Gefährdung Minderjähriger, keine Hetze, keine Desinformation, keine Nachahmung echter Personen; KI-Kennzeichnung und Quellen bleiben sichtbar). Sie ist keine Lizenzbedingung. Wer die Software betreibt, ist für die veröffentlichten Inhalte selbst verantwortlich.

## Weiterentwicklung

Einstieg: [`START.md`](START.md), Arbeitsregeln: [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md).
