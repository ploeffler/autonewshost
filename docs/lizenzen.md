# Lizenzen von Drittbibliotheken und Modellen

Stand: 27.12.2026 (W0-A). Zweck: Vor dem Wechsel von autonewshost auf **GPL-3.0-or-later** klären, welche Drittbestandteile des Python-Altbestands (künftig `legacy/`) mit der GPL vereinbar sind und was beim Neuaufbau (Worker, W3-D/W5-C) übernommen werden darf.

**Wichtig:** Diese Liste stammt aus dem Wissen der Sitzung und aus den Angaben im Repository, nicht aus einer Prüfung der Pakete selbst. Alle Lizenzangaben sind vor der Übernahme von Code bzw. vor dem Ausliefern eines Modells an der jeweiligen Quelle (PyPI-Metadaten, Lizenzdatei, Modellkarte) zu bestätigen. Eine Rechtsberatung ist das nicht. Spalte „Prüfstand“: **sicher** = allgemein bekannt und eindeutig, **bestätigen** = vor Verwendung an der Quelle gegenprüfen, **offen** = Entscheidung nötig.

## Grundsätze zur Vereinbarkeit

- Für Code, der **in** das GPL-Plugin eingebunden oder mit ihm ausgeliefert wird: MIT, BSD, ISC, Apache-2.0 (nur mit GPL-3.0, nicht mit GPL-2.0-only), LGPL und GPL-3.0 sind vereinbar. Lizenzen mit Nutzungsbeschränkungen (nicht kommerziell, „Responsible-AI“-Auflagen, Umsatzgrenzen) sind **nicht** GPL-vereinbar.
- Der geplante **Worker** läuft als eigener Prozess in der Sandbox und wird über Dateien und Aufträge angesprochen (kein Linken mit dem Plugin). Für ihn gelten die Lizenzen seiner eigenen Pakete; die Vereinbarkeit mit dem Plugin ist dadurch weniger eng, trotzdem wird er unter GPL-3.0-or-later veröffentlicht, wenn er GPL-Bestandteile (Piper, espeak-ng) enthält.
- **Modelle und Gewichte** sind keine Software im Sinne der GPL. Sie werden nicht im Repository ausgeliefert, sondern bei der Einrichtung heruntergeladen. Ihre Lizenz gilt getrennt und ist in der Dokumentation zu nennen.
- Die **Nutzungsrichtlinie** (`NUTZUNGSRICHTLINIE.md`) ist nach dem Wechsel ein Hinweis zur Nutzung der erzeugten Inhalte, **keine** Lizenzbedingung (eine zusätzliche Einschränkung widerspräche GPL-3.0 §10).
- **Eigene Urheberrechte:** Der bisherige Code (PolyForm Noncommercial mit Zusatzbedingung) stammt nach den Angaben im Repository von `ploeffler`; eine Neulizenzierung durch die Rechteinhaberin bzw. den Rechteinhaber ist möglich. Mitwirkende Dritte sind zu prüfen (`git shortlog -sne`); der PNH-Stand lag früher bereits unter GPL-3.0 (siehe `START.md`, Herkunft).

## 1. Sprachausgabe und Systemwerkzeuge

| Bestandteil | Verwendung im Altbestand | Lizenz | GPL-3.0-Vereinbarkeit | Prüfstand |
|---|---|---|---|---|
| piper-tts (Altbestand 1.3.0, `worker/` 1.9.2) | Sprachausgabe | GPL-3.0-or-later (Projekt `piper1-gpl`, PyPI-Metadaten 1.9.2) | vereinbar; Worker mit Piper steht unter GPL | für 1.9.2 bestätigt (W3-D) |
| Stimme `de_DE-thorsten-high` (Thorsten-Voice) | Standardstimme im Altbestand | Datensatz CC0, aber laut Modellkarte auf der Lessac-Stimme weitertrainiert (siehe Abschnitt 6) | **offen**; im Worker nicht verwendet | geprüft (W3-D) |
| espeak-ng | Rückfall-Sprachausgabe, Systempaket | GPL-3.0-or-later | vereinbar | sicher |
| FFmpeg | Videokomposition, Systempaket | LGPL-2.1+ oder GPL-2+/3 je nach Build | vereinbar, wenn als eigener Prozess aufgerufen; Build des Zielsystems prüfen | sicher |
| fonts-dejavu-core | Schrift für Einblendungen | freie Bitstream-Vera/DejaVu-Lizenz | vereinbar | sicher |

## 2. Avatar- und Bildmodelle

| Bestandteil | Verwendung im Altbestand | Lizenz | GPL-3.0-Vereinbarkeit | Prüfstand |
|---|---|---|---|---|
| SadTalker (Code, `OpenTalker/SadTalker`) | sprechender Moderator (`reel_models.py`, `setup_reel_runtime.py`) | Apache-2.0 | Code vereinbar | bestätigen |
| SadTalker-Gewichte (`SadTalker_V0.0.2_256.safetensors`, `mapping_00229-model.pth.tar`) | Download aus GitHub-Release | Lizenz der Gewichte nicht eindeutig; Herkunft der Trainingsdaten (u. a. VoxCeleb) beachten | **offen**; nicht ausliefern, vor Einsatz klären | offen |
| facexlib-Gewichte (`alignment_WFLW_4HG`, `detection_Resnet50_Final`) | Download von `xinntao/facexlib` | Code MIT; Gewichtslizenz je Modell | bestätigen | bestätigen |
| SD-Turbo (`stabilityai/sd-turbo`) | Entwurf fiktiver Moderatoren und Studios (Bilder) | Stability AI Community License bzw. frühere nicht-kommerzielle Lizenz | **nicht GPL-vereinbar** (Nutzungsbeschränkungen); nur als getrennt heruntergeladenes, optionales Modell mit eigenem Hinweis, nicht als Bestandteil | offen |
| FLUX.1-schnell | nur Kandidat (`docs/guide/recherche-lokale-ki.md`) | Apache-2.0 | vereinbar (Modellkarte bestätigen) | bestätigen |
| SD 1.5 / SDXL / LTX-Video | nur Kandidaten ebenda | je Checkpoint verschieden (zum Teil OpenRAIL-Auflagen, eigene Lizenzen) | je Checkpoint prüfen | offen |

Empfehlung: Im neuen Worker (W3-D) Piper und FFmpeg übernehmen; Avatar- und Bildmodelle erst nach Klärung der Zeilen „offen“ aufnehmen oder als austauschbare, ausdrücklich getrennt lizenzierte Provider führen.

## 3. Python-Pakete (`requirements.txt`, `requirements-reel-*.txt`)

Alle Zeilen: Lizenz nach den PyPI-Angaben, Prüfstand **bestätigen**, sofern nicht anders vermerkt. Sie werden nicht ausgeliefert, sondern bei der Einrichtung installiert.

| Paket | Lizenz | GPL-3.0 |
|---|---|---|
| accelerate, diffusers, transformers, huggingface-hub, safetensors | Apache-2.0 | vereinbar |
| torch, torchvision | BSD-3-Clause | vereinbar |
| numpy, scipy, scikit-image, joblib, face-alignment | BSD-3-Clause | vereinbar |
| librosa | ISC | vereinbar |
| soundfile | BSD-3-Clause (Bibliothek libsndfile: LGPL-2.1+) | vereinbar |
| opencv-python(-headless), opencv-contrib-python-headless | Apache-2.0 / MIT (Wheels bündeln LGPL-FFmpeg) | vereinbar |
| Pillow | MIT-CMU (HPND) | vereinbar |
| tqdm | MPL-2.0 und MIT | vereinbar |
| omegaconf | BSD-3-Clause | vereinbar |
| einops, argon2-cffi, pydub, PyYAML, resampy, jsonschema, ruff | MIT | vereinbar |
| mmcv-lite, mmdet, mmengine, mmpose, kornia, yacs, basicsr, gfpgan | Apache-2.0 | vereinbar |
| imageio, imageio-ffmpeg, numba, llvmlite | BSD-2-Clause (imageio-ffmpeg bündelt ein FFmpeg-Binary) | vereinbar, FFmpeg-Build beachten |
| facexlib | MIT | vereinbar |

CI-Werkzeuge (nicht Teil der Auslieferung): Playwright (Apache-2.0), axe-core (MPL-2.0), Graphviz (EPL-1.0), GitHub-Actions-Aktionen (je eigene Lizenz).

## 4. Eigene Bilder und Medien im Repository

`assets/` enthält Bilder aus zwei Quellen:

- **Stilbeispiele** (`style-examples/*`), geklärt: Sie wurden am 01.11.2026 mit Codex neu erzeugt und zeigen keine bestehenden Figuren; Einzelheiten in [`assets/style-examples/README.md`](../assets/style-examples/README.md). Peter hat am 30.12.2026 bestätigt, dass sie im Plugin bleiben. Verkleinert liegen sie dort unter `plugin/autonewshost/assets/style-library/` als Bilder der 14 Darstellungsstile ([website-stil.md](website-stil.md#darstellungsstile-für-bilder-und-videos)). Deren Namen und Texte nennen keine Werke, Studios, Marken oder Figuren.
- **Übrige Bilder** (`host.png`, `presenter.png`, `background.jpg`, `logo*.png`): Die Herkunft ist nicht dokumentiert. **Offen:** je Datei klären; bis dahin bleiben sie im Altbestand und kommen nicht in das Plugin.

## 5. WordPress-Umfeld des Neuaufbaus

| Bestandteil | Lizenz | Hinweis |
|---|---|---|
| Factchecker (`cross-source-fact-check`) | GPL-3.0-or-later (Plugin-Kopf, `LICENSE` im Repository) | Herkunft des Nachrichtenteils (`src/Newsdesk/`), keine Voraussetzung mehr; vereinbar |
| WordPress | GPL-2.0-or-later | GPL-3.0-or-later-Plugins sind vereinbar |
| Blocksy (nur Entwicklungsstack) | GPL-2.0-or-later | nicht ausgeliefert |

## Folgen für die nächsten Pakete

1. **W0-B:** Plugin-Kopf `License: GPL-3.0-or-later`, `License URI: https://www.gnu.org/licenses/gpl-3.0.html`.
2. **W3-D (Worker):** umgesetzt mit Piper und FFmpeg und den Stimmen aus Abschnitt 6; Avatar- und Bildmodelle erst nach Klärung der offenen Zeilen.
3. **Offene Punkte für Peter:** Herkunft der Bilder in `assets/` außer den Stilbeispielen (Abschnitt 4); Gewichte von SadTalker und SD-Turbo (Abschnitt 2); Mitwirkende Dritte im Altbestand.

## 6. Befund W3-D: Piper und Stimmen im Worker (27.12.2026)

An der Quelle geprüft: PyPI-Metadaten der installierten Pakete (Python 3.13) und die Modellkarten in [`rhasspy/piper-voices`](https://huggingface.co/rhasspy/piper-voices). Keine Rechtsberatung.

### Pakete

`worker/install.py` installiert sie in der Sandbox; nichts davon liegt im Repository oder im Plugin.

| Paket | Version | Lizenz laut Metadaten | GPL-3.0 |
|---|---|---|---|
| piper-tts | 1.9.2 | GPL-3.0-or-later; enthält die Sprachdaten von espeak-ng (GPL-3.0-or-later), Teile aus g2pW (Apache-2.0) und Nakdimon (MIT) | vereinbar |
| onnxruntime | 1.32.0 | MIT | vereinbar |
| pathvalidate | 3.3.1 | MIT | vereinbar |
| numpy | 2.5.5 | BSD-3-Clause und weitere freie (0BSD, MIT, Zlib, CC0) | vereinbar |
| protobuf | 7.37.1 | BSD-3-Clause | vereinbar |
| flatbuffers | 26.12.11 | Apache-2.0 | vereinbar |
| packaging | 26.4 | Apache-2.0 oder BSD-2-Clause | vereinbar |
| Pillow | 13.0.0 | MIT-CMU | vereinbar |

`worker/` steht wie das Plugin unter GPL-3.0-or-later. FFmpeg (mit libx264, damit GPL) wird als eigener Prozess aufgerufen.

### Avatar (W5-C)

Keine neuen Pakete und keine Modelle: Die Mundanimation stammt aus dem eigenen `legacy/scripts/lipsync.py`, die Figuren `alex` und `kim` sind eigene Zeichnungen im Quelltext (`worker/anh_render/avatar.py`), alles GPL-3.0-or-later. SadTalker und die übrigen Modelle aus Abschnitt 2 sind weiterhin offen und wurden nicht übernommen.

### Stimmen

Das Repository `piper-voices` nennt MIT; je Stimme zählen zusätzlich Datensatz und Ausgangsmodell der Modellkarte.

| Stimme | Datensatz | trainiert auf | Verwendung |
|---|---|---|---|
| `de_DE-thorsten-medium` | CC0 (Thorsten-Voice) | `nl_BE` rdh (CC0, von Grund auf trainiert) | **Standard Deutsch** |
| `en_US-joe-medium` | CC0 (OHF-Voice) | `nl_BE` rdh (CC0) | **Standard Englisch** |
| `de_DE-thorsten-high` | CC0 (Thorsten-Voice) | `en_US` lessac | nicht verwendet |
| `en_US-lessac-*` | Blizzard 2013 (Lessac) | – | nicht verwenden |

**Befund:** Die Lizenz der Lessac-Aufnahmen ([Blizzard 2013](https://www.cstr.ed.ac.uk/projects/blizzard/2013/lessac_blizzard2013/license.html)) erlaubt nur Forschungszwecke und schließt kommerzielle Nutzung aus, ausdrücklich auch für Sprachsynthese. Ob das auf Stimmen durchschlägt, die auf der Lessac-Stimme nur weitertrainiert wurden, ist rechtlich offen. Der Worker verwendet deshalb nur Stimmen ohne Lessac in der Herkunft. Wer in `presenter.voice` eine andere Stimme einträgt, muss sie selbst installieren und ihre Modellkarte prüfen.

Weitere Standardstimmen seit W5-E (Datensatz laut Modellkarte, keine auf Lessac trainiert; Liste und Lizenzen: [`sprachen.md`](sprachen.md)): `es_ES-davefx-medium`, `fr_FR-siwis-medium`, `it_IT-paola-medium`, `nl_BE-rdh-medium`, `pl_PL-darkman-medium`, `pt_BR-faber-medium`, `sv_SE-nst-medium`. Ausgangsmodelle: `nl_BE` rdh (CC0), `en_US` hifi_tts_92 (Hi-Fi TTS) oder von Grund auf trainiert. `install.py` lädt sie nur auf Anforderung.

### Weitere Stimmen für Deutsch und Englisch (S-A, 29.12.2026)

Geprüft: Modellkarten in `piper-voices` (Stand `b35e8d7`), dazu die Seiten der Datensätze und des Ausgangsmodells, soweit verlinkt. Eine Stimme wird nur aufgenommen, wenn Datensatz **und** Ausgangsmodell eine Nutzung ohne Einschränkung auf Forschung oder nicht kommerzielle Zwecke erlauben und das an der Quelle bestätigt ist.

**Aufgenommen:**

| Stimme | Datensatz | trainiert auf | Belege |
|---|---|---|---|
| `de_DE-kerstin-medium` | CC0 (Open Home Foundation, „Kerstin 1.0“, rund 2 Stunden, eine Sprecherin) | `en_US` hifi_tts_92 (CC BY 4.0) | [Modellkarte](https://huggingface.co/rhasspy/piper-voices/blob/main/de/de_DE/kerstin/medium/MODEL_CARD), [Datensatz](https://mozilladatacollective.com/datasets/cmi7mgbam000bnx074097g2yg) |
| `en_US-kathleen-medium` | CC0 (Open Home Foundation, „Kathleen 1.0“, rund 1 Stunde, eine Sprecherin) | `en_US` hifi_tts_92 (CC BY 4.0) | [Modellkarte](https://huggingface.co/rhasspy/piper-voices/blob/main/en/en_US/kathleen/medium/MODEL_CARD), [Datensatz](https://mozilladatacollective.com/datasets/cmid4ekjn00b8nu07xonhj0x8) |

Ausgangsmodell `en_US-hifi_tts_92-medium`: von Grund auf trainiert auf [Hi-Fi TTS](https://www.openslr.org/109/) (CC BY 4.0, NVIDIA; gemeinfreie LibriVox-Aufnahmen von Cori Samuel). Die Namensnennung steht in [`sprachen.md`](sprachen.md). Die Datensatzseiten verlangen außerdem, nicht nach der Identität der Sprecherinnen zu forschen.

**Deutsch, nicht aufgenommen:**

| Stimme | Datensatz | trainiert auf | Grund |
|---|---|---|---|
| `de_DE-kerstin-low` | CC0 | `en_US` ryan | Ryan-Aufnahmen sind CC BY-NC-SA 4.0 (nicht kommerziell) |
| `de_DE-thorsten-low` | CC0 | `en_US` ryan | wie oben |
| `de_DE-karlsson-low` | M-AILABS („See URL“) | `en_US` ryan | wie oben; Lizenztext des Datensatzes nicht bestätigt |
| `de_DE-pavoque-low` | CC BY-NC-SA 4.0 | `en_US` ryan | nicht kommerziell |
| `de_DE-eva_k-x_low`, `de_DE-ramona-low` | M-AILABS („See URL“) | von Grund auf | Lizenztext des Datensatzes nicht bestätigt; geringe Qualität |
| `de_DE-thorsten-high` | CC0 | `en_US` lessac | Lessac, siehe oben |
| `de_DE-thorsten_emotional-medium` (8 Stimmungen) | CC0 | `de_DE` thorsten medium | Lizenz geklärt, aber derselbe Sprecher wie die Standardstimme, keine unterscheidbare zweite Stimme |
| `de_DE-mls-medium` (236 Sprecher) | CC BY 4.0 ([MLS](https://www.openslr.org/94), LibriVox) | von Grund auf | Lizenz geklärt; seit S-C mit sechs Sprechern aufgenommen, siehe unten |

**Nachtrag S-C (29.12.2026), `de_DE-mls-medium`:** aufgenommen mit den Sprechern 148, 106, 156, 173, 34 und 192. Belege: [Modellkarte](https://huggingface.co/rhasspy/piper-voices/blob/main/de/de_DE/mls/medium/MODEL_CARD) („Trained from scratch“, Datensatz CC BY 4.0) und [MLS](https://www.openslr.org/94). CC BY verlangt die Namensnennung; sie steht in [`sprachen.md`](sprachen.md). `install.py` lädt das Modell nur auf Anforderung, mit fester Prüfsumme. Auswahl: alle 236 Sprecher erzeugt, 48 davon mit zwei Texten von einer Spracherkennung (Whisper small) abschreiben lassen, daraus je drei tiefe und hohe mit deutlichem Abstand in der Tonhöhe. Angehört hat sie noch niemand.

**Englisch, nicht aufgenommen:**

| Stimme | Grund |
|---|---|
| `en_US-lessac-*`; `en_US-libritts_r-medium` (auf lessac trainiert) | Lessac, nur Forschung |
| `en_US-ryan-*`; auf ryan trainiert: `en_US-amy-low`, `en_US-kathleen-low`, `en_GB-alan-low`, `en_GB-southern_english_female-low` | Ryan-Aufnahmen CC BY-NC-SA 4.0 |
| `en_US-hfc_female-medium`, `en_US-hfc_male-medium`, `en_GB-semaine-medium`, `en_US-l2arctic-medium` | Datensatz nur nicht kommerziell (CC BY-NC-SA bzw. CC BY-NC) |
| `en_GB-alan-medium` | Datensatz „All rights reserved“ |
| `en_US-arctic-medium` | elf von 18 Sprechern ohne Lizenzangabe |
| `en_US-amy-medium`, `en_US-danny-medium`, `en_US-kusal-medium`, `en_GB-jenny_dioco-medium` | Lizenz nur als „See URL“ angegeben, nicht bestätigt |
| `en_US-mike-medium` | laut Modellkarte CC0 (OHF-Voice) auf rdh; Datensatz nicht an der Quelle bestätigt. Naheliegender Kandidat für eine dritte Stimme |
| `en_US-bryce-medium`, `en_US-john-medium`, `en_US-kristin-medium`, `en_US-norman-medium`, `en_US-ljspeech-*`, `en_GB-cori-high` | laut Modellkarte gemeinfrei, Training extern beschrieben; Herkunft nicht weiter geprüft |
| `en_GB-northern_english_male-medium`, `en_GB-southern_english_female-medium` | Datensatz CC BY-SA 4.0; Folgen der Weitergabe unter gleichen Bedingungen nicht geklärt |
| `en_US-sam-medium`, `en_US-reza_ibrahim-medium`, `en_GB-cori-medium`, `en_GB-alba-medium`, `en_GB-aru-medium`, `en_GB-vctk-medium`, `en_US-hifi_tts_92-medium`, `en_US-libritts-high` | laut Modellkarte frei (Apache-2.0, CC0 bzw. CC BY 4.0); nicht gebraucht und nicht weiter geprüft |

## 7. Docker-Image (ab 1.6)

`docker/Dockerfile` installiert aus den Paketquellen von Debian `ffmpeg` (mit libx264, damit GPL) und `fonts-dejavu-core` (freie Bitstream-Vera/DejaVu-Lizenz). `worker/install.py` legt Piper und seine Pakete unter `/opt/anh-render/venv` ab (Versionen und Lizenzen: Abschnitt 6, Piper unter GPL-3.0-or-later) und die Stimmen unter `/opt/anh-render/voices`; eingebaut sind nur die freigegebenen Stimmen aus Abschnitt 6. Das Plugin ruft FFmpeg und Piper als eigene Prozesse auf. Die Lizenztexte liegen im Image unter `/usr/share/doc/<Paket>/copyright` bzw. in den `*.dist-info`-Ordnern der Python-Pakete.

**Offen vor dem nächsten veröffentlichten Image (2.0):** Wer das Image weitergibt, gibt GPL-Programme als Binärdateien weiter. Vorher klären, wie die Quelltexte genau der enthaltenen Paketversionen angeboten und welche Hinweise mitgegeben werden. Das gilt ebenso für Piper (samt espeak-ng-Daten), für die Namensnennungen der Stimmen und für die Bestandteile des Basisimages. Selbst gebaute Images, die niemand weitergibt, sind davon nicht betroffen. Keine Rechtsberatung.
