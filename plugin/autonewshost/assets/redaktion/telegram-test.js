/*
 * Button "Test Telegram" for every field that takes a Telegram chat, as window.anhTelegramTest.
 *
 *   TelegramTest( { path, value, onChange } )
 *
 *   path      REST route of the test: POST sends, DELETE takes the message back
 *   value     what is in the field now, saved or not
 *   onChange  function( value ) that changes the field, for the new number of a group
 *
 * In the WordPress backend it is added below <input id="x"> by an empty element with
 * data-anh-telegram-test="<path>" and data-field="x".
 *
 * All sentences about the result come from the server (Publish\Telegram\ChatTest).
 */
( function ( wp ) {
	const { createElement: el, createRoot, useEffect, useRef, useState } = wp.element;
	const { Button } = wp.components;
	const { __ } = wp.i18n;

	const GOOD = { background: 'var(--active, #f3f6f9)', color: 'var(--ink, #1b242c)' };
	const WARNING = { background: '#ffeec2', color: '#5b3f00' };
	const ERROR = { background: '#ffe0dd', color: '#6f110b' };
	const COLORS = { sent: GOOD, deleted: GOOD, confirm: WARNING, unclear: WARNING };

	/* Messages that can still be deleted, by path: saving the field starts the form again. */
	const sent = new Map();

	function TelegramTest( { path, value, onChange } ) {
		const [ result, setResult ] = useState( () => sent.get( path ) || null );
		const [ busy, setBusy ] = useState( false );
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
			setBusy( true );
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
			setBusy( false );
			if ( next.key || method === 'DELETE' || data.chat === latest.current ) {
				setResult( next );
			}
		}

		const button = ( label, onClick, variant = 'secondary' ) => el( Button, { variant, onClick, 'aria-disabled': busy, __next40pxDefaultSize: true }, label );
		const test = ( confirmed ) => run( 'POST', { chat, confirmed } );
		return el(
			'div',
			{ style: { display: 'flex', flexDirection: 'column', alignItems: 'flex-start', gap: '10px', margin: '10px 0' } },
			el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => test( false ), __next40pxDefaultSize: true }, __( 'Test Telegram', 'autonewshost' ) ),
			el(
				'div',
				{ role: 'status', style: { maxWidth: '640px' } },
				result && el(
					'div',
					{ style: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '10px', padding: '12px 16px', borderRadius: '12px', overflowWrap: 'anywhere', ...( COLORS[ result.state ] || ERROR ) } },
					el( 'p', { style: { margin: 0, flex: '1 1 100%' } }, result.message ),
					result.state === 'confirm' && button( __( 'Send test message', 'autonewshost' ), () => test( true ), 'primary' ),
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
