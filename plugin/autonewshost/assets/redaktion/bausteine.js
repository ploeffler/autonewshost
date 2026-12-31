/*
 * Shared parts of the newsroom workspace, as window.anhRedaktion. No build step.
 *
 * An area registers one component:
 *
 *   anhRedaktion.register( 'heute', function ( props ) { … } );
 *
 *   props.newsroom   id of the chosen newsroom, 0 if there is none
 *   props.newsrooms  the newsrooms of the user: [ { id, name } ]
 *   props.path       parts of the address after the area: '#/sendungen/12/folgen' is [ '12', 'folgen' ]
 *
 * and can use:
 *
 *   can( 'anh_…' )             whether the user has a right (only to hide things, the server decides)
 *   link( 'sendungen', 12 )    address inside the workspace, for href
 *   go( 'sendungen', 12 )      opens such an address
 *   setCount( 'heute', 3 )     number next to the entry in the navigation, 0 removes it
 *   notify( text, 'error' )    message at the top; status 'success' (default), 'info', 'warning', 'error'
 *   useData( path )            GET of a REST path: { data, total, pages, loading, error, reload }
 *   Header, List, Form, Loading, Failure   components, described below
 *   Working( { running } ), Running         a hint field with the symbol for work in the background
 *   isWorking( state )                     whether an order at fal is still being worked on
 *   TelegramTest                           button below a field for a Telegram chat, in telegram-test.js
 *   Omitted, Skipped                       why a selection or an episode had no story
 *   Waits( { job, reload } )               what an episode waits for: start pictures, own videos or the avatar service
 *   skipReason( cause, needs )             the cause of a skipped episode as text
 *
 * Data changes go through wp.apiFetch( { path, method: 'POST', data } ).
 */
( function ( wp ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl, Spinner, TextareaControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const settings = window.anhRedaktionSettings;

	/* A value that components can watch. */
	function createStore( value ) {
		const watchers = new Set();
		return {
			get: () => value,
			set( next ) {
				value = next;
				watchers.forEach( ( watcher ) => watcher( value ) );
			},
			use() {
				const [ current, setCurrent ] = useState( value );
				useEffect( () => {
					setCurrent( value );
					watchers.add( setCurrent );
					return () => watchers.delete( setCurrent );
				}, [] );
				return current;
			},
		};
	}

	const areas = {};
	const counts = createStore( {} );
	const messages = createStore( [] );
	let lastMessage = 0;

	function dismiss( id ) {
		messages.set( messages.get().filter( ( message ) => message.id !== id ) );
	}

	function notify( text, status = 'success' ) {
		const id = ++lastMessage;
		messages.set( [ ...messages.get().filter( ( message ) => message.text !== text ), { id, text, status } ] );
		// Errors stay until they are closed.
		if ( status === 'success' || status === 'info' ) {
			setTimeout( () => dismiss( id ), 6000 );
		}
	}

	function setCount( area, count ) {
		if ( ( counts.get()[ area ] || 0 ) !== count ) {
			counts.set( { ...counts.get(), [ area ]: count } );
		}
	}

	function link( ...parts ) {
		return '#/' + parts.map( encodeURIComponent ).join( '/' );
	}

	function go( ...parts ) {
		window.location.hash = link( ...parts );
	}

	async function load( path, signal ) {
		const request = () => wp.apiFetch( { path, parse: false, signal } );
		let response;
		try {
			response = await request();
		} catch ( error ) {
			if ( ! ( error instanceof window.Response ) ) {
				throw error;
			}
			// Unparsed requests do not renew an expired nonce and give no error text; this one does.
			await wp.apiFetch( { path, signal } );
			response = await request();
		}
		return {
			data: await response.json(),
			total: Number( response.headers.get( 'X-WP-Total' ) ) || 0,
			pages: Number( response.headers.get( 'X-WP-TotalPages' ) ) || 0,
		};
	}

	/* Loads a REST path; an empty path loads nothing. Data of another path is never shown. */
	function useData( path ) {
		const nothing = { data: null, total: 0, pages: 0, error: null };
		const [ state, setState ] = useState( { ...nothing, path } );
		const [ round, setRound ] = useState( 0 );
		useEffect( () => {
			if ( ! path ) {
				return undefined;
			}
			const controller = new window.AbortController();
			const finish = ( result ) => {
				if ( ! controller.signal.aborted ) {
					setState( { ...nothing, ...result, path, round } );
				}
			};
			load( path, controller.signal ).then( finish, ( error ) => finish( { error } ) );
			return () => controller.abort();
		}, [ path, round ] );
		const current = state.path === path ? state : nothing;
		return {
			data: current.data,
			total: current.total,
			pages: current.pages,
			error: current.error,
			loading: Boolean( path ) && ( state.path !== path || state.round !== round ),
			reload: () => setRound( ( value ) => value + 1 ),
		};
	}

	function Loading() {
		return el( 'p', { className: 'anh-r-loading', role: 'status' }, el( Spinner ), __( 'Loading …', 'autonewshost' ) );
	}

	/* States of an order at fal that are still being worked on in the background. */
	const OPEN_STATES = [ 'queued', 'sending', 'running', 'ready', 'storing' ];
	const isWorking = ( state ) => OPEN_STATES.includes( state );

	/* The symbol for work in the background. It is decoration and stays out of what a screen reader reads. */
	function Running() {
		return el( Spinner, { className: 'anh-r-running', 'aria-hidden': 'true' } );
	}

	/*
	 * Working( { running, error, className } ): the hint field with the text as children and, while the job
	 * runs in the background, the animated symbol in front of it. The text is the only content of the status
	 * region, so a screen reader reads it again only when the text itself changes, not with every look.
	 */
	function Working( { running, error, className, children } ) {
		return el(
			'p',
			{ className: [ 'anh-r-note', error && 'is-error', running && 'is-working', className ].filter( Boolean ).join( ' ' ), role: 'status' },
			running && el( Running ),
			el( 'span', null, children )
		);
	}

	/* Failure( { error, retry } ): what went wrong, with a way on. */
	function Failure( { error, retry } ) {
		const status = error && error.data && error.data.status;
		// Older versions of wp-api-fetch pass on the failed attempt to renew the nonce as it is.
		const noNonce = error instanceof window.Response && error.url.includes( 'admin-ajax.php' );
		const signedOut = status === 401 || noNonce || ( error && error.code === 'rest_cookie_invalid_nonce' );
		let text = ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
		if ( signedOut ) {
			text = __( 'You are no longer logged in.', 'autonewshost' );
		}
		return el(
			'div',
			{ className: 'anh-r-note is-error', role: 'alert' },
			el( 'p', null, text ),
			signedOut && el( Button, { variant: 'secondary', onClick: () => window.location.reload() }, __( 'Log in', 'autonewshost' ) ),
			! signedOut && retry && el( Button, { variant: 'secondary', onClick: retry }, __( 'Try again', 'autonewshost' ) )
		);
	}

	/* Header( { title, intro, back: { href, label }, children } ): top of a page, children are its buttons. */
	function Header( { title, intro, back, children } ) {
		return el(
			'header',
			{ className: 'anh-r-top' },
			el(
				'div',
				null,
				back && el( 'a', { className: 'anh-r-back', href: back.href }, back.label ),
				el( 'h1', { tabIndex: -1 }, title ),
				intro && el( 'p', { className: 'anh-r-sub' }, intro )
			),
			children && el( 'div', { className: 'anh-r-actions' }, children )
		);
	}

	/*
	 * List( { label, columns, rows, href, empty, page, pages, onPage } )
	 *
	 * columns: [ { key, label, render( row ) } ], the first one names the row; rows need an id.
	 * href( row ): address of a row. On a phone every row becomes a block with labelled values.
	 */
	function List( { label, columns, rows, href, empty, page = 1, pages = 1, onPage } ) {
		if ( ! rows.length && page === 1 ) {
			return el( 'p', { className: 'anh-r-empty' }, empty || __( 'Nothing here yet.', 'autonewshost' ) );
		}
		const value = ( column, row ) => ( column.render ? column.render( row ) : row[ column.key ] );
		return el(
			wp.element.Fragment,
			null,
			el(
				'table',
				{ className: 'anh-r-list', 'aria-label': label },
				el( 'thead', null, el( 'tr', null, columns.map( ( column ) => el( 'th', { key: column.key, scope: 'col' }, column.label ) ) ) ),
				el(
					'tbody',
					null,
					rows.map( ( row ) =>
						el(
							'tr',
							{ key: row.id },
							columns.map( ( column, index ) =>
								index === 0
									? el( 'th', { key: column.key, scope: 'row' }, href ? el( 'a', { href: href( row ) }, value( column, row ) ) : value( column, row ) )
									: el( 'td', { key: column.key, 'data-label': column.label }, value( column, row ) )
							)
						)
					)
				)
			),
			pages > 1 &&
				el(
					'nav',
					{ className: 'anh-r-pages', 'aria-label': __( 'Pages', 'autonewshost' ) },
					el( Button, { variant: 'secondary', disabled: page <= 1, onClick: () => onPage( page - 1 ) }, __( 'Previous', 'autonewshost' ) ),
					/* translators: 1: current page, 2: number of pages. */
					el( 'span', null, sprintf( __( 'Page %1$d of %2$d', 'autonewshost' ), page, pages ) ),
					el( Button, { variant: 'secondary', disabled: page >= pages, onClick: () => onPage( page + 1 ) }, __( 'Next', 'autonewshost' ) )
				)
		);
	}

	function Field( { field, value, error, onChange } ) {
		const props = {
			label: field.label,
			help: error || field.help,
			className: error ? 'anh-r-field is-invalid' : 'anh-r-field',
			required: field.required,
			disabled: field.disabled,
			onChange,
			__nextHasNoMarginBottom: true,
		};
		if ( field.type === 'checkbox' ) {
			return el( CheckboxControl, { ...props, checked: Boolean( value ) } );
		}
		if ( field.type === 'textarea' ) {
			return el( TextareaControl, { ...props, rows: field.rows || 4, value: value ?? '' } );
		}
		if ( field.type === 'select' ) {
			return el( SelectControl, { ...props, options: field.options, value: value ?? '', __next40pxDefaultSize: true } );
		}
		return el( TextControl, { ...props, type: field.type || 'text', min: field.min, max: field.max, step: field.step, value: value ?? '', __next40pxDefaultSize: true } );
	}

	/*
	 * Form( { fields, values, onChange, onSave, submit } )
	 *
	 * fields: [ { name, label, type, help, required, disabled, options, min, max, step, rows, after } ] with
	 * type text (default), textarea, select, checkbox or any type of <input>; `after` is shown below the field;
	 * it can be a function( value, change ), where change( value ) sets the field.
	 * values: what the form starts with; give the form a key to start it again with others.
	 * onChange( { name: value } ): with it the values belong to the caller, who passes the changed ones.
	 * onSave( values ) returns a promise; a REST error is shown at the fields it names.
	 */
	function Form( { fields, values: initial, onChange, onSave, submit } ) {
		const [ own, setOwn ] = useState( initial || {} );
		const values = onChange ? initial : own;
		const change = onChange || ( ( changed ) => setOwn( ( before ) => ( { ...before, ...changed } ) ) );
		const [ error, setError ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const wrong = ( error && error.data && error.data.params ) || {};

		async function save( event ) {
			event.preventDefault();
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				await onSave( values );
				notify( __( 'Saved.', 'autonewshost' ) );
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		}

		return el(
			'form',
			{ className: 'anh-r-form', onSubmit: save },
			error && el( Failure, { error } ),
			fields.map( ( field ) =>
				el(
					Fragment,
					{ key: field.name },
					el( Field, { field, value: values[ field.name ], error: wrong[ field.name ], onChange: ( value ) => change( { [ field.name ]: value } ) } ),
					typeof field.after === 'function' ? field.after( values[ field.name ], ( value ) => change( { [ field.name ]: value } ) ) : field.after
				)
			),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', type: 'submit', isBusy: busy, 'aria-disabled': busy }, submit || __( 'Save', 'autonewshost' ) ) )
		);
	}

	/* An episode that waits for start pictures: which ones, and the two ways on. */
	function MissingPictures( { job, reload } ) {
		const [ busy, setBusy ] = useState( false );
		const scenes = {
			total: __( 'Wide view', 'autonewshost' ),
			desk: __( 'Desk', 'autonewshost' ),
			screen: __( 'Desk with screen', 'autonewshost' ),
			pair: __( 'Desk for two', 'autonewshost' ),
			talk: __( 'Conversation', 'autonewshost' ),
			round: __( 'Discussion round', 'autonewshost' ),
			close: __( 'Close view', 'autonewshost' ),
			breaking: __( 'Breaking news', 'autonewshost' ),
		};
		if ( ! job.start.length ) {
			return __( 'All start pictures are there now. The work goes on with the next background run.', 'autonewshost' );
		}
		async function portrait() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			try {
				await wp.apiFetch( { path: '/autonewshost/v1/startbilder/folgen/' + job.episode_id, method: 'POST' } );
				notify( __( 'This episode is made with the portrait.', 'autonewshost' ) );
				reload();
			} catch ( error ) {
				notify( error.message || __( 'Something went wrong.', 'autonewshost' ), 'error' );
			}
			setBusy( false );
		}
		return el(
			'div',
			{ style: { display: 'flex', flexDirection: 'column', gap: '10px' } },
			el( 'span', null, __( 'The video waits, because start pictures are missing:', 'autonewshost' ) ),
			el(
				'ul',
				{ style: { margin: 0, paddingLeft: '20px' } },
				job.start.map( ( { key, name, scene, format } ) => el( 'li', { key }, [ name, scenes[ scene ] || scene, format === 'portrait' ? '9:16' : '16:9' ].join( ', ' ) ) )
			),
			( job.can.pictures || job.can.portrait ) && el(
				'div',
				{ className: 'anh-r-actions' },
				job.can.pictures && el( Button, { variant: 'primary', href: link( 'startbilder', job.show_id ) }, __( 'Add the pictures', 'autonewshost' ) ),
				job.can.portrait && el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: portrait }, __( 'Make this episode with the portrait', 'autonewshost' ) )
			)
		);
	}

	/* An episode that waits for own videos: why each cannot be used, and where to change that. */
	function MissingVideos( { job } ) {
		if ( ! job.videos.length ) {
			return job.refused || __( 'All own videos can be used now. The work goes on with the next background run.', 'autonewshost' );
		}
		const planned = job.type === 'episode';
		return el(
			'div',
			{ style: { display: 'flex', flexDirection: 'column', gap: '10px' } },
			el( 'span', null, planned ? __( 'The episode waits for own videos of the show:', 'autonewshost' ) : __( 'The production waits for own videos of the episode:', 'autonewshost' ) ),
			el(
				'ul',
				{ style: { margin: 0, paddingLeft: '20px' } },
				job.videos.map( ( video, index ) => el(
					'li',
					{ key: index },
					video.message,
					video.reason !== 'anh_video_missing' && el( Fragment, null, ' ', el( 'a', { href: link( 'videos', video.id ) }, __( 'Open the video', 'autonewshost' ) ) )
				) )
			),
			el(
				'span',
				null,
				planned
					? el( 'a', { href: link( 'sendungen', job.show_id ) }, __( 'Change the videos of the show', 'autonewshost' ) )
					: __( 'It goes on by itself as soon as they can be used. Or withdraw the approval and take them out of the episode.', 'autonewshost' )
			)
		);
	}

	/* An episode that waits because the avatar service lacks something for it. */
	function MissingAvatar( { job } ) {
		const { what, name } = job.avatar;
		const lines = {
			/* translators: %s: name of a presenter. */
			voice: name && __( 'The video waits, because %s has no voice of their own at the avatar service. An administrator chooses one in the WordPress admin under Connections, “Avatar service: use and limit”.', 'autonewshost' ),
			/* translators: %s: name of a presenter. */
			picture: name && __( 'The video waits, because %s has no picture of their own. Choose one on their page in the team.', 'autonewshost' ),
			price: __( 'The video waits, because the price of the speech is missing. An administrator enters it in the WordPress admin under Connections, “Avatar service: use and limit”.', 'autonewshost' ),
		};
		const line = lines[ what ] || __( 'The video waits, because the avatar service has no voice or no picture for somebody.', 'autonewshost' );
		return [ sprintf( line, name ), __( 'It goes on by itself after that.', 'autonewshost' ) ].join( ' ' );
	}

	/* Waits( { job, reload } ): what a job with `start`, `videos` or `avatar` waits for, and the ways on. */
	function Waits( { job, reload } ) {
		if ( job.avatar ) {
			return el( MissingAvatar, { job } );
		}
		return el( job.start ? MissingPictures : MissingVideos, { job, reload } );
	}

	/* Why there was no episode: codes of the log. */
	const CAUSES = {
		no_focus: __( 'no focus topic is chosen', 'autonewshost' ),
		no_story_focus: __( 'no usable story on the focus topic', 'autonewshost' ),
		no_story_media: __( 'no usable story that several media report on', 'autonewshost' ),
		no_story_corroborated: __( 'no usable story that rests on more than a single source', 'autonewshost' ),
		no_story_positions: __( 'no usable story on which media take different positions', 'autonewshost' ),
		no_story: __( 'no usable story', 'autonewshost' ),
		no_text: __( 'too little checked material for a text', 'autonewshost' ),
		type_language: __( 'this show type does not know the language of the show yet', 'autonewshost' ),
		no_ai: __( 'the AI did not answer for two days', 'autonewshost' ),
		/* translators: %d: number of presenters, at least 2. */
		'missing: presenters': __( 'there were not %d active presenters', 'autonewshost' ),
		/* translators: %d: number of voices, at least 2. */
		'missing: voices': __( 'there were not %d different voices', 'autonewshost' ),
		'missing: own video': __( 'an own video of the show could not be used', 'autonewshost' ),
	};

	/* Empty for a cause without a text. */
	function skipReason( cause, needs ) {
		if ( String( cause ).startsWith( 'limit: ' ) ) {
			return __( 'a limit of the show was reached', 'autonewshost' );
		}
		return Object.hasOwn( CAUSES, cause ) ? sprintf( CAUSES[ cause ], needs ) : '';
	}

	/* How many stories were left out for one reason: Selection\Reason and Coverage\Summary. */
	const OMISSIONS = {
		/* translators: %d: number of stories. */
		rating: ( count ) => _n( '%d below the minimum rating', '%d below the minimum rating', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		special_rating: ( count ) => _n( '%d contradictory or not verifiable', '%d contradictory or not verifiable', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		section: ( count ) => _n( '%d in a section that is not chosen', '%d in sections that are not chosen', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		language: ( count ) => _n( '%d in another language', '%d in another language', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		outdated: ( count ) => _n( '%d without news in the period of the show', '%d without news in the period of the show', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		not_breaking: ( count ) => _n( '%d that is not breaking news', '%d that are not breaking news', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		already_sent: ( count ) => _n( '%d already reported', '%d already reported', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		editorial_false: ( count ) => _n( '%d with a statement judged as wrong', '%d with a statement judged as wrong', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		blocked_term: ( count ) => _n( '%d with a blocked term', '%d with a blocked term', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		blocked_source: ( count ) => _n( '%d with too little evidence without blocked sources', '%d with too little evidence without blocked sources', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		focus: ( count ) => _n( '%d outside the focus topic', '%d outside the focus topic', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		few_media: ( count ) => _n( '%d reported by too few outlets', '%d reported by too few outlets', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		no_positions: ( count ) => _n( '%d without different positions', '%d without different positions', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		max_items: ( count ) => _n( '%d beyond the highest number of stories', '%d beyond the highest number of stories', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		too_long: ( count ) => _n( '%d too long for the show', '%d too long for the show', count, 'autonewshost' ),
		/* translators: %d: number of stories. */
		chosen: ( count ) => _n( '%d chosen, but without enough material for a text', '%d chosen, but without enough material for a text', count, 'autonewshost' ),
	};
	/* translators: %d: number of stories. */
	const otherOmission = ( count ) => _n( '%d for another reason', '%d for another reason', count, 'autonewshost' );

	/* The profile is always that of the chosen newsroom, so the right one is chosen first. */
	function openProfile( newsroom ) {
		try {
			if ( newsroom && window.localStorage.getItem( 'anh-redaktion-newsroom' ) !== String( newsroom ) ) {
				window.localStorage.setItem( 'anh-redaktion-newsroom', newsroom );
				// After the browser has followed the link.
				setTimeout( () => window.location.reload() );
			}
		} catch ( error ) {
			// Storage is blocked: the profile of the first newsroom opens.
		}
	}

	/*
	 * Omitted( { selection, show, newsroom, children } ): the numbers of Coverage\Summary with links to the
	 * settings that decided; children are further links.
	 */
	function Omitted( { selection, show, newsroom, children } ) {
		const { checked, reasons, waiting, cut, own_sections: own } = selection;
		const has = ( ...codes ) => reasons.some( ( reason ) => codes.includes( reason.code ) );
		const parts = reasons.map( ( { code, count } ) => sprintf( ( Object.hasOwn( OMISSIONS, code ) ? OMISSIONS[ code ] : otherOmission )( count ), count ) );
		const lines = [
			checked
				/* translators: 1: number of stories, 2: list such as "6 below the minimum rating, 5 already reported". */
				? sprintf( _n( '%1$d checked story: %2$s.', '%1$d checked stories: %2$s.', checked, 'autonewshost' ), checked, parts.join( ', ' ) )
				: __( 'There was no checked story in the period of the show.', 'autonewshost' ),
			/* translators: %d: number of stories. */
			waiting > 0 && sprintf( _n( '%d story had no checked post yet.', '%d stories had no checked post yet.', waiting, 'autonewshost' ), waiting ),
			/* translators: %d: number of stories. */
			cut > 0 && sprintf( _n( '%d more story is not counted here.', '%d more stories are not counted here.', cut, 'autonewshost' ), cut ),
			has( 'rating' ) && __( 'Several sources count only if their full text was loaded. For feeds with teasers, switch that on at the source.', 'autonewshost' ),
		].filter( Boolean );
		return el(
			'div',
			{ className: 'anh-r-omitted' },
			lines.map( ( line ) => el( 'p', { key: line }, line ) ),
			el(
				'p',
				{ className: 'anh-r-links' },
				has( 'section' ) && ! own && el( 'a', { href: link( 'redaktion', 'profil' ), onClick: () => openProfile( newsroom ) }, __( 'Choose sections in the profile', 'autonewshost' ) ),
				has( 'section' ) && own && el( 'a', { href: link( 'sendungen', show ) }, __( 'Change the sections of the show', 'autonewshost' ) ),
				has( 'rating', 'special_rating' ) && el( 'a', { href: link( 'sendungen', show ) }, __( 'Change the minimum rating of the show', 'autonewshost' ) ),
				children
			)
		);
	}

	/* Skipped( { episode } ): why an episode was skipped; needs the fields id, show_id and why. */
	function Skipped( { episode } ) {
		const { cause, needs, newsroom_id: newsroom, selection } = episode.why;
		const text = skipReason( cause, needs );
		return el(
			Fragment,
			null,
			/* translators: %s: reason why an episode was skipped. */
			text && el( 'p', null, sprintf( __( 'Skipped: %s', 'autonewshost' ), text ) ),
			selection && el( Omitted, { selection, show: episode.show_id, newsroom }, el( 'a', { href: link( 'meldungen', 'sendung', episode.id ) }, __( 'All stories with their reasons', 'autonewshost' ) ) ),
			! selection && ! text && el( 'p', null, __( 'The reasons are not stored for this episode.', 'autonewshost' ) )
		);
	}

	/* The choice for new sources, as a field of Form; it starts ticked. */
	const ARTICLE_TEXT = {
		name: 'fulltext',
		label: __( 'Load the article text from the linked page when the feed only has teasers', 'autonewshost' ),
		help: __( 'Recommended, because shows need enough text. Each run loads a limited number of article pages, so many sources take a while.', 'autonewshost' ),
		type: 'checkbox',
	};

	window.anhRedaktion = {
		register( area, component ) {
			areas[ area ] = component;
		},
		can: ( capability ) => settings.can.includes( capability ),
		link,
		go,
		setCount,
		notify,
		useData,
		Header,
		List,
		Form,
		Loading,
		Failure,
		Omitted,
		Skipped,
		Waits,
		Working,
		Running,
		isWorking,
		TelegramTest: window.anhTelegramTest,
		skipReason,
		ARTICLE_TEXT,
		// For app.js only.
		frame: { areas, counts, messages, dismiss, settings },
	};
}( window.wp ) );
