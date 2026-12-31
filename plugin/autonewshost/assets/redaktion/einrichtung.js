/*
 * Setup of the newsroom workspace: preparation list, newsroom, AI connection, sources, presenter,
 * first show, video, first episode.
 *
 * '#/einrichtung' opens the first step that is not done, '#/einrichtung/<step>' a certain one and
 * '#/einrichtung/folge/12' the episode of show 12. '#/einrichtung/moderator/person/7' is presenter 7,
 * 'moderator/neu' another one and 'moderator/anchor/<draft>/<step>' the assistant for pictures. What
 * is done comes from the server, so the walk can be left at any time and repeated.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { ARTICLE_TEXT, Failure, Form, Header, Loading, Omitted, Running, go, link, notify, useData } = api;
	const AREA = 'einrichtung';
	const BASE = '/autonewshost/v1';

	const POLL = 5000;
	// A run that has not shown up after this many seconds could not be started.
	const NO_RUN = 90;

	const PAGE = document.documentElement.lang || 'en';

	/* 'AT' is "Austria", 'de' is "German"; a code nobody knows stays as it is. */
	function named( type, code ) {
		try {
			return new Intl.DisplayNames( [ PAGE ], { type } ).of( code ) || code;
		} catch ( error ) {
			return code;
		}
	}
	const namedOptions = ( type, codes ) => codes.map( ( value ) => ( { value, label: named( type, value ) } ) ).sort( ( a, b ) => a.label.localeCompare( b.label, PAGE ) );
	const hasArea = ( key ) => window.anhRedaktionSettings.areas.some( ( area ) => area.key === key );

	const STYLE = `
.anh-r-steps { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.anh-r-steps a { display: flex; align-items: center; gap: 8px; min-height: 44px; padding: 6px 14px 6px 8px; border: 1px solid var(--line); border-radius: 99px; color: var(--ink); font-weight: 600; text-decoration: none; }
.anh-r-steps a[aria-current] { border-color: var(--base, #0b1b2c); background: var(--base, #0b1b2c); color: var(--on-base, #fff); }
.anh-r-steps a > span:first-child { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 99px; background: var(--soft, #edf1f5); color: var(--ink); font-size: 14px; }
.anh-r-steps .is-done > span:first-child { background: var(--accent); color: var(--on-accent, #0b1b2c); }
.anh-r-step { display: flex; flex-direction: column; gap: 18px; max-width: 760px; }
.anh-r-step p { max-width: 62ch; }
.anh-r-step fieldset { display: flex; flex-direction: column; gap: 12px; margin: 0; padding: 0; border: 0; }
.anh-r-step legend { margin-bottom: 10px; padding: 0; font-weight: 700; }
.anh-r-regions { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px 16px; }
.anh-r-portrait { width: 160px; max-width: 100%; height: auto; border-radius: 12px; }
.anh-r-step .anh-r-form { max-width: none; }
.anh-r-step section { display: flex; flex-direction: column; gap: 12px; }
.anh-r-small { color: var(--ink-soft); font-size: 14px; }
.anh-r-log { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.anh-r-log .is-error { color: #a3160d; }
.anh-r-providers { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-r-provider { display: flex; flex-direction: column; gap: 8px; padding: 16px; border: 1px solid var(--line); border-radius: 12px; background: var(--surface, #fff); overflow-wrap: anywhere; }
.anh-r-provider h4, .anh-r-guide h4 { margin: 0; font-size: 16px; }
.anh-r-provider p, .anh-r-guide p { margin: 0; }
.anh-r-provider .anh-r-actions { margin-top: auto; padding-top: 4px; }
.anh-r-initial { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 10px; background: var(--soft, #edf1f5); font-weight: 700; }
.anh-r-guide { display: flex; flex-direction: column; gap: 20px; margin: 0; padding: 0; list-style: none; }
.anh-r-guide li { display: grid; grid-template-columns: 240px 1fr; gap: 20px; align-items: start; }
.anh-r-guide li > div { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
.anh-r-guide img { width: 100%; height: auto; border: 1px solid var(--line); border-radius: 12px; }
@media (max-width: 782px) {
	.anh-r-steps { gap: 6px; }
	.anh-r-guide li { grid-template-columns: 1fr; gap: 10px; }
	.anh-r-guide img { max-width: 320px; }
	.anh-r-steps a { padding: 6px; }
	.anh-r-steps a:not([aria-current]) > span:last-child { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
	.anh-r-steps a[aria-current] { padding-right: 14px; }
}`;

	const post = ( path, data = {} ) => wp.apiFetch( { path: BASE + path, method: 'POST', data } );

	/* With `later` the area "Today" still offers to go on. */
	function closeSetup( later, ...target ) {
		return post( '/einrichtung/ende', { later } ).then(
			() => go( ...target ),
			( error ) => notify( error.message, 'error' )
		);
	}

	/* What is there already, with the way on. */
	function Done( { text, next } ) {
		return el( 'div', { className: 'anh-r-note' }, el( 'p', null, text ), el( Button, { variant: 'secondary', href: link( AREA, ...next ) }, __( 'Next step', 'autonewshost' ) ) );
	}

	/* The way on for those who do this step later. */
	const Skip = ( { next } ) => el( 'p', null, el( 'a', { href: link( AREA, ...next ) }, __( 'Skip this step', 'autonewshost' ) ) );

	/* What is loaded, or how far that is. */
	function Loaded( { from, children } ) {
		const missing = from.find( ( data ) => ! data.data );
		if ( ! missing ) {
			return children();
		}
		return missing.error ? el( Failure, { error: missing.error, retry: missing.reload } ) : el( Loading );
	}

	/* What somebody plans besides texts. Kept in this browser, because the list leads to wp-admin and back. */
	const STORAGE = 'anh-einrichtung-plan';

	function storedPlans() {
		try {
			return ( window.localStorage.getItem( STORAGE ) || '' ).split( ',' ).filter( Boolean );
		} catch ( error ) {
			return [];
		}
	}

	function Entry( { entry, texts, extra } ) {
		return el(
			'li',
			{ className: 'anh-r-need is-' + entry.state },
			el(
				'div',
				{ className: 'anh-r-need-title' },
				el( 'h4', null, entry.title ),
				el( 'span', { className: 'anh-r-state' }, entry.state_label ),
				el( 'span', { className: 'anh-r-small' }, [ entry.need_label, extra && entry.type ].filter( Boolean ).join( ' · ' ) )
			),
			entry.purpose && el( 'p', null, entry.purpose ),
			entry.needs && el( 'p', null, el( 'strong', null, texts.needs ), ' ', entry.needs ),
			entry.cost && el( 'p', { className: 'anh-r-small' }, entry.cost ),
			entry.managed && el( 'p', { className: 'anh-r-small' }, texts.managed ),
			el(
				'p',
				{ className: 'anh-r-links' },
				entry.url && el( 'a', { href: entry.url, 'aria-label': entry.action + ': ' + entry.title }, entry.action ),
				entry.link && el( 'a', { href: entry.link, target: '_blank', rel: 'noreferrer' }, texts.provider ),
				entry.link && el( 'span', null, entry.link )
			)
		);
	}

	/* Step 1: what to have ready. Only shows what is there; nothing is entered here. Its texts come with the list. */
	function Preparation( { state, next } ) {
		const { texts, groups } = state.preparation;
		const [ stored, setPlans ] = useState( storedPlans );
		const plans = stored.filter( ( plan ) => texts.plans[ plan ] );
		function choose( list ) {
			setPlans( list );
			try {
				window.localStorage.setItem( STORAGE, list.join( ',' ) );
			} catch ( error ) {
				// Without storage the choice lasts until the page is left.
			}
		}
		const shown = groups.filter( ( group ) => ! group.plan || plans.includes( group.plan ) );
		const entries = ( group ) => el( 'ul', { className: 'anh-r-needs' }, group.entries.map( ( entry ) => el( Entry, { key: entry.id, entry, texts, extra: group.extra } ) ) );
		return el(
			Fragment,
			null,
			el( 'p', null, texts.text ),
			el(
				'div',
				{ className: 'anh-r-newsroom', role: 'group', 'aria-label': texts.question },
				el( 'span', { 'aria-hidden': true }, texts.question ),
				el(
					'div',
					{ className: 'anh-r-choice' },
					el( 'button', { type: 'button', 'aria-pressed': ! plans.length, onClick: () => choose( [] ) }, texts.only ),
					Object.entries( texts.plans ).map( ( [ plan, label ] ) =>
						el( 'button', { key: plan, type: 'button', 'aria-pressed': plans.includes( plan ), onClick: () => choose( plans.includes( plan ) ? plans.filter( ( entry ) => entry !== plan ) : [ ...plans, plan ] ) }, label )
					)
				)
			),
			shown.map( ( group ) =>
				group.extra
					? el( 'details', { key: group.id, className: 'anh-r-extras' }, el( 'summary', null, group.title ), el( 'p', { className: 'anh-r-small' }, group.text ), entries( group ) )
					: el( 'section', { key: group.id, className: 'anh-r-group', 'aria-label': group.title }, el( 'h3', null, group.title ), group.text && el( 'p', { className: 'anh-r-small' }, group.text ), entries( group ) )
			),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', href: link( AREA, ...next ) }, __( 'Next step', 'autonewshost' ) ),
				el( Button, { variant: 'secondary', onClick: () => window.print() }, texts.print )
			)
		);
	}

	/* The look of the website: only offered on a new site with Blocksy, and nothing happens without a click. */
	function Look( { style } ) {
		const [ active, setActive ] = useState( style.active );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		function change( on ) {
			setBusy( true );
			setError( null );
			post( '/einrichtung/stil', { active: on } )
				.then( ( result ) => setActive( result.active ), setError )
				.then( () => setBusy( false ) );
		}
		const title = __( 'Look of the website', 'autonewshost' );
		return el(
			'section',
			{ 'aria-label': title },
			el( 'h3', null, title ),
			el(
				'p',
				{ role: 'status' },
				active
					? __( 'The website uses the Autonewshost style. You can change it at any time in the Customizer.', 'autonewshost' )
					: __( 'At the moment the website looks like Blocksy. The Autonewshost style brings the shapes, colours and typeface of the newsroom to your visitors.', 'autonewshost' )
			),
			error && el( Failure, { error } ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => busy || change( ! active ) }, active ? __( 'Undo', 'autonewshost' ) : __( 'Switch on the Autonewshost style', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', href: window.anhRedaktionSettings.links.home, target: '_blank' }, __( 'View website', 'autonewshost' ) )
			)
		);
	}

	/* The page in wp-admin that reads an existing website, and what came from there. */
	function Website( { website } ) {
		const title = __( 'Do you have a website already?', 'autonewshost' );
		const { url, last } = website;
		return (
			url &&
			el(
				'section',
				{ 'aria-label': title },
				el( 'h3', null, title ),
				last
					? el(
							'p',
							{ className: 'anh-r-note' },
							/* translators: 1: address of a website, 2: names of fields. */
							sprintf( __( 'Taken over from %1$s: %2$s. Check the values below.', 'autonewshost' ), last.url, last.fields.join( ', ' ) )
					  )
					: el( 'p', null, __( 'Name, tone, topics, colours and logo can be taken over from it. You confirm every value first.', 'autonewshost' ) ),
				el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', href: url }, last ? __( 'Take over again', 'autonewshost' ) : __( 'Take over from a website', 'autonewshost' ) ) )
			)
		);
	}

	const STYLE_FIELDS = [ 'tone', 'knowledge', 'topics_first', 'topics_never', 'audience', 'region' ];

	function Profile( { room, sections, newsrooms, state, next } ) {
		const { country, countries } = state.newsroom;
		const [ ressorts, setRessorts ] = useState( room.ressorts );
		const [ values, setValues ] = useState( {
			name: room.name,
			language: room.language,
			country,
			...Object.fromEntries( STYLE_FIELDS.map( ( name ) => [ name, room.style[ name ] || '' ] ) ),
		} );
		const onChange = ( changed ) => setValues( ( before ) => ( { ...before, ...changed } ) );
		const address = BASE + '/redaktion/' + room.id + '/schreibhilfe';
		const help = useData( address );
		const { Help, Preview } = api.writing;
		const names = [ ...new Set( [ ...sections.filter( ( path ) => ! path.includes( ' > ' ) ), ...room.ressorts ] ) ];
		const languages = [ ...new Set( [ ...Object.keys( state.choices.voices ), room.language ] ) ].filter( Boolean );

		async function save() {
			const { name, language, country: place, ...style } = values;
			await post( '/redaktion/' + room.id, { name, language, ressorts, style } );
			await post( '/einrichtung/land', { newsroom: room.id, country: place } );
			go( AREA, ...next );
			if ( name !== room.name && newsrooms.length > 1 ) {
				// The frame holds the names of the newsrooms.
				window.location.reload();
			}
		}

		return el( Form, {
			fields: [
				{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true },
				{ name: 'language', label: __( 'Language', 'autonewshost' ), type: 'select', options: [ { value: '', label: __( 'Language of the website', 'autonewshost' ) }, ...namedOptions( 'language', languages ) ] },
				{
					name: 'country',
					label: __( 'Country', 'autonewshost' ),
					type: 'select',
					options: [ { value: '', label: __( 'Another country', 'autonewshost' ) }, ...namedOptions( 'region', countries ) ],
					help: __( 'Chooses fitting source lists for you in a later step.', 'autonewshost' ),
				},
				{
					name: 'tone',
					label: __( 'Tone', 'autonewshost' ),
					type: 'textarea',
					rows: 2,
					help: __( 'Affects the wording of the stories, never facts, sources or rating. For example: calm and factual. Do not name a real person.', 'autonewshost' ),
					after: el(
						Fragment,
						null,
						el( Help, { area: 'tone', address, state: help, values, onChange } ),
						help.data &&
							help.data.ai.ready &&
							el( Preview, {
								address,
								state: help,
								// A tone without effect yet is not part of the saved version.
								stored: { tone: room.style.tone_confirmed ? room.style.tone : '', knowledge: room.style.knowledge || '' },
								current: { tone: values.tone.trim(), knowledge: values.knowledge },
							} ),
						el( 'h3', null, __( 'Orientation', 'autonewshost' ) ),
						el( Help, { area: 'orientation', address, state: help, values, onChange, sections: names.length ? { value: ressorts, onChange: setRessorts } : null } )
					),
				},
				{
					name: 'knowledge',
					label: __( 'Prior knowledge of the audience', 'autonewshost' ),
					type: 'select',
					options: [
						{ value: '', label: __( 'Not specified', 'autonewshost' ) },
						{ value: 'little', label: __( 'Little', 'autonewshost' ) },
						{ value: 'medium', label: __( 'Medium', 'autonewshost' ) },
						{ value: 'much', label: __( 'Much', 'autonewshost' ) },
					],
				},
				{ name: 'topics_first', label: __( 'Topics first', 'autonewshost' ), type: 'textarea', rows: 3, help: __( 'One per line. These stories come right after breaking news.', 'autonewshost' ) },
				{ name: 'topics_never', label: __( 'Topics never', 'autonewshost' ), type: 'textarea', rows: 3, help: __( 'One per line. These stories are left out completely, breaking news too.', 'autonewshost' ) },
				{ name: 'audience', label: __( 'Audience', 'autonewshost' ), help: __( 'A note for your team. It has no effect on texts or selection.', 'autonewshost' ) },
				{
					name: 'region',
					label: __( 'Region', 'autonewshost' ),
					help: __( 'A note for your team. To prefer a region, enter its places under “Topics first”.', 'autonewshost' ),
					after:
						names.length > 0 &&
						el(
							'details',
							{ className: 'anh-red-more', open: room.ressorts.length > 0 || undefined },
							el( 'summary', null, ressorts.length ? __( 'Sections', 'autonewshost' ) + ': ' + ressorts.join( ', ' ) : __( 'Sections: all', 'autonewshost' ) ),
							el(
								'div',
								null,
								el( 'p', { className: 'anh-r-sub' }, __( 'As soon as you choose a section, only stories of the chosen ones go on air.', 'autonewshost' ) ),
								el(
									'div',
									{ className: 'anh-r-regions' },
									names.map( ( name ) =>
										el( CheckboxControl, {
											key: name,
											label: name,
											checked: ressorts.includes( name ),
											onChange: ( on ) => setRessorts( on ? [ ...ressorts, name ] : ressorts.filter( ( entry ) => entry !== name ) ),
											__nextHasNoMarginBottom: true,
										} )
									)
								)
							)
						),
				},
			],
			values,
			onChange,
			onSave: save,
			submit: __( 'Save and continue', 'autonewshost' ),
		} );
	}

	/* Step 2: who reports, for whom and how. */
	function Newsroom( { newsroom, newsrooms, state, next } ) {
		const room = useData( BASE + '/redaktion/' + newsroom );
		const labels = useData( BASE + '/redaktion/quellen/auswahl?newsroom=' + newsroom );
		return el(
			Fragment,
			null,
			el( 'p', null, __( 'Say who you are and for whom you report. The texts follow the tone, and the topics decide what comes first. Everything can be changed later in the profile of the newsroom.', 'autonewshost' ) ),
			el( Skip, { next } ),
			el( Website, { website: state.website } ),
			el( Loaded, { from: [ room, labels ] }, () => el( Profile, { room: room.data, sections: labels.data.sections, newsrooms, state, next } ) ),
			state.style && el( Look, { style: state.style } )
		);
	}

	/* Opens the connection of a provider in wp-admin; the server creates it if there is none. Its address leads back here. */
	function OpenProvider( { id, name, label, primary } ) {
		const [ busy, setBusy ] = useState( false );
		function open() {
			setBusy( true );
			post( '/einrichtung/ki', { provider: id } ).then(
				( result ) => window.location.assign( result.url ),
				( error ) => {
					setBusy( false );
					notify( error.message, 'error' );
				}
			);
		}
		return el( Button, { variant: primary ? 'primary' : 'secondary', isBusy: busy, 'aria-disabled': busy, 'aria-label': name && label + ': ' + name, onClick: () => busy || open() }, label );
	}

	/* A sentence about a provider; what nobody has confirmed says so. */
	const Fact = ( { fact, texts } ) => el( Fragment, null, fact.text, ! fact.confirmed && el( 'em', null, ' (' + texts.unconfirmed + ')' ) );

	const State = ( { card } ) => el( 'span', { className: 'anh-r-state' }, ( 'done' === card.state ? '✓ ' : '' ) + card.state_label );

	function ProviderCard( { card, texts, manage } ) {
		const connected = [ 'open', 'wait', 'done' ].includes( card.state );
		return el(
			'li',
			{ className: 'anh-r-provider is-' + card.state },
			el( 'div', { className: 'anh-r-need-title' }, el( 'span', { className: 'anh-r-initial', 'aria-hidden': true }, card.name[ 0 ] ), el( 'h4', null, card.name ), el( State, { card } ) ),
			card.problem && el( 'p', { className: 'anh-r-note' + ( 'open' === card.state ? ' is-error' : '' ) }, card.problem ),
			[ 'coverage', 'minimum', 'free' ].map( ( key ) => card.facts[ key ] && el( 'p', { key }, el( Fact, { fact: card.facts[ key ], texts } ) ) ),
			el( 'p', null, el( 'strong', null, texts.needs ), ' ', card.needs ),
			card.notes.map( ( note ) => el( 'p', { key: note, className: 'anh-r-small' }, note ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				connected && manage && el( OpenProvider, { id: card.id, name: card.name, label: texts.open } ),
				el( Button, { variant: connected ? 'tertiary' : 'secondary', href: link( AREA, 'ki', card.id ), 'aria-label': texts.guide + ': ' + card.name }, texts.guide )
			)
		);
	}

	/* From the account to the key in five steps, each with a drawing. The key is entered in wp-admin, never here. */
	function Guide( { card, texts, manage } ) {
		const heading = useRef();
		useEffect( () => heading.current.focus(), [ card.id ] );
		const outside = ( href, label ) => el( 'a', { href, target: '_blank', rel: 'noopener noreferrer' }, label + ' ' + texts.new_tab );
		return el(
			Fragment,
			null,
			el( 'p', null, el( 'a', { href: link( AREA, 'ki' ) }, '← ' + texts.back ) ),
			el( 'div', { className: 'anh-r-need-title is-' + card.state }, el( 'h3', { ref: heading, tabIndex: -1 }, card.name + ': ' + texts.guide ), el( State, { card } ) ),
			card.notes.map( ( note ) => el( 'p', { key: note, className: 'anh-r-note' }, note ) ),
			el(
				'ol',
				{ className: 'anh-r-guide' },
				card.steps.map( ( step, index ) =>
					el(
						'li',
						{ key: step.image },
						el( 'img', { src: step.image, alt: '', width: 240, height: 150 } ),
						el(
							'div',
							null,
							el( 'h4', null, index + 1 + '. ' + step.title ),
							step.texts.map( ( text ) => el( 'p', { key: text }, text ) ),
							step.link && el( 'p', null, outside( step.link, step.link_label ) ),
							3 === index && ( manage ? el( OpenProvider, { id: card.id, label: texts.enter, primary: true } ) : el( 'p', { className: 'anh-r-note' }, texts.managed ) )
						)
					)
				)
			),
			el(
				'details',
				{ className: 'anh-r-extras' },
				el( 'summary', null, texts.facts ),
				el(
					'ul',
					null,
					Object.entries( card.facts ).map( ( [ key, fact ] ) => el( 'li', { key }, el( Fact, { fact, texts } ), ' ', el( 'span', { className: 'anh-r-small' }, outside( fact.source, texts.source ), ', ', fact.checked ) ) )
				)
			)
		);
	}

	/* Step 3: a card for each provider. Connections are set up in wp-admin; a notice there leads back. */
	function Connection( { state, path, next } ) {
		const { ready, problem, url } = state.connection;
		const { texts, manage, groups } = state.providers;
		const cards = groups.flatMap( ( group ) => group.cards );
		const chosen = cards.find( ( card ) => card.id === path[ 1 ] );
		const waits = cards.some( ( card ) => 'wait' === card.state && card.problem === problem );
		if ( chosen ) {
			return el( Guide, { card: chosen, texts, manage } );
		}
		return el(
			Fragment,
			null,
			el( 'p', null, __( 'An AI checks the reports and writes the texts. The service you choose receives the titles and texts of the reports.', 'autonewshost' ) ),
			ready
				? el( Done, { text: __( 'The AI connection is ready.', 'autonewshost' ), next } )
				: el( 'p', { className: 'anh-r-note' + ( problem && ! waits ? ' is-error' : '' ) }, problem || __( 'There is no AI connection yet.', 'autonewshost' ) ),
			! manage && el( 'p', { className: 'anh-r-note' }, texts.managed ),
			groups.map( ( group ) =>
				el(
					'section',
					{ key: group.title, 'aria-label': group.title },
					el( 'h3', null, group.title ),
					el( 'p', { className: 'anh-r-small' }, group.text ),
					el( 'ul', { className: 'anh-r-providers' }, group.cards.map( ( card ) => el( ProviderCard, { key: card.id, card, texts, manage } ) ) )
				)
			),
			manage && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', href: url }, __( 'Change connections', 'autonewshost' ) ) ),
			! ready && el( Skip, { next } )
		);
	}

	/* Sections decide what goes on air: says so where they would keep the stories of the sources out. */
	function Sections( { newsroom } ) {
		const room = useData( BASE + '/redaktion/' + newsroom );
		const labels = useData( BASE + '/redaktion/quellen/auswahl?newsroom=' + newsroom );
		const chosen = room.data ? room.data.ressorts : [];
		if ( ! chosen.length || ! labels.data ) {
			return null;
		}
		const missing = labels.data.used_sections.filter( ( entry ) => entry.sources > 0 && ! chosen.includes( entry.name ) );
		return el(
			'div',
			{ className: 'anh-r-note' },
			/* translators: %s: names of sections. */
			el( 'p', null, sprintf( __( 'Only stories of these sections go on air: %s.', 'autonewshost' ), chosen.join( ', ' ) ) ),
			/* translators: %s: names of sections. */
			missing.length > 0 && el( 'p', null, sprintf( __( 'Your sources also have these sections, whose stories do not go on air: %s.', 'autonewshost' ), missing.map( ( entry ) => entry.name ).join( ', ' ) ) ),
			el( 'a', { href: link( AREA, 'redaktion' ) }, __( 'Change the sections', 'autonewshost' ) )
		);
	}

	/* Step 4 */
	function Sources( { newsroom, state, next } ) {
		const packages = useData( BASE + '/redaktion/quellen/pakete' );
		// Chosen beforehand by country and orientation, but only until there are sources.
		const proposal = state.sources ? { lists: [], regions: [] } : state.choices.sources;
		const [ lists, setLists ] = useState( proposal.lists );
		const [ regions, setRegions ] = useState( proposal.regions );
		const [ fulltext, setFulltext ] = useState( true );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );

		if ( packages.error ) {
			return el( Failure, { error: packages.error, retry: packages.reload } );
		}
		if ( ! packages.data ) {
			return el( Loading );
		}
		const available = {};
		packages.data
			.filter( ( entry ) => lists.includes( entry.id ) )
			.forEach( ( entry ) => Object.entries( entry.regions ).forEach( ( [ region, count ] ) => ( available[ region ] = ( available[ region ] || 0 ) + count ) ) );
		const chosen = regions.filter( ( region ) => available[ region ] );
		const total = chosen.reduce( ( sum, region ) => sum + available[ region ], 0 );
		const toggle = ( values, set, value ) => ( on ) => set( on ? [ ...values, value ] : values.filter( ( entry ) => entry !== value ) );

		async function save( event ) {
			event.preventDefault();
			if ( busy || ! total ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				const result = await post( '/redaktion/quellen/pakete', { newsroom_id: newsroom, lists, regions: chosen, fulltext } );
				/* translators: %d: number of sources. */
				let text = sprintf( _n( '%d source added.', '%d sources added.', result.created, 'autonewshost' ), result.created );
				if ( result.skipped ) {
					/* translators: %d: number of sources. */
					text += ' ' + sprintf( _n( '%d was there already.', '%d were there already.', result.skipped, 'autonewshost' ), result.skipped );
				}
				if ( result.created > result.inactive || state.sources ) {
					notify( text );
					go( AREA, ...next );
					return;
				}
				setError( { message: text + ' ' + __( 'This newsroom has no active source yet. The sources may belong to another newsroom.', 'autonewshost' ) } );
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		return el(
			Fragment,
			null,
			el( 'p', null, __( 'Sources deliver the reports. Start with one or two countries; you can add your own feeds later in the area “Newsroom”.', 'autonewshost' ) ),
			proposal.regions.length > 0 &&
				el(
					'p',
					null,
					/* translators: %s: name of a country. */
					sprintf( __( 'Lists for %s are chosen already, by the country and the orientation of your newsroom. You can change the choice.', 'autonewshost' ), named( 'region', state.newsroom.country ) ),
					' ',
					el( 'a', { href: link( AREA, 'redaktion' ) }, __( 'Change the country', 'autonewshost' ) )
				),
			el( Sections, { newsroom } ),
			/* translators: %d: number of sources. */
			state.sources > 0 && el( Done, { text: sprintf( _n( 'This newsroom has %d active source.', 'This newsroom has %d active sources.', state.sources, 'autonewshost' ), state.sources ), next } ),
			el(
				'form',
				{ className: 'anh-r-form', style: { maxWidth: 'none' }, onSubmit: save },
				el(
					'fieldset',
					null,
					el( 'legend', null, __( 'Ready-made lists', 'autonewshost' ) ),
					packages.data.map( ( entry ) =>
						el( CheckboxControl, {
							key: entry.id,
							label: entry.label,
							help: entry.description,
							checked: lists.includes( entry.id ),
							onChange: toggle( lists, setLists, entry.id ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				lists.length > 0 &&
					el(
						'fieldset',
						null,
						el( 'legend', null, __( 'Countries and institutions', 'autonewshost' ) ),
						el(
							'div',
							{ className: 'anh-r-regions' },
							Object.keys( available )
								.sort( ( a, b ) => a.localeCompare( b ) )
								.map( ( region ) =>
									el( CheckboxControl, {
										key: region,
										label: region + ' (' + available[ region ] + ')',
										checked: regions.includes( region ),
										onChange: toggle( regions, setRegions, region ),
										__nextHasNoMarginBottom: true,
									} )
								)
						)
					),
				el( CheckboxControl, {
					label: ARTICLE_TEXT.label,
					help: ARTICLE_TEXT.help,
					checked: fulltext,
					onChange: setFulltext,
					__nextHasNoMarginBottom: true,
				} ),
				el( 'p', { className: 'anh-r-small' }, state.choices.terms ),
				error && el( Failure, { error } ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{ variant: 'primary', type: 'submit', isBusy: busy, disabled: ! total },
						/* translators: %d: number of sources. */
						total ? sprintf( _n( 'Add %d source', 'Add %d sources', total, 'autonewshost' ), total ) : __( 'Choose lists and countries', 'autonewshost' )
					)
				)
			),
			! state.sources && el( Skip, { next } )
		);
	}

	/* Figure or own picture. The picture is stored at once, everything else with the form. */
	function Portrait( { member, look, byService, onMember } ) {
		const input = useRef( null );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const picture = member.pictures.find( ( entry ) => entry.url );
		function upload( event ) {
			const file = event.target.files[ 0 ];
			event.target.value = '';
			if ( ! file || busy ) {
				return;
			}
			const body = new window.FormData();
			body.append( 'file', file );
			setBusy( true );
			setError( null );
			wp.apiFetch( { path: BASE + '/redaktion/mitarbeiter/' + member.id + '/bild', method: 'POST', body } )
				.then( onMember, setError )
				.then( () => setBusy( false ) );
		}
		return (
			look === 'picture' &&
			el(
				Fragment,
				null,
				picture && el( 'img', { className: 'anh-r-portrait', src: picture.url, alt: __( 'Picture of the presenter', 'autonewshost' ) } ),
				error && el( Failure, { error } ),
				el( 'input', { ref: input, type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true, 'aria-label': __( 'Add picture', 'autonewshost' ), onChange: upload } ),
				el( 'p', { className: 'anh-r-sub' }, __( 'Use only pictures you have the rights to, and none of a real person without their consent.', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'secondary', isBusy: busy, onClick: () => input.current.click() }, __( 'Add picture', 'autonewshost' ) ),
					picture && ! byService && el( Button, { variant: 'tertiary', href: link( 'redaktion', 'team', member.id ) }, __( 'Set the position of the mouth', 'autonewshost' ) )
				)
			)
		);
	}

	const NAME = { name: 'name', label: __( 'Name', 'autonewshost' ), required: true, help: __( 'Do not use the name of a real person.', 'autonewshost' ) };

	function Person( { member: loaded, choices, state, next } ) {
		const [ member, setMember ] = useState( loaded );
		const [ values, setValues ] = useState( {
			// The presenter a new site comes with has only a placeholder as name.
			name: state.presenter ? member.name : '',
			voice: member.voice,
			speaking_style: member.speaking_style,
			look: member.avatar.look,
			appearance: member.appearance,
		} );
		const onChange = ( changed ) => setValues( ( before ) => ( { ...before, ...changed } ) );
		const path = '/redaktion/mitarbeiter/' + member.id;
		const address = BASE + path + '/schreibhilfe';
		const help = useData( address );
		const { Help } = api.writing;

		async function save() {
			const { look, ...fields } = values;
			if ( look === 'picture' && ! member.pictures.length ) {
				throw new Error( __( 'Add a picture first, or choose a figure.', 'autonewshost' ) );
			}
			await post( path, fields );
			if ( look !== member.avatar.look ) {
				await post( path + '/aussehen', { look } );
			}
			go( AREA, ...next );
		}

		return el( Form, {
			fields: [
				NAME,
				api.voiceField( choices, state.choices, member.voice ),
				{
					name: 'speaking_style',
					label: __( 'Way of speaking', 'autonewshost' ),
					type: 'textarea',
					rows: 2,
					help: __( 'Optional: affects the wording of the stories this person reads, never the facts.', 'autonewshost' ),
					after: el( Help, { area: 'speaking', address, state: help, values, onChange } ),
				},
				{
					name: 'look',
					label: __( 'Appearance in videos', 'autonewshost' ),
					type: 'select',
					options: [
						{ value: '', label: __( 'No avatar (still picture)', 'autonewshost' ) },
						/* translators: %s: name of a figure. */
						...choices.figures.map( ( figure ) => ( { value: figure, label: sprintf( __( 'Figure "%s"', 'autonewshost' ), figure.charAt( 0 ).toUpperCase() + figure.slice( 1 ) ) } ) ),
						{ value: 'picture', label: __( 'Own picture', 'autonewshost' ) },
					],
					help: choices.lips_by_service ? __( 'The avatar service moves the lips.', 'autonewshost' ) : __( 'A figure or an own picture moves its mouth with the speech.', 'autonewshost' ),
					after: el( Portrait, { member, look: values.look, byService: choices.lips_by_service, onMember: setMember } ),
				},
				{
					name: 'appearance',
					label: __( 'Description of the looks', 'autonewshost' ),
					type: 'textarea',
					rows: 3,
					help: __( 'Optional: used for new pictures, not for texts. Do not describe a real person.', 'autonewshost' ),
					after: el( Help, { area: 'looks', address, state: help, values, onChange } ),
				},
			],
			values,
			onChange,
			onSave: save,
			submit: __( 'Save and continue', 'autonewshost' ),
		} );
	}

	/* The assistant of the area "Create anchor": pictures by fal, each with its price before the click. */
	function FromFal( { newsroom } ) {
		const drafts = useData( BASE + '/redaktion/anchor?newsroom=' + newsroom );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const draft = drafts.data && drafts.data.find( ( entry ) => ! entry.member_id );
		function start() {
			setBusy( true );
			setError( null );
			post( '/redaktion/anchor', { newsroom_id: newsroom } ).then(
				( created ) => go( AREA, 'moderator', 'anchor', created.id ),
				( failure ) => {
					setError( failure );
					setBusy( false );
				}
			);
		}
		const title = __( 'Invent a person with pictures from fal', 'autonewshost' );
		return el(
			'section',
			{ 'aria-label': title },
			el( 'h3', null, title ),
			el( 'p', null, __( 'An assistant leads from a description to portraits, voice and test video. Every paid step shows its price first.', 'autonewshost' ) ),
			error && el( Failure, { error } ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				draft && el( Button, { variant: 'secondary', href: link( AREA, 'moderator', 'anchor', draft.id ) }, __( 'Go on with the draft', 'autonewshost' ) ),
				el( Button, { variant: draft ? 'tertiary' : 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => busy || start() }, __( 'Start the assistant', 'autonewshost' ) )
			)
		);
	}

	/* Step 5 */
	function Presenter( { newsroom, state, path, next } ) {
		const staff = useData( BASE + '/redaktion/mitarbeiter?role=presenter&active=1&per_page=100&newsroom=' + newsroom );
		const choices = useData( BASE + '/redaktion/auswahl' );
		const [ , mode, id, step ] = path;
		const to = ( ...parts ) => [ AREA, 'moderator', ...parts ];
		if ( mode === 'anchor' && id && hasArea( 'anchor' ) ) {
			return el(
				Fragment,
				null,
				el( 'p', null, el( 'a', { href: link( ...to() ) }, __( 'Back to the presenter', 'autonewshost' ) ) ),
				el( api.anchor.Wizard, { id, step, header: false, href: ( target ) => link( ...to( 'anchor', id, target ) ), onDone: ( member ) => go( ...to( 'person', member ) ), onDiscard: () => go( ...to() ) } )
			);
		}
		return el( Loaded, { from: [ staff, choices ] }, () => {
			const adding = mode === 'neu' || ! staff.data.length;
			// The one a new site comes with steps back as soon as there is another one.
			const { choose } = state.choices.cast;
			const listed = choose.length ? staff.data.filter( ( entry ) => choose.includes( entry.id ) ) : staff.data;
			const member = staff.data.find( ( entry ) => mode === 'person' && entry.id === Number( id ) ) || listed[ 0 ];
			return el(
				Fragment,
				null,
				el( 'p', null, __( 'The presenter reads the show. Viewers are always told that this person is virtual. Shows with a talk or a discussion need several people, each with their own voice.', 'autonewshost' ) ),
				state.presenter ? el( Done, { text: __( 'This newsroom has a presenter.', 'autonewshost' ), next } ) : el( Skip, { next } ),
				! adding &&
					state.presenter &&
					el(
						'div',
						{ className: 'anh-r-form' },
						listed.length > 1 &&
							el( SelectControl, {
								label: __( 'Presenter', 'autonewshost' ),
								value: member.id,
								options: listed.map( ( entry ) => ( { value: entry.id, label: entry.name } ) ),
								onChange: ( chosen ) => go( ...to( 'person', chosen ) ),
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
							} ),
						el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', href: link( ...to( 'neu' ) ) }, __( 'Add another person', 'autonewshost' ) ) )
					),
				state.fal && hasArea( 'anchor' ) && el( FromFal, { newsroom } ),
				adding
					? el( Form, {
							key: 'new',
							fields: [ NAME, api.voiceField( choices.data, state.choices ) ],
							values: { name: '', voice: '' },
							submit: __( 'Add this person', 'autonewshost' ),
							onSave: async ( values ) => go( ...to( 'person', ( await post( '/redaktion/mitarbeiter', { ...values, newsroom_id: newsroom, role: 'presenter' } ) ).id ) ),
					  } )
					: el( Person, { key: member.id, member, choices: choices.data, state, next } )
			);
		} );
	}

	/* What a show type needs and the newsroom does not have yet. */
	function Needs( { type, count, cast } ) {
		const people = Math.max( type.min, count );
		let text = '';
		if ( cast.count < people ) {
			/* translators: 1: number of presenters needed, 2: number there are. */
			text = sprintf( _n( 'This needs %1$d presenters. The newsroom has %2$d.', 'This needs %1$d presenters. The newsroom has %2$d.', cast.count, 'autonewshost' ), people, cast.count );
			if ( type.missing ) {
				text += ' ' + __( 'Until then there will be no episode.', 'autonewshost' );
			}
		} else if ( type.missing === 'voices' ) {
			text = __( 'Everybody in this show type needs their own voice. Until then there will be no episode.', 'autonewshost' );
		}
		return (
			text &&
			el(
				'div',
				{ className: 'anh-r-note', role: 'status' },
				el( 'p', null, text ),
				type.missing === 'voices' ? el( 'a', { href: link( AREA, 'moderator' ) }, __( 'Choose voices', 'autonewshost' ) ) : el( 'a', { href: link( AREA, 'moderator', 'neu' ) }, __( 'Add another person', 'autonewshost' ) )
			)
		);
	}

	/* Step 6 */
	function Show( { newsroom, state, next } ) {
		const studios = useData( BASE + '/sendungen/studios?per_page=100' );
		const [ another, setAnother ] = useState( false );
		// What a first attempt created, so that a second one changes it.
		const created = useRef( {} );
		const { formats, cast } = state.choices;
		const first = formats.find( ( entry ) => entry.id === 'main' ) || formats[ 0 ];
		const [ values, setValues ] = useState( { title: '', format: first.id, count: first.min, time: '18:00', approval: first.approval, studio: 0, website: true, feed: true } );
		const type = formats.find( ( entry ) => entry.id === values.format );

		function onChange( changed ) {
			// Another type has its own number of people, and some should be approved by a person.
			const other = changed.format && formats.find( ( entry ) => entry.id === changed.format );
			setValues( ( before ) => ( { ...before, ...changed, ...( other ? { count: other.min, approval: other.approval } : {} ) } ) );
		}

		async function save() {
			const { title, format, approval, time } = values;
			const channels = [ 'website', 'feed' ].filter( ( channel ) => values[ channel ] );
			const show = await post( '/sendungen' + ( created.current.show ? '/' + created.current.show : '' ), { title, format, approval, channels, newsroom_id: newsroom } );
			created.current.show = show.id;
			await post( '/sendungen/' + show.id + '/moderation', { mode: 'fixed', count: Number( values.count ), presenters: cast.choose } );
			await post( '/sendungen/' + show.id + '/studio', { studio_id: Number( values.studio ) } );
			const plan = await post( '/sendungen/zeitplaene' + ( created.current.plan ? '/' + created.current.plan : '' ), { title, enabled: true, times: [ time ], shows: [ show.id ] } );
			created.current.plan = plan.id;
			go( AREA, ...next );
		}

		return el(
			Fragment,
			null,
			el( 'p', null, __( 'A show appears every day at its time. Everything else, such as length, sections and further channels, has a working default and can be changed later in the area “Shows”.', 'autonewshost' ) ),
			state.show
				? el( Done, {
						/* translators: %s: name of a show. */
						text: sprintf( __( 'The show “%s” exists already.', 'autonewshost' ), state.show.title ),
						next,
				  } )
				: el( Skip, { next } ),
			state.show && ! another
				? el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', onClick: () => setAnother( true ) }, __( 'Create another show', 'autonewshost' ) ) )
				: el( Loaded, { from: [ studios ] }, () =>
						el( Form, {
							fields: [
								{ name: 'title', label: __( 'Name of the show', 'autonewshost' ), required: true },
								{
									name: 'format',
									label: __( 'Show type', 'autonewshost' ),
									type: 'select',
									options: formats.map( ( format ) => ( {
										value: format.id,
										/* translators: 1: show type, 2: length in minutes. */
										label: sprintf( __( '%1$s, about %2$s min', 'autonewshost' ), format.title, ( Math.round( format.seconds / 30 ) / 2 ).toLocaleString( PAGE ) ),
									} ) ),
									after: type.max === type.min && el( Needs, { type, count: type.min, cast } ),
								},
								type.max > type.min && {
									name: 'count',
									label: __( 'Presenters per episode', 'autonewshost' ),
									type: 'select',
									options: Array.from( { length: type.max - type.min + 1 }, ( _, index ) => ( { value: type.min + index, label: String( type.min + index ) } ) ),
									after: el( Needs, { type, count: Number( values.count ), cast } ),
								},
								{ name: 'time', label: __( 'Every day at', 'autonewshost' ), type: 'time', required: true, help: __( 'In the time zone of the website.', 'autonewshost' ) },
								{
									name: 'studio',
									label: __( 'Look of the show', 'autonewshost' ),
									type: 'select',
									options: [ { value: 0, label: __( 'Standard studio', 'autonewshost' ) }, ...studios.data.map( ( studio ) => ( { value: studio.id, label: studio.title } ) ) ],
									help: __( 'The studio holds colours, logo and sounds. You can create your own later at the show.', 'autonewshost' ),
								},
								{ name: 'website', label: __( 'Publish on the website', 'autonewshost' ), type: 'checkbox', help: __( 'Without it, finished episodes stay a draft.', 'autonewshost' ) },
								{ name: 'feed', label: __( 'Offer as podcast and video feed', 'autonewshost' ), type: 'checkbox', help: __( 'The feeds list only episodes on the website.', 'autonewshost' ) },
								{
									name: 'approval',
									label: __( 'Approval', 'autonewshost' ),
									type: 'select',
									options: [
										{ value: 'auto_rules', label: __( 'Automatic if all rules are met', 'autonewshost' ) },
										{ value: 'human_required', label: __( 'A person approves every episode', 'autonewshost' ) },
									],
								},
							].filter( Boolean ),
							values,
							onChange,
							onSave: save,
							submit: __( 'Create the show', 'autonewshost' ),
						} )
				  )
		);
	}

	/* One line of the state of the videos. */
	function Part( { title, done, text, url, action } ) {
		return el(
			'li',
			{ className: 'anh-r-need is-' + ( done ? 'done' : 'optional' ) },
			el( 'div', { className: 'anh-r-need-title' }, el( 'h4', null, title ), el( 'span', { className: 'anh-r-state' }, done ? __( 'Is set up', 'autonewshost' ) : __( 'Not set up yet', 'autonewshost' ) ) ),
			el( 'p', null, text ),
			url && el( 'p', { className: 'anh-r-links' }, el( 'a', { href: url }, action ) )
		);
	}

	const WAYS = {
		openhands: __( 'The OpenHands connection renders the videos.', 'autonewshost' ),
		local: __( 'This server renders the videos itself.', 'autonewshost' ),
	};

	/* Step 7: only shows what is there. */
	function Video( { newsroom, state, next } ) {
		const video = useData( BASE + '/einrichtung/video?newsroom=' + newsroom );
		return el(
			Fragment,
			null,
			el( 'p', null, __( 'You can go on without video: the text of the first episode is written all the same. An episode appears on the website as soon as there is sound or a video for it.', 'autonewshost' ) ),
			el( Loaded, { from: [ video ] }, () => {
				const { way, audio, figure, avatar, lips, urls } = video.data;
				let rendering = WAYS[ way ];
				if ( ! way ) {
					rendering = audio
						? __( 'This server can speak the episodes, but not make videos. An OpenHands connection or a complete FFmpeg on the server does that.', 'autonewshost' )
						: __( 'Needs an OpenHands connection, or Piper and FFmpeg on this server.', 'autonewshost' );
				}
				// Only the render scripts move a figure; this server alone shows a still picture.
				const moves = figure && way !== 'local';
				let presenter = __( 'So far there is only a still picture. A figure is free of charge.', 'autonewshost' );
				if ( figure ) {
					const usual = lips ? __( 'The avatar service moves the lips.', 'autonewshost' ) : __( 'A figure or an own picture moves its mouth with the speech.', 'autonewshost' );
					presenter = moves
						? usual
						: __( 'This server alone shows a still picture. An OpenHands connection or the avatar service makes the presenter move.', 'autonewshost' );
				}
				const pictures = state.show && hasArea( 'startbilder' );
				return el(
					'ul',
					{ className: 'anh-r-needs' },
					el( Part, { title: __( 'Making videos', 'autonewshost' ), done: Boolean( way ), text: rendering, url: ! way && urls.openhands, action: __( 'Set up OpenHands', 'autonewshost' ) } ),
					el( Part, {
						title: __( 'Presenter in the picture', 'autonewshost' ),
						done: moves,
						text: presenter,
						url: link( AREA, 'moderator' ),
						action: figure ? __( 'Change the presenter', 'autonewshost' ) : __( 'Choose a figure or picture', 'autonewshost' ),
					} ),
					el( Part, {
						title: __( 'Lifelike presenter by the avatar service', 'autonewshost' ),
						done: avatar,
						text: __( 'Voluntary. Costs money for every minute of video; nothing is ordered without a daily limit and a price.', 'autonewshost' ),
						url: urls.avatar,
						action: avatar ? __( 'Change the avatar service', 'autonewshost' ) : __( 'Set up the avatar service', 'autonewshost' ),
					} ),
					pictures &&
						el(
							'li',
							{ className: 'anh-r-need' },
							el( 'h4', null, __( 'Start pictures', 'autonewshost' ) ),
							el( 'p', null, __( 'Voluntary. A picture of the presenter in each scene of the studio, for the avatar service. You see the price before anything is made.', 'autonewshost' ) ),
							el( 'p', { className: 'anh-r-links' }, el( 'a', { href: link( 'startbilder', state.show.id ) }, __( 'Open the start pictures', 'autonewshost' ) ) )
						)
				);
			} ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', href: link( AREA, ...next ) }, __( 'Next step', 'autonewshost' ) ) )
		);
	}

	/* Step 8: waits for a run of the newsdesk, asks for the episode as soon as there is a story, waits for it. */
	function Episode( { newsroom, show } ) {
		const { data, error, reload } = useData( BASE + '/einrichtung?newsroom=' + newsroom + '&show=' + show );
		const [ since, setSince ] = useState( 0 );
		const [ failure, setFailure ] = useState( null );
		const [ closing, setClosing ] = useState( false );
		const ordered = useRef( false );

		const progress = data && data.progress;
		const episode = data && data.episode;
		const writing = Boolean( episode && episode.status === 'planned' );
		const finished = Boolean( episode && ! [ 'planned', 'skipped' ].includes( episode.status ) );
		const steps = progress ? progress.steps.filter( ( step ) => step.at >= since ) : [];
		// Publishing is the last step of a run.
		const ran = since > 0 && steps.some( ( step ) => step.type === 'publish' );
		const missing = since > 0 && ! steps.length && ! progress.running && progress.now - since > NO_RUN;
		const waiting = ! finished && ! failure && ( writing || ( since > 0 && ! ran && ! missing ) || Boolean( progress && progress.running ) );
		const order = since > 0 && ! failure && ! writing && ! finished && ! ordered.current && Boolean( progress && progress.suitable );

		useEffect( () => {
			if ( ! order ) {
				return;
			}
			ordered.current = true;
			post( '/sendungen/' + show + '/folge' ).then( reload, setFailure );
		}, [ order ] );

		useEffect( () => {
			// Also after a failed request: a run can keep a small server busy.
			if ( ! waiting && ! order && ! ( error && since ) ) {
				return undefined;
			}
			const timer = setTimeout( reload, POLL );
			return () => clearTimeout( timer );
		}, [ data, error, waiting, order ] );

		if ( error && ! since ) {
			return el( Failure, { error, retry: reload } );
		}
		if ( ! data ) {
			return el( Loading );
		}

		async function start() {
			setFailure( null );
			ordered.current = false;
			setSince( progress.now );
			if ( ! progress.suitable ) {
				try {
					await post( '/einrichtung/lauf' );
				} catch ( problem ) {
					setFailure( problem );
				}
			}
			reload();
		}

		function finish() {
			setClosing( true );
			closeSetup( false, 'sendungen', show ).then( () => setClosing( false ) );
		}

		if ( finished ) {
			return el(
				Fragment,
				null,
				/* translators: 1: name of a show, 2: state of the episode. */
				el( 'p', { className: 'anh-r-note', role: 'status' }, sprintf( __( 'The first episode of “%1$s” is there. State: %2$s.', 'autonewshost' ), data.show.title, episode.status_label ) ),
				'draft' === episode.status && el( 'p', null, __( 'It waits for an approval: either you want to approve every episode yourself, or one of the rules is not met. The episode shows which one.', 'autonewshost' ) ),
				el( 'p', null, __( 'From now on the show runs by itself at its time. You find the text and the approval in the area “Shows”.', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: closing, onClick: finish, style: { height: 'auto', minHeight: '40px', whiteSpace: 'normal' } }, __( 'Finish the setup and open the show', 'autonewshost' ) ),
					episode.url && el( Button, { variant: 'secondary', href: episode.url }, __( 'View on the website', 'autonewshost' ) )
				)
			);
		}

		const open = [
			! data.connection.ready && el( 'a', { key: 'ki', href: link( AREA, 'ki' ) }, __( 'AI connection', 'autonewshost' ) ),
			! data.sources && el( 'a', { key: 'quellen', href: link( AREA, 'quellen' ) }, __( 'Sources', 'autonewshost' ) ),
		].filter( Boolean );

		// The symbol only while the newsdesk really works, not while it only waits for the next look.
		const working = Boolean( progress.running ) || writing;
		let status = __( 'Fetching the sources, checking the reports and writing the episode takes a few minutes.', 'autonewshost' );
		if ( writing ) {
			status = __( 'The episode is being written. This takes a minute or two and goes on if you leave this page.', 'autonewshost' );
		} else if ( progress.running ) {
			/* translators: %s: step, e.g. "Fetch". */
			status = sprintf( __( 'The newsdesk is working. Current step: %s.', 'autonewshost' ), progress.running );
		} else if ( waiting ) {
			status = __( 'The run is starting.', 'autonewshost' );
		} else if ( missing ) {
			status = __( 'The run did not start. The server probably cannot reach its own address. Ask your provider, or set up a cron job for the newsdesk.', 'autonewshost' );
		} else if ( episode && ( ran || ! since ) ) {
			status = __( 'The last attempt found nothing to report. Try again after the next run, or let the show start at its time.', 'autonewshost' );
		} else if ( ran ) {
			status = __( 'The run is finished, but no story is suitable yet. A run checks only a few stories, so another one may help.', 'autonewshost' );
		}

		return el(
			Fragment,
			null,
			open.length > 0 && el( 'p', { className: 'anh-r-note is-error' }, __( 'Still missing:', 'autonewshost' ), ...open ),
			el( 'p', { role: 'status' }, working && el( Running ), status ),
			waiting && ! working && el( Loading ),
			! waiting && progress.selection && ( ran || episode ) && el( 'div', { className: 'anh-r-note' }, el( Omitted, { selection: progress.selection, show, newsroom } ) ),
			failure && el( Failure, { error: failure } ),
			( since > 0 || writing ) &&
				el(
					'ul',
					{ className: 'anh-r-log' },
					[ ...steps ].reverse().map( ( step, index ) => el( 'li', { key: index, className: step.error ? 'is-error' : undefined }, step.label + ': ' + ( step.error || step.text ) ) ),
					progress.problems.map( ( problem, index ) => el( 'li', { key: 'p' + index, className: 'is-error' }, problem ) )
				),
			el(
				'div',
				{ className: 'anh-r-actions' },
				! waiting && ! order && el( Button, { variant: 'primary', disabled: open.length > 0, onClick: start }, since || episode ? __( 'Try again', 'autonewshost' ) : __( 'Make the first episode', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', isBusy: closing, onClick: finish }, __( 'Finish without waiting', 'autonewshost' ) )
			)
		);
	}

	const STEPS = [
		// Ticked with the AI connection, the one thing nobody can do without: then the setup opens further on.
		{ key: 'vorbereitung', component: Preparation, done: ( state ) => state.connection.ready },
		{ key: 'redaktion', title: __( 'Your newsroom', 'autonewshost' ), component: Newsroom, done: ( state ) => state.newsroom.done },
		{ key: 'ki', necessary: true, title: __( 'AI connection', 'autonewshost' ), component: Connection, done: ( state ) => state.connection.ready },
		{ key: 'quellen', necessary: true, title: __( 'Sources', 'autonewshost' ), component: Sources, done: ( state ) => state.sources > 0 },
		{ key: 'moderator', title: __( 'Presenter', 'autonewshost' ), component: Presenter, done: ( state ) => state.presenter },
		{ key: 'sendung', necessary: true, title: __( 'First show', 'autonewshost' ), component: Show, done: ( state ) => Boolean( state.show ) },
		// Never ticked: videos are voluntary, and what is there takes a moment to find out.
		{ key: 'video', passed: true, title: __( 'Video', 'autonewshost' ), component: Video, done: () => false },
		{ key: 'folge', necessary: true, title: __( 'First episode', 'autonewshost' ), component: Episode, done: ( state ) => Boolean( state.episode && ! [ 'planned', 'skipped' ].includes( state.episode.status ) ) },
	];
	const position = ( key ) => STEPS.findIndex( ( step ) => step.key === key );

	/* The first necessary step that is not done, or a voluntary one right before it that is not done either. */
	function current( state ) {
		let index = STEPS.findIndex( ( step ) => step.necessary && ! step.done( state ) );
		if ( index < 0 ) {
			return STEPS.length - 1;
		}
		while ( index > 0 && ! STEPS[ index - 1 ].passed && ! STEPS[ index - 1 ].done( state ) ) {
			index--;
		}
		return index;
	}

	/* While Cross-Source Fact Check is there, its data comes first: an empty setup would start beside it. */
	function Takeover( { url } ) {
		return el(
			'section',
			{ className: 'anh-r-step' },
			el( 'h2', null, __( 'Take over your data first', 'autonewshost' ) ),
			el( 'p', null, __( 'Cross-Source Fact Check is on this site. Its sources, stories and connections can be taken over, so you do not set them up again. The setup goes on afterwards.', 'autonewshost' ) ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', href: url }, __( 'Take over the data', 'autonewshost' ) ) )
		);
	}

	function Setup( { newsroom, newsrooms, path } ) {
		const { data: state, error, reload } = useData( BASE + '/einrichtung?newsroom=' + newsroom );
		const later = el(
			Button,
			{ variant: 'tertiary', onClick: () => closeSetup( true, 'heute' ).then( () => notify( __( 'You can continue the setup from the area “Today”.', 'autonewshost' ), 'info' ) ) },
			__( 'Not now', 'autonewshost' )
		);
		const top = ( ...actions ) =>
			el( Header, { title: __( 'Setup', 'autonewshost' ), intro: actions.length > 0 && __( 'Eight steps to your first episode. You can skip steps and stop at any time; what you have saved stays.', 'autonewshost' ) }, ...actions );

		if ( error || ! state ) {
			return el( Fragment, null, top(), error ? el( Failure, { error, retry: reload } ) : el( Loading ) );
		}
		if ( state.takeover ) {
			return el( Fragment, null, el( 'style', null, STYLE ), top(), el( Takeover, { url: state.takeover } ) );
		}
		let index = position( path[ 0 ] );
		if ( index < 0 ) {
			index = current( state );
		}
		// Without a show there is no episode to wait for.
		const show = Number( path[ 1 ] ) || ( state.show ? state.show.id : 0 );
		if ( STEPS[ index ].key === 'folge' && ! show ) {
			index = position( 'sendung' );
		}
		const step = STEPS[ index ];
		const { texts } = state.preparation;
		const title = ( entry ) => entry.title || texts.title;

		return el(
			Fragment,
			null,
			el( 'style', null, STYLE ),
			top( later ),
			el(
				'ol',
				{ className: 'anh-r-steps', 'aria-label': __( 'Steps', 'autonewshost' ) },
				STEPS.map( ( entry, number ) => {
					const done = entry.done( state );
					return el(
						'li',
						{ key: entry.key },
						el(
							'a',
							{ href: link( AREA, entry.key ), className: done ? 'is-done' : undefined, 'aria-current': number === index ? 'step' : undefined },
							el( 'span', { 'aria-hidden': true }, done ? '✓' : number + 1 ),
							/* translators: %s: name of a step. */
							el( 'span', { 'aria-label': done ? sprintf( __( '%s, done', 'autonewshost' ), title( entry ) ) : undefined }, title( entry ) )
						)
					);
				} )
			),
			el(
				'section',
				{ className: 'anh-r-step', 'aria-label': title( step ) },
				el( 'h2', null, index + 1 + '. ' + title( step ) ),
				el( step.component, { newsroom, newsrooms, state, show, path, next: index + 1 < STEPS.length ? [ STEPS[ index + 1 ].key ] : [] } )
			)
		);
	}

	api.register( AREA, Setup );
}( window.wp, window.anhRedaktion ) );
