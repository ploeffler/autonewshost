"""Reads and checks job.json. Its content is data from outside: nothing is trusted."""

import json
import re
from dataclasses import dataclass
from pathlib import Path

from anh_render import RenderError, disclosure

VERSION = 1
FORMATS = ("video", "audio")
ORIENTATIONS = ("landscape", "portrait")
SEGMENT_TYPES = ("intro", "alert", "headlines", "story", "recap", "outro")
# Installed by install.sh. The lists match plugin/autonewshost/src/I18n/Voices.php.
VOICES = {"de": "de_DE-thorsten-medium", "en": "en_US-joe-medium"}
# Fetched by "install.sh <language>".
EXTRA_VOICES = {
    "es": "es_ES-davefx-medium",
    "fr": "fr_FR-siwis-medium",
    "it": "it_IT-paola-medium",
    "nl": "nl_BE-rdh-medium",
    "pl": "pl_PL-darkman-medium",
    "pt": "pt_BR-faber-medium",
    "sv": "sv_SE-nst-medium",
}

MAX_JOB_BYTES = 2 * 1024 * 1024
MAX_ASSET_BYTES = 20 * 1024 * 1024
MAX_SEGMENTS = 60
MAX_TEXT = 5000
MAX_TOTAL_TEXT = 60000

_FILE = re.compile(r"[A-Za-z0-9_][A-Za-z0-9_.-]{0,100}\.(png|jpe?g|webp)", re.I)
_VOICE = re.compile(r"[a-z]{2,3}_[A-Z]{2}-[a-z0-9_]+-(x_low|low|medium|high)")
_LANGUAGE = re.compile(r"[a-z]{2,3}")
_COLOR = re.compile(r"#[0-9a-fA-F]{6}")
_CONTROL = re.compile(r"[\x00-\x1f\x7f]+")


@dataclass(frozen=True)
class Segment:
    type: str
    text: str
    event_id: int
    headline: str
    sources: tuple
    image: Path | None


@dataclass(frozen=True)
class Job:
    id: str
    episode_id: int
    script_hash: str
    script_version: int
    language: str
    auto_approved: bool
    title: str
    station: str
    logo: Path | None
    background: Path | None
    presenter: Path | None
    background_color: str
    accent_color: str
    voice: str
    speaker: int | None
    length_scale: float
    format: str
    orientation: str
    segments: tuple
    disclosure: dict


def _object(value, name):
    if value is None:
        return {}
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


def _asset(value, name, base):
    """A plain file name next to job.json; no paths, no links leading elsewhere."""
    if value is None or value == "":
        return None
    if not isinstance(value, str) or not _FILE.fullmatch(value):
        raise RenderError(f"{name} must be the name of a PNG, JPEG or WebP file next to the job.")
    path = base / value
    if path.is_symlink() or not path.is_file():
        raise RenderError(f"{name}: file {value} is missing.")
    if path.stat().st_size > MAX_ASSET_BYTES:
        raise RenderError(f"{name}: file {value} is too large.")
    return path


def _color(value, name, default):
    if value is None or value == "":
        return default
    if not isinstance(value, str) or not _COLOR.fullmatch(value):
        raise RenderError(f"{name} must look like #13243a.")
    return value


def _number(value, name):
    if type(value) is not int or value < 0:
        raise RenderError(f"{name} must be a whole number of 0 or more.")
    return value


def _sources(value):
    """``{event_id: (publisher names, first title)}`` from the job's source list."""
    if value is None:
        return {}
    if not isinstance(value, list) or len(value) > 500:
        raise RenderError("sources must be a list of at most 500 entries.")
    found = {}
    for entry in value:
        entry = _object(entry, "source")
        event_id = _number(entry.get("event_id", 0), "source: event_id")
        publisher = _text(entry.get("publisher"), "source: publisher", 200)
        title = _text(entry.get("title"), "source: title", 300)
        names, first_title = found.get(event_id, ((), ""))
        if publisher and publisher not in names and len(names) < 20:
            names += (publisher,)
        found[event_id] = (names, first_title or title)
    return found


def parse(data, base):
    """Job from the decoded JSON; ``base`` is the folder asset names refer to."""
    base = Path(base)
    data = _object(data, "The job")
    if data.get("version") != VERSION:
        raise RenderError(f"Unsupported job version; this package reads version {VERSION}.")
    language = data.get("language")
    if not isinstance(language, str) or not _LANGUAGE.fullmatch(language):
        raise RenderError("language must be a code such as de or fr.")
    sent = data.get("disclosure")
    if not isinstance(sent, dict) or not isinstance(sent.get("auto_approved"), bool) or sent.get("kind") not in disclosure.KINDS:
        raise RenderError("The disclosure in the job is missing or altered.")
    label = disclosure.label(disclosure.language_of(language), sent["auto_approved"], sent["kind"])
    disclosure.check(sent, label)

    media_format = data.get("format", "video")
    if media_format not in FORMATS:
        raise RenderError("format must be video or audio.")
    orientation = data.get("orientation", "landscape")
    if orientation not in ORIENTATIONS:
        raise RenderError("orientation must be landscape or portrait.")
    sources = _sources(data.get("sources"))

    entries = data.get("segments")
    if not isinstance(entries, list) or not 0 < len(entries) <= MAX_SEGMENTS:
        raise RenderError(f"segments must be a list of 1 to {MAX_SEGMENTS} entries.")
    segments = []
    for number, entry in enumerate(entries, 1):
        entry = _object(entry, f"segment {number}")
        if entry.get("type") not in SEGMENT_TYPES:
            raise RenderError(f"segment {number}: unknown type.")
        event_id = _number(entry.get("event_id", 0), f"segment {number}: event_id")
        publishers, first_title = sources.get(event_id, ((), "")) if event_id else ((), "")
        segments.append(Segment(
            type=entry["type"],
            text=_text(entry.get("text"), f"segment {number}: text", MAX_TEXT, required=True),
            event_id=event_id,
            headline=_text(entry.get("headline"), f"segment {number}: headline", 300) or first_title,
            sources=publishers,
            image=_asset(entry.get("image"), f"segment {number}: image", base),
        ))
    if sum(len(s.text) for s in segments) > MAX_TOTAL_TEXT:
        raise RenderError("The spoken text is too long for one job.")
    disclosure.check_spoken(" ".join(s.text for s in segments), label)

    presenter = _object(data.get("presenter"), "presenter")
    model = presenter.get("voice") or ""
    if not isinstance(model, str) or (model and not _VOICE.fullmatch(model)):
        raise RenderError("presenter.voice is not a Piper voice name.")
    # A voice of another language would garble the text.
    if not model.startswith(language + "_"):
        model = VOICES.get(language) or EXTRA_VOICES.get(language)
    if not model:
        raise RenderError(f"There is no voice for the language {language}; set presenter.voice.")
    speaker = presenter.get("speaker")
    if speaker is not None:
        speaker = _number(speaker, "presenter.speaker")
    scale = presenter.get("length_scale", 1.0)
    if isinstance(scale, bool) or not isinstance(scale, (int, float)) or not 0.5 <= scale <= 2:
        raise RenderError("presenter.length_scale must be between 0.5 and 2.")

    studio = _object(data.get("studio"), "studio")
    station = _object(data.get("station"), "station")
    return Job(
        id=_text(data.get("job_id"), "job_id", 64),
        episode_id=_number(data.get("episode_id", 0), "episode_id"),
        script_hash=_text(data.get("script_hash"), "script_hash", 128),
        script_version=_number(data.get("script_version", 0), "script_version"),
        language=language,
        auto_approved=label["auto_approved"],
        title=_text(data.get("title"), "title", 200),
        station=_text(station.get("name"), "station.name", 80),
        logo=_asset(station.get("logo"), "station.logo", base),
        background=_asset(studio.get("background"), "studio.background", base),
        presenter=_asset(presenter.get("image"), "presenter.image", base),
        background_color=_color(studio.get("background_color"), "studio.background_color", "#13243a"),
        accent_color=_color(studio.get("accent_color"), "studio.accent_color", "#19b9b0"),
        voice=model,
        speaker=speaker,
        length_scale=float(scale),
        format=media_format,
        orientation=orientation,
        segments=tuple(segments),
        disclosure=label,
    )


def load(path):
    path = Path(path)
    if not path.is_file() or path.stat().st_size > MAX_JOB_BYTES:
        raise RenderError("The job file is missing or too large.")
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (UnicodeDecodeError, ValueError) as error:
        raise RenderError("The job file is not valid JSON.") from error
    return parse(data, path.resolve().parent)
