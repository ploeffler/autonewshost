/*
 * Area "Social channels" of the newsroom workspace: #/kanaele. Per channel the connection that
 * counts for the newsroom, whether it publishes there and who approves. Administrators assign
 * connections in the backend; credentials never get here.
 */
( function ( wp, api ) {
	const { createElement: el, useState } = wp.element;
	const { Button } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Header, Form, Loading, Failure } = api;
	const BASE = '/autonewshost/v1/kanaele/';

	const STACK = { display: 'flex', flexDirection: 'column', gap: '16px', paddingTop: '24px', borderTop: '1px solid var(--line)' };
	const WRAP = { overflowWrap: 'anywhere' };

	function Channel( { channel: first, newsroom, levels } ) {
		const [ channel, setChannel ] = useState( first );
		const { id, label, connection, problem, own, shared } = channel;
		const titleId = 'anh-kanal-' + id;
		/* translators: %s: the value that counts for all newsrooms. */
		const inherit = ( value ) => ( { value: '', label: sprintf( __( 'As for all newsrooms (%s)', 'autonewshost' ), value ) } );
		const on = __( 'On', 'autonewshost' );
		const off = __( 'Off', 'autonewshost' );
		return el(
			'section',
			{ style: STACK, 'aria-labelledby': titleId },
			el( 'h2', { id: titleId }, label ),
			connection &&
				el(
					'p',
					{ style: WRAP },
					el( 'strong', null, connection.name ),
					' · ' + connection.state_label + ' · ' + ( connection.own ? __( 'Only for chosen newsrooms', 'autonewshost' ) : __( 'For all newsrooms', 'autonewshost' ) )
				),
			problem && el( 'p', { className: 'anh-r-note' + ( connection ? ' is-error' : '' ), style: WRAP }, problem ),
			el( Form, {
				fields: [
					{
						name: 'enabled',
						/* translators: %s: name of a social network. */
						label: sprintf( __( 'Publish on %s', 'autonewshost' ), label ),
						type: 'select',
						options: [ inherit( shared.enabled ? on : off ), { value: 'on', label: on }, { value: 'off', label: off } ],
					},
					{
						name: 'level',
						label: __( 'Approval level', 'autonewshost' ),
						type: 'select',
						options: [ inherit( levels[ shared.level ] ), ...Object.entries( levels ).map( ( [ value, text ] ) => ( { value, label: text } ) ) ],
					},
				],
				values: { enabled: own.enabled === null ? '' : own.enabled ? 'on' : 'off', level: own.level || '' },
				onSave: async ( { enabled, level } ) =>
					setChannel(
						await wp.apiFetch( {
							path: BASE + newsroom + '/' + id,
							method: 'POST',
							data: { enabled: enabled === '' ? null : enabled === 'on', level: level || null },
						} )
					),
			} )
		);
	}

	api.register( 'kanaele', function ( { newsroom } ) {
		const { data, error, reload } = api.useData( newsroom ? BASE + newsroom : '' );
		if ( ! newsroom ) {
			return el( wp.element.Fragment, null, el( Header, { title: __( 'Social channels', 'autonewshost' ) } ), el( 'p', { className: 'anh-r-empty' }, __( 'Nothing here yet.', 'autonewshost' ) ) );
		}
		return el(
			wp.element.Fragment,
			null,
			el(
				Header,
				{
					title: __( 'Social channels', 'autonewshost' ),
					intro: __( 'Administrators choose the account of a newsroom in the backend under Connections.', 'autonewshost' ),
				},
				data && data.setup && el( Button, { variant: 'secondary', href: data.setup }, __( 'Connections', 'autonewshost' ) )
			),
			error && el( Failure, { error, retry: reload } ),
			! data && ! error && el( Loading ),
			data && data.channels.map( ( channel ) => el( Channel, { key: newsroom + channel.id, channel, newsroom, levels: data.levels } ) )
		);
	} );
}( window.wp, window.anhRedaktion ) );
