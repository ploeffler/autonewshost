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
	const { Button, CheckboxControl } = wp.components;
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

	api.ProductionWays = ( { member } ) => ( 'producer' === member.role ? el( Ways, { key: member.id, member } ) : null );
}( window.wp ) );
