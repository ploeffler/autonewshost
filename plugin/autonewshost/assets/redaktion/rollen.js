/*
 * Ways to a video at the virtual member "Producer": sets
 * api.ProductionWays( { member } ), shown at the person of that role.
 *
 * The server says which ways exist, how each one is now and whether it costs money. Changing the
 * list is for those who manage staff; switching a way on that costs money for every video is for
 * administrators. A newsroom without a choice of its own uses what the page "Connections" sets.
 */
( function ( wp ) {
	const { createElement: el, Fragment, useState } = wp.element;
	const { Button, CheckboxControl, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const api = window.anhRedaktion;
	const { Failure, Loading, notify } = api;

	const BASE = '/autonewshost/v1/redaktion/mitarbeiter/';

	const COSTS = {
		paid: __( 'costs money for every video', 'autonewshost' ),
		free: __( 'costs nothing per video', 'autonewshost' ),
	};

	/* One action at a time: { busy, error, run( callback ) }. */
	function useAction() {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		async function run( callback ) {
			setBusy( true );
			setError( null );
			let done = true;
			try {
				await callback();
			} catch ( failure ) {
				setError( failure );
				done = false;
			}
			setBusy( false );
			return done;
		}
		return { busy, error, run };
	}

	/* State, price and what a way cannot make. */
	function State( { way } ) {
		return el(
			'p',
			{ className: 'anh-red-state' },
			el( 'strong', null, COSTS[ way.cost ] || way.cost ),
			! way.available && way.reason ? ' · ' + way.reason : null,
			! way.clips ? ' · ' + __( 'cannot make short videos or clips', 'autonewshost' ) : null
		);
	}

	/* Why a way cannot be switched on here, empty when it can. */
	function blocked( way, can ) {
		return 'paid' === way.cost && ! can.pay && ! way.chosen ? __( 'Only an administrator may switch it on.', 'autonewshost' ) : '';
	}

	function Choices( { data, member, onSaved } ) {
		const action = useAction();
		const [ chosen, setChosen ] = useState( data.chosen );
		const byId = Object.fromEntries( data.ways.map( ( way ) => [ way.id, way ] ) );
		// The chosen ones first, in their order, then everything else.
		const listed = [ ...chosen.map( ( id ) => byId[ id ] ).filter( Boolean ), ...data.ways.filter( ( way ) => ! chosen.includes( way.id ) ) ];

		const toggle = ( id ) => setChosen( chosen.includes( id ) ? chosen.filter( ( entry ) => entry !== id ) : [ ...chosen, id ] );
		const move = ( id, step ) => {
			const at = chosen.indexOf( id );
			const to = at + step;
			if ( at < 0 || to < 0 || to >= chosen.length ) {
				return;
			}
			const next = [ ...chosen ];
			next[ at ] = chosen[ to ];
			next[ to ] = id;
			setChosen( next );
		};

		const save = () =>
			action.run( async () => {
				const answer = await wp.apiFetch( { path: BASE + member + '/wege', method: 'POST', data: { ways: chosen } } );
				setChosen( answer.chosen );
				onSaved( answer );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );

		return el(
			Fragment,
			null,
			action.error && el( Failure, { error: action.error } ),
			el(
				'ul',
				{ className: 'anh-red-cards' },
				listed.map( ( way ) => {
					const refusal = blocked( way, data.can );
					return el(
						'li',
						{ key: way.id, className: 'anh-red-card' },
						el(
							'div',
							null,
							el( CheckboxControl, {
								label: way.label,
								checked: chosen.includes( way.id ),
								disabled: action.busy || ! data.can.edit || '' !== refusal,
								help: refusal,
								onChange: () => toggle( way.id ),
								__nextHasNoMarginBottom: true,
							} ),
							el( State, { way } ),
							way.note && el( 'p', { className: 'anh-r-sub' }, way.note )
						),
						chosen.includes( way.id ) &&
							el(
								'div',
								{ className: 'anh-r-actions' },
								el(
									Button,
									{ variant: 'tertiary', disabled: action.busy || 0 === chosen.indexOf( way.id ), onClick: () => move( way.id, -1 ) },
									/* translators: %s: name of a way to a video. */
									sprintf( __( 'Move %s up', 'autonewshost' ), way.label )
								),
								el(
									Button,
									{ variant: 'tertiary', disabled: action.busy || chosen.length - 1 === chosen.indexOf( way.id ), onClick: () => move( way.id, 1 ) },
									/* translators: %s: name of a way to a video. */
									sprintf( __( 'Move %s down', 'autonewshost' ), way.label )
								)
							)
					);
				} )
			),
			data.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						// Without a way no video is possible, so an empty list is not saved.
						{ variant: 'primary', isBusy: action.busy, disabled: 0 === chosen.length, onClick: save },
						__( 'Save the order', 'autonewshost' )
					),
					0 < chosen.length && el( Button, { variant: 'secondary', disabled: action.busy, onClick: () => setChosen( [] ) }, __( 'Back to the website\'s choice', 'autonewshost' ) )
				),
			! data.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage staff.', 'autonewshost' ) )
		);
	}

	function Ways( { member } ) {
		const loaded = api.useData( BASE + member.id + '/wege' );
		const [ changed, setChanged ] = useState( null );
		const data = changed || loaded.data;
		return el(
			'section',
			{ className: 'anh-red-section' },
			el( 'h2', null, __( 'How the videos are made', 'autonewshost' ) ),
			! data && loaded.error && el( Failure, { error: loaded.error, retry: loaded.reload } ),
			! data && ! loaded.error && el( Loading ),
			data &&
				el(
					Fragment,
					null,
					data.hint
						? el( 'p', { className: 'anh-r-note' }, data.hint )
						: el(
								'p',
								null,
								0 < data.chosen.length
										? __( 'This newsroom uses its own choice: the first way that can makes the video, the next one takes over.', 'autonewshost' )
										: __( 'Without a choice of its own this newsroom uses what the page "Connections" sets for the whole site.', 'autonewshost' )
						  ),
					el( Choices, { data, member: member.id, onSaved: setChanged } ),
					el(
						'p',
						{ className: 'anh-r-sub' },
						__( 'Connections, prices and limits stay with the administration under "Connections". What is not chosen is not used as a stand-in either.', 'autonewshost' )
					)
				)
		);
	}

	/*
	 * Which model writes the texts of this newsroom (issue #564). The list holds the models of all
	 * switched-on connections, grouped by connection, with their price where it is known. Only an
	 * administrator may choose a model nobody chose before, because a model can cost money; a model
	 * without a known price is only offered with a connection that limits its calls.
	 */
	const PAIR = '|';

	/* Why a model cannot be chosen here, empty when it can. */
	function refusal( group, model, can ) {
		if ( ! can.all && ! can.released.includes( group.id + PAIR + model.id ) ) {
			return __( 'only an administrator', 'autonewshost' );
		}
		if ( ! model.price && ! group.has_limit ) {
			return __( 'price unknown and no limit for calls', 'autonewshost' );
		}
		return '';
	}

	/*
	 * The groups a field offers: a newsroom with a writing connection of its own writes only with
	 * its models, the model that stands in may come from another connection (issue #564, point 7).
	 */
	function offered( data, field ) {
		const own = 'model' === field && data.own ? data.own : '';
		return data.models.filter( ( group ) => ! own || group.id === own );
	}

	/* The choice as stored, also when the server sent an empty list. */
	function stored( data ) {
		return Array.isArray( data.chosen ) ? {} : data.chosen;
	}

	/*
	 * One model of one connection. `field` is model or fallback_model, `connectionField` the
	 * connection that belongs to it; an empty value means: no choice of its own.
	 */
	function Picker( { data, field, connectionField, search, label, none, onChange } ) {
		const chosen = stored( data );
		const needle = search.trim().toLowerCase();
		const current = chosen[ field ] ? ( chosen[ connectionField ] || chosen.connection || '' ) + PAIR + chosen[ field ] : '';
		const groups = offered( data, field ).map( ( group ) => {
			const list = group.models.filter( ( model ) => ! needle || model.id.toLowerCase().includes( needle ) || model.name.toLowerCase().includes( needle ) );
			if ( ! list.length ) {
				return null;
			}
			return el(
				'optgroup',
				{ key: group.id, label: group.label },
				list.map( ( model ) => {
					const why = refusal( group, model, data.can );
					return el(
						'option',
						{ key: model.id, value: group.id + PAIR + model.id, disabled: ! data.can.edit || '' !== why },
						model.name + ( model.price ? '' : ' · ' + __( 'price unknown', 'autonewshost' ) ) + ( why ? ' · ' + why : '' )
					);
				} )
			);
		} );
		return el(
			'p',
			{ className: 'anh-r-field' },
			el( 'label', null, label ),
			el(
				'select',
				{
					value: current,
					disabled: ! data.can.edit,
					onChange: ( event ) => {
						const parts = event.target.value.split( PAIR );
						onChange( parts[ 1 ] ? { [ field ]: parts[ 1 ], [ connectionField ]: parts[ 0 ] } : { [ field ]: '', [ connectionField ]: '' } );
					},
				},
				el( 'option', { value: '' }, none ),
				groups
			)
		);
	}

	function Writing( { member } ) {
		const [ again, setAgain ] = useState( 0 );
		const loaded = api.useData( BASE + member.id + '/schreiben' + ( again ? '?refresh=1' : '' ) );
		const [ changed, setChanged ] = useState( null );
		const [ draft, setDraft ] = useState( null );
		const [ search, setSearch ] = useState( '' );
		const action = useAction();
		const data = changed || loaded.data;
		const choice = draft || ( data ? stored( data ) : {} );
		const changeTo = ( change ) => setDraft( { ...choice, ...change } );

		const save = () =>
			action.run( async () => {
				setChanged( await wp.apiFetch( { path: BASE + member.id + '/schreiben', method: 'POST', data: choice } ) );
				setDraft( null );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );

		return el(
			'section',
			{ className: 'anh-red-section' },
			el( 'h2', null, __( 'Which model writes the texts', 'autonewshost' ) ),
			! data && loaded.error && el( Failure, { error: loaded.error, retry: loaded.reload } ),
			! data && ! loaded.error && el( Loading ),
			data &&
				el(
					Fragment,
					null,
					action.error && el( Failure, { error: action.error } ),
					data.hint
						? el( 'p', { className: 'anh-r-note' }, data.hint )
						: el(
							'p',
							null,
							choice.model
								? __( 'This newsroom writes with its own choice. The fact check keeps the model of the website.', 'autonewshost' )
								: __( 'Without a choice of its own this newsroom writes with what "Connections" sets for the whole site.', 'autonewshost' )
						),
					el( TextControl, {
						label: __( 'Search a model', 'autonewshost' ),
						value: search,
						onChange: setSearch,
						help: __( 'Name or part of it. The list holds the models of all switched-on connections, not only of the one in use.', 'autonewshost' ),
						__nextHasNoMarginBottom: true,
					} ),
					el( Picker, { data, field: 'model', connectionField: 'connection', search, label: __( 'Model for texts', 'autonewshost' ), none: __( 'No choice of its own', 'autonewshost' ), onChange: changeTo } ),
					el( Picker, {
						data,
						field: 'fallback_model',
						connectionField: 'fallback_connection',
						search,
						label: __( 'Model that stands in', 'autonewshost' ),
						none: __( 'No model stands in', 'autonewshost' ),
						onChange: changeTo,
					} ),
					data.own && el( 'p', { className: 'anh-r-sub' }, __( 'This newsroom has its own connection for writing: the first model comes from it, the model that stands in may come from another connection.', 'autonewshost' ) ),
					el(
						'p',
						{ className: 'anh-r-sub' },
						__( 'It stands in when the first model does not answer: a fault, a reached limit, no credit, a model that is gone. A text the AI refuses is asked again instead, never given to another model.', 'autonewshost' )
					),
					data.models
						.filter( ( group ) => ! group.ok )
						.map( ( group ) => el( 'p', { key: group.id, className: 'anh-r-note' }, group.label + ': ' + group.error ) ),
					data.can.edit &&
						el(
							'div',
							{ className: 'anh-r-actions' },
							el( Button, { variant: 'primary', isBusy: action.busy, onClick: save }, __( 'Save the model', 'autonewshost' ) ),
							el(
								Button,
								{
									variant: 'secondary',
									disabled: action.busy,
									onClick: () => setDraft( { connection: '', model: '', fallback_connection: '', fallback_model: '' } ),
								},
								__( 'Back to the choice of the website', 'autonewshost' )
							),
							el( Button, { variant: 'tertiary', disabled: action.busy, onClick: () => setAgain( again + 1 ) }, __( 'Fetch the lists again', 'autonewshost' ) )
						),
					! data.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage staff.', 'autonewshost' ) ),
					! data.can.all && el( 'p', { className: 'anh-r-sub' }, __( 'An administrator may choose any model of the list; the others choose what an administrator chose before.', 'autonewshost' ) ),
					el( 'p', { className: 'anh-r-sub' }, __( 'Keys, prices and limits stay with the administration under "Connections". The model of the fact check does not change.', 'autonewshost' ) )
				)
		);
	}

	api.ScriptWriting = ( { member } ) => ( 'script_editor' === member.role ? el( Writing, { key: member.id, member } ) : null );

	api.WritingModelPicker = Picker;

	api.ProductionWays = ( { member } ) => ( 'producer' === member.role ? el( Ways, { key: member.id, member } ) : null );
}( window.wp ) );
