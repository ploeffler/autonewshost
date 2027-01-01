/*
 * Choice of a visual style with example pictures, for shows and people.
 *
 *   api.StylePicker( { choices, style, text, onChange, none } )
 *
 * choices: answer of GET /sendungen/stile. style: id, 'own' or '' for none; text: description of an
 * own style. onChange( { style, text } ) gets both; the caller keeps them and saves.
 * none: { name, note } of the first tile, if no style means something else there.
 *
 *   api.styleOfPerson( { style, style_text, style_name } )
 *
 * The style of a person in words, from a member or a draft of the assistant "Create anchor".
 */
( function ( wp, api ) {
	const { createElement: el, useRef } = wp.element;
	const { TextareaControl } = wp.components;
	const { __, sprintf } = wp.i18n;

	const OWN = 'own';
	const MAX_TEXT = 500; // Styles::MAX_TEXT

	const CSS = `
.anh-l { display: flex; flex-direction: column; gap: 18px; min-width: 0; margin: 0; padding: 0; border: 0; }
.anh-l legend { margin-bottom: 12px; padding: 0; font-weight: 600; }
.anh-l-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; }
.anh-l-tile { position: relative; display: flex; flex-direction: column; min-width: 0; border: 1px solid var(--field, #7d8d9d); border-radius: 14px; overflow: hidden; background: var(--surface, #fff); color: var(--ink, #0b1b2c); cursor: pointer; }
.anh-l-tile:hover { background: var(--hover, #f3f6f9); }
.anh-l-tile.is-chosen { border-color: var(--link, #07647a); box-shadow: 0 0 0 2px var(--link, #07647a); }
.anh-l-tile:focus-within { outline: 3px solid var(--focus, #0a7f99); outline-offset: 3px; }
.anh-l-tile img, .anh-l-blank { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; background: var(--soft, #edf1f5); }
.anh-l-blank { display: flex; align-items: center; justify-content: center; color: var(--soft-ink, #3a4c5f); font-size: 28px; }
.anh-l-text { display: flex; align-items: flex-start; gap: 10px; padding: 12px; line-height: 1.35; }
.anh-l-text > span { display: flex; flex-direction: column; gap: 4px; min-width: 0; overflow-wrap: anywhere; hyphens: auto; }
.anh-l-text strong { font-weight: 600; }
.anh-l-text small { color: var(--ink-soft, #4b5d70); font-size: 14px; }
.anh-l .anh-l-text input[type="radio"] { flex: none; width: 20px; height: 20px; margin: 0; accent-color: var(--link, #07647a); }
.anh-l-own { max-width: 640px; }
.anh-l-own textarea { font-size: 16px; line-height: 1.5; }
.anh-l-own .components-base-control__label { font-size: 15px; font-weight: 600; text-transform: none; }
@media (max-width: 782px) {
	.anh-l-grid { grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; }
	.anh-l-text { padding: 10px; }
}
`;

	let pickers = 0;

	function StylePicker( { choices, style, text, onChange, none } ) {
		const name = useRef( '' );
		if ( ! name.current ) {
			name.current = 'anh-l-' + ( ++pickers );
		}
		const tiles = [
			{ id: '', name: __( 'No visual style', 'autonewshost' ), note: __( 'Photorealistic, as before.', 'autonewshost' ), sign: '–', ...none },
			...choices,
			{ id: OWN, name: __( 'Own style', 'autonewshost' ), note: __( 'In your own words.', 'autonewshost' ), sign: '✎' },
		];
		return el(
			'fieldset',
			{ className: 'anh-l' },
			el( 'style', null, CSS ),
			el( 'legend', null, __( 'Visual style', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-l-grid' },
				tiles.map( ( tile ) => {
					const label = name.current + '-' + ( tile.id || 'none' );
					return el(
						'label',
						{ key: tile.id, className: 'anh-l-tile' + ( tile.id === style ? ' is-chosen' : '' ) },
						tile.image
							? el( 'img', { src: tile.image, alt: tile.alt, loading: 'lazy' } )
							: el( 'span', { className: 'anh-l-blank', 'aria-hidden': true }, tile.sign ),
						el(
							'span',
							{ className: 'anh-l-text' },
							el( 'input', {
								type: 'radio',
								name: name.current,
								value: tile.id,
								checked: tile.id === style,
								'aria-labelledby': label,
								'aria-describedby': tile.note ? label + '-note' : undefined,
								onChange: () => onChange( { style: tile.id, text } ),
							} ),
							el( 'span', null, el( 'strong', { id: label }, tile.name ), tile.note && el( 'small', { id: label + '-note' }, tile.note ) )
						)
					);
				} )
			),
			style === OWN && el(
				'div',
				{ className: 'anh-l-own' },
				el( TextareaControl, {
					label: __( 'Describe your own style', 'autonewshost' ),
					help: __( 'How pictures are drawn or filmed, for example: paper collage with torn edges and muted colours. English works best. At most 500 characters. Do not name artists, studios or existing characters.', 'autonewshost' ),
					rows: 4,
					maxLength: MAX_TEXT,
					value: text,
					onChange: ( value ) => onChange( { style, text: value } ),
					__nextHasNoMarginBottom: true,
				} )
			)
		);
	}

	api.StylePicker = StylePicker;

	/* First tile for a person. */
	api.NO_OWN_STYLE = {
		name: __( 'Like the show', 'autonewshost' ),
		note: __( 'No style of their own: the style of the show applies.', 'autonewshost' ),
	};

	api.styleOfPerson = ( { style, style_text: text, style_name: name } ) => {
		if ( style === OWN ) {
			/* translators: %s: description of a visual style. */
			return sprintf( __( 'Own style: %s', 'autonewshost' ), text );
		}
		return name || api.NO_OWN_STYLE.name;
	};
}( window.wp, window.anhRedaktion ) );
