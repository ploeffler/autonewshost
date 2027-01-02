/*
 * The specialist editors of a newsroom: one member per logic — sayings, weather, on this day — who
 * keeps the sources and the words of that kind of show, and every show that names it. An area of
 * the newsroom workspace (issue #639).
 *
 *   GET  /spezialredakteure?newsroom=<id>   the editors of the newsroom
 *   GET  /spezialredakteure/logiken         the logics an editor may have
 *   POST /spezialredakteure                 creates an editor, its logic set once
 *   GET  /spezialredakteure/<id>            one editor with its shows
 *   POST /spezialredakteure/<id>            renames it, switches it on or off
 *
 * The logic of an editor never changes: whoever wants another one adds another editor. Its sources
 * and its words are set on the shows that name it, once for all of them.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useState } = wp.element;
	const { Button } = wp.components;
	const { __ } = wp.i18n;

	const AREA = 'spezial';
	const REST = '/autonewshost/v1/spezialredakteure';

	/* Whether the app has the area "sendungen", where the shows are made. */
	const HAS_SHOWS = ( window.anhRedaktionSettings.areas || [] ).some( ( area ) => area.key === 'sendungen' );

	const CSS = `
.anh-sp-list { display: flex; flex-direction: column; gap: 12px; margin: 0; padding: 0; list-style: none; }
.anh-sp-row { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 14px; padding: 12px; border: 1px solid var(--field, #7d8d9d); border-radius: 12px; background: var(--surface, #fff); }
.anh-sp-row strong { flex: 0 0 auto; }
.anh-sp-row p { flex: 1 1 320px; min-width: 0; margin: 0; line-height: 1.4; overflow-wrap: anywhere; }
.anh-sp-row small { display: block; margin-top: 4px; color: var(--ink-soft, #4b5d70); font-size: 14px; }
.anh-sp-row.is-off { opacity: .7; }
.anh-sp-tag { display: inline-block; margin-right: 6px; padding: 1px 8px; border-radius: 999px; background: var(--soft, #edf1f5); color: var(--ink-soft, #4b5d70); font-size: 13px; }
.anh-sp-note { padding: 10px 12px; border-left: 4px solid var(--warn, #a86b00); background: var(--soft, #edf1f5); }
`;

	/* What a show of a type without news needs: one editor, named by the show. */
	function showsText( editor ) {
		if ( ! editor.shows.length ) {
			return __( 'No show names this editor yet.', 'autonewshost' );
		}
		return editor.shows.map( ( show ) => show.title ).join( ' · ' );
	}

	/* One editor: name, logic, state, the shows that name it and the ways to change it. */
	function Editor( { editor, partners, onChanged } ) {
		const [ name, setName ] = useState( editor.name );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const address = REST + '/' + editor.id;

		async function send( data, message ) {
			setBusy( true );
			setError( null );
			try {
				onChanged( await wp.apiFetch( { path: address, method: 'POST', data } ) );
				if ( message ) {
					api.notify( message );
				}
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		return el(
			'li',
			{ className: 'anh-sp-row' + ( editor.active ? '' : ' is-off' ) },
			el(
				'div',
				null,
				el( 'strong', null, editor.name ),
				' ',
				el( 'span', { className: 'anh-sp-tag' }, editor.logic_label ),
				editor.active ? null : el( 'span', { className: 'anh-sp-tag' }, __( 'Deactivated', 'autonewshost' ) ),
				el( 'small', null, showsText( editor ) )
			),
			el(
				'div',
				null,
				error ? el( api.Failure, { error } ) : null,
				editor.can.edit &&
					el(
						Fragment,
						null,
						el( api.Form, {
							fields: [ { name: 'name', label: __( 'Name', 'autonewshost' ), type: 'text', required: true } ],
							values: { name },
							submit: __( 'Rename', 'autonewshost' ),
							onSave: ( values ) => send( { name: values.name } ),
						} ),
						editor.logic === 'partner' &&
							el( api.Form, {
								fields: [
									{
										name: 'partner_id',
										label: __( 'Partner newsroom', 'autonewshost' ),
										type: 'select',
										options: [ { value: '', label: __( 'Please choose', 'autonewshost' ) }, ...partners.map( ( partner ) => ( { value: String( partner.id ), label: partner.name } ) ) ],
										help: __( 'Every show that names this editor tells what the newsroom took over from this partner. The partner is set here once for all of them.', 'autonewshost' ),
									},
								],
								values: { partner_id: String( editor.settings.partner_id || '' ) },
								submit: __( 'Save the partner', 'autonewshost' ),
								onSave: ( values ) => send( { settings: { partner_id: Number( values.partner_id ) || 0 } } ),
							} ),
						el(
							Button,
							{
								variant: 'secondary',
								isBusy: busy,
								'aria-disabled': busy,
								onClick: () => send(
									{ active: ! editor.active },
									editor.active ? __( 'The editor is deactivated: its shows have no material until someone switches it on again.', 'autonewshost' ) : __( 'The editor is active again.', 'autonewshost' )
								),
							},
							editor.active ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' )
						)
					)
			)
		);
	}

	/* The editors of the newsroom, and the way to add one. */
	function Editors( { newsroom } ) {
		const editors = api.useData( REST + '?newsroom=' + newsroom + '&per_page=100' );
		const logics = api.useData( REST + '/logiken' );
		const partners = api.useData( '/autonewshost/v1/partner?newsroom=' + newsroom + '&per_page=100' );

		if ( editors.loading && ! editors.data ) {
			return el( api.Loading );
		}
		if ( editors.error ) {
			return el( api.Failure, { error: editors.error, retry: editors.reload } );
		}
		const rows = editors.data || [];
		const canEdit = rows.some( ( editor ) => editor.can.edit ) || api.can( 'anh_manage_staff' );
		return el(
			Fragment,
			null,
			el( 'style', null, CSS ),
			el( 'p', null, __( 'A specialist editor keeps the sources and the words of one kind of show without news: the sayings of the day, the weather report, the events of the day. Every show of that kind names its editor, so the team sets the sources once for all shows that live from them. The logic of an editor is fixed; whoever needs another one adds another editor.', 'autonewshost' ) ),
			rows.length === 0 && el( 'p', null, __( 'This newsroom has no specialist editor yet.', 'autonewshost' ) ),
			rows.length > 0 &&
				el(
					'ul',
					{ className: 'anh-sp-list' },
					rows.map( ( editor ) =>
						el( Editor, {
							key: editor.id,
							editor,
							partners: partners.data || [],
							onChanged: editors.reload,
						} )
					)
				),
			canEdit &&
				logics.data &&
				el( Create, {
					newsroom,
					logics: logics.data,
					onCreated: editors.reload,
				} )
		);
	}

	/* A new editor: name and logic, the logic once and for good. */
	function Create( { newsroom, logics, onCreated } ) {
		if ( ! logics.length ) {
			return el( 'p', { className: 'anh-sp-note' }, __( 'No logic is available: a part that brings one has to be active.', 'autonewshost' ) );
		}
		return el(
			Fragment,
			null,
			el( 'h2', null, __( 'Add a specialist editor', 'autonewshost' ) ),
			el( api.Form, {
				fields: [
					{ name: 'name', label: __( 'Name', 'autonewshost' ), type: 'text', required: true, help: __( 'The team reads it in the list and on the shows that name this editor.', 'autonewshost' ) },
					{
						name: 'logic',
						label: __( 'Logic', 'autonewshost' ),
						type: 'select',
						required: true,
						options: [ { value: '', label: __( 'Please choose', 'autonewshost' ) }, ...logics.map( ( logic ) => ( { value: logic.id, label: logic.label } ) ) ],
						help: __( 'The logic stays for the life of the editor: it brings the material of that kind of show. It cannot be changed later.', 'autonewshost' ),
					},
				],
				values: { name: '', logic: '' },
				submit: __( 'Add', 'autonewshost' ),
				onSave: async ( values ) => {
					await wp.apiFetch( { path: REST, method: 'POST', data: { ...values, newsroom_id: newsroom } } );
					api.notify( __( 'The specialist editor is there.', 'autonewshost' ) );
					onCreated();
				},
			} )
		);
	}

	function Area( { newsroom } ) {
		return el(
			Fragment,
			null,
			el( api.Header, {
				title: __( 'Specialist editors', 'autonewshost' ),
				intro: __( 'One member per kind of show without news, with the sources and the words of that kind.', 'autonewshost' ),
			} ),
			el( Editors, { newsroom } ),
			HAS_SHOWS && el( 'p', null, el( Button, { variant: 'secondary', href: api.link( 'sendungen' ) }, __( 'To the shows', 'autonewshost' ) ) )
		);
	}

	api.register( AREA, Area );
}( window.wp, window.anhRedaktion ) );
