/*
 * The picture of a studio: where the figure, the sources and the subtitles stand.
 *
 * The places and their sizes come from the server (Studio\Layout, assets/studio-layout.json), so
 * this picture shows what the video really draws. Pointing at a box or dragging it changes the
 * same stored settings as before. The radios below the picture are the form itself: the picture
 * only points, the radios carry keyboard and screen reader.
 *
 *   window.anhStudioVorschau.Picture( { studio, show, values, onChange, editable } )
 *   window.anhStudioVorschau.Room( { studio, values, onChange, editable, scenesHref } )
 *   window.anhStudioVorschau.View( { … } )   both, with a switch between them
 *
 * values: { presenter_position, source_position, subtitle_position, room }
 * onChange( { <setting>: <place> } ) or onChange( { room: <plan> } ) hands the change to the form
 * of the caller. `room` is the plan from above: the places of the people and the cameras, which are
 * the scenes of the studio, see Studio\Room on the server. A studio without a plan keeps every
 * stored value and every prompt as it was.
 */
( function ( wp, api ) {
	const { createElement: el, useEffect, useRef, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { link, Failure } = api;
	const { Button, SelectControl } = wp.components;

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
.anh-r2 { display: flex; flex-direction: column; gap: 14px; }
.anh-r2-switches { display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: flex-end; }
.anh-r2-stage { position: relative; width: 100%; max-width: 760px; aspect-ratio: 4 / 3; border: 1px solid var(--line, #d0d7de); border-radius: 14px; overflow: hidden; background: var(--paper, #edf1f5); touch-action: manipulation; user-select: none; }
.anh-r2-floor { position: absolute; left: 6%; right: 6%; top: 8%; bottom: 6%; border: 2px dashed var(--line, #d0d7de); border-radius: 10px; }
.anh-r2-cone { position: absolute; pointer-events: none; background: color-mix(in srgb, var(--accent, #1fd0ea) 18%, transparent); clip-path: polygon(50% 100%, 0 0, 100% 0); }
.anh-r2-cone.is-on { background: color-mix(in srgb, var(--accent, #1fd0ea) 34%, transparent); }
.anh-r2-cam { position: absolute; box-sizing: border-box; transform: translate(-50%, -50%); min-width: 44px; min-height: 44px; padding: 4px 8px; border: 2px solid var(--ink-soft, #5b6b7c); border-radius: 10px; background: var(--surface, #fff); color: var(--ink, #1b242c); font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; }
.anh-r2-cam.is-on { border-color: var(--accent, #1fd0ea); box-shadow: 0 0 0 2px var(--accent, #1fd0ea); }
.anh-r2-place { position: absolute; box-sizing: border-box; transform: translate(-50%, -50%); min-width: 44px; min-height: 44px; padding: 4px 8px; border: 2px solid var(--field, #7b8a99); border-radius: 999px; background: var(--surface, #fff); color: var(--ink, #1b242c); font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; }
.anh-r2-place.is-on { border-style: dashed; border-color: var(--accent, #1fd0ea); }
.anh-r2-field { display: flex; flex-direction: column; gap: 4px; max-width: 760px; }
.anh-r2-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
.anh-r2-row .components-base-control { margin-bottom: 0; }
.anh-r2-list { display: flex; flex-direction: column; gap: 8px; max-width: 760px; padding: 0; margin: 0; list-style: none; }
.anh-r2-item { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 12px; border: 1px solid var(--line, #d0d7de); border-radius: 12px; }
.anh-r2-item.is-on { border-color: var(--accent, #1fd0ea); }
.anh-r2-soft { color: var(--ink-soft, #5b6b7c); }
.anh-r2-warn { margin: 0; padding: 10px 14px; border: 1px solid var(--line, #d0d7de); border-radius: 12px; background: var(--paper, #edf1f5); max-width: 760px; }
.anh-r2-axis { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.anh-r2-axis line { stroke: var(--accent, #1fd0ea); stroke-width: 2; stroke-dasharray: 7 7; vector-effect: non-scaling-stroke; }
.anh-r2-choices { display: flex; flex-wrap: wrap; gap: 8px; }
.anh-r2-choice { display: flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 12px; border: 1px solid var(--line, #d0d7de); border-radius: 10px; font-weight: 400; cursor: pointer; }
.anh-r2-choice.is-on { border-color: var(--field, #7b8a99); background: var(--active, #f3f6f9); font-weight: 700; }
.anh-r2-number { width: 88px; min-height: 44px; font: inherit; padding: 0 8px; }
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
					__( 'Preview for', 'autonewshost' ),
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

	const STUDIOS = '/autonewshost/v1/sendungen/studios';

	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), Number( amount ).toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 } ) );

	/* Where a camera stands from above, with what it sees. The same rule as Room::in_view() on the
	   server: 0 degrees towards the back wall, 90 to the right, everything inside the opening angle
	   and near enough is in the picture. */
	function inView( camera, place ) {
		const dx = place.x - camera.x;
		const dy = place.y - camera.y;
		const away = Math.sqrt( dx * dx + dy * dy );
		if ( away <= 0 ) {
			return true;
		}
		if ( away > camera.reach ) {
			return false;
		}
		let off = ( Math.atan2( dx, -dy ) * 180 ) / Math.PI - camera.dir;
		while ( off > 180 ) {
			off -= 360;
		}
		while ( off < -180 ) {
			off += 360;
		}
		return Math.abs( off ) <= camera.angle / 2;
	}

	const percent = ( part ) => 100 * part + '%';
	const clamp = ( part ) => Math.max( 0, Math.min( 1, Math.round( part * 1000 ) / 1000 ) );

	/* What a new picture of one camera costs. Asking for a price is free; ordering is not, and stays
	   on the page of the scenes. */
	function Price( { studio, scene, model, sentence } ) {
		const [ price, setPrice ] = useState( null );
		useEffect( () => {
			let live = true;
			setPrice( null );
			wp.apiFetch( { path: STUDIOS + '/' + studio + '/szenen/preis', method: 'POST', data: { scene, model, show: 0 } } ).then(
				( answer ) => live && setPrice( answer ),
				() => live && setPrice( { usd: null } )
			);
			return () => {
				live = false;
			};
		}, [ studio, scene, model ] );

		if ( ! price ) {
			return el( 'p', { className: 'anh-r2-soft' }, __( 'Asking fal for the price …', 'autonewshost' ) );
		}
		if ( null === price.usd || undefined === price.usd ) {
			return el( 'p', { className: 'anh-r2-soft' }, __( 'The price is not known right now.', 'autonewshost' ) );
		}
		return el( 'p', null, sprintf( sentence, dollars( price.usd ) ) );
	}

	/* The room plan: the places of the people and the cameras, from above. */
	function Room( { studio, values, onChange, editable = true, scenesHref = '' } ) {
		const picture = usePicture( studio, 0 );
		const [ shown, setShown ] = useState( 'total' );
		const [ chosen, setChosen ] = useState( '' );

		if ( picture.error ) {
			return el( Failure, { error: picture.error } );
		}
		if ( ! picture.data || ! picture.data.room ) {
			return el( 'p', { className: 'anh-r2-soft' }, __( 'Loading the room …', 'autonewshost' ) );
		}

		const base = picture.data.room;
		const stored = values.room || {};
		const ownCameras = stored.cameras || {};
		const ownPlaces = stored.places || {};
		const template = stored.template || '';

		const catalogue = {};
		Object.keys( base.templates ).forEach( ( key ) => {
			( base.templates[ key ].places || [] ).forEach( ( entry ) => {
				catalogue[ entry.key ] = entry;
			} );
		} );
		Object.keys( base.places ).forEach( ( key ) => {
			catalogue[ key ] = base.places[ key ];
		} );

		/* A place of the plan, with what the person has changed. */
		function placeOf( key ) {
			const usual = catalogue[ key ] || { x: 0.5, y: 0.5, facing: 'front', posture: 'seated', label: key };
			const mine = ownPlaces[ key ] || {};
			return {
				key,
				label: usual.label || key,
				x: typeof mine.x === 'number' ? mine.x : usual.x,
				y: typeof mine.y === 'number' ? mine.y : usual.y,
				facing: mine.facing || usual.facing,
				posture: mine.posture || usual.posture,
			};
		}

		/* A camera of the plan, with what the person has changed. */
		function cameraOf( id ) {
			const usual = base.cameras[ id ];
			const mine = ownCameras[ id ] || {};
			return { ...usual, ...mine, frame: { ...usual.frame, ...( mine.frame || {} ) } };
		}

		function setRoom( patch ) {
			// An empty camera list is not sent: the scenes are the cameras until one is changed.
			const cameras = Object.keys( ownCameras ).length ? ownCameras : undefined;
			onChange( { room: { template, places: ownPlaces, cameras, ...patch } } );
		}

		function setPlace( key, patch ) {
			setRoom( { places: { ...ownPlaces, [ key ]: { ...placeOf( key ), ...patch } } } );
		}

		function setCamera( id, patch ) {
			setRoom( { cameras: { ...ownCameras, [ id ]: { ...cameraOf( id ), ...patch } } } );
		}

		/* The places of a template, as the plan stores them. */
		function fromTemplate( key ) {
			const places = {};
			( base.templates[ key ] ? base.templates[ key ].places : [] ).forEach( ( entry ) => {
				places[ entry.key ] = { x: entry.x, y: entry.y, facing: entry.facing, posture: entry.posture };
			} );
			return places;
		}

		function seen( camera ) {
			return Object.keys( ownPlaces ).filter( ( key ) => inView( camera, placeOf( key ) ) );
		}

		function seenNames( camera ) {
			return seen( camera ).map( ( key ) => placeOf( key ).label ).join( ', ' );
		}

		function placeText( place ) {
			return sprintf(
				/* translators: 1: name of the place, 2: position from the left, 3: position from the top, 4: posture, 5: direction. */
				__( '%1$s: %2$d per cent from the left, %3$d from the top, %4$s, %5$s', 'autonewshost' ),
				place.label,
				Math.round( 100 * place.x ),
				Math.round( 100 * place.y ),
				base.postures[ place.posture ] || place.posture,
				base.facings[ place.facing ] || place.facing
			);
		}

		/* The arrow keys move a place, so that a plan can be built without a mouse. */
		function move( event, place ) {
			const step = event.shiftKey ? 0.1 : 0.02;
			const steps = { ArrowLeft: [ -step, 0 ], ArrowRight: [ step, 0 ], ArrowUp: [ 0, -step ], ArrowDown: [ 0, step ] };
			const delta = steps[ event.key ];
			if ( ! delta || ! editable ) {
				return;
			}
			event.preventDefault();
			setPlace( place.key, { x: clamp( place.x + delta[ 0 ] ), y: clamp( place.y + delta[ 1 ] ) } );
		}

		/* The cone of a camera: the apex sits on the camera, the opening points where it looks. */
		function cone( camera ) {
			const reach = Math.min( 1, camera.reach );
			return {
				left: percent( camera.x ),
				top: percent( camera.y - reach ),
				width: percent( 2 * Math.tan( ( camera.angle / 2 ) * ( Math.PI / 180 ) ) * reach * 0.75 ),
				height: percent( reach ),
				transform: 'translateX(-50%) rotate(' + camera.dir + 'deg)',
			};
		}

		const cameras = Object.keys( base.cameras ).map( cameraOf );
		const places = Object.keys( ownPlaces ).map( placeOf );
		const active = cameraOf( shown );
		const shots = Object.keys( base.shots ).map( ( key ) => ( { value: key, label: base.shots[ key ], disabled: '3d' === key } ) );
		const aims = [
			{ value: 'group', label: __( 'Everybody in the room', 'autonewshost' ) },
			{ value: 'screen', label: __( 'The screen', 'autonewshost' ) },
			...places.map( ( place ) => ( { value: place.key, label: place.label } ) ),
		];
		const number = ( label, value, change, help ) => el( 'label', { className: 'anh-r2-field' }, el( 'span', { className: 'anh-r2-soft' }, label ), el( 'input', { type: 'number', className: 'anh-r2-number', step: '0.01', min: '0', max: '1', value, disabled: ! editable, 'aria-label': label, onChange: ( event ) => change( Number( event.target.value ) ) } ), help ? el( 'span', { className: 'anh-r2-soft' }, help ) : null );

		return el(
			'div',
			{ className: 'anh-r2' },
			el( 'style', null, CSS ),
			el(
				'div',
				{ className: 'anh-r2-switches' },
				el( SelectControl, {
					label: __( 'Template for the places', 'autonewshost' ),
					value: template,
					options: [
						{ value: '', label: __( 'No template', 'autonewshost' ) },
						...Object.keys( base.templates ).map( ( key ) => ( { value: key, label: base.templates[ key ].label } ) ),
					],
					onChange: ( value ) => setRoom( { template: value, places: fromTemplate( value ) } ),
					disabled: ! editable,
					help: '' === template ? __( 'Choose a template to start with; it replaces all places.', 'autonewshost' ) : __( 'A template replaces all places of the plan.', 'autonewshost' ),
					__nextHasNoMarginBottom: true,
				} )
			),
			! places.length && el( 'p', { className: 'anh-r2-warn' }, __( 'This studio has no room plan yet. Without a plan everything stays as it was: the scenes are the cameras and the prompts do not change.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-r2-stage' },
				el( 'div', { className: 'anh-r2-floor', 'aria-hidden': 'true' } ),
				cameras.map( ( camera ) => el( 'div', { key: 'cone-' + camera.id, className: 'anh-r2-cone' + ( shown === camera.id ? ' is-on' : '' ), style: cone( camera ), 'aria-hidden': 'true' } ) ),
				// The line of the conversation of a discussion: every camera belongs on one side of it.
				base.discussion && base.discussion.axis && el(
					'svg',
					{ className: 'anh-r2-axis', viewBox: '0 0 100 100', preserveAspectRatio: 'none', 'aria-hidden': 'true', focusable: 'false' },
					el( 'line', {
						x1: 100 * base.discussion.axis.from.x,
						y1: 100 * base.discussion.axis.from.y,
						x2: 100 * base.discussion.axis.to.x,
						y2: 100 * base.discussion.axis.to.y,
					} )
				),
				places.map( ( place ) => el(
					'button',
					{
						key: 'place-' + place.key,
						type: 'button',
						className: 'anh-r2-place' + ( chosen === place.key ? ' is-on' : '' ),
						style: { left: percent( place.x ), top: percent( place.y ) },
						'aria-label': placeText( place ),
						'aria-pressed': chosen === place.key,
						onClick: () => setChosen( place.key ),
						onKeyDown: ( event ) => move( event, place ),
					},
					place.label
				) ),
				cameras.map( ( camera ) => el(
					'button',
					{
						key: 'camera-' + camera.id,
						type: 'button',
						className: 'anh-r2-cam' + ( shown === camera.id ? ' is-on' : '' ),
						style: { left: percent( camera.x ), top: percent( camera.y ) },
						'aria-pressed': shown === camera.id,
						'aria-label': sprintf(
							/* translators: 1: name of the camera, 2: places that are in its picture. */
							__( 'Camera %1$s, in the picture: %2$s', 'autonewshost' ),
							camera.name,
							seenNames( camera ) || __( 'nobody', 'autonewshost' )
						),
						onClick: () => setShown( camera.id ),
					},
					camera.name
				) )
			),
			el(
				'p',
				{ className: 'anh-r2-warn' },
				__( 'This is a plan from above, not a 3D room. Moving a camera crops, zooms and layers its picture, but it does not turn an existing picture into another viewpoint.', 'autonewshost' )
			),
			( base.discussion && ( base.discussion.missing.length > 0 || base.discussion.crossing.length > 0 ) ) && el(
				'ul',
				{ className: 'anh-r2-warn', role: 'status' },
				base.discussion.missing.length > 0 && el(
					'li',
					null,
					sprintf(
						/* translators: %s: seats of the discussion. */
						__( 'For a discussion these places of the room plan are missing: %s. Add them with the template for the round.', 'autonewshost' ),
						base.discussion.missing.join( ', ' )
					)
				),
				base.discussion.crossing.length > 0 && el(
					'li',
					null,
					sprintf(
						/* translators: %s: names of the cameras. */
						__( 'These cameras stand on the other side of the line of the conversation: %s. In a discussion they should all stand on one side, so that left and right do not swap between the shots.', 'autonewshost' ),
						base.discussion.crossing.map( ( id ) => ( base.cameras[ id ] ? base.cameras[ id ].name : id ) ).join( ', ' )
					)
				)
			),
			el(
				'div',
				{ className: 'anh-r2-field' },
				el( 'h4', { style: { margin: 0 } }, sprintf( /* translators: %s: name of the camera. */ __( 'Camera: %s', 'autonewshost' ), active.name ) ),
				el( 'p', { className: 'anh-r2-soft', 'aria-live': 'polite' }, sprintf( /* translators: %s: places that are in the picture. */ __( 'In the picture: %s', 'autonewshost' ), seenNames( active ) || __( 'nobody', 'autonewshost' ) ) ),
				el(
					'div',
					{ className: 'anh-r2-row' },
					el( SelectControl, {
						label: __( 'Kind of shot', 'autonewshost' ),
						value: active.shot,
						options: shots,
						disabled: ! editable,
						onChange: ( value ) => setCamera( active.id, { shot: value } ),
						__nextHasNoMarginBottom: true,
					} ),
					el( SelectControl, {
						label: __( 'Target', 'autonewshost' ),
						value: active.aim,
						options: aims,
						disabled: ! editable,
						onChange: ( value ) => setCamera( active.id, { aim: value } ),
						__nextHasNoMarginBottom: true,
					} ),
					el( 'label', { className: 'anh-r2-field' },
						el( 'span', { className: 'anh-r2-soft' }, __( 'Name of the camera', 'autonewshost' ) ),
						el( 'input', { type: 'text', className: 'anh-r2-number', style: { width: '180px' }, maxLength: 80, value: active.name, disabled: ! editable, 'aria-label': __( 'Name of the camera', 'autonewshost' ), onChange: ( event ) => setCamera( active.id, { name: event.target.value } ) } )
					)
				),
				el(
					'div',
					{ className: 'anh-r2-row' },
					number( __( 'Standing from the left', 'autonewshost' ), active.x, ( value ) => setCamera( active.id, { x: clamp( value ) } ) ),
					number( __( 'Standing from the back', 'autonewshost' ), active.y, ( value ) => setCamera( active.id, { y: clamp( value ) } ) ),
					number( __( 'Looking to, in degrees', 'autonewshost' ), active.dir, ( value ) => setCamera( active.id, { dir: value } ) ),
					number( __( 'Field of view, in degrees', 'autonewshost' ), active.angle, ( value ) => setCamera( active.id, { angle: value } ) )
				),
				el(
					'div',
					{ className: 'anh-r2-row' },
					number( __( 'Zoom', 'autonewshost' ), active.zoom, ( value ) => setCamera( active.id, { zoom: value } ) ),
					number( __( 'Layer', 'autonewshost' ), active.layer, ( value ) => setCamera( active.id, { layer: clamp( value ) } ) ),
					number( __( 'Crop from the left', 'autonewshost' ), active.frame.x, ( value ) => setCamera( active.id, { frame: { ...active.frame, x: clamp( value ) } } ) ),
					number( __( 'Crop from the top', 'autonewshost' ), active.frame.y, ( value ) => setCamera( active.id, { frame: { ...active.frame, y: clamp( value ) } } ) ),
					number( __( 'Crop width', 'autonewshost' ), active.frame.w, ( value ) => setCamera( active.id, { frame: { ...active.frame, w: clamp( value ) } } ) ),
					number( __( 'Crop height', 'autonewshost' ), active.frame.h, ( value ) => setCamera( active.id, { frame: { ...active.frame, h: clamp( value ) } } ) )
				),
				false === active.fits && active.picture && active.picture.url && el(
					'div',
					{ className: 'anh-r2-warn' },
					el( 'strong', null, __( 'The picture no longer matches the plan.', 'autonewshost' ) ),
					el( 'p', null, __( 'The person stands somewhere else now, or the camera aims at another place. A new picture shows what the plan says.', 'autonewshost' ) ),
					picture.data.make
						? el( Price, { studio: picture.data.studio.id, scene: active.id, model: picture.data.make.model, sentence: /* translators: %s: price of a picture. */ __( 'A new picture for this camera costs %s.', 'autonewshost' ) } )
						: el( 'p', { className: 'anh-r2-soft' }, __( 'Connect fal to make a new picture.', 'autonewshost' ) ),
					scenesHref
						? el( Button, { variant: 'secondary', href: scenesHref }, __( 'Make the picture anew', 'autonewshost' ) )
						: el( 'p', { className: 'anh-r2-soft' }, __( 'Open the scenes of this studio to make the picture anew.', 'autonewshost' ) )
				),
				active.picture && active.picture.url && scenesHref && el( Button, { variant: 'tertiary', href: scenesHref }, __( 'To the picture of this camera', 'autonewshost' ) )
			),
			el(
				'div',
				{ className: 'anh-r2-field' },
				el( 'h4', { style: { margin: 0 } }, __( 'Cameras', 'autonewshost' ) ),
				el(
					'ul',
					{ className: 'anh-r2-list' },
					cameras.map( ( camera ) => el(
						'li',
						{ key: camera.id, className: 'anh-r2-item' + ( shown === camera.id ? ' is-on' : '' ) },
						el( Button, { variant: shown === camera.id ? 'primary' : 'secondary', onClick: () => setShown( camera.id ) }, camera.name ),
						el( 'span', { className: 'anh-r2-soft' }, camera.shot_name + ' · ' + sprintf( /* translators: %s: places that are in the picture. */ __( 'In the picture: %s', 'autonewshost' ), seenNames( camera ) || __( 'nobody', 'autonewshost' ) ) ),
						! camera.available && el( 'span', { className: 'anh-r2-soft' }, __( 'Not available', 'autonewshost' ) )
					) )
				)
			),
			el(
				'div',
				{ className: 'anh-r2-field' },
				el( 'h4', { style: { margin: 0 } }, __( 'Places', 'autonewshost' ) ),
				el(
					'ul',
					{ className: 'anh-r2-list' },
					places.map( ( place ) => el(
						'li',
						{ key: place.key, className: 'anh-r2-item' + ( chosen === place.key ? ' is-on' : '' ) },
						el( 'strong', null, place.label ),
						number( sprintf( /* translators: %s: name of the place. */ __( 'From the left, %s', 'autonewshost' ), place.label ), place.x, ( value ) => setPlace( place.key, { x: clamp( value ) } ) ),
						number( sprintf( /* translators: %s: name of the place. */ __( 'From the top, %s', 'autonewshost' ), place.label ), place.y, ( value ) => setPlace( place.key, { y: clamp( value ) } ) ),
						el( SelectControl, {
							label: sprintf( /* translators: %s: name of the place. */ __( 'Looking to, %s', 'autonewshost' ), place.label ),
							value: place.facing,
							options: Object.keys( base.facings ).map( ( key ) => ( { value: key, label: base.facings[ key ] } ) ),
							disabled: ! editable,
							onChange: ( value ) => setPlace( place.key, { facing: value } ),
							__nextHasNoMarginBottom: true,
						} ),
						el( SelectControl, {
							label: sprintf( /* translators: %s: name of the place. */ __( 'Posture, %s', 'autonewshost' ), place.label ),
							value: place.posture,
							options: Object.keys( base.postures ).map( ( key ) => ( { value: key, label: base.postures[ key ] } ) ),
							disabled: ! editable,
							onChange: ( value ) => setPlace( place.key, { posture: value } ),
							__nextHasNoMarginBottom: true,
						} )
					) )
				),
				el( 'p', { className: 'anh-r2-soft' }, __( 'Arrow keys move a place; with Shift they move it further. Every field here is also reachable with the keyboard and readable for a screen reader.', 'autonewshost' ) )
			)
		);
	}

	/* Both views of a studio, with a switch between them. */
	function View( props ) {
		const [ view, setView ] = useState( 'picture' );
		return el(
			'div',
			{ className: 'anh-r2' },
			el(
				'div',
				{ className: 'anh-r2-choices', role: 'group', 'aria-label': __( 'View', 'autonewshost' ) },
				[
					[ 'picture', __( 'Picture', 'autonewshost' ) ],
					[ 'room', __( 'Room', 'autonewshost' ) ],
				].map( ( [ key, label ] ) => el(
					'label',
					{ key, className: 'anh-r2-choice' + ( view === key ? ' is-on' : '' ) },
					el( 'input', { type: 'radio', name: 'anh-studio-view', value: key, checked: view === key, onChange: () => setView( key ) } ),
					label
				) )
			),
			'room' === view ? el( Room, props ) : el( Picture, props )
		);
	}

	window.anhStudioVorschau = { Picture, Room, View };
}( window.wp, window.anhRedaktion ) );
