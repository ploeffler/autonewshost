/*
 * Area "Create anchor" of the newsroom workspace: from a description to a presenter who speaks.
 *
 *   #/anchor                    start a new person, or go on with a draft
 *   #/anchor/person/12          opens the draft of presenter 12
 *   #/anchor/<draft>/<step>     one step: beschreiben, bild, kleidung, stimme, video, fertig
 *   #/anchor/<draft>/bild/lora  the step for the picture, with the import of a LoRA on top
 *
 * Other areas can link to these addresses, or show the steps themselves:
 *
 *   anhRedaktion.anchor.Wizard( { id, step, href( step ), onDone( member ), onDiscard() } )
 *
 *   anhRedaktion.anchor.Lora( { member, onSaved( member ) } )   the LoRA of a presenter
 *
 * Every change is kept in a draft on the server. Only the last click changes the person.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, CheckboxControl, RangeControl, SelectControl, TextareaControl, TextControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Failure, Header, Loading, Working, isWorking, link, notify, useData } = api;

	const AREA = 'anchor';
	const BASE = '/autonewshost/v1/redaktion';
	const REST = BASE + '/anchor';
	const POLL = 4000;

	const CSS = `
.anh-an { display: flex; flex-direction: column; gap: 24px; }
.anh-an-steps { display: flex; gap: 4px; margin: 0; padding: 0; list-style: none; overflow-x: auto; border-bottom: 1px solid var(--line); }
.anh-r .anh-an-steps a { display: flex; align-items: center; min-height: 44px; padding: 6px 14px; border-bottom: 3px solid transparent; color: var(--ink-soft); font-weight: 600; text-decoration: none; white-space: nowrap; }
.anh-r .anh-an-steps a[aria-current] { border-color: var(--link); color: var(--ink); }
.anh-an-part { display: flex; flex-direction: column; gap: 16px; padding-top: 20px; border-top: 1px solid var(--line); min-width: 0; }
.anh-an-part.is-first { padding-top: 0; border-top: 0; }
.anh-an-part > * { max-width: 760px; }
.anh-an-soft { color: var(--ink-soft); }
.anh-an-field { display: flex; flex-direction: column; gap: 8px; }
.anh-an-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.anh-an-chips button { min-height: 44px; padding: 8px 14px; border: 1px solid var(--field); border-radius: 22px; background: var(--surface, #fff); color: var(--ink); font: inherit; font-size: 15px; text-align: left; cursor: pointer; }
.anh-an-chips button:hover { border-color: var(--link); }
.anh-an-chips button[aria-pressed="true"] { border-color: var(--link); background: var(--active, #e3f2f5); font-weight: 600; }
.anh-an-error { color: #a5160c; font-weight: 600; }
.anh-an-note { color: #5b3f00; }
.anh-an-list { margin: 0; padding-left: 20px; }
.anh-an-price { font-size: 20px; font-weight: 700; }
.anh-an-full { white-space: pre-wrap; overflow-wrap: anywhere; }
.anh-an details > summary { min-height: 44px; display: flex; align-items: center; color: var(--link); font-weight: 600; cursor: pointer; }
.anh-an details > summary::before { content: "+"; width: 20px; flex: none; }
.anh-an details[open] > summary::before { content: "–"; }
.anh-an-fold { display: flex; flex-direction: column; gap: 16px; }
.anh-an-stage { position: relative; line-height: 0; touch-action: manipulation; }
.anh-an-stage img { display: block; width: 100%; height: auto; border-radius: 10px; }
.anh-an-panel { position: absolute; padding: 0; border: 0; background: transparent; cursor: pointer; }
.anh-an-panel:hover { box-shadow: inset 0 0 0 3px #fff; }
.anh-an-panel span { position: absolute; left: 10px; top: 10px; display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 50%; background: var(--ink); color: var(--surface, #fff); font-size: 18px; font-weight: 700; line-height: 1; }
.anh-an-panel[aria-pressed="true"] span { background: var(--accent); color: var(--on-accent, #0b1b2c); }
.anh-an-frame { position: absolute; border: 3px solid var(--accent); box-shadow: 0 0 0 2px var(--ink), inset 0 0 0 1px var(--ink); cursor: move; touch-action: none; }
.anh-an-ranges { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
.anh-an-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-an-part > .anh-an-grid { max-width: none; }
.anh-an-tile { display: flex; flex-direction: column; min-width: 0; height: 100%; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: var(--surface, #fff); }
.anh-an-tile.is-chosen { border-color: var(--link); box-shadow: 0 0 0 2px var(--link); }
.anh-an-tile img, .anh-an-none { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: contain; background: var(--paper, #edf1f5); }
.anh-an-text { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; padding: 12px 14px 14px; overflow-wrap: anywhere; }
.anh-an-ways { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.anh-an-ways > li { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; padding: 18px; border: 1px solid var(--line); border-radius: 14px; }
.anh-an-part > .anh-an-ways { max-width: none; }
.anh-an-look { display: block; max-width: 420px; width: 100%; height: auto; border-radius: 14px; }
.anh-an video { display: block; width: 100%; max-width: 640px; max-height: 70vh; border-radius: 14px; background: var(--base, #000); }
.anh-an-show { display: grid; grid-template-columns: 96px 1fr; gap: 14px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--line); }
.anh-an-show img, .anh-an-show .anh-an-none { width: 96px; border-radius: 8px; }
.anh-an-facts { display: grid; grid-template-columns: max-content 1fr; gap: 8px 20px; margin: 0; }
.anh-an-facts dt { color: var(--ink-soft); }
.anh-an-facts dd { margin: 0; overflow-wrap: anywhere; }
.anh-an input[type="file"] { max-width: 100%; min-height: 44px; font: inherit; }
.anh-an .components-base-control__label, .anh-an .components-select-control label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-an .components-select-control select, .anh-an input:is([type="text"], [type="url"], [type="number"]) { min-height: 44px !important; font-size: 16px !important; }
.anh-an textarea { font-size: 16px; line-height: 1.5; }
.anh-an .anh-r-actions .components-button { height: auto; max-width: 100%; white-space: normal; text-align: left; }
@media (max-width: 782px) {
	.anh-an-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
	.anh-an-facts { grid-template-columns: 1fr; gap: 2px; }
	.anh-an-facts dd { margin-bottom: 10px; }
}
`;

	const steps = [
		[ 'beschreiben', __( 'Describe', 'autonewshost' ) ],
		[ 'bild', __( 'Picture', 'autonewshost' ) ],
		[ 'kleidung', __( 'Clothes', 'autonewshost' ) ],
		[ 'stimme', __( 'Voice', 'autonewshost' ) ],
		[ 'video', __( 'Test video', 'autonewshost' ) ],
		[ 'fertig', __( 'Adopt', 'autonewshost' ) ],
	];

	/*
	 * Suggestions: what the person reads, and the English phrase that goes into the picture.
	 * The draft stores the phrase; own words are stored as they are typed.
	 */
	const outfits = [
		[ __( 'Navy blazer, white shirt', 'autonewshost' ), 'a navy blazer over a white shirt' ],
		[ __( 'Charcoal suit with tie', 'autonewshost' ), 'a charcoal suit with a plain dark tie' ],
		[ __( 'Burgundy blazer', 'autonewshost' ), 'a burgundy blazer over a cream top' ],
		[ __( 'Dark green dress', 'autonewshost' ), 'a plain dark green dress with long sleeves' ],
		[ __( 'Grey sweater', 'autonewshost' ), 'a fine grey sweater' ],
		[ __( 'Light shirt, no jacket', 'autonewshost' ), 'a light blue shirt with an open collar' ],
	];
	const fields = [
		{
			name: 'age',
			label: __( 'Age', 'autonewshost' ),
			choices: [
				[ __( 'in the late twenties', 'autonewshost' ), 'in their late 20s' ],
				[ __( 'in the thirties', 'autonewshost' ), 'in their 30s' ],
				[ __( 'in the forties', 'autonewshost' ), 'in their 40s' ],
				[ __( 'in the fifties', 'autonewshost' ), 'in their 50s' ],
				[ __( 'in the sixties', 'autonewshost' ), 'in their 60s' ],
			],
		},
		{
			name: 'looks',
			label: __( 'Person', 'autonewshost' ),
			choices: [
				[ __( 'Woman, slim', 'autonewshost' ), 'a woman with a slim build' ],
				[ __( 'Woman, sturdy', 'autonewshost' ), 'a woman with a sturdy build' ],
				[ __( 'Man, slim', 'autonewshost' ), 'a man with a slim build' ],
				[ __( 'Man, sturdy', 'autonewshost' ), 'a man with a sturdy build' ],
				[ __( 'Androgynous', 'autonewshost' ), 'an androgynous person' ],
			],
		},
		{
			name: 'hair',
			label: __( 'Hair', 'autonewshost' ),
			choices: [
				[ __( 'Short, dark', 'autonewshost' ), 'short dark hair' ],
				[ __( 'Shoulder-length, blond', 'autonewshost' ), 'shoulder-length blond hair' ],
				[ __( 'Curly, brown', 'autonewshost' ), 'curly brown hair' ],
				[ __( 'Long, red, tied back', 'autonewshost' ), 'long red hair tied back' ],
				[ __( 'Short, grey', 'autonewshost' ), 'short grey hair' ],
				[ __( 'Bald, with beard', 'autonewshost' ), 'a bald head and a trimmed beard' ],
			],
		},
		{ name: 'clothing', label: __( 'Clothes', 'autonewshost' ), choices: outfits },
		{
			name: 'expression',
			label: __( 'Expression', 'autonewshost' ),
			choices: [
				[ __( 'Friendly and confident', 'autonewshost' ), 'friendly, confident expression' ],
				[ __( 'Serious and calm', 'autonewshost' ), 'serious, calm expression' ],
				[ __( 'Warm smile', 'autonewshost' ), 'warm, slight smile' ],
				[ __( 'Alert and lively', 'autonewshost' ), 'alert, lively expression' ],
			],
		},
		{
			name: 'light',
			label: __( 'Lighting', 'autonewshost' ),
			choices: [
				[ __( 'Soft studio light', 'autonewshost' ), 'soft studio broadcast lighting' ],
				[ __( 'Bright morning light', 'autonewshost' ), 'bright, fresh morning light' ],
				[ __( 'Warm evening light', 'autonewshost' ), 'warm, subdued evening light' ],
				[ __( 'Cool, high contrast', 'autonewshost' ), 'cool light with clear contrast' ],
			],
		},
	];
	const motions = [
		[ __( 'Calm and factual', 'autonewshost' ), 'Calm, attentive expression, natural blinking, subtle head movement, small nods on emphasis.' ],
		[ __( 'Warm and friendly', 'autonewshost' ), 'Warm, slight smile, natural blinking, relaxed head movement, eyebrows lift softly on emphasis.' ],
		[ __( 'Lively', 'autonewshost' ), 'Lively, engaged expression, expressive eyebrows, clear nods, small shoulder movement.' ],
		[ __( 'Serious', 'autonewshost' ), 'Serious, composed expression, steady gaze, very little head movement, slow blinking.' ],
	];
	const kinds = {
		overview: __( 'Overview', 'autonewshost' ),
		portrait: __( 'Worked out', 'autonewshost' ),
		outfit: __( 'Other clothes', 'autonewshost' ),
		lora: __( 'With the LoRA', 'autonewshost' ),
		cut: __( 'Cut from the overview', 'autonewshost' ),
		upload: __( 'Own picture', 'autonewshost' ),
		member: __( 'Present picture', 'autonewshost' ),
		wardrobe: __( 'From the wardrobe', 'autonewshost' ),
		probe: __( 'Trial in a studio', 'autonewshost' ),
	};
	const formats = [
		{ value: 'landscape', label: __( 'Landscape, 16:9', 'autonewshost' ) },
		{ value: 'upright', label: __( 'Upright, 3:4', 'autonewshost' ) },
		{ value: 'portrait', label: __( 'Phone, 9:16', 'autonewshost' ) },
		{ value: 'square', label: __( 'Square, 1:1', 'autonewshost' ) },
	];
	const states = {
		queued: __( 'The order waits for the next background run.', 'autonewshost' ),
		sending: __( 'The order is being sent to fal.', 'autonewshost' ),
		running: __( 'fal is working on the picture.', 'autonewshost' ),
		ready: __( 'The picture is ready and will be stored.', 'autonewshost' ),
		storing: __( 'The picture is being stored.', 'autonewshost' ),
		done: __( 'The picture is ready.', 'autonewshost' ),
		failed: __( 'There is no picture.', 'autonewshost' ),
		unclear: __( 'It is unclear whether fal took the order. It counts as paid and is not sent again. Look at your fal account before you order once more.', 'autonewshost' ),
	};

	/* Helpers. */

	const post = ( path, data = {}, method = 'POST' ) => wp.apiFetch( { path: REST + path, method, data } );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
	/* translators: %s: amount of money. */
	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), amount.toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ) );
	const plain = { __nextHasNoMarginBottom: true };
	const control = { ...plain, __next40pxDefaultSize: true };
	const hasArea = ( key ) => window.anhRedaktionSettings.areas.some( ( area ) => area.key === key );
	const phraseOf = ( choices, text ) => ( choices.find( ( [ label ] ) => label === text ) || [ '', text ] )[ 1 ];
	const labelOf = ( choices, phrase ) => ( choices.find( ( [ , known ] ) => known === phrase ) || [ phrase ] )[ 0 ];

	/* Number of an order. crypto.randomUUID() is missing on sites without https. */
	function uuid() {
		const bytes = window.crypto.getRandomValues( new Uint8Array( 16 ) );
		bytes[ 6 ] = ( bytes[ 6 ] % 16 ) + 64;
		bytes[ 8 ] = ( bytes[ 8 ] % 64 ) + 128;
		return Array.from( bytes, ( byte, index ) => ( [ 4, 6, 8, 10 ].includes( index ) ? '-' : '' ) + byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}

	/* Puts a text into the clipboard, or says that the browser does not. */
	async function copy( text ) {
		try {
			await window.navigator.clipboard.writeText( text );
			notify( __( 'Copied.', 'autonewshost' ) );
		} catch ( error ) {
			notify( __( 'This browser does not copy by itself. Select the text and copy it.', 'autonewshost' ), 'error' );
		}
	}

	/* A file from an answer in base64 as an address for <audio> and <video>. */
	function address( { type, data } ) {
		return window.URL.createObjectURL( new window.Blob( [ Uint8Array.from( window.atob( data ), ( char ) => char.charCodeAt( 0 ) ) ], { type } ) );
	}

	/*
	 * The draft on the server. All requests run one after the other, so an older answer never
	 * replaces a newer one, and an order is sent only after everything typed has been stored.
	 */
	function useDraft( id ) {
		const [ draft, setDraft ] = useState( null );
		const [ failure, setFailure ] = useState( null );
		const [ errors, setErrors ] = useState( {} );
		const queue = useRef( Promise.resolve() );
		const wrong = useRef( {} );
		const inTurn = ( callback ) => {
			const turn = queue.current.then( callback );
			queue.current = turn.catch( () => {} );
			return turn;
		};
		const load = () => inTurn( async () => setDraft( await wp.apiFetch( { path: REST + '/' + id } ) ) );
		const mark = ( key, text ) => {
			wrong.current = { ...wrong.current, [ key ]: text };
			setErrors( wrong.current );
		};
		useEffect( () => {
			load().catch( setFailure );
		}, [] );

		// While something is being made.
		const working = Boolean( draft && ( draft.orders.some( ( order ) => order.open ) || ( draft.video && draft.video.state === 'running' ) ) );
		useEffect( () => {
			if ( ! working ) {
				return undefined;
			}
			let timer;
			let stopped = false;
			const look = async () => {
				await load().catch( () => {} ); // The next look may succeed.
				if ( ! stopped ) {
					timer = setTimeout( look, POLL );
				}
			};
			timer = setTimeout( look, POLL );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ working ] );

		return {
			draft,
			failure,
			errors,
			retry() {
				setFailure( null );
				load().catch( setFailure );
			},
			/* Stores changes; `key` names the field that shows an error. Gives true if it worked. */
			save: ( changes, key = '' ) =>
				inTurn( async () => {
					try {
						setDraft( await post( '/' + id, changes ) );
						mark( key, '' );
						return true;
					} catch ( error ) {
						mark( key, errorText( error ) );
						if ( ! key ) {
							notify( errorText( error ), 'error' );
						}
						return false;
					}
				} ),
			/* Does something with the stored draft; `part` is the end of its address. Throws on errors. */
			act: ( part, data, method = 'POST' ) =>
				inTurn( async () => {
					const open = Object.values( wrong.current ).find( Boolean );
					if ( open ) {
						throw new Error( open );
					}
					const next = await ( data instanceof window.FormData ? wp.apiFetch( { path: REST + '/' + id + part, method: 'POST', body: data } ) : post( '/' + id + part, data, method ) );
					if ( next.id === id ) {
						setDraft( next );
					}
					return next;
				} ),
		};
	}

	/* Runs one click at a time and shows its error. */
	function useClick() {
		const [ busy, setBusy ] = useState( false );
		const running = useRef( false );
		const run = async ( callback ) => {
			if ( running.current ) {
				return;
			}
			running.current = true;
			setBusy( true );
			try {
				await callback();
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
			running.current = false;
			setBusy( false );
		};
		return [ busy, run ];
	}

	/* Parts of the pages. */

	function Part( { title, first, children } ) {
		return el( 'section', { className: 'anh-an-part' + ( first ? ' is-first' : '' ) }, title && el( 'h2', null, title ), children );
	}

	function Chips( { label, choices, value, onChange } ) {
		return el(
			'div',
			/* translators: %s: name of a field. */
			{ className: 'anh-an-chips', role: 'group', 'aria-label': sprintf( __( 'Suggestions: %s', 'autonewshost' ), label ) },
			choices.map( ( [ text, phrase ] ) => el( 'button', { key: phrase, type: 'button', 'aria-pressed': value === phrase, onClick: () => onChange( value === phrase ? '' : phrase ) }, text ) )
		);
	}

	/*
	 * A text that is stored when the person leaves the field, with suggestions to click.
	 * A suggestion shows its label in the field; with `literal` the field shows the phrase itself.
	 */
	function Text( { label, help, choices = [], literal, stored, max, rows, required, error, onSave } ) {
		const [ value, setValue ] = useState( stored );
		const saved = useRef( stored );
		const focus = useRef( false );
		useEffect( () => {
			// Changed by something else, for example a text that follows the fields.
			if ( stored !== saved.current && ! focus.current ) {
				setValue( stored );
			}
			saved.current = stored;
		}, [ stored ] );
		const store = ( next ) => {
			if ( next !== saved.current || error ) {
				onSave( next );
			}
		};
		const props = {
			label,
			help,
			required,
			maxLength: max,
			value: literal ? value : labelOf( choices, value ),
			'aria-invalid': Boolean( error ),
			onChange: ( text ) => setValue( literal ? text : phraseOf( choices, text ) ),
			onFocus: () => {
				focus.current = true;
			},
			onBlur: () => {
				focus.current = false;
				store( value.trim() );
			},
		};
		return el(
			'div',
			{ className: 'anh-an-field' },
			rows ? el( TextareaControl, { ...plain, ...props, rows } ) : el( TextControl, { ...control, ...props, type: 'text' } ),
			choices.length > 0 && el( Chips, {
				label,
				choices,
				value,
				onChange: ( phrase ) => {
					setValue( phrase );
					store( phrase );
				},
			} ),
			error && el( 'p', { className: 'anh-an-error', role: 'alert' }, error )
		);
	}

	/* The text for a picture: folded, but it can be read and changed. */
	function PromptText( { wizard, kind } ) {
		const { text, own, full } = wizard.draft.prompts[ kind ];
		return el(
			'details',
			null,
			el( 'summary', null, own ? __( 'Text for the AI (changed by you)', 'autonewshost' ) : __( 'Text for the AI', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-an-fold' },
				el( Text, {
					label: __( 'Description for the picture', 'autonewshost' ),
					help: __( 'Built from your choices. English works best. A text you change no longer follows the fields.', 'autonewshost' ),
					rows: 9,
					max: wizard.draft.limits.prompt,
					stored: text,
					error: wizard.errors[ 'prompt-' + kind ],
					onSave: ( value ) => wizard.save( { prompts: { [ kind ]: value } }, 'prompt-' + kind ),
				} ),
				own && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => wizard.save( { prompts: { [ kind ]: '' } }, 'prompt-' + kind ) }, __( 'Build it from the fields again', 'autonewshost' ) ) ),
				el( 'p', { className: 'anh-an-soft' }, __( 'This is sent, with the style of the station and the ban on real people:', 'autonewshost' ) ),
				el( 'p', { className: 'anh-an-full anh-an-soft' }, full )
			)
		);
	}

	/* A paid step: its price, and the button that orders it. `depends` asks for the price again. */
	function Pay( { wizard, kind, template = 0, count, depends, sentence, button, note } ) {
		const [ price, setPrice ] = useState( null );
		const [ round, setRound ] = useState( 0 );
		const [ busy, run ] = useClick();
		const number = useRef( uuid() );
		const { draft } = wizard;
		const wanted = JSON.stringify( [ kind, template, count, depends, round ] );
		useEffect( () => {
			let stopped = false;
			setPrice( null );
			post( '/' + draft.id + '/preis', { kind, template, count } ).then(
				( answer ) => ! stopped && setPrice( answer ),
				( error ) => ! stopped && setPrice( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ wanted ] );
		const ready = price && price.usd !== null && ! price.refusal;
		const order = () =>
			run( async () => {
				try {
					// After a lost answer the same number finds the same order.
					await wizard.act( kind === 'video' ? '/video' : '/bilder', { id: number.current, kind, template, count, usd: price.usd } );
					number.current = uuid();
				} catch ( error ) {
					setRound( ( value ) => value + 1 );
					throw error;
				}
			} );
		return el(
			Fragment,
			null,
			el(
				'div',
				{ role: 'status' },
				! price && el( 'p', { className: 'anh-an-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
				price && price.usd !== null && el( 'p', { className: 'anh-an-price' }, sprintf( sentence, dollars( price.usd ) ) ),
				price && price.refusal && el( 'p', { className: 'anh-r-note is-error' }, price.refusal ),
				price && price.note && el( 'p', { className: 'anh-an-soft' }, price.note )
			),
			note && el( 'p', { className: 'anh-an-soft' }, note ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', disabled: ! ready, isBusy: busy, 'aria-disabled': busy, onClick: order }, button ) )
		);
	}

	/* translators: %s: price. */
	const PICTURE_PRICE = __( 'This picture costs %s.', 'autonewshost' );

	/* Paid picture of one kind, or how the running order is doing. */
	function PayPicture( { wizard, kind, template, count, button, depends, sentence = PICTURE_PRICE } ) {
		const { draft } = wizard;
		const [ busy, run ] = useClick();
		const last = draft.orders.find( ( order ) => order.kind === kind );
		const running = draft.orders.find( ( order ) => order.open );
		if ( ! draft.connected ) {
			return el( 'p', { className: 'anh-r-note' }, __( 'There is no connection to fal. An administrator can set one up; an own picture works without it.', 'autonewshost' ) );
		}
		if ( running && running !== last ) {
			return el( Working, { running: true }, __( 'Another picture is being made. You can order the next one when it is ready.', 'autonewshost' ) );
		}
		if ( running ) {
			return el(
				Fragment,
				null,
				el( Working, { running: isWorking( running.state ) }, states[ running.state ] || states.running ),
				el( 'p', { className: 'anh-an-soft' }, dollars( running.usd ) + '. ' + __( 'You can leave this page. The order goes on and is not paid again.', 'autonewshost' ) )
			);
		}
		const bad = last && ( last.state === 'failed' || last.state === 'unclear' );
		return el(
			Fragment,
			null,
			bad && el( 'p', { className: 'anh-r-note is-error', role: 'status' }, states[ last.state ], last.error && ' ' + last.error ),
			bad && last.again && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => run( () => wizard.act( '/bilder/' + last.id ) ) }, __( 'Fetch again, free of charge', 'autonewshost' ) ) ),
			el( Pay, { wizard, kind, template, count, depends: [ depends, draft.fields.format ], sentence, button } )
		);
	}

	/* Pictures of the draft, to choose the one for the person. */
	function Gallery( { wizard, title, kinds: shown } ) {
		const { draft } = wizard;
		const list = draft.pictures.filter( ( picture ) => shown.includes( picture.kind ) || picture.id === draft.picture );
		return list.length > 0 && el(
			Part,
			{ title },
			el(
				'ul',
				{ className: 'anh-an-grid' },
				list.map( ( picture, index ) =>
					el(
						'li',
						{ key: picture.id },
						el(
							'div',
							{ className: 'anh-an-tile' + ( picture.id === draft.picture ? ' is-chosen' : '' ) },
							/* translators: %d: number of a picture. */
							el( 'img', { src: picture.url, alt: sprintf( __( 'Picture %d', 'autonewshost' ), index + 1 ), loading: 'lazy' } ),
							el(
								'span',
								{ className: 'anh-an-text' },
								el( 'span', { className: 'anh-an-soft' }, picture.role ? viewNames[ picture.role ] : kinds[ picture.kind ] ),
								picture.check && picture.check.error && el( 'span', { className: 'anh-an-error' }, picture.check.error ),
								picture.check && picture.check.hint && el( 'span', { className: 'anh-an-note' }, picture.check.hint ),
								picture.id === draft.picture
									? el( 'strong', null, __( 'Chosen', 'autonewshost' ) )
									: el( Button, { variant: 'secondary', onClick: () => wizard.save( { picture: picture.id } ) }, __( 'Choose', 'autonewshost' ) ),
								el( Checklist, { wizard, picture } )
							)
						)
					)
				)
			)
		);
	}

	/* The way on at the end of a step. */
	function Next( { href, children } ) {
		return el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', href }, children ) );
	}

	/*
	 * The visual style of the person. A choice is stored at once; an own style when its text is
	 * left, because it does not count without one.
	 */
	function VisualStyle( { wizard } ) {
		const { draft, errors, save } = wizard;
		const choices = useData( '/autonewshost/v1/sendungen/stile' );
		const [ look, setLook ] = useState( { style: draft.style, text: draft.style_text } );
		const sent = useRef( look );
		const store = ( next ) => {
			const text = next.style === 'own' ? next.text.trim() : '';
			if ( errors.style || next.style !== sent.current.style || text !== sent.current.text ) {
				sent.current = { style: next.style, text };
				save( { style: next.style, style_text: text }, 'style' );
			}
		};
		useEffect( () => {
			// The error belongs to a choice that is gone; the stored one is shown now.
			if ( errors.style ) {
				store( look );
			}
		}, [] );
		return el(
			'div',
			{
				className: 'anh-an-field',
				onBlur: ( event ) => {
					if ( ! event.currentTarget.contains( event.relatedTarget ) ) {
						store( look );
					}
				},
			},
			choices.error && el( Failure, { error: choices.error, retry: choices.reload } ),
			choices.data && el( api.StylePicker, {
				choices: choices.data,
				...look,
				none: { ...api.NO_OWN_STYLE, note: __( 'No style of their own: photorealistic here, and in a show the style of the show applies.', 'autonewshost' ) },
				onChange: ( next ) => {
					setLook( next );
					if ( next.style !== 'own' || ( next.style !== look.style && next.text.trim() ) ) {
						store( next );
					}
				},
			} ),
			choices.data && el( 'p', { className: 'anh-an-soft' }, __( 'It goes along into every show and applies to new pictures. Pictures that exist stay as they are; new ones are made only when you click, and you see the price before.', 'autonewshost' ) ),
			errors.style && el( 'p', { className: 'anh-an-error', role: 'alert' }, errors.style )
		);
	}

	/* Steps. */

	function Describe( { wizard, href } ) {
		const { draft, errors, save } = wizard;
		const field = ( name, value ) => save( { fields: { [ name ]: value } }, name );
		return el(
			Part,
			{ first: true },
			el( 'p', { className: 'anh-r-note' }, __( 'Describe an invented person. Do not name or describe a real one, and do not write that somebody should look like a real person.', 'autonewshost' ) ),
			el( Text, { label: __( 'Name', 'autonewshost' ), help: __( 'An invented name. It does not go into the picture.', 'autonewshost' ), required: true, max: 100, stored: draft.fields.name || '', error: errors.name, onSave: ( value ) => field( 'name', value ) } ),
			fields.map( ( { name, label, choices } ) => el( Text, { key: name, label, choices, max: draft.limits.field, stored: draft.fields[ name ] || '', error: errors[ name ], onSave: ( value ) => field( name, value ) } ) ),
			el( VisualStyle, { wizard } ),
			el( SelectControl, { ...control, label: __( 'Format', 'autonewshost' ), help: __( 'Shape of the finished picture. Landscape suits the studio.', 'autonewshost' ), value: draft.fields.format || 'landscape', options: formats, onChange: ( value ) => field( 'format', value ) } ),
			el( SelectControl, {
				...control,
				label: __( 'Proposals in the overview', 'autonewshost' ),
				value: String( draft.fields.panels || '4' ),
				options: [
					{ value: '3', label: __( 'Three side by side', 'autonewshost' ) },
					{ value: '4', label: __( 'Four in two rows', 'autonewshost' ) },
				],
				onChange: ( value ) => field( 'panels', value ),
			} ),
			el( Next, { href: href( 'bild' ) }, __( 'On to the picture', 'autonewshost' ) )
		);
	}

	/* The overview with numbers to click, and the frame that will be cut out. */
	function Overview( { wizard, order, role } ) {
		const { draft } = wizard;
		const [ columns, rows ] = order.grid;
		const [ rect, setRect ] = useState( null );
		const [ panel, setPanel ] = useState( -1 );
		const [ busy, run ] = useClick();
		const stage = useRef( null );
		const drag = useRef( null );
		const panelRole = useRef( 'front' );
		const picture = draft.pictures.find( ( { id } ) => id === order.image );
		if ( ! picture ) {
			return null;
		}
		const share = ( value ) => value * 100 + '%';
		const clamp = ( value, max ) => Math.min( max, Math.max( 0, value ) );
		const area = ( index ) => ( { x: ( index % columns ) / columns, y: Math.floor( index / columns ) / rows, width: 1 / columns, height: 1 / rows } );
		const move = ( change ) =>
			setRect( ( old ) => {
				const next = { ...old, ...change };
				return { ...next, x: clamp( next.x, 1 - next.width ), y: clamp( next.y, 1 - next.height ) };
			} );
		const choose = ( index ) => {
			const { x, y, width, height } = area( index );
			setPanel( index );
			panelRole.current = [ 'front', 'side', 'full' ][ index ];
			// A little inside, so that the line between the proposals stays out.
			setRect( { x: x + width * 0.015, y: y + height * 0.015, width: width * 0.97, height: height * 0.97 } );
		};
		const range = ( name, label, min ) =>
			el( RangeControl, { ...control, label, min, max: 100, step: 0.5, value: Math.round( rect[ name ] * 1000 ) / 10, onChange: ( value ) => move( { [ name ]: value / 100 } ) } );
		return el(
			Part,
			{ title: role ? __( 'Cut out a view', 'autonewshost' ) : __( 'Choose a proposal', 'autonewshost' ) },
			el(
				'div',
				{ className: 'anh-an-stage', ref: stage },
				el( 'img', { src: picture.url, alt: __( 'Overview with several proposals', 'autonewshost' ) } ),
				Array.from( { length: columns * rows }, ( unused, index ) => {
					const { x, y, width, height } = area( index );
					return el(
						'button',
						{
							key: index,
							type: 'button',
							className: 'anh-an-panel',
							style: { left: share( x ), top: share( y ), width: share( width ), height: share( height ) },
							'aria-pressed': panel === index,
							/* translators: %d: number of a proposal. */
							'aria-label': sprintf( __( 'Proposal %d', 'autonewshost' ), index + 1 ),
							onClick: () => choose( index ),
						},
						el( 'span', { 'aria-hidden': true }, index + 1 )
					);
				} ),
				rect && el( 'div', {
					className: 'anh-an-frame',
					style: { left: share( rect.x ), top: share( rect.y ), width: share( rect.width ), height: share( rect.height ) },
					onPointerDown: ( event ) => {
						event.currentTarget.setPointerCapture( event.pointerId );
						drag.current = { x: event.clientX, y: event.clientY, rect };
					},
					onPointerMove: ( event ) => {
						if ( drag.current ) {
							const box = stage.current.getBoundingClientRect();
							move( { x: drag.current.rect.x + ( event.clientX - drag.current.x ) / box.width, y: drag.current.rect.y + ( event.clientY - drag.current.y ) / box.height } );
						}
					},
					onPointerUp: () => {
						drag.current = null;
					},
					onPointerCancel: () => {
						drag.current = null;
					},
				} )
			),
			! rect && el( 'p', { className: 'anh-an-soft' }, role ? __( 'Click 1 for the front, 2 for the side, 3 for the whole figure. Cutting out is free of charge.', 'autonewshost' ) : __( 'Click the number of the person you like. Cutting out is free of charge.', 'autonewshost' ) ),
			rect && el( 'p', { className: 'anh-an-soft' }, __( 'If the proposals are not cleanly separated, move the frame before you cut.', 'autonewshost' ) ),
			rect && el(
				'details',
				null,
				el( 'summary', null, __( 'Adjust the frame', 'autonewshost' ) ),
				el( 'div', { className: 'anh-an-ranges' }, range( 'x', __( 'From left (%)', 'autonewshost' ), 0 ), range( 'y', __( 'From top (%)', 'autonewshost' ), 0 ), range( 'width', __( 'Width (%)', 'autonewshost' ), 10 ), range( 'height', __( 'Height (%)', 'autonewshost' ), 10 ) )
			),
			rect && el(
				'div',
				{ className: 'anh-r-actions' },
				el(
					Button,
					{
						variant: 'primary',
						isBusy: busy,
						'aria-disabled': busy,
						onClick: () =>
							run( async () => {
								await wizard.act( '/ausschnitt', { order: order.id, ...rect, ...( role ? { role: panelRole.current } : {} ) } );
								notify( role ? __( 'Cut out and marked for the digital figure.', 'autonewshost' ) : __( 'Cut out and chosen.', 'autonewshost' ) );
							} ),
					},
					role ? __( 'Cut out and mark', 'autonewshost' ) : __( 'Cut out and choose', 'autonewshost' )
				)
			)
		);
	}

	/* Names of the views of a person, as the import and Figure know them. */
	const viewNames = {
		front: __( 'From the front', 'autonewshost' ),
		side: __( 'Half profile', 'autonewshost' ),
		full: __( 'Whole figure', 'autonewshost' ),
	};

	/* What a person ticks off beside a picture. The ticks are not stored; they only help the eye. */
	function Checklist( { wizard, picture } ) {
		const items = ( wizard.draft.todo || {} )[ picture.role || '' ] || [];
		const [ ticked, setTicked ] = useState( {} );
		if ( ! items.length ) {
			return null;
		}
		return el(
			'details',
			null,
			el( 'summary', null, __( 'To tick off', 'autonewshost' ) ),
			items.map( ( text ) =>
				el( CheckboxControl, {
					key: text,
					...plain,
					label: text,
					checked: Boolean( ticked[ text ] ),
					onChange: ( value ) => setTicked( ( current ) => ( { ...current, [ text ]: value } ) ),
				} )
			)
		);
	}

	/*
	 * Several own pictures at once or a ZIP, by the common import of the workspace. The names of the
	 * files say which view they are, and the confirmation of the rights counts for all of them.
	 */
	function OwnPictures( { wizard } ) {
		const { draft } = wizard;
		const Import = ( window.anhBildImport || {} ).Import;
		const targets = [ 'front', 'side', 'full' ];
		async function taken( files ) {
			const pictures = ( files || [] ).map( ( file ) => ( { id: file.id, role: file.target || '' } ) );
			if ( ! pictures.length ) {
				return;
			}
			await wizard.save( { pictures } );
			notify( sprintf( __( '%d pictures belong to the person now.', 'autonewshost' ), pictures.length ) );
		}
		return el(
			'details',
			null,
			el( 'summary', null, __( 'Several own pictures or a ZIP', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-an-fold' },
				el( 'p', { className: 'anh-an-soft' }, __( 'The names of the files say which view they are: front, side and full, as JPEG, PNG or WebP. Further pictures of the person are allowed without a view. The confirmation of the rights counts for all pictures at once.', 'autonewshost' ) ),
				el(
					'details',
					null,
					el( 'summary', null, __( 'Prompt to copy for another service', 'autonewshost' ) ),
					el( 'p', { className: 'anh-an-full' }, draft.import_prompt ),
					el( Button, { variant: 'secondary', onClick: () => copy( draft.import_prompt ) }, __( 'Copy the prompt', 'autonewshost' ) )
				),
				Import
					? el( Import, { group: 'person', targets, source: '', rights: '', onTaken: taken } )
					: el( 'p', { className: 'anh-an-soft' }, __( 'The upload is not available in this browser.', 'autonewshost' ) )
			)
		);
	}

	function Upload( { wizard } ) {
		const [ file, setFile ] = useState( null );
		const [ confirmed, setConfirmed ] = useState( false );
		const [ round, setRound ] = useState( 0 );
		const [ busy, run ] = useClick();
		return el(
			'details',
			null,
			el( 'summary', null, __( 'Use an own picture instead', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-an-fold' },
				el( 'p', { className: 'anh-an-soft' }, __( 'One person, face fully visible, mouth closed, looking into the camera. JPEG, PNG or WebP.', 'autonewshost' ) ),
				el( 'input', { key: round, type: 'file', accept: 'image/jpeg,image/png,image/webp', 'aria-label': __( 'Own picture', 'autonewshost' ), onChange: ( event ) => setFile( event.target.files[ 0 ] || null ) } ),
				el( CheckboxControl, { ...plain, label: __( 'I have the rights to this picture. It shows no real person, or that person has agreed.', 'autonewshost' ), checked: confirmed, onChange: setConfirmed } ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{
							variant: 'secondary',
							disabled: ! file || ! confirmed,
							isBusy: busy,
							'aria-disabled': busy,
							onClick: () =>
								run( async () => {
									const body = new window.FormData();
									body.append( 'file', file );
									body.append( 'confirmed', '1' );
									await wizard.act( '/hochladen', body );
									setFile( null );
									setRound( round + 1 );
								} ),
						},
						__( 'Upload and choose', 'autonewshost' )
					)
				)
			)
		);
	}

	/* LoRA. */

	/* Size of a file in words. */
	function megabytes( bytes ) {
		const amount = bytes / 1048576;
		/* translators: %s: number of megabytes. */
		return sprintf( __( '%s MB', 'autonewshost' ), amount.toLocaleString( document.documentElement.lang || undefined, { maximumFractionDigits: amount < 10 ? 1 : 0 } ) );
	}

	/*
	 * Import of a LoRA, or with `lora` the change of its details. `send( body )` stores it and
	 * throws on errors.
	 */
	function LoraForm( { lora, form, send, onDone } ) {
		const [ values, setValues ] = useState( {
			source: 'hub',
			address: '',
			base: lora ? lora.base : '',
			base_name: lora && lora.base === 'other' ? lora.base_name : '',
			trigger: lora ? lora.trigger : '',
			scale: String( lora ? lora.scale : 1 ),
			licence: lora ? lora.licence : '',
			base_licence: lora ? lora.base_licence : '',
		} );
		const [ file, setFile ] = useState( null );
		const [ confirmed, setConfirmed ] = useState( false );
		const [ error, setError ] = useState( '' );
		const [ busy, run ] = useClick();
		const set = ( change ) => setValues( ( old ) => ( { ...old, ...change } ) );
		const text = ( name, label, props = {} ) => el( TextControl, { ...control, type: 'text', label, maxLength: 100, value: values[ name ], onChange: ( value ) => set( { [ name ]: value } ), ...props } );
		const limit = Math.min( form.upload_bytes, form.max_bytes );
		const tooLarge = values.source === 'file' && file && file.size > limit;
		const upload = values.source === 'file';
		const ready = values.base && ( lora || ( confirmed && ( upload ? file && ! tooLarge : values.address.trim() ) ) );
		const submit = ( event ) => {
			event.preventDefault();
			run( async () => {
				const body = new window.FormData();
				Object.entries( values ).filter( ( [ name ] ) => ! lora || ! [ 'source', 'address' ].includes( name ) ).forEach( ( [ name, value ] ) => body.append( name, value ) );
				if ( ! lora ) {
					body.append( 'confirmed', confirmed ? '1' : '0' );
					if ( upload ) {
						body.append( 'file', file );
					}
				}
				setError( '' );
				try {
					await send( body );
				} catch ( failure ) {
					setError( errorText( failure ) );
					return;
				}
				notify( lora ? __( 'Saved.', 'autonewshost' ) : __( 'The LoRA is imported.', 'autonewshost' ) );
				onDone();
			} );
		};
		return el(
			'form',
			{ className: 'anh-an-fold', onSubmit: submit },
			! lora && el( SelectControl, {
				...control,
				label: __( 'Where the LoRA comes from', 'autonewshost' ),
				value: values.source,
				options: [
					{ value: 'hub', label: __( 'Name at Hugging Face', 'autonewshost' ) },
					{ value: 'url', label: __( 'Address on the web', 'autonewshost' ) },
					{ value: 'file', label: __( 'File from this device', 'autonewshost' ) },
				],
				onChange: ( source ) => set( { source, address: '' } ),
			} ),
			! lora && values.source === 'hub' && text( 'address', __( 'Name at Hugging Face', 'autonewshost' ), { maxLength: 200, placeholder: __( 'owner/name', 'autonewshost' ), help: __( 'Only public repositories. The file is not copied; fal loads it there.', 'autonewshost' ) } ),
			! lora && values.source === 'url' && text( 'address', __( 'Address of the .safetensors file', 'autonewshost' ), { type: 'url', maxLength: 2000, placeholder: 'https://', help: __( 'Must be reachable without signing in. The file is not copied; fal loads it there.', 'autonewshost' ) } ),
			! lora && upload && el(
				'div',
				{ className: 'anh-an-field' },
				el( 'input', { type: 'file', accept: '.safetensors', 'aria-label': __( 'LoRA file', 'autonewshost' ), onChange: ( event ) => setFile( event.target.files[ 0 ] || null ) } ),
				/* translators: %s: size, for example "64 MB". */
				el( 'p', { className: 'anh-an-soft' }, sprintf( __( 'Only .safetensors, at most %s on this server.', 'autonewshost' ), megabytes( limit ) ) ),
				/* translators: 1: size of the file, 2: largest size. */
				tooLarge && el( 'p', { className: 'anh-an-error', role: 'alert' }, sprintf( __( 'The file has %1$s, this server takes at most %2$s. Use a name at Hugging Face or an address instead, or have the limit raised.', 'autonewshost' ), megabytes( file.size ), megabytes( limit ) ) )
			),
			el( SelectControl, {
				...control,
				label: __( 'Base model', 'autonewshost' ),
				help: __( 'The model the LoRA was made for. The page of the LoRA names it.', 'autonewshost' ),
				value: values.base,
				options: [
					{ value: '', label: __( 'Please choose', 'autonewshost' ), disabled: true },
					...Object.entries( form.bases ).map( ( [ value, { label } ] ) => ( { value, label } ) ),
					{ value: 'other', label: __( 'Another one (not usable yet)', 'autonewshost' ) },
				],
				onChange: ( base ) => set( { base, base_licence: form.bases[ base ] ? form.bases[ base ].licence : '' } ),
			} ),
			values.base === 'other' && text( 'base_name', __( 'Name of the base model', 'autonewshost' ), { required: true } ),
			text( 'trigger', __( 'Trigger word', 'autonewshost' ), { help: __( 'The word the LoRA reacts to. ANH puts it in front of every description.', 'autonewshost' ) } ),
			text( 'scale', __( 'Strength', 'autonewshost' ), { type: 'number', min: 0, max: 4, step: 0.05, help: __( 'From 0 to 4, usually 1.', 'autonewshost' ) } ),
			text( 'licence', __( 'Licence of the LoRA', 'autonewshost' ), { required: Boolean( lora ) || values.source !== 'hub', help: ! lora && values.source === 'hub' ? __( 'If you leave it empty, ANH takes the one the page names.', 'autonewshost' ) : undefined } ),
			text( 'base_licence', __( 'Licence of the base model', 'autonewshost' ), { required: true, help: __( 'Check whether both licences allow your use. Some exclude commercial use.', 'autonewshost' ) } ),
			! lora && el( CheckboxControl, { ...plain, label: __( 'I may use this LoRA. It shows no real person, or that person has agreed.', 'autonewshost' ), checked: confirmed, onChange: setConfirmed } ),
			! lora && el( 'p', { className: 'anh-an-soft' }, __( 'Your name and the time of this confirmation are stored with the LoRA.', 'autonewshost' ) ),
			error && el( 'p', { className: 'anh-r-note is-error', role: 'alert' }, error ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', type: 'submit', disabled: ! ready, isBusy: busy, 'aria-disabled': busy }, lora ? __( 'Save', 'autonewshost' ) : __( 'Check and import', 'autonewshost' ) ),
				onDone.cancel && el( Button, { variant: 'tertiary', onClick: onDone.cancel }, __( 'Cancel', 'autonewshost' ) )
			)
		);
	}

	/* The LoRA of a person: what is known about it, import, change and removal. */
	function LoraPanel( { lora, form, send, remove } ) {
		const [ mode, setMode ] = useState( '' );
		const [ busy, run ] = useClick();
		const close = () => setMode( '' );
		const done = Object.assign( close, { cancel: lora ? close : undefined } );
		if ( ! lora || mode === 'import' ) {
			return el(
				Fragment,
				null,
				el( 'p', { className: 'anh-an-soft' }, __( 'A LoRA is a small file that teaches an image model one invented person, so that new pictures show the same face. Accepted are only .safetensors files, because other formats can hold program code.', 'autonewshost' ) ),
				lora && el( 'p', { className: 'anh-r-note' }, __( 'The new LoRA takes the place of the present one.', 'autonewshost' ) ),
				el( LoraForm, { key: 'import', form, send, onDone: done } )
			);
		}
		const suggested = lora.suggestion && lora.suggestion !== lora.base ? form.bases[ lora.suggestion ].label : '';
		return el(
			Fragment,
			null,
			lora.problem && el( 'p', { className: 'anh-r-note is-error' }, el( 'strong', null, lora.base === 'other' ? __( 'Not usable yet', 'autonewshost' ) : __( 'Not usable', 'autonewshost' ) ), lora.base === 'other' ? __( 'The LoRA is stored, but ANH knows no way to make pictures with this base model at fal. Nothing can be ordered with it.', 'autonewshost' ) : lora.problem ),
			/* translators: %s: name of a base model. */
			suggested && el( 'p', { className: 'anh-r-note' }, sprintf( __( 'The file itself points to the base model %s. Check your choice.', 'autonewshost' ), suggested ) ),
			mode === 'change'
				? el( LoraForm, { key: 'change', lora, form, send, onDone: done } )
				: el(
					Fragment,
					null,
					el(
						'dl',
						{ className: 'anh-an-facts' },
						[
							[ __( 'File', 'autonewshost' ), lora.name + ', ' + megabytes( lora.size ) ],
							[ __( 'Base model', 'autonewshost' ), lora.base_name ],
							lora.hint && [ __( 'Stated in the file', 'autonewshost' ), lora.hint ],
							[ __( 'Trigger word', 'autonewshost' ), lora.trigger ],
							[ __( 'Strength', 'autonewshost' ), lora.scale.toLocaleString( document.documentElement.lang || undefined ) ],
							[ __( 'Licence of the LoRA', 'autonewshost' ), lora.licence ],
							[ __( 'Licence of the base model', 'autonewshost' ), lora.base_licence ],
							[ __( 'Right of use confirmed', 'autonewshost' ), [ lora.confirmed_by, wp.date.dateI18n( wp.date.getSettings().formats.datetime, lora.confirmed_at * 1000 ) ].filter( Boolean ).join( ', ' ) ],
						].filter( Boolean ).map( ( [ term, value ] ) => el( Fragment, { key: term }, el( 'dt', null, term ), el( 'dd', null, value || '–' ) ) )
					),
					mode === 'remove' && el( 'p', { className: 'anh-r-note' }, __( 'ANH deletes its file and details. A copy at fal stays until it expires there, and pictures you have made stay.', 'autonewshost' ) ),
					el(
						'div',
						{ className: 'anh-r-actions' },
						mode === 'remove'
							? el(
								Fragment,
								null,
								el( Button, { variant: 'primary', isDestructive: true, isBusy: busy, 'aria-disabled': busy, onClick: () => run( async () => {
									await remove();
									close();
								} ) }, __( 'Really remove', 'autonewshost' ) ),
								el( Button, { variant: 'tertiary', onClick: close }, __( 'Cancel', 'autonewshost' ) )
							)
							: el(
								Fragment,
								null,
								el( Button, { variant: 'secondary', onClick: () => setMode( 'change' ) }, __( 'Change the details', 'autonewshost' ) ),
								el( Button, { variant: 'secondary', onClick: () => setMode( 'import' ) }, __( 'Import another LoRA', 'autonewshost' ) ),
								el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setMode( 'remove' ) }, __( 'Remove the LoRA', 'autonewshost' ) )
							)
					)
				)
		);
	}

	/* The same on the page of a person; `onSaved` gets the changed person. */
	function Lora( { member, onSaved } ) {
		const path = BASE + '/mitarbeiter/' + member.id + '/lora';
		return el(
			'div',
			{ className: 'anh-an' },
			el( 'style', null, CSS ),
			el(
				'div',
				{ className: 'anh-an-part is-first' },
				el( LoraPanel, {
					lora: member.lora,
					form: member.lora_form,
					send: async ( body ) => onSaved( await wp.apiFetch( { path, method: 'POST', body } ) ),
					remove: async () => onSaved( await wp.apiFetch( { path, method: 'DELETE' } ) ),
				} ),
				member.lora && ! member.lora.problem && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', href: link( AREA, 'person', member.id ) }, __( 'Make portraits with it', 'autonewshost' ) ) )
			)
		);
	}

	/* Portraits from the LoRA in the assistant. */
	function LoraPortraits( { wizard, open: opened, first } ) {
		const { draft } = wizard;
		const { lora, lora_form: form } = draft;
		const [ count, setCount ] = useState( 3 );
		const usable = lora && ! lora.problem;
		const panel = el( LoraPanel, { lora, form, send: ( body ) => wizard.act( '/lora', body ), remove: () => wizard.act( '/lora', undefined, 'DELETE' ) } );
		return el(
			Part,
			{ title: __( 'Portraits with a LoRA', 'autonewshost' ), first },
			! lora && ! opened && el( 'details', null, el( 'summary', null, __( 'Import a LoRA', 'autonewshost' ) ), el( 'div', { className: 'anh-an-fold' }, panel ) ),
			! lora && opened && panel,
			lora && ! usable && panel,
			usable && el(
				Fragment,
				null,
				/* translators: 1: name of a file, 2: name of a base model. */
				el( 'p', { className: 'anh-an-soft' }, sprintf( __( 'Several pictures of the same invented person from %1$s (%2$s). You choose one afterwards.', 'autonewshost' ), lora.name, lora.base_name ) ),
				el( 'details', null, el( 'summary', null, __( 'Details of the LoRA', 'autonewshost' ) ), el( 'div', { className: 'anh-an-fold' }, panel ) ),
				el( SelectControl, { ...control, label: __( 'Number of proposals', 'autonewshost' ), value: String( count ), options: [ 2, 3, 4 ].map( ( value ) => ( { value: String( value ), label: String( value ) } ) ), onChange: ( value ) => setCount( Number( value ) ) } ),
				el( PromptText, { wizard, kind: 'lora' } ),
				el(
					'p',
					{ className: 'anh-r-note' },
					lora.source === 'file'
						/* translators: %d: number of hours. */
						? sprintf( __( 'With the order, ANH uploads the file to the storage of fal, free of charge. Whoever knows its long random address there can load it. ANH shows the address to nobody and asks fal to delete the file after %d hours. Large files take a few minutes.', 'autonewshost' ), form.hours )
						: __( 'With the order, fal gets the address of the file and loads it from there. fal may keep a copy for a while.', 'autonewshost' )
				),
				el( PayPicture, {
					wizard,
					kind: 'lora',
					count,
					depends: [ lora.base, lora.scale ],
					/* translators: %s: price. */
					sentence: __( 'These pictures cost %s together.', 'autonewshost' ),
					button: __( 'Make the portraits', 'autonewshost' ),
				} )
			)
		);
	}

	/* Side view and whole figure, offered while one of them is missing. */
	function Views( { wizard, template } ) {
		const { draft } = wizard;
		const sheet = draft.orders.find( ( order ) => order.kind === 'views' && order.image );
		const missing = ! draft.figure.side || ! draft.figure.full;
		const marked = [
			[ 'front', __( 'Face from the front', 'autonewshost' ) ],
			[ 'side', __( 'Face from the side', 'autonewshost' ) ],
			[ 'full', __( 'Whole figure', 'autonewshost' ) ],
		].filter( ( [ role ] ) => draft.figure[ role ] );
		return el(
			Fragment,
			null,
			el(
				Part,
				{ title: __( 'Digital figure: more views', 'autonewshost' ) },
				el( 'p', { className: 'anh-an-soft' }, __( 'Some video models can use more than one picture of a person. One overview shows the face from the front and from the side and the whole figure. You can go on without it.', 'autonewshost' ) ),
				marked.length > 0 && el( 'p', null, __( 'Marked:', 'autonewshost' ) + ' ' + marked.map( ( [ , label ] ) => label ).join( ', ' ) ),
				( missing || draft.orders.some( ( order ) => order.kind === 'views' && order.open ) ) && el( PromptText, { wizard, kind: 'views' } ),
				( missing || draft.orders.some( ( order ) => order.kind === 'views' && order.open ) ) && el( PayPicture, { wizard, kind: 'views', template, button: __( 'Make the views', 'autonewshost' ) } )
			),
			sheet && el( Overview, { key: sheet.id, wizard, order: sheet, role: true } )
		);
	}

	function Picture( { wizard, href, part } ) {
		const { draft } = wizard;
		const onTop = Boolean( draft.lora ) || part === 'lora';
		const portraits = el( LoraPortraits, { key: 'lora', wizard, open: part === 'lora', first: onTop } );
		const overview = draft.orders.find( ( order ) => order.kind === 'overview' && order.image );
		const chosen = draft.pictures.find( ( picture ) => picture.id === draft.picture );
		return el(
			Fragment,
			null,
			onTop && portraits,
			el(
				Part,
				{ title: __( 'Overview with proposals', 'autonewshost' ), first: ! onTop },
				el( 'p', { className: 'anh-an-soft' }, __( 'One picture shows several invented people at once. That costs less than one picture each.', 'autonewshost' ) ),
				el( PromptText, { wizard, kind: 'overview' } ),
				el( PayPicture, { wizard, kind: 'overview', button: overview ? __( 'Make another overview', 'autonewshost' ) : __( 'Make the overview', 'autonewshost' ) } ),
				el( OwnPictures, { wizard } ),
				el( Upload, { wizard } ),
				hasArea( 'fal' ) && el( 'p', null, el( 'a', { href: draft.member ? link( 'fal', 'person', draft.member.id ) : link( 'fal' ) }, __( 'Choose from fal', 'autonewshost' ) ) )
			),
			! onTop && portraits,
			overview && el( Overview, { key: overview.id, wizard, order: overview } ),
			chosen && el(
				Part,
				{ title: __( 'Work out the chosen picture', 'autonewshost' ) },
				el( 'p', { className: 'anh-an-soft' }, __( 'Makes a large, complete picture of the same person. The chosen picture is sent to fal as a template. You can also go on without this step.', 'autonewshost' ) ),
				el( 'img', { className: 'anh-an-look', src: chosen.url, alt: __( 'Chosen picture', 'autonewshost' ) } ),
				el( PromptText, { wizard, kind: 'portrait' } ),
				el( PayPicture, { wizard, kind: 'portrait', template: chosen.id, button: __( 'Work out the picture', 'autonewshost' ) } )
			),
			el( Gallery, { wizard, title: __( 'Picture of the person', 'autonewshost' ), kinds: [ 'cut', 'portrait', 'lora', 'upload', 'member' ] } ),
			chosen && el( Views, { wizard, template: chosen.id } ),
			chosen && el( Next, { href: href( 'kleidung' ) }, __( 'On to the clothes', 'autonewshost' ) )
		);
	}

	function Clothes( { wizard, href } ) {
		const { draft, errors, save } = wizard;
		const chosen = draft.pictures.find( ( picture ) => picture.id === draft.picture );
		if ( ! chosen ) {
			return el( Part, { first: true }, el( 'p', null, __( 'Choose a picture first.', 'autonewshost' ) ), el( Next, { href: href( 'bild' ) }, __( 'Back to the picture', 'autonewshost' ) ) );
		}
		const usable = draft.pictures.filter( ( picture ) => picture.kind !== 'overview' && picture.kind !== 'views' );
		const store = ( show, picture ) => save( { shows: { ...Object.fromEntries( draft.shows.filter( ( entry ) => entry.picture ).map( ( entry ) => [ entry.id, entry.picture ] ) ), [ show ]: Number( picture ) } } );
		return el(
			Fragment,
			null,
			el(
				Part,
				{ title: __( 'Other clothes', 'autonewshost' ), first: true },
				el( 'p', { className: 'anh-an-soft' }, __( 'Only the clothes change, the face stays. The chosen picture is sent to fal as a template. This step can be left out.', 'autonewshost' ) ),
				el( 'img', { className: 'anh-an-look', src: chosen.url, alt: __( 'Chosen picture', 'autonewshost' ) } ),
				el( Text, { label: __( 'New clothes', 'autonewshost' ), choices: outfits, max: draft.limits.field, stored: draft.fields.outfit || '', error: errors.outfit, onSave: ( value ) => save( { fields: { outfit: value } }, 'outfit' ) } ),
				el( PromptText, { wizard, kind: 'outfit' } ),
				el( PayPicture, { wizard, kind: 'outfit', template: chosen.id, button: __( 'Change the clothes', 'autonewshost' ) } )
			),
			el( Gallery, { wizard, title: __( 'Picture of the person', 'autonewshost' ), kinds: [ 'outfit' ] } ),
			el(
				Part,
				{ title: __( 'From the wardrobe', 'autonewshost' ) },
				el( 'p', { className: 'anh-an-soft' }, __( 'An outfit that is in the wardrobe costs nothing and is used again. Pictures from the wardrobe are among the pictures above and can be chosen for a show.', 'autonewshost' ) ),
				draft.member && el( Button, { variant: 'secondary', href: link( AREA, 'garderobe', draft.member.id ) }, __( 'Add an outfit with a picture of clothes', 'autonewshost' ) ),
				! draft.member && el( 'p', { className: 'anh-r-note' }, __( 'The wardrobe opens as soon as the person is in the team, in the last step.', 'autonewshost' ) )
			),
			el(
				Part,
				{ title: __( 'Clothes per show', 'autonewshost' ) },
				el( 'p', { className: 'anh-an-soft' }, __( 'Without a choice, a show uses the picture of the person.', 'autonewshost' ) ),
				draft.shows.length === 0 && el( 'p', { className: 'anh-r-empty' }, __( 'This newsroom has no show yet.', 'autonewshost' ) ),
				el(
					'div',
					null,
					draft.shows.map( ( show ) => {
						const picture = usable.find( ( { id } ) => id === show.picture ) || chosen;
						return el(
							'div',
							{ key: show.id, className: 'anh-an-show' },
							el( 'img', { src: picture.url, alt: '' } ),
							el( SelectControl, {
								...control,
								label: show.title,
								value: String( show.picture ),
								options: [
									{ value: '0', label: __( 'Picture of the person', 'autonewshost' ) },
									/* translators: 1: number of a picture, 2: kind of picture. */
									...usable.map( ( { id, kind }, index ) => ( { value: String( id ), label: sprintf( __( 'Picture %1$d: %2$s', 'autonewshost' ), index + 1, kinds[ kind ] ) } ) ),
								],
								onChange: ( value ) => store( show.id, value ),
							} )
						);
					} )
				)
			),
			el( Next, { href: href( 'stimme' ) }, __( 'On to the voice', 'autonewshost' ) )
		);
	}

	function Voice( { wizard, href } ) {
		const { draft, save } = wizard;
		const choices = useData( BASE + '/auswahl' );
		const room = useData( BASE + '/' + draft.newsroom_id );
		const [ sound, setSound ] = useState( '' );
		const [ busy, run ] = useClick();
		useEffect( () => setSound( '' ), [ draft.voice ] );
		useEffect( () => ( sound ? () => window.URL.revokeObjectURL( sound ) : undefined ), [ sound ] );
		const failed = choices.error || room.error;
		if ( failed ) {
			return el( Failure, { error: failed, retry: choices.error ? choices.reload : room.reload } );
		}
		if ( ! choices.data || ! room.data ) {
			return el( Loading );
		}
		const { name, ...voice } = api.voiceField( choices.data, room.data, draft.voice );
		const { service } = draft;
		return el(
			Fragment,
			null,
			el(
				Part,
				{ first: true },
				el( SelectControl, { ...control, ...voice, type: undefined, id: 'anh-an-' + name, value: draft.voice, onChange: ( value ) => save( { voice: value } ) } ),
				draft.sample
					? el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => run( async () => setSound( address( await wizard.act( '/hoerprobe' ) ) ) ) }, __( 'Listen to a sample, free of charge', 'autonewshost' ) ) )
					: el( 'p', { className: 'anh-an-soft' }, __( 'There is no sample, because this server does not speak the language of the newsroom with this voice.', 'autonewshost' ) ),
				sound && el( 'audio', { controls: true, autoPlay: true, src: sound } )
			),
			service && el(
				Part,
				{ title: __( 'Voice of the avatar service', 'autonewshost' ) },
				el( 'p', { className: 'anh-an-soft' }, __( 'Speaks only where this server cannot speak by itself.', 'autonewshost' ) ),
				service.voices
					? el( SelectControl, {
						...control,
						label: __( 'Voice of the service', 'autonewshost' ),
						value: service.voice,
						options: [ { value: '', label: __( 'None', 'autonewshost' ) }, ...Object.entries( service.voices ).map( ( [ value, label ] ) => ( { value, label } ) ) ],
						onChange: ( value ) => save( { service_voice: value } ),
					} )
					: el( 'p', null, service.name || __( 'None', 'autonewshost' ), '. ', __( 'Only administrators can change it.', 'autonewshost' ) )
			),
			el( Next, { href: href( 'video' ) }, __( 'On to the test video', 'autonewshost' ) )
		);
	}

	/* The finished test video. */
	function Film( { draft } ) {
		const [ film, setFilm ] = useState( '' );
		const [ error, setError ] = useState( null );
		const { order } = draft.video;
		useEffect( () => {
			let stopped = false;
			let source = '';
			wp.apiFetch( { path: REST + '/' + draft.id + '/video' } ).then(
				( answer ) => {
					if ( ! stopped ) {
						source = address( answer );
						setFilm( source );
					}
				},
				( failure ) => ! stopped && setError( failure )
			);
			return () => {
				stopped = true;
				window.URL.revokeObjectURL( source );
			};
		}, [ order ] );
		if ( error ) {
			return el( Failure, { error } );
		}
		return film ? el( 'video', { src: film, controls: true, playsInline: true, 'aria-label': __( 'Test video', 'autonewshost' ) } ) : el( Loading );
	}

	function TestVideo( { wizard, href } ) {
		const { draft, errors, save } = wizard;
		const { video, limits } = draft;
		const [ busy, run ] = useClick();
		const running = video && video.state === 'running';
		return el(
			Fragment,
			null,
			el(
				Part,
				{ first: true },
				el( Text, {
					label: __( 'Expression and movement', 'autonewshost' ),
					help: __( 'How the person acts while speaking, in every video of the avatar service. Only expression and movement, no clothes and no background. English works best.', 'autonewshost' ),
					rows: 3,
					choices: motions,
					literal: true,
					max: limits.motion,
					stored: draft.motion_prompt,
					error: errors.motion_prompt,
					onSave: ( value ) => save( { motion_prompt: value }, 'motion_prompt' ),
				} ),
				el( Text, {
					label: __( 'Text of the test video', 'autonewshost' ),
					/* translators: 1: lowest, 2: highest number of characters. */
					help: sprintf( __( '%1$d to %2$d characters, which take 5 to 10 seconds.', 'autonewshost' ), limits.text[ 0 ], limits.text[ 1 ] ),
					rows: 3,
					max: limits.text[ 1 ],
					stored: draft.text,
					error: errors.text,
					onSave: ( value ) => save( { text: value }, 'text' ),
				} )
			),
			el(
				Part,
				{ title: __( 'Test video', 'autonewshost' ) },
				running && el( Working, { running: true }, __( 'The test video is being made. That can take several minutes. You can leave this page; nothing is paid again.', 'autonewshost' ) ),
				video && video.state === 'failed' && el( 'p', { className: 'anh-r-note is-error', role: 'status' }, __( 'There is no test video.', 'autonewshost' ), video.error && ' ' + video.error ),
				video && video.state === 'failed' && video.usd > 0 && el( 'p', { className: 'anh-an-soft' }, /* translators: %s: price. */ sprintf( video.refused ? __( 'ANH counts %s to be safe. Whether fal charges it is shown in the billing at fal.', 'autonewshost' ) : __( 'It counts as paid with %s.', 'autonewshost' ), dollars( video.usd ) ) ),
				video && video.again && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => run( () => wizard.act( '/video', { again: true } ) ) }, __( 'Fetch again, free of charge', 'autonewshost' ) ) ),
				video && video.state === 'done' && el( Film, { draft } ),
				video && video.state === 'done' && el(
					'p',
					{ className: 'anh-an-soft' },
					/* translators: %s: price. */
					sprintf( __( 'Made with AI and marked as such. It cost %s and is visible only here.', 'autonewshost' ), dollars( video.usd ) ),
					! video.current && ' ' + __( 'Picture, voice, text or movement have changed since then.', 'autonewshost' )
				),
				// Sound first, then video.
				video && video.via && Object.keys( video.via ).length > 0 && el( 'p', { className: 'anh-an-soft' }, 'fal.ai: ' + [ video.via.speech, video.via.episode ].filter( Boolean ).map( ( via ) => ( via === 'mcp' ? 'MCP' : 'queue.fal.run' ) ).join( ' / ' ) ),
				// Otherwise a paid video would speak with another voice unnoticed.
				! running && draft.voice && ! draft.sample && el( 'p', { className: 'anh-r-note' }, __( 'This server cannot speak with the chosen voice. The test video uses the default voice of the language or the voice of the avatar service.', 'autonewshost' ) ),
				video && video.unchanged && el( 'p', { className: 'anh-r-note' }, __( 'Picture, text, voice, movement and model are the same as with the refused order. It would probably be refused again.', 'autonewshost' ) ),
				! running && el( Pay, {
					wizard,
					kind: 'video',
					depends: [ draft.text, draft.picture, draft.voice, draft.service && draft.service.voice, video && video.order ],
					/* translators: %s: price. */
					sentence: __( 'This video costs at most %s.', 'autonewshost' ),
					note: __( 'It is paid by the second and counts towards the daily limit of the avatar service. Picture and sound are sent to the service.', 'autonewshost' ),
					button: video ? __( 'Make another test video', 'autonewshost' ) : __( 'Make the test video', 'autonewshost' ),
				} )
			),
			el( Next, { href: href( 'fertig' ) }, __( 'On to the last step', 'autonewshost' ) )
		);
	}

	/* What the person still needs, needed and recommended apart, each point with its place. */
	function StillMissing( { wizard } ) {
		const { draft } = wizard;
		const list = draft.missing || [];
		const needed = list.filter( ( point ) => point.needed );
		const recommended = list.filter( ( point ) => ! point.needed );
		const points = ( entries ) =>
			el(
				'ul',
				{ className: 'anh-an-list' },
				entries.map( ( point ) => el( 'li', { key: point.key }, el( 'a', { href: link( ...point.parts ) }, point.label ) ) )
			);
		return el(
			Part,
			{ title: __( 'What is still missing', 'autonewshost' ) },
			! draft.member && el( 'p', { className: 'anh-an-soft' }, __( 'The list appears as soon as the person belongs to the team.', 'autonewshost' ) ),
			draft.member && ! list.length && el( 'p', null, __( 'Nothing is missing. The person can present shows.', 'autonewshost' ) ),
			needed.length > 0 && el( Fragment, null, el( 'p', null, __( 'Needed:', 'autonewshost' ) ), points( needed ) ),
			recommended.length > 0 && el( Fragment, null, el( 'p', { className: 'anh-an-soft' }, __( 'Recommended, but not needed:', 'autonewshost' ) ), points( recommended ) )
		);
	}

	/*
	 * One start picture of the person in a chosen studio, to see whether the room suits them. The
	 * price stands there before the click, and the picture belongs to no show.
	 */
	function StudioProbe( { wizard } ) {
		const { draft } = wizard;
		const [ studio, setStudio ] = useState( 0 );
		const [ quote, setQuote ] = useState( null );
		const [ busy, run ] = useClick();
		useEffect( () => {
			if ( ! studio ) {
				setQuote( null );
				return undefined;
			}
			let stopped = false;
			setQuote( null );
			post( '/' + draft.id + '/preis', { kind: 'probe', studio } ).then(
				( answer ) => ! stopped && setQuote( answer ),
				( error ) => ! stopped && setQuote( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ studio ] );
		const list = ( draft.studios || [] ).map( ( entry ) => ( { value: String( entry.id ), label: entry.title } ) );
		const known = list.length > 0;
		const ready = quote && null !== quote.usd && ! quote.refusal;
		return el(
			Part,
			{ title: __( 'Trial in a studio', 'autonewshost' ) },
			el( 'p', { className: 'anh-an-soft' }, __( 'One start picture of the person in a studio shows whether the room suits them. It is paid once, the price stands here before the click, and it belongs to no show: neither the person nor a show changes. The picture stays with the pictures of this draft.', 'autonewshost' ) ),
			! known && el( 'p', { className: 'anh-an-soft' }, __( 'There is no studio with a picture of its room yet.', 'autonewshost' ) ),
			known && el( SelectControl, {
				...control,
				label: __( 'Studio', 'autonewshost' ),
				value: String( studio || '' ),
				options: [ { value: '', label: __( 'Choose a studio', 'autonewshost' ) } ].concat( list ),
				onChange: ( value ) => setStudio( Number( value ) ),
			} ),
			studio > 0 && ! quote && el( 'p', { className: 'anh-an-soft' }, __( 'Asking for the price …', 'autonewshost' ) ),
			quote && null !== quote.usd && el( 'p', { className: 'anh-an-price' }, sprintf( __( 'This picture costs %s.', 'autonewshost' ), dollars( quote.usd ) ) ),
			quote && quote.refusal && el( 'p', { className: 'anh-an-note' }, quote.refusal ),
			ready && el(
				Button,
				{
					variant: 'secondary',
					isBusy: busy,
					'aria-disabled': busy,
					onClick: () =>
						run( async () => {
							await post( '/' + draft.id + '/bilder', { id: uuid(), kind: 'probe', studio, usd: quote.usd } );
							notify( __( 'The trial picture is ordered. It appears with the pictures of the draft.', 'autonewshost' ) );
						} ),
				},
				__( 'Make the trial picture', 'autonewshost' )
			)
		);
	}

	function Adopt( { wizard, href, onDone, onDiscard } ) {
		const { draft, errors, save } = wizard;
		const [ busy, run ] = useClick();
		const [ asked, setAsked ] = useState( false );
		const chosen = draft.pictures.find( ( picture ) => picture.id === draft.picture );
		const dressed = draft.shows.filter( ( show ) => show.picture );
		const busyWork = draft.orders.some( ( order ) => order.open ) || Boolean( draft.video && draft.video.state === 'running' );
		const missing = [
			! draft.fields.name && [ 'beschreiben', __( 'The person needs a name.', 'autonewshost' ) ],
			! chosen && ! draft.member && [ 'bild', __( 'Choose a picture first.', 'autonewshost' ) ],
		].filter( Boolean );
		return el(
			Fragment,
			null,
			el(
				Part,
				{ first: true },
				chosen && el( 'img', { className: 'anh-an-look', src: chosen.url, alt: __( 'Chosen picture', 'autonewshost' ) } ),
				el(
					'dl',
					{ className: 'anh-an-facts' },
					[
						[ __( 'Name', 'autonewshost' ), draft.fields.name ],
						[ __( 'Voice', 'autonewshost' ), draft.voice || __( 'default', 'autonewshost' ) ],
						[ __( 'Visual style', 'autonewshost' ), api.styleOfPerson( draft ) ],
						[ __( 'Expression and movement', 'autonewshost' ), labelOf( motions, draft.motion_prompt ) ],
						[ __( 'Own clothes in', 'autonewshost' ), dressed.map( ( show ) => show.title ).join( ', ' ) ],
					].map( ( [ term, text ] ) => el( Fragment, { key: term }, el( 'dt', null, term ), el( 'dd', null, text || '–' ) ) )
				),
				el( Text, {
					label: __( 'Description of the looks', 'autonewshost' ),
					help: __( 'Used for new pictures, not for texts. Do not describe a real person.', 'autonewshost' ),
					rows: 3,
					max: 1000,
					stored: draft.appearance,
					error: errors.appearance,
					onSave: ( value ) => save( { appearance: value }, 'appearance' ),
				} ),
				missing.map( ( [ step, text ] ) => el( 'p', { key: step, className: 'anh-r-note' }, el( 'a', { href: href( step ) }, text ) ) ),
				busyWork && el( Working, { running: true }, __( 'A picture or the test video is still being made. Wait until it is ready.', 'autonewshost' ) ),
				/* translators: %s: name of a person. */
				el( 'p', { className: 'anh-an-soft' }, draft.member ? sprintf( __( 'Until now nothing has changed for %s. Old pictures stay on the person.', 'autonewshost' ), draft.member.name ) : __( 'Until now this person is only a draft. After this step the person belongs to the team and can present shows.', 'autonewshost' ) ),
				! draft.lips_by_service && el( 'p', { className: 'anh-an-soft' }, __( 'Check the position of the mouth on the page of the person afterwards. It counts for videos without the avatar service.', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el(
						Button,
						{
							variant: 'primary',
							disabled: missing.length > 0 || busyWork,
							isBusy: busy,
							'aria-disabled': busy,
							onClick: () =>
								run( async () => {
									const { member_id: member } = await wizard.act( '/uebernehmen' );
									notify( __( 'Adopted.', 'autonewshost' ) );
									onDone( member );
								} ),
						},
						draft.member ? __( 'Change the person', 'autonewshost' ) : __( 'Add to the team', 'autonewshost' )
					),
					asked
						? el(
							Fragment,
							null,
							el(
								Button,
								{
									variant: 'primary',
									isDestructive: true,
									onClick: () =>
										run( async () => {
											await post( '/' + draft.id, undefined, 'DELETE' );
											onDiscard();
										} ),
								},
								__( 'Really discard, pictures stay in the media library', 'autonewshost' )
							),
							el( Button, { variant: 'tertiary', onClick: () => setAsked( false ) }, __( 'Cancel', 'autonewshost' ) )
						)
						: el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setAsked( true ) }, __( 'Discard the draft', 'autonewshost' ) )
				)
			),
			el( StillMissing, { wizard } ),
			el( StudioProbe, { wizard } )
		);
	}

	/* Wardrobe and outfit assistant. */

	const occasions = {
		alltag: __( 'Everyday', 'autonewshost' ),
		festlich: __( 'Festive', 'autonewshost' ),
		ernst: __( 'Serious', 'autonewshost' ),
		sommer: __( 'Summer', 'autonewshost' ),
		winter: __( 'Winter', 'autonewshost' ),
	};

	const ways = {
		reihe: __( 'One after the other', 'autonewshost' ),
		zufall: __( 'At random, never twice in a row', 'autonewshost' ),
		anlass: __( 'By the occasion', 'autonewshost' ),
	};

	const WARDROBE = REST + '/garderobe/';

	/*
	 * The wardrobe of one person. Every request that changes something answers with the whole
	 * wardrobe; `ask` only asks, for the price. While an outfit is being made, the page looks again.
	 */
	function useWardrobe( member ) {
		const [ state, setState ] = useState( null );
		const [ failure, setFailure ] = useState( null );
		const load = () => wp.apiFetch( { path: WARDROBE + member } ).then( ( answer ) => {
			setState( answer );
			setFailure( null );
		}, setFailure );
		const send = async ( part, data = {}, method = 'POST' ) => {
			const answer = data instanceof window.FormData
				? await wp.apiFetch( { path: WARDROBE + member + part, method: 'POST', body: data } )
				: await wp.apiFetch( { path: WARDROBE + member + part, method, data } );
			setState( answer );
			return answer;
		};
		const ask = ( part, data = {} ) => wp.apiFetch( { path: WARDROBE + member + part, method: 'POST', data } );
		useEffect( () => {
			load().catch( () => {} ); // The page shows the failure.
		}, [ member ] );
		const working = Boolean( state && state.orders.some( ( order ) => order.open ) );
		useEffect( () => {
			if ( ! working ) {
				return undefined;
			}
			let stopped = false;
			let timer;
			const look = async () => {
				await load().catch( () => {} ); // The next look may succeed.
				if ( ! stopped ) {
					timer = setTimeout( look, POLL );
				}
			};
			timer = setTimeout( look, POLL );
			return () => {
				stopped = true;
				clearTimeout( timer );
			};
		}, [ working ] );
		return { state, failure, reload: load, send, ask };
	}

	/* A picture of clothes, one at a time; the chosen one is described and becomes an outfit. */
	function OutfitTemplates( { wardrobe, chosen, onChoose } ) {
		const { state, send } = wardrobe;
		const [ file, setFile ] = useState( [] );
		const [ confirmed, setConfirmed ] = useState( false );
		const [ round, setRound ] = useState( 0 );
		const [ busy, run ] = useClick();
		const upload = () =>
			run( async () => {
				const body = new window.FormData();
				file.forEach( ( entry ) => body.append( 'files[]', entry ) );
				body.append( 'confirmed', '1' );
				await send( '/hochladen', body );
				setFile( [] );
				setRound( round + 1 );
			} );
		return el(
			Part,
			{ title: __( 'Picture of the clothes', 'autonewshost' ), first: true },
			el( 'p', { className: 'anh-an-soft' }, __( 'A product photo, a piece of clothing on a hanger or a photo of somebody wearing it. The picture is a template: it never appears in a show and can be deleted afterwards.', 'autonewshost' ) ),
			state.templates.length === 0 && el( 'p', { className: 'anh-r-empty' }, __( 'There is no picture of clothes yet.', 'autonewshost' ) ),
			state.templates.length > 0 && el(
				'ul',
				{ className: 'anh-an-grid' },
				state.templates.map( ( entry ) =>
					el(
						'li',
						{ key: entry.id },
						el(
							'div',
							{ className: 'anh-an-tile' + ( entry.id === chosen ? ' is-chosen' : '' ) },
							el( 'img', { src: entry.url, alt: '', loading: 'lazy' } ),
							el(
								'span',
								{ className: 'anh-an-text' },
								entry.id === chosen
									? el( 'strong', null, __( 'Chosen', 'autonewshost' ) )
									: el( Button, { variant: 'secondary', onClick: () => onChoose( entry.id ) }, __( 'Describe this one', 'autonewshost' ) ),
								el( Button, { variant: 'tertiary', isDestructive: true, isBusy: busy, 'aria-disabled': busy, onClick: () => run( () => send( '/vorlage/' + entry.id, {}, 'DELETE' ) ) }, __( 'Delete the picture', 'autonewshost' ) )
							)
						)
					)
				)
			),
			el(
				'details',
				null,
				el( 'summary', null, __( 'Add a picture of clothes', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-an-fold' },
					el( 'input', { key: round, type: 'file', multiple: true, accept: 'image/jpeg,image/png,image/webp', 'aria-label': __( 'Picture of the clothes', 'autonewshost' ), onChange: ( event ) => setFile( Array.from( event.target.files || [] ) ) } ),
					el( CheckboxControl, { ...plain, label: __( 'I have the rights to this picture. It shows no real person, or that person has agreed.', 'autonewshost' ), checked: confirmed, onChange: setConfirmed } ),
					el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', disabled: file.length === 0 || ! confirmed, isBusy: busy, 'aria-disabled': busy, onClick: upload }, __( 'Upload', 'autonewshost' ) ) )
				)
			)
		);
	}

	/* The fields of the description, as the AI found them; every one of them can be changed. */
	function OutfitFields( { fields, onChange } ) {
		const labels = [
			[ 'pieces', __( 'Garments', 'autonewshost' ) ],
			[ 'cut', __( 'Cut', 'autonewshost' ) ],
			[ 'colours', __( 'Colours', 'autonewshost' ) ],
			[ 'material', __( 'Material', 'autonewshost' ) ],
			[ 'pattern', __( 'Pattern', 'autonewshost' ) ],
			[ 'jewellery', __( 'Jewellery', 'autonewshost' ) ],
		];
		return el(
			'div',
			{ className: 'anh-an-field' },
			labels.map( ( [ name, label ] ) => el( TextControl, { ...control, key: name, label, value: fields[ name ] || '', onChange: ( value ) => onChange( { ...fields, [ name ]: value } ) } ) )
		);
	}

	/* The outfit assistant: describe, transfer, compare, into the wardrobe. */
	function Outfit( { wardrobe } ) {
		const { state, send, ask } = wardrobe;
		const [ template, setTemplate ] = useState( 0 );
		const [ fields, setFields ] = useState( null );
		const [ read, setRead ] = useState( false );
		const [ description, setDescription ] = useState( '' );
		const [ correction, setCorrection ] = useState( '' );
		const [ logos, setLogos ] = useState( false );
		const [ price, setPrice ] = useState( null );
		const [ name, setName ] = useState( '' );
		const [ occasion, setOccasion ] = useState( state.occasions[ 0 ] );
		const [ shows, setShows ] = useState( [] );
		const [ busy, run ] = useClick();
		const number = useRef( uuid() );
		const wanted = JSON.stringify( [ template, description, logos ] );
		useEffect( () => {
			setPrice( null );
			if ( ! template || '' === description.trim() ) {
				return undefined;
			}
			let stopped = false;
			ask( '/preis', { template, description, logos } ).then(
				( answer ) => ! stopped && setPrice( answer ),
				( error ) => ! stopped && setPrice( { usd: null, refusal: errorText( error ) } )
			);
			return () => {
				stopped = true;
			};
		}, [ wanted ] );
		const chosen = state.templates.find( ( entry ) => entry.id === template );
		const made = state.orders.filter( ( order ) => order.template === template && order.image > 0 );
		const result = made.length ? made[ 0 ] : null;
		const running = state.orders.find( ( order ) => order.open );
		const ready = price && price.usd !== null && ! price.refusal && ! running;
		const describe = () =>
			run( async () => {
				const answer = await send( '/beschreiben', { template } );
				setFields( answer.fields );
				setRead( answer.read );
				if ( answer.fields.description ) {
					setDescription( answer.fields.description );
				}
				if ( answer.note ) {
					notify( answer.note );
				}
			} );
		const order = () =>
			run( async () => {
				try {
					// After a lost answer the same number finds the same order.
					await send( '/bild', { id: number.current, template, description, logos, usd: price.usd } );
					number.current = uuid();
				} catch ( error ) {
					setPrice( null );
					throw error;
				}
			} );
		const keep = () =>
			run( () =>
				send( '/speichern', {
					name,
					description,
					occasion,
					shows,
					image: result ? result.image : 0,
					source: template,
				} ).then( () => {
					setName( '' );
					setShows( [] );
				} )
			);
		const hints = fields && fields.hints ? fields.hints : [];
		return el(
			Fragment,
			null,
			el( OutfitTemplates, { wardrobe, chosen: template, onChoose: setTemplate } ),
			chosen && el(
				Part,
				{ title: __( 'Describe the clothes', 'autonewshost' ) },
				el( 'img', { className: 'anh-an-look', src: chosen.url, alt: __( 'Picture of the clothes', 'autonewshost' ) } ),
				el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: describe }, __( 'Let the AI describe the clothes, free of charge', 'autonewshost' ) ) ),
				el( 'p', { className: 'anh-an-soft' }, __( 'If the AI connection cannot look at pictures, write the description yourself. Only the clothes are taken over, never a face, hair or a room.', 'autonewshost' ) ),
				fields && el( OutfitFields, { fields, onChange: setFields } ),
				fields && ! read && el( 'p', { className: 'anh-r-note' }, __( 'The AI connection cannot look at pictures.', 'autonewshost' ) ),
				el( TextareaControl, { ...plain, label: __( 'Description of the clothes', 'autonewshost' ), help: __( 'This text goes to the picture model. English works best. Only the clothes change, the face stays.', 'autonewshost' ), rows: 4, maxLength: state.limits.field, value: description, onChange: setDescription } ),
				fields && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', onClick: () => setDescription( [ fields.pieces, fields.cut, fields.colours, fields.material, fields.pattern, fields.jewellery ].filter( Boolean ).join( ', ' ) ) }, __( 'Take everything into the description', 'autonewshost' ) ) ),
				hints.length > 0 && el( 'div', null, el( 'p', { className: 'anh-an-soft' }, __( 'For the video:', 'autonewshost' ) ), hints.map( ( hint ) => el( 'p', { key: hint, className: 'anh-r-note' }, hint ) ) ),
				el( CheckboxControl, { ...plain, label: __( 'I have the rights to logos and lettering in this outfit.', 'autonewshost' ), help: __( 'Without this, logos, lettering and emblems are left out.', 'autonewshost' ), checked: logos, onChange: setLogos } )
			),
			chosen && description.trim() !== '' && el(
				Part,
				{ title: __( 'Transfer to the person', 'autonewshost' ) },
				el( 'p', { className: 'anh-an-soft' }, __( 'The first picture is the person, the second the clothes. Only the clothes are taken over, never face, hair, body, pose or room.', 'autonewshost' ) ),
				el( 'div', { role: 'status' }, ! price && el( 'p', { className: 'anh-an-soft' }, __( 'Asking for the price …', 'autonewshost' ) ), price && price.usd !== null && el( 'p', { className: 'anh-an-price' }, sprintf( __( 'This outfit costs %s.', 'autonewshost' ), dollars( price.usd ) ) ), price && price.refusal && el( 'p', { className: 'anh-r-note is-error' }, price.refusal ) ),
				! state.connected && el( 'p', { className: 'anh-r-note' }, __( 'There is no connection to fal. An administrator can set one up.', 'autonewshost' ) ),
				running && el( Working, { running: isWorking( running.state ) }, states[ running.state ] || states.running ),
				! running && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', disabled: ! ready, isBusy: busy, 'aria-disabled': busy, onClick: order }, __( 'Make the outfit', 'autonewshost' ) ) ),
				state.orders.filter( ( order ) => order.template === template && ( order.state === 'failed' || order.state === 'unclear' ) ).map( ( order ) => el( 'p', { key: order.id, className: 'anh-r-note is-error' }, states[ order.state ], order.error && ' ' + order.error ) )
			),
			result && el(
				Part,
				{ title: __( 'Compare', 'autonewshost' ) },
				el(
					'ul',
					{ className: 'anh-an-ways' },
					[
						[ state.member.url, __( 'Until now', 'autonewshost' ) ],
						[ chosen.url, __( 'Template', 'autonewshost' ) ],
						[ result.url, __( 'Result', 'autonewshost' ) ],
					].map( ( [ url, label ] ) => el( 'li', { key: label }, el( 'img', { className: 'anh-an-look', src: url, alt: label } ), el( 'strong', null, label ) ) )
				),
				el( TextControl, { ...control, label: __( 'One sentence to correct it', 'autonewshost' ), help: __( 'It is added to the description; the next picture costs again and shows its price first.', 'autonewshost' ), value: correction, onChange: setCorrection } ),
				el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', disabled: '' === correction.trim(), onClick: () => { setDescription( description + ' ' + correction.trim() ); setCorrection( '' ); } }, __( 'Take the correction into the description', 'autonewshost' ) ) )
			),
			result && el(
				Part,
				{ title: __( 'Into the wardrobe', 'autonewshost' ) },
				el( TextControl, { ...control, label: __( 'Name', 'autonewshost' ), maxLength: state.limits.name, value: name, onChange: setName } ),
				el( SelectControl, { ...control, label: __( 'Occasion', 'autonewshost' ), value: occasion, options: state.occasions.map( ( value ) => ( { value, label: occasions[ value ] || value } ) ), onChange: setOccasion } ),
				state.shows.length > 0 && el(
					'div',
					null,
					el( 'p', { className: 'anh-an-soft' }, __( 'In which shows may this outfit be worn? Without a choice, in every show.', 'autonewshost' ) ),
					state.shows.map( ( show ) => el( CheckboxControl, { ...plain, key: show.id, label: show.title, checked: shows.includes( show.id ), onChange: ( on ) => setShows( on ? [ ...shows, show.id ] : shows.filter( ( id ) => id !== show.id ) ) } ) )
				),
				el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', disabled: '' === name.trim() || ! description.trim(), isBusy: busy, 'aria-disabled': busy, onClick: keep }, __( 'Into the wardrobe', 'autonewshost' ) ) ),
				el( 'p', { className: 'anh-an-soft' }, __( 'Without this click nothing changes at the person.', 'autonewshost' ) )
			)
		);
	}

	/* The rules of the wardrobe, stored when the field is left. */
	function WardrobeRules( { wardrobe } ) {
		const { state, send } = wardrobe;
		const [ rules, setRules ] = useState( state.rules );
		const saved = useRef( state.rules );
		useEffect( () => {
			setRules( state.rules );
			saved.current = state.rules;
		}, [ state.rules ] );
		const store = () => {
			if ( rules !== saved.current ) {
				saved.current = rules;
				send( '/regeln', { rules } );
			}
		};
		return el(
			Part,
			{ title: __( 'Rules for every outfit', 'autonewshost' ) },
			el( TextareaControl, { ...plain, label: __( 'Rules', 'autonewshost' ), help: __( 'What every outfit of this person follows, for example "not too much glitter".', 'autonewshost' ), rows: 2, maxLength: state.limits.rules, value: rules, onChange: setRules, onBlur: store } ),
			el( SelectControl, { ...control, label: __( 'Which outfit comes next', 'autonewshost' ), help: __( 'Counts as soon as a show takes a new outfit for an episode.', 'autonewshost' ), value: state.way, options: Object.entries( ways ).map( ( [ value, label ] ) => ( { value, label } ) ), onChange: ( way ) => send( '/regeln', { way } ) } )
		);
	}

	/* The wardrobe of a person, with the outfit assistant. */
	function Wardrobe( { member, header = true } ) {
		const wardrobe = useWardrobe( member );
		const { state, failure } = wardrobe;
		const [ busy, run ] = useClick();
		const titles = state ? Object.fromEntries( state.shows.map( ( show ) => [ show.id, show.title ] ) ) : {};
		let content = el( Loading );
		if ( failure ) {
			content = el( Failure, { error: failure, retry: wardrobe.reload } );
		} else if ( state ) {
			content = el(
				Fragment,
				null,
				el(
					Part,
					{ title: __( 'Wardrobe', 'autonewshost' ), first: true },
					el( 'p', { className: 'anh-an-soft' }, __( 'The outfits this person may wear. An outfit is always made from the original picture of the person, never from the outfit of the last episode; an outfit that is there is used again and costs nothing.', 'autonewshost' ) ),
					state.entries.length === 0 && el( 'p', { className: 'anh-r-empty' }, __( 'There is no outfit yet.', 'autonewshost' ) ),
					state.entries.length > 0 && el(
						'ul',
						{ className: 'anh-an-grid' },
						state.entries.map( ( entry ) =>
							el(
								'li',
								{ key: entry.id },
								el(
									'div',
									{ className: 'anh-an-tile' },
									entry.url ? el( 'img', { src: entry.url, alt: '', loading: 'lazy' } ) : el( 'span', { className: 'anh-an-none', 'aria-hidden': true } ),
									el(
										'span',
										{ className: 'anh-an-text' },
										el( 'strong', null, entry.name ),
										el( 'span', { className: 'anh-an-soft' }, occasions[ entry.occasion ] || entry.occasion ),
										el( 'span', { className: 'anh-an-soft' }, entry.shows.length > 0 ? entry.shows.map( ( show ) => titles[ show ] || '' ).filter( Boolean ).join( ', ' ) : __( 'In every show', 'autonewshost' ) ),
										entry.warnings.map( ( hint ) => el( 'span', { key: hint, className: 'anh-r-note' }, hint ) ),
										el( Button, { variant: 'tertiary', isDestructive: true, isBusy: busy, 'aria-disabled': busy, onClick: () => run( () => wardrobe.send( '/eintrag/' + entry.id, {}, 'DELETE' ) ) }, __( 'Remove from the wardrobe', 'autonewshost' ) )
									)
								)
							)
						)
					)
				),
				el( WardrobeRules, { wardrobe } ),
				el( Outfit, { wardrobe } )
			);
		}
		return el(
			'div',
			{ className: 'anh-an' },
			el( 'style', null, CSS ),
			header && el( Header, {
				title: ( state && state.member.name ) || __( 'Wardrobe', 'autonewshost' ),
				intro: __( 'Outfits of this person, and a picture of clothes becomes one. Every paid step shows its price first.', 'autonewshost' ),
				back: { href: link( 'redaktion', 'team', member ), label: __( 'To the person', 'autonewshost' ) },
			} ),
			content
		);
	}

	const pages = { beschreiben: Describe, bild: Picture, kleidung: Clothes, stimme: Voice, video: TestVideo, fertig: Adopt };

	function Steps( props ) {
		const { step, href } = props;
		return el(
			Fragment,
			null,
			el(
				'nav',
				{ 'aria-label': __( 'Steps', 'autonewshost' ) },
				el( 'ol', { className: 'anh-an-steps' }, steps.map( ( [ key, label ], index ) => el( 'li', { key }, el( 'a', { href: href( key ), 'aria-current': key === step ? 'step' : undefined }, index + 1 + '. ' + label ) ) ) )
			),
			el( pages[ step ], { key: step, ...props } )
		);
	}

	/* One draft with its steps; the caller gives the addresses and says what follows. */
	function Wizard( { id, step, header = true, ...rest } ) {
		const wizard = useDraft( id );
		const { draft, failure } = wizard;
		const current = pages[ step ] ? step : 'beschreiben';
		useEffect( () => {
			const active = document.querySelector( '.anh-an-steps [aria-current]' );
			if ( active ) {
				active.scrollIntoView( { block: 'nearest', inline: 'center' } );
			}
		}, [ current, Boolean( draft ) ] );
		let content = el( Loading );
		if ( failure ) {
			content = el( Failure, { error: failure, retry: wizard.retry } );
		} else if ( draft ) {
			content = el( Steps, { wizard, step: current, ...rest } );
		}
		return el(
			'div',
			{ className: 'anh-an' },
			el( 'style', null, CSS ),
			header && el( Header, {
				title: ( draft && ( draft.fields.name || ( draft.member && draft.member.name ) ) ) || __( 'New anchor', 'autonewshost' ),
				intro: __( 'Everything stays a draft until the last step. You can stop at any time and go on later.', 'autonewshost' ),
				back: { href: link( AREA ), label: __( 'All drafts', 'autonewshost' ) },
			} ),
			content
		);
	}

	/* Start page. */

	/* Leaves the address that only opens a draft out of the history. */
	function open( ...parts ) {
		window.location.replace( link( AREA, ...parts ) );
	}

	function OpenPerson( { id } ) {
		const [ error, setError ] = useState( null );
		useEffect( () => {
			post( '', { member_id: Number( id ) } ).then( ( draft ) => open( draft.id, 'bild' ), setError );
		}, [] );
		return error ? el( Failure, { error } ) : el( Loading );
	}

	function Start( { newsroom } ) {
		const drafts = useData( newsroom ? REST + '?newsroom=' + newsroom : '' );
		const [ busy, run ] = useClick();
		const start = ( ...step ) =>
			run( async () => {
				const draft = await post( '', { newsroom_id: newsroom } );
				api.go( AREA, draft.id, ...step );
			} );
		const way = ( title, text, button ) => el( 'li', null, el( 'h2', null, title ), el( 'p', { className: 'anh-an-soft' }, text ), button );
		return el(
			'div',
			{ className: 'anh-an' },
			el( 'style', null, CSS ),
			el( Header, {
				title: __( 'Create anchor', 'autonewshost' ),
				intro: __( 'From a description to an invented person who speaks in a test video. Every paid step shows its price first.', 'autonewshost' ),
				back: { href: link( 'redaktion', 'team' ), label: __( 'Team', 'autonewshost' ) },
			} ),
			! newsroom && el( 'p', { className: 'anh-r-empty' }, __( 'Choose a newsroom first.', 'autonewshost' ) ),
			newsroom > 0 && el(
				Part,
				{ first: true },
				el(
					'ul',
					{ className: 'anh-an-ways' },
					way( __( 'Describe', 'autonewshost' ), __( 'Choose age, hair, clothes and expression. The AI makes several proposals.', 'autonewshost' ), el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => start( 'beschreiben' ) }, __( 'Describe a person', 'autonewshost' ) ) ),
					way( __( 'Own picture', 'autonewshost' ), __( 'Upload a picture you have the rights to. Works without fal.', 'autonewshost' ), el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => start( 'bild' ) }, __( 'Start with a picture', 'autonewshost' ) ) ),
					way( __( 'With a LoRA', 'autonewshost' ), __( 'You already have an invented person as a LoRA file. The AI makes several portraits with the same face.', 'autonewshost' ), el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: () => start( 'bild', 'lora' ) }, __( 'Start with a LoRA', 'autonewshost' ) ) ),
					hasArea( 'fal' ) && way( __( 'From fal', 'autonewshost' ), __( 'Take over a character or pictures of a collection. You can go on here from the page of the person.', 'autonewshost' ), el( Button, { variant: 'secondary', href: link( 'fal' ) }, __( 'Choose from fal', 'autonewshost' ) ) )
				)
			),
			drafts.error && el( Failure, { error: drafts.error, retry: drafts.reload } ),
			drafts.data && drafts.data.length > 0 && el(
				Part,
				{ title: __( 'Go on with a draft', 'autonewshost' ) },
				el(
					'ul',
					{ className: 'anh-an-grid' },
					drafts.data.map( ( draft ) =>
						el(
							'li',
							{ key: draft.id },
							el(
								'div',
								{ className: 'anh-an-tile' },
								draft.url ? el( 'img', { src: draft.url, alt: '', loading: 'lazy' } ) : el( 'span', { className: 'anh-an-none', 'aria-hidden': true } ),
								el(
									'span',
									{ className: 'anh-an-text' },
									el( 'a', { href: link( AREA, draft.id, 'beschreiben' ) }, el( 'strong', null, draft.name || __( 'Without a name', 'autonewshost' ) ) ),
									el( 'span', { className: 'anh-an-soft' }, draft.member_id ? __( 'Change of a person in the team', 'autonewshost' ) : __( 'New person', 'autonewshost' ) ),
									el( 'span', { className: 'anh-an-soft' }, wp.date.dateI18n( wp.date.getSettings().formats.datetime, draft.changed * 1000 ) )
								)
							)
						)
					)
				)
			)
		);
	}

	api.anchor = { Lora, Wardrobe, Wizard };

	api.register( AREA, function ( { newsroom, path } ) {
		const [ id, step, part ] = path;
		if ( id === 'person' ) {
			return el( OpenPerson, { key: step, id: step } );
		}
		if ( id === 'garderobe' ) {
			return el( Wardrobe, { key: step, member: Number( step ) } );
		}
		if ( ! id ) {
			return el( Start, { key: newsroom, newsroom } );
		}
		return el( Wizard, {
			key: id,
			id,
			step,
			part,
			href: ( target ) => link( AREA, id, target ),
			onDone: ( member ) => api.go( 'redaktion', 'team', member ),
			onDiscard: () => api.go( AREA ),
		} );
	} );
}( window.wp, window.anhRedaktion ) );
