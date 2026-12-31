/*
 * Newsletter of a newsroom: sets api.Newsletter( { room } ), shown in the profile.
 *
 * The server decides what may be done (Rest\Newsletter); without the right nothing is shown. The
 * content of an edition is built and escaped there.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Failure, Loading, notify, useData } = api;
	const LANGUAGE = document.documentElement.lang || 'en';

	const post = ( path, data ) => wp.apiFetch( { path, method: 'POST', data } );
	const control = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

	function language( code ) {
		try {
			return new Intl.DisplayNames( [ LANGUAGE ], { type: 'language' } ).of( code );
		} catch ( error ) {
			return code;
		}
	}
	/* 1 is Monday; 4 January 2026 was a Sunday. */
	const weekday = ( day ) => new Date( Date.UTC( 2026, 0, 4 + day ) ).toLocaleDateString( LANGUAGE, { weekday: 'long', timeZone: 'UTC' } );

	function Settings( { data, address, onSaved } ) {
		const [ values, setValues ] = useState( data.settings );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const set = ( name ) => ( value ) => setValues( ( old ) => ( { ...old, [ name ]: value } ) );
		async function save( event ) {
			event.preventDefault();
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				const saved = await post( address, values );
				setValues( saved.settings );
				onSaved( saved );
				notify( __( 'Saved.', 'autonewshost' ) );
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}
		const toggle = ( name, label, help ) => el( CheckboxControl, { label, help, checked: values[ name ], onChange: set( name ), __nextHasNoMarginBottom: true } );
		const plugins = Object.entries( data.plugins || {} ).map( ( [ value, label ] ) => ( { value, label } ) );
		const lists = ( data.lists || {} )[ values.plugin ] || [];
		function choose( plugin ) {
			const offered = ( data.lists || {} )[ plugin ] || [];
			const keep = offered.some( ( entry ) => entry.id === values.list );
			setValues( ( old ) => ( { ...old, plugin, list: keep ? old.list : offered[ 0 ]?.id || '' } ) );
		}
		return el(
			'form',
			{ className: 'anh-r-form', onSubmit: save },
			error && el( Failure, { error } ),
			toggle( 'enabled', __( 'Newsletter', 'autonewshost' ), __( 'Once a week the stories of this newsroom become one edition. Nothing goes out without a release.', 'autonewshost' ) ),
			el( SelectControl, { ...control, label: __( 'Day', 'autonewshost' ), value: String( values.weekday ), options: [ 1, 2, 3, 4, 5, 6, 7 ].map( ( day ) => ( { value: String( day ), label: weekday( day ) } ) ), onChange: set( 'weekday' ) } ),
			el( TextControl, { ...control, label: __( 'Time', 'autonewshost' ), type: 'time', value: values.time, onChange: set( 'time' ), required: true, help: __( 'In the time zone of the website. The edition tells the seven days up to then.', 'autonewshost' ) } ),
			el( SelectControl, {
				...control,
				label: __( 'Language', 'autonewshost' ),
				value: values.language,
				options: [ { value: '', label: __( 'As the newsroom', 'autonewshost' ) }, ...data.languages.map( ( code ) => ( { value: code, label: language( code ) } ) ) ],
				onChange: set( 'language' ),
			} ),
			el( TextControl, { ...control, label: __( 'Most stories', 'autonewshost' ), type: 'number', min: 1, max: 30, value: String( values.max_stories ), onChange: set( 'max_stories' ) } ),
			el( TextControl, { ...control, label: __( 'Fewest stories', 'autonewshost' ), type: 'number', min: 1, max: 30, value: String( values.min_stories ), onChange: set( 'min_stories' ), help: __( 'With fewer published stories there is no edition that week.', 'autonewshost' ) } ),
			toggle( 'virtual', __( 'Virtual staff may release', 'autonewshost' ), __( 'An editor-in-chief or editor of the virtual team releases at once, without a person reading it.', 'autonewshost' ) ),
			el( SelectControl, {
				...control,
				label: __( 'Newsletter plugin', 'autonewshost' ),
				value: values.plugin,
				options: [ { value: '', label: __( 'None', 'autonewshost' ) }, ...plugins ],
				onChange: choose,
				help: __( 'After the release the edition goes to this plugin as a draft.', 'autonewshost' ),
			} ),
			plugins.length === 0 && el( 'p', { className: 'anh-r-note' }, __( 'No newsletter plugin is active. Activate MailPoet, Newsletter or FluentCRM.', 'autonewshost' ) ),
			values.plugin && lists.length > 0 &&
				el( SelectControl, {
					...control,
					label: __( 'List', 'autonewshost' ),
					value: values.list,
					options: lists.map( ( entry ) => ( { value: entry.id, label: entry.name } ) ),
					onChange: set( 'list' ),
				} ),
			values.plugin && lists.length === 0 && el( 'p', { className: 'anh-r-note' }, __( 'The plugin has no list yet. Make one there first.', 'autonewshost' ) ),
			values.plugin && toggle( 'send', __( 'Send at once', 'autonewshost' ), __( 'The plugin sends the edition as soon as it is released. Without this switch it stays a draft there.', 'autonewshost' ) ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', type: 'submit', isBusy: busy, 'aria-disabled': busy }, __( 'Save', 'autonewshost' ) ) )
		);
	}

	const STATES = {
		waiting: __( 'Waits for its release', 'autonewshost' ),
		released: __( 'Released', 'autonewshost' ),
		discarded: __( 'Discarded', 'autonewshost' ),
	};

	/* What became of the hand-over of an edition to the chosen newsletter plugin. */
	function handed( handover ) {
		if ( ! handover.ok ) {
			/* translators: 1: name of the newsletter plugin, 2: reason. */
			return sprintf( __( 'The hand-over to %1$s failed: %2$s', 'autonewshost' ), handover.label, handover.error );
		}
		const list = handover.list_name || handover.list || __( 'no list', 'autonewshost' );
		/* translators: 1: name of the newsletter plugin, 2: name of the list. */
		return handover.send
			? sprintf( __( 'Handed over to %1$s, list %2$s, and set to send.', 'autonewshost' ), handover.label, list )
			: sprintf( __( 'Handed over to %1$s, list %2$s.', 'autonewshost' ), handover.label, list );
	}

	function Edition( { edition, address, onDone, onStale } ) {
		const [ busy, setBusy ] = useState( '' );
		const [ error, setError ] = useState( null );
		async function act( what ) {
			if ( busy ) {
				return;
			}
			setBusy( what );
			setError( null );
			try {
				onDone( await post( address + '/' + edition.id + '/' + what, { version: edition.version } ) );
			} catch ( failure ) {
				setError( failure );
				if ( failure.code === 'anh_newsletter_stale' ) {
					onStale();
				}
			}
			setBusy( '' );
		}
		const waits = edition.state === 'waiting';
		return el(
			'li',
			{ className: 'anh-red-edition' },
			error && el( Failure, { error } ),
			el(
				'details',
				{ className: 'anh-red-more', open: waits },
				el( 'summary', null, edition.title + ' – ' + ( STATES[ edition.state ] || edition.state ) ),
				el(
					'div',
					null,
					el( 'div', { className: 'anh-red-letter', dangerouslySetInnerHTML: { __html: edition.html } } ),
					edition.handover && el( 'p', { className: 'anh-r-note' }, handed( edition.handover ) ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						waits && el( Button, { variant: 'primary', isBusy: busy === 'freigeben', onClick: () => act( 'freigeben' ) }, __( 'Release', 'autonewshost' ) ),
						waits && el( Button, { variant: 'secondary', isBusy: busy === 'verwerfen', onClick: () => act( 'verwerfen' ) }, __( 'Discard', 'autonewshost' ) ),
						edition.url && el( Button, { variant: 'secondary', href: edition.url, target: '_blank', rel: 'noreferrer' }, __( 'Open the page', 'autonewshost' ) )
					)
				)
			)
		);
	}

	function Newsletter( { room } ) {
		const address = '/autonewshost/v1/redaktion/' + room.id + '/newsletter';
		const loaded = useData( address );
		const [ changed, setChanged ] = useState( null );
		const data = changed || loaded.data;
		let body;
		if ( ! data ) {
			body = loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		} else {
			const reload = () => wp.apiFetch( { path: address } ).then( setChanged, () => {} );
			body = el(
				Fragment,
				null,
				data.skipped &&
					el(
						'p',
						{ className: 'anh-r-note' },
						/* translators: 1: calendar week such as 2026-W07, 2: number of stories, 3: number needed. */
						sprintf( __( 'No edition in week %1$s: %2$d published stories, %3$d are needed.', 'autonewshost' ), data.skipped.week, data.skipped.stories, data.skipped.needed )
					),
				data.editions.length > 0 && el( 'ul', { className: 'anh-red-editions' }, data.editions.map( ( edition ) => el( Edition, { key: edition.id + edition.version, edition, address, onDone: setChanged, onStale: reload } ) ) ),
				el( Settings, { data, address, onSaved: setChanged } ),
				( data.settings.enabled || data.editions.length > 0 ) && el( 'p', null, el( 'a', { href: data.feed, target: '_blank', rel: 'noreferrer' }, __( 'Feed of the released editions', 'autonewshost' ) ) )
			);
		}
		return el( 'section', { className: 'anh-red-section' }, el( 'h2', null, __( 'Newsletter', 'autonewshost' ) ), body );
	}

	api.Newsletter = ( { room } ) => ( room.can.newsletter && room.active ? el( Newsletter, { key: room.id, room } ) : null );
}( window.wp, window.anhRedaktion ) );
