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
	/*
	 * The choice itself: the ticked ways in their order, then the rest. One box for every way, with the
	 * arrows to move it; the newsroom and every show use the same box, so that both look alike.
	 */
	function ChoiceBox( { ways, can, chosen, busy, onChange } ) {
		const [ refocus, setRefocus ] = useState( '' );
		const boxes = useRef( {} );
		const byId = Object.fromEntries( ways.map( ( way ) => [ way.id, way ] ) );
		// The chosen ones in their order, then everything else.
		const listed = chosen.map( ( id ) => byId[ id ] ).filter( Boolean );
		const rest = ways.filter( ( way ) => ! chosen.includes( way.id ) );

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

		const toggle = ( id ) => onChange( chosen.includes( id ) ? chosen.filter( ( entry ) => entry !== id ) : [ ...chosen, id ] );
		const move = ( id, step ) => {
			const at = chosen.indexOf( id );
			const to = at + step;
			if ( at < 0 || to < 0 || to >= chosen.length ) {
				return;
			}
			const next = [ ...chosen ];
			next[ at ] = chosen[ to ];
			next[ to ] = id;
			onChange( next );
			setRefocus( id );
		};

		return el(
			Fragment,
			null,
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
								can,
								busy,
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
								can,
								busy,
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
				: el( 'p', { className: 'anh-r-sub' }, __( 'Every way is used.', 'autonewshost' ) )
		);
	}

	/* Where the model that counts comes from, as words. */
	const FROM = {
		own: __( 'own choice', 'autonewshost' ),
		newsroom: __( 'from the newsroom', 'autonewshost' ),
		website: __( 'from the website', 'autonewshost' ),
	};

	/* A model with its price, or why it cannot be chosen here. */
	function modelText( one ) {
		return one.price
			? sprintf(
					/* translators: %1$s: name of a model, %2$s: price per minute. */
					__( '%1$s · %2$s US dollars per minute', 'autonewshost' ),
					one.label,
					one.price
			  )
			: one.label + ' · ' + __( 'price unknown', 'autonewshost' );
	}

	/* What one episode of this show would cost with the model that counts (issue #589, point 2). */
	function estimateText( estimate ) {
		return estimate.ok
			? sprintf(
					/* translators: %s: amount in US dollars. */
					__( 'Estimated cost of one episode: %s US dollars', 'autonewshost' ),
					Number( estimate.usd ).toFixed( 2 )
			  )
			: sprintf(
					/* translators: %1$s: amount in US dollars, %2$s: reason. */
					__( 'Estimated cost of one episode: %1$s US dollars, but not possible: %2$s', 'autonewshost' ),
					Number( estimate.usd ).toFixed( 2 ),
					estimate.reason
			  );
	}

	/* How long one section of the video may be with the model that counts. */
	function limitText( limit ) {
		return limit.known
			? sprintf(
					/* translators: %d: seconds. */
					__( 'Length limit per section: %d seconds', 'autonewshost' ),
					limit.seconds
			  )
			: __( 'Length limit per section: unknown', 'autonewshost' );
	}

	/*
	 * The model of one way and its picture size (issue #589). What counts is always read; the choice
	 * offers only models whose price an administrator confirmed, so that a video never starts on a
	 * price nobody knows. The model of a sandbox only starts the render and changes nothing about the
	 * look of the video, so it is folded away under "Advanced" (point 3).
	 */
	function WayModel( { way, card, note, save } ) {
		const [ model, setModel ] = useState( card.chosen.model );
		const [ size, setSize ] = useState( card.chosen.size );
		const [ busy, setBusy ] = useState( false );
		const options = card.options || [];
		const picked = options.filter( ( one ) => one.id === model )[ 0 ];
		const sizes = ( picked && picked.sizes ) || [];
		const dirty = model !== card.chosen.model || size !== card.chosen.size;
		const agent = 'agent' === card.kind;
		// OpenHands names its models, a sandbox takes a name written by hand.
		const listed = 'openhands' === way && options.length > 0;

		// The answer carries the cards of all ways, not the choice of this one; the old reading of
		// answer.chosen left the field dirty, and a second click took the saved choice back.
		const submit = async ( next ) => {
			setBusy( true );
			const answer = await save( way, next );
			setBusy( false );
			const saved = answer && answer.models ? answer.models[ way ] : null;
			if ( saved ) {
				setModel( saved.chosen.model );
				setSize( saved.chosen.size );
			}
		};

		const choose = ( value ) => {
			setModel( value );
			setSize( '' );
		};

		const field = listed
			? el(
					'p',
					{ className: 'anh-red-way-model-field' },
					el(
						'label',
						null,
						__( 'Model', 'autonewshost' ),
						el(
							'select',
							{ value: model, disabled: busy, onChange: ( event ) => choose( event.target.value ) },
							el( 'option', { value: '' }, __( 'As under "Connections"', 'autonewshost' ) ),
							options.map( ( one ) =>
								el( 'option', { key: one.id, value: one.id, disabled: ! one.ok }, one.ok ? one.label : one.label + ' · ' + one.reason )
							)
						)
					)
			  )
			: el( TextControl, {
					label: __( 'Model', 'autonewshost' ),
					value: model,
					disabled: busy,
					onChange: setModel,
					help: __( 'As the provider writes it. Empty means: as the website.', 'autonewshost' ),
			  } );

		const videoField = el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'anh-red-way-model-field' },
				el(
					'label',
					null,
					__( 'Model', 'autonewshost' ),
					el(
						'select',
						{ value: model, disabled: busy, onChange: ( event ) => choose( event.target.value ) },
						el( 'option', { value: '' }, __( 'As the website\'s', 'autonewshost' ) ),
						options.map( ( one ) =>
							el( 'option', { key: one.id, value: one.id, disabled: ! one.ok }, one.ok ? modelText( one ) : one.label + ' · ' + one.reason )
						)
					)
				)
			),
			1 < sizes.length &&
				el(
					'p',
					{ className: 'anh-red-way-model-field' },
					el(
						'label',
						null,
						__( 'Picture size', 'autonewshost' ),
						el(
							'select',
							{ value: size, disabled: busy, onChange: ( event ) => setSize( event.target.value ) },
							el( 'option', { value: '' }, __( 'The usual size of the model', 'autonewshost' ) ),
							sizes.map( ( one ) =>
								el(
									'option',
									{ key: one.id, value: one.id, disabled: ! one.ok },
									one.label + ( one.price ? ' · ' + one.price + ' USD/min' : ' · ' + __( 'price unknown', 'autonewshost' ) )
								)
							)
						)
					)
				)
		);

		const actions = el(
			'div',
			{ className: 'anh-r-actions' },
			el( Button, { variant: 'primary', isBusy: busy, disabled: ! dirty, onClick: () => submit( model ? { model, size } : null ) }, __( 'Save the model of this way', 'autonewshost' ) ),
			dirty && el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) )
		);

		return el(
			'div',
			{ className: 'anh-red-way-model' },
			el(
				'p',
				{ className: 'anh-red-way-model-now' },
				sprintf(
					/* translators: %1$s: model and picture size, %2$s: where the choice comes from. */
					__( 'Now: %1$s (%2$s)', 'autonewshost' ),
					card.applies.label,
					FROM[ card.applies.from ] || card.applies.from
				)
			),
			'video' === card.kind && card.estimate && el( 'p', { className: 'anh-r-sub' }, estimateText( card.estimate ) ),
			'video' === card.kind && card.limit && el( 'p', { className: 'anh-r-sub' }, limitText( card.limit ) ),
			card.may_edit &&
				el(
					Fragment,
					null,
					agent && 'openhands' !== way
						? el(
								'details',
								{ className: 'anh-red-more' },
								el( 'summary', null, __( 'Advanced', 'autonewshost' ) ),
								el( 'p', { className: 'anh-r-sub' }, __( 'Starts only the render and does not change the look of the video.', 'autonewshost' ) ),
								field,
								actions
						  )
						: el( Fragment, null, agent ? field : videoField, actions )
				),
			! card.may_edit && el( 'p', { className: 'anh-r-sub' }, note )
		);
	}

	/*
	 * The models of all ways of one page: each way with a model once, with the name of the way above it.
	 * A route replaces the whole choice, so a save sends every way that has one.
	 */
	function WayModels( { cards, ways, note, save } ) {
		const withModel = ( ways || [] ).filter( ( way ) => cards && cards[ way.id ] && '' !== cards[ way.id ].kind );
		if ( ! withModel.length ) {
			return null;
		}
		return el(
			Fragment,
			null,
			el( 'h3', { className: 'anh-red-way-title' }, __( 'Model and picture size', 'autonewshost' ) ),
			el(
				'p',
				{ className: 'anh-r-sub' },
				__( 'Which model a way uses and the picture size of the videos. Only models whose price an administrator confirmed are offered.', 'autonewshost' )
			),
			withModel.map( ( way ) =>
				el(
					'div',
					{ key: way.id, className: 'anh-red-way-model-block' },
					el( 'h4', { className: 'anh-red-way-model-name' }, way.label ),
					el( WayModel, { way: way.id, card: cards[ way.id ], note, save } )
				)
			)
		);
	}

	/* The whole choice of models as one map, with `way` set to `entry` or left out for null. */
	function modelMap( cards, way, entry ) {
		const map = {};
		Object.entries( cards || {} ).forEach( ( [ id, card ] ) => {
			if ( card.chosen && card.chosen.model ) {
				map[ id ] = { model: card.chosen.model, size: card.chosen.size || '' };
			}
		} );
		if ( entry && entry.model ) {
			map[ way ] = { model: entry.model, size: entry.size || '' };
		} else {
			delete map[ way ];
		}
		return map;
	}

	/*
	 * One show as an accordion: its name and what applies to it are always read, the choice opens with a
	 * click or with the keyboard, which `details` and `summary` do themselves. A link from the show
	 * opens the section it belongs to (issue #589).
	 */
	function ShowSection( { show, open, now, children } ) {
		const box = useRef( null );
		useEffect( () => {
			if ( ! open || ! box.current ) {
				return;
			}
			box.current.open = true;
			box.current.scrollIntoView( { block: 'center' } );
			const head = box.current.querySelector( 'summary' );
			if ( head ) {
				head.focus( { preventScroll: true } );
			}
		}, [ open ] );
		return el(
			'details',
			{ className: 'anh-red-show', id: 'sendung-' + show.id, ref: box },
			el(
				'summary',
				null,
				el( 'span', { className: 'anh-red-show-name' }, show.title ),
				! show.active && el( 'span', { className: 'anh-red-show-off' }, __( 'deactivated', 'autonewshost' ) ),
				el( 'span', { className: 'anh-red-show-now' }, now )
			),
			children
		);
	}

	/* The show a link points at: "#/redaktion/team/12/wege-34" opens the show 34 (issue #589). */
	function wantedShow( kind ) {
		const found = window.location.hash.match( new RegExp( '/' + kind + '-(\\d+)$' ) );
		return found ? Number( found[ 1 ] ) : 0;
	}

	/* The ways of the newsroom: the default for every show that has no choice of its own. */
	function Choices( { data, member, onSaved } ) {
		const action = useAction();
		const [ chosen, setChosen ] = useState( data.chosen );
		const [ models, setModels ] = useState( data.models || {} );

		// The models of the ways, per way one (issue #589); a route takes the whole choice.
		const saveModel = async ( way, entry ) => {
			let answer = null;
			await action.run( async () => {
				answer = await wp.apiFetch( { path: BASE + member + '/wege/modelle', method: 'POST', data: { models: modelMap( models, way, entry ) } } );
				setModels( answer.models );
				onSaved( answer );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );
			return answer;
		};
		const dirty = chosen.join( '|' ) !== data.chosen.join( '|' );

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
			el( ChoiceBox, { ways: data.ways, can: data.can, chosen, busy: action.busy, onChange: setChosen } ),
			data.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: action.busy, disabled: ! dirty, onClick: save }, __( 'Save the order', 'autonewshost' ) ),
					dirty && el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) ),
					0 < chosen.length && el( Button, { variant: 'secondary', disabled: action.busy, onClick: () => setChosen( [] ) }, __( 'Back to the website\'s choice', 'autonewshost' ) )
				),
			! data.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage staff.', 'autonewshost' ) ),
			el( WayModels, {
				cards: models,
				ways: data.ways,
				note: __( 'It can be changed by those who manage staff.', 'autonewshost' ),
				save: saveModel,
			} )
		);
	}

	/* What this show goes now, as one line at its section. */
	function waysNow( ways, show ) {
		const ids = show.chosen.length ? show.chosen : show.effective;
		if ( ! ids.length ) {
			return __( 'What "Connections" sets', 'autonewshost' );
		}
		const byId = Object.fromEntries( ways.map( ( way ) => [ way.id, way ] ) );
		const names = ids.map( ( id ) => ( byId[ id ] ? byId[ id ].label : id ) ).join( ', ' );
		const own = show.chosen.length
			? sprintf(
					/* translators: %s: ways to a video, in their order. */
					__( 'Own choice: %s', 'autonewshost' ),
					names
			  )
			: sprintf(
					/* translators: %s: ways to a video, in their order. */
					__( 'As the default: %s', 'autonewshost' ),
					names
			  );
		const notReady = ids.map( ( id ) => byId[ id ] ).filter( ( way ) => way && ! way.available );
		if ( ! notReady.length ) {
			return own;
		}
		return own + ' · ' + __( 'not ready', 'autonewshost' ) + ': ' + notReady.map( ( way ) => way.label ).join( ', ' );
	}

	/* The ways of one show: its own choice, or the default for all shows. */
	function ShowWays( { show, ways, onSaved } ) {
		const action = useAction();
		const [ chosen, setChosen ] = useState( show.chosen );
		const [ models, setModels ] = useState( show.models || {} );

		// The models of the ways, per way one (issue #589); a route takes the whole choice.
		const saveModel = async ( way, entry ) => {
			let answer = null;
			await action.run( async () => {
				answer = await wp.apiFetch( { path: '/autonewshost/v1/sendungen/' + show.id + '/modelle', method: 'POST', data: { models: modelMap( models, way, entry ) } } );
				setModels( answer.models );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );
			return answer;
		};
		const dirty = chosen.join( '|' ) !== show.chosen.join( '|' );

		// The route of the show asks for the right to manage shows; an empty list takes the choice back.
		const save = () =>
			action.run( async () => {
				const answer = await wp.apiFetch( { path: '/autonewshost/v1/sendungen/' + show.id + '/wege', method: 'POST', data: { ways: chosen } } );
				setChosen( answer.chosen );
				onSaved( show.id, answer.chosen );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );

		return el(
			Fragment,
			null,
			show.hint && el( 'p', { className: 'anh-r-note' }, show.hint ),
			action.error && el( Failure, { error: action.error } ),
			el(
				'p',
				{ className: 'anh-red-way-say' },
				0 < chosen.length
					? __( 'This show goes its own ways: the first way that can makes the video, the next one takes over.', 'autonewshost' )
					: __( 'Without a choice of its own this show goes the ways of the newsroom.', 'autonewshost' )
			),
			el( ChoiceBox, { ways, can: show.can, chosen, busy: action.busy, onChange: setChosen } ),
			show.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: action.busy, disabled: ! dirty, onClick: save }, __( 'Save the ways of this show', 'autonewshost' ) ),
					dirty && el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) ),
					0 < chosen.length && el( Button, { variant: 'secondary', disabled: action.busy, onClick: () => setChosen( [] ) }, __( 'As the default', 'autonewshost' ) )
				),
			! show.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage the shows.', 'autonewshost' ) ),
			el( WayModels, {
				cards: models,
				ways,
				note: __( 'It can be changed by those who manage the shows.', 'autonewshost' ),
				save: saveModel,
			} )
		);
	}

	/* Every show of this newsroom once, each with its own choice behind the accordion. */
	function WayShows( { data, onSaved } ) {
		const wanted = wantedShow( 'wege' );
		if ( ! data.shows.length ) {
			return el( 'p', { className: 'anh-r-empty' }, __( 'This newsroom has no shows yet.', 'autonewshost' ) );
		}
		return el(
			'div',
			{ className: 'anh-red-shows' },
			data.shows.map( ( show ) =>
				el(
					ShowSection,
					{ key: show.id, show, open: wanted === show.id, now: waysNow( data.ways, show ) },
					el( ShowWays, { show, ways: data.ways, onSaved } )
				)
			)
		);
	}

	function Ways( { member } ) {
		const loaded = api.useData( BASE + member.id + '/wege' );
		const [ changed, setChanged ] = useState( null );
		const [ saved, setSaved ] = useState( {} );
		const data = changed || loaded.data;
		// A show whose choice was just saved keeps its new line until the page is read again.
		const kept = data && { ...data, shows: data.shows.map( ( show ) => ( saved[ show.id ] ? { ...show, chosen: saved[ show.id ] } : show ) ) };
		const remember = ( id, chosen ) => setSaved( ( old ) => ( { ...old, [ id ]: chosen } ) );
		return el(
			'section',
			{ className: 'anh-red-section' },
			el( 'h2', null, __( 'How the videos are made', 'autonewshost' ) ),
			! data && loaded.error && el( Failure, { error: loaded.error, retry: loaded.reload } ),
			! data && ! loaded.error && el( Loading ),
			kept &&
				el(
					Fragment,
					null,
					kept.hint && el( 'p', { className: 'anh-r-note' }, kept.hint ),
					el( 'h3', { className: 'anh-red-way-title' }, __( 'Default for all shows', 'autonewshost' ) ),
					el( Choices, { data, member: member.id, onSaved: setChanged } ),
					el( 'h3', { className: 'anh-red-way-title' }, __( 'Per show', 'autonewshost' ) ),
					el(
						'p',
						{ className: 'anh-r-sub' },
						__( 'A show with a choice of its own goes that one; every other show goes the default above.', 'autonewshost' )
					),
					el( WayShows, { data: kept, onSaved: remember } ),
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
	/* What this show writes with now, as one line at its section. */
	function writingNow( show ) {
		const own = stored( show );
		if ( own.model ) {
			return sprintf(
				/* translators: %s: model that writes the texts. */
				__( 'Own model: %s', 'autonewshost' ),
				own.model
			);
		}
		const inherited = stored( { chosen: show.effective } );
		return inherited.model
			? sprintf(
					/* translators: %s: model that writes the texts. */
					__( 'As the default: %s', 'autonewshost' ),
					inherited.model
			  )
			: __( 'What "Connections" sets', 'autonewshost' );
	}

	/* The model of one show: its own choice, or the default for all shows. */
	function ShowWriting( { show, data, search, onSaved } ) {
		const action = useAction();
		const [ choice, setChoice ] = useState( stored( show ) );
		const dirty = [ 'connection', 'model', 'fallback_connection', 'fallback_model' ].some( ( field ) => ( choice[ field ] || '' ) !== ( stored( show )[ field ] || '' ) );
		const changeTo = ( change ) => setChoice( { ...choice, ...change } );
		// The lists of models come with the card of the newsroom, once for the whole page; whether this
		// show may be changed is its own right, not the right to manage the staff of the newsroom.
		const card = { ...data, chosen: choice, can: { ...data.can, edit: show.can.edit } };

		const save = () =>
			action.run( async () => {
				const answer = await wp.apiFetch( { path: '/autonewshost/v1/sendungen/' + show.id + '/schreiben', method: 'POST', data: choice } );
				setChoice( stored( answer ) );
				onSaved( show.id, stored( answer ) );
				notify( __( 'Saved.', 'autonewshost' ) );
			} );

		return el(
			Fragment,
			null,
			show.hint && el( 'p', { className: 'anh-r-note' }, show.hint ),
			action.error && el( Failure, { error: action.error } ),
			el(
				'p',
				{ className: 'anh-red-way-say' },
				choice.model
					? __( 'This show writes with its own model.', 'autonewshost' )
					: __( 'Without a choice of its own this show writes with the model of the newsroom.', 'autonewshost' )
			),
			el( Picker, { data: card, field: 'model', connectionField: 'connection', search, label: __( 'Model for texts', 'autonewshost' ), none: __( 'As the default', 'autonewshost' ), onChange: changeTo } ),
			el( Picker, {
				data: card,
				field: 'fallback_model',
				connectionField: 'fallback_connection',
				search,
				label: __( 'Model that stands in', 'autonewshost' ),
				none: __( 'As the default', 'autonewshost' ),
				onChange: changeTo,
			} ),
			show.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: action.busy, disabled: ! dirty, onClick: save }, __( 'Save the model of this show', 'autonewshost' ) ),
					dirty && el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) ),
					choice.model && el( Button, { variant: 'secondary', disabled: action.busy, onClick: () => setChoice( {} ) }, __( 'As the default', 'autonewshost' ) )
				),
			! show.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage the shows.', 'autonewshost' ) )
		);
	}

	/* Every show of this newsroom once, each with its own model behind the accordion. */
	function WritingShows( { data, search, onSaved } ) {
		const wanted = wantedShow( 'schreiben' );
		if ( ! data.shows.length ) {
			return el( 'p', { className: 'anh-r-empty' }, __( 'This newsroom has no shows yet.', 'autonewshost' ) );
		}
		return el(
			'div',
			{ className: 'anh-red-shows' },
			data.shows.map( ( show ) =>
				el(
					ShowSection,
					{ key: show.id, show, open: wanted === show.id, now: writingNow( show ) },
					el( ShowWriting, { show, data, search, onSaved } )
				)
			)
		);
	}

	function Writing( { member } ) {
		const [ again, setAgain ] = useState( 0 );
		const loaded = api.useData( BASE + member.id + '/schreiben' + ( again ? '?refresh=1' : '' ) );
		const [ changed, setChanged ] = useState( null );
		const [ saved, setSaved ] = useState( {} );
		const [ draft, setDraft ] = useState( null );
		const [ search, setSearch ] = useState( '' );
		const [ perShow, setPerShow ] = useState( '' );
		const action = useAction();
		const data = changed || loaded.data;
		const choice = draft || ( data ? stored( data ) : {} );
		const changeTo = ( change ) => setDraft( { ...choice, ...change } );
		// A show whose model was just saved keeps its new line until the page is read again.
		const kept = data && { ...data, shows: data.shows.map( ( show ) => ( saved[ show.id ] ? { ...show, chosen: saved[ show.id ] } : show ) ) };
		const remember = ( id, own ) => setSaved( ( old ) => ( { ...old, [ id ]: own } ) );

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
			kept &&
				el(
					Fragment,
					null,
					action.error && el( Failure, { error: action.error } ),
					kept.hint && el( 'p', { className: 'anh-r-note' }, kept.hint ),
					el( 'h3', { className: 'anh-red-way-title' }, __( 'Default for all shows', 'autonewshost' ) ),
					choice.model
						? el( 'p', null, __( 'This newsroom writes with its own choice. The fact check keeps the model of the website.', 'autonewshost' ) )
						: el( 'p', null, __( 'Without a choice of its own this newsroom writes with what "Connections" sets for the whole site.', 'autonewshost' ) ),
					el( TextControl, {
						label: __( 'Search a model', 'autonewshost' ),
						value: search,
						onChange: setSearch,
						help: __( 'Name or part of it. The list holds the models of all switched-on connections, not only of the one in use.', 'autonewshost' ),
						__nextHasNoMarginBottom: true,
					} ),
					el( Picker, { data: kept, field: 'model', connectionField: 'connection', search, label: __( 'Model for texts', 'autonewshost' ), none: __( 'No choice of its own', 'autonewshost' ), onChange: changeTo } ),
					el( Picker, {
						data: kept,
						field: 'fallback_model',
						connectionField: 'fallback_connection',
						search,
						label: __( 'Model that stands in', 'autonewshost' ),
						none: __( 'No model stands in', 'autonewshost' ),
						onChange: changeTo,
					} ),
					kept.own && el( 'p', { className: 'anh-r-sub' }, __( 'This newsroom has its own connection for writing: the first model comes from it, the model that stands in may come from another connection.', 'autonewshost' ) ),
					el(
						'p',
						{ className: 'anh-r-sub' },
						__( 'It stands in when the first model does not answer: a fault, a reached limit, no credit, a model that is gone. A text the AI refuses is asked again instead, never given to another model.', 'autonewshost' )
					),
					kept.models
						.filter( ( group ) => ! group.ok )
						.map( ( group ) => el( 'p', { key: group.id, className: 'anh-r-note' }, group.label + ': ' + group.error ) ),
					kept.can.edit &&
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
					! kept.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage staff.', 'autonewshost' ) ),
					! kept.can.all && el( 'p', { className: 'anh-r-sub' }, __( 'An administrator may choose any model of the list; the others choose what an administrator chose before.', 'autonewshost' ) ),
					el( 'p', { className: 'anh-r-sub' }, __( 'Keys, prices and limits stay with the administration under "Connections". The model of the fact check does not change.', 'autonewshost' ) ),
					el( 'h3', { className: 'anh-red-way-title' }, __( 'Per show', 'autonewshost' ) ),
					el(
						'p',
						{ className: 'anh-r-sub' },
						__( 'A show with a choice of its own writes with that one; every other show writes with the model above. The lists are loaded once for the whole page.', 'autonewshost' )
					),
					el( TextControl, {
						label: __( 'Search a model for the shows', 'autonewshost' ),
						value: perShow,
						onChange: setPerShow,
						__nextHasNoMarginBottom: true,
					} ),
					el( WritingShows, { data: kept, search: perShow, onSaved: remember } )
				)
		);
	}

	/*
	 * Voice and picture of the newsroom (issue #563, part B): whether the speech service or Piper speaks,
	 * and which image service makes the pictures or none. The server sends both blocks with their
	 * choices, where each one comes from and what the person may do; a choice that costs money is for
	 * administrators, as with the ways.
	 */
	function Block( { title, block, value, onChange, disabled } ) {
		const current = block.options.find( ( option ) => option.id === value ) || block.options[ 0 ];
		const from = {
			website: __( 'As the website', 'autonewshost' ),
			newsroom: __( 'Own choice of this newsroom', 'autonewshost' ),
			own: __( 'Own choice of this show', 'autonewshost' ),
		};
		return el(
			'div',
			{ className: 'anh-red-way-block' },
			el( 'h3', { className: 'anh-red-way-title' }, title ),
			el(
				'p',
				{ className: 'anh-r-field' },
				el(
					'label',
					null,
					title
				),
				el(
					'select',
					{
						value,
						disabled,
						onChange: ( event ) => onChange( event.target.value ),
					},
					block.options.map( ( option ) => {
						const why = option.paid && ! block.can.pay && option.id !== block.chosen ? __( ' · only an administrator', 'autonewshost' ) : '';
						return el( 'option', { key: option.id || 'website', value: option.id, disabled: ! block.can.edit || '' !== why }, option.label + why );
					} )
				)
			),
			current && current.note && el( 'p', { className: 'anh-r-sub' }, current.note ),
			el(
				'p',
				{ className: 'anh-r-sub' },
				sprintf(
					/* translators: %s: where the choice that counts comes from. */
					__( 'It counts: %s', 'autonewshost' ),
					from[ block.from ] || from.website
				)
			),
			block.hint && el( 'p', { className: 'anh-r-note' }, block.hint )
		);
	}

	/* The label of the choice that counts for a block, for the head of a show. */
	function mediaNow( block ) {
		const own = block.options.find( ( option ) => option.id === block.effective );
		return own ? own.label : '';
	}

	/* The voice and the picture service of one show, changed with the route of that show. */
	function ShowMedia( { show, onSaved } ) {
		const action = useAction();
		const [ sound, setSound ] = useState( null );
		const [ picture, setPicture ] = useState( null );
		const now = {
			sound: null === sound ? show.sound.chosen : sound,
			picture: null === picture ? show.picture.chosen : picture,
		};
		const dirty = now.sound !== show.sound.chosen || now.picture !== show.picture.chosen;
		const save = () =>
			action.run( async () => {
				await wp.apiFetch( {
					path: '/autonewshost/v1/sendungen/' + show.id + '/medien',
					method: 'POST',
					data: { sound: now.sound, picture: now.picture },
				} );
				setSound( null );
				setPicture( null );
				onSaved();
				notify( __( 'Saved.', 'autonewshost' ) );
			} );
		return el(
			Fragment,
			null,
			action.error && el( Failure, { error: action.error } ),
			el( Block, {
				title: __( 'Voice', 'autonewshost' ),
				block: show.sound,
				value: now.sound,
				disabled: ! show.sound.can.edit || action.busy,
				onChange: setSound,
			} ),
			el( Block, {
				title: __( 'Picture service', 'autonewshost' ),
				block: show.picture,
				value: now.picture,
				disabled: ! show.picture.can.edit || action.busy,
				onChange: setPicture,
			} ),
			show.can.edit &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', isBusy: action.busy, disabled: ! dirty, onClick: save }, __( 'Save this show', 'autonewshost' ) ),
					dirty && el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) )
				),
			! show.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage the shows.', 'autonewshost' ) )
		);
	}

	function Media( { member } ) {
		const loaded = api.useData( BASE + member.id + '/medien' );
		const [ sound, setSound ] = useState( null );
		const [ picture, setPicture ] = useState( null );
		const action = useAction();
		const data = loaded.data;
		const now = {
			sound: null === sound ? ( data ? data.sound.chosen : '' ) : sound,
			picture: null === picture ? ( data ? data.picture.chosen : '' ) : picture,
		};
		const dirty = data && ( now.sound !== data.sound.chosen || now.picture !== data.picture.chosen );
		const save = () =>
			action.run( async () => {
				await wp.apiFetch( {
					path: BASE + member.id + '/medien',
					method: 'POST',
					data: { sound: now.sound, picture: now.picture },
				} );
				setSound( null );
				setPicture( null );
				loaded.reload();
				notify( __( 'Saved.', 'autonewshost' ) );
			} );
		return el(
			'section',
			{ className: 'anh-red-section' },
			el( 'h2', null, __( 'Sound and picture', 'autonewshost' ) ),
			! data && loaded.error && el( Failure, { error: loaded.error, retry: loaded.reload } ),
			! data && ! loaded.error && el( Loading ),
			data &&
				el(
					Fragment,
					null,
					el(
						'p',
						{ className: 'anh-r-sub' },
						__( 'A show may deviate from this; without a choice of its own it takes what stands here, and without a choice here the website counts.', 'autonewshost' )
					),
					action.error && el( Failure, { error: action.error } ),
					el( Block, {
						title: __( 'Voice', 'autonewshost' ),
						block: data.sound,
						value: now.sound,
						disabled: ! data.sound.can.edit || action.busy,
						onChange: setSound,
					} ),
					el( Block, {
						title: __( 'Picture service', 'autonewshost' ),
						block: data.picture,
						value: now.picture,
						disabled: ! data.picture.can.edit || action.busy,
						onChange: setPicture,
					} ),
					data.can.edit &&
						el(
							'div',
							{ className: 'anh-r-actions' },
							el( Button, { variant: 'primary', isBusy: action.busy, disabled: ! dirty, onClick: save }, __( 'Save sound and picture', 'autonewshost' ) ),
							dirty && el( 'span', { className: 'anh-red-way-unsaved', role: 'status' }, __( 'Not saved yet', 'autonewshost' ) )
						),
					! data.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who manage staff.', 'autonewshost' ) ),
					el( 'p', { className: 'anh-r-sub' }, __( 'Keys, prices and limits stay with the administration under "Connections". An image service costs money, so only an administrator switches one on for a newsroom.', 'autonewshost' ) ),
					data.shows &&
						data.shows.length > 0 &&
						el(
							Fragment,
							null,
							el( 'h3', { className: 'anh-red-way-title' }, __( 'Per show', 'autonewshost' ) ),
							el( 'p', { className: 'anh-r-sub' }, __( 'A show without a choice of its own takes what stands above.', 'autonewshost' ) ),
							el(
								'div',
								{ className: 'anh-red-shows' },
								data.shows.map( ( show ) =>
									el(
										ShowSection,
										{
											key: show.id,
											show,
											open: wantedShow( 'medien' ) === show.id,
											now: [ mediaNow( show.sound ), mediaNow( show.picture ) ].filter( Boolean ).join( ' · ' ),
										},
										el( ShowMedia, { show, onSaved: loaded.reload } )
									)
								)
							)
						),
					data.shows && ! data.shows.length && el( 'p', { className: 'anh-r-empty' }, __( 'This newsroom has no shows yet.', 'autonewshost' ) )
				)
		);
	}

	api.ScriptWriting = ( { member } ) => ( 'script_editor' === member.role ? el( Writing, { key: member.id, member } ) : null );

	api.ProductionMedia = ( { member } ) => ( 'producer' === member.role ? el( Media, { key: member.id, member } ) : null );

	api.ProductionWays = ( { member } ) => ( 'producer' === member.role ? el( Ways, { key: member.id, member } ) : null );
}( window.wp ) );
