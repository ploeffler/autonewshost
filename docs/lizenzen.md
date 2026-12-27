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
| piper-tts 1.3.0 | Sprachausgabe (`render_segment.py`, `promo_voice.py`) | GPL-3.0 (Projekt `piper1-gpl`) | vereinbar; Worker mit Piper muss unter GPL stehen | bestätigen |
| Stimme `de_DE-thorsten-high` (Thorsten-Voice) | Standardstimme, Download nach `models/` | CC0-1.0 laut Modellkarte (Thorsten-Datensatz) | vereinbar | bestätigen |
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

`assets/` enthält Bilder (`host.png`, `presenter.png`, `background.jpg`, `logo*.png`, `style-examples/*`). Die Herkunft ist nicht durchgehend dokumentiert; einige Stilbeispiele nennen bekannte Figuren und Marken als Stil-Vorbild (zum Beispiel Pumuckl, Biene Maja, Pixar/Disney). Solche Dateien dürfen nicht unter der GPL neu veröffentlicht werden, wenn Rechte Dritter berührt sind. **Offen:** je Datei Herkunft klären; bis dahin bleiben sie im Altbestand (`legacy/` bzw. Tag `python-0.2`) und werden nicht in den Neuaufbau übernommen.

## 5. WordPress-Umfeld des Neuaufbaus

| Bestandteil | Lizenz | Hinweis |
|---|---|---|
| Factchecker (`cross-source-fact-check`) | GPL-3.0-or-later (Plugin-Kopf, `LICENSE` im Repository) | Voraussetzung; vereinbar |
| WordPress | GPL-2.0-or-later | GPL-3.0-or-later-Plugins sind vereinbar |
| Blocksy (nur Entwicklungsstack) | GPL-2.0-or-later | nicht ausgeliefert |

## Folgen für die nächsten Pakete

1. **W0-B:** Plugin-Kopf `License: GPL-3.0-or-later`, `License URI: https://www.gnu.org/licenses/gpl-3.0.html`.
2. **W3-D (Worker):** Piper, espeak-ng und FFmpeg sind zulässig; Avatar- und Bildmodelle erst nach Klärung der offenen Zeilen.
3. **Offene Punkte für Peter:** Herkunft der Bilder in `assets/` (Abschnitt 4); Gewichte von SadTalker und SD-Turbo (Abschnitt 2); Mitwirkende Dritte im Altbestand.
