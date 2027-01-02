/*
 * Area "Newsroom" of the newsroom workspace, with three tabs:
 *
 *   #/redaktion/quellen   sources of the chosen newsroom; /neu adds some, /<id> is one source
 *   #/redaktion/team      virtual staff and people; /neu adds a member, /<id> is one member
 *   #/redaktion/profil    name, sections, language, tone and orientation; #/redaktion/neu creates a newsroom
 *
 * Its styles are in bereich-redaktion.css, because redaktion.css belongs to all areas.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, RangeControl, SelectControl, TextControl, TextareaControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { ARTICLE_TEXT, can, Failure, Form, go, Header, link, List, Loading, notify, TelegramTest, useData } = api;

	const BASE = '/autonewshost/v1/redaktion';
	const SOURCES = BASE + '/quellen';
	const STAFF = BASE + '/mitarbeiter';
	const PRESENTER = 'presenter';
	const MAX_FILE = 5000000;
	const LANGUAGE = document.documentElement.lang || 'en';

	const style = document.createElement( 'link' );
	style.rel = 'stylesheet';
	style.href = document.currentScript.src.replace( 'redaktion.js', 'bereich-redaktion.css' );
	document.head.append( style );

	/* Helpers */

	const post = ( path, data, method = 'POST' ) => wp.apiFetch( { path, method, data } );
	const query = ( path, values ) => path + '?' + new URLSearchParams( Object.entries( values ).filter( ( [ , value ] ) => value !== '' && value !== 0 ) );
	const options = ( labels ) => Object.entries( labels ).map( ( [ value, label ] ) => ( { value, label } ) );
	/* In the time zone of the website, as everywhere else in the workspace. */
	const time = ( seconds ) => wp.date.dateI18n( wp.date.getSettings().formats.datetime, seconds * 1000 );

	/* 'AT' is "Austria", 'de' is "German"; a code nobody knows stays as it is. */
	function named( type, code ) {
		try {
			return new Intl.DisplayNames( [ LANGUAGE ], { type } ).of( code ) || code;
		} catch ( error ) {
			return code;
		}
	}
	const country = ( code ) => named( 'region', code );
	const language = ( code ) => named( 'language', code );
	const byLabel = ( a, b ) => a.label.localeCompare( b.label, LANGUAGE );

	/* Runs one change at a time: { busy, error, run( callback ) }; run gives true if it worked. */
	function useAction() {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const running = useRef( false );
		async function run( callback ) {
			if ( running.current ) {
				return false;
			}
			running.current = true;
			setBusy( true );
			setError( null );
			let done = true;
			try {
				await callback();
			} catch ( failure ) {
				setError( failure );
				done = false;
			}
			running.current = false;
			setBusy( false );
			return done;
		}
		return { busy, error, run };
	}

	/*
	 * Like api.Form, but the values belong to the caller, because the writing help changes them too.
	 * `after` of a field is shown below it.
	 */
	function OpenForm( { fields, values, onChange, onSave } ) {
		const action = useAction();
		const save = async ( event ) => {
			event.preventDefault();
			if ( await action.run( onSave ) ) {
				notify( __( 'Saved.', 'autonewshost' ) );
			}
		};
		return el(
			'form',
			{ className: 'anh-r-form', onSubmit: save },
			action.error && el( Failure, { error: action.error } ),
			fields.map( ( { name, label, help, type, rows, required, options: choices, after } ) => {
				const props = { label, help, required, className: 'anh-r-field', value: values[ name ] ?? '', onChange: ( value ) => onChange( { [ name ]: value } ), __nextHasNoMarginBottom: true };
				let input;
				if ( type === 'textarea' ) {
					input = el( wp.components.TextareaControl, { ...props, rows: rows || 4 } );
				} else if ( type === 'select' ) {
					input = el( SelectControl, { ...props, options: choices, __next40pxDefaultSize: true } );
				} else {
					input = el( TextControl, { ...props, __next40pxDefaultSize: true } );
				}
				return el( Fragment, { key: name }, input, after );
			} ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', type: 'submit', isBusy: action.busy, 'aria-disabled': action.busy }, __( 'Save', 'autonewshost' ) ) )
		);
	}

	/* What is loaded, or how far that is. */
	function Loaded( { from, children } ) {
		const missing = [].concat( from ).find( ( data ) => ! data.data );
		if ( ! missing ) {
			return children();
		}
		return missing.error ? el( Failure, { error: missing.error, retry: missing.reload } ) : el( Loading );
	}

	function Section( { title, intro, children } ) {
		return el( 'section', { className: 'anh-red-section' }, el( 'h2', null, title ), intro && el( 'p', { className: 'anh-r-sub' }, intro ), children );
	}

	function More( { title, children } ) {
		return el( 'details', { className: 'anh-red-more' }, el( 'summary', null, title ), el( 'div', null, children ) );
	}

	/* Several checkboxes: value is the list of the ticked ones. */
	function Checks( { legend, help, choices, value, onChange } ) {
		return el(
			'fieldset',
			{ className: 'anh-red-checks' },
			el( 'legend', null, legend ),
			help && el( 'p', null, help ),
			el(
				'div',
				null,
				choices.map( ( choice ) =>
					el( CheckboxControl, {
						key: choice.value,
						label: choice.label,
						checked: value.includes( choice.value ),
						onChange: ( on ) => onChange( on ? [ ...value, choice.value ] : value.filter( ( entry ) => entry !== choice.value ) ),
						__nextHasNoMarginBottom: true,
					} )
				)
			)
		);
	}

	/* A button that asks once more. */
	function Confirm( { label, question, busy, onConfirm } ) {
		const [ asking, setAsking ] = useState( false );
		if ( ! asking ) {
			return el( Button, { variant: 'secondary', isDestructive: true, onClick: () => setAsking( true ) }, label );
		}
		return el(
			'div',
			{ className: 'anh-red-confirm', role: 'group', 'aria-label': label },
			el( 'p', null, question ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', isDestructive: true, isBusy: busy, autoFocus: true, onClick: onConfirm }, label ),
				el( Button, { variant: 'secondary', onClick: () => setAsking( false ) }, __( 'Cancel', 'autonewshost' ) )
			)
		);
	}

	/* Values that cannot be changed: [ [ label, value ] ], empty ones are left out. */
	function Facts( { rows } ) {
		return el(
			'dl',
			{ className: 'anh-red-facts' },
			rows.filter( ( [ , value ] ) => value ).map( ( [ label, value ] ) => el( 'div', { key: label }, el( 'dt', null, label ), el( 'dd', null, value ) ) )
		);
	}

	function Badge( { kind, children } ) {
		return el( 'span', { className: 'anh-red-badge is-' + kind }, children );
	}

	/* Pictures from fal and the channels are areas of their own; without them there is no link. */
	const hasArea = ( key ) => window.anhRedaktionSettings.areas.some( ( area ) => area.key === key );
	const HAS_FAL = hasArea( 'fal' );
	const HAS_CHANNELS = hasArea( 'kanaele' );
	const HAS_ANCHOR = hasArea( 'anchor' );
	const HAS_START = hasArea( 'startbilder' );

	function Tabs( { current } ) {
		const tabs = [
			[ 'quellen', __( 'Sources', 'autonewshost' ) ],
			[ 'team', __( 'Team', 'autonewshost' ) ],
			// An area of its own, next to the team because its pictures are for people and studios.
			...( HAS_FAL ? [ [ 'fal', __( 'Pictures from fal', 'autonewshost' ), link( 'fal' ) ] ] : [] ),
			[ 'profil', __( 'Profile', 'autonewshost' ) ],
		];
		return el(
			'nav',
			{ className: 'anh-red-tabs', 'aria-label': __( 'Newsroom', 'autonewshost' ) },
			tabs.map( ( [ key, label, href = link( 'redaktion', key ) ] ) => el( 'a', { key, href, 'aria-current': key === current ? 'page' : undefined }, label ) )
		);
	}

	// The area "Pictures from fal" shows the same tabs.
	api.NewsroomTabs = Tabs;

	/* Sources */

	const STATES = {
		ok: __( 'OK', 'autonewshost' ),
		new: __( 'Not fetched yet', 'autonewshost' ),
		warning: __( 'Last fetch failed', 'autonewshost' ),
		error: __( 'Error', 'autonewshost' ),
		stale: __( 'Not fetched for a day', 'autonewshost' ),
		inactive: __( 'Inactive', 'autonewshost' ),
	};
	const NO_FILTER = { search: '', country: '', genre: '', language: '', section: '', state: '' };

	/* The filters stay while a source is open; every newsroom has its own. */
	const lists = {};

	/* The other active newsrooms that can take sources. */
	const targets = ( rooms, newsroom ) => rooms.filter( ( room ) => room.active && room.can.edit && room.id !== newsroom );
	const roomOptions = ( rooms ) => rooms.map( ( room ) => ( { value: room.id, label: room.name } ) );

	function Filters( { values, choices, onChange } ) {
		const [ search, setSearch ] = useState( values.search );
		useEffect( () => {
			if ( search === values.search ) {
				return undefined;
			}
			const timer = setTimeout( () => onChange( { search } ), 400 );
			return () => clearTimeout( timer );
		}, [ search ] );
		const select = ( name, label, all, list ) =>
			el( SelectControl, {
				label,
				value: values[ name ],
				options: [ { value: '', label: all }, ...list ],
				onChange: ( value ) => onChange( { [ name ]: value } ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} );
		const every = __( 'All', 'autonewshost' );
		const genres = options( choices.genre ).filter( ( option ) => option.value );
		return el(
			'div',
			{ className: 'anh-r-form anh-red-filters', role: 'search' },
			el( TextControl, { label: __( 'Search', 'autonewshost' ), type: 'search', value: search, onChange: setSearch, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			select( 'country', __( 'Country', 'autonewshost' ), every, choices.countries.map( ( value ) => ( { value, label: country( value ) } ) ).sort( byLabel ) ),
			select( 'genre', __( 'Type', 'autonewshost' ), every, genres ),
			select( 'language', __( 'Language', 'autonewshost' ), every, choices.languages.map( ( value ) => ( { value, label: language( value ) } ) ).sort( byLabel ) ),
			select( 'section', __( 'Section', 'autonewshost' ), every, choices.sections.map( ( value ) => ( { value, label: value } ) ) ),
			select( 'state', __( 'State', 'autonewshost' ), every, options( choices.state ) )
		);
	}

	/* Moves the ticked sources, or all that match the filters. */
	function Move( { rooms, chosen, total, filter, onMoved } ) {
		const [ to, setTo ] = useState( rooms[ 0 ].id );
		const action = useAction();
		const move = ( what ) =>
			action.run( async () => {
				const result = await post( SOURCES + '/verschieben', { newsroom_id: to, ...what } );
				/* translators: %d: number of sources. */
				notify( sprintf( _n( '%d source moved.', '%d sources moved.', result.moved, 'autonewshost' ), result.moved ) );
				if ( result.denied ) {
					/* translators: %d: number of sources. */
					notify( sprintf( _n( '%d source stays, because you do not manage its newsroom.', '%d sources stay, because you do not manage their newsroom.', result.denied, 'autonewshost' ), result.denied ), 'warning' );
				}
				onMoved();
			} );
		const name = rooms.find( ( room ) => room.id === to ).name;
		return el(
			More,
			{ title: __( 'Move to another newsroom', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			el(
				'div',
				{ className: 'anh-r-form' },
				el( SelectControl, {
					label: __( 'New newsroom', 'autonewshost' ),
					value: to,
					options: roomOptions( rooms ),
					onChange: ( id ) => setTo( Number( id ) ),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el( 'p', { className: 'anh-r-sub' }, __( 'Tick sources in the list, or move all that match the filters.', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{ variant: 'primary', disabled: ! chosen.length, isBusy: action.busy, onClick: () => move( { ids: chosen } ) },
						/* translators: %d: number of sources. */
						sprintf( __( 'Move ticked (%d)', 'autonewshost' ), chosen.length )
					),
					total > 0 &&
						el( Confirm, {
							/* translators: %d: number of sources. */
							label: sprintf( __( 'Move all matching (%d)', 'autonewshost' ), total ),
							/* translators: 1: number of sources, 2: newsroom. */
							question: sprintf( _n( 'Move %1$d source to "%2$s"?', 'Move %1$d sources to "%2$s"?', total, 'autonewshost' ), total, name ),
							busy: action.busy,
							onConfirm: () => move( { filter } ),
						} )
				)
			)
		);
	}

	/* Downloads the sources that match the filters, as a file the import reads. */
	function Export( { total, filter } ) {
		const action = useAction();
		const [ cleaned, setCleaned ] = useState( 0 );
		const save = ( format ) =>
			action.run( async () => {
				setCleaned( 0 );
				const file = await wp.apiFetch( { path: query( SOURCES + '/export', { ...filter, format } ) } );
				const address = URL.createObjectURL( new Blob( [ file.content ], { type: file.type } ) );
				const anchor = document.createElement( 'a' );
				anchor.href = address;
				anchor.download = file.name;
				document.body.append( anchor );
				anchor.click();
				anchor.remove();
				// Some browsers still read the address after the click.
				setTimeout( () => URL.revokeObjectURL( address ), 60000 );
				setCleaned( file.cleaned );
			} );
		return el(
			More,
			{ title: __( 'Export sources', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			el(
				'p',
				{ className: 'anh-r-sub' },
				/* translators: %d: number of sources. */
				sprintf( _n( 'The file contains the %d source that matches the filters, with its settings. Passwords and keys in addresses are left out.', 'The file contains the %d sources that match the filters, with their settings. Passwords and keys in addresses are left out.', total, 'autonewshost' ), total )
			),
			cleaned > 0 &&
				el(
					'p',
					{ className: 'anh-r-note', role: 'status' },
					/* translators: %d: number of sources. */
					sprintf( _n( '%d address contained a password or key. Add it again after an import.', '%d addresses contained a password or key. Add them again after an import.', cleaned, 'autonewshost' ), cleaned )
				),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => save( 'json' ) }, __( 'JSON, for autonewshost', 'autonewshost' ) ),
				el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => save( 'opml' ) }, __( 'OPML, for feed readers', 'autonewshost' ) )
			)
		);
	}

	function Sources( { newsroom, rooms, reloadRooms } ) {
		const [ view, setView ] = useState( lists[ newsroom ] || { filter: NO_FILTER, page: 1 } );
		const [ chosen, setChosen ] = useState( [] );
		const choices = useData( query( SOURCES + '/auswahl', { newsroom } ) );
		const filter = { newsroom, ...view.filter };
		const sources = useData( query( SOURCES, { ...filter, page: view.page } ) );
		const others = targets( rooms, newsroom );
		const edit = rooms.some( ( room ) => room.id === newsroom && room.can.edit );
		const filtered = Object.values( view.filter ).some( Boolean );

		function show( next ) {
			lists[ newsroom ] = next;
			setView( next );
			setChosen( [] );
		}

		// The last source of the last page has gone.
		useEffect( () => {
			if ( sources.data && ! sources.data.length && view.page > 1 ) {
				show( { ...view, page: Math.max( 1, sources.pages ) } );
			}
		}, [ sources.data ] );

		const columns = [
			{
				key: 'title',
				label: __( 'Source', 'autonewshost' ),
			},
			{ key: 'country', label: __( 'Country', 'autonewshost' ), render: ( row ) => ( row.country ? country( row.country ) : '–' ) },
			{ key: 'genre', label: __( 'Type', 'autonewshost' ), render: ( row ) => choices.data.genre[ row.genre ] || '–' },
			{ key: 'language', label: __( 'Language', 'autonewshost' ), render: ( row ) => ( row.language ? language( row.language ) : '–' ) },
			{ key: 'state', label: __( 'State', 'autonewshost' ), render: ( row ) => el( Badge, { kind: row.state }, STATES[ row.state ] || row.state ) },
		];
		if ( edit && others.length ) {
			columns.push( {
				key: 'tick',
				label: __( 'Tick', 'autonewshost' ),
				render: ( row ) =>
					el(
						'label',
						{ className: 'anh-red-tick' },
						el( 'input', {
							type: 'checkbox',
							/* translators: %s: name of a source. */
							'aria-label': sprintf( __( 'Tick "%s"', 'autonewshost' ), row.title ),
							checked: chosen.includes( row.id ),
							onChange: () => setChosen( chosen.includes( row.id ) ? chosen.filter( ( id ) => id !== row.id ) : [ ...chosen, row.id ] ),
						} )
					),
			} );
		}

		return el(
			Fragment,
			null,
			el(
				Header,
				{ title: __( 'Sources', 'autonewshost' ), intro: __( 'Feeds and pages of this newsroom. Each address belongs to one newsroom only.', 'autonewshost' ) },
				edit && el( Button, { variant: 'primary', href: link( 'redaktion', 'quellen', 'neu' ) }, __( 'Add sources', 'autonewshost' ) )
			),
			el( Loaded, { from: choices }, () => el( Filters, { values: view.filter, choices: choices.data, onChange: ( change ) => show( { filter: { ...view.filter, ...change }, page: 1 } ) } ) ),
			choices.data &&
				el( Loaded, { from: sources }, () =>
					el(
						Fragment,
						null,
						el(
							'p',
							{ className: 'anh-r-sub', role: 'status' },
							/* translators: %d: number of sources. */
							sprintf( _n( '%d source', '%d sources', sources.total, 'autonewshost' ), sources.total )
						),
						el( List, {
							label: __( 'Sources', 'autonewshost' ),
							columns,
							rows: sources.data,
							href: ( row ) => link( 'redaktion', 'quellen', row.id ),
							empty: filtered ? __( 'No source matches the filters.', 'autonewshost' ) : __( 'This newsroom has no sources yet. Start with a source package.', 'autonewshost' ),
							page: view.page,
							pages: sources.pages,
							onPage: ( page ) => show( { ...view, page } ),
						} ),
						edit &&
							others.length > 0 &&
							sources.total > 0 &&
							el( Move, {
								rooms: others,
								chosen,
								total: sources.total,
								filter,
								onMoved() {
									setChosen( [] );
									sources.reload();
									choices.reload();
									reloadRooms();
								},
							} ),
						edit && sources.total > 0 && el( Export, { key: JSON.stringify( filter ), total: sources.total, filter } )
					)
				)
		);
	}

	/* What an import did, with the addresses it left out. */
	function Result( { result } ) {
		const skipped = ( title, addresses ) =>
			addresses &&
			addresses.length > 0 &&
			el(
				'details',
				null,
				el( 'summary', null, title + ' (' + addresses.length + ')' ),
				el( 'ul', null, addresses.map( ( address ) => el( 'li', { key: address }, address ) ) )
			);
		return el(
			'div',
			{ className: 'anh-red-result', role: 'status' },
			el(
				'p',
				null,
				/* translators: %d: number of sources. */
				sprintf( _n( '%d source added.', '%d sources added.', result.created, 'autonewshost' ), result.created ),
				/* translators: %d: number of sources. */
				result.updated > 0 && ' ' + sprintf( _n( '%d source updated.', '%d sources updated.', result.updated, 'autonewshost' ), result.updated ),
				/* translators: %d: number of sources. */
				result.inactive > 0 && ' ' + sprintf( _n( '%d of them is inactive.', '%d of them are inactive.', result.inactive, 'autonewshost' ), result.inactive )
			),
			result.sections &&
				result.sections.length > 0 &&
				el(
					'p',
					null,
					/* translators: %s: names of sections. */
					sprintf( __( 'The website does not have these sections of the sources: %s. If sections are ticked in the profile, tick these too, otherwise their stories do not go on air.', 'autonewshost' ), result.sections.join( ' · ' ) ),
					' ',
					el( 'a', { href: link( 'redaktion', 'profil' ) }, __( 'Open the profile', 'autonewshost' ) )
				),
			skipped( __( 'Already there', 'autonewshost' ), result.taken ),
			skipped( __( 'No feed found', 'autonewshost' ), result.failed ),
			el( 'a', { href: link( 'redaktion', 'quellen' ) }, __( 'Show sources', 'autonewshost' ) )
		);
	}

	function Packages( { newsroom } ) {
		const lists = useData( SOURCES + '/pakete' );
		const [ chosen, setChosen ] = useState( [] );
		const [ regions, setRegions ] = useState( [] );
		const [ fulltext, setFulltext ] = useState( true );
		const [ result, setResult ] = useState( null );
		const action = useAction();
		return el( Loaded, { from: lists }, () => {
			const picked = lists.data.filter( ( list ) => chosen.includes( list.id ) );
			const offered = {};
			picked.forEach( ( list ) => Object.entries( list.regions ).forEach( ( [ region, count ] ) => ( offered[ region ] = ( offered[ region ] || 0 ) + count ) ) );
			// A region of a package that was unticked again does not count.
			const wanted = regions.filter( ( region ) => offered[ region ] );
			const count = Object.entries( offered ).reduce( ( sum, [ region, number ] ) => ( ! wanted.length || wanted.includes( region ) ? sum + number : sum ), 0 );
			const notices = [ ...new Set( picked.map( ( list ) => list.notice ).filter( Boolean ) ) ];
			return el(
				Fragment,
				null,
				el(
					'div',
					{ className: 'anh-red-packages' },
					lists.data.map( ( list ) =>
						el( CheckboxControl, {
							key: list.id,
							label: list.label + ' (' + list.sources + ')',
							help: list.description,
							checked: chosen.includes( list.id ),
							onChange: ( on ) => setChosen( on ? [ ...chosen, list.id ] : chosen.filter( ( id ) => id !== list.id ) ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				picked.length > 0 &&
					el( Checks, {
						legend: __( 'Countries and regions', 'autonewshost' ),
						help: __( 'Without a choice you get all of them.', 'autonewshost' ),
						choices: Object.keys( offered ).sort( ( a, b ) => a.localeCompare( b, LANGUAGE ) ).map( ( region ) => ( { value: region, label: region + ' (' + offered[ region ] + ')' } ) ),
						value: wanted,
						onChange: setRegions,
					} ),
				el(
					'div',
					{ className: 'anh-red-packages' },
					el( CheckboxControl, {
						label: ARTICLE_TEXT.label,
						help: ARTICLE_TEXT.help,
						checked: fulltext,
						onChange: setFulltext,
						__nextHasNoMarginBottom: true,
					} )
				),
				notices.map( ( notice ) => el( 'p', { key: notice, className: 'anh-r-note' }, notice ) ),
				action.error && el( Failure, { error: action.error } ),
				result && el( Result, { result } ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{
							variant: 'primary',
							disabled: ! picked.length,
							isBusy: action.busy,
							onClick: () => action.run( async () => setResult( await post( SOURCES + '/pakete', { newsroom_id: newsroom, lists: chosen, regions: wanted, fulltext } ) ) ),
						},
						/* translators: %d: number of sources. */
						picked.length ? sprintf( _n( 'Add %d source', 'Add %d sources', count, 'autonewshost' ), count ) : __( 'Add sources', 'autonewshost' )
					)
				)
			);
		} );
	}

	function Addresses( { newsroom } ) {
		const [ result, setResult ] = useState( null );
		return el(
			Fragment,
			null,
			el( Form, {
				fields: [
					{
						name: 'urls',
						label: __( 'Addresses', 'autonewshost' ),
						type: 'textarea',
						required: true,
						help: __( 'Feeds or websites, one per line. For a website its feed is looked for.', 'autonewshost' ),
					},
					ARTICLE_TEXT,
				],
				values: { fulltext: true },
				submit: __( 'Add sources', 'autonewshost' ),
				onSave: async ( values ) => setResult( await post( SOURCES + '/import', { newsroom_id: newsroom, ...values } ) ),
			} ),
			result && el( Result, { result } )
		);
	}

	function File( { newsroom } ) {
		const [ file, setFile ] = useState( null );
		const [ overwrite, setOverwrite ] = useState( false );
		const [ fulltext, setFulltext ] = useState( true );
		const [ result, setResult ] = useState( null );
		const action = useAction();
		return el(
			'div',
			{ className: 'anh-r-form' },
			action.error && el( Failure, { error: action.error } ),
			el(
				'label',
				{ className: 'anh-red-file' },
				el( 'span', null, __( 'OPML or JSON file', 'autonewshost' ) ),
				el( 'input', { type: 'file', accept: '.opml,.xml,.json', onChange: ( event ) => setFile( event.target.files[ 0 ] || null ) } )
			),
			el( CheckboxControl, {
				label: ARTICLE_TEXT.label,
				help: ARTICLE_TEXT.help + ' ' + __( 'Only for new sources for which the file does not say it.', 'autonewshost' ),
				checked: fulltext,
				onChange: setFulltext,
				__nextHasNoMarginBottom: true,
			} ),
			el( CheckboxControl, {
				label: __( 'Overwrite the settings of sources this newsroom already has', 'autonewshost' ),
				checked: overwrite,
				onChange: setOverwrite,
				__nextHasNoMarginBottom: true,
			} ),
			result && el( Result, { result } ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el(
					Button,
					{
						variant: 'secondary',
						disabled: ! file,
						isBusy: action.busy,
						onClick: () =>
							action.run( async () => {
								if ( file.size > MAX_FILE ) {
									throw new Error( __( 'The file is too large.', 'autonewshost' ) );
								}
								setResult( await post( SOURCES + '/import', { newsroom_id: newsroom, file: await file.text(), fulltext, overwrite } ) );
							} ),
					},
					__( 'Import file', 'autonewshost' )
				)
			)
		);
	}

	const RULES_HELP = __( 'One rule per line: "pattern: /news/" (the address must contain it, * matches anything; for the news search these are allowed domains), "exclude: /tag/", "selector: main a" (tag, .class, #id, descendants) and "min_title: 30" (shortest headline in characters).', 'autonewshost' );

	/* A site without a feed: shows what would be found before the source is created. */
	function WithoutFeed( { newsroom, choices } ) {
		const [ config, setConfig ] = useState( { type: 'sitemap', address: '', query: '', rules: '' } );
		const [ found, setFound ] = useState( null );
		const [ fulltext, setFulltext ] = useState( true );
		const action = useAction();
		const types = options( choices.type ).filter( ( option ) => [ 'sitemap', 'page', 'search' ].includes( option.value ) );
		const change = ( name ) => ( value ) => {
			setConfig( { ...config, [ name ]: value } );
			setFound( null );
		};
		const search = config.type === 'search';
		const text = ( name, label, type ) => el( TextControl, { label, type, value: config[ name ], onChange: change( name ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
		return el(
			'form',
			{
				className: 'anh-r-form',
				onSubmit( event ) {
					event.preventDefault();
					action.run( async () => setFound( await post( SOURCES + '/vorschau', config ) ) );
				},
			},
			action.error && el( Failure, { error: action.error } ),
			el( SelectControl, { label: __( 'Source type', 'autonewshost' ), value: config.type, options: types, onChange: change( 'type' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			search ? text( 'query', __( 'Search terms', 'autonewshost' ), 'text' ) : text( 'address', __( 'Address', 'autonewshost' ), 'url' ),
			el( wp.components.TextareaControl, { label: __( 'Selection rules', 'autonewshost' ), help: RULES_HELP, rows: 3, value: config.rules, onChange: change( 'rules' ), __nextHasNoMarginBottom: true } ),
			// Sitemaps and pages load every article page anyway, see WebSource::article().
			search &&
				el( CheckboxControl, {
					label: __( 'Load the article text from the linked page when a search result has no text', 'autonewshost' ),
					help: ARTICLE_TEXT.help,
					checked: fulltext,
					onChange: setFulltext,
					__nextHasNoMarginBottom: true,
				} ),
			found && found.error && el( 'p', { className: 'anh-r-note is-error' }, found.error ),
			found &&
				found.items.length > 0 &&
				el(
					'div',
					{ className: 'anh-red-result' },
					el( 'p', null, __( 'These articles would be fetched:', 'autonewshost' ) ),
					el( 'ul', null, found.items.map( ( item ) => el( 'li', { key: item.url }, el( 'a', { href: /^https?:/.test( item.url ) ? item.url : undefined, target: '_blank', rel: 'noopener noreferrer' }, item.title || item.url ) ) ) )
				),
			found && ! found.error && ! found.items.length && el( 'p', { className: 'anh-r-note' }, __( 'Nothing was found.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'secondary', type: 'submit', isBusy: action.busy }, __( 'Preview', 'autonewshost' ) ),
				found &&
					found.items.length > 0 &&
					el(
						Button,
						{
							variant: 'primary',
							isBusy: action.busy,
							onClick: () =>
								action.run( async () => {
									const source = await post( SOURCES, {
										newsroom_id: newsroom,
										source_type: config.type,
										feed_url: search ? '' : config.address,
										search_query: search ? config.query : '',
										page_rules: config.rules,
										...( search ? { fulltext } : {} ),
									} );
									notify( __( 'Saved.', 'autonewshost' ) );
									go( 'redaktion', 'quellen', source.id );
								} ),
						},
						__( 'Create source', 'autonewshost' )
					)
			)
		);
	}

	function AddSources( { newsroom } ) {
		const choices = useData( SOURCES + '/auswahl' );
		return el(
			Fragment,
			null,
			el( Header, { title: __( 'Add sources', 'autonewshost' ), back: { href: link( 'redaktion', 'quellen' ), label: __( 'All sources', 'autonewshost' ) } } ),
			el( Loaded, { from: choices }, () =>
				el(
					Fragment,
					null,
					el( Section, { title: __( 'Source packages', 'autonewshost' ), intro: __( 'Checked lists that come with the plugin. Sources that exist already stay as they are.', 'autonewshost' ) }, el( Packages, { newsroom } ) ),
					el( Section, { title: __( 'Own feeds', 'autonewshost' ) }, el( Addresses, { newsroom } ) ),
					el( More, { title: __( 'Import a file', 'autonewshost' ) }, el( File, { newsroom } ) ),
					el( More, { title: __( 'Website without a feed', 'autonewshost' ) }, el( WithoutFeed, { newsroom, choices: choices.data } ) )
				)
			)
		);
	}

	const FILTER_HELP = __( 'One rule per line: "keyword: text", "section: name", "language: de" or "age: 7d" (h, d, w). A leading minus excludes: "-keyword: horoscope".', 'autonewshost' );

	/* The two forms of a source: what one often needs, and the rest. */
	function sourceFields( source, choices, rooms ) {
		const search = source.source_type === 'search';
		const web = [ 'sitemap', 'page', 'search' ].includes( source.source_type );
		const homes = rooms.filter( ( room ) => room.active && room.can.edit );
		const main = [
			{ name: 'title', label: __( 'Name', 'autonewshost' ), required: true },
			search ? { name: 'search_query', label: __( 'Search terms', 'autonewshost' ), required: true } : { name: 'feed_url', label: __( 'Address', 'autonewshost' ), type: 'url', required: true },
			homes.length > 1 && { name: 'newsroom_id', label: __( 'Newsroom', 'autonewshost' ), type: 'select', options: roomOptions( homes ) },
			{ name: 'country', label: __( 'Country', 'autonewshost' ), help: __( 'Code such as AT or DE.', 'autonewshost' ) },
			{ name: 'language', label: __( 'Language', 'autonewshost' ), help: __( 'Code such as de or en.', 'autonewshost' ) },
			{ name: 'genre', label: __( 'Type', 'autonewshost' ), type: 'select', options: options( choices.genre ) },
			{
				name: 'section',
				label: __( 'Fixed section', 'autonewshost' ),
				type: 'select',
				options: [ { value: '', label: __( '– automatic –', 'autonewshost' ) }, ...[ ...choices.sections, ...( source.section && ! choices.sections.includes( source.section ) ? [ source.section ] : [] ) ].map( ( value ) => ( { value, label: value } ) ) ],
			},
			{ name: 'active', label: __( 'Fetch this source', 'autonewshost' ), type: 'checkbox' },
		];
		const more = [
			{ name: 'source_type', label: __( 'Source type', 'autonewshost' ), type: 'select', options: options( choices.type ) },
			web && { name: 'page_rules', label: __( 'Selection rules', 'autonewshost' ), type: 'textarea', help: RULES_HELP },
			{ name: 'filter_rules', label: __( 'Filter rules', 'autonewshost' ), type: 'textarea', help: FILTER_HELP },
			{ name: 'fetch_interval', label: __( 'Fetch interval (minutes)', 'autonewshost' ), type: 'number', min: 1, max: 1440 },
			{ ...ARTICLE_TEXT, help: undefined },
			{ name: 'breaking_feed', label: __( 'Breaking feed: every new report from it counts as breaking news', 'autonewshost' ), type: 'checkbox' },
			{ name: 'role', label: __( 'Role', 'autonewshost' ), type: 'select', options: options( choices.role ) },
			source.source_type === 'cap' && { name: 'cap_severity', label: __( 'CAP alert level for breaking news', 'autonewshost' ), type: 'select', options: options( choices.cap_severity ) },
			{ name: 'image_rights', label: __( 'Image rights', 'autonewshost' ), type: 'select', options: options( choices.image_rights ), help: __( 'Only sources with approved image rights supply pictures for posts.', 'autonewshost' ) },
			{ name: 'display_limit', label: __( 'Front page limit', 'autonewshost' ), type: 'number', min: 0, max: 100, help: __( 'At most this many recent posts of this source on the front page. Empty uses the setting of the website, 0 means no limit.', 'autonewshost' ) },
			{ name: 'site_url', label: __( 'Website', 'autonewshost' ), type: 'url' },
			{ name: 'owner', label: __( 'Owner/publisher', 'autonewshost' ) },
			{ name: 'financing', label: __( 'Funding', 'autonewshost' ), type: 'select', options: options( choices.financing ) },
			{ name: 'press_council', label: __( 'Press council', 'autonewshost' ), type: 'select', options: options( choices.press_council ) },
			{ name: 'license_note', label: __( 'Terms of use', 'autonewshost' ) },
			choices.can.classify && { name: 'reliability', label: __( 'Classification', 'autonewshost' ), type: 'select', options: options( choices.reliability ), help: __( 'What a secured source confirms counts as proven in the check.', 'autonewshost' ) },
			choices.can.classify && { name: 'reliability_note', label: __( 'Reason for the classification', 'autonewshost' ) },
		];
		return [ main.filter( Boolean ), more.filter( Boolean ) ];
	}

	/* The label a field shows for its value. */
	function shown( field, source ) {
		const value = source[ field.name ];
		if ( field.type === 'checkbox' ) {
			return value ? __( 'Yes', 'autonewshost' ) : __( 'No', 'autonewshost' );
		}
		const option = ( field.options || [] ).find( ( entry ) => String( entry.value ) === String( value ) );
		return option ? option.label : value;
	}

	function Source( { id, rooms, reloadRooms } ) {
		const loaded = useData( SOURCES + '/' + id );
		const choices = useData( SOURCES + '/auswahl' );
		const [ changed, setChanged ] = useState( null );
		const action = useAction();
		const back = { href: link( 'redaktion', 'quellen' ), label: __( 'All sources', 'autonewshost' ) };
		return el( Loaded, { from: [ loaded, choices ] }, () => {
			const source = changed || loaded.data;
			const [ main, more ] = sourceFields( source, choices.data, rooms );
			// Only what this form shows is sent.
			const form = ( fields ) =>
				el( Form, {
					// The type decides which fields there are.
					key: fields[ 0 ].name + source.source_type,
					fields,
					values: Object.fromEntries( fields.map( ( field ) => [ field.name, source[ field.name ] ] ) ),
					onSave: async ( values ) => {
						setChanged( await post( SOURCES + '/' + id, values ) );
						reloadRooms();
					},
				} );
			return el(
				Fragment,
				null,
				el(
					Header,
					{ title: source.title, back },
					source.can.edit &&
						el(
							Button,
							{
								variant: 'secondary',
								isBusy: action.busy,
								onClick: () =>
									action.run( async () => {
										const result = await post( SOURCES + '/' + id + '/abrufen' );
										setChanged( result.source );
										if ( ! result.source.last_error ) {
											/* translators: %d: number of reports. */
											notify( sprintf( _n( '%d new report.', '%d new reports.', result.new, 'autonewshost' ), result.new ) );
										}
									} ),
							},
							__( 'Fetch now', 'autonewshost' )
						)
				),
				action.error && el( Failure, { error: action.error } ),
				el(
					'p',
					{ className: 'anh-red-state' },
					el( Badge, { kind: source.state }, STATES[ source.state ] || source.state ),
					source.last_fetch > 0 &&
						el(
							'span',
							null,
							/* translators: 1: time, 2: items in the feed, 3: new items. */
							sprintf( __( 'Last fetch %1$s: %2$d items, %3$d of them new.', 'autonewshost' ), time( source.last_fetch ), source.last_count, source.last_new )
						)
				),
				source.last_error && el( 'p', { className: 'anh-r-note is-error' }, source.last_error ),
				source.can.edit ? form( main ) : el( Facts, { rows: [ ...main, ...more ].map( ( field ) => [ field.label, shown( field, source ) ] ) } ),
				source.can.edit && el( More, { title: __( 'Advanced', 'autonewshost' ) }, form( more ) ),
				source.can.edit &&
					el( Confirm, {
						label: __( 'Move to trash', 'autonewshost' ),
						question: __( 'The source is not fetched any more. Its reports stay.', 'autonewshost' ),
						busy: action.busy,
						onConfirm: () =>
							action.run( async () => {
								await post( SOURCES + '/' + id, undefined, 'DELETE' );
								notify( __( 'The source is in the trash.', 'autonewshost' ) );
								go( 'redaktion', 'quellen' );
							} ),
					} )
			);
		} );
	}

	/* Team */

	/* 1 is Monday; 1 January 2024 was one. */
	const WEEKDAYS = [ 1, 2, 3, 4, 5, 6, 7 ].map( ( value ) => ( {
		value,
		label: new Intl.DateTimeFormat( LANGUAGE, { weekday: 'long', timeZone: 'UTC' } ).format( Date.UTC( 2024, 0, value ) ),
	} ) );

	function onAir( member ) {
		return member.weekdays.length ? member.weekdays.map( ( day ) => WEEKDAYS[ day - 1 ].label ).join( ', ' ) : __( 'Every day', 'autonewshost' );
	}

	function Portrait( { member } ) {
		const picture = member.pictures.find( ( entry ) => entry.url );
		return picture
			? el( 'img', { className: 'anh-red-portrait', src: picture.url, alt: '' } )
			: el( 'span', { className: 'anh-red-portrait', 'aria-hidden': true }, member.name.trim().charAt( 0 ).toUpperCase() );
	}

	function Card( { member } ) {
		const presenter = member.role === PRESENTER;
		return el(
			'li',
			{ className: 'anh-red-card' },
			el( Portrait, { member } ),
			el(
				'div',
				null,
				el( 'h3', null, el( 'a', { href: link( 'redaktion', 'team', member.id ) }, member.name ) ),
				el( 'p', null, member.role_label, ! member.active && el( Badge, { kind: 'inactive' }, __( 'Deactivated', 'autonewshost' ) ) ),
				/* translators: %s: name of a voice. */
				presenter && el( 'p', { className: 'anh-r-sub' }, sprintf( __( 'Voice: %s', 'autonewshost' ), member.voice || __( 'default', 'autonewshost' ) ) ),
				/* translators: %s: days of the week. */
				presenter && el( 'p', { className: 'anh-r-sub' }, sprintf( __( 'On air: %s', 'autonewshost' ), onAir( member ) ) ),
				presenter && member.missing && member.missing.length > 0 && el(
					'div',
					{ className: 'anh-r-sub' },
					el( 'span', null, __( 'Still missing:', 'autonewshost' ) ),
					el(
						'ul',
						null,
						member.missing.map( ( point ) =>
							el(
								'li',
								{ key: point.key },
								el( 'a', { href: link( ...point.parts ) }, point.label ),
								point.needed ? null : ' (' + __( 'recommended', 'autonewshost' ) + ')'
							)
						)
					)
				)
			)
		);
	}

	function Team( { newsroom, room } ) {
		const staff = useData( query( STAFF, { newsroom, per_page: 100 } ) );
		const choices = useData( BASE + '/auswahl' );
		return el(
			Fragment,
			null,
			el(
				Header,
				{ title: __( 'Team', 'autonewshost' ), intro: __( 'Virtual staff fill every role, so the newsroom also runs without people.', 'autonewshost' ) },
				room.can.staff && HAS_FAL && el( Button, { variant: 'secondary', href: link( 'fal' ) }, __( 'Choose from fal', 'autonewshost' ) ),
				room.can.staff && HAS_ANCHOR && el( Button, { variant: 'secondary', href: link( 'anchor' ) }, __( 'Create anchor', 'autonewshost' ) ),
				room.can.staff && el( Button, { variant: 'primary', href: link( 'redaktion', 'team', 'neu' ) }, __( 'Add member', 'autonewshost' ) )
			),
			el( Loaded, { from: [ staff, choices ] }, () => {
				const labels = choices.data.role;
				const gaps = Object.keys( labels ).filter( ( role ) => ! staff.data.some( ( member ) => member.active && member.role === role ) );
				// Presenters first: they are the ones people see.
				const order = [ PRESENTER, ...Object.keys( labels ) ];
				const members = [ ...staff.data ].sort( ( a, b ) => b.active - a.active || order.indexOf( a.role ) - order.indexOf( b.role ) );
				return el(
					Fragment,
					null,
					/* translators: %s: list of roles. */
					gaps.length > 0 && el( 'p', { className: 'anh-r-note' }, sprintf( __( 'Not covered by virtual staff: %s.', 'autonewshost' ), gaps.map( ( role ) => labels[ role ] ).join( ', ' ) ) ),
					members.length ? el( 'ul', { className: 'anh-red-cards' }, members.map( ( member ) => el( Card, { key: member.id, member } ) ) ) : el( 'p', { className: 'anh-r-empty' }, __( 'Nobody here yet.', 'autonewshost' ) )
				);
			} ),
			room.can.edit && choices.data && el( People, { newsroom, room, labels: choices.data.access_role } )
		);
	}

	/* `roles` are the ones the user can give; `labels` names all of them. */
	function Person( { person, roles, labels, address, onSaved } ) {
		const [ chosen, setChosen ] = useState( person.roles );
		const action = useAction();
		const none = person.access ? '' : __( 'no role, no access', 'autonewshost' );
		const names = person.roles.map( ( role ) => labels[ role ] || role ).join( ', ' ) || none;
		return el(
			'li',
			null,
			el(
				More,
				{ title: person.name + ( names ? ' – ' + names : '' ) },
				action.error && el( Failure, { error: action.error } ),
				person.can_edit_roles
					? el( Checks, { legend: __( 'Roles in this newsroom', 'autonewshost' ), choices: options( roles ), value: chosen, onChange: setChosen } )
					: el( 'p', { className: 'anh-r-sub' }, person.refusal ),
				person.can_edit_roles &&
					el(
						'div',
						{ className: 'anh-r-actions' },
						el(
							Button,
							{
								variant: 'primary',
								isBusy: action.busy,
								onClick: () =>
									action.run( async () => {
										onSaved( await post( address, { user_id: person.id, roles: chosen } ) );
										notify( __( 'Saved.', 'autonewshost' ) );
									} ),
							},
							__( 'Save roles', 'autonewshost' )
						),
						el( Confirm, {
							label: __( 'Remove from newsroom', 'autonewshost' ),
							question: __( 'The user account stays, but has no access to this newsroom any more.', 'autonewshost' ),
							busy: action.busy,
							onConfirm: () => action.run( async () => onSaved( await post( address + '/' + person.id, undefined, 'DELETE' ) ) ),
						} )
					)
			)
		);
	}

	function AssignPerson( { roles, address, onSaved } ) {
		const [ chosen, setChosen ] = useState( [] );
		return el( Form, {
			fields: [
				{
					name: 'login',
					label: __( 'User name or e-mail address', 'autonewshost' ),
					required: true,
					after: el( Checks, { legend: __( 'Roles in this newsroom', 'autonewshost' ), help: __( 'At least one.', 'autonewshost' ), choices: options( roles ), value: chosen, onChange: setChosen } ),
				},
			],
			submit: __( 'Assign user', 'autonewshost' ),
			onSave: async ( values ) => onSaved( await post( address, { ...values, roles: chosen } ) ),
		} );
	}

	/* Only administrators see it. */
	function Delegation( { on, newsroom, onSaved } ) {
		const action = useAction();
		return el(
			'div',
			{ className: 'anh-r-form' },
			action.error && el( Failure, { error: action.error } ),
			el( CheckboxControl, {
				className: 'anh-r-field',
				label: __( 'Editors-in-chief may assign people and change roles', 'autonewshost' ),
				help: __( 'Applies to this newsroom, to invitations too. They can only give roles whose rights they have here themselves, and cannot change people with more rights.', 'autonewshost' ),
				checked: on,
				disabled: action.busy,
				onChange: ( active ) =>
					action.run( async () => {
						onSaved( await post( BASE + '/' + newsroom + '/rollenvergabe', { active } ) );
						notify( __( 'Saved.', 'autonewshost' ) );
					} ),
				__nextHasNoMarginBottom: true,
			} )
		);
	}

	/* Real people of the newsroom. */
	function People( { newsroom, room, labels } ) {
		const address = BASE + '/' + newsroom + '/personen';
		const loaded = useData( address );
		const [ changed, setChanged ] = useState( null );
		const [ round, setRound ] = useState( 0 );
		return el(
			Section,
			{ title: __( 'People (optional)', 'autonewshost' ), intro: __( 'Administrators have access to every newsroom and are not listed unless they are assigned.', 'autonewshost' ) },
			el( Loaded, { from: loaded }, () => {
				const { people, roles: keys, refusal, delegated } = changed || loaded.data;
				const roles = Object.fromEntries( keys.map( ( role ) => [ role, labels[ role ] || role ] ) );
				return el(
					Fragment,
					null,
					delegated !== null && el( Delegation, { on: delegated, newsroom, onSaved: setChanged } ),
					people.length
						? el( 'ul', { className: 'anh-red-people' }, people.map( ( person ) => el( Person, { key: person.id + person.roles.join(), person, roles, labels, address, onSaved: setChanged } ) ) )
						: el( 'p', { className: 'anh-r-empty' }, __( 'Nobody is assigned. The newsroom runs fully virtually.', 'autonewshost' ) ),
					refusal
						? el( 'p', { className: 'anh-r-note' }, refusal )
						: el( AssignPerson, {
								key: round,
								roles,
								address,
								onSaved: ( data ) => {
									setChanged( data );
									setRound( round + 1 );
								},
						  } )
				);
			} ),
			// From einladungen.js.
			api.Invitations && el( api.Invitations, { newsroom, room } )
		);
	}

	const roleField = ( choices ) => ( { name: 'role', label: __( 'Role', 'autonewshost' ), type: 'select', options: options( choices.role ) } );

	/* All voices, those of the newsroom's language first. A stored one that is not in the list stays. */
	function voiceField( { voices }, room, stored ) {
		const own = room.language || LANGUAGE.slice( 0, 2 ).toLowerCase();
		const codes = Object.keys( voices ).sort( ( a, b ) => ( b === own ) - ( a === own ) || language( a ).localeCompare( language( b ), LANGUAGE ) );
		const list = codes.flatMap( ( code ) => voices[ code ].map( ( voice ) => ( { value: voice, label: language( code ) + ': ' + voice } ) ) );
		if ( stored && ! list.some( ( option ) => option.value === stored ) ) {
			/* translators: %s: name of a voice. */
			list.unshift( { value: stored, label: sprintf( __( '%s (not in the list)', 'autonewshost' ), stored ) } );
		}
		return {
			name: 'voice',
			label: __( 'Voice', 'autonewshost' ),
			type: 'select',
			options: [ { value: '', label: __( 'Default voice of the language', 'autonewshost' ) }, ...list ],
			help: __( 'Reads the shows in its language. In any other language the default voice reads.', 'autonewshost' ),
		};
	}

	// The assistant "Create anchor" offers the same voices.
	api.voiceField = voiceField;

	function AddMember( { newsroom, room } ) {
		const choices = useData( BASE + '/auswahl' );
		return el(
			Fragment,
			null,
			el( Header, { title: __( 'Add member', 'autonewshost' ), intro: __( 'Pictures, looks and days on air follow in the next step.', 'autonewshost' ), back: { href: link( 'redaktion', 'team' ), label: __( 'Team', 'autonewshost' ) } } ),
			HAS_ANCHOR &&
				el(
					'p',
					{ className: 'anh-r-note' },
					__( 'For a presenter with picture, voice and test video there is an assistant:', 'autonewshost' ),
					' ',
					el( 'a', { href: link( 'anchor' ) }, __( 'Create anchor', 'autonewshost' ) )
				),
			HAS_FAL &&
				el(
					'p',
					{ className: 'anh-r-note' },
					__( 'With a character or pictures from your fal account:', 'autonewshost' ),
					' ',
					el( 'a', { href: link( 'fal' ) }, __( 'Choose from fal', 'autonewshost' ) )
				),
			el( Loaded, { from: choices }, () =>
				el( Form, {
					fields: [ { name: 'name', label: __( 'Name', 'autonewshost' ), required: true }, roleField( choices.data ), voiceField( choices.data, room ) ],
					values: { role: PRESENTER },
					submit: __( 'Add member', 'autonewshost' ),
					onSave: async ( values ) => {
						const member = await post( STAFF, { newsroom_id: newsroom, ...values } );
						go( 'redaktion', 'team', member.id );
					},
				} )
			)
		);
	}

	function Pictures( { member, onSaved } ) {
		const input = useRef( null );
		const action = useAction();
		const address = STAFF + '/' + member.id;
		const ids = member.pictures.map( ( picture ) => picture.id );
		const store = ( images ) => action.run( async () => onSaved( await post( address, { images } ) ) );

		function upload( event ) {
			const file = event.target.files[ 0 ];
			event.target.value = '';
			if ( file ) {
				action.run( async () => {
					const body = new window.FormData();
					body.append( 'file', file );
					onSaved( await wp.apiFetch( { path: address + '/bild', method: 'POST', body } ) );
				} );
			}
		}

		return el(
			Section,
			{ title: __( 'Pictures', 'autonewshost' ), intro: __( 'The first picture is the one in videos and lists. Use only pictures you have the rights to.', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			member.pictures.length > 0 &&
				el(
					'ul',
					{ className: 'anh-red-pictures' },
					member.pictures.map( ( picture, index ) =>
						el(
							'li',
							{ key: picture.id },
							/* translators: 1: name, 2: number of the picture. */
							el( 'img', { src: picture.url, alt: sprintf( __( '%1$s, picture %2$d', 'autonewshost' ), member.name, index + 1 ) } ),
							index > 0 && el( Button, { variant: 'secondary', onClick: () => store( [ picture.id, ...ids.filter( ( id ) => id !== picture.id ) ] ) }, __( 'Make first', 'autonewshost' ) ),
							el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => store( ids.filter( ( id ) => id !== picture.id ) ) }, __( 'Remove', 'autonewshost' ) )
						)
					)
				),
			el( 'input', { ref: input, type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true, 'aria-label': __( 'Add picture', 'autonewshost' ), onChange: upload } ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => input.current.click() }, __( 'Add picture', 'autonewshost' ) ), HAS_FAL && el( Button, { variant: 'secondary', href: link( 'fal', 'person', member.id ) }, __( 'Choose from fal', 'autonewshost' ) ) )
		);
	}

	/* People at fal */

	const SHELF_STATES = {
		'': [ 'inactive', __( 'Not at fal yet', 'autonewshost' ) ],
		stored: [ 'ok', __( 'Kept at fal', 'autonewshost' ) ],
		pending: [ 'new', __( 'Is being transferred', 'autonewshost' ) ],
		failed: [ 'error', __( 'Failed', 'autonewshost' ) ],
		changed: [ 'warning', __( 'Changed at fal', 'autonewshost' ) ],
		gone: [ 'warning', __( 'Deleted at fal', 'autonewshost' ) ],
		held: [ 'inactive', __( 'Stays here', 'autonewshost' ) ],
	};

	/* State, reason and link of an entry at fal. */
	function ShelfState( { shelf, name, linked } ) {
		const [ kind, label ] = SHELF_STATES[ shelf.state ] || SHELF_STATES[ '' ];
		return el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'anh-red-state anh-red-connection' },
				name && el( 'strong', null, name ),
				el( Badge, { kind }, label ),
				/* translators: %s: date and time. */
				shelf.state === 'stored' && shelf.at > 0 && el( 'span', null, sprintf( __( 'Last compared: %s', 'autonewshost' ), time( shelf.at ) ) ),
				linked && el( 'a', { href: shelf.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) )
			),
			shelf.reason && shelf.state !== 'pending' && el( 'p', { className: 'anh-r-note' + ( shelf.state === 'failed' ? ' is-error' : '' ) }, shelf.reason ),
			/* translators: %s: date and time. */
			shelf.state === 'failed' && shelf.again > 0 && el( 'p', { className: 'anh-r-sub' }, sprintf( __( 'Next attempt: %s', 'autonewshost' ), time( shelf.again ) ) )
		);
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

	/* Whether the person is invented or real; without it pictures may have to stay here. */
	function Statement( { member, onSaved } ) {
		const { statement } = member.shelf;
		const [ kind, setKind ] = useState( statement.kind );
		const [ consent, setConsent ] = useState( statement.consent );
		const action = useAction();
		const same = kind === statement.kind && consent === statement.consent;
		return el(
			Fragment,
			null,
			action.error && el( Failure, { error: action.error } ),
			el( wp.components.RadioControl, {
				label: __( 'Who is this person?', 'autonewshost' ),
				selected: kind,
				options: [
					{ value: 'invented', label: __( 'Invented', 'autonewshost' ) },
					{ value: 'real', label: __( 'A real person', 'autonewshost' ) },
				],
				onChange: setKind,
			} ),
			kind === 'real' &&
				el( CheckboxControl, {
					label: __( 'The person agrees to the use of their pictures, and also to their transfer to fal, where anyone who knows the address can load them.', 'autonewshost' ),
					checked: consent,
					onChange: setConsent,
					__nextHasNoMarginBottom: true,
				} ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el(
					Button,
					{
						variant: 'secondary',
						isBusy: action.busy,
						disabled: same || ! kind,
						onClick: () => action.run( async () => onSaved( await post( STAFF + '/' + member.id + '/herkunft', { kind, consent: kind === 'real' && consent } ) ) ),
					},
					__( 'Save', 'autonewshost' )
				)
			)
		);
	}

	/* Somebody has changed the character at fal: which version counts? */
	function Difference( { theirs, busy, decide } ) {
		const [ confirmed, setConfirmed ] = useState( false );
		return el(
			'div',
			{ className: 'anh-red-result anh-red-difference' },
			el( 'p', null, __( 'Somebody has changed this person at fal. Nothing is transferred until you choose which version counts.', 'autonewshost' ) ),
			el( Facts, {
				rows: [
					[ __( 'Name at fal', 'autonewshost' ), theirs.name ],
					[ __( 'Looks at fal', 'autonewshost' ), theirs.description ],
					[ __( 'Pictures at fal', 'autonewshost' ), String( theirs.pictures ) ],
				],
			} ),
			el( CheckboxControl, {
				label: __( 'For the version of fal: I may use its pictures, and they do not imitate a real person without consent.', 'autonewshost' ),
				checked: confirmed,
				onChange: setConfirmed,
				__nextHasNoMarginBottom: true,
			} ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', isBusy: busy, onClick: () => decide( 'anh' ) }, __( 'Use the version of Autonewshost', 'autonewshost' ) ),
				el( Button, { variant: 'secondary', isBusy: busy, disabled: ! confirmed, onClick: () => decide( 'fal', { confirmed } ) }, __( 'Use the version of fal', 'autonewshost' ) )
			)
		);
	}

	function PersonShelf( { member, onSaved } ) {
		const { shelf } = member;
		const action = useAction();
		const address = STAFF + '/' + member.id;
		const decide = ( name, more = {} ) => action.run( async () => onSaved( await post( address + '/ablage', { action: name, version: shelf.theirs ? shelf.theirs.version : '', ...more } ) ) );
		useArrival( shelf.state === 'pending', () => wp.apiFetch( { path: address } ).then( onSaved, () => {} ) );
		return el(
			Section,
			{ title: __( 'Library at fal', 'autonewshost' ), intro: __( 'Name, looks and pictures of this person go into the library of the fal account as a character. Saving here never waits for it.', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			el( ShelfState, { shelf, linked: shelf.linked } ),
			shelf.state === 'changed' && shelf.theirs && el( Difference, { key: shelf.theirs.version, theirs: shelf.theirs, busy: action.busy, decide } ),
			shelf.state === 'gone' && el( 'p', { className: 'anh-r-sub' }, __( 'The character is no longer in this fal account. Autonewshost makes a new one only if you want it.', 'autonewshost' ) ),
			HAS_FAL && el(
				'p',
				{ className: 'anh-r-sub' },
				shelf.linked && shelf.state !== 'gone' ? __( 'Another character of the account shows this person?', 'autonewshost' ) : __( 'This person is a character at fal already? Link it, then no second one is made.', 'autonewshost' ),
				' ',
				el( 'a', { href: link( 'fal', 'person', member.id ) }, __( 'Choose from fal', 'autonewshost' ) )
			),
			el(
				'div',
				{ className: 'anh-r-actions' },
				shelf.state === 'gone' && el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => decide( 'new' ) }, __( 'Make a new character', 'autonewshost' ) ),
				shelf.state === 'failed' && el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => decide( 'check' ) }, __( 'Try again', 'autonewshost' ) ),
				[ 'stored', 'gone', 'changed' ].includes( shelf.state ) && el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => decide( 'check' ) }, __( 'Compare now', 'autonewshost' ) )
			),
			el( Statement, { key: shelf.statement.at, member, onSaved } )
		);
	}

	/* Whether and how the presenter moves in videos. */
	/* The digital figure: up to three pictures with a role, and what the video model takes. */
	function DigitalFigure( { member, onSaved } ) {
		const figure = member.figure;
		const action = useAction();
		const roles = [
			[ 'front', __( 'Face from the front', 'autonewshost' ) ],
			[ 'side', __( 'Face from the side', 'autonewshost' ) ],
			[ 'full', __( 'Whole figure', 'autonewshost' ) ],
		];
		const choose = ( role, id ) => action.run( async () => onSaved( await post( STAFF + '/' + member.id + '/figur', { ...figure.roles, [ role ]: Number( id ) } ) ) );
		let uses = __( 'The avatar service is not in use. Marked pictures take effect only there, with a model that accepts several.', 'autonewshost' );
		if ( figure.ready ) {
			/* translators: %s: name of a video model. */
			uses = sprintf( figure.all ? __( '%s uses the start picture, the marked pictures, the description and the voice. Every marked picture adds a little to the price.', 'autonewshost' ) : __( '%s uses one picture and the voice.', 'autonewshost' ), figure.model );
		}
		return el(
			Section,
			{ title: __( 'Digital figure', 'autonewshost' ), intro: __( 'Pictures that show this person from other sides. Without a mark everything stays as it is. The clothes are always those of the start picture.', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			el( 'p', null, el( 'strong', null, uses ) ),
			el(
				'div',
				{ className: 'anh-r-form' },
				roles.map( ( [ role, label ] ) => {
					const chosen = member.pictures.find( ( picture ) => picture.id === figure.roles[ role ] );
					return el(
						Fragment,
						{ key: role },
						el( SelectControl, {
							label,
							value: String( figure.roles[ role ] || 0 ),
							options: [
								{ value: '0', label: __( 'No picture', 'autonewshost' ) },
								/* translators: %d: number of a picture. */
								...member.pictures.map( ( picture, index ) => ( { value: String( picture.id ), label: sprintf( __( 'Picture %d', 'autonewshost' ), index + 1 ) } ) ),
							],
							disabled: action.busy,
							onChange: ( id ) => choose( role, id ),
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						chosen && el( 'img', { className: 'anh-r-portrait', src: chosen.url, alt: label, style: { maxWidth: '12rem' } } )
					);
				} )
			),
			figure.left_out > 0 && el( 'p', { className: 'anh-r-note is-error' }, __( 'A marked picture is not sent to fal. Either the statement whether the person is invented or real is missing, or the consent of a real person, or the shape of the picture is unusable.', 'autonewshost' ) ),
			el( Facts, {
				rows: [
					[ __( 'Description of the looks', 'autonewshost' ), member.appearance || __( 'Not entered', 'autonewshost' ) ],
					[ __( 'Voice', 'autonewshost' ), figure.voice || __( 'Not entered', 'autonewshost' ) ],
					[ __( 'State at fal', 'autonewshost' ), member.shelf && ( SHELF_STATES[ member.shelf.state ] || SHELF_STATES[ '' ] )[ 1 ] ],
				],
			} ),
			HAS_ANCHOR && ( ! figure.roles.side || ! figure.roles.full ) && el( 'p', null, el( 'a', { href: link( 'anchor', 'person', member.id ) }, __( 'Make side view and whole figure with the assistant', 'autonewshost' ) ) )
		);
	}

	function Avatar( { member, figures, byService, onSaved } ) {
		const [ look, setLook ] = useState( member.avatar.look );
		const [ mouth, setMouth ] = useState( member.avatar.mouth );
		const action = useAction();
		const picture = member.pictures.find( ( entry ) => entry.url );
		const own = look === 'picture';
		// What a video does instead of this person, as the server says it: a neutral place, never anybody else.
		const instead = {
			none: __( 'Without a figure and without an own picture, videos stand a neutral place there instead of this person. Nobody else speaks under their name.', 'autonewshost' ),
			missing: __( 'The own picture is gone: videos stand a neutral place there instead of this person until a picture is back.', 'autonewshost' ),
			unreadable: __( 'The own picture cannot be read: videos stand a neutral place there instead of this person.', 'autonewshost' ),
		}[ member.avatar.why ] || '';
		const percent = ( share ) => Math.round( share * 1000 ) / 10;
		const range = ( name, label, max ) =>
			el( RangeControl, {
				label,
				value: percent( mouth[ name ] ),
				min: 1,
				max,
				step: 0.5,
				onChange: ( value ) => setMouth( { ...mouth, [ name ]: value / 100 } ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} );

		function place( event ) {
			const box = event.currentTarget.getBoundingClientRect();
			const share = ( value ) => Math.min( 0.99, Math.max( 0.01, Math.round( value * 1000 ) / 1000 ) );
			setMouth( { ...mouth, x: share( ( event.clientX - box.left ) / box.width ), y: share( ( event.clientY - box.top ) / box.height ) } );
		}

		return el(
			Section,
			{ title: __( 'Appearance in videos', 'autonewshost' ), intro: byService ? __( 'The avatar service moves the lips.', 'autonewshost' ) : __( 'A figure or an own picture moves its mouth with the speech.', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			el(
				'div',
				{ className: 'anh-r-form' },
				el( SelectControl, {
					label: __( 'Avatar', 'autonewshost' ),
					value: look,
					options: [
						{ value: '', label: __( 'No avatar (still picture)', 'autonewshost' ) },
						/* translators: %s: name of a figure. */
						...figures.map( ( figure ) => ( { value: figure, label: sprintf( __( 'Figure "%s"', 'autonewshost' ), figure.charAt( 0 ).toUpperCase() + figure.slice( 1 ) ) } ) ),
						{ value: 'picture', label: __( 'Own picture', 'autonewshost' ) },
					],
					onChange: setLook,
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				own && ! picture && el( 'p', { className: 'anh-r-note' }, __( 'Add a picture first.', 'autonewshost' ) ),
				member.role === PRESENTER && instead && el( 'p', { className: 'anh-r-note' + ( member.avatar.why === 'none' ? '' : ' is-error' ) }, instead ),
				own &&
					picture &&
					! byService &&
					el(
						Fragment,
						null,
						el( 'p', { className: 'anh-r-sub' }, __( 'Tap the mouth in the picture, then set its size.', 'autonewshost' ) ),
						el(
							'div',
							{ className: 'anh-red-mouth', onClick: place },
							el( 'img', { src: picture.url, alt: '' } ),
							el( 'span', {
								style: {
									left: percent( mouth.x - mouth.width / 2 ) + '%',
									top: percent( mouth.y - mouth.height / 2 ) + '%',
									width: percent( mouth.width ) + '%',
									height: percent( mouth.height ) + '%',
								},
							} )
						),
						range( 'x', __( 'Mouth from left (%)', 'autonewshost' ), 99 ),
						range( 'y', __( 'Mouth from top (%)', 'autonewshost' ), 99 ),
						range( 'width', __( 'Mouth width (%)', 'autonewshost' ), 49 ),
						range( 'height', __( 'Mouth height (%)', 'autonewshost' ), 19 )
					),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{
							variant: 'primary',
							disabled: own && ! picture,
							isBusy: action.busy,
							onClick: () =>
								action.run( async () => {
									onSaved( await post( STAFF + '/' + member.id + '/aussehen', own && ! byService ? { look, mouth } : { look } ) );
									notify( __( 'Saved.', 'autonewshost' ) );
								} ),
						},
						__( 'Save appearance', 'autonewshost' )
					)
				)
			)
		);
	}

	function Details( { member, choices, room, onSaved } ) {
		const presenter = member.role === PRESENTER;
		const [ weekdays, setWeekdays ] = useState( member.weekdays );
		const [ values, setValues ] = useState( {
			name: member.name,
			role: member.role,
			voice: member.voice,
			biography: member.biography,
			duties: member.duties.join( '\n' ),
			...( presenter ? { appearance: member.appearance, speaking_style: member.speaking_style, motion_prompt: member.motion_prompt } : {} ),
		} );
		const onChange = ( change ) => setValues( ( before ) => ( { ...before, ...change } ) );
		const address = STAFF + '/' + member.id + '/schreibhilfe';
		const state = useData( presenter ? address : '' );
		const { Help, Preview } = api.writing;
		return el(
			Fragment,
			null,
			presenter &&
				el( Checks, {
					legend: __( 'Days on air', 'autonewshost' ),
					help: __( 'Without a choice: every day.', 'autonewshost' ),
					choices: WEEKDAYS,
					value: weekdays,
					onChange: setWeekdays,
				} ),
			el( OpenForm, {
				fields: [
					{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
					roleField( choices ),
					voiceField( choices, room, member.voice ),
					presenter && {
						name: 'speaking_style',
						label: __( 'Way of speaking', 'autonewshost' ),
						type: 'textarea',
						rows: 2,
						help: __( 'Affects the wording of the stories this person reads, never the facts. For example: short sentences, lively. Do not describe a real person.', 'autonewshost' ),
						after: el(
							Fragment,
							null,
							el( Help, { area: 'speaking', address, state, values, onChange } ),
							el( Preview, { address, state, stored: { speaking_style: member.speaking_style }, current: { speaking_style: values.speaking_style.trim() } } )
						),
					},
					{ name: 'biography', label: __( 'Biography', 'autonewshost' ), type: 'textarea', help: __( 'For your team only. It has no effect on the texts.', 'autonewshost' ) },
					presenter && {
						name: 'appearance',
						label: __( 'Description of the looks', 'autonewshost' ),
						type: 'textarea',
						rows: 3,
						help: __( 'Used for new pictures, not for texts. Do not describe a real person.', 'autonewshost' ),
						after: el( Help, { area: 'looks', address, state, values, onChange } ),
					},
					presenter && {
						name: 'motion_prompt',
						label: __( 'Expression and movement', 'autonewshost' ),
						type: 'textarea',
						rows: 3,
						help: __( 'How this person acts while speaking in videos of the avatar service. In English, at most 600 characters. Do not describe a real person.', 'autonewshost' ),
					},
					{ name: 'duties', label: __( 'Responsibilities', 'autonewshost' ), type: 'textarea', rows: 3, help: __( 'One per line.', 'autonewshost' ) },
				].filter( Boolean ),
				values,
				onChange,
				onSave: async () => onSaved( await post( STAFF + '/' + member.id, presenter ? { ...values, weekdays } : values ) ),
			} )
		);
	}

	/* The visual style a presenter takes along into every show. Saving only stores it. */
	function PersonStyle( { member, onSaved } ) {
		const choices = useData( '/autonewshost/v1/sendungen/stile' );
		const [ look, setLook ] = useState( { style: member.style, text: member.style_text } );
		const before = useRef( member );
		const changed = before.current.style !== member.style || before.current.style_text !== member.style_text;
		const action = useAction();
		const save = () =>
			action.run( async () => {
				const saved = await post( STAFF + '/' + member.id, { style: look.style, style_text: look.text } );
				setLook( { style: saved.style, text: saved.style_text } );
				onSaved( saved );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );
		return el(
			Section,
			{ title: __( 'Visual style', 'autonewshost' ), intro: __( 'This person looks like this in every show, whatever style the show has. The surroundings keep the style of the show. Saving orders nothing and costs nothing.', 'autonewshost' ) },
			el( Loaded, { from: choices }, () => el( api.StylePicker, { choices: choices.data, ...look, none: api.NO_OWN_STYLE, onChange: setLook } ) ),
			changed && el(
				'p',
				{ className: 'anh-r-note', role: 'status' },
				__( 'The pictures of this person stay as they are, and their start pictures count as outdated. New pictures are made only when you click, and you see the price before.', 'autonewshost' ),
				HAS_ANCHOR && ' ',
				HAS_ANCHOR && el( 'a', { href: link( 'anchor', 'person', member.id ) }, __( 'New picture, clothes or test video', 'autonewshost' ) )
			),
			action.error && el( Failure, { error: action.error } ),
			choices.data && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', isBusy: action.busy, onClick: save }, __( 'Save visual style', 'autonewshost' ) ) )
		);
	}

	function Member( { id, room } ) {
		const loaded = useData( STAFF + '/' + id );
		const choices = useData( BASE + '/auswahl' );
		const [ changed, setChanged ] = useState( null );
		const action = useAction();
		return el( Loaded, { from: [ loaded, choices ] }, () => {
			const member = changed || loaded.data;
			const presenter = member.role === PRESENTER;
			return el(
				Fragment,
				null,
				el(
					Header,
					{ title: member.name, intro: member.role_label, back: { href: link( 'redaktion', 'team' ), label: __( 'Team', 'autonewshost' ) } },
					member.can.edit && presenter && HAS_ANCHOR && el( Button, { variant: 'secondary', href: link( 'anchor', 'person', id ) }, __( 'New picture, clothes or test video', 'autonewshost' ) ),
					member.can.edit &&
						el(
							Button,
							{ variant: 'secondary', isBusy: action.busy, onClick: () => action.run( async () => setChanged( await post( STAFF + '/' + id + '/status', { active: ! member.active } ) ) ) },
							member.active ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' )
						)
				),
				action.error && el( Failure, { error: action.error } ),
				! member.active && el( 'p', { className: 'anh-r-note' }, __( 'Deactivated: is not used for new episodes.', 'autonewshost' ) ),
				! member.can.edit &&
					el( Facts, {
						rows: [
							[ __( 'Voice', 'autonewshost' ), member.voice ],
							[ __( 'Days on air', 'autonewshost' ), presenter && onAir( member ) ],
							[ __( 'Way of speaking', 'autonewshost' ), presenter && member.speaking_style ],
							[ __( 'Biography', 'autonewshost' ), member.biography ],
							[ __( 'Description of the looks', 'autonewshost' ), presenter && member.appearance ],
							[ __( 'Visual style', 'autonewshost' ), presenter && api.styleOfPerson( member ) ],
							[ __( 'Expression and movement', 'autonewshost' ), presenter && member.motion_prompt ],
							[ __( 'Responsibilities', 'autonewshost' ), member.duties.join( ', ' ) ],
						],
					} ),
				// Another role has other fields.
				member.can.edit && el( Details, { key: member.role, member, choices: choices.data, room, onSaved: setChanged } ),
				member.can.edit && presenter && el( PersonStyle, { member, onSaved: setChanged } ),
				// From stimme.js.
				api.VoiceSettings && el( api.VoiceSettings, { member, onSaved: setChanged } ),
				// From rollen.js: with which model the texts of the newsroom and of each show are written.
				api.ScriptWriting && el( api.ScriptWriting, { member } ),
				// From rollen.js: with which ways the videos of the newsroom are made.
				api.ProductionWays && el( api.ProductionWays, { member } ),
				// From rollen.js: which voice speaks and which image service makes the pictures (issue 563, part B).
				api.ProductionMedia && el( api.ProductionMedia, { member } ),
				member.can.edit && el( Pictures, { member, onSaved: setChanged } ),
				member.can.edit && presenter && member.figure && el( DigitalFigure, { member, onSaved: setChanged } ),
				member.shelf && el( PersonShelf, { member, onSaved: setChanged } ),
				member.can.edit && presenter && HAS_ANCHOR && el( Section, { title: __( 'LoRA', 'autonewshost' ) }, el( api.anchor.Lora, { member, onSaved: setChanged } ) ),
				// From anchor.js: the wardrobe and the outfit assistant.
				member.can.edit && presenter && HAS_ANCHOR && el(
					Section,
					{ title: __( 'Wardrobe', 'autonewshost' ), intro: __( 'Outfits of this person. A picture of clothes becomes an outfit that is used again and costs nothing.', 'autonewshost' ) },
					el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', href: link( 'anchor', 'garderobe', member.id ) }, __( 'Add an outfit', 'autonewshost' ) ) )
				),
				member.can.edit && presenter && el( Avatar, { member, figures: choices.data.figures, byService: choices.data.lips_by_service, onSaved: setChanged } ),
				HAS_START && member.shows.length > 0 && el(
					Section,
					{ title: __( 'Start pictures', 'autonewshost' ), intro: __( 'Pictures with which the shows of this person begin.', 'autonewshost' ) },
					el( 'ul', { className: 'anh-red-links' }, member.shows.map( ( show ) => el( 'li', { key: show.id }, el( 'a', { href: link( 'startbilder', show.id ) }, show.title ) ) ) )
				)
			);
		} );
	}

	/* Profile */

	const LEVELS = {
		'': __( 'As set in the show', 'autonewshost' ),
		auto: __( 'Fully automatic', 'autonewshost' ),
		auto_rules: __( 'Automatic with check rules', 'autonewshost' ),
		human_draft: __( 'Draft for people', 'autonewshost' ),
		human_required: __( 'Approval by a person required', 'autonewshost' ),
	};

	function languageField( choices, current ) {
		const codes = [ ...new Set( [ ...Object.keys( choices.voices ), current ] ) ].filter( Boolean );
		return {
			name: 'language',
			label: __( 'Language', 'autonewshost' ),
			type: 'select',
			options: [ { value: '', label: __( 'Language of the website', 'autonewshost' ) }, ...codes.map( ( value ) => ( { value, label: language( value ) } ) ).sort( byLabel ) ],
		};
	}

	/* The page is loaded again, because the frame holds the list of newsrooms. */
	function restart( ...parts ) {
		window.location.hash = link( ...parts );
		window.location.reload();
	}

	function openNewsroom( id, ...parts ) {
		try {
			window.localStorage.setItem( 'anh-redaktion-newsroom', id );
		} catch ( error ) {
			// Storage is blocked: the first newsroom opens.
		}
		restart( ...parts );
	}

	function NewNewsroom() {
		const choices = useData( BASE + '/auswahl' );
		const start = LANGUAGE.slice( 0, 2 ).toLowerCase();
		return el(
			Fragment,
			null,
			el( Header, { title: __( 'New newsroom', 'autonewshost' ), intro: __( 'Next you choose its sources.', 'autonewshost' ), back: { href: link( 'redaktion', 'profil' ), label: __( 'Profile', 'autonewshost' ) } } ),
			el( Loaded, { from: choices }, () =>
				el( Form, {
					fields: [
						{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
						{ name: 'description', label: __( 'Description', 'autonewshost' ), type: 'textarea' },
						languageField( choices.data, start ),
						{ name: 'virtual_staff', label: __( 'Create a virtual staff member for every role', 'autonewshost' ), type: 'checkbox' },
					],
					values: { language: start, virtual_staff: true },
					submit: __( 'Create newsroom', 'autonewshost' ),
					onSave: async ( values ) => openNewsroom( ( await post( BASE, values ) ).id, 'redaktion', 'quellen', 'neu' ),
				} )
			)
		);
	}

	/*
	 * Main sections as checkboxes: those of the website, and apart from them those that only sources and
	 * stories of the newsroom have. Stored ones that nobody knows any more stay in the first list.
	 */
	function sectionChoices( paths, used, stored ) {
		const names = paths.filter( ( path ) => ! path.includes( ' > ' ) );
		const plain = ( name ) => name.trim().replace( /\s+/g, ' ' ).toLowerCase();
		const all = [ ...names, ...used.map( ( entry ) => entry.name ) ];
		const value = [ ...new Set( stored.map( ( name ) => all.find( ( entry ) => plain( entry ) === plain( name ) ) || name ) ) ];
		const foreign = used.filter( ( entry ) => ! names.includes( entry.name ) );
		const choice = ( name ) => {
			const { sources = 0, stories = 0 } = used.find( ( entry ) => entry.name === name ) || {};
			const counts = [
				/* translators: %d: number of sources. */
				sources > 0 && sprintf( _n( '%d source', '%d sources', sources, 'autonewshost' ), sources ),
				/* translators: %d: number of stories. */
				stories > 0 && sprintf( _n( '%d story', '%d stories', stories, 'autonewshost' ), stories ),
			].filter( Boolean );
			return { value: name, label: counts.length ? name + ' (' + counts.join( ', ' ) + ')' : name };
		};
		return {
			value,
			choices: [ ...new Set( [ ...names, ...value.filter( ( name ) => ! foreign.some( ( entry ) => entry.name === name ) ) ] ) ].map( choice ),
			foreign: foreign.map( ( entry ) => choice( entry.name ) ),
		};
	}

	/* Sources whose stories do not go on air, because their section is not ticked. */
	function MissingSections( { used, value, onChange } ) {
		const missing = value.length ? used.filter( ( entry ) => entry.sources > 0 && ! value.includes( entry.name ) ) : [];
		const sources = missing.reduce( ( sum, entry ) => sum + entry.sources, 0 );
		return (
			sources > 0 &&
			el(
				'div',
				{ className: 'anh-r-note', role: 'status' },
				el(
					'p',
					null,
					/* translators: 1: number of sources, 2: names of sections. */
					sprintf( _n( '%1$d source has a section that is not ticked. Its stories do not go on air: %2$s.', '%1$d sources have sections that are not ticked. Their stories do not go on air: %2$s.', sources, 'autonewshost' ), sources, missing.map( ( entry ) => entry.name + ' (' + entry.sources + ')' ).join( ' · ' ) )
				),
				el( Button, { variant: 'secondary', onClick: () => onChange( [ ...value, ...missing.map( ( entry ) => entry.name ) ] ) }, __( 'Tick all of them', 'autonewshost' ) ),
				el( 'p', null, __( 'This counts only after saving.', 'autonewshost' ) )
			)
		);
	}

	const KNOWLEDGE = {
		'': __( 'Not specified', 'autonewshost' ),
		little: __( 'Little', 'autonewshost' ),
		medium: __( 'Medium', 'autonewshost' ),
		much: __( 'Much', 'autonewshost' ),
	};

	/* Tone and orientation. Every field says what it affects. */
	function styleFields( style ) {
		const tone = __( 'Affects the wording of the stories, never facts, sources or rating. For example: calm and factual. Do not name a real person.', 'autonewshost' );
		const topics = __( 'One per line. A topic counts if a word in the story begins with it.', 'autonewshost' );
		return [
			{
				name: 'tone',
				label: __( 'Tone', 'autonewshost' ),
				type: 'textarea',
				rows: 2,
				help:
					style.tone && ! style.tone_confirmed
						? el( Fragment, null, el( 'strong', { className: 'anh-red-pending' }, __( 'This tone has no effect yet, because it is from an earlier version. Check it and save the profile.', 'autonewshost' ) ), ' ', tone )
						: tone,
			},
			{ name: 'knowledge', label: __( 'Prior knowledge of the audience', 'autonewshost' ), type: 'select', options: options( KNOWLEDGE ), help: __( 'Affects how simply the stories are worded.', 'autonewshost' ) },
			{ name: 'topics_first', label: __( 'Topics first', 'autonewshost' ), type: 'textarea', rows: 3, help: topics + ' ' + __( 'These stories come right after breaking news. The minimum rating still applies.', 'autonewshost' ) },
			{ name: 'topics_never', label: __( 'Topics never', 'autonewshost' ), type: 'textarea', rows: 3, help: topics + ' ' + __( 'These stories are left out completely, breaking news too.', 'autonewshost' ) },
			{ name: 'audience', label: __( 'Audience', 'autonewshost' ), help: __( 'A note for your team. It has no effect on texts or selection.', 'autonewshost' ) },
			{ name: 'region', label: __( 'Region', 'autonewshost' ), help: __( 'A note for your team. To prefer a region, enter its places under “Topics first”.', 'autonewshost' ) },
			{ name: 'greeting', label: __( 'Greeting', 'autonewshost' ), help: __( 'Opens every episode, word for word.', 'autonewshost' ) },
			{ name: 'sign_off', label: __( 'Sign-off', 'autonewshost' ), help: __( 'Ends every episode, word for word.', 'autonewshost' ) },
		];
	}

	function ProfileForm( { room, choices, paths, used, onSaved } ) {
		const known = sectionChoices( paths, used, room.ressorts );
		const [ sections, setSections ] = useState( known.value );
		const fields = styleFields( room.style );
		const names = fields.map( ( field ) => field.name );
		// The name of the station belongs to the studio; a stored one stays as it is.
		const [ values, setValues ] = useState( {
			name: room.name,
			description: room.description,
			language: room.language,
			...Object.fromEntries( names.map( ( name ) => [ name, room.style[ name ] || '' ] ) ),
		} );
		const onChange = ( change ) => setValues( ( before ) => ( { ...before, ...change } ) );
		const address = BASE + '/' + room.id + '/schreibhilfe';
		const state = useData( address );
		const { Help, Preview } = api.writing;
		const after = {
			tone: el( Help, { area: 'tone', address, state, values, onChange } ),
			knowledge: el(
				Fragment,
				null,
				el( Preview, {
					address,
					state,
					// A tone without effect yet is not part of the saved version.
					stored: { tone: room.style.tone_confirmed ? room.style.tone : '', knowledge: room.style.knowledge },
					current: { tone: values.tone.trim(), knowledge: values.knowledge },
				} ),
				el( Help, { area: 'orientation', address, state, values, onChange, sections: known.choices.length ? { value: sections, onChange: setSections } : null } )
			),
		};
		return el(
			Fragment,
			null,
			known.choices.length > 0 &&
				el( Checks, {
					legend: __( 'Sections', 'autonewshost' ),
					help: __( 'Stories of these sections go on air. Without a choice: all.', 'autonewshost' ),
					choices: known.choices,
					value: sections,
					onChange: setSections,
				} ),
			known.foreign.length > 0 &&
				el( Checks, {
					legend: __( 'Sections from your sources', 'autonewshost' ),
					help: __( 'The list of the website does not have them, but your sources or stories do.', 'autonewshost' ),
					choices: known.foreign,
					value: sections,
					onChange: setSections,
				} ),
			el( MissingSections, { used, value: sections, onChange: setSections } ),
			el( OpenForm, {
				fields: [
					{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
					{ name: 'description', label: __( 'Description', 'autonewshost' ), type: 'textarea' },
					languageField( choices, room.language ),
					...fields.map( ( field ) => ( { ...field, after: after[ field.name ] } ) ),
				],
				values,
				onChange,
				onSave: async () => {
					const { name, description, language: code } = values;
					const texts = Object.fromEntries( names.map( ( field ) => [ field, values[ field ] ] ) );
					const saved = await post( BASE + '/' + room.id, { name, description, language: code, ressorts: sections, style: texts } );
					if ( saved.name !== room.name ) {
						openNewsroom( room.id, 'redaktion', 'profil' );
					}
					onSaved( saved );
				},
			} )
		);
	}

	const TELEGRAM_BADGES = { ok: 'ok', error: 'error', off: 'warning', not_configured: 'warning' };

	/* The bot that sends for this newsroom, and its chat. Credentials are only in the backend. */
	function Telegram( { room, onSaved } ) {
		const { connection, problem, chat, default: fallback, can_edit: edit } = room.telegram;
		let help = __( 'A channel name such as @name, a numeric chat id or a link to a post in the channel. It counts for all shows without a chat of their own.', 'autonewshost' );
		if ( ! chat && connection ) {
			help +=
				' ' +
				( fallback
					? __( 'Empty uses the chat for all newsrooms.', 'autonewshost' )
					: __( 'While it is empty, only shows with a chat of their own are sent.', 'autonewshost' ) );
		}
		return el(
			Section,
			{ title: __( 'Telegram', 'autonewshost' ), intro: __( 'Administrators choose the bot of a newsroom in the backend under Connections.', 'autonewshost' ) },
			connection &&
				el(
					'p',
					{ className: 'anh-red-state anh-red-connection' },
					el( 'strong', null, connection.name ),
					el( Badge, { kind: TELEGRAM_BADGES[ connection.state ] || 'new' }, connection.state_label ),
					el( 'span', null, connection.own ? __( 'Only for chosen newsrooms', 'autonewshost' ) : __( 'For all newsrooms', 'autonewshost' ) )
				),
			problem && el( 'p', { className: 'anh-r-note' + ( connection ? ' is-error' : '' ) }, problem ),
			edit
				? el( Form, {
						fields: [
							{
								name: 'chat',
								label: __( 'Default chat of this newsroom', 'autonewshost' ),
								help,
								after: ( value, onChange ) => el( TelegramTest, { path: BASE + '/' + room.id + '/telegram/test', value, onChange } ),
							},
						],
						values: { chat },
						onSave: async ( values ) => {
							await post( BASE + '/' + room.id + '/telegram', { chat: values.chat.trim() } );
							onSaved();
						},
				  } )
				: el( Facts, { rows: [ [ __( 'Default chat of this newsroom', 'autonewshost' ), chat ] ] } )
		);
	}

	/* Counter research of this newsroom: two switches, domain lists and the daily limit. */
	function ResearchForm( { data, address, onSaved } ) {
		const start = () => ( { enabled: data.enabled, drafts: data.drafts, allow: data.allow.join( '\n' ), block: data.block.join( '\n' ), daily_cost: data.daily_cost } );
		const [ values, setValues ] = useState( start );
		const action = useAction();
		const limit = useRef( null );
		/* #/redaktion/profil/grenze is the way in from the waiting message of a story. */
		useEffect( () => {
			if ( limit.current && window.location.hash.endsWith( '/grenze' ) ) {
				limit.current.scrollIntoView( { block: 'center' } );
				limit.current.focus( { preventScroll: true } );
			}
		}, [] );
		const set = ( name ) => ( value ) => setValues( ( old ) => ( { ...old, [ name ]: value } ) );
		const toggle = ( name, label, help, disabled ) => el( CheckboxControl, { label, help, disabled, checked: values[ name ], onChange: set( name ), __nextHasNoMarginBottom: true } );
		const domains = ( name, label, help ) => el( TextareaControl, { label, help, value: values[ name ], onChange: set( name ), rows: 3, __nextHasNoMarginBottom: true } );
		return el(
			'form',
			{
				className: 'anh-r-form',
				onSubmit: ( event ) => {
					event.preventDefault();
					action.run( async () => {
						const saved = await post( address, values );
						onSaved( saved );
					} );
				},
			},
			action.error && el( Failure, { error: action.error } ),
			toggle( 'enabled', __( 'Counter-check single reports', 'autonewshost' ), data.unavailable || __( 'Searches for further reports on stories only one medium reports. This costs money.', 'autonewshost' ), !! data.unavailable && ! values.enabled ),
			toggle( 'drafts', __( 'Create a post from single reports anyway', 'autonewshost' ), __( 'Without a find the story becomes a draft marked as single source, which a person releases.', 'autonewshost' ), ! values.enabled ),
			el(
				'div',
				{ id: 'anh-gegenrecherche-grenze', ref: limit, tabIndex: -1 },
				el( TextControl, {
					/* translators: %s: currency code, e.g. EUR. */
					label: sprintf( __( 'Daily limit for search and article texts (%s)', 'autonewshost' ), data.currency ),
					/* translators: 1: amount, 2: currency code. */
					help: sprintf( __( '0 means no search. The limit of the whole website also applies: %1$s %2$s a day.', 'autonewshost' ), data.total_daily_cost, data.currency ),
					value: values.daily_cost,
					onChange: set( 'daily_cost' ),
					inputMode: 'decimal',
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} )
			),
			domains( 'allow', __( 'Only these domains', 'autonewshost' ), __( 'One per line. Empty allows every public website except social networks, forums and press release portals.', 'autonewshost' ) ),
			domains( 'block', __( 'Blocked domains', 'autonewshost' ), __( 'One per line.', 'autonewshost' ) ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', type: 'submit', isBusy: action.busy, 'aria-disabled': action.busy }, __( 'Save', 'autonewshost' ) ) )
		);
	}

	function Research( { room } ) {
		const address = BASE + '/' + room.id + '/gegenrecherche';
		const loaded = useData( address );
		const [ changed, setChanged ] = useState( null );
		const data = changed || loaded.data;
		let body;
		if ( ! data ) {
			body = loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		} else {
			const person = data.researcher;
			let who = __( 'A virtual member with the role Deep-Search joins the team when you switch this on.', 'autonewshost' );
			if ( person && person.active ) {
				/* translators: %s: name of the virtual staff member. */
				who = sprintf( __( '%s searches, virtual.', 'autonewshost' ), person.name );
			} else if ( person ) {
				/* translators: %s: name of the virtual staff member. */
				who = sprintf( __( '%s is deactivated: the counter research waits.', 'autonewshost' ), person.name );
			}
			body = el(
				Fragment,
				null,
				el( 'p', { className: 'anh-r-note' + ( person && ! person.active && data.enabled ? ' is-error' : '' ) }, who ),
				data.can.edit
					? el( ResearchForm, { data, address, onSaved: setChanged } )
					: el( Facts, {
							rows: [
								[ __( 'Counter-check single reports', 'autonewshost' ), data.enabled ? __( 'On', 'autonewshost' ) : __( 'Off', 'autonewshost' ) ],
								[ __( 'Create a post from single reports anyway', 'autonewshost' ), data.drafts ? __( 'On', 'autonewshost' ) : __( 'Off', 'autonewshost' ) ],
							],
					  } )
			);
		}
		return el( Section, { title: __( 'Counter research', 'autonewshost' ) }, body );
	}

	/* The collection of the newsroom at fal. Only administrators see the others of the account. */
	function Collection( { room, onSaved } ) {
		const { collection, can_assign: assign } = room.shelf;
		const [ choices, setChoices ] = useState( null );
		const [ chosen, setChosen ] = useState( '' );
		const action = useAction();
		const address = BASE + '/' + room.id + '/ablage';
		useArrival( collection.state === 'pending', onSaved );
		const save = ( id ) => action.run( async () => {
			await post( address, { collection: id } );
			setChoices( null );
			onSaved();
		} );
		return el(
			Section,
			{ title: __( 'Collection at fal', 'autonewshost' ), intro: __( 'The pictures of the people of this newsroom go into this collection by themselves. Another name of the newsroom does not change it.', 'autonewshost' ) },
			action.error && el( Failure, { error: action.error } ),
			el( ShelfState, { shelf: collection, name: collection.name, linked: !! collection.id } ),
			assign &&
				! choices &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{
							variant: 'secondary',
							isBusy: action.busy,
							onClick: () => action.run( async () => {
								setChoices( await wp.apiFetch( { path: address } ) );
								setChosen( collection.id );
							} ),
						},
						__( 'Assign another collection', 'autonewshost' )
					),
					collection.state === 'failed' && el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => save( collection.id ) }, __( 'Try again', 'autonewshost' ) )
				),
			choices &&
				el(
					Fragment,
					null,
					el( SelectControl, {
						label: __( 'Collection', 'autonewshost' ),
						help: __( 'Pictures already in the collection used so far stay there.', 'autonewshost' ),
						value: chosen,
						options: [ { value: '', label: __( 'Own collection of this newsroom', 'autonewshost' ) }, ...choices.map( ( { id, name } ) => ( { value: id, label: name } ) ) ],
						onChange: setChosen,
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
					} ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						el( Button, { variant: 'primary', isBusy: action.busy, onClick: () => save( chosen ) }, __( 'Assign', 'autonewshost' ) ),
						el( Button, { variant: 'secondary', onClick: () => setChoices( null ) }, __( 'Cancel', 'autonewshost' ) )
					)
				)
		);
	}

	/* Deletes a newsroom. If its people are at fal, it asks what is to become of them there. */
	function DeleteNewsroom( { room, action } ) {
		const kept = room.shelf ? room.shelf.kept : 0;
		const [ stay, setStay ] = useState( 'stay' );
		const [ left, setLeft ] = useState( null );
		const leave = () => restart( 'redaktion', 'profil' );
		if ( left ) {
			return el(
				'div',
				{ className: 'anh-red-result anh-red-difference', role: 'status' },
				el( 'p', null, __( 'The newsroom is deleted here. Delete these characters at fal yourself:', 'autonewshost' ) ),
				el( 'ul', null, left.names.map( ( name, index ) => el( 'li', { key: index }, name ) ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', href: left.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', onClick: leave }, __( 'Done', 'autonewshost' ) )
				)
			);
		}
		return el(
			Fragment,
			null,
			kept > 0 &&
				el( wp.components.RadioControl, {
					/* translators: %d: number of people. */
					label: sprintf( _n( '%d person of this newsroom is kept at fal. What about the entry there when you delete the newsroom?', '%d people of this newsroom are kept at fal. What about the entries there when you delete the newsroom?', kept, 'autonewshost' ), kept ),
					selected: stay,
					options: [
						{ value: 'stay', label: __( 'They stay at fal', 'autonewshost' ) },
						{ value: 'remove', label: __( 'I delete them at fal myself and want to see the list', 'autonewshost' ) },
					],
					onChange: setStay,
				} ),
			el( 'div', { className: 'anh-r-actions' }, el( Confirm, {
				label: __( 'Delete newsroom', 'autonewshost' ),
				question: __( 'Delete this newsroom and its virtual staff for good? Its sources go to the default newsroom.', 'autonewshost' ),
				busy: action.busy,
				onConfirm: () =>
					action.run( async () => {
						const { fal } = await post( BASE + '/' + room.id, { confirmed: true }, 'DELETE' );
						if ( stay === 'remove' && fal.names.length ) {
							setLeft( fal );
						} else {
							leave();
						}
					} ),
			} ) )
		);
	}

	function Profile( { room, rooms, reloadRooms } ) {
		const choices = useData( BASE + '/auswahl' );
		const labels = useData( query( SOURCES + '/auswahl', { newsroom: room.id } ) );
		const action = useAction();
		const resting = rooms.filter( ( entry ) => ! entry.active && entry.can.edit );
		const state = ( id, active ) => action.run( async () => {
			await post( BASE + '/' + id + '/status', { active } );
			restart( 'redaktion', 'profil' );
		} );
		// While the newsdesk rests there are no sections to choose from, everything else still works.
		const paths = labels.data ? labels.data.sections : [];
		const used = labels.data ? labels.data.used_sections : [];
		return el(
			Fragment,
			null,
			el(
				Header,
				{ title: __( 'Profile', 'autonewshost' ) },
				HAS_CHANNELS && el( Button, { variant: 'secondary', href: link( 'kanaele' ) }, __( 'Channels', 'autonewshost' ) ),
				can( 'anh_manage_newsrooms' ) && el( Button, { variant: 'secondary', href: link( 'redaktion', 'neu' ) }, __( 'New newsroom', 'autonewshost' ) )
			),
			action.error && el( Failure, { error: action.error } ),
			! room.can.edit &&
				el( Facts, {
					rows: [
						[ __( 'Name', 'autonewshost' ), room.name ],
						[ __( 'Description', 'autonewshost' ), room.description ],
						[ __( 'Sections', 'autonewshost' ), room.ressorts.join( ', ' ) || __( 'All', 'autonewshost' ) ],
						[ __( 'Language', 'autonewshost' ), room.language && language( room.language ) ],
						...styleFields( room.style ).map( ( { name, label } ) => {
							const value = room.style[ name ];
							return [ label, name === 'knowledge' && value ? KNOWLEDGE[ value ] : value.replaceAll( '\n', ', ' ) ];
						} ),
					],
				} ),
			room.can.edit &&
				( labels.loading && ! labels.data ? el( Loading ) : el( Loaded, { from: choices }, () => el( ProfileForm, { room, choices: choices.data, paths, used, onSaved: reloadRooms } ) ) ),
			room.can.release &&
				el(
					More,
					{ title: __( 'Release of episodes', 'autonewshost' ) },
					el( Form, {
						fields: [
							{ name: 'level', label: __( 'At least', 'autonewshost' ), type: 'select', options: options( LEVELS ), help: __( 'The stricter of newsroom and show counts.', 'autonewshost' ) },
							{ name: 'breaking_level', label: __( 'At least for breaking news', 'autonewshost' ), type: 'select', options: options( { ...LEVELS, '': __( 'As for other episodes', 'autonewshost' ) } ) },
						],
						values: room.release,
						onSave: async ( values ) => {
							await post( BASE + '/' + room.id + '/freigaberegeln', values );
							reloadRooms();
						},
					} )
				),
			el( Research, { key: 'research' + room.id, room } ),
			// From newsletter.js.
			api.Newsletter && el( api.Newsletter, { key: 'newsletter' + room.id, room } ),
			room.telegram && el( Telegram, { key: 'telegram' + room.id, room, onSaved: reloadRooms } ),
			room.shelf && room.shelf.collection && el( Collection, { key: 'collection' + room.id, room, onSaved: reloadRooms } ),
			room.can.edit &&
				! room.default &&
				el(
					More,
					{ title: __( 'Deactivate or delete', 'autonewshost' ) },
					el( 'p', null, __( 'A deactivated newsroom keeps everything and can be activated again.', 'autonewshost' ) ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => state( room.id, false ) }, __( 'Deactivate', 'autonewshost' ) )
					),
					el( DeleteNewsroom, { key: 'delete' + room.id, room, action } )
				),
			resting.length > 0 &&
				el(
					Section,
					{ title: __( 'Deactivated newsrooms', 'autonewshost' ) },
					el(
						'ul',
						{ className: 'anh-red-resting' },
						resting.map( ( entry ) => el( 'li', { key: entry.id }, el( 'span', null, entry.name ), el( Button, { variant: 'secondary', isBusy: action.busy, onClick: () => state( entry.id, true ) }, __( 'Activate', 'autonewshost' ) ) ) )
					)
				)
		);
	}

	api.register( 'redaktion', function ( { newsroom, path } ) {
		const rooms = useData( query( BASE, { per_page: 100 } ) );
		// While the list is read again the old one stays on the page, with everything typed there.
		const last = useRef( null );
		last.current = rooms.data || last.current;
		const [ tab = 'quellen', id ] = path;
		if ( tab === 'neu' ) {
			return el( NewNewsroom );
		}
		if ( ! last.current ) {
			return el( Loaded, { from: rooms } );
		}
		const room = last.current.find( ( entry ) => entry.id === newsroom );
		if ( ! room ) {
			return el( Failure, { error: { message: __( 'This newsroom does not exist any more.', 'autonewshost' ) }, retry: () => window.location.reload() } );
		}
		const props = { newsroom, room, rooms: last.current, reloadRooms: rooms.reload, id };
		const pages = {
			quellen: id === 'neu' ? AddSources : id ? Source : Sources,
			team: id === 'neu' ? AddMember : id ? Member : Team,
			profil: Profile,
		};
		const page = pages[ tab ] ? tab : 'quellen';
		return el( Fragment, null, el( Tabs, { current: page } ), el( pages[ page ], props ) );
	} );
}( window.wp, window.anhRedaktion ) );
