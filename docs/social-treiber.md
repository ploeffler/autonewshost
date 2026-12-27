# Kanal-Treiber: Mastodon und YouTube

Einstellungen unter **Autonewshost → Social channels** (siehe [social-kanaele.md](social-kanaele.md)). Freigabe durch einen Menschen ist die Voreinstellung.

## Mastodon (und kompatible Server)

Im Konto unter „Entwicklung“ eine Anwendung mit den Rechten `read:accounts`, `write:statuses`, `write:media` anlegen. Serveradresse (`https://…`) und Zugriffstoken eintragen, „Test connection“, Kanal einschalten. Sichtbarkeit: `public` (Voreinstellung), `unlisted` oder `private`. Gesendet werden Text und Link; bei „429“ pausiert der Kanal bis zum Ende der Sperre. Löschen geht über die Liste der Beiträge.

## YouTube (nur Upload)

Einmalig einzurichten:

1. In der Google Cloud Console ein Projekt anlegen und die **YouTube Data API v3** einschalten.
2. Zustimmungsbildschirm einrichten und auf „In Produktion“ stellen. Im Teststatus läuft das Aktualisierungstoken nach sieben Tagen ab.
3. OAuth-Client vom Typ „Webanwendung“ anlegen, Weiterleitung `https://developers.google.com/oauthplayground`.
4. Im [OAuth Playground](https://developers.google.com/oauthplayground) mit eigenen Zugangsdaten den Bereich `https://www.googleapis.com/auth/youtube.upload` freigeben und das Aktualisierungstoken holen.
5. Client-ID, Client-Geheimnis und Aktualisierungstoken eintragen, „Test connection“ (lädt nichts hoch).

Hochgeladen wird nur das Video der Folge, immer als synthetisches Medium gekennzeichnet (`containsSyntheticMedia`), mit Voreinstellung `private`. Uploads aus Projekten ohne Googles Prüfung bleiben privat, auch wenn `public` eingestellt ist. Löschen kann der Treiber nicht: solche Beiträge stehen als „Still online: delete it by hand“ in der Liste. Ist das Kontingent erschöpft, pausiert der Kanal bis Mitternacht kalifornischer Zeit.

## Geplante Beiträge

Für eingeschaltete, vollständig eingerichtete Kanäle legt die [Planung](../plugin/autonewshost/src/Social/Text/Planner.php) Aufträge an. Zum geplanten Zeitpunkt entsteht der Text und geht an das Kanalmodul. Kann ein Auftrag einen Tag lang nicht (nicht freigegeben, Seite nicht öffentlich, Video fehlt, Kanal aus), verfällt er.
