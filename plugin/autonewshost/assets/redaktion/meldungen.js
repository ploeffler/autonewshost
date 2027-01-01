/*
 * Area "Stories" of the newsroom workspace.
 *
 *   #/meldungen                       list of stories
 *   #/meldungen/12                    one story: rating, statements, evidence, correction, new check, image, release
 *   #/meldungen/sendung               what was in the newest episode, what was not, and why
 *   #/meldungen/sendung/7             the same for one episode
 *   #/meldungen/schwerpunkte          list of focus topics
 *   #/meldungen/schwerpunkte/neu      new focus topic
 *   #/meldungen/schwerpunkte/5        one focus topic
 *   #/meldungen/schwerpunkte/ki       help of the AI: suggested posts, new focus topics, older posts, descriptions
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, Modal, SelectControl, TextControl, TextareaControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Header, List, Form, Loading, Failure, useData, link, go, can, notify } = api;
	const AREA = 'meldungen';
	const TOPICS = 'schwerpunkte';
	const STORIES_PATH = '/autonewshost/v1/meldungen';
	const TOPICS_PATH = STORIES_PATH + '/' + TOPICS;
	const SHOW = 'sendung';
	const SHOWS_PATH = '/autonewshost/v1/sendungen';

	/* What the shared styles do not cover; redaktion.css belongs to the frame. */
	const STYLES = `
.anh-m-tabs { display: flex; flex-wrap: wrap; gap: 0 20px; border-bottom: 1px solid var(--line); }
.anh-m-tabs a { display: flex; align-items: center; min-height: 44px; border-bottom: 3px solid transparent; color: var(--ink-soft); font-weight: 600; text-decoration: none; white-space: nowrap; }
.anh-m-tabs a[aria-current] { border-color: var(--link); color: var(--ink); }
.anh-m-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; align-items: end; }
.anh-m-filters .is-wide { grid-column: span 2; }
.anh-m-filters input:not([type="checkbox"]), .anh-m-filters .components-select-control select.components-select-control__input, .anh-m-fields input { min-height: 44px; font-size: 16px; }
.anh-m-filters .components-checkbox-control { display: flex; align-items: center; min-height: 44px; }
.anh-m-filters .components-base-control__label, .anh-m-filters label, .anh-m-fields .components-base-control__label, .anh-m-fields label { font-size: 16px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-r-list th, .anh-r-list td { overflow-wrap: break-word; }
.anh-m-line { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
.anh-m-badge { display: inline-block; padding: 2px 10px; border-radius: 99px; background: var(--soft, #e6ebf0); color: var(--ink); font-size: 14px; font-weight: 600; }
.anh-m-badge.is-good { background: #d3f1dc; color: #0c4a22; }
.anh-m-badge.is-warn { background: #ffecc2; color: #5c3d00; }
.anh-m-badge.is-bad { background: #ffe0dd; color: #6f110b; }
.anh-m-section { display: flex; flex-direction: column; gap: 14px; }
.anh-m-list { display: flex; flex-direction: column; gap: 14px; margin: 0; padding: 0; list-style: none; }
.anh-m-claim { display: flex; flex-direction: column; gap: 12px; padding: 16px; border: 1px solid var(--line); border-radius: 14px; overflow-wrap: anywhere; }
.anh-m-claim.is-hidden { border-style: dashed; background: var(--hover, #f3f6f9); }
.anh-m-claim h3 { margin: 0; font-size: 17px; line-height: 1.4; }
.anh-m-claim.is-hidden h3 { color: var(--ink-soft); text-decoration: line-through; }
.anh-m-soft { color: var(--ink-soft); font-size: 15px; }
.anh-m-evidence { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0 0 0 14px; border-left: 3px solid var(--line); list-style: none; }
.anh-m-evidence q { font-style: italic; }
.anh-m-fields { display: flex; flex-direction: column; gap: 14px; max-width: 640px; }
.anh-m-more summary { min-height: 44px; display: flex; align-items: center; cursor: pointer; color: var(--link); font-weight: 600; }
.anh-m-more summary::before { content: "+"; width: 20px; }
.anh-m-more[open] > summary::before { content: "–"; }
.anh-m-text { display: flex; flex-direction: column; gap: 12px; max-width: 70ch; overflow-wrap: anywhere; }
.anh-m-image { max-width: 300px; height: auto; border-radius: 14px; }
.anh-m-clip { display: block; align-self: flex-start; width: auto; max-width: 100%; max-height: 480px; border-radius: 14px; }
.anh-m-channels { display: flex; flex-wrap: wrap; gap: 8px 20px; margin: 0; padding: 0; border: 0; }
.anh-m-channels legend { margin-bottom: 8px; font-weight: 600; }
.anh-m-details { display: flex; flex-direction: column; gap: 20px; }
.anh-m-details > div { display: flex; flex-direction: column; gap: 8px; }
.anh-m-details h3 { margin: 0; font-size: 17px; }
.anh-m-details p { margin: 0; overflow-wrap: anywhere; }
.anh-m-card { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; padding: 16px; border: 1px solid var(--line); border-radius: 14px; overflow-wrap: anywhere; }
.anh-m-card h3, .anh-m-card p { margin: 0; }
.anh-m-card h3 { font-size: 17px; line-height: 1.4; }
.anh-m-code { margin: 0; padding: 12px; border-radius: 10px; background: var(--hover, #f3f6f9); font-size: 14px; white-space: pre-wrap; overflow-wrap: anywhere; }
.anh-m-counts { display: flex; flex-wrap: wrap; gap: 10px 32px; margin: 0; }
.anh-m-counts > div { display: flex; flex-direction: column-reverse; }
.anh-m-counts dt { color: var(--ink-soft); font-size: 15px; }
.anh-m-counts dd { margin: 0; font-size: 28px; font-weight: 800; line-height: 1.2; }
.anh-r-list .anh-r-actions { flex-wrap: nowrap; }
.anh-m-lamps { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
.anh-m-lamp-set { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; }
.anh-m-lamp { position: relative; display: inline-flex; }
.anh-m-lamp-dot { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; border: 2px solid var(--ink-soft, #4b5d70); border-radius: 50%; background: var(--paper, #ffffff); color: var(--ink-soft, #4b5d70); font: 700 14px/1 system-ui, sans-serif; cursor: help; }
.anh-m-lamp-dot.is-good { border-color: #0c4a22; border-radius: 50%; background: #d3f1dc; color: #0c4a22; }
.anh-m-lamp-dot.is-warn { border-color: #7a4b00; border-radius: 7px; background: #ffecc2; color: #5b3f00; }
.anh-m-lamp-dot.is-bad { border-color: #a3160d; border-radius: 5px; background: #ffe0dd; color: #6f110b; transform: rotate(45deg); }
.anh-m-lamp-dot.is-bad .anh-m-lamp-face { transform: rotate(-45deg); }
.anh-m-lamp-dot.is-none { border-style: dashed; }
.anh-m-lamp-dot:focus-visible { outline: 3px solid var(--link); outline-offset: 2px; }
.anh-m-lamp-face { display: block; }
.anh-m-lamp-more { padding: 2px 8px; border-radius: 99px; background: var(--soft, #e6ebf0); color: var(--ink-soft); font-size: 14px; font-weight: 700; }
.anh-m-lamp-box { position: absolute; top: calc(100% + 8px); left: 0; z-index: 20; display: flex; flex-direction: column; gap: 6px; width: max-content; min-width: 180px; max-width: 280px; padding: 12px; border: 1px solid var(--line); border-radius: 12px; background: var(--paper, #ffffff); box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18); font-size: 15px; line-height: 1.4; overflow-wrap: anywhere; }
.anh-m-lamp-box strong { font-weight: 700; }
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

	const STATES = {
		in: { label: __( 'In the show', 'autonewshost' ), tone: 'is-good' },
		held: { label: __( 'Held', 'autonewshost' ), tone: 'is-warn' },
		out: { label: __( 'Not in the show', 'autonewshost' ), tone: '' },
	};
	/* Why a story was not in an episode: Selection\Reason, the reasons of the script and those of Coverage\Overview. */
	const REASONS = {
		no_post: __( 'There was no post about it yet.', 'autonewshost' ),
		held: __( 'The check held it back.', 'autonewshost' ),
		editorial_false: __( 'The newsroom judged a statement in it as wrong.', 'autonewshost' ),
		outdated: __( 'Nothing new in the period of the show.', 'autonewshost' ),
		not_breaking: __( 'It was not breaking news.', 'autonewshost' ),
		language: __( 'It is in another language than the show.', 'autonewshost' ),
		newsroom: __( 'It belongs to another newsroom.', 'autonewshost' ),
		section: __( 'The show does not cover this section.', 'autonewshost' ),
		rating: __( 'The show does not accept this rating.', 'autonewshost' ),
		already_sent: __( 'The show has already reported it, and there was nothing new.', 'autonewshost' ),
		blocked_term: __( 'It contains a blocked term.', 'autonewshost' ),
		blocked_source: __( 'Without a blocked source there is not enough evidence.', 'autonewshost' ),
		max_items: __( 'The show already had its highest number of stories.', 'autonewshost' ),
		too_long: __( 'There was not enough time left in the show.', 'autonewshost' ),
		focus: __( 'It does not belong to the focus topic of the show.', 'autonewshost' ),
		few_media: __( 'Too few outlets reported it for this format.', 'autonewshost' ),
		no_positions: __( 'No outlets with different positions were found for it.', 'autonewshost' ),
		no_warning_in_language: __( 'The language of the show has no wording for the warning this rating needs.', 'autonewshost' ),
		claims_rejected: __( 'The newsroom rejected its statements.', 'autonewshost' ),
		nothing_to_compare: __( 'There were not enough reports to compare.', 'autonewshost' ),
		no_text_in_language: __( 'There was no text in the language of the show.', 'autonewshost' ),
		no_claims: __( 'It had no checked statement to tell.', 'autonewshost' ),
		in_progress: __( 'It is chosen, but the episode is not finished yet.', 'autonewshost' ),
		not_written: __( 'It was chosen, but the episode has no text about it.', 'autonewshost' ),
		not_stored: __( 'Reason not stored', 'autonewshost' ),
	};

	const choices = ( labels, all ) => [ { value: '', label: all }, ...Object.keys( labels ).map( ( value ) => ( { value, label: labels[ value ].label || labels[ value ] } ) ) ];

	/* In the time zone of the website, as everywhere else in the workspace. */
	function when( seconds ) {
		return seconds ? wp.date.dateI18n( wp.date.getSettings().formats.datetime, seconds * 1000 ) : '–';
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

	/* Colour and form of a lamp, so the rating also reads without colour. */
	const LAMPS = {
		multiple: { tone: 'is-good', symbol: '\u2713' },
		official: { tone: 'is-good', symbol: '\u2713' },
		single: { tone: 'is-warn', symbol: '!' },
		contradictory: { tone: 'is-bad', symbol: '\u00d7' },
		unverifiable: { tone: 'is-none', symbol: '?' },
		held: { tone: 'is-bad', symbol: '\u00d7' },
	};
	/* Statements backed by more than one outlet, or by a secured source. */
	const BACKED = [ 'multiple', 'official' ];
	const LAMP_LIMIT = 6;
	/* The stored rating "single" means: at least one statement rests on one source only. */
	const NOT_ALL_BACKED = __( 'Not everything backed by several outlets', 'autonewshost' );
	const RATINGS_FILTER = { ...RATINGS, single: { label: NOT_ALL_BACKED, tone: RATINGS.single.tone } };

	/* The anchor of a statement in the opened story; a key is a long hash. */
	const statementId = ( key ) => 'anh-m-aussage-' + String( key || '' ).slice( 0, 12 );

	/* A lamp of the list opens one statement of the story and scrolls to it. */
	let wantedStatement = '';

	/* Scrolls to a statement of the story that is open; otherwise the story is opened first. */
	function goToStatement( key ) {
		const target = document.getElementById( statementId( key ) );
		if ( target ) {
			target.scrollIntoView( { block: 'center' } );
			return;
		}
		wantedStatement = key;
	}

	function Lamp( { claim, story } ) {
		const [ open, setOpen ] = useState( false );
		/* Opened by a tap: pointing away must not take it with it. */
		const [ pinned, setPinned ] = useState( false );
		const holder = useRef( null );
		const lamp = LAMPS[ claim.rating ] || { tone: 'is-none', symbol: '?' };
		const rating = RATINGS[ claim.rating ];
		const name = rating ? rating.label : claim.rating;
		const flags = [ ...new Set( ( claim.flags || [] ).map( ( flag ) => FLAGS[ flag ] ).filter( Boolean ) ) ];
		const box = 'anh-m-lamp-' + String( claim.key || '' ).slice( 0, 12 );
		const shown = open || pinned;
		const close = () => {
			setOpen( false );
			setPinned( false );
		};
		useEffect(
			() => {
				if ( ! shown ) {
					return undefined;
				}
				const away = ( event ) => {
					if ( holder.current && ! holder.current.contains( event.target ) ) {
						close();
					}
				};
				document.addEventListener( 'pointerdown', away );
				return () => document.removeEventListener( 'pointerdown', away );
			},
			[ shown ]
		);
		return el(
			'span',
			{
				className: 'anh-m-lamp',
				ref: holder,
				onMouseEnter: () => setOpen( true ),
				onMouseLeave: () => setOpen( false ),
				onBlur: ( event ) => event.currentTarget.contains( event.relatedTarget ) || close(),
			},
			el(
				'button',
				{
					type: 'button',
					className: 'anh-m-lamp-dot ' + lamp.tone,
					'aria-label': name + ': ' + claim.text,
					'aria-expanded': shown,
					'aria-describedby': shown ? box : undefined,
					/* Only the keyboard opens on focus, so that a tap is left to the click below. */
					onFocus: ( event ) => event.target.matches( ':focus-visible' ) && setOpen( true ),
					onClick: () => setPinned( ! pinned ),
					onKeyDown: ( event ) => 'Escape' === event.key && close(),
				},
				el( 'span', { className: 'anh-m-lamp-face', 'aria-hidden': 'true' }, lamp.symbol )
			),
			shown &&
				el(
					'span',
					{ className: 'anh-m-lamp-box', id: box },
					el( 'strong', null, claim.text ),
					el( 'span', null, name ),
					claim.publishers && claim.publishers.length > 0 && el( 'span', { className: 'anh-m-soft' }, sprintf( __( 'Outlets: %s', 'autonewshost' ), claim.publishers.join( ', ' ) ) ),
					flags.length > 0 && el( 'span', { className: 'anh-m-soft' }, flags.join( ' ' ) ),
					el( 'a', { href: link( AREA, story.id ), onClick: () => goToStatement( claim.key ) }, __( 'Go to the statement', 'autonewshost' ) )
				)
		);
	}

	function Lamps( { claims, story } ) {
		if ( ! claims || claims.length === 0 ) {
			return null;
		}
		const shown = claims.slice( 0, LAMP_LIMIT );
		const rest = claims.slice( LAMP_LIMIT );
		if ( rest.length > 0 ) {
			/* Red and yellow stay visible when the row is cut short. */
			const worst = rest.find( ( claim ) => 'contradictory' === claim.rating ) || rest.find( ( claim ) => 'single' === claim.rating );
			if ( worst ) {
				shown[ shown.length - 1 ] = worst;
			}
		}
		const hidden = claims.length - shown.length;
		const backed = claims.filter( ( claim ) => BACKED.includes( claim.rating ) ).length;
		return el(
			'span',
			{ className: 'anh-m-lamps' },
			el(
				'span',
				{ className: 'anh-m-lamp-set' },
				shown.map( ( claim ) => el( Lamp, { key: claim.key, claim, story } ) ),
				hidden > 0 && el( 'span', { className: 'anh-m-lamp-more', 'aria-label': sprintf( _n( '%d further statement', '%d further statements', hidden, 'autonewshost' ), hidden ) }, '+' + hidden )
			),
			/* translators: 1: number of statements, 2: number of statements. */
			el( 'span', { className: 'anh-m-soft' }, sprintf( __( '%1$d of %2$d statements well backed', 'autonewshost' ), backed, claims.length ) )
		);
	}

	/* "Single source" only when a single outlet reported the story. */
	function StoryRating( { story } ) {
		if ( 'single' === story.rating && story.publishers > 1 ) {
			return el( Badge, { tone: 'is-warn' }, NOT_ALL_BACKED );
		}
		return el( Rating, { value: story.rating, status: story.status } );
	}

	function Tabs( { current } ) {
		const tab = ( key, href, label ) => el( 'a', { href, 'aria-current': current === key ? 'page' : undefined }, label );
		return el(
			'nav',
			{ className: 'anh-m-tabs', 'aria-label': __( 'Stories', 'autonewshost' ) },
			tab( 'stories', link( AREA ), __( 'Stories', 'autonewshost' ) ),
			tab( 'show', link( AREA, SHOW ), __( 'What was in the show?', 'autonewshost' ) ),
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
						size: 'medium',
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
				select( 'rating', __( 'Rating', 'autonewshost' ), choices( RATINGS_FILTER, __( 'All', 'autonewshost' ) ) ),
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
							render: ( story ) => el( 'span', { className: 'anh-m-line' }, el( Lamps, { claims: 'checked' === story.status ? story.claims : null, story } ), el( StoryRating, { story } ), story.breaking && el( Badge, { tone: 'is-bad' }, __( 'Breaking', 'autonewshost' ) ) ),
						},
						{ key: 'publishers', label: __( 'Outlets', 'autonewshost' ) },
						{ key: 'post', label: __( 'Post', 'autonewshost' ), render: ( story ) => ( story.post ? POSTS[ story.post.status ] || story.post.status : '–' ) },
						{ key: 'last_at', label: __( 'Last report', 'autonewshost' ), render: ( story ) => when( story.last_at ) },
					],
				} )
		);
	}

	function reasonText( { reason, detail } ) {
		const text = Object.hasOwn( REASONS, reason ) ? REASONS[ reason ] : __( 'It was left out for another reason.', 'autonewshost' );
		let more = Object.hasOwn( REASONS, reason ) ? detail : '';
		if ( reason === 'rating' && RATINGS[ detail ] ) {
			more = RATINGS[ detail ].label;
		} else if ( reason === 'too_long' && detail ) {
			/* translators: %s: number of seconds. */
			more = sprintf( __( 'about %s seconds', 'autonewshost' ), detail );
		}
		return more ? text.replace( /\.$/, '' ) + ' (' + more + ').' : text;
	}

	/* Statements and reports of a story, loaded when somebody opens them. */
	function Evidence( { id } ) {
		const { data, error, reload } = useData( STORIES_PATH + '/' + id );
		if ( ! data ) {
			return error ? el( Failure, { error, retry: reload } ) : el( Loading );
		}
		return el(
			'div',
			{ className: 'anh-m-section' },
			data.claims.length > 0 && el( 'ul', { className: 'anh-m-list' }, data.claims.map( ( claim ) => el( Claim, { key: claim.key, claim, reports: data.reports } ) ) ),
			el( 'h4', null, __( 'Reports', 'autonewshost' ) ),
			el( Reports, { reports: data.reports } )
		);
	}

	function ShownStory( { story } ) {
		const [ open, setOpen ] = useState( false );
		const state = STATES[ story.state ];
		return el(
			'li',
			{ className: 'anh-m-claim' },
			el( 'div', { className: 'anh-m-line' }, el( Badge, { tone: state.tone }, state.label ), ( story.state !== 'held' || story.rating !== 'held' ) && el( StoryRating, { story } ) ),
			el( 'h3', null, el( 'a', { href: link( AREA, story.id ) }, titleOf( story ) ) ),
			story.state !== 'in' && el( 'p', null, reasonText( story ) ),
			story.summary && el( 'p', { className: 'anh-m-soft' }, story.summary ),
			/* translators: %d: number of outlets. */
			el( 'p', { className: 'anh-m-soft' }, [ sprintf( _n( '%d outlet', '%d outlets', story.publishers, 'autonewshost' ), story.publishers ), when( story.last_at ), story.section ].filter( Boolean ).join( ' · ' ) ),
			el( More, { label: __( 'Evidence', 'autonewshost' ), onOpen: () => setOpen( true ) }, open && el( Evidence, { id: story.id } ) )
		);
	}

	function ShownStories( { stories, page, setPage, label, filtered } ) {
		if ( ! stories.data ) {
			return stories.error ? el( Failure, { error: stories.error, retry: stories.reload } ) : el( Loading );
		}
		return el(
			Fragment,
			null,
			stories.data.length > 0 ? el( 'ul', { className: 'anh-m-list' }, stories.data.map( ( story ) => el( ShownStory, { key: story.id, story } ) ) ) : el( 'p', { className: 'anh-r-empty' }, filtered ? __( 'No story matches these filters.', 'autonewshost' ) : __( 'There are no stories here.', 'autonewshost' ) ),
			stories.pages > 1 &&
				el(
					'nav',
					{ className: 'anh-r-pages', 'aria-label': label },
					el( Button, { variant: 'secondary', disabled: page <= 1, onClick: () => setPage( page - 1 ) }, __( 'Previous', 'autonewshost' ) ),
					/* translators: 1: current page, 2: number of pages. */
					el( 'span', null, sprintf( __( 'Page %1$d of %2$d', 'autonewshost' ), page, stories.pages ) ),
					el( Button, { variant: 'secondary', disabled: page >= stories.pages, onClick: () => setPage( page + 1 ) }, __( 'Next', 'autonewshost' ) )
				)
		);
	}

	/* The stories of one episode, those of several outlets first. */
	function EpisodeStories( { id } ) {
		const [ words, setWords ] = useState( '' );
		const [ state, setState ] = useState( '' );
		const [ page, setPage ] = useState( 1 );
		const [ singlePage, setSinglePage ] = useState( 1 );
		const path = STORIES_PATH + '/folgen/' + id;
		const search = useSettled( words );
		const overview = useData( path );
		const several = useData( query( path + '/meldungen', { media: 'several', state, search, page } ) );
		const single = useData( query( path + '/meldungen', { media: 'single', state, search, page: singlePage } ) );
		useLastPage( several, page, setPage );
		useLastPage( single, singlePage, setSinglePage );
		const { data } = overview;
		if ( ! data ) {
			return overview.error ? el( Failure, { error: overview.error, retry: overview.reload } ) : el( Loading );
		}

		const change = ( set ) => ( value ) => {
			set( value );
			setPage( 1 );
			setSinglePage( 1 );
		};
		const { episode, counts } = data;
		const notes = [
			! data.recorded &&
				( counts.in > 0 || counts.out > 0 ) &&
				/* translators: %d: number of days. */
				sprintf( __( 'For this episode the reasons of the selection are not stored: it is older than this overview, or older than %d days.', 'autonewshost' ), data.days ),
			/* translators: %d: number of stories. */
			data.cut > 0 && sprintf( _n( '%d more story was not in the show. Its reason was not stored because there were too many.', '%d more stories were not in the show. Their reasons were not stored because there were too many.', data.cut, 'autonewshost' ), data.cut ),
			/* translators: %d: number of stories. */
			data.gone > 0 && sprintf( _n( '%d story of this episode has been removed since.', '%d stories of this episode have been removed since.', data.gone, 'autonewshost' ), data.gone ),
		].filter( Boolean );
		return el(
			Fragment,
			null,
			el(
				'div',
				{ className: 'anh-m-line' },
				el( 'h2', null, [ episode.show, when( episode.planned_at || episode.created_at ) ].filter( Boolean ).join( ', ' ) ),
				el( Badge, null, episode.status_label ),
				el( 'a', { href: link( 'sendungen', 'folgen', episode.id ) }, __( 'Open episode', 'autonewshost' ) )
			),
			el( 'dl', { className: 'anh-m-counts' }, Object.keys( STATES ).map( ( key ) => el( 'div', { key }, el( 'dt', null, STATES[ key ].label ), el( 'dd', null, counts[ key ] ) ) ) ),
			notes.map( ( note ) => el( 'p', { key: note, className: 'anh-m-soft' }, note ) ),
			el(
				'div',
				{ className: 'anh-m-filters', role: 'search' },
				el( 'div', { className: 'is-wide' }, el( TextControl, { type: 'search', label: __( 'Search', 'autonewshost' ), value: words, onChange: change( setWords ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ) ),
				el( SelectControl, { label: __( 'Status', 'autonewshost' ), value: state, options: choices( STATES, __( 'All', 'autonewshost' ) ), onChange: change( setState ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } )
			),
			el( Section, { title: __( 'Reported by several outlets', 'autonewshost' ) }, el( ShownStories, { stories: several, filtered: Boolean( search || state ), page, setPage, label: __( 'Reported by several outlets', 'autonewshost' ) } ) ),
			( single.total > 0 || single.error ) &&
				el(
					More,
					/* translators: %d: number of stories. */
					{ label: sprintf( __( 'Reported by one outlet only (%d)', 'autonewshost' ), single.total ) },
					el( ShownStories, { stories: single, page: singlePage, setPage: setSinglePage, label: __( 'Reported by one outlet only', 'autonewshost' ) } )
				)
		);
	}

	/* What was in an episode, what was not, and why. Without an id it is the newest finished one. */
	function ShowContents( { newsroom, id } ) {
		const [ show, setShow ] = useState( '' );
		const shows = useData( query( SHOWS_PATH, { newsroom, per_page: 100 } ) );
		const episodes = useData( query( SHOWS_PATH + '/folgen', { newsroom, show, status: 'approved,pending,draft,rejected,skipped', per_page: 100 } ) );
		const before = useRef( newsroom );
		useEffect( () => {
			// The episode belongs to the newsroom chosen before.
			if ( before.current !== newsroom ) {
				before.current = newsroom;
				setShow( '' );
				go( AREA, SHOW );
			}
		}, [ newsroom ] );
		const failed = [ shows, episodes ].find( ( data ) => data.error );
		const list = episodes.data || [];
		const chosen = id || ( list[ 0 ] && String( list[ 0 ].id ) ) || '';
		const options = list.map( ( episode ) => ( { value: String( episode.id ), label: [ when( episode.planned_at || episode.created_at ), ! show && episode.show, episode.status_label ].filter( Boolean ).join( ' · ' ) } ) );
		if ( chosen && ! options.some( ( option ) => option.value === chosen ) ) {
			options.push( { value: chosen, label: '#' + chosen } );
		}
		return el(
			Fragment,
			null,
			el( Header, { title: __( 'What was in the show?', 'autonewshost' ), intro: __( 'Which stories an episode told, which it did not, and why. Only the newsroom sees this.', 'autonewshost' ) } ),
			el( Tabs, { current: 'show' } ),
			failed && el( Failure, { error: failed.error, retry: failed.reload } ),
			! failed && ( ! shows.data || ! episodes.data ) && el( Loading ),
			shows.data &&
				episodes.data &&
				el(
					'div',
					{ className: 'anh-m-filters' },
					el( SelectControl, {
						label: __( 'Show', 'autonewshost' ),
						value: show,
						options: [ { value: '', label: __( 'All shows', 'autonewshost' ) }, ...shows.data.map( ( entry ) => ( { value: String( entry.id ), label: entry.title } ) ) ],
						onChange: ( value ) => {
							setShow( value );
							go( AREA, SHOW );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					options.length > 0 && el( 'div', { className: 'is-wide' }, el( SelectControl, { label: __( 'Episode', 'autonewshost' ), value: chosen, options, onChange: ( value ) => go( AREA, SHOW, value ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ) )
				),
			episodes.data && ! chosen && el( 'p', { className: 'anh-r-empty' }, __( 'No finished episode yet.', 'autonewshost' ) ),
			chosen && el( EpisodeStories, { key: chosen, id: encodeURIComponent( chosen ) } )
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
			{ id: statementId( claim.key ), className: 'anh-m-claim' + ( claim.hidden ? ' is-hidden' : '' ) },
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

	function Reports( { reports } ) {
		return el(
			'ul',
			{ className: 'anh-m-list' },
			reports.map( ( report ) => el( 'li', { key: report.id }, el( Outside, { href: report.url }, report.title ), el( 'div', { className: 'anh-m-soft' }, [ report.publisher, when( report.published_at ), report.found && __( 'found by web search', 'autonewshost' ) ].filter( Boolean ).join( ' · ' ) ) ) )
		);
	}

	function Section( { title, children } ) {
		return el( 'section', { className: 'anh-m-section' }, el( 'h2', null, title ), children );
	}

	function More( { label, onOpen, children } ) {
		return el( 'details', { className: 'anh-m-more', onToggle: ( event ) => onOpen && event.currentTarget.open && onOpen() }, el( 'summary', null, label ), children );
	}

	/* How the last check came to its result. */
	function CheckDetails( { path } ) {
		const { data, error, reload } = useData( path );
		if ( ! data ) {
			return error ? el( Failure, { error, retry: reload } ) : el( Loading );
		}
		const { image, tools, similarity, owners, countries } = data;
		const part = ( title, ...children ) => el( 'div', null, el( 'h3', null, title ), ...children );
		const percent = ( value ) => Math.round( value * 100 );
		return el(
			'div',
			{ className: 'anh-m-details' },
			( owners.length > 0 || countries.length > 0 ) &&
				part(
					__( 'Origin of the reports', 'autonewshost' ),
					/* translators: %s: owners */
					owners.length > 0 && el( 'p', null, sprintf( __( 'Owners: %s', 'autonewshost' ), owners.join( ', ' ) ) ),
					/* translators: %s: countries */
					countries.length > 0 && el( 'p', null, sprintf( __( 'Countries: %s', 'autonewshost' ), countries.join( ', ' ) ) )
				),
			part(
				__( 'Image choice', 'autonewshost' ),
				! image && el( 'p', { className: 'anh-m-soft' }, __( 'No image run recorded yet.', 'autonewshost' ) ),
				/* translators: %s: reason. */
				image && image.reason && el( 'p', null, sprintf( __( 'Assessment of the check: %s', 'autonewshost' ), image.reason ) ),
				image &&
					image.stages.length > 0 &&
					el(
						'ul',
						{ className: 'anh-m-evidence' },
						image.stages.map( ( stage ) => el( 'li', { key: stage.name }, stage.taken ? el( 'strong', null, stage.name + ': ' + stage.status ) : stage.name + ': ' + stage.status ) )
					),
				image && image.prompt && el( More, { label: __( 'AI prompt', 'autonewshost' ) }, el( 'pre', { className: 'anh-m-code' }, image.prompt ) )
			),
			part(
				__( 'Tools in this check', 'autonewshost' ),
				! tools && el( 'p', { className: 'anh-m-soft' }, __( 'The AI used no tools.', 'autonewshost' ) ),
				tools && tools.failed && el( 'p', null, __( 'Tools were tried and failed, the check went on without them.', 'autonewshost' ) ),
				tools &&
					tools.calls.length > 0 &&
					el(
						'ul',
						{ className: 'anh-m-list' },
						tools.calls.map( ( call, index ) =>
							el( 'li', { key: index }, el( 'strong', null, call.tool ), ! call.ok && ' – ' + __( 'did not work', 'autonewshost' ), el( 'pre', { className: 'anh-m-code' }, [ call.input, call.result ].filter( Boolean ).join( '\n\n' ) ) )
						)
					),
				tools && data.errors_url && ( tools.failed || tools.calls.some( ( call ) => ! call.ok ) ) && el( 'p', null, el( 'a', { href: data.errors_url }, __( 'Show the error messages', 'autonewshost' ) ) ),
				tools &&
					tools.hints.length > 0 &&
					el(
						Fragment,
						null,
						el( 'p', null, __( 'Sources to check (found by tools, not evidence):', 'autonewshost' ) ),
						el( 'ul', { className: 'anh-m-evidence' }, tools.hints.map( ( href, index ) => el( 'li', { key: index }, el( Outside, { href }, href ) ) ) )
					)
			),
			similarity &&
				part(
					__( 'Similarity of the reports', 'autonewshost' ),
					similarity.length
						? el( List, {
								label: __( 'Similarity of the reports', 'autonewshost' ),
								rows: similarity.map( ( pair, id ) => ( { ...pair, id } ) ),
								columns: [
									{ key: 'pair', label: __( 'Pair', 'autonewshost' ), render: ( pair ) => pair.a + ' / ' + pair.b },
									{ key: 'shingle', label: __( 'Text (%)', 'autonewshost' ), render: ( pair ) => percent( pair.shingle ) },
									{ key: 'lead', label: __( 'Opening (%)', 'autonewshost' ), render: ( pair ) => percent( pair.lead ) },
									{ key: 'facts', label: __( 'Facts (%)', 'autonewshost' ), render: ( pair ) => percent( pair.facts ) },
									{ key: 'agency', label: __( 'Agency', 'autonewshost' ), render: ( pair ) => pair.agency || '–' },
									{ key: 'related', label: __( 'Same origin', 'autonewshost' ), render: ( pair ) => ( pair.related ? __( 'yes', 'autonewshost' ) : __( 'no', 'autonewshost' ) ) },
								],
						  } )
						: el( 'p', { className: 'anh-m-soft' }, __( 'There is only one report.', 'autonewshost' ) )
				)
		);
	}

	/* Why a post has no image of its own, and a new try. create( overrule ) sends it. */
	function ImageDialog( { path, create, close } ) {
		const { data, error, reload } = useData( path );
		const [ busy, setBusy ] = useState( '' );
		const [ failure, setFailure ] = useState( null );

		async function run( overrule ) {
			if ( busy ) {
				return;
			}
			setBusy( overrule ? 'overrule' : 'create' );
			setFailure( null );
			try {
				await create( overrule );
				close();
			} catch ( problem ) {
				setFailure( problem );
				setBusy( '' );
			}
		}

		const button = ( name, label, variant ) => el( Button, { variant, isBusy: busy === name, 'aria-disabled': Boolean( busy ), onClick: () => run( name === 'overrule' ) }, label );
		return el(
			Modal,
			{ title: __( 'Create image', 'autonewshost' ), size: 'medium', onRequestClose: close },
			el(
				'div',
				{ className: 'anh-m-section' },
				failure && el( Failure, { error: failure } ),
				! data && ( error ? el( Failure, { error, retry: reload } ) : el( Loading ) ),
				data && data.reasons.length > 0 && el( 'p', null, __( 'Why there is no AI image yet:', 'autonewshost' ) ),
				data &&
					data.reasons.length > 0 &&
					el(
						'ul',
						{ className: 'anh-m-evidence' },
						data.reasons.map( ( reason, index ) => el( 'li', { key: index }, reason.text, reason.overridable && ' (' + __( 'can be overruled', 'autonewshost' ) + ')' ) )
					),
				data &&
					/* translators: %s: kind of image, such as "AI image". */
					el( 'p', null, data.next ? sprintf( __( 'A new try would take: %s', 'autonewshost' ), data.next ) : __( 'Without overruling a reason, a new try would find no image.', 'autonewshost' ) ),
				data && ( data.create || data.overrule ) && el( 'p', { className: 'anh-m-soft' }, __( 'An AI image costs money and always carries its mark. This can take a minute.', 'autonewshost' ) ),
				data &&
					el(
						'div',
						{ className: 'anh-r-actions' },
						data.create && button( 'create', __( 'Create image', 'autonewshost' ), 'primary' ),
						data.overrule && button( 'overrule', __( 'Overrule and create', 'autonewshost' ), data.create ? 'secondary' : 'primary' ),
						el( Button, { variant: 'tertiary', onClick: close }, data.create || data.overrule ? __( 'Cancel', 'autonewshost' ) : __( 'Close', 'autonewshost' ) )
					)
			)
		);
	}

	/* Image of the post, and the way to one. */
	function PostImage( { post, path, create } ) {
		const [ open, setOpen ] = useState( false );
		return el(
			Section,
			{ title: __( 'Image of the post', 'autonewshost' ) },
			post.image_url && el( 'img', { className: 'anh-m-image', src: post.image_url, alt: '' } ),
			! post.image_own && el( 'p', { className: 'anh-m-soft' }, post.image_url ? __( 'This is the default image of the website.', 'autonewshost' ) : __( 'The post has no image.', 'autonewshost' ) ),
			! post.image_own && create && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setOpen( true ) }, __( 'Create image', 'autonewshost' ) ) ),
			open && el( ImageDialog, { path, create, close: () => setOpen( false ) } )
		);
	}

	function changeText( entry ) {
		const action = {
			hide: __( 'hidden', 'autonewshost' ),
			show: __( 'shown again', 'autonewshost' ),
			verdict: VERDICTS[ entry.verdict ] || entry.verdict,
		}[ entry.action ];
		return [ action || entry.action, entry.reason ].filter( Boolean ).join( ' – ' );
	}

	const RESEARCH_REASONS = {
		no_researcher: __( 'The newsroom has no active member with the role Deep-Search.', 'autonewshost' ),
		ai: __( 'The connection to the AI is not available.', 'autonewshost' ),
		/* Records stored before the limits were named apart keep this general reason. */
		limit: __( 'A limit for searches and article texts is used up.', 'autonewshost' ),
		errors: __( 'The search is switched off after several failures in a row.', 'autonewshost' ),
		unavailable: __( 'A connection for the news search or for article texts is missing.', 'autonewshost' ),
		search: __( 'The search did not work.', 'autonewshost' ),
		removed: __( 'A report found before has been removed.', 'autonewshost' ),
	};
	/* Why a hit of the search counts or not. */
	const HITS = {
		found: __( 'Counts: same event', 'autonewshost' ),
		address: __( 'Address is not allowed', 'autonewshost' ),
		domain: __( 'Domain is not allowed', 'autonewshost' ),
		own_site: __( 'Own website', 'autonewshost' ),
		social: __( 'Social network', 'autonewshost' ),
		forum: __( 'Forum', 'autonewshost' ),
		press_portal: __( 'Press release portal', 'autonewshost' ),
		same_medium: __( 'Same outlet', 'autonewshost' ),
		same_owner: __( 'Same owner', 'autonewshost' ),
		opinion: __( 'Opinion piece', 'autonewshost' ),
		old: __( 'Too old', 'autonewshost' ),
		not_fetched: __( 'Not fetched: enough texts', 'autonewshost' ),
		robots: __( 'The website does not allow fetching', 'autonewshost' ),
		fetch_error: __( 'Text could not be fetched', 'autonewshost' ),
		no_text: __( 'No text', 'autonewshost' ),
		short: __( 'Text too short', 'autonewshost' ),
		paywall: __( 'Paywall', 'autonewshost' ),
		consent_or_login: __( 'Only with consent or sign-in', 'autonewshost' ),
		known: __( 'Already part of this story', 'autonewshost' ),
		other_story: __( 'Belongs to a story with its own post', 'autonewshost' ),
		same_report: __( 'Copy of the same report', 'autonewshost' ),
		other_event: __( 'Different event', 'autonewshost' ),
		ai_error: __( 'The AI could not judge it', 'autonewshost' ),
		not_stored: __( 'Could not be stored', 'autonewshost' ),
	};

	function researchText( research ) {
		const reason = [ RESEARCH_REASONS[ research.reason ], research.detail ].filter( Boolean ).join( ' ' );
		const texts = {
			/* translators: %s: time. */
			found: sprintf( __( 'Counter research on %s: further reports found.', 'autonewshost' ), when( research.at ) ),
			/* translators: %s: time. */
			none: sprintf( __( 'Counter research on %s: no further report. This does not mean that the story is wrong.', 'autonewshost' ), when( research.at ) ),
			waiting: __( 'The counter research is waiting.', 'autonewshost' ) + ' ' + reason,
			error: __( 'The counter research did not work.', 'autonewshost' ) + ' ' + reason,
		};
		return texts[ research.status ] || __( 'Not searched yet.', 'autonewshost' );
	}

	/* Which limit holds the counter research back and where it is changed. */
	function ResearchLimit( { limit } ) {
		if ( ! limit ) {
			return null;
		}
		const change = __( 'Change the limit', 'autonewshost' );
		return el(
			'p',
			{ className: 'anh-m-soft' },
			limit.name,
			' ',
			limit.url ? ( limit.workspace ? el( 'a', { href: limit.url }, change ) : el( Outside, { href: limit.url }, change ) ) : limit.who
		);
	}

	/* Further reports the virtual member Deep-Search looked for, and the way to do it by hand. */
	function CounterResearch( { research, start } ) {
		const facts = [
			/* translators: %s: name of the virtual staff member. */
			research.searcher && sprintf( __( 'Counter research: %s, virtual', 'autonewshost' ), research.searcher ),
			research.manual && __( 'started by hand', 'autonewshost' ),
			/* translators: %s: amount of money. */
			research.cost && sprintf( __( 'Cost of search and texts: %s', 'autonewshost' ), research.cost ),
		].filter( Boolean );
		return el(
			Section,
			{ title: __( 'Counter research', 'autonewshost' ) },
			el( 'p', null, researchText( research ).trim() ),
			el( ResearchLimit, { limit: research.limit } ),
			facts.length > 0 && el( 'p', { className: 'anh-m-soft' }, facts.join( ' · ' ) ),
			research.can &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Ask, {
						label: __( 'Start counter research', 'autonewshost' ),
						/* translators: %s: amount of money. */
						question: sprintf( __( 'Searches for further reports and checks the story with what counts. Search and article texts cost at most %s, the AI check comes on top. This can take a few minutes.', 'autonewshost' ), research.estimate ),
						onConfirm: start,
					} )
				),
			research.query &&
				el(
					More,
					{ label: __( 'Search terms, hits and reasons', 'autonewshost' ) },
					el(
						'div',
						{ className: 'anh-m-section' },
						/* translators: %s: search terms. */
						el( 'p', null, sprintf( __( 'Search terms: %s', 'autonewshost' ), research.query ) ),
						/* translators: %s: name of an authority, court or similar. */
						research.primary && el( 'p', null, sprintf( __( 'Also searched for the primary source: %s', 'autonewshost' ), research.primary ) ),
						/* translators: %d: number of hits. */
						el( 'p', null, sprintf( _n( '%d hit', '%d hits', research.hits, 'autonewshost' ), research.hits ) ),
						el(
							'ul',
							{ className: 'anh-m-list' },
							research.protocol.map( ( step, index ) =>
								el( 'li', { key: index }, el( Outside, { href: step.url }, step.title || step.url ), el( 'div', { className: 'anh-m-soft' }, HITS[ step.result ] || step.result ) )
							)
						)
					)
				)
		);
	}

	const CLIP_STATES = {
		queued: __( 'The clip is waiting to be made.', 'autonewshost' ),
		running: __( 'The clip is being made.', 'autonewshost' ),
		failed: __( 'The clip could not be made.', 'autonewshost' ),
	};
	const CLIP_POSTS = {
		queued: __( 'Waits to be sent', 'autonewshost' ),
		sending: __( 'Being sent', 'autonewshost' ),
		published: __( 'Published', 'autonewshost' ),
		failed: __( 'Sending failed', 'autonewshost' ),
		unknown: __( 'It may have arrived. Please look there.', 'autonewshost' ),
		recall: __( 'Being taken back', 'autonewshost' ),
		withdrawn: __( 'Taken back', 'autonewshost' ),
		kept: __( 'Still online. Delete it by hand.', 'autonewshost' ),
		cancelled: __( 'Not sent', 'autonewshost' ),
	};
	const FORMAT_NAMES = { '9:16': __( 'Upright (9:16)', 'autonewshost' ), '16:9': __( 'Landscape (16:9)', 'autonewshost' ) };

	/* Amounts of the offer are millionths of a US dollar. */
	const usd = ( micro ) => ( micro / 1000000 ).toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) + ' USD';

	/* A video cannot send headers: the nonce goes into the address. */
	const withNonce = ( url ) => url + ( url.includes( '?' ) ? '&' : '?' ) + '_wpnonce=' + encodeURIComponent( wp.apiFetch.nonceMiddleware.nonce );

	const choiceOptions = ( list, first ) => [ ...( first ? [ first ] : [] ), ...Object.entries( list ).map( ( [ value, label ] ) => ( { value, label } ) ) ];

	/* Presenter, studio, format and length, for one clip and as the choice of the newsroom. */
	function ClipChoice( { choices: offered, value, onChange } ) {
		const change = ( name ) => ( next ) => onChange( { ...value, [ name ]: next } );
		const select = ( name, label, options ) =>
			el( SelectControl, { label, value: String( value[ name ] ), options, onChange: change( name ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
		return el(
			'div',
			{ className: 'anh-m-filters' },
			select( 'person', __( 'Presenter', 'autonewshost' ), choiceOptions( offered.people, Number( value.person ) ? null : { value: '0', label: __( 'Please choose', 'autonewshost' ), disabled: true } ) ),
			select( 'studio', __( 'Studio', 'autonewshost' ), choiceOptions( offered.studios, { value: '0', label: __( 'Standard studio', 'autonewshost' ) } ) ),
			select( 'format', __( 'Format', 'autonewshost' ), offered.formats.map( ( format ) => ( { value: format, label: FORMAT_NAMES[ format ] } ) ) ),
			el( TextControl, {
				type: 'number',
				label: __( 'Length in seconds', 'autonewshost' ),
				min: offered.seconds[ 0 ],
				max: offered.seconds[ 1 ],
				value: value.seconds,
				onChange: change( 'seconds' ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} )
		);
	}

	const chosenOf = ( from ) => ( { person: from.person, studio: from.studio, format: from.format, seconds: from.seconds } );

	/* Person, studio, format, length and daily limit of the newsroom. */
	function ClipSettings( { data, save } ) {
		const [ value, setValue ] = useState( data.settings );
		return el(
			More,
			{ label: __( 'Settings for clips of this newsroom', 'autonewshost' ) },
			el(
				'div',
				{ className: 'anh-m-section' },
				el( ClipChoice, { choices: data.choices, value, onChange: setValue } ),
				el(
					'div',
					{ className: 'anh-m-fields' },
					el( TextControl, {
						type: 'number',
						min: 0,
						step: '0.01',
						label: __( 'Daily limit in US dollars', 'autonewshost' ),
						help: __( 'Without a limit no clips can be made.', 'autonewshost' ),
						value: value.daily_usd,
						onChange: ( daily ) => setValue( { ...value, daily_usd: daily } ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				),
				el( 'div', { className: 'anh-r-actions' }, el( Act, { label: __( 'Save settings', 'autonewshost' ), run: () => save( value ) } ) )
			)
		);
	}

	/* The spoken text and what it would cost. */
	function ClipOrder( { data, send } ) {
		const { clip } = data;
		const [ core, setCore ] = useState( clip ? clip.core : '' );
		const [ choice, setChoice ] = useState( chosenOf( data.defaults ) );
		useEffect( () => {
			setCore( clip ? clip.core : '' );
			setChoice( chosenOf( data.defaults ) );
		}, [ clip && clip.core, clip && clip.text ] );
		const changed = clip && ( core !== clip.core || Object.entries( chosenOf( data.defaults ) ).some( ( [ name, old ] ) => String( choice[ name ] ) !== String( old ) ) );
		const quote = clip && clip.quote;
		const price = () =>
			quote.estimate === null
				? __( 'OpenHands names no price in advance. The limits of its connection apply.', 'autonewshost' )
				: /* translators: 1: expected price, 2: highest price. */
				  sprintf( __( 'Expected price %1$s, at most %2$s.', 'autonewshost' ), usd( quote.estimate ), usd( quote.most ) );
		const again = clip && ( clip.status === 'failed' || clip.status === 'done' );
		const orderable = clip && ! changed && ! clip.stale_text && ! clip.too_long && quote && quote.way;
		return el(
			'div',
			{ className: 'anh-m-section' },
			el( ClipChoice, { choices: data.choices, value: choice, onChange: setChoice } ),
			clip &&
				el(
					'div',
					{ className: 'anh-m-fields' },
					el( TextareaControl, {
						label: __( 'Core sentence', 'autonewshost' ),
						help: __( 'Only this part can be changed. Numbers and names must be in the story.', 'autonewshost' ),
						value: core,
						onChange: setCore,
						rows: 3,
						__nextHasNoMarginBottom: true,
					} )
				),
			clip && el( 'p', { className: 'anh-m-text' }, el( 'strong', null, __( 'Spoken text:', 'autonewshost' ) + ' ' ), clip.text ),
			/* translators: %s: number of seconds. */
			clip && el( 'p', { className: 'anh-m-soft' }, sprintf( __( 'About %s seconds', 'autonewshost' ), Math.round( clip.length ) ) ),
			clip && clip.stale_text && el( 'p', { className: 'anh-r-note' }, __( 'The story has changed since the text was written. Write it again.', 'autonewshost' ) ),
			clip && clip.too_long && el( 'p', { className: 'anh-r-note is-error' }, __( 'The text is too long for a clip of 20 seconds. Shorten it.', 'autonewshost' ) ),
			clip && ! changed && quote && ( quote.way ? el( 'p', null, price() ) : quote.reason && el( 'p', { className: 'anh-r-note' }, quote.reason ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				( ! clip || clip.stale_text ) && el( Act, { variant: 'primary', label: clip ? __( 'Write the text again', 'autonewshost' ) : __( 'Make a clip', 'autonewshost' ), run: () => send( '/text', choice ) } ),
				changed && el( Act, { variant: 'primary', label: __( 'Save changes', 'autonewshost' ), run: () => send( '/sprechtext', { ...choice, core } ) } ),
				clip && ! clip.stale_text && el( Act, { variant: 'tertiary', label: __( 'Let the AI write anew', 'autonewshost' ), run: () => send( '/text', choice ) } ),
				orderable &&
					el( Ask, {
						label: again ? __( 'Make the video again', 'autonewshost' ) : __( 'Make the video', 'autonewshost' ),
						variant: 'primary',
						question: price() + ( again ? ' ' + __( 'It is paid again. The clip so far is replaced and leaves the post until the new one is released.', 'autonewshost' ) : '' ),
						onConfirm: () => send( '/bestellen', { quote: quote.id, again: Boolean( again ) } ),
					} )
			)
		);
	}

	/* The finished video, its release and where it has been sent. */
	function ClipResult( { data, send } ) {
		const { clip, can: may } = data;
		const { video, release, posts } = clip;
		const [ ticked, setTicked ] = useState( [] );
		const channels = Object.entries( data.channels || {} );
		const online = posts.some( ( post ) => [ 'queued', 'sending', 'published', 'unknown' ].includes( post.state ) );
		return el(
			'div',
			{ className: 'anh-m-section' },
			video &&
				el(
					Fragment,
					null,
					el( 'video', { key: video.id, className: 'anh-m-clip', src: withNonce( video.url ), controls: true, preload: 'metadata', playsInline: true, 'aria-label': __( 'Clip of this story', 'autonewshost' ) } ),
					video.outdated && el( 'p', { className: 'anh-r-note is-error' }, __( 'Outdated: the story has changed since this clip was made. It is not shown to visitors.', 'autonewshost' ) ),
					! video.outdated &&
						el(
							'p',
							null,
							release
								? /* translators: 1: time, 2: name of a person. */
								  sprintf( __( 'Released on %1$s by %2$s.', 'autonewshost' ), when( release.at ), release.person ) + ' '
								: __( 'Not released. Only the newsroom sees it.', 'autonewshost' ),
							release && ( release.url ? el( Outside, { href: release.url }, __( 'View post', 'autonewshost' ) ) : __( 'It appears as soon as the post is published.', 'autonewshost' ) )
						)
				),
			video && ! video.outdated && may.release && ! data.post && el( 'p', { className: 'anh-r-note' }, __( 'This story has no post yet. The clip goes into the post.', 'autonewshost' ) ),
			video &&
				! video.outdated &&
				may.release &&
				data.post &&
				channels.length > 0 &&
				el(
					'fieldset',
					{ className: 'anh-m-channels' },
					el( 'legend', null, __( 'Also send to', 'autonewshost' ) ),
					channels.map( ( [ id, name ] ) =>
						el( CheckboxControl, {
							key: id,
							label: name,
							checked: ticked.includes( id ),
							onChange: ( on ) => setTicked( on ? [ ...ticked, id ] : ticked.filter( ( other ) => other !== id ) ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
			posts.length > 0 &&
				el(
					'ul',
					{ className: 'anh-m-list' },
					posts.map( ( post ) =>
						el(
							'li',
							{ key: post.channel, className: 'anh-m-line' },
							el( 'strong', null, post.name ),
							el( 'span', null, CLIP_POSTS[ post.state ] || post.state ),
							post.url && el( Outside, { href: post.url }, __( 'View post', 'autonewshost' ) ),
							post.error && el( 'span', { className: 'anh-m-soft' }, post.error )
						)
					)
				),
			may.release &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					video &&
						! video.outdated &&
						data.post &&
						( ! release || ticked.length > 0 ) &&
						el( Ask, {
							label: release ? __( 'Send to the ticked channels', 'autonewshost' ) : __( 'Release clip', 'autonewshost' ),
							variant: 'primary',
							question: ticked.length
								? /* translators: %s: names of channels. */
								  sprintf( __( 'The clip appears in the post and is sent to: %s.', 'autonewshost' ), channels.filter( ( [ id ] ) => ticked.includes( id ) ).map( ( [ , name ] ) => name ).join( ', ' ) )
								: __( 'The clip appears in the post. It is not sent to any channel.', 'autonewshost' ),
							onConfirm: async () => {
								await send( '/freigeben', { video: video.id, channels: ticked } );
								setTicked( [] );
							},
						} ),
					( release || online ) &&
						el( Ask, {
							label: __( 'Take back', 'autonewshost' ),
							destructive: true,
							question: __( 'The clip leaves the post, and posts on channels are deleted where the channel can do that.', 'autonewshost' ),
							onConfirm: () => send( '/zuruecknehmen', {} ),
						} )
				)
		);
	}

	/* The clip of one story in one newsroom; not the clips an episode is made of. */
	function ClipOfStory( { newsroom, id } ) {
		const root = '/autonewshost/v1/redaktion/' + newsroom;
		const path = root + '/meldungen/' + id + '/clip';
		const loaded = useData( path );
		const [ changed, setChanged ] = useState( null );
		const data = changed || loaded.data;
		const status = data && data.clip ? data.clip.status : '';
		const busy = status === 'queued' || status === 'running';
		const waiting = Boolean( data && data.clip && data.clip.posts.some( ( post ) => [ 'queued', 'sending', 'recall' ].includes( post.state ) ) );

		// Follows the run in the background.
		useEffect( () => {
			if ( ! busy && ! waiting ) {
				return undefined;
			}
			const timer = setTimeout( async () => {
				try {
					setChanged( await wp.apiFetch( { path } ) );
				} catch ( error ) {
					setChanged( { ...data } ); // Try again.
				}
			}, REFRESH );
			return () => clearTimeout( timer );
		}, [ data ] );

		if ( ! data ) {
			return loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		}

		async function send( end, input ) {
			try {
				setChanged( await wp.apiFetch( { path: path + end, method: 'POST', data: input } ) );
			} catch ( failure ) {
				// The offer or the story may have changed meanwhile.
				wp.apiFetch( { path } ).then( setChanged, () => {} );
				throw failure;
			}
		}

		async function saveSettings( value ) {
			await wp.apiFetch( { path: root + '/clip', method: 'POST', data: value } );
			setChanged( await wp.apiFetch( { path } ) );
			notify( __( 'Saved.', 'autonewshost' ) );
		}

		const { clip, can: may } = data;
		return el(
			Fragment,
			null,
			data.locked && el( 'p', { className: 'anh-r-note' }, data.locked ),
			data.reels.length > 0 &&
				el(
					'p',
					{ className: 'anh-m-line' },
					__( 'An episode already has a short video about this story:', 'autonewshost' ),
					data.reels.map( ( reel ) => el( 'a', { key: reel.episode_id, href: link( 'sendungen', 'folgen', reel.episode_id ) }, __( 'Open episode', 'autonewshost' ) ) )
				),
			CLIP_STATES[ status ] && el( 'p', { role: 'status', className: status === 'failed' ? 'anh-r-note is-error' : 'anh-r-note' }, CLIP_STATES[ status ], clip.error && ' ' + clip.error ),
			clip && ( clip.video || clip.posts.length > 0 ) && el( ClipResult, { data, send } ),
			! busy &&
				! data.locked &&
				may.make &&
				( clip && clip.video && status === 'done'
					? el( More, { label: __( 'Make a new version', 'autonewshost' ) }, el( ClipOrder, { data, send } ) )
					: el( ClipOrder, { data, send } ) ),
			may.settings && el( ClipSettings, { data, save: saveSettings } )
		);
	}

	/* With several newsrooms of a story, the chosen one of the frame comes first. */
	function ClipSection( { newsroom, newsrooms, story } ) {
		const own = newsrooms.filter( ( entry ) => story.newsrooms.includes( entry.id ) );
		const [ picked, setPicked ] = useState( 0 );
		const current = own.find( ( entry ) => entry.id === picked ) || own.find( ( entry ) => entry.id === newsroom ) || own[ 0 ];
		if ( ! current ) {
			return null;
		}
		return el(
			Section,
			{ title: __( 'Clip of this story', 'autonewshost' ) },
			el( 'p', { className: 'anh-m-soft' }, __( 'A short video about this one story, without a show. It is not one of the clips of an episode.', 'autonewshost' ) ),
			own.length > 1 &&
				el(
					'div',
					{ className: 'anh-m-filters' },
					el( SelectControl, {
						label: __( 'Newsroom', 'autonewshost' ),
						value: String( current.id ),
						options: own.map( ( entry ) => ( { value: String( entry.id ), label: entry.name } ) ),
						onChange: ( value ) => setPicked( Number( value ) ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				),
			el( ClipOfStory, { key: current.id + ':' + story.id, newsroom: current.id, id: story.id } )
		);
	}

	function Story( { id, newsroom, newsrooms } ) {
		const path = STORIES_PATH + '/' + id;
		const loaded = useData( path );
		const [ changed, setChanged ] = useState( null );
		const [ details, setDetails ] = useState( false );
		const [ round, setRound ] = useState( 0 );
		const story = changed || loaded.data;
		/* Coming from a lamp of the list: show the statement it stood for. */
		useEffect( () => {
			if ( ! wantedStatement || ! story ) {
				return;
			}
			const target = document.getElementById( statementId( wantedStatement ) );
			if ( target ) {
				target.scrollIntoView( { block: 'center' } );
			}
			wantedStatement = '';
		}, [ story ] );
		const back = { href: link( AREA ), label: __( 'All stories', 'autonewshost' ) };
		if ( ! story ) {
			return el( Fragment, null, el( Header, { title: __( 'Story', 'autonewshost' ), back } ), loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading ) );
		}

		async function send( address, data ) {
			const result = await wp.apiFetch( { path: path + address, method: 'POST', data } );
			setChanged( result );
			setRound( ( value ) => value + 1 ); // The details of the check are loaded again.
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

		async function check() {
			const result = await send( '/pruefung' );
			if ( result.status === 'held' ) {
				notify( __( 'Held: the AI cited evidence that does not appear verbatim in the sources.', 'autonewshost' ), 'warning' );
				return;
			}
			const rating = RATINGS[ result.rating ];
			/* translators: %s: rating */
			notify( sprintf( __( 'Checked: %s.', 'autonewshost' ), rating ? rating.label : result.rating ) );
		}

		async function startResearch() {
			const result = await send( '/gegenrecherche' );
			const { research } = result;
			notify( researchText( research ).trim(), research.status === 'found' || research.status === 'none' ? undefined : 'warning' );
		}

		async function createImage( overrule ) {
			const result = await send( '/bild', { overrule } );
			if ( result.post && result.post.image_own ) {
				notify( __( 'The post has an image now.', 'autonewshost' ) );
			} else {
				notify( __( 'No image was found. The details of the check say why.', 'autonewshost' ), 'warning' );
			}
		}

		const { post, coverage } = story;
		const checkText = {
			running: __( 'This story is being checked right now.', 'autonewshost' ),
			waiting: __( 'The check is waiting at the moment.', 'autonewshost' ),
		}[ story.checking ];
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
				! checkText &&
					story.can.check &&
					el( Ask, {
						label: story.checked_at ? __( 'Check again', 'autonewshost' ) : __( 'Check now', 'autonewshost' ),
						question: __( 'The AI checks all reports again. This costs money and can take a few minutes. The result applies in every newsroom whose sources report on this story, and the post is updated unless it was edited by hand.', 'autonewshost' ),
						onConfirm: check,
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
				el( StoryRating, { story } ),
				el( Lamps, { claims: 'checked' === story.status ? story.claims.filter( ( claim ) => ! claim.hidden ) : null, story } ),
				/* translators: %s: time. */
				story.breaking && el( Badge, { tone: 'is-bad' }, sprintf( __( 'Breaking until %s', 'autonewshost' ), when( story.breaking_until ) ) ),
				el( Badge, { tone: waits ? 'is-warn' : '' }, post ? POSTS[ post.status ] || post.status : __( 'No post', 'autonewshost' ) ),
				post && post.url && el( Outside, { href: post.url }, __( 'View post', 'autonewshost' ) )
			),
			el( 'p', { className: 'anh-m-soft' }, facts.join( ' · ' ) ),
			/* translators: 1: time, 2: time. */
			el( 'p', { className: 'anh-m-soft' }, sprintf( __( 'Last report %1$s, last check %2$s', 'autonewshost' ), when( story.last_at ), when( story.checked_at ) ) ),
			checkText && story.can.check && el( 'p', { className: 'anh-r-note' }, checkText ),
			post && post.edited && el( 'p', { className: 'anh-r-note' }, __( 'The post was edited by hand. Corrections made here do not change it.', 'autonewshost' ) ),
			story.episodes.length > 0 &&
				el(
					Section,
					{ title: __( 'In these episodes', 'autonewshost' ) },
					el(
						'ul',
						{ className: 'anh-m-list' },
						story.episodes.map( ( episode ) =>
							el(
								'li',
								{ key: episode.id, className: 'anh-m-line' },
								el( Outside, { href: episode.start === null ? episode.url : episode.url + '#anh-t=' + Math.floor( episode.start ) }, [ episode.show, when( episode.time ) ].filter( Boolean ).join( ', ' ) ),
								el( 'a', { href: link( AREA, SHOW, episode.id ) }, __( 'What was in the show?', 'autonewshost' ) )
							)
						)
					)
				),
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
			story.research && el( CounterResearch, { research: story.research, start: startResearch } ),
			story.post && 'publish' === story.post.status && el( ClipSection, { newsroom, newsrooms, story } ),
			story.checked_at > 0 &&
				el( More, { label: __( 'Details of the check', 'autonewshost' ), onOpen: () => setDetails( true ) }, details && el( CheckDetails, { key: round, path: path + '/pruefung' } ) ),
			post && el( PostImage, { post, path: path + '/bild', create: story.can.image ? createImage : null } ),
			post && post.text.length > 0 && el( More, { label: __( 'Read the text of the post', 'autonewshost' ) }, el( 'div', { className: 'anh-m-text' }, post.text.map( ( part, index ) => el( 'p', { key: index }, part ) ) ) ),
			el(
				Section,
				{ title: __( 'Reports', 'autonewshost' ) },
				el( Reports, { reports: story.reports } )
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
				mayEditTopics() && el( Button, { variant: 'secondary', href: link( AREA, TOPICS, 'ki' ) }, __( 'AI suggestions', 'autonewshost' ) ),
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

	/* A button that works until its promise ends; the error goes to the messages. */
	function Act( { label, variant = 'secondary', disabled, name, run } ) {
		const [ busy, setBusy ] = useState( false );

		async function start() {
			if ( busy || disabled ) {
				return;
			}
			setBusy( true );
			try {
				await run();
			} catch ( failure ) {
				notify( ( failure && failure.message ) || __( 'Something went wrong.', 'autonewshost' ), 'error' );
			}
			setBusy( false );
		}

		return el( Button, { variant, isBusy: busy, disabled, 'aria-disabled': busy || disabled, 'aria-label': name, onClick: start }, label );
	}

	/* Posts the AI suggests for focus topics. */
	function SuggestedPosts( { posts, page, setPage, send } ) {
		const decide = ( row, action ) => () =>
			send( '/beitraege/' + row.post, { topic: row.topic, action }, action === 'confirm' ? __( 'The post is part of the focus topic now.', 'autonewshost' ) : __( 'The suggestion is rejected.', 'autonewshost' ) );
		return el(
			Section,
			{ title: __( 'Suggested posts', 'autonewshost' ) },
			el( 'p', { className: 'anh-m-soft' }, __( 'The AI thinks that these posts belong to a focus topic. Only confirmed posts appear there.', 'autonewshost' ) ),
			posts.error && el( Failure, { error: posts.error, retry: posts.reload } ),
			! posts.data && ! posts.error && el( Loading ),
			posts.data &&
				el( List, {
					label: __( 'Suggested posts', 'autonewshost' ),
					rows: posts.data,
					href: ( row ) => link( AREA, row.story ),
					empty: __( 'No suggestions are waiting.', 'autonewshost' ),
					page,
					pages: posts.pages,
					onPage: setPage,
					columns: [
						{ key: 'title', label: __( 'Post', 'autonewshost' ), render: titleOf },
						{ key: 'name', label: __( 'Focus topic', 'autonewshost' ) },
						{ key: 'status', label: __( 'Status', 'autonewshost' ), render: ( row ) => POSTS[ row.status ] || row.status },
						{
							key: 'decide',
							label: __( 'Decision', 'autonewshost' ),
							render: ( row ) =>
								el(
									'div',
									{ className: 'anh-r-actions' },
									/* translators: 1: action, 2: headline of the post, 3: focus topic. */
									el( Act, { label: __( 'Confirm', 'autonewshost' ), name: sprintf( __( '%1$s: %2$s, %3$s', 'autonewshost' ), __( 'Confirm', 'autonewshost' ), titleOf( row ), row.name ), run: decide( row, 'confirm' ) } ),
									/* translators: 1: action, 2: headline of the post, 3: focus topic. */
									el( Act, { label: __( 'Reject', 'autonewshost' ), variant: 'tertiary', name: sprintf( __( '%1$s: %2$s, %3$s', 'autonewshost' ), __( 'Reject', 'autonewshost' ), titleOf( row ), row.name ), run: decide( row, 'reject' ) } )
								),
						},
					],
				} )
		);
	}

	/* Switch of one kind of help; it is saved at once. */
	function Switch( { name, label, help, checked, send } ) {
		const [ busy, setBusy ] = useState( false );
		async function change( on ) {
			setBusy( true );
			try {
				await send( '/schalter', { [ name ]: on }, __( 'Saved.', 'autonewshost' ) );
			} catch ( failure ) {
				notify( failure.message, 'error' );
			}
			setBusy( false );
		}
		return el( CheckboxControl, { label, help, checked, disabled: busy, onChange: change, __nextHasNoMarginBottom: true } );
	}

	/* New focus topics the AI proposes from the stories of the newsroom. */
	function Proposals( { data, ready, send } ) {
		const decide = ( item, action ) => () =>
			send( '/vorschlaege/' + item.key, { action }, action === 'accept' ? __( 'The focus topic is created.', 'autonewshost' ) : __( 'The proposal is rejected and not made again.', 'autonewshost' ) );
		return el(
			Section,
			{ title: __( 'New focus topics', 'autonewshost' ) },
			el( Switch, { name: 'proposals', label: __( 'The AI proposes new focus topics', 'autonewshost' ), help: __( 'Applies to this newsroom. Nothing runs by itself, only on click.', 'autonewshost' ), checked: data.enabled, send } ),
			data.enabled &&
				el(
						Fragment,
						null,
						el( 'p', { className: 'anh-m-soft' }, __( 'The AI looks at the stories of this newsroom from the last 14 days and proposes at most five focus topics. Each run is one AI call.', 'autonewshost' ) ),
						/* translators: %s: date and time. */
						data.at > 0 && el( 'p', { className: 'anh-m-soft' }, sprintf( __( 'Last asked: %s', 'autonewshost' ), when( data.at ) ) ),
						data.note && el( 'p', null, data.note ),
						data.items.length > 0 &&
							el(
								'ul',
								{ className: 'anh-m-list' },
								data.items.map( ( item ) =>
									el(
										'li',
										{ key: item.key, className: 'anh-m-card' },
										el( 'h3', null, item.name ),
										/* translators: %s: name of the parent focus topic, a country. */
										el( 'div', { className: 'anh-m-soft' }, sprintf( __( 'Part of: %s', 'autonewshost' ), item.country ) ),
										item.reason && el( 'p', null, item.reason ),
										/* translators: %s: list of keywords. */
										item.rules.length > 0 && el( 'p', { className: 'anh-m-soft' }, sprintf( __( 'Keywords: %s', 'autonewshost' ), item.rules.join( ', ' ) ) ),
										item.examples.length > 0 &&
											el(
												More,
												{ label: __( 'Recent stories from this country', 'autonewshost' ) },
												el( 'ul', { className: 'anh-m-evidence' }, item.examples.map( ( example ) => el( 'li', { key: example.story }, el( 'a', { href: link( AREA, example.story ) }, example.title ) ) ) )
											),
										el(
											'div',
											{ className: 'anh-r-actions' },
											/* translators: 1: action, 2: name of the focus topic. */
											el( Act, { label: __( 'Create', 'autonewshost' ), name: sprintf( __( '%1$s: %2$s', 'autonewshost' ), __( 'Create', 'autonewshost' ), item.name ), run: decide( item, 'accept' ) } ),
											/* translators: 1: action, 2: name of the focus topic. */
											el( Act, { label: __( 'Reject', 'autonewshost' ), variant: 'tertiary', name: sprintf( __( '%1$s: %2$s', 'autonewshost' ), __( 'Reject', 'autonewshost' ), item.name ), run: decide( item, 'reject' ) } )
										)
									)
								)
							),
						el( 'div', { className: 'anh-r-actions' }, el( Act, { label: __( 'Ask for proposals', 'autonewshost' ), disabled: ! ready, run: () => send( '/vorschlaege', {} ) } ) )
				  )
		);
	}

	const RUNS = {
		running: __( 'Running in the background', 'autonewshost' ),
		paused: __( 'Paused', 'autonewshost' ),
		cancelled: __( 'Cancelled', 'autonewshost' ),
		done: __( 'Finished', 'autonewshost' ),
	};

	/* Progress of the check of existing posts. */
	function Run( { run, ready, send } ) {
		const active = run.status === 'running' || run.status === 'paused';
		const rest = run.total > run.done && ( run.status === 'cancelled' || run.status === 'paused' );
		return el(
			'div',
			{ className: 'anh-m-card', role: 'status' },
			el( 'div', { className: 'anh-m-line' }, el( 'strong', null, run.topic ), el( Badge, null, RUNS[ run.status ] || run.status ) ),
			el( 'progress', { value: run.done, max: run.total, 'aria-label': __( 'Progress', 'autonewshost' ) } ),
			/* translators: 1: posts checked, 2: all posts, 3: posts that belong to the focus topic. */
			el( 'p', null, sprintf( __( '%1$d of %2$d posts checked, %3$d of them belong to the focus topic.', 'autonewshost' ), run.done, run.total, run.hits ) ),
			run.note && el( 'p', null, run.note ),
			( active || rest ) &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					rest && el( Act, { label: __( 'Resume', 'autonewshost' ), disabled: ! ready, run: () => send( '/zuordnung', { action: 'resume' } ) } ),
					active && el( Act, { label: __( 'Cancel the check', 'autonewshost' ), variant: 'tertiary', run: () => send( '/zuordnung', { action: 'cancel' } ) } )
				)
		);
	}

	/* Checks existing posts of the newsroom for one focus topic, after a preview with the costs. */
	function OlderPosts( { topics, run, ready, newsroom, send } ) {
		const [ values, setValues ] = useState( { topic: '', from: '', to: '', limit: '100' } );
		const [ preview, setPreview ] = useState( null );
		const taken = [ 'running', 'paused', 'elsewhere' ].includes( run.status );
		const change = ( next ) => {
			setValues( { ...values, ...next } );
			setPreview( null ); // It belongs to the values before.
		};
		const field = ( name, type, label ) =>
			el( TextControl, { type, label, min: type === 'number' ? 1 : undefined, max: type === 'number' ? 1000 : undefined, value: values[ name ], onChange: ( value ) => change( { [ name ]: value } ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
		const { topic, ...range } = values;

		async function look() {
			setPreview( await wp.apiFetch( { path: query( TOPICS_PATH + '/' + topic + '/zuordnung', { newsroom, ...range } ) } ) );
		}

		async function start() {
			await send( '/' + topic + '/zuordnung', range, __( 'The check runs in the background.', 'autonewshost' ) );
			setPreview( null );
		}

		return el(
			Section,
			{ title: __( 'Check older posts', 'autonewshost' ) },
			el( 'p', { className: 'anh-m-soft' }, __( 'The AI reads the posts of this newsroom that are already published and says which ones belong to a focus topic. Hits wait under "Suggested posts", unless the focus topic takes them at once.', 'autonewshost' ) ),
			run.status === 'elsewhere' && el( 'p', { role: 'status' }, __( 'A check is running outside this newsroom. There is only one at a time for the whole website.', 'autonewshost' ) ),
			RUNS[ run.status ] && el( Run, { run, ready, send } ),
			! topics.length && el( 'p', { className: 'anh-r-empty' }, __( 'No focus topics yet.', 'autonewshost' ) ),
			topics.length > 0 &&
				! taken &&
				el(
					Fragment,
					null,
					el(
						'div',
						{ className: 'anh-m-filters' },
						el( SelectControl, {
							label: __( 'Focus topic', 'autonewshost' ),
							value: topic,
							options: [ { value: '', label: __( 'Please choose', 'autonewshost' ) }, ...topics.map( ( entry ) => ( { value: String( entry.id ), label: entry.name } ) ) ],
							onChange: ( value ) => {
								const chosen = topics.find( ( entry ) => String( entry.id ) === value );
								change( { topic: value, from: chosen ? chosen.from : '', to: chosen ? chosen.to : '' } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						field( 'from', 'date', __( 'From', 'autonewshost' ) ),
						field( 'to', 'date', __( 'To', 'autonewshost' ) ),
						field( 'limit', 'number', __( 'At most this many posts', 'autonewshost' ) )
					),
					! preview && el( 'div', { className: 'anh-r-actions' }, el( Act, { label: __( 'Preview', 'autonewshost' ), disabled: ! topic, run: look } ) ),
					preview &&
						el(
							'div',
							{ className: 'anh-m-card', role: 'status' },
							preview.posts > 0
								? el(
										Fragment,
										null,
										/* translators: 1: posts that would be checked, 2: all posts that could be checked. */
										el( 'p', null, sprintf( __( '%1$d of %2$d open posts would be checked, with one AI call each.', 'autonewshost' ), preview.posts, preview.total ) ),
										el(
											'p',
											null,
											preview.cost_usd === null
												? __( 'The costs are not known.', 'autonewshost' )
												: /* translators: %s: amount in USD. */
												  sprintf( __( 'Estimated costs: %s USD', 'autonewshost' ), new Intl.NumberFormat( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ).format( preview.cost_usd ) )
										),
										el(
											'div',
											{ className: 'anh-r-actions' },
											el( Act, { label: __( 'Start the check', 'autonewshost' ), variant: 'primary', disabled: ! ready, run: start } ),
											el( Button, { variant: 'tertiary', onClick: () => setPreview( null ) }, __( 'Cancel', 'autonewshost' ) )
										)
								  )
								: el( 'p', null, __( 'There is nothing to check: every post of the period is assigned, waiting, rejected or checked already.', 'autonewshost' ) )
						)
				)
		);
	}

	/* Writes the automatic descriptions without waiting for the night. */
	function Descriptions( { data, ready, send } ) {
		const { enabled, waiting, status, written, total } = data;
		const texts = {
			elsewhere: () => __( 'Descriptions are being written outside this newsroom. There is only one run at a time for the whole website.', 'autonewshost' ),
			/* translators: 1: descriptions written, 2: focus topics of the run. */
			running: () => sprintf( __( 'Descriptions are being written: %1$d of %2$d.', 'autonewshost' ), written, total ),
			/* translators: 1: descriptions written, 2: focus topics of the run. */
			done: () => sprintf( __( 'Last run: %1$d of %2$d descriptions written.', 'autonewshost' ), written, total ),
			/* translators: 1: descriptions written, 2: focus topics of the run. */
			stopped: () => sprintf( __( 'The last run stopped early: %1$d of %2$d descriptions written.', 'autonewshost' ), written, total ),
		};
		return el(
			Section,
			{ title: __( 'Descriptions', 'autonewshost' ) },
			el( 'p', { className: 'anh-m-soft' }, __( 'The AI describes each focus topic with posts of this newsroom, at most once a day. A description kept as written stays.', 'autonewshost' ) ),
			texts[ status ] && el( 'p', { role: 'status' }, texts[ status ]() ),
			el( Switch, { name: 'descriptions', label: __( 'Update focus topic descriptions automatically', 'autonewshost' ), help: __( 'Applies to the whole website and every newsroom.', 'autonewshost' ), checked: enabled, send } ),
			enabled &&
				status !== 'running' &&
				status !== 'elsewhere' &&
				el(
					Fragment,
					null,
					/* translators: %d: number of focus topics. */
					el( 'p', null, waiting ? sprintf( _n( '%d focus topic is waiting for a description, that is one AI call.', '%d focus topics are waiting for a description, with one AI call each.', waiting, 'autonewshost' ), waiting ) : __( 'No focus topic is waiting for a description.', 'autonewshost' ) ),
					waiting > 0 && el( 'div', { className: 'anh-r-actions' }, el( Act, { label: __( 'Write descriptions now', 'autonewshost' ), disabled: ! ready, run: () => send( '/beschreibungen', {}, __( 'The descriptions are being written in the background.', 'autonewshost' ) ) } ) )
				)
		);
	}

	const REFRESH = 10000;

	/* What the AI does for the focus topics of one newsroom. */
	function Assistant( { newsroom } ) {
		const [ page, setPage ] = useState( 1 );
		const allowed = mayEditTopics();
		const state = useData( allowed ? query( TOPICS_PATH + '/ki', { newsroom } ) : '' );
		const posts = useData( allowed ? query( TOPICS_PATH + '/beitraege', { newsroom, page } ) : '' );
		useLastPage( posts, page, setPage );
		const { data } = state;
		const active = Boolean( data ) && [ data.run.status, data.descriptions.status ].some( ( status ) => status === 'running' || status === 'elsewhere' );

		// Follows a run; hits of the check appear in the list.
		useEffect( () => {
			if ( ! active || state.loading ) {
				return undefined;
			}
			const timer = setTimeout( reload, REFRESH );
			return () => clearTimeout( timer );
		}, [ active, state.loading ] );

		function reload() {
			state.reload();
			posts.reload();
		}

		async function send( path, input, message ) {
			try {
				await wp.apiFetch( { path: TOPICS_PATH + path, method: 'POST', data: { ...input, newsroom } } );
				if ( message ) {
					notify( message );
				}
			} finally {
				reload(); // Also after an error: somebody else may have been faster.
			}
		}

		const header = el( Header, {
			title: __( 'AI suggestions', 'autonewshost' ),
			intro: __( 'For the stories of the chosen newsroom. The focus topics themselves apply to the whole website.', 'autonewshost' ),
			back: { href: link( AREA, TOPICS ), label: __( 'All focus topics', 'autonewshost' ) },
		} );
		if ( ! allowed ) {
			return el( Fragment, null, header, el( Failure, { error: { message: __( 'You are not allowed to do this.', 'autonewshost' ) } } ) );
		}
		if ( ! data ) {
			return el( Fragment, null, header, state.error ? el( Failure, { error: state.error, retry: state.reload } ) : el( Loading ) );
		}
		const { ready } = data;
		return el(
			Fragment,
			null,
			header,
			! ready && el( 'p', { className: 'anh-r-note' }, __( 'The AI is not available at the moment. Suggestions can still be decided.', 'autonewshost' ) ),
			el( SuggestedPosts, { posts, page, setPage, send } ),
			el( Proposals, { data: data.proposals, ready, send } ),
			el( OlderPosts, { topics: data.topics, run: data.run, ready, newsroom, send } ),
			el( Descriptions, { data: data.descriptions, ready, send } )
		);
	}

	api.register( AREA, function ( { newsroom, newsrooms, path } ) {
		let page = el( Stories, { newsroom } );
		if ( path[ 0 ] === TOPICS && path[ 1 ] === 'ki' ) {
			page = el( Assistant, { newsroom } );
		} else if ( path[ 0 ] === TOPICS ) {
			page = path[ 1 ] ? el( Topic, { id: path[ 1 ] } ) : el( Topics );
		} else if ( path[ 0 ] === SHOW ) {
			page = el( ShowContents, { newsroom, id: path[ 1 ] } );
		} else if ( path[ 0 ] ) {
			page = el( Story, { id: encodeURIComponent( path[ 0 ] ), newsroom, newsrooms } );
		}
		return el( Fragment, null, el( 'style', null, STYLES ), page );
	} );
}( window.wp, window.anhRedaktion ) );
