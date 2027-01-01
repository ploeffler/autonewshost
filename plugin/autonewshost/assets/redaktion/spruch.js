/*
 * The sayings of the day: settings of one show of this type, the collection, the release and the
 * import. An area of the newsroom workspace.
 *
 *   GET  /sprueche/<show>            settings, what the sources allow, what the collection holds
 *   POST /sprueche/<show>            saves the settings
 *   GET  /sprueche/<show>/vorrat     the sayings of the collection, 300 at most
 *   POST /sprueche/<show>/import     text, CSV or fortune file, the rights once for the whole file
 *   POST /sprueche/sammlung/<id>     releases a saying, takes the release back, or blocks it
 *
 * Only a person releases a saying. Set and check stay two different steps: the server refuses a
 * script whose saying nobody released, whatever the page sends.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl, TextareaControl, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;

	const AREA = 'spruch';
	const REST = '/autonewshost/v1/sprueche';
	const SHOWS = '/autonewshost/v1/sendungen?per_page=100';
	const KIND = 'saying';

	const CSS = `
.anh-p-stock { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.anh-p-row { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 10px; padding: 12px; border: 1px solid var(--field, #7d8d9d); border-radius: 12px; background: var(--surface, #fff); }
.anh-p-row p { flex: 1 1 320px; min-width: 0; margin: 0; line-height: 1.4; overflow-wrap: anywhere; }
.anh-p-row small { display: block; margin-top: 4px; color: var(--ink-soft, #4b5d70); font-size: 14px; }
.anh-p-row.is-blocked { opacity: .7; }
.anh-p-tag { display: inline-block; margin-right: 6px; padding: 1px 8px; border-radius: 999px; background: var(--soft, #edf1f5); color: var(--ink-soft, #4b5d70); font-size: 13px; }
.anh-p-wait { padding: 10px 12px; border-left: 4px solid var(--warn, #a86b00); background: var(--soft, #edf1f5); }
.anh-p-counts { display: flex; flex-wrap: wrap; gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-p-counts li { color: var(--ink-soft, #4b5d70); }
.anh-p-counts strong { color: var(--ink, #0b1b2c); }
`;

	const SELECTIONS = {
		date: __( 'The saying for today, otherwise the one waiting longest', 'autonewshost' ),
		row: __( 'The one waiting longest', 'autonewshost' ),
		random: __( 'One of them, the same all day', 'autonewshost' ),
	};

	const DIALECTS = {
		at: __( 'Austrian', 'autonewshost' ),
		de: __( 'German', 'autonewshost' ),
		ch: __( 'Swiss', 'autonewshost' ),
	};

	const STYLES = {
		humorvoll: __( 'Good-humoured', 'autonewshost' ),
		derb: __( 'Rough', 'autonewshost' ),
	};

	/* Whether the app has the area "sendungen", where the shows are made. */
	const HAS_SHOWS = ( window.anhRedaktionSettings.areas || [] ).some( ( area ) => area.key === 'sendungen' );

	function when( at ) {
		if ( ! at ) {
			return __( 'Never', 'autonewshost' );
		}
		return new Date( at * 1000 ).toLocaleDateString( undefined, { dateStyle: 'medium' } );
	}

	/* The settings of one show, as a form. */
	function Settings( { id, loaded, reload } ) {
		const settings = loaded.data.settings;
		const offer = loaded.data.offer;
		const [ values, setValues ] = useState( settings );
		const [ busy, setBusy ] = useState( false );
		const edit = loaded.data.can.edit;

		useEffect( () => setValues( settings ), [ loaded ] );

		const change = ( name, value ) => setValues( { ...values, [ name ]: value } );
		const has = ( source ) => values.sources.includes( source );
		const toggle = ( source ) => change( 'sources', has( source ) ? values.sources.filter( ( entry ) => entry !== source ) : [ ...values.sources, source ] );

		async function save() {
			setBusy( true );
			try {
				await wp.apiFetch( { path: REST + '/' + id, method: 'POST', data: values } );
				api.notify( __( 'Saved.', 'autonewshost' ) );
				reload();
			} catch ( error ) {
				api.notify( error.message || __( 'Not saved.', 'autonewshost' ), 'error' );
			} finally {
				setBusy( false );
			}
		}

		const fields = [
			el(
				'fieldset',
				{ key: 'sources', className: 'anh-f-fieldset' },
				el( 'legend', null, __( 'Where the sayings may come from', 'autonewshost' ) ),
				el(
					'p',
					{ className: 'anh-f-help' },
					__( 'Tried in this order. A source that does not answer or has nothing free is followed by the next. A show without a saying says why in its script instead of going on air with an empty block.', 'autonewshost' )
				),
				offer.sources.map( ( source ) =>
					el( CheckboxControl, {
						key: source.id,
						label: source.label,
						checked: has( source.id ),
						disabled: ! edit,
						onChange: () => toggle( source.id ),
						__nextHasNoMarginBottom: true,
					} )
				),
				has( 'ai' ) &&
					el(
						'p',
						{ className: 'anh-f-help' },
						__( 'A saying a model writes is new wording, names nobody and waits in the collection until a person releases it. The episode says in words and in the picture that a model wrote it.', 'autonewshost' )
					)
			),
			el( SelectControl, {
				key: 'selection',
				label: __( 'Which saying of a source', 'autonewshost' ),
				value: values.selection,
				disabled: ! edit,
				options: offer.selection.map( ( id ) => ( { value: id, label: SELECTIONS[ id ] || id } ) ),
				onChange: ( value ) => change( 'selection', value ),
				__nextHasNoMarginBottom: true,
			} ),
			el( TextControl, {
				key: 'repeat_days',
				type: 'number',
				min: 1,
				max: 3650,
				label: __( 'Days a saying stays out after it ran', 'autonewshost' ),
				help: __( 'A saying with a fixed day may come again every year on that day. Never twice on one day.', 'autonewshost' ),
				value: String( values.repeat_days ),
				disabled: ! edit,
				onChange: ( value ) => change( 'repeat_days', Number( value ) ),
				__nextHasNoMarginBottom: true,
			} ),
			el( CheckboxControl, {
				key: 'explanation',
				label: __( 'One sentence of explanation after the saying', 'autonewshost' ),
				checked: Boolean( values.explanation ),
				disabled: ! edit,
				onChange: ( value ) => change( 'explanation', value ),
				__nextHasNoMarginBottom: true,
			} ),
			has( 'insult' ) &&
				el( Fragment, { key: 'dialect' }, el( SelectControl, {
					label: __( 'Dialect', 'autonewshost' ),
					value: values.dialect,
					disabled: ! edit,
					options: offer.dialects.map( ( id ) => ( { value: id, label: DIALECTS[ id ] || id } ) ),
					onChange: ( value ) => change( 'dialect', value ),
					__nextHasNoMarginBottom: true,
				} ), el( SelectControl, {
					label: __( 'Tone', 'autonewshost' ),
					value: values.style,
					disabled: ! edit,
					options: offer.styles.map( ( id ) => ( { value: id, label: STYLES[ id ] || id } ) ),
					onChange: ( value ) => change( 'style', value ),
					__nextHasNoMarginBottom: true,
				} ) ),
			has( 'insult' ) &&
				values.style === 'derb' &&
				el( CheckboxControl, {
					key: 'derb',
					label: __( 'I want the rough tone, and every saying of this source is released by a person before it runs', 'autonewshost' ),
					checked: Boolean( values.derb_confirmed ),
					disabled: ! edit,
					onChange: ( value ) => change( 'derb_confirmed', value ),
					__nextHasNoMarginBottom: true,
				} ),
		];

		return el(
			Section,
			{ title: __( 'Settings of this show', 'autonewshost' ), open: true },
			el( 'style', null, CSS ),
			fields,
			edit &&
				el(
					'p',
					{ className: 'anh-f-actions' },
					el( Button, { variant: 'primary', onClick: save, isBusy: busy, disabled: busy }, __( 'Save settings', 'autonewshost' ) )
				),
			! edit && el( 'p', { className: 'anh-f-help' }, __( 'You may look at these settings, but not change them.', 'autonewshost' ) )
		);
	}

	/* A card of the page that can be opened and closed. */
	function Section( { title, state, open, children } ) {
		const head = [ el( 'h2', { key: 'title' }, title ), state && el( 'span', { key: 'state' }, state ) ];
		return el(
			'details',
			{ className: 'anh-s-card', open },
			el( 'summary', { className: 'anh-s-head' }, head ),
			el( 'div', { className: 'anh-s-body' }, children )
		);
	}

	/* One saying of the collection, with its release. */
	function Row( { row, can, onChanged } ) {
		const [ busy, setBusy ] = useState( false );

		async function send( data ) {
			setBusy( true );
			try {
				const answer = await wp.apiFetch( { path: REST + '/sammlung/' + row.id, method: 'POST', data } );
				api.notify( answer.approved ? __( 'Released.', 'autonewshost' ) : __( 'Taken back.', 'autonewshost' ) );
				onChanged();
			} catch ( error ) {
				api.notify( error.message || __( 'Not changed.', 'autonewshost' ), 'error' );
			} finally {
				setBusy( false );
			}
		}

		return el(
			'li',
			{ className: 'anh-p-row' + ( row.blocked ? ' is-blocked' : '' ) },
			el(
				'p',
				null,
				el( 'span', { className: 'anh-p-tag' }, row.origin || row.source ),
				row.text,
				el(
					'small',
					null,
					sprintf(
						/* translators: 1: date of a fixed day or a dash, 2: when the saying last ran. */
						__( 'Fixed day: %1$s · Last on air: %2$s', 'autonewshost' ),
						row.day || '–',
						when( row.used_at )
					)
				)
			),
			can &&
				el(
					Fragment,
					null,
					row.approved
						? el( Button, { variant: 'secondary', isBusy: busy, disabled: busy, onClick: () => send( { approved: false } ) }, __( 'Take the release back', 'autonewshost' ) )
						: el( Button, { variant: 'primary', isBusy: busy, disabled: busy, onClick: () => send( { approved: true } ) }, __( 'Release', 'autonewshost' ) ),
					el(
						Button,
						{ variant: 'tertiary', isDestructive: ! row.blocked, isBusy: busy, disabled: busy, onClick: () => send( { blocked: ! row.blocked } ) },
						row.blocked ? __( 'Use again', 'autonewshost' ) : __( 'Take out of use', 'autonewshost' )
					)
				)
		);
	}

	/* The collection, with the filter of the sources. */
	function Collection( { id, loaded } ) {
		const [ source, setSource ] = useState( '' );
		const stock = api.useData( REST + '/' + id + '/vorrat' + ( source ? '?quelle=' + encodeURIComponent( source ) : '' ) );

		if ( stock.loading && ! stock.data ) {
			return el( api.Loading );
		}
		if ( stock.error ) {
			return el( api.Failure, { error: stock.error, retry: stock.reload } );
		}
		const can = loaded.data.can.edit;
		const rows = stock.data.sayings || [];
		return el(
			Section,
			{ title: __( 'Collection', 'autonewshost' ), state: sprintf( /* translators: %d: number of sayings. */ __( '%d sayings', 'autonewshost' ), stock.data.total ) },
			stock.data.waiting > 0 &&
				el(
					'p',
					{ className: 'anh-p-wait' },
					sprintf(
						/* translators: %d: number of sayings that wait for a person. */
						__( '%d sayings wait for a person to release them.', 'autonewshost' ),
						stock.data.waiting
					)
				),
			el( SelectControl, {
				label: __( 'Only one source', 'autonewshost' ),
				value: source,
				options: [ { value: '', label: __( 'All sources', 'autonewshost' ) }, ...loaded.data.offer.sources.map( ( entry ) => ( { value: entry.id, label: entry.label } ) ) ],
				onChange: setSource,
				__nextHasNoMarginBottom: true,
			} ),
			rows.length === 0 && el( 'p', null, __( 'Nothing in the collection yet.', 'autonewshost' ) ),
			rows.length > 0 &&
				el(
					'ul',
					{ className: 'anh-p-stock' },
					rows.map( ( row ) => el( Row, { key: row.id, row, can, onChanged: stock.reload } ) )
				)
		);
	}

	/* What one import holds: a text, a CSV file or a fortune file. */
	function Import( { id, loaded, onDone } ) {
		const [ format, setFormat ] = useState( 'text' );
		const [ file, setFile ] = useState( '' );
		const [ kind, setKind ] = useState( 'proverb' );
		const [ origin, setOrigin ] = useState( '' );
		const [ rights, setRights ] = useState( '' );
		const [ approved, setApproved ] = useState( false );
		const [ busy, setBusy ] = useState( false );

		if ( ! loaded.data.can.edit ) {
			return null;
		}

		async function send() {
			setBusy( true );
			try {
				const answer = await wp.apiFetch( {
					path: REST + '/' + id + '/import',
					method: 'POST',
					data: { file, format, kind, origin, rights, approved, source: 'fortune' === format ? 'fortune' : 'list' },
				} );
				api.notify(
					sprintf(
						/* translators: 1: number of new sayings, 2: number of sayings the collection already had. */
						__( 'Taken over: %1$d new, %2$d already there.', 'autonewshost' ),
						answer.added,
						answer.known
					)
				);
				setFile( '' );
				onDone();
			} catch ( error ) {
				api.notify( error.message || __( 'Not taken over.', 'autonewshost' ), 'error' );
			} finally {
				setBusy( false );
			}
		}

		const formats = {
			text: __( 'One saying per line', 'autonewshost' ),
			csv: __( 'CSV: text, day (MM-DD), explanation', 'autonewshost' ),
			fortune: __( 'A fortune file, entries separated by a line with %', 'autonewshost' ),
		};

		const kinds = {
			proverb: __( 'Proverb', 'autonewshost' ),
			bauernregel: __( 'Farm rule', 'autonewshost' ),
			fortune: __( 'Old collection', 'autonewshost' ),
		};

		return el(
			Section,
			{ title: __( 'Take over a file', 'autonewshost' ) },
			el(
				'p',
				{ className: 'anh-f-help' },
				__( 'Only text you may use. The rights of use belong to the whole file, so they are entered once. Nothing goes on air without them.', 'autonewshost' )
			),
			el( SelectControl, {
				label: __( 'Form of the file', 'autonewshost' ),
				value: format,
				options: Object.keys( formats ).map( ( value ) => ( { value, label: formats[ value ] } ) ),
				onChange: setFormat,
				__nextHasNoMarginBottom: true,
			} ),
			el( SelectControl, {
				label: __( 'What the sayings are', 'autonewshost' ),
				value: kind,
				options: Object.keys( kinds ).map( ( value ) => ( { value, label: kinds[ value ] } ) ),
				onChange: setKind,
				__nextHasNoMarginBottom: true,
			} ),
			el( TextControl, {
				label: __( 'Where the sayings come from', 'autonewshost' ),
				value: origin,
				onChange: setOrigin,
				__nextHasNoMarginBottom: true,
			} ),
			el( TextareaControl, {
				label: __( 'Rights of use', 'autonewshost' ),
				help: __( 'For example: own collection, all rights with the publisher. The sentence stands in the collection and in the review of the episode.', 'autonewshost' ),
				value: rights,
				onChange: setRights,
				rows: 2,
				__nextHasNoMarginBottom: true,
			} ),
			el( TextareaControl, {
				label: __( 'The file', 'autonewshost' ),
				value: file,
				onChange: setFile,
				rows: 8,
				__nextHasNoMarginBottom: true,
			} ),
			el( CheckboxControl, {
				label: __( 'Release every saying of this file at once', 'autonewshost' ),
				help: __( 'Leave it off and a person releases every saying in the collection first.', 'autonewshost' ),
				checked: approved,
				onChange: setApproved,
				__nextHasNoMarginBottom: true,
			} ),
			el(
				'p',
				{ className: 'anh-f-actions' },
				el( Button, { variant: 'primary', onClick: send, isBusy: busy, disabled: busy || ! file.trim() || ! rights.trim() }, __( 'Take over', 'autonewshost' ) )
			)
		);
	}

	/* One show of this type: settings, collection and import. */
	function Show( { id } ) {
		const loaded = api.useData( REST + '/' + id );

		if ( loaded.loading && ! loaded.data ) {
			return el( api.Loading );
		}
		if ( loaded.error ) {
			return el( api.Failure, { error: loaded.error, retry: loaded.reload } );
		}
		const counts = loaded.data.stock.counts;
		const used = loaded.data.stock.used;
		return el(
			Fragment,
			null,
			el( api.Header, {
				title: loaded.data.show.title,
				intro: __( 'Saying of the day', 'autonewshost' ),
				back: { href: api.link( AREA ), label: __( 'All shows with sayings', 'autonewshost' ) },
			} ),
			el( 'style', null, CSS ),
			el(
				'ul',
				{ className: 'anh-p-counts' },
				Object.keys( counts ).map( ( source ) =>
					el(
						'li',
						{ key: source },
						el( 'strong', null, String( counts[ source ] ) ),
						' ',
						( loaded.data.offer.sources.find( ( entry ) => entry.id === source ) || { label: source } ).label
					)
				),
				el( 'li', null, __( 'Last on air:', 'autonewshost' ), ' ', el( 'strong', null, used && used.id ? used.text : __( 'nothing yet', 'autonewshost' ) ) )
			),
			el( Settings, { id, loaded, reload: loaded.reload } ),
			el( Collection, { id, loaded } ),
			el( Import, { id, loaded, onDone: loaded.reload } )
		);
	}

	/* The shows of this type; every other show type is not ours. */
	function List( { newsroom } ) {
		const shows = api.useData( SHOWS + '&newsroom=' + newsroom );

		if ( shows.loading && ! shows.data ) {
			return el( api.Loading );
		}
		if ( shows.error ) {
			return el( api.Failure, { error: shows.error, retry: shows.reload } );
		}
		const mine = ( shows.data || [] ).filter( ( show ) => show.format === KIND );
		return el(
			Fragment,
			null,
			el( api.Header, {
				title: __( 'Sayings of the day', 'autonewshost' ),
				intro: __( 'A show type without news: one saying per episode, with its origin, and every saying released by a person.', 'autonewshost' ),
			} ),
			el( 'style', null, CSS ),
			mine.length === 0 &&
				el(
					'p',
					null,
					__( 'No show of this type yet.', 'autonewshost' ),
					' ',
					HAS_SHOWS && api.link( 'sendungen', 'neu' ) && el( Button, { variant: 'primary', href: api.link( 'sendungen', 'neu' ) }, __( 'Add show', 'autonewshost' ) )
				),
			mine.length > 0 &&
				el( api.List, {
					label: __( 'Shows with sayings', 'autonewshost' ),
					rows: mine,
					href: ( show ) => api.link( AREA, show.id ),
					columns: [
						{ key: 'title', label: __( 'Title', 'autonewshost' ) },
						{ key: 'active', label: __( 'State', 'autonewshost' ), render: ( show ) => ( show.active ? __( 'Active', 'autonewshost' ) : __( 'Deactivated', 'autonewshost' ) ) },
					],
				} )
		);
	}

	function Area( { newsroom, path } ) {
		const id = Number( path[ 0 ] || 0 );
		return id > 0 ? el( Show, { id } ) : el( List, { newsroom } );
	}

	api.register( AREA, Area );
}( window.wp, window.anhRedaktion ) );
