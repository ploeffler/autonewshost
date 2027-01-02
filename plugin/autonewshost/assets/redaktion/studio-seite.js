/*
 * The page of one studio of the newsroom workspace.
 *
 *   #/sendungen/studios/5        one studio
 *   #/sendungen/studios/5/12     studio 5, opened from show 12
 *   #/sendungen/studios/neu/12   new studio for show 12
 *
 * The page is long and grows with the settings per show format, so it stands in a file of its own;
 * Redaktion\Page loads it before the areas (PARTS). The helpers of the area "sendungen" that only
 * this page uses are handed in, so that the area keeps them in one place:
 *
 *   window.anhStudioSeite.Page( { AREA, REST, Page, Part, Action, useAction, post, options, HAS_FAL } )
 *     gives { StudioPage, Studios, Assistent }: the page of one studio, the list of all studios and
 *     the assistant, all three routed by sendungen.js.
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useState } = wp.element;
	const { Button, RadioControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, Loading, go, link, useData } = api;

	/* The page, with the helpers of the area "sendungen" that it needs. */
	function page( shared ) {
		const { AREA, REST, Page, Part, Action, useAction, post, options, HAS_FAL } = shared;

		const slots = {
			background: [ __( 'Background', 'autonewshost' ), 'image/png,image/jpeg,image/webp' ],
			logo: [ __( 'Logo', 'autonewshost' ), 'image/png,image/jpeg,image/webp' ],
			intro: [ __( 'Intro', 'autonewshost' ), 'video/mp4,video/webm' ],
			outro: [ __( 'Outro', 'autonewshost' ), 'video/mp4,video/webm' ],
			jingle: [ __( 'Jingle', 'autonewshost' ), '.mp3,.m4a,.wav,.ogg' ],
		};

		/* One studio. */

		/* What the studio looks like now, with the way to the pictures of the fal account. */
		function StudioPictures( { studio } ) {
			return el(
				'div',
				{ className: 'anh-s-look' },
				[ 'background', 'logo' ].map( ( slot ) => {
					const [ label ] = slots[ slot ];
					const { url } = studio.files[ slot ];
					return el(
						'figure',
						{ key: slot },
						url ? el( 'img', { src: url, alt: '' } ) : el( 'span', null, __( 'No picture', 'autonewshost' ) ),
						el( 'figcaption', null, label ),
						/* translators: %s: name of the media. */
						el( Button, { variant: 'secondary', href: link( 'fal', 'studio', studio.id, slot ), 'aria-label': sprintf( __( 'Choose from fal: %s', 'autonewshost' ), label ) }, __( 'Choose from fal', 'autonewshost' ) )
					);
				} )
			);
		}

		function Slot( { studio, slot, onStudio } ) {
			const [ label, accept ] = slots[ slot ];
			const stored = studio.media[ slot ];
			const file = studio.files[ slot ];
			const [ chosen, setChosen ] = useState( null );
			const [ source, setSource ] = useState( stored.source );
			const [ rights, setRights ] = useState( stored.rights );
			const [ round, setRound ] = useState( 0 );
			const [ busy, run ] = useAction();
			const text = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, maxLength: 300 };
			const store = async ( entry ) => onStudio( await post( '/studios/' + studio.id, { media: { [ slot ]: entry } } ) );

			async function save() {
				// Before the upload, so that no file is stored in vain.
				if ( ! source.trim() || ! rights.trim() ) {
					throw new Error( __( 'Source and rights are required for every file.', 'autonewshost' ) );
				}
				let { id } = stored;
				if ( chosen ) {
					const body = new window.FormData();
					body.append( 'slot', slot );
					body.append( 'file', chosen );
					id = ( await wp.apiFetch( { path: REST + '/studios/dateien', method: 'POST', body } ) ).id;
				}
				await store( { id, source, rights } );
				setChosen( null );
				setRound( round + 1 );
			}

			async function remove() {
				await store( { id: 0 } );
				setSource( '' );
				setRights( '' );
			}

			return el(
				'section',
				{ className: 'anh-s-slot', 'aria-label': label },
				el( 'h3', { style: { margin: 0 } }, label ),
				file.url && accept.startsWith( 'image' ) && el( 'img', { src: file.url, alt: '' } ),
				file.url && ! accept.startsWith( 'image' ) && el( 'a', { href: file.url }, file.name ),
				studio.can.edit && el( 'input', { key: round, type: 'file', accept, 'aria-label': sprintf( /* translators: %s: name of the media. */ __( 'Choose: %s', 'autonewshost' ), label ), onChange: ( event ) => setChosen( event.target.files[ 0 ] || null ) } ),
				studio.can.edit && [ 'background', 'logo' ].includes( slot ) && HAS_FAL &&
					el( 'a', { href: link( 'fal', 'studio', studio.id, slot ) }, sprintf( /* translators: %s: name of the media. */ __( 'Choose from fal: %s', 'autonewshost' ), label ) ),
				studio.can.edit && ( chosen || stored.id > 0 ) &&
					el(
						Fragment,
						null,
						el( TextControl, { ...text, label: __( 'Source', 'autonewshost' ), value: source, onChange: setSource } ),
						el( TextControl, { ...text, label: __( 'Rights of use', 'autonewshost' ), value: rights, onChange: setRights } ),
						el(
							'div',
							{ className: 'anh-r-actions' },
							el( Action, { name: 'save', busy, onClick: () => run( 'save', save, __( 'Saved.', 'autonewshost' ) ) }, chosen ? __( 'Upload and use', 'autonewshost' ) : __( 'Save', 'autonewshost' ) ),
							stored.id > 0 && el( Action, { name: 'remove', busy, variant: 'tertiary', onClick: () => run( 'remove', remove, __( 'Removed.', 'autonewshost' ) ) }, __( 'Remove', 'autonewshost' ) )
						)
					)
			);
		}

		const HAS_SCENES = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'szenen' );
		// Both views of the studio: the picture and the room from above.
	const Vorschau = ( window.anhStudioVorschau || {} ).View || ( window.anhStudioVorschau || {} ).Picture;

		/* Asks before a studio goes to the trash, also what is to become of its entries at fal. */
		function DeleteStudio( { id, used, busy, run, onGone, onCancel } ) {
			const { data, error } = useData( REST + '/studios/' + id + '/ablage' );
			const [ stay, setStay ] = useState( 'stay' );
			const names = data ? Object.values( data.kept ) : [];
			/* translators: %d: number of entries. */
			const question = sprintf( _n( '%d entry of this studio is in the library at fal. What about it when you delete the studio?', '%d entries of this studio are in the library at fal. What about them when you delete the studio?', names.length, 'autonewshost' ), names.length );
			if ( ! data && ! error ) {
				return el( Loading );
			}
			return el(
				'div',
				{ className: 'anh-s-card anh-s-body', style: { paddingTop: '18px' } },
				error && el( Failure, { error } ),
				names.length > 0 && el( 'strong', null, question ),
				names.length > 0 && el( RadioControl, {
					label: question,
					hideLabelFromVision: true,
					selected: stay,
					options: [
						{ value: 'stay', label: __( 'They stay at fal', 'autonewshost' ) },
						{ value: 'remove', label: __( 'I delete them at fal myself and want to see the list', 'autonewshost' ) },
					],
					onChange: setStay,
				} ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Action, {
						name: 'delete',
						busy,
						variant: 'primary',
						destructive: true,
						onClick: () => run( 'delete', async () => {
							await post( '/studios/' + id, {}, 'DELETE' );
							onGone( stay === 'remove' ? { names, link: data.link } : null );
						}, __( 'Studio moved to the trash.', 'autonewshost' ) ),
					}, used ? __( 'Move to trash, its shows get the standard studio', 'autonewshost' ) : __( 'Really move to trash', 'autonewshost' ) ),
					el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) )
				)
			);
		}

		/* The assistant for studios, from the shared script of the workspace. */
		function Assistent( { studio, from } ) {
			const Wizard = ( window.anhStudioAssistent || {} ).Wizard;
			const title = __( 'Create a studio', 'autonewshost' );
			const back = from ? { href: link( AREA, from ), label: __( 'Back to the show', 'autonewshost' ) } : { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
			if ( ! Wizard ) {
				return el( Header, { title, back }, el( 'p', { className: 'anh-s-soft' }, __( 'The assistant is not loaded. Please reload the page.', 'autonewshost' ) ) );
			}
			return el( Wizard, { studio: Number( studio ) || 0, from: Number( from ) || 0 } );
		}

		/* All studios, also those no show uses. */
		function Studios() {
			const studios = useData( REST + '/studios?per_page=100' );
			const title = __( 'All studios', 'autonewshost' );
			const back = { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
			if ( studios.error ) {
				return el( 'div', null, el( Header, { title, back } ), el( Failure, { error: studios.error, retry: studios.reload } ) );
			}
			if ( ! studios.data ) {
				return el( 'div', null, el( Header, { title, back } ), el( Loading ) );
			}
			return el(
				'div',
				null,
				el( Header, { title, intro: __( 'Every studio belongs to all newsrooms together. A studio no show uses is here as well.', 'autonewshost' ), back },
					el( Button, { variant: 'primary', href: link( AREA, 'studios', 'assistent' ) }, __( 'Create a studio', 'autonewshost' ) )
				),
				! studios.data.length && el( 'p', null, __( 'There is no studio yet.', 'autonewshost' ) ),
				el(
					'ul',
					{ className: 'anh-s-list' },
					studios.data.map( ( entry ) => el(
						'li',
						{ key: entry.id },
						el( 'a', { href: link( AREA, 'studios', entry.id ) }, entry.title ),
						el( 'span', { className: 'anh-s-soft' }, ' · ' + ( entry.shows.length
							/* translators: %d: number of shows. */
							? sprintf( _n( '%d show uses it', '%d shows use it', entry.shows.length, 'autonewshost' ), entry.shows.length )
							: __( 'no show uses it yet', 'autonewshost' ) ) ),
						entry.can.edit && el( Button, { variant: 'tertiary', href: link( AREA, 'studios', entry.id, 'assistent' ) }, __( 'Continue the assistant', 'autonewshost' ) )
					) )
				)
			);
		}

		/* The discussion: who sits where around the table, which cameras it starts with and how one
		block is cut. The seats come from the room plan (Studio\Seating), the stills from the pictures
		of the scenes, so nothing here is a second truth beside the video. */
		function Discussion( { studio } ) {
			const { data, error } = useData( REST + '/studios/flaechen?studio=' + studio );

			if ( error ) {
				return el( Failure, { error } );
			}
			if ( ! data ) {
				return el( Loading );
			}
			const plan = data.room && data.room.discussion;
			if ( ! plan || ! plan.planned ) {
				return el(
					'section',
					{ className: 'anh-s-card anh-s-body' },
					el( 'h2', { style: { marginTop: 0 } }, __( 'Discussion', 'autonewshost' ) ),
					el( 'p', { className: 'anh-s-soft' }, __( 'A discussion needs the places of the round table. Choose the template "Round with three" or "Round with four" above; then the seats, the cameras and the cut appear here.', 'autonewshost' ) )
				);
			}

			const still = ( scene ) => {
				const scenes = ( data.studio && data.studio.scenes ) || {};
				return scenes[ scene ] && scenes[ scene ].url ? scenes[ scene ].url : '';
			};
			const shotName = ( shot ) => ( data.room.shots && data.room.shots[ shot ] ) || shot;
			const seatText = ( seat ) => {
				const place = ( data.room.places && data.room.places[ seat.place ] ) || {};
				const facing = ( data.room.facings && data.room.facings[ seat.facing ] ) || seat.facing;
				/* translators: 1: seat, 2: place of the room plan, 3: where the person looks. */
				return sprintf( __( '%1$s: %2$s, %3$s', 'autonewshost' ), seat.label, place.label || seat.place, facing );
			};
			const time = ( shot ) => sprintf(
				/* translators: 1: kind of shot, 2: shortest time in seconds. */
				__( '%1$s, at least %2$d seconds', 'autonewshost' ),
				shotName( shot.shot ),
				shot.min
			);

			return el(
				'section',
				{ className: 'anh-s-card anh-s-body' },
				el( 'h2', { style: { marginTop: 0 } }, __( 'Discussion', 'autonewshost' ) ),
				el( 'p', { className: 'anh-s-soft' }, __( 'The seating stays the same for the whole episode: the leader in the middle, the two sides left and right, the fourth person opposite the leader. Every round begins with everybody or with the leader and the person speaking, then comes the close-up of the person speaking.', 'autonewshost' ) ),
				plan.missing.length > 0 && el(
					'p',
					{ className: 'anh-r-note', role: 'status' },
					sprintf(
						/* translators: %s: seats of the discussion. */
						__( 'These places are missing in the room plan: %s.', 'autonewshost' ),
						plan.missing.join( ', ' )
					)
				),
				plan.crossing.length > 0 && el(
					'p',
					{ className: 'anh-r-note', role: 'status' },
					sprintf(
						/* translators: %s: names of the cameras. */
						__( 'These cameras stand on the other side of the line of the conversation: %s. All cameras of a discussion belong on one side, so that left and right do not swap between the shots.', 'autonewshost' ),
						plan.crossing.map( ( id ) => ( data.room.cameras[ id ] ? data.room.cameras[ id ].name : id ) ).join( ', ' )
					)
				),
				el( 'h3', null, __( 'Who sits where', 'autonewshost' ) ),
				el(
					'ol',
					{ className: 'anh-s-list' },
					plan.order.map( ( seat ) => el( 'li', { key: seat.place }, seatText( seat ) ) )
				),
				el( 'h3', null, __( 'Cameras the discussion starts with', 'autonewshost' ) ),
				el(
					'ul',
					{ className: 'anh-s-list' },
					plan.cameras.map( ( camera ) => el( 'li', { key: camera.shot }, time( camera ) ) )
				),
				el( 'h3', null, __( 'How one block is cut', 'autonewshost' ) ),
				el( 'p', { className: 'anh-s-soft' }, __( 'The first block of an episode starts with the wide shot; after that each round follows with everybody or with the leader and the person speaking. The stills are the pictures of the scenes of this studio, the same cameras the video uses.', 'autonewshost' ) ),
				el(
					'ol',
					{ className: 'anh-s-list' },
					plan.block.map( ( shot, index ) => el(
							'li',
							{ key: index },
							still( shot.shot ) && el( 'img', { src: still( shot.shot ), alt: '', width: 160, style: { display: 'block', borderRadius: '8px' } } ),
							time( shot ),
							! still( shot.shot ) && el( 'span', { className: 'anh-s-soft' }, __( ' (no picture for this scene yet)', 'autonewshost' ) )
						) )
				)
			);
		}

		/* The cut of the studio: which camera a section kind shows, how long a shot stays, and which
	transitions the renderer makes (Studio\Cut). It only shows the standard; the rules of one episode
	are set on the page of that episode. */
	function Cut( { studio } ) {
		const { data, error } = useData( REST + '/studios/flaechen?studio=' + studio );

		if ( error ) {
			return el( Failure, { error } );
		}
		if ( ! data ) {
			return el( Loading );
		}
		const cut = data.cut;
		if ( ! cut ) {
			return null;
		}

		return el(
			'section',
			{ className: 'anh-s-card anh-s-body' },
			el( 'h2', { style: { marginTop: 0 } }, __( 'Cut', 'autonewshost' ) ),
			el( 'p', { className: 'anh-s-soft' }, __( 'These rules apply to every episode of this studio. One episode may get its own rules and its own camera per block on the page of that episode. The renderer cuts from one picture to the next; at the start of a block an establishing shot stands over it.', 'autonewshost' ) ),
			el(
				'ul',
				{ className: 'anh-s-list' },
				cut.list.map( ( entry ) => el(
					'li',
					{ key: entry.kind },
					entry.label + ': ' + entry.shot_label + ' · ' + sprintf(
						/* translators: %s: seconds. */
						__( 'at least %s seconds', 'autonewshost' ),
						String( entry.min )
					)
				) )
			),
			el( 'p', { className: 'anh-s-soft' }, sprintf(
				/* translators: %s: seconds. */
				__( 'The establishing shot stands %s seconds over the beginning of a block.', 'autonewshost' ),
				String( cut.insert )
			) )
		);
	}

	function StudioPage( { id, from } ) {
			const isNew = id === 'neu';
			const loaded = useData( isNew ? '' : REST + '/studios/' + id );
			const [ saved, setSaved ] = useState( null );
			const [ asked, setAsked ] = useState( false );
			const [ left, setLeft ] = useState( null );
			// Every hook of this page stands before the early return below: behind it a hook runs
			// only once the data are there, which breaks the page (React error 310, see issue 592).
			const [ draft, setDraft ] = useState( null );
			const [ busy, run ] = useAction();
			const leave = () => go( ...( from ? [ AREA, from ] : [ AREA ] ) );
			const back = from ? { href: link( AREA, from ), label: __( 'Back to the show', 'autonewshost' ) } : { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) };
			const studio = isNew
				? { title: '', station_name: '', background_color: '#13243a', accent_color: '#19b9b0', logo_mode: 'plugin', presenter_position: 'right', source_position: 'bottom_left', subtitle_position: 'bottom', room: { template: '', places: {}, cameras: {} }, shows: [], other_shows: 0, can: { edit: true } }
				: saved || loaded.data;
			if ( ! studio ) {
				return loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
			}
			if ( left ) {
				return el(
					Page,
					null,
					el( Header, { title: studio.title, back } ),
					el(
						'div',
						{ className: 'anh-s-card anh-s-body', role: 'status', style: { paddingTop: '18px' } },
						el( 'p', null, __( 'The studio is deleted here. Delete these entries at fal yourself:', 'autonewshost' ) ),
						el( 'ul', { className: 'anh-s-list' }, left.names.map( ( name, index ) => el( 'li', { key: index }, name ) ) ),
						el(
							'div',
							{ className: 'anh-r-actions' },
							el( Button, { variant: 'primary', href: left.link, target: '_blank', rel: 'noreferrer' }, __( 'Open the library at fal', 'autonewshost' ) ),
							el( Button, { variant: 'secondary', onClick: leave }, __( 'Done', 'autonewshost' ) )
						)
					)
				);
			}
			const disabled = ! studio.can.edit;
			const used = [
				...studio.shows.map( ( show ) => show.title ),
				/* translators: %d: number of shows. */
				...( studio.other_shows ? [ sprintf( _n( '%d show of another newsroom', '%d shows of other newsrooms', studio.other_shows, 'autonewshost' ), studio.other_shows ) ] : [] ),
			];
			const pick = ( ...names ) => Object.fromEntries( names.map( ( name ) => [ name, studio[ name ] ] ) );
			const fields = [
				{ name: 'title', label: __( 'Name of the studio', 'autonewshost' ), required: true, disabled },
				{ name: 'station_name', label: __( 'Station name', 'autonewshost' ), disabled, help: __( 'Spoken in the greeting and shown in the picture at the top. May stay empty.', 'autonewshost' ) },
				{ name: 'background_color', label: __( 'Background colour', 'autonewshost' ), type: 'color', disabled },
				{ name: 'accent_color', label: __( 'Accent colour', 'autonewshost' ), type: 'color', disabled },
				...( isNew ? [] : [
					{
						name: 'logo_mode',
						label: __( 'Logo', 'autonewshost' ),
						type: 'select',
						disabled,
						options: options( { plugin: __( 'Autonewshost logo', 'autonewshost' ), own: __( 'Own logo (chosen below)', 'autonewshost' ), none: __( 'No logo', 'autonewshost' ) } ),
					},
				] ),
			];
	                /* The three places the picture sets. The picture above the form is their form; this
	                   list stays as the text view for keyboard and screen reader. */
	                const positions = [
	                        {
	                                name: 'presenter_position',
	                                label: __( 'Place of the embedded figure', 'autonewshost' ),
	                                options: options( { left: __( 'Left', 'autonewshost' ), center: __( 'Centre', 'autonewshost' ), right: __( 'Right', 'autonewshost' ) } ),
	                                help: __( 'Only for the way "Embedded": where the figure stands in front of the studio picture. Where the moderation stands in the scene is chosen in the show.', 'autonewshost' ),
	                        },
	                        {
	                                name: 'source_position',
	                                label: __( 'Sources', 'autonewshost' ),
	                                options: options( { bottom_left: __( 'Bottom left', 'autonewshost' ), top_left: __( 'Top left', 'autonewshost' ) } ),
	                                help: __( 'The bottom right corner belongs to the AI disclosure.', 'autonewshost' ),
	                        },
	                        {
	                                name: 'subtitle_position',
	                                label: __( 'Subtitles', 'autonewshost' ),
	                                options: options( { bottom: __( 'Bottom', 'autonewshost' ), top: __( 'Top', 'autonewshost' ) } ),
	                        },
	                ];
			const values = pick( ...fields.map( ( field ) => field.name ), ...positions.map( ( position ) => position.name ), 'room' );
			const current = draft || values;
			const change = ( changed ) => setDraft( { ...current, ...changed } );
			const shown = ( field, value ) => ( field.options ? ( field.options.find( ( option ) => option.value === value ) || {} ).label : value ) || '–';

			return el(
				Page,
				null,
				el(
					Header,
					{
						title: isNew ? __( 'Add studio', 'autonewshost' ) : studio.title,
						/* translators: %s: names of shows. */
						intro: used.length ? sprintf( __( 'Used by: %s. A change applies to all of them.', 'autonewshost' ), used.join( ', ' ) ) : '',
						back,
					},
					! isNew && HAS_SCENES && el( Button, { variant: 'secondary', href: link( 'szenen', id, ...( from ? [ from ] : [] ) ) }, __( 'Scenes', 'autonewshost' ) ),
					! isNew && el( Button, { variant: 'secondary', href: link( 'videos' ) }, __( 'Own videos', 'autonewshost' ) ),
					! isNew && studio.can.edit && ! asked && el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setAsked( true ) }, __( 'Move to trash', 'autonewshost' ) )
				),
				asked && el( DeleteStudio, { id, used: used.length > 0, busy, run, onGone: ( names ) => ( names ? setLeft( names ) : leave() ), onCancel: () => setAsked( false ) } ),
				! isNew && ! disabled && HAS_FAL && el( StudioPictures, { studio } ),
				disabled && el( 'p', { className: 'anh-r-note' }, __( 'You cannot change this studio, because you lack the right or another newsroom uses it.', 'autonewshost' ) ),
				disabled
					? el( 'ul', { className: 'anh-s-list' }, [ ...fields, ...positions ].map( ( field ) => el( 'li', { key: field.name }, field.label + ': ' + shown( field, current[ field.name ] ) ) ) )
					: el( Fragment, null,
						el(
							'section',
							{ className: 'anh-s-card' },
							el(
				'div',
				{ className: 'anh-s-head' },
				el( 'h2', null, __( 'Picture and room', 'autonewshost' ) ),
				el( 'span', null, __( 'The picture shows where the figure, the sources and the subtitles stand; the room shows the places of the people and the cameras from above.', 'autonewshost' ) )
			),
							el(
				'div',
				{ className: 'anh-s-body' },
				Vorschau
					? el( Vorschau, {
						studio: isNew ? 0 : Number( id ),
						values: current,
						onChange: change,
						editable: true,
						// The room view leads to the picture of a camera that no longer fits.
						scenesHref: ! isNew && HAS_SCENES ? link( 'szenen', id, ...( from ? [ from ] : [] ) ) : '',
					} )
					: el( 'p', { className: 'anh-s-soft' }, __( 'The picture cannot be shown in this browser.', 'autonewshost' ) )
			)
						),
						el( Form, {
							values: current,
							fields,
							onChange: change,
							submit: isNew ? __( 'Create studio', 'autonewshost' ) : undefined,
							onSave: async ( data ) => {
								if ( isNew ) {
									const created = await post( '/studios', { ...data, shows: from ? [ Number( from ) ] : [] } );
									go( AREA, 'studios', created.id, ...( from ? [ from ] : [] ) );
								} else {
									setSaved( await post( '/studios/' + id, data ) );
								}
							},
						} ) ),
				! isNew && el( Discussion, { studio: Number( id ) } ),
				! isNew && el( Cut, { studio: Number( id ) } ),
				isNew
					? el( 'p', { className: 'anh-s-soft' }, __( 'Logo, pictures, intro and sounds can be added once the studio exists.', 'autonewshost' ) )
					: el(
						Part,
						{ title: __( 'Files', 'autonewshost' ), state: Object.keys( slots ).filter( ( slot ) => studio.media[ slot ].id ).map( ( slot ) => slots[ slot ][ 0 ] ).join( ', ' ) || __( 'No files', 'autonewshost' ) },
						el( 'p', { className: 'anh-s-soft' }, __( 'With OpenHands everything is used. This server shows the presenter only with the render scripts from worker/ (with their own picture or as a figure); without them neither presenter nor sources, and the history of the episode says so. Intro and outro are part of videos only, up to 30 seconds each; short videos have neither them nor the jingle.', 'autonewshost' ) ),
						Object.keys( slots ).map( ( slot ) => el( Slot, { key: slot, studio, slot, onStudio: setSaved } ) )
					)
			);
		}

		return { StudioPage, Studios, Assistent };
	}

	window.anhStudioSeite = { Page: page };
}( window.wp, window.anhRedaktion ) );
