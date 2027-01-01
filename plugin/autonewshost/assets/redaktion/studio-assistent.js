/*
 * Assistant "Create a studio": from the name to the finished studio with all its views.
 *
 *   window.anhStudioAssistent.Wizard( { studio, from, onDone } )
 *     studio  id of a studio to continue, 0 for a new one
 *     from    id of the show it is opened from, 0 for none
 *
 * The wizard writes every step into the studio at once, so an interrupted run is continued by
 * opening the same studio again. Pictures come in by the common import (window.anhBildImport) or
 * from fal, at a price that is shown before the click; nothing is ordered by itself.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, RadioControl, SelectControl, TextControl, TextareaControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Failure, Header, Loading, Working, isWorking, link, go, notify, useData } = api;

	const AREA = 'sendungen';
	const REST = '/autonewshost/v1/sendungen';
	const STUDIOS = REST + '/studios';
	const START = '/autonewshost/v1/startbilder';

	const CSS = `
.anh-w { display: flex; flex-direction: column; gap: 24px; max-width: 900px; }
.anh-w-steps { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 0; padding: 0; list-style: none; color: var(--ink-soft); }
.anh-w-steps li { display: flex; align-items: center; gap: 6px; }
.anh-w-steps .is-here { color: var(--ink); font-weight: 700; }
.anh-w-steps button { background: none; border: 0; padding: 4px 0; min-height: 44px; font: inherit; color: inherit; cursor: pointer; }
.anh-w-steps button[aria-current="step"] { color: var(--ink); font-weight: 700; text-decoration: underline; }
.anh-w-part { display: flex; flex-direction: column; gap: 16px; padding: 18px; border: 1px solid var(--line); border-radius: 14px; }
.anh-w-part > * { max-width: 100%; }
.anh-w-part h2 { margin: 0; }
.anh-w-soft { color: var(--ink-soft); }
.anh-w-note { color: #5b3f00; }
.anh-w-bad { color: #a3160d; font-weight: 600; }
.anh-w-fields { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
.anh-w-picks { display: flex; flex-wrap: wrap; gap: 8px; }
.anh-w-picks .components-button { height: auto; white-space: normal; text-align: left; }
.anh-w-picks .is-chosen { background: var(--active, #f3f6f9); border-color: var(--field); font-weight: 700; }
.anh-w-scene { display: grid; gap: 12px; grid-template-columns: 180px 1fr; align-items: start; padding: 14px 0; border-top: 1px solid var(--line); }
.anh-w-scene:first-of-type { border-top: 0; }
.anh-w-scene img, .anh-w-none { display: block; width: 180px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 10px; background: var(--paper, #edf1f5); }
.anh-w-none { display: flex; align-items: center; justify-content: center; color: var(--ink-soft); font-size: 13px; text-align: center; }
.anh-w-text { display: flex; flex-direction: column; gap: 6px; min-width: 0; overflow-wrap: anywhere; }
.anh-w-text strong { font-weight: 700; }
.anh-w-prompt { white-space: pre-wrap; overflow-wrap: anywhere; font-size: 15px; }
.anh-w details > summary { min-height: 44px; display: flex; align-items: center; color: var(--link); font-weight: 600; cursor: pointer; }
.anh-w details > summary::before { content: "+"; flex: none; width: 20px; }
.anh-w details[open] > summary::before { content: "–"; }
.anh-w .components-base-control__label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-w input[type="color"] { width: 90px; padding: 4px; }
.anh-w textarea { font-size: 16px; line-height: 1.5; }
.anh-w .anh-r-actions .components-button { height: auto; white-space: normal; text-align: left; }
@media (max-width: 782px) {
	.anh-w-scene { grid-template-columns: 1fr; }
	.anh-w-scene img, .anh-w-none { width: 100%; }
}
`;

	const steps = [
		__( 'Basics', 'autonewshost' ),
		__( 'Kind', 'autonewshost' ),
		__( 'Appearance', 'autonewshost' ),
		__( 'Pictures', 'autonewshost' ),
		__( 'Finish', 'autonewshost' ),
	];

	const post = ( path, data = {}, method = 'POST' ) => wp.apiFetch( { path: STUDIOS + path, method, data } );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
	/* translators: %s: amount of money. */
	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), amount.toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ) );
	const select = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	/* Number of an order. crypto.randomUUID() is missing on sites without https. */
	function uuid() {
		const bytes = window.crypto.getRandomValues( new Uint8Array( 16 ) );
		bytes[ 6 ] = ( bytes[ 6 ] % 16 ) + 64;
		bytes[ 8 ] = ( bytes[ 8 ] % 64 ) + 128;
		return Array.from( bytes, ( byte, index ) => ( [ 4, 6, 8, 10 ].includes( index ) ? '-' : '' ) + byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}

	async function copy( text ) {
		try {
			await window.navigator.clipboard.writeText( text );
			notify( __( 'Copied.', 'autonewshost' ) );
		} catch ( error ) {
			notify( __( 'This browser does not copy by itself. Select the text and copy it.', 'autonewshost' ), 'error' );
		}
	}

	/* A name that is free, for a studio that already has this one. */
	function free_name( wanted, taken ) {
		const used = new Set( taken.map( ( title ) => title.trim().toLowerCase() ) );
		for ( let number = 2; number < 100; number++ ) {
			const next = wanted + ' ' + number;
			if ( ! used.has( next.toLowerCase() ) ) {
				return next;
			}
		}
		return wanted;
	}

	/* Step 1: name, station and colours. */
	function Basics( { studio, from, taken, onSaved } ) {
		const [ values, setValues ] = useState( {
			title: studio ? studio.title : '',
			station_name: studio ? studio.station_name : '',
			background_color: studio ? studio.background_color : '#13243a',
			accent_color: studio ? studio.accent_color : '#19b9b0',
		} );
		const [ busy, setBusy ] = useState( false );
		const [ failed, setFailed ] = useState( null );
		const change = ( name, value ) => setValues( ( current ) => ( { ...current, [ name ]: value } ) );
		const twin = taken.find( ( title ) => title.trim().toLowerCase() === values.title.trim().toLowerCase() );

		async function save() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			setFailed( null );
			try {
				const data = studio
					? await post( '/' + studio.id, values )
					: await post( '', { ...values, shows: from ? [ Number( from ) ] : [] } );
				onSaved( data );
				notify( studio ? __( 'Saved.', 'autonewshost' ) : __( 'The studio is created. Continue with its kind.', 'autonewshost' ) );
			} catch ( error ) {
				setFailed( error );
			}
			setBusy( false );
		}

		return el(
			'section',
			{ className: 'anh-w-part' },
			el( 'h2', null, steps[ 0 ] ),
			el( 'p', { className: 'anh-w-soft' }, __( 'Studios belong to all newsrooms together. A name that is already there is only reported, not refused.', 'autonewshost' ) ),
			failed && el( Failure, { error: failed, retry: null } ),
			el(
				'div',
				{ className: 'anh-w-fields' },
				el( TextControl, { ...select, label: __( 'Name of the studio', 'autonewshost' ), value: values.title, onChange: ( value ) => change( 'title', value ) } ),
				el( TextControl, { ...select, label: __( 'Station name', 'autonewshost' ), help: __( 'Spoken in the greeting and shown in the picture at the top. May stay empty.', 'autonewshost' ), value: values.station_name, onChange: ( value ) => change( 'station_name', value ) } ),
				el( 'label', { className: 'anh-w-text' }, el( 'strong', null, __( 'Background colour', 'autonewshost' ) ), el( 'input', { type: 'color', value: values.background_color, onChange: ( event ) => change( 'background_color', event.target.value ) } ) ),
				el( 'label', { className: 'anh-w-text' }, el( 'strong', null, __( 'Accent colour', 'autonewshost' ) ), el( 'input', { type: 'color', value: values.accent_color, onChange: ( event ) => change( 'accent_color', event.target.value ) } ) )
			),
			twin && el(
				'div',
				{ className: 'anh-w-note', role: 'status' },
				sprintf( __( 'There already is a studio called “%s”. Two with the same name cannot be told apart in the choice.', 'autonewshost' ), values.title.trim() ),
				' ',
				el( Button, { variant: 'secondary', onClick: () => change( 'title', free_name( values.title.trim(), taken ) ) }, sprintf( __( 'Take “%s”', 'autonewshost' ), free_name( values.title.trim(), taken ) ) )
			),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, disabled: ! values.title.trim(), onClick: save }, studio ? __( 'Save', 'autonewshost' ) : __( 'Create the studio', 'autonewshost' ) )
			)
		);
	}

	/* Step 2: what kind of studio it is. */
	function KindStep( { data, onSaved } ) {
		const [ busy, setBusy ] = useState( false );
		const [ failed, setFailed ] = useState( null );
		async function choose( kind ) {
			if ( busy || kind === data.kind ) {
				return;
			}
			setBusy( true );
			setFailed( null );
			try {
				onSaved( await post( '/' + data.id, { kind } ) );
			} catch ( error ) {
				setFailed( error );
			}
			setBusy( false );
		}
		return el(
			'section',
			{ className: 'anh-w-part' },
			el( 'h2', null, steps[ 1 ] ),
			el( 'p', { className: 'anh-w-soft' }, __( 'The kind decides what the camera sees, how the scenes are called, where the person is in a start picture, and that no prompt asks for a desk where there is none.', 'autonewshost' ) ),
			failed && el( Failure, { error: failed, retry: null } ),
			el(
				'div',
				{ className: 'anh-w-picks' },
				Object.keys( data.kinds ).map( ( kind ) => el(
					Button,
					{
						key: kind,
						variant: 'secondary',
						className: kind === data.kind ? 'is-chosen' : '',
						'aria-pressed': kind === data.kind,
						disabled: busy,
						onClick: () => choose( kind ),
					},
					data.kinds[ kind ]
				) )
			)
		);
	}

	/* Step 3: the appearance, in pieces that can be clicked together. */
	function LookStep( { data, onSaved } ) {
		const [ look, setLook ] = useState( data.look || {} );
		const [ busy, setBusy ] = useState( false );
		const [ failed, setFailed ] = useState( null );
		const change = ( field, value ) => setLook( ( current ) => ( { ...current, [ field ]: current[ field ] === value ? '' : value } ) );

		async function save() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			setFailed( null );
			try {
				onSaved( await post( '/' + data.id, { look } ) );
				notify( __( 'Saved.', 'autonewshost' ) );
			} catch ( error ) {
				setFailed( error );
			}
			setBusy( false );
		}

		return el(
			'section',
			{ className: 'anh-w-part' },
			el( 'h2', null, steps[ 2 ] ),
			el( 'p', { className: 'anh-w-soft' }, __( 'Click what fits; the sentence for the picture is made from it. What is written here is added to every prompt of this studio.', 'autonewshost' ) ),
			failed && el( Failure, { error: failed, retry: null } ),
			Object.keys( data.look_fields ).map( ( field ) => el(
				'div',
				{ key: field, className: 'anh-w-text' },
				el( 'strong', null, data.look_fields[ field ] ),
				el(
					'div',
					{ className: 'anh-w-picks' },
					Object.keys( data.look_pieces[ field ] || {} ).map( ( key ) => el(
						Button,
						{
							key: key,
							variant: 'secondary',
							className: look[ field ] === key ? 'is-chosen' : '',
							'aria-pressed': look[ field ] === key,
							onClick: () => change( field, key ),
						},
						data.look_pieces[ field ][ key ].label
					) )
				)
			) ),
			el( TextareaControl, {
				label: __( 'Own description', 'autonewshost' ),
				help: __( 'Room, furniture and materials in English. At most 500 characters.', 'autonewshost' ),
				rows: 3,
				maxLength: 500,
				value: look.own || '',
				onChange: ( value ) => setLook( ( current ) => ( { ...current, own: value } ) ),
				__nextHasNoMarginBottom: true,
			} ),
			el( 'div', { className: 'anh-w-soft' }, data.appearance || __( 'Nothing chosen yet.', 'autonewshost' ) ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: save }, __( 'Save', 'autonewshost' ) ) )
		);
	}

	/* One picture from fal: the price first, then the click, then the picture. */
	function Make( { data, scene, rights, onDone } ) {
		const stored = data.scenes[ scene ];
		const [ price, setPrice ] = useState( null );
		const [ job, setJob ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const [ failed, setFailed ] = useState( null );
		const model = data.make.models[ 0 ].id;
		/* The wide view comes first; the other views take it as the model, so that the room stays the same. */
		const uses = data.make.models[ 0 ].template && 'total' !== scene && data.scenes.total.file.url ? 'total' : '';

		useEffect( () => {
			let stopped = false;
			setPrice( null );
			wp.apiFetch( { path: STUDIOS + '/' + data.id + '/szenen/preis', method: 'POST', data: { scene, model, template: uses, show: data.show ? data.show.id : 0 } } ).then(
				( answer ) => ! stopped && setPrice( answer ),
				( error ) => ! stopped && setPrice( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ data.id, scene, model, uses, data.show ] );

		useEffect( () => {
			if ( ! job || ! isWorking( job.state ) ) {
				return undefined;
			}
			const timer = window.setTimeout( () => {
				wp.apiFetch( { path: STUDIOS + '/' + data.id + '/szenen/bilder/' + job.id } ).then( setJob, () => undefined );
			}, 4000 );
			return () => window.clearTimeout( timer );
		}, [ job, data.id ] );

		useEffect( () => {
			if ( job && 'done' === job.state && job.image && job.image.id ) {
				take( job.image.id, 'fal.ai, ' + job.model );
			}
		}, [ job ] );

		async function take( id, from ) {
			setBusy( true );
			try {
				await post( '/' + data.id, { scenes: { [ scene ]: { id, source: from, rights } } } );
				notify( sprintf( __( 'The picture for “%s” is in the studio.', 'autonewshost' ), stored.label ) );
				setJob( null );
				onDone();
			} catch ( error ) {
				setFailed( error );
			}
			setBusy( false );
		}

		async function order() {
			if ( busy || ! price || null === price.usd || price.refusal ) {
				return;
			}
			if ( ! rights.trim() ) {
				notify( __( 'Enter the rights of use first, once for all pictures.', 'autonewshost' ), 'error' );
				return;
			}
			setBusy( true );
			setFailed( null );
			try {
				/* After a lost answer the same number finds the same order. */
				setJob( await wp.apiFetch( { path: STUDIOS + '/' + data.id + '/szenen/bilder', method: 'POST', data: { id: uuid(), scene, model, template: uses, show: data.show ? data.show.id : 0, usd: price.usd } } ) );
			} catch ( error ) {
				setFailed( error );
			}
			setBusy( false );
		}

		return el(
			Fragment,
			null,
			failed && el( Failure, { error: failed, retry: null } ),
			job
				? el( Working, { running: isWorking( job.state ), error: 'failed' === job.state || 'unclear' === job.state }, 'done' === job.state ? __( 'The picture is ready and goes into the scene.', 'autonewshost' ) : __( 'fal is working on the picture.', 'autonewshost' ) )
				: el(
					Fragment,
					null,
					price && null !== price.usd && el( 'p', null, sprintf( __( 'This picture costs %s.', 'autonewshost' ), dollars( price.usd ) ) ),
					price && price.refusal && el( 'p', { className: 'anh-w-note' }, price.refusal ),
					! price && el( 'p', { className: 'anh-w-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', disabled: ! price || null === price.usd || Boolean( price.refusal ) || busy, isBusy: busy, onClick: order }, __( 'Make this picture with fal', 'autonewshost' ) )
				)
		);
	}

	/* Step 4: the pictures, by fal or by upload. */
	function Pictures( { data, reload } ) {
		const [ source, setSource ] = useState( '' );
		const [ rights, setRights ] = useState( '' );
		const [ open, setOpen ] = useState( '' );
		const Import = ( window.anhBildImport || {} ).Import;

		const missing = Object.keys( data.scenes ).filter( ( scene ) => ! data.scenes[ scene ].file.url );

		/*
		 * Pictures from the import come into the scene their name asks for, each one with the source
		 * and the rights the import answered for it; the two fields above count for all pictures and
		 * are only the fallback. What goes wrong is thrown, so the import shows it beside the upload
		 * and offers a second try without a new upload.
		 */
		async function taken( files ) {
			const scenes = {};
			( files || [] ).forEach( ( file ) => {
				if ( file.target && data.scenes[ file.target ] ) {
					scenes[ file.target ] = {
						id: file.id,
						source: file.source || source,
						rights: file.rights || rights,
					};
				}
			} );
			if ( ! Object.keys( scenes ).length ) {
				throw new Error( __( 'No picture had the name of a scene. Assign them on the scene page of the studio.', 'autonewshost' ) );
			}
			await post( '/' + data.id, { scenes } );
			notify( sprintf( __( '%d pictures are in the studio.', 'autonewshost' ), Object.keys( scenes ).length ) );
			reload();
		}

		return el(
			'section',
			{ className: 'anh-w-part' },
			el( 'h2', null, steps[ 3 ] ),
			el( 'p', { className: 'anh-w-soft' }, __( 'Two ways, also mixed: make the pictures with fal, or have them made elsewhere with the prompts and upload them. Source and rights are entered once here and apply to every picture.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-w-fields' },
				el( TextControl, { ...select, label: __( 'Source', 'autonewshost' ), value: source, onChange: setSource } ),
				el( TextControl, { ...select, label: __( 'Rights of use', 'autonewshost' ), help: __( 'For example: made with AI in our own account.', 'autonewshost' ), value: rights, onChange: setRights } )
			),
			! source.trim() || ! rights.trim()
				? el( 'p', { className: 'anh-w-note' }, __( 'Without a source and the rights of use no picture comes into a scene.', 'autonewshost' ) )
				: null,
			missing.length
				? el( 'p', { className: 'anh-w-note' }, sprintf( __( 'Still without a picture: %s.', 'autonewshost' ), missing.map( ( scene ) => data.scenes[ scene ].label ).join( ', ' ) ) )
				: el( 'p', { className: 'anh-w-soft' }, __( 'Every scene has a picture.', 'autonewshost' ) ),
			! data.make && el( 'p', { className: 'anh-w-soft' }, __( 'There is no connection to fal. Copy the prompts below and upload the pictures.', 'autonewshost' ) ),
			el(
				'div',
				null,
				Object.keys( data.scenes ).map( ( scene ) => {
					const stored = data.scenes[ scene ];
					const shown = {
						own: __( 'This picture is used.', 'autonewshost' ),
						desk: sprintf( __( 'No picture of its own; “%s” is shown instead.', 'autonewshost' ), data.scenes.desk.label ),
						background: __( 'No picture of its own; the background is shown instead.', 'autonewshost' ),
						colour: __( 'No picture of its own; the background colour is shown instead.', 'autonewshost' ),
					}[ stored.shown ] || '';
					return el(
						'div',
						{ key: scene, className: 'anh-w-scene' },
						stored.file.preview
							? el( 'img', { src: stored.file.preview, alt: stored.label, loading: 'lazy' } )
							: el( 'span', { className: 'anh-w-none' }, __( 'No picture', 'autonewshost' ) ),
						el(
							'div',
							{ className: 'anh-w-text' },
							el( 'strong', null, stored.label ),
							el( 'span', { className: 'anh-w-soft' }, stored.hint ),
							el( 'span', { className: 'anh-w-soft' }, shown ),
							data.make && el( Button, { variant: 'tertiary', onClick: () => setOpen( open === scene ? '' : scene ) }, open === scene ? __( 'Close', 'autonewshost' ) : __( 'Make it with fal', 'autonewshost' ) ),
							data.make && open === scene && el( Make, { key: scene, data, scene, rights, onDone: reload } ),
							el(
								'details',
								null,
								el( 'summary', null, __( 'Prompt to copy', 'autonewshost' ) ),
								el( 'p', { className: 'anh-w-prompt' }, stored.copy ),
								el( Button, { variant: 'secondary', onClick: () => copy( stored.copy ) }, __( 'Copy the prompt', 'autonewshost' ) )
							)
						)
					);
				} )
			),
			el(
				'details',
				null,
				el( 'summary', null, __( 'One prompt for all pictures, as a ZIP', 'autonewshost' ) ),
				el( 'p', { className: 'anh-w-soft' }, __( 'Give this to another service. It asks for every view under the name an upload knows, packed into one ZIP file.', 'autonewshost' ) ),
				el( 'p', { className: 'anh-w-prompt' }, data.zip_prompt ),
				el( Button, { variant: 'secondary', onClick: () => copy( data.zip_prompt ) }, __( 'Copy the prompt', 'autonewshost' ) )
			),
			el( 'h3', null, __( 'Upload pictures or a ZIP', 'autonewshost' ) ),
			Import
				? el( Import, {
					group: 'studio',
					targets: Object.keys( data.scenes ).map( ( scene ) => ( { key: scene, label: data.scenes[ scene ].label } ) ),
					source,
					rights,
					ownFields: false,
					onTaken: taken,
				} )
				: el( 'p', { className: 'anh-w-soft' }, __( 'The upload is not available in this browser.', 'autonewshost' ) )
		);
	}

	/* Step 5: the trial with a person, and the way on. */
	function Finish( { data, from, onDone } ) {
		const [ busy, setBusy ] = useState( false );
		const [ failed, setFailed ] = useState( null );
		const [ price, setPrice ] = useState( null );
		const [ prompt, setPrompt ] = useState( '' );
		const [ job, setJob ] = useState( null );
		const pictures = useData( from ? START + '/' + from : '' );
		const cell = ( ( pictures.data && pictures.data.cells ) || [] ).find( ( entry ) => /-desk-landscape$/.test( entry.key || '' ) );

		useEffect( () => {
			if ( ! cell ) {
				return undefined;
			}
			let stopped = false;
			wp.apiFetch( { path: START + '/' + from + '/bilder/' + cell.key + '/vorschau', method: 'POST', data: {} } ).then(
				( answer ) => ! stopped && setPrompt( answer.prompt || '' ),
				() => undefined
			);
			wp.apiFetch( { path: START + '/' + from + '/preis', method: 'POST', data: { cells: [ cell.key ] } } ).then(
				( answer ) => ! stopped && setPrice( answer ),
				( error ) => ! stopped && setPrice( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ cell, from ] );

		async function trial() {
			if ( busy || ! cell || ! price || null === price.usd || price.refusal ) {
				return;
			}
			setBusy( true );
			setFailed( null );
			try {
				await wp.apiFetch( { path: START + '/' + from + '/bilder', method: 'POST', data: { orders: { [ cell.key ]: uuid() }, usd: price.usd } } );
				setJob( __( 'The start picture is ordered. It appears with the start pictures of the show.', 'autonewshost' ) );
				notify( __( 'The start picture is ordered.', 'autonewshost' ) );
			} catch ( error ) {
				setFailed( error );
			}
			setBusy( false );
		}

		const missing = Object.keys( data.scenes ).filter( ( scene ) => ! data.scenes[ scene ].file.url );
		return el(
			'section',
			{ className: 'anh-w-part' },
			el( 'h2', null, steps[ 4 ] ),
			failed && el( Failure, { error: failed, retry: null } ),
			el( 'p', null, missing.length
				? sprintf( __( 'The studio “%1$s” has pictures for %2$d of its %3$d scenes.', 'autonewshost' ), data.title, Object.keys( data.scenes ).length - missing.length, Object.keys( data.scenes ).length )
				: sprintf( __( 'The studio “%s” has a picture for every scene.', 'autonewshost' ), data.title ) ),
			missing.length > 0 && el(
				'ul',
				{ className: 'anh-w-list' },
				missing.map( ( scene ) => el( 'li', { key: scene }, data.scenes[ scene ].label + ': ' + data.scenes[ scene ].hint ) )
			),
			el( 'h3', null, __( 'Trial with a person', 'autonewshost' ) ),
			! from && el( 'p', { className: 'anh-w-soft' }, __( 'A trial needs a show with presenters. Open the studio from a show to make one.', 'autonewshost' ) ),
			from && ! cell && el( 'p', { className: 'anh-w-soft' }, __( 'This show has no start picture to try the studio with yet.', 'autonewshost' ) ),
			from && cell && el(
				Fragment,
				null,
				el( 'p', { className: 'anh-w-soft' }, __( 'One start picture with a presenter shows whether the room suits the person. It is paid once, and the price stands here before the click.', 'autonewshost' ) ),
				prompt && el(
					'details',
					null,
					el( 'summary', null, __( 'What the start picture will ask for', 'autonewshost' ) ),
					el( 'p', { className: 'anh-w-prompt' }, prompt )
				),
				price && null !== price.usd && el( 'p', null, sprintf( __( 'This start picture costs %s.', 'autonewshost' ), dollars( price.usd ) ) ),
				price && price.refusal && el( 'p', { className: 'anh-w-note' }, price.refusal ),
				! price && el( 'p', { className: 'anh-w-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
				job
					? el( 'p', { className: 'anh-w-soft' }, job )
					: el( Button, { variant: 'secondary', disabled: ! price || null === price.usd || Boolean( price.refusal ) || busy, isBusy: busy, onClick: trial }, __( 'Make the trial picture', 'autonewshost' ) )
			),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', onClick: () => onDone( data.id ) }, __( 'Done', 'autonewshost' ) ),
				el( Button, { variant: 'secondary', href: link( AREA, 'studios', data.id, ...( from ? [ from ] : [] ) ) }, __( 'All settings of the studio', 'autonewshost' ) )
			)
		);
	}

	function Wizard( { studio = 0, from = 0, onDone } ) {
		const [ id, setId ] = useState( Number( studio ) || 0 );
		const [ here, setHere ] = useState( 0 );
		const list = useData( STUDIOS + '?per_page=100' );
		const loaded = useData( id ? STUDIOS + '/' + id + '/szenen' : '' );
		const taken = ( ( list.data ) || [] ).filter( ( entry ) => entry.id !== id ).map( ( entry ) => entry.title );
		const studio_data = ( list.data || [] ).find( ( entry ) => entry.id === id ) || null;
		const back = from ? { href: link( AREA, from ), label: __( 'Back to the show', 'autonewshost' ) } : { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
		const done = ( studioId ) => ( onDone ? onDone( studioId ) : go( AREA, 'studios', studioId, ...( from ? [ from ] : [] ) ) );

		if ( loaded.error ) {
			return el( Failure, { error: loaded.error, retry: loaded.reload } );
		}

		return el(
			'div',
			{ className: 'anh-w' },
			el( 'style', null, CSS ),
			el( Header, {
				title: id ? sprintf( __( 'Set up “%s”', 'autonewshost' ), loaded.data ? loaded.data.title : '' ) : __( 'Create a studio', 'autonewshost' ),
				intro: __( 'From the name to the finished studio. Every step is kept at once, so an interrupted run goes on where it stopped.', 'autonewshost' ),
				back,
			} ),
			el(
				'ol',
				{ className: 'anh-w-steps' },
				steps.map( ( name, index ) => el(
					'li',
					{ key: name },
					el( 'button', { type: 'button', 'aria-current': index === here ? 'step' : undefined, disabled: ! id && index > 0, onClick: () => setHere( index ) }, ( index + 1 ) + '. ' + name )
				) )
			),
			! id && el( Basics, {
				studio: null,
				from,
				taken,
				onSaved: ( created ) => {
					setId( created.id );
					setHere( 1 );
				},
			} ),
			id && 0 === here && el( Basics, {
				studio: { id, title: loaded.data ? loaded.data.title : '', station_name: studio_data ? studio_data.station_name : '', background_color: studio_data ? studio_data.background_color : '#13243a', accent_color: studio_data ? studio_data.accent_color : '#19b9b0' },
				from,
				taken,
				onSaved: () => {
					loaded.reload();
					list.reload();
				},
			} ),
			id && here > 0 && ! loaded.data && el( Loading ),
			id && here > 0 && loaded.data && 1 === here && el( KindStep, { data: loaded.data, onSaved: () => loaded.reload() } ),
			id && here > 0 && loaded.data && 2 === here && el( LookStep, { data: loaded.data, onSaved: () => loaded.reload() } ),
			id && here > 0 && loaded.data && 3 === here && el( Pictures, { data: loaded.data, reload: loaded.reload } ),
			id && here > 0 && loaded.data && 4 === here && el( Finish, { data: loaded.data, from, onDone: done } ),
			id && here > 0 && el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'secondary', onClick: () => setHere( Math.max( 0, here - 1 ) ) }, __( 'Back', 'autonewshost' ) ),
				here < steps.length - 1 && el( Button, { variant: 'primary', onClick: () => setHere( here + 1 ) }, __( 'Next', 'autonewshost' ) )
			)
		);
	}

	window.anhStudioAssistent = { Wizard };
}( window.wp, window.anhRedaktion ) );
