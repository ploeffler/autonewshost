# Redaktion als App installieren

Das Redaktionssystem unter `/redaktion/` lässt sich wie eine App auf dem Rechner, auf Android und auf dem iPhone installieren. Danach öffnet es sich in einem eigenen Fenster ohne Browserleiste. Rechte, Anmeldung und Inhalt bleiben, wie sie sind: die App ist dieselbe Seite.

Es gibt **keinen Service Worker** und keine Offline-Seite. Ohne Verbindung zum Server zeigt die App nichts.

## Was die Installation anbietet

- **Chrome und Edge am Rechner und auf Android:** Knopf **Als App installieren** im Kontomenü, unten links im Redaktionssystem. Fehlt der Knopf, steht dort der Weg über das Browsermenü: **App installieren**.
- **iPhone und iPad:** Safari bietet keinen Knopf an. Im Kontomenü steht deshalb der Weg: **Teilen** antippen und **Zum Home-Bildschirm** wählen. Dasselbe gilt für iPads, die sich als Mac melden.
- **Immer:** Ist die App schon installiert oder läuft die Seite bereits im eigenen Fenster, steht im Kontomenü nichts zur Installation.

Das Manifest enthält nichts Vertrauliches, weil der Browser es ohne Anmeldung abruft: Name der Redaktion, Startadresse, Farben und Symbole.

## Voraussetzung: vertrauenswürdiges HTTPS

Chromium-basierte Browser bieten die Installation nur über HTTPS oder auf `localhost` an. Zeigt der Browser **Nicht sicher**, gibt es den Knopf nicht; das Kontomenü sagt das in einem Satz und verlinkt diese Seite.

Zwei Wege mit dem Portainer-Stack stehen in [portainer.md](portainer.md):

- eigene Domain mit Let's Encrypt, mit DNS-Challenge auch ohne Erreichbarkeit aus dem Internet; dann ist auf den Geräten nichts einzurichten
- lokales Zertifikat, dessen Wurzelzertifikat auf **jedem** Gerät als vertrauenswürdig eingetragen wird

## Welche Adresse zur App wird

Die App gehört der Adresse, über die sie installiert wurde. Bei mehreren Adressen derselben Installation sind das getrennte Apps; eine zweite Adresse wird genauso installiert.

- Mit Permalinks ist das `/redaktion/`, etwa `https://news.example/redaktion/`.
- Ohne Permalinks, oder wenn dort eine veröffentlichte Seite der Website liegt, ist es die Ausweichadresse `/?anh_redaktion=1`. Die App gilt dann für die ganze Website, weil ein solcher Bereich keine Abfrage im Namen führen kann.

Das Manifest liegt unter `/?anh_redaktion_manifest=1`. Die öffentliche Website wird dadurch nicht zur App: sie hat weder Manifest noch Installationshinweis.

## An- und Abmelden

Beides führt über WordPress. Nach dem Anmelden landet man wieder in der App, nach dem Abmelden im Anmeldeformular. Wer sein Konto abmeldet, sieht beim nächsten Öffnen der App also zuerst das Formular.

## Was die Installation nicht ändert

- Rechte und Rollen: die App prüft dieselben Fähigkeiten wie die Seite im Browser.
- Der Hinweis zur KI-Kennzeichnung steht wie bisher am Fuß der Seite.
- Ohne Anmeldung erscheint nur das Anmeldeformular.

## Wenn der Knopf fehlt

1. Adresse prüfen: sie muss mit `https://` beginnen und ein vertrauenswürdiges Zertifikat haben.
2. Browser prüfen: Firefox und Safari am Rechner bieten die Installation nicht an; dort hilft nur ein Lesezeichen.
3. Nach dem Aktualisieren der Seite erneut ins Kontomenü sehen: der Browser bietet die Installation erst an, wenn die Seite vollständig geladen ist.

Push-Nachrichten und eine Offline-Seite sind nicht enthalten; sie bräuchten einen Service Worker und wären ein eigenes Vorhaben.
