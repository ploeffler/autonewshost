#!/usr/bin/env python3
"""Kopiert den Factchecker-Code nach plugin/autonewshost/ und benennt ihn um (W8-A, Issue 233).

Aufruf: bin/newsdesk-copy.py /pfad/zu/factchecker

Ersetzt src/Newsdesk/, assets/newsdesk/, data/feeds/, tests/unit/Newsdesk/, tests/faktencheck/ und
docs/newsdesk/ vollständig und führt die Übersetzungen in languages/ zusammen. Änderungen von Hand
(src/Newsdesk/Module.php und alles, was nach der Kopie geändert wurde) gehen dabei verloren: für
eine erneute Übernahme auf einem eigenen Branch laufen lassen und die Unterschiede einzeln übernehmen.

Nur Python-Standardbibliothek; gleicht danach mit phpcbf die Ausrichtung an, wenn vendor/ da ist.
"""
import hashlib
import json
import re
import shutil
import struct
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PLUGIN = ROOT / "plugin/autonewshost"
OLD_DOMAIN = "cross-source-fact-check"
DOMAIN = "autonewshost"
TEXT = {".php", ".js", ".css", ".svg", ".md"}

# Tests zu Teilen, die nicht übernommen werden.
SKIP_TESTS = {
    "GitHubUpdaterTest.php": "src/Update/ entfällt, ANH hat einen eigenen Updater",
    "ReleaseTest.php": "prüft Kopf, readme.txt und Version des Factchecker-Plugins; für ANH: tests/unit/Update/VersionTest.php",
    "LiveBenchTest.php": "prüft das Werkzeug tests/live/mcp-pruefstand.php, das im Factchecker-Repository bleibt",
}

# Namen, die bestehende Seiten, Menüs, Kopfzeilen oder Exportdateien verwenden. Sie bleiben.
SHORTCODES = (
    "breaking|keywords|home_feed|focus_running|focus_home|focus_list|focus|events|how"
    "|rating|sources|basis|status|topics|related|summary"
)
KEEP = [
    r"ploeffler/factchecker/ns",  # XML-Namensraum der OPML-Exporte
    r"(?<![A-Za-z-])factchecker/(?!v1)",  # Blöcke
    r"\[/?factchecker_(?:%s)\b" % SHORTCODES,  # Shortcodes in Texten
    r"add_shortcode\(\s*'factchecker_[a-z_]*'",
    r"SHORTCODE\s*=\s*'factchecker_[a-z_]*'",
    r"#factchecker-running-focus",  # Menüeintrag in gespeicherten Menüs
    r"factchecker-(?:search|ampel|language-switcher)\b",  # Elemente im Blocksy-Header
    r"\bfc_(?:search_(?:placeholder|button|ressort|focus)|ticker_(?:label|speed|meta))\b",  # deren Einstellungen
    r"factchecker-mirror\|",  # Schlüsselableitung gespeicherter Zugangsdaten
    r"factchecker-claimreview\b",  # CSS-Klasse
]
# Ausnahmen, die nur in einzelnen Dateien gelten (Muster auf den Dateinamen).
KEEP_IN = [
    (r"^Sidebar(Test)?\.php$", r"'factchecker_'(?= \. \$slug)"),  # Shortcodes der Seitenleiste
    (r"^(Exporter|Exporter\w*Test|Catalog|CatalogTest)\.php$", r"factchecker-sources(?=['\"])"),  # Dateiformat
    (r"^(BlocksyPost|BlocksyPostTest)\.php$", r"(?<=['\"])factchecker(?=['\"])"),  # gespeicherter Wert
    # Öffentliche Filter in Adressen.
    (r"^(EventList|Page|EventList\w*Test|FocusTest)\.php$", r"\bfc_(?:rating|country|ressort|days)\b"),
    (r"^(HeaderSearch|HeaderSearchTest)\.php$", r"\bfc_focus\b"),
]

RULES = [
    # Pfade: der Code liegt eine Ebene tiefer als in Factchecker.
    (r"dirname\( __DIR__, 2 \) \. '/cross-source-fact-check\.php'", "dirname( __DIR__, 3 ) . '/autonewshost.php'"),
    (r"dirname\( __DIR__, 2 \) \. '/data/feeds/'", "dirname( __DIR__, 3 ) . '/data/feeds/'"),
    (r"dirname\( __DIR__, 2 \) \. '/plugin/cross-source-fact-check/src/", "dirname( __DIR__, 3 ) . '/src/Newsdesk/"),
    (r"dirname\( __DIR__, 2 \) \. '/plugin/cross-source-fact-check/assets/", "dirname( __DIR__, 3 ) . '/assets/newsdesk/"),
    (r"dirname\( __DIR__, 2 \) \. '/plugin/cross-source-fact-check'", "dirname( __DIR__, 3 )"),
    (r"dirname\( __DIR__, 2 \) \. '/docs/", "dirname( __DIR__, 5 ) . '/docs/newsdesk/"),
    (r"__DIR__ \. '/\.\./\.\./plugin/cross-source-fact-check/src/", "__DIR__ . '/../../src/Newsdesk/"),
    (r"__DIR__ \. '/\.\./\.\./plugin/cross-source-fact-check/", "__DIR__ . '/../../../"),
    (r"__DIR__ \. '/\.\./fixtures/", "__DIR__ . '/fixtures/"),
    (r"__DIR__ \. '/\.\./wp-admin/", "__DIR__ . '/wp-admin/"),
    (r"(?<=['\"/])assets/(?!newsdesk/)", "assets/newsdesk/"),
    (r"(?<=')/src/(?!Newsdesk/)", "/src/Newsdesk/"),
    (r"docs/(?=(?:api|hooks|blocksy-einzelseite|blocksy-startseite)\.md)", "docs/newsdesk/"),
    # Texte und Textdomain.
    (r"cross-source-fact-check", DOMAIN),
    (r"Cross-Source-Fact-Check", "Autonewshost"),
    (r"Cross-Source Fact Check", "Autonewshost"),
    # Namensraum.
    (r"\bFactchecker\\\\(?=[A-Z])", r"Autonewshost\\\\Newsdesk\\\\"),
    (r"\bFactchecker\\(?=[A-Z])", r"Autonewshost\\Newsdesk\\"),
    (r"\bnamespace Factchecker\b", r"namespace Autonewshost\\Newsdesk"),
    # Schnittstellen.
    (r"factchecker/v1", "autonewshost/v1/newsdesk"),
    (r"\bfactchecker (?=run\b|sources-quality\b)", "autonewshost newsdesk "),
    (r"x-factchecker-", "x-autonewshost-"),
    # Inhaltstypen und Taxonomien; alles andere bekommt anh_nd_.
    (r"\bfc_source\b", "anh_source"),
    (r"\bfc_folder\b", "anh_folder"),
    (r"\bfc_focus\b", "anh_focus"),
    (r"\bfc_region\b", "anh_region"),
    # Namen im Code.
    (r"LAYOUT_FACTCHECKER", "LAYOUT_NEWSDESK"),
    (r"FACTCHECKER_", "ANH_ND_"),
    (r"factchecker_", "anh_nd_"),
    (r"(?<![A-Za-z0-9])fc_", "anh_nd_"),
    (r"factchecker-", "anh-nd-"),
    (r"factchecker(?=[A-Z])", "anhNd"),
    (r"Fact[Cc]hecker", "Autonewshost"),
    (r"factchecker", "autonewshost"),
]
# Vor den allgemeinen Regeln, nur in einzelnen Dateien.
RULES_IN = [
    (r"^AdminThemeTest\.php$", r"toplevel_page_factchecker\b", "autonewshost_page_anh-nd-events"),
    (r"^SourceArchive\w*\.php$", r"\bfc_source\b", "anh_source_tag"),
    (r"^Categories\.php$", r"'fc_rating'", "'anh_rating'"),
    (r"^EventsPage\.php$", r"SLUG = 'factchecker'", "SLUG = 'anh-nd-events'"),
    (r"^Branding\.php$", r"\$screen->id, 'factchecker'", "$screen->id, 'anh-nd-'"),
]

# Texte, die ANH schon anders übersetzt („Show“ ist dort die Sendung): im Nachrichtenteil mit Kontext.
CONTEXT = "newsdesk"
WITH_CONTEXT = {
    "You are not allowed to do this.", "Reason", "Publishing", "Show", "Not verifiable",
    "Single source", "created", "State", "failed",
}
CALL = re.compile(r"\b(__|esc_html__|esc_attr__|esc_html_e)\( '(%s)', 'autonewshost' \)" % "|".join(map(re.escape, sorted(WITH_CONTEXT))))
WITH_X = {"__": "_x", "esc_html__": "esc_html_x", "esc_attr__": "esc_attr_x", "esc_html_e": "echo esc_html_x"}


def rename(text: str, name: str) -> str:
    """Wendet alle Regeln auf einen Text an; `name` ist der Dateiname."""
    kept: list[str] = []

    def keep(match: re.Match) -> str:
        kept.append(match.group(0))
        return "\x00%d\x00" % (len(kept) - 1)

    for pattern in KEEP + [p for files, p in KEEP_IN if re.search(files, name)]:
        text = re.sub(pattern, keep, text)
    for files, pattern, new in RULES_IN:
        if re.search(files, name):
            text = re.sub(pattern, new, text)
    for pattern, new in RULES:
        text = re.sub(pattern, new, text)
    text = CALL.sub(lambda m: f"{WITH_X[m.group(1)]}( '{m.group(2)}', '{CONTEXT}', '{DOMAIN}' )", text)
    while "\x00" in text:
        text = re.sub("\x00(\\d+)\x00", lambda m: kept[int(m.group(1))], text)
    return text


def copy_tree(src: Path, dst: Path, skip=lambda rel: False) -> None:
    if dst.exists():
        shutil.rmtree(dst)
    for file in sorted(p for p in src.rglob("*") if p.is_file()):
        rel = file.relative_to(src)
        if skip(rel):
            continue
        target = dst / rename_path(rel)
        target.parent.mkdir(parents=True, exist_ok=True)
        if file.suffix in TEXT:
            target.write_text(rename(file.read_text("utf-8"), file.name), "utf-8")
        else:
            shutil.copyfile(file, target)


def rename_path(rel: Path) -> Path:
    return Path(str(rel).replace("single-post-factchecker.svg", "single-post-autonewshost.svg"))


# --- Übersetzungen -----------------------------------------------------------------------------

STRING = re.compile(r'"(?:[^"\\]|\\.)*"')


def unquote(lines: str) -> str:
    return "".join(json.loads(s) for s in STRING.findall(lines))


def quote(text: str) -> str:
    return json.dumps(text, ensure_ascii=False)


class Entry:
    def __init__(self):
        self.comments: list[str] = []
        self.refs: list[str] = []
        self.flags: list[str] = []
        self.fields: dict[str, str] = {}

    @property
    def key(self):
        return (self.fields.get("msgctxt"), self.fields["msgid"])


def read_po(path: Path) -> tuple[str, list[Entry]]:
    """Kopfkommentar und Einträge; der erste Eintrag ist der Kopf (leere msgid)."""
    entries, lead = [], ""
    for block in re.split(r"\n\s*\n", path.read_text("utf-8").strip()):
        entry, current = Entry(), None
        for line in block.split("\n"):
            if line.startswith("#:"):
                entry.refs += line[2:].split()
            elif line.startswith("#,"):
                entry.flags += [f.strip() for f in line[2:].split(",")]
            elif line.startswith("#"):
                entry.comments.append(line)
            elif line.startswith('"'):
                entry.fields[current] += unquote(line)
            elif m := re.match(r"(msg\w+(?:\[\d\])?) (.*)", line):
                current = m.group(1)
                entry.fields[current] = unquote(m.group(2))
        if "msgid" in entry.fields:
            entries.append(entry)
    return lead, entries


def write_po(path: Path, entries: list[Entry]) -> None:
    out = []
    for e in entries:
        lines = list(e.comments) + ["#: " + r for r in e.refs]
        if e.flags:
            lines.append("#, " + ", ".join(e.flags))
        for name, value in e.fields.items():
            if e.fields["msgid"] == "" and name == "msgstr":
                lines += ['msgstr ""'] + [quote(part + "\n") for part in value.rstrip("\n").split("\n")]
            else:
                lines.append(f"{name} {quote(value)}")
        out.append("\n".join(lines))
    path.write_text("\n\n".join(out) + "\n", "utf-8")


def write_mo(path: Path, entries: list[Entry]) -> None:
    table = {}
    for e in entries:
        strs = [v for k, v in e.fields.items() if k.startswith("msgstr")]
        if not all(strs):
            continue
        source = e.fields["msgid"]
        if "msgid_plural" in e.fields:
            source += "\0" + e.fields["msgid_plural"]
        if e.fields.get("msgctxt") is not None:
            source = e.fields["msgctxt"] + "\x04" + source
        table[source.encode()] = "\0".join(strs).encode()
    keys = sorted(table)
    start = 28 + 16 * len(keys)
    index, data = [], b""
    for blobs in (keys, [table[k] for k in keys]):
        for blob in blobs:
            index.append((len(blob), start + len(data)))
            data += blob + b"\0"
    head = struct.pack("<7I", 0x950412DE, 0, len(keys), 28, 28 + 8 * len(keys), 0, start)
    path.write_bytes(head + b"".join(struct.pack("<2I", *i) for i in index) + data)


def convert(entries: list[Entry]) -> list[Entry]:
    """Einträge von Factchecker mit neuen Namen; ohne Plugin-Kopf und ohne src/Update/."""
    out = []
    for e in entries:
        refs = [r for r in e.refs if not r.startswith((OLD_DOMAIN + ".php", "src/Update/"))]
        if not refs:
            continue
        e.refs = [re.sub(r"^src/", "src/Newsdesk/", re.sub(r"^assets/", "assets/newsdesk/", r)) for r in refs]
        e.fields = {k: rename(v, "") if k != "msgctxt" else v for k, v in e.fields.items()}
        if e.fields["msgid"] in WITH_CONTEXT and "msgctxt" not in e.fields:
            e.fields = {"msgctxt": CONTEXT} | e.fields
        out.append(e)
    return out


def merge(own: list[Entry], extra: list[Entry], locale: str) -> list[Entry]:
    """Hängt die neuen Einträge an. Steht ein Text schon in ANH, gilt dessen Übersetzung."""
    known = {e.key: e for e in own}
    for e in extra:
        have = known.get(e.key)
        if have is None:
            known[e.key] = e
            own.append(e)
            continue
        have.refs += [r for r in e.refs if r not in have.refs]
        # Einzahl bekannt, Mehrzahl neu: die Mehrzahlformen ergänzen.
        if "msgid_plural" in e.fields and "msgid_plural" not in have.fields:
            have.fields = e.fields
        mine, theirs = have.fields.get("msgstr", ""), e.fields.get("msgstr", "")
        if locale == "de_DE" and mine != theirs and theirs:
            print(f"  andere Übersetzung in ANH (WITH_CONTEXT ergänzen): {e.fields['msgid']!r}: {mine!r} statt {theirs!r}")
    return own


def languages(src: Path) -> None:
    dst = PLUGIN / "languages"
    own_pot = read_po(dst / f"{DOMAIN}.pot")[1]
    own_pot = [e for e in own_pot if not e.refs or strip_refs(e)]
    pot = merge(own_pot, convert(read_po(src / f"{OLD_DOMAIN}.pot")[1]), "")
    write_po(dst / f"{DOMAIN}.pot", pot)
    order = {e.key: i for i, e in enumerate(pot)}

    head = read_po(dst / f"{DOMAIN}-de_DE.po")[1][0]
    locales = {p.stem[len(OLD_DOMAIN) + 1:]: p.stem[len(OLD_DOMAIN) + 1:] for p in src.glob("*.po")}
    # Regionale Varianten, die ANH selbst mitliefert, bekommen die deutschen Texte.
    locales |= {"de_AT": "de_DE", "de_DE_formal": "de_DE"}
    for locale, source in sorted(locales.items()):
        old_head, *extra = read_po(src / f"{OLD_DOMAIN}-{source}.po")[1]
        po = dst / f"{DOMAIN}-{locale}.po"
        own = [e for e in read_po(po)[1] if not e.refs or strip_refs(e)] if po.exists() else []
        if not own:
            entry = Entry()
            entry.comments = list(head.comments)
            wanted = dict(line.split(": ", 1) for line in old_head.fields["msgstr"].strip().split("\n"))
            lines = [line.split(": ", 1) for line in head.fields["msgstr"].strip().split("\n")]
            take = ("Language", "Language-Team", "Last-Translator", "Plural-Forms")
            entry.fields = {"msgid": "", "msgstr": "".join(f"{k}: {wanted.get(k, v) if k in take else v}\n" for k, v in lines)}
            own = [entry]
        entries = sorted(merge(own, convert(extra), locale), key=lambda e: order[e.key])
        write_po(po, entries)
        write_mo(po.with_suffix(".mo"), entries)
        for old in src.glob(f"{OLD_DOMAIN}-{source}-*.json"):
            data = json.loads(old.read_text("utf-8"))
            data["source"] = data["source"].replace("assets/", "assets/newsdesk/")
            messages = data["locale_data"]["messages"]
            messages[""]["lang"] = locale
            data["locale_data"]["messages"] = {rename(k, ""): v if k == "" else [rename(s, "") for s in v] for k, v in messages.items()}
            name = hashlib.md5(data["source"].encode()).hexdigest()
            text = json.dumps(data, separators=(",", ":")).replace("/", "\\/")
            (dst / f"{DOMAIN}-{locale}-{name}.json").write_text(text, "utf-8")


def strip_refs(entry: Entry) -> bool:
    """Entfernt Verweise einer früheren Kopie; falsch, wenn der Text nur daraus stammt."""
    entry.refs = [r for r in entry.refs if "/Newsdesk/" not in r and "/newsdesk/" not in r]
    return bool(entry.refs)


def main() -> None:
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    repo = Path(sys.argv[1]).resolve()
    old = repo / "plugin/cross-source-fact-check"
    if not (old / "src/Plugin.php").is_file():
        sys.exit(f"{old} ist kein Factchecker-Plugin")
    commit = subprocess.run(["git", "-C", str(repo), "rev-parse", "HEAD"], capture_output=True, text=True, check=True)
    print("Factchecker", commit.stdout.strip())

    copy_tree(old / "src", PLUGIN / "src/Newsdesk", lambda rel: rel.parts[0] == "Update")
    copy_tree(old / "assets", PLUGIN / "assets/newsdesk")
    copy_tree(old / "data/feeds", PLUGIN / "data/feeds")
    tests = PLUGIN / "tests/unit/Newsdesk"
    copy_tree(repo / "tests/unit", tests, lambda rel: rel.name in SKIP_TESTS)
    copy_tree(repo / "tests/fixtures", tests / "fixtures")
    copy_tree(repo / "tests/wp-admin", tests / "wp-admin")
    bootstrap = rename((repo / "tests/bootstrap.php").read_text("utf-8"), "bootstrap.php")
    bootstrap = bootstrap.replace("dirname( __DIR__ ) . '/vendor/", "dirname( __DIR__, 3 ) . '/vendor/")
    bootstrap += """foreach ( array( '_x', 'esc_html_x', 'esc_attr_x' ) as $anh_nd_fn ) {
	if ( ! function_exists( $anh_nd_fn ) ) {
		eval( 'function ' . $anh_nd_fn . '( $text, $context, $domain = null ) { return "_x" === __FUNCTION__ ? (string) $text : htmlspecialchars( (string) $text, ENT_QUOTES ); }' );
	}
}
"""
    (tests / "bootstrap.php").write_text(bootstrap, "utf-8")
    copy_tree(repo / "tests/faktencheck", PLUGIN / "tests/faktencheck")
    docs = ROOT / "docs/newsdesk"
    copy_tree(repo / "docs", docs, lambda rel: rel.name.startswith("entscheidungen"))
    languages(old / "languages")

    phpcbf = PLUGIN / "vendor/bin/phpcbf"
    if phpcbf.is_file():
        # Endet mit 1, wenn etwas angeglichen wurde.
        subprocess.run([str(phpcbf), "--parallel=4", "-q", "src/Newsdesk"], cwd=PLUGIN, stdout=subprocess.DEVNULL)
    else:
        print("vendor/ fehlt: Ausrichtung nicht angeglichen (composer install, dann erneut)")


if __name__ == "__main__":
    main()
