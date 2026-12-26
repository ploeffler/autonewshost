#!/usr/bin/env python3
"""Zero-cost RSS -> narrated static-image video -> podcast-style video RSS."""
import datetime as dt
import email.utils
import html
import json
import re
import subprocess
import shutil
import tempfile
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path
from zoneinfo import ZoneInfo

try:
    from scripts import media_rights
except ModuleNotFoundError:  # run from the scripts folder
    import media_rights

ROOT = Path(__file__).resolve().parents[1]
DOCS = ROOT / "docs"
CONFIG = json.loads((ROOT / "config.json").read_text(encoding="utf-8"))
BASE = "https://ploeffler.github.io/autonewshost/"
UA = "PersonalNewsHost/0.4-scenes (RSS news reader)"
ATOM = "{http://www.w3.org/2005/Atom}"

GERMAN_MONTHS = ("Jänner", "Februar", "März", "April", "Mai", "Juni", "Juli", "August", "September", "Oktober", "November", "Dezember")
GERMAN_ORDINALS = ("", "ersten", "zweiten", "dritten", "vierten", "fünften", "sechsten", "siebten", "achten", "neunten", "zehnten", "elften", "zwölften", "dreizehnten", "vierzehnten", "fünfzehnten", "sechzehnten", "siebzehnten", "achtzehnten", "neunzehnten")

def german_number(n):
    """German spoken cardinal numbers, suitable for dates and clock times."""
    n = int(n)
    units = ("null", "eins", "zwei", "drei", "vier", "fünf", "sechs", "sieben", "acht", "neun", "zehn", "elf", "zwölf", "dreizehn", "vierzehn", "fünfzehn", "sechzehn", "siebzehn", "achtzehn", "neunzehn")
    if n < 20:
        return units[n]
    if n < 100:
        tens = ("", "", "zwanzig", "dreißig", "vierzig", "fünfzig", "sechzig", "siebzig", "achtzig", "neunzig")
        return tens[n // 10] if n % 10 == 0 else ("ein" if n % 10 == 1 else units[n % 10]) + "und" + tens[n // 10]
    if n < 1000:
        return ("ein" if n // 100 == 1 else units[n // 100]) + "hundert" + (german_number(n % 100) if n % 100 else "")
    if n < 10000:
        return ("ein" if n // 1000 == 1 else german_number(n // 1000)) + "tausend" + (german_number(n % 1000) if n % 1000 else "")
    raise ValueError("Number outside supported spoken date range")

def spoken_timestamp(local):
    """Write the German date and time as words for offline speech synthesis."""
    day = local.day
    ordinal = GERMAN_ORDINALS[day] if day < 20 else german_number(day) + "sten"
    # 20th and 30th are irregular: zwanzigsten, dreißigsten.
    if day in (20, 30):
        ordinal = german_number(day) + "sten"
    elif day > 20:
        ordinal = german_number(day) + "sten"
    hours = german_number(local.hour)
    if local.minute == 0:
        clock = hours + " Uhr"
    else:
        clock = hours + " Uhr " + german_number(local.minute)
    return f"Heute ist der {ordinal[:-1]} {GERMAN_MONTHS[local.month - 1]}. Es ist {clock}."

def intro_headline_slots(titles, duration):
    """Show each bulletin headline once, covering only the measured intro."""
    if not titles or duration <= 0:
        return []
    count = len(titles)
    return [(title, duration * idx / count, duration * (idx + 1) / count)
            for idx, title in enumerate(titles)]


def clean(s):
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", s or ""))).strip()

def fetch(url):
    if not url.startswith(("https://", "http://")):
        raise ValueError("Only HTTP(S) RSS URLs allowed")
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=12) as resp:
        return resp.read(1_500_000)

MEDIA_NS = "{http://search.yahoo.com/mrss/}"

def media_candidates(node):
    """Return image/video URLs explicitly attached to a feed entry."""
    found = []
    def add(url, kind):
        if url:
            found.append((url, kind))
    for tag in ("enclosure", MEDIA_NS + "content", MEDIA_NS + "thumbnail"):
        for el in node.findall(tag):
            url = el.get("url", "")
            mime = el.get("type", "").lower()
            medium = el.get("medium", "").lower()
            kind = "video" if mime.startswith("video/") or medium == "video" else "image" if mime.startswith("image/") or medium == "image" or tag.endswith("thumbnail") else None
            if kind:
                add(url, kind)
    raw = node.findtext("description") or node.findtext(ATOM + "content") or node.findtext(ATOM + "summary") or ""
    for tag, kind in (("img", "image"), ("video", "video"), ("source", "video")):
        for match in re.finditer(r"<" + tag + r"\b[^>]*?\bsrc\s*=\s*['\"]([^'\"]+)", raw, re.I):
            add(html.unescape(match.group(1)), kind)
    return found

def download_media(candidates, mode, directory, index, max_bytes):
    """Download only directly linked, small media files; reject non-media responses."""
    from urllib.parse import urlparse
    if mode == "off":
        return None
    allowed = {"image"} if mode == "images" else {"image", "video"}
    for url, kind in candidates:
        if kind not in allowed:
            continue
        parsed = urlparse(url)
        if parsed.scheme not in ("https", "http") or not parsed.hostname:
            continue
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "image/*,video/*"})
            with urllib.request.urlopen(req, timeout=12) as response:
                mime = response.headers.get_content_type()
                if not mime.startswith(kind + "/"):
                    continue
                if int(response.headers.get("Content-Length", "0")) > max_bytes:
                    continue
                path = directory / f"rss_media_{index}.{ 'mp4' if kind == 'video' else 'img' }"
                with path.open("wb") as output:
                    size = 0
                    while True:
                        chunk = response.read(65536)
                        if not chunk:
                            break
                        size += len(chunk)
                        if size > max_bytes:
                            raise ValueError("RSS media too large")
                        output.write(chunk)
            subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=width,height", "-of", "csv=p=0", str(path)], check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=12)
            return (path, kind, url)
        except Exception as exc:
            print(f"RSS media skipped: {type(exc).__name__}: {exc}")
    return None

def spoken_prose(text):
    """Remove article markup and media targets before editing or synthesis.

    Balanced delimiters handle image URLs containing parentheses without
    truncating the following prose. Link labels are retained; image credits,
    reference definitions and code blocks are not narration.
    """
    text = html.unescape(text or "")
    text = re.sub(r"(?ms)^\s*(`{3,}|~{3,})[^\n]*\n.*?^\s*\1\s*$", " ", text)
    text = re.sub(r"(?is)<(script|style)\b[^>]*>.*?</\1\s*>", " ", text)
    references = set()
    def definition(match):
        references.add(" ".join(match.group(1).casefold().split()))
        return ""
    text = re.sub(r"(?m)^ {0,3}\[([^\]\n]+)\]:[^\n]*(?:\n[ \t]+[^\n]+)*", definition, text)

    def closing(value, start, left, right):
        depth = 1
        i = start + 1
        while i < len(value):
            if value[i] == "\\":
                i += 2
                continue
            if value[i] == left:
                depth += 1
            elif value[i] == right:
                depth -= 1
                if depth == 0:
                    return i
            i += 1
        return None

    def inline(value):
        result = []
        i = 0
        while i < len(value):
            if value[i] == "\\" and i + 1 < len(value):
                result.append(value[i + 1])
                i += 2
                continue
            image = value.startswith("![", i)
            opening = i + 1 if image else i
            if value[opening:opening + 1] == "[":
                end = closing(value, opening, "[", "]")
                if end is not None:
                    label = value[opening + 1:end]
                    target_end = None
                    following = end + 1
                    if value[following:following + 1] == "(":
                        target_end = closing(value, following, "(", ")")
                    elif value[following:following + 1] == "[":
                        ref_end = closing(value, following, "[", "]")
                        if ref_end is not None:
                            target_end = ref_end
                    elif " ".join(label.casefold().split()) in references:
                        target_end = end
                    if target_end is not None:
                        result.append(" " if image else inline(label))
                        i = target_end + 1
                        continue
            result.append(value[i])
            i += 1
        return "".join(result)

    text = inline(text)
    text = re.sub(r"(?m)^\s{0,3}(?:#{1,6}\s+|>\s*|[-+*]\s+)", "", text)
    for marker in ("**", "__", "~~", "*", "_", "`"):
        escaped = re.escape(marker)
        text = re.sub(escaped + r"(?=\S)(.+?)(?<=\S)" + escaped, r"\1", text)
    # Publisher photo credits such as "(Bild: APA)" are not narration.
    # Reuse balanced delimiters so nested credit parentheses disappear too.
    parts = []
    start = 0
    for match in re.finditer(r"\(\s*Bild\b", text, flags=re.IGNORECASE):
        if match.start() < start:
            continue
        end = closing(text, match.start(), "(", ")")
        if end is not None:
            parts.extend((text[start:match.start()], " "))
            start = end + 1
    text = "".join(parts) + text[start:]
    # Bare/autolink targets are not useful spoken article content either.
    text = re.sub(r"<?https?://[^\s<>]+>?", " ", text)
    return clean(text)


def extract_article_text(url):
    """Extract selected article locally via rdrr CLI, falling back to RSS on failure."""
    from urllib.parse import urlparse
    parsed = urlparse(url or "")
    if parsed.scheme != "https" or not parsed.hostname or parsed.username or parsed.password:
        return None
    try:
        proc = subprocess.run(
            ["rdrr", url, "--format", "json", "--no-history", "--strict"],
            capture_output=True, text=True, timeout=25, check=True,
        )
        data = json.loads(proc.stdout)
        if data.get("extractionEmpty"):
            return None
        body = data.get("content", "")
        # Keep prose; do not read markup, link targets or embedded code aloud.
        body = spoken_prose(body)
        if len(body) < 160:
            return None
        return body[:12000]
    except (OSError, subprocess.SubprocessError, ValueError, json.JSONDecodeError) as exc:
        print(f"rdrr article extraction unavailable for {parsed.hostname}: {type(exc).__name__}: {exc}")
        return None


def article_image_candidates(url):
    """Read publisher's article image metadata without paid services."""
    from html.parser import HTMLParser
    from urllib.parse import urljoin, urlparse

    class ArticleImages(HTMLParser):
        def __init__(self):
            super().__init__()
            self.images = []
        def handle_starttag(self, tag, attrs):
            if tag.lower() != "meta":
                return
            values = dict((k.lower(), v or "") for k, v in attrs)
            key = (values.get("property") or values.get("name") or "").lower()
            if key in ("og:image", "og:image:url", "twitter:image", "twitter:image:src"):
                candidate = urljoin(url, html.unescape(values.get("content", "")))
                if urlparse(candidate).scheme in ("https", "http"):
                    self.images.append((candidate, "image"))

    try:
        req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "text/html"})
        with urllib.request.urlopen(req, timeout=8) as response:
            if "html" not in response.headers.get_content_type():
                return []
            body = response.read(500_000).decode("utf-8", errors="replace")
        parser = ArticleImages()
        parser.feed(body)
        return list(dict.fromkeys(parser.images))
    except Exception as exc:
        print(f"Article image metadata unavailable: {type(exc).__name__}: {exc}")
        return []


def improve_news_image(path, settings):
    """Conservative Pillow upscaling (max 2x) with light contrast/sharpening.

    The former FSRCNN/OpenCV mode was removed (Nov. 2026, main PR #207); "ai"
    in older configs is treated like "balanced"."""
    from PIL import Image, ImageEnhance, ImageOps
    mode = settings.get("enhancement", "balanced")
    if mode == "off":
        return path, "original"
    try:
        with Image.open(path) as src:
            image = ImageOps.exif_transpose(src).convert("RGB")
            width, height = image.size
            if width < 64 or height < 64:
                return path, "original"
            factor = min(2.0, 1100 / min(width, height))
            if factor > 1.05:
                image = image.resize((round(width * factor), round(height * factor)),
                                     Image.Resampling.LANCZOS)
            image = ImageEnhance.Contrast(image).enhance(1.045)
            image = ImageEnhance.Sharpness(image).enhance(1.12)
            output = path.with_name(path.stem + "_enhanced.png")
            image.save(output, optimize=True)
            return output, "conservative"
    except Exception as exc:
        print(f"Image enhancement skipped: {type(exc).__name__}: {exc}")
        return path, "original"


def search_commons_image(title):
    """Find a conservatively matched, public-domain/CC0 illustrative photo."""
    from urllib.parse import urlencode
    words = re.findall(r"[^\W_]{4,}", title, flags=re.UNICODE)
    stop = {"diese", "einer", "einem", "einen", "wegen", "heute", "nach", "über", "gegen", "mehr", "beim", "durch", "sowie", "neuen", "neuer", "nicht", "wird", "sind"}
    terms = [w for w in words if w.casefold() not in stop][:5]
    if len(terms) < 2:
        return None
    params = {
        "action": "query", "format": "json", "generator": "search",
        "gsrsearch": " ".join(terms), "gsrnamespace": "6", "gsrlimit": "8",
        "prop": "imageinfo", "iiprop": "url|extmetadata|mime",
        "iiurlwidth": "1280"
    }
    api = "https://commons.wikimedia.org/w/api.php?" + urlencode(params)
    try:
        req = urllib.request.Request(api, headers={"User-Agent": UA + " (free-image fallback)"})
        with urllib.request.urlopen(req, timeout=10) as response:
            result = json.loads(response.read(350_000))
        pages = result.get("query", {}).get("pages", {})
        for page in pages.values():
            filename = page.get("title", "").casefold()
            matched = sum(1 for word in terms if word.casefold() in filename)
            if matched < 2:
                continue
            info = (page.get("imageinfo") or [{}])[0]
            license_name = info.get("extmetadata", {}).get("LicenseShortName", {}).get("value", "").lower()
            if not (license_name == "cc0" or "public domain" in license_name or license_name.startswith("pd-")):
                continue
            if not info.get("mime", "").startswith("image/"):
                continue
            image_url = info.get("thumburl") or info.get("url")
            if image_url and image_url.startswith("https://"):
                meta = info.get("extmetadata", {})
                return (image_url, page.get("title", ""), info.get("descriptionurl", ""),
                        meta.get("LicenseShortName", {}).get("value", ""), meta.get("Artist", {}).get("value", ""))
    except Exception as exc:
        print(f"Commons image search unavailable: {exc}")
    return None

FEED_DATES = {}

def feed_timestamp(node):
    """Parse RSS 2, RDF Dublin Core and Atom dates as UTC timestamps."""
    from datetime import timezone
    dc = "{http://purl.org/dc/elements/1.1/}"
    candidates = [node.findtext(tag) for tag in
                  ("pubDate", dc + "date", ATOM + "published", ATOM + "updated")]
    for value in candidates:
        if not value:
            continue
        try:
            parsed = email.utils.parsedate_to_datetime(value)
            if parsed is None:
                raise ValueError("Unrecognized RSS date")
        except (ValueError, TypeError):
            try:
                parsed = dt.datetime.fromisoformat(value.replace("Z", "+00:00"))
            except ValueError:
                continue
        if parsed.tzinfo is None:
            parsed = parsed.replace(tzinfo=timezone.utc)
        return parsed.timestamp()
    return 0.0

def select_balanced_groups(groups, limit):
    """Prioritize fresh stories and independent publishers without feed-order bias."""
    from urllib.parse import urlparse
    def publisher(entry):
        return (urlparse(entry[2]).hostname or "").removeprefix("www.")
    def newest(group):
        return max(FEED_DATES.get(entry[2], 0.0) for entry in group)
    try:
        from .news_policy import source_weight
    except ImportError:
        from news_policy import source_weight
    ranked = sorted(groups, key=lambda group: (max(source_weight(entry, CONFIG) for entry in group), newest(group)), reverse=True)
    selected, represented = [], set()
    # First pass: one story per previously unrepresented publisher.
    for group in ranked:
        domains = {publisher(entry) for entry in group}
        if domains - represented:
            selected.append(group)
            represented.update(domains)
            if len(selected) >= limit:
                return selected
    # Second pass: fill remaining slots with the newest topics.
    for group in ranked:
        if group not in selected:
            selected.append(group)
            if len(selected) >= limit:
                break
    return selected


def items_from_feed(url):
    try:
        from scripts.feed_resilience import load_feed
    except ModuleNotFoundError:
        from feed_resilience import load_feed
    # Retries transient errors and falls back to the last valid copy (T071).
    root = load_feed(url, lambda: fetch(url), ET.fromstring, CONFIG, ROOT)
    result = []
    for node in root.findall(".//item")[:15]:
        title = clean(node.findtext("title"))
        desc = clean(node.findtext("description"))
        link = clean(node.findtext("link"))
        if title:
            FEED_DATES[link] = feed_timestamp(node)
            result.append((title, desc, link, media_candidates(node)))
    # ORF publishes RSS 1.0 (RDF), where items are in an XML namespace.
    if not result:
        rss1 = "{http://purl.org/rss/1.0/}"
        for node in root.findall(".//" + rss1 + "item")[:15]:
            title = clean(node.findtext(rss1 + "title"))
            desc = clean(node.findtext(rss1 + "description"))
            link = clean(node.findtext(rss1 + "link"))
            if title:
                FEED_DATES[link] = feed_timestamp(node)
            result.append((title, desc, link, media_candidates(node)))
    if not result:
        for node in root.findall(".//" + ATOM + "entry")[:15]:
            title = clean(node.findtext(ATOM + "title"))
            summary = clean(node.findtext(ATOM + "summary") or node.findtext(ATOM + "content"))
            link_node = node.find(ATOM + "link")
            link = link_node.get("href", "") if link_node is not None else ""
            if title:
                FEED_DATES[link] = feed_timestamp(node)
                result.append((title, summary, link, media_candidates(node)))
    return result

def run(args):
    subprocess.run(args, check=True, stdout=subprocess.DEVNULL, timeout=480)

def render_stage(seconds, titles, boundaries):
    """Name the scene at FFmpeg's current output timestamp, not input loading."""
    if seconds < boundaries[2]:
        return 'Intro'
    for index, title in enumerate(titles):
        if seconds < boundaries[index + 3]:
            return f'Beitrag {index + 1}/{len(titles)}: {" ".join(title.split())}'
    return 'Outro'


def render_time(progress):
    """Read the latest complete FFmpeg progress timestamp (in microseconds)."""
    try:
        lines = progress.read_text(encoding='utf-8').splitlines()
    except OSError:
        return None
    for line in reversed(lines):
        if line.startswith('out_time_us='):
            try:
                return max(0, int(line.split('=', 1)[1]) / 1_000_000)
            except ValueError:
                continue
    return None


def run_render(args, titles, boundaries):
    """Keep existing timeout/error handling while reporting live render scenes."""
    import threading
    import time
    duration = boundaries[-1]
    with tempfile.TemporaryDirectory() as tmp:
        progress = Path(tmp) / 'ffmpeg-progress.txt'
        stopped = threading.Event()
        last_stage = None
        last_log = 0.0
        position = 0.0

        def report():
            nonlocal last_stage, last_log, position
            current = render_time(progress)
            if current is not None:
                position = max(position, min(current, duration))
            stage = render_stage(position, titles, boundaries)
            now = time.monotonic()
            if stage != last_stage or now - last_log >= 15:
                print(f'[Render] {stage} | Videozeit {position:.1f}/{duration:.1f} s', flush=True)
                last_stage, last_log = stage, now

        def monitor():
            while not stopped.wait(1):
                report()

        report()
        watcher = threading.Thread(target=monitor, name='render-progress', daemon=True)
        watcher.start()
        try:
            run([args[0], '-progress', str(progress), '-stats_period', '1', '-nostats', *args[1:]])
        finally:
            stopped.set()
            watcher.join()
            report()
        print('[Render] Rendering abgeschlossen.', flush=True)


def adjust_voice_pitch(wav, profile=None):
    """Lower or raise voice pitch with FFmpeg while preserving speech duration."""
    import math
    import wave
    semitones = float((profile or {}).get("voice_pitch_semitones", CONFIG.get("voice_pitch_semitones", 0)))
    if not math.isfinite(semitones) or not -6 <= semitones <= 6:
        raise ValueError("voice_pitch_semitones must be between -6 and 6")
    if abs(semitones) < 0.01:
        return
    with wave.open(str(wav), "rb") as audio:
        rate = audio.getframerate()
    factor = 2 ** (semitones / 12)
    target = Path(wav).with_name(Path(wav).stem + "-pitch.wav")
    try:
        subprocess.run([
            "ffmpeg", "-y", "-loglevel", "error", "-i", str(wav),
            "-af", f"asetrate={rate}*{factor:.8f},aresample={rate},atempo={1/factor:.8f}",
            "-ar", str(rate), "-c:a", "pcm_s16le", str(target)
        ], check=True)
        target.replace(wav)
        print(f"Voice pitch adjusted: {semitones:+.1f} semitones (tempo preserved)")
    finally:
        target.unlink(missing_ok=True)

DEFAULT_PIPER_MODEL = "de_DE-thorsten-high"


def piper_model(profile=None):
    """Configured Piper voice (``models/<name>.onnx``); missing voices fall back to the default."""
    import re
    name = (profile or {}).get("voice_model") or CONFIG.get("presenter_settings", {}).get("voice_model") or DEFAULT_PIPER_MODEL
    if not re.fullmatch(r"[A-Za-z]{2}_[A-Za-z]{2}-[A-Za-z0-9_]+-(x_low|low|medium|high)", str(name)):
        print("voice_model is not a Piper voice name; using " + DEFAULT_PIPER_MODEL)
        name = DEFAULT_PIPER_MODEL
    model = ROOT / "models" / f"{name}.onnx"
    if name != DEFAULT_PIPER_MODEL and not model.is_file():
        print(f"Piper voice {name} not installed; using {DEFAULT_PIPER_MODEL}")
        name, model = DEFAULT_PIPER_MODEL, ROOT / "models" / f"{DEFAULT_PIPER_MODEL}.onnx"
    return name, model


def segment_voice(index, count):
    """Voice profile for spoken part ``index``: stories alternate when a co-host is configured."""
    profiles = CONFIG.get("voice_profiles") or []
    if len(profiles) < 2 or index < 2 or index >= count - 1:
        return None
    return profiles[(index - 2) % len(profiles)]


def synthesize(script, wav, profile=None):
    """Use local Piper neural TTS if available; retain eSpeak as safe fallback."""
    import os
    profile = profile or {}
    name, model = piper_model(profile)
    engine = CONFIG.get("tts_engine", "piper")
    if engine not in ("piper", "espeak"):
        raise ValueError("Unsupported tts_engine")
    if engine == "piper" and model.is_file():
        try:
            subprocess.run(
                ["piper", "--model", str(model), "--length_scale", str(profile.get("piper_length_scale", CONFIG.get("piper_length_scale", 1.13))), "--sentence_silence", "0.38", "--output_file", str(wav)],
                input=script, text=True, check=True, timeout=180,
                stdout=subprocess.DEVNULL
            )
            if wav.is_file() and wav.stat().st_size > 44:
                print(f"Speech engine: Piper ({name})")
                adjust_voice_pitch(wav, profile)
                return
        except (OSError, subprocess.SubprocessError) as exc:
            print(f"Piper failed; falling back to eSpeak-NG: {exc}")
    run(["espeak-ng", "-v", profile.get("voice", CONFIG.get("voice", "de")), "-s", "145", "-w", str(wav), script])
    print("Speech engine: eSpeak-NG fallback")
    adjust_voice_pitch(wav, profile)

def referenced_sources(text):
    """Find explicitly attributed third-party sources in RSS text.

    Detection is deliberately conservative: it reports mentions, not
    independent verification or confirmation of the underlying claims.
    """
    text = clean(text)
    patterns = (
        r"\\b(?:laut|nach Angaben von|nach Angaben des|nach Angaben der|wie|berichtet|meldet|meldete)\\s+"
        r"(?:der\\s+|des\\s+|dem\\s+|die\\s+|das\\s+)?"
        r"([A-ZÄÖÜ][\\wÄÖÜäöüß&.-]*(?:\\s+[A-ZÄÖÜ][\\wÄÖÜäöüß&.-]*){0,3})",
        r"\\b(?:gegenüber|unter Berufung auf)\\s+"
        r"([A-ZÄÖÜ][\\wÄÖÜäöüß&.-]*(?:\\s+[A-ZÄÖÜ][\\wÄÖÜäöüß&.-]*){0,3})",
    )
    stop = {"Die", "Der", "Das", "Dem", "Den", "Einem", "Einer", "Angaben",
            "Heute", "Gestern", "Montag", "Dienstag", "Mittwoch",
            "Donnerstag", "Freitag", "Samstag", "Sonntag"}
    found = []
    for pattern in patterns:
        for match in re.finditer(pattern, text):
            candidate = match.group(1).strip(" ,.;:")
            if candidate.split()[0] in stop or len(candidate) < 3:
                continue
            if candidate not in found:
                found.append(candidate)
    return found[:8]


def crosscheck_headline(title, original_url, max_results=2):
    """Look for independently published coverage using free Google News RSS.

    This is corroboration of the *topic/headline*, not verification of every
    claim. Publisher domains must differ from the original and each other.
    Fail closed on unavailable search services.
    """
    from urllib.parse import urlencode, urlparse
    from difflib import SequenceMatcher
    stop = {"und", "oder", "eine", "einer", "eines", "einem", "einen",
            "über", "nach", "beim", "sich", "dass", "wird", "sind",
            "auch", "mehr", "gegen", "wegen", "durch", "heute", "neue"}
    def terms(value):
        return {w.casefold() for w in re.findall(r"[^\W_]{4,}", value, re.UNICODE)
                if w.casefold() not in stop}
    original_terms = terms(title)
    result = {"status": "unavailable", "matches": [], "scope": "headline/topic",
              "claim_verified": False}
    if len(original_terms) < 2:
        result["status"] = "insufficient_terms"
        return result
    query = " ".join(list(dict.fromkeys(re.findall(r"[^\W_]{4,}", title, re.UNICODE)))[:7])
    url = "https://news.google.com/rss/search?" + urlencode(
        {"q": query, "hl": "de", "gl": "AT", "ceid": "AT:de"})
    original_host = (urlparse(original_url).hostname or "").removeprefix("www.")
    seen = {original_host}
    try:
        root = ET.fromstring(fetch(url))
        for item in root.findall(".//item")[:20]:
            candidate_title = clean(item.findtext("title"))
            publisher = item.find("source")
            publisher_name = clean(publisher.text) if publisher is not None else ""
            publisher_url = publisher.get("url", "") if publisher is not None else ""
            publisher_host = (urlparse(publisher_url).hostname or "").removeprefix("www.")
            candidate_url = clean(item.findtext("link"))
            candidate_terms = terms(candidate_title)
            overlap = len(original_terms & candidate_terms) / max(1, min(len(original_terms), len(candidate_terms)))
            similarity = SequenceMatcher(None, title.casefold(), candidate_title.casefold()).ratio()
            if not publisher_host or publisher_host in seen or (overlap < 0.5 and similarity < 0.55):
                continue
            seen.add(publisher_host)
            result["matches"].append({
                "publisher": publisher_name or publisher_host,
                "publisher_domain": publisher_host,
                "headline": candidate_title,
                "url": candidate_url,
                "overlap": round(overlap, 2)
            })
            if len(result["matches"]) >= max_results:
                break
        result["status"] = "other_coverage_found" if result["matches"] else "no_matching_coverage"
    except Exception as exc:
        result["error"] = type(exc).__name__
        print(f"Cross-check unavailable: {type(exc).__name__}: {exc}")
    return result


def edit_news(title, description, style, max_sentences, limit):
    """Offline, conservative editorial formatting without inventing facts."""
    title = spoken_prose(title)
    description = spoken_prose(description)
    # Police releases prefix the prose with political district | locality.
    description = re.sub(
        r"^([^|.!?]+?)\s*\|\s*([^|.!?]+?)\.\s*[–—-]\s*",
        lambda match: f"{match[2].strip()} im Bezirk {match[1].strip()}: ",
        description,
    )
    if style == "original":
        clipped = description[:limit].rsplit(" ", 1)[0] if len(description) > limit else description
        return title.rstrip(".!?") + ".\n" + clipped
    if style not in ("classic", "brief"):
        raise ValueError("Unknown editorial style")
    # Only complete sentences; never invent context or paraphrase factual claims.
    # An ordinal day followed by a month belongs to the same sentence.
    months = "|".join((*GERMAN_MONTHS, "Januar", "Februar"))
    protected = re.sub(r"\b(\d{1,2})\.\s+(?=(?:" + months + r")\b)",
                       lambda match: match[1] + "\u2024 ", description)
    protected = re.sub(r"\b(Dr|Prof|bzw|ca|Nr|Mio|Mrd|Tsd|St|Hl|Abs|Str|inkl|ggf|evtl|vgl)\.",
                       lambda match: match[1] + "\u2024", protected)
    # A German sentence never starts with a lowercase word ("Leo XIV. hat").
    sentences = [part.replace("\u2024", ".")
                 for part in re.split(r"(?<=[.!?])\s+(?![a-zäöüß])", protected)]
    sentences = [x.strip() for x in sentences if x.strip() and x.strip()[-1] in ".!?"]
    sentences = [x for x in sentences if x.casefold().rstrip(".!?") != title.casefold().rstrip(".!?")]
    count = 1 if style == "brief" else max_sentences
    selected = sentences[:count]
    return title.rstrip(".!?") + "." + ("\n" + " ".join(selected) if selected else "")

def group_news_items(items, enabled=True):
    """Group event duplicates deterministically, retaining each original source URL.

    Complete-link matching prevents unrelated events joining via a broad bridge.
    The editorial path owns the shared conservative headline/location matcher.
    Disabled clustering preserves the legacy input order and individual entries.
    """
    items = list(items)
    if not enabled:
        return items, [[item] for item in items]
    try:
        from .editorial_pipeline import same_event
    except ImportError:
        from editorial_pipeline import same_event

    def article(entry):
        return {'title': entry[0], 'text': entry[1]}

    groups = []
    seen = set()
    for item in sorted(items, key=lambda x: (-FEED_DATES.get(x[2], 0), x[2], x[0], x[1])):
        # The same URL read from several feeds is one source, not corroboration.
        if item[2] and item[2] in seen:
            continue
        if item[2]:
            seen.add(item[2])
        match = next((group for group in groups if all(
            same_event(article(item), article(other)) for other in group)), None)
        if match is None:
            groups.append([item])
        else:
            match.append(item)
    return [group[0] for group in groups], groups


def card_credit(group, limit=48):
    """All publishers of an event group for the on-screen credit, shortened to fit the card."""
    from urllib.parse import urlparse
    hosts = list(dict.fromkeys((urlparse(entry[2]).hostname or "").removeprefix("www.")
                               for entry in group if entry[2]))
    hosts = [host for host in hosts if host] or ["Quelle im Web"]
    shown = []
    for host in hosts:
        if shown and len(", ".join(shown + [host])) > limit:
            break
        shown.append(host)
    rest = len(hosts) - len(shown)
    return ", ".join(shown)[:75] + (f" +{rest}" if rest else "")


def news_section(entry, feed_url, settings):
    """Prefer explicit feed assignments, then bounded headline keywords."""
    sections = settings.get("sections", [])
    valid = {section["id"] for section in sections}
    assigned = settings.get("feed_sections", {}).get(feed_url)
    if assigned in valid:
        return assigned
    title = entry[0].casefold()
    for section in sections:
        if any(re.search(r"(?<!\w)" + re.escape(word.casefold()) + r"(?!\w)", title)
               for word in section.get("keywords", []) if word):
            return section["id"]
    return settings.get("default", "general") if settings.get("default", "general") in valid else "general"


def prepare_sections(groups, feeds, settings):
    """Annotate selected stories; optionally order them by configured section."""
    planned = [(group, news_section(group[0], feeds.get((group[0][0], group[0][2]), ""), settings))
               for group in groups]
    if settings.get("enabled", False):
        order = {section["id"]: index for index, section in enumerate(settings.get("sections", []))}
        planned.sort(key=lambda item: order.get(item[1], len(order)))
    return planned


SPOKEN_SOURCE_LINE = re.compile(
    r"^(Quellen?:|Über dieses Ereignis berichten auch:|Im RSS-Beitrag werden als weitere Quellen genannt:"
    r"|Auch .+ berichten über das Thema\.)")


def spoken_text(text):
    """Text for speech and subtitles: source credits are shown on screen, not read aloud."""
    lines = [line for line in str(text).replace("\\n", "\n").split("\n")
             if not SPOKEN_SOURCE_LINE.match(line.strip())]
    return "\n".join(lines).strip()


def subtitle_timestamp(milliseconds, separator="."):
    hours, remainder = divmod(milliseconds, 3600000)
    minutes, remainder = divmod(remainder, 60000)
    seconds, millis = divmod(remainder, 1000)
    return f"{hours:02d}:{minutes:02d}:{seconds:02d}{separator}{millis:03d}"


def parallel_map(function, values, stage):
    """Bound concurrent work while returning results in bulletin order.

    Workers own their outputs; only the caller assembles shared metadata.
    A failed task aborts the stage, so incomplete audio cannot be assembled.
    """
    from concurrent.futures import ThreadPoolExecutor
    values = list(values)
    workers = max(1, min(4, int(CONFIG.get("production", {}).get("parallel_workers", 2))))
    workers = min(workers, len(values))
    if not values:
        return []
    print(f"[Production] {stage}: {len(values)} tasks, {workers} workers", flush=True)
    if workers == 1:
        return [function(value) for value in values]
    with ThreadPoolExecutor(max_workers=workers, thread_name_prefix="bulletin") as pool:
        futures = [pool.submit(function, value) for value in values]
        try:
            return [future.result() for future in futures]
        except BaseException:
            for future in futures:
                future.cancel()
            raise


def append_silence(output, seconds, channels, sample_width, sample_rate):
    """Append PCM silence and return its exact duration in seconds."""
    frames = round(seconds * sample_rate)
    sample = b"\x80" if sample_width == 1 else b"\x00" * sample_width
    output.writeframesraw(sample * channels * frames)
    return frames / sample_rate


def write_subtitles(parts, boundaries, directory, speech_durations=None, segment_audio=None):
    """Use measured speech boundaries; align cues inside each segment to its audio.

    No speech recognition is needed. Text is the exact input to synthesis.
    With ``segment_audio`` (one WAV per part) sentence boundaries are located
    from the pauses in the speech (scripts/subtitle_alignment.py); without it,
    or if alignment fails, timing is proportional to character counts.
    """
    import textwrap
    try:
        from scripts.subtitle_alignment import aligned_cues
    except ModuleNotFoundError:
        from subtitle_alignment import aligned_cues
    if len(boundaries) != len(parts) + 1:
        raise ValueError("Subtitle text and speech boundaries must match")
    cues = []
    for index, part in enumerate(parts):
        start = round(boundaries[index] * 1000)
        end = round((boundaries[index] + speech_durations[index]) * 1000) if speech_durations is not None else round(boundaries[index + 1] * 1000)
        if end <= start:
            continue
        if segment_audio is not None:
            try:
                aligned = aligned_cues(part, segment_audio[index], boundaries[index], end / 1000)
            except (OSError, EOFError, ValueError) as exc:
                print(f"Subtitle alignment unavailable ({type(exc).__name__}); using proportional timing")
                aligned = []
            if aligned:
                cues.extend(aligned)
                continue
        lines = textwrap.wrap(" ".join(part.split()), width=42,
                              break_long_words=False, break_on_hyphens=False)
        chunks = ["\n".join(lines[i:i + 2]) for i in range(0, len(lines), 2)]
        total = sum(len(chunk) for chunk in chunks)
        consumed = 0
        for chunk in chunks:
            cue_start = start + round((end - start) * consumed / total)
            consumed += len(chunk)
            cue_end = start + round((end - start) * consumed / total)
            if cue_end > cue_start:
                cues.append((cue_start, cue_end, chunk))
    vtt, srt = ["WEBVTT\n\n"], []
    for index, (start, end, text) in enumerate(cues, 1):
        # WebVTT cue text parses markup; escape publisher text literally.
        vtt.append(f"{subtitle_timestamp(start)} --> {subtitle_timestamp(end)}\n{html.escape(text)}\n\n")
        srt.append(f"{index}\n{subtitle_timestamp(start, ',')} --> {subtitle_timestamp(end, ',')}\n{html.escape(text)}\n\n")
    (directory / "subtitles.de.vtt").write_text("".join(vtt), encoding="utf-8")
    (directory / "subtitles.de.srt").write_text("".join(srt), encoding="utf-8")


def _generate():
    try:
        from .validate_config import validate_config
    except ImportError:
        from validate_config import validate_config
    validate_config(CONFIG)
    try:
        from .news_policy import allowed, category
    except ImportError:
        from news_policy import allowed, category
    if 'shows' in CONFIG:
        raise ValueError('Use scripts/produce_show.py --show ID for explicit show configurations')
    DOCS.mkdir(exist_ok=True)
    pipeline_enabled = CONFIG.get("editorial", {}).get("pipeline", {}).get("enabled", True)
    prepared_by_group = {}
    if pipeline_enabled:
        try:
            from scripts.editorial_pipeline import production_plan, verify
        except ModuleNotFoundError:
            from editorial_pipeline import production_plan, verify
        pipeline = CONFIG.get("editorial", {}).get("pipeline", {})
        if pipeline.get("method", "local_extractive_multi_source") != "local_extractive_multi_source":
            raise ValueError("Unsupported editorial pipeline method")
        report, ready = production_plan(
            DOCS / "news-store.json", dt.datetime.now(dt.timezone.utc).timestamp(),
            max_sentences=int(CONFIG.get("editorial", {}).get("max_sentences", 2)),
            limit=int(CONFIG.get("max_items", 5)),
            max_store_age_minutes=max(1, min(120, int(pipeline.get("max_store_age_minutes", 30)))),
            selection_config=CONFIG,
            prefer_multi_source=bool(pipeline.get("prefer_multi_source", True)))
        story_groups = []
        entry_feeds = {}
        for prepared in ready:
            members = [report["sources"][sid] for sid in prepared["member_ids"]]
            # Recheck the exact final wording before any voice is synthesized.
            final_check = verify(prepared["draft"], members, report["sources"])
            if final_check["status"] != "approved":
                prepared["verification"] = final_check
                prepared["selected"] = False
                report["production_error"] = "approval_invalidated_before_speech"
                (DOCS / "editorial-report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
                raise RuntimeError("Editorial approval invalidated before speech production")
            group = []
            for member in members:
                media = [(asset["url"], asset["kind"]) for asset in member.get("media", [])]
                entry = (member["title"], member.get("text", ""), member.get("url", ""), media)
                group.append(entry)
                entry_feeds[(entry[0], entry[2])] = next(iter(member.get("feed_urls", [])), "")
                FEED_DATES[entry[2]] = prepared["newest_at"]
            # Never remove a source from a preapproved draft while keeping its wording.
            # Reject the entire group if any member violates this show's selection policy.
            if not all(allowed(entry, entry_feeds[(entry[0], entry[2])], CONFIG) for entry in group):
                continue
            story_groups.append(group)
            prepared_by_group[id(group)] = prepared
    else:
        collected, seen = [], set()
        entry_feeds = {}
        for url in CONFIG["feeds"]:
            try:
                for entry in items_from_feed(url):
                    title, desc, link = entry[:3]
                    media = entry[3] if len(entry) > 3 else []
                    if not allowed((title, desc, link, media), url, CONFIG):
                        continue
                    key = link or (title.casefold(), desc)
                    if key not in seen:
                        seen.add(key)
                        collected.append((title, desc, link, media))
                        entry_feeds[(title, link)] = url
            except Exception as exc:
                print(f"Feed skipped ({type(exc).__name__}); source details withheld")
        if not collected:
            raise RuntimeError("No RSS entries available; previous published edition remains unchanged")
        clustering = CONFIG.get("editorial", {}).get("topic_clustering", {})
        representatives, all_groups = group_news_items(
            collected, enabled=clustering.get("enabled", True))
        max_items = max(1, min(int(CONFIG.get("max_items", 5)), 10))
        story_groups = select_balanced_groups(all_groups, max_items)
    if not story_groups:
        raise RuntimeError('No eligible news after show selection rules')
    section_settings = CONFIG.get("editorial", {}).get("broadcast_sections", {})
    section_plan = prepare_sections(story_groups, entry_feeds, section_settings)
    story_groups = [group for group, section in section_plan]
    section_ids = [section for group, section in section_plan]
    section_labels = {section["id"]: section["label"] for section in section_settings.get("sections", [])}
    selected = [group[0] for group in story_groups]
    try:
        from .configured_providers import analyze_entries
    except ImportError:
        from configured_providers import analyze_entries
    analyze_entries(CONFIG, selected, ROOT / 'state' / 'providers', DOCS / 'provider-analysis.json',
                    namespace='installation')
    now = dt.datetime.now(dt.timezone.utc)
    local_now = now.astimezone(ZoneInfo("Europe/Vienna"))
    timestamp = local_now.strftime("%d.%m.%Y um %H:%M Uhr")
    settings = CONFIG.get("presenter_settings", {})
    scenes = settings.get("scenes", {})
    moderator = str(settings.get("name") or "NewsHost")
    def expand_scene_text(value):
        return str(value).replace("{title}", str(CONFIG["title"])).replace("{moderator}", moderator)
    intro_text = expand_scene_text(scenes.get("intro_text") or "Willkommen bei {title}. Hier sind die Nachrichten.")
    outro_text = expand_scene_text(scenes.get("outro_text") or "Das waren die Schlagzeilen. Quellen und Links finden Sie auf unserer Webseite.")
    parts = [intro_text, spoken_timestamp(local_now)]
    limit = max(0, min(int(CONFIG.get("max_description_chars", 180)), 300))
    editorial = CONFIG.get("editorial", {})
    style = editorial.get("style", "classic")
    max_sentences = max(1, min(4, int(editorial.get("max_sentences", 2))))
    source_mentions = []
    crosschecks = []
    verification = editorial.get("crosscheck", {})
    verify_enabled = verification.get("enabled", True)
    max_results = max(1, min(3, int(verification.get("max_sources", 2))))

    def prepare_story(indexed_entry):
        story_idx, (title, desc, link, _) = indexed_entry
        related = story_groups[story_idx]
        mentions = referenced_sources(title + ". " + desc)
        source_mention = {"title": title, "article_url": link,
                                "mentioned_sources": mentions,
                                "checked_scope": "RSS title and description only",
                                "independently_verified": False}
        prepared = prepared_by_group.get(id(related))
        if pipeline_enabled:
            if prepared is None or prepared["verification"]["status"] != "approved":
                raise RuntimeError("Unapproved story cannot enter the broadcast")
            edited = prepared["draft"]["text"]
            checked = {"status": "source_support_approved", "matches": [],
                       "scope": "stored_source_support", "claim_verified": False,
                       "pipeline_group_id": prepared["id"], "verification": prepared["verification"]}
            print(f"Story {story_idx + 1}: stored, edited and source-checked group {prepared['id']}")
        else:
            checked = (crosscheck_headline(title, link, max_results)
                       if verify_enabled else {"status": "disabled", "matches": [],
                                               "scope": "headline/topic", "claim_verified": False})
            checked["original_title"] = title
            checked["original_url"] = link
            article_text = extract_article_text(link)
            source_text = article_text or desc
            print(f"Story {story_idx + 1}: {'rdrr full article' if article_text else 'RSS fallback'}")
            edited = edit_news(title, source_text, style, max_sentences, limit)
        if section_settings.get("enabled", False) and (story_idx == 0 or section_ids[story_idx] != section_ids[story_idx - 1]):
            edited = "Nun zum Bereich " + section_labels.get(section_ids[story_idx], "Allgemein") + ".\n" + edited
        if not pipeline_enabled:
            if len(related) > 1:
                from urllib.parse import urlparse
                publishers = sorted({(urlparse(x[2]).hostname or "Unbekannt").removeprefix("www.")
                                     for x in related})
                edited += "\n" + "Quellen zu diesem Ereignis: " + ", ".join(publishers) + "."
            if mentions:
                edited += "\n" + "Im RSS-Beitrag werden als weitere Quellen genannt: " + ", ".join(mentions) + "."
            if checked["matches"]:
                publishers = ", ".join(match["publisher"] for match in checked["matches"])
                edited += "\n" + "Auch " + publishers + " berichten über das Thema. Einzelne Aussagen wurden nicht unabhängig verifiziert."
            elif checked["status"] == "no_matching_coverage":
                edited += "\n" + "Bei der automatischen Gegenrecherche wurde keine ausreichend ähnliche Meldung einer anderen Quelle gefunden."
            elif checked["status"] == "unavailable":
                edited += "\n" + "Eine unabhängige Gegenrecherche war technisch nicht möglich."
        return edited, source_mention, checked

    for edited, source_mention, checked in parallel_map(prepare_story, enumerate(selected), "Articles and research"):
        parts.append(edited)
        source_mentions.append(source_mention)
        crosschecks.append(checked)
    (DOCS / "story-groups.json").write_text(
        json.dumps([{"headline": group[0][0], "category": category(group[0], entry_feeds.get((group[0][0], group[0][2]), ""), CONFIG), "section": section_ids[index],
            "pipeline_group_id": prepared_by_group.get(id(group), {}).get("id"),
            "editorial_text": prepared_by_group.get(id(group), {}).get("draft", {}).get("text"),
            "sources": [
            {"title": item[0], "url": item[2], "description": item[1]}
            for item in group]} for index, group in enumerate(story_groups)],
            ensure_ascii=False, indent=2), encoding="utf-8")
    (DOCS / "source-mentions.json").write_text(
        json.dumps(source_mentions, ensure_ascii=False, indent=2), encoding="utf-8"
    )
    (DOCS / "crosschecks.json").write_text(
        json.dumps(crosschecks, ensure_ascii=False, indent=2), encoding="utf-8"
    )
    parts.append(outro_text)
    script = "\n\n".join(parts)
    (DOCS / "transcript.txt").write_text(script + "\n", encoding="utf-8")
    # Sources stay in the transcript and on screen; speech and subtitles omit them.
    spoken_parts = [spoken_text(part) for part in parts]
    with tempfile.TemporaryDirectory() as tmp:
        # Render each spoken segment independently, then concatenate losslessly.
        # The measured WAV sample counts become authoritative scene boundaries.
        import wave
        wav = Path(tmp) / "speech.wav"
        segment_durations = []
        speech_durations = []
        sample_params = None
        def synthesize_segment(indexed_part):
            idx, part = indexed_part
            segment = Path(tmp) / f"segment_{idx:02d}.wav"
            voice = segment_voice(idx, len(parts))
            if voice:
                synthesize(part, segment, voice)
            else:
                synthesize(part, segment)
            return segment

        segment_paths = parallel_map(synthesize_segment, enumerate(spoken_parts), "Speech")
        with wave.open(str(wav), "wb") as combined:
            for idx, segment in enumerate(segment_paths):
                with wave.open(str(segment), "rb") as source:
                    params = (source.getnchannels(), source.getsampwidth(), source.getframerate(), source.getcomptype())
                    if sample_params is None:
                        sample_params = params
                        combined.setnchannels(params[0])
                        combined.setsampwidth(params[1])
                        combined.setframerate(params[2])
                    elif params != sample_params:
                        raise RuntimeError("Speech segments have incompatible WAV formats")
                    segment_durations.append(source.getnframes() / source.getframerate())
                    speech_durations.append(segment_durations[-1])
                    while True:
                        data = source.readframes(65536)
                        if not data:
                            break
                        combined.writeframesraw(data)
                    # Keep the outgoing scene during the pause, then introduce
                    # the next headline with its first spoken word.
                    if 1 <= idx < len(parts) - 1:
                        segment_durations[-1] += append_silence(
                            combined, 1.2, params[0], params[1], params[2])
        boundaries = [0.0]
        for seconds in segment_durations:
            boundaries.append(boundaries[-1] + seconds)
        write_subtitles(spoken_parts, boundaries, DOCS, speech_durations, segment_paths)
        timeline = {
            "version": 1,
            "segments": [
                {"type": "intro" if idx < 2 else "outro" if idx == len(parts)-1 else "story",
                 "story_index": idx-2 if 2 <= idx < len(parts)-1 else None,
                 "section": section_ids[idx-2] if 2 <= idx < len(parts)-1 else None,
                 "start": round(boundaries[idx], 4), "end": round(boundaries[idx+1], 4)}
                for idx in range(len(parts))
            ],
            "duration": round(boundaries[-1], 4)
        }
        (DOCS / "timeline.json").write_text(json.dumps(timeline, ensure_ascii=False, indent=2), encoding="utf-8")
        settings = CONFIG.get("presenter_settings", {})
        bg = ROOT / settings.get("background", CONFIG.get("background", "assets/background.jpg"))
        presenter = ROOT / settings.get("portrait", CONFIG.get("presenter", "assets/presenter.png"))
        if settings.get("lip_sync", {}).get("enabled", False):
            print("Lip sync requested but no validated engine is installed; using static portrait fallback")
        media_settings = CONFIG.get("media", {})
        media_mode = media_settings.get("mode", "images_and_videos")
        if media_mode not in ("off", "images", "images_and_videos"):
            raise ValueError("Unsupported RSS media mode")
        max_media_bytes = max(1, min(25, int(media_settings.get("max_download_mb", 12)))) * 1024 * 1024
        def prepare_media(indexed_entry):
            i, entry = indexed_entry
            # Each worker owns a separate directory, including enhancement files.
            media_directory = Path(tmp) / f"media_{i:02d}"
            media_directory.mkdir()
            article_images = (article_image_candidates(entry[2])
                              if media_mode != "off" and media_settings.get("prefer_article_images", True)
                              else [])
            # Prefer original article image metadata to small RSS thumbnails.
            videos = [candidate for candidate in entry[3] if candidate[1] == "video"]
            candidates = (videos if media_mode == "images_and_videos" else []) + article_images + entry[3]
            asset = download_media(candidates, media_mode, media_directory, i, max_media_bytes)
            credit = None
            if asset:
                # Rights: publisher media is only used with a provable licence (T062).
                credit = media_rights.publisher_credit(entry[2], asset[2] if len(asset) > 2 else "", CONFIG)
                if not media_rights.usable(credit, CONFIG):
                    print(f"Story {i + 1}: publisher image skipped (no provable licence)")
                    asset, credit = None, media_rights.reject(credit)
            if asset is None and media_mode != "off" and media_settings.get("web_image_fallback", True):
                result = search_commons_image(entry[0])
                if result:
                    url, image_title, source_url, license_name, artist = result
                    asset = download_media([(url, "image")], "images", media_directory, i, max_media_bytes)
                    if asset:
                        credit = media_rights.commons_credit(source_url, image_title, license_name, artist)
                        print(f"Commons fallback for story {i + 1}: {image_title}")
            if asset is None:
                rejected = credit
                credit = media_rights.generated_credit(entry[2])
                if rejected:
                    credit["rejected_publisher_image"] = rejected.get("image_url", "")
            credit["story"] = entry[0]
            if asset and asset[1] == "image":
                improved_path, method = improve_news_image(asset[0], media_settings)
                asset = (improved_path, "image")
                credit["image_processing"] = method
                credit["original_media_retained"] = True
            return asset, credit

        media_results = parallel_map(prepare_media, enumerate(selected), "Media")
        story_media = [asset for asset, credit in media_results]
        media_credits = [credit for asset, credit in media_results]
        for problem in media_rights.validate_credits(media_credits):
            raise ValueError("Incomplete image credit: " + problem)
        (DOCS / "media-credits.json").write_text(json.dumps(media_credits, ensure_ascii=False, indent=2), encoding="utf-8")
        # Studio stays as background; story media appears on a tilted virtual screen.
        duration_text = subprocess.check_output(
            ["ffprobe", "-v", "error", "-show_entries", "format=duration",
             "-of", "default=noprint_wrappers=1:nokey=1", str(wav)], text=True
        ).strip()
        duration = float(duration_text)
        scenes = settings.get("scenes", {})
        intro = boundaries[2]
        outro_start = boundaries[-2]
        outro = duration - outro_start
        print(f"Scenes: intro={intro:.1f}s, headlines={outro_start-intro:.1f}s, outro={outro:.1f}s")
        args = ["ffmpeg", "-hide_banner", "-loglevel", "error", "-y",
                "-filter_complex_threads", "1"]
        if not bg.is_file():
            print(f"WARNING: studio image missing: {bg}; using solid background")
        if bg.is_file():
            args += ["-loop", "1", "-framerate", "5", "-i", str(bg)]
        else:
            args += ["-f", "lavfi", "-i", "color=c=0x13243a:s=1280x720:r=1"]
        args += ["-i", str(wav)]
        filters = ["[0:v]fps=5,scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720,format=yuv420p,setpts=PTS-STARTPTS[bg]"]
        current = "bg"
        intro_mode = scenes.get("intro_mode", "avatar")
        if intro_mode not in ("avatar", "static"):
            raise ValueError("Unsupported intro mode")
        if intro_mode == "static":
            kind = scenes.get("intro_static_type", "color")
            if kind == "color":
                color = str(scenes.get("intro_static_color", "#13243a"))
                if not re.fullmatch(r"#[0-9a-fA-F]{6}", color):
                    raise ValueError("Invalid intro color")
                args += ["-f", "lavfi", "-i", f"color=c=0x{color[1:]}:s=1280x720:r=5"]
            elif kind == "image":
                relative = str(scenes.get("intro_static_image", "assets/background.jpg"))
                if not re.fullmatch(r"assets/[A-Za-z0-9_./-]+", relative) or ".." in relative:
                    raise ValueError("Invalid intro image path")
                still = ROOT / relative
                if not still.is_file():
                    raise FileNotFoundError("Intro image missing")
                args += ["-loop", "1", "-framerate", "5", "-i", str(still)]
            else:
                raise ValueError("Invalid intro type")
            filters.append("[2:v]fps=5,scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720,format=yuv420p[introframe]")
            filters.append(f"[{current}][introframe]overlay=0:0:enable='lt(t,{intro:.3f})'[introcomposed]")
            current = "introcomposed"
        if False and presenter.is_file():  # Legacy portrait disabled
            args += ["-loop", "1", "-i", str(presenter)]
            presenter_visibility = (
                f"gte(t,{outro_start:.3f})" if intro_mode == "static"
                else f"gte(t,{outro_start:.3f})"
            )
            filters += [
                f"[{3 if intro_mode == 'static' else 2}:v]scale=440:600:force_original_aspect_ratio=decrease[person]",
                f"[{current}][person]overlay=x=W-w-55:y=H-h-30:"
                f"enable=\'{presenter_visibility}\'[composed]"
            ]
            current = "composed"
        # Show source media only during the corresponding narrated story.
        for idx, asset in enumerate(story_media):
            if asset is None:
                continue
            path, kind = asset
            input_index = len([a for a in args if a == "-i"])
            if kind == "image":
                args += ["-loop", "1", "-framerate", "5", "-i", str(path)]
            else:
                args += ["-stream_loop", "-1", "-i", str(path)]
            start_time = boundaries[idx + 2]
            end_time = boundaries[idx + 3]
            media_label = f"rssmedia{idx}"
            next_label = f"rssscene{idx}"
            filters.append(
                f"[{input_index}:v]fps={5 if kind == 'image' else 20},scale=620:384:flags=lanczos:"
                f"force_original_aspect_ratio=decrease:force_divisible_by=2,"
                f"pad=620:384:(ow-iw)/2:(oh-ih)/2:color=0x07182b,"
                f"setsar=1,format=yuv420p,setpts=PTS-STARTPTS[{media_label}]"
            )
            filters.append(
                f"[{current}][{media_label}]overlay=x=60:y=60:"
                f"enable='gte(t,{start_time:.3f})*lt(t,{end_time:.3f})':"
                f"eof_action=repeat:shortest=0[{next_label}]"
            )
            current = next_label
            print(f"RSS {kind} used for story {idx + 1}: {path.name}")
        # Animate the transparent host with the final narrated WAV.
        # If the optional animation fails, keep the proven static overlay.
        story_host = ROOT / "assets/host.png"
        story_host_input = None
        lip_render_fps = 5
        lip_settings = settings.get("lip_sync", {})
        if story_host.is_file():
            if lip_settings.get("enabled", False):
                try:
                    from lipsync import generate_frames
                    frame_dir = Path(tmp) / "lipframes"
                    lip_fps = max(5, min(24, int(lip_settings.get("fps", 20))))
                    count = generate_frames(
                        story_host, wav, frame_dir, fps=lip_fps,
                        mouth=lip_settings.get("mouth")
                    )
                    if count:
                        lip_render_fps = lip_fps
                        story_host_input = len([arg for arg in args if arg == "-i"])
                        args += ["-framerate", str(lip_fps), "-i", str(frame_dir / "lip_%06d.png")]
                        print(f"Audio-driven lip animation: {count} frames")
                except Exception as exc:
                    print(f"WARNING: lip animation failed; static host fallback: {exc}")
            if story_host_input is None:
                story_host_input = len([arg for arg in args if arg == "-i"])
                args += ["-loop", "1", "-framerate", "5", "-i", str(story_host)]
        else:
            print("WARNING: assets/host.png missing; no story presenter overlay")
        # Keep the presenter on the right, with the lower body hidden behind the desk line.
        if story_host_input is not None:
            # The presenter is visible continuously from the first story through
            # the outro. Scale and composite it once rather than duplicating the
            # animated stream and its full-duration filters for every story.
            legacy_crop = (
                "crop=iw:min(ih\\,340):0:0,"
                if not (ROOT / settings.get("desk_foreground", "assets/desk_foreground.png")).is_file()
                else ""
            )
            filters.append(
                f"[{story_host_input}:v]fps={lip_render_fps},scale=610:765:"
                f"force_original_aspect_ratio=decrease,format=rgba,"
                f"{legacy_crop}null[storypresenter]"
            )
            filters.append(
                f"[{current}][storypresenter]overlay=x=W-w-35:y=200:"
                f"enable='gte(t,{intro:.3f})':eof_action=repeat[withpresenter]"
            )
            current = "withpresenter"
        # An independent transparent desk image is the correct foreground.
        # Unlike cropping the studio photo, it can cover the presenter's hands
        # without copying unwanted background pixels over the presenter.
        desk_path = ROOT / settings.get("desk_foreground", "assets/desk_foreground.png")
        if desk_path.is_file():
            desk_input = len([arg for arg in args if arg == "-i"])
            args += ["-loop", "1", "-framerate", "5", "-i", str(desk_path)]
            filters.append(
                f"[{desk_input}:v]fps=5,scale=1280:720,format=rgba,"
                "setpts=PTS-STARTPTS[deskforeground]"
            )
            filters.append(
                f"[{current}][deskforeground]overlay=x=0:y=0:"
                f"enable='gte(t,{intro:.3f})':eof_action=repeat:shortest=0[behinddesk]"
            )
            current = "behinddesk"
        else:
            # Compatibility with existing studios until the separate desk
            # PNG is uploaded. Never treat the whole background as foreground.
            filters.append(
                "[0:v]fps=5,scale=1280:720:force_original_aspect_ratio=increase,"
                "crop=1280:720,crop=560:190:720:530,format=rgba,"
                "geq=r='r(X,Y)':g='g(X,Y)':b='b(X,Y)':"
                "a='255*min(1,max(0,Y/8))',"
                "setpts=PTS-STARTPTS[deskforeground]"
            )
            filters.append(
                f"[{current}][deskforeground]overlay=x=720:y=530:"
                f"enable='gte(t,{intro:.3f})':eof_action=repeat:shortest=0[behinddesk]"
            )
            current = "behinddesk"
        # Technical / AI broadcast identity: all graphics are rendered locally by FFmpeg.
        # Use text files so feed titles and brand names cannot inject filter syntax.
        font = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
        brand_file = Path(tmp) / "brand.txt"
        brand_file.write_text(str(CONFIG["title"]), encoding="utf-8")
        outro_file = Path(tmp) / "outro.txt"
        outro_file.write_text("QUELLEN & WEITERE NACHRICHTEN", encoding="utf-8")
        filters.append(
            f"[{current}]drawgrid=width=80:height=80:thickness=1:color=0x36d9ff@0.12:"
            f"enable='lt(t,{intro:.3f})'[grid]"
        )
        current = "grid"
        filters.append(
            f"[{current}]drawbox=x=0:y=0:w=iw:h=12:color=0x30d8ff@0.95:t=fill:"
            f"enable='lt(t,{intro:.3f})'[accent]"
        )
        current = "accent"
        filters.append(
            f"[{current}]drawtext=fontfile={font}:textfile={brand_file}:"
            f"fontcolor=white:fontsize=68:x=(w-text_w)/2:y=(h-text_h)/2-35:"
            f"borderw=2:bordercolor=0x0a1830:"
            f"enable='lt(t,{intro:.3f})'[brand]"
        )
        current = "brand"
        filters.append(
            f"[{current}]drawtext=fontfile={font}:text='KI  /  NEWS  /  LIVE':"
            f"fontcolor=0x54ddff:fontsize=24:x=(w-text_w)/2:y=h/2+65:"
            f"enable='lt(t,{intro:.3f})'[introtag]"
        )
        current = "introtag"
        filters.append(
            f"[{current}]drawtext=fontfile={font}:textfile={outro_file}:"
            f"fontcolor=0x54ddff:fontsize=22:x=(w-text_w)/2:y=h/2+65:"
            f"enable='lt(t,0)'[outrotag]"
        )
        current = "outrotag"
        if scenes.get("show_headlines", True) and selected:
            # Preview the bulletin topics in order during the spoken intro.
            # Equal slots use measured audio duration, without lengthening it.
            import textwrap
            slots = intro_headline_slots([entry[0] for entry in selected], intro)
            filters.append(
                f"[{current}]drawbox=x=120:y=470:w=1040:h=160:"
                f"color=0x07182b@0.91:t=fill:enable='lt(t,{intro:.6f})'[introtopicscard]"
            )
            current = "introtopicscard"
            for idx, (title, start, end) in enumerate(slots):
                wrapped = textwrap.wrap(clean(title), width=54, break_long_words=True)
                if len(wrapped) > 2:
                    wrapped = wrapped[:2]
                    wrapped[-1] = wrapped[-1].rstrip(" .") + "…"
                topic_file = Path(tmp) / f"intro_topic_{idx}.txt"
                topic_file.write_text("\n".join(wrapped), encoding="utf-8")
                enable = f"gte(t,{start:.6f})*lt(t,{end:.6f})"
                filters.append(
                    f"[{current}]drawtext=fontfile={font}:text='THEMA {idx + 1} / {len(slots)}':"
                    f"fontcolor=0x54ddff:fontsize=22:x=150:y=485:"
                    f"enable='{enable}'[introtopicnumber{idx}]"
                )
                filters.append(
                    f"[introtopicnumber{idx}]drawtext=fontfile={font}:textfile={topic_file}:"
                    f"fontcolor=white:fontsize=30:line_spacing=10:x=150:y=525:"
                    f"enable='{enable}'[introtopic{idx}]"
                )
                current = f"introtopic{idx}"
            # Each headline gets its own timed overlay, rather than one overflowing text block.
            story_count = len(selected)
            for idx, (title, _, _, _) in enumerate(selected):
                start_time = boundaries[idx + 2]
                end_time = boundaries[idx + 3]
                try:
                    from scripts.motion_graphics import add_news_card, add_section_transition, section_transition_end, load_style
                except ModuleNotFoundError:
                    from motion_graphics import add_news_card, add_section_transition, section_transition_end, load_style
                print(f"Headline {idx+1}/{story_count}: {start_time:.1f}-{end_time:.1f}s: {title[:65]}")
                source = card_credit(story_groups[idx])
                section = section_labels.get(section_ids[idx], "Allgemein")
                current = add_news_card(
                    args, filters, current, ROOT, tmp, idx, title, source,
                    section, start_time, end_time, story_media[idx] is not None, font)
                transition_end = section_transition_end(
                    section_ids, idx, start_time, end_time,
                    section_settings.get("enabled", False), load_style(ROOT).get("section_seconds", 1.6))
                current = add_section_transition(
                    args, filters, current, ROOT, tmp, idx, section,
                    start_time, transition_end, font)
        # Render source credits on top of every earlier story layer.
        # Use the configured RSS URLs rather than the article landing-page URLs.
        outro_media = Path(tmp) / "outro_media.txt"
        outro_media.write_text("RSS-QUELLEN", encoding="utf-8")
        outro_detail = Path(tmp) / "outro_detail.txt"
        import textwrap
        feed_lines = []
        for feed_url in CONFIG.get("feeds", []):
            # Break after URL separators, but never truncate the only source.
            try:
                from .security_checks import public_source_url
            except ImportError:
                from security_checks import public_source_url
            # Never burn credentials or signed query strings into a video.
            url_text = public_source_url(feed_url)
            feed_lines.extend(textwrap.wrap(url_text, width=45, break_long_words=True,
                                            break_on_hyphens=False))
        if not feed_lines:
            feed_lines = ["Keine RSS-Feeds konfiguriert"]
        if len(feed_lines) > 5:
            feed_lines = feed_lines[:5] + ["Weitere URLs in config.json"]
        outro_detail.write_text("\n".join(feed_lines), encoding="utf-8")
        outro_editorial = Path(tmp) / "outro_editorial.txt"
        outro_editorial.write_text(
            "Redaktionelle Bearbeitung:\n"
            "Quellensynthese und Quellenpruefung\n"
            + media_rights.outro_line(media_credits),
            encoding="utf-8"
        )
        outro_headline = Path(tmp) / "outro_headline.txt"
        outro_headline.write_text(
            "PERSONAL NEWS HOST\n"
            "Produktion: Python, Piper TTS, FFmpeg",
            encoding="utf-8"
        )
        outro_enable = f"gte(t,{outro_start:.3f})"
        for label, x, y, w, h, color in (
            ("outromedia", 55, 60, 635, 355, "0x07182b@0.97"),
            ("outrocard", 55, 425, 635, 200, "0x07182b@0.97"),
            ("outrostripe", 55, 425, 7, 200, "0x35d9ff@0.98"),
        ):
            next_label = f"{label}layer"
            filters.append(
                f"[{current}]drawbox=x={x}:y={y}:w={w}:h={h}:color={color}:t=fill:"
                f"enable='{outro_enable}'[{next_label}]"
            )
            current = next_label
        for label, file, size, color, x, y in (
            ("outromediatitle", outro_media, 35, "0x54ddff", 85, 92),
            ("outromediadetail", outro_detail, 23, "white", 85, 155),
            ("outroeditorial", outro_editorial, 20, "0x9addeb", 85, 296),
            ("outroheadline", outro_headline, 28, "white", 85, 463),
        ):
            next_label = f"{label}layer"
            filters.append(
                f"[{current}]drawtext=fontfile={font}:textfile={file}:"
                f"fontcolor={color}:fontsize={size}:line_spacing=10:x={x}:y={y}:"
                f"enable='{outro_enable}'[{next_label}]"
            )
            current = next_label
        # Apply station branding last so it stays above intro, stories and outro.
        try:
            from scripts.video_branding import apply_branding
        except ModuleNotFoundError:
            from video_branding import apply_branding
        current = apply_branding(args, filters, current, ROOT, CONFIG)
        filters.append(f"[{current}]null[v]")
        args += ["-filter_complex", ";".join(filters), "-map", "[v]", "-map", "1:a",
                 "-c:v", "libx264", "-preset", "ultrafast", "-tune", "stillimage",
                 "-r", "20", "-pix_fmt", "yuv420p", "-c:a", "aac", "-b:a", "96k",
                 "-t", f"{duration:.3f}", "-shortest", "-movflags", "+faststart", str(DOCS / "latest.mp4")]
        run_render(args, [item[0] for item in selected], boundaries)
    lines = ["<!doctype html><html lang='de'><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>",
             "<title>PersonalNewsHost</title><style>body{font:1.1rem system-ui;background:#13243a;color:white;max-width:900px;margin:3rem auto;padding:1rem}a{color:#8ed6ff}video{width:100%}.site-logo{display:block;width:min(320px,75vw);height:auto;margin:0 auto 1.2rem}.logo-link{display:block;text-align:center}</style>",
             "<a class='logo-link' href='" + BASE + "' aria-label='Zur Nachrichtenseite'><img class='site-logo' src='https://raw.githubusercontent.com/ploeffler/autonewshost/main/assets/logo.png' alt='PersonalNewsHost Logo'></a><h1>PersonalNewsHost</h1><p>Stand: " + html.escape(timestamp) + "</p>",
             "<video controls src='latest.mp4?v=" + now.strftime("%Y%m%d%H%M%S") + "'><track kind='subtitles' src='subtitles.de.vtt?v=" + now.strftime("%Y%m%d%H%M%S") + "' srclang='de' label='Deutsch' default></video><p><a href='subtitles.de.srt' download>Untertitel (SRT)</a> · <a href='short-updates.html'>Kurzupdates</a> · <a href='redaktion.html'>Redaktionsübersicht</a> · <a href='feed.xml'>Video-RSS abonnieren</a> · <a href='transcript.txt'>Transkript</a> · <a href='archive.html'>Archiv</a> · <a href='settings.html'>Konfiguration (Beta)</a> · <a href='browser-studio.html'>Browser-Studio (Beta)</a></p><h2>Quellen</h2><ul>"]
    for story_idx, (title, _, link, _) in enumerate(selected):
        safe = link if link.startswith(("https://", "http://")) else "#"
        lines.append("<li><a rel='noopener noreferrer' href='" + html.escape(safe, quote=True) + "'>" + html.escape(title) + "</a>")
        for source in story_groups[story_idx][1:]:
            if source[2].startswith(("https://", "http://")):
                lines.append(" – <a rel='noopener noreferrer' href='" + html.escape(source[2], quote=True) + "'>" + html.escape(source[0]) + "</a>")
        lines.append("</li>")
    lines.append("</ul><p>Automatisch aus RSS erstellt; Inhalte nicht unabhängig überprüft.</p></html>")
    legal_navigation = "<nav aria-label='Rechtliches'><a href='datenschutz.html'>Datenschutz</a> · <a href='impressum.html'>Impressum</a></nav>"
    for legal_page in ('datenschutz.html', 'impressum.html'):
        template = ROOT / 'docs' / legal_page
        if not template.is_file():
            template = Path(__file__).resolve().parents[1] / 'docs' / legal_page
        if template.is_file() and template.resolve() != (DOCS / legal_page).resolve():
            shutil.copyfile(template, DOCS / legal_page)
    lines[-1] = lines[-1].replace("</html>", legal_navigation + "</html>")
    (DOCS / "index.html").write_text("\n".join(lines), encoding="utf-8")
    pubdate = email.utils.format_datetime(now)
    guid = now.isoformat()
    feed = ('<?xml version="1.0" encoding="UTF-8"?>\n'
            '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            '<title>PersonalNewsHost Videos</title><link>' + BASE + '</link>'
            '<description>Automatisch generierte Nachrichten-Videos</description><language>de</language>'
            '<atom:link href="' + BASE + 'feed.xml" rel="self" type="application/rss+xml"/>'
            '<item><title>Nachrichten ' + html.escape(timestamp) + '</title>'
            '<guid isPermaLink="false">' + guid + '</guid>'
            '<pubDate>' + pubdate + '</pubDate>'
            '<description>Aktuelle Ausgabe; Quellen auf der Webseite.</description>'
            '<enclosure url="' + BASE + 'latest.mp4" length="' + str((DOCS / "latest.mp4").stat().st_size) + '" type="video/mp4"/>'
            '</item></channel></rss>')
    try:
        from scripts import breaking_news
    except ModuleNotFoundError:
        import breaking_news
    breaking_settings = breaking_news.settings_from(CONFIG)
    try:
        current_breaking = json.loads((DOCS / "short-updates.json").read_text(encoding="utf-8")).get("updates", [])
    except (OSError, ValueError):
        current_breaking = []
    feed = breaking_news.merge_into_feed(feed, [u for u in current_breaking if isinstance(u, dict) and u.get("id")], BASE)
    (DOCS / "feed.xml").write_text(feed, encoding="utf-8")
    try:
        from scripts.broadcast_archive import archive_broadcast, decorate_homepage
    except ModuleNotFoundError:
        from broadcast_archive import archive_broadcast, decorate_homepage
    archive_broadcast(DOCS, now.timestamp(), "Nachrichten " + timestamp,
                      [{"title": item[0], "url": item[2]} for group in story_groups for item in group])
    try:
        from scripts.article_pages import build_article_pages, link_articles_on_homepage
    except ModuleNotFoundError:
        from article_pages import build_article_pages, link_articles_on_homepage
    articles_enabled = CONFIG.get("article_pages", {}).get("enabled", True)
    article_links = build_article_pages(DOCS, [
        {"title": group[0][0], "summary": parts[idx + 2],
         "category": category(group[0], entry_feeds.get((group[0][0], group[0][2]), ""), CONFIG),
         "section": section_ids[idx], "section_label": section_labels.get(section_ids[idx]),
         "image_credit": media_rights.credit_text(media_credits[idx] if idx < len(media_credits) else None),
         "start": boundaries[idx + 2], "end": boundaries[idx + 3],
         "sources": [{"title": item[0], "url": item[2]} for item in group]}
        for idx, group in enumerate(story_groups)], now.timestamp(), str(CONFIG["title"]),
        enabled=articles_enabled)
    home = DOCS / "index.html"
    home.write_text(breaking_news.inject_banner(
        link_articles_on_homepage(decorate_homepage(home.read_text(encoding="utf-8")),
                                  [group[0][0] for group in story_groups], article_links),
        breaking_settings["banner_hours"]), encoding="utf-8")
    try:
        from scripts.homepage import update_homepage
    except ModuleNotFoundError:
        from homepage import update_homepage
    update_homepage(DOCS, CONFIG)
    print(f"Generated {len(selected)} stories; video size {(DOCS / 'latest.mp4').stat().st_size} bytes")

def main():
    global DOCS
    try:
        from .production_quality import check_edition, staged_edition, QualityError
    except ImportError:
        from production_quality import check_edition, staged_edition, QualityError
    destination = DOCS
    try:
        with staged_edition(destination) as candidate:
            DOCS = candidate
            _generate()
            report = check_edition(candidate, CONFIG)
            (candidate / 'production-quality.json').write_text(json.dumps(report, indent=2) + '\n')
            # Archive index; publishing is not blocked by the archive (Q15). The permanent copy is stored
            # later from the delivery bundle on the receiving side (archive_store.py deliver).
            try:
                from .archive_store import ArchiveError, delivery_root, persist_edition, write_delivery
            except ImportError:
                from archive_store import ArchiveError, delivery_root, persist_edition, write_delivery
            persist_edition(candidate, CONFIG)
            try:
                write_delivery(candidate, CONFIG, delivery_root())
            except ArchiveError as error:
                print('ALARM delivery bundle not written: ' + str(error))
    except QualityError as error:
        print('Production rejected: ' + str(error))
        raise
    finally:
        DOCS = destination

if __name__ == "__main__":
    main()
