/* Customizer, section "Style and Colours": keeps the choices in step, warns about colours that are
   hard to read and copies a scheme into the palette of Blocksy. */
( function ( api, data ) {
	'use strict';

	const id = ( key ) => data.option + '[' + key + ']';

	api.bind( 'ready', () => {
		const style = api( id( 'style' ) );
		const scheme = api( id( 'scheme' ) );
		const own = { base: api( id( 'base' ) ), accent: api( id( 'accent' ) ) };
		if ( ! style || ! scheme ) {
			return;
		}

		const colors = () =>
			window.wp.ajax.post( data.action, {
				nonce: data.nonce,
				scheme: scheme.get(),
				base: own.base.get(),
				accent: own.accent.get(),
			} );

		// The scheme with the name of the style belongs to it, until somebody chooses another one.
		style.bind( ( to, from ) => {
			if ( scheme.get() === from ) {
				scheme.set( to );
			}
		} );

		let latest = 0;
		const check = () => {
			const number = ++latest;
			const custom = 'custom' === scheme.get();
			Object.keys( own ).forEach( ( key ) => {
				own[ key ].notifications.remove( 'anh_contrast' );
				api.control( id( key ) ).active.set( custom );
			} );
			if ( ! custom ) {
				return;
			}
			colors().done( ( answer ) => {
				if ( number !== latest ) {
					return;
				}
				// In the order of the control: base, accent, links, surfaces.
				const shown = [ answer.palette.color2, own.accent.get(), answer.palette.color1, answer.palette.color6 ];
				api.control( id( 'scheme' ) )
					.container.find( 'input[value="custom"] + .anh-scheme-colors span' )
					.each( ( i, box ) => {
						box.style.background = shown[ i ];
					} );
				Object.keys( answer.warnings ).forEach( ( key ) =>
					own[ key ].notifications.add( new api.Notification( 'anh_contrast', { type: 'warning', message: answer.warnings[ key ] } ) )
				);
			} );
		};
		const later = window._.debounce( check, 300 );
		scheme.bind( check );
		own.base.bind( later );
		own.accent.bind( later );
		check();

		const control = api.control( data.backup );
		if ( ! control ) {
			return;
		}
		const backup = api( data.backup );
		const palette = api( data.palette );
		const use = control.container.find( '.anh-palette-use' );
		const back = control.container.find( '.anh-palette-back' );
		const status = control.container.find( '.anh-palette-status' );
		const saved = () => Object.keys( backup.get() || {} ).length > 0;
		const buttons = () => {
			const same = 'blocksy' === scheme.get();
			use.prop( 'disabled', ! palette || same );
			back.prop( 'disabled', ! palette || ! saved() );
			status.text( palette && same ? data.texts.theme : '' );
		};

		use.on( 'click', () => {
			use.prop( 'disabled', true );
			colors()
				.done( ( answer ) => {
					const former = palette.get();
					const next = JSON.parse( JSON.stringify( former ) );
					Object.keys( answer.palette ).forEach( ( key ) => {
						next[ key ] = Object.assign( {}, next[ key ], { color: answer.palette[ key ] } );
					} );
					// The first backup stays: a second scheme must not overwrite the colours from before.
					if ( ! saved() ) {
						backup.set( JSON.parse( JSON.stringify( former ) ) );
					}
					palette.set( next );
					buttons();
					status.text( data.texts.used );
				} )
				.fail( () => {
					buttons();
					status.text( data.texts.failed );
				} );
		} );
		back.on( 'click', () => {
			palette.set( JSON.parse( JSON.stringify( backup.get() ) ) );
			backup.set( '' );
			buttons();
			status.text( data.texts.back );
		} );

		scheme.bind( buttons );
		if ( palette ) {
			// Blocksy changes its palette in the preview by itself; colours derived from it need a new page.
			palette.bind( () => {
				if ( 'blocksy' === scheme.get() && 'blocksy' !== style.get() ) {
					api.previewer.refresh();
				}
			} );
		}
		buttons();
	} );
} )( window.wp.customize, window.anhDesign );
