/* Frame of the newsroom workspace: navigation, choice of the newsroom, messages, current area. */
( function ( wp, api ) {
	const { Component, createElement: el, createRoot, useEffect, useRef, useState } = wp.element;
	const { Notice, SelectControl } = wp.components;
	const { __ } = wp.i18n;
	const { areas, counts, messages, dismiss, settings } = api.frame;
	const STORED = 'anh-redaktion-newsroom';

	/* '#/sendungen/12' is { area: 'sendungen', path: [ '12' ] }; anything unknown is the first area. */
	function route() {
		let parts;
		try {
			parts = window.location.hash.replace( /^#\/?/, '' ).split( '/' ).filter( Boolean ).map( decodeURIComponent );
		} catch ( error ) {
			parts = [];
		}
		const known = settings.areas.some( ( area ) => area.key === parts[ 0 ] );
		return known ? { area: parts[ 0 ], path: parts.slice( 1 ) } : { area: settings.areas[ 0 ].key, path: [] };
	}

	function useRoute() {
		const [ current, setCurrent ] = useState( route );
		useEffect( () => {
			const update = () => setCurrent( route() );
			window.addEventListener( 'hashchange', update );
			return () => window.removeEventListener( 'hashchange', update );
		}, [] );
		return current;
	}

	function storedNewsroom() {
		let id = 0;
		try {
			id = Number( window.localStorage.getItem( STORED ) );
		} catch ( error ) {
			// Storage is blocked: start with the first one.
		}
		const found = settings.newsrooms.find( ( newsroom ) => newsroom.id === id ) || settings.newsrooms[ 0 ];
		return found ? found.id : 0;
	}

	/* An error in one area leaves the rest usable. */
	class Boundary extends Component {
		constructor( props ) {
			super( props );
			this.state = { error: null };
		}

		static getDerivedStateFromError( error ) {
			return { error };
		}

		render() {
			return this.state.error
				? el( api.Failure, { error: { message: __( 'This area could not be shown.', 'autonewshost' ) }, retry: () => this.setState( { error: null } ) } )
				: this.props.children;
		}
	}

	function Navigation( { current } ) {
		const numbers = counts.use();
		return el(
			'nav',
			{ className: 'anh-r-nav', 'aria-label': __( 'Areas', 'autonewshost' ) },
			settings.areas
				.filter( ( area ) => area.nav )
				.map( ( area ) =>
					el(
						'a',
						{ key: area.key, href: api.link( area.key ), 'aria-current': area.key === current ? 'page' : undefined },
						el( 'span', null, area.title ),
						numbers[ area.key ] > 0 && el( 'span', { className: 'anh-r-count' }, numbers[ area.key ] )
					)
				)
		);
	}

	function Account() {
		const { links } = settings;
		return el(
			'details',
			{ className: 'anh-r-account' },
			el( 'summary', null, settings.user ),
			el(
				'div',
				null,
				! settings.website && el( 'a', { href: links.home }, __( 'View website', 'autonewshost' ) ),
				links.admin && el( 'a', { href: links.admin }, __( 'WordPress admin', 'autonewshost' ) ),
				el( 'a', { href: links.password }, __( 'Change password', 'autonewshost' ) ),
				el( 'a', { href: links.logout }, __( 'Log out', 'autonewshost' ) )
			)
		);
	}

	/* Only with more than one newsroom. */
	function NewsroomChoice( { value, onChange } ) {
		const label = __( 'Newsroom', 'autonewshost' );
		if ( settings.newsrooms.length < 2 ) {
			return null;
		}
		if ( settings.newsrooms.length > 4 ) {
			return el(
				'div',
				{ className: 'anh-r-newsroom' },
				el( SelectControl, {
					label,
					value,
					options: settings.newsrooms.map( ( newsroom ) => ( { value: newsroom.id, label: newsroom.name } ) ),
					onChange: ( id ) => onChange( Number( id ) ),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			);
		}
		return el(
			'div',
			{ className: 'anh-r-newsroom', role: 'group', 'aria-label': label },
			el( 'span', { 'aria-hidden': true }, label ),
			el(
				'div',
				{ className: 'anh-r-choice' },
				settings.newsrooms.map( ( newsroom ) =>
					el( 'button', { key: newsroom.id, type: 'button', 'aria-pressed': newsroom.id === value, onClick: () => onChange( newsroom.id ) }, newsroom.name )
				)
			)
		);
	}

	function Messages() {
		return el(
			'div',
			{ className: 'anh-r-messages' },
			messages.use().map( ( message ) => el( Notice, { key: message.id, status: message.status, onRemove: () => dismiss( message.id ) }, message.text ) )
		);
	}

	function Empty( { title } ) {
		return el( wp.element.Fragment, null, el( api.Header, { title } ), el( 'p', { className: 'anh-r-empty' }, __( 'This area has no content yet.', 'autonewshost' ) ) );
	}

	function App() {
		const { area, path } = useRoute();
		const [ newsroom, setNewsroom ] = useState( storedNewsroom );
		const main = useRef( null );
		const first = useRef( true );
		const title = settings.areas.find( ( entry ) => entry.key === area ).title;
		const address = [ area, ...path ].join( '/' );

		useEffect( () => {
			document.title = title + ' – ' + settings.title;
			if ( first.current ) {
				first.current = false;
				return;
			}
			// A new page: start at the top and tell screen readers.
			window.scrollTo( 0, 0 );
			main.current.focus( { preventScroll: true } );
		}, [ address ] );

		function choose( id ) {
			setNewsroom( id );
			try {
				window.localStorage.setItem( STORED, id );
			} catch ( error ) {
				// Storage is blocked: the choice lasts until the page is closed.
			}
		}

		return el(
			'div',
			{ className: 'anh-r-app' },
			el(
				'div',
				{ className: 'anh-r-side' },
				el( 'div', { className: 'anh-r-brand' }, settings.station ),
				el( Navigation, { current: area } ),
				settings.website && el( 'a', { className: 'anh-r-website', href: settings.links.home }, __( 'View website', 'autonewshost' ) ),
				el( Account )
			),
			el(
				'main',
				{ className: 'anh-r-main', ref: main, tabIndex: -1, 'aria-label': title },
				el( NewsroomChoice, { value: newsroom, onChange: choose } ),
				el( Messages ),
				newsroom
					? el( Boundary, { key: address + '|' + newsroom }, areas[ area ] ? el( areas[ area ], { newsroom, newsrooms: settings.newsrooms, path } ) : el( Empty, { title } ) )
					: el( 'p', { className: 'anh-r-note' }, __( 'You are not assigned to a newsroom yet. Ask an administrator to assign you.', 'autonewshost' ) )
			)
		);
	}

	createRoot( document.getElementById( 'anh-redaktion' ) ).render( el( App ) );
}( window.wp, window.anhRedaktion ) );
