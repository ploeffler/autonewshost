/* Area "Analytics" of the newsroom workspace: costs, episodes, calls and source quality of one period. */
( function ( wp, api ) {
	const { createElement: el, useState } = wp.element;
	const { SelectControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Header, List, Loading, Failure } = api;
	const BASE = '/autonewshost/v1/auswertung/';
	const PER_PAGE = 10;

	const STACK = { display: 'flex', flexDirection: 'column', gap: '12px' };

	/*
	 * Calls are counted for 31 days, source quality is prepared every night for 7, 30 and 90 days.
	 * Where a period is not available, the section uses the closest one and says so.
	 */
	const PERIODS = {
		today: { label: __( 'Today', 'autonewshost' ), calls: 1, sources: 7 },
		'7d': { label: __( 'Last 7 days', 'autonewshost' ), calls: 7, sources: 7 },
		month: { label: __( 'This month', 'autonewshost' ), calls: 30, sources: 30 },
		'30d': { label: __( 'Last 30 days', 'autonewshost' ), calls: 30, sources: 30 },
		'90d': { label: __( 'Last 90 days', 'autonewshost' ), calls: 30, sources: 90 },
		'365d': { label: __( 'Last 12 months', 'autonewshost' ), calls: 30, sources: 90 },
	};

	/* Kept while the workspace is open: another newsroom starts the area again. */
	const chosen = { period: 'month', all: false, sort: 'articles' };

	const locale = document.documentElement.lang || undefined;
	const number = ( value, digits = 0 ) => new Intl.NumberFormat( locale, { minimumFractionDigits: digits, maximumFractionDigits: digits } ).format( value );
	const money = ( micro, currency ) => number( micro / 1000000, 2 ) + ' ' + currency;
	const share = ( value ) => ( value === null ? __( 'too little data', 'autonewshost' ) : number( value * 100, 1 ) + ' %' );

	function days( count ) {
		/* translators: %d: number of days. */
		return count === 1 ? __( 'Today', 'autonewshost' ) : sprintf( __( 'Last %d days', 'autonewshost' ), count );
	}

	function unpriced( calls ) {
		/* translators: %d: number of calls. */
		return sprintf( _n( '%d call without known costs', '%d calls without known costs', calls, 'autonewshost' ), calls );
	}

	/* Amounts of all currencies { USD: micro }, and how many calls have no known price. */
	function amounts( costs, withoutPrice ) {
		const parts = Object.entries( costs ).map( ( [ currency, micro ] ) => money( micro, currency ) );
		if ( withoutPrice ) {
			parts.push( unpriced( withoutPrice ) );
		}
		return parts.join( ', ' ) || '–';
	}

	/* Times are those of the website, like in the schedules. */
	function formatter( timeZone ) {
		const options = { dateStyle: 'short', timeStyle: 'short' };
		let format;
		try {
			format = new Intl.DateTimeFormat( locale, { ...options, timeZone } );
		} catch ( error ) {
			// Older browsers do not know offsets such as +02:00.
			format = new Intl.DateTimeFormat( locale, options );
		}
		return ( seconds ) => format.format( new Date( seconds * 1000 ) );
	}

	function Section( { title, intro, children } ) {
		return el( 'section', { style: STACK, 'aria-label': title }, el( 'h2', null, title ), intro && el( 'p', { className: 'anh-r-sub' }, intro ), children );
	}

	function Choice( { label, options, value, onChange } ) {
		return el(
			'div',
			{ className: 'anh-r-newsroom', role: 'group', 'aria-label': label },
			el( 'span', { 'aria-hidden': true }, label ),
			el(
				'div',
				{ className: 'anh-r-choice' },
				options.map( ( option ) => el( 'button', { key: String( option.value ), type: 'button', 'aria-pressed': option.value === value, onClick: () => onChange( option.value ) }, option.label ) )
			)
		);
	}

	/* Rows of the report, one per key and currency, as one row per key. */
	function byKey( rows ) {
		const sums = new Map();
		rows.forEach( ( row ) => {
			const sum = sums.get( row.key ) || { id: row.key, calls: 0, costs: {}, unpriced: 0 };
			sum.calls += row.calls;
			if ( row.currency ) {
				sum.costs[ row.currency ] = row.cost_micro;
			} else {
				sum.unpriced += row.calls;
			}
			sums.set( row.key, sum );
		} );
		return [ ...sums.values() ];
	}

	const costColumns = () => [
		{ key: 'costs', label: __( 'Costs', 'autonewshost' ), render: ( row ) => amounts( row.costs, row.unpriced ) },
		{ key: 'calls', label: __( 'Calls', 'autonewshost' ), render: ( row ) => number( row.calls ) },
	];

	function showName( shows, id ) {
		if ( shows[ id ] ) {
			return shows[ id ];
		}
		return Number( id ) ? __( 'Deleted show', 'autonewshost' ) + ' #' + id : __( 'Without a show', 'autonewshost' );
	}

	function Total( { total } ) {
		const calls = total.reduce( ( sum, row ) => sum + row.calls, 0 );
		const priced = total.filter( ( row ) => row.currency );
		const open = total.find( ( row ) => ! row.currency );
		return el(
			'div',
			null,
			el(
				'p',
				{ style: { fontSize: '34px', lineHeight: 1.2, fontWeight: 800 } },
				priced.length ? priced.map( ( row ) => money( row.cost_micro, row.currency ) ).join( ' + ' ) : __( 'No known costs', 'autonewshost' )
			),
			el(
				'p',
				{ className: 'anh-r-sub' },
				/* translators: %s: number of calls. */
				[ sprintf( _n( '%s call', '%s calls', calls, 'autonewshost' ), number( calls ) ), open && unpriced( open.calls ) ].filter( Boolean ).join( ' · ' )
			)
		);
	}

	function Costs( { data } ) {
		const purposes = {
			script_story: __( 'Writing the stories', 'autonewshost' ),
			approval_review: __( 'Second virtual review', 'autonewshost' ),
			episode: __( 'Rendering', 'autonewshost' ),
		};
		if ( ! data.total.length ) {
			return el( Section, { title: __( 'Costs of the shows', 'autonewshost' ) }, el( 'p', { className: 'anh-r-empty' }, __( 'No calls in this period.', 'autonewshost' ) ) );
		}
		return el(
			wp.element.Fragment,
			null,
			el( Section, { title: __( 'Costs of the shows', 'autonewshost' ) }, el( Total, { total: data.total } ) ),
			el(
				Section,
				{ title: __( 'Costs by show', 'autonewshost' ) },
				el( List, {
					label: __( 'Costs by show', 'autonewshost' ),
					columns: [ { key: 'show', label: __( 'Show', 'autonewshost' ), render: ( row ) => showName( data.shows, row.id ) }, ...costColumns() ],
					rows: byKey( data.by_show ),
				} )
			),
			el(
				Section,
				{ title: __( 'Costs by purpose', 'autonewshost' ) },
				el( List, {
					label: __( 'Costs by purpose', 'autonewshost' ),
					columns: [ { key: 'purpose', label: __( 'Purpose', 'autonewshost' ), render: ( row ) => purposes[ row.id ] || row.id || '–' }, ...costColumns() ],
					rows: byKey( data.by_purpose ),
				} )
			)
		);
	}

	function Preview( { data } ) {
		const title = __( 'Preview of the next runs', 'autonewshost' );
		const time = formatter( data.timezone );
		const expected = ( runs ) => ( row ) => ( row.average_micro === null ? __( 'unknown', 'autonewshost' ) : money( row.average_micro * row[ runs ], 'USD' ) );
		function state( row ) {
			if ( row.paused ) {
				return __( 'Paused: limit reached', 'autonewshost' );
			}
			return row.exceeds ? __( 'Will reach a limit', 'autonewshost' ) : __( 'Runs', 'autonewshost' );
		}
		return el(
			Section,
			{ title, intro: __( 'Estimate from the AI costs of the last 30 days, whatever period is chosen. Breaking news is not planned and therefore not included.', 'autonewshost' ) },
			el( List, {
				label: title,
				columns: [
					{ key: 'show', label: __( 'Show', 'autonewshost' ), render: ( row ) => showName( data.shows, row.show_id ) },
					{ key: 'next', label: __( 'Next run', 'autonewshost' ), render: ( row ) => ( row.next ? time( row.next ) : __( 'not scheduled', 'autonewshost' ) ) },
					{ key: 'day', label: __( 'Expected in 24 hours', 'autonewshost' ), render: expected( 'runs_day' ) },
					{ key: 'month', label: __( 'Expected until month end', 'autonewshost' ), render: expected( 'runs_month' ) },
					{ key: 'state', label: __( 'State', 'autonewshost' ), render: state },
				],
				rows: data.forecast.map( ( row ) => ( { ...row, id: row.show_id } ) ),
				empty: __( 'No active shows.', 'autonewshost' ),
			} )
		);
	}

	/* A section that loads its own data. children( data, result ) shows it. */
	function Loaded( { result, children } ) {
		if ( result.error ) {
			// The newsdesk rests: nothing to try again.
			return result.error.data && result.error.data.status === 503
				? el( 'p', { className: 'anh-r-empty' }, result.error.message )
				: el( Failure, { error: result.error, retry: result.reload } );
		}
		return result.data ? children( result.data, result ) : el( Loading );
	}

	function Episodes( { period, query } ) {
		const [ page, setPage ] = useState( 1 );
		const result = api.useData( BASE + 'folgen?period=' + period + query + '&per_page=' + PER_PAGE + '&page=' + page );
		// Only statistics tools of the site count views; without one there is no column.
		const views = ( rows ) =>
			rows.some( ( row ) => row.views !== null )
				? [ { key: 'views', label: __( 'Views', 'autonewshost' ), render: ( row ) => ( row.views === null ? __( 'not available', 'autonewshost' ) : number( row.views ) ) } ]
				: [];
		const posts = ( row ) => ( row.failed_posts ? sprintf( /* translators: 1: posts sent, 2: posts failed. */ __( '%1$d, failed: %2$d', 'autonewshost' ), row.posts, row.failed_posts ) : row.posts );
		return el(
			Section,
			{
				title: __( 'Episodes', 'autonewshost' ),
				intro: __( 'Episodes that were due in the period, with the costs of their whole life. The sum can therefore differ from the costs above.', 'autonewshost' ),
			},
			el( Loaded, { result }, ( data ) => {
				const time = formatter( data.timezone );
				const names = Object.fromEntries( data.by_show.map( ( row ) => [ row.show_id, row.show ] ) );
				return el(
					wp.element.Fragment,
					null,
					data.by_show.length > 0 &&
						el( List, {
							label: __( 'Episodes by show', 'autonewshost' ),
							columns: [
								{ key: 'show', label: __( 'Show', 'autonewshost' ), render: ( row ) => showName( names, row.show_id ) },
								{ key: 'episodes', label: __( 'Episodes', 'autonewshost' ) },
								{ key: 'published', label: __( 'Published', 'autonewshost' ) },
								...views( data.by_show ),
								{ key: 'average', label: __( 'Average per episode', 'autonewshost' ), render: ( row ) => amounts( row.average, 0 ) },
								{ key: 'posts', label: __( 'Posts sent', 'autonewshost' ), render: posts },
								{ key: 'failed_jobs', label: __( 'Jobs failed', 'autonewshost' ) },
							],
							rows: data.by_show.map( ( row ) => ( { ...row, id: row.show_id } ) ),
						} ),
					data.by_show.length > 0 && el( 'h3', { style: { margin: 0 } }, __( 'Newest episodes', 'autonewshost' ) ),
					el( List, {
						label: __( 'Newest episodes', 'autonewshost' ),
						columns: [
							{
								key: 'episode',
								label: __( 'Episode', 'autonewshost' ),
								render: ( row ) => el( 'a', { href: api.link( 'sendungen', 'folgen', row.id ) }, showName( names, row.show_id ) + ' · ' + time( row.time ) ),
							},
							{ key: 'published', label: __( 'Published', 'autonewshost' ), render: ( row ) => ( row.published ? __( 'Yes', 'autonewshost' ) : __( 'No', 'autonewshost' ) ) },
							...views( data.by_show ),
							{ key: 'costs', label: __( 'Costs', 'autonewshost' ), render: ( row ) => amounts( row.costs, row.unpriced ) },
							{ key: 'posts', label: __( 'Posts sent', 'autonewshost' ), render: posts },
							{ key: 'failed_jobs', label: __( 'Jobs failed', 'autonewshost' ) },
						],
						rows: data.episodes,
						empty: __( 'No episodes in this period.', 'autonewshost' ),
						page,
						pages: result.pages,
						onPage: setPage,
					} )
				);
			} )
		);
	}

	function Calls( { period } ) {
		const count = PERIODS[ period ].calls;
		const result = api.useData( BASE + 'abrufe?days=' + count );
		return el(
			Section,
			{
				/* translators: %s: period such as "Last 30 days". */
				title: sprintf( __( 'Calls of all connections: %s', 'autonewshost' ), days( count ) ),
				intro: __( 'Counted for the whole website, checks of the stories included. The calls of the shows are also part of the costs above. Days begin at 0:00 UTC.', 'autonewshost' ),
			},
			el( Loaded, { result }, ( data ) => {
				const rows = Object.entries( data.connections ).map( ( [ id, row ] ) => ( { ...row, id } ) );
				const sum = rows.reduce( ( all, row ) => ( { calls: all.calls + row.calls, usd: all.usd + row.usd, tokens: all.tokens + row.tokens } ), { calls: 0, usd: 0, tokens: 0 } );
				return el( List, {
					label: __( 'Calls by connection', 'autonewshost' ),
					columns: [
						{ key: 'name', label: __( 'Connection', 'autonewshost' ), render: ( row ) => row.name || data.names[ row.id ] || row.id },
						{ key: 'calls', label: __( 'Calls', 'autonewshost' ), render: ( row ) => number( row.calls ) },
						{ key: 'tokens', label: __( 'Tokens', 'autonewshost' ), render: ( row ) => number( row.tokens ) },
						{ key: 'usd', label: __( 'Costs', 'autonewshost' ), render: ( row ) => number( row.usd, 2 ) + ' USD' },
					],
					rows: rows.length > 1 ? [ ...rows, { ...sum, id: '|sum', name: __( 'Total', 'autonewshost' ) } ] : rows,
					empty: __( 'No calls in this period.', 'autonewshost' ),
				} );
			} )
		);
	}

	function lag( minutes ) {
		if ( minutes === null ) {
			return __( 'too little data', 'autonewshost' );
		}
		/* translators: %s: number of minutes. */
		return sprintf( __( '%s min', 'autonewshost' ), number( minutes ) );
	}

	function Sources( { period, query } ) {
		const [ page, setPage ] = useState( 1 );
		const [ sort, setSort ] = useState( chosen.sort );
		const count = PERIODS[ period ].sources;
		const order = sort === 'name' || sort === 'median_lag' ? 'asc' : 'desc';
		const result = api.useData( BASE + 'quellen?days=' + count + query + '&sort=' + sort + '&order=' + order + '&per_page=' + PER_PAGE + '&page=' + page );
		const columns = [
			{ key: 'name', label: __( 'Source', 'autonewshost' ) },
			{ key: 'articles', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.articles ) },
			{ key: 'hit_rate', label: __( 'Statements confirmed', 'autonewshost' ), render: ( row ) => share( row.hit_rate ) },
			{ key: 'copy_share', label: __( 'Same wording as others', 'autonewshost' ), render: ( row ) => share( row.copy_share ) },
			{ key: 'first_share', label: __( 'First to report', 'autonewshost' ), render: ( row ) => share( row.first_share ) },
			{ key: 'median_lag', label: __( 'Usual delay', 'autonewshost' ), render: ( row ) => lag( row.median_lag ) },
		];
		return el(
			Section,
			{
				/* translators: %s: period such as "Last 30 days". */
				title: sprintf( __( 'Source quality: %s', 'autonewshost' ), days( count ) ),
				intro: __( 'Key figures up to yesterday, not a judgement of the newsroom. A share is only shown from at least 20 cases.', 'autonewshost' ),
			},
			el(
				'div',
				{ className: 'anh-r-form', style: { maxWidth: '320px' } },
				el( SelectControl, {
					label: __( 'Sort by', 'autonewshost' ),
					value: sort,
					options: columns.map( ( column ) => ( { value: column.key, label: column.label } ) ),
					onChange: ( value ) => {
						chosen.sort = value;
						setSort( value );
						setPage( 1 );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			),
			el( Loaded, { result }, ( data ) =>
				el( List, {
					label: __( 'Source quality', 'autonewshost' ),
					columns,
					rows: data.map( ( row ) => ( { ...row, id: row.source_id } ) ),
					empty: __( 'No sources were counted in this period yet.', 'autonewshost' ),
					page,
					pages: result.pages,
					onPage: setPage,
				} )
			)
		);
	}

	function Analytics( { newsroom, newsrooms } ) {
		const [ period, setPeriod ] = useState( chosen.period );
		const [ all, setAll ] = useState( chosen.all );
		// With a single newsroom also count what belongs to no show, as far as the user may see it.
		const query = all || newsrooms.length < 2 ? '' : '&newsroom=' + newsroom;
		const costs = api.useData( BASE + 'kosten?period=' + period + query );
		const key = period + query;
		return el(
			wp.element.Fragment,
			null,
			el( Header, { title: __( 'Analytics', 'autonewshost' ) } ),
			el( Choice, {
				label: __( 'Period', 'autonewshost' ),
				options: Object.entries( PERIODS ).map( ( [ value, { label } ] ) => ( { value, label } ) ),
				value: period,
				onChange: ( value ) => {
					chosen.period = value;
					setPeriod( value );
				},
			} ),
			newsrooms.length > 1 &&
				el( Choice, {
					label: __( 'Numbers of', 'autonewshost' ),
					options: [
						{ value: false, label: __( 'This newsroom', 'autonewshost' ) },
						{ value: true, label: __( 'All newsrooms', 'autonewshost' ) },
					],
					value: all,
					onChange: ( value ) => {
						chosen.all = value;
						setAll( value );
					},
				} ),
			el( Loaded, { result: costs }, ( data ) => el( Costs, { data } ) ),
			costs.data && el( Preview, { data: costs.data } ),
			el( Episodes, { key: 'episodes' + key, period, query } ),
			costs.data && costs.data.site_calls && el( Calls, { period } ),
			el( Sources, { key: 'sources' + key, period, query } )
		);
	}

	api.register( 'auswertung', Analytics );
}( window.wp, window.anhRedaktion ) );
