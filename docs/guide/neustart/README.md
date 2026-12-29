# Neustart: autonewshost als WordPress-Plugin

Stand: 28.12.2026. Diese Datei hält die Entscheidungen von Peter und den Stand des Neustarts fest. Sie liegt unter `docs/guide/neustart/`, weil W0-A (PR 174) alles andere unter `docs/` nach `legacy/` verschiebt.

## Dateien

- [`planaenderung-1.1.md`](planaenderung-1.1.md): Planänderung vom 28.12.2026, geht den übrigen Plänen vor
- [`feinplanung-1.1.md`](feinplanung-1.1.md): Aufträge der Wellen 8 bis 11 als Umsetzungsvorlage
- [`sendungstypen.md`](sendungstypen.md): Version 1.2, neue Sendungstypen, mehrere Moderatoren und virtuelle Diskussion
- [`start-assistent.md`](start-assistent.md): Version 1.2, Start-Assistent mit Vorbereitungsliste und Hilfe bei Ton, Ausrichtung und Personen
- [`zugaenge-je-redaktion.md`](zugaenge-je-redaktion.md): Version 1.2, eigene Telegram-Bots und Konten je Redaktion, zugeteilt im Backend
- [`avatar-importe.md`](avatar-importe.md): Vorschlag für 1.2, LoRA für Moderatoren und Übernahme gespeicherter Figuren und Szenen aus fal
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

## Entscheidungen (Peter, 28.12.2026)

13. Factchecker ist keine Voraussetzung mehr. autonewshost enthält dessen ganze Funktionalität selbst. Das hebt die Entscheidungen 2 und 9 auf und ändert 4 und 8 (OpenHands-Anbindung und Docker-Image ohne Factchecker-Plugin). Factchecker bleibt ein eigenes Projekt von Peter; sein Code darf 1:1 kopiert werden.
14. Das für 1.5 vorgesehene Redaktionssystem im Frontend wird vorgezogen.
15. Die Quellenliste wird beim Integrieren umgebaut, sodass es eindeutige Feeds je Redaktion gibt.
16. Begriffsmodell und Navigation gelten wie im Klickmuster gezeigt: fünf Bereiche im Frontend, eine Seite mit vier Reitern im Backend.
17. Alles, was es nur in den alten Admin-Seiten gibt, kommt vor deren Entfernen ins Frontend, je Redaktion. Ausnahme: Die ganze KI-Verbindungs-Thematik bleibt im Backend.

Einzelheiten, Vorschläge und offene Punkte: [`planaenderung-1.1.md`](planaenderung-1.1.md).

## Status

- Die Wellen 0 bis 7 sind bis auf W7-F (eigenes Docker-Image) gemergt, Version 1.0.0 ist seit dem 28.12.2026 veröffentlicht.
- Begriffsmodell und Navigation der Planänderung sind freigegeben. Die Wellen 8 bis 11 sind feingeplant. W8-A ist als PR #235 offen.
