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

/* An address such as …/episodes/example/#anh-t=95 opens the episode at that second. */
( function () {
	function seek() {
		var time = /^#anh-t=(\d+)$/.exec( window.location.hash );
		var media = time && document.querySelector( '.anh-episode .anh-media' );
		if ( media ) {
			media.currentTime = parseInt( time[ 1 ], 10 );
			media.scrollIntoView( { block: 'nearest' } );
		}
	}
	window.addEventListener( 'hashchange', seek );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', seek );
	} else {
		seek();
	}
} )();
