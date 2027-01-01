# Sprachen

Die Sprache einer Folge ist die Sprache der Sendung, sonst die der Redaktion, sonst Deutsch. Es kommen nur Meldungen in die Folge, deren Beitrag diese Sprache hat.

## Was je Sprache gesprochen wird

| Sprache | Feste Ansagen (Begrüßung, Übergänge, Bewertung, Schluss) | Zahlen und Abkürzungen | Standardstimme (Piper) | Lizenz des Datensatzes |
|---|---|---|---|---|
| Deutsch | ja | ausgeschrieben | `de_DE-thorsten-medium` | CC0 |
| Englisch | ja | ausgeschrieben | `en_US-joe-medium` | CC0 |
| Französisch | ja | liest die Stimme | `fr_FR-siwis-medium` | CC BY 4.0 (Namensnennung: SIWIS, Universität Edinburgh) |
| Spanisch | ja | liest die Stimme | `es_ES-davefx-medium` | CC0 |
| Italienisch | ja | liest die Stimme | `it_IT-paola-medium` | CC0 |
| Niederländisch | neutral | liest die Stimme | `nl_BE-rdh-medium` | CC0 |
| Polnisch | neutral | liest die Stimme | `pl_PL-darkman-medium` | CC0 |
| Portugiesisch | neutral | liest die Stimme | `pt_BR-faber-medium` | CC0 |
| Schwedisch | neutral | liest die Stimme | `sv_SE-nst-medium` | CC0 |
| alle anderen | neutral | liest die Stimme | keine: Stimme selbst installieren und beim Moderator eintragen | selbst prüfen |

**Weitere freigegebene Stimmen:** Sie werden benutzt, wenn sie beim Moderator eingetragen sind, und nur für Folgen in ihrer Sprache. Ohne Eintrag spricht die Standardstimme.

| Sprache | Stimme (Piper) | Klang | Lizenz des Datensatzes |
|---|---|---|---|
| Deutsch | `de_DE-kerstin-medium` | Frauenstimme (Standard: Männerstimme) | CC0 |
| Deutsch | `de_DE-mls-medium#148` | tief (Grundton rund 110 Hz) | CC BY 4.0 |
| Deutsch | `de_DE-mls-medium#106` | hoch (Grundton rund 217 Hz) | CC BY 4.0 |
| Deutsch | `de_DE-mls-medium#156` | sehr tief (Grundton rund 90 Hz) | CC BY 4.0 |
| Deutsch | `de_DE-mls-medium#173` | eher hoch (Grundton rund 182 Hz) | CC BY 4.0 |
| Deutsch | `de_DE-mls-medium#34` | mittel bis tief (Grundton rund 130 Hz) | CC BY 4.0 |
| Deutsch | `de_DE-mls-medium#192` | hoch (Grundton rund 197 Hz) | CC BY 4.0 |
| Englisch | `en_US-kathleen-medium` | Frauenstimme (Standard: Männerstimme) | CC0 |

Die Zahl nach `#` wählt einen Sprecher im Modell `de_DE-mls-medium` (236 Sprecher). Diese sechs sind eine Vorauswahl nach Messung (Verständlichkeit für eine Spracherkennung, Tonhöhe, Rauschen), nicht nach Gehör; sie klingen weniger klar als Thorsten und Kerstin. Namensnennung: Multilingual LibriSpeech (MLS), Pratap u. a., 2020, [openslr.org/94](https://www.openslr.org/94), CC BY 4.0, aus Aufnahmen von LibriVox. Beim Erzeugen direkt in WordPress stehen sie nicht zur Verfügung, dort spricht die Standardstimme.

Beim Erzeugen über OpenHands lädt die Sandbox sie selbst; jede andere eingetragene Stimme wird dort zur Standardstimme. Beim Erzeugen direkt in WordPress muss die Stimme auf dem Server installiert sein. Kerstin und Kathleen sind auf `en_US` hifi_tts_92 weitertrainiert (CC BY 4.0, Namensnennung: Hi-Fi Multi-Speaker English TTS Dataset, NVIDIA; Sprecherin Cori Samuel, LibriVox).

**Neutrales Profil:** nur die Meldungen mit ihren Quellen („Source: …“), ohne Begrüßung, Übergänge und gesprochene Bewertung. Meldungen, bei denen eine Warnung nötig wäre (nur eine Quelle, widersprüchlich, nicht prüfbar), bleiben weg (`no_warning_in_language` in der Vorschau).

**KI-Kennzeichnung:** Sie ist immer dabei, auf Deutsch in deutschen Folgen, sonst auf Englisch.

**Faktenprüfung des Sprechtexts:** Für Deutsch und Englisch wie bisher. In anderen Sprachen vergleicht sie Ziffern und großgeschriebene Wörter mit dem Material (ohne das erste Wort eines Satzes); als Wort geschriebene Zahlen erkennt sie nicht, deshalb verlangt der Auftrag an die KI Ziffern.

Die Stimmen sind nach den Modellkarten auf freien Ausgangsstimmen trainiert, nicht auf der nur für Forschung freigegebenen Lessac-Stimme ([`lizenzen.md`](lizenzen.md), Abschnitt 6). Keine Rechtsberatung.

## Polylang und WPML

Läuft Polylang oder WPML, bekommt jeder Folgen-Beitrag die Sprache seines Sprechtexts und erscheint in Sprachwechsler, Archiv (`[anh_episodes]`) und Player dieser Sprache. Die Sprache muss dort angelegt sein. Mehrere Sprachfassungen derselben Folge werden verknüpft, wenn der Filter `anh_translation_group` ihnen denselben Schlüssel gibt; ohne Filter wird nichts verknüpft. Beide Anbindungen sind nach der Herstellerdokumentation geschrieben und nicht mit den echten Plugins geprüft.

## Oberfläche

Die Quelltexte sind englisch, in 1.6.5 sind es 5.709 Texte (1.6: 5.317). Deutsch ist vollständig übersetzt, mit „du“ (`de_DE`, `de_AT`) und mit „Sie“ (`de_DE_formal`); andere deutsche Varianten wie `de_CH` bekommen `de_DE`. In 22 weiteren Sprachen ist der Nachrichtenteil (`src/Newsdesk/`) maschinell übersetzt, samt allen neuen Texten aus 1.6 und 1.6.5: 1.826 von 5.709 Texten. Französisch und Spanisch gehen weiter und haben auch alle seit 1.5 neuen Texte außerhalb des Nachrichtenteils: 2.382 von 5.709. In den übrigen 20 Sprachen erscheinen die 556 seit 1.5 neuen Texte außerhalb des Nachrichtenteils und die 3.327 Texte, die älter als 1.6 sind, englisch; das ist die Lücke, die in `readme.txt` benannt ist. Übersetzt wird ohne bezahlten Dienst, Sprache für Sprache in #552. Das gilt auch für Einladungen: Eine E-Mail in einer dieser Sprachen kommt vollständig auf Englisch an. Nach geänderten Texten im Plugin-Ordner `composer i18n` ausführen (braucht WP-CLI und GNU `msgfmt`) und die neuen Einträge in den PO-Dateien übersetzen; `TranslationTest` meldet Lücken im Nachrichtenteil. Die `.mo` baut das Skript selbst mit `msgfmt` (`bin/make-mo.sh`), weil `wp i18n make-mo` nur einen Teil der Texte in die Datei schreibt (#552); `MoFilesTest` meldet, wenn einer `.mo` Texte fehlen.
