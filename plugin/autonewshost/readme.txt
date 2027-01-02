=== Autonewshost ===
Contributors: ploeffler
Tags: news, fact check, ai, aggregator
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.6.7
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
* Clips of a single story, without a show or an episode: script, price, order, approval. 15 seconds by default (10 to 20), 9:16 with 16:9 as a choice. A released clip goes into the post and, if you tick them, to the social channels.
* Counter research: a virtual "deep search" role looks for further reports on a story, counts only full texts of public pages and never networks, forums or press release portals. Allowed and blocked domains per newsroom, a daily limit for the newsroom and for the site.
* A weekly newsletter from published posts only, with a minimum number of topics and a human approval. It is handed over to MailPoet, Newsletter or FluentCRM, and it also exists as a page and as a feed.
* Presenters made step by step: looks, clothing, voice and a test video. Studio scenes and start pictures can be made with your fal.ai account; the price is shown before every order. Start pictures take a pose per show and per picture, another picture of the studio as the room, and a posture taken from an existing picture.
* Existing pictures for start pictures and studio scenes: the start pictures of the person, the studio pictures, the media library (with the right to upload) or fal (administrators).
* Own videos: upload, check and approve them, and play them as a part of an episode. The source is shown, and they never count as evidence.
* Prepared breaking news: a deputy presenter, a cost reserve, and the text appears if the video takes too long.
* Episode pages with sources, podcast and video feeds, archive, Telegram, Mastodon, Bluesky and YouTube.
* A page "Shows" with player and playlist: block "Shows with playlist" or shortcode `[anh_sendungen]`.
* An optional style for the website, and suggestions for style and newsroom read from your existing website.
* A second way for videos: a sandbox at Anthropic or OpenAI runs the fixed render command, so a site without FFmpeg can make videos too. Both ways are off by default and marked as untested.
* The voice for every video way comes from fal.ai or ElevenLabs; the server itself speaks only as a fallback, with the reason shown at the episode.
* A show type "commentary and analysis", a commentary section in other shows, two presenters together in the picture, the station's own announcement and its voice, and the whole digital figure of a presenter.
* ElevenLabs as a second image service, signed in with the account instead of a key.
* `/redaktion/` can be installed as an app on the phone.
* Cost limits, statistics, maintenance with retention, export and import.

Requirements:

* PHP 8.1 or newer with the extensions zip and openssl.
* An AI connection with your own key or your own server, and a daily limit.
* For rendering: an OpenHands connection, or Piper (and FFmpeg for MP3 or video) on your server.
* A reliable cron, e.g. a system cron running `wp cron event run --due-now` every minute.

The collecting and checking came from the plugin Cross-Source Fact Check. That plugin is not required. If it is still active, this part of Autonewshost rests; its data can be taken over under AutoNewsHost > Maintenance > Migration.

The interface is in English and German; 22 more languages follow, machine translated, with the whole news part, its new texts and every text new since 1.5. Full documentation (German) is in the folder `docs/` of the repository: https://github.com/ploeffler/autonewshost/tree/main/docs

What is translated, and what is not: German is complete in all three files (6,340 texts). Each of the 22 machine translated languages has 3,015 of 6,340: the whole news part, all 638 texts that came in since 1.6.5, and the 14 texts of the news part new in 1.6.7. The remaining 3,325 texts still appear in English there and fall back to English (setup, newsroom workspace, shows, costs) - 73,150 entries over the 22 languages. That gap is named here on purpose: nothing is claimed that is not in the files.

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
* Tavily (api.tavily.com, mcp.tavily.com), if you set up a connection: your key, addresses of article and front pages and, as a connector, the search terms your AI service writes. In counter research it also gets words of the headline, names and numbers of the story. https://www.tavily.com/terms and https://www.tavily.com/privacy
* Yep (platform.yep.com), if you set up a connection: your key, the search terms, language and domains of a news search source and, as a connector, the search terms your AI service writes. The button "Test search" sends only the word "news". https://platform.yep.com/terms-of-service and https://platform.yep.com/privacy-policy
* Apify (api.apify.com, mcp.apify.com), if you set up a connection: your key, addresses of article pages and, as a connector, the search terms your AI service writes. https://docs.apify.com/legal/terms-and-conditions and https://docs.apify.com/legal/privacy-policy
* fal.ai (queue.fal.run, api.fal.ai, rest.fal.ai, mcp.fal.ai and fal.media), if you set up a connection. https://fal.ai/terms and https://fal.ai/privacy. It receives your key and
 * for pictures of posts: a picture description made from the headline and section;
 * for studio scenes, start pictures and pictures of presenters, only when someone orders them: the description with the style of the station and the chosen visual style or your own text for it, and the pictures used as a template (studio, presenter). An existing picture taken as a start picture or studio scene goes there as a template, and a posture taken from a picture goes as an extra template with the instruction to take only the posture;
 * for a LoRA of a presenter: the file you uploaded (fal.ai is asked to delete it after 3 hours) or the address you entered;
 * for the library of your fal.ai account, only on click: picture, name and description of a studio scene. These pictures are uploaded without an expiry date, and anyone who knows their address can open them;
 * for the permanent storage in the library of your fal.ai account, only if you switch on "Keep studios and people at fal" in the connection (off by default): names, looks and pictures of the presenters and other staff of all newsrooms, names, descriptions and pictures of all studios and scenes, start pictures, the names of the newsrooms and shows and, if fal.ai is your avatar service, the voice chosen there for each presenter with speed, pitch and mood. This happens when you switch it on and after every change, without a click. Pictures of real people go there only if their consent is confirmed, their voice only with a consent of its own. The pictures have no expiry date, anyone who knows their address can open them, and the plugin never deletes anything at fal.ai;
 * for the prices, for checking the avatar service, and for characters, collections and earlier sound orders of your account: requests without content. While an administrator looks at them, the browser loads the preview pictures and sounds from fal.media.
* ElevenLabs (api.elevenlabs.io, elevenlabs.io), if you choose it as the image service and sign in: no key, but the sign-in of your ElevenLabs account, the tokens of which are stored encrypted, and the picture description made from the headline and section with model and format. Every picture costs credits of your plan. The sign-in server reads the public sign-in file of your site (`/wp-json/autonewshost/v1/oauth/client`, only address, name and return address). If it cannot reach your site, the sign-in runs over the return page on GitHub Pages (ploeffler.github.io), which passes a single-use code and the address of your site through the address bar; GitHub may log these requests. https://elevenlabs.io/terms-of-use and https://elevenlabs.io/privacy-policy
* Anthropic sandbox (api.anthropic.com) and OpenAI sandbox (api.openai.com), both off by default and marked as untested, only if you choose that way for videos: your key, the render scripts and `job.json` with the script, the show title, the language, the presenter, the sources and the AI disclosure, and the chosen part of one of your own videos with its subtitles. The files are uploaded into a session or container, the fixed command runs there with the language model of that service, and session, files and results are deleted after every order. OpenAI bills the run time of the container. https://www.anthropic.com/legal/commercial-terms, https://www.anthropic.com/legal/privacy, https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy
* Connectors (MCP) you add yourself: the queries of the check go to the address you enter. Terms and privacy policy are those of that server.
* Wikimedia Commons and Wikidata, if the search for free pictures is on: search terms (place and institution only), the address of your site and a contact address. By default that is the admin email address; you can enter another one in the picture settings. https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use and https://foundation.wikimedia.org/wiki/Policy:Privacy_policy
* MET Norway (api.met.no) and GeoSphere Austria (dataset.api.hub.geosphere.at), only for a show of the type "Weather report": the identifier of each place and nothing else, no key and no account. The services see the IP address of your server and name the source in the script, as their terms ask. https://www.met.no/en/About-us/Privacy-policy and https://www.geosphere.at/en/about-us/privacy
* Wikipedia (de.wikipedia.org and the Wikipedia of the language of the show), only for a show of the type "On this day": reads of the day article and of the articles of its events, with the name of the plugin and an address of the project, no key and no account. https://foundation.wikimedia.org/wiki/Policy:Privacy_policy
* The website you enter for suggestions about style and newsroom, only on click of an administrator: the plugin fetches its pages, stylesheets and pictures. On a second click the texts of these pages go to your AI service, with OpenAI and Anthropic also up to three pictures.
* Display sites (your own other WordPress sites), only if you connect them: the posts with pictures, sources and ratings.

Shows and distribution:

* Telegram (api.telegram.org), only for shows with the channel "Telegram" and a bot token and chat set: chat id, media file or link to it, show title and time, headlines, source names, link and AI disclosure. The button "Test Telegram" sends a short message with the name of the website or newsroom. The button "Search channels" reads the recent events of your bot, including messages, and keeps only number, name and kind of its channels and groups. https://telegram.org/tos and https://telegram.org/privacy
* Mastodon or a compatible server, only if you set up and switch on this channel: your access token, post text, link, AI disclosure and the media file of the episode go to the server address you entered. Terms and privacy policy are those of that server, for example https://mastodon.social/terms-of-service and https://mastodon.social/privacy-policy
* Bluesky (the server you entered, usually bsky.social, and video.bsky.app for videos), only if you set up and switch on this channel: your handle and app password (to your server only), post text, link, AI disclosure and short videos. https://bsky.social/about/support/tos and https://bsky.social/about/support/privacy-policy
* YouTube (Google, *.googleapis.com), only if you set up and switch on this channel: your OAuth client and refresh token, the video, title, description and AI disclosure. https://www.youtube.com/t/terms, https://developers.google.com/youtube/terms/api-services-terms-of-service and https://policies.google.com/privacy
* A released clip of a story goes to the channels you tick for it (Telegram, Mastodon, Bluesky, YouTube): the video file, the script, the source and the AI disclosure, to the same services as an episode and under the same terms.
* A newsletter plugin of your own site (MailPoet, Newsletter or FluentCRM), only if a newsroom chooses one: title, text, pictures, links and AI disclosure of a released edition go to that plugin on your own site, which sends it with its own lists. The plugin reads and stores no subscriber addresses. What the newsletter plugin collects and to which services it sends is in its own documentation; terms and privacy policy are those of that plugin.
* fal.ai as avatar service (queue.fal.run, rest.fal.ai, fal.media), built in and off by default; only if you choose it, enter prices and a daily limit and switch it on: the sound with the whole script, the presenter or start picture, a description of the movement with the language, and the chosen voice with speed, pitch and mood; the script itself if fal.ai speaks it (when your server cannot, if you switch that on for a presenter, or when the episode is made by OpenHands or your own server and a voice of the service is chosen), with the model MiniMax H3 Max also the pictures marked as the figure of the presenter and the description of their looks, and with the announcement of the station switched on also its two texts. fal.ai passes the data on to the provider of the model (HeyGen, Kling, MiniMax or Lightricks). Uploaded and generated files can be opened by anyone who knows their address; the plugin asks fal.ai to delete picture and sound after one day (pictures stay if you switched on the permanent storage above). https://fal.ai/terms and https://fal.ai/privacy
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

Nothing, unless "Remove data when uninstalling the plugin" is on. It then removes everything the plugin has created: tables, roles, settings, stored scripts, newsrooms, staff, sources, shows, schedules, episode posts, newsletter editions, clips of stories with their files, generated media files, uploaded own videos and the internal service accounts. Images you uploaded yourself and an archive page stay.

== Screenshots ==

1. Episode page with the video, subtitles, chapters, sources and the AI disclosure.
2. Settings of a show.
3. Costs and limits per show.

== Changelog ==

= 1.6.7 =
* Three more kinds of show, each with its own specialist editor who keeps one kind of material: "Saying of the day" with a collection, sources to choose and a release per saying; "Weather report" with MET Norway and, for places in Austria, GeoSphere Austria, with the source named in the script; "On this day" from the day article of Wikipedia, each event checked against its articles and released by a person. A specialist editor has one logic for good: whoever wants another one adds another editor. The settings of the material hang on the show that names the editor, so the same place or source is written down once.
* Partner newsrooms: another newsroom, an association or a fact-checking service delivers texts through its own feeds, and nothing of it enters the newsroom without a person deciding. Four decisions per text: take it over, work it in, only link to it, or leave it. Each one but "leave it" leaves a draft that names the partner, never a published post. A decision counts per newsroom and text, so two newsrooms may decide differently about the same text. What was agreed with the partner decides what is allowed: take over, use as material, or only link, with a date and with switches for pictures and for confirming claims. A text that was already decided cannot be decided again: the answer is 409 and no second draft, and no second AI call for a text worked in.
* Studio with a room plan: places and cameras in the room, a seating order for a discussion, a camera set, the conversation line and the cut sequence, and a camera cut with rules, transitions and hand assignment. A show keeps its own place and camera for every picture.
* Start pictures per episode: a show can ask for a new start picture for every episode, with an outfit that changes. The description of the episode names the outfit, and the price is shown before the order like everywhere else.
* Voice and picture service per newsroom, with a default per show, chosen on the pages "Produktion" and "Skriptredaktion"; the same pages hold the choice of engine and model per newsroom and per show as an accordion, and a request that resets the boxes of the video ways can be saved.
* The choice of the writing model now also offers the models of OpenHands, read from the connection.
* A show without reports: an episode can be built from a show type that collects its material itself, so nothing has to come from the news feed.
* Picture import reaches the scenes: several pictures or a ZIP, checked and assigned, with place, source and rights per picture, and nothing taken over unchecked.
* Lamps per claim instead of "one single source" in the list of reports: each claim says how many sources carry it and which ones are missing.
* The sandbox at Anthropic and OpenAI can be initialised, built anew, removed and tried out from the settings page, with what each step costs.
* The studio page and the preview take their buttons from `wp.components`, so they look and behave like the rest of the editorial system.
* Translations: the template (`.pot`) is rebuilt and holds 6,340 entries; comparing the `msgid` with the state of 1.6.5 leaves 638 texts new since 1.6.5 (two of them with plural forms). German is complete in `de_DE`, `de_AT` and `de_DE_formal` (6,340 each). Each of the 22 machine translated languages has 3,015 of 6,340: the whole news part including its 14 texts new in 1.6.7, and all 638 texts new since 1.6.5. The remaining 3,325 texts still appear in English there. The `.mo` files are built with GNU `msgfmt` and the JSON files are renewed, so every text in a `.po` is in the `.mo` too.
* Documentation up to date: this readme, the REST interface with every route of the specialist editors, partners, weather report, saying of the day and "on this day", the privacy page with the weather services, Wikipedia, the table of partner decisions and the time a change of the OpenHands model needs, the two new pages `docs/spezialredakteur.md` and `docs/partner.md`, and the acceptance for 1.6.7 in `docs/abnahme-1.6.7.md`.
* Not yet checked against the real services: the weather report with a live call of MET Norway and GeoSphere, the day article of Wikipedia with a real release, sayings with a real source, partners with a real AI for a text worked in, start pictures per episode with paid fal pictures, the room plan and the camera cut in a real video, and the model of OpenHands at a live connection. Those hand checks follow after Peter's release, and they are listed in `docs/abnahme-1.6.7.md`.

= 1.6.5 =
* Sections of an episode: a long episode is rendered in up to four sections, each in its own conversation under "Video", and joined in "Video". The scripts take `--part`, `--first`, `--last`, and `join` joins the parts.
* Three fixed conversations per station: "Check", "Write" and "Video". Initializing creates the sandbox and starts "Check"; "Write" and "Video" start with their first task on the same sandbox. A list shows the last jobs with their conversation, and one button removes the conversation and the working folder of that one job. Nothing is deleted on its own.
* Counter research with limits: searches per story and day, an amount per story and day, and an amount for the whole site per day, each empty or 0 for no limit. The page shows today's searches and cost, and the hint at a story links the limit that blocks it.
* The writing model can be chosen per newsroom and per show; without an own choice the newsroom's counts, without that the one under "Connections".
* Video ways per newsroom, with a default per show.
* Assistant "Create studio": from a description to all scenes, with surfaces in the studio picture instead of selection lists. Places, sizes and the saved values are unchanged; the video looks as before.
* "Create anchor" takes several own pictures or a ZIP, checks them, names what is still missing and allows a trial in the studio.
* Common picture import for studio and person: several pictures or a ZIP, checked, assigned by their file names (`desk.png` becomes the desk), shown as a preview and taken over only then. Nothing is taken over unchecked.
* Wardrobe and outfit assistant for presenters.
* The connector check names the reason: the status number and the words of the server, one retry at 429 and 5xx, and it ends the session. A tool call is never repeated.
* Tests: the WP suite, PHPCS and the worker tests run in parallel, so a check takes minutes instead of three quarters of an hour.
* Translations: the template (`.pot`) is rebuilt and holds 5,709 texts (1.6: 5,317), 308 of them new since 1.6. German is complete in `de_DE`, `de_AT` and `de_DE_formal` (5,709 each). Each of the 22 machine translated languages has 2,382 of 5,709: the whole news part, all new texts, and every one of the 556 texts that are new since 1.5. The 3,327 texts older than 1.6 still appear in English there, and an e-mail in one of those languages arrives in English. The `.mo` files are built with GNU `msgfmt` and the JSON files are renewed, so every text in a `.po` is in the `.mo` too.
* Documentation up to date: REST interface, privacy page, languages, this readme, and the acceptance for 1.6.5 in `docs/abnahme-1.6.5.md`.
* Not yet checked against the real services: the sections of a long episode with a real render, the video ways of a newsroom at a live service, the counter research limits with a real search, the studio assistant and the picture import with a paid order or a real ZIP, the wardrobe and outfit assistant, and the writing model at a live service. Those hand checks follow after Peter's release.

= 1.6 =
* A second way for videos: the render scripts run in a sandbox at Anthropic or OpenAI, for sites without FFmpeg. Both ways are off by default and marked as untested in the settings, the documentation and this list; the paid trial of about one dollar follows with Peter's own yes, at the latest after the release.
* The voice for every video way: the sound is ordered at fal.ai or ElevenLabs, also for episodes that OpenHands or your own server render, and the picture is built from it. Without a voice of the service Piper speaks, and the episode names the reason.
* FFmpeg and Piper in the Docker image, with German and English.
* Show type "commentary and analysis" with its own rules and counter positions from its own sources, and on click from the counter research; other shows can carry a commentary section.
* ElevenLabs as image service: signed in with the account instead of a key, because ElevenLabs reads a public sign-in file. Public sites serve that file themselves; private sites use the return page on GitHub Pages. Exactly one image service at a time.
* Station style with up to four reference pictures for the station, and an announcement before and after each episode, spoken by the voice of the station, switched per show and off by default. The AI disclosure stays part of it.
* Two presenters together in the picture: alternate as before, together at the beginning and the end, or throughout, in the script and in the video. The video with two people is marked as untested.
* The whole digital figure of a presenter: front, side and full view, taken from an overview picture on click with the price shown first. Once the avatar service is ready, the mouth settings disappear; saved values stay.
* A presenter can be "shown in the picture" or "in the scene", with a place in the scene, as a default per show and per start picture.
* Search and counter research: Yep without a country (a filter would drop every page without a location), signed-in connectors, and a lock for a search that fails, with the reason and the time it starts again.
* Tools can be fetched at every connector, and a connector names the tools for the web search, the page text and the addresses of a site.
* The repair page shows its progress and "0 results"; a video rejected by the content check names the reason and can be ordered again; texts no longer fall back to OpenHands silently, the error is shown and the fallback can be switched on per connection.
* Avatar service: a smaller picture size per model with its own price and a cut at 720p or more; LTX-2.3 Distilled as a further, untested model, HeyGen stays the default.
* `/redaktion/` can be installed as an app, with its own symbol; an animated symbol shows while an order runs.
* REST interface: `GET /oauth/client` (the sign-in file), `POST /sendungen/folgen/{id}/video-neu`, `POST /sendungen/folgen/{id}/gegenpositionen`, `POST /redaktion/mitarbeiter/{id}/figur` and `POST /newsdesk/connectors/{id}/tools`, plus new fields for shows (`together`, `announcement`, `station_voice`, `makes`), episodes (`voice_note`, `can.retry`), stories (`research.detail`) and presenters (`figure`, `lips_by_service`).
* Translations: German complete; the news part, including its 89 new texts of 1.6, is also there in 22 more languages, the texts outside the news part stay English there. Those files name themselves machine translated and are not checked by native speakers yet; what is missing falls back to English.
* Documentation up to date: REST interface, privacy page and this readme.
* Not yet checked against the real services: the sandboxes at Anthropic and OpenAI (both off by default), the video with two people, the model LTX-2.3 Distilled, the tool names at ElevenLabs, the announcement with the voice of the station at a live service, and the second image service with a real order. The paid trials and Peter's hand checks follow after the release.

= 1.5 =
* Counter research: a virtual role "deep search" looks for further reports on a story, at most one search per story per hour, with the primary source as a second step. Only full texts of public pages count; networks, forums and press release portals never do, and neither do opinion pieces, your own site or the same agency report. Allowed and blocked domains per newsroom, a daily limit for the newsroom and for the whole site. Without the switch there is no search and no cost.
* "Start counter research" at a story, its state under the check. A draft without a find is released by a person only.
* Clips of a single story, without a show or an episode: script, read and change it, price, order. 15 seconds by default, 10 to 20 possible, 9:16 with 16:9 as a choice; the spoken AI disclosure counts. Whoever approves episodes releases a clip; it then goes into the post and, if you tick them, to the social channels. A correction of the story makes the clip outdated.
* Newsletter: switch and date per newsroom, a weekly review from published posts only, a minimum number of topics, the right to look after the newsletter and a human approval. The edition is handed over to MailPoet, Newsletter or FluentCRM and also exists as a page and as a feed.
* Start pictures: a pose per show and per picture (also without a desk), another picture of the studio as the room, and a posture taken from an existing picture. An existing picture can be taken from the start pictures of the person, the studio pictures, the media library (with the right to upload) or fal (administrators). It counts once it is taken over, and no existing file is deleted.
* Studio scenes can take an existing picture too; source and rights stay required.
* fal.ai runs through its MCP server: one connection for the library, pictures, sound and videos, and as a connector for every AI provider. By default it only looks things up; paid and changing tools are released by an administrator, deleting never.
* The editorial system shows the name of the station in the top left instead of the plugin name.
* "Take over from the website" shows only the fields that apply to the chosen newsroom.
* OpenAI pictures: the default model is `gpt-image-2.5-flare`; a saved `gpt-image-1` is switched once, and the status check names a model that is switched off.
* Translations: German complete; the news part and all new texts are also there in 22 more languages. Those files name themselves machine translated and are not yet checked by native speakers; what is missing falls back to English.
* Documentation up to date: REST interface, privacy page and this readme.
* Not yet checked against the real services: fal over MCP (pictures, sound, videos), counter research with a real search, clips with a real avatar order and channel, start pictures and scenes from existing pictures at fal, and the newsletter hand-over on a live site.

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
