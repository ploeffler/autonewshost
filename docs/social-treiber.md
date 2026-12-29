# Kanal-Treiber: Mastodon, Bluesky und YouTube

Einstellungen unter **AutoNewsHost → Website → Social channels** (siehe [social-kanaele.md](social-kanaele.md)). Freigabe durch einen Menschen ist die Voreinstellung.

## Mastodon (und kompatible Server)

Im Konto unter „Entwicklung“ eine Anwendung mit den Rechten `read:accounts`, `write:statuses`, `write:media` anlegen. Serveradresse (`https://…`) und Zugriffstoken eintragen, „Test connection“, Kanal einschalten. Wird die Serveradresse geändert, verwirft das Plugin das gespeicherte Token; es wird für den neuen Server neu eingegeben. Sichtbarkeit: `public` (Voreinstellung), `unlisted` oder `private`. Gesendet werden Text und Link; bei „429“ pausiert der Kanal bis zum Ende der Sperre. Löschen geht über die Liste der Beiträge.

## Bluesky

In Bluesky unter „Einstellungen → Datenschutz und Sicherheit → App-Passwörter“ ein App-Passwort anlegen (nie das Passwort des Kontos eintragen). Serveradresse (`https://bsky.social`, bei eigenem Server dessen Adresse), Handle und App-Passwort eintragen, „Test connection“, Kanal einschalten. Wird die Serveradresse geändert, verwirft das Plugin das gespeicherte Passwort.

Gesendet werden Text und Link (Link und Hashtags anklickbar), höchstens 300 Zeichen; längere Texte werden abgelehnt, nie gekürzt. Videos (nur MP4) laufen über den Videodienst `video.bsky.app`; das Konto braucht dafür eine bestätigte E-Mail-Adresse, und Bluesky begrenzt Videos je Tag. Bei „429“ pausiert der Kanal bis zum Ende der Sperre. Löschen geht über die Liste der Beiträge.

## YouTube (nur Upload)

Einmalig einzurichten:

1. In der Google Cloud Console ein Projekt anlegen und die **YouTube Data API v3** einschalten.
2. Zustimmungsbildschirm einrichten und auf „In Produktion“ stellen. Im Teststatus läuft das Aktualisierungstoken nach sieben Tagen ab.
3. OAuth-Client vom Typ „Webanwendung“ anlegen, Weiterleitung `https://developers.google.com/oauthplayground`.
4. Im [OAuth Playground](https://developers.google.com/oauthplayground) mit eigenen Zugangsdaten den Bereich `https://www.googleapis.com/auth/youtube.upload` freigeben und das Aktualisierungstoken holen.
5. Client-ID, Client-Geheimnis und Aktualisierungstoken eintragen, „Test connection“ (lädt nichts hoch).

Hochgeladen wird nur das Video der Folge, immer als synthetisches Medium gekennzeichnet (`containsSyntheticMedia`), mit Voreinstellung `private`. Uploads aus Projekten ohne Googles Prüfung bleiben privat, auch wenn `public` eingestellt ist. Löschen kann der Treiber nicht: solche Beiträge stehen als „Still online: delete it by hand“ in der Liste. Ist das Kontingent erschöpft, pausiert der Kanal bis Mitternacht kalifornischer Zeit.

## Woher die Beiträge kommen

Für jede freigegebene Folge und jeden eingeschalteten Kanal schreibt die Planung den Text und reicht ihn beim Kanalmodul ein (siehe [social-kanaele.md](social-kanaele.md)). Für YouTube entsteht der Beitrag erst, wenn die Folge ein Video hat. Fertige Kurzvideos kommen als eigene Beiträge dazu (siehe [reels.md](reels.md)).
