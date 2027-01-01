/*
 * Area "Shows" of the newsroom workspace.
 *
 *   #/sendungen                        list
 *   #/sendungen/neu                    new show
 *   #/sendungen/12                     everything about one show
 *   #/sendungen/folgen/34              one episode
 *   #/sendungen/studios/5/12           studio 5, opened from show 12
 *   #/sendungen/studios/neu/12         new studio for show 12
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, RadioControl, TextareaControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, List, Loading, Running, Skipped, StylePicker, TelegramTest, Waits, Working, link, go, notify, skipReason, useData } = api;

	const AREA = 'sendungen';
	const REST = '/autonewshost/v1/sendungen';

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
	const slots = {
		background: [ __( 'Background', 'autonewshost' ), 'image/png,image/jpeg,image/webp' ],
		logo: [ __( 'Logo', 'autonewshost' ), 'image/png,image/jpeg,image/webp' ],
		intro: [ __( 'Intro', 'autonewshost' ), 'video/mp4,video/webm' ],
		outro: [ __( 'Outro', 'autonewshost' ), 'video/mp4,video/webm' ],
		jingle: [ __( 'Jingle', 'autonewshost' ), '.mp3,.m4a,.wav,.ogg' ],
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

	/* Which model writes the texts of this show (issue #564), before the choice of its newsroom. */
	function ShowWriting( { id } ) {
		const loaded = useData( REST + '/' + id + '/schreiben' );
		const [ changed, setChanged ] = useState( null );
		const [ draft, setDraft ] = useState( null );
		const [ search, setSearch ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const data = changed || loaded.data;
		const choice = draft || ( data && data.chosen ? data.chosen : {} );
		const changeTo = ( change ) => setDraft( { ...choice, ...change } );
		async function save() {
			setBusy( true );
			setError( null );
			try {
				setChanged( await post( '/' + id + '/schreiben', choice ) );
				setDraft( null );
				notify( __( 'Saved.', 'autonewshost' ) );
			} catch ( failure ) {
				setError( failure );
			} finally {
				setBusy( false );
			}
		}
		if ( ! data ) {
			return loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		}
		return el(
			Fragment,
			null,
			error && el( Failure, { error } ),
			data.hint ? el( 'p', { className: 'anh-s-soft' }, data.hint ) : null,
			el( TextControl, { label: __( 'Search a model', 'autonewshost' ), value: search, onChange: setSearch, __nextHasNoMarginBottom: true } ),
			el( api.WritingModelPicker, { data, field: 'model', connectionField: 'connection', search, label: __( 'Model for the texts of this show', 'autonewshost' ), none: __( 'As in the newsroom', 'autonewshost' ), onChange: changeTo } ),
			el( api.WritingModelPicker, {
				data,
				field: 'fallback_model',
				connectionField: 'fallback_connection',
				search,
				label: __( 'Model that stands in', 'autonewshost' ),
				none: __( 'No model stands in', 'autonewshost' ),
				onChange: changeTo,
			} ),
			data.own && el( 'p', { className: 'anh-s-soft' }, __( 'This newsroom has its own connection for writing: the first model comes from it, the model that stands in may come from another connection.', 'autonewshost' ) ),
			! data.can.edit && el( 'p', { className: 'anh-s-soft' }, __( 'It can be changed by those who manage shows.', 'autonewshost' ) ),
			data.models
				.filter( ( group ) => ! group.ok )
				.map( ( group ) => el( 'p', { key: group.id, className: 'anh-s-soft' }, group.label + ': ' + group.error ) ),
			data.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: busy, onClick: save }, __( 'Save the model', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', disabled: busy, onClick: () => setDraft( { connection: '', model: '', fallback_connection: '', fallback_model: '' } ) }, __( 'As in the newsroom', 'autonewshost' ) )
				)
		);
	}

	/* Which ways to a video this show goes, before the choice of its newsroom (issue #563). */
	function ShowWays( { id } ) {
		const loaded = useData( REST + '/' + id + '/wege' );
		const [ changed, setChanged ] = useState( null );
		const [ draft, setDraft ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const data = changed || loaded.data;
		const chosen = draft || ( data ? data.chosen : [] );
		function toggle( way ) {
			setDraft( chosen.includes( way ) ? chosen.filter( ( each ) => each !== way ) : chosen.concat( [ way ] ) );
		}
		function move( position, step ) {
			const next = chosen.slice();
			const to = position + step;
			if ( to < 0 || to >= next.length ) {
				return;
			}
			next[ position ] = chosen[ to ];
			next[ to ] = chosen[ position ];
			setDraft( next );
		}
		async function save() {
			setBusy( true );
			setError( null );
			try {
				setChanged( await post( '/' + id + '/wege', { ways: chosen } ) );
				setDraft( null );
				notify( __( 'Saved.', 'autonewshost' ) );
			} catch ( failure ) {
				setError( failure );
			} finally {
				setBusy( false );
			}
		}
		if ( ! data ) {
			return loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		}
		const order = chosen.map( ( way ) => data.ways.find( ( each ) => each.id === way ) ).filter( Boolean );
		return el(
			Fragment,
			null,
			error && el( Failure, { error } ),
			data.hint ? el( 'p', { className: 'anh-s-soft' }, data.hint ) : null,
			data.ways.map( ( way ) =>
				el(
					'div',
					{ key: way.id, className: 'anh-s-soft' },
					el( CheckboxControl, {
						label: way.label + ' · ' + ( 'paid' === way.cost ? __( 'costs money for every video', 'autonewshost' ) : __( 'costs nothing per video', 'autonewshost' ) ),
						checked: chosen.includes( way.id ),
						disabled: ! data.can_edit || ( 'paid' === way.cost && ! data.can_pay ),
						onChange: () => toggle( way.id ),
						__nextHasNoMarginBottom: true,
					} ),
					! way.available && way.reason ? el( 'p', { className: 'anh-s-soft' }, way.reason ) : null
				)
			),
			order.length > 1 &&
				el(
					'ol',
					{ className: 'anh-s-list' },
					order.map( ( way, position ) =>
						el(
							'li',
							{ key: way.id },
							way.label,
							' ',
							el( Button, { variant: 'tertiary', disabled: ! data.can_edit || 0 === position, onClick: () => move( position, -1 ), 'aria-label': sprintf( __( 'Move %s up', 'autonewshost' ), way.label ) }, '↑' ),
							el( Button, { variant: 'tertiary', disabled: ! data.can_edit || position === order.length - 1, onClick: () => move( position, 1 ), 'aria-label': sprintf( __( 'Move %s down', 'autonewshost' ), way.label ) }, '↓' )
						)
					)
				),
			data.can_edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: busy, onClick: save }, __( 'Save the ways', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', disabled: busy, onClick: () => setDraft( [] ) }, __( 'As in the newsroom', 'autonewshost' ) )
				)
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
			lines.push( production.way ? sprintf( __( 'Video: %1$s over %2$s.', 'autonewshost' ), production.name, production.way ) : sprintf( __( 'Video: %s.', 'autonewshost' ), production.name ) );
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

	/* One show. Every part saves on its own and hands the answer to onShow. */

	function Content( { show, formats, newsroom, newsrooms, onShow } ) {
		const format = formats.find( ( entry ) => entry.id === show.format );
		const sections = show.sections.map( ( row ) => row.section );
		const save = async ( values ) => onShow( await post( '/' + show.id, values ) );
		const known = ( newsroom && newsroom.ressorts ) || [];
		const optional = Boolean( format && format.focus_optional );
		const themed = optional || Boolean( format && format.focus );
		const topics = useData( themed ? REST + '/schwerpunkte' : '' );
		const list = themed && topics.data;
		const chosen = ( list || [] ).find( ( topic ) => topic.slug === show.focus );
		const state = [ format ? format.label : show.format, ...( chosen ? [ chosen.name ] : [] ), sections.length ? sections.join( ', ' ) : __( 'All sections of the newsroom', 'autonewshost' ) ].join( ' · ' );
		const told = ( format && format.roles ) || [];
		// Whether this show type may carry an analysis or a commentary as a section after its stories.
		const section = Boolean( format && format.commentary );
		const lengths = formats
			/* translators: 1: type of a show, 2: shortest, 3: longest length in seconds. */
			.map( ( entry ) => sprintf( __( '%1$s: %2$d to %3$d', 'autonewshost' ), entry.label, entry.duration.min, entry.duration.max ) )
			.join( ', ' );
		return el(
			Part,
			{ title: __( 'Content', 'autonewshost' ), state },
			topics.error && el( Failure, { error: topics.error, retry: topics.reload } ),
			list && ! chosen && ( ! optional || show.focus ) && el(
				'p',
				{ className: 'anh-r-note' },
				list.length
					? __( 'Choose the focus topic of this show. Without one its episodes are skipped.', 'autonewshost' )
					: __( 'There is no focus topic yet. Without one the episodes of this show are skipped.', 'autonewshost' )
			),
			told.includes( 'open' ) && ! show.include_unverifiable && el( 'p', { className: 'anh-s-soft' }, __( 'What is still open is told more fully if the release rules also allow events that cannot be verified.', 'autonewshost' ) ),
			told.includes( 'analysis' ) && el( 'p', { className: 'anh-s-soft' }, __( 'An analysis is written from the documented facts. The words of a commentary come from the person named, who writes them into each episode before it can be approved. A story that only a single source reports is never enough for an episode on its own.', 'autonewshost' ) ),
			told.includes( 'difference' ) && ! show.include_contradictory && el( 'p', { className: 'anh-s-soft' }, __( 'Media that contradict each other only appear if the release rules also allow events with contradictory sources.', 'autonewshost' ) ),
			told.includes( 'position' ) && el( 'p', { className: 'anh-s-soft' }, __( 'Each episode takes up one story on which media take different positions. If there is none, the episode is skipped.', 'autonewshost' ) ),
			told.includes( 'position' ) && ! show.include_contradictory && el( 'p', { className: 'anh-r-note' }, __( 'Stories on which media contradict each other are left out until the release rules allow events with contradictory sources.', 'autonewshost' ) ),
			show.can.edit && el( Edit, {
				values: { title: show.title, format: show.format, ...( told.includes( 'analysis' ) || section ? { commentary: show.commentary, comment_author: show.comment_author, commentary_section: show.commentary_section } : {} ), ...( list ? { focus: chosen ? show.focus : '' } : {} ), sections: show.sections.map( ( row ) => ( row.weight === 1 ? row.section : row.section + ':' + row.weight ) ).join( '\n' ) },
				fields: [
					{ name: 'title', label: __( 'Title', 'autonewshost' ), required: true },
					{ name: 'format', label: __( 'Show type', 'autonewshost' ), type: 'select', options: formats.map( ( entry ) => ( { value: entry.id, label: entry.label } ) ) },
					...( told.includes( 'analysis' ) || section ? [
						...( section ? [ { name: 'commentary_section', label: __( 'Analysis or commentary after the stories', 'autonewshost' ), type: 'checkbox', help: __( 'The section takes up one story of the episode: the first that does not rest on a single source alone. It says itself what it is; the episode keeps its name and its label.', 'autonewshost' ) } ] : [] ),
						{ name: 'commentary', label: __( 'Kind', 'autonewshost' ), type: 'select', options: [ { value: 'analysis', label: __( 'Analysis', 'autonewshost' ) }, { value: 'comment', label: __( 'Commentary of a person', 'autonewshost' ) } ] },
						{ name: 'comment_author', label: __( 'Name of the person who writes the commentary', 'autonewshost' ), help: __( 'Required for a commentary. The name is spoken at the start and at the end.', 'autonewshost' ) },
					] : [] ),
					...( list ? [ {
						name: 'focus',
						label: __( 'Focus topic', 'autonewshost' ),
						type: 'select',
						options: options( Object.fromEntries( list.map( ( topic ) => [ topic.slug, topic.name ] ) ), __( 'None chosen', 'autonewshost' ) ),
						help: optional ? __( 'If one is chosen, the show only takes up stories of this topic.', 'autonewshost' ) : __( 'The show only tells stories of this topic.', 'autonewshost' ),
					} ] : [] ),
					{
						name: 'sections',
						label: __( 'Sections and weights', 'autonewshost' ),
						type: 'textarea',
						help: __( 'One per line, "name" or "name:weight" (1 to 100). Empty means all sections of the newsroom.', 'autonewshost' )
							/* translators: %s: list of sections. */
							+ ( known.length ? ' ' + sprintf( __( 'The newsroom has: %s.', 'autonewshost' ), known.join( ', ' ) ) : '' ),
					},
				],
				onSave: ( values ) => save( { ...values, sections: lines( values.sections ) } ),
			} ),
			show.can.edit && el(
				More,
				null,
				el( Edit, {
					values: {
						length: show.length,
						max_items: show.max_items,
						language: show.language,
						blocked_sources: show.blocked_sources.join( '\n' ),
						blocked_terms: show.blocked_terms.join( '\n' ),
						newsroom_id: show.newsroom_id,
					},
					fields: [
						/* translators: %s: list of show types with their shortest and longest length. */
						{ name: 'length', label: __( 'Length in seconds', 'autonewshost' ), type: 'number', min: 0, help: __( '0 takes the length of the show type.', 'autonewshost' ) + ' ' + sprintf( __( 'Possible: %s.', 'autonewshost' ), lengths ) },
						{ name: 'max_items', label: __( 'Maximum number of stories', 'autonewshost' ), type: 'number', min: 0, help: __( '0 takes the number of the show type.', 'autonewshost' ) },
						{ name: 'language', label: __( 'Language', 'autonewshost' ), help: __( 'Code such as de or en_US. Empty takes the language of the newsroom.', 'autonewshost' ) },
						{ name: 'blocked_sources', label: __( 'Blocked sources', 'autonewshost' ), type: 'textarea', help: __( 'One domain per line.', 'autonewshost' ) },
						{ name: 'blocked_terms', label: __( 'Blocked terms', 'autonewshost' ), type: 'textarea', help: __( 'One per line.', 'autonewshost' ) },
						...( newsrooms.length > 1 ? [ { name: 'newsroom_id', label: __( 'Newsroom', 'autonewshost' ), type: 'select', options: newsrooms.map( ( room ) => ( { value: room.id, label: room.name } ) ) } ] : [] ),
					],
					onSave: ( values ) => save( { ...values, blocked_sources: lines( values.blocked_sources ), blocked_terms: lines( values.blocked_terms ) } ),
				} )
			)
		);
	}

	const DAYS = [ 1, 2, 3, 4, 5, 6, 7 ];

	function planText( plan ) {
		if ( ! plan ) {
			return __( 'No fixed times', 'autonewshost' );
		}
		const parts = [ ...plan.times ];
		if ( plan.interval ) {
			/* translators: 1: minutes, 2: first, 3: last time of a day. */
			parts.push( sprintf( __( 'every %1$d minutes from %2$s to %3$s', 'autonewshost' ), plan.interval, plan.from, plan.to ) );
		}
		const days = plan.weekdays.length && plan.weekdays.length < 7 ? plan.weekdays.map( ( day ) => weekdays[ day - 1 ] ).join( ', ' ) : __( 'daily', 'autonewshost' );
		const text = parts.length ? parts.join( ', ' ) + ' · ' + days : __( 'No fixed times', 'autonewshost' );
		return plan.enabled ? text : __( 'Paused', 'autonewshost' ) + ' · ' + text;
	}

	/*
	 * A schedule is a record of its own that several shows may follow. Here it is part of the show:
	 * if others follow it too, saving gives this show its own one, so that theirs does not change.
	 */
	function Times( { show, onShow } ) {
		const plan = useData( show.schedule_id ? REST + '/zeitplaene/' + show.schedule_id : '' );
		const title = __( 'Times', 'autonewshost' );
		const gone = plan.error && plan.error.data && plan.error.data.status === 404;
		if ( show.schedule_id && ! plan.data && ! gone ) {
			return el( Part, { title, state: plan.error ? plan.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		const others = plan.data ? plan.data.shows.filter( ( other ) => other.id !== show.id ) : [];
		const hidden = plan.data ? plan.data.other_shows : 0;
		const shared = others.length + hidden > 0;
		const start = plan.data || { enabled: true, times: [], interval: 0, from: '00:00', to: '23:59', weekdays: [], exceptions: [] };
		const state = planText( plan.data ) + ( show.next ? ' · ' + sprintf( /* translators: %s: date and time. */ __( 'next: %s', 'autonewshost' ), when( show.next ) ) : '' );
		// Only active shows can get a schedule.
		const editable = show.can.schedule && ( show.active || ( plan.data && ! shared ) );

		async function save( values ) {
			const days = ticked( 'day', DAYS, values );
			if ( ! days.length ) {
				throw { message: __( 'Choose at least one day.', 'autonewshost' ) }; // eslint-disable-line no-throw-literal
			}
			const data = {
				enabled: values.enabled,
				times: words( values.times ),
				interval: values.interval || 0,
				from: values.from,
				to: values.to,
				weekdays: days.length === 7 ? [] : days,
				exceptions: words( values.exceptions ),
			};
			if ( plan.data && ! shared ) {
				await post( '/zeitplaene/' + show.schedule_id, data );
				plan.reload();
			} else {
				await post( '/zeitplaene', { ...data, title: show.title, shows: [ show.id ] } );
			}
			onShow();
		}

		return el(
			Part,
			{ title, state },
			show.can.schedule && ! editable && el( 'p', { className: 'anh-s-soft' }, __( 'Activate the show to set its times.', 'autonewshost' ) ),
			editable && shared &&
				el(
					'p',
					{ className: 'anh-r-note' },
					sprintf(
						/* translators: %s: names or number of shows. */
						__( 'These times also apply to: %s. If you save, this show gets its own times; the others keep theirs.', 'autonewshost' ),
						[
							...others.map( ( other ) => other.title ),
							/* translators: %d: number of shows. */
							...( hidden ? [ sprintf( _n( '%d show of another newsroom', '%d shows of other newsrooms', hidden, 'autonewshost' ), hidden ) ] : [] ),
						].join( ', ' )
					)
				),
			editable && el( Edit, {
				values: {
					times: start.times.join( ' ' ),
					...ticks( 'day', DAYS, start.weekdays.length ? start.weekdays : DAYS ),
					enabled: start.enabled,
					interval: start.interval,
					from: start.from,
					to: start.to,
					exceptions: start.exceptions.join( ' ' ),
				},
				fields: [
					{ name: 'times', label: __( 'Fixed times', 'autonewshost' ), help: __( 'HH:MM, separated by spaces, in the time zone of the website.', 'autonewshost' ) },
					...DAYS.map( ( day ) => ( { name: 'day' + day, label: weekdays[ day - 1 ], type: 'checkbox' } ) ),
					{ name: 'interval', label: __( 'Interval in minutes', 'autonewshost' ), type: 'number', min: 0, max: 1440, help: __( 'Additional times at this interval; 0 switches it off.', 'autonewshost' ) },
					{ name: 'from', label: __( 'Interval from', 'autonewshost' ), type: 'time' },
					{ name: 'to', label: __( 'Interval to', 'autonewshost' ), type: 'time' },
					{ name: 'exceptions', label: __( 'Days without an episode', 'autonewshost' ), help: __( 'YYYY-MM-DD, separated by spaces.', 'autonewshost' ) },
					{ name: 'enabled', label: __( 'Produce episodes at these times', 'autonewshost' ), type: 'checkbox' },
				],
				onSave: save,
			} )
		);
	}

	function Presenters( { show, formats, onShow } ) {
		const staff = useData( '/autonewshost/v1/redaktion/mitarbeiter?role=presenter&active=1&per_page=100&newsroom=' + show.newsroom_id );
		const title = __( 'Presenters', 'autonewshost' );
		if ( ! staff.data ) {
			return el( Part, { title, state: staff.error ? staff.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		if ( ! staff.data.length ) {
			return el( Part, { title, state: __( 'This newsroom has no presenter.', 'autonewshost' ) }, el( 'a', { href: link( 'redaktion' ) }, __( 'Open the newsroom', 'autonewshost' ) ) );
		}
		const type = formats.find( ( format ) => format.id === show.format ) || { presenters: { min: 1, max: 1 } };
		const { min, max } = type.presenters;
		const talk = ( type.roles || [] ).includes( 'question' );
		const discussion = ( type.roles || [] ).includes( 'position' );
		const count = Math.min( Math.max( show.presenters.count, min ), max );
		const ids = staff.data.map( ( member ) => member.id );
		const chosen = staff.data.filter( ( member ) => show.presenters.ids.includes( member.id ) );
		const speaking = chosen.length ? chosen : staff.data;
		const names = speaking.map( ( member ) => member.name ).join( ', ' );
		// Who of them the videos show as a neutral place: no figure, no own picture, or a picture that is gone.
		const unseen = speaking.filter( ( member ) => member.avatar && member.avatar.why );
		const state = [
			/* translators: %s: names of presenters. */
			chosen.length ? names : sprintf( __( 'Everybody: %s', 'autonewshost' ), names ),
			/* translators: %d: number of presenters. */
			...( count > 1 ? [ sprintf( __( '%d per episode', 'autonewshost' ), count ) ] : [] ),
		].join( ' · ' );
		return el(
			Part,
			{ title, state },
			max > staff.data.length && el(
				'p',
				{ className: count > staff.data.length ? 'anh-r-note' : 'anh-s-soft' },
				/* translators: %d: number of presenters. */
				min > staff.data.length ? sprintf( missing.presenters, min ) : sprintf( _n( 'This newsroom has only %d active presenter. With more of them, several can speak in one episode.', 'This newsroom has only %d active presenters. With more of them, more can speak in one episode.', staff.data.length, 'autonewshost' ), staff.data.length ),
				' ',
				el( 'a', { href: link( 'redaktion', 'team' ) }, __( 'Open the team', 'autonewshost' ) )
			),
			unseen.length > 0 && el(
				'p',
				{ className: 'anh-r-note is-error' },
				__( 'The videos cannot show:', 'autonewshost' ),
				' ',
				unseen.map( ( member, index ) =>
					el(
						Fragment,
						{ key: member.id },
						index > 0 ? ', ' : '',
						el( 'a', { href: link( 'redaktion', 'team', member.id ) }, member.name ),
						' (' + ( lookWhy[ member.avatar.why ] || member.avatar.why ) + ')'
					)
				),
				'. ',
				el( 'a', { href: link( 'redaktion', 'team' ) }, __( 'Set an appearance in the team', 'autonewshost' ) )
			),
			talk && el( 'p', { className: 'anh-s-soft' }, __( 'Two presenters talk: the first one asks, the second one answers. Each needs their own voice.', 'autonewshost' ) ),
			discussion && el( 'p', { className: 'anh-s-soft' }, __( 'The first presenter leads the discussion, the others report the positions of the sources. If a story has only two positions, two of them take part. Each needs their own voice.', 'autonewshost' ) ),
			show.can.edit && el( Edit, {
				values: { ...ticks( 'p', ids, show.presenters.ids ), mode: show.presenters.mode, count },
				fields: [
					...( max > min ? [ {
						name: 'count',
						label: __( 'Presenters per episode', 'autonewshost' ),
						type: 'select',
						options: Array.from( { length: max - min + 1 }, ( _, index ) => ( { value: min + index, label: String( min + index ) } ) ),
						help: discussion ? '' : __( 'Several presenters take turns story by story. The first one also speaks the greeting and the sign-off.', 'autonewshost' ),
					} ] : [] ),
					...staff.data.map( ( member ) => ( { name: 'p' + member.id, label: member.name, type: 'checkbox' } ) ),
					{
						name: 'mode',
						label: __( 'Rotation', 'autonewshost' ),
						type: 'select',
						options: options( { fixed: __( 'Always the first one', 'autonewshost' ), rotate: __( 'Take turns, episode by episode', 'autonewshost' ) } ),
						help: __( 'Nobody ticked means all presenters of the newsroom. If none of the ticked ones can appear, another presenter steps in.', 'autonewshost' ),
					},
				],
				// Deactivated presenters are not listed, but stay chosen.
				onSave: async ( values ) =>
					onShow( await post( '/' + show.id + '/moderation', { mode: values.mode, count: Number( values.count ), presenters: [ ...ticked( 'p', ids, values ), ...show.presenters.ids.filter( ( id ) => ! ids.includes( id ) ) ] } ) ),
			} ),
			show.can.edit && count === 2 && ! discussion && el( Edit, {
				values: { together: show.together },
				fields: [ {
					name: 'together',
					label: __( 'Two presenters in the picture', 'autonewshost' ),
					type: 'select',
					options: options( { alternate: __( 'In turns', 'autonewshost' ), ends: __( 'Together for greeting and sign-off', 'autonewshost' ), always: __( 'Together throughout', 'autonewshost' ) } ),
					help: __( 'With one of the two “together” choices, both presenters share the greeting and the sign-off.', 'autonewshost' ) + ' ' + __( 'The video with both in one picture (avatar service) is still untested.', 'autonewshost' ),
				} ],
				onSave: async ( values ) => onShow( await post( '/' + show.id, values ) ),
			} )
		);
	}

	/* Who writes and who makes the video of the next episode. */
	function WhoMakes( { makes } ) {
		if ( ! makes ) {
			return null;
		}
		const texts = makes.texts.join( ', ' ) || __( 'no AI', 'autonewshost' );
		const video = ways[ makes.video ] || makes.video || __( 'no video', 'autonewshost' );
		return el(
			'p',
			{ className: 'anh-s-soft' },
			/* translators: 1: names of AI services, 2: way the video is made. */
			sprintf( __( 'Text: %1$s. Video: %2$s.', 'autonewshost' ), texts, video ),
			makes.settings && el( Fragment, null, ' ', el( 'a', { href: makes.settings }, __( 'Change under Connections', 'autonewshost' ) ) )
		);
	}

	/* Breaking news: whether an episode could be made right now, and what happens if not. */
	function Breaking( { show, onShow } ) {
		const { on, minutes, person, deputy, ready, checks, ways: chain, service } = show.eilmeldung;
		const staff = useData( show.can.edit ? '/autonewshost/v1/redaktion/mitarbeiter?role=presenter&active=1&per_page=100&newsroom=' + show.newsroom_id : '' );
		const why = ( reason ) => reasons[ reason ] || ( reason.startsWith( 'This episode costs ' ) ? __( 'One episode costs more than a limit allows.', 'autonewshost' ) : reason );
		const team = [ link( 'redaktion', 'team' ), __( 'Open the team', 'autonewshost' ) ];
		const lacks = {
			picture: __( 'has no picture', 'autonewshost' ),
			start: __( 'start pictures are missing', 'autonewshost' ),
			voice: __( 'has no voice in the language of the show', 'autonewshost' ),
		};
		const rows = checks.map( ( check ) => {
			if ( check.key === 'person' || check.key === 'deputy' ) {
				const links = [];
				if ( check.lacks.includes( 'start' ) && HAS_START ) {
					links.push( [ link( 'startbilder', show.id ), __( 'To the start pictures', 'autonewshost' ) ] );
				}
				if ( check.id && check.lacks.some( ( name ) => name !== 'start' ) ) {
					links.push( [ link( 'redaktion', 'team', check.id ), __( 'Add picture and voice', 'autonewshost' ) ] );
				}
				if ( ! check.id && staff.data && staff.data.length < 2 ) {
					links.push( team );
				}
				return {
					...check,
					title: check.key === 'person' ? __( 'Person', 'autonewshost' ) : __( 'Deputy', 'autonewshost' ),
					text: check.id ? [ check.name, ...( check.ok ? [ __( 'picture and voice are there', 'autonewshost' ) ] : check.lacks.map( ( name ) => lacks[ name ] ) ) ].join( ' · ' ) : __( 'Nobody is chosen.', 'autonewshost' ),
					links,
				};
			}
			if ( check.key === 'service' ) {
				return {
					...check,
					title: __( 'Service', 'autonewshost' ),
					text: check.ok ? ways[ check.way ] || check.way : __( 'No way of making a video or sound is set up.', 'autonewshost' ) + ( check.reason ? ' ' + why( check.reason ) : '' ),
					links: service && check.way !== 'avatar' ? [ [ service, __( 'Set up the avatar service', 'autonewshost' ) ] ] : [],
				};
			}
			return {
				...check,
				title: __( 'Costs', 'autonewshost' ),
				text: [
					check.ok ? __( 'fit into all limits', 'autonewshost' ) : why( check.reason || '' ) || __( 'A limit is reached.', 'autonewshost' ),
					/* translators: %s: amount in US dollars. */
					...( check.usd ? [ sprintf( __( 'about %s US dollars per episode', 'autonewshost' ), dollars( check.usd ) ) ] : [] ),
				].join( ' · ' ),
				links: service && ! check.ok ? [ [ service, __( 'Change the daily limit or the reserve', 'autonewshost' ) ] ] : [],
			};
		} );
		const names = ( staff.data || [] ).map( ( member ) => ( { value: member.id, label: member.name } ) );
		const nobody = { value: 0, label: __( 'Nobody', 'autonewshost' ) };
		let state = __( 'Switched off: this show waits for its video like any other', 'autonewshost' );
		if ( on ) {
			state = ready ? __( 'Ready: an episode could be made right now', 'autonewshost' ) : __( 'Not ready yet', 'autonewshost' );
		}
		return el(
			Part,
			{ title: __( 'Breaking news', 'autonewshost' ), state, open: ! on || ! ready },
			el(
				'ul',
				{ className: 'anh-s-checks' },
				rows.map( ( row ) =>
					el(
						'li',
						{ key: row.key },
						el( 'strong', null, row.title ),
						el( 'span', null, el( 'span', { className: row.ok ? 'anh-s-ok' : 'anh-s-bad' }, row.ok ? __( 'All set', 'autonewshost' ) : __( 'Missing', 'autonewshost' ) ), ' · ' + row.text ),
						show.can.edit && row.links.map( ( [ href, label ] ) => el( 'a', { key: href, href }, label ) )
					)
				)
			),
			el(
				'div',
				null,
				el( 'p', null, el( 'strong', null, __( 'In an emergency', 'autonewshost' ) ) ),
				el(
					'ol',
					{ className: 'anh-s-list' },
					chain.map( ( way ) => el( 'li', { key: way.id }, ( way.ok && ! way.video && way.id === 'local' ? __( 'Sound only (this server)', 'autonewshost' ) : ways[ way.id ] || way.id ) + ( way.ok ? '' : ' · ' + __( 'not available', 'autonewshost' ) + ( way.reason ? ': ' + why( way.reason ) : '' ) ) ) ),
					el(
						'li',
						{ key: 'text' },
						on
							/* translators: %d: number of minutes. */
							? sprintf( _n( 'Text with sources and rating: at once if nothing else works, at the latest %d minute after the approval. A video that is finished later takes its place.', 'Text with sources and rating: at once if nothing else works, at the latest %d minutes after the approval. A video that is finished later takes its place.', minutes, 'autonewshost' ), minutes )
							: __( 'No text: that needs the switch below.', 'autonewshost' )
					)
				)
			),
			show.can.edit && staff.error && el( Failure, { error: staff.error, retry: staff.reload } ),
			show.can.edit && staff.data && el( Edit, {
				values: { on, person, deputy, minutes: String( minutes ) },
				fields: [
					{ name: 'on', label: __( 'Keep this show ready for breaking news', 'autonewshost' ), type: 'checkbox', help: __( 'The deputy takes over if the first person lacks a picture or a voice, or has a day off. Nothing is published without an approval.', 'autonewshost' ) },
					{ name: 'person', label: __( 'Person', 'autonewshost' ), type: 'select', options: [ nobody, ...names ] },
					{ name: 'deputy', label: __( 'Deputy', 'autonewshost' ), type: 'select', options: [ nobody, ...names ] },
					{ name: 'minutes', label: __( 'Minutes from the approval until the text goes out', 'autonewshost' ), type: 'number' },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/eilmeldung', { on: Boolean( values.on ), person: Number( values.person ), deputy: Number( values.deputy ), minutes: values.minutes } ) ),
			} )
		);
	}

	// Pictures of the fal account, for administrators and only with a connection.
	const HAS_FAL = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'fal' );

	function Studio( { show, onShow } ) {
		const studios = useData( REST + '/studios?per_page=100' );
		const title = __( 'Studio', 'autonewshost' );
		if ( ! studios.data ) {
			return el( Part, { title, state: studios.error ? studios.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		const studio = studios.data.find( ( entry ) => entry.id === show.studio_id );
		const standard = __( 'Standard studio', 'autonewshost' );
		const state = [
			studio ? studio.title : standard,
			/* translators: %s: name of the station. */
			show.station_name ? sprintf( __( 'Station name: %s', 'autonewshost' ), show.station_name ) : __( 'without a station name', 'autonewshost' ),
		].join( ' · ' );
		return el(
			Part,
			{ title, state },
			show.can.studio && el( Edit, {
				values: { studio_id: studio ? studio.id : 0 },
				fields: [
					{
						name: 'studio_id',
						label: __( 'Studio', 'autonewshost' ),
						type: 'select',
						options: [ { value: 0, label: standard }, ...studios.data.map( ( entry ) => ( { value: entry.id, label: entry.title } ) ) ],
						help: __( 'The studio holds the station name, colours, logo, intro and sounds.', 'autonewshost' ),
					},
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/studio', { studio_id: Number( values.studio_id ) } ) ),
			} ),
			show.can.studio &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					studio && el( Button, { variant: 'secondary', href: link( AREA, 'studios', studio.id, show.id ) }, __( 'Edit this studio', 'autonewshost' ) ),
					studio && studio.can.edit && HAS_FAL && el( Button, { variant: 'secondary', href: link( 'fal', 'studio', studio.id, 'background' ) }, __( 'Choose from fal', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', href: link( AREA, 'studios', 'assistent', show.id ) }, __( 'Create a studio', 'autonewshost' ) ),
					el( Button, { variant: 'tertiary', href: link( AREA, 'studios' ) }, __( 'All studios', 'autonewshost' ) )
				)
		);
	}

	/* The announcement of the station before and after each episode. */
	function Announcement( { show, onShow } ) {
		const { announcement: on, announcement_opening: opening, announcement_closing: closing, station_voice: voice } = show;
		return el(
			Part,
			{ title: __( 'Station announcement', 'autonewshost' ), state: on ? __( 'Switched on', 'autonewshost' ) : __( 'Switched off', 'autonewshost' ) },
			el(
				'p',
				{ className: 'anh-s-soft' },
				voice
					/* translators: %s: name of a voice. */
					? sprintf( __( 'The voice of the station speaks it: %s.', 'autonewshost' ), voice )
					: __( 'Without a voice of the service for the station the presenter speaks it. Without a voice service this server speaks it. A voice for the station is chosen in the station style.', 'autonewshost' )
			),
			el( 'p', { className: 'anh-s-soft' }, __( 'A video of the avatar service shows and speaks the announcement with the presenter. The AI disclosure is part of the opening announcement.', 'autonewshost' ) ),
			show.can.edit && el( Edit, {
				values: { announcement: on, announcement_opening: opening, announcement_closing: closing },
				fields: [
					{ name: 'announcement', label: __( 'Announce the station before and after each episode', 'autonewshost' ), type: 'checkbox', help: __( 'It applies to episodes written from now on.', 'autonewshost' ) },
					{ name: 'announcement_opening', label: __( 'Text at the beginning', 'autonewshost' ), type: 'textarea', help: __( 'Short, at most 300 characters. Empty: nothing at this end.', 'autonewshost' ) },
					{ name: 'announcement_closing', label: __( 'Text at the end', 'autonewshost' ), type: 'textarea' },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id, { ...values, announcement: Boolean( values.announcement ) } ) ),
			} )
		);
	}

	/* The visual style of new pictures. Saving only stores it. */
	function VisualStyle( { show, onShow } ) {
		const { data: choices, error, reload } = useData( REST + '/stile' );
		const title = __( 'Visual style', 'autonewshost' );
		const [ look, setLook ] = useState( { style: show.style, text: show.style_text } );
		const [ busy, run ] = useAction();
		useEffect( () => setLook( { style: show.style, text: show.style_text } ), [ show.style, show.style_text ] );
		if ( ! choices ) {
			return el( Part, { title, state: error ? error.message : __( 'Loading …', 'autonewshost' ) }, error && el( Failure, { error, retry: reload } ) );
		}
		const named = choices.find( ( choice ) => choice.id === show.style );
		const state = show.style === 'own'
			/* translators: %s: description of a visual style. */
			? sprintf( __( 'Own style: %s', 'autonewshost' ), show.style_text )
			: ( named ? named.name : __( 'No visual style', 'autonewshost' ) );
		return el(
			Part,
			{ title, state },
			show.can.edit && el( 'p', { className: 'anh-s-soft' }, __( 'It applies to new start pictures of this show, and to new pictures of its studio if you open the scenes from this show. Pictures that exist stay as they are; start pictures are marked as outdated. Saving orders nothing and costs nothing.', 'autonewshost' ) ),
			show.can.edit && el( StylePicker, { choices, ...look, onChange: setLook } ),
			show.can.edit && el(
				'div',
				{ className: 'anh-r-actions' },
				el( Action, { name: 'save', busy, variant: 'primary', onClick: () => run( 'save', async () => onShow( await post( '/' + show.id, { style: look.style, style_text: look.text } ) ), __( 'Saved.', 'autonewshost' ) ) }, __( 'Save', 'autonewshost' ) )
			)
		);
	}

	/* Whether the start pictures are complete. They have their own area. */
	function StartPictures( { show } ) {
		const { on, total, ready, stale, waits: held } = show.startbilder;
		const state = on
			? [
				/* translators: 1: number of pictures that are there, 2: number of pictures needed. */
				sprintf( __( '%1$d of %2$d ready', 'autonewshost' ), ready, total ),
				/* translators: %d: number of pictures. */
				...( stale ? [ sprintf( _n( '%d outdated', '%d outdated', stale, 'autonewshost' ), stale ) ] : [] ),
			].join( ' · ' )
			: __( 'Switched off', 'autonewshost' );
		return el(
			Part,
			{ title: __( 'Start pictures', 'autonewshost' ), state, open: held },
			el( 'p', { className: 'anh-s-soft' }, held ? __( 'The videos of this show wait until all pictures are there.', 'autonewshost' ) : __( 'Each presenter in each scene of the studio. The clips of the avatar service begin with these pictures.', 'autonewshost' ) ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', href: link( 'startbilder', show.id ) }, __( 'To the start pictures', 'autonewshost' ) ) )
		);
	}

	function Release( { show, onShow } ) {
		const same = __( 'As usual', 'autonewshost' );
		/* translators: %s: rating such as "Several sources". */
		const state = levels[ show.level ] + ' · ' + sprintf( __( 'at least: %s', 'autonewshost' ), ratings[ show.min_rating ] );
		return el(
			Part,
			{ title: __( 'Release', 'autonewshost' ), state },
			show.can.edit && ! show.can.release && el( 'p', { className: 'anh-s-soft' }, __( 'Only people who may approve episodes can change the release rules of a show.', 'autonewshost' ) ),
			show.can.release && show.level !== show.approval &&
				/* translators: %s: approval level. */
				el( 'p', { className: 'anh-r-note' }, sprintf( __( 'The newsroom is stricter than this show, so this counts: %s.', 'autonewshost' ), levels[ show.level ] ) ),
			show.can.release && el( Edit, {
				values: {
					approval: show.approval,
					min_rating: show.min_rating,
					include_contradictory: show.include_contradictory,
					include_unverifiable: show.include_unverifiable,
				},
				fields: [
					{ name: 'approval', label: __( 'Approval', 'autonewshost' ), type: 'select', options: options( levels ) },
					{ name: 'min_rating', label: __( 'Minimum rating', 'autonewshost' ), type: 'select', options: options( ratings ) },
					{ name: 'include_contradictory', label: __( 'Also use events with contradictory sources', 'autonewshost' ), type: 'checkbox' },
					{ name: 'include_unverifiable', label: __( 'Also use events that cannot be verified', 'autonewshost' ), type: 'checkbox' },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id, values ) ),
			} ),
			show.can.release && el(
				More,
				null,
				el( Edit, {
					values: {
						breaking_level: show.release.breaking_level,
						on_failure: show.release.on_failure,
						max_per_day: show.release.max_per_day,
						second_review: show.release.second_review,
					},
					fields: [
						{ name: 'breaking_level', label: __( 'Level for breaking news', 'autonewshost' ), type: 'select', options: options( levels, same ) },
						{ name: 'on_failure', label: __( 'If a rule fails', 'autonewshost' ), type: 'select', options: options( failures ) },
						{ name: 'max_per_day', label: __( 'Approved episodes per day at most', 'autonewshost' ), type: 'number', min: 0 },
						{ name: 'second_review', label: __( 'Another virtual staff member checks the text with the AI.', 'autonewshost' ), type: 'checkbox' },
					],
					onSave: async ( values ) => onShow( await post( '/' + show.id + '/freigaberegeln', values ) ),
				} )
			)
		);
	}

	function Channels( { show, onShow } ) {
		const all = Object.keys( channels );
		const names = all.filter( ( key ) => show.channels.includes( key ) ).map( ( key ) => channels[ key ] );
		const chat = show.telegram && show.channels.includes( 'telegram' );
		return el(
			Part,
			{ title: __( 'Channels', 'autonewshost' ), state: names.length ? names.join( ', ' ) : __( 'None: episodes stay internal', 'autonewshost' ) },
			show.can.edit && el( Edit, {
				values: ticks( '', all, show.channels ),
				fields: all.map( ( key ) => ( { name: key, label: channels[ key ], type: 'checkbox' } ) ),
				onSave: async ( values ) => onShow( await post( '/' + show.id, { channels: ticked( '', all, values ) } ) ),
			} ),
			chat && el( Edit, {
				values: { chat: show.telegram.chat },
				fields: [
					{
						name: 'chat',
						label: __( 'Telegram chat of this show', 'autonewshost' ),
						help: show.telegram.default
							? ( show.telegram.default === 'newsroom'
								? __( 'Channel name such as @name, a numeric chat id or a link to a post in the channel. Empty: the chat of the newsroom.', 'autonewshost' )
								: __( 'Channel name such as @name, a numeric chat id or a link to a post in the channel. Empty: the default chat.', 'autonewshost' ) )
							: __( 'Channel name such as @name, a numeric chat id or a link to a post in the channel. There is no default chat, so nothing is sent without one.', 'autonewshost' ),
						after: ( value, onChange ) => el( TelegramTest, { path: REST + '/' + show.id + '/telegram/test', value, onChange } ),
					},
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/telegram', { chat: values.chat.trim() } ) ),
			} ),
			show.feeds && el( Copy, { label: __( 'Podcast feed', 'autonewshost' ), value: show.feeds.podcast } ),
			show.feeds && el( Copy, { label: __( 'Video feed', 'autonewshost' ), value: show.feeds.video } ),
			show.feeds && ! show.channels.includes( 'website' ) &&
				el( 'p', { className: 'anh-r-note' }, __( 'The feeds list episodes that are published on the website. Without the channel "Website" they stay empty.', 'autonewshost' ) )
		);
	}

	function Budget( { show, onShow } ) {
		const { limits } = show;
		if ( ! limits ) {
			return null;
		}
		const monthly = limits.max_month_usd !== null;
		const state = [
			/* translators: 1: spent, 2: limit, both in US dollars. */
			sprintf( __( 'today %1$s of %2$s USD', 'autonewshost' ), dollars( limits.spent_day_micro / 1e6 ), dollars( limits.max_cost_usd ) ),
			monthly
				/* translators: 1: spent, 2: limit, both in US dollars. */
				? sprintf( __( 'this month %1$s of %2$s USD', 'autonewshost' ), dollars( limits.spent_month_micro / 1e6 ), dollars( limits.max_month_usd ) )
				/* translators: %s: amount in US dollars. */
				: sprintf( __( 'this month %s USD', 'autonewshost' ), dollars( limits.spent_month_micro / 1e6 ) ),
			...( limits.reached ? [ __( 'limit reached', 'autonewshost' ) ] : [] ),
		].join( ' · ' );
		return el(
			Part,
			{ title: __( 'Budget', 'autonewshost' ), state },
			show.can.limit && el( Edit, {
				values: { max_cost_usd: limits.max_cost_usd, max_month_usd: monthly ? limits.max_month_usd : '' },
				fields: [
					{ name: 'max_cost_usd', label: __( 'Daily limit in USD', 'autonewshost' ), type: 'number', min: 0, step: 'any', required: true, help: __( 'A daily limit of 0 pauses the show.', 'autonewshost' ) },
					{ name: 'max_month_usd', label: __( 'Monthly limit in USD', 'autonewshost' ), type: 'number', min: 0, step: 'any', help: __( 'Empty means no monthly limit.', 'autonewshost' ) },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/grenzen', values ) ),
			} )
		);
	}

	function Episodes( { show } ) {
		const [ page, setPage ] = useState( 1 );
		const episodes = useData( REST + '/folgen?per_page=10&show=' + show.id + '&page=' + page );
		let content = el( Loading );
		if ( episodes.error ) {
			content = el( Failure, { error: episodes.error, retry: episodes.reload } );
		} else if ( episodes.data ) {
			content = el( List, {
				label: __( 'Episodes', 'autonewshost' ),
				rows: episodes.data,
				href: ( episode ) => link( AREA, 'folgen', episode.id ),
				empty: __( 'No episodes yet.', 'autonewshost' ),
				page,
				pages: episodes.pages,
				onPage: setPage,
				columns: [
					{ key: 'planned_at', label: __( 'Episode', 'autonewshost' ), render: ( episode ) => when( episode.planned_at || episode.created_at ) },
					{ key: 'status_label', label: __( 'State', 'autonewshost' ) },
					{ key: 'url', label: __( 'Website', 'autonewshost' ), render: ( episode ) => ( episode.url ? el( 'a', { href: episode.url }, __( 'Published', 'autonewshost' ) ) : '–' ) },
				],
			} );
		}
		return el(
			Part,
			{ title: __( 'Episodes', 'autonewshost' ), state: episodes.data ? sprintf( /* translators: %d: number of episodes. */ _n( '%d episode', '%d episodes', episodes.total, 'autonewshost' ), episodes.total ) : '', open: true },
			content
		);
	}

	function Show( { id, newsrooms } ) {
		const loaded = useData( REST + '/' + id );
		const formats = useData( REST + '/formate' );
		const [ saved, setSaved ] = useState( null );
		const [ busy, run ] = useAction();
		const show = saved || loaded.data;
		const newsroom = useData( show ? '/autonewshost/v1/redaktion/' + show.newsroom_id : '' );
		const error = loaded.error || formats.error;
		if ( error ) {
			return el( Failure, { error, retry: loaded.error ? loaded.reload : formats.reload } );
		}
		if ( ! show || ! formats.data ) {
			return el( Loading );
		}
		// The answer to a change is the whole show; without one it is loaded again.
		function onShow( next = null ) {
			setSaved( next );
			if ( ! next ) {
				loaded.reload();
			}
		}
		const props = { show, onShow };
		return el(
			Page,
			null,
			el(
				Header,
				{
					title: show.title,
					intro: show.active ? '' : __( 'This show is deactivated: no episodes are made.', 'autonewshost' ),
					back: { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) },
				},
				show.can.edit &&
					el(
						Action,
						{
							name: 'status',
							busy,
							onClick: () => run( 'status', async () => onShow( await post( '/' + id + '/status', { active: ! show.active } ) ), show.active ? __( 'Show deactivated.', 'autonewshost' ) : __( 'Show activated.', 'autonewshost' ) ),
						},
						show.active ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' )
					),
				show.can.produce && show.active &&
					el(
						Action,
						{
							name: 'produce',
							busy,
							variant: 'primary',
							onClick: () => run( 'produce', async () => go( AREA, 'folgen', ( await post( '/' + id + '/folge' ) ).episode_id ), __( 'The episode has been requested.', 'autonewshost' ) ),
						},
						__( 'Make an episode now', 'autonewshost' )
					)
			),
			show.can.produce && el( WhoMakes, { makes: show.makes } ),
			// Both roles read here which model writes the texts and which ways the show goes.
			el(
				Part,
				{ title: __( 'Who writes the texts', 'autonewshost' ), state: show.writing ? show.writing.text : '' },
				el( ShowWriting, { id: show.id } )
			),
			el(
				Part,
				{ title: __( 'How the videos are made', 'autonewshost' ), state: show.ways_state ? show.ways_state.text : '' },
				el( ShowWays, { id: show.id } )
			),
			el( Episodes, props ),
			el( Content, { ...props, formats: formats.data, newsroom: newsroom.data, newsrooms } ),
			el( Times, props ),
			show.eilmeldung && el( Breaking, props ),
			// A show that stays ready chooses its people there.
			! ( show.eilmeldung && show.eilmeldung.on ) && el( Presenters, { ...props, formats: formats.data } ),
			show.videos && HAS_VIDEOS && el( OwnVideos, props ),
			el( Studio, props ),
			show.startbilder && el(
				Part,
				{
					title: __( 'Moderation in the picture', 'autonewshost' ),
					state: 'scene' === show.startbilder.in_picture ? __( 'In the scene', 'autonewshost' ) : __( 'Embedded', 'autonewshost' ),
				},
				el( InPicture, props )
			),
			el( Announcement, props ),
			el( VisualStyle, props ),
			HAS_START && show.can.edit && show.startbilder && el( StartPictures, props ),
			el( Release, props ),
			el( Channels, props ),
			el( Budget, props )
		);
	}

	/* Own videos as parts of a show or an episode. */

	const HAS_VIDEOS = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'videos' );

	const places = {
		start: __( 'At the very beginning', 'autonewshost' ),
		intro: __( 'After the greeting', 'autonewshost' ),
		headlines: __( 'After the headlines', 'autonewshost' ),
		close: __( 'Before the sign-off', 'autonewshost' ),
		end: __( 'At the very end', 'autonewshost' ),
	};
	/* translators: %d: position of a story in the show. */
	const placeText = ( place ) => places[ place ] || sprintf( __( 'After story %d', 'autonewshost' ), Number( place.replace( 'story_', '' ) ) );

	const fits = {
		pad: __( 'Show everything, with a border if needed', 'autonewshost' ),
		crop: __( 'Fill the picture, cut off what does not fit', 'autonewshost' ),
	};

	const clock = ( seconds ) => Math.floor( Math.round( seconds ) / 60 ) + ':' + String( Math.round( seconds ) % 60 ).padStart( 2, '0' );

	/* What is set for a video, in one line. */
	function videoText( video ) {
		return [
			video.end > 0
				/* translators: 1: start, 2: end of a part of a video, such as 0:05. */
				? sprintf( __( '%1$s to %2$s', 'autonewshost' ), clock( video.start ), clock( video.end ) )
				/* translators: %s: start of a part of a video, such as 0:05. */
				: sprintf( __( 'from %s to the end', 'autonewshost' ), clock( video.start ) ),
			/* translators: %d: volume in percent. */
			video.sound ? sprintf( __( 'sound at %d %%', 'autonewshost' ), video.volume ) : __( 'without sound', 'autonewshost' ),
			video.fit === 'crop' ? __( 'cut to fill the picture', 'autonewshost' ) : __( 'shown completely', 'autonewshost' ),
			video.missing === 'skip' ? __( 'left out if it cannot be used', 'autonewshost' ) : __( 'the episode waits if it cannot be used', 'autonewshost' ),
		].join( ' · ' );
	}

	/* Why a video cannot be used now, and what that means. */
	function VideoProblem( { problem } ) {
		return el(
			'p',
			{ className: 'anh-r-note is-error' },
			problem.message + ' ' + ( problem.missing === 'skip' ? __( 'It is left out until it can be used.', 'autonewshost' ) : __( 'The episode waits until it can be used.', 'autonewshost' ) ),
			HAS_VIDEOS && problem.reason !== 'anh_video_missing' && el( Fragment, null, ' ', el( 'a', { href: link( 'videos', problem.id ) }, __( 'Open the video', 'autonewshost' ) ) )
		);
	}

	/*
	 * Puts in or changes a video. `where` is the field that chooses the place, `limits` what is
	 * possible (Show\Videos::options()), `start` the video that is changed.
	 */
	function VideoFields( { newsroom, start, limits, where, submit, onSave, onCancel } ) {
		const videos = useData( '/autonewshost/v1/videos?newsroom=' + newsroom );
		const [ values, setValues ] = useState( () => ( {
			sound: true,
			volume: 100,
			fit: 'pad',
			...start,
			id: start ? String( start.id ) : '',
			start: start ? start.start : 0,
			end: start && start.end > 0 ? start.end : '',
			missing: limits.may_wait ? ( start || {} ).missing || 'wait' : 'skip',
			[ where.name ]: where.value,
		} ) );
		const chosen = useData( values.id && videos.data && videos.data.videos.some( ( video ) => String( video.id ) === values.id ) ? '/autonewshost/v1/videos/' + values.id : '' );
		if ( ! videos.data ) {
			return videos.error ? el( Failure, { error: videos.error, retry: videos.reload } ) : el( Loading );
		}
		const usable = videos.data.videos.filter( ( video ) => video.state === 'approved' || String( video.id ) === values.id );
		if ( ! usable.length && ! start ) {
			return el(
				'div',
				{ className: 'anh-s-write' },
				el( 'p', null, __( 'There is no approved video in this newsroom yet.', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'secondary', href: link( 'videos' ) }, __( 'To the own videos', 'autonewshost' ) ),
					el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) )
				)
			);
		}
		const entry = chosen.data && ( chosen.data.versions.find( ( version ) => version.state === 'approved' ) || chosen.data.versions[ 0 ] );
		const length = entry ? Math.max( 0, ( Number( values.end ) || entry.seconds ) - ( Number( values.start ) || 0 ) ) : 0;
		const listed = usable.map( ( video ) => ( { value: String( video.id ), label: video.title + ' (' + clock( video.seconds ) + ')' } ) );
		if ( start && ! usable.some( ( video ) => video.id === start.id ) ) {
			// It was deleted; another one can take its place.
			listed.unshift( { value: String( start.id ), label: start.title } );
		}
		return el(
			'div',
			{ className: 'anh-s-write' },
			entry && entry.present && el( 'video', { key: entry.url, className: 'anh-s-media anh-s-reel', src: entry.url, controls: true, preload: 'metadata', playsInline: true, 'aria-label': chosen.data.title } ),
			limits.openhands && el(
				'p',
				{ className: 'anh-r-note' },
				limits.openhands === 'file'
					? __( 'If OpenHands makes the video of the episode, the whole file is transferred to its environment, because this server cannot cut out the chosen part without FFmpeg.', 'autonewshost' )
					: __( 'If OpenHands makes the video of the episode, the chosen part is transferred to its environment.', 'autonewshost' )
			),
			el( Form, {
				values,
				onChange: ( changed ) => setValues( ( before ) => ( { ...before, ...changed, ...( changed.id && changed.id !== before.id ? { start: 0, end: '' } : {} ) } ) ),
				submit,
				fields: [
					{ name: 'id', label: __( 'Video', 'autonewshost' ), type: 'select', required: true, options: [ ...( values.id ? [] : [ { value: '', label: __( 'Choose …', 'autonewshost' ) } ] ), ...listed ], help: __( 'Only approved videos can be chosen.', 'autonewshost' ) },
					{ name: where.name, label: __( 'Place', 'autonewshost' ), type: 'select', options: where.options, help: where.help },
					{ name: 'start', label: __( 'Start in seconds', 'autonewshost' ), type: 'number', min: 0, step: 'any' },
					{
						name: 'end',
						label: __( 'End in seconds', 'autonewshost' ),
						type: 'number',
						min: 0,
						step: 'any',
						/* translators: %d: number of seconds. */
						help: sprintf( __( 'Empty means until the end of the video. At most %d seconds at once.', 'autonewshost' ), limits.longest ),
						/* translators: %s: length, such as 0:20. */
						after: entry && el( 'p', { className: length > limits.longest + 0.1 || length < 1 ? 'anh-s-bad' : 'anh-s-soft' }, sprintf( __( 'Length in the episode: %s', 'autonewshost' ), clock( length ) ) ),
					},
					{ name: 'sound', label: __( 'With the sound of the video', 'autonewshost' ), type: 'checkbox' },
					...( values.sound ? [ { name: 'volume', label: __( 'Volume in percent', 'autonewshost' ), type: 'number', min: 1, max: limits.loudest, help: __( '100 is as loud as the voice.', 'autonewshost' ) } ] : [] ),
					{
						name: 'fit',
						label: __( 'Picture', 'autonewshost' ),
						type: 'select',
						options: options( fits ),
						after: values.fit === 'crop' && el( 'p', { className: 'anh-r-note' }, __( 'What stands at the edge of the video can be cut off, also a label such as “made with AI”. Check that before you use it.', 'autonewshost' ) ),
					},
					...( limits.may_wait ? [ {
						name: 'missing',
						label: __( 'If the video cannot be used', 'autonewshost' ),
						type: 'select',
						options: options( { wait: __( 'The episode waits', 'autonewshost' ), skip: __( 'The episode is made without it', 'autonewshost' ) } ),
						help: __( 'For example because its approval was withdrawn. You always see the reason.', 'autonewshost' ),
					} ] : [] ),
				],
				onSave: ( all ) => onSave( {
					id: Number( all.id ),
					start: Number( all.start ) || 0,
					end: Number( all.end ) || 0,
					sound: Boolean( all.sound ),
					volume: Number( all.volume ) || 100,
					fit: all.fit,
					missing: all.missing,
				}, all[ where.name ] ),
			} ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) ) )
		);
	}

	/* Own videos in every episode of a show. */
	function OwnVideos( { show, onShow } ) {
		const { list: stored, problems, ...limits } = show.videos;
		// Index of the video that is changed, -1 for a new one.
		const [ open, setOpen ] = useState( null );
		const [ busy, run ] = useAction();
		const rank = ( video ) => limits.places.indexOf( video.place );
		const list = [ ...stored ].sort( ( a, b ) => rank( a ) - rank( b ) );
		const waiting = problems.filter( ( problem ) => problem.missing === 'wait' ).length;
		const state = [
			/* translators: %d: number of videos. */
			list.length ? sprintf( _n( '%d in every episode', '%d in every episode', list.length, 'autonewshost' ), list.length ) : __( 'No videos', 'autonewshost' ),
			...( problems.length ? [ waiting ? __( 'new episodes wait', 'autonewshost' ) : __( 'not all can be used', 'autonewshost' ) ] : [] ),
		].join( ' · ' );
		const save = async ( videos ) => {
			onShow( await post( '/' + show.id + '/videos', { videos } ) );
			setOpen( null );
		};
		const act = ( name, videos, text ) => run( name, () => save( videos ), text );
		const swap = ( index ) => list.map( ( video, at ) => ( { [ index ]: list[ index + 1 ], [ index + 1 ]: list[ index ] } )[ at ] || video );
		const form = ( index ) => el( VideoFields, {
			key: index,
			newsroom: show.newsroom_id,
			limits,
			start: list[ index ],
			where: {
				name: 'place',
				value: list[ index ] ? list[ index ].place : 'intro',
				options: limits.places.map( ( place ) => ( { value: place, label: placeText( place ) } ) ),
				help: __( 'If an episode does not have this place, the next one before it counts. The episode tells you so.', 'autonewshost' ),
			},
			submit: list[ index ] ? __( 'Save', 'autonewshost' ) : __( 'Add video', 'autonewshost' ),
			onSave: ( video, place ) => save( list[ index ] ? list.map( ( entry, at ) => ( at === index ? { ...video, place } : entry ) ) : [ ...list, { ...video, place } ] ),
			onCancel: () => setOpen( null ),
		} );
		return el(
			Part,
			{ title: __( 'Own videos', 'autonewshost' ), state, open: problems.length > 0 },
			problems.map( ( problem, index ) => el( VideoProblem, { key: index, problem } ) ),
			el( 'p', { className: 'anh-s-soft' }, __( 'They run in every new episode. An own video is never evidence for a story, and its source is shown in the picture.', 'autonewshost' ) ),
			list.length > 0 && el(
				'ol',
				{ className: 'anh-s-script' },
				list.map( ( video, index ) => el(
					'li',
					{ key: index },
					el( 'strong', null, placeText( video.place ) ),
					el( 'p', null, video.title ),
					el( 'span', { className: 'anh-s-soft' }, videoText( video ) ),
					open === index && form( index ),
					show.can.edit && open === null && el(
						'div',
						{ className: 'anh-r-actions' },
						el( Button, { variant: 'secondary', onClick: () => setOpen( index ) }, __( 'Change', 'autonewshost' ) ),
						list[ index + 1 ] && list[ index + 1 ].place === video.place && el( Action, { name: 'move' + index, busy, onClick: () => act( 'move' + index, swap( index ), __( 'Saved.', 'autonewshost' ) ) }, __( 'Swap with the next one', 'autonewshost' ) ),
						el( Action, { name: 'remove' + index, busy, variant: 'tertiary', destructive: true, onClick: () => act( 'remove' + index, list.filter( ( entry, at ) => at !== index ), __( 'Removed.', 'autonewshost' ) ) }, __( 'Remove', 'autonewshost' ) )
					)
				) )
			),
			open === -1 && form( -1 ),
			show.can.edit && open === null && ( list.length < limits.most
				? el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setOpen( -1 ) }, __( 'Add own video', 'autonewshost' ) ) )
				/* translators: %d: number of videos. */
				: el( 'p', { className: 'anh-s-soft' }, sprintf( __( 'At most %d own videos are possible.', 'autonewshost' ), limits.most ) ) )
		);
	}

	/* What an episode says about videos that are not where or not in it as planned. */
	function VideoNotes( { notes } ) {
		const texts = notes.map( ( note ) => {
			if ( note.note === 'video_left_out' ) {
				/* translators: 1: title of a video, 2: reason. */
				return sprintf( __( 'The video “%1$s” was left out: %2$s', 'autonewshost' ), note.title, gone[ note.reason ] || note.reason );
			}
			/* translators: 1: title of a video, 2: wanted place, 3: actual place, such as "After the greeting". */
			return note.note === 'video_moved' ? sprintf( __( 'This episode does not have the place chosen for the video “%1$s” (%2$s). It comes here instead: %3$s.', 'autonewshost' ), note.title, placeText( note.wanted ), placeText( note.place ) ) : '';
		} ).filter( Boolean );
		return texts.length > 0 && el( 'div', { className: 'anh-r-note' }, texts.map( ( text, index ) => el( 'p', { key: index }, text ) ) );
	}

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

	/* A video in the script of an episode. */
	function VideoBlock( { segment, problem, leftOut } ) {
		return el(
			Fragment,
			null,
			el( 'p', null, segment.video.title ),
			/* translators: %s: author or source of a video. */
			el( 'span', { className: 'anh-s-soft' }, sprintf( __( 'Source: %s', 'autonewshost' ), segment.video.source ) + ' · ' + videoText( segment.video ) ),
			problem && el( VideoProblem, { problem } ),
			leftOut && el( 'p', { className: 'anh-r-note' }, gone[ leftOut.left_out ] || leftOut.left_out )
		);
	}

	// Why a show has no commentary section although it is switched on.
	const noSection = {
		commentary_section_single_source: __( 'No commentary section: every story of this episode rests on a single source alone.', 'autonewshost' ),
		commentary_section_author: __( 'No commentary section: the name of the person who writes it is missing.', 'autonewshost' ),
		commentary_section_no_claims: __( 'No commentary section: there was nothing to say about the story in the words of this show type.', 'autonewshost' ),
		commentary_section_no_analysis: __( 'No commentary section: the AI service did not answer.', 'autonewshost' ),
		commentary_section_nothing_to_compare: __( 'No commentary section: the words could not be compared with the sources.', 'autonewshost' ),
		commentary_section_no_text_in_language: __( 'No commentary section: the AI service did not answer in the language of the show.', 'autonewshost' ),
	};

	function SectionNote( { notes } ) {
		const texts = notes.map( ( note ) => noSection[ note.note ] || '' ).filter( Boolean );
		return texts.length > 0 && el( 'div', { className: 'anh-r-note' }, texts.map( ( text, index ) => el( 'p', { key: index }, text ) ) );
	}

	/* One episode. */

	// Readable text of "missing: voices" and the like, empty for any other message.
	const waits = ( error, needs ) => {
		if ( error.startsWith( 'missing: start pictures: ' ) ) {
			/* translators: %s: list of names, each with scene and format. */
			return sprintf( __( 'The video waits for start pictures: %s', 'autonewshost' ), error.slice( 25 ) );
		}
		const text = error.startsWith( 'missing: ' ) && missing[ error.slice( 9 ) ];
		return text ? sprintf( text, needs ) : '';
	};

	function workText( episode ) {
		const { status, error } = episode.work || { status: '', error: '' };
		if ( episode.status === 'planned' ) {
			if ( error.startsWith( 'limit: ' ) ) {
				return __( 'A limit of the show is reached. The work goes on when the limit allows it.', 'autonewshost' );
			}
			if ( waits( error, episode.needs ) ) {
				return waits( error, episode.needs );
			}
			if ( error.startsWith( 'ai not available: ' ) ) {
				/* translators: %s: name of the AI connection, for administrators with its error. */
				return sprintf( __( 'The AI cannot write the text: %s. The work goes on as soon as it answers, for two days at most.', 'autonewshost' ), error.slice( 18 ) );
			}
			if ( error.endsWith( ' not available' ) ) {
				return __( 'The AI connection is not available or its limit is reached. The work goes on as soon as it answers.', 'autonewshost' );
			}
			return error || __( 'The text is being written. This page updates itself.', 'autonewshost' );
		}
		if ( episode.status !== 'approved' || episode.media ) {
			return '';
		}
		if ( episode.eilmeldung && episode.eilmeldung.text ) {
			return status === 'failed'
				? __( 'This episode is published as text. The video could not be made.', 'autonewshost' )
				: __( 'This episode is published as text. The video takes its place as soon as it is finished.', 'autonewshost' );
		}
		if ( status === 'failed' ) {
			/* translators: %s: error message. */
			return sprintf( __( 'The video could not be made: %s', 'autonewshost' ), error );
		}
		return __( 'The video is being made. This page updates itself.', 'autonewshost' ) + ( error ? ' ' + ( waits( error, episode.needs ) || error ) : '' );
	}

	/* Breaking news: how long everything took since it was triggered. */
	function Took( { times } ) {
		const from = times.triggered || times.approved;
		const list = [
			[ __( 'Triggered', 'autonewshost' ), times.triggered ],
			[ __( 'Approved', 'autonewshost' ), times.approved ],
			[ __( 'First published', 'autonewshost' ), times.published ],
			[ __( 'Video finished', 'autonewshost' ), times.video ],
		];
		/* translators: 1: number of minutes, 2: number of seconds. */
		const after = ( at ) => sprintf( __( 'after %1$d min %2$d s', 'autonewshost' ), Math.floor( ( at - from ) / 60 ), ( at - from ) % 60 );
		return el(
			Part,
			{ title: __( 'Times', 'autonewshost' ), state: times.published ? __( 'First published', 'autonewshost' ) + ' ' + after( times.published ) : __( 'Not published yet', 'autonewshost' ), open: true },
			el( 'ul', { className: 'anh-s-checks' }, list.map( ( [ label, at ] ) => el( 'li', { key: label }, el( 'strong', null, label ), el( 'span', null, at ? when( at ) + ( at > from ? ' · ' + after( at ) : '' ) : '–' ) ) ) )
		);
	}

	/* An entry of the log. Skipped episodes tell why. */
	function logText( { action, details }, needs ) {
		if ( action === 'render_moderation' && details && Array.isArray( details.people ) && details.people.length ) {
			/* translators: %s: names, each with the reason why the video does not show them. */
			return sprintf( __( 'Not in the picture: %s', 'autonewshost' ), details.people.map( ( person ) => person.name + ' (' + ( lookWhy[ person.why ] || person.why ) + ')' ).join( ', ' ) );
		}
		if ( action === 'recast' && details && details.videos !== undefined ) {
			return details.videos ? __( 'Own video left out, because it cannot be used', 'autonewshost' ) : __( 'Own video brought up to date', 'autonewshost' );
		}
		const reason = action === 'skipped' && skipReason( ( details || {} ).reason, needs );
		/* translators: %s: reason why an episode was skipped. */
		return reason ? sprintf( __( 'Skipped: %s', 'autonewshost' ), reason ) : actions[ action ] || action;
	}

	function RuleList( { rules } ) {
		return el(
			'ul',
			{ className: 'anh-s-list' },
			rules.map( ( rule ) =>
				el( 'li', { key: rule.rule, className: rule.ok ? undefined : 'anh-s-bad' }, rule.label + ': ' + ( rule.ok ? __( 'passed', 'autonewshost' ) : __( 'failed', 'autonewshost' ) ) + ( rule.detail ? ' (' + rule.detail + ')' : '' ) )
			)
		);
	}

	function Reel( { reel, may, busy, onMake } ) {
		const making = [ 'queued', 'running' ].includes( reel.status );
		return el(
			Fragment,
			null,
			reel.video && el( 'video', { className: 'anh-s-media anh-s-reel', src: reel.video, controls: true, preload: 'metadata', 'aria-label': __( 'Reel', 'autonewshost' ) } ),
			making && el( 'p', { className: 'anh-s-soft' }, el( Running ), __( 'The reel is being made.', 'autonewshost' ), reel.error ? ' ' + reel.error : '' ),
			/* translators: %s: error message. */
			reel.status === 'failed' && el( 'p', { className: 'anh-s-bad' }, sprintf( __( 'The reel could not be made: %s', 'autonewshost' ), reel.error ) ),
			may && ! reel.video && ! making && el( 'div', { className: 'anh-r-actions' }, el( Action, { name: 'reel' + reel.event_id, busy, onClick: onMake }, __( 'Make reel', 'autonewshost' ) ) )
		);
	}

	/* Changes one block of the spoken text. The text stays in the field if it is refused. */
	function Write( { segment, busy, onSave, onCancel } ) {
		const [ text, setText ] = useState( segment.text );
		return el(
			'div',
			{ className: 'anh-s-write' },
			el( TextareaControl, {
				label: __( 'Spoken text', 'autonewshost' ),
				rows: 8,
				value: text,
				onChange: setText,
				/* translators: %s: sentences. */
				help: segment.fixed.length ? sprintf( __( 'Must stay as it is: %s', 'autonewshost' ), segment.fixed.join( ' … ' ) ) : undefined,
				__nextHasNoMarginBottom: true,
			} ),
			el( 'p', { className: 'anh-s-soft' }, __( 'Saving makes a new version that a person has to approve. Names and numbers are compared with the material again.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Action, { name: 'edit', busy, variant: 'primary', onClick: () => onSave( text ) }, __( 'Save text', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) )
			)
		);
	}

	/* Telegram message and social posts of an episode. */
	function Distribution( { id, approved, onChange } ) {
		const path = '/folgen/' + id + '/versand';
		const loaded = useData( REST + path );
		const [ busy, run ] = useAction();
		const [ asked, setAsked ] = useState( false );
		const list = loaded.data || [];
		const moving = list.some( ( entry ) => [ 'queued', 'sending' ].includes( entry.state ) || ( asked && ! entry.state ) );
		useEffect( () => {
			if ( ! moving ) {
				return undefined;
			}
			const timer = setInterval( () => ! document.hidden && loaded.reload(), 10000 );
			return () => clearInterval( timer );
		}, [ moving ] );
		const title = __( 'Distribution', 'autonewshost' );
		if ( ! loaded.data ) {
			return el( Part, { title, state: loaded.error ? loaded.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		const act = ( entry, action, text ) =>
			run(
				entry.id + action,
				async () => {
					try {
						await post( path, { id: entry.id, action, digest: entry.digest, confirmed: entry.unclear } );
						setAsked( true );
					} finally {
						loaded.reload();
						onChange();
					}
				},
				text
			);
		const buttons = {
			release: ( entry, props ) => el( Action, { ...props, variant: 'primary', onClick: () => act( entry, 'release', __( 'The post is on its way.', 'autonewshost' ) ) }, __( 'Release', 'autonewshost' ) ),
			reject: ( entry, props ) => el( Action, { ...props, onClick: () => act( entry, 'reject', __( 'Post rejected.', 'autonewshost' ) ) }, __( 'Reject', 'autonewshost' ) ),
			retry: ( entry, props ) => {
				const onClick = () => act( entry, 'retry', __( 'It is being sent again.', 'autonewshost' ) );
				return entry.unclear
					? el( Careful, { ...props, onClick, label: __( 'Send again', 'autonewshost' ), question: __( 'It did not arrive: send again', 'autonewshost' ) } )
					: el( Action, { ...props, onClick }, __( 'Send again', 'autonewshost' ) );
			},
			withdraw: ( entry, props ) =>
				el( Careful, { ...props, onClick: () => act( entry, 'withdraw', __( 'Post deleted.', 'autonewshost' ) ), label: __( 'Delete at the channel', 'autonewshost' ), question: __( 'Delete for good', 'autonewshost' ) } ),
		};
		const waiting = list.filter( ( entry ) => entry.actions.includes( 'release' ) ).length;
		const wrong = list.filter( ( entry ) => [ 'failed', 'unknown' ].includes( entry.state ) ).length;
		const state = [
			/* translators: %d: number of posts. */
			...( waiting ? [ sprintf( _n( '%d post waits for its release', '%d posts wait for their release', waiting, 'autonewshost' ), waiting ) ] : [] ),
			/* translators: %d: number of messages. */
			...( wrong ? [ sprintf( _n( '%d did not go out safely', '%d did not go out safely', wrong, 'autonewshost' ), wrong ) ] : [] ),
		].join( ' · ' ) || list.map( ( entry ) => entry.channel ).join( ', ' ) || __( 'Nothing sent yet', 'autonewshost' );
		// Before the approval there is only something to see if it was sent once.
		return ( approved || list.length > 0 ) && el(
			Part,
			{ title, state, open: waiting + wrong > 0 },
			list.length > 0 && el(
				'ul',
				{ className: 'anh-s-script' },
				list.map( ( entry ) =>
					el(
						'li',
						{ key: entry.id },
						el( 'strong', null, entry.channel ),
						el( 'p', { className: [ 'failed', 'unknown' ].includes( entry.state ) ? 'anh-s-bad' : undefined }, [ entry.state_label, ...( entry.at ? [ when( entry.at ) ] : [] ) ].join( ' · ' ) ),
						entry.error && el( 'p', null, entry.error ),
						entry.url && el( 'p', null, el( 'a', { href: entry.url, target: '_blank', rel: 'noopener noreferrer' }, __( 'Open post', 'autonewshost' ) ) ),
						entry.text && ( entry.actions.includes( 'release' )
							? el( 'p', { className: 'anh-s-post' }, entry.text )
							: el( More, { label: __( 'Text of the post', 'autonewshost' ) }, el( 'p', { className: 'anh-s-post' }, entry.text ) ) ),
						entry.actions.length > 0 && el( 'div', { className: 'anh-r-actions' }, entry.actions.map( ( action ) => el( Fragment, { key: entry.state + action }, buttons[ action ]( entry, { name: entry.id + action, busy } ) ) ) )
					)
				)
			)
		);
	}

	// The clips of an episode are an area of their own; without it there is no link.
	const HAS_START = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'startbilder' );
	const HAS_CLIPS = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'clips' );

	function Episode( { id } ) {
		const episode = useData( REST + '/folgen/' + id );
		const reels = useData( REST + '/folgen/' + id + '/reels' );
		const [ busy, run ] = useAction();
		// The block being changed: { index, hash } with the version it was opened in.
		const [ writing, setWriting ] = useState( null );
		// The own video being put in or changed: { at, hash }.
		const [ placing, setPlacing ] = useState( null );
		const data = episode.data;
		const reelList = reels.data || [];
		const working = Boolean( data ) && ( data.status === 'planned' || ( data.status === 'approved' && ! data.media && ( data.work || {} ).status !== 'failed' ) );
		const reelling = reelList.some( ( reel ) => [ 'queued', 'running' ].includes( reel.status ) );

		useEffect( () => {
			if ( ! working && ! reelling ) {
				return undefined;
			}
			const timer = setInterval( () => {
				if ( ! document.hidden ) {
					episode.reload();
					reels.reload();
				}
			}, 10000 );
			return () => clearInterval( timer );
		}, [ working, reelling ] );

		if ( ! data ) {
			return episode.error ? el( Failure, { error: episode.error, retry: episode.reload } ) : el( Loading );
		}

		const refresh = () => {
			episode.reload();
			reels.reload();
		};
		// If somebody else was faster, the page shows the new state.
		const decide = ( name, path, text, method ) =>
			run(
				name,
				async () => {
					try {
						await post( '/folgen/' + id + path, { hash: data.hash }, method );
					} finally {
						refresh();
					}
				},
				text
			);
		const makeReel = ( event ) => run( 'reel' + event, async () => {
			await post( '/folgen/' + id + '/reels', { event_id: event } );
			reels.reload();
		}, __( 'The reel has been requested.', 'autonewshost' ) );

		const saveText = ( text ) => run( 'edit', async () => {
			await post( '/folgen/' + id + '/sprechtext', { hash: writing.hash, segment: writing.index, text } );
			setWriting( null );
			refresh();
		}, __( 'Text saved. It waits for approval.', 'autonewshost' ) );

		// Own videos: `at` is the block that is changed, null for a new one.
		const [ ...order ] = data.script ? data.script.segments.keys() : [];
		const arrange = async ( next ) => {
			await post( '/folgen/' + id + '/videos', { hash: placing ? placing.hash : data.hash, order: next } );
			setPlacing( null );
			refresh();
		};
		const placeForm = () => {
			const rest = order.filter( ( index ) => index !== placing.at );
			const name = ( index ) => {
				const segment = data.script.segments[ index ];
				const words = segment.video ? segment.video.title : segment.text;
				return ( segments[ segment.type ] || segment.type ) + ': ' + ( words.length > 50 ? words.slice( 0, 50 ) + ' …' : words );
			};
			return el( VideoFields, {
				key: placing.at,
				newsroom: data.newsroom_id,
				limits: data.videos,
				start: placing.at === null ? undefined : data.script.segments[ placing.at ].video,
				where: {
					name: 'position',
					value: placing.at === null ? 1 : placing.at,
					/* translators: %s: a part of the episode, such as "Greeting: Good evening …". */
					options: [ { value: 0, label: places.start }, ...rest.map( ( index, at ) => ( { value: at + 1, label: sprintf( __( 'After “%s”', 'autonewshost' ), name( index ) ) } ) ) ],
				},
				submit: placing.at === null ? __( 'Add video', 'autonewshost' ) : __( 'Save', 'autonewshost' ),
				onSave: ( video, position ) => arrange( [ ...rest.slice( 0, position ), { ...video, ...( placing.at === null ? {} : { segment: placing.at } ) }, ...rest.slice( position ) ] ),
				onCancel: () => setPlacing( null ),
			} );
		};

		const failed = data.rules.filter( ( rule ) => ! rule.ok );
		const passed = data.rules.filter( ( rule ) => rule.ok );
		const text = workText( data );
		const work = data.work || {};
		const waiting = ( work.start || work.videos || work.avatar ) && { ...work, episode_id: data.id, show_id: data.show_id, type: data.status === 'planned' ? 'episode' : 'render' };
		const facts = [
			data.status_label,
			...( data.breaking ? [ __( 'Breaking news', 'autonewshost' ) ] : [] ),
			...( data.auto_approved ? [ __( 'approved automatically', 'autonewshost' ) ] : [] ),
			/* translators: %d: seconds. */
			...( data.seconds ? [ sprintf( __( 'about %d seconds', 'autonewshost' ), data.seconds ) ] : [] ),
		].join( ' · ' );
		const shown = {};
		const several = data.script && new Set( data.script.segments.filter( ( segment ) => ! segment.video ).map( ( segment ) => segment.speaker ) ).size > 1;

		return el(
			Page,
			null,
			el(
				Header,
				{ title: when( data.planned_at || data.created_at ), intro: facts, back: { href: link( AREA, data.show_id ), label: data.show } },
				data.url && el( Button, { variant: 'secondary', href: data.url }, __( 'View on the website', 'autonewshost' ) ),
				HAS_CLIPS && el( Button, { variant: 'secondary', href: link( 'clips', id ) }, __( 'Clips', 'autonewshost' ) ),
				data.can.approve && el( Action, { name: 'approve', busy, variant: 'primary', onClick: () => decide( 'approve', '/freigeben', __( 'Episode approved.', 'autonewshost' ) ) }, __( 'Approve', 'autonewshost' ) ),
				data.can.withdraw && el( Action, { name: 'withdraw', busy, onClick: () => decide( 'withdraw', '/zuruecknehmen', __( 'Approval withdrawn.', 'autonewshost' ) ) }, __( 'Withdraw approval', 'autonewshost' ) ),
				data.can.reject && ! data.can.withdraw && el( Action, { name: 'reject', busy, onClick: () => decide( 'reject', '/ablehnen', __( 'Episode rejected.', 'autonewshost' ) ) }, __( 'Reject', 'autonewshost' ) ),
				data.can.delete && el( Careful, { name: 'delete', busy, label: __( 'Delete', 'autonewshost' ), question: __( 'Delete for good', 'autonewshost' ), onClick: () => decide( 'delete', '', __( 'Episode deleted.', 'autonewshost' ), 'DELETE' ) } )
			),
			el( ByWhom, { writing: data.writing, production: data.production } ),
			waiting && el( 'div', { className: 'anh-r-note', role: 'status' }, el( Waits, { job: waiting, reload: episode.reload } ) ),
			text && ! waiting && el( Working, { running: working && ! ( data.status === 'planned' && work.error ), error: work.status === 'failed' }, text ),
			data.can.retry && el( 'p', null, el( Action, { name: 'retry', busy, onClick: () => decide( 'retry', '/video-neu', __( 'The video is being made again.', 'autonewshost' ) ) }, __( 'Try the video again', 'autonewshost' ) ) ),
			data.why && el( Part, { title: __( 'Reason', 'autonewshost' ), state: '', open: true }, el( Skipped, { episode: data } ) ),
			/* translators: %s: reason. */
			data.voice_note && el( 'p', { className: 'anh-r-note' }, sprintf( __( 'The voice service did not speak, Piper does: %s', 'autonewshost' ), data.voice_note ) ),
			data.media &&
				el( data.media.mime.startsWith( 'audio/' ) ? 'audio' : 'video', { className: 'anh-s-media', src: data.media.url, controls: true, preload: 'metadata', 'aria-label': __( 'Episode', 'autonewshost' ) } ),
			data.eilmeldung && el( Took, { times: data.eilmeldung.times } ),
			data.rules.length > 0 &&
				el(
					Part,
					{
						title: __( 'Check rules', 'autonewshost' ),
						/* translators: %d: number of rules. */
						state: failed.length ? sprintf( _n( '%d rule is not met', '%d rules are not met', failed.length, 'autonewshost' ), failed.length ) : __( 'All met', 'autonewshost' ),
						open: failed.length > 0,
					},
					failed.length > 0 && el( RuleList, { rules: failed } ),
					passed.length > 0 && el( More, { label: __( 'Rules that are met', 'autonewshost' ) }, el( RuleList, { rules: passed } ) )
				),
			data.script &&
				el(
					Part,
					{ title: __( 'Spoken text', 'autonewshost' ), state: '', open: true },
					reels.error && el( Failure, { error: reels.error, retry: reels.reload } ),
					el( VideoNotes, { notes: data.script.notes } ),
					el( SectionNote, { notes: data.script.notes } ),
					el(
						'ol',
						{ className: 'anh-s-script' },
						data.script.segments.map( ( segment, index ) => {
							// One reel for each story, below its first text; the section has none.
							const reel = segment.event_id && ! segment.section && ! shown[ segment.event_id ] ? reelList.find( ( entry ) => entry.event_id === segment.event_id ) : null;
							shown[ segment.event_id ] = true;
							return el(
								'li',
								{ key: index },
								el( 'strong', null, ( segment.section ? __( 'Commentary section', 'autonewshost' ) + ' · ' : '' ) + ( segments[ segment.type ] || segment.type ) + ( roles[ segment.role ] ? ' · ' + roles[ segment.role ] : '' ) + ( reel && reel.title ? ': ' + reel.title : '' ) ),
								/* translators: %s: name of the presenter. */
								several && ! segment.video && el( 'span', { className: 'anh-s-soft' }, sprintf( __( 'Speaks: %s', 'autonewshost' ), segment.speaker_name || '–' ) ),
								segment.video && el( VideoBlock, { segment, problem: data.videos.problems.find( ( entry ) => entry.segment === index ), leftOut: data.videos.left_out.find( ( entry ) => entry.segment === index ) } ),
								segment.video && placing && placing.at === index && placeForm(),
								segment.video && segment.origin === 'person' && el( 'span', { className: 'anh-s-soft' }, __( 'Put in by hand', 'autonewshost' ) ),
								segment.video && data.can.edit && ! writing && ! placing && el(
									'div',
									{ className: 'anh-r-actions' },
									el( Button, { variant: 'secondary', onClick: () => setPlacing( { at: index, hash: data.hash } ) }, __( 'Change or move video', 'autonewshost' ) ),
									el( Action, { name: 'video' + index, busy, variant: 'tertiary', destructive: true, onClick: () => run( 'video' + index, () => arrange( order.filter( ( at ) => at !== index ) ), __( 'Video removed. The episode waits for approval.', 'autonewshost' ) ) }, __( 'Remove video', 'autonewshost' ) )
								),
								! segment.video && ( data.can.edit && writing && writing.index === index
									? el( Write, { segment, busy, onSave: saveText, onCancel: () => setWriting( null ) } )
									: el( 'p', null, segment.text ) ),
								segment.role === 'comment' && segment.origin !== 'person' && data.can.edit && el( 'p', { className: 'anh-r-note' }, __( 'Write the commentary after the name. The episode cannot be approved without it.', 'autonewshost' ) ),
								segment.role === 'counter' && data.counter && data.counter.events.includes( segment.event_id ) && ! writing && ! placing && el(
									'div',
									{ className: 'anh-r-actions' },
									el( Careful, {
										name: 'counter' + segment.event_id,
										busy,
										/* translators: %s: price in US dollars. */
										label: sprintf( __( 'Search the web for counter positions (about %s)', 'autonewshost' ), data.counter.estimate ),
										question: __( 'Search now, which costs money', 'autonewshost' ),
										onClick: () => run( 'counter' + segment.event_id, async () => {
											try {
												await post( '/folgen/' + id + '/gegenpositionen', { hash: data.hash, event_id: segment.event_id } );
											} finally {
												refresh();
											}
										}, __( 'The search has been made. A new text waits for approval.', 'autonewshost' ) ),
									} )
								),
								segment.claims.length > 0 && ! ( writing && writing.index === index ) && el(
									More,
									{ label: __( 'Claims this rests on', 'autonewshost' ) },
									el( 'ul', { className: 'anh-s-list' }, segment.claims.map( ( claim, place ) => el( 'li', { key: place }, claim ) ) )
								),
								segment.origin === 'person' && ! segment.video && ! ( writing && writing.index === index ) && el( 'span', { className: 'anh-s-soft' }, __( 'Changed by hand', 'autonewshost' ) ),
								data.can.edit && ! writing && ! placing && ! segment.video &&
									el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setWriting( { index, hash: data.hash } ) }, __( 'Change text', 'autonewshost' ) ) ),
								reel && el( Reel, { reel, may: data.can.reel, busy, onMake: () => makeReel( reel.event_id ) } )
							);
						} )
					),
					placing && placing.at === null && placeForm(),
					HAS_VIDEOS && data.can.edit && ! writing && ! placing && data.script.segments.filter( ( segment ) => segment.video ).length < data.videos.most && el(
						Fragment,
						null,
						el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setPlacing( { at: null, hash: data.hash } ) }, __( 'Add own video', 'autonewshost' ) ) ),
						el( 'p', { className: 'anh-s-soft' }, __( 'Every change of a video makes a new version that a person has to approve.', 'autonewshost' ) )
					)
				),
			data.can.send && [ 'approved', 'draft', 'rejected', 'discarded' ].includes( data.status ) && el( Distribution, { key: data.status + data.approved_at, id, approved: data.status === 'approved', onChange: episode.reload } ),
			data.log &&
				el(
					Part,
					{ title: __( 'Log', 'autonewshost' ), state: sprintf( /* translators: %d: number of entries. */ _n( '%d entry', '%d entries', data.log.length, 'autonewshost' ), data.log.length ) },
					data.log.length > 0 &&
						el(
							'ul',
							{ className: 'anh-s-list' },
							data.log.map( ( entry, index ) => el( 'li', { key: index }, [ when( entry.at ), logText( entry, data.needs ), entry.actor_type === 'virtual' ? __( 'virtual', 'autonewshost' ) : __( 'person', 'autonewshost' ) ].join( ' · ' ) ) )
						)
				)
		);
	}

	/* One studio. */

	/* What the studio looks like now, with the way to the pictures of the fal account. */
	function StudioPictures( { studio } ) {
		return el(
			'div',
			{ className: 'anh-s-look' },
			[ 'background', 'logo' ].map( ( slot ) => {
				const [ label ] = slots[ slot ];
				const { url } = studio.files[ slot ];
				return el(
					'figure',
					{ key: slot },
					url ? el( 'img', { src: url, alt: '' } ) : el( 'span', null, __( 'No picture', 'autonewshost' ) ),
					el( 'figcaption', null, label ),
					/* translators: %s: name of the media. */
					el( Button, { variant: 'secondary', href: link( 'fal', 'studio', studio.id, slot ), 'aria-label': sprintf( __( 'Choose from fal: %s', 'autonewshost' ), label ) }, __( 'Choose from fal', 'autonewshost' ) )
				);
			} )
		);
	}

	function Slot( { studio, slot, onStudio } ) {
		const [ label, accept ] = slots[ slot ];
		const stored = studio.media[ slot ];
		const file = studio.files[ slot ];
		const [ chosen, setChosen ] = useState( null );
		const [ source, setSource ] = useState( stored.source );
		const [ rights, setRights ] = useState( stored.rights );
		const [ round, setRound ] = useState( 0 );
		const [ busy, run ] = useAction();
		const text = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, maxLength: 300 };
		const store = async ( entry ) => onStudio( await post( '/studios/' + studio.id, { media: { [ slot ]: entry } } ) );

		async function save() {
			// Before the upload, so that no file is stored in vain.
			if ( ! source.trim() || ! rights.trim() ) {
				throw new Error( __( 'Source and rights are required for every file.', 'autonewshost' ) );
			}
			let { id } = stored;
			if ( chosen ) {
				const body = new window.FormData();
				body.append( 'slot', slot );
				body.append( 'file', chosen );
				id = ( await wp.apiFetch( { path: REST + '/studios/dateien', method: 'POST', body } ) ).id;
			}
			await store( { id, source, rights } );
			setChosen( null );
			setRound( round + 1 );
		}

		async function remove() {
			await store( { id: 0 } );
			setSource( '' );
			setRights( '' );
		}

		return el(
			'section',
			{ className: 'anh-s-slot', 'aria-label': label },
			el( 'h3', { style: { margin: 0 } }, label ),
			file.url && accept.startsWith( 'image' ) && el( 'img', { src: file.url, alt: '' } ),
			file.url && ! accept.startsWith( 'image' ) && el( 'a', { href: file.url }, file.name ),
			studio.can.edit && el( 'input', { key: round, type: 'file', accept, 'aria-label': sprintf( /* translators: %s: name of the media. */ __( 'Choose: %s', 'autonewshost' ), label ), onChange: ( event ) => setChosen( event.target.files[ 0 ] || null ) } ),
			studio.can.edit && [ 'background', 'logo' ].includes( slot ) && HAS_FAL &&
				el( 'a', { href: link( 'fal', 'studio', studio.id, slot ) }, sprintf( /* translators: %s: name of the media. */ __( 'Choose from fal: %s', 'autonewshost' ), label ) ),
			studio.can.edit && ( chosen || stored.id > 0 ) &&
				el(
					Fragment,
					null,
					el( TextControl, { ...text, label: __( 'Source', 'autonewshost' ), value: source, onChange: setSource } ),
					el( TextControl, { ...text, label: __( 'Rights of use', 'autonewshost' ), value: rights, onChange: setRights } ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						el( Action, { name: 'save', busy, onClick: () => run( 'save', save, __( 'Saved.', 'autonewshost' ) ) }, chosen ? __( 'Upload and use', 'autonewshost' ) : __( 'Save', 'autonewshost' ) ),
						stored.id > 0 && el( Action, { name: 'remove', busy, variant: 'tertiary', onClick: () => run( 'remove', remove, __( 'Removed.', 'autonewshost' ) ) }, __( 'Remove', 'autonewshost' ) )
					)
				)
		);
	}

	const HAS_SCENES = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'szenen' );
	const Vorschau = ( window.anhStudioVorschau || {} ).Picture;

	/* Asks before a studio goes to the trash, also what is to become of its entries at fal. */
	function DeleteStudio( { id, used, busy, run, onGone, onCancel } ) {
		const { data, error } = useData( REST + '/studios/' + id + '/ablage' );
		const [ stay, setStay ] = useState( 'stay' );
		const names = data ? Object.values( data.kept ) : [];
		/* translators: %d: number of entries. */
		const question = sprintf( _n( '%d entry of this studio is in the library at fal. What about it when you delete the studio?', '%d entries of this studio are in the library at fal. What about them when you delete the studio?', names.length, 'autonewshost' ), names.length );
		if ( ! data && ! error ) {
			return el( Loading );
		}
		return el(
			'div',
			{ className: 'anh-s-card anh-s-body', style: { paddingTop: '18px' } },
			error && el( Failure, { error } ),
			names.length > 0 && el( 'strong', null, question ),
			names.length > 0 && el( RadioControl, {
				label: question,
				hideLabelFromVision: true,
				selected: stay,
				options: [
					{ value: 'stay', label: __( 'They stay at fal', 'autonewshost' ) },
					{ value: 'remove', label: __( 'I delete them at fal myself and want to see the list', 'autonewshost' ) },
				],
				onChange: setStay,
			} ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Action, {
					name: 'delete',
					busy,
					variant: 'primary',
					destructive: true,
					onClick: () => run( 'delete', async () => {
						await post( '/studios/' + id, {}, 'DELETE' );
						onGone( stay === 'remove' ? { names, link: data.link } : null );
					}, __( 'Studio moved to the trash.', 'autonewshost' ) ),
				}, used ? __( 'Move to trash, its shows get the standard studio', 'autonewshost' ) : __( 'Really move to trash', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) )
			)
		);
	}

	/* The assistant for studios, from the shared script of the workspace. */
	function Assistent( { studio, from } ) {
		const Wizard = ( window.anhStudioAssistent || {} ).Wizard;
		const title = __( 'Create a studio', 'autonewshost' );
		const back = from ? { href: link( AREA, from ), label: __( 'Back to the show', 'autonewshost' ) } : { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
		if ( ! Wizard ) {
			return el( Header, { title, back }, el( 'p', { className: 'anh-s-soft' }, __( 'The assistant is not loaded. Please reload the page.', 'autonewshost' ) ) );
		}
		return el( Wizard, { studio: Number( studio ) || 0, from: Number( from ) || 0 } );
	}

	/* All studios, also those no show uses. */
	function Studios() {
		const studios = useData( REST + '/studios?per_page=100' );
		const title = __( 'All studios', 'autonewshost' );
		const back = { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
		if ( studios.error ) {
			return el( 'div', null, el( Header, { title, back } ), el( Failure, { error: studios.error, retry: studios.reload } ) );
		}
		if ( ! studios.data ) {
			return el( 'div', null, el( Header, { title, back } ), el( Loading ) );
		}
		return el(
			'div',
			null,
			el( Header, { title, intro: __( 'Every studio belongs to all newsrooms together. A studio no show uses is here as well.', 'autonewshost' ), back },
				el( Button, { variant: 'primary', href: link( AREA, 'studios', 'assistent' ) }, __( 'Create a studio', 'autonewshost' ) )
			),
			! studios.data.length && el( 'p', null, __( 'There is no studio yet.', 'autonewshost' ) ),
			el(
				'ul',
				{ className: 'anh-s-list' },
				studios.data.map( ( entry ) => el(
					'li',
					{ key: entry.id },
					el( 'a', { href: link( AREA, 'studios', entry.id ) }, entry.title ),
					el( 'span', { className: 'anh-s-soft' }, ' · ' + ( entry.shows.length
						/* translators: %d: number of shows. */
						? sprintf( _n( '%d show uses it', '%d shows use it', entry.shows.length, 'autonewshost' ), entry.shows.length )
						: __( 'no show uses it yet', 'autonewshost' ) ) ),
					entry.can.edit && el( Button, { variant: 'tertiary', href: link( AREA, 'studios', entry.id, 'assistent' ) }, __( 'Continue the assistant', 'autonewshost' ) )
				) )
			)
		);
	}

	function StudioPage( { id, from } ) {
		const isNew = id === 'neu';
		const loaded = useData( isNew ? '' : REST + '/studios/' + id );
		const [ saved, setSaved ] = useState( null );
		const [ asked, setAsked ] = useState( false );
		const [ left, setLeft ] = useState( null );
		// Every hook of this page stands before the early return below: behind it a hook runs
		// only once the data are there, which breaks the page (React error 310, see issue 592).
		const [ draft, setDraft ] = useState( null );
		const [ busy, run ] = useAction();
		const leave = () => go( ...( from ? [ AREA, from ] : [ AREA ] ) );
		const back = from ? { href: link( AREA, from ), label: __( 'Back to the show', 'autonewshost' ) } : { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
		const studio = isNew
			? { title: '', station_name: '', background_color: '#13243a', accent_color: '#19b9b0', logo_mode: 'plugin', presenter_position: 'right', source_position: 'bottom_left', subtitle_position: 'bottom', shows: [], other_shows: 0, can: { edit: true } }
			: saved || loaded.data;
		if ( ! studio ) {
			return loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		}
		if ( left ) {
			return el(
				Page,
				null,
				el( Header, { title: studio.title, back } ),
				el(
					'div',
					{ className: 'anh-s-card anh-s-body', role: 'status', style: { paddingTop: '18px' } },
					el( 'p', null, __( 'The studio is deleted here. Delete these entries at fal yourself:', 'autonewshost' ) ),
					el( 'ul', { className: 'anh-s-list' }, left.names.map( ( name, index ) => el( 'li', { key: index }, name ) ) ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						el( Button, { variant: 'primary', href: left.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) ),
						el( Button, { variant: 'secondary', onClick: leave }, __( 'Done', 'autonewshost' ) )
					)
				)
			);
		}
		const disabled = ! studio.can.edit;
		const used = [
			...studio.shows.map( ( show ) => show.title ),
			/* translators: %d: number of shows. */
			...( studio.other_shows ? [ sprintf( _n( '%d show of another newsroom', '%d shows of other newsrooms', studio.other_shows, 'autonewshost' ), studio.other_shows ) ] : [] ),
		];
		const pick = ( ...names ) => Object.fromEntries( names.map( ( name ) => [ name, studio[ name ] ] ) );
		const fields = [
			{ name: 'title', label: __( 'Name of the studio', 'autonewshost' ), required: true, disabled },
			{ name: 'station_name', label: __( 'Station name', 'autonewshost' ), disabled, help: __( 'Spoken in the greeting and shown in the picture at the top. May stay empty.', 'autonewshost' ) },
			{ name: 'background_color', label: __( 'Background colour', 'autonewshost' ), type: 'color', disabled },
			{ name: 'accent_color', label: __( 'Accent colour', 'autonewshost' ), type: 'color', disabled },
			...( isNew ? [] : [
				{
					name: 'logo_mode',
					label: __( 'Logo', 'autonewshost' ),
					type: 'select',
					disabled,
					options: options( { plugin: __( 'Autonewshost logo', 'autonewshost' ), own: __( 'Own logo (chosen below)', 'autonewshost' ), none: __( 'No logo', 'autonewshost' ) } ),
				},
			] ),
		];
                /* The three places the picture sets. The picture above the form is their form; this
                   list stays as the text view for keyboard and screen reader. */
                const positions = [
                        {
                                name: 'presenter_position',
                                label: __( 'Place of the embedded figure', 'autonewshost' ),
                                options: options( { left: __( 'Left', 'autonewshost' ), center: __( 'Centre', 'autonewshost' ), right: __( 'Right', 'autonewshost' ) } ),
                                help: __( 'Only for the way "Embedded": where the figure stands in front of the studio picture. Where the moderation stands in the scene is chosen in the show.', 'autonewshost' ),
                        },
                        {
                                name: 'source_position',
                                label: __( 'Sources', 'autonewshost' ),
                                options: options( { bottom_left: __( 'Bottom left', 'autonewshost' ), top_left: __( 'Top left', 'autonewshost' ) } ),
                                help: __( 'The bottom right corner belongs to the AI disclosure.', 'autonewshost' ),
                        },
                        {
                                name: 'subtitle_position',
                                label: __( 'Subtitles', 'autonewshost' ),
                                options: options( { bottom: __( 'Bottom', 'autonewshost' ), top: __( 'Top', 'autonewshost' ) } ),
                        },
                ];
		const values = pick( ...fields.map( ( field ) => field.name ), ...positions.map( ( position ) => position.name ) );
		const current = draft || values;
		const change = ( changed ) => setDraft( { ...current, ...changed } );
		const shown = ( field, value ) => ( field.options ? ( field.options.find( ( option ) => option.value === value ) || {} ).label : value ) || '–';

		return el(
			Page,
			null,
			el(
				Header,
				{
					title: isNew ? __( 'Add studio', 'autonewshost' ) : studio.title,
					/* translators: %s: names of shows. */
					intro: used.length ? sprintf( __( 'Used by: %s. A change applies to all of them.', 'autonewshost' ), used.join( ', ' ) ) : '',
					back,
				},
				! isNew && HAS_SCENES && el( Button, { variant: 'secondary', href: link( 'szenen', id, ...( from ? [ from ] : [] ) ) }, __( 'Scenes', 'autonewshost' ) ),
				! isNew && el( Button, { variant: 'secondary', href: link( 'videos' ) }, __( 'Own videos', 'autonewshost' ) ),
				! isNew && studio.can.edit && ! asked && el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setAsked( true ) }, __( 'Move to trash', 'autonewshost' ) )
			),
			asked && el( DeleteStudio, { id, used: used.length > 0, busy, run, onGone: ( names ) => ( names ? setLeft( names ) : leave() ), onCancel: () => setAsked( false ) } ),
			! isNew && ! disabled && HAS_FAL && el( StudioPictures, { studio } ),
			disabled && el( 'p', { className: 'anh-r-note' }, __( 'You cannot change this studio, because you lack the right or another newsroom uses it.', 'autonewshost' ) ),
			disabled
				? el( 'ul', { className: 'anh-s-list' }, [ ...fields, ...positions ].map( ( field ) => el( 'li', { key: field.name }, field.label + ': ' + shown( field, current[ field.name ] ) ) ) )
				: el( Fragment, null,
					el(
						'section',
						{ className: 'anh-s-card' },
						el( 'div', { className: 'anh-s-head' }, el( 'h2', null, __( 'The picture', 'autonewshost' ) ), el( 'span', null, __( 'Where the figure, the sources and the subtitles stand. Click a box and then a place, or drag the box.', 'autonewshost' ) ) ),
						el( 'div', { className: 'anh-s-body' }, Vorschau ? el( Vorschau, { studio: isNew ? 0 : Number( id ), values: current, onChange: change, editable: true } ) : el( 'p', { className: 'anh-s-soft' }, __( 'The picture cannot be shown in this browser.', 'autonewshost' ) ) )
					),
					el( Form, {
						values: current,
						fields,
						onChange: change,
						submit: isNew ? __( 'Create studio', 'autonewshost' ) : undefined,
						onSave: async ( data ) => {
							if ( isNew ) {
								const created = await post( '/studios', { ...data, shows: from ? [ Number( from ) ] : [] } );
								go( AREA, 'studios', created.id, ...( from ? [ from ] : [] ) );
							} else {
								setSaved( await post( '/studios/' + id, data ) );
							}
						},
					} ) ),
			isNew
				? el( 'p', { className: 'anh-s-soft' }, __( 'Logo, pictures, intro and sounds can be added once the studio exists.', 'autonewshost' ) )
				: el(
					Part,
					{ title: __( 'Files', 'autonewshost' ), state: Object.keys( slots ).filter( ( slot ) => studio.media[ slot ].id ).map( ( slot ) => slots[ slot ][ 0 ] ).join( ', ' ) || __( 'No files', 'autonewshost' ) },
					el( 'p', { className: 'anh-s-soft' }, __( 'With OpenHands everything is used. This server shows the presenter only with the render scripts from worker/ (with their own picture or as a figure); without them neither presenter nor sources, and the history of the episode says so. Intro and outro are part of videos only, up to 30 seconds each; short videos have neither them nor the jingle.', 'autonewshost' ) ),
					Object.keys( slots ).map( ( slot ) => el( Slot, { key: slot, studio, slot, onStudio: setSaved } ) )
				)
		);
	}

	api.register( AREA, function ( { newsroom, newsrooms, path } ) {
		const [ first, second, third ] = path;
		if ( ! first ) {
			return el( Shows, { newsroom } );
		}
		if ( first === 'neu' ) {
			return el( NewShow, { newsroom } );
		}
		if ( first === 'folgen' && second ) {
			return el( Episode, { id: second } );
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
		return el( Show, { id: first, newsrooms } );
	} );
}( window.wp, window.anhRedaktion ) );
