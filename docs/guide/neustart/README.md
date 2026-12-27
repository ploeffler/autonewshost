# Neustart: autonewshost als WordPress-Plugin

Stand: 27.12.2026. Diese Datei hält die Entscheidungen von Peter und den Stand des Neustarts fest. Sie liegt unter `docs/guide/neustart/`, weil W0-A (PR 174) alles andere unter `docs/` nach `legacy/` verschiebt.

## Dateien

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

## Status

- Welle 0 ist gestartet.
- W0-A ist als Entwurfs-PR 174 vorbereitet.
- Ausstehend, Freigabe von Peter je Schritt: Tag `python-0.2`, Verschieben nach `legacy/`, Lizenzwechsel auf GPL-3.0.
