/*
 * Area "Analytics" of the newsroom workspace: costs and episodes, and the evaluations of the sources
 * under '#/auswertung/<tab>'. Figures by connection, provider or model are only in the WordPress admin.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useRef, useState } = wp.element;
	const { Button, SelectControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Header, List, Loading, Failure } = api;
	const BASE = '/autonewshost/v1/auswertung/';
	const PER_PAGE = 10;

	const STACK = { display: 'flex', flexDirection: 'column', gap: '12px' };

	const STYLE = `
.anh-a-tabs { display: flex; flex-wrap: wrap; gap: 0 20px; border-bottom: 1px solid var(--line); }
.anh-r .anh-a-tabs a { display: flex; align-items: center; min-height: 44px; border-bottom: 3px solid transparent; color: var(--ink-soft); font-weight: 600; text-decoration: none; }
.anh-r .anh-a-tabs a[aria-current] { border-color: var(--link); color: var(--ink); }
.anh-a-filters { display: grid; grid-template-columns: repeat( auto-fit, minmax( 150px, 1fr ) ); gap: 12px; max-width: none; }
.anh-r-list th, .anh-r-list td { overflow-wrap: break-word; }
.anh-r .anh-a-open { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0; border: 0; background: none; color: var(--link); font: inherit; font-weight: inherit; text-align: start; cursor: pointer; }
.anh-a-open::before { content: '+'; width: 1ch; }
.anh-a-open[aria-expanded="true"]::before { content: '−'; }
.anh-a-part { display: block; padding-inline-start: 20px; }
.anh-a-bar { display: flex; flex-wrap: wrap; gap: 12px 24px; }
`;

	const PERIODS = {
		today: __( 'Today', 'autonewshost' ),
		'7d': __( 'Last 7 days', 'autonewshost' ),
		month: __( 'This month', 'autonewshost' ),
		'30d': __( 'Last 30 days', 'autonewshost' ),
		'90d': __( 'Last 90 days', 'autonewshost' ),
		'365d': __( 'Last 12 months', 'autonewshost' ),
	};

	/* The evaluations of the sources are prepared every night for these periods. */
	const DAYS = [ 7, 30, 90 ];

	const NO_FILTERS = { section: '', folder: '', country: '', language: '', genre: '' };

	/* Kept while the workspace is open: another newsroom or tab starts the area again. */
	const chosen = { period: 'month', days: 30, all: false, sort: 'articles', group: 'source', by: 'country', section: '', filters: NO_FILTERS };

	const locale = document.documentElement.lang || undefined;
	const number = ( value, digits = 0 ) => new Intl.NumberFormat( locale, { minimumFractionDigits: digits, maximumFractionDigits: digits } ).format( value );
	const money = ( micro, currency ) => number( micro / 1000000, 2 ) + ' ' + currency;
	const share = ( value ) => ( value === null ? __( 'too little data', 'autonewshost' ) : number( value * 100, 1 ) + ' %' );

	const lastDays = ( count ) => sprintf( /* translators: %d: number of days. */ __( 'Last %d days', 'autonewshost' ), count );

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

	function Section( { title, intro, action, children } ) {
		return el( 'section', { style: STACK, 'aria-label': title }, el( 'h2', null, title ), intro && el( 'p', { className: 'anh-r-sub' }, intro ), action, children );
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
			speech: __( 'Voices of the presenters', 'autonewshost' ),
			fal_image: __( 'Pictures from fal', 'autonewshost' ),
			anchor_test: __( 'Test videos of presenters', 'autonewshost' ),
			writing_help: __( 'Writing help', 'autonewshost' ),
			saying_writing: __( 'Sayings of the day', 'autonewshost' ),
			on_this_day_writing: __( 'On this day', 'autonewshost' ),
			partner_writing: __( 'Texts of partners', 'autonewshost' ),
			website_style: __( 'Style from the website', 'autonewshost' ),
			outfit_analysis: __( 'Outfits from a picture of clothes', 'autonewshost' ),
		};
		if ( ! data.total.length ) {
			return el( Section, { title: __( 'Costs of the shows', 'autonewshost' ) }, el( 'p', { className: 'anh-r-empty' }, __( 'No calls in this period.', 'autonewshost' ) ) );
		}
		return el(
			Fragment,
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

	/* Fetches a file with the rights of the user and lets the browser save it. */
	function Download( { path } ) {
		const [ busy, setBusy ] = useState( false );
		async function save() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			try {
				const file = await wp.apiFetch( { path } );
				const link = document.createElement( 'a' );
				link.href = window.URL.createObjectURL( new window.Blob( [ file.csv ], { type: 'text/csv;charset=utf-8' } ) );
				link.download = file.name;
				document.body.append( link );
				link.click();
				link.remove();
				setTimeout( () => window.URL.revokeObjectURL( link.href ), 60000 );
			} catch ( error ) {
				api.notify( error.message || __( 'The file could not be created.', 'autonewshost' ), 'error' );
			}
			setBusy( false );
		}
		return el( 'div', null, el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: save }, __( 'Download as CSV', 'autonewshost' ) ) );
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
				action: el( Download, { path: BASE + 'folgen/csv?period=' + period + query } ),
			},
			el( Loaded, { result }, ( data ) => {
				const time = formatter( data.timezone );
				const names = Object.fromEntries( data.by_show.map( ( row ) => [ row.show_id, row.show ] ) );
				return el(
					Fragment,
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

	const minutes = ( value ) => ( value === null ? __( 'too little data', 'autonewshost' ) : sprintf( /* translators: %s: number of minutes. */ __( '%s min', 'autonewshost' ), number( value ) ) );
	const sectionName = ( name ) => name || __( '(no section)', 'autonewshost' );
	const storyLink = ( row ) => el( 'a', { href: api.link( 'meldungen', row.id ) }, row.headline || '#' + row.id );
	const day = ( text ) => new Intl.DateTimeFormat( locale, { dateStyle: 'medium', timeZone: 'UTC' } ).format( new Date( text + 'T00:00:00Z' ) );

	function Select( { label, value, options, onChange } ) {
		return el( SelectControl, { label, value, options, onChange, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
	}

	/* What the figures cover. */
	function Covers( { data } ) {
		return el(
			'p',
			{ className: 'anh-r-sub' },
			/* translators: 1: first day, 2: last day. */
			sprintf( __( '%1$s to %2$s.', 'autonewshost' ), day( data.from ), day( data.to ) ),
			data.site && ' ' + __( 'Whole website, including what belongs to no newsroom.', 'autonewshost' )
		);
	}

	/* A list that is complete in the browser, shown in pages. */
	function Paged( { rows, ...props } ) {
		const [ page, setPage ] = useState( 1 );
		const pages = Math.max( 1, Math.ceil( rows.length / PER_PAGE ) );
		const current = Math.min( page, pages );
		return el( List, { ...props, rows: rows.slice( ( current - 1 ) * PER_PAGE, current * PER_PAGE ), page: current, pages, onPage: setPage } );
	}

	const sourceColumns = () => [
		{ key: 'name', label: __( 'Source', 'autonewshost' ) },
		{ key: 'articles', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.articles ) },
		{ key: 'full_share', label: __( 'Full text', 'autonewshost' ), render: ( row ) => share( row.full_share ) },
		{ key: 'hit_rate', label: __( 'Statements confirmed', 'autonewshost' ), render: ( row ) => share( row.hit_rate ) },
		{ key: 'copy_share', label: __( 'Same wording as others', 'autonewshost' ), render: ( row ) => share( row.copy_share ) },
		{ key: 'first_share', label: __( 'First to report', 'autonewshost' ), render: ( row ) => share( row.first_share ) },
		{ key: 'median_lag', label: __( 'Usual delay', 'autonewshost' ), render: ( row ) => minutes( row.median_lag ) },
	];

	/* Only for administrators: counts for the whole website what is otherwise counted at night. */
	function Calculate( { done } ) {
		const [ busy, setBusy ] = useState( false );
		async function run() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			try {
				await wp.apiFetch( { path: BASE + 'berechnen', method: 'POST' } );
				api.notify( __( 'The statistics are up to date.', 'autonewshost' ) );
				done();
			} catch ( error ) {
				api.notify( error.message || __( 'Something went wrong.', 'autonewshost' ), 'error' );
			}
			setBusy( false );
		}
		return el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: run }, __( 'Calculate statistics now', 'autonewshost' ) );
	}

	function Sources( { count, query } ) {
		const [ page, setPage ] = useState( 1 );
		const [ sort, setSort ] = useState( chosen.sort );
		const [ group, setGroup ] = useState( chosen.group );
		const [ open, setOpen ] = useState( [] );
		const [ filters, setFilters ] = useState( chosen.filters );
		const order = sort === 'name' || sort === 'median_lag' ? 'asc' : 'desc';
		const wanted = Object.entries( filters ).filter( ( [ , value ] ) => value ).map( ( [ name, value ] ) => '&' + name + '=' + encodeURIComponent( value ) ).join( '' );
		const path = '?days=' + count + query + wanted + '&sort=' + sort + '&order=' + order;
		const result = api.useData( BASE + 'quellen' + path + '&group=' + group + '&per_page=' + PER_PAGE + '&page=' + page );
		const labels = {
			section: [ __( 'Section', 'autonewshost' ), __( 'All sections', 'autonewshost' ) ],
			folder: [ __( 'Folder', 'autonewshost' ), __( 'All folders', 'autonewshost' ) ],
			country: [ __( 'Country', 'autonewshost' ), __( 'All countries', 'autonewshost' ) ],
			language: [ __( 'Language', 'autonewshost' ), __( 'All languages', 'autonewshost' ) ],
			genre: [ __( 'Type', 'autonewshost' ), __( 'All types', 'autonewshost' ) ],
		};
		const columns = sourceColumns();
		// The filters stay in place while another list loads.
		const last = useRef( null );
		last.current = result.data || last.current;
		const known = last.current;
		function filter( next ) {
			chosen.filters = next;
			setFilters( next );
			setPage( 1 );
		}
		function options( name ) {
			// A choice from another newsroom stays visible, so that it can be taken back.
			const values = [ ...new Set( [ ...known.options[ name ], filters[ name ] ] ) ].filter( Boolean );
			return [ { value: '', label: labels[ name ][ 1 ] }, ...values.map( ( value ) => ( { value, label: ( ( { genre: known.genres, folder: known.folders } )[ name ] || {} )[ value ] || value } ) ) ];
		}
		const link = ( row ) => el( 'a', { href: api.link( 'auswertung', 'quellen', row.source_id ) }, row.name );
		/* A domain with several sources opens them below itself, with the same figures. */
		function domainName( row ) {
			if ( row.part ) {
				return el( 'span', { className: 'anh-a-part' }, link( row ) );
			}
			if ( row.sources.length === 1 ) {
				return el( Fragment, null, link( row ), row.sources[ 0 ].name !== row.name && el( 'span', { className: 'anh-r-sub' }, ' ' + row.sources[ 0 ].name ) );
			}
			const isOpen = open.includes( row.source_id );
			return el(
				'button',
				{ type: 'button', className: 'anh-a-open', 'aria-expanded': isOpen, onClick: () => setOpen( isOpen ? open.filter( ( id ) => id !== row.source_id ) : [ ...open, row.source_id ] ) },
				/* translators: 1: domain, 2: number of sources. */
				sprintf( __( '%1$s (%2$d sources)', 'autonewshost' ), row.name, row.sources.length )
			);
		}
		const parts = ( row ) => ( group === 'domain' && row.sources.length > 1 && open.includes( row.source_id ) ? row.sources.map( ( source ) => ( { ...source, id: 's' + source.source_id, part: true } ) ) : [] );
		return el(
			Section,
			{
				title: __( 'Source quality', 'autonewshost' ),
				intro: __( 'Key figures, not a judgement of the newsroom. A share is only shown from at least 20 cases.', 'autonewshost' ),
			},
			el( Choice, {
				label: __( 'One row per', 'autonewshost' ),
				options: [
					{ value: 'source', label: __( 'Source', 'autonewshost' ) },
					{ value: 'domain', label: __( 'Domain', 'autonewshost' ) },
				],
				value: group,
				onChange: ( value ) => {
					chosen.group = value;
					setGroup( value );
					setPage( 1 );
				},
			} ),
			known &&
				el(
					'div',
					{ className: 'anh-r-form anh-a-filters' },
					Object.keys( labels ).map( ( name ) => el( Select, { key: name, label: labels[ name ][ 0 ], value: filters[ name ], options: options( name ), onChange: ( value ) => filter( { ...filters, [ name ]: value } ) } ) ),
					el( Select, {
						label: __( 'Sort by', 'autonewshost' ),
						value: sort,
						options: columns.map( ( column ) => ( { value: column.key, label: column.label } ) ),
						onChange: ( value ) => {
							chosen.sort = value;
							setSort( value );
							setPage( 1 );
						},
					} )
				),
			el( Loaded, { result }, ( data ) =>
				el(
					Fragment,
					null,
					el( Covers, { data } ),
					el(
						'p',
						{ className: 'anh-r-sub' },
						sprintf(
							/* translators: 1: number of sources, 2: number of reports, 3: number of statements. */
							__( 'Sources: %1$s, reports: %2$s, statements: %3$s.', 'autonewshost' ),
							number( data.volume.sources ),
							number( data.volume.articles ),
							number( data.volume.statements )
						),
						/* translators: %s: day. */
						data.counted && ' ' + sprintf( __( 'Counted up to %s.', 'autonewshost' ), day( data.counted ) )
					),
					el(
						'div',
						{ className: 'anh-r-actions' },
						wanted && el( Button, { variant: 'tertiary', onClick: () => filter( NO_FILTERS ) }, __( 'Remove filters', 'autonewshost' ) ),
						el( Download, { path: BASE + 'quellen/csv' + path } ),
						data.calculate && el( Calculate, { done: result.reload } )
					),
					el( List, {
						label: __( 'Source quality', 'autonewshost' ),
						columns: [ group === 'domain' ? { key: 'name', label: __( 'Domain', 'autonewshost' ), render: domainName } : { ...columns[ 0 ], render: link }, ...columns.slice( 1 ) ],
						rows: data.sources.flatMap( ( row ) => [ { ...row, id: row.source_id }, ...parts( row ) ] ),
						empty: wanted ? __( 'No source matches the filters.', 'autonewshost' ) : __( 'No sources were counted in this period yet.', 'autonewshost' ),
						page,
						pages: result.pages,
						onPage: setPage,
					} )
				)
			)
		);
	}

	function Partners( { title, rows } ) {
		return el(
			Fragment,
			null,
			el( 'h3', { style: { margin: 0 } }, title ),
			el( List, {
				label: title,
				columns: [
					{ key: 'name', label: __( 'Source', 'autonewshost' ), render: ( row ) => row.name || __( 'Sources of other newsrooms', 'autonewshost' ) },
					{ key: 'n', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.n ) },
					...( rows.some( ( row ) => 'share' in row ) ? [ { key: 'share', label: __( 'Share', 'autonewshost' ), render: ( row ) => share( row.share ) } ] : [] ),
				],
				rows: rows.map( ( row ) => ( { ...row, id: row.source_id } ) ),
				empty: __( 'None in this period.', 'autonewshost' ),
			} )
		);
	}

	function Source( { id, count } ) {
		const result = api.useData( BASE + 'quellen/' + id + '?days=' + count );
		return el( Loaded, { result }, ( data ) => {
			const time = formatter( data.timezone );
			const { figures } = data;
			const compared = data.comparison.figures;
			const metrics = [ [ 'articles', number ], [ 'full_share', share ], [ 'hit_rate', share ], [ 'copy_share', share ], [ 'first_share', share ] ];
			const labels = Object.fromEntries( sourceColumns().map( ( column ) => [ column.key, column.label ] ) );
			return el(
				Fragment,
				null,
				el(
					Section,
					{ title: data.name, intro: __( 'Key figures, not a judgement of the newsroom. A share is only shown from at least 20 cases.', 'autonewshost' ) },
					el( Covers, { data } ),
					figures
						? el( List, {
							label: data.name,
							columns: [ { key: 'label', label: __( 'Figure', 'autonewshost' ) }, { key: 'value', label: __( 'Value', 'autonewshost' ) } ],
							rows: sourceColumns().slice( 1 ).map( ( column ) => ( { id: column.key, label: column.label, value: column.render( figures ) } ) ),
						} )
						: el( 'p', { className: 'anh-r-empty' }, __( 'No reports of this source were counted in this period.', 'autonewshost' ) )
				),
				compared &&
					el(
						Section,
						{ title: __( 'Comparison of two periods', 'autonewshost' ) },
						el( List, {
							label: __( 'Comparison of two periods', 'autonewshost' ),
							columns: [
								{ key: 'label', label: __( 'Figure', 'autonewshost' ) },
								{ key: 'current', label: lastDays( data.comparison.days[ 0 ] ) },
								{ key: 'compare', label: lastDays( data.comparison.days[ 1 ] ) },
							],
							rows: metrics.map( ( [ key, format ] ) => ( { id: key, label: labels[ key ], current: format( compared[ key ].current ), compare: format( compared[ key ].compare ) } ) ),
						} )
					),
				el(
					Section,
					{ title: __( 'Same wording', 'autonewshost' ), intro: __( 'Reports with nearly the same text. The oldest one counts as the original. A high share is a measurement, not a downgrade of the source.', 'autonewshost' ) },
					el( Partners, { title: __( 'Takes over from', 'autonewshost' ), rows: data.takes } ),
					el( Partners, { title: __( 'Passes on to', 'autonewshost' ), rows: data.gives } )
				),
				el(
					Section,
					{ title: __( 'Reported first', 'autonewshost' ), intro: __( 'The newest stories with at least two sources in which this one was first.', 'autonewshost' ) },
					el( List, {
						label: __( 'Reported first', 'autonewshost' ),
						columns: [
							{ key: 'headline', label: __( 'Story', 'autonewshost' ), render: storyLink },
							{ key: 'at', label: __( 'Time', 'autonewshost' ), render: ( row ) => time( row.at ) },
							{ key: 'ressort', label: __( 'Section', 'autonewshost' ), render: ( row ) => sectionName( row.ressort ) },
							{ key: 'sources', label: __( 'Sources', 'autonewshost' ) },
							{ key: 'lag', label: __( 'Lead over the others', 'autonewshost' ), render: ( row ) => minutes( row.lag ) },
						],
						rows: data.firsts.map( ( row ) => ( { ...row, id: row.event_id } ) ),
						empty: __( 'None in this period.', 'autonewshost' ),
					} )
				),
				el(
					Section,
					{ title: __( 'Day by day', 'autonewshost' ) },
					el( Paged, {
						label: __( 'Day by day', 'autonewshost' ),
						columns: [
							{ key: 'day', label: __( 'Day', 'autonewshost' ), render: ( row ) => day( row.day ) },
							{ key: 'articles', label: __( 'Reports', 'autonewshost' ) },
							{ key: 'full_text', label: __( 'Full text', 'autonewshost' ) },
							{ key: 'supports', label: __( 'Statements', 'autonewshost' ) },
							{ key: 'events', label: __( 'Stories', 'autonewshost' ) },
							{ key: 'firsts', label: __( 'First to report', 'autonewshost' ) },
							{ key: 'median_lag', label: __( 'Usual delay', 'autonewshost' ), render: ( row ) => ( row.median_lag === null ? '–' : minutes( row.median_lag ) ) },
						],
						// Newest first, like everywhere else.
						rows: [ ...data.history ].reverse().map( ( row ) => ( { ...row, id: row.day } ) ),
						empty: __( 'None in this period.', 'autonewshost' ),
					} )
				)
			);
		} );
	}

	/* Newest stories of an evaluation, page by page from the server. */
	function Stories( { data, columns, page, pages, onPage } ) {
		const time = formatter( data.timezone );
		return el(
			Fragment,
			null,
			el( 'h3', { style: { margin: 0 } }, __( 'Stories', 'autonewshost' ) ),
			el( List, {
				label: __( 'Stories', 'autonewshost' ),
				columns: [ { key: 'headline', label: __( 'Story', 'autonewshost' ), render: storyLink }, { key: 'at', label: __( 'Time', 'autonewshost' ), render: ( row ) => time( row.at ) }, ...columns ],
				rows: data.events,
				empty: __( 'No stories in this period.', 'autonewshost' ),
				page,
				pages,
				onPage,
			} )
		);
	}

	function Breaking( { count, query } ) {
		const [ page, setPage ] = useState( 1 );
		const result = api.useData( BASE + 'eilmeldungen?days=' + count + query + '&per_page=' + PER_PAGE + '&page=' + page );
		return el(
			Section,
			{
				title: __( 'Breaking news', 'autonewshost' ),
				intro: __( 'A story counts as not confirmed when its check ended contradictory, not verifiable or held. A share is only shown from at least 20 checked stories.', 'autonewshost' ),
			},
			el( Loaded, { result }, ( data ) =>
				el(
					Fragment,
					null,
					el( Covers, { data } ),
					el(
						'p',
						null,
						/* translators: 1: number of breaking stories, 2: checked, 3: not confirmed, 4: share. */
						sprintf( __( 'Breaking stories: %1$s, checked: %2$s, not confirmed: %3$s (%4$s).', 'autonewshost' ), number( data.total ), number( data.checked ), number( data.not_confirmed ), share( data.share ) )
					),
					data.reasons.length > 0 &&
						el( List, {
							label: __( 'Reasons', 'autonewshost' ),
							columns: [
								{ key: 'reason', label: __( 'Reason', 'autonewshost' ), render: ( row ) => row.reason || '–' },
								{ key: 'total', label: __( 'Stories', 'autonewshost' ) },
								{ key: 'not_confirmed', label: __( 'Not confirmed', 'autonewshost' ) },
							],
							rows: data.reasons.map( ( row ) => ( { ...row, id: row.reason } ) ),
						} ),
					el( Stories, {
						data,
						columns: [
							{ key: 'reason', label: __( 'Reason', 'autonewshost' ), render: ( row ) => row.reason || '–' },
							{ key: 'rating', label: __( 'Rating', 'autonewshost' ), render: ( row ) => row.rating || __( 'not checked yet', 'autonewshost' ) },
						],
						page,
						pages: result.pages,
						onPage: setPage,
					} )
				)
			)
		);
	}

	function Weak( { count, query } ) {
		const [ page, setPage ] = useState( 1 );
		const result = api.useData( BASE + 'bestaetigung?days=' + count + query + '&per_page=' + PER_PAGE + '&page=' + page );
		return el(
			Section,
			{
				title: __( 'Weak confirmation', 'autonewshost' ),
				intro: __( 'Checked stories that rest on a single source or only on teasers. A list to follow up, not a judgement of the sources.', 'autonewshost' ),
			},
			el( Loaded, { result }, ( data ) =>
				el(
					Fragment,
					null,
					el( Covers, { data } ),
					data.sections.length > 0 &&
						el( Paged, {
							label: __( 'By section', 'autonewshost' ),
							columns: [
								{ key: 'section', label: __( 'Section', 'autonewshost' ), render: ( row ) => sectionName( row.section ) },
								{ key: 'events', label: __( 'Stories', 'autonewshost' ) },
							],
							rows: data.sections.map( ( row ) => ( { ...row, id: 's' + row.section } ) ),
						} ),
					el( Stories, {
						data,
						columns: [
							{ key: 'section', label: __( 'Section', 'autonewshost' ), render: ( row ) => sectionName( row.section ) },
							{ key: 'teaser', label: __( 'Basis', 'autonewshost' ), render: ( row ) => ( row.teaser ? __( 'Teaser only', 'autonewshost' ) : __( 'Single source', 'autonewshost' ) ) },
						],
						page,
						pages: result.pages,
						onPage: setPage,
					} )
				)
			)
		);
	}

	function Coverage( { count, query } ) {
		const [ section, setSection ] = useState( chosen.section );
		const result = api.useData( BASE + 'abdeckung?days=' + count + query );
		return el(
			Section,
			{ title: __( 'Section coverage', 'autonewshost' ), intro: __( 'Reports per section and source. A section with only one source is a gap: it rests on one outlet alone.', 'autonewshost' ) },
			el( Loaded, { result }, ( data ) => {
				// Keys of the choice: '' for all, otherwise '=' and the name, which can be empty.
				const known = data.sections.some( ( row ) => '=' + row.section === section ) ? section : '';
				const reports = ( row ) => ( known ? ( row.counts.find( ( entry ) => '=' + entry.section === known ) || { articles: 0 } ).articles : row.total );
				return el(
					Fragment,
					null,
					el( Covers, { data } ),
					el( Paged, {
						label: __( 'Section coverage', 'autonewshost' ),
						columns: [
							{ key: 'section', label: __( 'Section', 'autonewshost' ), render: ( row ) => sectionName( row.section ) },
							{ key: 'articles', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.articles ) },
							{ key: 'sources', label: __( 'Sources', 'autonewshost' ) },
							{ key: 'only', label: __( 'Only source', 'autonewshost' ), render: ( row ) => row.only || '–' },
						],
						rows: data.sections.map( ( row ) => ( { ...row, id: 's' + row.section } ) ),
						empty: __( 'No reports in this period.', 'autonewshost' ),
					} ),
					data.sources.length > 0 &&
						el(
							Fragment,
							null,
							el( 'h3', { style: { margin: 0 } }, __( 'Reports by source', 'autonewshost' ) ),
							el(
								'div',
								{ className: 'anh-r-form', style: { maxWidth: '320px' } },
								el( Select, {
									label: __( 'Section', 'autonewshost' ),
									value: known,
									options: [ { value: '', label: __( 'All sections', 'autonewshost' ) }, ...data.sections.map( ( row ) => ( { value: '=' + row.section, label: sectionName( row.section ) } ) ) ],
									onChange: ( value ) => {
										chosen.section = value;
										setSection( value );
									},
								} )
							),
							el( Paged, {
								key: known,
								label: __( 'Reports by source', 'autonewshost' ),
								columns: [ { key: 'name', label: __( 'Source', 'autonewshost' ) }, { key: 'reports', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.reports ) } ],
								rows: data.sources
									.map( ( row ) => ( { id: row.source_id, name: row.name, reports: reports( row ) } ) )
									.filter( ( row ) => row.reports > 0 )
									.sort( ( a, b ) => b.reports - a.reports ),
								href: ( row ) => api.link( 'auswertung', 'quellen', row.id ),
							} )
						)
				);
			} )
		);
	}

	function Distribution( { count, query } ) {
		const [ by, setBy ] = useState( chosen.by );
		const result = api.useData( BASE + 'verteilung?days=' + count + '&by=' + by + query );
		const names = {
			country: __( 'Country', 'autonewshost' ),
			owner: __( 'Owner', 'autonewshost' ),
			financing: __( 'Funding', 'autonewshost' ),
			genre: __( 'Type', 'autonewshost' ),
		};
		return el(
			Section,
			{ title: __( 'Countries and owners', 'autonewshost' ), intro: __( 'Reports by an attribute of their source. A share is only shown from at least 20 reports.', 'autonewshost' ) },
			el( Choice, {
				label: __( 'Reports by', 'autonewshost' ),
				options: Object.entries( names ).map( ( [ value, label ] ) => ( { value, label } ) ),
				value: by,
				onChange: ( value ) => {
					chosen.by = value;
					setBy( value );
				},
			} ),
			el( Loaded, { result }, ( data ) => {
				const label = ( value ) => ( value === '' ? __( '(not set)', 'autonewshost' ) : data.labels[ value ] || value );
				// The most frequent values get a column in the weeks, the others are summed up.
				const top = data.values.slice( 0, 5 ).map( ( row ) => row.value );
				const inWeek = ( row, value ) => ( row.values.find( ( entry ) => entry.value === value ) || { articles: 0 } ).articles;
				const figures = [
					{ key: 'articles', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.articles ) },
					{ key: 'events', label: __( 'Stories', 'autonewshost' ), render: ( row ) => number( row.events ) },
				];
				return el(
					Fragment,
					null,
					el( Covers, { data } ),
					el( Paged, {
						label: names[ by ],
						columns: [
							{ key: 'value', label: names[ by ], render: ( row ) => label( row.value ) },
							...figures,
							{ key: 'sources', label: __( 'Sources', 'autonewshost' ) },
							{ key: 'share', label: __( 'Share', 'autonewshost' ), render: ( row ) => share( row.share ) },
						],
						rows: data.values.map( ( row ) => ( { ...row, id: 'v' + row.value } ) ),
						empty: __( 'No reports in this period.', 'autonewshost' ),
					} ),
					data.weeks.length > 0 &&
						el(
							Fragment,
							null,
							el( 'h3', { style: { margin: 0 } }, __( 'By week', 'autonewshost' ) ),
							el( Paged, {
								label: __( 'By week', 'autonewshost' ),
								columns: [
									{ key: 'week', label: __( 'Week', 'autonewshost' ) },
									...top.map( ( value ) => ( { key: 'v' + value, label: label( value ), render: ( row ) => number( inWeek( row, value ) ) } ) ),
									...( data.values.length > top.length ? [ { key: 'rest', label: __( 'Others', 'autonewshost' ), render: ( row ) => number( row.total - top.reduce( ( sum, value ) => sum + inWeek( row, value ), 0 ) ) } ] : [] ),
									{ key: 'total', label: __( 'Reports', 'autonewshost' ), render: ( row ) => number( row.total ) },
								],
								rows: data.weeks.map( ( row ) => ( { ...row, id: row.week } ) ),
							} )
						),
					data.sections.length > 0 &&
						el(
							Fragment,
							null,
							el( 'h3', { style: { margin: 0 } }, __( 'By section', 'autonewshost' ) ),
							el( Paged, {
								key: by,
								label: __( 'By section', 'autonewshost' ),
								columns: [ { key: 'section', label: __( 'Section', 'autonewshost' ), render: ( row ) => sectionName( row.section ) }, { key: 'value', label: names[ by ], render: ( row ) => label( row.value ) }, ...figures ],
								rows: data.sections.flatMap( ( group ) => group.values.map( ( row ) => ( { ...row, section: group.ressort, id: group.ressort + '|' + row.value } ) ) ),
							} )
						)
				);
			} )
		);
	}

	function Ratings( { count, query } ) {
		const result = api.useData( BASE + 'bewertungen?days=' + count + query );
		return el(
			Section,
			{ title: __( 'Ratings over time', 'autonewshost' ), intro: __( 'Overall rating of the checked stories. A share is only shown from at least 20 checked stories.', 'autonewshost' ) },
			el( Loaded, { result }, ( data ) => {
				function cell( row, key ) {
					const n = row.counts[ key ] || 0;
					const part = row.shares[ key ];
					return n && typeof part === 'number' ? number( n ) + ' (' + share( part ) + ')' : number( n );
				}
				const table = ( title, first, rows ) =>
					el(
						Fragment,
						null,
						el( 'h3', { style: { margin: 0 } }, title ),
						el( Paged, {
							label: title,
							columns: [ first, ...data.ratings.map( ( rating ) => ( { key: rating.key, label: rating.label, render: ( row ) => cell( row, rating.key ) } ) ), { key: 'total', label: __( 'Checked stories', 'autonewshost' ), render: ( row ) => number( row.total ) } ],
							rows,
							empty: __( 'No checked stories in this period.', 'autonewshost' ),
						} )
					);
				return el(
					Fragment,
					null,
					el( Covers, { data } ),
					table( __( 'By week', 'autonewshost' ), { key: 'week', label: __( 'Week', 'autonewshost' ) }, data.weeks.map( ( row ) => ( { ...row, id: row.week } ) ) ),
					data.sections.length > 0 &&
						table( __( 'By section', 'autonewshost' ), { key: 'section', label: __( 'Section', 'autonewshost' ), render: ( row ) => sectionName( row.ressort ) }, data.sections.map( ( row ) => ( { ...row, id: 's' + row.ressort } ) ) )
				);
			} )
		);
	}

	function Pictures( { count, query } ) {
		const result = api.useData( BASE + 'bilder?days=' + count + query );
		const kinds = {
			source: __( 'Image of a source', 'autonewshost' ),
			commons: __( 'Wikimedia Commons', 'autonewshost' ),
			ai: __( 'AI image', 'autonewshost' ),
			focus: __( 'Focus topic image', 'autonewshost' ),
			default: __( 'Default image', 'autonewshost' ),
			other: __( 'Set by hand', 'autonewshost' ),
			none: __( 'No image', 'autonewshost' ),
		};
		return el(
			Section,
			{ title: __( 'Images', 'autonewshost' ), intro: __( 'Where the images of the published posts come from. A share is only shown from at least 20 posts.', 'autonewshost' ) },
			el( Loaded, { result }, ( data ) => {
				const cost = [
					/* translators: %s: amount in US dollars. */
					data.ai_cost !== null && sprintf( __( 'Estimated cost of the AI images: %s USD.', 'autonewshost' ), number( data.ai_cost, 2 ) ),
					/* translators: %d: number of images. */
					data.ai_unknown > 0 && sprintf( _n( '%d AI image without a known price.', '%d AI images without a known price.', data.ai_unknown, 'autonewshost' ), data.ai_unknown ),
				].filter( Boolean );
				return el(
					Fragment,
					null,
					el( Covers, { data } ),
					el( List, {
						label: __( 'Images', 'autonewshost' ),
						columns: [
							{ key: 'kind', label: __( 'Kind', 'autonewshost' ), render: ( row ) => kinds[ row.kind ] || row.kind },
							{ key: 'posts', label: __( 'Posts', 'autonewshost' ), render: ( row ) => number( row.posts ) },
							{ key: 'share', label: __( 'Share', 'autonewshost' ), render: ( row ) => share( row.share ) },
						],
						rows: data.total ? data.kinds.map( ( row ) => ( { ...row, id: row.kind } ) ) : [],
						empty: __( 'No published posts in this period.', 'autonewshost' ),
					} ),
					cost.length > 0 && el( 'p', { className: 'anh-r-sub' }, cost.join( ' ' ) )
				);
			} )
		);
	}

	function Reliability( { query } ) {
		const result = api.useData( BASE + 'zuverlaessigkeit?' + query.slice( 1 ) );
		return el(
			Section,
			{
				title: __( 'Source reliability', 'autonewshost' ),
				intro: __( 'Measured with a test set confirmed by hand, not with the current stories: how often a source carried a claim and how that claim was confirmed.', 'autonewshost' ),
			},
			el( Loaded, { result }, ( data ) => {
				if ( ! data.at ) {
					return el( 'p', { className: 'anh-r-empty' }, __( 'Nothing was measured yet. An administrator starts the measurement on the command line.', 'autonewshost' ) );
				}
				const figures = [
					{ key: 'claims', label: __( 'Confirmed claims', 'autonewshost' ) },
					{ key: 'covered', label: __( 'Covered', 'autonewshost' ) },
					{ key: 'partly', label: __( 'Partly', 'autonewshost' ) },
					{ key: 'unverifiable', label: __( 'Not verifiable', 'autonewshost' ) },
					{ key: 'hit_rate', label: __( 'Hit rate', 'autonewshost' ), render: ( row ) => share( row.hit_rate ) },
				];
				const reliability = { key: 'reliability', label: __( 'Reliability (set by hand)', 'autonewshost' ) };
				return el(
					Fragment,
					null,
					/* translators: 1: date and time, 2: number of claims. */
					el( 'p', { className: 'anh-r-sub' }, sprintf( __( 'Measured %1$s. The hit rate is shown from %2$d confirmed claims.', 'autonewshost' ), formatter( data.timezone )( data.at ), data.min ) ),
					el( Paged, {
						label: __( 'Source reliability', 'autonewshost' ),
						columns: [ { key: 'source', label: __( 'Source', 'autonewshost' ) }, reliability, ...figures ],
						rows: data.sources.map( ( row ) => ( { ...row, id: row.source } ) ),
						empty: __( 'The test set names none of these sources.', 'autonewshost' ),
					} ),
					data.groups.length > 0 &&
						el(
							Fragment,
							null,
							el( 'h3', { style: { margin: 0 } }, reliability.label ),
							el( List, {
								label: reliability.label,
								columns: [ reliability, { key: 'sources', label: __( 'Sources', 'autonewshost' ) }, ...figures ],
								rows: data.groups.map( ( row ) => ( { ...row, id: row.reliability } ) ),
							} )
						)
				);
			} )
		);
	}

	const TABS = {
		uebersicht: { title: __( 'Costs and episodes', 'autonewshost' ) },
		quellen: { title: __( 'Sources', 'autonewshost' ), view: Sources },
		eilmeldungen: { title: __( 'Breaking news', 'autonewshost' ), view: Breaking },
		bestaetigung: { title: __( 'Weak confirmation', 'autonewshost' ), view: Weak },
		abdeckung: { title: __( 'Sections', 'autonewshost' ), view: Coverage },
		verteilung: { title: __( 'Countries and owners', 'autonewshost' ), view: Distribution },
		bewertungen: { title: __( 'Ratings', 'autonewshost' ), view: Ratings },
		bilder: { title: __( 'Images', 'autonewshost' ), view: Pictures },
		zuverlaessigkeit: { title: __( 'Reliability', 'autonewshost' ), view: Reliability },
	};

	function Overview( { query } ) {
		const [ period, setPeriod ] = useState( chosen.period );
		const costs = api.useData( BASE + 'kosten?period=' + period + query );
		return el(
			Fragment,
			null,
			el( Choice, {
				label: __( 'Period', 'autonewshost' ),
				options: Object.entries( PERIODS ).map( ( [ value, label ] ) => ( { value, label } ) ),
				value: period,
				onChange: ( value ) => {
					chosen.period = value;
					setPeriod( value );
				},
			} ),
			el( Loaded, { result: costs }, ( data ) => el( Fragment, null, data.site && el( 'p', { className: 'anh-r-sub' }, __( 'Whole website, including what belongs to no newsroom.', 'autonewshost' ) ), el( Costs, { data } ), el( Preview, { data } ) ) ),
			el( Episodes, { key: period + query, period, query } )
		);
	}

	function Analytics( { newsroom, newsrooms, path } ) {
		const [ count, setCount ] = useState( chosen.days );
		const [ all, setAll ] = useState( chosen.all );
		const current = TABS[ path[ 0 ] ] ? path[ 0 ] : 'uebersicht';
		const source = current === 'quellen' ? Number( path[ 1 ] ) || 0 : 0;
		// With a single newsroom also count what belongs to none, as far as the user may see it.
		const query = all || newsrooms.length < 2 ? '' : '&newsroom=' + newsroom;
		const { view } = TABS[ current ];
		return el(
			Fragment,
			null,
			el( 'style', null, STYLE ),
			el( Header, { title: __( 'Analytics', 'autonewshost' ), back: source ? { href: api.link( 'auswertung', 'quellen' ), label: __( 'All sources', 'autonewshost' ) } : undefined } ),
			el(
				'nav',
				{ className: 'anh-a-tabs', 'aria-label': __( 'Analytics', 'autonewshost' ) },
				Object.entries( TABS ).map( ( [ key, { title } ] ) => el( 'a', { key, href: key === 'uebersicht' ? api.link( 'auswertung' ) : api.link( 'auswertung', key ), 'aria-current': key === current ? 'page' : undefined }, title ) )
			),
			el(
				'div',
				{ className: 'anh-a-bar' },
				newsrooms.length > 1 &&
					! source &&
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
				view &&
					view !== Reliability &&
					el( Choice, {
						label: __( 'Period', 'autonewshost' ),
						options: DAYS.map( ( value ) => ( { value, label: lastDays( value ) } ) ),
						value: count,
						onChange: ( value ) => {
							chosen.days = value;
							setCount( value );
						},
					} )
			),
			source ? el( Source, { id: source, count } ) : el( view || Overview, { key: view ? count + query : query, count, query } )
		);
	}

	api.register( 'auswertung', Analytics );
}( window.wp, window.anhRedaktion ) );
