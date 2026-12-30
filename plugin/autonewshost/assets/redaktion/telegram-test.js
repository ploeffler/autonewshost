/*
 * Buttons "Search channels" and "Test Telegram" for every field that takes a Telegram chat,
 * as window.anhTelegramTest.
 *
 *   TelegramTest( { path, value, onChange } )
 *
 *   path      REST route of the test: POST sends, DELETE takes the message back;
 *             the search is the route beside it, "chats" instead of "test"
 *   value     what is in the field now, saved or not
 *   onChange  function( value ) that changes the field, for a found channel or the new number of a group
 *
 * In the WordPress backend it is added below <input id="x"> by an empty element with
 * data-anh-telegram-test="<path>" and data-field="x".
 *
 * All sentences about the result come from the server (Publish\Telegram\ChatTest
 * and ChatSearch).
 */
( function ( wp ) {
	const { createElement: el, createRoot, useEffect, useRef, useState } = wp.element;
	const { Button } = wp.components;
	const { __, sprintf } = wp.i18n;

	const GOOD = { background: 'var(--active, #f3f6f9)', color: 'var(--ink, #1b242c)' };
	const WARNING = { background: '#ffeec2', color: '#5b3f00' };
	const ERROR = { background: '#ffe0dd', color: '#6f110b' };
	const COLORS = { sent: GOOD, deleted: GOOD, confirm: WARNING, unclear: WARNING };

	/* Messages that can still be deleted, by path: saving the field starts the form again. */
	const sent = new Map();

	function TelegramTest( { path, value, onChange } ) {
		const [ result, setResult ] = useState( () => sent.get( path ) || null );
		const [ found, setFound ] = useState( null );
		const [ taken, setTaken ] = useState( null );
		const [ busy, setBusy ] = useState( '' ); // 'test' or 'search' while one is running.
		const answer = useRef( null );
		const running = useRef( false );
		const chat = String( value || '' ).trim();
		const latest = useRef( chat );
		latest.current = chat;

		// What was said about another chat no longer counts; a sent message can still be deleted.
		useEffect( () => setResult( ( before ) => ( before && before.state === 'sent' ? before : null ) ), [ chat ] );

		async function run( method, data ) {
			if ( running.current ) {
				return;
			}
			running.current = true;
			setBusy( 'test' );
			const before = result;
			let next;
			try {
				next = await wp.apiFetch( { path, method, data } );
			} catch ( error ) {
				next = { state: 'error', message: ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' ) };
			}
			const over = [ 'deleted', 'gone' ].includes( next.state );
			if ( method === 'DELETE' && ! over ) {
				// The message is still there, so the button stays.
				next = { ...next, key: before.key };
			}
			if ( next.key ) {
				sent.set( path, next );
			} else if ( over ) {
				sent.delete( path );
			}
			running.current = false;
			setBusy( '' );
			if ( next.key || method === 'DELETE' || data.chat === latest.current ) {
				setResult( next );
			}
		}

		async function search() {
			if ( running.current ) {
				return;
			}
			running.current = true;
			setBusy( 'search' );
			setTaken( null );
			let next;
			try {
				next = await wp.apiFetch( { path: path.replace( /test$/, 'chats' ), method: 'POST' } );
			} catch ( error ) {
				next = { state: 'error', message: ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' ) };
			}
			running.current = false;
			setBusy( '' );
			setFound( next );
		}

		function take( one ) {
			onChange( one.chat );
			setTaken( one );
			setFound( null );
			answer.current.focus(); // The pressed button is gone.
		}

		const box = ( colors, ...children ) => el(
			'div',
			{ style: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '10px', padding: '12px 16px', borderRadius: '12px', overflowWrap: 'anywhere', ...colors } },
			...children
		);
		const text = ( content ) => el( 'p', { style: { margin: 0, flex: '1 1 100%' } }, content );
		const button = ( label, onClick, more = {} ) => el( Button, { variant: 'secondary', onClick, 'aria-disabled': !! busy, __next40pxDefaultSize: true, ...more }, label );
		const test = ( confirmed ) => run( 'POST', { chat, confirmed } );
		return el(
			'div',
			{ style: { display: 'flex', flexDirection: 'column', alignItems: 'flex-start', gap: '10px', margin: '10px 0' } },
			el(
				'div',
				{ style: { display: 'flex', flexWrap: 'wrap', gap: '10px' } },
				button( __( 'Search channels', 'autonewshost' ), search, { isBusy: busy === 'search' } ),
				button( __( 'Test Telegram', 'autonewshost' ), () => test( false ), { isBusy: busy === 'test' } )
			),
			el(
				'div',
				{ role: 'status', ref: answer, tabIndex: -1, 'aria-busy': busy === 'search', style: { maxWidth: '640px', outline: 'none' } },
				taken && taken.chat === chat && box(
					GOOD,
					/* translators: %s: name of a channel. */
					text( sprintf( __( '"%s" is in the field now. Save to use it.', 'autonewshost' ), taken.name ) )
				),
				found && box(
					found.state === 'found' ? GOOD : ( found.state === 'nothing' || found.state === 'shared' ? WARNING : ERROR ),
					found.chats && found.chats.length > 0 && el( 'strong', { style: { flex: '1 1 100%' } }, __( 'Found channels', 'autonewshost' ) ),
					found.chats && found.chats.length > 0 && el(
						'ul',
						{ style: { flex: '1 1 100%', margin: 0, padding: 0, listStyle: 'none' } },
						found.chats.map( ( one ) => el(
							'li',
							{ key: one.chat, style: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: '4px 10px', margin: 0, padding: '6px 0' } },
							el(
								'span',
								{ style: { flex: '1 1 200px' } },
								one.name,
								' (' + ( one.type === 'channel' ? __( 'Channel', 'autonewshost' ) : __( 'Group', 'autonewshost' ) ) + ')',
								! one.writes && el( 'span', { style: { display: 'block' } }, __( 'The bot may not write here. Give it the right to post.', 'autonewshost' ) )
							),
							one.writes && button(
								__( 'Use', 'autonewshost' ),
								() => take( one ),
								/* translators: %s: name of a channel. */
								{ 'aria-label': sprintf( __( 'Use: %s', 'autonewshost' ), one.name ) }
							)
						) )
					),
					found.message && text( found.message ),
					found.add && el( 'a', { href: found.add, target: '_blank', rel: 'noopener noreferrer' }, __( 'Add the bot to a channel', 'autonewshost' ) ),
					found.link && el( 'a', { href: found.link }, __( 'Open Connections', 'autonewshost' ) )
				)
			),
			el(
				'div',
				{ role: 'status', style: { maxWidth: '640px' } },
				result && box(
					COLORS[ result.state ] || ERROR,
					text( result.message ),
					result.state === 'confirm' && button( __( 'Send test message', 'autonewshost' ), () => test( true ), { variant: 'primary' } ),
					result.state === 'confirm' && button( __( 'Cancel', 'autonewshost' ), () => setResult( null ) ),
					result.new_chat && button( __( 'Use the new number', 'autonewshost' ), () => onChange( result.new_chat ) ),
					result.link && el( 'a', { href: result.link }, __( 'Open Connections', 'autonewshost' ) ),
					result.key && button( __( 'Delete test message', 'autonewshost' ), () => run( 'DELETE', { key: result.key } ) )
				)
			)
		);
	}

	/* The backend has a plain field instead of a form of the workspace. */
	function Backend( { path, field } ) {
		const [ value, setValue ] = useState( field.value );
		useEffect( () => {
			const update = () => setValue( field.value );
			field.addEventListener( 'input', update );
			return () => field.removeEventListener( 'input', update );
		}, [ field ] );
		const change = ( next ) => {
			field.value = next;
			setValue( next );
		};
		return el( TelegramTest, { path, value, onChange: change } );
	}

	document.querySelectorAll( '[data-anh-telegram-test]' ).forEach( ( place ) => {
		createRoot( place ).render( el( Backend, { path: place.dataset.anhTelegramTest, field: document.getElementById( place.dataset.field ) } ) );
	} );

	window.anhTelegramTest = TelegramTest;
}( window.wp ) );
