=== Autonewshost ===
Contributors: ploeffler
Tags: news, fact check, ai, aggregator
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Checks news across sources and turns the checked events into news shows with virtual presenters and a mandatory AI disclosure.

== Description ==

Autonewshost collects reports from your sources, groups them into events, checks them across sources and publishes posts with a rating. From the checked events it makes news shows: script, speech or video, subtitles, sources and a mandatory AI disclosure. A newsroom can run with virtual staff only, or people can approve every episode.

What it does:

* Collects feeds and other sources per newsroom, checks reports across sources and publishes posts with rating, claims and evidence.
* Editorial system in the frontend (`/redaktion/`) for stories, shows, sources, team and statistics. The WordPress admin area holds what concerns the whole site: connections, run, website, maintenance.
* Newsrooms with virtual staff, show templates and schedules, including breaking news editions.
* Show types beyond the news: topic show, press review, expert talk and a virtual discussion of documented positions, with up to four presenters.
* Script writing with a check against the sources, and approval by rules, by people or both. Each newsroom has its own style; an AI can help to describe it.
* Audio and video with subtitles, studio design with several scenes, simple avatars and short videos (reels).
* Presenters made step by step: looks, clothing, voice and a test video. Studio scenes and start pictures can be made with your fal.ai account; the price is shown before every order.
* Own videos: upload, check and approve them, and play them as a part of an episode. The source is shown, and they never count as evidence.
* Prepared breaking news: a deputy presenter, a cost reserve, and the text appears if the video takes too long.
* Episode pages with sources, podcast and video feeds, archive, Telegram, Mastodon, Bluesky and YouTube.
* A page "Shows" with player and playlist: block "Shows with playlist" or shortcode `[anh_sendungen]`.
* An optional style for the website, and suggestions for style and newsroom read from your existing website.
* Cost limits, statistics, maintenance with retention, export and import.

Requirements:

* PHP 8.1 or newer with the extensions zip and openssl.
* An AI connection with your own key or your own server, and a daily limit.
* For rendering: an OpenHands connection, or Piper (and FFmpeg for MP3 or video) on your server.
* A reliable cron, e.g. a system cron running `wp cron event run --due-now` every minute.

The collecting and checking came from the plugin Cross-Source Fact Check. That plugin is not required. If it is still active, this part of Autonewshost rests; its data can be taken over under AutoNewsHost > Maintenance > Migration.

The interface is in English and German. Full documentation (German) is in the folder `docs/` of the repository: https://github.com/ploeffler/autonewshost/tree/main/docs

== External services ==

Without a source or a connection you set up, no content leaves your site. Depending on the setup, data is sent as follows:

Collecting and checking:

* Websites of the sources you add, and pages found by a web search: the plugin fetches feeds, robots.txt, article pages and images. They receive the IP address of your server and the name of the plugin. Their own terms apply.
* OpenAI (api.openai.com), if you set up a connection: your key, titles and texts of collected reports, source names, claims, scripts, and picture descriptions made from the headline and section if you use it for pictures. https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy
* Anthropic (api.anthropic.com), if you set up a connection: your key, titles and texts of collected reports, source names, claims and scripts. https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy
* Google Gemini (generativelanguage.googleapis.com), if you set up a connection: your key, titles and texts of collected reports, source names, claims and scripts. https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy
* OpenRouter (openrouter.ai), if you set up a connection: the same data. OpenRouter passes it on to the provider of the model you choose. If you sign in there instead of entering a key, your browser opens openrouter.ai and hands over the return address of your site. https://openrouter.ai/terms and https://openrouter.ai/privacy
* Another server compatible with OpenAI, or Ollama, at the address you enter: the same data. Terms and privacy policy are those of that server.
* OpenHands (app.all-hands.dev or your own server), if you set up a connection: the same data when it is used for checking or scripts; when it is used for rendering (you can switch that off with "Use for videos"), the script, the show title, the presenter name and picture, the source list, the render scripts and, if the episode contains one of your own videos, the chosen part of it (the whole file if your server has no FFmpeg). https://www.openhands.dev/tos and https://www.openhands.dev/privacy
* When you save a connection to OpenAI, Anthropic, Google Gemini, OpenRouter or OpenHands, your key goes to the same service to check it, without reports. After that the plugin prepares a session at OpenHands by itself, also without reports.
* Tavily (api.tavily.com, mcp.tavily.com), if you set up a connection: your key, addresses of article and front pages and, as a connector, the search terms your AI service writes. https://www.tavily.com/terms and https://www.tavily.com/privacy
* Yep (platform.yep.com), if you set up a connection: your key, the search terms, language, country and domains of a news search source and, as a connector, the search terms your AI service writes. The button "Test search" sends only the word "news". https://platform.yep.com/terms-of-service and https://platform.yep.com/privacy-policy
* Apify (api.apify.com, mcp.apify.com), if you set up a connection: your key, addresses of article pages and, as a connector, the search terms your AI service writes. https://docs.apify.com/legal/terms-and-conditions and https://docs.apify.com/legal/privacy-policy
* fal.ai (queue.fal.run, api.fal.ai, rest.fal.ai, mcp.fal.ai and fal.media), if you set up a connection. https://fal.ai/terms and https://fal.ai/privacy. It receives your key and
 * for pictures of posts: a picture description made from the headline and section;
 * for studio scenes, start pictures and pictures of presenters, only when someone orders them: the description with the style of the station and the chosen visual style or your own text for it, and the pictures used as a template (studio, presenter);
 * for a LoRA of a presenter: the file you uploaded (fal.ai is asked to delete it after 3 hours) or the address you entered;
 * for the library of your fal.ai account, only on click: picture, name and description of a studio scene. These pictures are uploaded without an expiry date, and anyone who knows their address can open them;
 * for the permanent storage in the library of your fal.ai account, only if you switch on "Keep studios and people at fal" in the connection (off by default): names, looks and pictures of the presenters and other staff of all newsrooms, names, descriptions and pictures of all studios and scenes, start pictures, the names of the newsrooms and shows and, if fal.ai is your avatar service, the voice chosen there for each presenter with speed, pitch and mood. This happens when you switch it on and after every change, without a click. Pictures of real people go there only if their consent is confirmed, their voice only with a consent of its own. The pictures have no expiry date, anyone who knows their address can open them, and the plugin never deletes anything at fal.ai;
 * for the prices, for checking the avatar service, and for characters, collections and earlier sound orders of your account: requests without content. While an administrator looks at them, the browser loads the preview pictures and sounds from fal.media.
* Connectors (MCP) you add yourself: the queries of the check go to the address you enter. Terms and privacy policy are those of that server.
* Wikimedia Commons and Wikidata, if the search for free pictures is on: search terms (place and institution only), the address of your site and a contact address. By default that is the admin email address; you can enter another one in the picture settings. https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use and https://foundation.wikimedia.org/wiki/Policy:Privacy_policy
* The website you enter for suggestions about style and newsroom, only on click of an administrator: the plugin fetches its pages, stylesheets and pictures. On a second click the texts of these pages go to your AI service, with OpenAI and Anthropic also up to three pictures.
* Display sites (your own other WordPress sites), only if you connect them: the posts with pictures, sources and ratings.

Shows and distribution:

* Telegram (api.telegram.org), only for shows with the channel "Telegram" and a bot token and chat set: chat id, media file or link to it, show title and time, headlines, source names, link and AI disclosure. The button "Test Telegram" sends a short message with the name of the website or newsroom. The button "Search channels" reads the recent events of your bot, including messages, and keeps only number, name and kind of its channels and groups. https://telegram.org/tos and https://telegram.org/privacy
* Mastodon or a compatible server, only if you set up and switch on this channel: your access token, post text, link, AI disclosure and the media file of the episode go to the server address you entered. Terms and privacy policy are those of that server, for example https://mastodon.social/terms-of-service and https://mastodon.social/privacy-policy
* Bluesky (the server you entered, usually bsky.social, and video.bsky.app for videos), only if you set up and switch on this channel: your handle and app password (to your server only), post text, link, AI disclosure and short videos. https://bsky.social/about/support/tos and https://bsky.social/about/support/privacy-policy
* YouTube (Google, *.googleapis.com), only if you set up and switch on this channel: your OAuth client and refresh token, the video, title, description and AI disclosure. https://www.youtube.com/t/terms, https://developers.google.com/youtube/terms/api-services-terms-of-service and https://policies.google.com/privacy
* fal.ai as avatar service (queue.fal.run, rest.fal.ai, fal.media), built in and off by default; only if you choose it, enter prices and a daily limit and switch it on: the sound with the whole script, the presenter or start picture, a description of the movement with the language, and the chosen voice with speed, pitch and mood; the script itself if fal.ai speaks it (when your server cannot, or if you switch that on for a presenter) and with the model MiniMax H3 Max. fal.ai passes the data on to the provider of the model (HeyGen, Kling or MiniMax). Uploaded and generated files can be opened by anyone who knows their address; the plugin asks fal.ai to delete picture and sound after one day (pictures stay if you switched on the permanent storage above). https://fal.ai/terms and https://fal.ai/privacy
* Another external avatar service, only if you install a driver for it, enter its key and a daily limit and switch it on: the script, language, show title, presenter name, voice identifier and possibly the presenter picture, and the AI disclosure. The settings page links the privacy policy of the service.
* GitHub (api.github.com and github.com), only in the build distributed through GitHub, never in the WordPress.org build: it asks for the latest release of the plugin and downloads it when you update. The server sends its IP address and no content. https://docs.github.com/en/site-policy/github-terms/github-terms-of-service and https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* Setting up the render environment downloads packages from the Linux distribution and PyPI (https://pypi.org/policy/privacy-notice/) and voices from Hugging Face (https://huggingface.co/privacy). No content is sent.

Feeds of shows with the channel "Feed" are public on your own site.

Invitations to a newsroom are sent by e-mail through the mail system of your WordPress, only when someone sends one: address, role, newsroom, the message and the name of the person who invites.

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

Nothing, unless "Remove data when uninstalling the plugin" is on. It then removes everything the plugin has created: tables, roles, settings, stored scripts, newsrooms, staff, sources, shows, schedules, episode posts, generated media files, uploaded own videos and the internal service accounts. Images you uploaded yourself and an archive page stay.

== Screenshots ==

1. Episode page with the video, subtitles, chapters, sources and the AI disclosure.
2. Settings of a show.
3. Costs and limits per show.

== Changelog ==

= 1.4 =
* Visual styles: 14 styles with example pictures, or your own words, for a show and for a single person.
* Roles per newsroom: one person can have different roles in different newsrooms. Everybody keeps the rights they had.
* Chief editors may assign people and roles in their newsroom, once an administrator allows it, and never with more rights than their own.
* Invite people by e-mail: they accept with a link, with or without an account, and get one role in one newsroom.
* Voice per person at the avatar service: speed, pitch and mood, if wanted also when this server can speak itself.
* If keeping people at fal is switched on, their voice is kept there too and can be taken over in another newsroom; real people need a consent of their own for it. This starts with the first daily run after the update. If you do not want that, switch off "Keep studios and people at fal" before updating.
* Telegram: paste the link of a post instead of a chat number, or let the plugin find the channels of the bot.
* Connections: free check of the avatar service; test search for Yep, one paid search per click.
* OpenHands: free models start without credit; a missing credit is named at the episode; a connection can be kept out of video making.

= 1.3 =
* Connect an AI in the setup: a card for each provider with costs, free tier and a guide to the key; the key is checked on saving.
* Google Gemini and OpenRouter as further AI providers; OpenRouter also by signing in, without copying a key.
* OpenHands is set up with one button; a model that is gone or costs credit is reported and never changed on its own.
* Optional, off by default: people, studios, scenes and start pictures are kept permanently in your library at fal, and videos use the kept pictures instead of uploading them again. Nothing is deleted at fal.
* Real people are kept there only with a confirmed consent.
* Link an existing character from fal with a person, without a second entry.

= 1.2.5 =
* "Test Telegram" next to every field for a Telegram chat: checks the chat before saving and says what to do next.
* Pictures from fal for people too, from characters and collections, with a visible entry on the pages of people and studios and in the newsroom.
* An episode that waits for a missing voice, picture or price of the avatar service continues once it is added, and the reason is shown. Clips that are already paid for are kept.
* Episodes that had already failed for this reason in 1.2 do not recover on their own: withdraw the approval and approve again.
* An episode that cannot be made because of a limit ends after 7 days, breaking news after one day.

= 1.2 =
* New kinds of shows: press review, themed show, expert talk and a virtual discussion that only repeats documented positions; several presenters with their own voices.
* Avatar service: episodes from single clips, checked automatically; faulty clips are replaced. Start pictures in 16:9 and 9:16.
* fal: take over figures, studios and LoRA files, create an anchor step by step, studio scenes.
* Breaking news can be prepared with a deputy and falls back to sound or text.
* Own videos can be uploaded, approved and shown in episodes with source and label.
* Several newsrooms with their own Telegram bots, social media accounts and AI connection for writing.
* Page "Shows" with a playlist; posts name the show they were in; Autonewshost style and colour schemes for Blocksy, optionally for the editorial system.
* Setup in eight steps with a preparation list; suggestions from the existing website, taken over only after confirmation.
* New sources load the article text by default; the choice is shown when sources are added.
* Complete German translation.
* The database is updated automatically; existing shows, channels and designs keep working as before.

= 1.1.0 =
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
