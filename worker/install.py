#!/usr/bin/env python3
"""Prepares a Linux environment (the OpenHands sandbox) for anh-render.

This is the only step that needs the network; rendering works offline
afterwards. One German and one English voice are always fetched;
"python3 install.py fr es" adds the default voices of other languages,
"python3 install.py de_DE-kerstin-medium" one voice by name; a speaker
number such as "#17" after the name does not matter. Voices: see
docs/lizenzen.md. Their
checksums are pinned. Standard library only, as it runs before anything is
installed.
"""

import hashlib
import os
import shutil
import subprocess
import sys
import time
import urllib.request
from pathlib import Path

BASE = "https://huggingface.co/rhasspy/piper-voices/resolve/main"
REQUIREMENTS = ["piper-tts==1.9.2", "pillow==13.0.0"]
FONTS = [
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    "/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf",
]

# Path on the server, voice, SHA-256 of the model and of its settings.
DEFAULT_VOICES = [
    (
        "de/de_DE/thorsten/medium",
        "de_DE-thorsten-medium",
        "fd270eb3d1ebf91d763f8a0f949b1b1bebdfefaea18c3aaf8577dd34536e064f",
        "e5bb7410dcbbcc0be6f4544f6bc66612b315ab5cb3099ec44bb46d860bc7cca9",
    ),
    (
        "en/en_US/joe/medium",
        "en_US-joe-medium",
        "abf4b998e34045cbd00eaf050de2de620f81ded6eb8b85a24b022a1c2b3f08d2",
        "9b91a652090ffa8a49e36569afa9acc8ead2b3a22a950e8e6ca11914f3e85d56",
    ),
]
VOICES = {
    "es": (
        "es/es_ES/davefx/medium",
        "es_ES-davefx-medium",
        "d2c9224e122321aac3c33343957fff4d0f465226cb74c66b0f520ca3f8c0dd07",
        "7d82d069eccca0f87963bd23c33166fe1ef6d24a6b231543931bfe692397f256",
    ),
    "fr": (
        "fr/fr_FR/siwis/medium",
        "fr_FR-siwis-medium",
        "b1d946fd68d0347155fa59bce0a018924abbef3c1561181db45ca463d83963ef",
        "3b3efdbcdcae930c40d8255527170ec5c87bf05e510b67f53d75fd028df40f43",
    ),
    "it": (
        "it/it_IT/paola/medium",
        "it_IT-paola-medium",
        "f9b8658aa8c01f8280aa88488f6e7643a639b6225a81514c40440a01f6364a20",
        "10e46e8534dd2d4051f1534ba6542f189f854454acea44a6d45ff464a83260fa",
    ),
    "nl": (
        "nl/nl_BE/rdh/medium",
        "nl_BE-rdh-medium",
        "59fcf2d6037e1c12386e3d2cf6721c727f286cfeec9db5617407d3bfb4c32559",
        "83a5719c3cf138cc5fd4a9ad7d6752982a7fb5ccf94b6b6d4a9637bcee1b5d46",
    ),
    "pl": (
        "pl/pl_PL/darkman/medium",
        "pl_PL-darkman-medium",
        "cf757ee307e3a7c23d5d8f69934deab51683d01c1c6be376d3e13146020f1530",
        "1208a7d257daba8d0a421e9f55ec8210db009d785cd4f7e0b0c9936b3168f1a0",
    ),
    "pt": (
        "pt/pt_BR/faber/medium",
        "pt_BR-faber-medium",
        "75e913eb463db0b6ac7ddf68d3e4c9ac19ace36dc3b710a81039b448352b8ffc",
        "6b6801319e5a70aa4d75c63343515f55d1cd671ecd1ac511586bc16216812261",
    ),
    "sv": (
        "sv/sv_SE/nst/medium",
        "sv_SE-nst-medium",
        "df011f56825a59dd1efc080c38a65a1ef70407e60f63050e9246f43a3d7e471e",
        "d45dd74cbb4eca58694bf04a97e243044092476f28a55ae26424f0653086980a",
    ),
}
# Only fetched by name.
MORE_VOICES = [
    (
        "de/de_DE/kerstin/medium",
        "de_DE-kerstin-medium",
        "c56d70475fb99248a20e60dafbcd107475e60d7e01deec18ba65201d288d015d",
        "cf620f4fa16400f7e49d16b08fda3979d50f12d245870c0657e3b2e7ebf05081",
    ),
    (
        "de/de_DE/mls/medium",
        "de_DE-mls-medium",
        "69cd1d2aa5a35839a518966fcc4924b5f93e5f8c948ed0752b1a616ad53f65bf",
        "b0af1c89ddfdc72d32e015729b0e89b99eec13c2c8caa1db7488d98e9e570b40",
    ),
    (
        "en/en_US/kathleen/medium",
        "en_US-kathleen-medium",
        "173115e17ff8efb7aa895a4957fb0bccf7c6d9048d82f8c5821902a68f959cc3",
        "9cb87b28715abfe6d73a70df52283fe29849950ecce74d2c36556db91d93c124",
    ),
]


def missing_packages():
    packages = []
    if not shutil.which("ffmpeg"):
        packages.append("ffmpeg")
    if not any(os.path.isfile(path) for path in FONTS):
        packages.append("fonts-dejavu-core")
    try:
        import ensurepip  # noqa: F401
    except ImportError:
        packages.append("python3-venv")
    if not os.path.isfile("/etc/ssl/certs/ca-certificates.crt"):
        packages.append("ca-certificates")
    return packages


def install_packages(packages):
    sudo = [] if os.geteuid() == 0 else ["sudo", "-n"]
    subprocess.run(sudo + ["apt-get", "update", "-qq"], check=True)
    install = ["env", "DEBIAN_FRONTEND=noninteractive", "apt-get", "install", "-y", "-qq", "--no-install-recommends"]
    subprocess.run(sudo + install + packages, check=True)


def digest(path):
    if not path.is_file():
        return ""
    sha = hashlib.sha256()
    with path.open("rb") as handle:
        for block in iter(lambda: handle.read(1 << 20), b""):
            sha.update(block)
    return sha.hexdigest()


def download(url, target, attempts=4):
    for attempt in range(1, attempts + 1):
        try:
            with urllib.request.urlopen(url, timeout=60) as response, target.open("wb") as handle:
                shutil.copyfileobj(response, handle)
            return
        except OSError:
            if attempt == attempts:
                raise
            time.sleep(attempt * 2)


def fetch(url, target, sha256):
    if digest(target) == sha256:
        return
    part = target.with_name(target.name + ".part")
    download(url, part)
    if digest(part) != sha256:
        part.unlink()
        raise SystemExit(f"Checksum mismatch: {target.name}")
    part.replace(target)


def wanted_voices(names):
    """The two default voices plus those asked for by language code or voice name."""
    known = {entry[1]: entry for entry in [*DEFAULT_VOICES, *VOICES.values(), *MORE_VOICES]}
    known.update(VOICES)
    wanted = list(DEFAULT_VOICES)
    for name in names:
        name = name.partition("#")[0]
        if name in ("de", "en"):
            continue
        if name not in known:
            raise SystemExit(f"No voice for the language: {name}" if len(name) < 4 else f"Unknown voice: {name}")
        if known[name] not in wanted:
            wanted.append(known[name])
    return wanted


def main(names):
    wanted = wanted_voices(names)
    home = Path(os.environ.get("ANH_HOME") or Path.home() / ".local/share/anh-render")

    packages = missing_packages()
    if packages:
        install_packages(packages)

    python = home / "venv/bin/python"
    if not os.access(python, os.X_OK):
        subprocess.run([sys.executable, "-m", "venv", str(home / "venv")], check=True)
    pip = [str(python), "-m", "pip", "install", "--quiet", "--disable-pip-version-check"]
    subprocess.run(pip + REQUIREMENTS, check=True)

    voices = home / "voices"
    voices.mkdir(parents=True, exist_ok=True)
    for path, voice, model, config in wanted:
        fetch(f"{BASE}/{path}/{voice}.onnx", voices / f"{voice}.onnx", model)
        fetch(f"{BASE}/{path}/{voice}.onnx.json", voices / f"{voice}.onnx.json", config)


if __name__ == "__main__":
    main(sys.argv[1:])
