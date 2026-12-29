# Zugänge je Redaktion

Stand 29.12.2026. Nur Planung, kein Code.

## 1. Anlass

**Peter (29.12.2026), im Anschluss an die Frage nach Telegram:** „Ich glaube da brauchen wir ggf auch Redaktions-eigene (zuteilen im backend)“. Verstanden als: eigener Telegram-Bot je Redaktion, vergeben von der Administration unter „Verbindungen“. Verbindlich für Version 1.2 eingeplant (Peter, 29.12.2026), noch nicht zum Bauen freigegeben. Umfang bei anderen Diensten und Regeln unten sind Planung; ob Z-C gebaut wird, ist offen ([Feinplanung 1.2](feinplanung-1.2.md), Abschnitt 5).

## 2. Stand heute

- Es gibt **einen** Telegram-Bot, **einen** Zugang je sozialem Kanal und **einen** Avatar-Dienst für die ganze Website (`Newsdesk\Connections\Services`: „Each service has at most one connection“).
- Getrennt ist nur der Telegram-**Chat**: je Sendung, sonst der Standard-Chat. Der Absender ist überall derselbe Bot.
- Mastodon, Bluesky und YouTube schreiben für alle Redaktionen in dasselbe Konto.

## 3. Wofür es sinnvoll ist

| Zugang | Je Redaktion? | Grund |
|---|---|---|
| **Telegram** | ja | eigener Name und eigenes Bild des Bots, eigener Standard-Chat |
| **Mastodon, Bluesky, YouTube** | ja | hier am nötigsten: ohne eigenes Konto mischen sich die Redaktionen in einem Auftritt |
| **KI zum Schreiben** | möglich | eigener Schlüssel oder eigenes Limit, getrennte Abrechnung |
| **KI zum Prüfen** | nein | eine Meldung wird einmal für alle Redaktionen geprüft; das Ergebnis gilt überall |
| **OpenHands, Avatar-Dienst** | vorerst nein | Kosten lassen sich schon je Sendung begrenzen |
| **Stimmen** | nicht nötig | die Stimme gehört schon zur Person im Team, ein Zugang ist nicht im Spiel |

## 4. Verhalten

- **Backend, Reiter „Verbindungen“:** Je Dienst sind mehrere Verbindungen möglich. Jede hat einen Namen und „Gilt für“: alle Redaktionen (Standard) oder ausgewählte. Eintragen und zuteilen darf nur die Administration.
- **Welche gilt:** die der Redaktion zugeteilte, sonst die für alle. Je Dienst und Redaktion höchstens eine; eine zweite Zuteilung wird mit Hinweis abgelehnt. Eine Verbindung kann auch ausdrücklich nicht für alle gelten, dann sendet eine Redaktion ohne Zuteilung auf diesem Kanal nicht.
- **Kein stilles Ausweichen:** Ist die eigene Verbindung einer Redaktion ausgeschaltet oder fehlerhaft, wird nicht über das gemeinsame Konto gesendet, sondern der Fehler angezeigt.
- **Frontend, Bereich „Redaktion“:** zeigt nur Namen und Zustand der geltenden Verbindung, nie Zugangsdaten. Bei Telegram zusätzlich der Standard-Chat der Redaktion. Reihenfolge: Chat der Sendung, Chat der Redaktion, Chat für alle; der Chat für alle gilt nur zusammen mit der gemeinsamen Verbindung.
- **Löschen und Zurücknehmen** laufen über die Verbindung, mit der gesendet wurde. Der Versandstand merkt sich deshalb deren Nummer. Vor dem Entfernen einer Verbindung steht da, wie viele Beiträge sich danach nicht mehr löschen lassen.
- **Bestand:** Vorhandene Zugänge gelten nach dem Update für alle Redaktionen. Es ändert sich nichts, bis jemand etwas zuteilt.

## 5. Aufträge (Version 1.2)

| Zeile | Inhalt | Größe | Abhängig |
|---|---|---|---|
| **Z-A** Zuteilung | mehrere Verbindungen je Dienst, „Gilt für“, Auflösung nach Redaktion; Telegram samt Standard-Chat, Versandstand mit Verbindung | L | W11-A |
| **Z-B** Soziale Kanäle | dasselbe für Mastodon, Bluesky, YouTube; Ein/Aus und Freigabestufe je Redaktion | L | Z-A |
| **Z-C** KI zum Schreiben | eigene Verbindung und Tageslimit je Redaktion, nur für Sprechtexte | M | Z-A, nur wenn gewünscht |

**Abnahme:** Zwei Redaktionen senden im selben Lauf über zwei Bots, jede in ihren Chat. Die Rücknahme löscht jeweils mit dem richtigen Bot, auch nach geänderter Zuteilung. Eine Redaktion erreicht nie den Zugang einer anderen (Test), und kein Zugang erscheint im Frontend oder in einer Antwort (Test). Eine Seite mit einem Bot verhält sich nach dem Update wie vorher (Test).
