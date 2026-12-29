"""Mandatory AI disclosure.

Same texts as ``plugin/autonewshost/src/Disclosure/Label.php``; a test keeps
both in step. The worker builds the label itself, so no job can change, empty
or switch off what is burned into the picture and written into the result.
"""

from anh_render import RenderError

KINDS = ("episode", "reel")

TEXTS = {
    "de": {
        "short": "Automatisch erstellt mit KI-Unterstützung.",
        "short_auto": "Automatisch erstellt und freigegeben, mit KI-Unterstützung.",
        "overlay": "KI-erzeugt",
        "overlay_auto": "KI-erzeugt: automatisch erstellt und freigegeben",
        "media": "Stimme und gezeigte Moderationsfiguren sind synthetisch und stellen keine echten Personen dar. Inhalte können Fehler enthalten.",
    },
    "en": {
        "short": "Created automatically with AI assistance.",
        "short_auto": "Created and approved automatically, with AI assistance.",
        "overlay": "AI-generated",
        "overlay_auto": "AI-generated: created and approved automatically",
        "media": "Voice and presenters shown are synthetic and do not depict real people. The content may contain errors.",
    },
}


def virtual(name, language):
    """How a presenter is named, as Staff\\Speaker::label() does; ``language`` is that of the disclosure."""
    return f"{name} ({'virtuell' if language == 'de' else 'virtual'})"


def language_of(language):
    """The language of the disclosure for content in this language, as Label::for() picks it."""
    return "de" if language.startswith("de") else "en"


def label(language, auto_approved, kind="episode"):
    """The array ``Disclosure\\Label::for()`` returns for an episode or reel."""
    texts = TEXTS[language]
    short = texts["short_auto" if auto_approved else "short"]
    return {
        "kind": kind,
        "language": language,
        "auto_approved": auto_approved,
        "short": short,
        "description": short + " " + texts["media"],
        "subtitle": short,
        "overlay": texts["overlay_auto" if auto_approved else "overlay"],
        "spoken": short,
        "metadata": {
            "anh_ai_generated": "true",
            "anh_ai_label": short,
            "anh_auto_approved": "true" if auto_approved else "false",
        },
    }


def check(job_disclosure, expected):
    """The disclosure sent with the job must be the genuine one."""
    if job_disclosure != expected:
        raise RenderError("The disclosure in the job is missing or altered.")


def check_spoken(text, expected):
    """Listeners of the audio must hear the label."""
    if expected["spoken"] not in text:
        raise RenderError("The spoken text does not contain the AI disclosure.")
