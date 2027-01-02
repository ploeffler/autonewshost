# Dokumentation des Plugins autonewshost

Gilt für die [neueste Release](https://github.com/ploeffler/autonewshost/releases/latest).

- [Installation und erste Sendung](installation.md): Voraussetzungen, Einrichtung, Zeitplan und Takt, virtueller Betrieb
- [KI-Anbieter und Kosten](ki-anbieter.md): Mindestaufladung, freie Modelle, Abos und Adressen von fünf Anbietern
- [Docker und Portainer: fertiger Stack mit HTTPS](portainer.md)
- [Erzeugung: OpenHands und eigener Server](renderer.md): was vor dem ersten echten Lauf zu tun ist
- [Sprachen: Ansagen, Stimmen, Polylang und WPML](sprachen.md)
- [Sendungstypen: Themensendung, Presseschau, Fachgespräch, virtuelle Diskussion](sendungstypen.md)
- [Spezialredakteur: eine feste Logik je Sendungstyp](spezialredakteur.md)
- [Partnerredaktion: Texte anderer Redaktionen](partner.md)
- [Eilmeldungen vorbereiten](eilmeldung.md)
- [Backend: die Seite „AutoNewsHost“ und wohin jede alte Einstellung gezogen ist](backend.md)
- [Rechte, Rollen und Freigabe](rechte-und-rollen.md)
- [Redaktion als App installieren](redaktion-als-app.md): Manifest, Symbole, Installationshinweis und HTTPS
- [REST-Schnittstelle des Redaktionssystems](rest.md)
- Nachrichtenteil, für Entwickler: [Schnittstelle für Fremd-Plugins](newsdesk/api.md), [Filter-Hooks](newsdesk/hooks.md), Blocksy-Hooks für [Startseite](newsdesk/blocksy-startseite.md) und [Einzelbeitrag](newsdesk/blocksy-einzelseite.md)
- [Social-Kanäle: Freigabe, Protokoll und Treiber](social-kanaele.md)
- [Kanal-Treiber: Mastodon, Bluesky und YouTube](social-treiber.md)
- [Avatare und externe Avatar-Dienste](avatare.md)
- [Anchor erstellen: vom Text zur sprechenden Person](moderation.md)
- [Studios, Szenen und Startbilder](studio.md)
- [Figuren und Bilder aus fal](fal.md)
- [Eigene Videos hochladen, freigeben und in Folgen einfügen](eigene-videos.md)
- [Stil der Website und Farben](website-stil.md)
- [KI-Kennzeichnung](ki-kennzeichnung.md)
- [Sicherheitsprüfung vor Version 1.0 und 1.1](sicherheitspruefung.md)
- [Datenschutz: welche Daten wohin gehen](datenschutz.md)
- [Release, ZIP-Dateien und WordPress.org](release.md)
- [Gesamtabnahme für Version 1.6.7: Ergebnisse, Handprüfungen, Offenes](abnahme-1.6.7.md)
- [Gesamtabnahme für Version 1.6.5: Ergebnisse, Handprüfungen, Offenes](abnahme-1.6.5.md)
- [Gesamtabnahme für Version 1.6: Ergebnisse, Handprüfungen, Offenes](abnahme-1.6.md)
- [Gesamtabnahme für Version 1.5: Ergebnisse, Handprüfungen, Offenes](abnahme-1.5.md)
- [Gesamtabnahme für Version 1.4: Ergebnisse, Handprüfungen, Offenes](abnahme-1.4.md)
- [Gesamtabnahme für Version 1.3: Ergebnisse, Handprüfungen, Offenes](abnahme-1.3.md)
- [Gesamtabnahme für Version 1.2: Ergebnisse, Handprüfungen, Offenes](abnahme-1.2.md)
- [Gesamtabnahme für Version 1.1: Ergebnisse, Handprüfungen, Offenes](abnahme-1.1.md)
- [Gesamtabnahme für Version 1.0: Ergebnisse, Handprüfungen, Offenes](abnahme-1.0.md)
- [Render-Skriptpaket](worker.md) und [Lizenzen](lizenzen.md)
- [Videos in der Sandbox eines Anbieters](sandbox.md): gemeinsame Schicht für die kommenden Treiber
- [Kurzvideos (Reels)](reels.md)
- [Clip aus einer Meldung](clips-meldung.md)
- [Newsletter](newsletter.md)

Der Ordner `guide/` enthält die [Arbeitsregeln](guide/arbeitsregeln.md) und die [Pläne](guide/neustart/README.md). Seine übrigen Seiten beschreiben die frühere Python-Anwendung (`legacy/`), gelten **nicht** für das Plugin und tragen oben einen Hinweis darauf; Übersicht: [Wegweiser](guide/index.md).

Menü- und Feldnamen stehen hier so, wie sie die deutsche Oberfläche zeigt. Die Quelltexte sind englisch; welche Sprachen es gibt, steht in [sprachen.md](sprachen.md#oberfläche).
