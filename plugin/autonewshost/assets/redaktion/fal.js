/*
 * Area "Pictures from fal" of the newsroom workspace, for administrators.
 *
 *   #/fal                          characters, to take over into the team
 *   #/fal/figuren/<id>             one character
 *   #/fal/studio                   collections, to take a picture over into a studio
 *   #/fal/studio/5/background      the same for a slot of studio 5
 *   #/fal/neu                      make a new picture
 *
 * anhRedaktion.PictureMaker is the control for new pictures, which other areas can use as well:
 *
 *   PictureMaker( { config, templates, prompt, job, onDone( image ) } )
 *
 *   config     models, formats, limits and spent from GET /fal
 *   templates  pictures of the media library that may be sent along: [ { id, name, url } ]
 *   prompt     text to start with
 *   job        an order that is still open
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, SelectControl, TextareaControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, Loading, go, link, notify, useData } = api;

	const AREA = 'fal';
	const REST = '/autonewshost/v1/fal';
	const POLL = 4000;

	const CSS = `
.anh-f { display: flex; flex-direction: column; gap: 22px; }
.anh-f-tabs { display: flex; flex-wrap: wrap; gap: 8px; }
.anh-f-tabs a { display: flex; align-items: center; min-height: 44px; padding: 6px 16px; border: 1px solid var(--line); border-radius: 99px; color: var(--ink); font-weight: 600; text-decoration: none; }
.anh-f-tabs a[aria-current] { border-color: var(--ink); background: var(--ink); color: var(--surface, #fff); }
.anh-f-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-f-grid > li { display: flex; min-width: 0; }
.anh-f-tile { position: relative; flex: 1; display: flex; flex-direction: column; min-width: 0; padding: 0; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: var(--surface, #fff); color: var(--ink); font: inherit; text-align: left; text-decoration: none; cursor: pointer; }
.anh-f-tile:hover { border-color: var(--field); }
.anh-f-tile[aria-pressed="true"], .anh-f-tile.is-chosen { border-color: var(--link); box-shadow: 0 0 0 2px var(--link); }
.anh-f-tile:focus-within { outline: 3px solid var(--focus, #0a7f99); outline-offset: 2px; }
.anh-f-tile img, .anh-f-none { display: block; width: 100%; aspect-ratio: 1; object-fit: cover; background: var(--paper, #edf1f5); }
.anh-f-text { display: flex; flex-direction: column; gap: 2px; padding: 10px 12px; overflow-wrap: anywhere; }
.anh-f-text strong { font-weight: 600; }
.anh-f-soft { color: var(--ink-soft); }
.anh-f-tile input { flex: none; width: 22px; height: 22px; margin: 0; }
label.anh-f-tile .anh-f-text { flex-direction: row; align-items: center; gap: 8px; min-height: 44px; }
.anh-f-part { display: flex; flex-direction: column; gap: 16px; max-width: 760px; padding-top: 20px; border-top: 1px solid var(--line); }
.anh-f-part.is-wide { max-width: none; }
.anh-f-part fieldset { margin: 0; padding: 0; border: 0; }
.anh-f-part legend { margin-bottom: 10px; padding: 0; font-weight: 700; }
.anh-f-part .components-base-control { max-width: 560px; }
.anh-f-part .components-base-control__label, .anh-f-part .components-base-control .components-input-control__label { font-size: 15px; font-weight: 600; text-transform: none; }
.anh-f-part .components-select-control select { min-height: 44px; font-size: 16px; }
.anh-f-part textarea { font-size: 16px; line-height: 1.5; }
.anh-f-price { font-size: 20px; font-weight: 700; }
.anh-f-result { max-width: 420px; max-height: 420px; border-radius: 14px; object-fit: contain; align-self: flex-start; background: var(--paper, #edf1f5); }
.anh-f-list { margin: 0; padding-left: 20px; }
.anh-f-pages { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
@media (max-width: 782px) {
	.anh-f-grid { grid-template-columns: repeat(auto-fill, minmax(136px, 1fr)); gap: 10px; }
	.anh-f-result { max-width: 100%; }
}
`;

	/* Helpers. */

	const post = ( path, data = {} ) => wp.apiFetch( { path: REST + path, method: 'POST', data } );
	const query = ( values ) => new window.URLSearchParams( Object.entries( values ).filter( ( [ , value ] ) => value ) ).toString();
	/* translators: %s: amount of money. */
	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), amount.toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ) );
	const when = ( seconds ) => wp.date.dateI18n( wp.date.getSettings().formats.date, seconds * 1000 );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
	const slots = { background: __( 'Background', 'autonewshost' ), logo: __( 'Logo', 'autonewshost' ) };
	const consent = {
		name: 'confirmed',
		type: 'checkbox',
		label: __( 'I may use these pictures, and they do not imitate a real person without their consent.', 'autonewshost' ),
	};

	/* Number of an order. crypto.randomUUID() is missing on sites without https. */
	function uuid() {
		const bytes = window.crypto.getRandomValues( new Uint8Array( 16 ) );
		bytes[ 6 ] = ( bytes[ 6 ] % 16 ) + 64;
		bytes[ 8 ] = ( bytes[ 8 ] % 64 ) + 128;
		return Array.from( bytes, ( byte, index ) => ( [ 4, 6, 8, 10 ].includes( index ) ? '-' : '' ) + byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}

	/* The addresses are at fal: do not tell it which page shows them. */
	function Picture( { url, alt = '' } ) {
		return url ? el( 'img', { src: url, alt, loading: 'lazy', referrerPolicy: 'no-referrer' } ) : el( 'span', { className: 'anh-f-none' } );
	}

	function Part( { title, wide, children } ) {
		return el( 'section', { className: 'anh-f-part' + ( wide ? ' is-wide' : '' ) }, el( 'h2', null, title ), children );
	}

	/* A list from fal with a way to skip the short cache: [ answer, reload ]. */
	function useLibrary( path, values = {} ) {
		const [ fresh, setFresh ] = useState( 0 );
		const text = query( { ...values, fresh } );
		return [ useData( path && REST + path + ( text ? '?' + text : '' ) ), () => setFresh( Date.now() ) ];
	}

	function Reload( { onClick, busy, children } ) {
		return el( Button, { variant: 'secondary', onClick, isBusy: busy, 'aria-disabled': busy }, children );
	}

	/* Characters and the team. */

	function Characters() {
		const [ page, setPage ] = useState( 1 );
		const [ list, reload ] = useLibrary( '/figuren', { page } );
		if ( ! list.data ) {
			return list.error ? el( Failure, { error: list.error, retry: list.reload } ) : el( Loading );
		}
		const { items, more } = list.data;
		return el(
			Fragment,
			null,
			el( 'p', { className: 'anh-r-sub' }, __( 'Choose a saved character to take it over as a person in the team. Its pictures and description are copied; nothing changes at fal.', 'autonewshost' ) ),
			items.length
				? el(
					'ul',
					{ className: 'anh-f-grid' },
					items.map( ( item ) =>
						el(
							'li',
							{ key: item.id },
							el(
								'a',
								{ className: 'anh-f-tile', href: link( AREA, 'figuren', item.id ) },
								el( Picture, { url: item.cover || item.images[ 0 ] } ),
								el(
									'span',
									{ className: 'anh-f-text' },
									el( 'strong', null, item.name ),
									/* translators: %d: number of pictures. */
									el( 'span', { className: 'anh-f-soft' }, sprintf( _n( '%d picture', '%d pictures', item.images.length, 'autonewshost' ), item.images.length ) )
								)
							)
						)
					)
				)
				: el( 'p', { className: 'anh-r-empty' }, __( 'No characters are saved in this fal account.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-f-pages' },
				page > 1 && el( Button, { variant: 'secondary', onClick: () => setPage( page - 1 ) }, __( 'Previous', 'autonewshost' ) ),
				more && el( Button, { variant: 'secondary', onClick: () => setPage( page + 1 ) }, __( 'Next', 'autonewshost' ) ),
				el( Reload, { onClick: reload, busy: list.loading }, __( 'Load again', 'autonewshost' ) )
			)
		);
	}

	/* What has changed at fal since a character was taken over. */
	function Changes( { member } ) {
		const { name, description, new: added, gone } = member.changes;
		const texts = [
			/* translators: 1: old name, 2: new name. */
			name && sprintf( __( 'Name: “%1$s” is now “%2$s”', 'autonewshost' ), name[ 0 ], name[ 1 ] ),
			description && __( 'The description is different.', 'autonewshost' ),
			/* translators: %d: number of pictures. */
			added.length > 0 && sprintf( _n( '%d picture has not been taken over yet', '%d pictures have not been taken over yet', added.length, 'autonewshost' ), added.length ),
			/* translators: %d: number of pictures. */
			gone > 0 && sprintf( _n( '%d picture is no longer at fal; it stays here', '%d pictures are no longer at fal; they stay here', gone, 'autonewshost' ), gone ),
		].filter( Boolean );
		return el(
			'div',
			null,
			/* translators: 1: name of a person, 2: date. */
			el( 'p', null, el( 'strong', null, sprintf( __( '%1$s, taken over on %2$s', 'autonewshost' ), member.name, when( member.taken ) ) ) ),
			texts.length ? el( 'ul', { className: 'anh-f-list' }, texts.map( ( text ) => el( 'li', { key: text }, text ) ) ) : el( 'p', { className: 'anh-f-soft' }, __( 'Nothing has changed at fal since then.', 'autonewshost' ) )
		);
	}

	function TakePerson( { character, people, newsroom, newsrooms, onDone } ) {
		const linked = character.members[ 0 ];
		const [ target, setTarget ] = useState( linked ? String( linked.id ) : '' );
		const person = people.find( ( item ) => String( item.id ) === target );
		const known = character.members.find( ( item ) => String( item.id ) === target );
		const open = known ? known.changes.new : character.images;
		const [ chosen, setChosen ] = useState( open.slice( 0, 8 ) );
		const [ first, setFirst ] = useState( linked ? '' : open[ 0 ] || '' );

		function choose( value ) {
			const other = character.members.find( ( item ) => String( item.id ) === value );
			const images = other ? other.changes.new : character.images;
			setTarget( value );
			setChosen( images.slice( 0, 8 ) );
			setFirst( value ? '' : images[ 0 ] || '' );
		}

		const toggle = ( url ) => {
			const next = chosen.includes( url ) ? chosen.filter( ( item ) => item !== url ) : character.images.filter( ( item ) => item === url || chosen.includes( item ) );
			setChosen( next );
			if ( ! next.includes( first ) ) {
				setFirst( target ? '' : next[ 0 ] || '' );
			}
		};
		/* translators: %d: number of a picture. */
		const label = ( url ) => sprintf( __( 'Picture %d', 'autonewshost' ), character.images.indexOf( url ) + 1 );
		const room = ( id ) => ( newsrooms.find( ( item ) => item.id === id ) || { name: '–' } ).name;
		const describe = ! person || person.presenter;

		const fields = person
			? [
				...( person.name !== character.name ? [ { name: 'take_name', type: 'checkbox', /* translators: %s: name of a character. */ label: sprintf( __( 'Change the name to “%s”', 'autonewshost' ), character.name ) } ] : [] ),
				...( describe && character.description && person.appearance !== character.description ? [ { name: 'take_description', type: 'checkbox', label: __( 'Replace the appearance with the description from fal', 'autonewshost' ), help: character.description } ] : [] ),
				consent,
			]
			: [
				{ name: 'newsroom_id', label: __( 'Newsroom', 'autonewshost' ), type: 'select', options: newsrooms.map( ( item ) => ( { value: item.id, label: item.name } ) ) },
				{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
				{ name: 'appearance', label: __( 'Appearance', 'autonewshost' ), type: 'textarea', help: __( 'Taken from the description at fal. You can change it.', 'autonewshost' ) },
				consent,
			];

		async function save( values ) {
			const data = { member: Number( target ), images: chosen, first, confirmed: values.confirmed };
			if ( ! person ) {
				Object.assign( data, { newsroom_id: Number( values.newsroom_id ), name: values.name, appearance: values.appearance } );
			}
			if ( values.take_name ) {
				data.name = character.name;
			}
			if ( values.take_description ) {
				data.appearance = character.description;
			}
			await post( '/figuren/' + encodeURIComponent( character.id ), data );
			onDone();
		}

		return el(
			Part,
			{ title: __( 'Take over into the team', 'autonewshost' ), wide: true },
			el( SelectControl, {
				label: __( 'Person', 'autonewshost' ),
				value: target,
				options: [ { value: '', label: __( 'New person', 'autonewshost' ) }, ...people.map( ( item ) => ( { value: String( item.id ), label: item.name + ' (' + room( item.newsroom_id ) + ')' } ) ) ],
				onChange: choose,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			person && el( 'p', { className: 'anh-f-soft' }, __( 'Pictures are added to those the person has. Name and appearance only change if you tick them.', 'autonewshost' ) ),
			el(
				'fieldset',
				null,
				el( 'legend', null, __( 'Pictures, at most 8 at once', 'autonewshost' ) ),
				el(
					'ul',
					{ className: 'anh-f-grid' },
					character.images.map( ( url ) =>
						el(
							'li',
							{ key: url },
							el(
								'label',
								{ className: 'anh-f-tile' + ( chosen.includes( url ) ? ' is-chosen' : '' ) },
								el( Picture, { url } ),
								el( 'span', { className: 'anh-f-text' }, el( 'input', { type: 'checkbox', checked: chosen.includes( url ), onChange: () => toggle( url ) } ), label( url ) )
							)
						)
					)
				)
			),
			chosen.length > 0 && el( SelectControl, {
				label: __( 'First picture', 'autonewshost' ),
				help: __( 'The first picture presents the show.', 'autonewshost' ),
				value: first,
				options: [ ...( person ? [ { value: '', label: __( 'Stays as it is', 'autonewshost' ) } ] : [] ), ...chosen.map( ( url ) => ( { value: url, label: label( url ) } ) ) ],
				onChange: setFirst,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( Form, {
				key: target,
				fields,
				values: { newsroom_id: newsroom || ( newsrooms[ 0 ] || {} ).id, name: character.name, appearance: character.description, confirmed: false },
				onSave: save,
				submit: __( 'Take over', 'autonewshost' ),
			} )
		);
	}

	function Character( { id, start, newsroom, newsrooms } ) {
		const [ loaded, reload ] = useLibrary( '/figuren/' + encodeURIComponent( id ) );
		const back = { href: link( AREA ), label: __( 'All characters', 'autonewshost' ) };
		const character = loaded.data;
		if ( ! character ) {
			return el( Fragment, null, el( Header, { title: __( 'Character', 'autonewshost' ), back } ), loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading ) );
		}
		return el(
			Fragment,
			null,
			el( Header, { title: character.name, intro: character.description, back }, el( Reload, { onClick: reload, busy: loaded.loading }, __( 'Get again', 'autonewshost' ) ) ),
			character.members.length > 0 && el(
				Part,
				{ title: __( 'Already in the team', 'autonewshost' ) },
				character.members.map( ( member ) => el( Changes, { key: member.id, member } ) ),
				el( 'p', { className: 'anh-f-soft' }, __( 'Nothing is changed by itself. Choose below what you want to take over.', 'autonewshost' ) )
			),
			el( TakePerson, {
				// Starts again with what has changed.
				key: JSON.stringify( [ character.updated, character.images, character.members ] ),
				character,
				people: start.data.people,
				newsroom,
				newsrooms,
				onDone: () => {
					start.reload();
					loaded.reload();
				},
			} )
		);
	}

	/* Pictures and studios. */

	/* Puts one picture into a studio; `picture` is what identifies it for the server. */
	function TakeStudio( { studios, studio, slot, picture, onDone } ) {
		if ( ! studios.length ) {
			return el( 'p', { className: 'anh-r-empty' }, __( 'There is no studio of your own yet. Create one in a show first.', 'autonewshost' ) );
		}
		return el( Form, {
			fields: [
				{ name: 'studio', label: __( 'Studio', 'autonewshost' ), type: 'select', options: studios.map( ( item ) => ( { value: String( item.id ), label: item.title } ) ) },
				{ name: 'slot', label: __( 'Use as', 'autonewshost' ), type: 'select', options: Object.entries( slots ).map( ( [ value, label ] ) => ( { value, label } ) ), help: __( 'A picture the studio uses there already is replaced. It stays in the media library.', 'autonewshost' ) },
				{ name: 'source', label: __( 'Source', 'autonewshost' ), required: true },
				{ name: 'rights', label: __( 'Rights of use', 'autonewshost' ), required: true, help: __( 'For example: made with AI in our own account.', 'autonewshost' ) },
				consent,
			],
			values: { studio: studio || String( studios[ 0 ].id ), slot: slots[ slot ] ? slot : 'background', source: 'fal.ai', rights: '', confirmed: false },
			submit: __( 'Use in the studio', 'autonewshost' ),
			onSave: async ( { studio: id, ...values } ) => {
				await post( '/studios/' + id, { ...values, ...picture } );
				onDone( id );
			},
		} );
	}

	function Collection( { collection, studios, studio, slot, onBack } ) {
		// Cursors of the pages so far; the last one is shown.
		const [ cursors, setCursors ] = useState( [ '' ] );
		const [ chosen, setChosen ] = useState( null );
		const cursor = cursors[ cursors.length - 1 ];
		const [ list, reload ] = useLibrary( '/sammlungen/' + encodeURIComponent( collection.id ), { cursor } );
		const turn = ( next ) => {
			setCursors( next );
			setChosen( null );
		};
		const toolbar = el( 'div', { className: 'anh-f-pages' }, el( Button, { variant: 'secondary', onClick: onBack }, __( 'All collections', 'autonewshost' ) ), el( Reload, { onClick: reload, busy: list.loading }, __( 'Load again', 'autonewshost' ) ) );
		let content = el( Loading );
		if ( list.error ) {
			content = el( Failure, { error: list.error, retry: list.reload } );
		} else if ( list.data ) {
			content = el(
				Fragment,
				null,
				list.data.items.length
					? el(
						'ul',
						{ className: 'anh-f-grid' },
						list.data.items.map( ( item, index ) =>
							el(
								'li',
								{ key: item.id },
								el(
									'button',
									{ type: 'button', className: 'anh-f-tile', 'aria-pressed': Boolean( chosen && chosen.id === item.id ), onClick: () => setChosen( item ) },
									el( Picture, { url: item.url } ),
									el(
										'span',
										{ className: 'anh-f-text' },
										/* translators: %d: number of a picture. */
										el( 'strong', null, item.title || sprintf( __( 'Picture %d', 'autonewshost' ), index + 1 ) ),
										item.width > 0 && el( 'span', { className: 'anh-f-soft' }, item.width + ' × ' + item.height )
									)
								)
							)
						)
					)
					: el( 'p', { className: 'anh-r-empty' }, __( 'There are no pictures here.', 'autonewshost' ) ),
				( cursors.length > 1 || list.data.cursor ) && el(
					'div',
					{ className: 'anh-f-pages' },
					cursors.length > 1 && el( Button, { variant: 'secondary', onClick: () => turn( cursors.slice( 0, -1 ) ) }, __( 'Previous', 'autonewshost' ) ),
					list.data.cursor && el( Button, { variant: 'secondary', onClick: () => turn( [ ...cursors, list.data.cursor ] ) }, __( 'Next', 'autonewshost' ) )
				)
			);
		}
		return el(
			Fragment,
			null,
			el( 'h2', null, collection.name ),
			toolbar,
			content,
			chosen && el(
				Part,
				{ title: __( 'Take over into a studio', 'autonewshost' ) },
				el( 'img', { className: 'anh-f-result', src: chosen.url, alt: '', referrerPolicy: 'no-referrer' } ),
				el( TakeStudio, { key: chosen.id, studios, studio, slot, picture: { collection: collection.id, cursor, picture: chosen.id }, onDone: ( id ) => go( 'sendungen', 'studios', id ) } )
			)
		);
	}

	function Collections( { start, studio, slot } ) {
		const [ page, setPage ] = useState( 1 );
		const [ open, setOpen ] = useState( null );
		const [ list, reload ] = useLibrary( open ? '' : '/sammlungen', { page } );
		if ( open ) {
			return el( Collection, { collection: open, studios: start.data.studios, studio, slot, onBack: () => setOpen( null ) } );
		}
		const hint = el( 'p', { className: 'anh-r-sub' }, __( 'Only pictures in a collection can be found here. Put a scene into a collection at fal first, then load again.', 'autonewshost' ) );
		if ( ! list.data ) {
			return el( Fragment, null, hint, list.error ? el( Failure, { error: list.error, retry: list.reload } ) : el( Loading ) );
		}
		return el(
			Fragment,
			null,
			hint,
			list.data.items.length
				? el(
					'ul',
					{ className: 'anh-f-grid' },
					list.data.items.map( ( item ) =>
						el(
							'li',
							{ key: item.id },
							el(
								'button',
								{ type: 'button', className: 'anh-f-tile', onClick: () => setOpen( item ) },
								el( Picture, { url: item.cover } ),
								/* translators: %d: number of files. */
								el( 'span', { className: 'anh-f-text' }, el( 'strong', null, item.name ), el( 'span', { className: 'anh-f-soft' }, sprintf( _n( '%d file', '%d files', item.count, 'autonewshost' ), item.count ) ) )
							)
						)
					)
				)
				: el( 'p', { className: 'anh-r-empty' }, __( 'There are no collections on this page.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-f-pages' },
				page > 1 && el( Button, { variant: 'secondary', onClick: () => setPage( page - 1 ) }, __( 'Previous', 'autonewshost' ) ),
				list.data.more && el( Button, { variant: 'secondary', onClick: () => setPage( page + 1 ) }, __( 'Next', 'autonewshost' ) ),
				el( Reload, { onClick: reload, busy: list.loading }, __( 'Load again', 'autonewshost' ) )
			)
		);
	}

	/* New pictures. */

	const formats = {
		landscape: __( 'Landscape 16:9', 'autonewshost' ),
		portrait: __( 'Portrait 9:16', 'autonewshost' ),
		upright: __( 'Portrait 3:4', 'autonewshost' ),
		square: __( 'Square', 'autonewshost' ),
	};
	const states = {
		queued: __( 'The order waits for the next background run.', 'autonewshost' ),
		sending: __( 'The order is being sent to fal.', 'autonewshost' ),
		running: __( 'fal is working on the picture.', 'autonewshost' ),
		ready: __( 'The picture is ready and will be stored.', 'autonewshost' ),
		storing: __( 'The picture is being stored.', 'autonewshost' ),
		done: __( 'The picture is in the media library.', 'autonewshost' ),
		failed: __( 'There is no picture.', 'autonewshost' ),
		unclear: __( 'It is unclear whether fal took the order. It counts as paid and is not sent again. Look at your fal account before you order once more.', 'autonewshost' ),
	};

	/* One order from the click to the result. */
	function Order( { job: initial, onDone, onNew } ) {
		const [ job, setJob ] = useState( initial );
		const [ busy, setBusy ] = useState( false );
		useEffect( () => {
			if ( ! job.open ) {
				return undefined;
			}
			let timer;
			let stopped = false;
			const look = async () => {
				let next = null;
				try {
					next = await wp.apiFetch( { path: REST + '/bilder/' + job.id } );
				} catch ( error ) {
					// The next look may succeed.
				}
				if ( stopped ) {
					return;
				}
				if ( next ) {
					setJob( next );
					if ( next.state === 'done' && onDone ) {
						onDone( next.image );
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
				setJob( await post( '/bilder/' + job.id ) );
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
			job.image && el( 'img', { className: 'anh-f-result', src: job.image.url, alt: job.prompt } ),
			el( 'p', { className: 'anh-f-soft' }, job.model + ', ' + dollars( job.usd ) ),
			! job.open && el(
				'div',
				{ className: 'anh-r-actions' },
				job.again && el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: again }, __( 'Fetch again, free of charge', 'autonewshost' ) ),
				el( Button, { variant: 'secondary', onClick: onNew }, __( 'Another picture', 'autonewshost' ) )
			)
		);
	}

	function PictureMaker( { config, templates = [], prompt: text = '', job: open = null, onDone } ) {
		const [ job, setJob ] = useState( open );
		const [ id, setId ] = useState( uuid );
		const [ prompt, setPrompt ] = useState( text );
		const [ model, setModel ] = useState( config.models[ 0 ].id );
		const [ format, setFormat ] = useState( config.formats[ 0 ] );
		const [ chosen, setChosen ] = useState( [] );
		const [ price, setPrice ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const most = config.models.find( ( item ) => item.id === model ).templates;
		const sent = most ? chosen : [];
		const wanted = JSON.stringify( { model, format, templates: sent } );

		useEffect( () => {
			let stopped = false;
			setPrice( null );
			post( '/preis', JSON.parse( wanted ) ).then(
				( answer ) => ! stopped && setPrice( answer ),
				( error ) => ! stopped && setPrice( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ wanted, job, JSON.stringify( config.limits ) ] );

		if ( job ) {
			return el( Order, {
				key: job.id,
				job,
				onDone,
				onNew: () => {
					setId( uuid() );
					setJob( null );
				},
			} );
		}

		const ready = price && price.usd !== null && ! price.refusal;
		async function order() {
			if ( busy || ! ready ) {
				return;
			}
			setBusy( true );
			try {
				// After a lost answer the same number finds the same order.
				setJob( await post( '/bilder', { ...JSON.parse( wanted ), id, prompt, usd: price.usd } ) );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
			setBusy( false );
		}

		const select = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
		return el(
			Fragment,
			null,
			el( TextareaControl, { label: __( 'What should be in the picture?', 'autonewshost' ), help: __( 'Do not describe real people.', 'autonewshost' ), rows: 4, maxLength: 4000, value: prompt, onChange: setPrompt, __nextHasNoMarginBottom: true } ),
			el( SelectControl, { ...select, label: __( 'Format', 'autonewshost' ), value: format, onChange: setFormat, options: config.formats.map( ( value ) => ( { value, label: formats[ value ] || value } ) ) } ),
			el( SelectControl, { ...select, label: __( 'Model', 'autonewshost' ), value: model, onChange: setModel, options: config.models.map( ( item ) => ( { value: item.id, label: item.label } ) ) } ),
			most > 0 && templates.length > 0 && el(
				'fieldset',
				null,
				/* translators: %d: highest number of pictures. */
				el( 'legend', null, sprintf( __( 'Template pictures, optional, at most %d. They are sent to fal.', 'autonewshost' ), most ) ),
				el(
					'ul',
					{ className: 'anh-f-grid' },
					templates.map( ( item ) =>
						el(
							'li',
							{ key: item.id },
							el(
								'label',
								{ className: 'anh-f-tile' + ( chosen.includes( item.id ) ? ' is-chosen' : '' ) },
								el( Picture, { url: item.url } ),
								el(
									'span',
									{ className: 'anh-f-text' },
									el( 'input', {
										type: 'checkbox',
										checked: chosen.includes( item.id ),
										disabled: ! chosen.includes( item.id ) && chosen.length >= most,
										onChange: ( event ) => setChosen( event.target.checked ? [ ...chosen, item.id ] : chosen.filter( ( other ) => other !== item.id ) ),
									} ),
									item.name
								)
							)
						)
					)
				)
			),
			el(
				'div',
				{ role: 'status' },
				! price && el( 'p', { className: 'anh-f-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
				/* translators: %s: price. */
				price && price.usd !== null && el( 'p', { className: 'anh-f-price' }, sprintf( __( 'This picture costs %s.', 'autonewshost' ), dollars( price.usd ) ) ),
				price && price.refusal && el( 'p', { className: 'anh-r-note is-error' }, price.refusal )
			),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', disabled: ! ready || ! prompt.trim(), isBusy: busy, 'aria-disabled': busy, onClick: order }, __( 'Make the picture', 'autonewshost' ) ) )
		);
	}
	api.PictureMaker = PictureMaker;

	function NewPicture( { start } ) {
		const { data, reload } = start;
		const [ budget, setBudget ] = useState( null );
		const [ image, setImage ] = useState( null );
		const { limits, spent } = budget || data;
		const amount = ( value ) => ( value === null ? '' : String( value ) );
		const none = limits.day === null || limits.month === null;
		return el(
			Fragment,
			null,
			el(
				Part,
				{ title: __( 'Make a picture', 'autonewshost' ) },
				el( PictureMaker, {
					config: { ...data, limits, spent },
					templates: data.recent,
					job: data.jobs.find( ( job ) => job.open ) || null,
					onDone: ( done ) => {
						setImage( done );
						setBudget( null );
						reload();
					},
				} )
			),
			image && el( Part, { title: __( 'Take over into a studio', 'autonewshost' ) }, el( TakeStudio, { key: image.id, studios: data.studios, picture: { attachment: image.id }, onDone: ( id ) => go( 'sendungen', 'studios', id ) } ) ),
			el(
				Part,
				{ title: __( 'Limits for new pictures', 'autonewshost' ) },
				el(
					'p',
					null,
					/* translators: 1: amount today, 2: amount this month. */
					sprintf( __( 'Spent today: %1$s. This month: %2$s.', 'autonewshost' ), dollars( spent.day ), dollars( spent.month ) )
				),
				el( 'p', { className: 'anh-f-soft' }, none ? __( 'Without both limits no picture is made. The limit of the fal connection applies as well.', 'autonewshost' ) : __( 'The limit of the fal connection applies as well.', 'autonewshost' ) ),
				el( Form, {
					key: JSON.stringify( limits ),
					fields: [
						{ name: 'day', label: __( 'Per day in US dollars', 'autonewshost' ), type: 'number', min: 0, step: 0.01 },
						{ name: 'month', label: __( 'Per month in US dollars', 'autonewshost' ), type: 'number', min: 0, step: 0.01 },
					],
					values: { day: amount( limits.day ), month: amount( limits.month ) },
					onSave: async ( values ) => setBudget( await post( '/grenzen', values ) ),
				} )
			)
		);
	}

	/* Frame. */

	api.register( AREA, function ( { newsroom, newsrooms, path } ) {
		const [ first, second, third ] = path;
		const start = useData( REST );
		if ( ! start.data ) {
			return start.error ? el( Failure, { error: start.error, retry: start.reload } ) : el( Loading );
		}
		const page = ( ...children ) => el( 'div', { className: 'anh-f' }, el( 'style', null, CSS ), ...children );
		if ( ! start.data.connected ) {
			return page(
				el( Header, { title: __( 'Pictures from fal', 'autonewshost' ) } ),
				el(
					'div',
					{ className: 'anh-r-note' },
					el( 'p', null, __( 'Set up a connection to fal.ai with a key first. It is the same one that makes pictures for stories.', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', href: start.data.setup }, __( 'To the connections', 'autonewshost' ) )
				)
			);
		}
		if ( first === 'figuren' && second ) {
			return page( el( Character, { key: second, id: second, start, newsroom, newsrooms } ) );
		}
		const tabs = [
			[ '', __( 'Characters for the team', 'autonewshost' ) ],
			[ 'studio', __( 'Pictures for a studio', 'autonewshost' ) ],
			[ 'neu', __( 'Make a picture', 'autonewshost' ) ],
		];
		const current = tabs.some( ( [ key ] ) => key === first ) ? first : '';
		const contents = {
			'': () => el( Characters ),
			studio: () => el( Collections, { start, studio: second, slot: third } ),
			neu: () => el( NewPicture, { start } ),
		};
		return page(
			el( Header, { title: __( 'Pictures from fal', 'autonewshost' ), back: current === 'studio' && second ? { href: link( 'sendungen', 'studios', second ), label: __( 'Back to the studio', 'autonewshost' ) } : undefined } ),
			el( 'nav', { className: 'anh-f-tabs', 'aria-label': __( 'Pictures from fal', 'autonewshost' ) }, tabs.map( ( [ key, label ] ) => el( 'a', { key, href: link( ...( key ? [ AREA, key ] : [ AREA ] ) ), 'aria-current': key === current ? 'page' : undefined }, label ) ) ),
			contents[ current ]()
		);
	} );
}( window.wp, window.anhRedaktion ) );
