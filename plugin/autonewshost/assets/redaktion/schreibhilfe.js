/*
 * Writing help of the newsroom workspace, as anhRedaktion.writing. The area itself has no page.
 *
 *   Help( { area, address, state, values, onChange, sections } )
 *     area       'tone', 'orientation', 'speaking' or 'looks'
 *     address    REST path of the newsroom or the presenter plus '/schreibhilfe'
 *     state      useData( address )
 *     values     fields of the form around it; onChange( { field: value } ) changes some of them
 *     sections   for 'orientation': { value: [ … ], onChange }, the chosen sections
 *
 *   Preview( { address, state, stored, current } )
 *     stored, current   the fields that count, as they are saved and as they are in the form
 *
 * Both only fill or show something. Saving is up to the form around them. Field names are
 * those of the REST interface: tone, knowledge, topics_first, topics_never, audience, region,
 * speaking_style, appearance. Texts of topics have one entry per line.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, SelectControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, go } = api;

	const MAX_ANSWER = 300;

	const post = ( path, data ) => wp.apiFetch( { path, method: 'POST', data } );
	const lines = ( text ) => ( text || '' ).split( '\n' ).map( ( line ) => line.trim() ).filter( Boolean );
	const same = ( a, b ) => a.toLowerCase() === b.toLowerCase();
	const join = ( list, more ) => [ ...list, ...more.filter( ( entry ) => ! list.some( ( known ) => same( known, entry ) ) ) ];

	const orientation = ( label, audience, knowledge, topics ) => ( { label, fields: { audience, knowledge }, topics: topics ? topics.split( ', ' ) : [] } );

	/* Templates work without AI. Those of the orientation add their topics to the ones that are there. */
	const TEMPLATES = {
		tone: [
			{ label: __( 'Factual', 'autonewshost' ), fields: { tone: __( 'Calm and factual. Short main clauses, no judgements, no exclamations.', 'autonewshost' ) } },
			{ label: __( 'Friendly', 'autonewshost' ), fields: { tone: __( 'Friendly and relaxed, informal address. Everyday words, short sentences, no jokes about the stories.', 'autonewshost' ) } },
			{ label: __( 'Brief', 'autonewshost' ), fields: { tone: __( 'Very brief. One thought per sentence, no filler words.', 'autonewshost' ) } },
			{ label: __( 'For beginners', 'autonewshost' ), fields: { tone: __( 'Explains for beginners. Simple words instead of technical terms, one step after the other.', 'autonewshost' ) } },
			{ label: __( 'Local radio', 'autonewshost' ), fields: { tone: __( 'Warm and close to the audience. Spoken language, lively rhythm, short sentences.', 'autonewshost' ) } },
		],
		orientation: [
			orientation( __( 'Regional', 'autonewshost' ), __( 'People in the region who want to know what is happening near them', 'autonewshost' ), 'little', __( 'Municipality, Traffic, Weather', 'autonewshost' ) ),
			orientation( __( 'Technology', 'autonewshost' ), __( 'People who are interested in technology', 'autonewshost' ), 'medium', __( 'Technology, Software, Internet, Research', 'autonewshost' ) ),
			orientation( __( 'Business', 'autonewshost' ), __( 'People who follow the economy and the labour market', 'autonewshost' ), 'medium', __( 'Economy, Companies, Stock market, Inflation', 'autonewshost' ) ),
			orientation( __( 'Culture', 'autonewshost' ), __( 'People who are interested in culture', 'autonewshost' ), 'medium', __( 'Culture, Theatre, Music, Film, Exhibition', 'autonewshost' ) ),
			orientation( __( 'Overview for everybody', 'autonewshost' ), __( 'Everybody who wants a quick overview', 'autonewshost' ), 'little', '' ),
		],
		speaking: [
			{ label: __( 'Calm', 'autonewshost' ), fields: { speaking_style: __( 'Calm and even. Clear pauses, simple words.', 'autonewshost' ) } },
			{ label: __( 'Lively', 'autonewshost' ), fields: { speaking_style: __( 'Lively. Short sentences, active verbs, changing rhythm.', 'autonewshost' ) } },
			{ label: __( 'Matter-of-fact', 'autonewshost' ), fields: { speaking_style: __( 'Matter-of-fact. Clear statements, no filler words, no exclamations.', 'autonewshost' ) } },
		],
		/* The two figures of the package, see FIGURES in worker/anh_render/avatar.py. */
		looks: [
			{ label: __( 'As the figure "Alex"', 'autonewshost' ), fields: { appearance: __( 'Adult with short dark brown hair, blue jacket over a light shirt, plain studio background.', 'autonewshost' ) } },
			{ label: __( 'As the figure "Kim"', 'autonewshost' ), fields: { appearance: __( 'Adult with long black hair and glasses, dark red jacket over a cream-coloured shirt, plain studio background.', 'autonewshost' ) } },
		],
	};

	/* Keys as in Writing\Draft::QUESTIONS. With choices the chosen text is the answer. */
	const QUESTIONS = {
		tone: [
			{ key: 'address', label: __( 'Formal or informal address?', 'autonewshost' ), choices: [ __( 'Informal', 'autonewshost' ), __( 'Formal', 'autonewshost' ), __( 'No direct address', 'autonewshost' ) ] },
			{ key: 'sentences', label: __( 'Short or longer sentences?', 'autonewshost' ), choices: [ __( 'Short', 'autonewshost' ), __( 'Longer', 'autonewshost' ), __( 'Mixed', 'autonewshost' ) ] },
			{ key: 'terms', label: __( 'Explain technical terms?', 'autonewshost' ), choices: [ __( 'Use simple words instead', 'autonewshost' ), __( 'Technical terms are fine', 'autonewshost' ) ] },
			{ key: 'never', label: __( 'Which words never?', 'autonewshost' ) },
		],
		orientation: [
			{ key: 'audience', label: __( 'For whom do you report?', 'autonewshost' ) },
			{ key: 'region', label: __( 'Which region?', 'autonewshost' ) },
			{ key: 'first', label: __( 'Which topics first?', 'autonewshost' ) },
			{ key: 'never', label: __( 'Which topics not at all?', 'autonewshost' ) },
			{ key: 'knowledge', label: __( 'How much does the audience know already?', 'autonewshost' ), choices: [ __( 'Little', 'autonewshost' ), __( 'Medium', 'autonewshost' ), __( 'Much', 'autonewshost' ) ] },
		],
		speaking: [
			{ key: 'greeting', label: __( 'How does the person greet the audience?', 'autonewshost' ) },
			{ key: 'habit', label: __( 'Which peculiarity in speaking?', 'autonewshost' ) },
			{ key: 'subject', label: __( 'Which special subject?', 'autonewshost' ) },
		],
		looks: [
			{ key: 'age', label: __( 'Age?', 'autonewshost' ) },
			{ key: 'hair', label: __( 'Hair?', 'autonewshost' ) },
			{ key: 'clothes', label: __( 'Clothes?', 'autonewshost' ) },
			{ key: 'background', label: __( 'Background?', 'autonewshost' ) },
		],
	};

	const TITLES = {
		tone: __( 'Help with the tone', 'autonewshost' ),
		orientation: __( 'Help with the orientation', 'autonewshost' ),
		speaking: __( 'Help with the way of speaking', 'autonewshost' ),
		looks: __( 'Help with the looks', 'autonewshost' ),
	};

	const HINTS = {
		orientation: __( 'Fills audience, region, prior knowledge and topics. Audience and region are only notes. Topics must be in the language of the stories.', 'autonewshost' ),
		looks: __( 'This only describes the person. You choose a figure or an own picture for videos further down.', 'autonewshost' ),
	};

	/* Who gets what is sent. The others are only asked if the first one fails. */
	function receiver( { services } ) {
		if ( ! services.length ) {
			return __( 'the connected AI service', 'autonewshost' );
		}
		/* translators: 1: name of a service, 2: names of other services. */
		return services.length > 1 ? sprintf( __( '%1$s (if it fails: %2$s)', 'autonewshost' ), services[ 0 ], services.slice( 1 ).join( ', ' ) ) : services[ 0 ];
	}

	/* Why there is no AI. */
	const missing = ( ai ) => ai.problem || __( 'No AI connection is set up. An administrator does that in the backend under Connections.', 'autonewshost' );

	/* Name and state of the AI connection this newsroom has of its own; nothing for the shared ones. */
	function Own( { ai } ) {
		if ( ! ai || ! ai.own ) {
			return null;
		}
		let state = __( 'ready', 'autonewshost' );
		if ( ! ai.ready ) {
			state = __( 'not usable now', 'autonewshost' );
		} else if ( ai.own.failed ) {
			state = __( 'the last check failed', 'autonewshost' );
		}
		/* translators: 1: name of a connection, 2: its state. */
		return el( 'p', { className: 'anh-r-sub' }, sprintf( __( 'Own AI connection of this newsroom: %1$s (%2$s)', 'autonewshost' ), ai.own.name, state ) );
	}

	/* Runs one request at a time; gives false if it did not work or the page is gone. */
	function useRequest() {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const running = useRef( false );
		const gone = useRef( false );
		useEffect( () => {
			gone.current = false;
			return () => {
				gone.current = true;
			};
		}, [] );
		async function run( request, done ) {
			if ( running.current ) {
				return;
			}
			running.current = true;
			setBusy( true );
			setError( null );
			try {
				const result = await request();
				if ( ! gone.current ) {
					done( result );
				}
			} catch ( failure ) {
				setError( failure );
			}
			running.current = false;
			setBusy( false );
		}
		return { busy, error, run };
	}

	/* Entries of the draft that are taken over one by one. */
	function Suggestions( { title, note, entries, taken, onTake } ) {
		return (
			entries.length > 0 &&
			el(
				'div',
				{ className: 'anh-red-suggest', role: 'group', 'aria-label': title },
				el( 'strong', null, title ),
				note && el( 'p', { className: 'anh-r-sub' }, note ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					entries.map( ( entry ) => {
						const done = taken.some( ( known ) => same( known, entry ) );
						return el(
							Button,
							/* translators: %s: a topic or section. */
							{ key: entry, variant: 'secondary', disabled: done, 'aria-label': done ? sprintf( __( '%s, added', 'autonewshost' ), entry ) : sprintf( __( 'Add "%s"', 'autonewshost' ), entry ), onClick: () => onTake( entry ) },
							( done ? '✓ ' : '+ ' ) + entry
						);
					} )
				)
			)
		);
	}

	function Help( { area, address, state, values, onChange, sections } ) {
		const [ answers, setAnswers ] = useState( {} );
		const [ suggestions, setSuggestions ] = useState( null );
		const [ before, setBefore ] = useState( null );
		const request = useRequest();
		const ai = state.data && state.data.ai;
		const answered = Object.values( answers ).some( ( answer ) => answer.trim() );

		function fill( fields ) {
			setBefore( Object.fromEntries( Object.keys( fields ).map( ( name ) => [ name, values[ name ] || '' ] ) ) );
			onChange( fields );
		}

		function choose( { fields, topics } ) {
			fill( topics && topics.length ? { ...fields, topics_first: join( lines( values.topics_first ), topics ).join( '\n' ) } : fields );
		}

		function write() {
			if ( ! ai || ! ai.ready || ! answered ) {
				return;
			}
			request.run(
				() => post( address + '/entwurf', { area, answers } ),
				( draft ) => {
					// What the AI left empty stays as it is.
					fill( Object.fromEntries( Object.entries( draft.fields ).filter( ( [ , text ] ) => text ) ) );
					setSuggestions( area === 'orientation' ? draft.suggestions : null );
				}
			);
		}

		const take = ( name ) => ( entry ) => onChange( { [ name ]: [ ...lines( values[ name ] ), entry ].join( '\n' ) } );

		return el(
			'details',
			{ className: 'anh-red-more anh-red-help' },
			el( 'summary', null, TITLES[ area ] ),
			el(
				'div',
				null,
				HINTS[ area ] && el( 'p', { className: 'anh-r-sub' }, HINTS[ area ] ),
				el(
					'div',
					{ role: 'group', 'aria-label': __( 'Templates', 'autonewshost' ) },
					el( 'strong', null, __( 'Templates', 'autonewshost' ) ),
					el( 'p', { className: 'anh-r-sub' }, __( 'A click fills the field. You can change the text freely.', 'autonewshost' ) ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						TEMPLATES[ area ].map( ( template ) => el( Button, { key: template.label, variant: 'secondary', onClick: () => choose( template ) }, template.label ) )
					)
				),
				el(
					'div',
					{ className: 'anh-red-questions', role: 'group', 'aria-label': __( 'Questions', 'autonewshost' ) },
					el( 'strong', null, __( 'Questions', 'autonewshost' ) ),
					QUESTIONS[ area ].map( ( { key, label, choices } ) => {
						const props = {
							key,
							label,
							value: answers[ key ] || '',
							onChange: ( value ) => setAnswers( { ...answers, [ key ]: value } ),
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						};
						return choices
							? el( SelectControl, { ...props, options: [ { value: '', label: '–' }, ...choices.map( ( value ) => ( { value, label: value } ) ) ] } )
							: el( TextControl, {
									...props,
									maxLength: MAX_ANSWER,
									onKeyDown( event ) {
										// Enter must not save the form around it.
										if ( event.key === 'Enter' ) {
											event.preventDefault();
											write();
										}
									},
							  } );
					} )
				),
				state.error && el( Failure, { error: state.error, retry: state.reload } ),
				el( Own, { ai } ),
				ai &&
					( ai.ready
						? el(
								'p',
								{ className: 'anh-r-sub' },
								/* translators: %s: name of an AI service. */
								sprintf( __( 'Your answers go to %s. The draft is one call and counts towards the limit.', 'autonewshost' ), receiver( ai ) )
						  )
						: el( 'p', { className: 'anh-r-note' }, missing( ai ), ' ', __( 'Without AI the questions help you to write the text yourself.', 'autonewshost' ) ) ),
				request.error && el( Failure, { error: request.error } ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					ai && ai.ready && el( Button, { variant: 'secondary', disabled: ! answered, isBusy: request.busy, onClick: write }, __( 'Write draft with AI', 'autonewshost' ) ),
					before &&
						el(
							Button,
							{
								variant: 'tertiary',
								onClick() {
									onChange( before );
									setBefore( null );
								},
							},
							__( 'Undo', 'autonewshost' )
						)
				),
				el( 'p', { className: 'anh-red-filled', role: 'status' }, before && __( 'Filled in. Nothing is saved until you save the form.', 'autonewshost' ) ),
				suggestions &&
					el(
						Fragment,
						null,
						sections &&
							el( Suggestions, {
								title: __( 'Fitting sections', 'autonewshost' ),
								note: __( 'As soon as you choose a section, only stories of the chosen ones go on air.', 'autonewshost' ),
								entries: suggestions.ressorts,
								taken: sections.value,
								onTake: ( entry ) => sections.onChange( [ ...sections.value, entry ] ),
							} ),
						el( Suggestions, { title: __( 'Topics first', 'autonewshost' ), entries: suggestions.topics_first, taken: lines( values.topics_first ), onTake: take( 'topics_first' ) } ),
						el( Suggestions, { title: __( 'Topics never', 'autonewshost' ), note: __( 'Stories on these topics are left out completely.', 'autonewshost' ), entries: suggestions.topics_never, taken: lines( values.topics_never ), onTake: take( 'topics_never' ) } )
					)
			)
		);
	}

	/* Reads a version aloud. */
	function Sample( { address, text } ) {
		const [ sound, setSound ] = useState( '' );
		const request = useRequest();
		useEffect( () => () => URL.revokeObjectURL( sound ), [ sound ] );
		return el(
			Fragment,
			null,
			request.error && el( Failure, { error: request.error } ),
			sound
				? el( 'audio', { src: sound, controls: true, autoPlay: true } )
				: el(
						Button,
						{
							variant: 'secondary',
							isBusy: request.busy,
							onClick: () =>
								request.run(
									() => post( address + '/hoerprobe', { text } ),
									( { type, data } ) => setSound( URL.createObjectURL( new Blob( [ Uint8Array.from( window.atob( data ), ( char ) => char.charCodeAt( 0 ) ) ], { type } ) ) )
								),
						},
						__( 'Listen', 'autonewshost' )
				  )
		);
	}

	function Version( { title, version, address, sample } ) {
		return el(
			'section',
			{ 'aria-label': title },
			el( 'h3', null, title ),
			el( 'p', null, version.text ),
			version.rejected.length > 0 &&
				el(
					'p',
					{ className: 'anh-r-note' },
					/* translators: %s: words. */
					sprintf( __( 'The fact check rejected a draft, because this is not in the story: %s.', 'autonewshost' ), version.rejected.join( ', ' ) )
				),
			version.source && el( 'p', { className: 'anh-r-sub' }, __( 'You see the wording of the story itself, without the style.', 'autonewshost' ) ),
			sample && el( Sample, { key: version.text, address, text: version.text } )
		);
	}

	function Preview( { address, state, stored, current } ) {
		// By content of the fields, so an unchanged version is not paid for twice.
		const [ versions, setVersions ] = useState( {} );
		const request = useRequest();
		const ai = state.data && state.data.ai;
		const key = ( fields ) => JSON.stringify( fields );
		const old = 'stored' + key( stored );
		const next = key( current );
		const changed = key( stored ) !== next;
		const calls = 2 * ( ( versions[ old ] ? 0 : 1 ) + ( versions[ next ] ? 0 : 1 ) );
		const shown = changed && versions[ old ] && versions[ next ];

		// Each version is kept as soon as it is there, even if the other one fails.
		async function load( name, fields ) {
			if ( ! versions[ name ] ) {
				const version = await post( address + '/vorschau', fields );
				setVersions( ( all ) => ( { ...all, [ name ]: version } ) );
			}
		}

		async function compare() {
			const results = await Promise.allSettled( [ load( old, {} ), load( next, current ) ] );
			const failed = results.find( ( result ) => result.status === 'rejected' );
			if ( failed ) {
				throw failed.reason;
			}
		}

		return el(
			'div',
			{ className: 'anh-red-preview', role: 'group', 'aria-label': __( 'Preview', 'autonewshost' ) },
			el( 'strong', null, __( 'Preview', 'autonewshost' ) ),
			el( 'p', { className: 'anh-r-sub' }, __( 'Compares the saved and the new version with the same invented story. Nothing is saved.', 'autonewshost' ) ),
			el( Own, { ai } ),
			ai && ! ai.ready && el( 'p', { className: 'anh-r-note' }, missing( ai ) ),
			ai &&
				ai.ready &&
				! shown &&
				el(
					'p',
					{ className: 'anh-r-sub' },
					changed
						? sprintf(
								/* translators: 1: name of an AI service, 2: number of calls. */
								_n( 'The texts go to %1$s. The preview needs up to %2$d call, which counts towards the limit.', 'The texts go to %1$s. The preview needs up to %2$d calls, which count towards the limit.', calls, 'autonewshost' ),
								receiver( ai ),
								calls
						  )
						: __( 'Change a text first.', 'autonewshost' )
				),
			request.error && el( Failure, { error: request.error } ),
			ai && ai.ready && ! shown && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', disabled: ! changed, isBusy: request.busy, onClick: () => request.run( compare, () => {} ) }, __( 'Compare old and new', 'autonewshost' ) ) ),
			el(
				'div',
				{ className: 'anh-red-versions', role: 'status' },
				shown && el( Version, { title: __( 'Saved', 'autonewshost' ), version: versions[ old ], address, sample: state.data.sample } ),
				shown && el( Version, { title: __( 'New', 'autonewshost' ), version: versions[ next ], address, sample: state.data.sample } )
			)
		);
	}

	api.writing = { Help, Preview };

	/* Nobody links here; whoever types the address lands where the help is. */
	api.register( 'schreibhilfe', function () {
		useEffect( () => go( 'redaktion', 'profil' ), [] );
		return null;
	} );
}( window.wp, window.anhRedaktion ) );
