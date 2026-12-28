=== Autonewshost ===
Contributors: ploeffler
Tags: news, fact check, ai, aggregator
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Checks news across sources and turns the checked events into news shows with virtual presenters and a mandatory AI disclosure.

== Description ==

Autonewshost collects reports from your sources, groups them into events, checks them across sources and publishes posts with a rating. This part came from the plugin Cross-Source Fact Check and runs while that plugin is not active.

From checked events it makes news shows: script, speech or video, subtitles, sources and a mandatory AI disclosure. A newsroom can run with virtual staff only, or people can approve every episode.

Requirements:

* For shows and episodes, for now: Cross-Source Fact Check 2.1.0 or newer, installed and active, with an AI connection. While it is active, it also does the collecting and checking.
* PHP 8.1 or newer with the zip extension.
* For rendering: an OpenHands connection in Cross-Source Fact Check, or Piper (and FFmpeg for MP3 or video) on your server.
* A reliable cron, e.g. a system cron running `wp cron event run --due-now` every minute.

What it does:

* Newsrooms with virtual staff, show templates and schedules, including breaking news editions.
* Script writing with a check against the sources, and approval by rules, by people or both.
* Audio and video with subtitles, studio design, simple avatars and short videos (reels).
* Episode pages with sources, podcast and video feeds, archive, Telegram, Mastodon, Bluesky and YouTube.
* Cost limits, statistics, maintenance with retention, export and import.

This is a development version. The interface is in English. Full documentation (German) is in the folder `docs/` of the repository: https://github.com/ploeffler/autonewshost/tree/main/docs

== External services ==

Depending on the setup, data leaves your site as follows:

* While Cross-Source Fact Check is not active, Autonewshost fetches the sources you add and uses only the services you set up under Connections (AI providers, web search, image services) with your keys and your daily limits. The settings page names each service with the data it receives and links its terms and privacy policy.

* The AI connection configured in Cross-Source Fact Check receives title, summary and claims of an event to write the script, and the script for the optional second review. Terms and privacy policy are those of the service you chose.
* OpenHands (via Cross-Source Fact Check), if used for rendering, receives the script, the show title, the presenter name, the source list and the render scripts. https://www.openhands.dev/tos and https://www.openhands.dev/privacy
* Telegram (api.telegram.org), only for shows with the channel "Telegram" and a bot token and chat set: chat id, media file or link to it, show title and time, headlines, source names, link and AI disclosure. https://telegram.org/tos and https://telegram.org/privacy
* Mastodon or a compatible server, only if you set up and switch on this channel: your access token, post text, link, AI disclosure and the media file of the episode go to the server address you entered. Terms and privacy policy are those of that server, for example https://mastodon.social/terms-of-service and https://mastodon.social/privacy-policy
* Bluesky (the server you entered, usually bsky.social, and video.bsky.app for videos), only if you set up and switch on this channel: your handle and app password (to your server only), post text, link, AI disclosure and short videos. https://bsky.social/about/support/tos and https://bsky.social/about/support/privacy-policy
* YouTube (Google, *.googleapis.com), only if you set up and switch on this channel: your OAuth client and refresh token, the video, title, description and AI disclosure. https://www.youtube.com/t/terms, https://developers.google.com/youtube/terms/api-services-terms-of-service and https://policies.google.com/privacy
* An external avatar service, only if you install a driver for one (the plugin brings none), enter its key and a daily limit and switch it on: the script, language, show title, presenter name, voice identifier and possibly the presenter picture, and the AI disclosure. The settings page links the privacy policy of the service.
* GitHub (api.github.com and github.com), only in the build distributed through GitHub, never in the WordPress.org build: it asks for the latest release of the plugin and downloads it when you update. The server sends its IP address and no content. https://docs.github.com/en/site-policy/github-terms/github-terms-of-service and https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* Setting up the render environment downloads packages from the Linux distribution and PyPI (https://pypi.org/policy/privacy-notice/) and voices from Hugging Face (https://huggingface.co/privacy). No content is sent.

Feeds of shows with the channel "Feed" are public on your own site.

Visitors of your site load nothing from other servers because of this plugin.

== Installation ==

1. For shows: install and activate Cross-Source Fact Check and set up an AI connection.
2. Install the ZIP file of the plugin (it includes the render scripts in `worker/`). From a copy of the repository instead: upload `plugin/autonewshost` to `wp-content/plugins/` and copy the folder `worker/` into it.
3. Activate the plugin.
4. Under Autonewshost, check the newsroom, add a show and a schedule.
5. Before the first OpenHands run, set a limit of calls per day on the OpenHands connection in Cross-Source Fact Check.

== Frequently Asked Questions ==

= Do I need OpenHands? =

No. Scripts need an AI connection in Cross-Source Fact Check. Audio and video can also be made with Piper and FFmpeg on your own server.

= Does it work without people? =

Yes. A newsroom can run with virtual staff only. You can require a human approval per show at any time.

= Can I switch off the AI disclosure? =

No.

= What is removed when I delete the plugin? =

Nothing, unless "Remove data when uninstalling the plugin" is on. It then removes everything the plugin has created: tables, roles, settings, stored scripts, newsrooms, staff, shows, schedules, episode posts, generated media files and the internal service accounts. Images you uploaded yourself and an archive page stay.

== Screenshots ==

1. Episode page with the video, subtitles, chapters, sources and the AI disclosure.
2. Settings of a show.
3. Costs and limits per show.

== Changelog ==

= 1.0.0 =
* First release.
* Newsrooms with virtual staff, show templates, schedules, script writing, approval, rendering with OpenHands or on the own server, episode pages, podcast and video feeds, archive, Telegram, cost limits, maintenance with retention, export and import.
* Studio design with a setup wizard, presenters and avatars, more languages, reels, social media channels (Mastodon, Bluesky, YouTube) and statistics.
* Release ZIP with the render scripts and, in the GitHub build, updates from GitHub releases.
