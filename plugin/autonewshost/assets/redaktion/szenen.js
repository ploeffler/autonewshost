/*
 * Area "Studio scenes" of the newsroom workspace.
 *
 *   #/szenen            studios
 *   #/szenen/5          texts and scenes of studio 5
 *   #/szenen/5/desk     one scene: upload, make or remove its picture
 *   #/szenen/5/12       studio 5, opened from show 12, whose visual style then applies
 *   #/szenen/5/12/desk  the same for one scene
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, RadioControl, SelectControl, TextareaControl, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Failure, Form, Header, List, Loading, link, notify, useData } = api;

	const AREA = 'szenen';
	const REST = '/autonewshost/v1/sendungen/studios';
	const POLL = 4000;

	const CSS = `
.anh-z { display: flex; flex-direction: column; gap: 24px; }
.anh-z-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-z-grid > li { display: flex; min-width: 0; }
.anh-z-tile { flex: 1; display: flex; flex-direction: column; min-width: 0; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: var(--surface, #fff); color: var(--ink); }
.anh-r a.anh-z-tile { color: var(--ink); text-decoration: none; }
a.anh-z-tile:hover { border-color: var(--field); }
.anh-z-tile img, .anh-z-none { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; background: var(--paper, #edf1f5); }
.anh-z-none { display: flex; align-items: center; justify-content: center; color: var(--ink-soft); }
.anh-z-text { display: flex; flex-direction: column; gap: 4px; padding: 12px 14px 14px; overflow-wrap: anywhere; }
.anh-z-text strong { font-weight: 700; }
.anh-z-soft { color: var(--ink-soft); }
.anh-z-part { display: flex; flex-direction: column; gap: 16px; padding-top: 20px; border-top: 1px solid var(--line); }
.anh-z-part > * { max-width: 760px; }
.anh-z-part > .anh-z-grid { max-width: none; }
.anh-z-picture { display: block; width: 100%; max-width: 760px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 14px; background: var(--paper, #edf1f5); }
.anh-z input[type="file"] { max-width: 100%; min-height: 44px; font: inherit; }
.anh-z .components-base-control__label, .anh-z .components-select-control label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-z .components-select-control select { min-height: 44px !important; font-size: 16px !important; }
.anh-z textarea { font-size: 16px; line-height: 1.5; }
.anh-z-price { font-size: 20px; font-weight: 700; }
.anh-z-prompt { white-space: pre-wrap; overflow-wrap: anywhere; }
.anh-z details > summary { min-height: 44px; display: flex; align-items: center; color: var(--link); font-weight: 600; cursor: pointer; }
.anh-z details > summary::before { content: "+"; flex: none; width: 20px; }
.anh-z details[open] > summary::before { content: "–"; }
.anh-z .anh-r-actions .components-button, .anh-z-text .components-button { height: auto; max-width: 100%; white-space: normal; text-align: left; }
.anh-z-badge { align-self: flex-start; padding: 1px 10px; border-radius: 99px; background: var(--soft, #edf1f5); color: var(--soft-ink, #3a4c5f); font-size: 14px; font-weight: 600; }
.anh-z-badge.is-ok { background: #d5f2dd; color: #0d4a22; }
.anh-z-badge.is-warning { background: #ffeec2; color: #5b3f00; }
.anh-z-badge.is-error { background: #ffe0dd; color: #6f110b; }
.anh-z-status { display: flex; flex-direction: column; gap: 10px; }
.anh-z-state { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; color: var(--ink-soft); }
.anh-z-state .anh-z-badge { align-self: center; }
.anh-z-box { display: flex; flex-direction: column; gap: 14px; padding: 14px 16px; border-radius: 12px; background: var(--soft, #edf1f5); overflow-wrap: anywhere; }
.anh-z-box ul { margin: 0; padding-left: 20px; }
.anh-z-box dl { display: grid; gap: 10px; margin: 0; }
.anh-z-box dt { color: var(--ink-soft); }
.anh-z-box dd { margin: 0; white-space: pre-line; }
@media (max-width: 782px) {
	.anh-z-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
	.anh-z-text { padding: 10px; }
}
`;

	/* Each scene with its name and what it is for. */
	const scenes = {
		total: [ __( 'Wide view', 'autonewshost' ), __( 'The whole studio, for the opening.', 'autonewshost' ) ],
		desk: [ __( 'Desk', 'autonewshost' ), __( 'One person presents. Also stands in for every scene without a picture.', 'autonewshost' ) ],
		screen: [ __( 'Desk with screen', 'autonewshost' ), __( 'Stories with a picture.', 'autonewshost' ) ],
		pair: [ __( 'Desk for two', 'autonewshost' ), __( 'Two people present together.', 'autonewshost' ) ],
		talk: [ __( 'Conversation', 'autonewshost' ), __( 'Two people talk to each other.', 'autonewshost' ) ],
		round: [ __( 'Discussion round', 'autonewshost' ), __( 'All participants of a discussion.', 'autonewshost' ) ],
		close: [ __( 'Close view', 'autonewshost' ), __( 'Behind the person who speaks in a conversation.', 'autonewshost' ) ],
		breaking: [ __( 'Breaking news', 'autonewshost' ), __( 'Special editions.', 'autonewshost' ) ],
	};

	const states = {
		queued: __( 'The order waits for the next background run.', 'autonewshost' ),
		sending: __( 'The order is being sent to fal.', 'autonewshost' ),
		running: __( 'fal is working on the picture.', 'autonewshost' ),
		ready: __( 'The picture is ready and will be stored.', 'autonewshost' ),
		storing: __( 'The picture is being stored.', 'autonewshost' ),
		done: __( 'The picture is ready. Choose it below to use it.', 'autonewshost' ),
		failed: __( 'There is no picture.', 'autonewshost' ),
		unclear: __( 'It is unclear whether fal took the order. It counts as paid and is not sent again. Look at your fal account before you order once more.', 'autonewshost' ),
	};

	/* Helpers. */

	const post = ( path, data = {} ) => wp.apiFetch( { path: REST + path, method: 'POST', data } );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
	/* translators: %s: amount of money. */
	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), amount.toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ) );
	const select = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	/* Number of an order. crypto.randomUUID() is missing on sites without https. */
	function uuid() {
		const bytes = window.crypto.getRandomValues( new Uint8Array( 16 ) );
		bytes[ 6 ] = ( bytes[ 6 ] % 16 ) + 64;
		bytes[ 8 ] = ( bytes[ 8 ] % 64 ) + 128;
		return Array.from( bytes, ( byte, index ) => ( [ 4, 6, 8, 10 ].includes( index ) ? '-' : '' ) + byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}

	/* What an episode shows in a scene, by the same rule as the renderer. */
	function shown( studio, scene ) {
		if ( studio.scenes[ scene ].file.url ) {
			return { url: studio.scenes[ scene ].file.preview, text: __( 'Own picture', 'autonewshost' ) };
		}
		if ( studio.scenes.desk.file.url ) {
			/* translators: %s: name of a scene. */
			return { url: studio.scenes.desk.file.preview, text: sprintf( __( 'No picture, “%s” is shown', 'autonewshost' ), scenes.desk[ 0 ] ) };
		}
		if ( studio.background.url ) {
			return { url: studio.background.preview, text: __( 'No picture, the background is shown', 'autonewshost' ) };
		}
		return { url: '', text: __( 'No picture, the background colour is shown', 'autonewshost' ) };
	}

	/* Address of a studio or scene, still opened from the same show. */
	const to = ( studio, ...scene ) => link( AREA, studio.id, ...( studio.show ? [ studio.show.id ] : [] ), ...scene );

	/* Whose visual style new pictures get. */
	function StyleNote( { studio: { show } } ) {
		let text = __( 'No visual style applies here. For pictures in the style of a show, open the studio from that show.', 'autonewshost' );
		if ( show && show.style ) {
			const name = show.style_name || __( 'Own style', 'autonewshost' );
			/* translators: 1: name of a visual style, 2: title of a show. */
			text = sprintf( __( 'New pictures get the visual style “%1$s” of the show “%2$s”. A picture in use appears in every show with this studio.', 'autonewshost' ), name, show.title );
		} else if ( show ) {
			/* translators: %s: title of a show. */
			text = sprintf( __( 'The show “%s” has no visual style, so new pictures are photorealistic.', 'autonewshost' ), show.title );
		}
		return el( 'p', { className: show && show.style ? 'anh-r-note' : 'anh-z-soft' }, text, show && el( Fragment, null, ' ', el( 'a', { href: link( 'sendungen', show.id ) }, __( 'To the show', 'autonewshost' ) ) ) );
	}

	function Part( { title, children } ) {
		return el( 'section', { className: 'anh-z-part' }, el( 'h2', null, title ), children );
	}

	function Studios() {
		const [ page, setPage ] = useState( 1 );
		const list = useData( REST + '?page=' + page );
		let content = el( Loading );
		if ( list.error ) {
			content = el( Failure, { error: list.error, retry: list.reload } );
		} else if ( list.data ) {
			content = el( List, {
				label: __( 'Studios', 'autonewshost' ),
				columns: [
					{ key: 'title', label: __( 'Studio', 'autonewshost' ) },
					{
						key: 'scenes',
						label: __( 'Scenes with a picture', 'autonewshost' ),
						render: ( studio ) => {
							const count = Object.values( studio.scenes ).filter( ( scene ) => scene.id ).length;
							/* translators: 1: number of scenes with a picture, 2: number of scenes. */
							return sprintf( __( '%1$d of %2$d', 'autonewshost' ), count, Object.keys( scenes ).length );
						},
					},
				],
				rows: list.data,
				href: ( studio ) => link( AREA, studio.id ),
				empty: __( 'There is no studio of your own yet. Create one in a show first.', 'autonewshost' ),
				page,
				pages: list.pages,
				onPage: setPage,
			} );
		}
		return el( Fragment, null, el( Header, { title: __( 'Studio scenes', 'autonewshost' ), intro: __( 'A scene shows the empty studio from one viewpoint. People are placed in front of it in the episode.', 'autonewshost' ) } ), content );
	}

	/* The studio in the library of the fal account. */

	const entryTitle = ( key ) => ( key === 'environment' ? __( 'Environment', 'autonewshost' ) : scenes[ key ][ 0 ] );
	const entryStates = {
		none: __( 'Not in the library', 'autonewshost' ),
		current: __( 'In the library, up to date', 'autonewshost' ),
		outdated: __( 'Outdated at fal: picture, name or description has changed here', 'autonewshost' ),
		unclear: __( 'Unclear whether fal has made the entry. Check the library before you go on.', 'autonewshost' ),
		gone: __( 'No longer in this fal account', 'autonewshost' ),
		foreign: __( 'The entry at fal no longer carries the mark of Autonewshost and is not changed', 'autonewshost' ),
		kept: __( 'No picture here any more, the entry stays at fal', 'autonewshost' ),
	};
	const entryActions = {
		none: [ 'create', __( 'Create at fal', 'autonewshost' ) ],
		outdated: [ 'update', __( 'Update at fal', 'autonewshost' ) ],
		gone: [ 'create', __( 'Create again at fal', 'autonewshost' ) ],
		foreign: [ 'create', __( 'Create a new entry at fal', 'autonewshost' ) ],
	};

	function Library( { studio } ) {
		const [ library, setLibrary ] = useState( studio.library );
		const [ busy, setBusy ] = useState( '' );
		const { check, entries } = library;
		const missing = entries.filter( ( entry ) => entry.state === 'none' );
		useEffect( () => setLibrary( studio.library ), [ studio.library ] );

		const send = ( path, data = {} ) => wp.apiFetch( { path: '/autonewshost/v1/fal/bibliothek/' + studio.id + path, method: 'POST', data } );

		async function run( name, work ) {
			if ( busy ) {
				return;
			}
			setBusy( name );
			try {
				await work();
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				try {
					// An error can change the state as well.
					setLibrary( ( await wp.apiFetch( { path: REST + '/' + studio.id + '/szenen' } ) ).library || library );
				} catch ( again ) {
					// The page keeps what it shows.
				}
			}
			setBusy( '' );
		}

		// One after the other; the first error stops the rest.
		const put = ( name, list ) => run( name, async () => {
			for ( const entry of list ) {
				setLibrary( await send( '/' + entry.key, { action: entryActions[ entry.state ][ 0 ] } ) );
			}
			notify( __( 'Saved in the fal library.', 'autonewshost' ) );
		} );

		return el(
			Part,
			{ title: __( 'Studio in the fal library', 'autonewshost' ) },
			el( 'p', { className: 'anh-z-soft' }, __( 'On a click, the studio and its scenes become entries in the library of your fal account, for use there. No model is started. Studios and episodes here do not need the entries, and nothing is read back.', 'autonewshost' ) ),
			el(
				'div',
				{ role: 'status' },
				! check && el( 'p', { className: 'anh-r-note' }, __( 'Not checked yet whether your fal key may use the library. The check only reads.', 'autonewshost' ) ),
				check && ! check.ok && el( 'p', { className: 'anh-r-note is-error' }, check.error ),
				/* translators: %s: name of an account. */
				check && check.ok && el( 'p', null, check.account ? sprintf( __( 'Connected to the fal account “%s”.', 'autonewshost' ), check.account ) : __( 'Connected to the fal account the key belongs to.', 'autonewshost' ) )
			),
			entries.length === 0 && el( 'p', null, __( 'No scene has a picture yet, so there is nothing to create.', 'autonewshost' ) ),
			check && check.ok && entries.length > 0 && el( 'p', { className: 'anh-z-soft' }, __( 'A click sends the picture, name and description shown below to this account. The picture is stored at fal without an end date, and whoever knows its address there can load it.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: check && check.ok ? 'secondary' : 'primary', isBusy: busy === 'check', 'aria-disabled': Boolean( busy ), onClick: () => run( 'check', async () => setLibrary( await send( '' ) ) ) }, __( 'Check the connection to the library', 'autonewshost' ) ),
				/* translators: %d: number of entries. */
				check && check.ok && missing.length > 1 && el( Button, { variant: 'primary', isBusy: busy === 'all', 'aria-disabled': Boolean( busy ), onClick: () => put( 'all', missing ) }, sprintf( __( 'Create all missing entries at fal (%d)', 'autonewshost' ), missing.length ) )
			),
			entries.length > 0 && el(
				'ul',
				{ className: 'anh-z-grid' },
				entries.map( ( entry ) => {
					const [ , label ] = entryActions[ entry.state ] || [];
					const title = entryTitle( entry.key );
					return el(
						'li',
						{ key: entry.key },
						el(
							'div',
							{ className: 'anh-z-tile' },
							entry.preview ? el( 'img', { src: entry.preview, alt: '', loading: 'lazy' } ) : el( 'span', { className: 'anh-z-none', 'aria-hidden': true }, '–' ),
							el(
								'div',
								{ className: 'anh-z-text' },
								el( 'strong', null, title ),
								el( 'span', { className: entry.state === 'current' ? 'anh-z-soft' : '' }, entryStates[ entry.state ] ),
								entry.name && el(
									'details',
									null,
									el( 'summary', null, __( 'Name and description', 'autonewshost' ) ),
									el( 'strong', null, entry.name ),
									el( 'span', { className: 'anh-z-prompt anh-z-soft' }, '\n' + entry.description )
								),
								check && check.ok && label && el( Button, { variant: 'secondary', isBusy: busy === entry.key, 'aria-disabled': Boolean( busy ), 'aria-label': label + ': ' + title, onClick: () => put( entry.key, [ entry ] ) }, label )
							)
						)
					);
				} )
			),
			el( 'p', { className: 'anh-z-soft' }, __( 'Updating overwrites name, description and picture of the entry at fal; pictures you added there stay. Autonewshost deletes nothing at fal: if you remove a scene or the studio here, its entry stays there.', 'autonewshost' ) )
		);
	}

	/* The same entries, kept without a click while the switch in the fal connection is on. */

	const SHELF_STATES = {
		'': [ '', __( 'Not at fal yet', 'autonewshost' ) ],
		stored: [ 'ok', __( 'Kept at fal', 'autonewshost' ) ],
		pending: [ '', __( 'Is being transferred', 'autonewshost' ) ],
		failed: [ 'error', __( 'Failed', 'autonewshost' ) ],
		changed: [ 'warning', __( 'Changed at fal', 'autonewshost' ) ],
		gone: [ 'warning', __( 'Deleted at fal', 'autonewshost' ) ],
		held: [ '', __( 'Stays here', 'autonewshost' ) ],
		kept: [ '', __( 'No picture here any more, the entry stays at fal', 'autonewshost' ) ],
	};
	const time = ( seconds ) => wp.date.dateI18n( wp.date.getSettings().formats.datetime, seconds * 1000 );

	function Badge( { state } ) {
		const [ kind, label ] = SHELF_STATES[ state ] || SHELF_STATES[ '' ];
		return el( 'span', { className: 'anh-z-badge' + ( kind && ' is-' + kind ) }, label );
	}

	/* Looks again every few seconds while something is on its way, for two minutes at most. */
	function useArrival( pending, look ) {
		const latest = useRef( look );
		latest.current = look;
		useEffect( () => {
			if ( ! pending ) {
				return undefined;
			}
			let left = 24;
			const timer = window.setInterval( () => {
				left--;
				if ( left < 0 ) {
					window.clearInterval( timer );
				} else {
					latest.current();
				}
			}, 5000 );
			return () => window.clearInterval( timer );
		}, [ pending ] );
	}

	/* Somebody has changed an entry at fal: which version counts? Another picture needs source and rights. */
	function Difference( { entry, busy, decide } ) {
		const { theirs } = entry;
		const [ asked, setAsked ] = useState( false );
		const facts = [
			[ __( 'Name at fal', 'autonewshost' ), theirs.name ],
			[ __( 'Description at fal', 'autonewshost' ), theirs.description ],
			[ __( 'Pictures at fal', 'autonewshost' ), String( theirs.pictures ) ],
		];
		return el(
			'div',
			{ className: 'anh-z-box' },
			el( 'strong', null, entryTitle( entry.key ) ),
			el( 'p', null, __( 'Somebody has changed this entry at fal. It is not updated until you choose which version counts.', 'autonewshost' ) ),
			el( 'dl', null, facts.map( ( [ label, value ] ) => el( 'div', { key: label }, el( 'dt', null, label ), el( 'dd', null, value || '–' ) ) ) ),
			asked && el( Form, {
				fields: [
					{ name: 'source', label: __( 'Source', 'autonewshost' ), required: true },
					{ name: 'rights', label: __( 'Rights of use', 'autonewshost' ), required: true },
					{ name: 'confirmed', type: 'checkbox', label: __( 'I may use the picture from fal, and it does not imitate a real person without consent.', 'autonewshost' ) },
				],
				values: { source: 'fal.ai', rights: '', confirmed: false },
				submit: __( 'Use the version of fal', 'autonewshost' ),
				onSave: ( values ) => decide( 'fal', values ),
			} ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: asked ? 'secondary' : 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( 'anh' ).catch( () => {} ) }, __( 'Use the version of Autonewshost', 'autonewshost' ) ),
				! asked && el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => ( theirs.other ? setAsked( true ) : decide( 'fal' ).catch( () => {} ) ) }, __( 'Use the version of fal', 'autonewshost' ) )
			)
		);
	}

	function Shelf( { studio, reload } ) {
		const [ shelf, setShelf ] = useState( studio.shelf );
		const [ busy, setBusy ] = useState( false );
		const running = useRef( false );
		const path = '/' + studio.id + '/ablage';
		const look = async () => {
			const answer = await wp.apiFetch( { path: REST + path } );
			if ( answer.shelf && ! running.current ) {
				setShelf( answer.shelf );
			}
		};
		useEffect( () => setShelf( studio.shelf ), [ studio.shelf ] );
		useArrival( shelf.state === 'pending', () => look().catch( () => {} ) );

		async function send( to, data ) {
			if ( running.current ) {
				return;
			}
			running.current = true;
			setBusy( true );
			try {
				setShelf( ( await post( path + to, data ) ).shelf || shelf );
				if ( data.action === 'fal' ) {
					notify( __( 'The version of fal is now in the studio.', 'autonewshost' ) );
					reload();
				}
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				running.current = false;
				look().catch( () => {} ); // The reason may be that the entry has changed once more.
				throw error;
			} finally {
				running.current = false;
				setBusy( false );
			}
		}
		const decide = ( entry, action, more = {} ) => send( '/' + entry.key, { ...more, action, version: entry.theirs ? entry.theirs.version : '' } );
		const button = ( label, onClick, more = {} ) => el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => onClick().catch( () => {} ), ...more }, label );

		return el(
			Part,
			{ title: __( 'Studio in the fal library', 'autonewshost' ) },
			el( 'p', { className: 'anh-z-soft' }, __( 'The studio and every scene with a picture are kept as entries in the library of your fal account, for use there. That happens by itself after saving, and saving never waits for it. No model is started.', 'autonewshost' ) ),
			el(
				'div',
				{ role: 'status', className: 'anh-z-status' },
				el(
					'p',
					{ className: 'anh-z-state' },
					el( Badge, { state: shelf.state } ),
					/* translators: %s: date and time. */
					shelf.state === 'stored' && shelf.at > 0 && el( 'span', null, sprintf( __( 'Last compared: %s', 'autonewshost' ), time( shelf.at ) ) ),
					shelf.entries.some( ( entry ) => entry.linked ) && el( 'a', { href: shelf.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) )
				),
				shelf.reason && shelf.state !== 'pending' && el( 'p', { className: 'anh-r-note' + ( shelf.state === 'failed' ? ' is-error' : '' ) }, shelf.reason ),
				/* translators: %s: date and time. */
				shelf.state === 'failed' && shelf.again > 0 && el( 'p', { className: 'anh-z-soft' }, sprintf( __( 'Next attempt: %s', 'autonewshost' ), time( shelf.again ) ) )
			),
			shelf.state !== 'pending' && shelf.state !== 'held' && el( 'div', { className: 'anh-r-actions' }, button( shelf.state === 'failed' ? __( 'Try again', 'autonewshost' ) : __( 'Compare now', 'autonewshost' ), () => send( '', { action: 'check' } ) ) ),
			shelf.entries.filter( ( entry ) => entry.theirs && entry.state === 'changed' ).map( ( entry ) => el( Difference, { key: entry.key + entry.theirs.version, entry, busy, decide: ( action, more ) => decide( entry, action, more ) } ) ),
			shelf.entries.length > 0 && el(
				'ul',
				{ className: 'anh-z-grid' },
				shelf.entries.map( ( entry ) => {
					const title = entryTitle( entry.key );
					return el(
						'li',
						{ key: entry.key },
						el(
							'div',
							{ className: 'anh-z-tile' },
							entry.preview ? el( 'img', { src: entry.preview, alt: '', loading: 'lazy' } ) : el( 'span', { className: 'anh-z-none', 'aria-hidden': true }, '–' ),
							el(
								'div',
								{ className: 'anh-z-text' },
								el( 'strong', null, title ),
								el( Badge, { state: entry.state } ),
								entry.reason && el( 'span', null, entry.reason ),
								el(
									'details',
									null,
									el( 'summary', null, __( 'Name and description', 'autonewshost' ) ),
									el( 'strong', null, entry.name ),
									entry.description && el( 'span', { className: 'anh-z-prompt anh-z-soft' }, '\n' + entry.description )
								),
								entry.state === 'gone' && button( __( 'Create a new entry at fal', 'autonewshost' ), () => decide( entry, 'new' ), { 'aria-label': __( 'Create a new entry at fal', 'autonewshost' ) + ': ' + title } )
							)
						)
					);
				} )
			),
			el( 'p', { className: 'anh-z-soft' }, __( 'The pictures also go into the collection of every newsroom with a show in this studio. They are stored at fal without an end date, and whoever knows the address of a picture there can load it. Autonewshost deletes nothing at fal.', 'autonewshost' ) )
		);
	}

	/* All scenes of one studio. */
	function StudioPage( { studio, reload } ) {
		return el(
			Fragment,
			null,
			el( Header, {
				title: studio.title,
				intro: __( 'A scene shows the empty studio from one viewpoint. People are placed in front of it in the episode.', 'autonewshost' ),
				back: { href: link( 'sendungen', 'studios', studio.id, ...( studio.show ? [ studio.show.id ] : [] ) ), label: __( 'Back to the studio', 'autonewshost' ) },
			} ),
			! studio.can.edit && el( 'p', { className: 'anh-r-note' }, __( 'You cannot change this studio, because you lack the right or another newsroom uses it.', 'autonewshost' ) ),
			el(
				'ul',
				{ className: 'anh-z-grid' },
				Object.entries( scenes ).map( ( [ scene, [ label, use ] ] ) => {
					const { url, text } = shown( studio, scene );
					return el(
						'li',
						{ key: scene },
						el(
							'a',
							{ className: 'anh-z-tile', href: to( studio, scene ) },
							url ? el( 'img', { src: url, alt: '', loading: 'lazy' } ) : el( 'span', { className: 'anh-z-none', 'aria-hidden': true }, '–' ),
							el( 'span', { className: 'anh-z-text' }, el( 'strong', null, label ), el( 'span', null, use ), el( 'span', { className: 'anh-z-soft' }, text ) )
						)
					);
				} )
			),
			el(
				Part,
				{ title: __( 'Look of the studio', 'autonewshost' ) },
				el( 'p', { className: 'anh-z-soft' }, __( 'Both texts go into every new picture for this studio, together with the style of the station. They change no picture that exists.', 'autonewshost' ) ),
				studio.can.edit && el( StyleNote, { studio } ),
				studio.can.edit
					? el( Form, {
						key: JSON.stringify( [ studio.environment, studio.style_text ] ),
						fields: [
							{ name: 'environment', label: __( 'Environment', 'autonewshost' ), type: 'textarea', help: __( 'Room, furniture and materials, for example: bright studio with a curved oak desk and a glass wall. At most 1000 characters.', 'autonewshost' ) },
							{ name: 'style_text', label: __( 'Style', 'autonewshost' ), type: 'textarea', help: __( 'Light, mood and manner of the pictures, for example: calm, soft light, cool colours. At most 1000 characters.', 'autonewshost' ) },
						],
						values: { environment: studio.environment, style_text: studio.style_text },
						onSave: async ( values ) => {
							await post( '/' + studio.id, values );
							reload();
						},
					} )
					: el( 'p', { className: 'anh-z-prompt' }, [ studio.environment, studio.style_text ].filter( Boolean ).join( '\n' ) || '–' )
			),
			studio.library && el( Library, { studio } ),
			studio.shelf && el( Shelf, { studio, reload } )
		);
	}

	/* One scene. */

	/* A picture that is here already, as the picture of this scene. */
	function Choose( { studio, scene, reload } ) {
		const [ picker, setPicker ] = useState( 'studio' );
		const [ search, setSearch ] = useState( '' );
		const [ found, setFound ] = useState( null );
		const [ picked, setPicked ] = useState( null );
		const [ source, setSource ] = useState( '' );
		const [ rights, setRights ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const path = REST + '/' + encodeURIComponent( studio.id ) + '/szenen/vorhanden?picker=' + encodeURIComponent( picker ) + '&search=' + encodeURIComponent( search );
		useEffect( () => {
			let stopped = false;
			const timer = setTimeout( () => {
				wp.apiFetch( { path } ).then(
					( answer ) => {
						if ( ! stopped ) {
							setFound( answer );
						}
					},
					() => {
						if ( ! stopped ) {
							setFound( null );
						}
					}
				);
			}, search ? 400 : 0 );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ path ] );
		const sources = found ? found.sources : {};
		const why = sources[ picker ] ? sources[ picker ].why : '';
		const pick = ( item ) => {
			setPicked( item );
			setSource( item.source || '' );
			setRights( item.rights || '' );
		};
		async function take( values ) {
			setBusy( true );
			try {
				const body = { scene, picker, id: picked.id, source: values.source.trim(), rights: values.rights.trim() };
				await post( '/' + studio.id + '/szenen/wahl', body );
				notify( __( 'Taken over.', 'autonewshost' ) );
				reload();
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				setBusy( false );
			}
		}
		return el(
			Part,
			{ title: __( 'Take a picture that is there', 'autonewshost' ) },
			el( SelectControl, {
				label: __( 'Where the picture is', 'autonewshost' ),
				value: picker,
				options: [ 'studio', 'mediathek' ].map( ( one ) => ( { value: one, label: sources[ one ] ? sources[ one ].label : one } ) ),
				onChange: ( value ) => {
					setSearch( '' );
					setPicked( null );
					setPicker( value );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			'mediathek' === picker && el( TextControl, { label: __( 'Search', 'autonewshost' ), value: search, onChange: setSearch, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			why && el( 'p', { className: 'anh-r-note', role: 'status' }, why ),
			found && found.pictures.length > 0 && el(
				'ul',
				{ className: 'anh-z-grid' },
				found.pictures.map( ( item ) =>
					el(
						'li',
						{ key: item.key || item.id },
						el(
							'button',
							{ type: 'button', className: 'anh-z-tile', 'aria-pressed': Boolean( picked ) && String( picked.key || picked.id ) === String( item.key || item.id ), onClick: () => pick( item ) },
							el( 'img', { src: item.preview || item.url, alt: '', loading: 'lazy' } ),
							el( 'span', { className: 'anh-z-text' }, el( 'strong', null, item.name ), item.where && el( 'span', { className: 'anh-z-soft' }, item.where ) )
						)
					)
				)
			),
			picked && el( Form, {
				key: picked.key || picked.id,
				fields: [
					{ name: 'source', label: __( 'Source', 'autonewshost' ), required: true },
					{ name: 'rights', label: __( 'Rights of use', 'autonewshost' ), required: true },
				],
				values: { source, rights },
				submit: __( 'Take this picture', 'autonewshost' ),
				onSave: take,
			} ),
			busy && el( 'p', { className: 'anh-z-soft', role: 'status' }, __( 'Taking over …', 'autonewshost' ) )
		);
	}

	/* The picture in use: source and rights, another file, or none. */
	function SceneFile( { studio, scene, reload } ) {
		const stored = studio.scenes[ scene ];
		const [ chosen, setChosen ] = useState( null );
		const [ asked, setAsked ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		const [ stay, setStay ] = useState( 'stay' );
		const [ left, setLeft ] = useState( false );
		// The room has an entry as long as one scene has a picture.
		const last = ! Object.entries( studio.scenes ).some( ( [ key, entry ] ) => key !== scene && entry.id );
		const kept = [ studio.kept[ scene ], last && studio.kept.environment ].filter( Boolean );
		const store = ( entry ) => post( '/' + studio.id, { scenes: { [ scene ]: entry } } );

		async function save( { source, rights } ) {
			// Before the upload, so that no file is stored in vain.
			if ( ! source.trim() || ! rights.trim() ) {
				throw new Error( __( 'Source and rights are required for every file.', 'autonewshost' ) );
			}
			let { id } = stored;
			if ( chosen ) {
				const body = new window.FormData();
				body.append( 'slot', 'scene' );
				body.append( 'file', chosen );
				id = ( await wp.apiFetch( { path: REST + '/dateien', method: 'POST', body } ) ).id;
			}
			await store( { id, source, rights } );
			reload();
		}

		async function remove() {
			setBusy( true );
			try {
				await store( { id: 0 } );
				notify( __( 'Removed.', 'autonewshost' ) );
				if ( stay === 'remove' ) {
					setLeft( true );
				} else {
					reload();
				}
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				setBusy( false );
			}
		}

		if ( left ) {
			return el(
				'div',
				{ className: 'anh-z-box', role: 'status' },
				el( 'p', null, __( 'The picture is removed here. Delete these entries at fal yourself:', 'autonewshost' ) ),
				el( 'ul', null, kept.map( ( name ) => el( 'li', { key: name }, name ) ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', href: studio.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', onClick: reload }, __( 'Done', 'autonewshost' ) )
				)
			);
		}
		return el(
			Part,
			{ title: stored.id ? __( 'Picture in use', 'autonewshost' ) : __( 'Upload a picture', 'autonewshost' ) },
			el( 'p', { className: 'anh-z-soft' }, __( 'Landscape, at least 1280 × 720, as JPEG, PNG or WebP. Upright videos show its middle.', 'autonewshost' ) ),
			el( 'input', {
				type: 'file',
				accept: 'image/png,image/jpeg,image/webp',
				/* translators: %s: name of the media. */
				'aria-label': sprintf( __( 'Choose: %s', 'autonewshost' ), scenes[ scene ][ 0 ] ),
				onChange: ( event ) => setChosen( event.target.files[ 0 ] || null ),
			} ),
			( chosen || stored.id > 0 ) && el( Form, {
				key: chosen ? 'new' : 'stored',
				fields: [
					{ name: 'source', label: __( 'Source', 'autonewshost' ), required: true },
					{ name: 'rights', label: __( 'Rights of use', 'autonewshost' ), required: true },
				],
				values: chosen ? { source: '', rights: '' } : { source: stored.source, rights: stored.rights },
				submit: chosen ? __( 'Upload and use', 'autonewshost' ) : __( 'Save', 'autonewshost' ),
				onSave: save,
			} ),
			stored.id > 0 && ! chosen && asked && kept.length > 0 && el( RadioControl, {
				label: __( 'This scene is also in the library at fal. What about the entry there?', 'autonewshost' ),
				selected: stay,
				options: [
					{ value: 'stay', label: __( 'It stays at fal', 'autonewshost' ) },
					{ value: 'remove', label: __( 'I delete it at fal myself and want to see its name', 'autonewshost' ) },
				],
				onChange: setStay,
			} ),
			stored.id > 0 && ! chosen && el(
				'div',
				{ className: 'anh-r-actions' },
				asked
					? el(
						Fragment,
						null,
						el( Button, { variant: 'primary', isDestructive: true, isBusy: busy, 'aria-disabled': busy, onClick: () => busy || remove() }, __( 'Really remove, the file stays in the media library', 'autonewshost' ) ),
						el( Button, { variant: 'tertiary', onClick: () => setAsked( false ) }, __( 'Cancel', 'autonewshost' ) )
					)
					: el( Button, { variant: 'secondary', onClick: () => setAsked( true ) }, __( 'Remove from the scene', 'autonewshost' ) )
			),
			stored.origin && el(
				'details',
				null,
				/* translators: %s: name of a model. */
				el( 'summary', null, sprintf( __( 'Made with AI: %s', 'autonewshost' ), stored.origin.model ) ),
				el( 'p', { className: 'anh-z-prompt anh-z-soft' }, stored.origin.prompt )
			)
		);
	}

	/* One order from the click to the result. */
	function Order( { studio, job: initial, onDone, onNew } ) {
		const [ job, setJob ] = useState( initial );
		const [ busy, setBusy ] = useState( false );
		const path = '/' + studio.id + '/szenen/bilder/' + job.id;
		useEffect( () => {
			if ( ! job.open ) {
				return undefined;
			}
			let timer;
			let stopped = false;
			const look = async () => {
				let next = null;
				try {
					next = await wp.apiFetch( { path: REST + path } );
				} catch ( error ) {
					// The next look may succeed.
				}
				if ( stopped ) {
					return;
				}
				if ( next ) {
					setJob( next );
					if ( next.state === 'done' ) {
						onDone();
					}
				}
				if ( ! next || next.open ) {
					timer = setTimeout( look, POLL );
				}
			};
			timer = setTimeout( look, POLL );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ job.id, job.open ] );

		async function again() {
			setBusy( true );
			try {
				setJob( await post( path ) );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
			setBusy( false );
		}

		const bad = job.state === 'failed' || job.state === 'unclear';
		return el(
			Fragment,
			null,
			el( 'p', { className: 'anh-r-note' + ( bad ? ' is-error' : '' ), role: 'status' }, states[ job.state ], job.error && ' ' + job.error ),
			el( 'p', { className: 'anh-z-soft' }, job.model + ', ' + dollars( job.usd ) ),
			! job.open && el(
				'div',
				{ className: 'anh-r-actions' },
				job.again && el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => busy || again() }, __( 'Fetch again, free of charge', 'autonewshost' ) ),
				el( Button, { variant: 'secondary', onClick: onNew }, __( 'Another picture', 'autonewshost' ) )
			)
		);
	}

	function Make( { studio, scene, reload } ) {
		const { models, jobs } = studio.make;
		const stored = studio.scenes[ scene ];
		const mine = jobs.filter( ( item ) => item.context.scene === scene );
		const [ job, setJob ] = useState( mine[ 0 ] && ( mine[ 0 ].open || mine[ 0 ].again ) ? mine[ 0 ] : null );
		const [ id, setId ] = useState( uuid );
		const [ prompt, setPrompt ] = useState( stored.prompt || stored.viewpoint );
		const [ model, setModel ] = useState( models[ 0 ].id );
		const [ template, setTemplate ] = useState( '' );
		const [ nodesk, setNodesk ] = useState( false );
		const [ price, setPrice ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const templates = [
			...( studio.background.url ? [ { value: 'background', label: __( 'Background', 'autonewshost' ) } ] : [] ),
			...Object.keys( scenes ).filter( ( key ) => studio.scenes[ key ].file.url ).map( ( key ) => ( { value: key, label: scenes[ key ][ 0 ] } ) ),
		];
		const takes = models.find( ( item ) => item.id === model ).template && templates.length > 0;
		const wanted = JSON.stringify( { scene, model, template: takes ? template : '', show: studio.show ? studio.show.id : 0, nodesk } );

		useEffect( () => {
			if ( job ) {
				return undefined;
			}
			let stopped = false;
			setPrice( null );
			post( '/' + studio.id + '/szenen/preis', JSON.parse( wanted ) ).then(
				( answer ) => ! stopped && setPrice( answer ),
				( error ) => ! stopped && setPrice( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ wanted, job ] );

		const ready = price && price.usd !== null && ! price.refusal;
		async function order() {
			if ( busy || ! ready ) {
				return;
			}
			setBusy( true );
			try {
				// The viewpoint of the scene stays that with the desk.
				if ( ! nodesk && prompt !== ( stored.prompt || stored.viewpoint ) ) {
					await post( '/' + studio.id, { scenes: { [ scene ]: { prompt } } } );
				}
				// After a lost answer the same number finds the same order.
				setJob( await post( '/' + studio.id + '/szenen/bilder', { ...JSON.parse( wanted ), id, prompt, usd: price.usd } ) );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
			setBusy( false );
		}

		const made = mine.filter( ( item ) => item.state === 'done' && item.image && item.image.url );
		return el(
			Fragment,
			null,
			el(
				Part,
				{ title: __( 'Make a picture with fal', 'autonewshost' ) },
				job
					? el( Order, {
						key: job.id,
						studio,
						job,
						onDone: reload,
						onNew: () => {
							setId( uuid() );
							setJob( null );
						},
					} )
					: el(
						Fragment,
						null,
						el( StyleNote, { studio } ),
						stored.deskless && el( RadioControl, {
							label: __( 'Version', 'autonewshost' ),
							selected: nodesk ? 'nodesk' : 'desk',
							options: [
								{ value: 'desk', label: __( 'With the news desk', 'autonewshost' ) },
								{ value: 'nodesk', label: __( 'Without a desk', 'autonewshost' ) },
							],
							onChange: ( value ) => {
								setNodesk( value === 'nodesk' );
								setPrompt( value === 'nodesk' ? stored.deskless : stored.prompt || stored.viewpoint );
							},
						} ),
						el( TextareaControl, { label: __( 'Viewpoint', 'autonewshost' ), help: __( 'What the camera shows. English works best. Style of the station, environment and style of the studio are added. Do not describe people.', 'autonewshost' ), rows: 4, maxLength: 1000, value: prompt, onChange: setPrompt, __nextHasNoMarginBottom: true } ),
						el( SelectControl, { ...select, label: __( 'Model', 'autonewshost' ), value: model, onChange: setModel, options: models.map( ( item ) => ( { value: item.id, label: item.label } ) ) } ),
						takes && el( SelectControl, {
							...select,
							label: __( 'Template', 'autonewshost' ),
							help: __( 'With a template the room stays the same and only the viewpoint changes. The picture is sent to fal.', 'autonewshost' ),
							value: template,
							onChange: setTemplate,
							options: [ { value: '', label: __( 'None', 'autonewshost' ) }, ...templates ],
						} ),
						el(
							'div',
							{ role: 'status' },
							! price && el( 'p', { className: 'anh-z-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
							/* translators: %s: price. */
							price && price.usd !== null && el( 'p', { className: 'anh-z-price' }, sprintf( __( 'This picture costs %s.', 'autonewshost' ), dollars( price.usd ) ) ),
							price && price.refusal && el( 'p', { className: 'anh-r-note is-error' }, price.refusal )
						),
						el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', disabled: ! ready || ! prompt.trim(), isBusy: busy, 'aria-disabled': busy, onClick: order }, __( 'Make the picture', 'autonewshost' ) ) )
					)
			),
			made.length > 0 && el( Made, { studio, scene, made, reload } )
		);
	}

	/* Pictures made for this scene; one is only used after the person has said so. */
	function Made( { studio, scene, made, reload } ) {
		const stored = studio.scenes[ scene ];
		const [ chosen, setChosen ] = useState( null );
		return el(
			Part,
			{ title: __( 'Made for this scene', 'autonewshost' ) },
			el(
				'ul',
				{ className: 'anh-z-grid' },
				made.map( ( { id, image, model } ) =>
					el(
						'li',
						{ key: id },
						el(
							'div',
							{ className: 'anh-z-tile' },
							el( 'img', { src: image.url, alt: '', loading: 'lazy' } ),
							el(
								'span',
								{ className: 'anh-z-text' },
								el( 'span', { className: 'anh-z-soft' }, model ),
								image.id === stored.id
									? el( 'strong', null, __( 'In use', 'autonewshost' ) )
									: el( Button, { variant: 'secondary', 'aria-pressed': Boolean( chosen && chosen.image.id === image.id ), onClick: () => setChosen( { image, model } ) }, __( 'Use this picture', 'autonewshost' ) )
							)
						)
					)
				)
			),
			chosen && el( Form, {
				key: chosen.image.id,
				fields: [
					{ name: 'source', label: __( 'Source', 'autonewshost' ), required: true },
					{ name: 'rights', label: __( 'Rights of use', 'autonewshost' ), required: true, help: __( 'For example: made with AI in our own account.', 'autonewshost' ) },
					...( stored.id ? [ { name: 'replace', type: 'checkbox', label: __( 'Replace the picture this scene has now', 'autonewshost' ), help: __( 'It stays in the media library.', 'autonewshost' ) } ] : [] ),
				],
				values: { source: 'fal.ai, ' + chosen.model, rights: '', replace: false },
				submit: __( 'Use in this scene', 'autonewshost' ),
				onSave: async ( { source, rights, replace } ) => {
					if ( stored.id && ! replace ) {
						throw new Error( __( 'Tick that the present picture may be replaced.', 'autonewshost' ) );
					}
					await post( '/' + studio.id, { scenes: { [ scene ]: { id: chosen.image.id, source, rights } } } );
					reload();
				},
			} )
		);
	}

	function ScenePage( { studio, scene, reload } ) {
		const { url, text } = shown( studio, scene );
		const [ label, use ] = scenes[ scene ];
		const stored = studio.scenes[ scene ];
		return el(
			Fragment,
			null,
			/* translators: %s: name of a studio. */
			el( Header, { title: label, intro: use, back: { href: to( studio ), label: sprintf( __( 'All scenes of “%s”', 'autonewshost' ), studio.title ) } } ),
			el( 'div', null, url && el( 'img', { className: 'anh-z-picture', src: url, alt: label } ), el( 'p', { className: 'anh-z-soft' }, text ) ),
			studio.can.edit && el( SceneFile, { key: stored.id + stored.source + stored.rights, studio, scene, reload } ),
			studio.can.edit && el( Choose, { key: 'choose-' + stored.id, studio, scene, reload } ),
			studio.can.edit && ! studio.make && el( Part, { title: __( 'Make a picture with fal', 'autonewshost' ) }, el( 'p', null, __( 'There is no connection to fal. An administrator can set one up; uploading works without it.', 'autonewshost' ) ) ),
			studio.make && el( Make, { key: scene, studio, scene, reload } )
		);
	}

	function Studio( { id, show, scene } ) {
		const loaded = useData( REST + '/' + encodeURIComponent( id ) + '/szenen' + ( show ? '?show=' + show : '' ) );
		const [ studio, setStudio ] = useState( null );
		// The page stays while it loads again.
		useEffect( () => {
			if ( loaded.data ) {
				setStudio( loaded.data );
			}
		}, [ loaded.data ] );
		if ( loaded.error ) {
			return el( Failure, { error: loaded.error, retry: loaded.reload } );
		}
		if ( ! studio || String( studio.id ) !== String( id ) ) {
			return el( Loading );
		}
		return scenes[ scene ] ? el( ScenePage, { key: scene, studio, scene, reload: loaded.reload } ) : el( StudioPage, { studio, reload: loaded.reload } );
	}

	api.register( AREA, function ( { path } ) {
		// A number after the studio is the show, everything else a scene.
		const [ id, ...rest ] = path;
		const show = /^\d+$/.test( rest[ 0 ] ) ? rest.shift() : '';
		return el( 'div', { className: 'anh-z' }, el( 'style', null, CSS ), id ? el( Studio, { key: id + '-' + show, id, show, scene: rest[ 0 ] } ) : el( Studios ) );
	} );
}( window.wp, window.anhRedaktion ) );
