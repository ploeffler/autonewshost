/*
 * Invitations to a newsroom: sets api.Invitations( { newsroom, room } ), shown under "People".
 *
 * The server decides who may invite and for which roles (Einladung\Invitations). Without the right
 * nothing is shown here, "People" already gives the reason. The link to copy comes once, with the
 * answer to sending, and is only kept while this page is open.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Failure, Form, Loading, notify, useData } = api;
	const LANGUAGE = document.documentElement.lang || 'en';

	const day = ( time ) => new Date( time * 1000 ).toLocaleDateString( LANGUAGE, { dateStyle: 'medium' } );

	function language( code ) {
		try {
			return new Intl.DisplayNames( [ LANGUAGE ], { type: 'language' } ).of( code );
		} catch ( error ) {
			return code;
		}
	}

	/* What came of sending: the link, or why nothing arrived. */
	function Sent( { answer, onClose } ) {
		const { invitation, link, mailed, message } = answer;
		const box = useRef( null );
		const field = useRef( null );
		useEffect( () => box.current.focus(), [ link ] );
		async function copy() {
			try {
				await window.navigator.clipboard.writeText( link );
				notify( __( 'Copied.', 'autonewshost' ) );
			} catch ( error ) {
				// Without access to the clipboard the link is selected, ready for the keyboard.
				field.current.focus();
				field.current.select();
			}
		}
		return el(
			'div',
			{ ref: box, tabIndex: -1, className: 'anh-red-more', role: 'group', 'aria-label': __( 'Link to copy', 'autonewshost' ) },
			el(
				'div',
				{ className: 'anh-r-form', style: { paddingTop: '16px' } },
				el( 'p', { className: 'anh-r-note' + ( mailed ? '' : ' is-error' ), style: { overflowWrap: 'anywhere' } }, invitation.email + ': ' + message ),
				! mailed && el( 'p', null, __( 'Ask an administrator to check whether the website can send e-mails, then use “Send again”. The link below does not replace the e-mail: its code comes by e-mail, too.', 'autonewshost' ) ),
				el( TextControl, {
					ref: field,
					label: __( 'Link to copy', 'autonewshost' ),
					help: __( 'You see this link only now. Pass it on yourself if you like, for example by messenger. To open the invitation with it, the person also needs a code that we send to the invited address.', 'autonewshost' ),
					value: link,
					readOnly: true,
					onChange: () => {},
					onFocus: ( event ) => event.target.select(),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'primary', onClick: copy }, __( 'Copy link', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', onClick: onClose }, __( 'Close', 'autonewshost' ) )
				)
			)
		);
	}

	function State( { invitation } ) {
		let kind = 'ok';
		/* translators: %s: date. */
		let text = sprintf( __( 'Open until %s', 'autonewshost' ), day( invitation.expires ) );
		if ( invitation.expired ) {
			kind = 'warning';
			/* translators: %s: date. */
			text = sprintf( __( 'Expired on %s', 'autonewshost' ), day( invitation.expires ) );
		} else if ( ! invitation.mailed ) {
			kind = 'error';
			text = __( 'E-mail not sent', 'autonewshost' );
		}
		return el( 'span', { className: 'anh-red-badge is-' + kind }, text );
	}

	function Invitation( { invitation, address, onSent, onWithdrawn } ) {
		const [ busy, setBusy ] = useState( false );
		const [ asking, setAsking ] = useState( false );
		const [ error, setError ] = useState( null );
		const { id, email, role_name: role, inviter, sent, expired, mailed } = invitation;

		async function run( method, path, callback ) {
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				const answer = await wp.apiFetch( { path: address + '/' + id + path, method } );
				setBusy( false );
				setAsking( false );
				callback( answer );
			} catch ( failure ) {
				setBusy( false );
				setError( failure );
			}
		}

		/* translators: 1: name of a person, 2: date. */
		const origin = inviter ? sprintf( __( 'Invited by %1$s on %2$s', 'autonewshost' ), inviter, day( sent ) ) : day( sent );
		return el(
			'li',
			{ className: 'anh-red-more' },
			el(
				'div',
				{ style: { paddingTop: '16px', overflowWrap: 'anywhere' } },
				el( 'div', null, el( 'strong', null, email ), ' – ' + role + ' ', el( State, { invitation } ) ),
				el( 'p', { className: 'anh-r-sub' }, origin ),
				! mailed && ! expired && el( 'p', null, __( 'The last e-mail could not be sent, so the person knows nothing yet. Ask an administrator to check whether the website can send e-mails, then send it again.', 'autonewshost' ) ),
				error && el( Failure, { error } ),
				invitation.can_change && ! asking &&
					el(
						Fragment,
						null,
						el(
							'div',
							{ className: 'anh-r-actions' },
							/* translators: %s: e-mail address. */
							el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, 'aria-label': sprintf( __( 'Send again: %s', 'autonewshost' ), email ), onClick: () => run( 'POST', '/senden', onSent ) }, __( 'Send again', 'autonewshost' ) ),
							/* translators: %s: e-mail address. */
							el( Button, { variant: 'secondary', isDestructive: true, 'aria-label': sprintf( __( 'Withdraw: %s', 'autonewshost' ), email ), onClick: () => setAsking( true ) }, __( 'Withdraw', 'autonewshost' ) )
						),
						el( 'p', { className: 'anh-r-sub' }, __( '“Send again” makes new links. The old ones stop working.', 'autonewshost' ) )
					),
				asking &&
					el(
						'div',
						{ className: 'anh-red-confirm', role: 'group', 'aria-label': __( 'Withdraw', 'autonewshost' ) },
						/* translators: %s: e-mail address. */
						el( 'p', null, sprintf( __( 'Withdraw the invitation to %s? Its links stop working at once.', 'autonewshost' ), email ) ),
						el(
							'div',
							{ className: 'anh-r-actions' },
							el( Button, { variant: 'primary', isDestructive: true, isBusy: busy, 'aria-disabled': busy, autoFocus: true, onClick: () => run( 'DELETE', '', onWithdrawn ) }, __( 'Withdraw', 'autonewshost' ) ),
							el( Button, { variant: 'secondary', onClick: () => setAsking( false ) }, __( 'Cancel', 'autonewshost' ) )
						)
					)
			)
		);
	}

	function Invite( { choices, address, onSent } ) {
		const { roles, languages, message_length: length, days } = choices;
		return el( Form, {
			fields: [
				{ name: 'email', label: __( 'E-mail address', 'autonewshost' ), type: 'email', required: true },
				{
					name: 'role',
					label: __( 'Role in this newsroom', 'autonewshost' ),
					type: 'select',
					required: true,
					options: [ { value: '', label: __( 'Please choose', 'autonewshost' ) }, ...roles.map( ( { key, name } ) => ( { value: key, label: name } ) ) ],
				},
				{
					name: 'message',
					label: __( 'Personal message (optional)', 'autonewshost' ),
					type: 'textarea',
					/* translators: %d: number of characters. */
					help: sprintf( __( 'Is part of the e-mail. At most %d characters.', 'autonewshost' ), length ),
				},
				{
					name: 'language',
					label: __( 'Language of the e-mail', 'autonewshost' ),
					type: 'select',
					options: languages.map( ( code ) => ( { value: code, label: language( code ) } ) ),
					/* translators: %d: number of days. */
					help: sprintf( __( 'Texts without a translation appear in English. The invitation is valid for %d days.', 'autonewshost' ), days ),
				},
			],
			values: { email: '', role: '', message: '', language: languages[ 0 ] },
			submit: __( 'Send invitation', 'autonewshost' ),
			onSave: async ( values ) => onSent( await wp.apiFetch( { path: address, method: 'POST', data: { ...values, email: values.email.trim() } } ) ),
		} );
	}

	function Invitations( { newsroom } ) {
		const address = '/autonewshost/v1/redaktion/' + newsroom + '/einladungen';
		const { data, error, reload } = useData( address );
		const [ answer, setAnswer ] = useState( null );
		const [ round, setRound ] = useState( 0 );
		const heading = useRef( null );
		if ( error ) {
			return error.data && error.data.status === 403 ? null : el( Failure, { error, retry: reload } );
		}
		if ( ! data ) {
			return el( Loading );
		}
		const { invitations, roles } = data;
		if ( ! roles.length && ! invitations.length ) {
			return null;
		}
		const sent = ( next ) => {
			setAnswer( next );
			reload();
		};
		return el(
			Fragment,
			null,
			roles.length > 0 &&
				el(
					Fragment,
					null,
					el( 'h3', null, __( 'Invite a person', 'autonewshost' ) ),
					el( 'p', { className: 'anh-r-sub' }, __( 'For people without an account here, too. They get an e-mail with a link and accept with the role you choose.', 'autonewshost' ) ),
					el( Invite, {
						key: round,
						choices: data,
						address,
						onSent: ( next ) => {
							sent( next );
							setRound( round + 1 );
						},
					} )
				),
			answer && el( Sent, { answer, onClose: () => {
				setAnswer( null );
				heading.current.focus();
			} } ),
			el( 'h3', { ref: heading, tabIndex: -1 }, __( 'Open invitations', 'autonewshost' ) ),
			invitations.length
				? el(
						'ul',
						{ className: 'anh-red-people' },
						invitations.map( ( invitation ) =>
							el( Invitation, {
								key: invitation.id,
								invitation,
								address,
								onSent: sent,
								onWithdrawn: () => {
									if ( answer && answer.invitation.id === invitation.id ) {
										setAnswer( null );
									}
									notify( __( 'The invitation is withdrawn.', 'autonewshost' ) );
									heading.current.focus();
									reload();
								},
							} )
						)
				  )
				: el( 'p', { className: 'anh-r-empty' }, __( 'No open invitations.', 'autonewshost' ) )
		);
	}

	api.Invitations = Invitations;
}( window.wp, window.anhRedaktion ) );
