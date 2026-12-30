# autonewshost

WordPress-Plugin, das Meldungen aus eigenen Quellen sammelt, quellenübergreifend prüft und als Beiträge veröffentlicht. Aus den geprüften Meldungen macht es automatisch Nachrichtensendungen: Skripte, Sprachausgabe, Untertitel und Quellenangaben, mit sichtbarer KI-Kennzeichnung. Der Nachrichtenteil stammt aus dem Plugin [Factchecker (Cross-Source Fact Check)](https://github.com/ploeffler/factchecker) und ersetzt es.

**Download:** `autonewshost.zip` von der [neuesten Release](https://github.com/ploeffler/autonewshost/releases/latest). Installierte Versionen ab 1.0 bekommen neue Versionen auf der Plugin-Seite von WordPress angeboten. Umgesetzt sind Sammeln und Prüfen von Meldungen, das Redaktionssystem im Frontend, Redaktionen, Sendungen, Freigabe, Erzeugung, Folgenseiten, Telegram, weitere Social-Kanäle und Feeds. Einrichtung und Bedienung: [Dokumentation](docs/README.md).

Die frühere Python-Anwendung („PersonalNewsHost“) wird nicht weiterentwickelt. Sie ist unter dem Tag `python-0.2` gesichert und liegt im Ordner `legacy/`.

## Voraussetzungen

- WordPress 6.5 oder neuer, PHP 8.1 oder neuer
- eine KI-Verbindung (eigener Schlüssel oder eigener Server) mit Tageslimit, für Audio und Video OpenHands oder Piper

Version 1.0.0 brauchte für Sendungen noch Factchecker. Ab Version 1.1.0 ist kein weiteres Plugin nötig; vorhandene Daten [werden übernommen](docs/installation.md#von-factchecker-wechseln).

## Docker und Portainer

Fertige Images für WordPress mit autonewshost, dem Theme Blocksy und HTTPS über Caddy liegen öffentlich in der GitHub-Registry: `ghcr.io/ploeffler/autonewshost` und `ghcr.io/ploeffler/autonewshost-caddy`. Anleitung: [Portainer-Stack mit HTTPS](docs/portainer.md).

Die neuesten Images enthalten Version 1.2, die nächsten erscheinen mit Version 2.0. Dazwischen aktualisiert sich das Plugin im laufenden Stack über WordPress ([Updates](docs/portainer.md#updates)).

## Lizenz

[GPL-3.0-or-later](LICENSE). Drittkomponenten und Modelle: [docs/lizenzen.md](docs/lizenzen.md).

Die [Nutzungsrichtlinie](NUTZUNGSRICHTLINIE.md) ist ein Hinweis zur verantwortungsvollen Nutzung der erzeugten Inhalte (keine Gefährdung Minderjähriger, keine Hetze, keine Desinformation, keine Nachahmung echter Personen; KI-Kennzeichnung und Quellen bleiben sichtbar). Sie ist keine Lizenzbedingung. Wer die Software betreibt, ist für die veröffentlichten Inhalte selbst verantwortlich.

## Weiterentwicklung

Einstieg: [`START.md`](START.md), Arbeitsregeln: [`docs/guide/arbeitsregeln.md`](docs/guide/arbeitsregeln.md).
