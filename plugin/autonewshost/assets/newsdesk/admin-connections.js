/* Autonewshost › Connections: tabs and status checks. Works without this file (panels are then listed one below the other). */
( function () {
	'use strict';
	var cfg = window.anhNdConnections;
	if ( ! cfg ) {
		return;
	}

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	/* Tabs: ARIA roles, keyboard (arrows, Home, End), address keeps &connection=. */
	each( document.querySelectorAll( '.fc-tabs-group' ), function ( group ) {
		var tabs = group.querySelectorAll( '[role=tab]' );
		if ( ! tabs.length ) {
			return;
		}
		group.classList.add( 'fc-js' );
		function select( id, focus ) {
			each( tabs, function ( tab ) {
				var on = tab.getAttribute( 'data-id' ) === id;
				tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				tab.tabIndex = on ? 0 : -1;
				var panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
				if ( panel ) {
					panel.hidden = ! on;
				}
				if ( on && focus ) {
					tab.focus();
				}
			} );
			if ( window.history && history.replaceState ) {
				var url = new URL( window.location.href );
				url.searchParams.set( 'connection', id );
				url.hash = '';
				history.replaceState( null, '', url.toString() );
			}
		}
		each( tabs, function ( tab, index ) {
			tab.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				select( tab.getAttribute( 'data-id' ), false );
			} );
			tab.addEventListener( 'keydown', function ( e ) {
				var next = null;
				if ( 'ArrowRight' === e.key ) {
					next = tabs[ ( index + 1 ) % tabs.length ];
				} else if ( 'ArrowLeft' === e.key ) {
					next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
				} else if ( 'Home' === e.key ) {
					next = tabs[ 0 ];
				} else if ( 'End' === e.key ) {
					next = tabs[ tabs.length - 1 ];
				}
				if ( next ) {
					e.preventDefault();
					select( next.getAttribute( 'data-id' ), true );
				}
			} );
		} );
		select( group.getAttribute( 'data-selected' ) || tabs[ 0 ].getAttribute( 'data-id' ), false );
	} );

	/* Status: one request per connection, one after the other, so a slow one blocks nothing else. */
	function setText( root, field, text ) {
		each( root.querySelectorAll( '[data-fc="' + field + '"]' ), function ( el ) {
			el.textContent = text;
		} );
	}

	function apply( data ) {
		each( document.querySelectorAll( '[data-fc-conn="' + data.id + '"]' ), function ( row ) {
			var state = row.querySelector( '[data-fc=state]' );
			if ( state ) {
				state.className = 'fc-state fc-state-' + data.state;
				state.textContent = '';
				var sym = document.createElement( 'span' );
				sym.setAttribute( 'aria-hidden', 'true' );
				sym.textContent = data.symbol;
				state.appendChild( sym );
				state.appendChild( document.createTextNode( ' ' + data.label ) );
			}
			setText( row, 'detail', data.detail );
			setText( row, 'error', data.error );
			setText( row, 'blocked', data.blocked );
			setText( row, 'adopted', data.adopted );
			var standing = row.querySelector( '[data-fc=standing]' );
			if ( standing ) {
				standing.textContent = '';
				if ( null !== data.standing.percent ) {
					var bar = document.createElement( 'span' );
					bar.className = 'fc-bar';
					bar.setAttribute( 'role', 'img' );
					bar.setAttribute( 'aria-label', data.standing.text );
					var fill = document.createElement( 'span' );
					fill.className = 'fc-bar-fill fc-bar-' + data.standing.kind;
					fill.style.width = data.standing.percent + '%';
					bar.appendChild( fill );
					standing.appendChild( bar );
					standing.appendChild( document.createElement( 'br' ) );
				}
				var text = document.createElement( 'span' );
				text.className = 'fc-standing fc-standing-' + data.standing.kind;
				text.textContent = data.standing.text;
				standing.appendChild( text );
			}
			row.setAttribute( 'data-fc-checked', String( Math.floor( Date.now() / 1000 ) ) );
		} );
		var panel = document.getElementById( 'fc-panel-' + data.id );
		if ( panel && data.verdict ) {
			each( panel.querySelectorAll( '[data-fc=verdict]' ), function ( el ) {
				el.className = 'fc-starts-' + ( data.verdict.ok ? 'ok' : 'bad' );
				el.textContent = ( data.verdict.ok ? '✓ ' : '✗ ' ) + data.verdict.text;
			} );
		}
		if ( panel && data.starts ) {
			var box = panel.querySelector( '[data-fc=starts]' );
			if ( box ) {
				box.textContent = '';
				data.starts.forEach( function ( line ) {
					var p = document.createElement( 'p' );
					p.className = 'fc-starts fc-starts-' + line[0];
					p.textContent = line[1];
					box.appendChild( p );
				} );
			}
			var hidden = panel.querySelector( 'input[name=action][value=anh_nd_connection_openhands_init]' );
			if ( hidden && hidden.form ) {
				var submit = hidden.form.querySelector( '[type=submit]' );
				if ( submit ) {
					submit.disabled = !! data.starts_blocked;
				}
			}
		}
		each( document.querySelectorAll( '[data-fc-tabstate="' + data.id + '"]' ), function ( el ) {
			el.className = 'fc-state fc-state-' + data.state;
			el.title = data.error;
			el.textContent = '';
			var sym = document.createElement( 'span' );
			sym.setAttribute( 'aria-hidden', 'true' );
			sym.textContent = data.symbol;
			el.appendChild( sym );
			el.appendChild( document.createTextNode( ' ' + data.label ) );
		} );
	}

	function check( id, force ) {
		var body = new FormData();
		body.append( 'action', 'anh_nd_connection_status' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'id', id );
		if ( force ) {
			body.append( 'force', '1' );
		}
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( json ) {
				if ( json && json.success ) {
					apply( json.data );
				}
			} )
			.catch( function () {} );
	}

	function sequence( ids, force ) {
		var note = document.getElementById( 'fc-check-note' );
		return ids.reduce( function ( chain, id ) {
			return chain.then( function () {
				if ( note ) {
					note.textContent = cfg.checking;
				}
				return check( id, force );
			} );
		}, Promise.resolve() ).then( function () {
			if ( note ) {
				note.textContent = '';
			}
		} );
	}

	/* First start of OpenHands: asks for one short step after the other. The server remembers how far
	   it is, so reloading the page goes on and never starts a second session. */
	function start( box, begin ) {
		var bar = box.querySelector( 'progress' );
		var text = box.querySelector( '[role=status]' );
		var misses = 0;
		function step( id ) {
			var body = new FormData();
			body.append( 'action', 'anh_nd_openhands_start' );
			body.append( 'nonce', cfg.startNonce );
			if ( id ) {
				body.append( 'begin', '1' );
				body.append( 'id', id );
			}
			fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( json ) {
					if ( ! json || ! json.success ) {
						throw new Error();
					}
					misses = 0;
					if ( ! json.data.running ) {
						window.location.reload();
						return;
					}
					bar.hidden = false;
					bar.value = json.data.step;
					text.className = '';
					text.textContent = json.data.text;
					setTimeout( step, 3000 );
				} )
				.catch( function () {
					misses += 1;
					if ( misses < 5 ) {
						setTimeout( step, 5000 );
					} else {
						text.className = 'fc-starts-bad';
						text.textContent = cfg.failed;
					}
				} );
		}
		step( begin );
	}

	each( document.querySelectorAll( '[data-fc-start=running]' ), function ( box ) {
		start( box, '' );
	} );

	each( document.querySelectorAll( 'form[data-fc-begin]' ), function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			var panel = form.closest( '.fc-panel' );
			var box = panel && panel.querySelector( '[data-fc-start]' );
			if ( ! box ) {
				return; // Without the box the form does it.
			}
			e.preventDefault();
			each( form.querySelectorAll( '[type=submit]' ), function ( button ) {
				button.disabled = true;
			} );
			start( box, form.getAttribute( 'data-fc-begin' ) );
			box.scrollIntoView( { block: 'center' } );
		} );
	} );

	/* A paid action: a double click must not send it twice. */
	each( document.querySelectorAll( 'form[data-fc-once]' ), function ( form ) {
		var sent = false;
		form.addEventListener( 'submit', function ( e ) {
			if ( sent ) {
				e.preventDefault();
			}
			sent = true;
		} );
		window.addEventListener( 'pageshow', function () {
			sent = false;
		} );
	} );

	each( document.querySelectorAll( '.fc-check' ), function ( button ) {
		button.addEventListener( 'click', function () {
			button.disabled = true;
			sequence( [ button.getAttribute( 'data-id' ) ], true ).then( function () {
				button.disabled = false;
			} );
		} );
	} );

	var all = document.getElementById( 'fc-check-all' );
	var rows = document.querySelectorAll( 'tr[data-fc-conn]' );
	var ids = Array.prototype.map.call( rows, function ( row ) {
		return row.getAttribute( 'data-fc-conn' );
	} );
	if ( all ) {
		all.addEventListener( 'click', function () {
			all.disabled = true;
			sequence( ids, true ).then( function () {
				all.disabled = false;
			} );
		} );
	}

	/* When the page opens, refresh what is older than a minute (the page itself shows the stored state). */
	var now = Math.floor( Date.now() / 1000 );
	var stale = [];
	each( rows, function ( row ) {
		if ( now - parseInt( row.getAttribute( 'data-fc-checked' ) || '0', 10 ) > 60 ) {
			stale.push( row.getAttribute( 'data-fc-conn' ) );
		}
	} );
	if ( ! rows.length ) {
		/* Not on the overview: refresh the states shown in the tab titles. */
		each( document.querySelectorAll( '[data-fc-tabstate]' ), function ( el ) {
			stale.push( el.getAttribute( 'data-fc-tabstate' ) );
		} );
	}
	sequence( stale, false );
}() );
