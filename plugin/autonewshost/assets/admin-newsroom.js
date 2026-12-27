/* Picks the images of a virtual staff member from the media library. */
( function () {
	const button = document.getElementById( 'anh-pick-images' );
	const field = document.getElementById( 'anh-images' );
	if ( ! button || ! field || ! window.wp || ! window.wp.media ) {
		return;
	}
	button.addEventListener( 'click', function () {
		const frame = window.wp.media( {
			title: button.dataset.title,
			library: { type: 'image' },
			multiple: 'add',
		} );
		frame.on( 'open', function () {
			const selection = frame.state().get( 'selection' );
			field.value.split( /[\s,]+/ ).filter( Boolean ).forEach( function ( id ) {
				const attachment = window.wp.media.attachment( id );
				attachment.fetch();
				selection.add( attachment );
			} );
		} );
		frame.on( 'select', function () {
			field.value = frame.state().get( 'selection' ).map( function ( item ) {
				return item.id;
			} ).join( ', ' );
		} );
		frame.open();
	} );
}() );
