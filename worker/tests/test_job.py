import pytest

from anh_render import RenderError, job


def test_example_job(data, tmp_path):
    parsed = job.parse(data, tmp_path)
    story = parsed.segments[1]
    assert parsed.auto_approved and parsed.format == "video"
    assert story.sources == ("Beispielblatt", "Musterfunk")
    assert story.headline.startswith("Beispielstadt")


@pytest.mark.parametrize("change", [
    lambda d: d.pop("disclosure"),
    lambda d: d["disclosure"].update(overlay=""),
    lambda d: d.update(version=2),
    lambda d: d.update(language="x!"),
    lambda d: d.update(format="gif"),
    lambda d: d.update(segments=[]),
    lambda d: d["segments"][0].update(text=""),
    lambda d: d["segments"][0].update(type="advert"),
    lambda d: d.update(segments=[d["segments"][1]]),  # nobody would hear the label
    lambda d: d["presenter"].update(voice="../../etc/passwd"),
    lambda d: d.update(studio={"background": "../secret.png"}),
    lambda d: d.update(studio={"background": "/etc/passwd"}),
    lambda d: d.update(studio={"background": "missing.png"}),
    lambda d: d.update(studio={"accent_color": "red"}),
])
def test_bad_jobs_are_refused(data, tmp_path, change):
    change(data)
    with pytest.raises(RenderError):
        job.parse(data, tmp_path)


def test_link_out_of_the_job_folder_is_refused(data, tmp_path):
    (tmp_path / "logo.png").symlink_to("/etc/hostname")
    data["station"]["logo"] = "logo.png"
    with pytest.raises(RenderError):
        job.parse(data, tmp_path)


def test_the_hold_of_a_rule_is_read(data, tmp_path):
    data["segments"][0]["hold"] = 6.5
    assert job.parse(data, tmp_path).segments[0].hold == 6.5


@pytest.mark.parametrize("value", [None, "sechs", -2, True, float("nan")])
def test_a_hold_that_is_no_number_leaves_the_picture_as_it_is(data, tmp_path, value):
    data["segments"][0]["hold"] = value
    assert job.parse(data, tmp_path).segments[0].hold == 0.0


def test_a_hold_is_kept_in_reach(data, tmp_path):
    data["segments"][0]["hold"] = 500
    assert job.parse(data, tmp_path).segments[0].hold == job.MAX_HOLD
