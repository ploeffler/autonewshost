/*
 * Area "Start pictures" of the newsroom workspace.
 *
 *   #/startbilder/12                  all start pictures of show 12
 *   #/startbilder/12/71-desk-portrait one picture: take, correct, make anew, upload
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, Loading, Working, isWorking, link, notify, useData } = api;

	const AREA = 'startbilder';
	const REST = '/autonewshost/v1/startbilder/';
	const POLL = 4000;
	const PAUSE = 400;

	const CSS = `
.anh-b { display: flex; flex-direction: column; gap: 24px; }
.anh-b-part { display: flex; flex-direction: column; gap: 16px; padding-top: 20px; border-top: 1px solid var(--line); }
.anh-b-part > * { max-width: 760px; }
.anh-b-part > .anh-b-grid, .anh-b-part > .anh-b-pair { max-width: none; }
.anh-b-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-b-grid > li { display: flex; min-width: 0; }
.anh-b-tile { flex: 1; display: flex; flex-direction: column; min-width: 0; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: var(--surface, #fff); }
.anh-r a.anh-b-tile { color: var(--ink); text-decoration: none; }
a.anh-b-tile:hover { border-color: var(--field); }
.anh-b-tile img, .anh-b-none { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: contain; background: var(--paper, #edf1f5); }
.anh-b-none { display: flex; align-items: center; justify-content: center; color: var(--ink-soft); }
.anh-b-text { display: flex; flex-direction: column; gap: 4px; padding: 12px 14px 14px; overflow-wrap: anywhere; }
.anh-b-soft { color: var(--ink-soft); }
.anh-b-state { font-weight: 600; }
.anh-b-state::before { content: ""; display: inline-block; width: 10px; height: 10px; margin-right: 8px; border-radius: 50%; background: var(--soft-ink, #8a94a0); }
.anh-b-state.is-present::before { background: #1d7a3e; }
.anh-b-state.is-stale::before, .anh-b-state.is-review::before { background: #c77700; }
.anh-b-state.is-working::before { background: var(--focus, #1f6feb); }
.anh-b-state.is-failed::before, .anh-b-state.is-missing::before { background: #a3160d; }
.anh-b-pair { display: flex; flex-wrap: wrap; gap: 20px; }
.anh-b-figure { flex: 1 1 320px; max-width: 760px; margin: 0; display: flex; flex-direction: column; gap: 10px; }
.anh-b-figure.is-portrait { flex: 0 1 300px; }
.anh-b-frame { position: relative; }
.anh-b-frame img { display: block; width: 100%; border-radius: 14px; background: var(--paper, #edf1f5); }
.anh-b-frame.is-portrait::after { content: ""; position: absolute; left: 0; right: 0; top: 50%; border-top: 2px dashed var(--on-base, #fff); box-shadow: 0 -1px 0 #0b1b2c; }
.anh-b-price { font-size: 20px; font-weight: 700; }
.anh-b-write { position: relative; display: flex; flex-direction: column; gap: 8px; }
.anh-b-write label { font-size: 15px; font-weight: 600; }
.anh-b-write textarea { width: 100%; padding: 10px 12px; border: 1px solid var(--field); border-radius: 10px; background: var(--surface, #fff); color: var(--ink); font: inherit; font-size: 16px; line-height: 1.5; }
.anh-b-choices { margin: 0; padding: 4px; list-style: none; border: 1px solid var(--field); border-radius: 10px; background: var(--surface, #fff); }
.anh-b-choices li { display: flex; flex-wrap: wrap; gap: 2px 10px; align-items: center; min-height: 44px; padding: 6px 10px; border-radius: 8px; cursor: pointer; }
.anh-b-choices li[aria-selected="true"] { background: var(--active, #e3edf7); }
.anh-b-readable { padding: 12px 14px; border: 1px solid var(--line); border-radius: 10px; white-space: pre-wrap; overflow-wrap: anywhere; }
.anh-b-readable mark { padding: 1px 6px; border-radius: 6px; background: var(--active, #cfeff5); color: var(--active-ink, #064a5a); font-weight: 600; }
.anh-b-readable mark.is-unknown { background: #ffe0dd; color: #6f110b; }
.anh-b-prompt { white-space: pre-wrap; overflow-wrap: anywhere; }
.anh-b details > summary { min-height: 44px; display: flex; align-items: center; color: var(--link); font-weight: 600; cursor: pointer; }
.anh-b details > summary::before { content: "+"; width: 20px; }
.anh-b details[open] > summary::before { content: "–"; }
.anh-b input[type="file"] { max-width: 100%; min-height: 44px; font: inherit; }
.anh-b .components-base-control__label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-b input[type="text"] { min-height: 44px; font-size: 16px; }
.anh-b .components-select-control label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-b .components-select-control select { min-height: 44px !important; font-size: 16px !important; }
.anh-b-room { display: block; width: 240px; max-width: 100%; aspect-ratio: 16 / 9; object-fit: contain; border-radius: 10px; background: var(--paper, #edf1f5); }
.anh-b .anh-r-actions .components-button { height: auto; max-width: 100%; white-space: normal; text-align: left; }
@media (max-width: 782px) {
	.anh-b-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
	.anh-b-text { padding: 10px; }
}
`;

	/* The same names as in the area "Studio scenes". */
	const scenes = {
		total: __( 'Wide view', 'autonewshost' ),
		desk: __( 'Desk', 'autonewshost' ),
		screen: __( 'Desk with screen', 'autonewshost' ),
		pair: __( 'Desk for two', 'autonewshost' ),
		talk: __( 'Conversation', 'autonewshost' ),
		round: __( 'Discussion round', 'autonewshost' ),
		close: __( 'Close view', 'autonewshost' ),
		breaking: __( 'Breaking news', 'autonewshost' ),
	};
	const shapes = { landscape: '16:9', portrait: '9:16' };
	/* Poses a person can choose; "scene" is the one that belongs to the scene. */
	const poses = {
		scene: __( 'As the scene', 'autonewshost' ),
		standing: __( 'Standing, without a desk', 'autonewshost' ),
		beside: __( 'Standing next to the screen', 'autonewshost' ),
		chair: __( 'Seated in an armchair, without a table', 'autonewshost' ),
		close: __( 'Close-up', 'autonewshost' ),
		own: __( 'Own pose', 'autonewshost' ),
	};
	/* A posture from a picture is a choice of one picture, never of the whole show. */
	const cellPoses = { ...poses, picture: __( 'From a picture', 'autonewshost' ) };
	const poseNotes = {
		scene: __( 'The pose that belongs to the scene, in most scenes seated at the desk.', 'autonewshost' ),
		standing: __( 'Half figure down to about the hips, free floor.', 'autonewshost' ),
		beside: __( 'Turned slightly, the screen stays visible.', 'autonewshost' ),
		chair: __( 'As in a conversation, for one person.', 'autonewshost' ),
		close: __( 'Head and shoulders, studio out of focus.', 'autonewshost' ),
		own: __( 'In a few words of your own.', 'autonewshost' ),
		picture: __( 'Body posture from a picture you choose. Face, clothes and room stay as in images 1 and 2.', 'autonewshost' ),
	};
	/* Scenes the pose and room of the show are for. */
	const withDesk = [ 'total', 'desk', 'screen', 'pair', 'breaking' ];
	/* Where the person sits or stands; "scene" is the place that belongs to the scene. */
	const places = {
		scene: __( 'As the scene', 'autonewshost' ),
		left: __( 'Left', 'autonewshost' ),
		center: __( 'Centre', 'autonewshost' ),
		right: __( 'Right', 'autonewshost' ),
	};
	const placeNotes = {
		scene: __( 'The place that belongs to the scene.', 'autonewshost' ),
		left: __( 'On the left half of the picture, seen from the viewer.', 'autonewshost' ),
		center: __( 'In the middle of the picture, seen from the viewer. In the scene with the screen this replaces “a little to the side”.', 'autonewshost' ),
		right: __( 'On the right half of the picture, seen from the viewer.', 'autonewshost' ),
	};
	/* Scenes the place of the show is for. 9:16 has no place, and two presenters keep their fixed places. */
	const withPlace = [ 'total', 'desk', 'screen', 'breaking' ];
	const placeable = ( cell ) => withPlace.includes( cell.scene ) && ! cell.partner && cell.format === 'landscape';
	const roomName = ( slot ) => ( slot === 'background' ? __( 'Background of the studio', 'autonewshost' ) : sprintf( /* translators: %s: name of a scene. */ __( 'Picture of the scene “%s”', 'autonewshost' ), scenes[ slot ] ) );
	/* What a picture is made with: its own choice, else that of the show. */
	function applies( show, cell, own ) {
		const desk = withDesk.includes( cell.scene );
		const from = own.pose ? own : show.settings;
		const pose = own.pose || ( desk ? show.settings.pose : 'scene' );
		const room = own.room || ( desk ? show.settings.room : '' );
		const place = own.place || ( placeable( cell ) ? show.settings.place : 'scene' );
		return { pose: pose === 'own' && ! from.own ? 'scene' : pose, own: from.own, room: room === 'scene' ? '' : room, place };
	}
	const states = {
		present: __( 'Ready', 'autonewshost' ),
		missing: __( 'Missing', 'autonewshost' ),
		stale: __( 'Outdated', 'autonewshost' ),
		working: __( 'In progress', 'autonewshost' ),
		review: __( 'New picture to look at', 'autonewshost' ),
		failed: __( 'Failed', 'autonewshost' ),
	};
	/* What has changed since a picture was made. */
	const reasons = {
		picture: __( 'the picture of the person', 'autonewshost' ),
		outfit: __( 'the outfit for this show', 'autonewshost' ),
		scene: __( 'the picture of the scene', 'autonewshost' ),
		appearance: __( 'the description of the person', 'autonewshost' ),
		studio: __( 'the description of the studio', 'autonewshost' ),
		style: __( 'the style of the station', 'autonewshost' ),
		look: __( 'the visual style of the show', 'autonewshost' ),
		pose: __( 'the pose', 'autonewshost' ),
		room: __( 'the picture of the room', 'autonewshost' ),
		place: __( 'the place in the picture', 'autonewshost' ),
	};
	const steps = {
		queued: __( 'The order waits for the next background run.', 'autonewshost' ),
		sending: __( 'The order is being sent to fal.', 'autonewshost' ),
		running: __( 'fal is working on the picture.', 'autonewshost' ),
		ready: __( 'The picture is ready and will be stored.', 'autonewshost' ),
		storing: __( 'The picture is being stored.', 'autonewshost' ),
		done: __( 'The picture is ready and will be stored.', 'autonewshost' ),
		failed: __( 'There is no picture.', 'autonewshost' ),
		unclear: __( 'It is unclear whether fal took the order. It counts as paid and is not sent again. Look at your fal account before you order once more.', 'autonewshost' ),
	};

	/* Helpers. */

	const post = ( path, data = {} ) => wp.apiFetch( { path: REST + path, method: 'POST', data } );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
	/* translators: %s: amount of money. */
	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), amount.toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ) );
	const cellPath = ( show, cell ) => show.id + '/bilder/' + cell.key;
	/* All people of a picture, in the order they sit or stand in it. */
	const who = ( cell ) => ( cell.group ? cell.names || [] : [ cell.left, cell.right ] ).filter( Boolean ).join( ' + ' );
	/* Whether more than one person is in the picture: two presenters, or the group of a discussion. */
	const several = ( cell ) => Boolean( cell.partner || cell.group );
	const what = ( cell ) => scenes[ cell.scene ] + ', ' + shapes[ cell.format ];
	/* A group has its own heading with all names, so its tile leaves them out. */
	const label = ( cell ) => ( cell.group ? '' : several( cell ) ? who( cell ) + ': ' : '' ) + what( cell );
	/* Whether the people who are shown agree; with two or more all of them have to. */
	const agree = ( cell ) => cell.group
		? __( 'I may use this picture, and all people shown agree.', 'autonewshost' )
		: ( cell.partner ? __( 'I may use this picture, and both people shown agree.', 'autonewshost' ) : __( 'I may use this picture, and the person shown agrees.', 'autonewshost' ) );

	/* Number of an order. crypto.randomUUID() is missing on sites without https. */
	function uuid() {
		const bytes = window.crypto.getRandomValues( new Uint8Array( 16 ) );
		bytes[ 6 ] = ( bytes[ 6 ] % 16 ) + 64;
		bytes[ 8 ] = ( bytes[ 8 ] % 64 ) + 128;
		return Array.from( bytes, ( byte, index ) => ( [ 4, 6, 8, 10 ].includes( index ) ? '-' : '' ) + byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}

	/* An order that nobody can repeat without looking at it first. */
	const stuck = ( cell ) => Boolean( cell.order ) && ( cell.order.again || cell.order.state === 'unclear' );
	/* What the button for all missing pictures orders. */
	const wanted = ( cell ) => ! cell.image && ! cell.next && cell.state !== 'working' && ! stuck( cell );
	const possible = ( cell ) => cell.person_picture && cell.studio_picture.id > 0;

	function Part( { title, children } ) {
		return el( 'section', { className: 'anh-b-part' }, el( 'h2', null, title ), children );
	}

	/* One click at a time; run( work ) shows what went wrong and says whether it worked. */
	function useBusy() {
		const [ busy, setBusy ] = useState( false );
		async function run( work ) {
			if ( busy ) {
				return;
			}
			setBusy( true );
			try {
				await work();
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
			setBusy( false );
		}
		return [ busy, run ];
	}

	/* A button that does not take a second click while it works. */
	function Act( { busy, onClick, children, ...props } ) {
		return el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, ...props, onClick: () => busy || onClick() }, children );
	}

	/*
	 * Price of pictures and the button that orders them. The price is asked for again whenever
	 * `asked` changes; numbers of the orders stay, so that a lost answer does not order twice.
	 */
	function Order( { show, cells, fix, text, before, disabled, onChange, asked = '' } ) {
		const keys = cells.map( ( cell ) => cell.key );
		const [ round, setRound ] = useState( 0 );
		const subject = JSON.stringify( [ keys, fix, asked, round ] );
		const [ found, setFound ] = useState( {} );
		const [ numbers, setNumbers ] = useState( () => Object.fromEntries( keys.map( ( key ) => [ key, uuid() ] ) ) );
		const [ busy, run ] = useBusy();
		const price = found.subject === subject ? found : null;
		useEffect( () => {
			let stopped = false;
			const finish = ( answer ) => ! stopped && setFound( { ...answer, subject } );
			post( show.id + '/preis', { cells: keys, fix } ).then( finish, ( error ) => finish( { usd: null, refusal: errorText( error ) } ) );
			return () => {
				stopped = true;
			};
		}, [ subject ] );

		const ready = price && price.usd !== null && ! price.refusal;
		const order = () => run( async () => {
			if ( before ) {
				await before();
			}
			const orders = Object.fromEntries( keys.map( ( key ) => [ key, numbers[ key ] || uuid() ] ) );
			setNumbers( orders );
			try {
				onChange( await post( show.id + '/bilder', { orders, usd: price.usd, fix } ) );
				setNumbers( {} );
			} catch ( error ) {
				setRound( round + 1 );
				if ( error && error.data && error.data.status ) {
					// The server has answered: some may have been ordered, the rest needs new numbers.
					setNumbers( {} );
					onChange( await wp.apiFetch( { path: REST + show.id } ) );
				}
				throw error;
			}
		} );
		const sum = price && price.usd !== null && (
			keys.length > 1
				/* translators: 1: number of pictures, 2: price of all. */
				? sprintf( __( '%1$d pictures cost %2$s together.', 'autonewshost' ), keys.length, dollars( price.usd ) )
				/* translators: %s: price. */
				: sprintf( __( 'This picture costs %s.', 'autonewshost' ), dollars( price.usd ) )
		);
		return el(
			Fragment,
			null,
			el(
				'div',
				{ role: 'status' },
				! price && el( 'p', { className: 'anh-b-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
				sum && el( 'p', { className: 'anh-b-price' }, sum ),
				price && price.refusal && el( 'p', { className: 'anh-r-note is-error' }, price.refusal )
			),
			el( 'div', { className: 'anh-r-actions' }, el( Act, { variant: 'primary', busy, disabled: ! ready || disabled, onClick: order }, text ) )
		);
	}

	/* The list. */

	/* Rooms to choose from. A stored choice stays in the list, also when its picture is gone. */
	function roomOptions( show, chosen ) {
		const slots = show.rooms.map( ( room ) => room.slot );
		if ( chosen && chosen !== 'scene' && ! slots.includes( chosen ) ) {
			slots.push( chosen );
		}
		return slots.map( ( slot ) => ( { value: slot, label: roomName( slot ) } ) );
	}

	function Settings( { show, onChange } ) {
		const { settings } = show;
		const stored = { on: settings.on, mode: settings.mode, per_episode: settings.per_episode, landscape: settings.landscape, portrait: settings.portrait, limit: settings.limit, pose: settings.pose, own: settings.own, nodesk: settings.nodesk, room: settings.room, place: settings.place };
		const [ values, setValues ] = useState( stored );
		const key = JSON.stringify( stored );
		useEffect( () => setValues( stored ), [ key ] );
		/* What the own pictures of one episode and of a month cost, before anything is ordered (issue #561). */
		const [ estimate, setEstimate ] = useState( null );
		useEffect( () => {
			if ( values.mode !== 'episode' ) {
				setEstimate( null );
				return undefined;
			}
			let live = true;
			wp.apiFetch( { path: REST + String( show.id ) + '/schaetzung' } ).then( ( data ) => live && setEstimate( data ), () => {} );
			return () => {
				live = false;
			};
		}, [ values.mode, show.id ] );
		const priceNote = ( data ) => {
			if ( ! data || null === data.usd ) {
				return data && data.refusal ? data.refusal : __( 'The price of the own pictures is not known yet.', 'autonewshost' );
			}
			/* translators: 1: number of pictures, 2: amount per episode, 3: amount per month. */
			return sprintf( __( 'One episode needs about %1$s pictures, about %2$s US dollars; with one episode a day that is about %3$s US dollars a month. The price is checked again against every limit before anything is ordered.', 'autonewshost' ), String( data.pictures ), dollars( data.usd ), dollars( data.usd_month ) );
		};
		return el(
			Part,
			{ title: __( 'Settings', 'autonewshost' ) },
			el( Form, {
				fields: [
					{ name: 'on', type: 'checkbox', label: __( 'Use start pictures in this show', 'autonewshost' ), help: __( 'If one is missing, the video waits. Episodes are made with the avatar service only.', 'autonewshost' ) },
					{ name: 'mode', type: 'select', label: __( 'Start pictures', 'autonewshost' ), help: __( 'Fixed pictures are made once and every episode uses them. New pictures for every episode are made before its video, only for the scenes the script needs, and a person looks at them first. This needs the moderation in the scene and costs money for every episode.', 'autonewshost' ), options: [ { value: 'fixed', label: __( 'Fixed pictures for every episode', 'autonewshost' ) }, { value: 'episode', label: __( 'New pictures for every episode', 'autonewshost' ) } ] },
					/* translators: %s: amount of money. */
					...( show.can.limit ? [ { name: 'per_episode', type: 'number', min: 0, step: '0.01', label: __( 'Limit per episode in US dollars', 'autonewshost' ), help: __( 'Only for the own pictures of one episode. The limits for pictures and the monthly limit of this show apply as well.', 'autonewshost' ) } ] : [] ),
					{ name: 'landscape', type: 'checkbox', label: __( '16:9 for the episodes', 'autonewshost' ) },
					{ name: 'portrait', type: 'checkbox', label: __( '9:16 for short videos', 'autonewshost' ), help: __( 'The picture fills the background, the person in it does not move. Without one a short video looks as before. Whether face and studio come out the same in both formats has not been tried yet, so compare them.', 'autonewshost' ) },
					{ name: 'pose', type: 'select', label: __( 'Pose', 'autonewshost' ), help: __( 'For the wide view, the desk scenes and breaking news. Each picture can have its own.', 'autonewshost' ) + ' ' + poseNotes[ values.pose ], options: Object.entries( poses ).map( ( [ value, label ] ) => ( { value, label } ) ) },
					...( values.pose === 'own' ? [
						{ name: 'own', label: __( 'Own pose', 'autonewshost' ), help: __( 'For example: leaning on a railing, arms relaxed. English works best.', 'autonewshost' ) },
						{ name: 'nodesk', type: 'checkbox', label: __( 'Leave out desk and table', 'autonewshost' ) },
					] : [] ),
					{ name: 'room', type: 'select', label: __( 'Picture of the room', 'autonewshost' ), help: __( 'For the same scenes. A picture without a desk is more reliable than leaving the desk out. The studio does not change.', 'autonewshost' ), options: [ { value: '', label: __( 'The picture of each scene', 'autonewshost' ) }, ...roomOptions( show, values.room ) ] },
					{ name: 'place', type: 'select', label: __( 'Place in the scene', 'autonewshost' ), help: __( 'For the wide view, the desk scenes and breaking news, one person only. Each picture can have its own; 9:16 has no place. Whether the image model keeps the place has not been tried with paid pictures, so look at the picture before you take it.', 'autonewshost' ) + ' ' + placeNotes[ values.place ], options: Object.entries( places ).map( ( [ value, label ] ) => ( { value, label } ) ) },
					/* translators: %s: amount of money. */
					...( show.can.limit ? [ { name: 'limit', type: 'number', min: 0, step: '0.01', label: __( 'Limit per month in US dollars', 'autonewshost' ), help: sprintf( __( 'Only for the start pictures of this show. This month: %s.', 'autonewshost' ), dollars( settings.spent ) ) } ] : [] ),
				],
				values,
				onChange: ( changed ) => setValues( ( before ) => ( { ...before, ...changed } ) ),
				onSave: async ( all ) => onChange( await post( String( show.id ), all ) ),
			} ),
			/* translators: 1: amount spent, 2: limit. */
			! show.can.limit && el( 'p', { className: 'anh-b-soft' }, sprintf( __( 'This month: %1$s of %2$s.', 'autonewshost' ), dollars( settings.spent ), dollars( settings.limit ) ) ),
			values.mode === 'episode' && estimate && el( 'p', { className: 'anh-b-soft', role: 'status' }, priceNote( estimate ) )
		);
	}

	function NoFal() {
		return el( 'p', null, __( 'There is no connection to fal. An administrator can set one up; uploading works without it.', 'autonewshost' ) );
	}

	function Missing( { show, onChange } ) {
		const cells = show.cells.filter( wanted );
		const able = cells.filter( possible );
		const fresh = show.cells.filter( ( cell ) => cell.state === 'review' );
		const pairs = show.pairs_missing.length;
		const [ busy, run ] = useBusy();
		const takeAll = () => run( async () => {
			for ( const cell of fresh ) {
				onChange( await post( cellPath( show, cell ), { action: 'take', image: cell.next.id } ) );
			}
			notify( __( 'Taken.', 'autonewshost' ) );
		} );
		return el(
			Fragment,
			null,
			fresh.length > 0 && el(
				Part,
				{ title: __( 'New pictures', 'autonewshost' ) },
				/* translators: %d: number of pictures. */
				el( 'p', null, sprintf( _n( '%d new picture waits. It is used only after you take it.', '%d new pictures wait. They are used only after you take them.', fresh.length, 'autonewshost' ), fresh.length ) ),
				el( 'div', { className: 'anh-r-actions' }, el( Act, { busy, onClick: takeAll }, __( 'Take all new pictures', 'autonewshost' ) ) )
			),
			cells.length > 0 && el(
				Part,
				{ title: __( 'Make what is missing', 'autonewshost' ) },
				/* translators: %d: number of pictures. */
				el( 'p', null, sprintf( _n( '%d picture is missing.', '%d pictures are missing.', cells.length, 'autonewshost' ), cells.length ) ),
				! show.fal && el( NoFal ),
				show.fal && able.length < cells.length && el(
					'p',
					{ className: 'anh-r-note' },
					show.cells.some( ( cell ) => ! cell.studio_picture.id )
						? __( 'The studio of this show has no picture yet. Without one no start picture can be made.', 'autonewshost' )
						: __( 'Some people have no picture yet. Theirs are left out.', 'autonewshost' ),
					show.studio.id > 0 && show.can.studio && ! show.cells[ 0 ].studio_picture.id && el( 'a', { href: link( 'szenen', show.studio.id, show.id ) }, __( 'To the scenes of the studio', 'autonewshost' ) )
				),
				show.fal && able.length > 0 && el( Order, {
					key: able.map( ( cell ) => cell.key ).join(),
					show,
					cells: able,
					asked: String( show.settings.limit ),
					/* translators: %d: number of pictures. */
					text: sprintf( _n( 'Make %d missing picture', 'Make %d missing pictures', able.length, 'autonewshost' ), able.length ),
					onChange,
				} )
			),
			pairs > 0 && el(
				Part,
				{ title: __( 'Both presenters together', 'autonewshost' ) },
				/* translators: %d: number of pictures. */
				el( 'p', null, sprintf( _n( '%d picture with both presenters is missing.', '%d pictures with both presenters are missing.', pairs, 'autonewshost' ), pairs ) ),
				el( 'p', { className: 'anh-b-soft' }, __( 'Nothing waits for these. Until one is ready, an episode that shows both presenters runs alternately, as before.', 'autonewshost' ) )
			)
		);
	}

	function State( { cell } ) {
		return el(
			Fragment,
			null,
			el( 'span', { className: 'anh-b-state is-' + cell.state }, states[ cell.state ] ),
			/* translators: %s: list of what has changed. */
			cell.changed.length > 0 && el( 'span', { className: 'anh-b-soft' }, sprintf( __( 'Changed since then: %s', 'autonewshost' ), cell.changed.map( ( part ) => reasons[ part ] ).join( ', ' ) ) )
		);
	}

	function Tile( { show, cell } ) {
		const picture = cell.next || cell.image;
		return el(
			'li',
			null,
			el(
				'a',
				{ className: 'anh-b-tile', href: link( AREA, show.id, cell.key ) },
				picture ? el( 'img', { src: picture.preview || picture.url, alt: '', loading: 'lazy' } ) : el( 'span', { className: 'anh-b-none', 'aria-hidden': true }, '–' ),
				el( 'span', { className: 'anh-b-text' }, el( 'strong', null, label( cell ) ), el( State, { cell } ) )
			)
		);
	}

	function ListPage( { show, onChange } ) {
		const alone = ( cell ) => ! several( cell );
		const pairs = show.cells.filter( ( cell ) => cell.partner && ! cell.group );
		const groups = {};
		for ( const cell of pairs ) {
			groups[ cell.person + '+' + cell.partner ] = [ ...( groups[ cell.person + '+' + cell.partner ] || [] ), cell ];
		}
		const parties = {};
		for ( const cell of show.cells.filter( ( one ) => one.group ) ) {
			const name = ( cell.names || [] ).join( '+' );
			parties[ name ] = [ ...( parties[ name ] || [] ), cell ];
		}
		return el(
			Fragment,
			null,
			el( Header, {
				/* translators: %s: name of a show. */
				title: sprintf( __( 'Start pictures of “%s”', 'autonewshost' ), show.title ),
				intro: __( 'A start picture shows a person in a scene of the studio. The clips of an episode begin with it. During production no picture is ever made.', 'autonewshost' ),
				back: { href: link( 'sendungen', show.id ), label: __( 'Back to the show', 'autonewshost' ) },
			} ),
			/* translators: %d: number of episodes. */
			show.waiting > 0 && el( 'p', { className: 'anh-r-note is-error' }, sprintf( _n( '%d episode waits for start pictures.', '%d episodes wait for start pictures.', show.waiting, 'autonewshost' ), show.waiting ) ),
			show.settings.on && ! show.service && el( 'p', { className: 'anh-r-note' }, __( 'The avatar service is not set up. Until then only short videos use start pictures.', 'autonewshost' ) ),
			! show.settings.on && el( 'p', { className: 'anh-r-note' }, __( 'Start pictures are switched off for this show. You can prepare them here first and then switch them on.', 'autonewshost' ) ),
			show.cells.length === 0 && el( 'p', { className: 'anh-r-empty' }, __( 'No start pictures are needed, because the newsroom has no presenter for this show yet.', 'autonewshost' ) ),
			el( Missing, { show, onChange } ),
			show.people.map( ( person ) =>
				el(
					Part,
					{ key: person.id, title: person.name },
					! person.picture.id && el( 'p', { className: 'anh-b-soft' }, __( 'This person has no picture yet. Upload start pictures of your own, or add a picture in the team first.', 'autonewshost' ) ),
					el( 'ul', { className: 'anh-b-grid' }, show.cells.filter( ( cell ) => alone( cell ) && cell.person === person.id ).map( ( cell ) => el( Tile, { key: cell.key, show, cell } ) ) )
				)
			),
			pairs.length > 0 && el(
				Part,
				{ title: __( 'Both presenters together', 'autonewshost' ) },
				el( 'p', { className: 'anh-b-soft' }, __( 'One picture with both, so that the person who speaks moves her or his mouth while the other stays calm. Each stands on her or his side, the same in every picture. In a short video in 9:16 one person stays alone.', 'autonewshost' ) ),
				Object.keys( groups ).map( ( name ) =>
					el(
						Fragment,
						{ key: name },
						el( 'h3', null, who( groups[ name ][ 0 ] ) ),
						el( 'ul', { className: 'anh-b-grid' }, groups[ name ].map( ( cell ) => el( Tile, { key: cell.key, show, cell } ) ) )
					)
				)
			),
			Object.keys( parties ).length > 0 && el(
				Part,
				{ title: __( 'Several presenters together', 'autonewshost' ) },
				el( 'p', { className: 'anh-b-soft' }, __( 'One picture with everybody, for the wide shot of a discussion. Each keeps her or his place of the room plan in every picture. A discussion needs three or four people; in 9:16 everybody stays alone.', 'autonewshost' ) ),
				Object.keys( parties ).map( ( name ) =>
					el(
						Fragment,
						{ key: name },
						el( 'h3', null, who( parties[ name ][ 0 ] ) ),
						el( 'ul', { className: 'anh-b-grid' }, parties[ name ].map( ( cell ) => el( Tile, { key: cell.key, show, cell } ) ) )
					)
				)
			),
			el( Settings, { show, onChange } )
		);
	}

	/* One picture. */

	function Figure( { cell, picture, title, children } ) {
		const portrait = cell.format === 'portrait';
		return el(
			'figure',
			{ className: 'anh-b-figure' + ( portrait ? ' is-portrait' : '' ) },
			el( 'figcaption', null, el( 'strong', null, title ) ),
			el( 'div', { className: 'anh-b-frame' + ( portrait ? ' is-portrait' : '' ) }, el( 'img', { src: picture.preview || picture.url, alt: title } ) ),
			children
		);
	}

	function Pictures( { show, cell, onChange } ) {
		const [ busy, run ] = useBusy();
		const decide = ( action, text ) => run( async () => {
			onChange( await post( cellPath( show, cell ), { action, image: cell.next.id } ) );
			notify( text );
		} );
		return el(
			Fragment,
			null,
			( cell.next || cell.image ) && el(
				'div',
				{ className: 'anh-b-pair' },
				cell.next && el(
					Figure,
					{ cell, picture: cell.next, title: __( 'New picture', 'autonewshost' ) },
					el(
						'div',
						{ className: 'anh-r-actions' },
						el( Act, { variant: 'primary', busy, onClick: () => decide( 'take', __( 'Taken.', 'autonewshost' ) ) }, __( 'Take this picture', 'autonewshost' ) ),
						el( Act, { busy, onClick: () => decide( 'drop', __( 'Put aside. It stays in the media library.', 'autonewshost' ) ) }, __( 'Do not take it', 'autonewshost' ) )
					)
				),
				cell.image && el( Figure, { cell, picture: cell.image, title: __( 'Picture in use', 'autonewshost' ) } )
			),
			cell.format === 'portrait' && ( cell.next || cell.image ) && el( 'p', { className: 'anh-b-soft' }, __( 'The whole face must be below the dashed line, because headline and subtitles are above it. Otherwise correct the picture before you take it.', 'autonewshost' ) )
		);
	}

	function Progress( { show, cell, onChange } ) {
		const [ busy, run ] = useBusy();
		const { order } = cell;
		const bad = cell.state === 'failed';
		return el(
			Part,
			{ title: __( 'Order at fal', 'autonewshost' ) },
			el( Working, { running: isWorking( order.state ), error: bad }, steps[ order.state ], order.error && ' ' + order.error ),
			el( 'p', { className: 'anh-b-soft' }, dollars( order.usd ) ),
			order.again && el( 'div', { className: 'anh-r-actions' }, el( Act, { variant: 'primary', busy, onClick: () => run( async () => onChange( await post( cellPath( show, cell ), { action: 'again' } ) ) ) }, __( 'Fetch again, free of charge', 'autonewshost' ) ) )
		);
	}

	function Correct( { show, cell, onChange } ) {
		const [ text, setText ] = useState( '' );
		const [ asked, setAsked ] = useState( '' );
		const change = text.trim();
		return el(
			Part,
			{ title: __( 'Correct with a sentence', 'autonewshost' ) },
			el( TextControl, {
				label: __( 'What should change?', 'autonewshost' ),
				help: __( 'For example: put both hands on the desk. Everything else stays. English works best.', 'autonewshost' ),
				value: text,
				maxLength: 300,
				onChange: setText,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			change && change === asked
				? el( Order, { key: change, show, cells: [ cell ], fix: change, text: __( 'Order the correction', 'autonewshost' ), onChange } )
				: el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', disabled: ! change, onClick: () => setAsked( change ) }, __( 'Show the price', 'autonewshost' ) ) )
		);
	}

	/* Text with building blocks. Typing @ opens the list; the buttons below do the same. */
	function Text( { show, cell, value, onChange, onChoosing } ) {
		const field = useRef();
		const caret = useRef( null );
		const [ typed, setTyped ] = useState( null ); // Where the @ is and what stands behind it.
		const [ active, setActive ] = useState( 0 );
		const person = show.people.find( ( item ) => item.id === cell.person );
		const second = cell.partner ? show.people.find( ( item ) => item.id === cell.partner ) : null;
		const blocks = [
			[ 'person', second ? __( 'First person', 'autonewshost' ) : __( 'Person', 'autonewshost' ), person ? person.name : '' ],
			...( second ? [ [ 'partner', __( 'Second person', 'autonewshost' ), second.name ] ] : [] ),
			[ 'studio', __( 'Studio', 'autonewshost' ), show.studio.title ],
			[ 'scene', __( 'Scene', 'autonewshost' ), scenes[ cell.scene ] ],
		];
		const found = typed ? blocks.filter( ( [ name, title ] ) => ! typed.text || name.startsWith( typed.text ) || title.toLowerCase().startsWith( typed.text ) ) : [];
		const id = 'anh-b-text';
		const choosing = found.length > 0;
		useEffect( () => onChoosing( choosing ), [ choosing ] );

		useEffect( () => {
			if ( caret.current !== null ) {
				field.current.focus();
				field.current.setSelectionRange( caret.current, caret.current );
				caret.current = null;
			}
		} );

		function look() {
			const { selectionStart: end, value: text } = field.current;
			const before = text.slice( 0, end ).match( /(?:^|[^\p{L}\p{N}_.])@([\p{L}\p{N}_]*)$/u );
			setTyped( before ? { from: end - before[ 1 ].length - 1, to: end, text: before[ 1 ].toLowerCase() } : null );
			setActive( 0 );
		}

		function insert( name, place ) {
			const { from, to } = place || { from: field.current.selectionStart, to: field.current.selectionEnd };
			const start = value.slice( 0, from );
			const word = ( place || ! start || /\s$/.test( start ) ? '' : ' ' ) + '@' + name;
			const rest = value.slice( to );
			const text = start + word + ( /^[\p{L}\p{N}_]/u.test( rest ) || ! rest ? ' ' : '' ) + rest;
			caret.current = from + word.length + ( rest && ! /^[\p{L}\p{N}_]/u.test( rest ) ? 0 : 1 );
			setTyped( null );
			onChange( text );
		}

		function onKeyDown( event ) {
			if ( ! found.length ) {
				return;
			}
			if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
				event.preventDefault();
				setActive( ( active + ( event.key === 'ArrowDown' ? 1 : found.length - 1 ) ) % found.length );
			} else if ( event.key === 'Enter' || event.key === 'Tab' ) {
				event.preventDefault();
				insert( found[ active ][ 0 ], typed );
			} else if ( event.key === 'Escape' ) {
				event.preventDefault();
				setTyped( null );
			}
		}

		return el(
			'div',
			{ className: 'anh-b-write' },
			el( 'label', { htmlFor: id }, __( 'Description', 'autonewshost' ) ),
			el( 'textarea', {
				id,
				ref: field,
				rows: 4,
				maxLength: 1000,
				value,
				role: 'combobox',
				'aria-autocomplete': 'list',
				'aria-expanded': found.length > 0,
				'aria-controls': id + '-list',
				'aria-activedescendant': found.length ? id + '-' + found[ active ][ 0 ] : undefined,
				'aria-describedby': id + '-help',
				onChange: ( event ) => {
					onChange( event.target.value );
					look();
				},
				onClick: look,
				onKeyDown,
				onBlur: () => setTyped( null ),
			} ),
			el(
				'ul',
				{ id: id + '-list', className: 'anh-b-choices', role: 'listbox', 'aria-label': __( 'Building blocks', 'autonewshost' ), hidden: ! found.length },
				found.map( ( [ name, title, now ], index ) =>
					el(
						'li',
						{
							key: name,
							id: id + '-' + name,
							role: 'option',
							'aria-selected': index === active,
							// Before the field loses the focus.
							onMouseDown: ( event ) => {
								event.preventDefault();
								insert( name, typed );
							},
						},
						el( 'strong', null, '@' + name ),
						el( 'span', { className: 'anh-b-soft' }, now ? title + ': ' + now : title )
					)
				)
			),
			el( 'p', { id: id + '-help', className: 'anh-b-soft' }, __( 'Type @ to insert person, studio or scene. Style and bans of the station are added. English works best.', 'autonewshost' ) ),
			/* translators: %s: name of a building block. */
			el( 'div', { className: 'anh-r-actions' }, blocks.map( ( [ name, title ] ) => el( Button, { key: name, variant: 'secondary', 'aria-label': sprintf( __( 'Insert: %s', 'autonewshost' ), title ), onClick: () => insert( name ) }, '@' + name ) ) )
		);
	}

	/* Sources of pictures that are there already, in the order they are offered. */
	const sourceNames = [ 'startbilder', 'studio', 'mediathek', 'fal' ];

	/* Pictures of one source, with search where the source has many. */
	function Gallery( { show, cell, offered, picked, onPick } ) {
		const [ source, setSource ] = useState( picked && offered.includes( picked.source ) ? picked.source : offered[ 0 ] );
		const [ search, setSearch ] = useState( '' );
		const [ found, setFound ] = useState( null );
		const [ failure, setFailure ] = useState( null );
		const path = REST + encodeURIComponent( show.id ) + '/vorhanden?cell=' + encodeURIComponent( cell.key ) + '&source=' + encodeURIComponent( source ) + '&search=' + encodeURIComponent( search );
		useEffect( () => {
			let stopped = false;
			const timer = setTimeout( () => {
				wp.apiFetch( { path } ).then(
					( answer ) => {
						if ( ! stopped ) {
							setFound( answer );
							setFailure( null );
						}
					},
					( error ) => {
						if ( ! stopped ) {
							setFailure( error );
							setFound( null );
						}
					}
				);
			}, search ? PAUSE : 0 );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ path ] );
		const sources = found ? found.sources : {};
		const why = sources[ source ] ? sources[ source ].why : '';
		const key = ( item ) => ( item.key || item.id );
		const pick = ( item ) => onPick( 'fal' === source ? { source, id: item.key, cursor: found.cursor || '' } : { source, id: item.id } );
		return el(
			Fragment,
			null,
			el( SelectControl, {
				label: __( 'Where the picture is', 'autonewshost' ),
				value: source,
				options: offered.map( ( one ) => ( { value: one, label: sources[ one ] ? sources[ one ].label : one } ) ),
				onChange: ( value ) => {
					setSearch( '' );
					setSource( value );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			( 'mediathek' === source || 'fal' === source ) && el( TextControl, { label: __( 'Search', 'autonewshost' ), value: search, onChange: setSearch, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			failure && el( 'p', { className: 'anh-r-note is-error', role: 'alert' }, failure.message || __( 'The pictures cannot be loaded.', 'autonewshost' ) ),
			why && el( 'p', { className: 'anh-r-note', role: 'status' }, why ),
			found && found.pictures.length > 0 && el(
				'ul',
				{ className: 'anh-b-picks' },
				found.pictures.map( ( item ) =>
					el(
						'li',
						{ key: key( item ) },
						el(
							'button',
							{ type: 'button', 'aria-pressed': Boolean( picked ) && String( picked.id ) === String( key( item ) ), onClick: () => pick( item ) },
							el( 'img', { src: item.preview || item.url, alt: '', loading: 'lazy' } ),
							el( 'span', null, item.name ),
							item.where && el( 'span', { className: 'anh-b-soft' }, item.where ),
							item.rights && el( 'span', { className: 'anh-b-soft' }, item.rights )
						)
					)
				)
			),
			found && ! why && found.pictures.length === 0 && el( 'p', { className: 'anh-b-soft' }, __( 'No picture here suits this format.', 'autonewshost' ) ),
			found && found.more && el( 'p', { className: 'anh-b-soft' }, __( 'Only the first pictures are shown. Search narrows it down.', 'autonewshost' ) )
		);
	}

	/* The picture a posture comes from. */
	function Posture( { show, cell, draft, onChange } ) {
		return el(
			'div',
			{ className: 'anh-b-write' },
			el( 'p', null, cell.partner ? __( 'The body posture comes from this picture. Its faces, clothes and room are not taken over.', 'autonewshost' ) : __( 'The body posture comes from this picture. Its face, clothes and room are not taken over.', 'autonewshost' ) ),
			el( Gallery, {
				show,
				cell,
				offered: [ 'startbilder', 'studio', 'mediathek' ],
				picked: draft.pose_image ? { source: draft.pose_source, id: draft.pose_image } : null,
				onPick: ( picture ) => onChange( { pose_image: picture.id, pose_source: picture.source } ),
			} )
		);
	}

	function Readable( { show, cell, choice, preview, choosing } ) {
		const person = show.people.find( ( item ) => item.id === cell.person );
		const second = cell.partner ? show.people.find( ( item ) => item.id === cell.partner ) : null;
		const pose = choice.pose === 'scene' ? '' : ( choice.pose === 'own' ? choice.own : cellPoses[ choice.pose ] );
		const words = { person: person ? person.name : '', partner: second ? second.name : '', studio: show.studio.title, scene: pose || scenes[ cell.scene ] };
		return el(
			Fragment,
			null,
			el( 'p', { className: 'anh-b-readable' }, preview.pieces.map( ( { text, block }, index ) => ( block ? el( 'mark', { key: index, className: block === '?' ? 'is-unknown' : '' }, words[ block ] || text ) : text ) ) ),
			/* translators: %s: building blocks such as @room. */
			! choosing && preview.unknown.length > 0 && el( 'p', { className: 'anh-r-note is-error', role: 'alert' }, sprintf( __( 'Unknown: %s. Nothing can be ordered with it.', 'autonewshost' ), preview.unknown.join( ', ' ) ) ),
			el(
				'details',
				null,
				/* translators: 1: number of characters, 2: highest number of characters. */
				el( 'summary', null, sprintf( __( 'What fal gets (%1$d of %2$d characters)', 'autonewshost' ), preview.length, preview.max ) ),
				el( 'p', { className: 'anh-b-prompt anh-b-soft' }, preview.prompt )
			)
		);
	}

	/* Pose and picture of the room of one picture. */
	function Choice( { show, cell, draft, unused, onChange } ) {
		const desk = withDesk.includes( cell.scene );
		const usual = desk ? show.settings.pose : 'scene';
		const now = applies( show, cell, draft );
		// The chosen picture, else that of the scene by the rule of the renderers.
		const picture = [ now.room, cell.scene, 'desk', 'background' ].map( ( slot ) => show.rooms.find( ( item ) => item.slot === slot ) ).find( Boolean );
		const select = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
		return el(
			Fragment,
			null,
			el( SelectControl, {
				...select,
				label: __( 'Pose', 'autonewshost' ),
				help: poseNotes[ now.pose ],
				value: draft.pose,
				options: [
					/* translators: %s: name of a pose. */
					{ value: '', label: sprintf( __( 'As in the show: %s', 'autonewshost' ), poses[ usual ] ) },
					...Object.entries( cellPoses ).map( ( [ value, label ] ) => ( { value, label } ) ),
				],
				onChange: ( pose ) => onChange( { pose } ),
			} ),
			draft.pose === 'picture' && el( Posture, { show, cell, draft, onChange } ),
			draft.pose === 'own' && el( TextControl, { label: __( 'Own pose', 'autonewshost' ), help: __( 'For example: leaning on a railing, arms relaxed. English works best.', 'autonewshost' ), value: draft.own, maxLength: 200, onChange: ( own ) => onChange( { own } ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			draft.pose === 'own' && el( CheckboxControl, { label: __( 'Leave out desk and table', 'autonewshost' ), checked: draft.nodesk, onChange: ( nodesk ) => onChange( { nodesk } ), __nextHasNoMarginBottom: true } ),
			unused && now.pose !== 'scene' && el( 'p', { className: 'anh-r-note', role: 'status' }, __( 'The description has no @scene, so the chosen pose has no effect.', 'autonewshost' ) ),
			placeable( cell ) && el( SelectControl, {
				...select,
				label: __( 'Place in the scene', 'autonewshost' ),
				help: placeNotes[ now.place ],
				value: draft.place,
				options: [
					/* translators: %s: name of a place. */
					{ value: '', label: sprintf( __( 'As in the show: %s', 'autonewshost' ), places[ show.settings.place ] ) },
					...Object.entries( places ).filter( ( [ value ] ) => value !== 'scene' ).map( ( [ value, label ] ) => ( { value, label } ) ),
				],
				onChange: ( place ) => onChange( { place } ),
			} ),
			placeable( cell ) && unused && now.place !== 'scene' && el( 'p', { className: 'anh-r-note', role: 'status' }, __( 'The description has no @scene, so the chosen place has no effect.', 'autonewshost' ) ),
			el( SelectControl, {
				...select,
				label: __( 'Picture of the room', 'autonewshost' ),
				help: __( 'A picture without a desk is more reliable than leaving the desk out. The studio does not change.', 'autonewshost' ),
				value: draft.room,
				options: [
					/* translators: %s: name of a picture. */
					{ value: '', label: sprintf( __( 'As in the show: %s', 'autonewshost' ), desk && show.settings.room ? roomName( show.settings.room ) : roomName( cell.scene ) ) },
					...( ( desk && show.settings.room ) || draft.room === 'scene' ? [ { value: 'scene', label: roomName( cell.scene ) } ] : [] ),
					...roomOptions( show, draft.room ).filter( ( option ) => option.value !== cell.scene ),
				],
				onChange: ( value ) => onChange( { room: value } ),
			} ),
			picture && el( 'img', { className: 'anh-b-room', src: picture.preview, alt: __( 'Picture of the room', 'autonewshost' ) } )
		);
	}

	function Make( { show, cell, onChange } ) {
		const usual = cell.group ? show.usual_group : ( cell.partner ? show.usual_pair : show.usual );
		const stored = {
			text: cell.text || usual,
			pose: cell.pose,
			own: cell.own,
			nodesk: cell.nodesk,
			room: cell.room,
			place: cell.place,
			pose_image: cell.pose_image || 0,
			pose_source: cell.pose_source || '',
		};
		const [ draft, setDraft ] = useState( stored );
		const [ preview, setPreview ] = useState( null );
		const [ choosing, setChoosing ] = useState( false );
		const [ busy, run ] = useBusy();
		const path = cellPath( show, cell );
		const { text } = draft;
		const asked = JSON.stringify( [ draft, show.settings.pose, show.settings.own, show.settings.nodesk, show.settings.room, show.settings.place ] );
		const change = ( changed ) => setDraft( ( before ) => ( { ...before, ...changed } ) );
		useEffect( () => {
			let stopped = false;
			const timer = setTimeout( () => {
				post( path + '/vorschau', draft ).then( ( answer ) => ! stopped && setPreview( { ...answer, of: asked } ), () => {} );
			}, preview ? PAUSE : 0 );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ asked ] );
		const save = async () => onChange( await post( path, draft ) );
		const changed = JSON.stringify( draft ) !== JSON.stringify( stored );
		const lacks = ( draft.pose === 'own' && ! draft.own.trim() ) || ( draft.pose === 'picture' && ! draft.pose_image );
		return el(
			Part,
			{ title: cell.image || cell.next ? __( 'Make it anew', 'autonewshost' ) : __( 'Make the picture', 'autonewshost' ) },
			el( Choice, { show, cell, draft, unused: Boolean( preview ) && ! preview.pieces.some( ( piece ) => piece.block === 'scene' ), onChange: change } ),
			el( Text, { show, cell, value: text, onChange: ( value ) => change( { text: value } ), onChoosing: setChoosing } ),
			preview && el( Readable, { show, cell, choice: applies( show, cell, draft ), preview, choosing } ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Act, {
					busy,
					disabled: ! changed || lacks,
					onClick: () => run( async () => {
						await save();
						notify( __( 'Saved.', 'autonewshost' ) );
					} ),
				}, __( 'Save the description', 'autonewshost' ) ),
				text !== usual && el( Button, { variant: 'tertiary', onClick: () => change( { text: usual } ) }, __( 'Back to the usual text', 'autonewshost' ) )
			),
			show.fal
				? el( Order, {
					show,
					cells: [ cell ],
					asked: JSON.stringify( stored ),
					before: changed ? save : null,
					disabled: lacks || ! preview || preview.of !== asked || preview.unknown.length > 0 || preview.length > preview.max,
					text: __( 'Order this picture', 'autonewshost' ),
					onChange,
				} )
				: el( NoFal )
		);
	}

	function Choose( { show, cell, onChange } ) {
		const [ picked, setPicked ] = useState( null );
		const [ confirmed, setConfirmed ] = useState( false );
		const [ busy, run ] = useBusy();
		const send = () => run( async () => {
			const body = { source: picked.source, confirmed: true };
			if ( 'fal' === picked.source ) {
				body.picture = picked.id;
				body.cursor = picked.cursor || '';
			} else {
				body.id = picked.id;
			}
			onChange( await post( cellPath( show, cell ) + '/wahl', body ) );
		} );
		return el(
			Part,
			{ title: __( 'Take a picture that is there', 'autonewshost' ) },
			el( Gallery, {
				show,
				cell,
				offered: sourceNames,
				picked,
				onPick: ( picture ) => {
					setPicked( picture );
					setConfirmed( false );
				},
			} ),
			picked && el( CheckboxControl, { label: agree( cell ), checked: confirmed, onChange: setConfirmed, __nextHasNoMarginBottom: true } ),
			picked && el( 'div', { className: 'anh-r-actions' }, el( Act, { variant: 'primary', busy, disabled: ! confirmed, onClick: send }, __( 'Take this picture', 'autonewshost' ) ) )
		);
	}

	function Upload( { show, cell, onChange } ) {
		const [ chosen, setChosen ] = useState( null );
		const [ confirmed, setConfirmed ] = useState( false );
		const [ busy, run ] = useBusy();
		const send = () => run( async () => {
			const body = new window.FormData();
			body.append( 'file', chosen );
			body.append( 'confirmed', '1' );
			onChange( await wp.apiFetch( { path: REST + cellPath( show, cell ) + '/datei', method: 'POST', body } ) );
		} );
		return el(
			Part,
			{ title: __( 'Upload your own picture', 'autonewshost' ) },
			el( 'p', { className: 'anh-b-soft' }, cell.format === 'portrait' ? __( 'Upright in 9:16, at least 720 × 1280, as JPEG, PNG or WebP. The face belongs into the lower half.', 'autonewshost' ) : __( 'Landscape in 16:9, at least 1280 × 720, as JPEG, PNG or WebP.', 'autonewshost' ) ),
			el( 'input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', 'aria-label': __( 'Choose a picture', 'autonewshost' ), onChange: ( event ) => setChosen( event.target.files[ 0 ] || null ) } ),
			chosen && el( CheckboxControl, { label: agree( cell ), checked: confirmed, onChange: setConfirmed, __nextHasNoMarginBottom: true } ),
			chosen && el( 'div', { className: 'anh-r-actions' }, el( Act, { variant: 'primary', busy, disabled: ! confirmed, onClick: send }, __( 'Upload', 'autonewshost' ) ) )
		);
	}

	function PicturePage( { show, cell, onChange } ) {
		const person = show.people.find( ( item ) => item.id === cell.person );
		const working = cell.state === 'working';
		const props = { show, cell, onChange };
		return el(
			Fragment,
			null,
			el( Header, {
				title: ( several( cell ) ? who( cell ) : person.name ) + ': ' + what( cell ),
				/* translators: %s: name of a show. */
				back: { href: link( AREA, show.id ), label: sprintf( __( 'All start pictures of “%s”', 'autonewshost' ), show.title ) },
			} ),
			el( 'p', { className: 'anh-b-text', style: { padding: 0 } }, el( State, { cell } ) ),
			cell.changed.length > 0 && el( 'p', { className: 'anh-b-soft' }, __( 'The picture stays in use until you take another one.', 'autonewshost' ) ),
			el( Pictures, props ),
			cell.order && el( Progress, props ),
			! working && show.fal && cell.person_picture && ( cell.next || cell.image ) && el( Correct, { ...props, key: ( cell.next || cell.image ).id } ),
			! working && el( Make, { ...props, key: 'make-' + cell.key } ),
			! working && el( Choose, { ...props, key: 'choose-' + ( cell.next ? cell.next.id : 0 ) } ),
			! working && el( Upload, { ...props, key: 'upload-' + ( cell.next ? cell.next.id : 0 ) } )
		);
	}

	function Pages( { id, name } ) {
		const loaded = useData( REST + encodeURIComponent( id ) );
		const [ show, setShow ] = useState( null );
		useEffect( () => {
			if ( loaded.data ) {
				setShow( loaded.data );
			}
		}, [ loaded.data ] );
		const working = Boolean( show ) && show.cells.some( ( cell ) => cell.state === 'working' );
		useEffect( () => {
			if ( ! working ) {
				return undefined;
			}
			let stopped = false;
			let timer;
			const look = async () => {
				try {
					const next = document.hidden ? null : await wp.apiFetch( { path: REST + id } );
					if ( next && ! stopped ) {
						setShow( next );
					}
				} catch ( error ) {
					// The next look may succeed.
				}
				if ( ! stopped ) {
					timer = setTimeout( look, POLL );
				}
			};
			timer = setTimeout( look, POLL );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ working, id ] );
		if ( loaded.error && ! show ) {
			return el( Failure, { error: loaded.error, retry: loaded.reload } );
		}
		if ( ! show ) {
			return el( Loading );
		}
		const cell = name && show.cells.find( ( item ) => item.key === name );
		return cell ? el( PicturePage, { key: name, show, cell, onChange: setShow } ) : el( ListPage, { show, onChange: setShow } );
	}

	api.register( AREA, function ( { path } ) {
		return el(
			'div',
			{ className: 'anh-b' },
			el( 'style', null, CSS ),
			path[ 0 ]
				? el( Pages, { key: path[ 0 ], id: path[ 0 ], name: path[ 1 ] } )
				: el( Fragment, null, el( Header, { title: __( 'Start pictures', 'autonewshost' ), intro: __( 'Open a show to see its start pictures.', 'autonewshost' ) } ), el( 'p', null, el( 'a', { href: link( 'sendungen' ) }, __( 'All shows', 'autonewshost' ) ) ) )
		);
	} );
}( window.wp, window.anhRedaktion ) );
