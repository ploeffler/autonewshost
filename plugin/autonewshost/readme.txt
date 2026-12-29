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

Autonewshost collects reports from your sources, groups them into events, checks them across sources and publishes posts with a rating. From the checked events it makes news shows: script, speech or video, subtitles, sources and a mandatory AI disclosure. A newsroom can run with virtual staff only, or people can approve every episode.

What it does:

* Collects feeds and other sources per newsroom, checks reports across sources and publishes posts with rating, claims and evidence.
* Editorial system in the frontend (`/redaktion/`) for stories, shows, sources, team and statistics. The WordPress admin area holds what concerns the whole site: connections, run, website, maintenance.
* Newsrooms with virtual staff, show templates and schedules, including breaking news editions.
* Script writing with a check against the sources, and approval by rules, by people or both.
* Audio and video with subtitles, studio design, simple avatars and short videos (reels).
* Episode pages with sources, podcast and video feeds, archive, Telegram, Mastodon, Bluesky and YouTube.
* Cost limits, statistics, maintenance with retention, export and import.

Requirements:

* PHP 8.1 or newer with the extensions zip and openssl.
* An AI connection with your own key or your own server, and a daily limit.
* For rendering: an OpenHands connection, or Piper (and FFmpeg for MP3 or video) on your server.
* A reliable cron, e.g. a system cron running `wp cron event run --due-now` every minute.

The collecting and checking came from the plugin Cross-Source Fact Check. That plugin is not required. If it is still active, this part of Autonewshost rests; its data can be taken over under AutoNewsHost > Maintenance > Migration.

This is a development version. The interface is in English and German. Full documentation (German) is in the folder `docs/` of the repository: https://github.com/ploeffler/autonewshost/tree/main/docs

== External services ==

Without a source or a connection you set up, no content leaves your site. Depending on the setup, data is sent as follows:

Collecting and checking:

* Websites of the sources you add, and pages found by a web search: the plugin fetches feeds, robots.txt, article pages and images. They receive the IP address of your server and the name of the plugin. Their own terms apply.
* OpenAI (api.openai.com), if you set up a connection: your key, titles and texts of collected reports, source names, claims, scripts, and picture descriptions made from the headline and section if you use it for pictures. https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy
* Anthropic (api.anthropic.com), if you set up a connection: your key, titles and texts of collected reports, source names, claims and scripts. https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy
* Another server compatible with OpenAI, or Ollama, at the address you enter: the same data. Terms and privacy policy are those of that server.
* OpenHands (app.all-hands.dev or your own server), if you set up a connection: the same data when it is used for checking or scripts; when it is used for rendering, the script, the show title, the presenter name and picture, the source list and the render scripts. https://www.openhands.dev/tos and https://www.openhands.dev/privacy
* Tavily (api.tavily.com, mcp.tavily.com), if you set up a connection: your key, addresses of article and front pages and, as a connector, the search terms your AI service writes. https://www.tavily.com/terms and https://www.tavily.com/privacy
* Yep (platform.yep.com), if you set up a connection: your key, the search terms, language, country and domains of a news search source and, as a connector, the search terms your AI service writes. https://platform.yep.com/terms-of-service and https://platform.yep.com/privacy-policy
* Apify (api.apify.com, mcp.apify.com), if you set up a connection: your key, addresses of article pages and, as a connector, the search terms your AI service writes. https://docs.apify.com/legal/terms-and-conditions and https://docs.apify.com/legal/privacy-policy
* fal.ai (fal.run and fal.ai), if you set up a connection for pictures: your key and a picture description made from the headline and section. https://fal.ai/terms and https://fal.ai/privacy
* Connectors (MCP) you add yourself: the queries of the check go to the address you enter. Terms and privacy policy are those of that server.
* Wikimedia Commons and Wikidata, if the search for free pictures is on: search terms (place and institution only), the address of your site and a contact address. By default that is the admin email address; you can enter another one in the picture settings. https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use and https://foundation.wikimedia.org/wiki/Policy:Privacy_policy
* Display sites (your own other WordPress sites), only if you connect them: the posts with pictures, sources and ratings.

Shows and distribution:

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

1. Install the ZIP file of the plugin (it includes the render scripts in `worker/`) and activate it.
2. Open the setup from the notice on the dashboard. It leads through the AI connection with a daily limit, sources, a presenter, a show and the first episode.
3. Set up a reliable cron.
4. Before the first OpenHands run, set a limit of calls per day on the OpenHands connection under AutoNewsHost > Connections.

== Frequently Asked Questions ==

= Do I need OpenHands? =

No. Texts and scripts need any of the AI connections. Audio and video can also be made with Piper and FFmpeg on your own server.

= Does it work without people? =

Yes. A newsroom can run with virtual staff only. You can require a human approval per show at any time.

= Do I need the plugin Cross-Source Fact Check? =

No. If you used it before, its data can be taken over under AutoNewsHost > Maintenance > Migration.

= Can I switch off the AI disclosure? =

No.

= What is removed when I delete the plugin? =

Nothing, unless "Remove data when uninstalling the plugin" is on. It then removes everything the plugin has created: tables, roles, settings, stored scripts, newsrooms, staff, sources, shows, schedules, episode posts, generated media files and the internal service accounts. Images you uploaded yourself and an archive page stay.

== Screenshots ==

1. Episode page with the video, subtitles, chapters, sources and the AI disclosure.
2. Settings of a show.
3. Costs and limits per show.

== Changelog ==

= Unreleased =
* Collecting, checking and publishing of reports is part of the plugin; Cross-Source Fact Check is no longer required and its data can be taken over.
* Editorial system in the frontend with stories, shows, newsrooms, sources and statistics; setup in five steps.
* One page with four tabs in the WordPress admin area.
* German translation.
* Security: texts from sources no longer trigger shortcodes; access data in feed addresses is only shown to people who may edit the source; downloads of pictures are limited in size.
* Without an OpenHands connection the renderer on the own server makes an episode at once instead of after five minutes.

= 1.0.0 =
* First release.
* Newsrooms with virtual staff, show templates, schedules, script writing, approval, rendering with OpenHands or on the own server, episode pages, podcast and video feeds, archive, Telegram, cost limits, maintenance with retention, export and import.
* Studio design with a setup wizard, presenters and avatars, more languages, reels, social media channels (Mastodon, Bluesky, YouTube) and statistics.
* Release ZIP with the render scripts and, in the GitHub build, updates from GitHub releases.
