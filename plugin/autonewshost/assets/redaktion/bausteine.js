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
 *
 * Data changes go through wp.apiFetch( { path, method: 'POST', data } ).
 */
( function ( wp ) {
	const { createElement: el, useEffect, useState } = wp.element;
	const { Button, CheckboxControl, SelectControl, Spinner, TextareaControl, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;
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
	 * Form( { fields, values, onSave, submit } )
	 *
	 * fields: [ { name, label, type, help, required, disabled, options, min, max, step, rows } ] with
	 * type text (default), textarea, select, checkbox or any type of <input>.
	 * values: what the form starts with; give the form a key to start it again with others.
	 * onSave( values ) returns a promise; a REST error is shown at the fields it names.
	 */
	function Form( { fields, values: initial, onSave, submit } ) {
		const [ values, setValues ] = useState( initial || {} );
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
				el( Field, {
					key: field.name,
					field,
					value: values[ field.name ],
					error: wrong[ field.name ],
					onChange: ( value ) => setValues( ( before ) => ( { ...before, [ field.name ]: value } ) ),
				} )
			),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', type: 'submit', isBusy: busy, 'aria-disabled': busy }, submit || __( 'Save', 'autonewshost' ) ) )
		);
	}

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
		// For app.js only.
		frame: { areas, counts, messages, dismiss, settings },
	};
}( window.wp ) );
