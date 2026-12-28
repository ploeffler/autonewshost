/*
 * Area "Stories" of the newsroom workspace.
 *
 *   #/meldungen                       list of stories
 *   #/meldungen/12                    one story: rating, statements, evidence, correction, release
 *   #/meldungen/schwerpunkte          list of focus topics
 *   #/meldungen/schwerpunkte/neu      new focus topic
 *   #/meldungen/schwerpunkte/5        one focus topic
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, CheckboxControl, Modal, SelectControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Header, List, Form, Loading, Failure, useData, link, go, can, notify } = api;
	const AREA = 'meldungen';
	const TOPICS = 'schwerpunkte';
	const STORIES_PATH = '/autonewshost/v1/meldungen';
	const TOPICS_PATH = STORIES_PATH + '/' + TOPICS;

	/* What the shared styles do not cover; redaktion.css belongs to the frame. */
	const STYLES = `
.anh-m-tabs { display: flex; gap: 20px; border-bottom: 1px solid var(--line); }
.anh-m-tabs a { display: flex; align-items: center; min-height: 44px; border-bottom: 3px solid transparent; color: var(--ink-soft); font-weight: 600; text-decoration: none; }
.anh-m-tabs a[aria-current] { border-color: var(--link); color: var(--ink); }
.anh-m-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; align-items: end; }
.anh-m-filters .is-wide { grid-column: span 2; }
.anh-m-filters input:not([type="checkbox"]), .anh-m-filters .components-select-control select.components-select-control__input, .anh-m-fields input { min-height: 44px; font-size: 16px; }
.anh-m-filters .components-checkbox-control { display: flex; align-items: center; min-height: 44px; }
.anh-m-filters .components-base-control__label, .anh-m-filters label, .anh-m-fields .components-base-control__label, .anh-m-fields label { font-size: 16px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-r-list th, .anh-r-list td { overflow-wrap: break-word; }
.anh-m-line { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
.anh-m-badge { display: inline-block; padding: 2px 10px; border-radius: 99px; background: #e6ebf0; color: var(--ink); font-size: 14px; font-weight: 600; }
.anh-m-badge.is-good { background: #d3f1dc; color: #0c4a22; }
.anh-m-badge.is-warn { background: #ffecc2; color: #5c3d00; }
.anh-m-badge.is-bad { background: #ffe0dd; color: #6f110b; }
.anh-m-section { display: flex; flex-direction: column; gap: 14px; }
.anh-m-list { display: flex; flex-direction: column; gap: 14px; margin: 0; padding: 0; list-style: none; }
.anh-m-claim { display: flex; flex-direction: column; gap: 12px; padding: 16px; border: 1px solid var(--line); border-radius: 14px; overflow-wrap: anywhere; }
.anh-m-claim.is-hidden { border-style: dashed; background: #f3f6f9; }
.anh-m-claim h3 { margin: 0; font-size: 17px; line-height: 1.4; }
.anh-m-claim.is-hidden h3 { color: var(--ink-soft); text-decoration: line-through; }
.anh-m-soft { color: var(--ink-soft); font-size: 15px; }
.anh-m-evidence { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0 0 0 14px; border-left: 3px solid var(--line); list-style: none; }
.anh-m-evidence q { font-style: italic; }
.anh-m-fields { display: flex; flex-direction: column; gap: 14px; max-width: 640px; }
.anh-m-more summary { min-height: 44px; display: flex; align-items: center; cursor: pointer; color: var(--link); font-weight: 600; }
.anh-m-more summary::before { content: "+"; width: 20px; }
.anh-m-more[open] summary::before { content: "–"; }
.anh-m-text { display: flex; flex-direction: column; gap: 12px; max-width: 70ch; overflow-wrap: anywhere; }
@media (max-width: 782px) {
	.anh-m-filters { grid-template-columns: 1fr 1fr; }
}
`;

	const RATINGS = {
		multiple: { label: __( 'Confirmed by several outlets', 'autonewshost' ), tone: 'is-good' },
		official: { label: __( 'Officially confirmed', 'autonewshost' ), tone: 'is-good' },
		single: { label: __( 'Single source', 'autonewshost' ), tone: 'is-warn' },
		contradictory: { label: __( 'Contradictory', 'autonewshost' ), tone: 'is-bad' },
		unverifiable: { label: __( 'Not verifiable', 'autonewshost' ), tone: '' },
		held: { label: __( 'Held', 'autonewshost' ), tone: 'is-bad' },
	};
	const CHECKS = {
		new: __( 'Not checked yet', 'autonewshost' ),
		pending: __( 'Check is waiting', 'autonewshost' ),
		held: __( 'Held', 'autonewshost' ),
		checked: __( 'Checked', 'autonewshost' ),
	};
	const POSTS = {
		pending: __( 'Waits for release', 'autonewshost' ),
		draft: __( 'Draft', 'autonewshost' ),
		future: __( 'Scheduled', 'autonewshost' ),
		private: __( 'Private', 'autonewshost' ),
		publish: __( 'Published', 'autonewshost' ),
	};
	const VERDICTS = {
		richtig: __( 'Correct', 'autonewshost' ),
		falsch: __( 'Wrong', 'autonewshost' ),
		nicht_pruefbar: __( 'Not checkable', 'autonewshost' ),
	};
	const KINDS = {
		meinung: __( 'Opinion', 'autonewshost' ),
		prognose: __( 'Forecast', 'autonewshost' ),
		zitat: __( 'Quote', 'autonewshost' ),
	};
	const STANCES = {
		stuetzt: __( 'supports', 'autonewshost' ),
		teilweise: __( 'partly supports', 'autonewshost' ),
		widerspricht: __( 'contradicts', 'autonewshost' ),
	};
	const FLAGS = {
		contradicts_secured: __( 'Other media contradict the secured source.', 'autonewshost' ),
		contradicted_by_secured: __( 'A secured source contradicts.', 'autonewshost' ),
		contradicted_by_anchor: __( 'A secured source contradicts.', 'autonewshost' ),
		teaser_basis: __( 'Based on teasers only.', 'autonewshost' ),
		missing_quote: __( 'Some evidence has no quote.', 'autonewshost' ),
	};

	const choices = ( labels, all ) => [ { value: '', label: all }, ...Object.keys( labels ).map( ( value ) => ( { value, label: labels[ value ].label || labels[ value ] } ) ) ];

	function when( seconds ) {
		return seconds ? new Date( seconds * 1000 ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } ) : '–';
	}

	/* Y-m-d as a date, without a shift by the time zone. */
	function day( date ) {
		return date ? new Date( date + 'T00:00:00' ).toLocaleDateString( document.documentElement.lang || undefined, { dateStyle: 'medium' } ) : '';
	}

	function titleOf( story ) {
		return story.title || __( '(no headline yet)', 'autonewshost' );
	}

	/* Addresses of reports come from feeds: only web addresses become links. */
	function Outside( { href, children } ) {
		return /^https?:\/\//i.test( href || '' ) ? el( 'a', { href, target: '_blank', rel: 'noopener noreferrer' }, children ) : el( 'span', null, children );
	}

	function Badge( { tone, children } ) {
		return el( 'span', { className: 'anh-m-badge ' + ( tone || '' ) }, children );
	}

	function Rating( { value, status } ) {
		const rating = RATINGS[ value ];
		return rating ? el( Badge, { tone: rating.tone }, rating.label ) : el( Badge, null, value || CHECKS[ status ] || CHECKS.new );
	}

	function Tabs( { current } ) {
		const tab = ( key, href, label ) => el( 'a', { href, 'aria-current': current === key ? 'page' : undefined }, label );
		return el(
			'nav',
			{ className: 'anh-m-tabs', 'aria-label': __( 'Stories', 'autonewshost' ) },
			tab( 'stories', link( AREA ), __( 'Stories', 'autonewshost' ) ),
			tab( 'topics', link( AREA, TOPICS ), __( 'Focus topics', 'autonewshost' ) )
		);
	}

	/* A button that asks before it acts; an error stays in the dialog. */
	function Ask( { label, question, variant = 'secondary', destructive, onConfirm } ) {
		const [ open, setOpen ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );

		async function confirm() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				await onConfirm();
				setOpen( false );
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		return el(
			Fragment,
			null,
			el( Button, { variant, isDestructive: destructive, onClick: () => setOpen( true ) }, label ),
			open &&
				el(
					Modal,
					{
						title: label,
						onRequestClose: () => {
							setOpen( false );
							setError( null );
						},
					},
					el(
						'div',
						{ className: 'anh-m-section' },
						error && el( Failure, { error } ),
						el( 'p', null, question ),
						el(
							'div',
							{ className: 'anh-r-actions' },
							el( Button, { variant: 'primary', isDestructive: destructive, isBusy: busy, 'aria-disabled': busy, onClick: confirm }, label ),
							el( Button, { variant: 'tertiary', onClick: () => setOpen( false ) }, __( 'Cancel', 'autonewshost' ) )
						)
					)
				)
		);
	}

	/* Waits until typing pauses. */
	function useSettled( value ) {
		const [ settled, setSettled ] = useState( value );
		useEffect( () => {
			const timer = setTimeout( () => setSettled( value ), 400 );
			return () => clearTimeout( timer );
		}, [ value ] );
		return settled;
	}

	const query = ( path, args ) => path + '?' + new URLSearchParams( Object.entries( args ).filter( ( [ , value ] ) => value ) );

	/* Goes back when the last page got empty. */
	function useLastPage( { data, loading, pages }, page, setPage ) {
		useEffect( () => {
			if ( data && ! loading && page > 1 && page > pages ) {
				setPage( Math.max( 1, pages ) );
			}
		}, [ data, loading, pages, page ] );
	}

	/* Filters stay while the person looks at a story and comes back. */
	const NO_FILTERS = { search: '', rating: '', status: '', post: '', breaking: false };
	let kept = { newsroom: 0, filters: NO_FILTERS, page: 1 };

	function Stories( { newsroom } ) {
		const start = kept.newsroom === newsroom ? kept : { filters: NO_FILTERS, page: 1 };
		const [ filters, setFilters ] = useState( start.filters );
		const [ page, setPage ] = useState( start.page );
		const search = useSettled( filters.search );
		const stories = useData( query( STORIES_PATH, { ...filters, search, newsroom, page } ) );
		useLastPage( stories, page, setPage );
		useEffect( () => {
			kept = { newsroom, filters, page };
		}, [ newsroom, filters, page ] );

		const change = ( name ) => ( value ) => {
			setFilters( { ...filters, [ name ]: value } );
			setPage( 1 );
		};
		const select = ( name, label, options ) =>
			el( SelectControl, { label, value: filters[ name ], options, onChange: change( name ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
		const filtered = Object.values( filters ).some( Boolean );

		return el(
			Fragment,
			null,
			el( Header, { title: __( 'Stories', 'autonewshost' ), intro: __( 'What your sources report, checked against all sources.', 'autonewshost' ) } ),
			el( Tabs, { current: 'stories' } ),
			el(
				'div',
				{ className: 'anh-m-filters', role: 'search' },
				el(
					'div',
					{ className: 'is-wide' },
					el( TextControl, { type: 'search', label: __( 'Search', 'autonewshost' ), value: filters.search, onChange: change( 'search' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } )
				),
				select( 'rating', __( 'Rating', 'autonewshost' ), choices( RATINGS, __( 'All', 'autonewshost' ) ) ),
				select( 'status', __( 'Check', 'autonewshost' ), choices( CHECKS, __( 'All', 'autonewshost' ) ) ),
				select( 'post', __( 'Post', 'autonewshost' ), [
					{ value: '', label: __( 'All', 'autonewshost' ) },
					{ value: 'pending', label: POSTS.pending },
					{ value: 'draft', label: POSTS.draft },
					{ value: 'publish', label: POSTS.publish },
					{ value: 'none', label: __( 'No post', 'autonewshost' ) },
				] ),
				el( CheckboxControl, { label: __( 'Breaking news only', 'autonewshost' ), checked: filters.breaking, onChange: change( 'breaking' ), __nextHasNoMarginBottom: true } )
			),
			stories.error && el( Failure, { error: stories.error, retry: stories.reload } ),
			! stories.data && ! stories.error && el( Loading ),
			stories.data &&
				el( List, {
					label: __( 'Stories', 'autonewshost' ),
					rows: stories.data,
					href: ( story ) => link( AREA, story.id ),
					empty: filtered ? __( 'No story matches these filters.', 'autonewshost' ) : __( 'No stories yet. They appear as soon as a source of this newsroom reports something.', 'autonewshost' ),
					page,
					pages: stories.pages,
					onPage: setPage,
					columns: [
						{ key: 'title', label: __( 'Story', 'autonewshost' ), render: titleOf },
						{
							key: 'rating',
							label: __( 'Rating', 'autonewshost' ),
							render: ( story ) => el( 'span', { className: 'anh-m-line' }, el( Rating, { value: story.rating, status: story.status } ), story.breaking && el( Badge, { tone: 'is-bad' }, __( 'Breaking', 'autonewshost' ) ) ),
						},
						{ key: 'publishers', label: __( 'Outlets', 'autonewshost' ) },
						{ key: 'post', label: __( 'Post', 'autonewshost' ), render: ( story ) => ( story.post ? POSTS[ story.post.status ] || story.post.status : '–' ) },
						{ key: 'last_at', label: __( 'Last report', 'autonewshost' ), render: ( story ) => when( story.last_at ) },
					],
				} )
		);
	}

	/* Verdict, hiding and showing of one statement. save( input ) sends it. */
	function Correction( { claim, save } ) {
		const [ mode, setMode ] = useState( '' );
		const [ verdict, setVerdict ] = useState( claim.verdict );
		const [ text, setText ] = useState( '' );
		const [ error, setError ] = useState( null );
		const [ busy, setBusy ] = useState( false );

		function open( next ) {
			setMode( next );
			setVerdict( claim.verdict );
			setText( next === 'assess' ? claim.note : '' );
			setError( null );
		}

		async function send( event ) {
			event.preventDefault();
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				await save( mode === 'assess' ? { action: verdict, note: text } : { action: mode, reason: text } );
				setMode( '' );
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		if ( ! mode ) {
			return el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'secondary', onClick: () => open( 'assess' ) }, __( 'Assess', 'autonewshost' ) ),
				claim.hidden
					? el( Button, { variant: 'secondary', onClick: () => open( 'show' ) }, __( 'Show again', 'autonewshost' ) )
					: el( Button, { variant: 'secondary', isDestructive: true, onClick: () => open( 'hide' ) }, __( 'Hide in the post', 'autonewshost' ) )
			);
		}
		const words = {
			assess: {
				help: __( 'For the newsroom only: readers do not see it. Wrong or not checkable statements move the story forward in the next check.', 'autonewshost' ),
				field: __( 'Note', 'autonewshost' ),
				submit: __( 'Save assessment', 'autonewshost' ),
			},
			hide: {
				help: __( 'The statement and its evidence leave the fact check in the post. The running text of the post is not rewritten.', 'autonewshost' ),
				field: __( 'Reason (required)', 'autonewshost' ),
				submit: __( 'Hide statement', 'autonewshost' ),
			},
			show: {
				help: __( 'The statement and its evidence return to the fact check in the post.', 'autonewshost' ),
				field: __( 'Reason', 'autonewshost' ),
				submit: __( 'Show statement', 'autonewshost' ),
			},
		}[ mode ];
		return el(
			'form',
			{ className: 'anh-m-fields', onSubmit: send },
			error && el( Failure, { error } ),
			el( 'p', { className: 'anh-m-soft' }, words.help ),
			mode === 'assess' &&
				el( SelectControl, {
					label: __( 'Assessment', 'autonewshost' ),
					value: verdict,
					options: [ { value: '', label: __( 'Please choose', 'autonewshost' ), disabled: true }, ...choices( VERDICTS, '' ).slice( 1 ) ],
					onChange: setVerdict,
					required: true,
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
			el( TextControl, { label: words.field, value: text, onChange: setText, required: mode === 'hide', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', type: 'submit', isBusy: busy, 'aria-disabled': busy }, words.submit ),
				el( Button, { variant: 'tertiary', onClick: () => setMode( '' ) }, __( 'Cancel', 'autonewshost' ) )
			)
		);
	}

	function Claim( { claim, reports, save } ) {
		const flags = [ ...new Set( claim.flags.map( ( flag ) => FLAGS[ flag ] ).filter( Boolean ) ) ];
		return el(
			'li',
			{ className: 'anh-m-claim' + ( claim.hidden ? ' is-hidden' : '' ) },
			el(
				'div',
				{ className: 'anh-m-line' },
				el( Rating, { value: claim.rating } ),
				KINDS[ claim.kind ] && el( 'span', { className: 'anh-m-soft' }, KINDS[ claim.kind ] ),
				claim.hidden && el( Badge, { tone: 'is-bad' }, __( 'Hidden in the post', 'autonewshost' ) )
			),
			el( 'h3', null, claim.text ),
			flags.length > 0 && el( 'p', { className: 'anh-m-soft' }, flags.join( ' ' ) ),
			claim.evidence.length
				? el(
						'ul',
						{ className: 'anh-m-evidence' },
						claim.evidence.map( ( item, index ) => {
							const report = reports.find( ( entry ) => entry.id === item.article_id );
							return el(
								'li',
								{ key: index },
								el( Outside, { href: report && report.url }, item.publisher || __( 'Unknown outlet', 'autonewshost' ) ),
								' ' + ( STANCES[ item.stance ] || item.stance ),
								item.quote && el( Fragment, null, ': ', el( 'q', null, item.quote ) )
							);
						} )
				  )
				: el( 'p', { className: 'anh-m-soft' }, __( 'No evidence.', 'autonewshost' ) ),
			claim.verdict &&
				/* translators: %s: Correct, Wrong or Not checkable. */
				el( 'p', null, sprintf( __( 'Assessment of the newsroom: %s', 'autonewshost' ), VERDICTS[ claim.verdict ] || claim.verdict ), claim.note && ' – ' + claim.note ),
			/* translators: %s: reason. */
			claim.hidden && claim.reason && el( 'p', null, sprintf( __( 'Hidden because: %s', 'autonewshost' ), claim.reason ) ),
			save && el( Correction, { claim, save } )
		);
	}

	function Section( { title, children } ) {
		return el( 'section', { className: 'anh-m-section' }, el( 'h2', null, title ), children );
	}

	function More( { label, children } ) {
		return el( 'details', { className: 'anh-m-more' }, el( 'summary', null, label ), children );
	}

	function changeText( entry ) {
		const action = {
			hide: __( 'hidden', 'autonewshost' ),
			show: __( 'shown again', 'autonewshost' ),
			verdict: VERDICTS[ entry.verdict ] || entry.verdict,
		}[ entry.action ];
		return [ action || entry.action, entry.reason ].filter( Boolean ).join( ' – ' );
	}

	function Story( { id } ) {
		const path = STORIES_PATH + '/' + id;
		const loaded = useData( path );
		const [ changed, setChanged ] = useState( null );
		const story = changed || loaded.data;
		const back = { href: link( AREA ), label: __( 'All stories', 'autonewshost' ) };
		if ( ! story ) {
			return el( Fragment, null, el( Header, { title: __( 'Story', 'autonewshost' ), back } ), loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading ) );
		}

		async function send( address, data ) {
			const result = await wp.apiFetch( { path: path + address, method: 'POST', data } );
			setChanged( result );
			return result;
		}

		async function correct( claim, input ) {
			const before = story.post ? story.post.modified_at : 0;
			const result = await send( '/aussagen/' + claim.key, input );
			if ( input.action !== 'hide' && input.action !== 'show' ) {
				notify( __( 'Assessment saved.', 'autonewshost' ) );
				return;
			}
			const done = input.action === 'hide' ? __( 'The statement is hidden.', 'autonewshost' ) : __( 'The statement is visible again.', 'autonewshost' );
			if ( ! result.post ) {
				notify( done );
			} else if ( result.post.modified_at > before ) {
				notify( done + ' ' + __( 'The post is up to date.', 'autonewshost' ) );
			} else if ( result.post.edited ) {
				notify( done + ' ' + __( 'The post was edited by hand and stays as it is.', 'autonewshost' ), 'warning' );
			} else {
				notify( done + ' ' + __( 'The post did not change.', 'autonewshost' ), 'warning' );
			}
		}

		const { post, coverage } = story;
		const waits = post && [ 'pending', 'draft' ].includes( post.status );
		const facts = [
			/* translators: %d: number of outlets. */
			sprintf( _n( '%d outlet', '%d outlets', story.publishers, 'autonewshost' ), story.publishers ),
			/* translators: %d: number of reports. */
			sprintf( _n( '%d report', '%d reports', story.articles, 'autonewshost' ), story.articles ),
			/* translators: %d: number of secured sources. */
			coverage.secured > 0 && sprintf( _n( '%d secured source', '%d secured sources', coverage.secured, 'autonewshost' ), coverage.secured ),
			/* translators: %d: number of texts that do not copy each other. */
			coverage.independent > 0 && coverage.independent < coverage.media && sprintf( _n( '%d independent text', '%d independent texts', coverage.independent, 'autonewshost' ), coverage.independent ),
			story.section,
		].filter( Boolean );

		return el(
			Fragment,
			null,
			el(
				Header,
				{ title: titleOf( story ), intro: story.summary, back },
				waits &&
					story.can.release &&
					el( Ask, {
						label: __( 'Release post', 'autonewshost' ),
						variant: 'primary',
						question: __( 'The post becomes visible on the website at once.', 'autonewshost' ),
						onConfirm: async () => {
							await send( '/freigabe' );
							notify( __( 'The post is published.', 'autonewshost' ) );
						},
					} ),
				! story.breaking &&
					story.can.breaking &&
					el( Ask, {
						label: __( 'Mark as breaking news', 'autonewshost' ),
						question: __( 'The story goes on the website as breaking news at once, even if its check is not finished, and can start breaking shows.', 'autonewshost' ),
						onConfirm: async () => {
							await send( '/eilmeldung' );
							notify( __( 'The story is breaking news now.', 'autonewshost' ) );
						},
					} )
			),
			el(
				'div',
				{ className: 'anh-m-line' },
				el( Rating, { value: story.rating, status: story.status } ),
				/* translators: %s: time. */
				story.breaking && el( Badge, { tone: 'is-bad' }, sprintf( __( 'Breaking until %s', 'autonewshost' ), when( story.breaking_until ) ) ),
				el( Badge, { tone: waits ? 'is-warn' : '' }, post ? POSTS[ post.status ] || post.status : __( 'No post', 'autonewshost' ) ),
				post && post.url && el( Outside, { href: post.url }, __( 'View post', 'autonewshost' ) )
			),
			el( 'p', { className: 'anh-m-soft' }, facts.join( ' · ' ) ),
			/* translators: 1: time, 2: time. */
			el( 'p', { className: 'anh-m-soft' }, sprintf( __( 'Last report %1$s, last check %2$s', 'autonewshost' ), when( story.last_at ), when( story.checked_at ) ) ),
			post && post.edited && el( 'p', { className: 'anh-r-note' }, __( 'The post was edited by hand. Corrections made here do not change it.', 'autonewshost' ) ),
			story.conflicts.length > 0 &&
				el(
					Section,
					{ title: __( 'Reported differently', 'autonewshost' ) },
					el( 'ul', { className: 'anh-m-list' }, story.conflicts.map( ( text, index ) => el( 'li', { key: index, className: 'anh-r-note is-error' }, text ) ) )
				),
			el(
				Section,
				{ title: __( 'Statements', 'autonewshost' ) },
				story.claims.length
					? el(
							'ul',
							{ className: 'anh-m-list' },
							story.claims.map( ( claim ) => el( Claim, { key: claim.key, claim, reports: story.reports, save: story.can.correct ? ( input ) => correct( claim, input ) : null } ) )
					  )
					: el( 'p', { className: 'anh-r-empty' }, __( 'No statements yet. They appear after the check.', 'autonewshost' ) )
			),
			post && post.text.length > 0 && el( More, { label: __( 'Read the text of the post', 'autonewshost' ) }, el( 'div', { className: 'anh-m-text' }, post.text.map( ( part, index ) => el( 'p', { key: index }, part ) ) ) ),
			el(
				Section,
				{ title: __( 'Reports', 'autonewshost' ) },
				el(
					'ul',
					{ className: 'anh-m-list' },
					story.reports.map( ( report ) => el( 'li', { key: report.id }, el( Outside, { href: report.url }, report.title ), el( 'div', { className: 'anh-m-soft' }, report.publisher + ' · ' + when( report.published_at ) ) ) )
				)
			),
			story.history.length > 0 &&
				el(
					More,
					{ label: __( 'Changes', 'autonewshost' ) },
					el(
						'ul',
						{ className: 'anh-m-list' },
						story.history.map( ( entry ) => el( 'li', { key: entry.id }, entry.statement, el( 'div', null, changeText( entry ) ), el( 'div', { className: 'anh-m-soft' }, [ when( entry.at ), entry.person ].filter( Boolean ).join( ' · ' ) ) ) )
					)
				)
		);
	}

	function topicState( topic ) {
		if ( topic.status === 'closed' ) {
			return __( 'Closed', 'autonewshost' );
		}
		return topic.running ? __( 'Running', 'autonewshost' ) : __( 'Period is over', 'autonewshost' );
	}

	const mayEditTopics = () => can( 'anh_manage_newsrooms' );

	function Topics() {
		const [ words, setWords ] = useState( '' );
		const [ status, setStatus ] = useState( '' );
		const [ page, setPage ] = useState( 1 );
		const topics = useData( query( TOPICS_PATH, { search: useSettled( words ), status, page } ) );
		useLastPage( topics, page, setPage );
		return el(
			Fragment,
			null,
			el(
				Header,
				{ title: __( 'Focus topics', 'autonewshost' ), intro: __( 'Collect the posts on one subject on a page of their own. They apply to the whole website.', 'autonewshost' ) },
				mayEditTopics() && el( Button, { variant: 'primary', href: link( AREA, TOPICS, 'neu' ) }, __( 'New focus topic', 'autonewshost' ) )
			),
			el( Tabs, { current: 'topics' } ),
			el(
				'div',
				{ className: 'anh-m-filters', role: 'search' },
				el( TextControl, {
					type: 'search',
					label: __( 'Search', 'autonewshost' ),
					value: words,
					onChange: ( value ) => {
						setWords( value );
						setPage( 1 );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el( SelectControl, {
					label: __( 'Status', 'autonewshost' ),
					value: status,
					options: [
						{ value: '', label: __( 'All', 'autonewshost' ) },
						{ value: 'running', label: __( 'Not closed', 'autonewshost' ) },
						{ value: 'closed', label: __( 'Closed', 'autonewshost' ) },
					],
					onChange: ( value ) => {
						setStatus( value );
						setPage( 1 );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			),
			topics.error && el( Failure, { error: topics.error, retry: topics.reload } ),
			! topics.data && ! topics.error && el( Loading ),
			topics.data &&
				el( List, {
					label: __( 'Focus topics', 'autonewshost' ),
					rows: topics.data,
					href: ( topic ) => link( AREA, TOPICS, topic.id ),
					empty: words || status ? __( 'No focus topic matches these filters.', 'autonewshost' ) : __( 'No focus topics yet.', 'autonewshost' ),
					page,
					pages: topics.pages,
					onPage: setPage,
					columns: [
						{ key: 'name', label: __( 'Focus topic', 'autonewshost' ) },
						{ key: 'status', label: __( 'Status', 'autonewshost' ), render: topicState },
						{ key: 'period', label: __( 'Period', 'autonewshost' ), render: ( topic ) => ( topic.from || topic.to ? day( topic.from ) + ' – ' + day( topic.to ) : __( 'Open', 'autonewshost' ) ) },
						{ key: 'events', label: __( 'Posts', 'autonewshost' ), render: ( topic ) => topic.stats.events },
					],
				} )
		);
	}

	const NEW_TOPIC = { name: '', description: '', parent: 0, image_url: '', from: '', to: '', status: 'running', rules: '', auto: false, focus_text_auto_on: true };

	function topicFields( topic, parents ) {
		return [
			{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
			{
				name: 'status',
				label: __( 'Status', 'autonewshost' ),
				type: 'select',
				options: [
					{ value: 'running', label: __( 'Running', 'autonewshost' ) },
					{ value: 'closed', label: __( 'Closed', 'autonewshost' ) },
				],
			},
			{ name: 'from', label: __( 'From', 'autonewshost' ), type: 'date' },
			{ name: 'to', label: __( 'To', 'autonewshost' ), type: 'date' },
			{
				name: 'rules',
				label: __( 'Keywords', 'autonewshost' ),
				type: 'textarea',
				help: __( 'One keyword per line. A new post with one of them joins this focus topic when it is published within the period.', 'autonewshost' ),
			},
			{ name: 'auto', label: __( 'Assign posts suggested by the AI at once', 'autonewshost' ), type: 'checkbox', help: __( 'Otherwise suggestions wait for a confirmation.', 'autonewshost' ) },
			{ name: 'description', label: __( 'Description', 'autonewshost' ), type: 'textarea', rows: 6 },
			{ name: 'focus_text_auto_on', label: __( 'Update the description automatically', 'autonewshost' ), type: 'checkbox', help: __( 'At most once a day, when new posts were added.', 'autonewshost' ) },
			topic.id && {
				name: 'focus_text_manual',
				label: __( 'Keep the description as written', 'autonewshost' ),
				type: 'checkbox',
				help: __( 'Is set by itself when you change the description.', 'autonewshost' ),
			},
			{ name: 'image_url', label: __( 'Address of the image', 'autonewshost' ), type: 'url' },
			parents.length > 0 && {
				name: 'parent',
				label: __( 'Part of', 'autonewshost' ),
				type: 'select',
				options: [ { value: 0, label: __( 'No other focus topic', 'autonewshost' ) }, ...parents.map( ( parent ) => ( { value: parent.id, label: parent.name } ) ) ],
			},
		].filter( Boolean );
	}

	function Topic( { id } ) {
		const existing = id !== 'neu';
		const loaded = useData( existing ? TOPICS_PATH + '/' + id : '' );
		const all = useData( TOPICS_PATH + '?per_page=100' );
		const back = { href: link( AREA, TOPICS ), label: __( 'All focus topics', 'autonewshost' ) };
		const topic = existing ? loaded.data : NEW_TOPIC;
		const error = loaded.error || all.error;
		if ( ! topic || ! all.data ) {
			const retry = () => ( loaded.error ? loaded : all ).reload();
			return el( Fragment, null, el( Header, { title: __( 'Focus topic', 'autonewshost' ), back } ), error ? el( Failure, { error, retry } ) : el( Loading ) );
		}
		const title = existing ? topic.name : __( 'New focus topic', 'autonewshost' );
		const page = topic.url && el( Outside, { href: topic.url }, __( 'View page', 'autonewshost' ) );
		if ( ! mayEditTopics() ) {
			return el(
				Fragment,
				null,
				el( Header, { title, intro: existing ? topic.description : '', back } ),
				existing ? el( 'div', { className: 'anh-m-line' }, el( Badge, null, topicState( topic ) ), page ) : el( Failure, { error: { message: __( 'You are not allowed to do this.', 'autonewshost' ) } } )
			);
		}
		const parents = all.data.filter( ( other ) => other.id !== topic.id );
		if ( topic.parent && ! parents.some( ( other ) => other.id === topic.parent ) ) {
			parents.push( { id: topic.parent, name: '#' + topic.parent } );
		}

		async function save( values ) {
			// Only what changed: a new description sets "keep as written" on the server, the old value of the switch would undo that.
			const data = existing ? Object.fromEntries( Object.entries( values ).filter( ( [ name, value ] ) => String( value ) !== String( topic[ name ] ) ) ) : values;
			await wp.apiFetch( { path: TOPICS_PATH + ( existing ? '/' + topic.id : '' ), method: 'POST', data } );
			go( AREA, TOPICS );
		}

		return el(
			Fragment,
			null,
			el(
				Header,
				{ title, back },
				existing &&
					el( Ask, {
						label: __( 'Delete focus topic', 'autonewshost' ),
						destructive: true,
						question: __( 'The page of the focus topic disappears from the website. Its posts stay.', 'autonewshost' ),
						onConfirm: async () => {
							await wp.apiFetch( { path: TOPICS_PATH + '/' + topic.id, method: 'DELETE' } );
							notify( __( 'The focus topic is deleted.', 'autonewshost' ) );
							go( AREA, TOPICS );
						},
					} )
			),
			existing && el( 'div', { className: 'anh-m-line' }, el( Badge, null, topicState( topic ) ), page ),
			el( Form, { fields: topicFields( topic, parents ), values: topic, onSave: save } )
		);
	}

	api.register( AREA, function ( { newsroom, path } ) {
		let page = el( Stories, { newsroom } );
		if ( path[ 0 ] === TOPICS ) {
			page = path[ 1 ] ? el( Topic, { id: path[ 1 ] } ) : el( Topics );
		} else if ( path[ 0 ] ) {
			page = el( Story, { id: encodeURIComponent( path[ 0 ] ) } );
		}
		return el( Fragment, null, el( 'style', null, STYLES ), page );
	} );
}( window.wp, window.anhRedaktion ) );
