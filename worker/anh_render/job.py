"""Reads and checks job.json. Its content is data from outside: nothing is trusted."""

import json
import re
from dataclasses import dataclass, field
from pathlib import Path

from anh_render import RenderError, disclosure

VERSION = 1
FORMATS = ("video", "audio")
ORIENTATIONS = ("landscape", "portrait")
# A block of a source outside the newsdesk, such as the weather report, brings its values in
# "data"; the card draws them, see weather.py.
SEGMENT_TYPES = ("intro", "alert", "headlines", "story", "recap", "outro", "weather")
# Installed by install.py. The lists match plugin/autonewshost/src/I18n/Voices.php.
VOICES = {"de": "de_DE-thorsten-medium", "en": "en_US-joe-medium"}
# Fetched by "install.py <language>".
EXTRA_VOICES = {
    "es": "es_ES-davefx-medium",
    "fr": "fr_FR-siwis-medium",
    "it": "it_IT-paola-medium",
    "nl": "nl_BE-rdh-medium",
    "pl": "pl_PL-darkman-medium",
    "pt": "pt_BR-faber-medium",
    "sv": "sv_SE-nst-medium",
}
# Further approved voices, fetched by "install.py <voice>"; presenter.voice selects one.
MORE_VOICES = {
    "de": (
        "de_DE-kerstin-medium",
        "de_DE-mls-medium#148",
        "de_DE-mls-medium#106",
        "de_DE-mls-medium#156",
        "de_DE-mls-medium#173",
        "de_DE-mls-medium#34",
        "de_DE-mls-medium#192",
    ),
    "en": ("en_US-kathleen-medium",),
}

MAX_JOB_BYTES = 2 * 1024 * 1024
MAX_ASSET_BYTES = 20 * 1024 * 1024
# The finished sound of one segment, from a voice service; Piper is not asked then.
MAX_AUDIO_BYTES = 100 * 1024 * 1024
# A dialogue has many short turns; the length of the text has its own limit.
MAX_SEGMENTS = 200
MAX_TEXT = 5000
MAX_TOTAL_TEXT = 60000
MAX_CO_PRESENTERS = 4
# The figures avatar.py draws; not imported from there, reading a job needs no Pillow.
FIGURES = ("alex", "kim")
# The choices of a studio; the first one is the standard studio.
PRESENTER_POSITIONS = ("right", "left", "center")
SOURCE_POSITIONS = ("bottom_left", "top_left")
SUBTITLE_POSITIONS = ("bottom", "top")
# Viewpoints of the empty studio. The list matches Studio\Repository::SCENES of the plugin.
SCENES = ("total", "desk", "screen", "pair", "talk", "round", "close", "breaking")
# Stands in for a scene without a picture, before the background does.
FALLBACK_SCENE = "desk"
# Scenes that may lie over the beginning of a block, as Studio\RenderData::INSERTS of the plugin.
INSERTS = ("total", "talk", "round")
# Longest hold of a shot a rule of the cut may ask for, as Studio\Cut::LONGEST and some slack.
MAX_HOLD = 30.0
MAX_CLIP_BYTES = 50 * 1024 * 1024
# Own videos, as Show\Videos::MOST and the upper limits of Video\Limits of the plugin.
VIDEO_FITS = ("pad", "crop")
MAX_VIDEOS = 10
MAX_VIDEO_BYTES = 1024 * 1024 * 1024
MAX_VIDEO_SECONDS = 1800
MAX_VOLUME = 150
MAX_CUES = 2000
MAX_WEATHER_PLACES = 12
MAX_WEATHER_DAYS = 5
# The symbols weather.py can draw, as plugin/autonewshost/src/Weather/Symbols.php names them.
WEATHER_SYMBOLS = ("clear", "partly", "cloudy", "overcast", "rain", "showers", "snow", "thunder")

_FILE = re.compile(r"[A-Za-z0-9_][A-Za-z0-9_.-]{0,100}\.(png|jpe?g|webp)", re.I)
_AUDIO = re.compile(r"[A-Za-z0-9_][A-Za-z0-9_.-]{0,100}\.wav", re.I)
_CLIP = re.compile(r"[A-Za-z0-9_][A-Za-z0-9_.-]{0,100}\.(mp4|webm)", re.I)
_JINGLE = re.compile(r"[A-Za-z0-9_][A-Za-z0-9_.-]{0,100}\.(mp3|m4a|wav|ogg)", re.I)
# "#17" is a speaker of a model with several.
_VOICE = re.compile(r"([a-z]{2,3}_[A-Z]{2}-[a-z0-9_]+-(?:x_low|low|medium|high))(?:#(\d{1,4}))?")
_LANGUAGE = re.compile(r"[a-z]{2,3}")
_COLOR = re.compile(r"#[0-9a-fA-F]{6}")
_CONTROL = re.compile(r"[\x00-\x1f\x7f]+")


@dataclass(frozen=True)
class Look:
    """How one presenter appears; ``mouth`` or ``figure`` make it an animated avatar."""

    image: Path | None = None
    figure: str = ""
    mouth: dict | None = None
    eyes: tuple = ()
    name: str = ""


@dataclass(frozen=True)
class Voice:
    """A Piper model, a speaker in it and the tempo."""

    model: str
    speaker: int | None = None
    length_scale: float = 1.0

    @property
    def id(self):
        return self.model if self.speaker is None else f"{self.model}#{self.speaker}"


@dataclass(frozen=True)
class Segment:
    type: str
    text: str
    event_id: int
    headline: str
    sources: tuple
    image: Path | None
    presenter: int = 0
    scene: str = ""
    insert: str = ""
    # Seconds the picture of this block stays at least, from a rule of the cut; 0: only as long as the speech.
    hold: float = 0.0
    # The finished sound of the text, 16 bit PCM WAV; None: Piper speaks it.
    audio: Path | None = None
    # Only a weather block: what the card shows, checked by _weather().
    weather: dict | None = None


@dataclass(frozen=True)
class OwnVideo:
    """An own video between two spoken segments; times in seconds."""

    segment: int  # number in job.json, counted from 0
    before: int  # number of the spoken segment that follows
    file: Path
    start: float
    end: float
    sound: bool
    volume: int
    fit: str
    title: str
    label: str
    cues: tuple = ()  # (start, end, text), counted from the start of the excerpt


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
    presenters: tuple
    background_color: str
    accent_color: str
    voices: tuple
    format: str
    orientation: str
    segments: tuple
    disclosure: dict
    reel: bool = False
    presenter_position: str = "right"
    source_position: str = "bottom_left"
    subtitle_position: str = "bottom"
    intro: Path | None = None
    outro: Path | None = None
    jingle: Path | None = None
    scenes: dict = field(default_factory=dict)
    # Words of the insert and the opener of breaking news; empty for all other shows.
    breaking: str = ""
    # Not part of segments, which are spoken.
    videos: tuple = ()

    def background_of(self, segment):
        """The picture behind a segment, or None for the background colour.

        A segment without a scene has the background of the studio, as before there were scenes.
        """
        if not segment.scene:
            return self.background
        return self.scenes.get(segment.scene) or self.scenes.get(FALLBACK_SCENE) or self.background

    def insert_of(self, segment):
        """The picture over the beginning of a segment. Nothing stands in for a missing one."""
        return self.scenes.get(segment.insert)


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


def _asset(value, name, base, pattern=_FILE, kinds="PNG, JPEG or WebP", limit=MAX_ASSET_BYTES):
    """A plain file name next to job.json; no paths, no links leading elsewhere."""
    if value is None or value == "":
        return None
    if not isinstance(value, str) or not pattern.fullmatch(value):
        raise RenderError(f"{name} must be the name of a {kinds} file next to the job.")
    path = base / value
    if path.is_symlink() or not path.is_file():
        raise RenderError(f"{name}: file {value} is missing.")
    if path.stat().st_size > limit:
        raise RenderError(f"{name}: file {value} is too large.")
    return path


def _color(value, name, default):
    if value is None or value == "":
        return default
    if not isinstance(value, str) or not _COLOR.fullmatch(value):
        raise RenderError(f"{name} must look like #13243a.")
    return value


def _choice(value, name, choices):
    if value is None or value == "":
        return choices[0]
    if value not in choices:
        raise RenderError(f"{name} must be one of: {', '.join(filter(None, choices))}.")
    return value


def _scenes(value, base):
    """``{scene: picture}``; scenes without a picture may be left out."""
    found = {}
    for scene, name in _object(value, "studio.scenes").items():
        if scene not in SCENES:
            raise RenderError(f"studio.scenes: a scene must be one of: {', '.join(SCENES)}.")
        picture = _asset(name, f"studio.scenes.{scene}", base)
        if picture:
            found[scene] = picture
    return found


def _number(value, name):
    if type(value) is not int or value < 0:
        raise RenderError(f"{name} must be a whole number of 0 or more.")
    return value


def _hold(value):
    """Seconds a shot stays at least; what is no such number leaves the picture as it is."""
    if isinstance(value, bool) or not isinstance(value, (int, float)):
        return 0.0
    if value != value or value < 0:  # NaN, or a negative hold that has no meaning
        return 0.0
    return min(float(value), MAX_HOLD)


def _real(value, name, low, high):
    """A measured value the card prints; a missing one stays None."""
    if value is None:
        return None
    if type(value) not in (int, float) or not low <= value <= high:
        raise RenderError(f"{name} must be a number between {low} and {high}.")
    return float(value)


def _weather(value, name):
    """The values of a weather block: what the card shows, and nothing it could draw harm with."""
    data = _object(value, name)
    kind = _choice(data.get("kind"), f"{name}: kind", ("map", "days"))
    found = {
        "kind": kind,
        # The service that answered, as the plugin got it: the card names it, it cannot be switched off.
        "service": _text(data.get("service"), f"{name}: service", 60, required=True),
        "attribution": _text(data.get("attribution"), f"{name}: attribution", 200, required=True),
        "updated": _text(data.get("updated"), f"{name}: updated", 40),
        # The place of a board of days; the map names its places in every dot.
        "place": _text(data.get("place"), f"{name}: place", 60),
        "places": [],
        "days": [],
    }
    places = data.get("places") or []
    if not isinstance(places, list) or len(places) > MAX_WEATHER_PLACES:
        raise RenderError(f"{name}: places must be a list of at most {MAX_WEATHER_PLACES} entries.")
    for number, place in enumerate(places, 1):
        place = _object(place, f"{name}: place {number}")
        found["places"].append({
            "name": _text(place.get("name"), f"{name}: place {number}: name", 60, required=True),
            # Where the dot goes on the map, 0 to 1 of its width and height.
            "x": _real(place.get("x"), f"{name}: place {number}: x", 0, 1),
            "y": _real(place.get("y"), f"{name}: place {number}: y", 0, 1),
            "temp": _real(place.get("temp"), f"{name}: place {number}: temp", -80, 60),
            "tmin": _real(place.get("tmin"), f"{name}: place {number}: tmin", -80, 60),
            "tmax": _real(place.get("tmax"), f"{name}: place {number}: tmax", -80, 60),
            "wind": _real(place.get("wind"), f"{name}: place {number}: wind", 0, 400),
            "gust": _real(place.get("gust"), f"{name}: place {number}: gust", 0, 400),
            "rain": _real(place.get("rain"), f"{name}: place {number}: rain", 0, 500),
            "symbol": _choice(place.get("symbol"), f"{name}: place {number}: symbol", WEATHER_SYMBOLS),
        })
    days = data.get("days") or []
    if not isinstance(days, list) or len(days) > MAX_WEATHER_DAYS:
        raise RenderError(f"{name}: days must be a list of at most {MAX_WEATHER_DAYS} entries.")
    for number, day in enumerate(days, 1):
        day = _object(day, f"{name}: day {number}")
        found["days"].append({
            "label": _text(day.get("label"), f"{name}: day {number}: label", 20, required=True),
            "date": _text(day.get("date"), f"{name}: day {number}: date", 10),
            "symbol": _choice(day.get("symbol"), f"{name}: day {number}: symbol", WEATHER_SYMBOLS),
            "tmax": _real(day.get("tmax"), f"{name}: day {number}: tmax", -80, 60),
            "tmin": _real(day.get("tmin"), f"{name}: day {number}: tmin", -80, 60),
            "rain": _real(day.get("rain"), f"{name}: day {number}: rain", 0, 500),
            "wind": _real(day.get("wind"), f"{name}: day {number}: wind", 0, 400),
            "gust": _real(day.get("gust"), f"{name}: day {number}: gust", 0, 400),
        })
    if "map" == kind and not found["places"]:
        raise RenderError(f"{name}: a map needs at least one place.")
    if "days" == kind and not found["days"]:
        raise RenderError(f"{name}: a board of days needs at least one day.")
    return found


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


def _rectangle(value, name):
    if not isinstance(value, dict):
        raise RenderError(f"{name} must be an object with x, y, width and height.")
    found = {}
    for key in ("x", "y", "width", "height"):
        number = value.get(key)
        if isinstance(number, bool) or not isinstance(number, (int, float)) or not 0 < number < 1:
            raise RenderError(f"{name}.{key} must be a share of the picture between 0 and 1.")
        found[key] = float(number)
    return found


def _seconds(value, name):
    if isinstance(value, bool) or not isinstance(value, (int, float)) or not 0 <= value <= 24 * 3600:
        raise RenderError(f"{name} must be a number of seconds.")
    return float(value)


def _video(value, name, base, segment, before):
    value = _object(value, f"{name}: video")
    start, end = (_seconds(value.get(key), f"{name}: video.{key}") for key in ("start", "end"))
    if not 0 < end - start <= MAX_VIDEO_SECONDS:
        raise RenderError(f"{name}: the excerpt must have between 0 and {MAX_VIDEO_SECONDS} seconds.")
    if not isinstance(value.get("sound"), bool):
        raise RenderError(f"{name}: video.sound must be true or false.")
    volume = _number(value.get("volume", 100), f"{name}: video.volume")
    if not 0 < volume <= MAX_VOLUME:
        raise RenderError(f"{name}: video.volume must be between 1 and {MAX_VOLUME}.")
    cues = value.get("cues") or []
    if not isinstance(cues, list) or len(cues) > MAX_CUES:
        raise RenderError(f"{name}: video.cues must be a list of at most {MAX_CUES} entries.")
    found = []
    for cue in cues:
        cue = _object(cue, f"{name}: cue")
        begin, until = (_seconds(cue.get(key), f"{name}: cue.{key}") for key in ("start", "end"))
        text = _text(cue.get("text"), f"{name}: cue.text", 2000)
        if text and until > begin:
            found.append((begin, until, text))
    path = _asset(value.get("file"), f"{name}: video.file", base, _CLIP, "MP4 or WebM", MAX_VIDEO_BYTES)
    if not path:
        raise RenderError(f"{name}: video.file is required.")
    return OwnVideo(
        segment=segment,
        before=before,
        file=path,
        start=start,
        end=end,
        sound=value["sound"],
        volume=volume,
        fit=_choice(value.get("fit"), f"{name}: video.fit", VIDEO_FITS),
        title=_text(value.get("title"), f"{name}: video.title", 300, required=True),
        label=_text(value.get("label"), f"{name}: video.label", 500, required=True),
        cues=tuple(found),
    )


def _look(value, name, base):
    figure = value.get("figure") or ""
    if not isinstance(figure, str) or (figure and figure not in FIGURES):
        raise RenderError(f"{name}.figure must be one of: {', '.join(FIGURES)}.")
    mouth = value.get("mouth")
    eyes = value.get("eyes") or []
    if not isinstance(eyes, list) or len(eyes) > 2:
        raise RenderError(f"{name}.eyes must be a list of at most 2 rectangles.")
    return Look(
        image=_asset(value.get("image"), f"{name}.image", base),
        figure=figure,
        mouth=None if mouth is None else _rectangle(mouth, f"{name}.mouth"),
        eyes=tuple(_rectangle(eye, f"{name}.eyes") for eye in eyes),
        name=_text(value.get("name"), f"{name}.name", 200),
    )


def _voice(value, name, language):
    voice = value.get("voice") or ""
    match = _VOICE.fullmatch(voice) if isinstance(voice, str) else None
    if voice and not match:
        raise RenderError(f"{name}.voice is not a Piper voice name.")
    model, number = match.groups() if match else ("", None)
    speaker = value.get("speaker")
    if speaker is not None:
        speaker = _number(speaker, f"{name}.speaker")
    if number is not None:
        speaker = int(number)
    # A voice of another language would garble the text.
    if not model.startswith(language + "_"):
        model = VOICES.get(language) or EXTRA_VOICES.get(language)
        if number is not None:
            speaker = None
    if not model:
        raise RenderError(f"There is no voice for the language {language}; set {name}.voice.")
    scale = value.get("length_scale", 1.0)
    if isinstance(scale, bool) or not isinstance(scale, (int, float)) or not 0.5 <= scale <= 2:
        raise RenderError(f"{name}.length_scale must be between 0.5 and 2.")
    return Voice(model, speaker, float(scale))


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
    reel = label["kind"] == "reel"
    orientation = data.get("orientation", "portrait" if reel else "landscape")
    if orientation not in ORIENTATIONS:
        raise RenderError("orientation must be landscape or portrait.")
    # A reel is always an upright video.
    if reel and (orientation, media_format) != ("portrait", "video"):
        raise RenderError("A reel is a video in portrait orientation.")
    sources = _sources(data.get("sources"))

    presenter = _object(data.get("presenter"), "presenter")
    others = data.get("co_presenters") or []
    if not isinstance(others, list) or len(others) > MAX_CO_PRESENTERS:
        raise RenderError(f"co_presenters must be a list of at most {MAX_CO_PRESENTERS} entries.")
    people = [(presenter, "presenter")] + [(_object(other, "co_presenter"), "co_presenter") for other in others]
    presenters = tuple(_look(person, name, base) for person, name in people)

    entries = data.get("segments")
    if not isinstance(entries, list) or not 0 < len(entries) <= MAX_SEGMENTS:
        raise RenderError(f"segments must be a list of 1 to {MAX_SEGMENTS} entries.")
    segments, videos = [], []
    for number, entry in enumerate(entries, 1):
        entry = _object(entry, f"segment {number}")
        if entry.get("type") == "video":
            videos.append(_video(entry.get("video"), f"segment {number}", base, number - 1, len(segments)))
            continue
        if entry.get("type") not in SEGMENT_TYPES:
            raise RenderError(f"segment {number}: unknown type.")
        weather = _weather(entry.get("data"), f"segment {number}: data") if entry["type"] == "weather" else None
        event_id = _number(entry.get("event_id", 0), f"segment {number}: event_id")
        publishers, first_title = sources.get(event_id, ((), "")) if event_id else ((), "")
        segments.append(Segment(
            type=entry["type"],
            text=_text(entry.get("text"), f"segment {number}: text", MAX_TEXT, required=True),
            event_id=event_id,
            headline=_text(entry.get("headline"), f"segment {number}: headline", 300) or first_title,
            sources=publishers,
            image=_asset(entry.get("image"), f"segment {number}: image", base),
            presenter=_number(entry.get("presenter", 0), f"segment {number}: presenter"),
            scene=_choice(entry.get("scene"), f"segment {number}: scene", ("",) + SCENES),
            # Only an ornament, so an unknown one is left out.
            insert=entry.get("insert") if entry.get("insert") in INSERTS else "",
            hold=_hold(entry.get("hold")),
            audio=_asset(entry.get("audio"), f"segment {number}: audio", base, _AUDIO, "WAV", MAX_AUDIO_BYTES),
            weather=weather,
        ))
        if segments[-1].presenter >= len(presenters):
            raise RenderError(f"segment {number}: there is no such presenter.")
    if len(videos) > MAX_VIDEOS or (videos and reel):
        raise RenderError(f"An episode has at most {MAX_VIDEOS} own videos, a reel none.")
    if not segments:
        raise RenderError("There is nothing to speak.")
    if sum(len(s.text) for s in segments) > MAX_TOTAL_TEXT:
        raise RenderError("The spoken text is too long for one job.")
    disclosure.check_spoken(" ".join(s.text for s in segments), label)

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
        presenters=presenters,
        background_color=_color(studio.get("background_color"), "studio.background_color", "#13243a"),
        accent_color=_color(studio.get("accent_color"), "studio.accent_color", "#19b9b0"),
        voices=tuple(_voice(person, name, language) for person, name in people),
        format=media_format,
        orientation=orientation,
        segments=tuple(segments),
        disclosure=label,
        reel=reel,
        presenter_position=_choice(studio.get("presenter_position"), "studio.presenter_position", PRESENTER_POSITIONS),
        source_position=_choice(studio.get("source_position"), "studio.source_position", SOURCE_POSITIONS),
        subtitle_position=_choice(studio.get("subtitle_position"), "studio.subtitle_position", SUBTITLE_POSITIONS),
        intro=_asset(studio.get("intro"), "studio.intro", base, _CLIP, "MP4 or WebM", MAX_CLIP_BYTES),
        outro=_asset(studio.get("outro"), "studio.outro", base, _CLIP, "MP4 or WebM", MAX_CLIP_BYTES),
        jingle=_asset(studio.get("jingle"), "studio.jingle", base, _JINGLE, "MP3, M4A, WAV or Ogg"),
        scenes=_scenes(studio.get("scenes"), base),
        breaking=_text(data.get("breaking"), "breaking", 40),
        videos=tuple(videos),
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
