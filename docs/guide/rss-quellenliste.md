# Recherchierte RSS- und Atom-Quellenliste

> **Frühere Python-Anwendung:** Diese Seite beschreibt „PersonalNewsHost“, den Vorgänger von autonewshost (Tag `python-0.2`, Ordner `legacy/`). Sie gilt **nicht** für das WordPress-Plugin und wird nicht mehr gepflegt. Aktuelle Anleitungen: [Dokumentation des Plugins](../README.md).

Stand: **2026-10-28**. 416 Feeds von 51 Anbietern (52 Sprachausgaben), 14 Herkunftsländer. Davon 395 technisch geprüft und mit einer Meldung innerhalb von 14 Tagen; 21 zur Nachprüfung.

**Deutsch:** 165 Feeds. **Englisch:** 251 Feeds. Geprüft wurden 513 unterschiedliche Kandidaten-Adressen.

**Downloads:** [JSON-Katalog](../../legacy/docs/feed-catalog.json) · [OPML für Feedreader](../../legacy/docs/feed-catalog.opml). Die OPML enthält ausschließlich die technisch geprüften, aktuellen Feeds ohne zusätzlichen Prüfhinweis. Es wird keine bestehende Sendungskonfiguration verändert.

Die Auswahl deckt bekannte Nachrichtenportale, öffentlich-rechtliche Angebote und Fachportale ab. „Populär“ ist hier eine qualitative Auswahl; es wurde keine Reichweitenrangliste erhoben. Pro Anbieter wurden zunächst bis zu 32 Kandidaten aus offiziellen Verzeichnissen, HTML-Feedverweisen und bekannten Feed-Adressen geprüft. Anschließend wurden die dokumentierten tagesschau-Ressort- und Regionalfeeds sowie die Sky-News-Ressorts vervollständigt.

## Prüfung und Einordnung

- Jeder aufgenommene Feed wurde direkt geladen und als RSS 1.0, RSS 2.0 oder Atom geparst. HTTP-Erfolg allein genügte nicht. Weiterleitungsziele und Datum der jüngsten Meldung sind im JSON gespeichert.
- Sprache beruht auf dem Sprachfeld des Feeds oder der Sprachfassung des Anbieters. Das ist keine automatische Prüfung jedes Artikels; Mischsprachen können vorkommen.
- Herkunftsland bezeichnet den Anbieter, nicht die gesamte geografische Reichweite. Themen und vorgeschlagene Sendungsbereiche sind heuristische Einordnungen und redaktionell prüfbar.
- Alternative XML-Darstellungen und erkennbare Weiterleitungs-Dubletten wurden entfernt. Feeds desselben Verlags können weiterhin dieselben Artikel enthalten.
- 14 Tage sind eine praktische Aktualitätsschwelle, kein Beweis dafür, dass ein seltener erscheinender Feed eingestellt wurde.
- RSS-Zugang erteilt keine pauschale Erlaubnis zur Übernahme von Artikeln, Bildern oder Videos in eine veröffentlichte Sendung. Zum Beispiel nennen [tagesschau](https://www.tagesschau.de/infoservices/rssfeeds), [The Guardian](https://www.theguardian.com/help/feeds) und [Le Monde](https://www.lemonde.fr/en/about-us/article/2026/03/27/le-monde-rss-feeds_6751860_115.html) eigene Nutzungsbedingungen.

## Anbieterübersicht

| Anbieter / Sprachausgabe | Sprache | Herkunft | Aktuelle Feeds | Nachprüfung | Offizielle Einstiegsseite |
|---|---|---|---:|---:|---|
| DER STANDARD | de | Österreich | 18 | 0 | [Anbieter](https://about.derstandard.at/services/rss-feeds/) |
| Die Presse | de | Österreich | 2 | 0 | [Anbieter](https://www.diepresse.com/) |
| Kleine Zeitung | de | Österreich | 4 | 0 | [Anbieter](https://www.kleinezeitung.at/artikel/5049320/Immer-am-neuesten-Stand_RSS-Feeds-der-Kleinen-Zeitung) |
| Kronen Zeitung | de | Österreich | 1 | 0 | [Anbieter](https://www.krone.at/) |
| KURIER | de | Österreich | 1 | 0 | [Anbieter](https://kurier.at/) |
| Oberösterreichische Nachrichten | de | Österreich | 1 | 0 | [Anbieter](https://www.nachrichten.at/) |
| ORF | de | Österreich | 17 | 0 | [Anbieter](https://rss.orf.at/) |
| Salzburger Nachrichten | de | Österreich | 1 | 0 | [Anbieter](https://www.sn.at/) |
| Tiroler Tageszeitung | de | Österreich | 1 | 0 | [Anbieter](https://www.tt.com/) |
| DER SPIEGEL | de | Deutschland | 4 | 0 | [Anbieter](https://www.spiegel.de/dienste/rss/) |
| Deutschlandfunk | de | Deutschland | 1 | 0 | [Anbieter](https://www.deutschlandfunk.de/rss) |
| DIE ZEIT | de | Deutschland | 3 | 0 | [Anbieter](https://www.zeit.de/hilfe/hilfe#rss) |
| DW Deutsch | de | Deutschland | 1 | 0 | [Anbieter](https://www.dw.com/de/) |
| FAZ | de | Deutschland | 2 | 0 | [Anbieter](https://www.faz.net/rss/) |
| Golem | de | Deutschland | 1 | 0 | [Anbieter](https://www.golem.de/sonstiges/rss.html) |
| Handelsblatt | de | Deutschland | 1 | 0 | [Anbieter](https://www.handelsblatt.com/) |
| heise online | de | Deutschland | 1 | 0 | [Anbieter](https://www.heise.de/rss/) |
| n-tv | de | Deutschland | 2 | 0 | [Anbieter](https://www.n-tv.de/mediathek/rss/) |
| Süddeutsche Zeitung | de | Deutschland | 26 | 2 | [Anbieter](https://www.sueddeutsche.de/updates-rss) |
| tagesschau | de | Deutschland | 41 | 2 | [Anbieter](https://www.tagesschau.de/infoservices/rssfeeds) |
| WELT | de | Deutschland | 2 | 0 | [Anbieter](https://www.welt.de/feeds/) |
| ZDFheute | de | Deutschland | 1 | 0 | [Anbieter](https://www.zdfheute.de/) |
| NZZ | de | Schweiz | 3 | 0 | [Anbieter](https://www.nzz.ch/) |
| SRF | de | Schweiz | 25 | 1 | [Anbieter](https://www.srf.ch/really-simple-syndication-rss-feeds-von-srf) |
| DW English | en | Deutschland | 12 | 1 | [Anbieter](https://corporate.dw.com/en/rss-feeds/a-68693346) |
| BBC News | en | Großbritannien | 6 | 0 | [Anbieter](https://support.bbc.co.uk/platform/feeds/NewsFeeds.htm) |
| Financial Times | en | Großbritannien | 3 | 0 | [Anbieter](https://www.ft.com/) |
| Sky News | en | Großbritannien | 9 | 0 | [Anbieter](https://news.sky.com/info/rss) |
| The Economist | en | Großbritannien | 2 | 0 | [Anbieter](https://www.economist.com/) |
| The Guardian | en | Großbritannien | 6 | 0 | [Anbieter](https://www.theguardian.com/help/feeds) |
| ABC News USA | en | USA | 1 | 0 | [Anbieter](https://abcnews.com/Site/page/rss-feeds-3520115) |
| CBS News | en | USA | 2 | 0 | [Anbieter](https://www.cbsnews.com/) |
| CNBC | en | USA | 2 | 0 | [Anbieter](https://www.cnbc.com/rss-feeds/) |
| Fox News | en | USA | 10 | 1 | [Anbieter](https://www.foxnews.com/about/rss) |
| NBC News | en | USA | 2 | 0 | [Anbieter](https://www.nbcnews.com/) |
| New York Times | en | USA | 26 | 5 | [Anbieter](https://www.nytimes.com/rss) |
| NPR | en | USA | 4 | 0 | [Anbieter](https://www.npr.org/rss/) |
| PBS NewsHour | en | USA | 1 | 0 | [Anbieter](https://www.pbs.org/newshour/) |
| The Washington Post | en | USA | 1 | 0 | [Anbieter](https://www.washingtonpost.com/discussions/2018/10/12/washington-post-rss-feeds/) |
| CBC | en | Kanada | 23 | 3 | [Anbieter](https://www.cbc.ca/rss/) |
| Global News | en | Kanada | 2 | 0 | [Anbieter](https://globalnews.ca/) |
| RNZ | en | Neuseeland | 19 | 1 | [Anbieter](https://www.rnz.co.nz/rss) |
| ABC News Australia | en | Australien | 0 | 1 | [Anbieter](https://help.abc.net.au/hc/en-us/articles/6147104938383-Why-are-RSS-feeds-no-longer-being-updated) |
| Al Jazeera English | en | Katar | 1 | 0 | [Anbieter](https://www.aljazeera.com/) |
| Euronews English | en | Frankreich | 2 | 0 | [Anbieter](https://www.euronews.com/rss) |
| France 24 English | en | Frankreich | 3 | 0 | [Anbieter](https://www.france24.com/en/rss) |
| Le Monde English | en | Frankreich | 30 | 0 | [Anbieter](https://www.lemonde.fr/en/about-us/article/2026/03/27/le-monde-rss-feeds_6751860_115.html) |
| CNA | en | Singapur | 6 | 0 | [Anbieter](https://www.channelnewsasia.com/rss) |
| The Hindu | en | Indien | 30 | 1 | [Anbieter](https://www.thehindu.com/rssfeeds) |
| The Indian Express | en | Indien | 3 | 0 | [Anbieter](https://indianexpress.com/) |
| The Japan Times | en | Japan | 1 | 0 | [Anbieter](https://www.japantimes.co.jp/) |
| South China Morning Post | en | Hongkong | 28 | 3 | [Anbieter](https://www.scmp.com/rss) |

## Deutschsprachige Feeds

| Anbieter | Feed / Ressort | Thema | Herkunft | RSS / Atom |
|---|---|---|---|---|
| DER STANDARD | Etat - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/etat) |
| DER STANDARD | Immobilien - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/immobilien) |
| DER STANDARD | Inland - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/inland) |
| DER STANDARD | Karriere - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/karriere) |
| DER STANDARD | Lifestyle - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/lifestyle) |
| DER STANDARD | Live - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/live) |
| DER STANDARD | Panorama - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/panorama) |
| DER STANDARD | Recht - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/recht) |
| DER STANDARD | derStandard.at  /  Nachrichten, Kommentare & Community | Allgemein | AT | [Feed](https://www.derstandard.at/rss) |
| DER STANDARD | dieStandard - derStandard.at | Allgemein | AT | [Feed](https://www.derstandard.at/rss/diestandard) |
| DER STANDARD | Gesundheit - derStandard.at | Gesundheit | AT | [Feed](https://www.derstandard.at/rss/gesundheit) |
| DER STANDARD | International - derStandard.at | International | AT | [Feed](https://www.derstandard.at/rss/international) |
| DER STANDARD | Kultur - derStandard.at | Kultur | AT | [Feed](https://www.derstandard.at/rss/kultur) |
| DER STANDARD | Diskurs - derStandard.at | Meinung | AT | [Feed](https://www.derstandard.at/rss/diskurs) |
| DER STANDARD | Sport - derStandard.at | Sport | AT | [Feed](https://www.derstandard.at/rss/sport) |
| DER STANDARD | Web - derStandard.at | Technik | AT | [Feed](https://www.derstandard.at/rss/web) |
| DER STANDARD | Wirtschaft - derStandard.at | Wirtschaft | AT | [Feed](https://www.derstandard.at/rss/wirtschaft) |
| DER STANDARD | Wissenschaft - derStandard.at | Wissenschaft | AT | [Feed](https://www.derstandard.at/rss/wissenschaft) |
| Die Presse | DiePresse.com - Home | Allgemein | AT | [Feed](https://www.diepresse.com/rss//) |
| Die Presse | DiePresse.com - wirtschaft | Wirtschaft | AT | [Feed](https://www.diepresse.com/rss/wirtschaft) |
| Kleine Zeitung | Kleine Zeitung - Kärnten | Regional | AT | [Feed](https://www.kleinezeitung.at/rss/orte/kaernten) |
| Kleine Zeitung | Kleine Zeitung - Steiermark | Regional | AT | [Feed](https://www.kleinezeitung.at/rss/orte/steiermark) |
| Kleine Zeitung | Kleine Zeitung - Österreich | Regional | AT | [Feed](https://www.kleinezeitung.at/rss/orte/oesterreich) |
| Kleine Zeitung | Kleine Zeitung - Wirtschaft | Wirtschaft | AT | [Feed](https://www.kleinezeitung.at/rss/rubriken/wirtschaft) |
| Kronen Zeitung | krone.at - Nachrichten | Allgemein | AT | [Feed](https://api.krone.at/v1/rss/rssfeed-nachrichten.html) |
| KURIER | kurier.at | Allgemein | AT | [Feed](https://kurier.at/xml/rss) |
| Oberösterreichische Nachrichten | nachrichten.at | Regional | AT | [Feed](https://www.nachrichten.at/storage/rss/rss/nachrichten.xml) |
| ORF | help.ORF.at | Allgemein | AT | [Feed](https://rss.orf.at/help.xml) |
| ORF | news.ORF.at | Allgemein | AT | [Feed](https://rss.orf.at/news.xml) |
| ORF | oesterreich.ORF.at | Allgemein | AT | [Feed](https://rss.orf.at/oesterreich.xml) |
| ORF | FM4 | Kultur | AT | [Feed](https://fm4.orf.at/feed/rss.xml) |
| ORF | oe3.ORF.at | Kultur | AT | [Feed](https://rss.orf.at/oe3.xml) |
| ORF | burgenland.ORF.at | Regional | AT | [Feed](https://rss.orf.at/burgenland.xml) |
| ORF | kaernten.ORF.at | Regional | AT | [Feed](https://rss.orf.at/kaernten.xml) |
| ORF | noe.ORF.at | Regional | AT | [Feed](https://rss.orf.at/noe.xml) |
| ORF | ooe.ORF.at | Regional | AT | [Feed](https://rss.orf.at/ooe.xml) |
| ORF | salzburg.ORF.at | Regional | AT | [Feed](https://rss.orf.at/salzburg.xml) |
| ORF | steiermark.ORF.at | Regional | AT | [Feed](https://rss.orf.at/steiermark.xml) |
| ORF | südtirol.ORF.at | Regional | AT | [Feed](https://rss.orf.at/suedtirol.xml) |
| ORF | tirol.ORF.at | Regional | AT | [Feed](https://rss.orf.at/tirol.xml) |
| ORF | vorarlberg.ORF.at | Regional | AT | [Feed](https://rss.orf.at/vorarlberg.xml) |
| ORF | wien.ORF.at | Regional | AT | [Feed](https://rss.orf.at/wien.xml) |
| ORF | sport.ORF.at | Sport | AT | [Feed](https://rss.orf.at/sport.xml) |
| ORF | science.ORF.at | Wissenschaft | AT | [Feed](https://rss.orf.at/science.xml) |
| Salzburger Nachrichten | Salzburger Nachrichten | Regional | AT | [Feed](https://www.sn.at/archiv/rss/) |
| Tiroler Tageszeitung | Tiroler Tageszeitung Online - RSS Feed | Regional | AT | [Feed](https://www.tt.com/rss/news.xml) |
| DER SPIEGEL | DER SPIEGEL - Schlagzeilen | Allgemein | DE | [Feed](https://www.spiegel.de/schlagzeilen/index.rss) |
| DER SPIEGEL | DER SPIEGEL - Politik | Politik | DE | [Feed](https://www.spiegel.de/politik/index.rss) |
| DER SPIEGEL | DER SPIEGEL - Wirtschaft | Wirtschaft | DE | [Feed](https://www.spiegel.de/wirtschaft/index.rss) |
| DER SPIEGEL | DER SPIEGEL - Wissenschaft | Wissenschaft | DE | [Feed](https://www.spiegel.de/wissenschaft/index.rss) |
| Deutschlandfunk | Deutschlandfunk - Fortlaufende Nachrichten vom 28. Oktober 2026 | Allgemein | DE | [Feed](https://www.deutschlandfunk.de/nachrichten-100.rss) |
| DIE ZEIT | DIE ZEIT  /  Nachrichten, News, Hintergründe und Debatten | Allgemein | DE | [Feed](https://newsfeed.zeit.de/index) |
| DIE ZEIT | Politik - aktuelle Nachrichten und Reportagen | Politik | DE | [Feed](https://newsfeed.zeit.de/politik/index) |
| DIE ZEIT | Wirtschaft - Neuigkeiten von der Börse und aus Unternehmen | Wirtschaft | DE | [Feed](https://newsfeed.zeit.de/wirtschaft/index) |
| DW Deutsch | Deutsche Welle: DW.com Deutsch | Allgemein | DE | [Feed](https://rss.dw.com/rdf/rss-de-all) |
| FAZ | Aktuell - FAZ.NET | Allgemein | DE | [Feed](https://www.faz.net/rss/aktuell/) |
| FAZ | Wirtschaft - FAZ.NET | Wirtschaft | DE | [Feed](https://www.faz.net/rss/aktuell/wirtschaft/) |
| Golem | Golem.de | Technik | DE | [Feed](https://rss.golem.de/rss.php?feed=RSS2.0) |
| Handelsblatt | Handelsblatt Schlagzeilen | Wirtschaft | DE | [Feed](https://feeds.cms.handelsblatt.com/schlagzeilen) |
| heise online | heise online News | Technik | DE | [Feed](https://www.heise.de/rss/heise-atom.xml) |
| n-tv | n-tv.de - Startseite | Kultur | DE | [Feed](https://www.n-tv.de/rss) |
| n-tv | n-tv.de - Wirtschaft | Wirtschaft | DE | [Feed](https://www.n-tv.de/wirtschaft/rss) |
| Süddeutsche Zeitung | Alle Meldungen - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/alles) |
| Süddeutsche Zeitung | Auto - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/auto) |
| Süddeutsche Zeitung | Dachau - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/Dachau) |
| Süddeutsche Zeitung | Ebersberg - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/Ebersberg) |
| Süddeutsche Zeitung | Eilmeldungen - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/Eilmeldungen) |
| Süddeutsche Zeitung | Erding - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/Erding) |
| Süddeutsche Zeitung | Freising - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/Freising) |
| Süddeutsche Zeitung | Fürstenfeldbruck - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/fuerstenfeldbruck) |
| Süddeutsche Zeitung | Gesellschaft - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/Leben) |
| Süddeutsche Zeitung | Landkreis München - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/lkrmuenchen) |
| Süddeutsche Zeitung | Medien - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/Medien) |
| Süddeutsche Zeitung | Panorama - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/Panorama) |
| Süddeutsche Zeitung | Reise - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/Reise) |
| Süddeutsche Zeitung | SZ-Magazin | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/magazin) |
| Süddeutsche Zeitung | Starnberg - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/starnberg) |
| Süddeutsche Zeitung | Stil - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/stil) |
| Süddeutsche Zeitung | Topthemen - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/rss/Topthemen) |
| Süddeutsche Zeitung | Wolfratshausen - SZ.de | Allgemein | DE | [Feed](https://rss.sueddeutsche.de/wolfratshausen) |
| Süddeutsche Zeitung | Gesundheit - SZ.de | Gesundheit | DE | [Feed](https://rss.sueddeutsche.de/rss/gesundheit) |
| Süddeutsche Zeitung | Kultur - SZ.de | Kultur | DE | [Feed](https://rss.sueddeutsche.de/rss/Kultur) |
| Süddeutsche Zeitung | Politik - SZ.de | Politik | DE | [Feed](https://rss.sueddeutsche.de/rss/Politik) |
| Süddeutsche Zeitung | Bayern - SZ.de | Regional | DE | [Feed](https://rss.sueddeutsche.de/rss/Bayern) |
| Süddeutsche Zeitung | München - SZ.de | Regional | DE | [Feed](https://rss.sueddeutsche.de/rss/Muenchen) |
| Süddeutsche Zeitung | Sport - SZ.de | Sport | DE | [Feed](https://rss.sueddeutsche.de/rss/Sport) |
| Süddeutsche Zeitung | Wirtschaft - SZ.de | Wirtschaft | DE | [Feed](https://rss.sueddeutsche.de/rss/Wirtschaft) |
| Süddeutsche Zeitung | Wissen - SZ.de | Wissenschaft | DE | [Feed](https://rss.sueddeutsche.de/rss/Wissen) |
| tagesschau | tagesschau – Startseite | Allgemein | DE | [Feed](https://www.tagesschau.de/index~rss2.xml) |
| tagesschau | tagesschau – faktenfinder | Allgemein | DE | [Feed](https://www.tagesschau.de/faktenfinder/index~rss2.xml) |
| tagesschau | tagesschau – index~rdf.xml | Allgemein | DE | [Feed](https://www.tagesschau.de/index~rdf.xml) |
| tagesschau | tagesschau – infoservices/alle-meldungen-100~rss2.xml | Allgemein | DE | [Feed](https://www.tagesschau.de/infoservices/alle-meldungen-100~rss2.xml) |
| tagesschau | tagesschau – inland | Allgemein | DE | [Feed](https://www.tagesschau.de/inland/index~rss2.xml) |
| tagesschau | tagesschau – inland/gesellschaft | Allgemein | DE | [Feed](https://www.tagesschau.de/inland/gesellschaft/index~rss2.xml) |
| tagesschau | tagesschau – ausland | International | DE | [Feed](https://www.tagesschau.de/ausland/index~rss2.xml) |
| tagesschau | tagesschau – ausland/afrika | International | DE | [Feed](https://www.tagesschau.de/ausland/afrika/index~rss2.xml) |
| tagesschau | tagesschau – ausland/amerika | International | DE | [Feed](https://www.tagesschau.de/ausland/amerika/index~rss2.xml) |
| tagesschau | tagesschau – ausland/asien | International | DE | [Feed](https://www.tagesschau.de/ausland/asien/index~rss2.xml) |
| tagesschau | tagesschau – ausland/europa | International | DE | [Feed](https://www.tagesschau.de/ausland/europa/index~rss2.xml) |
| tagesschau | tagesschau – inland/innenpolitik | Politik | DE | [Feed](https://www.tagesschau.de/inland/innenpolitik/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/badenwuerttemberg | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/badenwuerttemberg/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/bayern | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/bayern/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/berlin | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/berlin/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/brandenburg | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/brandenburg/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/bremen | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/bremen/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/hamburg | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/hamburg/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/hessen | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/hessen/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/mecklenburgvorpommern | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/mecklenburgvorpommern/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/niedersachsen | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/niedersachsen/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/nordrheinwestfalen | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/nordrheinwestfalen/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/rheinlandpfalz | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/rheinlandpfalz/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/saarland | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/saarland/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/sachsen | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/sachsen/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/sachsenanhalt | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/sachsenanhalt/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/schleswigholstein | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/schleswigholstein/index~rss2.xml) |
| tagesschau | tagesschau – inland/regional/thueringen | Regional | DE | [Feed](https://www.tagesschau.de/inland/regional/thueringen/index~rss2.xml) |
| tagesschau | tagesschau – investigativ | Wirtschaft | DE | [Feed](https://www.tagesschau.de/investigativ/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft/finanzen | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/finanzen/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft/konjunktur | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/konjunktur/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft/technologie | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/technologie/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft/unternehmen | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/unternehmen/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft/verbraucher | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/verbraucher/index~rss2.xml) |
| tagesschau | tagesschau – wirtschaft/weltwirtschaft | Wirtschaft | DE | [Feed](https://www.tagesschau.de/wirtschaft/weltwirtschaft/index~rss2.xml) |
| tagesschau | tagesschau – wissen | Wissenschaft | DE | [Feed](https://www.tagesschau.de/wissen/index~rss2.xml) |
| tagesschau | tagesschau – wissen/forschung | Wissenschaft | DE | [Feed](https://www.tagesschau.de/wissen/forschung/index~rss2.xml) |
| tagesschau | tagesschau – wissen/gesundheit | Wissenschaft | DE | [Feed](https://www.tagesschau.de/wissen/gesundheit/index~rss2.xml) |
| tagesschau | tagesschau – wissen/klima | Wissenschaft | DE | [Feed](https://www.tagesschau.de/wissen/klima/index~rss2.xml) |
| WELT | Nachrichten - WELT | Allgemein | DE | [Feed](https://www.welt.de/feeds/latest.rss) |
| WELT | Wirtschaft - WELT | Wirtschaft | DE | [Feed](https://www.welt.de/feeds/section/wirtschaft.rss) |
| ZDFheute | ZDFheute | Allgemein | DE | [Feed](https://www.zdfheute.de/rss/zdf/nachrichten) |
| NZZ | Neueste Artikel - NZZ Nachrichten | Allgemein | CH | [Feed](https://www.nzz.ch/recent.rss) |
| NZZ | International – News & Hintergründe zum Ausland  /  NZZ Nachrichten | International | CH | [Feed](https://www.nzz.ch/international.rss) |
| NZZ | Wirtschaft – News, Hintergründe und Analysen  /  NZZ Nachrichten | Wirtschaft | CH | [Feed](https://www.nzz.ch/wirtschaft.rss) |
| SRF | Aktuelle News aus der Schweiz und weltweit – SRF | Allgemein | CH | [Feed](https://www.srf.ch/news/bnf/rss/1646) |
| SRF | Das Neueste – SRF | Allgemein | CH | [Feed](https://www.srf.ch/news/bnf/rss/19032223) |
| SRF | Schweiz – News aus dem Inland – SRF | Allgemein | CH | [Feed](https://www.srf.ch/news/bnf/rss/1890) |
| SRF | International – News aus dem Ausland – SRF | International | CH | [Feed](https://www.srf.ch/news/bnf/rss/1922) |
| SRF | Film und Serien: Kritiken, Streaming und Kinostarts  /  SRF Kultur | Kultur | CH | [Feed](https://www.srf.ch/kultur/bnf/rss/8726) |
| SRF | Gesellschaft und Religion: Debatten und Hintergründe  /  SRF Kultur | Kultur | CH | [Feed](https://www.srf.ch/kultur/bnf/rss/8798) |
| SRF | Kunst: Ausstellungen, Künstler und Museen  /  SRF Kultur | Kultur | CH | [Feed](https://www.srf.ch/kultur/bnf/rss/8774) |
| SRF | Literatur: Bücher, Autoren und Rezensionen  /  SRF Kultur | Kultur | CH | [Feed](https://www.srf.ch/kultur/bnf/rss/8762) |
| SRF | Musik: Jazz, Klassik, Konzerte und Künstler  /  SRF Kultur | Kultur | CH | [Feed](https://www.srf.ch/kultur/bnf/rss/8738) |
| SRF | SRF Kultur: Aktuelles aus der Kulturszene der Schweiz und weltweit | Kultur | CH | [Feed](https://www.srf.ch/kultur/bnf/rss/454) |
| SRF | Eishockey News: Aktuelle Nachrichten & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/3418) |
| SRF | Fussball – News, Analysen & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/2562) |
| SRF | Leichtathletik – News, Analysen & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/3042) |
| SRF | Mehr Sport – News, Analysen & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/3010) |
| SRF | Motorsport – News, Analysen & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/2958) |
| SRF | Ski alpin Allgemein – News, Analysen & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/787950) |
| SRF | Sport News aus der Schweiz und International – Sport – SRF | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/718) |
| SRF | Tennis – News, Analysen & Highlights | Sport | CH | [Feed](https://www.srf.ch/sport/bnf/rss/2814) |
| SRF | Technik: Aktuelles und Hintergründe – Wissen – SRF | Technik | CH | [Feed](https://www.srf.ch/bnf/rss/19920122) |
| SRF | Wirtschaft – News aus der Schweizer- und Weltwirtschaft – SRF | Wirtschaft | CH | [Feed](https://www.srf.ch/news/bnf/rss/1926) |
| SRF | Gesundheit: Medizin, Körper und Psyche  /  SRF Wissen | Wissenschaft | CH | [Feed](https://www.srf.ch/bnf/rss/19919909) |
| SRF | Mensch: Aktuelles und Hintergründe – Wissen – SRF | Wissenschaft | CH | [Feed](https://www.srf.ch/bnf/rss/19920107) |
| SRF | Nachhaltigkeit: Aktuelles und Hintergründe – Wissen – SRF | Wissenschaft | CH | [Feed](https://www.srf.ch/bnf/rss/19920002) |
| SRF | Natur und Tiere: Tierwelt, Artenvielfalt und Umwelt  /  SRF Wissen | Wissenschaft | CH | [Feed](https://www.srf.ch/bnf/rss/19920818) |
| SRF | SRF Wissen: Aktuelles aus der Wissenschaft | Wissenschaft | CH | [Feed](https://www.srf.ch/bnf/rss/630) |

## Englischsprachige Feeds

| Anbieter | Feed / Ressort | Thema | Herkunft | RSS / Atom |
|---|---|---|---|---|
| DW English | Deutsche Welle | Allgemein | DE | [Feed](https://rss.dw.com/rdf/rss-en-all) |
| DW English | Deutsche Welle: DW.com - Germany | Allgemein | DE | [Feed](https://rss.dw.com/rdf/rss-en-ger) |
| DW English | Deutsche Welle: DW.com - Top Stories | Allgemein | DE | [Feed](https://rss.dw.com/rdf/rss-en-top) |
| DW English | DW - English for Africa | International | DE | [Feed](https://rss.dw.com/rdf/rss-en-africa) |
| DW English | Deutsche Welle: DW.com | International | DE | [Feed](https://rss.dw.com/rdf/rss-en-asia) |
| DW English | Deutsche Welle: DW.com - Europe | International | DE | [Feed](https://rss.dw.com/rdf/rss-en-eu) |
| DW English | World  /  Deutsche Welle | International | DE | [Feed](https://rss.dw.com/rdf/rss-en-world) |
| DW English | Deutsche Welle: DW.com - Culture & Lifestyle | Kultur | DE | [Feed](https://rss.dw.com/rdf/rss-en-cul) |
| DW English | Deutsche Welle: DW.com - Sports | Sport | DE | [Feed](https://rss.dw.com/rdf/rss-en-sports) |
| DW English | DW Environment | Umwelt | DE | [Feed](https://rss.dw.com/xml/rss_en_environment) |
| DW English | Deutsche Welle: DW.com - Business | Wirtschaft | DE | [Feed](https://rss.dw.com/rdf/rss-en-bus) |
| DW English | Science  /  dw.com | Wissenschaft | DE | [Feed](https://rss.dw.com/xml/rss_en_science) |
| BBC News | BBC News – Allgemein | Allgemein | GB | [Feed](https://feeds.bbci.co.uk/news/rss.xml) |
| BBC News | BBC News – Großbritannien | Allgemein | GB | [Feed](https://feeds.bbci.co.uk/news/uk/rss.xml) |
| BBC News | BBC News – International | International | GB | [Feed](https://feeds.bbci.co.uk/news/world/rss.xml) |
| BBC News | BBC News – Technik | Technik | GB | [Feed](https://feeds.bbci.co.uk/news/technology/rss.xml) |
| BBC News | BBC News – Wirtschaft | Wirtschaft | GB | [Feed](https://feeds.bbci.co.uk/news/business/rss.xml) |
| BBC News | BBC News – Wissenschaft & Umwelt | Wissenschaft | GB | [Feed](https://feeds.bbci.co.uk/news/science_and_environment/rss.xml) |
| Financial Times | Companies | Allgemein | GB | [Feed](https://www.ft.com/companies?format=rss) |
| Financial Times | International homepage | International | GB | [Feed](https://www.ft.com/rss/home/international) |
| Financial Times | World | International | GB | [Feed](https://www.ft.com/world?format=rss) |
| Sky News | UK News - The latest headlines from the UK  /  Sky News | Allgemein | GB | [Feed](https://feeds.skynews.com/feeds/rss/uk.xml) |
| Sky News | US News - The latest headlines from the US  /  Sky News | Allgemein | GB | [Feed](https://feeds.skynews.com/feeds/rss/us.xml) |
| Sky News | Weird News - Strange and Odd News Stories  /  Sky News! | Allgemein | GB | [Feed](https://feeds.skynews.com/feeds/rss/strange.xml) |
| Sky News | Political News - International and UK Politics  /  Sky News | International | GB | [Feed](https://feeds.skynews.com/feeds/rss/politics.xml) |
| Sky News | The Latest News from the UK and Around the World  /  Sky News | International | GB | [Feed](https://feeds.skynews.com/feeds/rss/home.xml) |
| Sky News | World News - Breaking international news and headlines  /  Sky News | International | GB | [Feed](https://feeds.skynews.com/feeds/rss/world.xml) |
| Sky News | Entertainment News - Latest Celebrity & Showbiz News  /  Sky News | Kultur | GB | [Feed](https://feeds.skynews.com/feeds/rss/entertainment.xml) |
| Sky News | Tech News - Latest Technology and Gadget News  /  Sky News | Technik | GB | [Feed](https://feeds.skynews.com/feeds/rss/technology.xml) |
| Sky News | Business News - Markets reports and financial news from Sky | Wirtschaft | GB | [Feed](https://feeds.skynews.com/feeds/rss/business.xml) |
| The Economist | Latest Updates | Allgemein | GB | [Feed](https://www.economist.com/latest/rss.xml) |
| The Economist | Finance & economics | Wirtschaft | GB | [Feed](https://www.economist.com/finance-and-economics/rss.xml) |
| The Guardian | UK news  /  The Guardian | Allgemein | GB | [Feed](https://www.theguardian.com/uk-news/rss) |
| The Guardian | The Guardian | International | GB | [Feed](https://www.theguardian.com/international/rss) |
| The Guardian | World news  /  The Guardian | International | GB | [Feed](https://www.theguardian.com/world/rss) |
| The Guardian | Technology  /  The Guardian | Technik | GB | [Feed](https://www.theguardian.com/uk/technology/rss) |
| The Guardian | Business  /  The Guardian | Wirtschaft | GB | [Feed](https://www.theguardian.com/uk/business/rss) |
| The Guardian | Science  /  The Guardian | Wissenschaft | GB | [Feed](https://www.theguardian.com/science/rss) |
| ABC News USA | ABC News: Top Stories | Allgemein | US | [Feed](https://abcnews.com/abcnews/topstories) |
| CBS News | Home - CBSNews.com | Allgemein | US | [Feed](https://www.cbsnews.com/latest/rss/main) |
| CBS News | World - CBSNews.com | International | US | [Feed](https://www.cbsnews.com/latest/rss/world) |
| CNBC | International: Top News And Analysis | Wirtschaft | US | [Feed](https://www.cnbc.com/id/100727362/device/rss/rss.html) |
| CNBC | US Top News and Analysis | Wirtschaft | US | [Feed](https://www.cnbc.com/id/100003114/device/rss/rss.html) |
| Fox News | Latest & Breaking News on Fox News | Allgemein | US | [Feed](https://moxie.foxnews.com/google-publisher/latest.xml) |
| Fox News | Latest & Breaking News  /  Fox News | Allgemein | US | [Feed](https://www.foxnews.com/rss.xml?category=story) |
| Fox News | Travel News Today on Fox News | Allgemein | US | [Feed](https://moxie.foxnews.com/google-publisher/travel.xml) |
| Fox News | U.S. News Today on Fox News | Allgemein | US | [Feed](https://moxie.foxnews.com/google-publisher/us.xml) |
| Fox News | Health News Today on Fox News | Gesundheit | US | [Feed](https://moxie.foxnews.com/google-publisher/health.xml) |
| Fox News | Latest World News on Fox News | International | US | [Feed](https://moxie.foxnews.com/google-publisher/world.xml) |
| Fox News | Opinion News on Fox News | Meinung | US | [Feed](https://moxie.foxnews.com/google-publisher/opinion.xml) |
| Fox News | Latest Political News on Fox News | Politik | US | [Feed](https://moxie.foxnews.com/google-publisher/politics.xml) |
| Fox News | Latest Sports News Today on Fox News | Sport | US | [Feed](https://moxie.foxnews.com/google-publisher/sports.xml) |
| Fox News | Technology News Articles on Fox News | Technik | US | [Feed](https://moxie.foxnews.com/google-publisher/tech.xml) |
| NBC News | NBC News Top Stories | Allgemein | US | [Feed](https://feeds.nbcnews.com/nbcnews/public/news) |
| NBC News | NBC News World News | International | US | [Feed](https://feeds.nbcnews.com/nbcnews/public/world) |
| New York Times | NYT > Education | Allgemein | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Education.xml) |
| New York Times | NYT > The Upshot | Allgemein | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Upshot.xml) |
| New York Times | NYT > Top Stories | Allgemein | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/HomePage.xml) |
| New York Times | NYT > U.S. News | Allgemein | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/US.xml) |
| New York Times | NYT > World > Africa | International | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Africa.xml) |
| New York Times | NYT > World > Americas | International | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Americas.xml) |
| New York Times | NYT > World > Asia Pacific | International | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/AsiaPacific.xml) |
| New York Times | NYT > World > Europe | International | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Europe.xml) |
| New York Times | NYT > World > Middle East | International | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/MiddleEast.xml) |
| New York Times | NYT > World News | International | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/World.xml) |
| New York Times | NYT > U.S. > Politics | Politik | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Politics.xml) |
| New York Times | NYT > New York | Regional | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/NYRegion.xml) |
| New York Times | NYT > Sports > Baseball | Sport | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Baseball.xml) |
| New York Times | NYT > Sports > Golf | Sport | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Golf.xml) |
| New York Times | NYT > Sports > N.F.L. | Sport | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/ProFootball.xml) |
| New York Times | NYT > Sports > Soccer | Sport | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Soccer.xml) |
| New York Times | NYT > Technology | Technik | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Technology.xml) |
| New York Times | NYT > Technology > Personal Tech | Technik | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/PersonalTech.xml) |
| New York Times | NYT > Business | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Business.xml) |
| New York Times | NYT > Business > DealBook | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Dealbook.xml) |
| New York Times | NYT > Business > Economy | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Economy.xml) |
| New York Times | NYT > Business > Energy & Environment | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/EnergyEnvironment.xml) |
| New York Times | NYT > Business > Media | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/MediaandAdvertising.xml) |
| New York Times | NYT > Business > Small Business | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/SmallBusiness.xml) |
| New York Times | NYT > Your Money | Wirtschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/YourMoney.xml) |
| New York Times | NYT > Science | Wissenschaft | US | [Feed](https://rss.nytimes.com/services/xml/rss/nyt/Science.xml) |
| NPR | NPR Topics: News | Allgemein | US | [Feed](https://feeds.npr.org/1001/rss.xml) |
| NPR | NPR Topics: World | International | US | [Feed](https://feeds.npr.org/1004/rss.xml) |
| NPR | NPR Topics: Technology | Technik | US | [Feed](https://feeds.npr.org/1019/rss.xml) |
| NPR | NPR Topics: Business | Wirtschaft | US | [Feed](https://feeds.npr.org/1006/rss.xml) |
| PBS NewsHour | PBS News Hour - The Latest | Allgemein | US | [Feed](https://www.pbs.org/newshour/feeds/rss/headlines) |
| The Washington Post | Politics | Politik | US | [Feed](https://www.washingtonpost.com/arcio/rss/category/politics/) |
| CBC | CBC  /  British Columbia News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-britishcolumbia) |
| CBC | CBC  /  Calgary News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-calgary) |
| CBC | CBC  /  Canada News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada) |
| CBC | CBC  /  Edmonton News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-edmonton) |
| CBC | CBC  /  Indigenous - NEW | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-Indigenous) |
| CBC | CBC  /  Kamloops News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-kamloops) |
| CBC | CBC  /  Manitoba News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-manitoba) |
| CBC | CBC  /  Saskatchewan News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-saskatchewan) |
| CBC | CBC  /  Saskatoon News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-saskatoon) |
| CBC | CBC  /  Thunder Bay News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-canada-thunderbay) |
| CBC | CBC  /  Top Stories News | Allgemein | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-topstories) |
| CBC | CBC  /  Health News | Gesundheit | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-health) |
| CBC | CBC  /  World News | International | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-world) |
| CBC | CBC  /  Arts News | Kultur | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-arts) |
| CBC | CBC  /  Politics News | Politik | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-politics) |
| CBC | CBC  /  Golf News | Sport | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-sports-golf) |
| CBC | CBC  /  NHL News | Sport | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-sports-nhl) |
| CBC | CBC  /  Olympics-LatestStories | Sport | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-sports-olympics) |
| CBC | CBC  /  Soccer News | Sport | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-sports-soccer) |
| CBC | CBC  /  Sports News | Sport | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-sports) |
| CBC | CBC  /  Tennis News | Sport | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-sports-tennis) |
| CBC | CBC  /  Technology News | Technik | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-technology) |
| CBC | CBC  /  Business News | Wirtschaft | CA | [Feed](https://www.cbc.ca/webfeed/rss/rss-business) |
| Global News | Global News | Allgemein | CA | [Feed](https://globalnews.ca/feed/) |
| Global News | : World | International | CA | [Feed](https://globalnews.ca/world/feed/) |
| RNZ | RNZ Community Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/community.xml) |
| RNZ | RNZ Country Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/country.xml) |
| RNZ | RNZ Education Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/education.xml) |
| RNZ | RNZ IndoNZ Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/indonz.xml) |
| RNZ | RNZ Local Democracy Reporting Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/ldr.xml) |
| RNZ | RNZ News Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/news.xml) |
| RNZ | RNZ Pacific Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/pacific.xml) |
| RNZ | RNZ RNZ中文 Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/chinese.xml) |
| RNZ | RNZ Te Ao Māori Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/te-manu-korihi.xml) |
| RNZ | RNZ Weather Headlines | Allgemein | NZ | [Feed](https://www.rnz.co.nz/rss/weather.xml) |
| RNZ | RNZ Health Headlines | Gesundheit | NZ | [Feed](https://www.rnz.co.nz/rss/health.xml) |
| RNZ | RNZ World Headlines | International | NZ | [Feed](https://www.rnz.co.nz/rss/world.xml) |
| RNZ | RNZ Comment & Analysis Headlines | Meinung | NZ | [Feed](https://www.rnz.co.nz/rss/on-the-inside.xml) |
| RNZ | RNZ Election 2026 Headlines | Politik | NZ | [Feed](https://www.rnz.co.nz/rss/politics_election-2026.xml) |
| RNZ | RNZ Politics Headlines | Politik | NZ | [Feed](https://www.rnz.co.nz/rss/political.xml) |
| RNZ | RNZ New Zealand Headlines | Regional | NZ | [Feed](https://www.rnz.co.nz/rss/national.xml) |
| RNZ | RNZ Regions Headlines | Regional | NZ | [Feed](https://www.rnz.co.nz/rss/regional.xml) |
| RNZ | RNZ Sport Headlines | Sport | NZ | [Feed](https://www.rnz.co.nz/rss/sport.xml) |
| RNZ | RNZ Business Headlines | Wirtschaft | NZ | [Feed](https://www.rnz.co.nz/rss/business.xml) |
| Al Jazeera English | Al Jazeera – Breaking News, World News and Video from Al Jazeera | International | QA | [Feed](https://www.aljazeera.com/xml/rss/all.xml) |
| Euronews English | Latest News From Euronews  /  Euronews RSS | Allgemein | FR | [Feed](https://www.euronews.com/rss) |
| Euronews English | News  /  Euronews RSS | Allgemein | FR | [Feed](https://www.euronews.com/rss?level=theme&name=news) |
| France 24 English | France 24 - International breaking news, top stories and headlines | International | FR | [Feed](https://www.france24.com/en/rss) |
| France 24 English | News from Europe - Latest world headlines and daily news - France 24 | International | FR | [Feed](https://www.france24.com/en/europe/rss) |
| France 24 English | Business news, technology, media and finance reports - France 24 | Wirtschaft | FR | [Feed](https://www.france24.com/en/business-tech/rss) |
| Le Monde English | Artificial Intelligence : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/artificial-intelligence/rss_full.xml) |
| Le Monde English | Books : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/books/rss_full.xml) |
| Le Monde English | Cinema : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/cinema/rss_full.xml) |
| Le Monde English | Education in France : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/education/rss_full.xml) |
| Le Monde English | Fashion : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/fashion/rss_full.xml) |
| Le Monde English | Food : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/food/rss_full.xml) |
| Le Monde English | French Delights : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/french-delights/rss_full.xml) |
| Le Monde English | French Justice : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/police-and-justice/rss_full.xml) |
| Le Monde English | Global issues : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/global-issues/rss_full.xml) |
| Le Monde English | Le Monde.fr - Actualités et Infos en France et dans le monde | Allgemein | FR | [Feed](https://www.lemonde.fr/en/rss/une.xml) |
| Le Monde English | Lifestyle : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/lifestyle/rss_full.xml) |
| Le Monde English | Magazine : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/m-le-mag/rss_full.xml) |
| Le Monde English | Social Media : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/social-media/rss_full.xml) |
| Le Monde English | Travel : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/travel/rss_full.xml) |
| Le Monde English | United Kingdom : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/united-kingdom/rss_full.xml) |
| Le Monde English | United States : Latest news on Le Monde.fr. | Allgemein | FR | [Feed](https://www.lemonde.fr/en/united-states/rss_full.xml) |
| Le Monde English | Africa : Latest news on Le Monde.fr. | International | FR | [Feed](https://www.lemonde.fr/en/le-monde-africa/rss_full.xml) |
| Le Monde English | Americas : Latest news on Le Monde.fr. | International | FR | [Feed](https://www.lemonde.fr/en/americas/rss_full.xml) |
| Le Monde English | Asia and Pacific : Latest news on Le Monde.fr. | International | FR | [Feed](https://www.lemonde.fr/en/asia-and-pacific/rss_full.xml) |
| Le Monde English | Europe : Latest news on Le Monde.fr. | International | FR | [Feed](https://www.lemonde.fr/en/europe/rss_full.xml) |
| Le Monde English | Middle East : Latest news on Le Monde.fr. | International | FR | [Feed](https://www.lemonde.fr/en/middle-east/rss_full.xml) |
| Le Monde English | World : Latest news on Le Monde.fr. | International | FR | [Feed](https://www.lemonde.fr/en/international/rss_full.xml) |
| Le Monde English | Art : Latest news on Le Monde.fr. | Kultur | FR | [Feed](https://www.lemonde.fr/en/arts/rss_full.xml) |
| Le Monde English | Culture : Latest news on Le Monde.fr. | Kultur | FR | [Feed](https://www.lemonde.fr/en/culture/rss_full.xml) |
| Le Monde English | Music : Latest news on Le Monde.fr. | Kultur | FR | [Feed](https://www.lemonde.fr/en/music/rss_full.xml) |
| Le Monde English | French Politics : Latest news on Le Monde.fr. | Politik | FR | [Feed](https://www.lemonde.fr/en/politics/rss_full.xml) |
| Le Monde English | Environment : Latest news on Le Monde.fr. | Umwelt | FR | [Feed](https://www.lemonde.fr/en/environment/rss_full.xml) |
| Le Monde English | Economy : Latest news on Le Monde.fr. | Wirtschaft | FR | [Feed](https://www.lemonde.fr/en/economy/rss_full.xml) |
| Le Monde English | French Economy : Latest news on Le Monde.fr. | Wirtschaft | FR | [Feed](https://www.lemonde.fr/en/french-economy/rss_full.xml) |
| Le Monde English | World Economy : Latest news on Le Monde.fr. | Wirtschaft | FR | [Feed](https://www.lemonde.fr/en/world-economy/rss_full.xml) |
| CNA | CNA – Allgemein | Allgemein | SG | [Feed](https://www.channelnewsasia.com/api/v1/rss-outbound-feed?_format=xml) |
| CNA | CNA – Asien | Asien | SG | [Feed](https://www.channelnewsasia.com/api/v1/rss-outbound-feed?_format=xml&category=6511) |
| CNA | CNA – International | International | SG | [Feed](https://www.channelnewsasia.com/api/v1/rss-outbound-feed?_format=xml&category=6311) |
| CNA | CNA – Singapur | Singapur | SG | [Feed](https://www.channelnewsasia.com/api/v1/rss-outbound-feed?_format=xml&category=10416) |
| CNA | CNA – Sport | Sport | SG | [Feed](https://www.channelnewsasia.com/api/v1/rss-outbound-feed?_format=xml&category=10296) |
| CNA | CNA – Wirtschaft | Wirtschaft | SG | [Feed](https://www.channelnewsasia.com/api/v1/rss-outbound-feed?_format=xml&category=6936) |
| The Hindu | India Latest News: Top National Headlines Today & Breaking News  /  The Hindu | Allgemein | IN | [Feed](https://www.thehindu.com/news/national/feeder/default.rss) |
| The Hindu | News Today: Breaking News, Top Headlines & Live Updates  /  The Hindu | Allgemein | IN | [Feed](https://www.thehindu.com/news/feeder/default.rss) |
| The Hindu | News from Major Indian Metropolitan Cities Today  /  The Hindu | Allgemein | IN | [Feed](https://www.thehindu.com/news/cities/feeder/default.rss) |
| The Hindu | State News and Updates  /  Latest Updates from Different States  /  The Hindu | Allgemein | IN | [Feed](https://www.thehindu.com/news/states/feeder/default.rss) |
| The Hindu | The Hindu: Latest News today from India and the World, Breaking news, Top Headlines and Trending News Videos. | International | IN | [Feed](https://www.thehindu.com/feeder/default.rss) |
| The Hindu | World News: Latest International News & Updates  /  The Hindu | International | IN | [Feed](https://www.thehindu.com/news/international/feeder/default.rss) |
| The Hindu | Editorials, Editorial Opinions, Editorial News, The Hindu Opinion  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/editorial/feeder/default.rss) |
| The Hindu | Expert Views, Opinions, Comment, Editorial Column, News Columns  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/op-ed/feeder/default.rss) |
| The Hindu | Interviews, Political Interview, News Interview, Business Interview  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/interview/feeder/default.rss) |
| The Hindu | Leading News Stories, Lead Stories, Expert Views, Opinions, Analysis  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/lead/feeder/default.rss) |
| The Hindu | Letters From Readers, Readers Opinion, Readers Letters, Opinion Column  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/letters/feeder/default.rss) |
| The Hindu | Live Hockey scores, Hockey News, Updates & Commentary  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/sport/hockey/feeder/default.rss) |
| The Hindu | News Columns, Opinion Columns, Newspaper Columns, Editorial Columns  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/columns/feeder/default.rss) |
| The Hindu | Opinion Column, Readers Opinion, News Columns, Newspaper Articles  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/open-page/feeder/default.rss) |
| The Hindu | Opinions  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/feeder/default.rss) |
| The Hindu | Opinions  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/Readers-Editor/feeder/default.rss) |
| The Hindu | Opinions  /  The Hindu | Meinung | IN | [Feed](https://www.thehindu.com/opinion/Readers-Editor/corrections-and-clarifications/feeder/default.rss) |
| The Hindu | Athletics News, Sports News Athletics, Track And Field News  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/athletics/feeder/default.rss) |
| The Hindu | Badminton, Kabbadi, Volleyball, Table Tennis, Squash  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/other-sports/feeder/default.rss) |
| The Hindu | Football News, Football Scores, Premier League, La Liga, ISL  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/football/feeder/default.rss) |
| The Hindu | Live Cricket Scores, Cricket News, Analysis, Results & More  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/cricket/feeder/default.rss) |
| The Hindu | Live Scores, Latest Sports News, Results, Cricket Updates  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/feeder/default.rss) |
| The Hindu | Motorsports, F1 Latest News, Formula 1, Moto GP, Motogp News  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/motorsport/feeder/default.rss) |
| The Hindu | Tennis News, Updates, Tennis Scores, ATP, WTA, Grand Slams  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/tennis/feeder/default.rss) |
| The Hindu | “Horse Racing News”  /  The Hindu | Sport | IN | [Feed](https://www.thehindu.com/sport/races/feeder/default.rss) |
| The Hindu | Business News Today – Finance, Industry & Economy  /  The Hindu | Wirtschaft | IN | [Feed](https://www.thehindu.com/business/feeder/default.rss) |
| The Hindu | Business News Today – Finance, Industry & Economy  /  The Hindu | Wirtschaft | IN | [Feed](https://www.thehindu.com/business/agri-business/feeder/default.rss) |
| The Hindu | Economy news, Latest Economic News, GDP, World Economy, Indian Economy  /  The Hindu | Wirtschaft | IN | [Feed](https://www.thehindu.com/business/Economy/feeder/default.rss) |
| The Hindu | Industry News, Company News, Manufacturing News, Service Sector  /  The Hindu | Wirtschaft | IN | [Feed](https://www.thehindu.com/business/Industry/feeder/default.rss) |
| The Hindu | Stock Market Today: Sensex, Nifty, BSE, NSE Latest Updates  /  The Hindu | Wirtschaft | IN | [Feed](https://www.thehindu.com/business/markets/feeder/default.rss) |
| The Indian Express | The Indian Express | Allgemein | IN | [Feed](https://indianexpress.com/feed/) |
| The Indian Express | World  /  The Indian Express | International | IN | [Feed](https://indianexpress.com/section/world/feed/) |
| The Indian Express | Business  /  The Indian Express | Wirtschaft | IN | [Feed](https://indianexpress.com/section/business/feed/) |
| The Japan Times | Latest articles - The Japan Times | Allgemein | JP | [Feed](https://www.japantimes.co.jp/feed/) |
| South China Morning Post | China - South China Morning Post | Allgemein | HK | [Feed](https://www.scmp.com/rss/4/feed/) |
| South China Morning Post | Companies - South China Morning Post | Allgemein | HK | [Feed](https://www.scmp.com/rss/10/feed/) |
| South China Morning Post | Education - South China Morning Post | Allgemein | HK | [Feed](https://www.scmp.com/rss/318207/feed/) |
| South China Morning Post | News - South China Morning Post | Allgemein | HK | [Feed](https://www.scmp.com/rss/91/feed/) |
| South China Morning Post | Property - South China Morning Post | Allgemein | HK | [Feed](https://www.scmp.com/rss/96/feed/) |
| South China Morning Post | United States & Canada - South China Morning Post | Allgemein | HK | [Feed](https://www.scmp.com/rss/322262/feed/) |
| South China Morning Post | Health & Environment - South China Morning Post | Gesundheit | HK | [Feed](https://www.scmp.com/rss/318208/feed/) |
| South China Morning Post | Africa - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/322266/feed/) |
| South China Morning Post | Americas - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/322265/feed/) |
| South China Morning Post | Asia - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/3/feed/) |
| South China Morning Post | Australasia - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/322243/feed/) |
| South China Morning Post | East Asia - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/318214/feed/) |
| South China Morning Post | Europe - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/322263/feed/) |
| South China Morning Post | Middle East - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/322264/feed/) |
| South China Morning Post | Russia & Central Asia - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/322514/feed/) |
| South China Morning Post | South Asia - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/318216/feed/) |
| South China Morning Post | Southeast Asia - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/318215/feed/) |
| South China Morning Post | World - South China Morning Post | International | HK | [Feed](https://www.scmp.com/rss/5/feed/) |
| South China Morning Post | People & Culture - South China Morning Post | Kultur | HK | [Feed](https://www.scmp.com/rss/318202/feed/) |
| South China Morning Post | Diplomacy - South China Morning Post | Politik | HK | [Feed](https://www.scmp.com/rss/318199/feed/) |
| South China Morning Post | Politics - South China Morning Post | Politik | HK | [Feed](https://www.scmp.com/rss/318198/feed/) |
| South China Morning Post | Politics - South China Morning Post | Politik | HK | [Feed](https://www.scmp.com/rss/318206/feed/) |
| South China Morning Post | Hong Kong - South China Morning Post | Regional | HK | [Feed](https://www.scmp.com/rss/2/feed/) |
| South China Morning Post | Business - South China Morning Post | Wirtschaft | HK | [Feed](https://www.scmp.com/rss/92/feed/) |
| South China Morning Post | China Economy - South China Morning Post | Wirtschaft | HK | [Feed](https://www.scmp.com/rss/318421/feed/) |
| South China Morning Post | Global Economy - South China Morning Post | Wirtschaft | HK | [Feed](https://www.scmp.com/rss/12/feed/) |
| South China Morning Post | Hong Kong Economy - South China Morning Post | Wirtschaft | HK | [Feed](https://www.scmp.com/rss/318210/feed/) |
| South China Morning Post | Money & Wealth - South China Morning Post | Wirtschaft | HK | [Feed](https://www.scmp.com/rss/318200/feed/) |

## Technisch lesbar, aber vor Verwendung prüfen

| Anbieter | Feed | Jüngste Meldung | Grund |
|---|---|---|---|
| Süddeutsche Zeitung | [Bildung - SZ.de](https://rss.sueddeutsche.de/rss/bildung) | 2023-12-05 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| Süddeutsche Zeitung | [Karriere - SZ.de](https://rss.sueddeutsche.de/rss/Karriere) | 2025-05-26 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| tagesschau | [tagesschau – ausland/ozeanien](https://www.tagesschau.de/ausland/ozeanien/index~rss2.xml) | 2026-10-09 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| tagesschau | [tagesschau – wissen/technologie](https://www.tagesschau.de/wissen/technologie/index~rss2.xml) | 2025-05-01 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| SRF | [Bühne: Theater, Oper und Tanz  /  SRF Kultur](https://www.srf.ch/kultur/bnf/rss/8786) | 2026-10-06 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| DW English | [Deutsche Welle: DW.com - Visit Germany](https://rss.dw.com/rdf/rss-en-visitgermany) | 2026-02-25 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| Fox News | [Daily Science News on Fox News](https://moxie.foxnews.com/google-publisher/science.xml) | 2026-09-27 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| New York Times | [NYT > Sports > Basketball](https://rss.nytimes.com/services/xml/rss/nyt/ProBasketball.xml) | 2026-09-05 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| New York Times | [NYT > Sports > College Basketball](https://rss.nytimes.com/services/xml/rss/nyt/CollegeBasketball.xml) | 2026-03-18 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| New York Times | [NYT > Sports > College Football](https://rss.nytimes.com/services/xml/rss/nyt/CollegeFootball.xml) | 2025-12-14 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| New York Times | [NYT > Sports > Hockey](https://rss.nytimes.com/services/xml/rss/nyt/Hockey.xml) | 2026-08-13 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| New York Times | [NYT > Sports > Tennis](https://rss.nytimes.com/services/xml/rss/nyt/Tennis.xml) | 2026-08-21 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| CBC | [CBC  /  Curling News](https://www.cbc.ca/webfeed/rss/rss-sports-curling) | 2022-01-20 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| CBC | [CBC  /  Figure Skating News](https://www.cbc.ca/webfeed/rss/rss-sports-figureskating) | 2022-01-20 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| CBC | [CBC  /  Skiing News](https://www.cbc.ca/webfeed/rss/rss-sports-skiing) | 2022-01-17 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| RNZ | [RNZ In Depth Headlines](https://www.rnz.co.nz/rss/in-depth.xml) | 2026-10-07 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| ABC News Australia | [Just In](https://www.abc.net.au/news/feed/51120/rss.xml) | 2026-10-28 | Widerspruch: Aktueller Feed technisch abrufbar, offizielle Hilfe erklärt RSS seit 2024 für nicht mehr aktualisiert. Vor Verwendung prüfen. |
| The Hindu | [Budget 2026: Latest News, Budget Highlights and Expectations for FY 2026-27  /  The Hindu](https://www.thehindu.com/business/budget/feeder/default.rss) | 2026-08-06 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| South China Morning Post | [Diplomacy - South China Morning Post](https://www.scmp.com/rss/318213/feed/) | 2026-10-08 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| South China Morning Post | [Boxing - South China Morning Post](https://www.scmp.com/rss/318217/feed/) | 2026-07-26 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |
| South China Morning Post | [Investor Relations - South China Morning Post](https://www.scmp.com/rss/7/feed/) | 2026-10-12 | Keine Meldung innerhalb der letzten 14 Tage; kann auch selten erscheinendes Angebot sein. |

## Nicht in die reguläre Liste aufgenommen

Bei FOCUS Online, SWI swissinfo Deutsch, The Independent, CNN wurde unter den geprüften Kandidaten kein technisch lesbarer Nachrichtenfeed bestätigt. Das ist keine Aussage, dass diese Anbieter generell kein RSS mehr anbieten. Fehlermeldungen und geprüfte Adressen stehen im [Prüfprotokoll](../../legacy/research/rss/feed-research-raw.json). Auch einzelne leere oder nicht abrufbare Ressortfeeds anderer Anbieter wurden ausgeschlossen.

Für Reuters und AP wurde in dieser Recherche kein öffentlicher Feed technisch bestätigt; veraltete Adressen oder Drittanbieter-Spiegel wurden nicht ergänzt.

ABC Australia: Der Anbieter ist wegen widersprüchlicher Angaben nur zur Nachprüfung vorgesehen. Die [offizielle Hilfe](https://help.abc.net.au/hc/en-us/articles/6147104938383-Why-are-RSS-feeds-no-longer-being-updated) erklärt seit 2024, RSS nicht mehr zu aktualisieren. Den aktuellen technischen Stand dokumentiert das Prüfprotokoll.

## Reproduzieren

Die Quellen und Prüfschritte liegen unter `research/rss/`. `collect.py` lädt Verzeichnisse und prüft die gefundenen Feed-Adressen. `supplement.py` ergänzt die dokumentierten tagesschau-Regionen. `build_catalog.py` erstellt JSON, OPML und diese Übersicht aus dem Prüfprotokoll. Die Skripte benötigen Python 3 und für die Recherche Internetzugang.
