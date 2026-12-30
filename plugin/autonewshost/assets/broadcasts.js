/* Page "Shows": plays another entry without loading the page again, and keeps the list up to date.
   Without this script every entry is a normal link. */
( function () {
	var INTERVAL = 60000;

	function start( root ) {
		var stage = root.querySelector( '.anh-broadcasts-stage' );
		var list = root.querySelector( '.anh-broadcasts-entries' );
		var news = root.querySelector( '.anh-broadcasts-news' );
		var status = root.querySelector( '.anh-broadcasts-status' );
		var current = root.getAttribute( 'data-anh-current' );
		var version = root.getAttribute( 'data-anh-version' );
		var known = keys();
		var request = 0;
		var checked = Date.now();
		var checking = false;

		function links() {
			return Array.prototype.slice.call( list.querySelectorAll( 'a.anh-entry' ) );
		}

		function keys() {
			return links().map( function ( link ) {
				return link.getAttribute( 'data-anh-key' );
			} );
		}

		function find( key ) {
			return links().filter( function ( link ) {
				return link.getAttribute( 'data-anh-key' ) === key;
			} )[ 0 ];
		}

		function titleOf( link ) {
			return link.querySelector( '.anh-entry-title' ).textContent;
		}

		function say( attribute, text ) {
			status.textContent = root.getAttribute( attribute ).replace( '%s', function () {
				return text;
			} );
		}

		function get( url ) {
			// Without cookies the answer is what every visitor sees.
			return window.fetch( url, { credentials: 'omit' } ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}
				return response.json();
			} );
		}

		function mark() {
			links().forEach( function ( link ) {
				if ( link.getAttribute( 'data-anh-key' ) === current ) {
					link.setAttribute( 'aria-current', 'true' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );
		}

		function play( second ) {
			var media = stage.querySelector( '.anh-media' );
			if ( ! media ) {
				return;
			}
			if ( second !== null ) {
				media.currentTime = second;
			}
			var playing = media.play();
			if ( playing && playing.catch ) {
				playing.catch( function () {} );
			}
		}

		/* Puts an entry into the player. `address` opens if that fails. */
		function load( key, second, address, silent ) {
			var mine = ++request;
			var url = root.getAttribute( 'data-anh-item' ) + encodeURIComponent( key );
			url += ( url.indexOf( '?' ) < 0 ? '?' : '&' ) + 'uid=' + encodeURIComponent( root.id ) + '&locale=' + encodeURIComponent( root.getAttribute( 'data-anh-locale' ) );
			stage.setAttribute( 'aria-busy', 'true' );
			get( url ).then(
				function ( data ) {
					if ( mine !== request ) {
						return;
					}
					var old = stage.querySelector( '.anh-media' );
					if ( old ) {
						old.pause();
					}
					stage.innerHTML = data.html;
					stage.removeAttribute( 'aria-busy' );
					current = data.key;
					mark();
					if ( silent ) {
						return;
					}
					say( 'data-anh-playing', data.title );
					play( second );
					if ( stage.getBoundingClientRect().top < 0 || stage.getBoundingClientRect().top > window.innerHeight / 2 ) {
						stage.scrollIntoView( { block: 'start' } );
					}
				},
				function () {
					if ( mine !== request ) {
						return;
					}
					stage.removeAttribute( 'aria-busy' );
					if ( address ) {
						window.location.href = address;
					}
				}
			);
		}

		function replace( box, html, selector, attribute ) {
			var active = box.contains( document.activeElement ) ? document.activeElement.closest( selector ) : null;
			var value = active && active.getAttribute( attribute );
			box.innerHTML = html;
			if ( active ) {
				Array.prototype.some.call( box.querySelectorAll( selector ), function ( element ) {
					if ( element.getAttribute( attribute ) === value ) {
						element.focus( { preventScroll: true } );
						return true;
					}
					return false;
				} );
			}
		}

		/* New entries appear in the list; the player is not touched. */
		function check() {
			if ( document.hidden || checking ) {
				return;
			}
			checking = true;
			checked = Date.now();
			get( root.getAttribute( 'data-anh-api' ) )
				.then( function ( data ) {
					if ( data.version === version ) {
						return;
					}
					version = data.version;
					replace( list, data.list, 'a.anh-entry', 'data-anh-key' );
					replace( news, data.news, 'a', 'href' );
					links().forEach( function ( link ) {
						var page = new URL( window.location.href );
						page.hash = '';
						page.searchParams.set( 'anh_play', link.getAttribute( 'data-anh-key' ) );
						link.href = page.toString();
					} );
					mark();
					var fresh = data.keys.filter( function ( key ) {
						return known.indexOf( key ) < 0;
					} );
					known = known.concat( fresh );
					if ( fresh.length ) {
						say( 'data-anh-added', titleOf( find( fresh[ 0 ] ) ) );
					}
					if ( ! stage.querySelector( '.anh-media' ) && data.keys.length ) {
						/* A text stays: its video may be there now. */
						load( stage.querySelector( '.anh-text' ) && data.keys.indexOf( current ) > -1 ? current : data.keys.filter( function ( key ) {
							return key.charAt( 0 ) === 'e';
						} )[ 0 ] || data.keys[ 0 ], null, '', true );
					}
				} )
				.catch( function () {} )
				.then( function () {
					checking = false;
				} );
		}

		root.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( 'a.anh-entry, a.anh-jump' );
			if ( ! link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			var key = link.getAttribute( 'data-anh-key' );
			var second = link.getAttribute( 'data-anh-start' );
			second = second ? parseFloat( second ) : null;
			if ( key === current && stage.querySelector( '.anh-media' ) ) {
				// Also drops an entry that is still being loaded.
				request++;
				stage.removeAttribute( 'aria-busy' );
				play( second );
				stage.scrollIntoView( { block: 'nearest' } );
				return;
			}
			load( key, second, link.href, false );
		} );

		window.setInterval( check, INTERVAL );
		document.addEventListener( 'visibilitychange', function () {
			if ( ! document.hidden && Date.now() - checked >= INTERVAL ) {
				check();
			}
		} );
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.anh-broadcasts' ), start );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
