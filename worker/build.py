#!/usr/bin/env python3
"""Packs the package into dist/: anh-render.pyz plus the two scripts around it.

These three files are what a job hands to the sandbox (setup.files). The
archive is reproducible: same sources, same bytes.
"""

import shutil
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent


def build(dist=ROOT / "dist"):
    dist = Path(dist)
    dist.mkdir(parents=True, exist_ok=True)
    target = dist / "anh-render.pyz"
    with zipfile.ZipFile(target, "w") as archive:
        entries = [("__main__.py", ROOT / "anh_render/__main__.py")]
        entries += [("anh_render/" + p.name, p) for p in sorted((ROOT / "anh_render").glob("*.py"))]
        for name, path in entries:
            info = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            archive.writestr(info, path.read_bytes())
    for name in ("install.py", "anh-render.py"):
        shutil.copyfile(ROOT / name, dist / name)
    return target


if __name__ == "__main__":
    print(build())
