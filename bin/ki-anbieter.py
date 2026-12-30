#!/usr/bin/env python3
"""Erzeugt die Tabellen in docs/ki-anbieter.md aus plugin/autonewshost/data/ki-anbieter.json.

Aufruf: bin/ki-anbieter.py            schreibt die Tabellen neu
        bin/ki-anbieter.py --check    ändert nichts, endet mit 1, wenn Datei und Seite nicht zusammenpassen
Mit --data und --page lassen sich andere Dateien angeben (Tests).

Ersetzt wird nur, was zwischen den beiden Markierungen steht. Kein Netz, nur Python-Standardbibliothek.
Den Aufbau der Datei prüft Autonewshost\\Ai\\Providers im Plugin.
"""
import argparse
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "plugin/autonewshost/data/ki-anbieter.json"
PAGE = ROOT / "docs/ki-anbieter.md"
START = "<!-- ki-anbieter:start (erzeugt von bin/ki-anbieter.py, nicht von Hand ändern) -->"
END = "<!-- ki-anbieter:ende -->"

FACTS = {
    "coverage": "Deckt ab",
    "minimum": "Mindestaufladung",
    "free": "Kostenlos",
    "model": "Vorausgewähltes Modell",
    "subscription": "Abo",
    "eu": "EU",
    "key_url": "Schlüssel",
    "credit_url": "Guthaben",
    "base_url": "Basisadresse",
}
COVERAGE = {"texts": "Texte", "videos": "Videos"}
FREE = {"none": "nein", "tier": "Gratisstufe", "models": "freie Modelle", "unknown": "offen"}
EU = {
    "none": "nutzbar",
    "paid_only": "nur bezahlte Stufe",
    "eu_routing_extra": "Verarbeitung in Europa nur mit Business",
    "unknown": "offen",
}
STATUS = {"bestaetigt": "bestätigt", "nicht bestaetigt": "**nicht bestätigt**"}


def text(value):
    """Text als reiner Text in einer Tabellenzelle: kein Markdown, kein HTML, eine Zeile."""
    value = re.sub(r"\s+", " ", str(value)).strip()
    value = value.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")
    return re.sub(r"([\\`*_\[\]|])", r"\\\1", value)


def code(value):
    if not re.fullmatch(r"[A-Za-z0-9._:/-]+", value):
        raise ValueError(f"kein Modellname: {value!r}")
    return f"`{value}`"


def address(value):
    if not re.fullmatch(r"https://[A-Za-z0-9.-]+(/[A-Za-z0-9._~/?=&#%+-]*)?", value):
        raise ValueError(f"keine https-Adresse: {value!r}")
    return f"<{value}>"


def link(label, value):
    return f"[{label}]({address(value)[1:-1]})"


def usd(amount):
    number = f"{amount:.2f}" if amount != int(amount) else str(int(amount))
    return number.replace(".", ",") + " USD"


def day(value):
    year, month, date = re.fullmatch(r"(\d{4})-(\d\d)-(\d\d)", value).groups()
    return f"{date}.{month}.{year}"


def short(key, value):
    """Der Wert einer Angabe in wenigen Worten."""
    if key.endswith("_url"):
        return address(value)
    if key == "coverage":
        return ", ".join(COVERAGE[part] for part in value)
    if key == "minimum":
        return "offen" if value["usd"] is None else usd(value["usd"])
    if key == "free":
        return FREE[value["kind"]] + "".join(f"<br>{code(m)}" for m in value["models"])
    if key == "model":
        price = f"{usd(value['input_usd'])} / {usd(value['output_usd'])}"
        if not value["input_usd"] and not value["output_usd"]:
            price = "kostenlos"
        return f"{code(value['id'])}<br>{price}"
    if key == "subscription":
        plans = [f"{text(plan['name'])}: {usd(plan['usd'])}" for plan in value["plans"]]
        return "<br>".join(plans) if value["included"] else "kein Guthaben enthalten"
    return EU[value["rule"]]


def row(cells):
    return "| " + " | ".join(cells) + " |"


def tables(data):
    overview = ("coverage", "minimum", "free", "model", "eu")
    lines = [
        row(["Anbieter"] + [FACTS[key] for key in overview]),
        row(["---"] * (len(overview) + 1)),
    ]
    for provider in data["providers"]:
        cells = [f"**{text(provider['name'])}**"]
        for key in overview:
            fact = provider["facts"][key]
            open_ = " (nicht bestätigt)" if fact["status"] != "bestaetigt" else ""
            cells.append(short(key, fact["value"]) + open_)
        lines.append(row(cells))
    for provider in data["providers"]:
        lines += ["", f"### {text(provider['name'])}", ""]
        lines += [row(["Angabe", "Wert", "Erklärung", "Stand", "Quelle, geprüft am"]), row(["---"] * 5)]
        for key, label in FACTS.items():
            fact = provider["facts"][key]
            source = f"{link('Quelle', fact['source'])}, {day(fact['checked'])}"
            lines.append(row([label, short(key, fact["value"]), text(fact["text"]), STATUS[fact["status"]], source]))
    return "\n".join(lines)


def render(page, data):
    if page.count(START) != 1 or page.count(END) != 1 or page.index(START) > page.index(END):
        raise ValueError("Markierungen fehlen oder sind doppelt")
    before, rest = page.split(START)
    return f"{before}{START}\n\n{tables(data)}\n\n{END}{rest.split(END)[1]}"


def main():
    parser = argparse.ArgumentParser(description="Tabellen der Seite „KI-Anbieter und Kosten“ erzeugen")
    parser.add_argument("--check", action="store_true", help="nur prüfen, nichts schreiben")
    parser.add_argument("--data", type=Path, default=DATA)
    parser.add_argument("--page", type=Path, default=PAGE)
    args = parser.parse_args()
    try:
        page = args.page.read_text(encoding="utf-8")
        new = render(page, json.loads(args.data.read_text(encoding="utf-8")))
    except (OSError, ValueError, KeyError, TypeError, AttributeError) as error:
        print(f"Fehler: {type(error).__name__}: {error}", file=sys.stderr)
        return 1
    if new == page:
        print("Seite und Datei passen zusammen.")
        return 0
    if args.check:
        print(f"{args.page.name} passt nicht zu {args.data.name}: bin/ki-anbieter.py ausführen.", file=sys.stderr)
        return 1
    args.page.write_text(new, encoding="utf-8")
    print(f"{args.page.name} neu geschrieben.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
