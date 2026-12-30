"""Tests für bin/ki-anbieter-pruefen.py: nachgestellte Seiten, nachgestelltes GitHub, echtes Git, kein Netz.

Läuft über ProvidersCheckTest.php mit den Unit-Tests oder allein: python3 ki_anbieter_pruefen_test.py
"""
import copy
import importlib.util
import json
import os
import re
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

sys.dont_write_bytecode = True
REPO = Path(__file__).resolve().parents[5]
spec = importlib.util.spec_from_file_location("pruefen", REPO / "bin/ki-anbieter-pruefen.py")
check = importlib.util.module_from_spec(spec)
spec.loader.exec_module(check)

TODAY = "2027-01-04"
EVIL = 'Hallo @peter, `$(touch /tmp/x)` ${{ secrets.X }} ; rm -rf / <script>alert(1)</script> closes #1 [x](https://boese.example)'
CREDIT = {
    "anthropic": {"Max": 100, "Ultra": 200, "Team, Standard-Platz": 20, "Team, Premium-Platz": 100},
    "openai": {
        "ChatGPT Pro (100 USD)": 100,
        "ChatGPT Pro (200 USD)": 200,
        "ChatGPT Pro (500 USD)": 500,
        "ChatGPT Business, Standard-Platz": 20,
        "ChatGPT Business, Premium-Platz": 100,
    },
    "gemini": {"Google AI Pro": 10, "Google AI Ultra 5x": 40, "Google AI Ultra 20x": 100},
}
# Feste Werte, damit eine echte Preisänderung in der Datei diese Tests nicht berührt.
VALUES = {
    ("openhands", "free"): {"kind": "models", "models": ["openhands/frei-2", "openhands/frei-1"]},
    ("openhands", "model"): {"id": "openhands/frei-2", "input_usd": 0, "output_usd": 0},
    ("openhands", "key_url"): "https://app.all-hands.dev/settings/api-keys",
    ("openhands", "credit_url"): "https://app.all-hands.dev/settings/billing",
    ("openhands", "base_url"): "https://app.all-hands.dev",
    ("anthropic", "minimum"): {"usd": 5},
    ("anthropic", "free"): {"kind": "none", "models": []},
    ("anthropic", "model"): {"id": "claude-sonnet-5-5", "input_usd": 2, "output_usd": 10},
    ("anthropic", "eu"): {"rule": "none"},
    ("anthropic", "key_url"): "https://platform.claude.com/keys/api-keys",
    ("anthropic", "credit_url"): "https://platform.claude.com/spending/billing",
    ("anthropic", "base_url"): "https://api.anthropic.com",
    ("openai", "model"): {"id": "gpt-6.1-terra", "input_usd": 1, "output_usd": 5},
    ("openai", "eu"): {"rule": "none"},
    ("openai", "key_url"): "https://platform.openai.com/api-keys",
    ("openai", "credit_url"): "https://platform.openai.com/settings/organization/billing/overview",
    ("openai", "base_url"): "https://api.openai.com/v1",
    ("gemini", "minimum"): {"usd": 5},
    ("gemini", "free"): {"kind": "tier", "models": ["gemini-helium", "gemini-3.8-flash"]},
    ("gemini", "model"): {"id": "gemini-helium", "input_usd": 1.5, "output_usd": 7.5},
    ("gemini", "eu"): {"rule": "paid_only"},
    ("gemini", "key_url"): "https://aistudio.google.com/api-keys",
    ("gemini", "credit_url"): "https://aistudio.google.com/billing",
    ("gemini", "base_url"): "https://generativelanguage.googleapis.com/v1beta/openai/",
    ("openrouter", "free"): {"kind": "models", "models": ["openrouter/free"]},
    ("openrouter", "model"): {"id": "openai/gpt-6.1-terra", "input_usd": 1, "output_usd": 5},
    **{
        (provider, "subscription"): {"included": True, "plans": [{"name": name, "usd": usd} for name, usd in found.items()]}
        for provider, found in CREDIT.items()
    },
}


def base():
    data = json.loads((REPO / check.DATA).read_text(encoding="utf-8"))
    for name, fact in check.facts(data).items():
        if name in VALUES:
            fact["value"] = copy.deepcopy(VALUES[name])
            fact["status"] = "bestaetigt"
        fact["checked"] = "2026-12-30"
    check.facts(data)["anthropic", "minimum"]["text"] = "Guthaben wird im Voraus gekauft, mindestens 5 USD."
    return data


def cost(value):
    return f"${value:.2f}" if value != int(value) else f"${int(value)}"


def gemini_section(model, free, paid):
    cell = "Free of charge" if free else "Not available"
    rows = (("Input price", cell, paid[0]), ("Output price (including thinking tokens)", cell, paid[1]), ("Context caching price", cell, "$0.075"))
    body = "".join("<tr>\n" + "".join(f"<td>\n\n{part}\n\n</td>\n" for part in row) + "</tr>\n" for row in rows)
    head = "".join(f"<th>\n\n{part}\n\n</th>\n" for part in ("Feature", "Free Tier", "Paid Tier, per 1M tokens in USD"))
    batch = body.replace(paid[0], "$0.01")
    return f"## {model} {{#{model}}}\n\n*[`{model}`](/docs/models/{model})*\n\nStandard\n\n<table>\n{head}{body}</table>\n\nBatch\n\n<table>\n{head}{batch}</table>\n\n"


def pages(world):
    """Die Seiten der Anbieter im Aufbau vom 30.12.2026, gefüllt mit den Werten aus `world`."""
    value = {name: fact["value"] for name, fact in check.facts(world).items()}
    usd = lambda provider: {plan["name"]: cost(plan["usd"]) for plan in value[provider, "subscription"]["plans"]}
    land = "\n".join(f"* {names.split('/')[0]}" for names in check.EU_COUNTRIES) + "".join(f"\n* Land {n}" for n in range(90))
    lands = {name: land if value[name, "eu"]["rule"] == "none" else land.replace("* Austria\n", "") for name in ("anthropic", "openai")}
    claude, terra, helium = value["anthropic", "model"], value["openai", "model"], value["gemini", "model"]
    team, chat, google = usd("anthropic"), usd("openai"), usd("gemini")
    free = value["openhands", "free"]["models"]
    preset = value["openhands", "model"]
    paid = "" if preset["id"] in free else f"| {preset['id'][10:]} | \\{cost(preset['input_usd'])} | N/A | \\{cost(preset['output_usd'])} |\n"
    others = "".join(gemini_section(f"gemini-andere-{n}", False, ("$9.00", "$9.00")) for n in range(10))
    router = [{"id": f"x/{n}", "pricing": {"prompt": "0.1", "completion": "0.1"}} for n in range(60)]
    router += [{"id": model, "pricing": {"prompt": "0", "completion": "0"}} for model in value["openrouter", "free"]["models"]]
    preset = value["openrouter", "model"]
    router.append({"id": preset["id"], "pricing": {part: f"{preset[key] / 1e6:.9f}" for part, key in (("prompt", "input_usd"), ("completion", "output_usd"))}})
    text = {
        ("openhands", "free"): "## Pricing\n\n| Model | Input Cost (per 1M tokens) | Cached Input Cost (per 1M tokens) | Output Cost (per 1M tokens) |\n| - | - | - | - |\n"
        f"| o3 | \\$2.00 | \\$0.50 | \\$8.00 |\n{paid}\n## Free Models\n\nA small set of models are available at no cost when you run them:\n\n"
        + "".join(f"* `{model}`\n" for model in reversed(free))
        + "\n> [!NOTE]\n> free **only** there\n",
        ("openhands", "key_url"): f"1. Log in to your [OpenHands Cloud]({value['openhands', 'base_url']}) account.\n2. Navigate to the [Settings > API Keys]({value['openhands', 'key_url']}) page.\n",
        ("openhands", "credit_url"): f"To purchase credits, go to [Settings > Billing]({value['openhands', 'credit_url']}) in OpenHands Cloud.",
        ("anthropic", "model"): "## Model pricing\n\n| Model | Base input tokens | Cache hits and refreshes | Output tokens |\n| :---- | :---- | :---- | :---- |\n"
        + "".join(f"| Claude Alt {n} | $5 / MTok | $1 / MTok | $25 / MTok |\n" for n in range(5))
        + f"| Claude Sonnet 5.5 | {cost(claude['input_usd'])} / MTok | $0.10 / MTok<sup>2</sup> | {cost(claude['output_usd'])} / MTok<sup>3</sup> |\n"
        "\n### Batch processing\n\n| Model | Batch input | Batch output |\n| --- | --- | --- |\n| Claude Sonnet 5.5 | $1 / MTok | $5 / MTok |\n\n## FAQ\n\n"
        "The Claude API has no free tier or self-serve trial, and new accounts don’t.\n"
        f"* Buy credits. The minimum purchase is {cost(value['anthropic', 'minimum']['usd'])} USD.\n",
        ("anthropic", "subscription"): "| Plan | Monthly credit |\n| ----- | ----- |\n"
        f"| Max | {team['Max']} USD |\n| Ultra | {team['Ultra']} USD |\n| Team, Standard seat | {team['Team, Standard-Platz']} USD per seat\\* |\n"
        f"| Team, Premium seat | {team['Team, Premium-Platz']} USD per seat\\* |\n| Discounted Team plans (Nonprofit, Scientists) | Same as Team |\n",
        ("anthropic", "eu"): lands["anthropic"],
        ("anthropic", "key_url"): f"In the Claude Console, open the [API keys]({value['anthropic', 'key_url']}) page (`platform`).",
        ("anthropic", "credit_url"): f"1. Go to the **[Billing page]({value['anthropic', 'credit_url']})**.",
        ("anthropic", "base_url"): f"The Claude API is a RESTful API at `{value['anthropic', 'base_url']}` that",
        ("openai", "model"): f"Model ID: `{terra['id']}`\n\n## Pricing\n\nStandard rates for `{terra['id']}` (short context).\n\n| Metric | Price | Unit |\n| --- | ---: | --- |\n"
        f"| Input | {cost(terra['input_usd'])} | 1M tokens |\n| Cached input | $0.05 | 1M tokens |\n| Output | {cost(terra['output_usd'])} | 1M tokens |\n",
        ("openai", "subscription"): "| ChatGPT subscription | Monthly API credits (USD)  |\n| --- | --- |\n"
        f"| Pro ($100 tier) | {chat['ChatGPT Pro (100 USD)']} |\n| Pro ($200 tier) | {chat['ChatGPT Pro (200 USD)']} |\n| Pro ($500 tier) | {chat['ChatGPT Pro (500 USD)']} |\n"
        f"| Business Standard | {chat['ChatGPT Business, Standard-Platz']} per paid Standard seat |\n| Business Premium | {chat['ChatGPT Business, Premium-Platz']} per paid Premium seat |\n",
        ("openai", "eu"): lands["openai"].replace("* Czechia", "- Czechia (Czech Republic)"),
        ("openai", "key_url"): f"[Create an API Key]({value['openai', 'key_url']}) and check its [billing settings]({value['openai', 'credit_url']}).\n"
        f'curl "{value["openai", "base_url"]}/responses" \\\ncurl {value["openai", "base_url"]}/files\n',
        ("gemini", "minimum"): f"AI Studio [API keys]({value['gemini', 'key_url']}) page, [AI Studio Billing]({value['gemini', 'credit_url']}) page.\n"
        f"The standard minimum purchase is usually {cost(value['gemini', 'minimum']['usd'])} (or the equivalent\nin). The\nstandard minimum is usually {cost(value['gemini', 'minimum']['usd'])}, more.",
        ("gemini", "model"): "# Pricing\n\n"
        + others
        + gemini_section(helium["id"], helium["id"] in value["gemini", "free"]["models"], (f"${helium['input_usd']:.2f}", f"${helium['output_usd']:.2f}"))
        # Ein befristeter Preis: nicht eindeutig, die Gratisstufe daneben schon.
        + gemini_section("gemini-3.8-flash", "gemini-3.8-flash" in value["gemini", "free"]["models"], ("$0.75 through 2026.\n$1.50 later.", "$3.75 through 2026.\n$7.50 later.")),
        ("gemini", "subscription"): f"[{google['Google AI Pro']} a month for your own apps](/x) — Google AI Pro\n\nUltra 5x includes {google['Google AI Ultra 5x']} a month and Ultra 20x includes {google['Google AI Ultra 20x']} a month.",
        ("gemini", "eu"): "**You may use\nonly Paid Services when making API Clients available to users in the European\nEconomic Area, Switzerland, or the United Kingdom.**",
        ("gemini", "base_url"): f'base_url="{value["gemini", "base_url"]}"\nbase_url="https://generativelanguage.googleapis.com/v1beta/"',
        ("openrouter", "model"): json.dumps({"data": router}),
    }
    return {check.page_url(world, name): {"text": page} for name, page in text.items()}


def world(**changes):
    """Der Ausgangsstand mit anderen Werten beim Anbieter: world(anthropic_model={"input_usd": 3})."""
    data = base()
    for name, value in changes.items():
        provider, key = name.split("_", 1)
        fact = check.facts(data)[provider, key]
        fact["value"] = {**fact["value"], **value} if isinstance(value, dict) else value
    return data


def run(data, found):
    new, unsure = check.evaluate(data, found, TODAY)
    return new, unsure, check.compare(data, new)


class Rules(unittest.TestCase):
    def change(self, **changes):
        """Genau eine geänderte Angabe."""
        new, unsure, found = run(base(), pages(world(**changes)))
        self.assertEqual({}, unsure)
        self.assertEqual(1, len(found), [change["label"] for change in found])
        return found[0], new

    def test_every_fact_has_a_rule_or_is_checked_by_hand(self):
        names = set(check.facts(base()))
        self.assertEqual(names, set(check.RULES) | set(check.BY_HAND))
        self.assertFalse(set(check.RULES) & set(check.BY_HAND))
        self.assertEqual(set(VALUES), set(check.RULES))

    def test_the_page_names_what_is_checked_by_hand(self):
        page = (REPO / check.PAGE).read_text(encoding="utf-8").split("## Wie die Angaben aktuell bleiben")[1]
        names = {provider["id"]: provider["name"] for provider in base()["providers"]}
        for provider, key in check.BY_HAND:
            if key != "coverage":
                lines = [line for line in page.splitlines() if line.startswith(f"| {names[provider]} |")]
                self.assertTrue(any(check.tables.FACTS[key] in line for line in lines), (provider, key))

    def test_the_same_values_change_nothing(self):
        data = base()
        new, unsure, found = run(data, pages(data))
        self.assertEqual(({}, []), (unsure, found))
        self.assertEqual(data, new, "Auch das Prüfdatum bleibt, sonst gäbe es jede Woche einen PR.")

    def test_every_rule_takes_over_a_new_value(self):
        for changes in (
            {"openhands_free": {"models": ["openhands/frei-2"]}},
            {"openhands_key_url": "https://app.all-hands.dev/neu/schluessel"},
            {"openhands_credit_url": "https://app.all-hands.dev/neu/geld"},
            {"openhands_base_url": "https://app.openhands.dev"},
            {"anthropic_minimum": {"usd": 7.5}},
            {"anthropic_model": {"input_usd": 2.2}},
            {"anthropic_eu": {"rule": "unknown"}},
            {"anthropic_key_url": "https://platform.claude.com/neu"},
            {"anthropic_credit_url": "https://platform.claude.com/neu"},
            {"anthropic_base_url": "https://api.claude.com"},
            {"openai_model": {"output_usd": 5.5}},
            {"openai_key_url": "https://platform.openai.com/neu"},
            {"openai_credit_url": "https://platform.openai.com/neu"},
            {"openai_base_url": "https://api.openai.com/v2"},
            {"gemini_minimum": {"usd": 10}},
            {"gemini_free": {"models": ["gemini-helium"]}},
            {"gemini_model": {"input_usd": 1.75}},
            {"gemini_key_url": "https://aistudio.google.com/neu"},
            {"gemini_credit_url": "https://aistudio.google.com/neu"},
            {"gemini_base_url": "https://generativelanguage.googleapis.com/v1/openai/"},
            {"openrouter_model": {"input_usd": 1.1}},
            *({f"{name}_subscription": {"plans": [{"name": plan, "usd": usd + 1} for plan, usd in credit.items()]}} for name, credit in CREDIT.items()),
        ):
            with self.subTest(changes):
                found, new = self.change(**changes)
                self.assertEqual(check.facts(world(**changes))[found["name"]]["value"], found["new"]["value"])
                self.assertEqual(TODAY, found["new"]["checked"])
                self.assertEqual("2026-12-30", check.facts(new)["openai", "minimum"]["checked"], "von Hand geprüft")

    def test_the_new_amount_is_put_into_the_text(self):
        found, _ = self.change(anthropic_minimum={"usd": 7.5})
        self.assertIn("mindestens 7,50 USD", found["new"]["text"])
        self.assertEqual("15 USD oder 5 USD und 5 USD", check.new_amount("15 USD oder 5 USD und 5 USD", 5, 6))
        self.assertEqual("15 USD oder 6 USD", check.new_amount("15 USD oder 5 USD", 5, 6))

    def test_more_than_25_percent_is_gross(self):
        for old, new, expected in ((4, 5, False), (4, 3, False), (4, 5.01, True), (4, 2.99, True), (0.1, 0.125, False), (0.1, 0.126, True), (0, 0.01, True), (0, 0, False)):
            self.assertEqual(expected, check.more_than_a_quarter(old, new), (old, new))
        for changes, expected in (
            ({"anthropic_model": {"input_usd": 2.5}}, False),
            ({"anthropic_model": {"input_usd": 2.51}}, True),
            ({"anthropic_model": {"output_usd": 7.5}}, False),
            ({"anthropic_model": {"output_usd": 7}}, True),
            ({"anthropic_minimum": {"usd": 6.25}}, False),
            ({"anthropic_minimum": {"usd": 6.26}}, True),
            ({"gemini_subscription": {"plans": [{"name": n, "usd": u * 1.25} for n, u in CREDIT["gemini"].items()]}}, False),
            ({"gemini_subscription": {"plans": [{"name": n, "usd": u * 2} for n, u in CREDIT["gemini"].items()]}}, True),
        ):
            with self.subTest(changes):
                self.assertEqual(expected, bool(self.change(**changes)[0]["gross"]))

    def test_free_models_that_come_or_go_are_gross(self):
        for models in (["openhands/frei-2"], ["openhands/frei-2", "openhands/frei-1", "openhands/frei-3"]):
            self.assertIn("freies Modell", self.change(openhands_free={"models": models})[0]["gross"])
        self.assertIn("Gratisstufe", self.change(gemini_free={"models": ["gemini-helium"]})[0]["gross"])

    def test_a_changed_address_and_changed_terms_are_gross(self):
        self.assertIn("Adresse", self.change(anthropic_key_url="https://platform.claude.com/neu")[0]["gross"])
        found, _ = self.change(anthropic_eu={"rule": "unknown"})
        self.assertIn("Bedingungen", found["gross"])
        self.assertEqual("nicht bestaetigt", found["new"]["status"])

    def test_the_preselected_free_model_now_costs_money(self):
        found = run(base(), pages(world(openhands_free={"models": ["openhands/frei-1"]}, openhands_model={"input_usd": 0.5, "output_usd": 1})))[2]
        self.assertEqual([("openhands", "free"), ("openhands", "model")], [change["name"] for change in found])
        self.assertIn("kostenpflichtig", found[1]["gross"])

    def test_a_model_that_is_gone_keeps_its_value_but_is_gross(self):
        def without(name, *replace):
            found = pages(base())
            url = check.page_url(base(), name)
            text = found[url]["text"].replace(*replace)
            self.assertNotEqual(text, found[url]["text"])
            found[url]["text"] = text
            return found

        for name, replace in (
            (("anthropic", "model"), ("| Claude Sonnet 5.5 | $2 ", "| Claude Sonnet 9 | $2 ")),
            (("anthropic", "model"), ("| Claude Sonnet 5.5 | $2 ", "| Claude Sonnet 5.5 ([retired](https://x.example)) | $2 ")),
            (("openrouter", "model"), ('"openai/gpt-6.1-terra"', '"openai/gpt-7"')),
            (("openrouter", "free"), ('"openrouter/free"', '"openrouter/gratis"')),
        ):
            with self.subTest(name):
                new, unsure, found = run(base(), without(name, *replace))
                self.assertEqual([name], [change["name"] for change in found])
                self.assertEqual(found[0]["old"]["value"], found[0]["new"]["value"])
                self.assertEqual("nicht bestaetigt", found[0]["new"]["status"])
                self.assertTrue(found[0]["gross"])
                self.assertIn(name, unsure)
                again = run(new, without(name, *replace))
                self.assertEqual([], again[2], "Ein zweiter Lauf meldet es nicht noch einmal.")
                self.assertEqual("bestaetigt", check.facts(run(new, pages(base()))[0])[name]["status"])

    def test_an_unreachable_page_keeps_the_old_value(self):
        for error in ({"error": "Seite nicht erreichbar"}, None):
            found = {url: error for url in pages(base())} if error else {}
            new, unsure, changes = run(base(), found)
            self.assertEqual((base(), []), (new, changes))
            self.assertEqual(set(check.RULES), set(unsure))

    def test_a_rebuilt_page_keeps_the_old_value(self):
        for text in ("", "<!DOCTYPE html><p>Neu</p>", "{}", '{"data": 5}', '{"data": [1]}', "null", "| Plan |\n", EVIL):
            with self.subTest(text):
                new, unsure, changes = run(base(), {url: {"text": text} for url in pages(base())})
                self.assertEqual((base(), []), (new, changes))
                self.assertEqual(set(check.RULES), set(unsure))

    def test_an_ambiguous_page_keeps_the_old_value(self):
        for name, extra in (
            (("anthropic", "minimum"), "\nThe minimum purchase is $9 USD."),
            (("anthropic", "key_url"), "\nopen the [API keys](https://platform.claude.com/anders) page"),
            (("anthropic", "subscription"), "| Neues Abo | $5 USD |\n"),
            (("openhands", "free"), "* neu und unklar\n"),
            (("openai", "model"), "| Input | $7 | 1M tokens |\n"),
        ):
            with self.subTest(name):
                found = pages(base())
                found[check.page_url(base(), name)]["text"] += extra
                new, unsure, changes = run(base(), found)
                self.assertEqual((base(), []), (new, changes))
                self.assertIn(name, unsure)

    def test_an_address_on_another_domain_is_refused(self):
        for url in ("https://boese.example/keys", "https://platform.claude.com.boese.example/", "https://platform.claude.com@boese.example/", "https://notclaude.com/", "https://platform.claude.com/$(id)"):
            with self.subTest(url):
                _, unsure, changes = run(base(), pages(world(anthropic_key_url=url)))
                self.assertEqual([], changes)
                self.assertIn(("anthropic", "key_url"), unsure)

    def test_foreign_text_stays_out_of_all_texts(self):
        found = pages(world(anthropic_model={"input_usd": 3}))
        for page in found.values():
            if not page["text"].startswith("{"):
                page["text"] = EVIL + "\n\n" + page["text"] + "\n\n" + EVIL + "\n"
        new, unsure, changes = run(base(), found)
        self.assertEqual([("anthropic", "model")], [change["name"] for change in changes])
        texts = check.pr_body(new, changes, unsure) + check.note_body("a/b", changes, new, unsure) + check.release_part(changes, "#1") + check.summary(new, changes, unsure) + json.dumps(new)
        for part in ("@peter", "touch /tmp", "${{", "rm -rf", "<script", "boese.example"):
            self.assertNotIn(part, texts)

    def test_text_is_made_harmless(self):
        text = check.plain(EVIL + "\n| neue | Zeile")
        for part in ("@", "${{", "<script", "](", "`$", "\n", " | "):
            self.assertNotIn(part, text.replace("\\`", "").replace("\\]", "").replace("\\|", ""))
        self.assertNotRegex(text, r"(?<!&)#\d")


class Fetching(unittest.TestCase):
    def fetch(self, answers, *urls):
        asked = []

        def get(url):
            asked.append(url)
            answer = answers.get(url, (404, "", ""))
            if isinstance(answer, Exception):
                raise answer
            return answer

        return check.fetch(urls, get, 0), asked

    def test_robots_txt_decides(self):
        robots = (200, "text/plain", "User-agent: *\nDisallow: /geheim\n")
        page = (200, "text/markdown", "Text")
        found, asked = self.fetch({"https://a.example/robots.txt": robots, "https://a.example/x.md": page}, "https://a.example/x.md", "https://a.example/geheim.md")
        self.assertEqual({"text": "Text"}, found["https://a.example/x.md"])
        self.assertIn("robots.txt", found["https://a.example/geheim.md"]["error"])
        self.assertEqual(["https://a.example/robots.txt", "https://a.example/x.md"], asked)

    def test_robots_txt_with_an_error_means_no(self):
        for answer in ((500, "", ""), (429, "", ""), check.Unsure("Seite nicht erreichbar")):
            found, asked = self.fetch({"https://a.example/robots.txt": answer}, "https://a.example/x.md", "https://a.example/y.md")
            self.assertTrue(all("error" in page for page in found.values()))
            self.assertEqual(["https://a.example/robots.txt"], asked)

    def test_a_missing_page_or_html_is_an_error(self):
        found, _ = self.fetch({"https://a.example/x.md": (200, "text/html", "<p>")}, "https://a.example/x.md", "https://a.example/y.md")
        self.assertIn("maschinenlesbare", found["https://a.example/x.md"]["error"])
        self.assertIn("404", found["https://a.example/y.md"]["error"])

    def test_only_the_known_pages_are_asked(self):
        self.assertEqual(sorted(pages(base())), check.wanted(base()))
        for url in check.wanted(base()):
            self.assertNotRegex(url, r"fal\.(ai|run)|app\.all-hands\.dev")


class FakeGitHub:
    """Pull Requests und Issues im Speicher."""

    def __init__(self, may_create=True):
        self.may_create, self.items, self.writes = may_create, [], []

    def __call__(self, method, path, body=None):
        kind, _, query = path.partition("?")
        parts = kind.strip("/").split("/")
        if method == "GET":
            wanted = [item for item in self.items if parts[0] == "issues" or "pull_request" in item]
            page = int(re.search(r"page=(\d+)$", query)[1])
            return copy.deepcopy(wanted[(page - 1) * 100 : page * 100])
        self.writes.append((method, kind))
        if method == "POST" and len(parts) == 1:
            if parts[0] == "pulls" and not self.may_create:
                raise check.ApiError(403, "GitHub Actions is not permitted to create or approve pull requests.")
            return copy.deepcopy(self.add(parts[0] == "pulls", body["title"], body["body"]))
        item = next(item for item in self.items if item["number"] == int(parts[1]))
        if method == "PATCH":
            item.update(body)
        return copy.deepcopy(item)

    def add(self, pull, title, body, login="github-actions[bot]", state="open"):
        item = {"number": len(self.items) + 1, "title": title, "body": body, "state": state, "merged_at": None, "user": {"login": login}}
        if pull:
            item["pull_request"] = {}
        self.items.append(item)
        return item

    def pulls(self):
        return [item for item in self.items if "pull_request" in item]

    def issues(self, title=""):
        return [item for item in self.items if "pull_request" not in item and title in item["title"]]


class OnGitHub(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.origin, self.work = Path(folder.name) / "origin.git", Path(folder.name) / "work"
        self.env = {**os.environ, "GIT_CONFIG_GLOBAL": os.devnull, "GIT_CONFIG_SYSTEM": os.devnull}
        self.sh("init", "--quiet", "--bare", "--initial-branch=main", str(self.origin), cwd=folder.name)
        self.sh("clone", "--quiet", str(self.origin), str(self.work), cwd=folder.name)
        self.sh("checkout", "--quiet", "-B", "main")
        for name in ("user.name", "user.email"):
            self.sh("config", name, "test@example.org")
        for name in (check.DATA, check.PAGE):
            (self.work / name).parent.mkdir(parents=True, exist_ok=True)
        (self.work / check.PAGE).write_text((REPO / check.PAGE).read_text(encoding="utf-8"), encoding="utf-8")
        source = self.work / check.SOURCES / "Anbieter.php"
        source.parent.mkdir(parents=True)
        source.write_text("<?php\n// claude-sonnet-5-55\n$a = 'claude-sonnet-5-5';\n$b = 'openhands/frei-1';\n", encoding="utf-8")
        check.write(self.work, base())
        self.commit()
        self.hub = FakeGitHub()

    def sh(self, *args, cwd=None):
        return subprocess.run(["git", *args], cwd=cwd or self.work, env=self.env, check=True, capture_output=True, text=True).stdout.strip()

    def commit(self):
        self.sh("add", "-A")
        self.sh("commit", "--quiet", "-m", "Stand")
        self.sh("push", "--quiet", "origin", "main")

    def go(self, **changes):
        self.hub.writes = []
        main = self.sh("rev-parse", "main", cwd=self.origin)
        git = check.Git(self.work)
        git.env.update(self.env)
        result = check.on_github(pages(world(**changes)), TODAY, self.hub, git, "a/b")
        self.assertEqual(main, self.sh("rev-parse", "main", cwd=self.origin), "main bleibt unberührt")
        self.assertEqual("", self.sh("status", "--porcelain"))
        return result

    def tip(self):
        return self.sh("for-each-ref", "--format=%(objectname)", f"refs/heads/{check.BRANCH}", cwd=self.origin)

    def merge(self):
        self.sh("fetch", "--quiet", "origin")
        self.sh("merge", "--quiet", "--no-ff", "-m", "Merge", f"origin/{check.BRANCH}")
        self.sh("push", "--quiet", "origin", "main")
        self.hub.pulls()[-1].update(state="closed", merged_at="2027-01-05T00:00:00Z")

    def assertQuiet(self, **changes):
        tip = self.tip()
        self.go(**changes)
        self.assertEqual([], self.hub.writes)
        self.assertEqual(tip, self.tip())

    def test_nothing_changed_leaves_no_trace(self):
        self.assertQuiet()
        self.assertEqual(("", []), (self.tip(), self.hub.items))

    def test_unreachable_pages_alone_leave_no_trace(self):
        git = check.Git(self.work)
        _, changes, unsure, _ = check.on_github({}, TODAY, self.hub, git, "a/b")
        self.assertEqual(([], []), (changes, self.hub.writes))
        self.assertEqual(len(check.RULES), len(unsure))

    def test_a_small_change_makes_one_pull_request_and_no_issue(self):
        small = {"anthropic_model": {"input_usd": 2.2}}
        self.go(**small)
        self.assertEqual((1, 0), (len(self.hub.pulls()), len(self.hub.issues())))
        body = self.hub.pulls()[0]["body"]
        for part in ("2 USD / 10 USD", "2,20 USD / 10 USD", "about-claude/pricing", "Approve workflows to run"):
            self.assertIn(part, body)
        files = self.sh("diff", "--name-only", "main", check.BRANCH, cwd=self.origin).splitlines()
        self.assertEqual({check.DATA, check.PAGE}, set(files))
        self.assertIn("2,20 USD", self.sh("show", f"{check.BRANCH}:{check.PAGE}", cwd=self.origin))
        self.assertQuiet(**small)

    def test_a_gross_change_also_makes_one_issue(self):
        gross = {"anthropic_model": {"input_usd": 4}}
        self.go(**gross)
        self.assertEqual((1, 1), (len(self.hub.pulls()), len(self.hub.issues("Neues Release nötig"))))
        body = self.hub.issues()[0]["body"]
        self.assertIn("src/Anbieter.php:3`", body)
        self.assertNotIn("Anbieter.php:2`", body)
        self.assertQuiet(**gross)

    def test_an_open_pull_request_and_issue_are_extended(self):
        first = {"anthropic_model": {"input_usd": 4}}
        both = {**first, "openhands_free": {"models": ["openhands/frei-2"]}}
        self.go(**first)
        self.hub.issues()[0]["body"] += "\nNotiz von Peter\n"
        tip = self.tip()
        self.go(**both)
        self.assertEqual((1, 1), (len(self.hub.pulls()), len(self.hub.issues())))
        self.assertEqual(tip, self.sh("rev-parse", f"{check.BRANCH}~1", cwd=self.origin), "Ergänzt, nicht ersetzt")
        body = self.hub.issues()[0]["body"]
        self.assertIn("Notiz von Peter", body)
        self.assertEqual(1, body.count("### Claude"))
        self.assertEqual(1, body.count("### OpenHands"))
        self.assertIn("OpenHands: Kostenlos", self.hub.pulls()[0]["body"])
        self.assertQuiet(**both)

    def test_edits_on_the_branch_survive(self):
        self.go(anthropic_model={"input_usd": 4})
        self.sh("fetch", "--quiet", "origin")
        self.sh("checkout", "--quiet", "-B", "hand", f"origin/{check.BRANCH}")
        (self.work / "notiz.txt").write_text("von Hand", encoding="utf-8")
        self.sh("add", "-A")
        self.sh("commit", "--quiet", "-m", "von Hand")
        self.sh("push", "--quiet", "origin", f"hand:{check.BRANCH}")
        self.sh("checkout", "--quiet", "main")
        self.go(anthropic_model={"input_usd": 6})
        self.assertEqual("von Hand", self.sh("show", f"{check.BRANCH}:notiz.txt", cwd=self.origin))

    def test_a_closed_issue_is_not_opened_again_while_the_pull_request_is_open(self):
        gross = {"anthropic_model": {"input_usd": 4}}
        self.go(**gross)
        self.hub.issues()[0]["state"] = "closed"
        self.assertQuiet(**gross)

    def test_after_the_merge_only_new_changes_count(self):
        first = {"anthropic_model": {"input_usd": 4}}
        self.go(**first)
        self.merge()
        self.assertQuiet(**first)
        self.go(anthropic_model={"input_usd": 8})
        self.assertEqual(["closed", "open"], [pull["state"] for pull in self.hub.pulls()])
        self.assertEqual(1, len(self.hub.issues()))
        self.assertEqual(2, self.hub.issues()[0]["body"].count("ki-anbieter:grob"))

    def test_the_same_change_after_a_way_back_is_reported_again(self):
        self.go(anthropic_model={"input_usd": 4})
        self.merge()
        self.hub.issues()[0]["state"] = "closed"
        self.go()
        self.merge()
        self.hub.issues()[-1]["state"] = "closed"
        self.go(anthropic_model={"input_usd": 4})
        self.assertEqual("open", self.hub.issues()[-1]["state"])
        self.assertEqual(3, len(self.hub.issues()))

    def test_a_refused_state_does_not_come_back_but_a_new_one_does(self):
        first = {"anthropic_model": {"input_usd": 4}}
        self.go(**first)
        self.hub.pulls()[0]["state"] = "closed"
        self.assertQuiet(**first)
        self.go(anthropic_model={"input_usd": 5})
        self.assertEqual(2, len(self.hub.pulls()))
        self.assertEqual(1, int(self.sh("rev-list", "--count", f"main..{check.BRANCH}", cwd=self.origin)))

    def test_a_change_that_is_taken_back_empties_the_pull_request(self):
        self.go(anthropic_model={"input_usd": 4})
        self.go()
        self.assertIn("Keine Abweichung", self.hub.pulls()[0]["body"])
        self.assertQuiet()

    def test_without_the_setting_an_issue_takes_the_place_of_the_pull_request(self):
        self.hub.may_create = False
        gross = {"anthropic_model": {"input_usd": 4}}
        self.go(**gross)
        self.assertEqual((0, 1, 1), (len(self.hub.pulls()), len(self.hub.issues("PR von Hand")), len(self.hub.issues("Neues Release"))))
        note = self.hub.issues("PR von Hand")[0]
        for part in ("Allow GitHub Actions to create and approve pull requests", "2 USD / 10 USD", "4 USD / 10 USD"):
            self.assertIn(part, note["body"])
        self.go(**gross)
        self.assertEqual([("POST", "/pulls")], self.hub.writes, "Nur der neue Versuch, nichts doppelt")

        self.hub.may_create = True
        self.go(**gross)
        self.assertEqual((1, "closed"), (len(self.hub.pulls()), note["state"]))
        self.assertEqual(2, len(self.hub.issues()))
        self.assertQuiet(**gross)

    def test_other_errors_of_github_are_not_hidden(self):
        def broken(method, path, body=None):
            if method == "POST":
                raise check.ApiError(403, "Resource not accessible by integration")
            return self.hub(method, path, body)

        git = check.Git(self.work)
        with self.assertRaises(check.ApiError):
            check.on_github(pages(world(anthropic_model={"input_usd": 4})), TODAY, broken, git, "a/b")

    def test_a_copied_mark_of_a_stranger_hides_nothing(self):
        gross = {"anthropic_model": {"input_usd": 4}}
        changes = run(base(), pages(world(**gross)))[2]
        text = f"{check.NOTE}{check.RELEASE}{check.fingerprint(changes)} ki-anbieter:grob {changes[0]['mark']}"
        self.hub.add(False, "Nachgemacht", text, "fremd")
        self.go(**gross)
        self.assertEqual((1, 1), (len(self.hub.pulls()), len(self.hub.issues("Neues Release"))))

    def test_marks_are_found_beyond_the_first_page(self):
        gross = {"anthropic_model": {"input_usd": 4}}
        for _ in range(130):
            self.hub.add(False, "Anderes", None, "peter")
        self.go(**gross)
        self.assertQuiet(**gross)

    def test_the_token_is_only_in_the_environment(self):
        git = check.Git(self.work, "geheim")
        self.assertNotIn("geheim", json.dumps(git.env))
        with self.assertRaises(RuntimeError) as caught:
            git("show", "gibt-es-nicht")
        self.assertNotIn("geheim", str(caught.exception))
        self.assertNotIn("extraheader", self.sh("config", "--list"))


class Workflow(unittest.TestCase):
    def setUp(self):
        self.text = (REPO / ".github/workflows/ki-anbieter.yml").read_text(encoding="utf-8")

    def test_actions_are_pinned_and_rights_are_small(self):
        for use in re.findall(r"uses: (\S+)", self.text):
            self.assertRegex(use, r"@[0-9a-f]{40}$")
        rights = re.findall(r"(?m)^\s+([a-z-]+): write$", self.text)
        self.assertEqual(["contents", "issues", "pull-requests"], sorted(rights))
        self.assertIn("github.ref == 'refs/heads/main'", self.text)

    def test_no_expression_stands_in_a_command(self):
        for command in re.findall(r"run: (.*)", self.text):
            self.assertNotIn("${{", command)
        self.assertNotIn("run: |", self.text)
        self.assertEqual(["${{ github.token }}"], re.findall(r"\$\{\{.*?\}\}", self.text))


if __name__ == "__main__":
    unittest.main()
