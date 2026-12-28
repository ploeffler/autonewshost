/*
 * Setup of the newsroom workspace: AI connection, sources, presenter, first show, first episode.
 *
 * '#/einrichtung' opens the first step that is not done, '#/einrichtung/<step>' a certain one and
 * '#/einrichtung/folge/12' the episode of show 12. What is done comes from the server, so the
 * walk can be left at any time and repeated.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, Loading, go, link, notify, useData } = api;
	const AREA = 'einrichtung';
	const BASE = '/autonewshost/v1';
	const CONNECTIONS = BASE + '/newsdesk/connections';

	// Calls per day a new paid connection starts with; people see and confirm it in the form.
	const CALLS = 200;
	// Needs further steps in wp-admin before it answers.
	const NOT_HERE = [ 'openhands' ];
	const POLL = 5000;
	// A run that has not shown up after this many seconds could not be started.
	const NO_RUN = 90;

	const STYLE = `
.anh-r-steps { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.anh-r-steps a { display: flex; align-items: center; gap: 8px; min-height: 44px; padding: 6px 14px 6px 8px; border: 1px solid var(--line); border-radius: 99px; color: var(--ink); font-weight: 600; text-decoration: none; }
.anh-r-steps a[aria-current] { border-color: var(--ink); background: var(--ink); color: #fff; }
.anh-r-steps a > span:first-child { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 99px; background: #edf1f5; color: var(--ink); font-size: 14px; }
.anh-r-steps .is-done > span:first-child { background: var(--accent); }
.anh-r-step { display: flex; flex-direction: column; gap: 18px; max-width: 760px; }
.anh-r-step p { max-width: 62ch; }
.anh-r-step fieldset { display: flex; flex-direction: column; gap: 12px; margin: 0; padding: 0; border: 0; }
.anh-r-step legend { margin-bottom: 10px; padding: 0; font-weight: 700; }
.anh-r-regions { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px 16px; }
.anh-r-small { color: var(--ink-soft); font-size: 14px; }
.anh-r-log { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.anh-r-log .is-error { color: #a3160d; }
@media (max-width: 782px) {
	.anh-r-steps { gap: 6px; }
	.anh-r-steps a { padding: 6px; }
	.anh-r-steps a:not([aria-current]) > span:last-child { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
	.anh-r-steps a[aria-current] { padding-right: 14px; }
}`;

	const post = ( path, data = {} ) => wp.apiFetch( { path: BASE + path, method: 'POST', data } );

	function closeSetup( ...target ) {
		return post( '/einrichtung/ende' ).then(
			() => go( ...target ),
			( error ) => notify( error.message, 'error' )
		);
	}

	/* What is there already, with the way on. */
	function Done( { text, next } ) {
		return el( 'div', { className: 'anh-r-note' }, el( 'p', null, text ), el( Button, { variant: 'secondary', href: link( AREA, ...next ) }, __( 'Next step', 'autonewshost' ) ) );
	}

	/* Step 1 */
	function Connection( { state, next } ) {
		const list = useData( CONNECTIONS );
		const [ choice, setChoice ] = useState( null );
		// The connection created by a first attempt, so that a second one changes it.
		const created = useRef( {} );

		if ( list.error ) {
			return el( Failure, { error: list.error, retry: list.reload } );
		}
		if ( ! list.data ) {
			return el( Loading );
		}
		const drivers = list.data.drivers.filter( ( driver ) => driver.type === 'ai' );
		const stored = list.data.connections.filter( ( connection ) => connection.type === 'ai' );
		const chosen = choice ?? ( state.connection.id || '' );
		const connection = stored.find( ( entry ) => entry.id === chosen );
		const driver = drivers.find( ( entry ) => ( connection ? entry.id === connection.driver : 'new:' + entry.id === chosen ) );

		async function save( values ) {
			const id = connection ? connection.id : created.current[ driver.id ];
			const settings = {};
			driver.fields.forEach( ( field ) => {
				const value = values[ field.key ];
				// An empty key field keeps the stored key.
				if ( field.key in values && ( field.type !== 'password' || value ) ) {
					// A default is not stored: a named model would also replace the cheaper one for routine tasks.
					settings[ field.key ] = value === field.default ? '' : value;
				}
			} );
			const data = {
				enabled: true,
				settings,
				limit: {
					calls: values.limit_calls,
					amount: values.limit_amount,
					unit: connection ? connection.limit.unit : 'usd',
					currency: ( connection && connection.limit.currency ) || state.choices.currency,
				},
			};
			const saved = await wp.apiFetch( id ? { path: CONNECTIONS + '/' + id, method: 'PATCH', data } : { path: CONNECTIONS, method: 'POST', data: { ...data, driver: driver.id } } );
			created.current[ driver.id ] = saved.id;
			if ( saved.messages.length ) {
				throw new Error( saved.messages.join( ' ' ) );
			}
			await wp.apiFetch( { path: CONNECTIONS + '/' + saved.id + '/check', method: 'POST' } );
			const result = await post( '/einrichtung/ki', { id: saved.id } );
			if ( ! result.ready ) {
				/* translators: %s: reason. */
				throw new Error( sprintf( __( 'The connection is saved, but it does not work yet: %s', 'autonewshost' ), result.problem ) );
			}
			go( AREA, ...next );
		}

		return el(
			Fragment,
			null,
			el( 'p', null, __( 'An AI checks the reports and writes the texts. The service you choose receives the titles and texts of the reports. Your key is stored encrypted and never shown again.', 'autonewshost' ) ),
			state.connection.ready && el( Done, { text: __( 'The AI connection works.', 'autonewshost' ), next } ),
			state.connection.problem && el( 'p', { className: 'anh-r-note is-error' }, state.connection.problem ),
			el(
				'div',
				{ className: 'anh-r-form' },
				el( SelectControl, {
					label: __( 'Service', 'autonewshost' ),
					value: chosen,
					options: [
						{ value: '', label: __( 'Choose a service', 'autonewshost' ), disabled: true },
						...stored.map( ( entry ) => ( { value: entry.id, label: entry.label } ) ),
						...drivers
							.filter( ( entry ) => entry.can_add && ! NOT_HERE.includes( entry.id ) )
							/* translators: %s: name of a service. */
							.map( ( entry ) => ( { value: 'new:' + entry.id, label: stored.length ? sprintf( __( 'New: %s', 'autonewshost' ), entry.label ) : entry.label } ) ),
					],
					onChange: setChoice,
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			),
			driver && el( ConnectionForm, { key: chosen, driver, connection, currency: state.choices.currency, save } )
		);
	}

	function ConnectionForm( { driver, connection, currency, save } ) {
		const fields = [];
		const values = {};
		driver.fields
			.filter( ( field ) => [ 'base_url', 'api_key', 'model', 'llm_model', 'free' ].includes( field.key ) )
			.forEach( ( field ) => {
				const secret = field.type === 'password';
				const hasSecret = Boolean( secret && connection && connection.secrets[ field.key ] );
				const options = Object.entries( field.options ).map( ( [ value, label ] ) => ( { value, label } ) );
				fields.push( {
					name: field.key,
					label: field.label,
					type: options.length ? 'select' : field.type,
					options,
					help: hasSecret ? __( 'A key is stored. Leave this empty to keep it.', 'autonewshost' ) : field.help,
					required: ! hasSecret && ( field.key === 'base_url' || field.key === 'model' || ( secret && driver.paid && ! driver.fields.some( ( other ) => other.key === 'free' ) ) ),
				} );
				values[ field.key ] = secret ? '' : ( connection && connection.settings[ field.key ] ) || field.default;
			} );
		const unit = connection && connection.limit.unit !== 'usd' ? connection.limit.unit : ( connection && connection.limit.currency ) || currency;
		fields.push(
			{
				name: 'limit_calls',
				label: __( 'Most calls per day', 'autonewshost' ),
				type: 'number',
				min: 1,
				step: 1,
				help: driver.paid
					? __( 'A paid service never runs without a limit. Set the calls, the amount, or both.', 'autonewshost' )
					: __( 'Optional, this service is free of charge.', 'autonewshost' ),
			},
			/* translators: %s: currency or unit. */
			{ name: 'limit_amount', label: sprintf( __( 'Most per day in %s', 'autonewshost' ), unit ), type: 'number', min: 0, step: 'any' }
		);
		values.limit_calls = connection ? connection.limit.calls ?? '' : driver.paid ? CALLS : '';
		values.limit_amount = connection ? connection.limit.amount ?? '' : '';
		return el( Form, { fields, values, onSave: save, submit: __( 'Save and check', 'autonewshost' ) } );
	}

	/* Step 2 */
	function Sources( { newsroom, state, next } ) {
		const packages = useData( BASE + '/redaktion/quellen/pakete' );
		const [ lists, setLists ] = useState( [] );
		const [ regions, setRegions ] = useState( [] );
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
				const result = await post( '/redaktion/quellen/pakete', { newsroom_id: newsroom, lists, regions: chosen } );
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
			)
		);
	}

	/* Step 3 */
	function Presenter( { newsroom, state, next } ) {
		const staff = useData( BASE + '/redaktion/mitarbeiter?role=presenter&active=1&per_page=100&newsroom=' + newsroom );
		const [ choice, setChoice ] = useState( 0 );
		if ( staff.error ) {
			return el( Failure, { error: staff.error, retry: staff.reload } );
		}
		if ( ! staff.data ) {
			return el( Loading );
		}
		const member = staff.data.find( ( entry ) => entry.id === choice ) || staff.data[ 0 ];
		const voices = [ ...new Set( [ ...state.choices.voices, ...( member && member.voice ? [ member.voice ] : [] ) ] ) ];

		async function save( values ) {
			await ( member ? post( '/redaktion/mitarbeiter/' + member.id, values ) : post( '/redaktion/mitarbeiter', { ...values, newsroom_id: newsroom, role: 'presenter' } ) );
			go( AREA, ...next );
		}

		return el(
			Fragment,
			null,
			el( 'p', null, __( 'The presenter reads the show. Viewers are always told that this person is virtual. You can add pictures and more presenters later in the area “Newsroom”.', 'autonewshost' ) ),
			state.presenter && el( Done, { text: __( 'This newsroom has a presenter.', 'autonewshost' ), next } ),
			staff.data.length > 1 &&
				el(
					'div',
					{ className: 'anh-r-form' },
					el( SelectControl, {
						label: __( 'Presenter', 'autonewshost' ),
						value: member.id,
						options: staff.data.map( ( entry ) => ( { value: entry.id, label: entry.name } ) ),
						onChange: ( id ) => setChoice( Number( id ) ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				),
			el( Form, {
				key: member ? member.id : 0,
				fields: [
					{ name: 'name', label: __( 'Name', 'autonewshost' ), required: true, help: __( 'Do not use the name of a real person.', 'autonewshost' ) },
					{
						name: 'voice',
						label: __( 'Voice', 'autonewshost' ),
						type: 'select',
						options: [ { value: '', label: __( 'Automatic, by the language of the show', 'autonewshost' ) }, ...voices.map( ( voice ) => ( { value: voice, label: voice } ) ) ],
					},
					{ name: 'appearance', label: __( 'Appearance', 'autonewshost' ), type: 'textarea', help: __( 'Optional: a short description of hair, clothes and manner.', 'autonewshost' ) },
				],
				// The presenter a new site comes with has only a placeholder as name.
				values: { name: member && state.presenter ? member.name : '', voice: member ? member.voice : '', appearance: member ? member.appearance : '' },
				onSave: save,
				submit: __( 'Save and continue', 'autonewshost' ),
			} )
		);
	}

	/* Step 4 */
	function Show( { newsroom, state } ) {
		const [ another, setAnother ] = useState( false );
		// What a first attempt created, so that a second one changes it.
		const created = useRef( {} );
		const formats = state.choices.formats;

		async function save( { title, format, approval, time } ) {
			const data = { title, format, approval, newsroom_id: newsroom };
			const show = await post( '/sendungen' + ( created.current.show ? '/' + created.current.show : '' ), data );
			created.current.show = show.id;
			const plan = await post( '/sendungen/zeitplaene' + ( created.current.plan ? '/' + created.current.plan : '' ), { title, enabled: true, times: [ time ], shows: [ show.id ] } );
			created.current.plan = plan.id;
			go( AREA, 'folge', show.id );
		}

		return el(
			Fragment,
			null,
			el( 'p', null, __( 'A show appears every day at its time. Everything else, such as studio, channels and sections, has a working default and can be changed later in the area “Shows”.', 'autonewshost' ) ),
			state.show &&
				el( Done, {
					/* translators: %s: name of a show. */
					text: sprintf( __( 'The show “%s” exists already.', 'autonewshost' ), state.show.title ),
					next: [ 'folge', state.show.id ],
				} ),
			state.show && ! another
				? el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', onClick: () => setAnother( true ) }, __( 'Create another show', 'autonewshost' ) ) )
				: el( Form, {
						fields: [
							{ name: 'title', label: __( 'Name of the show', 'autonewshost' ), required: true },
							{
								name: 'format',
								label: __( 'Format', 'autonewshost' ),
								type: 'select',
								options: formats.map( ( format ) => ( {
									value: format.id,
									/* translators: 1: format, 2: length in minutes. */
									label: sprintf( __( '%1$s, about %2$s min', 'autonewshost' ), format.title, ( Math.round( format.seconds / 30 ) / 2 ).toLocaleString() ),
								} ) ),
							},
							{ name: 'time', label: __( 'Every day at', 'autonewshost' ), type: 'time', required: true, help: __( 'In the time zone of the website.', 'autonewshost' ) },
							{
								name: 'approval',
								label: __( 'Approval', 'autonewshost' ),
								type: 'select',
								options: [
									{ value: 'auto_rules', label: __( 'Automatic if all rules are met', 'autonewshost' ) },
									{ value: 'human_required', label: __( 'A person approves every episode', 'autonewshost' ) },
								],
							},
						],
						values: { title: '', format: formats.length ? formats[ 0 ].id : '', time: '18:00', approval: 'auto_rules' },
						onSave: save,
						submit: __( 'Create the show', 'autonewshost' ),
				  } )
		);
	}

	/* Step 5: waits for a run of the newsdesk, asks for the episode as soon as there is a story, waits for it. */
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
			closeSetup( 'sendungen', show ).then( () => setClosing( false ) );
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
					el( Button, { variant: 'primary', isBusy: closing, onClick: finish }, __( 'Finish the setup and open the show', 'autonewshost' ) ),
					episode.url && el( Button, { variant: 'secondary', href: episode.url }, __( 'View on the website', 'autonewshost' ) )
				)
			);
		}

		const open = [
			! data.connection.ready && el( 'a', { key: 'ki', href: link( AREA, 'ki' ) }, __( 'AI connection', 'autonewshost' ) ),
			! data.sources && el( 'a', { key: 'quellen', href: link( AREA, 'quellen' ) }, __( 'Sources', 'autonewshost' ) ),
		].filter( Boolean );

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
			status = __( 'The run is finished, but no story is suitable yet: a story needs a checked post in the language of the newsroom. A run checks only a few stories, so start another one.', 'autonewshost' );
		}

		return el(
			Fragment,
			null,
			open.length > 0 && el( 'p', { className: 'anh-r-note is-error' }, __( 'Still missing:', 'autonewshost' ), ...open ),
			el( 'p', { role: 'status' }, status ),
			waiting && el( Loading ),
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
		{ key: 'ki', title: __( 'AI connection', 'autonewshost' ), component: Connection, done: ( state ) => state.connection.ready },
		{ key: 'quellen', title: __( 'Sources', 'autonewshost' ), component: Sources, done: ( state ) => state.sources > 0 },
		{ key: 'moderator', title: __( 'Presenter', 'autonewshost' ), component: Presenter, done: ( state ) => state.presenter },
		{ key: 'sendung', title: __( 'First show', 'autonewshost' ), component: Show, done: ( state ) => Boolean( state.show ) },
		{ key: 'folge', title: __( 'First episode', 'autonewshost' ), component: Episode, done: ( state ) => Boolean( state.episode && ! [ 'planned', 'skipped' ].includes( state.episode.status ) ) },
	];

	function Setup( { newsroom, path } ) {
		const { data: state, error, reload } = useData( BASE + '/einrichtung?newsroom=' + newsroom );
		const later = el( Button, { variant: 'tertiary', onClick: () => closeSetup( 'heute' ).then( () => notify( __( 'You find the setup again in the list of plugins in the WordPress admin.', 'autonewshost' ), 'info' ) ) }, __( 'Not now', 'autonewshost' ) );
		const top = ( intro ) => el( Header, { title: __( 'Setup', 'autonewshost' ), intro }, later );

		if ( error || ! state ) {
			return el( Fragment, null, top(), error ? el( Failure, { error, retry: reload } ) : el( Loading ) );
		}
		let index = STEPS.findIndex( ( step ) => step.key === path[ 0 ] );
		if ( index < 0 ) {
			index = STEPS.findIndex( ( step ) => ! step.done( state ) );
			index = index < 0 ? STEPS.length - 1 : index;
		}
		// Without a show there is no episode to wait for.
		const show = Number( path[ 1 ] ) || ( state.show ? state.show.id : 0 );
		if ( STEPS[ index ].key === 'folge' && ! show ) {
			index--;
		}
		const step = STEPS[ index ];

		return el(
			Fragment,
			null,
			el( 'style', null, STYLE ),
			top( __( 'Five steps to your first episode. You can stop at any time; what you have saved stays.', 'autonewshost' ) ),
			el(
				'ol',
				{ className: 'anh-r-steps', 'aria-label': __( 'Steps', 'autonewshost' ) },
				STEPS.map( ( entry, position ) => {
					const done = entry.done( state );
					return el(
						'li',
						{ key: entry.key },
						el(
							'a',
							{ href: link( AREA, entry.key ), className: done ? 'is-done' : undefined, 'aria-current': position === index ? 'step' : undefined },
							el( 'span', { 'aria-hidden': true }, done ? '✓' : position + 1 ),
							/* translators: %s: name of a step. */
							el( 'span', { 'aria-label': done ? sprintf( __( '%s, done', 'autonewshost' ), entry.title ) : undefined }, entry.title )
						)
					);
				} )
			),
			el(
				'section',
				{ className: 'anh-r-step', 'aria-label': step.title },
				el( 'h2', null, index + 1 + '. ' + step.title ),
				el( step.component, { newsroom, state, show, next: index + 1 < STEPS.length ? [ STEPS[ index + 1 ].key ] : [] } )
			)
		);
	}

	api.register( AREA, Setup );
}( window.wp, window.anhRedaktion ) );
