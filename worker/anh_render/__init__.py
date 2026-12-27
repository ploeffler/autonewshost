"""anh-render: turns a render job into audio, video and subtitles.

Part of autonewshost. GPL-3.0-or-later.
The package never opens a network connection; delivering the result is the
caller's job (Factchecker uploads or fetches the one result file).
"""

__version__ = "0.1.0"


class RenderError(Exception):
    """A job cannot be rendered; the message is safe to show to the user."""
