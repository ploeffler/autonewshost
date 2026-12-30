/*
 * Voice of a person at the avatar service: sets api.VoiceSettings( { member } ), shown at the person.
 * Who speaks, voice, speed, pitch and mood, the state at fal, and voices of earlier orders.
 */
( function ( wp ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const api = window.anhRedaktion;
	const { Failure, Form, Loading } = api;

	const LANGUAGE = document.documentElement.lang || 'en';
	const LISTS = 'autonewshost/v1/redaktion/mitarbeiter/';
	const time = ( seconds ) => wp.date.dateI18n( wp.date.getSettings().formats.datetime, seconds * 1000 );
	const number = ( value, digits = 2 ) => new Intl.NumberFormat( LANGUAGE, { maximumFractionDigits: digits } ).format( value );

	const MOODS = {
		neutral: __( 'Neutral', 'autonewshost' ),
		happy: __( 'Happy', 'autonewshost' ),
		sad: __( 'Sad', 'autonewshost' ),
		angry: __( 'Angry', 'autonewshost' ),
		fearful: __( 'Fearful', 'autonewshost' ),
		disgusted: __( 'Disgusted', 'autonewshost' ),
		surprised: __( 'Surprised', 'autonewshost' ),
	};

	const STATES = {
		'': [ 'inactive', __( 'Not at fal yet', 'autonewshost' ) ],
		stored: [ 'ok', __( 'Kept at fal', 'autonewshost' ) ],
		pending: [ 'new', __( 'Is being transferred', 'autonewshost' ) ],
		failed: [ 'error', __( 'Failed', 'autonewshost' ) ],
		changed: [ 'warning', __( 'Changed at fal', 'autonewshost' ) ],
		gone: [ 'warning', __( 'Deleted at fal', 'autonewshost' ) ],
		held: [ 'inactive', __( 'Stays here', 'autonewshost' ) ],
	};

	const mood = ( value ) => MOODS[ value ] || value;

	/* One action at a time. */
	function useAction() {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const run = async ( callback ) => {
			setBusy( true );
			setError( null );
			try {
				await callback();
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		};
		return { busy, error, run };
	}

	/* Speed, pitch and mood in one line. */
	function settingsText( { speed, pitch, emotion } ) {
		return [
			/* translators: %s: number, 1 is normal. */
			sprintf( __( 'Speed %s', 'autonewshost' ), number( speed ) ),
			/* translators: %s: whole number, 0 is normal. */
			sprintf( __( 'Pitch %s', 'autonewshost' ), number( pitch ) ),
			/* translators: %s: mood, such as "Happy". */
			sprintf( __( 'Mood: %s', 'autonewshost' ), mood( emotion ) ),
		].join( ' · ' );
	}

	function speakerText( { speaker, service } ) {
		if ( speaker === 'server' ) {
			return __( 'Speaks now: this server (Piper), free of charge.', 'autonewshost' );
		}
		if ( speaker === 'service' ) {
			/* translators: %s: name of the service. */
			return sprintf( __( 'Speaks now: %s, paid for every text.', 'autonewshost' ), service );
		}
		return __( 'Speaks now: nobody. A voice of the service or the price of the speech is missing, so nothing is ordered.', 'autonewshost' );
	}

	function costsText( usd ) {
		return usd > 0
			/* translators: %s: amount in US dollars. */
			? sprintf( __( 'Every spoken text then costs money: %s US dollars per 1000 characters, in addition to the video.', 'autonewshost' ), number( usd, 4 ) )
			: __( 'Every spoken text then costs money, in addition to the video. No price of the speech is set yet; without one nothing is ordered.', 'autonewshost' );
	}

	function Settings( { data, save } ) {
		const { limits, voices } = data;
		const values = { voice: voices[ data.voice ] ? data.voice : '', prefer: data.prefer };
		if ( limits ) {
			Object.assign( values, { speed: String( data.speed ), pitch: String( data.pitch ), emotion: data.emotion } );
		}
		return el( Form, {
			key: JSON.stringify( values ),
			fields: [
				{ name: 'voice', label: __( 'Voice of the service', 'autonewshost' ), type: 'select', options: [ { value: '', label: __( 'No voice', 'autonewshost' ) }, ...Object.entries( voices ).map( ( [ value, label ] ) => ( { value, label } ) ) ] },
				...( limits
					? [
						/* translators: 1: lowest speed, 2: highest speed. */
						{ name: 'speed', label: __( 'Speed', 'autonewshost' ), type: 'number', min: limits.speed[ 0 ], max: limits.speed[ 1 ], step: 0.01, required: true, help: sprintf( __( '%1$s to %2$s, 1 is normal. Slower speech makes videos longer and more expensive.', 'autonewshost' ), number( limits.speed[ 0 ] ), number( limits.speed[ 1 ] ) ) },
						/* translators: 1: lowest pitch, 2: highest pitch. */
						{ name: 'pitch', label: __( 'Pitch', 'autonewshost' ), type: 'number', min: limits.pitch[ 0 ], max: limits.pitch[ 1 ], step: 1, required: true, help: sprintf( __( '%1$s to %2$s, 0 is normal.', 'autonewshost' ), number( limits.pitch[ 0 ] ), number( limits.pitch[ 1 ] ) ) },
						{ name: 'emotion', label: __( 'Mood', 'autonewshost' ), type: 'select', options: limits.emotions.map( ( value ) => ( { value, label: mood( value ) } ) ) },
					]
					: [] ),
				{ name: 'prefer', label: __( 'Use this voice even if the server can speak by itself', 'autonewshost' ), type: 'checkbox', help: costsText( data.usd ) },
			],
			values,
			onSave: ( changed ) => save( '', changed ),
		} );
	}

	/* The voice was changed at fal: which one counts? */
	function Difference( { theirs, data, busy, decide } ) {
		const { voice, usable } = theirs;
		return el(
			'div',
			{ className: 'anh-red-result anh-red-difference' },
			el( 'p', null, __( 'Somebody has changed this voice at fal. Nothing is transferred until you choose which version counts.', 'autonewshost' ) ),
			voice && el( 'p', null, el( 'strong', null, data.voices[ voice.voice ] || voice.voice ), ' · ', settingsText( voice ) ),
			! usable && el( 'p', null, __( 'What is written there cannot be read or is not supported. The person keeps the voice they had.', 'autonewshost' ) ),
			data.can.edit && el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', isBusy: busy, disabled: busy, onClick: () => decide( 'anh' ) }, __( 'Use the version of Autonewshost', 'autonewshost' ) ),
				usable && data.can.take && el( Button, { variant: 'secondary', isBusy: busy, disabled: busy, onClick: () => decide( 'fal' ) }, __( 'Use the version of fal', 'autonewshost' ) )
			)
		);
	}

	/* A real person has to agree to the use of the voice, apart from that of the pictures. */
	function Consent( { statement, busy, save } ) {
		const [ consent, setConsent ] = useState( statement.voice );
		return el(
			Fragment,
			null,
			el( CheckboxControl, {
				label: __( 'The person agrees to the use of their voice, and also to its transfer to fal.', 'autonewshost' ),
				help: __( 'The consent for pictures does not cover the voice.', 'autonewshost' ),
				checked: consent,
				onChange: setConsent,
				__nextHasNoMarginBottom: true,
			} ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: busy, disabled: busy || consent === statement.voice, onClick: () => save( consent ) }, __( 'Save consent', 'autonewshost' ) ) )
		);
	}

	function Shelf( { data, send } ) {
		const { shelf, can } = data;
		const action = useAction();
		const [ kind, label ] = STATES[ shelf.state ] || STATES[ '' ];
		const decide = ( name ) => action.run( () => send( '/ablage', { action: name, version: shelf.theirs ? shelf.theirs.version : '' } ) );
		const button = ( name, text ) => el( Button, { variant: 'secondary', isBusy: action.busy, disabled: action.busy, onClick: () => decide( name ) }, text );
		return el(
			Fragment,
			null,
			el( 'h3', null, __( 'This voice at fal', 'autonewshost' ) ),
			el(
				'p',
				{ className: 'anh-red-state anh-red-connection' },
				el( 'span', { className: 'anh-red-badge is-' + kind }, label ),
				/* translators: %s: date and time. */
				shelf.state === 'stored' && shelf.at > 0 && el( 'span', null, sprintf( __( 'Last compared: %s', 'autonewshost' ), time( shelf.at ) ) ),
				shelf.linked && el( 'a', { href: shelf.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) )
			),
			action.error && el( Failure, { error: action.error } ),
			shelf.reason && shelf.state !== 'pending' && el( 'p', { className: 'anh-r-note' + ( shelf.state === 'failed' ? ' is-error' : '' ) }, shelf.reason ),
			/* translators: %s: date and time. */
			shelf.state === 'failed' && shelf.again > 0 && el( 'p', { className: 'anh-r-sub' }, sprintf( __( 'Next attempt: %s', 'autonewshost' ), time( shelf.again ) ) ),
			shelf.note && el( 'p', { className: 'anh-r-note' }, shelf.note ),
			shelf.state === 'changed' && shelf.theirs && el( Difference, { theirs: shelf.theirs, data, busy: action.busy, decide } ),
			shelf.state === 'gone' && el( 'p', { className: 'anh-r-sub' }, __( 'The voice is no longer in this fal account. Autonewshost puts it there again only if you want it.', 'autonewshost' ) ),
			can.edit && el(
				'div',
				{ className: 'anh-r-actions' },
				shelf.state === 'gone' && button( 'new', __( 'Put it there again', 'autonewshost' ) ),
				shelf.state === 'failed' && button( 'check', __( 'Try again', 'autonewshost' ) ),
				[ 'stored', 'gone', 'changed' ].includes( shelf.state ) && button( 'check', __( 'Compare now', 'autonewshost' ) ),
				shelf.source && can.take && button( 'take', data.voice ? __( 'Take the voice of this character from the other newsroom', 'autonewshost' ) : __( 'Take the voice from fal', 'autonewshost' ) )
			),
			can.consent && shelf.statement.kind === 'real' && el( Consent, { key: String( shelf.statement.voice ), statement: shelf.statement, busy: action.busy, save: ( consent ) => action.run( () => send( '/einwilligung', { consent } ) ) } )
		);
	}

	/* Sounds of the last 90 days in the fal account. */
	function Orders( { path, send, onDone } ) {
		const [ items, setItems ] = useState( null );
		const [ cursor, setCursor ] = useState( '' );
		const loading = useAction();
		const taking = useAction();
		const load = ( from ) => loading.run( async () => {
			const page = await wp.apiFetch( { path: path + '/auftraege' + ( from ? '?cursor=' + encodeURIComponent( from ) : '' ) } );
			setItems( ( before ) => [ ...( from && before ? before : [] ), ...page.items ] );
			setCursor( page.cursor );
		} );
		useEffect( () => {
			load( '' );
		}, [] );
		const take = ( { voice, speed, pitch, emotion } ) => taking.run( async () => {
			await send( '', { voice, speed, pitch, emotion } );
			api.notify( __( 'The voice was taken over. Who speaks stays as it was.', 'autonewshost' ) );
			onDone();
		} );
		return el(
			Fragment,
			null,
			el( 'p', { className: 'anh-r-sub' }, __( 'Sounds that were made with this fal account in the last 90 days, also by other programs. Nothing of this list is stored here.', 'autonewshost' ) ),
			taking.error && el( Failure, { error: taking.error } ),
			items && ! items.length && ! cursor && el( 'p', { className: 'anh-r-empty' }, __( 'fal knows no finished sound of the last 90 days.', 'autonewshost' ) ),
			items && items.length > 0 && el(
				'ul',
				{ className: 'anh-red-links' },
				items.map( ( item, index ) => el(
					'li',
					{ key: item.id || index, style: { marginBottom: '20px' } },
					el( 'p', null, el( 'strong', null, item.name || item.voice || __( 'Unknown voice', 'autonewshost' ) ), ' · ', settingsText( item ) ),
					el( 'p', { className: 'anh-r-sub' }, [ item.at > 0 && time( item.at ), item.text ].filter( Boolean ).join( ' · ' ) ),
					item.sound
						? el( 'audio', { controls: true, preload: 'none', src: item.sound, style: { maxWidth: '100%' } } )
						: el( 'p', { className: 'anh-r-sub' }, __( 'There is no sound to listen to.', 'autonewshost' ) ),
					item.usable
						? el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: taking.busy, disabled: taking.busy, onClick: () => take( item ) }, __( 'Use this voice', 'autonewshost' ) ) )
						: el( 'p', { className: 'anh-r-note' }, item.name ? __( 'Not supported: a setting is outside the limits.', 'autonewshost' ) : __( 'Not supported: a cloned voice or one of your own.', 'autonewshost' ) )
				) )
			),
			loading.error && el( Failure, { error: loading.error, retry: () => load( cursor ) } ),
			loading.busy && el( Loading ),
			! loading.busy && cursor && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => load( cursor ) }, __( 'Show older ones', 'autonewshost' ) ) )
		);
	}

	function Voice( { member } ) {
		const path = LISTS + member.id + '/stimme';
		const [ data, setData ] = useState( null );
		const [ error, setError ] = useState( null );
		const [ choosing, setChoosing ] = useState( false );
		const round = useRef( 0 );
		const load = () => {
			const mine = ++round.current;
			wp.apiFetch( { path } ).then(
				( answer ) => {
					if ( mine === round.current ) {
						setData( answer );
						setError( null );
					}
				},
				( failure ) => mine === round.current && setError( failure )
			);
		};
		const send = async ( part, input ) => {
			const answer = await wp.apiFetch( { path: path + part, method: 'POST', data: input } );
			round.current++; // An answer still on its way is older.
			setData( answer );
		};
		// The rest of the page can change what is shown here, such as whether the person is real.
		useEffect( () => {
			load();
			return () => {
				round.current++;
			};
		}, [ member ] );
		const pending = Boolean( data && data.shelf && data.shelf.state === 'pending' );
		useEffect( () => {
			if ( ! pending ) {
				return undefined;
			}
			let left = 24;
			const timer = window.setInterval( () => {
				left--;
				if ( left < 0 ) {
					window.clearInterval( timer );
				} else {
					load();
				}
			}, 5000 );
			return () => window.clearInterval( timer );
		}, [ pending ] );

		if ( ! data ) {
			return error ? el( Failure, { error, retry: load } ) : null;
		}
		if ( ! data.available ) {
			return null;
		}
		return el(
			'section',
			{ className: 'anh-red-section' },
			el( 'h2', null, __( 'Voice in videos of the avatar service', 'autonewshost' ) ),
			el( 'p', null, el( 'strong', null, speakerText( data ) ) ),
			! data.active && el( 'p', { className: 'anh-r-sub' }, __( 'The avatar service is switched off or not completely set up. This counts as soon as it is used.', 'autonewshost' ) ),
			data.can.edit
				? el( Settings, { data, save: send } )
				: el( 'p', null, data.voices[ data.voice ] || __( 'No voice of the service is chosen.', 'autonewshost' ), data.voice && data.limits && ' · ' + settingsText( data ) ),
			! data.can.edit && el( 'p', { className: 'anh-r-sub' }, __( 'It can be changed by those who may change the settings.', 'autonewshost' ) ),
			data.can.choose && el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'secondary', 'aria-expanded': choosing, onClick: () => setChoosing( ! choosing ) }, choosing ? __( 'Close the list', 'autonewshost' ) : __( 'Choose a voice from fal', 'autonewshost' ) )
			),
			choosing && data.can.choose && el( Orders, { path, send, onDone: () => setChoosing( false ) } ),
			data.shelf && el( Shelf, { data, send } )
		);
	}

	api.VoiceSettings = ( { member } ) => ( member.role === 'presenter' ? el( Voice, { key: member.id, member } ) : null );
}( window.wp ) );
