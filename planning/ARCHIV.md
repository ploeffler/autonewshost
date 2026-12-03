# planning/ – Archiv

Dieser Ordner ist **Archiv** (Entscheidung Peter, 28.11.2026, PersonalNewsHost-Issue #208). Er dokumentiert die frühere Aufgabensteuerung über ein JSON-Board und wird nicht mehr gepflegt.

- **Aufträge sind GitHub-Issues.** Maßgeblich sind offene Issues, ihre Kommentare (Entscheidungen, Übergaben) und das Label `in-arbeit:code`. Ablauf: `START.md`.
- `task-board.json`, `fortschritt.yaml`, `arbeitspakete.yaml`, `client-protocol.json`, `github-task-map.json` und die `*-ergaenzung.yaml` sind ein eingefrorener Stand. Nicht mehr bearbeiten, keine Aufgaben mehr darüber beanspruchen.
- Code entfernt in PR #134 (#54): der Board-Client, der Abgleich nach GitHub-Issues, der Board-Import, ihr Workflow und ihre Tests. Die Daten in diesem Ordner bleiben unverändert; aus `workflow-minutes.json` ist nur der Eintrag des entfernten Workflows gestrichen. Keine `coord:`-Commits mehr.
- **Nicht löschen oder verschieben:** Einige Skripte und Tests lesen hier noch Daten, z. B. `workflow-minutes.json` (Minutenbudget, `scripts/show_schedule.py`), `documentation-release.json` und `task-board.json` (beide nur `scripts/check_documentation_release.py`; `scripts/update_check.py` liest seit PR #135 (#56) nichts mehr aus `planning/`) sowie `research/video_style_library.json` (`scripts/sender_style.py`). Ein Umzug an einen passenden Ort ist ein eigenes Issue.
- Die Texte der früheren Aufgaben stehen auch in den übernommenen Issues; bei Abweichung gilt das Issue.
