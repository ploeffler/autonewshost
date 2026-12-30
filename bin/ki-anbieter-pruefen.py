#!/usr/bin/env python3
"""Vergleicht plugin/autonewshost/data/ki-anbieter.json mit den offiziellen Seiten der KI-Anbieter.

Aufruf: bin/ki-anbieter-pruefen.py                     abrufen, vergleichen, Datei und Doku-Seite schreiben
        bin/ki-anbieter-pruefen.py --nur-zeigen        nur vergleichen und zeigen
        bin/ki-anbieter-pruefen.py --abrufen DATEI     nur abrufen und die Seiten in DATEI ablegen
        bin/ki-anbieter-pruefen.py --seiten DATEI      ohne Netz mit abgelegten Seiten vergleichen
        … --seiten DATEI --github                      dazu Branch, PR und Issue auf GitHub (nur im Workflow)

Feste Regeln je Seite (RULES), kein KI-Modell, nur Python-Standardbibliothek. Es wird nichts geraten: Fehlt
eine Seite oder passt das Muster nicht genau, bleibt der alte Wert und die Angabe gilt für diesen Lauf als
„nicht bestätigt“. Texte fremder Seiten sind nur Daten: Übernommen werden allein Beträge, Modellnamen und
Adressen, die streng geprüft sind.

Automatisch geprüft wird nur, was der Anbieter selbst für Maschinen anbietet (Markdown-Fassung oder offene
Schnittstelle) und was robots.txt erlaubt. Alles andere steht in BY_HAND.
"""
import argparse
import copy
import datetime
import hashlib
import html
import importlib.util
import json
import os
import re
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import urllib.robotparser
from decimal import Decimal
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DATA = "plugin/autonewshost/data/ki-anbieter.json"
PAGE = "docs/ki-anbieter.md"
SOURCES = "plugin/autonewshost/src"
BRANCH = "automatik/ki-anbieter"
AGENT = "Mozilla/5.0 (compatible; ki-anbieter-pruefung/1.0)"
CONFIRMED, UNCONFIRMED = "bestaetigt", "nicht bestaetigt"
MAX_BYTES = 5_000_000

_spec = importlib.util.spec_from_file_location("ki_anbieter", ROOT / "bin/ki-anbieter.py")
tables = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(tables)


class Unsure(Exception):
    """Nicht eindeutig: Der alte Wert bleibt, die Angabe gilt als nicht bestätigt."""


class Gone(Exception):
    """Die Seite ist lesbar und vollständig, führt das Modell aber nicht mehr."""


# --- Auswerten: Hilfen -------------------------------------------------------------------------------------


def number(value):
    """Betrag als int oder float, wie in der Datei."""
    amount = Decimal(value.replace(",", ""))
    if amount > 100000:
        raise Unsure("Betrag unglaubwürdig hoch")
    return int(amount) if amount == amount.to_integral_value() else float(amount)


def single(values, what):
    found = set(values)
    if not found:
        raise Unsure(f"{what} nicht gefunden")
    if len(found) > 1:
        raise Unsure(f"{what} mehrdeutig")
    return found.pop()


def one(pattern, page, what):
    """Die eine Fundstelle; mehrere sind nur erlaubt, wenn sie dasselbe sagen."""
    return single(re.findall(pattern, re.sub(r"\s+", " ", page)), what)


def price(cell, pattern):
    match = re.fullmatch(pattern, cell)
    if not match:
        raise Unsure("Preis nicht eindeutig")
    return number(match[1])


def table(page, *columns):
    """Zeilen der einen Markdown-Tabelle mit genau diesen Spalten im Kopf (weitere Spalten sind erlaubt)."""
    found, head, rows = [], None, []
    for line in page.splitlines() + [""]:
        if not line.startswith("|"):
            head = None
            continue
        cells = [cell.strip() for cell in re.split(r"(?<!\\)\|", line.strip())[1:-1]]
        if head is None:
            head, rows = cells, []
            if all(head.count(column) == 1 for column in columns):
                found.append(rows)
        elif len(cells) == len(head) and not all(re.fullmatch(r":?-+:?", cell) for cell in cells):
            rows.append(dict(zip(head, cells)))
    if len(found) != 1 or not found[0]:
        raise Unsure("Tabelle nicht gefunden" if not found else "Tabelle mehrdeutig")
    return found[0]


def section(page, heading):
    parts = re.split(r"(?m)^(?=## )", page)
    found = [part for part in parts if re.match(heading, part)]
    if len(found) != 1:
        raise Unsure("Abschnitt nicht gefunden" if not found else "Abschnitt mehrdeutig")
    return found[0]


# --- Auswerten: Regeln -------------------------------------------------------------------------------------
# Jede Regel bekommt (Seite, bisheriger Wert) und gibt den neuen Wert zurück oder wirft Unsure bzw. Gone.


def minimum(pattern):
    return lambda page, old: {"usd": number(one(pattern, page, "Mindestaufladung"))}


def link(pattern, *hosts):
    """Adresse an einer bestimmten Stelle der Seite, nur auf den Domains des Anbieters."""

    def rule(page, old):
        url = one(pattern, page, "Adresse")
        tables.address(url)
        host = urllib.parse.urlsplit(url).hostname
        if not any(host == name or host.endswith("." + name) for name in hosts):
            raise Unsure("Adresse liegt auf einer fremden Domain")
        return url

    return rule


def plans(first, second, amount, names, ignored=()):
    """Guthaben je Abo aus einer Tabelle; ein fehlendes oder unbekanntes Abo macht sie mehrdeutig."""

    def rule(page, old):
        found = {}
        for row in table(page, first, second):
            label = row[first].replace("\\$", "$")
            if label in ignored:
                continue
            if label not in names or names[label] in found:
                raise Unsure("Abo-Tabelle hat andere Zeilen")
            found[names[label]] = price(row[second].replace("\\$", "$"), amount)
        if len(found) != len(names):
            raise Unsure("Abo-Tabelle hat andere Zeilen")
        return {"included": True, "plans": [{"name": name, "usd": found[name]} for name in names.values()]}

    return rule


# Je Land die Namen, unter denen es auf den Listen stehen kann (ohne Zusatz in Klammern).
EU_COUNTRIES = (
    "Austria|Belgium|Bulgaria|Croatia|Cyprus|Czechia/Czech Republic|Denmark|Estonia|Finland|France|Germany|Greece|"
    "Hungary|Ireland|Italy|Latvia|Lithuania|Luxembourg|Malta|Netherlands/The Netherlands|Poland|Portugal|Romania|"
    "Slovakia|Slovenia|Spain|Sweden"
).split("|")


def countries(page, old):
    listed = {re.sub(r"\s*\(.*", "", entry).strip() for entry in re.findall(r"(?m)^[*-] (.+)$", page)}
    if len(listed) < 100:
        raise Unsure("Länderliste nicht gefunden")
    if all(listed & set(names.split("/")) for names in EU_COUNTRIES):
        return {"rule": "none"}
    return {"rule": "unknown"}


def openhands_free(page, old):
    part = section(page, r"## Free Models\n")
    if not re.search(r"available at no cost", re.sub(r"\s+", " ", part)):
        raise Unsure("Hinweis auf kostenlose Modelle nicht gefunden")
    entries = re.findall(r"(?m)^[*-] (.*)$", part)
    models = [re.fullmatch(r"`(openhands/[a-z0-9][a-z0-9._-]*)`", entry.strip()) for entry in entries]
    if not models or not all(models):
        raise Unsure("Liste der freien Modelle nicht eindeutig")
    found = list(dict.fromkeys(match[1] for match in models))
    # Reihenfolge der Datei behalten, damit Umsortieren auf der Seite keine Änderung ist.
    kept = [model for model in old["models"] if model in found]
    return {"kind": "models", "models": kept + [model for model in found if model not in kept]}


def openhands_model(page, old):
    if old["id"] in openhands_free(page, {"models": []})["models"]:
        return {"id": old["id"], "input_usd": 0, "output_usd": 0}
    columns = ("Input Cost (per 1M tokens)", "Output Cost (per 1M tokens)")
    rows = [row for row in table(page, "Model", *columns) if "openhands/" + row["Model"] == old["id"]]
    if not rows:
        raise Gone("Modell steht weder bei den freien noch bei den bezahlten Modellen")
    if len(rows) > 1:
        raise Unsure("Modell mehrdeutig")
    cost = [price(rows[0][column], r"\\?\$([\d,.]*\d)") for column in columns]
    return {"id": old["id"], "input_usd": cost[0], "output_usd": cost[1]}


def anthropic_free(page, old):
    if "The Claude API has no free tier or self-serve trial" not in re.sub(r"\s+", " ", page):
        raise Unsure("Satz zur Gratisstufe nicht gefunden")
    return {"kind": "none", "models": []}


def anthropic_model(page, old):
    match = re.fullmatch(r"claude-([a-z]+)-(\d+)(?:-(\d+))?", old["id"])
    if not match:
        raise Unsure("Modellname passt nicht zur Regel")
    name = f"Claude {match[1].capitalize()} {match[2]}" + (f".{match[3]}" if match[3] else "")
    rows = table(section(page, r"## Model pricing\n"), "Model", "Base input tokens", "Output tokens")
    if len(rows) < 5:
        raise Unsure("Preistabelle unvollständig")
    rows = [row for row in rows if re.fullmatch(re.escape(name) + r"(?: \(.*\))?", row["Model"])]
    if not rows:
        raise Gone("Modell steht nicht mehr in der Preistabelle")
    if len(rows) > 1:
        raise Unsure("Modell mehrdeutig")
    if re.search(r"\((?:\[)?(?:retired|deprecated)", rows[0]["Model"]):
        raise Gone("Modell ist als eingestellt gekennzeichnet")
    amount = r"\$([\d,.]*\d) / MTok(?:<sup>\d+</sup>)?"
    return {
        "id": old["id"],
        "input_usd": price(rows[0]["Base input tokens"], amount),
        "output_usd": price(rows[0]["Output tokens"], amount),
    }


def openai_model(page, old):
    if one(r"Model ID: `([^`]+)`", page, "Modellname") != old["id"]:
        raise Unsure("Seite beschreibt ein anderes Modell")
    if f"Standard rates for `{old['id']}`" not in page:
        raise Unsure("Standardpreis nicht gefunden")
    rows = table(section(page, r"## Pricing\n"), "Metric", "Price", "Unit")
    cost = []
    for metric in ("Input", "Output"):
        cells = [row["Price"] for row in rows if row["Metric"] == metric and row["Unit"] == "1M tokens"]
        cost.append(price(single(cells, "Preis"), r"\$([\d,.]*\d)"))
    return {"id": old["id"], "input_usd": cost[0], "output_usd": cost[1]}


def gemini_standard(page, model):
    """Zeilen der ersten Preistabelle („Standard“) im Abschnitt eines Modells."""
    named = [part for part in re.split(r"(?m)^(?=## )", page) if re.search(r"(?m)^\*\[`", part)]
    if len(named) < 10:
        raise Unsure("Preisseite unvollständig")
    parts = [part for part in named if re.search(rf"(?m)^\*\[`{re.escape(model)}`\]", part)]
    if not parts:
        raise Gone("Modell steht nicht mehr auf der Preisseite")
    text = html.unescape(re.sub(r"<[^>]*>", "\n", parts[0]))
    lines = "\n".join(line.strip() for line in text.splitlines() if line.strip()) + "\n"
    start = "\nStandard\nFeature\nFree Tier\nPaid Tier, per 1M tokens in USD\n"
    if len(parts) > 1 or start not in lines:
        raise Unsure("Preistabelle nicht eindeutig")
    return lines.split(start)[1]


def gemini_is_free(page, model):
    cells = r"Input price\n(Free of charge|Not available)\n(?:[^\n]*\d[^\n]*\n)+Output price[^\n]*\n(Free of charge|Not available)\n"
    match = re.match(cells, gemini_standard(page, model))
    if not match or match[1] != match[2]:
        raise Unsure("Gratisstufe nicht eindeutig")
    return match[1] == "Free of charge"


def gemini_free(page, old):
    """Die Datei nennt eine Auswahl: Geprüft wird, ob sie noch kostenlos ist. Neue Modelle nimmt niemand von selbst auf."""
    models = []
    for model in old["models"]:
        try:
            if gemini_is_free(page, model):
                models.append(model)
        except Gone:
            pass
    if not models:
        raise Gone("Keines der genannten Modelle ist noch kostenlos")
    return {"kind": "tier", "models": models}


def gemini_model(page, old):
    """Nur ein einzelner Preis je Zelle ist eindeutig, keine Staffel und kein befristeter Preis."""
    cells = r"Input price\n[^\n$]*\n\$([\d,.]*\d)\nOutput price[^\n]*\n[^\n$]*\n\$([\d,.]*\d)\nContext caching price\n"
    match = re.match(cells, gemini_standard(page, old["id"]))
    if not match:
        raise Unsure("Preis nicht eindeutig")
    return {"id": old["id"], "input_usd": number(match[1]), "output_usd": number(match[2])}


def gemini_plans(page, old):
    found = {
        "Google AI Pro": r"\[\$([\d,.]*\d) a month [^\]]*\]\([^)]*\) — Google AI Pro\b",
        "Google AI Ultra 5x": r"Ultra 5x includes \$([\d,.]*\d) a month",
        "Google AI Ultra 20x": r"Ultra 20x includes \$([\d,.]*\d) a month",
    }
    return {
        "included": True,
        "plans": [{"name": name, "usd": number(one(pattern, page, "Guthaben"))} for name, pattern in found.items()],
    }


def gemini_eu(page, old):
    one(
        r"You may use (only Paid Services) when making API Clients available to users in the European Economic Area",
        page,
        "Satz zur EU",
    )
    return {"rule": "paid_only"}


def openrouter_costs(page, model):
    try:
        entries = json.loads(page)["data"]
        found = [entry["pricing"] for entry in entries if entry["id"] == model]
        if len(entries) < 50 or len(found) > 1:
            raise Unsure("Modellliste unvollständig oder mehrdeutig")
        if not found:
            raise Gone("Modell steht nicht mehr in der Modellliste")
        cost = [Decimal(found[0][key]) * 1000000 for key in ("prompt", "completion")]
        if not all(amount.is_finite() and amount >= 0 for amount in cost):
            raise Unsure("Preis nicht eindeutig")
    except (ValueError, ArithmeticError, KeyError, TypeError) as error:
        raise Unsure("Modellliste hat einen anderen Aufbau") from error
    return [number(f"{amount:f}") for amount in cost]


def openrouter_free(page, old):
    models = []
    for model in old["models"]:
        try:
            if openrouter_costs(page, model) == [0, 0]:
                models.append(model)
        except Gone:
            pass
    if not models:
        raise Gone("Keines der genannten Modelle ist noch kostenlos")
    return {"kind": "models", "models": models}


def openrouter_model(page, old):
    cost = openrouter_costs(page, old["id"])
    return {"id": old["id"], "input_usd": cost[0], "output_usd": cost[1]}


CLAUDE = "https://platform.claude.com/docs/en/"
OPENAI = "https://developers.openai.com/api/docs/"
GOOGLE = "https://aistudio.google.com/"
HANDS = "https://docs.openhands.dev/openhands/usage/"
OPENROUTER_MODELS = "https://openrouter.ai/api/v1/models"
URL = r"(https://[^\s)\"`]+)"

# (Anbieter, Angabe): (Adresse der maschinenlesbaren Fassung, Regel). {id} ist das vorausgewählte Modell.
RULES = {
    ("openhands", "free"): (HANDS + "llms/openhands-llms.md", openhands_free),
    ("openhands", "model"): (HANDS + "llms/openhands-llms.md", openhands_model),
    ("openhands", "key_url"): (HANDS + "cloud/cloud-api.md", link(rf"\[Settings > API Keys\]\({URL}\)", "all-hands.dev", "openhands.dev")),
    ("openhands", "credit_url"): (HANDS + "settings/api-keys-settings.md", link(rf"\[Settings > Billing\]\({URL}\)", "all-hands.dev", "openhands.dev")),
    ("openhands", "base_url"): (HANDS + "cloud/cloud-api.md", link(rf"Log in to your \[OpenHands Cloud\]\({URL}\)", "all-hands.dev", "openhands.dev")),
    ("anthropic", "minimum"): (CLAUDE + "about-claude/pricing.md", minimum(r"The minimum purchase is \$([\d,.]*\d) USD")),
    ("anthropic", "free"): (CLAUDE + "about-claude/pricing.md", anthropic_free),
    ("anthropic", "model"): (CLAUDE + "about-claude/pricing.md", anthropic_model),
    ("anthropic", "subscription"): (
        CLAUDE + "about-claude/api-credits-for-subscribers.md",
        plans(
            "Plan",
            "Monthly credit",
            r"\$([\d,.]*\d) USD(?: per seat\\\*)?",
            {
                "Max": "Max",
                "Ultra": "Ultra",
                "Team, Standard seat": "Team, Standard-Platz",
                "Team, Premium seat": "Team, Premium-Platz",
            },
            ("Discounted Team plans (Nonprofit, Scientists)",),
        ),
    ),
    ("anthropic", "eu"): (CLAUDE + "api/supported-regions.md", countries),
    ("anthropic", "key_url"): (CLAUDE + "get-api-key.md", link(rf"open the \[API keys\]\({URL}\) page", "claude.com", "anthropic.com")),
    ("anthropic", "credit_url"): (
        "https://support.claude.com/en/articles/8977456-how-do-i-pay-for-my-claude-api-usage.md",
        link(rf"\[Billing page\]\({URL}\)", "claude.com", "anthropic.com"),
    ),
    ("anthropic", "base_url"): (CLAUDE + "api/overview.md", link(rf"RESTful API at `{URL}`", "claude.com", "anthropic.com")),
    ("openai", "model"): (OPENAI + "models/{id}.md", openai_model),
    ("openai", "subscription"): (
        OPENAI + "guides/chatgpt-api-credits.md",
        plans(
            "ChatGPT subscription",
            "Monthly API credits (USD)",
            r"\$([\d,.]*\d)(?: per paid (?:Standard|Premium) seat)?",
            {
                "Pro ($100 tier)": "ChatGPT Pro (100 USD)",
                "Pro ($200 tier)": "ChatGPT Pro (200 USD)",
                "Pro ($500 tier)": "ChatGPT Pro (500 USD)",
                "Business Standard": "ChatGPT Business, Standard-Platz",
                "Business Premium": "ChatGPT Business, Premium-Platz",
            },
        ),
    ),
    ("openai", "eu"): (OPENAI + "supported-countries.md", countries),
    ("openai", "key_url"): (OPENAI + "quickstart.md", link(rf"\[Create an API Key\]\({URL}\)", "openai.com")),
    ("openai", "credit_url"): (OPENAI + "quickstart.md", link(rf"\[billing settings\]\({URL}\)", "openai.com")),
    ("openai", "base_url"): (OPENAI + "quickstart.md", link(r"(https://[^\s\"'`)]+/v\d+)/responses\b", "openai.com")),
    ("gemini", "minimum"): (GOOGLE + "docs/billing.md", minimum(r"standard minimum(?: purchase)? is usually \$([\d,.]*\d)")),
    ("gemini", "free"): (GOOGLE + "docs/pricing.md", gemini_free),
    ("gemini", "model"): (GOOGLE + "docs/pricing.md", gemini_model),
    ("gemini", "subscription"): (GOOGLE + "learn/claim-google-ai-plan-credits-in-ai-studio.md", gemini_plans),
    ("gemini", "eu"): (GOOGLE + "docs/terms.md", gemini_eu),
    ("gemini", "key_url"): (GOOGLE + "docs/billing.md", link(rf"AI Studio \[API keys\]\({URL}\) page", "google.com", "google.dev")),
    ("gemini", "credit_url"): (GOOGLE + "docs/billing.md", link(rf"\[AI Studio Billing\]\({URL}\)", "google.com", "google.dev")),
    ("gemini", "base_url"): (GOOGLE + "docs/openai.md", link(r"base_url=\"(https://[^\s\"]+/openai/?)\"", "googleapis.com", "google.com")),
    ("openrouter", "free"): (OPENROUTER_MODELS, openrouter_free),
    ("openrouter", "model"): (OPENROUTER_MODELS, openrouter_model),
}

OWN = "beschreibt das Plugin, nicht den Anbieter"
NO_ANSWER = "die offizielle Seite beantwortet es nicht"
NO_MACHINE = "die Seite hat keine Fassung für Maschinen"
TERMS = "die Nutzungsbedingungen untersagen das automatische Auslesen der Website"
BY_HAND = {
    **{(provider, "coverage"): OWN for provider in ("openhands", "anthropic", "openai", "gemini", "openrouter")},
    ("openhands", "minimum"): NO_ANSWER,
    ("openhands", "eu"): NO_ANSWER,
    ("openhands", "subscription"): TERMS,
    ("openai", "minimum"): NO_MACHINE,
    ("openai", "free"): NO_ANSWER,
    **{("openrouter", key): TERMS for key in ("minimum", "subscription", "eu", "key_url", "credit_url", "base_url")},
}


# --- Vergleichen -------------------------------------------------------------------------------------------


def facts(data):
    """Alle Angaben als {(Anbieter, Angabe): Angabe}."""
    return {(provider["id"], key): fact for provider in data["providers"] for key, fact in provider["facts"].items()}


def page_url(data, name):
    model = facts(data).get((name[0], "model"), {"value": {"id": ""}})["value"]["id"]
    return RULES[name][0].replace("{id}", urllib.parse.quote(model, safe=""))


def evaluate(data, pages, today):
    """(neue Daten, {Angabe: Grund} der nicht bestätigten). Ohne geänderten Wert bleiben die Daten, wie sie sind."""
    new = copy.deepcopy(data)
    confirmed, unsure = [], {}
    for name, fact in facts(new).items():
        if name not in RULES:
            continue
        page = pages.get(page_url(data, name), {"error": "Seite nicht abgerufen"})
        try:
            if "error" in page:
                raise Unsure(page["error"])
            value = RULES[name][1](page["text"], fact["value"])
        except Gone as gone:
            unsure[name] = str(gone)
            fact["status"] = UNCONFIRMED
            continue
        except Unsure as error:
            unsure[name] = str(error)
            continue
        except (ValueError, ArithmeticError, KeyError, TypeError):
            unsure[name] = "Seite hat einen anderen Aufbau"
            continue
        if name[1] == "minimum" and value != fact["value"]:
            fact["text"] = new_amount(fact["text"], fact["value"]["usd"], value["usd"])
        fact["value"] = value
        fact["status"] = UNCONFIRMED if value == {"rule": "unknown"} else CONFIRMED
        confirmed.append(fact)
    if content(new) == content(data):
        return copy.deepcopy(data), unsure
    for fact in confirmed:
        fact["checked"] = today
    return new, unsure


def new_amount(text, old, new):
    """Setzt den neuen Betrag in die Erklärung ein, wenn der alte dort genau einmal steht."""
    if old is None:
        return text
    pattern = rf"(?<![\d,.]){re.escape(tables.usd(old))}\b"
    return re.sub(pattern, tables.usd(new), text) if len(re.findall(pattern, text)) == 1 else text


def content(data):
    """Was als Änderung zählt: Wert und Stand, nicht das Prüfdatum."""
    return {name: (fact["value"], fact["status"]) for name, fact in facts(data).items()}


def more_than_a_quarter(old, new):
    old, new = Decimal(str(old)), Decimal(str(new))
    return new != old and abs(new - old) * 4 > old


def gross(name, old, new):
    """Warum eine Änderung grob ist (Liste in #302), sonst None."""
    key, before, after = name[1], old["value"], new["value"]
    if before == after:
        if new["status"] == UNCONFIRMED and key == "model":
            return "Das vorausgewählte Modell ist eingestellt oder umbenannt."
        if new["status"] == UNCONFIRMED and key == "free":
            return "Ein freies Modell oder die Gratisstufe fällt weg."
        return None
    if key.endswith("_url"):
        return "Eine Adresse im Plugin stimmt nicht mehr."
    if key == "free":
        return "Ein freies Modell oder eine Gratisstufe fällt weg oder kommt dazu."
    if key == "eu":
        return "Die Bedingungen für die EU haben sich geändert."
    if key == "minimum":
        if before["usd"] is None or more_than_a_quarter(before["usd"], after["usd"]):
            return "Die Mindestaufladung ändert sich um mehr als 25 %."
    if key == "model":
        if before["id"] != after["id"]:
            return "Das vorausgewählte Modell ist eingestellt oder umbenannt."
        prices = [(before[part], after[part]) for part in ("input_usd", "output_usd")]
        if not any(price for price, _ in prices) and any(price for _, price in prices):
            return "Das vorausgewählte Modell ist kostenpflichtig geworden."
        if any(more_than_a_quarter(*pair) for pair in prices):
            return "Der Preis ändert sich um mehr als 25 %."
    if key == "subscription":
        amounts = {plan["name"]: plan["usd"] for plan in before["plans"]}
        if before["included"] != after["included"] or amounts.keys() != {plan["name"] for plan in after["plans"]}:
            return "Welche Abos Guthaben enthalten, hat sich geändert."
        if any(more_than_a_quarter(amounts[plan["name"]], plan["usd"]) for plan in after["plans"]):
            return "Das Guthaben eines Abos ändert sich um mehr als 25 %."
    return None


def compare(before, after):
    """Liste der geänderten Angaben."""
    old, new = facts(before), facts(after)
    names = {provider["id"]: provider["name"] for provider in after["providers"]}
    changes = []
    for name in new:
        if name not in old or (old[name]["value"], old[name]["status"]) == (new[name]["value"], new[name]["status"]):
            continue
        state = json.dumps([name, old[name]["value"], old[name]["status"], new[name]["value"], new[name]["status"]], sort_keys=True)
        changes.append(
            {
                "name": name,
                "label": f"{names[name[0]]}: {tables.FACTS[name[1]]}",
                "old": old[name],
                "new": new[name],
                "gross": gross(name, old[name], new[name]),
                "mark": hashlib.sha256(state.encode()).hexdigest()[:16],
            }
        )
    return changes


def places(change, root=ROOT):
    """Stellen im Quelltext des Plugins, die den alten Wert enthalten."""
    value, key = change["old"]["value"], change["name"][1]
    if key.endswith("_url"):
        needles = [value.rstrip("/")]
    elif key == "model":
        needles = [value["id"]]
    elif key == "free":
        needles = value["models"]
    else:
        needles = []
    found = []
    for path in sorted((root / SOURCES).rglob("*.php")) if needles else []:
        for line, text in enumerate(path.read_text(encoding="utf-8").splitlines(), 1):
            if any(re.search(re.escape(needle) + r"(?![\w.-]*\w)", text) for needle in needles):
                found.append(f"{path.relative_to(root).as_posix()}:{line}")
    return [DATA] + found


# --- Abrufen -----------------------------------------------------------------------------------------------


def wanted(data):
    return sorted({page_url(data, name) for name in RULES})


class _SameHosts(urllib.request.HTTPRedirectHandler):
    """Folgt Weiterleitungen nur zu https auf demselben Rechner."""

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        old, new = urllib.parse.urlsplit(req.full_url), urllib.parse.urlsplit(newurl)
        if new.scheme != "https" or new.netloc != old.netloc:
            raise Unsure("Seite leitet an eine andere Adresse weiter")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def http_get(url):
    """(Status, Inhaltstyp, Text) einer Adresse; Netzfehler nach zwei Versuchen als Unsure."""
    opener = urllib.request.build_opener(_SameHosts)
    for attempt in (1, 2):
        try:
            request = urllib.request.Request(url, headers={"User-Agent": AGENT})
            with opener.open(request, timeout=30) as answer:
                body = answer.read(MAX_BYTES + 1)
                if len(body) > MAX_BYTES:
                    raise Unsure("Seite zu groß")
                return answer.status, answer.headers.get_content_type(), body.decode("utf-8", "replace")
        except urllib.error.HTTPError as error:
            if error.code < 500 or attempt == 2:
                return error.code, "", ""
        except (OSError, ValueError, urllib.error.URLError) as error:
            if attempt == 2:
                raise Unsure("Seite nicht erreichbar") from error
        time.sleep(5)
    raise Unsure("Seite nicht erreichbar")


def fetch(urls, get=http_get, pause=1):
    """{Adresse: {"text": …} oder {"error": …}}. Beachtet robots.txt; eine Anfrage je Sekunde."""
    robots, pages = {}, {}
    for url in urls:
        try:
            host = urllib.parse.urlsplit(url).netloc
            if host not in robots:
                status, _, text = get(f"https://{host}/robots.txt")
                time.sleep(pause)
                parser = urllib.robotparser.RobotFileParser()
                if status == 200:
                    parser.parse(text.splitlines())
                elif 400 <= status < 500 and status != 429:
                    parser.allow_all = True
                else:
                    parser.disallow_all = True
                parser.modified()
                robots[host] = parser
            if not robots[host].can_fetch("ki-anbieter-pruefung", url):
                raise Unsure("robots.txt erlaubt den Abruf nicht")
            status, kind, text = get(url)
            time.sleep(pause)
            if status != 200:
                raise Unsure(f"Seite nicht erreichbar (HTTP {int(status)})")
            if kind not in ("text/markdown", "text/plain", "application/json"):
                raise Unsure("Seite liefert keine maschinenlesbare Fassung")
            pages[url] = {"text": text}
        except Unsure as error:
            if urllib.parse.urlsplit(url).netloc not in robots:
                parser = urllib.robotparser.RobotFileParser()
                parser.disallow_all = True
                robots[urllib.parse.urlsplit(url).netloc] = parser
            pages[url] = {"error": str(error)}
    return pages


# --- Texte für PR, Issue und Zusammenfassung ---------------------------------------------------------------


def short(name, fact):
    value = tables.short(name[1], fact["value"])
    return value + ("" if fact["status"] == CONFIRMED else " (nicht bestätigt)")


def plain(value):
    """Text in Markdown ohne Wirkung: keine Auszeichnung, keine Erwähnung, kein Verweis, kein Ausdruck."""
    value = tables.text(value)
    return re.sub(r"([@#$!])", lambda match: f"&#{ord(match[1])};", value)


def change_table(changes):
    lines = [tables.row(["Angabe", "Alt", "Neu", "Grob", "Quelle"]), tables.row(["---"] * 5)]
    for change in changes:
        name = change["name"]
        lines.append(
            tables.row(
                [
                    plain(change["label"]),
                    short(name, change["old"]),
                    short(name, change["new"]),
                    "ja" if change["gross"] else "nein",
                    tables.link("Quelle", change["new"]["source"]),
                ]
            )
        )
    return "\n".join(lines) if changes else "Keine Abweichung von `main` mehr."


def label(data, name):
    provider = next(provider["name"] for provider in data["providers"] if provider["id"] == name[0])
    return plain(f"{provider}: {tables.FACTS[name[1]]}")


def unsure_list(data, unsure):
    return "\n".join(f"- {label(data, name)}: {plain(reason)}" for name, reason in unsure.items()) or "keine"


def summary(data, changes, unsure, notes=()):
    hand = "\n".join(f"- {label(data, name)}: {plain(reason)}" for name, reason in BY_HAND.items())
    parts = [
        "## Angaben zu den KI-Anbietern",
        "\n".join(f"- {note}" for note in notes),
        "### Geändert",
        change_table(changes) if changes else "nichts",
        "### Nicht bestätigt (alter Wert bleibt)",
        unsure_list(data, unsure),
        "### Nur von Hand zu prüfen",
        hand,
    ]
    return "\n\n".join(part for part in parts if part) + "\n"


def fingerprint(changes):
    marks = hashlib.sha256("".join(sorted(change["mark"] for change in changes)).encode()).hexdigest()[:16]
    return f"<!-- ki-anbieter:stand {marks} -->"


NOTE = "<!-- ki-anbieter:vergleich -->"
RELEASE = "<!-- ki-anbieter:release -->"


def pr_body(data, changes, unsure):
    return f"""## Worum es geht
Die wöchentliche Prüfung hat geänderte Angaben zu den KI-Anbietern gefunden. Dieser PR trägt sie nach; gemergt wird er nach den üblichen Regeln, nie von selbst.

**Prüfungen starten:** GitHub hält sie bei einem PR aus einer Action an, bis jemand mit Schreibrecht unten „Approve workflows to run“ wählt.

## Änderungen
{change_table(changes)}

## Berührte Dateien
- `{DATA}`
- `{PAGE}` (daraus erzeugt)

## Belege
Quelle je Angabe in der Tabelle. Nicht bestätigt, der alte Wert bleibt:

{unsure_list(data, unsure)}

## Doku
`{PAGE}` ist neu erzeugt. Die Erklärungen neben den Werten bitte lesen: Automatisch angepasst wird darin nur der Betrag der Mindestaufladung.

## Merge-Risiko
{"hoch: grobe Änderung, dazu gibt es ein Issue „Neues Release nötig“. Ein roter Test zeigt hier, dass das Plugin selbst angepasst werden muss." if any(change["gross"] for change in changes) else "niedrig: nur Angaben, kein Code."}

## Nicht umgesetzt
Alles, was nur von Hand geprüft wird (`docs/ki-anbieter.md`, „Wie die Angaben aktuell bleiben“).

{fingerprint(changes)}
"""


def note_body(repo, changes, data, unsure):
    return f"""Die wöchentliche Prüfung hat geänderte Angaben zu den KI-Anbietern gefunden, durfte aber keinen Pull Request anlegen.

**Einmalig einschalten:** [Settings → Actions → General](https://github.com/{repo}/settings/actions) → „Allow GitHub Actions to create and approve pull requests“. Der nächste Lauf legt den PR dann selbst an und schließt dieses Issue. Ohne die Einstellung: [PR von Hand anlegen](https://github.com/{repo}/compare/main...{BRANCH}?expand=1).

{change_table(changes)}

**Nicht bestätigt, der alte Wert bleibt:**

{unsure_list(data, unsure)}

{NOTE}
{fingerprint(changes)}
"""


def release_part(changes, where, root=ROOT):
    parts = []
    for change in changes:
        lines = "\n".join(f"- `{place}`" for place in places(change, root))
        parts.append(
            f"""### {plain(change["label"])}
{change["gross"]}

- Alt: {short(change["name"], change["old"])}
- Neu: {short(change["name"], change["new"])}
- Quelle: {tables.address(change["new"]["source"])}
- Vergleich: {where}

Betroffene Stellen im Plugin:
{lines}

<!-- ki-anbieter:grob {change["mark"]} -->"""
        )
    return "\n\n".join(parts) + "\n"


# --- GitHub ------------------------------------------------------------------------------------------------


class ApiError(Exception):
    def __init__(self, status, message):
        super().__init__(f"GitHub antwortet mit {status}: {message}")
        self.status, self.message = status, message


def api(method, path, body=None):
    """Ein Aufruf der REST-Schnittstelle für dieses Repository."""
    base = os.environ.get("GITHUB_API_URL", "https://api.github.com")
    request = urllib.request.Request(
        f"{base}/repos/{os.environ['GITHUB_REPOSITORY']}{path}",
        method=method,
        data=None if body is None else json.dumps(body).encode(),
        headers={
            "Accept": "application/vnd.github+json",
            "Authorization": f"Bearer {os.environ['GITHUB_TOKEN']}",
            "Content-Type": "application/json",
            "User-Agent": "ki-anbieter-pruefung",
            "X-GitHub-Api-Version": "2022-11-28",
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=30) as answer:
            return json.load(answer)
    except urllib.error.HTTPError as error:
        try:
            message = str(json.load(error).get("message", ""))
        except (ValueError, AttributeError):
            message = ""
        raise ApiError(error.code, message) from error


class Git:
    """Git im ausgecheckten Repository; der Schlüssel steht nur in der Umgebung, nie in Befehl oder Datei."""

    def __init__(self, root, token="", server="https://github.com"):
        self.root = root
        self.env = {**os.environ, "GIT_TERMINAL_PROMPT": "0"}
        if token:
            import base64

            basic = base64.b64encode(f"x-access-token:{token}".encode()).decode()
            self.env.update(
                GIT_CONFIG_COUNT="1",
                GIT_CONFIG_KEY_0=f"http.{server}/.extraheader",
                GIT_CONFIG_VALUE_0=f"AUTHORIZATION: basic {basic}",
            )

    def __call__(self, *args, cwd=None):
        done = subprocess.run(["git", *args], cwd=cwd or self.root, env=self.env, capture_output=True, text=True, encoding="utf-8")
        if done.returncode:
            raise RuntimeError(f"git {args[0]} fehlgeschlagen: {done.stderr.strip()}")
        return done.stdout

    def tip(self):
        """Stand des Automatik-Branches auf GitHub, geholt; leer, wenn es ihn nicht gibt."""
        ref = f"refs/heads/{BRANCH}"
        if not self("ls-remote", "origin", ref).strip():
            return ""
        self("fetch", "--quiet", "--no-tags", "origin", f"+{ref}:refs/remotes/origin/{BRANCH}")
        return self("rev-parse", f"refs/remotes/origin/{BRANCH}").strip()

    def data(self, commit):
        return json.loads(self("show", f"{commit}:{DATA}"))

    def push(self, start, data, old_tip, replace):
        """Ein Commit mit den neuen Angaben auf `start`. Ersetzt wird nur ein abgelehnter alter Stand dieses Branches."""
        with tempfile.TemporaryDirectory() as folder:
            tree = Path(folder) / "stand"
            self("worktree", "add", "--quiet", "--detach", str(tree), start)
            try:
                write(tree, data)
                self("add", "--", DATA, PAGE, cwd=tree)
                self(
                    "-c", "user.name=github-actions[bot]",
                    "-c", "user.email=41898282+github-actions[bot]@users.noreply.github.com",
                    "commit", "--quiet", "-m", "KI-Anbieter: geänderte Angaben übernommen",
                    cwd=tree,
                )  # fmt: skip
                lease = [f"--force-with-lease=refs/heads/{BRANCH}:{old_tip}"] if replace else []
                self("push", "--quiet", *lease, "origin", f"HEAD:refs/heads/{BRANCH}", cwd=tree)
            finally:
                self("worktree", "remove", "--force", str(tree))


def all_pages(call, path):
    result, number_ = [], 1
    while True:
        part = call("GET", f"{path}&per_page=100&page={number_}")
        result += part
        if len(part) < 100:
            return result
        number_ += 1


def on_github(pages, today, call, git, repo, bot="github-actions[bot]"):
    """Branch, PR und Issue auf den Stand der Prüfung bringen. Ein zweiter Lauf ändert nichts mehr."""
    notes = []
    head = git("rev-parse", "HEAD").strip()
    pulls = all_pages(call, f"/pulls?state=all&base=main&head={repo.split('/')[0]}:{BRANCH}")
    pull = next((entry for entry in pulls if entry["state"] == "open"), None)
    # Nur eigene Issues zählen, sonst könnte jeder mit einer nachgemachten Markierung eine Meldung unterdrücken.
    issues = [
        entry
        for entry in all_pages(call, "/issues?state=all")
        if "pull_request" not in entry and entry["user"]["login"] == bot
    ]
    comparisons = [entry for entry in issues if NOTE in (entry["body"] or "")]
    note = next((entry for entry in comparisons if entry["state"] == "open"), None)

    tip = git.tip()
    live = bool(tip and (pull or note))
    start = tip if live else head
    before = git.data(git("merge-base", head, start).strip())
    current = git.data(start)
    new, unsure = evaluate(current, pages, today)
    changes = compare(before, new)
    stand = fingerprint(changes)

    if not live:
        if not changes:
            return new, changes, unsure, ["Nichts geändert, kein PR und kein Issue."]
        rejected = [entry for entry in pulls if entry["state"] == "closed" and not entry["merged_at"]]
        rejected += [entry for entry in comparisons if entry["state"] == "closed"]
        if any(stand in (entry["body"] or "") for entry in rejected):
            return new, changes, unsure, ["Genau dieser Stand wurde schon ohne Merge geschlossen und kommt nicht noch einmal."]
    if content(new) != content(current):
        git.push(start, new, tip, replace=bool(tip) and not live)
        notes.append(f"Neuer Commit auf `{BRANCH}`.")

    # Pull Request, ersatzweise ein Issue mit dem Vergleich.
    if pull:
        if stand not in (pull["body"] or ""):
            call("PATCH", f"/pulls/{int(pull['number'])}", {"body": pr_body(new, changes, unsure)})
            notes.append(f"PR #{int(pull['number'])} ergänzt.")
    elif changes:
        try:
            pull = call(
                "POST",
                "/pulls",
                {"title": "KI-Anbieter: geänderte Angaben", "head": BRANCH, "base": "main", "body": pr_body(new, changes, unsure)},
            )
            notes.append(f"PR #{int(pull['number'])} angelegt.")
        except ApiError as error:
            if error.status != 403 or "not permitted to create" not in error.message:
                raise
            body = note_body(repo, changes, new, unsure)
            if not note:
                note = call("POST", "/issues", {"title": "KI-Anbieter: geänderte Angaben, PR von Hand nötig", "body": body})
                notes.append(f"Die Einstellung für PRs aus Actions fehlt: Issue #{int(note['number'])} angelegt.")
            elif stand not in (note["body"] or ""):
                call("PATCH", f"/issues/{int(note['number'])}", {"body": body})
                notes.append(f"Die Einstellung für PRs aus Actions fehlt: Issue #{int(note['number'])} ergänzt.")
    if note and (pull or not changes):
        reason = f"Erledigt durch #{int(pull['number'])}." if pull else "Keine Abweichung von `main` mehr."
        call("POST", f"/issues/{int(note['number'])}/comments", {"body": reason})
        call("PATCH", f"/issues/{int(note['number'])}", {"state": "closed"})
        notes.append(f"Issue #{int(note['number'])} geschlossen.")

    # Grobe Änderungen: ein offenes Issue, je Änderung eine Markierung.
    reports = [entry for entry in issues if RELEASE in (entry["body"] or "")]
    report = next((entry for entry in reports if entry["state"] == "open"), None)
    known = "".join(entry["body"] for entry in reports if live or entry["state"] == "open")
    missing = [change for change in changes if change["gross"] and f"ki-anbieter:grob {change['mark']}" not in known]
    if missing:
        part = release_part(missing, f"#{int((pull or note)['number'])}", git.root)
        if report:
            call("PATCH", f"/issues/{int(report['number'])}", {"body": report["body"].rstrip() + "\n\n" + part})
            notes.append(f"Issue #{int(report['number'])} „Neues Release nötig“ ergänzt.")
        else:
            intro = (
                "Die wöchentliche Prüfung der KI-Anbieter hat grobe Änderungen gefunden. Das veröffentlichte Plugin zeigt "
                "noch den alten Stand. Ob und wann es ein Release gibt, entscheidet Peter.\n\n" + RELEASE + "\n\n"
            )
            report = call("POST", "/issues", {"title": "Neues Release nötig: Angaben zu KI-Anbietern", "body": intro + part})
            notes.append(f"Issue #{int(report['number'])} „Neues Release nötig“ angelegt.")
    return new, changes, unsure, notes or ["Nichts Neues seit dem letzten Lauf."]


# --- Aufruf ------------------------------------------------------------------------------------------------


def write(root, data):
    """Datei und die daraus erzeugten Tabellen."""
    page = Path(root) / PAGE
    text = tables.render(page.read_text(encoding="utf-8"), data)
    (Path(root) / DATA).write_text(json.dumps(data, indent="\t", ensure_ascii=False) + "\n", encoding="utf-8")
    page.write_text(text, encoding="utf-8")


def main():
    parser = argparse.ArgumentParser(description="Angaben zu den KI-Anbietern mit den offiziellen Seiten vergleichen")
    parser.add_argument("--abrufen", type=Path, metavar="DATEI", help="nur abrufen und ablegen")
    parser.add_argument("--seiten", type=Path, metavar="DATEI", help="abgelegte Seiten verwenden, kein Abruf")
    parser.add_argument("--nur-zeigen", action="store_true", help="nichts schreiben")
    parser.add_argument("--github", action="store_true", help="Branch, PR und Issue pflegen (nur im Workflow)")
    args = parser.parse_args()
    data = json.loads((ROOT / DATA).read_text(encoding="utf-8"))
    today = datetime.datetime.now(datetime.timezone.utc).date().isoformat()

    pages = json.loads(args.seiten.read_text(encoding="utf-8")) if args.seiten else fetch(wanted(data))
    if args.abrufen:
        args.abrufen.write_text(json.dumps(pages, ensure_ascii=False), encoding="utf-8")
        print(f"{sum('text' in page for page in pages.values())} von {len(pages)} Seiten abgerufen.")
        return 0

    if args.github:
        repo = os.environ["GITHUB_REPOSITORY"]
        git = Git(ROOT, os.environ["GITHUB_TOKEN"], os.environ.get("GITHUB_SERVER_URL", "https://github.com"))
        new, changes, unsure, notes = on_github(pages, today, api, git, repo)
    else:
        new, unsure = evaluate(data, pages, today)
        changes, notes = compare(data, new), []
        if changes and not args.nur_zeigen:
            write(ROOT, new)
            notes.append("Datei und Doku-Seite neu geschrieben.")
    text = summary(new, changes, unsure, notes)
    print(text)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as file:
            file.write(text)
        if unsure:
            print(f"::warning::{len(unsure)} Angaben nicht bestätigt, siehe Zusammenfassung des Laufs.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
