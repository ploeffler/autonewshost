/*
 * The partner newsrooms of a newsroom: who delivers, what was agreed with them, and what they
 * delivered — with the four decisions a person takes about every text. An area of the newsroom
 * workspace (issue #635).
 *
 *   GET  /partner?newsroom=<id>                 the partners of the newsroom
 *   GET  /partner/quellen?newsroom=<id>         the sources of the newsroom
 *   GET  /partner/eingang?newsroom=<id>         what the partners delivered
 *   POST /partner                               creates a partner
 *   POST /partner/<id>                          changes a partner
 *   POST /partner/<id>/quellen                  sets the sources that come from it
 *   POST /partner/eingang/<article>             decides about one text
 *
 * Nothing of a partner appears without a decision: every action leaves a draft behind, and a
 * person approves the draft like any other.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useState } = wp.element;
	const { Button } = wp.components;
	const { __ } = wp.i18n;

	const AREA = 'partner';
	const REST = '/autonewshost/v1/partner';

	const CSS = `
.anh-pa-list { display: flex; flex-direction: column; gap: 12px; margin: 0; padding: 0; list-style: none; }
.anh-pa-row { display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid var(--field, #7d8d9d); border-radius: 12px; background: var(--surface, #fff); }
.anh-pa-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 14px; }
.anh-pa-head small { color: var(--ink-soft, #4b5d70); }
.anh-pa-row.is-off { opacity: .7; }
.anh-pa-tag { display: inline-block; margin-right: 6px; padding: 1px 8px; border-radius: 999px; background: var(--soft, #edf1f5); color: var(--ink-soft, #4b5d70); font-size: 13px; }
.anh-pa-note { padding: 10px 12px; border-left: 4px solid var(--warn, #a86b00); background: var(--soft, #edf1f5); }
.anh-pa-actions { display: flex; flex-wrap: wrap; gap: 8px; }
`;

	/* The uses a partner may be released for. */
	function uses() {
		return [
			{ value: 'accept', label: __( 'Take over', 'autonewshost' ) },
			{ value: 'material', label: __( 'Use as material', 'autonewshost' ) },
			{ value: 'link', label: __( 'Only link', 'autonewshost' ) },
		];
	}

	/* The sources of a partner: which feeds deliver its texts. */
	function Sources( { partner, sources, onChanged } ) {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const mine = partner.sources.map( ( source ) => source.id );

		async function send( form ) {
			const chosen = sources.filter( ( source ) => form.elements[ 'source-' + source.id ].checked ).map( ( source ) => source.id );
			setBusy( true );
			setError( null );
			try {
				await wp.apiFetch( { path: REST + '/' + partner.id + '/quellen', method: 'POST', data: { sources: chosen } } );
				api.notify( __( 'The sources are set.', 'autonewshost' ) );
				onChanged();
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		if ( ! sources.length ) {
			return el( 'p', { className: 'anh-pa-note' }, __( 'This newsroom has no source yet: a partner comes in through a feed of the newsroom.', 'autonewshost' ) );
		}

		return el(
			'form',
			{
				onSubmit: ( event ) => {
					event.preventDefault();
					send( event.currentTarget );
				},
			},
			el( 'p', null, __( 'Which of the feeds of this newsroom deliver this partner?', 'autonewshost' ) ),
			error ? el( api.Failure, { error } ) : null,
			sources.map( ( source ) =>
				el(
					'label',
					{ key: source.id, style: { display: 'block' } },
					el( 'input', {
						type: 'checkbox',
						name: 'source-' + source.id,
						defaultChecked: mine.includes( source.id ),
					} ),
					' ',
					source.name,
					source.feed ? el( 'small', null, ' ' + source.feed ) : null
				)
			),
			el(
				'div',
				{ className: 'anh-pa-actions' },
				el( Button, { variant: 'secondary', type: 'submit', isBusy: busy, 'aria-disabled': busy }, __( 'Set the sources', 'autonewshost' ) )
			)
		);
	}

	/* One partner: what was agreed, the sources that come from it and the way to change it. */
	function Partner( { partner, sources, onChanged } ) {
		const [ open, setOpen ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );

		async function send( values ) {
			setBusy( true );
			setError( null );
			try {
				await wp.apiFetch( { path: REST + '/' + partner.id, method: 'POST', data: values } );
				api.notify( __( 'The partner is saved.', 'autonewshost' ) );
				onChanged();
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		return el(
			'li',
			{ className: 'anh-pa-row' + ( partner.active ? '' : ' is-off' ) },
			el(
				'div',
				{ className: 'anh-pa-head' },
				el( 'strong', null, partner.name ),
				' ',
				el( 'span', { className: 'anh-pa-tag' }, partner.use_label ),
				partner.active ? null : el( 'span', { className: 'anh-pa-tag' }, __( 'Switched off', 'autonewshost' ) ),
				partner.confirms ? el( 'span', { className: 'anh-pa-tag' }, __( 'Counts as its own reporting', 'autonewshost' ) ) : el( 'span', { className: 'anh-pa-tag' }, __( 'Never counts as confirmation', 'autonewshost' ) ),
				partner.images ? el( 'span', { className: 'anh-pa-tag' }, __( 'Pictures allowed', 'autonewshost' ) ) : null,
				el( 'small', null, partner.sources.length ? partner.sources.map( ( source ) => source.name ).join( ' · ' ) : __( 'No feed of this partner yet.', 'autonewshost' ) )
			),
			partner.note ? el( 'p', null, partner.note ) : null,
			partner.can.edit && el( Button, { variant: 'secondary', onClick: () => setOpen( ! open ) }, open ? __( 'Close', 'autonewshost' ) : __( 'Change', 'autonewshost' ) ),
			open &&
				el(
					Fragment,
					null,
					error ? el( api.Failure, { error } ) : null,
					el( api.Form, {
						fields: [
							{ name: 'name', label: __( 'Name', 'autonewshost' ), type: 'text', required: true },
							{ name: 'site', label: __( 'Address of the site', 'autonewshost' ), type: 'url', help: __( 'Stands at every text that comes from this partner.', 'autonewshost' ) },
							{ name: 'contact', label: __( 'Contact', 'autonewshost' ), type: 'text', help: __( 'Who answers when something is wrong with a text.', 'autonewshost' ) },
							{ name: 'use', label: __( 'What was agreed', 'autonewshost' ), type: 'select', options: uses(), help: __( 'Without an agreement a partner is only linked.', 'autonewshost' ) },
							{ name: 'agreement_until', label: __( 'Agreement runs until', 'autonewshost' ), type: 'date', help: __( 'Empty means: without an end.', 'autonewshost' ) },
							{ name: 'note', label: __( 'Note', 'autonewshost' ), type: 'textarea' },
							{ name: 'active', label: __( 'Switched on', 'autonewshost' ), type: 'checkbox' },
							{ name: 'confirms', label: __( 'This partner does its own reporting', 'autonewshost' ), type: 'checkbox', help: __( 'Only then do its texts count as a confirmation. A partner that summarises never lifts a rating.', 'autonewshost' ) },
							{ name: 'images', label: __( 'Pictures of this partner may be used', 'autonewshost' ), type: 'checkbox', help: __( 'Only with the text for the credit below, and only when the author and the licence are known.', 'autonewshost' ) },
							{ name: 'image_credit', label: __( 'Text of the credit', 'autonewshost' ), type: 'text', help: __( 'Placeholders: %author%, %license%, %partner%.', 'autonewshost' ) },
						],
						values: {
							name: partner.name,
							site: partner.site,
							contact: partner.contact,
							use: partner.use,
							agreement_until: partner.agreement_until ? new Date( partner.agreement_until * 1000 ).toISOString().slice( 0, 10 ) : '',
							note: partner.note,
							active: partner.active,
							confirms: partner.confirms,
							images: partner.images,
							image_credit: partner.image_credit,
						},
						submit: __( 'Save', 'autonewshost' ),
						onSave: send,
					} ),
					el( Sources, { partner, sources, onChanged } )
				),
			busy ? el( api.Loading ) : null
		);
	}

	/* What a decision leaves behind; a text worked in says whether the AI wrote it anew. */
	function answer( action, message, item ) {
		if ( 'work_in' !== action || 'material' !== item.rewrite ) {
			return message;
		}
		const reasons = {
			no_connection: __( 'The text is in the draft as material: the newsroom has no AI connection to write it anew.', 'autonewshost' ),
			limit: __( 'The text is in the draft as material: the AI of the newsroom reached its limit.', 'autonewshost' ),
			unavailable: __( 'The text is in the draft as material: the AI did not answer.', 'autonewshost' ),
			failed: __( 'The text is in the draft as material: the AI did not answer.', 'autonewshost' ),
			empty: __( 'The text is in the draft as material: the AI answered with nothing usable.', 'autonewshost' ),
		};
		return reasons[ item.rewrite_reason ] || __( 'The text is in the draft as material.', 'autonewshost' );
	}

	/* One text of a partner: what it is, and the four decisions. */
	function Item( { item, newsroom, onChanged } ) {
		const [ author, setAuthor ] = useState( '' );
		const [ license, setLicense ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );

		async function decide( action, message ) {
			setBusy( true );
			setError( null );
			try {
				const decided = await wp.apiFetch( {
					path: REST + '/eingang/' + item.id + '?newsroom=' + newsroom,
					method: 'POST',
					data: { action, author, license, image_url: '' },
				} );
				api.notify( answer( action, message, decided || {} ) );
				onChanged();
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		return el(
			'li',
			{ className: 'anh-pa-row' },
			el(
				'div',
				{ className: 'anh-pa-head' },
				el( 'strong', null, item.title || __( 'A text of a partner', 'autonewshost' ) ),
				' ',
				el( 'span', { className: 'anh-pa-tag' }, item.partner ),
				el( 'span', { className: 'anh-pa-tag' }, item.state_label ),
				item.rewrite === 'ai' ? el( 'span', { className: 'anh-pa-tag' }, __( 'Written anew by the AI', 'autonewshost' ) ) : null,
				item.rewrite === 'material' ? el( 'span', { className: 'anh-pa-tag' }, __( 'Material, not written anew', 'autonewshost' ) ) : null,
				el( 'small', null, item.publisher )
			),
			el( 'p', null, item.text ),
			item.url ? el( 'p', null, el( 'a', { href: item.url, target: '_blank', rel: 'nofollow noopener' }, __( 'To the original', 'autonewshost' ) ) ) : null,
			error ? el( api.Failure, { error } ) : null,
			item.can.decide &&
				item.state === 'new' &&
				el(
					Fragment,
					null,
					el(
						'div',
						{ className: 'anh-pa-actions' },
						el( 'input', { type: 'text', placeholder: __( 'Author of the picture', 'autonewshost' ), value: author, onChange: ( event ) => setAuthor( event.target.value ) } ),
						el( 'input', { type: 'text', placeholder: __( 'Licence of the picture', 'autonewshost' ), value: license, onChange: ( event ) => setLicense( event.target.value ) } )
					),
					el(
						'div',
						{ className: 'anh-pa-actions' },
						el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( 'accept', __( 'The text is taken over as a draft, named after the partner.', 'autonewshost' ) ) }, __( 'Take over', 'autonewshost' ) ),
						el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( 'work_in', __( 'The text is in the draft, written anew in the structure of the newsroom and named after the partner.', 'autonewshost' ) ) }, __( 'Work in', 'autonewshost' ) ),
						el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( 'link', __( 'The draft only links to the text.', 'autonewshost' ) ) }, __( 'Only link', 'autonewshost' ) ),
						el( Button, { variant: 'tertiary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( 'reject', __( 'The text is left.', 'autonewshost' ) ) }, __( 'Leave', 'autonewshost' ) )
					)
				)
		);
	}

	/* The partners of the newsroom and what they delivered. */
	function Partners( { newsroom } ) {
		const partners = api.useData( REST + '?newsroom=' + newsroom + '&per_page=100' );
		const sources = api.useData( REST + '/quellen?newsroom=' + newsroom + '&per_page=200' );

		if ( partners.loading && ! partners.data ) {
			return el( api.Loading );
		}
		if ( partners.error ) {
			return el( api.Failure, { error: partners.error, retry: partners.reload } );
		}
		const rows = partners.data || [];
		const canEdit = rows.some( ( partner ) => partner.can.edit ) || api.can( 'anh_manage_staff' );

		return el(
			Fragment,
			null,
			el( 'p', null, __( 'A partner is another newsroom, an association or a fact-checking service. The newsroom writes down what was agreed with it: take its texts over, use them as material, or only link to them. Until somebody writes that down, a partner is only linked.', 'autonewshost' ) ),
			rows.length === 0 && el( 'p', null, __( 'This newsroom has no partner yet.', 'autonewshost' ) ),
			rows.length > 0 &&
				el(
					'ul',
					{ className: 'anh-pa-list' },
					rows.map( ( partner ) =>
						el( Partner, {
							key: partner.id,
							partner,
							sources: sources.data || [],
							onChanged: partners.reload,
						} )
					)
				),
			canEdit &&
				el( Create, {
					newsroom,
					onCreated: partners.reload,
				} )
		);
	}

	/* A new partner: name and what was agreed. */
	function Create( { newsroom, onCreated } ) {
		return el(
			Fragment,
			null,
			el( 'h2', null, __( 'Add a partner', 'autonewshost' ) ),
			el( api.Form, {
				fields: [
					{ name: 'name', label: __( 'Name', 'autonewshost' ), type: 'text', required: true },
					{ name: 'site', label: __( 'Address of the site', 'autonewshost' ), type: 'url' },
					{ name: 'use', label: __( 'What was agreed', 'autonewshost' ), type: 'select', options: uses(), help: __( 'Without an agreement a partner is only linked.', 'autonewshost' ) },
				],
				values: { name: '', site: '', use: 'link' },
				submit: __( 'Add', 'autonewshost' ),
				onSave: async ( values ) => {
					await wp.apiFetch( { path: REST, method: 'POST', data: { ...values, newsroom_id: newsroom } } );
					api.notify( __( 'The partner is there.', 'autonewshost' ) );
					onCreated();
				},
			} )
		);
	}

	/* What the partners delivered: nothing of it appears without a decision. */
	function Inbox( { newsroom } ) {
		const items = api.useData( REST + '/eingang?newsroom=' + newsroom + '&per_page=100' );

		if ( items.loading && ! items.data ) {
			return el( api.Loading );
		}
		if ( items.error ) {
			return el( api.Failure, { error: items.error, retry: items.reload } );
		}
		const rows = items.data || [];

		return el(
			Fragment,
			null,
			el( 'h2', null, __( 'Inbox', 'autonewshost' ) ),
			el( 'p', null, __( 'Nothing of a partner appears before a person decides: taking it over, working it in or linking to it leaves a draft that is approved like any other.', 'autonewshost' ) ),
			rows.length === 0 && el( 'p', null, __( 'Nothing came in from the partners of this newsroom.', 'autonewshost' ) ),
			rows.length > 0 &&
				el(
					'ul',
					{ className: 'anh-pa-list' },
					rows.map( ( item ) =>
						el( Item, {
							key: item.id,
							item,
							newsroom,
							onChanged: items.reload,
						} )
					)
				)
		);
	}

	function Area( { newsroom } ) {
		return el(
			Fragment,
			null,
			el( 'style', null, CSS ),
			el( api.Header, {
				title: __( 'Partner newsrooms', 'autonewshost' ),
				intro: __( 'Who delivers, what was agreed with them, and what came in.', 'autonewshost' ),
			} ),
			el( Partners, { newsroom } ),
			el( Inbox, { newsroom } )
		);
	}

	api.register( AREA, Area );
}( window.wp, window.anhRedaktion ) );
