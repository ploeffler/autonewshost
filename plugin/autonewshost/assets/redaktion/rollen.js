/*
 * Ways to a video at the virtual member "Producer": sets
 * api.ProductionWays( { member } ), shown at the person of that role.
 *
 * The server says which ways exist, how each one is now and whether it costs money. Changing the
 * list is for those who manage staff; switching a way on that costs money for every video is for
 * administrators. A newsroom without a choice of its own uses what the page "Connections" sets.
 */
( function ( wp ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, TextControl } = wp.components;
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

	/* What a way costs and how it stands, always as text and never by colour alone. */
	function Signs( { way } ) {
		return el(
			'ul',
			{ className: 'anh-red-way-signs' },
			el( 'li', { className: 'anh-red-way-sign' }, COSTS[ way.cost ] || way.cost ),
			! way.available && el( 'li', { className: 'anh-red-way-sign is-warning' }, __( 'not ready', 'autonewshost' ) )
		);
	}

	/* Why a way cannot be switched on here, empty when it can. */
	function blocked( way, can ) {
		return 'paid' === way.cost && ! can.pay && ! way.chosen ? __( 'Only an administrator may switch it on.', 'autonewshost' ) : '';
	}

	/*
	 * One way as a box of its own: the tick and the name in the head, the arrows at the right, then the
	 * signs and, where needed, the reason, the way that takes over and the limits. `place` stays empty
	 * for a way that is not used, so its box carries no number and no arrows.
	 */
	function Way( { way, place, can, busy, checked, first, last, standIn, onToggle, onMove, register } ) {
		const refusal = blocked( way, can );
		const up = sprintf(
			/* translators: %s: name of a way to a video. */
			__( 'Move %s up', 'autonewshost' ),
			way.label
		);
		const down = sprintf(
			/* translators: %s: name of a way to a video. */
			__( 'Move %s down', 'autonewshost' ),
			way.label
		);
		const arrow = ( step, glyph, label ) =>
			el(
				'button',
				{
					type: 'button',
					className: 'anh-red-way-arrow',
					disabled: busy || ( step < 0 ? first : last ),
					'aria-label': label,
					onClick: () => onMove( way.id, step ),
					ref: ( node ) => register( way.id, step < 0 ? 'up' : 'down', node ),
				},
				el( 'span', { 'aria-hidden': 'true' }, glyph )
			);
		const over =
			! way.available && checked
				? standIn
					? sprintf(
							/* translators: %s: name of a way to a video. */
							__( 'The next one that can takes over: %s', 'autonewshost' ),
							standIn
					  )
					: __( 'No other way of this choice can take over.', 'autonewshost' )
				: '';
		return el(
			'li',
			{ className: checked ? 'anh-red-way' : 'anh-red-way is-resting' },
			el(
				'div',
				{ className: 'anh-red-way-head' },
				el(
					'label',
					{ className: 'anh-red-way-choice' },
					el( 'input', {
						type: 'checkbox',
						checked,
						disabled: busy || ! can.edit || '' !== refusal,
						onChange: () => onToggle( way.id ),
						ref: ( node ) => register( way.id, 'check', node ),
					} ),
					el( 'span', { className: 'anh-red-way-name' }, place && el( 'span', { className: 'anh-red-way-place' }, place ), way.label )
				),
				checked &&
					can.edit &&
					el( 'span', { className: 'anh-red-way-arrows' }, arrow( -1, '↑', up ), arrow( 1, '↓', down ) )
			),
			el( Signs, { way } ),
			! way.available && way.reason && el( 'p', { className: 'anh-red-way-line' }, way.reason ),
			over && el( 'p', { className: 'anh-red-way-line is-stand-in' }, over ),
			! way.clips && el( 'p', { className: 'anh-red-way-line' }, __( 'This way can make no short videos or clips.', 'autonewshost' ) ),
			way.note && el( 'p', { className: 'anh-red-way-line' }, way.note ),
			refusal && el( 'p', { className: 'anh-red-way-line' }, refusal )
		);
	}

	/*
	 * The way that takes over when the way at `at` cannot make the video: the next chosen one that can.
	 * Empty when this one works or when nothing below it can take over.
	 */
	function standIn( listed, at ) {
		const way = listed[ at ];
		if ( ! way || way.available ) {
			return '';
		}
		const next = listed.slice( at + 1 ).find( ( other ) => other.available );
		return next ? next.label : '';
	}

	function Choices( { data, member, onSaved } ) {
		const action = useAction();
		const [ chosen, setChosen ] = useState( data.chosen );
		const [ refocus, setRefocus ] = useState( '' );
		const boxes = useRef( {} );
		const byId = Object.fromEntries( data.ways.map( ( way ) => [ way.id, way ] ) );
		// The chosen ones in their order, then everything else.
		const listed = chosen.map( ( id ) => byId[ id ] ).filter( Boolean );
		const rest = data.ways.filter( ( way ) => ! chosen.includes( way.id ) );
		const dirty = chosen.join( '|' ) !== data.chosen.join( '|' );

		// React calls a ref with `null` when its element goes away, so a stale node never catches the focus.
		const register = ( id, part, node ) => {
			const parts = boxes.current[ id ] || {};
			if ( node ) {
				parts[ part ] = node;
			} else {
				delete parts[ part ];
			}
			boxes.current[ id ] = parts;
		};

		// After a move the focus stays with the same way: on its first arrow that still works, else on its tick.
		useEffect( () => {
			if ( '' === refocus ) {
				return;
			}
			const box = boxes.current[ refocus ] || {};
			const leaf = [ box.up, box.down ].find( ( node ) => node && ! node.disabled );
			const target = leaf || box.check;
			if ( target ) {
				target.focus();
			}
			setRefocus( '' );
		}, [ refocus ] );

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
			setRefocus( id );
		};

		// An empty list removes the own choice, so the page "Connections" counts again (issue #588).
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
				'p',
				{ className: 'anh-red-way-say' },
				0 < chosen.length
					? __( 'This newsroom uses its own choice: the first way that can makes the video, the next one takes over.', 'autonewshost' )
					: __( 'Without a choice of its own this newsroom uses what the page "Connections" sets for the whole site.', 'autonewshost' )
			),
			el( 'h3', { className: 'anh-red-way-title' }, __( 'Used, in this order', 'autonewshost' ) ),
			listed.length
				? el(
					'ol',
					{ className: 'anh-red-way-list' },
					listed.map( ( way, at ) =>
						el( Way, {
							key: way.id,
							way,
							place:
								0 === at
									? sprintf(
										/* translators: %d: place of the way in the order. */
										__( '%d. First', 'autonewshost' ),
										at + 1
									  )
									: sprintf(
										/* translators: %d: place of the way in the order. */
										__( '%d. Stands in', 'autonewshost' ),
										at + 1
									  ),
							can: data.can,
							busy: action.busy,
							checked: true,
							first: 0 === at,
							last: listed.length - 1 === at,
							standIn: standIn( listed, at ),
							onToggle: toggle,
							onMove: move,
							register,
						} )
					)
				  )
				: el( 'p', { className: 'anh-r-sub' }, __( 'No way is chosen: the ways of the page "Connections" count.', 'autonewshost' ) ),
			el( 'h3', { className: 'anh-red-way-title' }, __( 'Not used', 'autonewshost' ) ),
			rest.length
				? el(
					'ul',
					{ className: 'anh-red-way-list' },
					rest.map( ( way ) =>
						el( Way, {
							key: way.id,
							way,
							place: '',
							can: data.can,
							busy: action.busy,
							checked: false,
							first: false,
							last: false,
							standIn: '',
							onToggle: toggle,
							onMove: move,
							register,
						} )
					)
				  )
				: el( 'p', { className: 'anh-r-sub' }, __( 'Every way is used.', 'autonewshost' ) ),
			data.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: action.busy, disabled: ! dirty, onClick: save }, __( 'Save the order', 'autonewshost' ) ),
					dirty &&
						el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) ),
					0 < chosen.length &&
						el( Button, { variant: 'secondary', disabled: action.busy, onClick: () => setChosen( [] ) }, __( 'Back to the website\'s choice', 'autonewshost' ) )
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
					data.hint && el( 'p', { className: 'anh-r-note' }, data.hint ),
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
