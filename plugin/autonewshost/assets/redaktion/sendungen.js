/*
 * Area "Shows" of the newsroom workspace: the list of shows, the building blocks that all pages of
 * this area share, and the routing of the area.
 *
 *   #/sendungen                        list
 *   #/sendungen/neu                    new show
 *   #/sendungen/12                     everything about one show (sendung.js)
 *   #/sendungen/folgen/34              one episode (folge.js)
 *   #/sendungen/studios/5/12           studio 5, opened from show 12
 *   #/sendungen/studios/neu/12         new studio for show 12
 *
 * The page of one show stands in sendung.js and the page of one episode in folge.js, because both
 * are long. They are loaded after this script and get what they need handed in:
 *
 *   window.anhSendungen   building blocks, labels and constants of this area
 *   window.anhSendung     { Show, places, placeText, videoText, VideoProblem, VideoFields }
 *   window.anhFolge       { Episode }
 */

( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, RadioControl, SelectControl, TextareaControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, List, Loading, Running, Skipped, StylePicker, TelegramTest, Waits, Working, link, go, notify, skipReason, useData } = api;

	const AREA = 'sendungen';
	const REST = '/autonewshost/v1/sendungen';

	// The areas of the app that these pages look for: without one of them nothing of it is shown.
	const HAS_START = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'startbilder' );
	const HAS_VIDEOS = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'videos' );
	const HAS_FAL = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'fal' );

	const CSS = `
.anh-s { display: flex; flex-direction: column; gap: 16px; }
.anh-s-card { border: 1px solid var(--line); border-radius: 14px; }
.anh-s-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 14px; padding: 14px 18px; }
.anh-s-head h2 { flex: 0 0 150px; }
.anh-s-head span { flex: 1 1 200px; color: var(--ink-soft); overflow-wrap: anywhere; }
summary.anh-s-head { cursor: pointer; border-radius: 14px; }
summary.anh-s-head:hover { background: var(--active, #f3f6f9); }
summary.anh-s-head::after { content: ""; flex: none; align-self: center; width: 8px; height: 8px; border: solid var(--ink-soft); border-width: 0 2px 2px 0; transform: rotate(45deg); }
[open] > summary.anh-s-head::after { transform: rotate(225deg); }
.anh-s-body { display: flex; flex-direction: column; gap: 18px; padding: 4px 18px 20px; }
.anh-s-more > summary { min-height: 44px; display: flex; align-items: center; color: var(--link); font-weight: 600; cursor: pointer; }
.anh-s-more > summary::before { content: "+"; width: 20px; }
.anh-s-more[open] > summary::before { content: "–"; }
.anh-s .anh-r-form { flex-flow: row wrap; gap: 18px 22px; }
.anh-s .anh-r-form > * { flex: 1 0 100%; max-width: 100%; }
.anh-s .anh-r-form > .components-checkbox-control { flex: 0 0 auto; }
.anh-s .anh-r-form input[type="color"] { width: 90px; padding: 4px; }
.anh-s-soft { color: var(--ink-soft); }
.anh-s-bad { color: #a3160d; font-weight: 600; }
.anh-s-ok { font-weight: 600; }
.anh-s-checks { margin: 0; padding: 0; list-style: none; }
.anh-s-checks li { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; min-height: 44px; padding: 8px 0; border-top: 1px solid var(--line); overflow-wrap: anywhere; }
.anh-s-checks li:first-child { border-top: 0; }
.anh-s-checks strong { flex: 0 0 150px; }
.anh-s-checks span { flex: 1 1 240px; }
.anh-s-script { margin: 0; padding: 0; list-style: none; }
.anh-s-script > li { display: flex; flex-direction: column; gap: 8px; padding: 14px 0; border-top: 1px solid var(--line); }
.anh-s-script > li:first-child { border-top: 0; }
.anh-s-script strong { color: var(--ink-soft); font-size: 14px; }
.anh-s-script p { max-width: 70ch; overflow-wrap: anywhere; }
.anh-s-write { max-width: 760px; display: flex; flex-direction: column; gap: 10px; }
.anh-s-write textarea { font-size: 16px; line-height: 1.5; }
.anh-s-post { white-space: pre-wrap; }
.anh-s-copy { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
.anh-s-copy > :first-child { flex: 1 1 260px; max-width: 640px; }
.anh-s-copy input { min-height: 44px !important; font-size: 16px !important; }
.anh-s .anh-r-actions .components-button { height: auto; max-width: 100%; white-space: normal; text-align: left; }
.anh-s-copy .components-base-control__label, .anh-s-write .components-base-control__label { font-size: 15px; font-weight: 600; text-transform: none; }
.anh-s-list { margin: 0; padding-left: 20px; }
.anh-s-list li { margin: 6px 0; overflow-wrap: anywhere; }
.anh-s-media { display: block; width: 100%; max-width: 760px; max-height: 70vh; border-radius: 14px; background: var(--base, #0b1b2c); }
audio.anh-s-media { background: none; }
.anh-s-reel { width: auto; max-width: 100%; max-height: 420px; }
.anh-s-slot { display: flex; flex-direction: column; gap: 12px; max-width: 640px; padding-top: 16px; border-top: 1px solid var(--line); }
.anh-s-own-image { display: block; max-width: 220px; border-radius: 8px; background: var(--base, #0b1b2c); }
.anh-s-slot img { max-width: 220px; max-height: 120px; object-fit: contain; align-self: flex-start; border-radius: 8px; background: var(--base, #0b1b2c); }
.anh-s-slot input[type="file"] { max-width: 100%; min-height: 44px; font: inherit; }
.anh-s-slot .components-base-control__label { font-size: 15px; font-weight: 600; text-transform: none; }
.anh-s-slot input[type="text"] { min-height: 44px; font-size: 16px; }
.anh-s-ways { display: flex; flex-wrap: wrap; gap: 14px; margin: 0; padding: 0; border: 0; }
.anh-s-ways legend { padding: 0; margin-bottom: 8px; font-weight: 600; }
.anh-s-way { flex: 1 1 240px; display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid var(--line); border-radius: 12px; cursor: pointer; }
.anh-s-way.is-chosen { border-color: var(--link); box-shadow: inset 0 0 0 1px var(--link); }
.anh-s-way.is-off { opacity: .55; cursor: not-allowed; }
.anh-s-way input { width: 20px; height: 20px; margin: 0; }
.anh-s-way svg { display: block; width: 100%; height: auto; }
.anh-s-way span { font-size: 14px; }
.anh-s-inpicture { display: flex; flex-direction: column; gap: 12px; }
.anh-s-inpicture h3 { margin: 0; font-size: 16px; }
.anh-s-look { display: flex; flex-wrap: wrap; gap: 14px; }
.anh-s-look figure { flex: 1 1 0; min-width: 0; max-width: 220px; display: flex; flex-direction: column; gap: 8px; margin: 0; }
.anh-s-look img, .anh-s-look span { display: flex; align-items: center; justify-content: center; width: 100%; aspect-ratio: 16 / 9; border-radius: 10px; object-fit: contain; background: var(--paper, #edf1f5); color: var(--ink-soft); }
.anh-s-look figcaption { font-weight: 600; }
.anh-s-look .components-button { justify-content: center; min-height: 44px; height: auto; white-space: normal; }
.anh-s-filter { max-width: 340px; }
.anh-s-filter input { min-height: 44px !important; font-size: 16px !important; }
@media (max-width: 782px) {
	.anh-s-head { padding: 12px 14px; }
	.anh-s-head h2 { flex: 1 1 60%; }
	.anh-s-head span { flex: 1 0 100%; order: 3; }
	.anh-s-body { padding: 4px 14px 16px; }
}
`;

	/* Labels. The same words as in wp-admin. */

	const levels = {
		auto: __( 'Fully automatic', 'autonewshost' ),
		auto_rules: __( 'Automatic with check rules', 'autonewshost' ),
		human_draft: __( 'Draft for people', 'autonewshost' ),
		human_required: __( 'Approval by a person required', 'autonewshost' ),
	};
	const ratings = {
		single: __( 'One source', 'autonewshost' ),
		multiple: __( 'Several sources', 'autonewshost' ),
		official: __( 'Officially confirmed', 'autonewshost' ),
	};
	const failures = {
		draft: __( 'Keep as draft', 'autonewshost' ),
		discard: __( 'Discard and go on', 'autonewshost' ),
		retry: __( 'Write again, then keep as draft', 'autonewshost' ),
	};
	const channels = {
		website: __( 'Website', 'autonewshost' ),
		feed: __( 'Feed', 'autonewshost' ),
		telegram: __( 'Telegram', 'autonewshost' ),
		social: __( 'Social media', 'autonewshost' ),
	};
	const weekdays = [
		__( 'Mon', 'autonewshost' ),
		__( 'Tue', 'autonewshost' ),
		__( 'Wed', 'autonewshost' ),
		__( 'Thu', 'autonewshost' ),
		__( 'Fri', 'autonewshost' ),
		__( 'Sat', 'autonewshost' ),
		__( 'Sun', 'autonewshost' ),
	];
	const segments = {
		intro: __( 'Greeting', 'autonewshost' ),
		alert: __( 'Breaking news', 'autonewshost' ),
		headlines: __( 'Headlines', 'autonewshost' ),
		story: __( 'Story', 'autonewshost' ),
		recap: __( 'Recap', 'autonewshost' ),
		outro: __( 'Sign-off', 'autonewshost' ),
		video: __( 'Own video', 'autonewshost' ),
	};
	// What a block of a story does, in shows that tell it in several blocks.
	const roles = {
		known: __( 'What is established', 'autonewshost' ),
		open: __( 'What is open', 'autonewshost' ),
		outlook: __( 'Outlook', 'autonewshost' ),
		agreement: __( 'What the media agree on', 'autonewshost' ),
		difference: __( 'Where the reports differ', 'autonewshost' ),
		question: __( 'Question', 'autonewshost' ),
		answer: __( 'Answer', 'autonewshost' ),
		facts: __( 'State of the facts', 'autonewshost' ),
		round: __( 'Round of questions', 'autonewshost' ),
		position: __( 'Position from the sources', 'autonewshost' ),
		summary: __( 'Summary', 'autonewshost' ),
		analysis: __( 'Analysis', 'autonewshost' ),
		comment: __( 'Commentary of a person', 'autonewshost' ),
		counter: __( 'Counter positions', 'autonewshost' ),
		station: __( 'Station announcement', 'autonewshost' ),
	};
	// Why a video shows nobody instead of somebody of the moderation.
	const lookWhy = {
		none: __( 'no figure and no own picture', 'autonewshost' ),
		missing: __( 'own picture is gone', 'autonewshost' ),
		unreadable: __( 'own picture cannot be read', 'autonewshost' ),
		way: __( 'this way of making the video draws no presenter', 'autonewshost' ),
	};
	// Why an episode waits.
	const missing = {
		/* translators: %d: number of presenters, at least 2. */
		presenters: __( 'This show needs %d active presenters. The work goes on as soon as the newsroom has them.', 'autonewshost' ),
		/* translators: %d: number of voices, at least 2. */
		voices: __( 'This show needs %d different voices. The work goes on as soon as each of its presenters has their own.', 'autonewshost' ),
	};
	const actions = {
		requested: __( 'Requested', 'autonewshost' ),
		written: __( 'Written', 'autonewshost' ),
		reviewed: __( 'Reviewed', 'autonewshost' ),
		retry: __( 'Written again', 'autonewshost' ),
		draft: __( 'Kept as draft', 'autonewshost' ),
		pending: __( 'Waiting for approval', 'autonewshost' ),
		edited: __( 'Text changed by hand', 'autonewshost' ),
		videos_changed: __( 'Own videos changed by hand', 'autonewshost' ),
		recast: __( 'Deactivated presenter replaced', 'autonewshost' ),
		render_one_voice: __( 'One voice speaks everything: this renderer has no second one', 'autonewshost' ),
		approved: __( 'Approved', 'autonewshost' ),
		rejected: __( 'Rejected', 'autonewshost' ),
		withdrawn: __( 'Approval withdrawn', 'autonewshost' ),
		deleted: __( 'Deleted', 'autonewshost' ),
		discarded: __( 'Discarded', 'autonewshost' ),
		skipped: __( 'Skipped: nothing to report', 'autonewshost' ),
		triggered: __( 'Triggered', 'autonewshost' ),
		rendered: __( 'Video finished', 'autonewshost' ),
		render_piper: __( 'Piper speaks instead of the voice service', 'autonewshost' ),
		render_moderation: __( 'Moderation not in the picture', 'autonewshost' ),
		render_passed_on: __( 'Another way of making the video takes over', 'autonewshost' ),
		text_instead: __( 'No video possible right now: the text goes out', 'autonewshost' ),
		media_added: __( 'Video put in the place of the text', 'autonewshost' ),
		render_failed: __( 'Video failed', 'autonewshost' ),
		render_cancelled: __( 'Video cancelled', 'autonewshost' ),
		reel_rendered: __( 'Reel finished', 'autonewshost' ),
		reel_failed: __( 'Reel failed', 'autonewshost' ),
		published: __( 'Published', 'autonewshost' ),
		unpublished: __( 'Taken off the website', 'autonewshost' ),
		telegram_sent: __( 'Sent to Telegram', 'autonewshost' ),
		telegram_failed: __( 'Refused by Telegram', 'autonewshost' ),
		telegram_unknown: __( 'Telegram: unclear whether it arrived', 'autonewshost' ),
		telegram_deleted: __( 'Deleted on Telegram', 'autonewshost' ),
		telegram_kept: __( 'Stays on Telegram', 'autonewshost' ),
		telegram_retry: __( 'Sent to Telegram again', 'autonewshost' ),
		social_submitted: __( 'Social post prepared', 'autonewshost' ),
		social_released: __( 'Social post released', 'autonewshost' ),
		social_rejected: __( 'Social post rejected', 'autonewshost' ),
		social_published: __( 'Social post published', 'autonewshost' ),
		social_failed: __( 'Social post refused by the channel', 'autonewshost' ),
		social_unknown: __( 'Social post: unclear whether it is online', 'autonewshost' ),
		social_retry: __( 'Social post sent again', 'autonewshost' ),
		social_cancelled: __( 'Social post not sent', 'autonewshost' ),
		social_withdrawn: __( 'Social post deleted', 'autonewshost' ),
		social_delete_failed: __( 'Social post could not be deleted', 'autonewshost' ),
		social_kept: __( 'Social post still online', 'autonewshost' ),
	};
	// Ways to an episode, and why the avatar service or this server cannot be used.
	const ways = {
		avatar: __( 'Video from the avatar service', 'autonewshost' ),
		openhands: __( 'Video with drawn figure or picture (OpenHands)', 'autonewshost' ),
		local: __( 'Video with a still picture (this server)', 'autonewshost' ),
		'sandbox-anthropic': __( 'Video from the Anthropic sandbox (untested)', 'autonewshost' ),
		'sandbox-openai': __( 'Video from the OpenAI sandbox (untested)', 'autonewshost' ),
	};
	const reasons = {
		'The avatar service is switched off.': __( 'The avatar service is switched off.', 'autonewshost' ),
		'No driver of an avatar service is installed.': __( 'No driver of an avatar service is installed.', 'autonewshost' ),
		'The provider of the avatar service has changed. Confirm the data protection note again.': __( 'The provider of the avatar service has changed. Confirm the data protection note again.', 'autonewshost' ),
		'The key of the avatar service is missing.': __( 'The key of the avatar service is missing.', 'autonewshost' ),
		'The avatar service needs a daily limit and a price per minute.': __( 'The avatar service needs a daily limit and a price per minute.', 'autonewshost' ),
		'The daily limit of the avatar service is reached.': __( 'The daily limit of the avatar service is reached.', 'autonewshost' ),
		'The daily limit of the avatar service would be exceeded.': __( 'The daily limit of the avatar service would be exceeded.', 'autonewshost' ),
		'The daily limit of the show would be exceeded.': __( 'The daily limit of the show would be exceeded.', 'autonewshost' ),
		'The monthly limit of the show would be exceeded.': __( 'The monthly limit of the show would be exceeded.', 'autonewshost' ),
		'OpenHands is not set up and initialized under Connections.': __( 'OpenHands is not set up and initialized under Connections.', 'autonewshost' ),
		'Piper is not installed.': __( 'Piper is not installed.', 'autonewshost' ),
		'No Piper voice is installed.': __( 'No Piper voice is installed.', 'autonewshost' ),
		'This server cannot put videos together: ffmpeg with drawtext, libx264 and aac is missing.': __( 'This server cannot put videos together: ffmpeg with drawtext, libx264 and aac is missing.', 'autonewshost' ),
	};

	// Why a video was left out of a script, or of an episode that is sound only.
	const gone = {
		anh_video_missing: __( 'it does not exist any more.', 'autonewshost' ),
		anh_video_foreign: __( 'it belongs to another newsroom.', 'autonewshost' ),
		anh_video_unapproved: __( 'it is not approved.', 'autonewshost' ),
		anh_video_rejected: __( 'its approval was withdrawn or refused.', 'autonewshost' ),
		anh_video_no_file: __( 'its file is missing on the server.', 'autonewshost' ),
		anh_video_damaged: __( 'its file is damaged.', 'autonewshost' ),
		anh_video_excerpt: __( 'it does not have the chosen part.', 'autonewshost' ),
		silent: __( 'Not in this sound version, because the video runs without sound.', 'autonewshost' ),
		no_ffmpeg: __( 'Not in this sound version, because this server cannot cut the video without FFmpeg.', 'autonewshost' ),
	};

	/* Helpers. */

	const options = ( labels, first ) => [ ...( first ? [ { value: '', label: first } ] : [] ), ...Object.entries( labels ).map( ( [ value, label ] ) => ( { value, label } ) ) ];
	const post = ( path, data = {}, method = 'POST' ) => wp.apiFetch( { path: REST + path, method, data } );
	const lines = ( text ) => ( text || '' ).split( '\n' ).map( ( line ) => line.trim() ).filter( Boolean );
	const words = ( text ) => ( text || '' ).split( /[\s,;]+/ ).filter( Boolean );
	const dollars = ( amount ) => Number( amount ).toFixed( 2 );

	/* Date and time in the zone of the site, as set in WordPress. */
	const when = ( seconds ) => ( seconds ? wp.date.dateI18n( wp.date.getSettings().formats.datetime, seconds * 1000 ) : '–' );

	/* Ticks of a group of checkboxes as fields of a form, and back. */
	const ticks = ( prefix, all, chosen ) => Object.fromEntries( all.map( ( key ) => [ prefix + key, chosen.includes( key ) ] ) );
	const ticked = ( prefix, all, values ) => all.filter( ( key ) => values[ prefix + key ] );

	// Readable text of "missing: voices" and the like, empty for any other message.
	const waits = ( error, needs ) => {
		if ( error.startsWith( 'missing: start pictures: ' ) ) {
			/* translators: %s: list of names, each with scene and format. */
			return sprintf( __( 'The video waits for start pictures: %s', 'autonewshost' ), error.slice( 25 ) );
		}
		const text = error.startsWith( 'missing: ' ) && missing[ error.slice( 9 ) ];
		return text ? sprintf( text, needs ) : '';
	};

	/* Runs a request behind a button: [ name of the running one, run( name, request, text ) ]. */
	function useAction() {
		const [ busy, setBusy ] = useState( '' );
		async function run( name, request, text ) {
			if ( busy ) {
				return;
			}
			setBusy( name );
			try {
				await request();
				if ( text ) {
					notify( text );
				}
			} catch ( error ) {
				notify( ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' ), 'error' );
			}
			setBusy( '' );
		}
		return [ busy, run ];
	}

	function Action( { name, busy, variant = 'secondary', destructive, onClick, children } ) {
		return el( Button, { variant, isDestructive: destructive, isBusy: busy === name, 'aria-disabled': Boolean( busy ), onClick }, children );
	}

	/* A button that asks again before it does something that cannot be undone. */
	function Careful( { label, question, ...props } ) {
		const [ asked, setAsked ] = useState( false );
		if ( ! asked ) {
			return el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setAsked( true ) }, label );
		}
		return el(
			Fragment,
			null,
			el( Action, { ...props, variant: 'primary', destructive: true }, question ),
			el( Button, { variant: 'tertiary', onClick: () => setAsked( false ) }, __( 'Cancel', 'autonewshost' ) )
		);
	}

	/* A small sketch of a video: the studio picture, and the person in front of it or in it. */
	function Sketch( { scene } ) {
		return el(
			'svg',
			{ viewBox: '0 0 160 90', 'aria-hidden': 'true', focusable: 'false' },
			el( 'rect', { x: 1, y: 1, width: 158, height: 88, rx: 8, fill: 'var(--paper, #edf1f5)', stroke: 'var(--line, #d0d7de)' } ),
			el( 'rect', { x: 12, y: 12, width: 136, height: 66, rx: 4, fill: 'var(--active, #f3f6f9)' } ),
			...(
				scene
					? [
						el( 'rect', { key: 'floor', x: 12, y: 66, width: 136, height: 12, fill: 'var(--line, #d0d7de)' } ),
						el( 'circle', { key: 'head', cx: 80, cy: 34, r: 9, fill: '#13243a' } ),
						el( 'rect', { key: 'body', x: 68, y: 45, width: 24, height: 21, rx: 6, fill: '#13243a' } ),
					]
					: [
						el( 'rect', { key: 'band', x: 12, y: 66, width: 136, height: 12, fill: 'var(--line, #d0d7de)' } ),
						el( 'circle', { key: 'head', cx: 80, cy: 42, r: 10, fill: '#19b9b0' } ),
						el( 'rect', { key: 'body', x: 66, y: 54, width: 28, height: 26, rx: 8, fill: '#19b9b0' } ),
					]
			)
		);
	}

	/* One of the two ways, with its sketch and what it needs. */
	function Way( { mode, title, text, reason, chosen, disabled, onChoose } ) {
		const id = 'anh-in-picture-' + mode;
		return el(
			'label',
			{ className: 'anh-s-way' + ( chosen ? ' is-chosen' : '' ) + ( disabled ? ' is-off' : '' ), htmlFor: id },
			el( 'input', { id, type: 'radio', name: 'anh-in-picture', value: mode, checked: chosen, disabled, onChange: () => onChoose( mode ) } ),
			el( Sketch, { scene: 'scene' === mode } ),
			el( 'strong', null, title ),
			el( 'span', { className: 'anh-s-soft' }, text ),
			reason && el( 'span', { className: 'anh-s-soft' }, reason )
		);
	}

	/* Where the moderation stands, and what each way of making the video does with it. */
	function InPicture( { show, onShow } ) {
		const pictures = show.startbilder;
		const chosen = 'scene' === pictures.in_picture ? 'scene' : 'embedded';
		const [ busy, run ] = useAction();
		const names = { avatar: __( 'Avatar service', 'autonewshost' ), openhands: 'OpenHands', local: __( 'This server', 'autonewshost' ) };
		const shows = {
			scene: __( 'The person sits or stands in the studio.', 'autonewshost' ),
			portrait: __( 'The portrait of the person fills the picture, without the studio.', 'autonewshost' ),
			embedded: __( 'The figure stands in front of the studio picture.', 'autonewshost' ),
			nobody: __( 'No person is in the picture.', 'autonewshost' ),
		};
		// The reasons come from the server in English; the ones this page knows are translated here.
		const why = ( reason ) => reasons[ reason ] || reason;
		const off = ! show.can.edit || Boolean( busy );
		const choose = ( picture ) => run( 'picture', async () => onShow( await post( '/' + show.id + '/moderation-im-bild', { picture } ) ), __( 'Saved.', 'autonewshost' ) );
		return el(
			'div',
			{ className: 'anh-s-inpicture' },
			el( 'p', { className: 'anh-s-soft' }, __( 'Where the person who moderates stands in the video. The AI disclosure stays in the picture either way.', 'autonewshost' ) ),
			el(
				'fieldset',
				{ className: 'anh-s-ways', disabled: off },
				el( 'legend', null, __( 'The moderation', 'autonewshost' ) ),
				el( Way, {
					mode: 'embedded',
					title: __( 'Embedded', 'autonewshost' ),
					text: __( 'The figure stands in front of the studio picture. Every way of making the video can do this.', 'autonewshost' ),
					chosen: 'embedded' === chosen,
					disabled: off,
					onChoose: choose,
				} ),
				el( Way, {
					mode: 'scene',
					title: __( 'In the scene', 'autonewshost' ),
					text: __( 'The person sits or stands in the studio, with the light and the shadow of the room. Needs the avatar service and a start picture for each person in 16:9.', 'autonewshost' ),
					reason: pictures.possible ? '' : why( pictures.missing ),
					chosen: 'scene' === chosen,
					disabled: off || ! pictures.possible,
					onChoose: choose,
				} )
			),
			! show.can.edit && el( 'p', { className: 'anh-s-soft' }, __( 'Only people who may change this show can choose this.', 'autonewshost' ) ),
			! pictures.possible && el(
				'p',
				{ className: 'anh-s-soft' },
				__( 'The avatar service is not set up, so “In the scene” cannot work yet.', 'autonewshost' ),
				pictures.service ? el( 'a', { href: pictures.service }, __( 'To the connection of the avatar service', 'autonewshost' ) ) : null
			),
			pictures.ways.length > 0 && el( 'h3', null, __( 'What the videos show', 'autonewshost' ) ),
			pictures.ways.length > 0 && el(
				'ul',
				{ className: 'anh-s-checks' },
				pictures.ways.map( ( way ) => el(
					'li',
					{ key: way.id },
					el( 'strong', null, names[ way.id ] || way.id ),
					el( 'span', null, shows[ way.shows ] || '' ),
					way.reason && el( 'span', { className: 'anh-s-soft' }, why( way.reason ) )
				) )
			),
			pictures.ways.length > 0 && el( 'p', { className: 'anh-s-soft' }, __( 'If one way fails, the next one that is set up takes the episode and shows the moderation as it can.', 'autonewshost' ) ),
			HAS_START && el(
				'p',
				{ className: 'anh-s-soft' },
				__( 'Start pictures are made once and cost money: the price stands before you click.', 'autonewshost' ),
				el( 'a', { href: link( 'startbilder', show.id ) }, __( 'To the start pictures', 'autonewshost' ) )
			)
		);
	}

	/* One part of a page: title, what is set, and behind it the form. Without children there is nothing to open. */
	function Part( { title, state, open, children } ) {
		const head = [ el( 'h2', { key: 'title' }, title ), el( 'span', { key: 'state' }, state ) ];
		const inside = wp.element.Children.toArray( children );
		return inside.length
			? el( 'details', { className: 'anh-s-card', open }, el( 'summary', { className: 'anh-s-head' }, head ), el( 'div', { className: 'anh-s-body' }, inside ) )
			: el( 'section', { className: 'anh-s-card' }, el( 'div', { className: 'anh-s-head' }, head ) );
	}

	function More( { label, children } ) {
		return el( 'details', { className: 'anh-s-more' }, el( 'summary', null, label || __( 'Advanced', 'autonewshost' ) ), children );
	}

	/* A form that starts again when its own values were changed elsewhere, and only then. */
	function Edit( { values, ...props } ) {
		return el( Form, { ...props, values, key: JSON.stringify( values ) } );
	}

	/* Whether the app has the area "spezial", where the specialist editors are kept. */
	const HAS_SPECIAL = ( window.anhRedaktionSettings.areas || [] ).some( ( area ) => area.key === 'spezial' );

	/*
	 * The specialist editor of a show of a type without news: one member of the newsroom who keeps the
	 * sources and the words of this kind of show. The logic is fixed, so a show chooses only among the
	 * editors that bring the material of its type (issue #639).
	 */
	function Specialist( { show, save } ) {
		const editor = show.special_editor;
		if ( ! editor ) {
			return null;
		}
		const chosen = editor.choices.find( ( choice ) => choice.id === editor.id );
		const state = chosen ? chosen.name : __( 'Nobody yet', 'autonewshost' );
		const title = __( 'Specialist editor', 'autonewshost' );
		const add = HAS_SPECIAL && el( Button, { variant: 'secondary', href: link( 'spezial' ) }, __( 'Add specialist editor', 'autonewshost' ) );
		if ( ! editor.can ) {
			return el( Part, { title, state }, el( 'p', null, chosen ? chosen.name : __( 'Nobody keeps the sources and the words of this kind of show yet.', 'autonewshost' ) ) );
		}
		return el(
			Part,
			{ title, state },
			editor.choices.length > 0 &&
				el( Edit, {
					values: { special_editor: String( editor.id ) },
					fields: [
						{
							name: 'special_editor',
							/* translators: %s: kind of show, such as weather report. */
							label: sprintf( __( 'Who keeps the sources and the words: %s', 'autonewshost' ), editor.label ),
							type: 'select',
							options: editor.choices.map( ( choice ) => ( { value: String( choice.id ), label: choice.name } ) ),
							help: __( 'The editor brings the material of this kind of show. Its sources and its words are set once, for every show that names it.', 'autonewshost' ),
						},
					],
					onSave: ( values ) => save( { special_editor: Number( values.special_editor ) } ),
				} ),
			editor.choices.length === 0 &&
				el(
					'p',
					{ className: 'anh-r-note' },
					/* translators: %s: kind of show, such as weather report. */
					sprintf( __( 'This newsroom has no specialist editor for “%s” yet: the show has no material until there is one.', 'autonewshost' ), editor.label ),
					' ',
					add
				)
		);
	}

	/* Whether the show type of a show does without this field of it (GET /sendungen/formate, `hidden`). */
	const without = ( format, name ) => Boolean( format && ( format.hidden || [] ).includes( name ) );

	/* A form with only the fields the show type needs; nothing at all if it needs none of them. */
	function Typed( { format, fields, ...props } ) {
		const shown = fields.filter( ( field ) => ! without( format, field.name ) );
		return shown.length ? el( Edit, { ...props, fields: shown } ) : null;
	}
	
	/* The same, in "Advanced"; the whole block goes if the type needs none of these fields. */
	function TypedMore( { format, fields, ...props } ) {
		return fields.some( ( field ) => ! without( format, field.name ) ) ? el( More, null, el( Typed, { ...props, format, fields } ) ) : null;
	}

	function Page( { children } ) {
		return el( 'div', { className: 'anh-s' }, el( 'style', null, CSS ), children );
	}

	/* A value to copy. Without access to the clipboard it is selected, ready for the keyboard. */
	function Copy( { label, value } ) {
		const field = useRef();
		async function copy() {
			try {
				await window.navigator.clipboard.writeText( value );
				notify( __( 'Copied.', 'autonewshost' ) );
			} catch ( error ) {
				field.current.focus();
				field.current.select();
			}
		}
		return el(
			'div',
			{ className: 'anh-s-copy' },
			el( TextControl, { ref: field, label, value, readOnly: true, onChange: () => {}, onFocus: ( event ) => event.target.select(), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			/* translators: %s: name of an address. */
			el( Button, { variant: 'secondary', onClick: copy, 'aria-label': sprintf( __( 'Copy: %s', 'autonewshost' ), label ) }, __( 'Copy', 'autonewshost' ) )
		);
	}

	/*
	 * Where the model of this show and where its ways are chosen: at the virtual member of that role
	 * in the team, whose page opens the section of this show (issues #589, #590). Nothing is changed
	 * here, so that both places never show two editors for the same choice.
	 */
	function SetAt( { member, show, kind, label, none } ) {
		if ( ! member ) {
			return el( 'p', { className: 'anh-s-soft' }, none );
		}
		return el(
			'p',
			null,
			el( Button, { variant: 'secondary', href: link( 'redaktion', 'team', member, kind + '-' + show ) }, label )
		);
	}

	/* Who wrote the text with which model and who produced the video (issues #563, #564). */
	function ByWhom( { writing, production } ) {
		const lines = [];
		if ( writing && writing.name ) {
			lines.push( sprintf( __( 'Text: %1$s, model %2$s.', 'autonewshost' ), writing.name, writing.model || __( 'as on the website', 'autonewshost' ) ) );
			if ( writing.fallback && writing.fallback.model ) {
				/* translators: 1: model, 2: reason. */
				lines.push( sprintf( __( 'It stood in for the text: %1$s (%2$s).', 'autonewshost' ), writing.fallback.model, writing.fallback.reason ) );
			}
		}
		if ( production && production.name ) {
			if ( ! production.way ) {
				lines.push( sprintf( __( 'Video: %s.', 'autonewshost' ), production.name ) );
			} else if ( production.model ) {
				lines.push( sprintf(
					/* translators: 1: name, 2: way to the video, 3: model. */
					__( 'Video: %1$s over %2$s with model %3$s.', 'autonewshost' ),
					production.name,
					production.way,
					production.model
				) );
			} else {
				lines.push( sprintf( __( 'Video: %1$s over %2$s.', 'autonewshost' ), production.name, production.way ) );
			}
			if ( production.reason ) {
				lines.push( production.reason );
			}
		}
		return lines.length ? el( 'p', { className: 'anh-s-soft' }, lines.join( ' ' ) ) : null;
	}

	/* List of shows. */

	function Shows( { newsroom } ) {
		const [ page, setPage ] = useState( 1 );
		const [ search, setSearch ] = useState( '' );
		const [ wanted, setWanted ] = useState( '' );
		const shows = useData( REST + '?newsroom=' + newsroom + '&page=' + page + ( wanted ? '&search=' + encodeURIComponent( wanted ) : '' ) );
		const formats = useData( REST + '/formate' );
		useEffect( () => {
			const timer = setTimeout( () => {
				setWanted( search.trim() );
				setPage( 1 );
			}, 300 );
			return () => clearTimeout( timer );
		}, [ search ] );
		const label = ( id ) => ( ( formats.data || [] ).find( ( format ) => format.id === id ) || { label: id } ).label;
		let content = el( Loading );
		if ( shows.error ) {
			content = el( Failure, { error: shows.error, retry: shows.reload } );
		} else if ( shows.data ) {
			content = el( List, {
				label: __( 'Shows', 'autonewshost' ),
				rows: shows.data,
				href: ( show ) => link( AREA, show.id ),
				empty: wanted ? __( 'Nothing found.', 'autonewshost' ) : __( 'No shows yet.', 'autonewshost' ),
				page,
				pages: shows.pages,
				onPage: setPage,
				columns: [
					{ key: 'title', label: __( 'Title', 'autonewshost' ) },
					{ key: 'format', label: __( 'Show type', 'autonewshost' ), render: ( show ) => label( show.format ) },
					{ key: 'next', label: __( 'Next episode', 'autonewshost' ), render: ( show ) => when( show.next ) },
					{ key: 'level', label: __( 'Approval', 'autonewshost' ), render: ( show ) => levels[ show.level ] },
					{ key: 'active', label: __( 'State', 'autonewshost' ), render: ( show ) => ( show.active ? __( 'Active', 'autonewshost' ) : __( 'Deactivated', 'autonewshost' ) ) },
				],
			} );
		}
		return el(
			Page,
			null,
			el(
				Header,
				{ title: __( 'Shows', 'autonewshost' ) },
				api.can( 'anh_manage_shows' ) && el( Button, { variant: 'primary', href: link( AREA, 'neu' ) }, __( 'Add show', 'autonewshost' ) )
			),
			( shows.pages > 1 || search || wanted ) &&
				el(
					'div',
					{ className: 'anh-s-filter' },
					el( TextControl, { type: 'search', label: __( 'Search', 'autonewshost' ), value: search, onChange: setSearch, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } )
				),
			content
		);
	}

	function NewShow( { newsroom } ) {
		const formats = useData( REST + '/formate' );
		const start = useData( HAS_START ? '/autonewshost/v1/startbilder' : '' );
		if ( ! formats.data || start.loading ) {
			return formats.error ? el( Failure, { error: formats.error, retry: formats.reload } ) : el( Loading );
		}
		return el(
			Page,
			null,
			el( Header, {
				title: __( 'Add show', 'autonewshost' ),
				intro: __( 'Name and show type are enough. Everything else has a working default and can be changed afterwards.', 'autonewshost' ),
				back: { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) },
			} ),
			el( Form, {
				fields: [
					{ name: 'title', label: __( 'Title', 'autonewshost' ), required: true },
					{ name: 'format', label: __( 'Show type', 'autonewshost' ), type: 'select', options: formats.data.map( ( format ) => ( { value: format.id, label: format.label } ) ) },
					...( start.data ? [ {
						name: 'startbilder',
						label: __( 'Use start pictures', 'autonewshost' ),
						type: 'checkbox',
						help: __( 'Each presenter gets a picture in each scene of the studio, and the clips of the avatar service begin with it. You see the price before anything is made. Until all pictures are there, the videos of this show wait.', 'autonewshost' ),
					} ] : [] ),
				],
				values: { title: '', ...( start.data ? { startbilder: start.data.suggested } : {} ), format: ( formats.data.find( ( format ) => format.id === 'main' ) || formats.data[ 0 ] ).id },
				submit: __( 'Create show', 'autonewshost' ),
				onSave: async ( values ) => go( AREA, ( await post( '', { ...values, newsroom_id: newsroom } ) ).id ),
			} )
		);
	}

	/* The page of one studio stands in studio-seite.js, because it is long and grows with the
	   settings per show format. It gets the helpers of this area handed in. */
	const { StudioPage, Studios, Assistent } = window.anhStudioSeite.Page( { AREA, REST, Page, Part, Action, useAction, post, options, HAS_FAL } );

	api.register( AREA, function ( { newsroom, newsrooms, path } ) {
		const [ first, second, third ] = path;
		if ( ! first ) {
			return el( Shows, { newsroom } );
		}
		if ( first === 'neu' ) {
			return el( NewShow, { newsroom } );
		}
		if ( first === 'folgen' && second ) {
			return el( window.anhFolge.Episode, { id: second } );
		}
		if ( first === 'studios' && second === 'assistent' ) {
			return el( Assistent, { studio: 0, from: third } );
		}
		if ( first === 'studios' && third === 'assistent' ) {
			return el( Assistent, { studio: second, from: path[ 3 ] } );
		}
		if ( first === 'studios' && second ) {
			return el( StudioPage, { id: second, from: third } );
		}
		if ( first === 'studios' ) {
			return el( Studios );
		}
		return el( window.anhSendung.Show, { id: first, newsrooms } );
	} );

	/* What sendung.js and folge.js take from here. */
	window.anhSendungen = { AREA, REST, HAS_START, HAS_VIDEOS, HAS_FAL, levels, ratings, failures, channels, weekdays, segments, roles, lookWhy, missing, gone, actions, ways, reasons, options, post, lines, words, dollars, when, ticks, ticked, waits, useAction, Action, Careful, InPicture, Part, More, Edit, Specialist, without, Typed, TypedMore, Page, Copy, SetAt, ByWhom };

}( window.wp, window.anhRedaktion ) );
