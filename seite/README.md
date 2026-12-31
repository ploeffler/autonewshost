# Quelltext der GitHub-Pages-Seite

Statische Seite zum Plugin, ohne Bauschritt: Der Ordner wird so veröffentlicht, wie er ist (ohne diese Datei). Ansehen: `index.html` im Browser öffnen.

**Veröffentlichen:** `.github/workflows/pages.yml` stellt den Ordner bereit, sobald eine Änderung hier nach `main` gemergt ist. Der Merge ist also die Veröffentlichung und braucht Peters Freigabe. Solange in einer Seite ein Platzhalter mit `@@` steht, bricht der Workflow ab.

`datenschutz.html` beschreibt nur diese Seite. Die Angaben im Impressum kommen von Peter; die E-Mail-Adresse steht nur verschleiert im Quelltext und erscheint erst auf Klick (`kontakt.js`), bitte nirgends im Klartext ablegen. Beides ist keine Rechtsberatung.

Die Seite nennt keine Versionsnummer: Download und Versionsliste zeigen immer auf die neueste Release. Die Bilder der Oberfläche stammen aus 1.2 und zeigen erfundene Meldungen; bei sichtbaren Änderungen neu aufnehmen.

`oauth/client.json` und `oauth/zurueck.html` gehören zur Anmeldung im Plugin bei Anbietern, die eine Anmeldedatei lesen (ElevenLabs). Ihre Adressen stehen in `plugin/autonewshost/src/Newsdesk/OAuth/ClientFile.php`; nicht verschieben. Die Seite darf nur an die Rücksprungadresse des Plugins und nur nach einem Klick weiterleiten (`plugin/autonewshost/tests/unit/SeiteRuecksprungTest.php`).
