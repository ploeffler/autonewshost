=== Autonewshost ===
Contributors: ploeffler
Tags: news, fact check, ai, aggregator
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: cross-source-fact-check
Stable tag: 0.3.0-dev
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Turns checked events of Cross-Source Fact Check into news content.

== Description ==

Autonewshost turns checked events of the plugin Cross-Source Fact Check into news shows: script, speech or video, subtitles, sources and a mandatory AI disclosure. A newsroom can run with virtual staff only, or people can approve every episode.

Requirements:

* Cross-Source Fact Check 2.1.0 or newer, installed and active, with an AI connection.
* PHP 8.1 or newer with the zip extension.
* For rendering: an OpenHands connection in Cross-Source Fact Check, or Piper (and FFmpeg for MP3 or video) on your server.
* A reliable cron, e.g. a system cron running `wp cron event run --due-now` every minute.

This is a development version. The interface is in English. Full documentation (German) is in the folder `docs/` of the repository: https://github.com/ploeffler/autonewshost/tree/main/docs

== External services ==

Autonewshost holds no keys of its own. Depending on the setup, data leaves your site as follows:

* The AI connection configured in Cross-Source Fact Check receives title, summary and claims of an event to write the script, and the script for the optional second review. Terms and privacy policy are those of the service you chose.
* OpenHands (via Cross-Source Fact Check), if used for rendering, receives the script, the show title, the presenter name, the source list and the render scripts. https://www.openhands.dev/tos and https://www.openhands.dev/privacy
* Telegram (api.telegram.org), only for shows with the channel "Telegram" and a bot token and chat set: chat id, media file or link to it, show title and time, headlines, source names, link and AI disclosure. https://telegram.org/tos and https://telegram.org/privacy
* Setting up the render environment downloads packages from the Linux distribution and PyPI (https://pypi.org/policy/privacy-notice/) and voices from Hugging Face (https://huggingface.co/privacy). No content is sent.

Feeds of shows with the channel "Feed" are public on your own site.

Visitors of your site load nothing from other servers because of this plugin.

== Installation ==

1. Install and activate Cross-Source Fact Check and set up an AI connection.
2. Upload the folder `autonewshost` to `wp-content/plugins/`. Copy the folder `worker/` of the repository into it (needed for rendering with OpenHands).
3. Activate the plugin.
4. Under Autonewshost, check the newsroom, add a show and a schedule.
5. Before the first OpenHands run, set a limit of calls per day on the OpenHands connection in Cross-Source Fact Check.

== Frequently Asked Questions ==

= Can I switch off the AI disclosure? =

No.

= What is removed when I delete the plugin? =

Nothing, unless "Remove data when uninstalling the plugin" is on. It then removes everything the plugin has created: tables, roles, settings, stored scripts, newsrooms, staff, shows, schedules, episode posts, generated media files and the internal service accounts. Images you uploaded yourself and an archive page stay.

== Changelog ==

= 0.3.0-dev =
* Newsrooms with virtual staff, show templates, schedules, script writing, approval, rendering with OpenHands or on the own server, episode pages, podcast and video feeds, archive, Telegram, cost limits, maintenance with retention, export and import.
