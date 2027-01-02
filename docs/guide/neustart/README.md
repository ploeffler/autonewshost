# Neustart: autonewshost als WordPress-Plugin

Stand: 01.01.2027. Diese Datei hält die Entscheidungen von Peter und den Stand fest.

## Dateien

- [`planaenderung-1.1.md`](planaenderung-1.1.md): Planänderung vom 28.12.2026, geht den übrigen Plänen vor
- [`feinplanung-1.1.md`](feinplanung-1.1.md): Aufträge der Wellen 8 bis 11 als Umsetzungsvorlage
- [`feinplanung-1.2.md`](feinplanung-1.2.md): Version 1.2, Umfang, Wellen 12 bis 18, Verteilung auf fünf Code-Threads und offene Entscheidungen
- [`feinplanung-1.3.md`](feinplanung-1.3.md): Version 1.3, Umfang, Wellen 19 bis 21 und Verteilung auf fünf Code-Threads
- [`feinplanung-1.4.md`](feinplanung-1.4.md): Version 1.4, Umfang, Wellen 22 bis 25 und offene Entscheidungen
- [`feinplanung-1.5.md`](feinplanung-1.5.md): Version 1.5, Umfang, Wellen 26 bis 30, abgeschlossen
- [`feinplanung-1.6.md`](feinplanung-1.6.md): Version 1.6, Umfang, Wellen 31 bis 39, abgeschlossen
- [`feinplanung-1.6.5.md`](feinplanung-1.6.5.md): Version 1.6.5, Umfang, Wellen 40 bis 44, abgeschlossen
- [`feinplanung-1.6.7.md`](feinplanung-1.6.7.md): Version 1.6.7, Umfang, Wellen 45 bis 51, geplant, nicht freigegeben
- [`sendungstypen.md`](sendungstypen.md): Version 1.2, neue Sendungstypen, mehrere Moderatoren und virtuelle Diskussion
- [`start-assistent.md`](start-assistent.md): Version 1.2, Start-Assistent mit Vorbereitungsliste und Hilfe bei Ton, Ausrichtung und Personen
- [`zugaenge-je-redaktion.md`](zugaenge-je-redaktion.md): Version 1.2, eigene Telegram-Bots und Konten je Redaktion, zugeteilt im Backend
- [`avatar-importe.md`](avatar-importe.md): Version 1.2, LoRA für Moderatoren und Übernahme gespeicherter Figuren und Szenen aus fal
- [`sendungsseiten.md`](sendungsseiten.md): Version 1.2, Seiten für Videos, Nachrichten und Sendungsinhalte nach dem Vorbild der Python-Fassung, wählbarer Stil in Blocksy
- [`plan-autonewshost-wp-plugin.md`](plan-autonewshost-wp-plugin.md): Gesamtplan
- [`feinplanung-wp-plugin-bis-1.0.md`](feinplanung-wp-plugin-bis-1.0.md): Feinplanung bis 1.0
- [`startauftraege-welle-0.md`](startauftraege-welle-0.md): Startaufträge der Welle 0

## Entscheidungen (Peter, 27.12.2026)

1. Die Entwicklung in der bisherigen Form (Python-Pipeline) ist abgebrochen. autonewshost wird ein WordPress-Plugin.
2. Das Factchecker-Plugin (`ploeffler/factchecker`) ist Voraussetzung.
3. Factchecker wird ergänzt um virtuelle Redaktionen, Sendungen, Sendungsplanung und Nachrichten aus den Factchecker-Beiträgen als sprechbare Meldungen.
4. Sendungen werden bevorzugt in der OpenHands-Umgebung von Factchecker erzeugt, alternativ in WordPress.
5. Gleiches Repo. Der Python-Stand wird als Tag `python-0.2` festgehalten. Lizenz: GPL-3.0.
6. Factchecker-API-Issue: `ploeffler/Factchecker#530`.
7. Wellen und fünf Coder gelten weiter. Alles läuft als Threads, kein Mischbetrieb.
8. Das Docker-Image (WP-Stack mit Factchecker, autonewshost, Blocksy, Auto-Update) kommt erst ab 1.0.
9. KI-Modelle nur über die Factchecker-API.
10. Rollen sind fest vorgegeben, mit Filter bis 1.0.
11. Die Umgebung muss auch zu 100 Prozent virtuell laufen. Die KI-Kennzeichnung ist Pflicht.
12. Die Feinplanung bis 1.0 liegt vor.
13. Für Version 1.5 ist ein vollständiges Redaktionssystem im Frontend vorgesehen, WordPress tritt dabei möglichst nicht in Erscheinung (Gesamtplan, Abschnitt 4a). Bis 1.0 bleibt die Redaktion im WP-Backend.

## Entscheidungen (Peter, 28.12.2026)

13. Factchecker ist keine Voraussetzung mehr. autonewshost enthält dessen ganze Funktionalität selbst. Das hebt die Entscheidungen 2 und 9 auf und ändert 4 und 8 (OpenHands-Anbindung und Docker-Image ohne Factchecker-Plugin). Factchecker bleibt ein eigenes Projekt von Peter; sein Code darf 1:1 kopiert werden.
14. Das für 1.5 vorgesehene Redaktionssystem im Frontend wird vorgezogen.
15. Die Quellenliste wird beim Integrieren umgebaut, sodass es eindeutige Feeds je Redaktion gibt.
16. Begriffsmodell und Navigation gelten wie im Klickmuster gezeigt: fünf Bereiche im Frontend, eine Seite mit vier Reitern im Backend.
17. Alles, was es nur in den alten Admin-Seiten gibt, kommt vor deren Entfernen ins Frontend, je Redaktion. Ausnahme: Die ganze KI-Verbindungs-Thematik bleibt im Backend.

## Entscheidungen (Peter, 29.12.2026)

18. Version 1.2 umfasst Sendungstypen, Start-Assistent, Zugänge je Redaktion, Avatar-Importe, Videos mit News-Anchor und Studio (#288), Seiten für Videos, Nachrichten und Sendungsinhalte und Permalinks im Docker-Image (#289). Eingeplant, noch nicht bauen.
19. In der virtuellen Diskussion gibt es nur belegte Positionen.
20. Zu 1.2 kommen die Qualitätskontrolle für Avatar und Lippenbewegung (#49), das eigene Video als Baustein einer Sendung (#112) und im WordPress-Backend „Vom Webauftritt übernehmen“ (#125). Eingeplant, noch nicht bauen.
21. Version 1.2 wird gebaut: höchstens fünf Code-Threads, nur Claude, kein Mischbetrieb; Dauerfreigabe für grüne PRs bis v1.2; v1.2 wird veröffentlicht. Das hebt „noch nicht bauen“ in 18 und 20 auf.
22. Zu Releases mit zweistelliger Version wie 1.2 erscheinen immer auch Docker-Images, zu dreistelligen wie 1.2.1 nicht.

## Entscheidungen (Peter, 30.12.2026)

23. Docker-Images gibt es erst wieder zu Version 2.0. Das ersetzt 22: Zu 1.x erscheinen keine mehr, auch nicht zu zweistelligen Versionen.
24. Version 1.2.5 umfasst #303, #375, #379 und #380. Dauerfreigabe für grüne PRs bis v1.2.5, danach wird v1.2.5 veröffentlicht, ohne Docker-Images.
25. Version 1.3 umfasst #297, #302 und #381. Dauerfreigabe für grüne PRs samt Release v1.3, ohne Docker-Images.
26. #410 und #411 werden mit Version 1.4 behoben, #412 und #414 kommen dazu. 1.4 umfasst damit #324, #330, #331, #410 bis #412 und #414. Zuerst nur geplant, siehe 27.
27. Version 1.4 wird gebaut. Dauerfreigabe für grüne PRs samt Release v1.4 („automerge bis zum ziel“, „v1.4 veröffentlichen“), ohne Docker-Images.
28. Version 1.5 ist zum Bauen freigegeben, samt Automerge grüner PRs und Release, ohne Docker-Images (30.12.2026): #326, #425, #434, #436, #446, #448, #451 und #460, siehe [Feinplanung 1.5](feinplanung-1.5.md). #435 (ElevenLabs) ist auf 1.6 verschoben.
29. Ab Welle 28 von Version 1.5 wird wieder im Mischbetrieb gearbeitet: Standard-Zeilen setzt OpenHands um, der Rest bleibt bei Claude (31.12.2026, „die nächsten wellen schon im mischbetrieb“). Das ersetzt „kein Mischbetrieb“ aus 7.
30. Nach dem Release v1.5 folgt Version 1.6 samt Automerge grüner PRs und Release, ohne Docker-Images (31.12.2026: „Nach 1.5 gleich 1.6 veröffentlichen“). Bezahlte Probeläufe, `seite/` und Löschen brauchen weiter Peters eigenes Ja.
31. Ab Welle 40 (Version 1.6.5) arbeiten alle fünf Coder und der Merger bei OpenHands, der Codeboss bei Claude (01.01.2027). Das ersetzt 29. Version 1.6.5 wird gebaut; Dauerfreigabe für grüne PRs samt Release v1.6.5, ohne Docker-Images (`arbeitsregeln.md`, Abschnitt 6).

Zur Planänderung 1.1: [`planaenderung-1.1.md`](planaenderung-1.1.md).

## Status

- Version 1.0.0 (Wellen 0 bis 7) ist seit dem 28.12.2026 veröffentlicht, Version 1.1.0 (Wellen 8 bis 11) seit dem 29.12.2026.
- W7-F (eigenes Docker-Image) ist durch W11-B ersetzt und erledigt. Veröffentlicht sind die Images `v1.1.0` und `v1.2` (zugleich `latest`).
- Version 1.2 (Wellen 12 bis 18) ist seit dem 30.12.2026 veröffentlicht, [Gesamtabnahme](../../abnahme-1.2.md). Handprüfungen mit echten Diensten macht Peter im Release; Fehler werden neue Issues.
- Version 1.2.5 ist seit dem 30.12.2026 veröffentlicht (Entscheidung 24), ohne Docker-Images. Handprüfungen mit echten Diensten macht Peter im Release.
- Version 1.3 (Wellen 19 bis 21) ist seit dem 30.12.2026 veröffentlicht (Entscheidung 25), ohne Docker-Images: [Feinplanung 1.3](feinplanung-1.3.md), [Gesamtabnahme](../../abnahme-1.3.md). Handprüfungen mit echten Diensten macht Peter im Release; Fehler werden neue Issues. Die Dauerfreigabe zum Mergen ist damit ausgelaufen.
- Version 1.4 (Wellen 22 bis 25) ist seit dem 30.12.2026 veröffentlicht (Entscheidungen 26 und 27), ohne Docker-Images: [Feinplanung 1.4](feinplanung-1.4.md), [Gesamtabnahme](../../abnahme-1.4.md). Handprüfungen mit echten Diensten macht Peter im Release; Fehler werden neue Issues. Die Dauerfreigabe zum Mergen ist damit ausgelaufen.
- Version 1.5 (Wellen 26 bis 30) ist seit dem 31.12.2026 veröffentlicht (Entscheidungen 28 und 29), ohne Docker-Images: [Feinplanung 1.5](feinplanung-1.5.md), [Gesamtabnahme](../../abnahme-1.5.md). Handprüfungen mit echten Diensten macht Peter im Release; Fehler werden neue Issues. Die Dauerfreigabe bis v1.5 ist damit ausgelaufen.
- Version 1.6 (Wellen 31 bis 39) ist mit dem Versions-PR (#554) zur Veröffentlichung am 31.12.2026 bestimmt (Entscheidung 30), ohne Docker-Images: [Feinplanung 1.6](feinplanung-1.6.md), [Gesamtabnahme](../../abnahme-1.6.md). Handprüfungen mit echten Diensten macht Peter nach dem Release; Fehler werden neue Issues. Die Dauerfreigabe bis v1.6 ist damit ausgelaufen.
- Version 1.6.5 (Wellen 40 bis 44) ist mit dem Versions-PR (#587) zur Veröffentlichung am 01.01.2027 bestimmt (Entscheidung 31), ohne Docker-Images: [Feinplanung 1.6.5](feinplanung-1.6.5.md), [Gesamtabnahme](../../abnahme-1.6.5.md). Handprüfungen mit echten Diensten macht Peter nach dem Release; Fehler werden neue Issues. Die Dauerfreigabe bis v1.6.5 ist damit ausgelaufen.
