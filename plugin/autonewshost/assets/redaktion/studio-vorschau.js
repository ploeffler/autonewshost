/*
 * The picture of a studio: where the figure, the sources and the subtitles stand.
 *
 * The places and their sizes come from the server (Studio\Layout, assets/studio-layout.json), so
 * this picture shows what the video really draws. Pointing at a box or dragging it changes the
 * same stored settings as before. The radios below the picture are the form itself: the picture
 * only points, the radios carry keyboard and screen reader.
 *
 *   window.anhStudioVorschau.Picture( { studio, show, values, onChange, editable } )
 *
 * values: { presenter_position, source_position, subtitle_position }
 * onChange( { <setting>: <place> } ) hands a new place to the form of the caller.
 */
( function ( wp, api ) {
	const { createElement: el, useEffect, useRef, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { link, Failure } = api;

	const REST = '/autonewshost/v1/sendungen/studios/flaechen';
	const SETTING = { presenter: 'presenter_position', sources: 'source_position', subtitles: 'subtitle_position' };
	const MOVABLE = Object.keys( SETTING );

	const CSS = `
.anh-v { display: flex; flex-direction: column; gap: 14px; }
.anh-v-switches { display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: flex-end; }
.anh-v-switch { display: flex; flex-direction: column; gap: 4px; font-weight: 600; }
.anh-v-switch select { min-height: 44px; font: inherit; font-weight: 400; padding: 0 8px; }
.anh-v-radio { display: flex; gap: 6px; }
.anh-v-radio label { display: flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 12px; border: 1px solid var(--line, #d0d7de); border-radius: 10px; font-weight: 400; cursor: pointer; }
.anh-v-radio label.is-on { border-color: var(--field, #7b8a99); background: var(--active, #f3f6f9); }
.anh-v-stage { position: relative; width: 100%; max-width: 760px; aspect-ratio: 16 / 9; border: 1px solid var(--line, #d0d7de); border-radius: 14px; overflow: hidden; background: var(--paper, #edf1f5); touch-action: none; user-select: none; }
.anh-v-stage.is-portrait { max-width: 300px; aspect-ratio: 9 / 16; }
.anh-v-picture { position: absolute; inset: 0; background-size: cover; background-position: center; }
.anh-v-box { position: absolute; box-sizing: border-box; min-width: 44px; min-height: 44px; margin: 0; padding: 0; border: 2px dashed var(--ink-soft, #5b6b7c); border-radius: 8px; background: transparent; color: var(--ink, #1b242c); font: inherit; text-align: left; cursor: pointer; }
.anh-v-box.is-on { border: 2px solid var(--accent, #1fd0ea); background: color-mix(in srgb, var(--accent, #1fd0ea) 20%, transparent); cursor: grab; }
.anh-v-box.is-on:active { cursor: grabbing; }
.anh-v-box.is-place { border-color: var(--accent, #1fd0ea); opacity: 0.75; }
.anh-v-box.is-locked { border-style: dotted; cursor: default; }
.anh-v-box.is-off { opacity: 0.4; }
.anh-v-box.is-away { opacity: 0.35; }
.anh-v-tag { display: block; padding: 2px 6px; font-size: 12px; font-weight: 700; line-height: 1.3; background: var(--surface, #fff); border-radius: 0 0 6px 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.anh-v-box.is-on .anh-v-tag { background: var(--accent, #1fd0ea); color: var(--base, #0b1b2c); }
.anh-v-lock { display: block; padding: 2px 6px; font-size: 12px; }
.anh-v-legend { display: flex; flex-direction: column; gap: 10px; max-width: 760px; }
.anh-v-field { display: flex; flex-direction: column; gap: 4px; }
.anh-v-name { font-weight: 700; }
.anh-v-choices { display: flex; flex-wrap: wrap; gap: 8px; }
.anh-v-choice { display: flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 14px; border: 1px solid var(--line, #d0d7de); border-radius: 10px; cursor: pointer; }
.anh-v-choice.is-on { border-color: var(--field, #7b8a99); background: var(--active, #f3f6f9); font-weight: 700; }
.anh-v-soft { color: var(--ink-soft, #5b6b7c); }
.anh-v-warn { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 10px 14px; border: 1px solid var(--line, #d0d7de); border-radius: 12px; background: var(--paper, #edf1f5); list-style: none; max-width: 760px; }
.anh-v-warn strong { font-weight: 700; }
`;

	/* Names of the parts of the picture. */
	function names() {
		return {
			presenter: __( 'Embedded figure', 'autonewshost' ),
			headline: __( 'Headline', 'autonewshost' ),
			sources: __( 'Sources', 'autonewshost' ),
			subtitles: __( 'Subtitles', 'autonewshost' ),
			station: __( 'Station name', 'autonewshost' ),
			logo: __( 'Logo', 'autonewshost' ),
			disclosure: __( 'AI disclosure', 'autonewshost' ),
		};
	}

	/* Names of the places, always seen from the viewer. */
	function placeNames() {
		return {
			left: __( 'Left in the picture', 'autonewshost' ),
			center: __( 'Middle in the picture', 'autonewshost' ),
			right: __( 'Right in the picture', 'autonewshost' ),
			bottom_left: __( 'Bottom left', 'autonewshost' ),
			top_left: __( 'Top left', 'autonewshost' ),
			bottom: __( 'Bottom', 'autonewshost' ),
			top: __( 'Top', 'autonewshost' ),
			top_right: __( 'Top right', 'autonewshost' ),
			bottom_right: __( 'Bottom right', 'autonewshost' ),
		};
	}

	/* Why a part of the picture is fixed. */
	function locks() {
		return {
			disclosure: __( 'The AI disclosure sits bottom right in every picture. It cannot be switched off or moved.', 'autonewshost' ),
			logo: __( 'The logo stands top right in every picture.', 'autonewshost' ),
			station: __( 'The station name stands top left in every picture.', 'autonewshost' ),
			headline: __( 'The headline follows the place of the figure; it is written by the video itself.', 'autonewshost' ),
		};
	}

	/* What the picture of a studio is drawn with. */
	function usePicture( studio, show ) {
		const [ found, setFound ] = useState( null );
		const [ error, setError ] = useState( null );
		useEffect( () => {
			let live = true;
			setFound( null );
			setError( null );
			wp.apiFetch( { path: REST + '?studio=' + ( studio || 0 ) + '&show=' + ( show || 0 ) } )
				.then( ( answer ) => live && setFound( answer ) )
				.catch( ( failure ) => live && setError( failure ) );
			return () => {
				live = false;
			};
		}, [ studio, show ] );
		return { data: found, error };
	}

	function Picture( { studio, show = 0, values, onChange, editable = true } ) {
		const [ chosen, setChosen ] = useState( show );
		const [ scene, setScene ] = useState( 'desk' );
		const [ format, setFormat ] = useState( 'landscape' );
		const [ active, setActive ] = useState( 'presenter' );
		const { data, error } = usePicture( studio, chosen );
		const stage = useRef( null );
		const dragging = useRef( false );

		if ( error ) {
			return el( Failure, { error } );
		}
		if ( ! data ) {
			return el( 'p', { className: 'anh-v-soft' }, __( 'Loading the picture …', 'autonewshost' ) );
		}

		const labels = names();
		const places = placeNames();
		const locked = locks();
		const frame = data.frames[ format ] || [ 1280, 720 ];
		const boxes = data.formats[ format ] || {};
		const picture = ( data.scenes && data.scenes[ scene ] ) || data.background || { url: '' };
		const shown = data.show || null;

		/* The place a part of the picture has now. */
		function placeOf( area ) {
			if ( 'presenter' === area || 'headline' === area ) {
				return values.presenter_position;
			}
			return MOVABLE.includes( area ) ? values[ SETTING[ area ] ] : Object.keys( boxes[ area ].places )[ 0 ];
		}

		/* The places a part of the picture may have. */
		function placesOf( area ) {
			const all = boxes[ area ] ? boxes[ area ].places : {};
			if ( 'sources' === area ) {
				return all[ values.presenter_position ] || all.left || {};
			}
			return all;
		}

		function boxOf( area, key ) {
			const all = placesOf( area );
			return all[ key ] || all[ Object.keys( all )[ 0 ] ] || { x: 0, y: 0, w: 0, h: 0 };
		}

		function style( box ) {
			return {
				left: ( 100 * box.x ) / frame[ 0 ] + '%',
				top: ( 100 * box.y ) / frame[ 1 ] + '%',
				width: ( 100 * box.w ) / frame[ 0 ] + '%',
				height: ( 100 * box.h ) / frame[ 1 ] + '%',
			};
		}

		/* Why a place does not work here, empty if it does. */
		function reason( area ) {
			if ( 'presenter' === area ) {
				if ( 'portrait' === format ) {
					return __( 'In 9:16 the figure always stands in the middle.', 'autonewshost' );
				}
				if ( shown && 'scene' === shown.picture ) {
					return __( 'This show puts the person into the start picture, so this place does not apply to it.', 'autonewshost' );
				}
				if ( 'local' === data.renderer ) {
					return __( 'The renderer of this server shows no figure in front of the studio picture.', 'autonewshost' );
				}
			}
			if ( 'sources' === area && 'local' === data.renderer ) {
				return __( 'The renderer of this server writes no sources into the picture.', 'autonewshost' );
			}
			return '';
		}

		/* What stands in the way of somebody reading the picture. Saving is never blocked. */
		function warnings() {
			const found = [];
			const order = [ 'presenter', 'headline', 'sources', 'subtitles', 'logo', 'station', 'disclosure' ];
			order.forEach( ( area, index ) => {
				order.slice( index + 1 ).forEach( ( other ) => {
					if ( overlap( boxOf( area, placeOf( area ) ), boxOf( other, placeOf( other ) ) ) ) {
						found.push( sprintf( /* translators: 1: part of the picture, 2: other part. */ __( '%1$s and %2$s overlap.', 'autonewshost' ), labels[ area ], labels[ other ] ) );
					}
				} );
			} );
			const figure = boxOf( 'presenter', placeOf( 'presenter' ) );
			const face = { x: figure.x, y: figure.y, w: figure.w, h: Math.round( figure.h * 0.45 ) };
			[ 'sources', 'subtitles' ].forEach( ( area ) => {
				if ( overlap( face, boxOf( area, placeOf( area ) ) ) ) {
					found.push( sprintf( /* translators: %s: part of the picture. */ __( '%s lie over the face of the person.', 'autonewshost' ), labels[ area ] ) );
				}
			} );
			return found;
		}

		function overlap( one, other ) {
			return one && other && one.w > 0 && other.w > 0 && one.x < other.x + other.w && other.x < one.x + one.w && one.y < other.y + other.h && other.y < one.y + one.h;
		}

		/* The place nearest to the pointer, for dragging. */
		function nearest( area, event ) {
			const box = stage.current ? stage.current.getBoundingClientRect() : null;
			if ( ! box || ! box.width || ! box.height ) {
				return '';
			}
			const x = ( event.clientX - box.left ) / box.width;
			const y = ( event.clientY - box.top ) / box.height;
			let best = '';
			let distance = Infinity;
			Object.entries( placesOf( area ) ).forEach( ( [ key, value ] ) => {
				const middle = [ ( value.x + value.w / 2 ) / frame[ 0 ], ( value.y + value.h / 2 ) / frame[ 1 ] ];
				const away = Math.hypot( middle[ 0 ] - x, middle[ 1 ] - y );
				if ( away < distance ) {
					distance = away;
					best = key;
				}
			} );
			return best;
		}

		function choose( area, key ) {
			if ( editable && MOVABLE.includes( area ) && values[ SETTING[ area ] ] !== key ) {
				onChange( { [ SETTING[ area ] ]: key } );
			}
		}

		function drawn() {
			return Object.keys( boxes ).map( ( area ) => {
				const mine = MOVABLE.includes( area );
				const keys = mine ? Object.keys( placesOf( area ) ) : [ placeOf( area ) ];
				return keys.map( ( key ) => ( {
					area,
					key,
					box: boxOf( area, key ),
					on: placeOf( area ) === key,
					mine,
				} ) );
			} );
		}

		return el(
			'div',
			{ className: 'anh-v' },
			el( 'style', null, CSS ),
			el(
				'div',
				{ className: 'anh-v-switches' },
				el(
					'label',
					{ className: 'anh-v-switch' },
					__( 'Scene', 'autonewshost' ),
					el(
						'select',
						{ value: scene, onChange: ( event ) => setScene( event.target.value ) },
						Object.entries( data.scene_names || {} ).map( ( [ key, label ] ) => el( 'option', { key, value: key }, label ) )
					)
				),
				el(
					'div',
					{ className: 'anh-v-radio', role: 'group', 'aria-label': __( 'Format', 'autonewshost' ) },
					[
						[ 'landscape', '16:9' ],
						[ 'portrait', '9:16' ],
					].map( ( [ key, label ] ) => el(
						'label',
						{ key, className: format === key ? 'is-on' : '' },
						el( 'input', { type: 'radio', name: 'anh-format', value: key, checked: format === key, onChange: () => setFormat( key ) } ),
						label
					) )
				),
				( data.shows || [] ).length > 0 && el(
					'label',
					{ className: 'anh-v-switch' },
					__( 'Anzeigen für', 'autonewshost' ),
					el(
						'select',
						{ value: chosen, onChange: ( event ) => setChosen( Number( event.target.value ) ) },
						el( 'option', { value: 0 }, __( 'All shows of this studio', 'autonewshost' ) ),
						data.shows.map( ( show ) => el( 'option', { key: show.id, value: show.id }, show.title ) )
					)
				)
			),
			el(
				'div',
				{
					className: 'anh-v-stage' + ( 'portrait' === format ? ' is-portrait' : '' ),
					ref: stage,
					onPointerMove: ( event ) => {
						if ( ! dragging.current ) {
							return;
						}
						const key = nearest( dragging.current, event );
						if ( key ) {
							choose( dragging.current, key );
						}
					},
					onPointerUp: () => {
						dragging.current = false;
					},
					onPointerLeave: () => {
						dragging.current = false;
					},
				},
				el( 'div', { className: 'anh-v-picture', style: { backgroundColor: data.studio.background_color, backgroundImage: picture.url ? 'url(' + picture.url + ')' : '' }, 'aria-hidden': 'true' } ),
				drawn().map( ( list ) => list.map( ( item ) => {
					const off = Boolean( reason( item.area ) );
					const fixed = ! item.mine;
					const classes = [ 'anh-v-box' ];
					if ( item.on ) {
						classes.push( 'is-on' );
					}
					if ( item.mine && ! item.on && active === item.area ) {
						classes.push( 'is-place' );
					}
					if ( item.mine && ! item.on ) {
						classes.push( 'is-away' );
					}
					if ( fixed ) {
						classes.push( 'is-locked' );
					}
					if ( off ) {
						classes.push( 'is-off' );
					}
					return el(
						'button',
						{
							key: item.area + '-' + item.key,
							type: 'button',
							tabIndex: -1,
							className: classes.join( ' ' ),
							style: style( item.box ),
							disabled: fixed || ! item.mine || ! editable,
							title: labels[ item.area ],
							onPointerDown: () => {
								dragging.current = item.on && item.mine ? item.area : false;
								setActive( item.area );
							},
							onClick: () => choose( item.area, item.key ),
						},
						el( 'span', { className: 'anh-v-tag' }, item.mine && active === item.area ? places[ item.key ] || item.key : labels[ item.area ] ),
						fixed && el( 'span', { className: 'anh-v-lock', 'aria-hidden': 'true' }, '\u{1F512}' )
					);
				} ) )
			),
			el(
				'div',
				{ className: 'anh-v-legend' },
				MOVABLE.map( ( area ) => el(
					'div',
					{ className: 'anh-v-field', key: area },
					el( 'span', { className: 'anh-v-name', id: 'anh-v-name-' + area }, labels[ area ] ),
					el(
						'div',
						{ className: 'anh-v-choices', role: 'radiogroup', 'aria-labelledby': 'anh-v-name-' + area },
						Object.keys( placesOf( area ) ).map( ( key ) => el(
							'label',
							{ key, className: placeOf( area ) === key ? 'anh-v-choice is-on' : 'anh-v-choice' },
							el( 'input', {
								type: 'radio',
								name: 'anh-place-' + area,
								value: key,
								checked: placeOf( area ) === key,
								disabled: ! editable,
								onChange: () => choose( area, key ),
							} ),
							places[ key ] || key
						) )
					),
					reason( area ) ? el( 'span', { className: 'anh-v-soft' }, reason( area ) ) : null
				) )
			),
			el(
				'ul',
				{ className: 'anh-v-warn' },
				Object.keys( locked ).map( ( area ) => el( 'li', { key: area }, el( 'strong', null, labels[ area ] + ' ' + '\uD83D\uDD12' + ' ' ), locked[ area ] ) )
			),
			shown && 'scene' === shown.picture && el(
				'p',
				{ className: 'anh-v-soft' },
				__( 'This show puts the person into the start picture. The place in the scene there is called “wish place”, because the image model does not keep it for certain.', 'autonewshost' ),
				' ',
				el( 'a', { href: link( 'startbilder', shown.id ) }, __( 'To the start pictures of this show', 'autonewshost' ) )
			),
			warnings().length > 0 && el(
				'ul',
				{ className: 'anh-v-warn', role: 'status' },
				el( 'li', null, el( 'strong', null, __( 'Look at these places:', 'autonewshost' ) ) ),
				warnings().map( ( text, index ) => el( 'li', { key: index }, text ) )
			),
			el(
				'p',
				{ className: 'anh-v-soft' },
				__( 'In episodes the place of the subtitles stands in the subtitle file; burned into the picture it is only in short videos. Where the screen or the face is, the picture does not know yet: a marked screen area per scene comes with the room plan.', 'autonewshost' )
			)
		);
	}

	window.anhStudioVorschau = { Picture };
}( window.wp, window.anhRedaktion ) );
