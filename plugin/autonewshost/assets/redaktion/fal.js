/*
 * Area "Pictures from fal" of the newsroom workspace, for administrators.
 *
 *   #/fal                          characters, to take over into the team
 *   #/fal/figuren/<id>             one character
 *   #/fal/sammlungen               collections, to take pictures over for a person or into a studio
 *   #/fal/person/7                 characters for person 7, who is chosen already
 *   #/fal/person/7/figuren/<id>    one of them
 *   #/fal/person/7/sammlungen      collections for person 7
 *   #/fal/studio/5/background      collections for a slot of studio 5
 *   #/fal/neu                      make a new picture
 *
 * While people are kept at fal, characters and collections start with those of the newsroom: of
 * the person, else of the one chosen above. "Show all" leads to the rest of the account.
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
	const { Failure, Form, Header, Loading, Working, go, isWorking, link, notify, useData } = api;

	const AREA = 'fal';
	const REST = '/autonewshost/v1/fal';
	const POLL = 4000;
	const MOST = 8;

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
.anh-f-chosen { display: flex; flex-wrap: wrap; gap: 10px; margin: 0; padding: 0; list-style: none; }
.anh-f-chosen img { width: 96px; height: 96px; border-radius: 10px; object-fit: cover; }
.anh-f-tile[aria-disabled="true"] { opacity: .5; cursor: default; }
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

	/* A list from fal with a way to skip the short cache, also at the start: [ answer, reload ]. */
	function useLibrary( path, values = {}, start = false ) {
		const [ fresh, setFresh ] = useState( () => ( start ? Date.now() : 0 ) );
		const text = query( { ...values, fresh } );
		return [ useData( path && REST + path + ( text ? '?' + text : '' ) ), () => setFresh( Date.now() ) ];
	}

	function Reload( { onClick, busy, children } ) {
		return el( Button, { variant: 'secondary', onClick, isBusy: busy, 'aria-disabled': busy }, children );
	}

	/* Whose characters and collection come first: { id, name }. */
	function roomOf( { start, person, newsroom, newsrooms } ) {
		const id = person ? start.data.people.find( ( item ) => String( item.id ) === person ).newsroom_id : newsroom;
		return newsrooms.find( ( item ) => item.id === id ) || { id, name: '–' };
	}

	const roomName = ( newsrooms, id ) => ( newsrooms.find( ( item ) => item.id === id ) || { name: '–' } ).name;
	const withRoom = ( newsrooms ) => ( item ) => item.name + ' (' + roomName( newsrooms, item.newsroom_id ) + ')';

	/* Characters and the team. */

	function Characters( props ) {
		const { base, start, newsrooms } = props;
		const { people, shelf } = start.data;
		const room = roomOf( props );
		const own = shelf && people.some( ( item ) => item.newsroom_id === room.id && item.entry );
		const [ all, setAll ] = useState( ! own );
		const [ page, setPage ] = useState( 1 );
		const [ list, reload ] = useLibrary( all ? '/figuren' : '/redaktionen/' + room.id + '/figuren', all ? { page } : {} );
		const other = own && el( Button, { variant: 'secondary', onClick: () => setAll( ! all ) }, all ? /* translators: %s: name of a newsroom. */ sprintf( __( 'Only those of “%s”', 'autonewshost' ), room.name ) : __( 'Show all', 'autonewshost' ) );
		if ( ! list.data ) {
			return list.error ? el( Fragment, null, el( Failure, { error: list.error, retry: list.reload } ), other && el( 'div', { className: 'anh-f-pages' }, other ) ) : el( Loading );
		}
		const { items, more } = list.data;
		const linked = ( id ) => people.filter( ( item ) => item.entry === id ).map( withRoom( newsrooms ) );
		return el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'anh-r-sub' },
				shelf
					? __( 'Choose a saved character to link it with a person in the team. Its pictures and description are copied, and Autonewshost makes no second entry at fal.', 'autonewshost' )
					: __( 'Choose a saved character to take it over as a person in the team. Its pictures and description are copied; nothing changes at fal.', 'autonewshost' )
			),
			/* translators: %s: name of a newsroom. */
			! all && el( 'h2', null, sprintf( __( 'Linked with people of “%s”', 'autonewshost' ), room.name ) ),
			/* translators: %s: name of a newsroom. */
			shelf && ! own && el( 'p', { className: 'anh-f-soft' }, sprintf( __( 'Nobody in “%s” is linked with a character yet. These are all characters of the account.', 'autonewshost' ), room.name ) ),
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
								{ className: 'anh-f-tile', href: link( ...base, 'figuren', item.id ) },
								el( Picture, { url: item.cover || item.images[ 0 ] } ),
								el(
									'span',
									{ className: 'anh-f-text' },
									el( 'strong', null, item.name ),
									/* translators: %d: number of pictures. */
									el( 'span', { className: 'anh-f-soft' }, sprintf( _n( '%d picture', '%d pictures', item.images.length, 'autonewshost' ), item.images.length ) ),
									/* translators: %s: names of people. */
									linked( item.id ).length > 0 && el( 'span', { className: 'anh-f-soft' }, sprintf( __( 'Linked with %s', 'autonewshost' ), linked( item.id ).join( ', ' ) ) )
								)
							)
						)
					)
				)
				: el( 'p', { className: 'anh-r-empty' }, all ? __( 'No characters are saved in this fal account.', 'autonewshost' ) : __( 'These characters are no longer in this fal account.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-f-pages' },
				other,
				all && page > 1 && el( Button, { variant: 'secondary', onClick: () => setPage( page - 1 ) }, __( 'Previous', 'autonewshost' ) ),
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

	/* Who gets the pictures. An empty value is a new person. */
	function PersonSelect( { people, newsrooms, value, onChange } ) {
		return el( SelectControl, {
			label: __( 'Person', 'autonewshost' ),
			value,
			options: [ { value: '', label: __( 'New person', 'autonewshost' ) }, ...people.map( ( item ) => ( { value: String( item.id ), label: withRoom( newsrooms )( item ) } ) ) ],
			onChange,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	/* images: [ { value, label } ]; a person who is there already can keep the first picture. */
	function FirstPicture( { images, keep, value, onChange } ) {
		return el( SelectControl, {
			label: __( 'First picture', 'autonewshost' ),
			help: __( 'The first picture presents the show.', 'autonewshost' ),
			value,
			options: [ ...( keep ? [ { value: '', label: __( 'Stays as it is', 'autonewshost' ) } ] : [] ), ...images ],
			onChange,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	const newPerson = ( newsrooms, appearance ) => [
		{ name: 'newsroom_id', label: __( 'Newsroom', 'autonewshost' ), type: 'select', options: newsrooms.map( ( item ) => ( { value: item.id, label: item.name } ) ) },
		{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
		{ name: 'appearance', label: __( 'Appearance', 'autonewshost' ), type: 'textarea', help: appearance },
	];
	const showPerson = ( { member } ) => go( 'redaktion', 'team', member );

	/* What the choice means for the entries at fal, said before the click. */
	function Linking( { character, person, others, newsrooms } ) {
		let text = __( 'This character becomes the entry of the person at fal; no second one is made.', 'autonewshost' );
		if ( person && person.entry === character.id ) {
			/* translators: %s: name of a person. */
			text = sprintf( __( '%s is linked with this character already.', 'autonewshost' ), person.name );
		} else if ( person && person.entry ) {
			/* translators: %s: name of a person. */
			text = sprintf( __( '%s has another entry at fal. Choose below whether to switch.', 'autonewshost' ), person.name );
		} else if ( person ) {
			text += ' ' + __( 'You can link it without choosing pictures.', 'autonewshost' );
		}
		return el(
			Fragment,
			null,
			others.length > 0 && el(
				'p',
				{ className: 'anh-r-note' },
				/* translators: %s: names of people. */
				sprintf( __( 'This character is already linked with %s. If you link it here as well, all of them share one entry at fal, which shows what was saved last.', 'autonewshost' ), others.map( withRoom( newsrooms ) ).join( ', ' ) )
			),
			el( 'p', { className: 'anh-f-soft', role: 'status' }, text )
		);
	}

	function TakePerson( { character, people, shelf, person: wanted, newsroom, newsrooms } ) {
		const linked = ( id ) => character.members.find( ( item ) => String( item.id ) === id );
		const entries = people.filter( ( item ) => item.entry === character.id );
		const known = character.members[ 0 ] || entries[ 0 ];
		const start = wanted || ( known ? String( known.id ) : '' );
		const open = ( id ) => {
			if ( ! linked( id ) && entries.some( ( item ) => String( item.id ) === id ) ) {
				return []; // The character was made from this person: the pictures are here.
			}
			return ( linked( id ) ? linked( id ).changes.new : character.images ).slice( 0, MOST );
		};
		const [ target, setTarget ] = useState( start );
		const [ chosen, setChosen ] = useState( () => open( start ) );
		const [ first, setFirst ] = useState( () => ( start ? '' : open( '' )[ 0 ] || '' ) );
		const person = people.find( ( item ) => String( item.id ) === target );

		function choose( value ) {
			setTarget( value );
			setChosen( open( value ) );
			setFirst( value ? '' : open( '' )[ 0 ] || '' );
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
		const describe = ! person || person.presenter;
		const differs = Boolean( shelf && person && person.entry && person.entry !== character.id );
		const links = shelf && person && person.entry !== character.id && ! differs;

		const fields = person
			? [
				...( person.name !== character.name ? [ { name: 'take_name', type: 'checkbox', /* translators: %s: name of a character. */ label: sprintf( __( 'Change the name to “%s”', 'autonewshost' ), character.name ) } ] : [] ),
				...( describe && character.description && person.appearance !== character.description ? [ { name: 'take_description', type: 'checkbox', label: __( 'Replace the appearance with the description from fal', 'autonewshost' ), help: character.description } ] : [] ),
				...( differs ? [ {
					name: 'entry',
					type: 'select',
					label: __( 'Entry at fal', 'autonewshost' ),
					required: true,
					options: [
						{ value: '', label: __( 'Please choose', 'autonewshost' ) },
						{ value: 'switch', label: __( 'Switch to this character', 'autonewshost' ) },
						{ value: 'keep', label: __( 'Keep the entry so far and only take over pictures', 'autonewshost' ) },
					],
					help: __( 'The entry so far stays at fal unchanged in both cases.', 'autonewshost' ),
				} ] : [] ),
				consent,
			]
			: [ ...newPerson( newsrooms, __( 'Taken from the description at fal. You can change it.', 'autonewshost' ) ), consent ];

		async function save( values ) {
			const data = { member: Number( target ), images: chosen, first, confirmed: values.confirmed };
			if ( differs ) {
				data.entry = values.entry;
			}
			if ( ! person ) {
				Object.assign( data, { newsroom_id: Number( values.newsroom_id ), name: values.name, appearance: values.appearance } );
			}
			if ( values.take_name ) {
				data.name = character.name;
			}
			if ( values.take_description ) {
				data.appearance = character.description;
			}
			showPerson( await post( '/figuren/' + encodeURIComponent( character.id ), data ) );
		}

		return el(
			Part,
			{ title: __( 'Take over into the team', 'autonewshost' ), wide: true },
			el( PersonSelect, { people, newsrooms, value: target, onChange: choose } ),
			shelf && el( Linking, { character, person, others: entries.filter( ( item ) => item !== person ), newsrooms } ),
			person && el( 'p', { className: 'anh-f-soft' }, __( 'Pictures are added to those the person has. Name and appearance only change if you tick them.', 'autonewshost' ) ),
			el(
				'fieldset',
				null,
				/* translators: %d: highest number of pictures. */
				el( 'legend', null, sprintf( __( 'Pictures, at most %d at once', 'autonewshost' ), MOST ) ),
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
			chosen.length > 0 && el( FirstPicture, { images: chosen.map( ( url ) => ( { value: url, label: label( url ) } ) ), keep: Boolean( person ), value: first, onChange: setFirst } ),
			el( Form, {
				key: target,
				fields,
				values: { newsroom_id: newsroom || ( newsrooms[ 0 ] || {} ).id, name: character.name, appearance: character.description, entry: '', confirmed: false },
				onSave: save,
				submit: links && ! chosen.length ? __( 'Link', 'autonewshost' ) : __( 'Take over', 'autonewshost' ),
			} )
		);
	}

	function Character( { id, base, person, start, newsroom, newsrooms } ) {
		const [ loaded, reload ] = useLibrary( '/figuren/' + encodeURIComponent( id ) );
		const back = { href: link( ...base ), label: __( 'All characters', 'autonewshost' ) };
		const character = loaded.data;
		if ( ! character ) {
			return el( Fragment, null, el( Header, { title: __( 'Character', 'autonewshost' ), back } ), loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading ) );
		}
		return el(
			Fragment,
			null,
			el( Header, { title: character.name, intro: character.description, back }, el( Reload, { onClick: reload, busy: loaded.loading }, __( 'Load again', 'autonewshost' ) ) ),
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
				shelf: start.data.shelf,
				person,
				newsroom: roomOf( { start, person, newsroom, newsrooms } ).id,
				newsrooms,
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

	/* Pictures of a collection for a person; `pictures` are chosen ones: [ { id, cursor, title, url } ]. */
	function TakePictures( { collection, pictures, people, person: wanted, newsroom, newsrooms } ) {
		const [ target, setTarget ] = useState( wanted );
		const [ first, setFirst ] = useState( '' );
		const person = people.find( ( item ) => String( item.id ) === target );
		// Numbered as they are shown above, because titles can be missing or the same.
		/* translators: %d: number of a picture. */
		const label = ( { title }, index ) => sprintf( __( 'Picture %d', 'autonewshost' ), index + 1 ) + ( title ? ': ' + title : '' );
		// A new person always has a first picture.
		const presents = pictures.some( ( item ) => item.id === first ) ? first : person ? '' : pictures[ 0 ].id;
		return el(
			Fragment,
			null,
			el( PersonSelect, { people, newsrooms, value: target, onChange: setTarget } ),
			person && el( 'p', { className: 'anh-f-soft' }, __( 'The pictures are added to those the person has. Name, voice and everything else stay as they are.', 'autonewshost' ) ),
			el( FirstPicture, { images: pictures.map( ( item, index ) => ( { value: item.id, label: label( item, index ) } ) ), keep: Boolean( person ), value: presents, onChange: setFirst } ),
			el( Form, {
				key: target ? 'known' : 'new',
				fields: [ ...( person ? [] : newPerson( newsrooms, __( 'May stay empty. Do not describe a real person.', 'autonewshost' ) ) ), consent ],
				values: { newsroom_id: newsroom || ( newsrooms[ 0 ] || {} ).id, name: '', appearance: '', confirmed: false },
				submit: __( 'Take over', 'autonewshost' ),
				onSave: async ( { newsroom_id: room, name, appearance, confirmed } ) => showPerson( await post( '/sammlungen/' + encodeURIComponent( collection.id ), {
					member: Number( target ),
					pictures: pictures.map( ( { id, cursor } ) => ( { id, cursor } ) ),
					first: presents,
					confirmed,
					...( person ? {} : { newsroom_id: Number( room ), name, appearance } ),
				} ) ),
			} )
		);
	}

	/* What happens with the chosen pictures. Whoever came from a person or a studio is not asked for whom. */
	function TakeChosen( { collection, chosen, start, person, studio, slot, newsroom, newsrooms } ) {
		const [ use, setUse ] = useState( studio ? 'studio' : 'person' );
		const uses = { person: __( 'For a person', 'autonewshost' ), studio: __( 'For a studio', 'autonewshost' ) };
		let content;
		if ( use === 'person' ) {
			content = el( TakePictures, { collection, pictures: chosen, people: start.data.people, person, newsroom, newsrooms } );
		} else if ( chosen.length > 1 ) {
			content = el( 'p', { className: 'anh-r-note' }, __( 'A studio takes one picture at a time. Choose only one.', 'autonewshost' ) );
		} else {
			content = el( TakeStudio, { studios: start.data.studios, studio, slot, picture: { collection: collection.id, cursor: chosen[ 0 ].cursor, picture: chosen[ 0 ].id }, onDone: ( id ) => go( 'sendungen', 'studios', id ) } );
		}
		return el(
			Part,
			/* translators: %d: number of pictures. */
			{ title: sprintf( _n( 'Take over %d picture', 'Take over %d pictures', chosen.length, 'autonewshost' ), chosen.length ) },
			el( 'ul', { className: 'anh-f-chosen' }, chosen.map( ( item ) => el( 'li', { key: item.id }, el( Picture, { url: item.url, alt: item.title } ) ) ) ),
			! person && ! studio && el(
				'div',
				{ className: 'anh-f-pages', role: 'group', 'aria-label': __( 'Use for', 'autonewshost' ) },
				Object.keys( uses ).map( ( key ) => el( Button, { key, variant: key === use ? 'primary' : 'secondary', 'aria-pressed': key === use, onClick: () => setUse( key ) }, uses[ key ] ) )
			),
			content
		);
	}

	function Collection( { collection, onBack, back = __( 'All collections', 'autonewshost' ), ...rest } ) {
		// Cursors of the pages so far; the last one is shown.
		const [ cursors, setCursors ] = useState( [ '' ] );
		// Stays while turning pages. Each picture remembers its page, where the server looks for it.
		const [ chosen, setChosen ] = useState( [] );
		const cursor = cursors[ cursors.length - 1 ];
		const [ list, reload ] = useLibrary( '/sammlungen/' + encodeURIComponent( collection.id ), { cursor } );
		const single = Boolean( rest.studio );
		const isChosen = ( id ) => chosen.some( ( item ) => item.id === id );
		const full = ! single && chosen.length >= MOST;
		const toggle = ( picture ) => {
			if ( isChosen( picture.id ) ) {
				setChosen( chosen.filter( ( item ) => item.id !== picture.id ) );
			} else if ( ! full ) {
				setChosen( single ? [ picture ] : [ ...chosen, picture ] );
			}
		};
		const toolbar = el( 'div', { className: 'anh-f-pages' }, el( Button, { variant: 'secondary', onClick: onBack }, back ), el( Reload, { onClick: reload, busy: list.loading }, __( 'Load again', 'autonewshost' ) ) );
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
									{ type: 'button', className: 'anh-f-tile', 'aria-pressed': isChosen( item.id ), 'aria-disabled': full && ! isChosen( item.id ), onClick: () => toggle( { id: item.id, cursor, title: item.title, url: item.url } ) },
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
					cursors.length > 1 && el( Button, { variant: 'secondary', onClick: () => setCursors( cursors.slice( 0, -1 ) ) }, __( 'Previous', 'autonewshost' ) ),
					list.data.cursor && el( Button, { variant: 'secondary', onClick: () => setCursors( [ ...cursors, list.data.cursor ] ) }, __( 'Next', 'autonewshost' ) )
				)
			);
		}
		return el(
			Fragment,
			null,
			el( 'h2', null, collection.name ),
			toolbar,
			el( 'p', { className: 'anh-r-sub', role: 'status' }, single ? __( 'Choose one picture.', 'autonewshost' ) : sprintf( /* translators: %d: highest number of pictures. */ __( 'Choose one or more pictures, at most %d at once.', 'autonewshost' ), MOST ) ),
			content,
			chosen.length > 0 && el( TakeChosen, { ...rest, collection, chosen } )
		);
	}

	/* Starts with the collection of the newsroom, if there is one. */
	function Collections( props ) {
		const { shelf } = props.start.data;
		const room = roomOf( props );
		const [ all, setAll ] = useState( ! shelf );
		// Not from a cache of the page: the collection may have been deleted at fal.
		const own = useData( all ? '' : REST + '/redaktionen/' + room.id + '/sammlung' );
		const showAll = () => setAll( true );
		if ( all ) {
			/* translators: %s: name of a newsroom. */
			return el( AllCollections, { ...props, before: shelf && el( Button, { variant: 'secondary', onClick: () => setAll( false ) }, sprintf( __( 'Only the collection of “%s”', 'autonewshost' ), room.name ) ) } );
		}
		if ( ! own.data ) {
			return own.error ? el( Fragment, null, el( Failure, { error: own.error, retry: own.reload } ), el( 'div', { className: 'anh-f-pages' }, el( Button, { variant: 'secondary', onClick: showAll }, __( 'Show all', 'autonewshost' ) ) ) ) : el( Loading );
		}
		if ( own.data.collection ) {
			return el( Collection, { ...props, collection: own.data.collection, onBack: showAll, back: __( 'Show all', 'autonewshost' ) } );
		}
		const note = own.data.gone
			/* translators: %s: name of a newsroom. */
			? __( 'The collection of “%s” is no longer at fal. You can assign another one in the profile of the newsroom. These are all collections of the account.', 'autonewshost' )
			/* translators: %s: name of a newsroom. */
			: __( '“%s” has no collection at fal yet. These are all collections of the account.', 'autonewshost' );
		return el( Fragment, null, el( 'p', { className: 'anh-r-note' }, sprintf( note, room.name ) ), el( AllCollections, { ...props, fresh: own.data.gone } ) );
	}

	function AllCollections( { before, fresh, ...props } ) {
		const [ page, setPage ] = useState( 1 );
		const [ open, setOpen ] = useState( null );
		const [ list, reload ] = useLibrary( open ? '' : '/sammlungen', { page }, fresh );
		if ( open ) {
			return el( Collection, { ...props, collection: open, onBack: () => setOpen( null ) } );
		}
		const hint = el( 'p', { className: 'anh-r-sub' }, __( 'Only pictures in a collection can be found here. Put a picture into a collection at fal first, then load again.', 'autonewshost' ) );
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
				before,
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
			el( Working, { running: isWorking( job.state ), error: bad }, states[ job.state ], job.error && ' ' + job.error ),
			job.image && el( 'img', { className: 'anh-f-result', src: job.image.url, alt: job.prompt } ),
			el( 'p', { className: 'anh-f-soft' }, job.model + ', ' + dollars( job.usd ) + ( job.via ? ', ' + ( job.via === 'mcp' ? 'MCP' : 'queue.fal.run' ) : '' ) ),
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
		// Whoever comes from a person or a studio chooses for them and goes back there.
		const person = first === 'person' && second ? second : '';
		const studio = first === 'studio' && second ? second : '';
		if ( person && ! start.data.people.some( ( item ) => String( item.id ) === person ) ) {
			return el( Failure, { error: { message: __( 'This staff member does not exist.', 'autonewshost' ) } } );
		}
		const base = person ? [ AREA, 'person', person ] : [ AREA ];
		const [ tab = '', id ] = person ? path.slice( 2 ) : path;
		const props = { base, person, start, newsroom, newsrooms };
		if ( tab === 'figuren' && id ) {
			return page( el( Character, { ...props, key: id, id } ) );
		}
		const tabs = [
			[ '', __( 'Characters', 'autonewshost' ) ],
			[ 'sammlungen', __( 'Collections', 'autonewshost' ) ],
			...( person ? [] : [ [ 'neu', __( 'Make a picture', 'autonewshost' ) ] ] ),
		];
		const current = studio || tab === 'studio' ? 'sammlungen' : tabs.some( ( [ key ] ) => key === tab ) ? tab : '';
		const contents = {
			'': () => el( Characters, props ),
			sammlungen: () => el( Collections, { ...props, studio, slot: third } ),
			neu: () => el( NewPicture, { start } ),
		};
		let title = __( 'Pictures from fal', 'autonewshost' );
		let back;
		if ( person ) {
			const { name } = start.data.people.find( ( item ) => String( item.id ) === person );
			/* translators: %s: name of a person or studio. */
			title = sprintf( __( 'Choose from fal: %s', 'autonewshost' ), name );
			back = { href: link( 'redaktion', 'team', person ), label: __( 'Back to the person', 'autonewshost' ) };
		} else if ( studio ) {
			const { title: name = '' } = start.data.studios.find( ( item ) => String( item.id ) === studio ) || {};
			/* translators: %s: name of a person or studio. */
			title = sprintf( __( 'Choose from fal: %s', 'autonewshost' ), name );
			back = { href: link( 'sendungen', 'studios', studio ), label: __( 'Back to the studio', 'autonewshost' ) };
		}
		return page(
			! back && el( api.NewsroomTabs, { current: AREA } ),
			el( Header, { title, back } ),
			! studio && el( 'nav', { className: 'anh-f-tabs', 'aria-label': __( 'Pictures from fal', 'autonewshost' ) }, tabs.map( ( [ key, label ] ) => el( 'a', { key, href: link( ...base, ...( key ? [ key ] : [] ) ), 'aria-current': key === current ? 'page' : undefined }, label ) ) ),
			contents[ current ]()
		);
	} );
}( window.wp, window.anhRedaktion ) );
