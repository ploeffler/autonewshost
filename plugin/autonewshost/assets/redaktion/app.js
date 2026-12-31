/* Frame of the newsroom workspace: navigation, choice of the newsroom, messages, current area. */
( function ( wp, api ) {
	/* How the account menu offers the installation as an app: a button where the browser offers it,
	   otherwise a short instruction, or a note that the address is not trusted. */
	function installHint( env ) {
		if ( env.standalone || env.done ) {
			return '';
		}
		if ( ! env.secure ) {
			return 'insecure';
		}
		if ( env.prompt ) {
			return 'button';
		}
		return env.ios ? 'ios' : 'menu';
	}

	/* Only for the test with Node: the rule above without a browser. */
	if ( typeof module !== 'undefined' ) {
		module.exports = { installHint };
		return;
	}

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

	/* Whether the page already runs as the app. */
	function isInstalled() {
		return ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || window.navigator.standalone === true;
	}

	/* iPads from 13 report a Mac; they install only through the share menu. */
	function isIos() {
		return /iPad|iPhone|iPod/.test( window.navigator.userAgent ) || ( 'MacIntel' === window.navigator.platform && window.navigator.maxTouchPoints > 1 );
	}

	/* The browser offers the installation once; iPhones only have their share menu. */
	function useInstall() {
		const [ offer, setOffer ] = useState( null );
		const [ installed, setInstalled ] = useState( isInstalled );
		const [ asked, setAsked ] = useState( false );
		useEffect( () => {
			const offered = ( event ) => {
				// Without this the browser shows its own hint and the button would do nothing.
				event.preventDefault();
				setOffer( event );
			};
			const done = () => {
				setOffer( null );
				setInstalled( true );
			};
			window.addEventListener( 'beforeinstallprompt', offered );
			window.addEventListener( 'appinstalled', done );
			return () => {
				window.removeEventListener( 'beforeinstallprompt', offered );
				window.removeEventListener( 'appinstalled', done );
			};
		}, [] );
		// The browser offers the installation once: afterwards the button has nothing left to do.
		return {
			offer,
			installed,
			asked,
			used: () => {
				setOffer( null );
				setAsked( true );
			},
		};
	}

	function Install( { offer, installed, asked, used } ) {
		const kind = installHint( { standalone: installed, done: asked, secure: window.isSecureContext !== false, prompt: offer, ios: isIos() } );
		if ( ! kind ) {
			return null;
		}
		if ( 'button' === kind ) {
			return el(
				'button',
				{
					type: 'button',
					onClick: () => {
						offer.prompt();
						used();
					},
				},
				__( 'Install as an app', 'autonewshost' )
			);
		}
		const text = {
			ios: __( 'To install: tap “Share” and then “Add to Home Screen”.', 'autonewshost' ),
			menu: __( 'To install: choose “Install app” or “Add to Home Screen” in the browser menu.', 'autonewshost' ),
			insecure: __( 'Installing as an app needs a trusted HTTPS address.', 'autonewshost' ),
		}[ kind ];
		return el(
			'p',
			{ className: 'anh-r-install' },
			text,
			'insecure' === kind && el( 'a', { href: settings.links.install }, __( 'Guide', 'autonewshost' ) )
		);
	}

	function Account() {
		const { links } = settings;
		const install = useInstall();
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
				el( 'a', { href: links.logout }, __( 'Log out', 'autonewshost' ) ),
				el( Install, install )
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
