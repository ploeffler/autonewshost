/*
 * Page behind the link of an invitation (src/Einladung/Page.php): shows what it is about and leads
 * to the acceptance. The server decides everything; this only picks the next step.
 *
 * The secret of the link comes from the address and leaves it at once. It stays in this tab
 * (sessionStorage), so that reloading, logging in and logging out lead back here, until the
 * invitation is accepted or has ended.
 */
( function ( settings, i18n ) {
	const { __, sprintf } = i18n;
	const KEPT = 'anhEinladung';
	const root = document.getElementById( 'anh-annahme' );
	const login = document.getElementById( 'anh-annahme-login' );
	let link = { secret: '', code: '' };
	let fields = 0;

	/* Without storage the page still works, except for the way over the login. */
	function keep() {
		try {
			window.sessionStorage.setItem( KEPT, JSON.stringify( link ) );
		} catch ( error ) {}
	}

	function forget() {
		try {
			window.sessionStorage.removeItem( KEPT );
		} catch ( error ) {}
	}

	function kept() {
		try {
			return JSON.parse( window.sessionStorage.getItem( KEPT ) ) || link;
		} catch ( error ) {
			return link;
		}
	}

	function el( tag, props = {}, ...children ) {
		const node = document.createElement( tag );
		Object.entries( props ).forEach( ( [ name, value ] ) => {
			if ( name.startsWith( 'on' ) ) {
				node.addEventListener( name.slice( 2 ), value );
			} else if ( value !== undefined && value !== false ) {
				node.setAttribute( name, value === true ? '' : value );
			}
		} );
		node.append( ...children.flat().filter( Boolean ) );
		return node;
	}

	async function ask( route, data = {} ) {
		const headers = { 'Content-Type': 'application/json' };
		if ( settings.nonce ) {
			headers[ 'X-WP-Nonce' ] = settings.nonce;
		}
		let response;
		let answer;
		try {
			response = await window.fetch( settings.rest + route, {
				method: 'POST',
				headers,
				credentials: 'same-origin',
				cache: 'no-store',
				body: JSON.stringify( { ...link, language: settings.language, ...data } ),
			} );
			answer = await response.json();
		} catch ( error ) {
			answer = null;
		}
		if ( ! answer || typeof answer !== 'object' ) {
			throw { code: 'no_answer', message: __( 'The website does not answer. Check your connection and try again.', 'autonewshost' ) };
		}
		if ( ! response.ok ) {
			throw answer;
		}
		return answer;
	}

	/* Shows a step. Its heading gets the focus, so that screen readers go on there. */
	function show( title, ...children ) {
		const heading = el( 'h2', { tabindex: -1 }, title );
		root.replaceChildren( el( 'section', {}, heading, ...children ) );
		heading.focus();
	}

	function problem( text ) {
		return el( 'p', { class: 'anh-r-note is-error', role: 'alert' }, text );
	}

	function facts( info ) {
		const until = new Date( info.expires * 1000 ).toLocaleString( settings.language, { dateStyle: 'long', timeStyle: 'short' } );
		return el(
			'dl',
			{},
			[
				[ __( 'Website', 'autonewshost' ), info.site ],
				[ __( 'Newsroom', 'autonewshost' ), info.newsroom ],
				[ __( 'Your role', 'autonewshost' ), info.role_name ],
				[ __( 'Invited by', 'autonewshost' ), info.inviter ],
				[ __( 'Message', 'autonewshost' ), info.message ],
				[ __( 'For the address', 'autonewshost' ), info.address ],
				[ __( 'Valid until', 'autonewshost' ), until ],
			]
				.filter( ( [ , value ] ) => value )
				.map( ( [ name, value ] ) => el( 'div', {}, el( 'dt', {}, name ), el( 'dd', {}, value ) ) )
		);
	}

	function button( text, onclick, second = false ) {
		return el( 'button', { type: onclick ? 'button' : 'submit', class: 'anh-a-button' + ( second ? ' is-second' : '' ), onclick: onclick || ( () => {} ) }, text );
	}

	function field( name, label, help, props ) {
		const id = 'anh-a-' + ++fields;
		const wrong = el( 'span', { id: id + '-wrong', class: 'anh-a-wrong' } );
		const input = el( 'input', { id, name, required: true, 'aria-describedby': id + '-help ' + id + '-wrong', ...props } );
		return {
			input,
			node: el( 'p', {}, el( 'label', { for: id }, label ), input, el( 'span', { id: id + '-help', class: 'anh-a-help' }, help ), wrong ),
			mark( text ) {
				wrong.textContent = text || '';
				input.removeAttribute( 'aria-invalid' );
				if ( text ) {
					input.setAttribute( 'aria-invalid', 'true' );
				}
			},
		};
	}

	/* A form of field()s. onSend( values ) may throw an answer of the server, which is shown at its fields. */
	function form( list, submit, onSend ) {
		const top = el( 'div', { role: 'alert' } );
		const send = button( submit );
		return el(
			'form',
			{
				novalidate: true,
				onsubmit: ( event ) => {
					event.preventDefault();
					busy( send, async () => {
						top.replaceChildren();
						const empty = list.filter( ( one ) => ! one.input.value.trim() );
						list.forEach( ( one ) => one.mark( empty.includes( one ) ? __( 'Fill in this field.', 'autonewshost' ) : '' ) );
						if ( empty.length ) {
							empty[ 0 ].input.focus();
							return;
						}
						try {
							await onSend( Object.fromEntries( list.map( ( one ) => [ one.input.name, one.input.value ] ) ) );
						} catch ( error ) {
							if ( route( error ) ) {
								return;
							}
							const at = error.code === 'anh_invitation_code' ? { code: error.message } : ( error.data && error.data.params ) || {};
							const wrong = list.filter( ( one ) => at[ one.input.name ] );
							wrong.forEach( ( one ) => one.mark( at[ one.input.name ] ) );
							if ( wrong.length ) {
								wrong[ 0 ].input.focus();
							} else {
								top.replaceChildren( problem( error.message ) );
							}
						}
					} );
				},
			},
			top,
			list.map( ( one ) => one.node ),
			send
		);
	}

	/* One request at a time per button. */
	async function busy( node, callback ) {
		if ( node.getAttribute( 'aria-disabled' ) ) {
			return;
		}
		node.setAttribute( 'aria-disabled', 'true' );
		await callback();
		node.removeAttribute( 'aria-disabled' );
	}

	/* A button that asks the server; a problem is shown above it. */
	function action( text, callback, second ) {
		const top = el( 'div', { role: 'alert' } );
		const node = button(
			text,
			() =>
				busy( node, async () => {
					top.replaceChildren();
					try {
						await callback();
					} catch ( error ) {
						if ( ! route( error ) ) {
							top.replaceChildren( problem( error.message ) );
						}
					}
				} ),
			second
		);
		return [ top, node ];
	}

	/* Errors that lead to another step. Returns false for those that belong to the current one. */
	function route( error ) {
		switch ( error.code ) {
			case 'anh_invitation_unknown':
			case 'anh_invitation_over':
				ended( error );
				return true;
			case 'anh_invitation_login':
			case 'anh_invitation_account':
				start();
				return true;
			case 'anh_invitation_code':
				if ( ! link.code ) {
					return false;
				}
				// A code that was right before is not valid any more.
				link.code = '';
				keep();
				start( error.message );
				return true;
			case 'rest_cookie_invalid_nonce':
				show(
					__( 'This page is too old', 'autonewshost' ),
					el( 'p', {}, __( 'You have logged in or out in the meantime, or the page was open for a long time. Load it again to go on.', 'autonewshost' ) ),
					button( __( 'Load the page again', 'autonewshost' ), () => window.location.reload() )
				);
				return true;
		}
		return false;
	}

	/* Steps */

	function ended( error ) {
		forget();
		show(
			__( 'This link cannot be used', 'autonewshost' ),
			problem( error.message ),
			error.data && error.data.state === 'accepted' && el( 'a', { class: 'anh-a-button', href: settings.workspace }, __( 'Go to the newsroom', 'autonewshost' ) )
		);
	}

	function noLink() {
		show( __( 'The link is missing', 'autonewshost' ), el( 'p', {}, __( 'Open the link from your invitation again. This page keeps it only until you close the tab.', 'autonewshost' ) ) );
	}

	/* The copied link: the address has to be proven by a code. */
	function proveAddress( info, note ) {
		const code = field( 'code', __( 'Code', 'autonewshost' ), __( 'Six digits from the e-mail.', 'autonewshost' ), { type: 'text', inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: 12 } );
		const status = el( 'p', { role: 'status', hidden: true } );
		const enter = form( [ code ], __( 'Check the code', 'autonewshost' ), async ( values ) => {
			const proven = await ask( 'ansehen', values );
			link.code = values.code;
			keep();
			next( proven );
		} );
		enter.hidden = true;
		const [ top, send ] = action(
			__( 'Send me a code', 'autonewshost' ),
			async () => {
				const sent = await ask( 'code' );
				/* translators: 1: shortened e-mail address, 2: number of minutes. */
				status.textContent = sprintf( __( 'A code is on its way to %1$s. It is valid for %2$d minutes. Look in the spam folder, too.', 'autonewshost' ), sent.address, sent.minutes );
				status.hidden = false;
				enter.hidden = false;
				send.textContent = __( 'Send a new code', 'autonewshost' );
				send.classList.add( 'is-second' );
				code.input.value = '';
				code.mark( '' );
				code.input.focus();
			}
		);
		show(
			__( 'Confirm your e-mail address', 'autonewshost' ),
			note && problem( note ),
			facts( info ),
			el( 'p', {}, __( 'This link was passed on to you. To make sure that the invitation is for you, we send a code to the invited address.', 'autonewshost' ) ),
			status,
			enter,
			top,
			send
		);
	}

	function newAccount( info ) {
		const name = field( 'login', __( 'User name', 'autonewshost' ), __( 'Letters without accents, digits, spaces and . - _ @. It cannot be changed later.', 'autonewshost' ), {
			type: 'text',
			autocomplete: 'username',
			autocapitalize: 'none',
			spellcheck: 'false',
			maxlength: 60,
		} );
		const password = field(
			'password',
			__( 'Password', 'autonewshost' ),
			/* translators: %d: number of characters. */
			sprintf( __( 'At least %d characters. A sentence or a password from your password manager is best.', 'autonewshost' ), settings.password ),
			{ type: 'password', autocomplete: 'new-password' }
		);
		const visible = el( 'input', { type: 'checkbox', onchange: () => password.input.setAttribute( 'type', visible.checked ? 'text' : 'password' ) } );
		password.node.append( el( 'span', { class: 'login-remember' }, el( 'label', {}, visible, __( 'Show the password', 'autonewshost' ) ) ) );
		show(
			__( 'Create your account', 'autonewshost' ),
			facts( info ),
			el( 'p', {}, __( 'There is no account for this address yet. Choose a user name and a password: this creates your account and accepts the invitation.', 'autonewshost' ) ),
			form( [ name, password ], __( 'Create account and accept', 'autonewshost' ), async ( values ) => done( await ask( 'annehmen', values ) ) )
		);
	}

	function logIn( info ) {
		show( __( 'Log in to accept', 'autonewshost' ), facts( info ), el( 'p', {}, __( 'There is an account for this address. Log in with it; after that you come back here and accept the invitation.', 'autonewshost' ) ) );
		if ( ! login ) {
			return;
		}
		const name = login.querySelector( 'input[name="log"]' );
		if ( name && ! name.value ) {
			name.value = info.address;
		}
		login.hidden = false;
		root.append( login );
	}

	function otherAccount( info ) {
		show(
			__( 'You are logged in with another account', 'autonewshost' ),
			facts( info ),
			/* translators: %s: name of a person. */
			el( 'p', {}, sprintf( __( 'You are logged in as %s, but the invitation is for another address. Log out; after that you come back here.', 'autonewshost' ), settings.user ) ),
			el( 'a', { class: 'anh-a-button', href: settings.logout }, __( 'Log out', 'autonewshost' ) )
		);
	}

	function accept( info ) {
		show(
			__( 'Accept the invitation', 'autonewshost' ),
			facts( info ),
			/* translators: %s: name of a person. */
			el( 'p', {}, sprintf( __( 'You are logged in as %s. Your other roles stay as they are.', 'autonewshost' ), settings.user ) ),
			...action( __( 'Accept invitation', 'autonewshost' ), async () => done( await ask( 'annehmen' ) ) )
		);
	}

	function done( answer ) {
		forget();
		show(
			__( 'Welcome to the newsroom', 'autonewshost' ),
			/* translators: %s: name of a newsroom. */
			el( 'p', { class: 'anh-r-note' }, sprintf( __( 'You now belong to the newsroom “%s”.', 'autonewshost' ), answer.newsroom ) ),
			/* translators: %s: user name. */
			answer.created && el( 'p', {}, sprintf( __( 'Your account is ready. Log in now with the user name “%s” and your password.', 'autonewshost' ), answer.login ) ),
			el( 'a', { class: 'anh-a-button', href: answer.link }, answer.created ? __( 'Go to the login', 'autonewshost' ) : __( 'Go to the newsroom', 'autonewshost' ) )
		);
	}

	function next( info, note ) {
		if ( ! info.proven ) {
			proveAddress( info, note );
		} else if ( info.signed_in ) {
			accept( info );
		} else if ( settings.nonce ) {
			otherAccount( info );
		} else if ( info.account ) {
			logIn( info );
		} else {
			newAccount( info );
		}
	}

	async function start( note = '' ) {
		try {
			next( await ask( 'ansehen' ), note );
		} catch ( error ) {
			if ( error.code === 'anh_too_many' && link.code ) {
				link.code = '';
				keep();
				start( error.message );
			} else if ( ! route( error ) ) {
				show( __( 'That did not work', 'autonewshost' ), problem( error.message ), button( __( 'Try again', 'autonewshost' ), () => start() ) );
			}
		}
	}

	// Two forms with a password would confuse password managers.
	if ( login ) {
		login.remove();
	}
	const given = new URLSearchParams( window.location.search ).get( settings.query ) || '';
	link = given && given !== settings.language ? { secret: given, code: '' } : kept();
	window.history.replaceState( null, '', window.location.pathname + '?' + settings.query + '=' + encodeURIComponent( settings.language ) );
	if ( link.secret ) {
		keep();
		start();
	} else {
		noLink();
	}
}( window.anhAnnahme, window.wp.i18n ) );
