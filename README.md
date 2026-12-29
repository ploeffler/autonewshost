# autonewshost

WordPress-Plugin, das Meldungen aus eigenen Quellen sammelt, quellenübergreifend prüft und als Beiträge veröffentlicht. Aus den geprüften Meldungen macht es automatisch Nachrichtensendungen: Skripte, Sprachausgabe, Untertitel und Quellenangaben, mit sichtbarer KI-Kennzeichnung. Der Nachrichtenteil stammt aus dem Plugin [Factchecker (Cross-Source Fact Check)](https://github.com/ploeffler/factchecker) und ersetzt es.

**Status:** Version 1.1.0, Download als `autonewshost.zip` von der [neuesten Release](https://github.com/ploeffler/autonewshost/releases/latest). Umgesetzt sind Sammeln und Prüfen von Meldungen, das Redaktionssystem im Frontend, Redaktionen, Sendungen, Freigabe, Erzeugung, Folgenseiten, Telegram, weitere Social-Kanäle und Feeds nach der [Feinplanung](docs/guide/neustart/feinplanung-1.1.md). Einrichtung und Bedienung: [docs/](docs/README.md). Der frühere Python-Stand ist unter dem Tag `python-0.2` gesichert und liegt im Ordner `legacy/`.

## Voraussetzungen

- WordPress 6.5 oder neuer, PHP 8.1 oder neuer
- eine KI-Verbindung (eigener Schlüssel oder eigener Server) mit Tageslimit, für Audio und Video OpenHands oder Piper

Version 1.0.0 brauchte für Sendungen noch Factchecker. Ab Version 1.1.0 ist kein weiteres Plugin nötig; vorhandene Daten [werden übernommen](docs/installation.md#von-factchecker-wechseln).

## Lizenz

[GPL-3.0-or-later](LICENSE). Drittkomponenten und Modelle: [docs/lizenzen.md](docs/lizenzen.md).

Die [Nutzungsrichtlinie](NUTZUNGSRICHTLINIE.md) ist ein Hinweis zur verantwortungsvollen Nutzung der erzeugten Inhalte (keine Gefährdung Minderjähriger, keine Hetze, keine Desinformation, keine Nachahmung echter Personen; KI-Kennzeichnung und Quellen bleiben sichtbar). Sie ist keine Lizenzbedingung. Wer die Software betreibt, ist für die veröffentlichten Inhalte selbst verantwortlich.

## Weiterentwicklung

Einstieg: [`START.md`](START.md), Arbeitsregeln: [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md).
