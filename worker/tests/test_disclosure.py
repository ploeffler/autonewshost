import re
from pathlib import Path

import pytest

from anh_render import RenderError, disclosure

LABEL_PHP = Path(__file__).resolve().parents[2] / "plugin/autonewshost/src/Disclosure/Label.php"


def test_texts_match_the_plugin():
    source = LABEL_PHP.read_text(encoding="utf-8")
    for language, texts in disclosure.TEXTS.items():
        block = re.search(rf"'{language}' => array\((.*?)\n\t\t\),", source, re.S).group(1)
        found = dict(re.findall(r"'(\w+)'\s*=> '([^']*)'", block))
        assert {key: found[key] for key in texts} == texts


@pytest.mark.parametrize("change", [{"overlay": ""}, {"short": "x"}, {"metadata": {}}])
def test_altered_disclosure_is_refused(change):
    genuine = disclosure.label("de", False)
    with pytest.raises(RenderError):
        disclosure.check({**genuine, **change}, genuine)
