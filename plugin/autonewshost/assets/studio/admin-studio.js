/* Studio wizard: one step at a time, media library and live preview. */
( function () {
	const form = document.querySelector( '.anh-studio-form' );
	const preview = document.querySelector( '.anh-studio-preview' );
	if ( ! form || ! preview ) {
		return;
	}

	// Steps.
	const steps = form.querySelectorAll( '.anh-studio-step' );
	const back = form.querySelector( '.anh-studio-back' );
	const next = form.querySelector( '.anh-studio-next' );
	let current = 0;
	function show( number ) {
		current = Math.max( 0, Math.min( steps.length - 1, number ) );
		steps.forEach( function ( step, index ) {
			step.hidden = index !== current;
		} );
		back.disabled = current === 0;
		next.disabled = current === steps.length - 1;
	}
	if ( back && next ) {
		back.hidden = false;
		next.hidden = false;
		back.addEventListener( 'click', function () {
			show( current - 1 );
		} );
		next.addEventListener( 'click', function () {
			show( current + 1 );
		} );
		show( 0 );
	}

	// Preview.
	const urls = {};
	const field = function ( name ) {
		return form.querySelector( '[name="' + name + '"]' );
	};
	function picture( selector, url ) {
		const image = preview.querySelector( selector );
		if ( url ) {
			image.src = url;
		}
		image.hidden = ! url;
	}
	function update() {
		preview.style.setProperty( '--anh-bg', field( 'background_color' ).value );
		preview.style.setProperty( '--anh-accent', field( 'accent_color' ).value );
		preview.dataset.presenter = field( 'presenter_position' ).value;
		preview.dataset.sources = field( 'source_position' ).value;
		preview.dataset.subtitles = field( 'subtitle_position' ).value;
		preview.querySelector( '.anh-pv-station' ).textContent = field( 'station_name' ).value;
		const mode = field( 'logo_mode' ).value;
		picture( '.anh-pv-logo', mode === 'plugin' ? preview.dataset.pluginLogo : ( mode === 'own' ? urls.logo : '' ) );
		picture( '.anh-pv-background', urls.background );
	}

	// Media. A file needs source and rights.
	form.querySelectorAll( '.anh-studio-media' ).forEach( function ( row ) {
		const slot = row.dataset.slot;
		const input = row.querySelector( '.anh-media-id' );
		const name = row.querySelector( '.anh-media-name' );
		const pick = row.querySelector( '.anh-media-pick' );
		const clear = row.querySelector( '.anh-media-clear' );
		function set( id, url ) {
			input.value = id;
			urls[ slot ] = url;
			name.textContent = url ? url.split( '/' ).pop() : '';
			row.querySelectorAll( '.anh-studio-meta input' ).forEach( function ( meta ) {
				meta.required = id > 0;
			} );
			update();
		}
		set( Number( input.value ), row.dataset.url );
		input.addEventListener( 'change', function () {
			set( Number( input.value ), '' );
		} );
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		pick.hidden = false;
		clear.hidden = false;
		clear.addEventListener( 'click', function () {
			set( 0, '' );
		} );
		pick.addEventListener( 'click', function () {
			const frame = window.wp.media( {
				title: pick.dataset.title,
				library: { type: row.dataset.type },
				multiple: false,
			} );
			frame.on( 'select', function () {
				const file = frame.state().get( 'selection' ).first().toJSON();
				set( file.id, file.url );
			} );
			frame.open();
		} );
	} );

	// An invalid field in a hidden step would block saving without a word.
	form.addEventListener( 'invalid', function ( event ) {
		const step = event.target.closest( '.anh-studio-step' );
		const index = Array.prototype.indexOf.call( steps, step );
		if ( back && index >= 0 && index !== current ) {
			show( index );
		}
	}, true );

	form.addEventListener( 'input', update );
	form.addEventListener( 'change', update );
	update();
}() );
