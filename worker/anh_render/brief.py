"""The short form of a job: a few entries become the full job.json.

The short form writes no news. Words, sources, checking and approval stay in the plugin.
It builds greeting, farewell, the AI disclosure, the blocks of the stories and the list of
sources. The disclosure is the one the worker checks against, so it can never be left out;
``auto_approved`` has to be given and is never guessed. Unknown fields are a mistake, not a
wish, so a typo shows up instead of being ignored.
"""

import json
import re
from pathlib import Path

from anh_render import RenderError, disclosure, job

MAX_STORIES = 20
MAX_URL = 500
_LANGUAGE = re.compile(r"[a-z]{2,3}")
_CONTROL = re.compile(r"[\x00-\x1f\x7f]+")
_URL = re.compile(r"https?://\S+")

# What the short form may contain. Everything else is refused.
KEYS = (
    "language",
    "title",
    "auto_approved",
    "presenter",
    "stories",
    "station",
    "format",
    "orientation",
)

# The spoken frame of an episode, in the language of the disclosure.
TEXTS = {
    "de": {
        "greeting": "Guten Abend.",
        "lead": "Hier sind die Nachrichten.",
        "closing": "Das waren die Nachrichten.",
        "farewell": "Auf Wiederhören.",
    },
    "en": {
        "greeting": "Good evening.",
        "lead": "These are the news.",
        "closing": "That was the news.",
        "farewell": "Goodbye.",
    },
}


def _object(value, name):
    if not isinstance(value, dict):
        raise RenderError(f"{name} must be an object.")
    return value


def _text(value, name, limit, required=False):
    if value is None:
        value = ""
    if not isinstance(value, str) or len(value) > limit:
        raise RenderError(f"{name} must be a text of at most {limit} characters.")
    value = " ".join(_CONTROL.sub(" ", value).split())
    if required and not value:
        raise RenderError(f"{name} is required.")
    return value


def _url(value, name):
    """A link to the report, for readers of the plugin; the worker never opens it."""
    if value is None or value == "":
        return ""
    if not isinstance(value, str) or len(value) > MAX_URL or not _URL.fullmatch(value):
        raise RenderError(f"{name} must be an address beginning with http:// or https://.")
    return value


def _presenter(value):
    """A figure such as "alex", or an object with name, voice and figure."""
    if value is None or value == "":
        return {}
    if isinstance(value, str):
        if value not in job.FIGURES:
            raise RenderError("presenter must be one of: " + ", ".join(job.FIGURES) + ", or an object.")
        return {"figure": value}
    value = _object(value, "presenter")
    unknown = sorted(set(value) - {"name", "voice", "figure"})
    if unknown:
        raise RenderError("presenter: unknown fields: " + ", ".join(unknown) + ".")
    found = {}
    name = _text(value.get("name"), "presenter.name", 200)
    if name:
        found["name"] = name
    for key in ("voice", "figure"):
        chosen = _text(value.get(key), f"presenter.{key}", 200)
        if chosen:
            found[key] = chosen
    if not found:
        raise RenderError("presenter needs a name, a voice or a figure.")
    return found


def _stories(value):
    """The story blocks and the list of sources that belong to them."""
    if not isinstance(value, list) or not 0 < len(value) <= MAX_STORIES:
        raise RenderError(f"stories must be a list of 1 to {MAX_STORIES} entries.")
    blocks, sources = [], []
    for number, story in enumerate(value, 1):
        story = _object(story, f"story {number}")
        unknown = sorted(set(story) - {"text", "source", "headline", "url"})
        if unknown:
            raise RenderError(f"story {number}: unknown fields: " + ", ".join(unknown) + ".")
        text = _text(story.get("text"), f"story {number}: text", job.MAX_TEXT, required=True)
        source = _text(story.get("source"), f"story {number}: source", 200)
        headline = _text(story.get("headline"), f"story {number}: headline", 300)
        released = _url(story.get("url"), f"story {number}: url")
        block = {"type": "story", "event_id": number, "text": text}
        if headline:
            block["headline"] = headline
        blocks.append(block)
        if source:
            entry = {"event_id": number, "publisher": source, "title": headline or text[:120]}
            if released:
                entry["url"] = released
            sources.append(entry)
    return blocks, sources


def build(data):
    """The full job.json for a short form; raises RenderError."""
    data = _object(data, "The short form")
    unknown = sorted(set(data) - set(KEYS))
    if unknown:
        raise RenderError("The short form has unknown fields: " + ", ".join(unknown) + ".")

    language = data.get("language")
    if not isinstance(language, str) or not _LANGUAGE.fullmatch(language):
        raise RenderError("language must be a code such as de or fr.")
    auto = data.get("auto_approved")
    if not isinstance(auto, bool):
        raise RenderError("auto_approved must be given as true or false; it is never guessed.")
    title = _text(data.get("title"), "title", 200, required=True)

    texts = TEXTS[disclosure.language_of(language)]
    label = disclosure.label(disclosure.language_of(language), auto)
    blocks, sources = _stories(data.get("stories"))
    segments = [{"type": "intro", "text": f"{texts['greeting']} {label['spoken']} {texts['lead']}"}]
    segments += blocks
    segments += [{"type": "outro", "text": f"{texts['closing']} {label['spoken']} {texts['farewell']}"}]

    built = {
        "version": job.VERSION,
        "language": language,
        "format": data.get("format") or "video",
        "title": title,
        "segments": segments,
        "presenter": _presenter(data.get("presenter")),
        "sources": sources,
        "disclosure": label,
    }
    if data.get("orientation"):
        built["orientation"] = data.get("orientation")
    station = _text(data.get("station"), "station", 80)
    if station:
        built["station"] = {"name": station}
    # The worker's own reading has the last word, so the short form cannot build a job it refuses.
    job.parse(built, Path("."))
    return built


def load(path):
    """The decoded short form; it is data from outside."""
    path = Path(path)
    if not path.is_file() or path.stat().st_size > job.MAX_JOB_BYTES:
        raise RenderError("The short form file is missing or too large.")
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (UnicodeDecodeError, ValueError) as error:
        raise RenderError("The short form file is not valid JSON.") from error
    return build(data)
