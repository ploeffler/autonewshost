/*
 * The weather report: the settings of one show of this type and a look at what the service says now.
 * An area of the newsroom workspace.
 *
 *   GET  /wetter/<show>            settings, the places to choose from, what the last report said
 *   POST /wetter/<show>            saves the places and the days
 *   GET  /wetter/<show>/vorschau   what the service says now, for a look before the episode
 *
 * The settings belong to the show, so two weather reports may cover different parts of the country.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl } = wp.components;
	const { __, sprintf } = wp.i18n;

	const AREA = 'wetter';
	const REST = '/autonewshost/v1/wetter';
	const SHOWS = '/autonewshost/v1/sendungen?per_page=100';
	const KIND = 'weather';

	const CSS = `
.anh-w-places { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 0; padding: 0; list-style: none; }
.anh-w-places li { min-width: 180px; }
.anh-w-table { width: 100%; border-collapse: collapse; }
.anh-w-table th, .anh-w-table td { padding: 6px 8px; border-bottom: 1px solid var(--soft, #edf1f5); text-align: left; }
.anh-w-wait { padding: 10px 12px; border-left: 4px solid var(--warn, #a86b00); background: var(--soft, #edf1f5); }
`;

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

	/* The places and the days of one show. */
	function Settings( { id, loaded, reload } ) {
		const settings = loaded.data.settings;
		const offer = loaded.data.offer;
		const edit = loaded.data.can.edit;
		const [ values, setValues ] = useState( settings );
		const [ busy, setBusy ] = useState( false );

		useEffect( () => setValues( settings ), [ loaded ] );

		const has = ( place ) => values.places.includes( place );
		const toggle = ( place ) => setValues( { ...values, places: has( place ) ? values.places.filter( ( entry ) => entry !== place ) : [ ...values.places, place ] } );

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

		return el(
			Section,
			{ title: __( 'Places of this show', 'autonewshost' ), open: true },
			el( 'style', null, CSS ),
			el(
				'p',
				{ className: 'anh-f-help' },
				__( 'The report speaks about these places, in this order. Every place costs one request to the service; twelve are the most.', 'autonewshost' )
			),
			el(
				'ul',
				{ className: 'anh-w-places' },
				offer.places.map( ( place ) =>
					el( 'li', { key: place.id }, el( CheckboxControl, {
						label: place.name,
						checked: has( place.id ),
						disabled: ! edit,
						onChange: () => toggle( place.id ),
						__nextHasNoMarginBottom: true,
					} ) )
				)
			),
			el( SelectControl, {
				label: __( 'Days on the board', 'autonewshost' ),
				help: __( 'The board shows the days after today, so long as the service has complete data for them.', 'autonewshost' ),
				value: String( values.days ),
				disabled: ! edit,
				options: offer.days.map( ( days ) => ( { value: String( days ), label: sprintf( /* translators: %d: number of days. */ __( '%d days', 'autonewshost' ), days ) } ) ),
				onChange: ( value ) => setValues( { ...values, days: Number( value ) } ),
				__nextHasNoMarginBottom: true,
			} ),
			edit &&
				el(
					'p',
					{ className: 'anh-f-actions' },
					el( Button, { variant: 'primary', onClick: save, isBusy: busy, disabled: busy }, __( 'Save settings', 'autonewshost' ) )
				),
			! edit && el( 'p', { className: 'anh-f-help' }, __( 'You may look at these settings, but not change them.', 'autonewshost' ) )
		);
	}

	/* What the service says now: the map of today and the board of the next days. */
	function Preview( { id } ) {
		const [ round, setRound ] = useState( 0 );
		const [ data, setData ] = useState( null );
		const [ busy, setBusy ] = useState( false );

		useEffect( () => {
			let alive = true;
			setBusy( true );
			wp.apiFetch( { path: REST + '/' + id + '/vorschau' } )
				.then( ( answer ) => alive && setData( answer ) )
				.catch( ( error ) => alive && api.notify( error.message || __( 'The service did not answer.', 'autonewshost' ), 'error' ) )
				.finally( () => alive && setBusy( false ) );
			return () => { alive = false; };
		}, [ id, round ] );

		const rows = ( data && data.places ) || [];
		const days = ( data && data.days ) || [];

		return el(
			Section,
			{ title: __( 'What the service says now', 'autonewshost' ), state: data && data.service },
			data &&
				data.errors &&
				data.errors.length > 0 &&
				el( 'p', { className: 'anh-w-wait' }, data.errors.join( ' ' ) ),
			rows.length === 0 && el( 'p', null, __( 'No values yet.', 'autonewshost' ) ),
			rows.length > 0 &&
				el(
					'table',
					{ className: 'anh-w-table' },
					el( 'thead', null, el( 'tr', null, [ __( 'Place', 'autonewshost' ), __( 'Now', 'autonewshost' ), __( 'High', 'autonewshost' ), __( 'Low', 'autonewshost' ), __( 'Rain', 'autonewshost' ), __( 'Wind', 'autonewshost' ) ].map( ( label ) => el( 'th', { key: label }, label ) ) ) ),
					el(
						'tbody',
						null,
						rows.map( ( row ) =>
							el(
								'tr',
								{ key: row.name },
								el( 'td', null, row.name ),
								el( 'td', null, row.temp + ' °C' ),
								el( 'td', null, row.tmax === null ? '–' : row.tmax + ' °C' ),
								el( 'td', null, row.tmin === null ? '–' : row.tmin + ' °C' ),
								el( 'td', null, row.rain === null ? '–' : row.rain + ' l/m²' ),
								el( 'td', null, row.wind === null ? '–' : row.wind + ' km/h' )
							)
						)
					)
				),
			days.length > 0 &&
				el(
					'ul',
					null,
					days.map( ( day ) =>
						el( 'li', { key: day.date }, sprintf( /* translators: 1: day, 2: high, 3: low. */ __( '%1$s: up to %2$s degrees, down to %3$s degrees', 'autonewshost' ), day.label, day.tmax, day.tmin ) )
					)
				),
			data && data.license && el( 'p', { className: 'anh-f-help' }, data.license ),
			el( 'p', { className: 'anh-f-actions' }, el( Button, { variant: 'secondary', isBusy: busy, disabled: busy, onClick: () => setRound( ( value ) => value + 1 ) }, __( 'Ask again', 'autonewshost' ) ) )
		);
	}

	/* One show of this type. */
	function Show( { id } ) {
		const loaded = api.useData( REST + '/' + id );

		if ( loaded.loading && ! loaded.data ) {
			return el( api.Loading );
		}
		if ( loaded.error ) {
			return el( api.Failure, { error: loaded.error, retry: loaded.reload } );
		}
		const last = loaded.data.last;
		return el(
			Fragment,
			null,
			el( api.Header, {
				title: loaded.data.show.title,
				intro: __( 'Weather report', 'autonewshost' ),
				back: { href: api.link( AREA ), label: __( 'All weather reports', 'autonewshost' ) },
			} ),
			el( 'style', null, CSS ),
			last.time > 0 && el( 'p', { className: 'anh-f-help' }, sprintf( /* translators: 1: service, 2: blocks. */ __( 'The last report came from %1$s, with %2$s blocks.', 'autonewshost' ), last.service, last.blocks ) ),
			el( Settings, { id, loaded, reload: loaded.reload } ),
			el( Preview, { id } )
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
				title: __( 'Weather reports', 'autonewshost' ),
				intro: __( 'A show type without news: the forecast of the chosen places, hour by hour from a free service, with the map of today and the board of the next days.', 'autonewshost' ),
			} ),
			el( 'style', null, CSS ),
			mine.length === 0 && el( 'p', null, __( 'No show of this type yet.', 'autonewshost' ) ),
			mine.length > 0 &&
				el( api.List, {
					label: __( 'Shows with a weather report', 'autonewshost' ),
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
