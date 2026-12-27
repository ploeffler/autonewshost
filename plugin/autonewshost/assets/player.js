/* Chapter links jump inside the player. Without this script they open the file at that time. */
document.addEventListener( 'click', function ( event ) {
	var link = event.target.closest ? event.target.closest( 'a.anh-chapter' ) : null;
	if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) {
		return;
	}
	var box = link.closest( '.anh-episode' );
	var media = box && box.querySelector( '.anh-media' );
	if ( ! media ) {
		return;
	}
	event.preventDefault();
	media.currentTime = parseFloat( link.getAttribute( 'data-anh-start' ) ) || 0;
	var playing = media.play();
	if ( playing && playing.catch ) {
		playing.catch( function () {} );
	}
	media.focus();
} );
