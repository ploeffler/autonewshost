/*
 * The page of one episode in the newsroom workspace: #/sendungen/folgen/34.
 *
 * The page stands in a file of its own, because the area is long. The building blocks, labels and
 * constants come from sendungen.js (window.anhSendungen), the parts for own videos from sendung.js
 * (window.anhSendung); both are loaded before this script.
 */

( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button, SelectControl, TextareaControl, TextControl } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Header, Loading, Running, Skipped, Waits, Working, link, notify, skipReason, useData } = api;
	const { AREA, REST, HAS_VIDEOS, segments, roles, lookWhy, gone, actions, options, post, words, dollars, when, waits, useAction, Action, Careful, Part, More, Page, ByWhom } = window.anhSendungen;
	const { places, placeText, videoText, VideoProblem, VideoFields } = window.anhSendung;

	/* What an episode says about videos that are not where or not in it as planned. */
	function VideoNotes( { notes } ) {
		const texts = notes.map( ( note ) => {
			if ( note.note === 'video_left_out' ) {
				/* translators: 1: title of a video, 2: reason. */
				return sprintf( __( 'The video “%1$s” was left out: %2$s', 'autonewshost' ), note.title, gone[ note.reason ] || note.reason );
			}
			/* translators: 1: title of a video, 2: wanted place, 3: actual place, such as "After the greeting". */
			return note.note === 'video_moved' ? sprintf( __( 'This episode does not have the place chosen for the video “%1$s” (%2$s). It comes here instead: %3$s.', 'autonewshost' ), note.title, placeText( note.wanted ), placeText( note.place ) ) : '';
		} ).filter( Boolean );
		return texts.length > 0 && el( 'div', { className: 'anh-r-note' }, texts.map( ( text, index ) => el( 'p', { key: index }, text ) ) );
	}

	/* A video in the script of an episode. */
	function VideoBlock( { segment, problem, leftOut } ) {
		return el(
			Fragment,
			null,
			el( 'p', null, segment.video.title ),
			/* translators: %s: author or source of a video. */
			el( 'span', { className: 'anh-s-soft' }, sprintf( __( 'Source: %s', 'autonewshost' ), segment.video.source ) + ' · ' + videoText( segment.video ) ),
			problem && el( VideoProblem, { problem } ),
			leftOut && el( 'p', { className: 'anh-r-note' }, gone[ leftOut.left_out ] || leftOut.left_out )
		);
	}

	// Why a show has no commentary section although it is switched on.
	const noSection = {
		commentary_section_single_source: __( 'No commentary section: every story of this episode rests on a single source alone.', 'autonewshost' ),
		commentary_section_author: __( 'No commentary section: the name of the person who writes it is missing.', 'autonewshost' ),
		commentary_section_no_claims: __( 'No commentary section: there was nothing to say about the story in the words of this show type.', 'autonewshost' ),
		commentary_section_no_analysis: __( 'No commentary section: the AI service did not answer.', 'autonewshost' ),
		commentary_section_nothing_to_compare: __( 'No commentary section: the words could not be compared with the sources.', 'autonewshost' ),
		commentary_section_no_text_in_language: __( 'No commentary section: the AI service did not answer in the language of the show.', 'autonewshost' ),
	};

	function SectionNote( { notes } ) {
		const texts = notes.map( ( note ) => noSection[ note.note ] || '' ).filter( Boolean );
		return texts.length > 0 && el( 'div', { className: 'anh-r-note' }, texts.map( ( text, index ) => el( 'p', { key: index }, text ) ) );
	}

	/* One episode. */

	function workText( episode ) {
		const { status, error } = episode.work || { status: '', error: '' };
		if ( episode.status === 'planned' ) {
			if ( error.startsWith( 'limit: ' ) ) {
				return __( 'A limit of the show is reached. The work goes on when the limit allows it.', 'autonewshost' );
			}
			if ( waits( error, episode.needs ) ) {
				return waits( error, episode.needs );
			}
			if ( error.startsWith( 'ai not available: ' ) ) {
				/* translators: %s: name of the AI connection, for administrators with its error. */
				return sprintf( __( 'The AI cannot write the text: %s. The work goes on as soon as it answers, for two days at most.', 'autonewshost' ), error.slice( 18 ) );
			}
			if ( error.endsWith( ' not available' ) ) {
				return __( 'The AI connection is not available or its limit is reached. The work goes on as soon as it answers.', 'autonewshost' );
			}
			return error || __( 'The text is being written. This page updates itself.', 'autonewshost' );
		}
		if ( episode.status !== 'approved' || episode.media ) {
			return '';
		}
		if ( episode.eilmeldung && episode.eilmeldung.text ) {
			return status === 'failed'
				? __( 'This episode is published as text. The video could not be made.', 'autonewshost' )
				: __( 'This episode is published as text. The video takes its place as soon as it is finished.', 'autonewshost' );
		}
		if ( status === 'failed' ) {
			/* translators: %s: error message. */
			return sprintf( __( 'The video could not be made: %s', 'autonewshost' ), error );
		}
		return __( 'The video is being made. This page updates itself.', 'autonewshost' ) + ( error ? ' ' + ( waits( error, episode.needs ) || error ) : '' );
	}

	/* Breaking news: how long everything took since it was triggered. */
	function Took( { times } ) {
		const from = times.triggered || times.approved;
		const list = [
			[ __( 'Triggered', 'autonewshost' ), times.triggered ],
			[ __( 'Approved', 'autonewshost' ), times.approved ],
			[ __( 'First published', 'autonewshost' ), times.published ],
			[ __( 'Video finished', 'autonewshost' ), times.video ],
		];
		/* translators: 1: number of minutes, 2: number of seconds. */
		const after = ( at ) => sprintf( __( 'after %1$d min %2$d s', 'autonewshost' ), Math.floor( ( at - from ) / 60 ), ( at - from ) % 60 );
		return el(
			Part,
			{ title: __( 'Times', 'autonewshost' ), state: times.published ? __( 'First published', 'autonewshost' ) + ' ' + after( times.published ) : __( 'Not published yet', 'autonewshost' ), open: true },
			el( 'ul', { className: 'anh-s-checks' }, list.map( ( [ label, at ] ) => el( 'li', { key: label }, el( 'strong', null, label ), el( 'span', null, at ? when( at ) + ( at > from ? ' · ' + after( at ) : '' ) : '–' ) ) ) )
		);
	}

	/* An entry of the log. Skipped episodes tell why. */
	function logText( { action, details }, needs ) {
		if ( action === 'render_moderation' && details && Array.isArray( details.people ) && details.people.length ) {
			/* translators: %s: names, each with the reason why the video does not show them. */
			return sprintf( __( 'Not in the picture: %s', 'autonewshost' ), details.people.map( ( person ) => person.name + ' (' + ( lookWhy[ person.why ] || person.why ) + ')' ).join( ', ' ) );
		}
		if ( action === 'recast' && details && details.videos !== undefined ) {
			return details.videos ? __( 'Own video left out, because it cannot be used', 'autonewshost' ) : __( 'Own video brought up to date', 'autonewshost' );
		}
		const reason = action === 'skipped' && skipReason( ( details || {} ).reason, needs );
		/* translators: %s: reason why an episode was skipped. */
		return reason ? sprintf( __( 'Skipped: %s', 'autonewshost' ), reason ) : actions[ action ] || action;
	}

	function RuleList( { rules } ) {
		return el(
			'ul',
			{ className: 'anh-s-list' },
			rules.map( ( rule ) =>
				el( 'li', { key: rule.rule, className: rule.ok ? undefined : 'anh-s-bad' }, rule.label + ': ' + ( rule.ok ? __( 'passed', 'autonewshost' ) : __( 'failed', 'autonewshost' ) ) + ( rule.detail ? ' (' + rule.detail + ')' : '' ) )
			)
		);
	}

	function Reel( { reel, may, busy, onMake } ) {
		const making = [ 'queued', 'running' ].includes( reel.status );
		return el(
			Fragment,
			null,
			reel.video && el( 'video', { className: 'anh-s-media anh-s-reel', src: reel.video, controls: true, preload: 'metadata', 'aria-label': __( 'Reel', 'autonewshost' ) } ),
			making && el( 'p', { className: 'anh-s-soft' }, el( Running ), __( 'The reel is being made.', 'autonewshost' ), reel.error ? ' ' + reel.error : '' ),
			/* translators: %s: error message. */
			reel.status === 'failed' && el( 'p', { className: 'anh-s-bad' }, sprintf( __( 'The reel could not be made: %s', 'autonewshost' ), reel.error ) ),
			may && ! reel.video && ! making && el( 'div', { className: 'anh-r-actions' }, el( Action, { name: 'reel' + reel.event_id, busy, onClick: onMake }, __( 'Make reel', 'autonewshost' ) ) )
		);
	}

	/* Changes one block of the spoken text. The text stays in the field if it is refused. */
	function Write( { segment, busy, onSave, onCancel } ) {
		const [ text, setText ] = useState( segment.text );
		return el(
			'div',
			{ className: 'anh-s-write' },
			el( TextareaControl, {
				label: __( 'Spoken text', 'autonewshost' ),
				rows: 8,
				value: text,
				onChange: setText,
				/* translators: %s: sentences. */
				help: segment.fixed.length ? sprintf( __( 'Must stay as it is: %s', 'autonewshost' ), segment.fixed.join( ' … ' ) ) : undefined,
				__nextHasNoMarginBottom: true,
			} ),
			el( 'p', { className: 'anh-s-soft' }, __( 'Saving makes a new version that a person has to approve. Names and numbers are compared with the material again.', 'autonewshost' ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Action, { name: 'edit', busy, variant: 'primary', onClick: () => onSave( text ) }, __( 'Save text', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) )
			)
		);
	}

	/* Telegram message and social posts of an episode. */
	function Distribution( { id, approved, onChange } ) {
		const path = '/folgen/' + id + '/versand';
		const loaded = useData( REST + path );
		const [ busy, run ] = useAction();
		const [ asked, setAsked ] = useState( false );
		const list = loaded.data || [];
		const moving = list.some( ( entry ) => [ 'queued', 'sending' ].includes( entry.state ) || ( asked && ! entry.state ) );
		useEffect( () => {
			if ( ! moving ) {
				return undefined;
			}
			const timer = setInterval( () => ! document.hidden && loaded.reload(), 10000 );
			return () => clearInterval( timer );
		}, [ moving ] );
		const title = __( 'Distribution', 'autonewshost' );
		if ( ! loaded.data ) {
			return el( Part, { title, state: loaded.error ? loaded.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		const act = ( entry, action, text ) =>
			run(
				entry.id + action,
				async () => {
					try {
						await post( path, { id: entry.id, action, digest: entry.digest, confirmed: entry.unclear } );
						setAsked( true );
					} finally {
						loaded.reload();
						onChange();
					}
				},
				text
			);
		const buttons = {
			release: ( entry, props ) => el( Action, { ...props, variant: 'primary', onClick: () => act( entry, 'release', __( 'The post is on its way.', 'autonewshost' ) ) }, __( 'Release', 'autonewshost' ) ),
			reject: ( entry, props ) => el( Action, { ...props, onClick: () => act( entry, 'reject', __( 'Post rejected.', 'autonewshost' ) ) }, __( 'Reject', 'autonewshost' ) ),
			retry: ( entry, props ) => {
				const onClick = () => act( entry, 'retry', __( 'It is being sent again.', 'autonewshost' ) );
				return entry.unclear
					? el( Careful, { ...props, onClick, label: __( 'Send again', 'autonewshost' ), question: __( 'It did not arrive: send again', 'autonewshost' ) } )
					: el( Action, { ...props, onClick }, __( 'Send again', 'autonewshost' ) );
			},
			withdraw: ( entry, props ) =>
				el( Careful, { ...props, onClick: () => act( entry, 'withdraw', __( 'Post deleted.', 'autonewshost' ) ), label: __( 'Delete at the channel', 'autonewshost' ), question: __( 'Delete for good', 'autonewshost' ) } ),
		};
		const waiting = list.filter( ( entry ) => entry.actions.includes( 'release' ) ).length;
		const wrong = list.filter( ( entry ) => [ 'failed', 'unknown' ].includes( entry.state ) ).length;
		const state = [
			/* translators: %d: number of posts. */
			...( waiting ? [ sprintf( _n( '%d post waits for its release', '%d posts wait for their release', waiting, 'autonewshost' ), waiting ) ] : [] ),
			/* translators: %d: number of messages. */
			...( wrong ? [ sprintf( _n( '%d did not go out safely', '%d did not go out safely', wrong, 'autonewshost' ), wrong ) ] : [] ),
		].join( ' · ' ) || list.map( ( entry ) => entry.channel ).join( ', ' ) || __( 'Nothing sent yet', 'autonewshost' );
		// Before the approval there is only something to see if it was sent once.
		return ( approved || list.length > 0 ) && el(
			Part,
			{ title, state, open: waiting + wrong > 0 },
			list.length > 0 && el(
				'ul',
				{ className: 'anh-s-script' },
				list.map( ( entry ) =>
					el(
						'li',
						{ key: entry.id },
						el( 'strong', null, entry.channel ),
						el( 'p', { className: [ 'failed', 'unknown' ].includes( entry.state ) ? 'anh-s-bad' : undefined }, [ entry.state_label, ...( entry.at ? [ when( entry.at ) ] : [] ) ].join( ' · ' ) ),
						entry.error && el( 'p', null, entry.error ),
						entry.url && el( 'p', null, el( 'a', { href: entry.url, target: '_blank', rel: 'noopener noreferrer' }, __( 'Open post', 'autonewshost' ) ) ),
						entry.text && ( entry.actions.includes( 'release' )
							? el( 'p', { className: 'anh-s-post' }, entry.text )
							: el( More, { label: __( 'Text of the post', 'autonewshost' ) }, el( 'p', { className: 'anh-s-post' }, entry.text ) ) ),
						entry.actions.length > 0 && el( 'div', { className: 'anh-r-actions' }, entry.actions.map( ( action ) => el( Fragment, { key: entry.state + action }, buttons[ action ]( entry, { name: entry.id + action, busy } ) ) ) )
					)
				)
			)
		);
	}

	// The clips of an episode are an area of their own; without it there is no link.
	const HAS_CLIPS = window.anhRedaktionSettings.areas.some( ( area ) => area.key === 'clips' );

	/* The cut of one episode: the camera of each section kind, its shortest hold, and the camera a
	person gives one block. Without an own rule the cut stays the one the script gives the blocks
	(Studio\Cut), so nothing changes for an episode nobody touched. */
	function Cut( { id, data, onSaved } ) {
		const cut = data.cut;
		const [ draft, setDraft ] = useState( () => ( { rules: cut.own.rules || {}, cameras: cut.own.cameras || {} } ) );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const cameras = Object.keys( cut.cameras );
		const choices = [
			{ value: '', label: __( 'As the script says', 'autonewshost' ) },
			...cameras.map( ( camera ) => ( { value: camera, label: cut.cameras[ camera ] } ) ),
		];
		const rule = ( kind ) => draft.rules[ kind ] || {};
		const change = ( kind, value ) => setDraft( ( before ) => ( { ...before, rules: { ...before.rules, [ kind ]: { ...before.rules[ kind ], ...value } } } ) );
		const give = ( block, camera ) => setDraft( ( before ) => {
			const next = { ...before.cameras };
			if ( camera ) {
				next[ block ] = camera;
			} else {
				delete next[ block ];
			}
			return { ...before, cameras: next };
		} );
		const save = async ( send ) => {
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				await post( '/folgen/' + id + '/schnitt', { hash: data.hash, ...send } );
				notify( __( 'The cut is saved.', 'autonewshost' ) );
				onSaved();
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		};
		const name = ( block ) => {
			const segment = data.script.segments[ block.block ] || {};
			const what = roles[ block.role ] || segments[ segment.type ] || segment.type;
			/* translators: 1: number of the block, 2: what the block is. */
			return sprintf( __( 'Block %1$d: %2$s', 'autonewshost' ), block.block + 1, what );
		};
		const used = cut.list.filter( ( entry ) => cut.blocks.some( ( block ) => block.role === entry.kind ) );

		return el(
			'div',
			{ className: 'anh-s-body' },
			error && el( Failure, { error } ),
			el( 'p', { className: 'anh-s-soft' }, __( 'Every block shows a camera of the studio. Without an own rule the cut stays as the script says: each block shows its scene, and an establishing shot stands over its beginning. The renderer cuts from one picture to the next; it makes no other transition.', 'autonewshost' ) ),
			cameras.length === 0 && el( 'p', { className: 'anh-r-note', role: 'status' }, __( 'This studio has no camera yet. Make the pictures of its scenes first; until then the cut stays as the script says.', 'autonewshost' ) ),
			used.length > 0 && el( 'h3', null, __( 'Rules for section kinds', 'autonewshost' ) ),
			used.length > 0 && el(
				'ul',
				{ className: 'anh-s-checks' },
				used.map( ( entry ) => el(
					'li',
					{ key: entry.kind },
					el( 'strong', null, entry.label ),
					el( SelectControl, {
						label: __( 'Camera', 'autonewshost' ),
						value: rule( entry.kind ).shot || entry.shot,
						options: choices,
						onChange: ( value ) => change( entry.kind, { shot: value } ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( TextControl, {
						type: 'number',
						label: __( 'Shortest hold in seconds', 'autonewshost' ),
						min: entry.min,
						max: cut.limits.longest,
						step: 'any',
						value: rule( entry.kind ).min === undefined ? String( entry.min ) : String( rule( entry.kind ).min ),
						onChange: ( value ) => change( entry.kind, { min: value } ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( 'span', { className: 'anh-s-soft' }, sprintf(
						/* translators: 1: camera, 2: seconds. */
						__( 'The standard is %1$s with at least %2$s seconds. A rule may only make the hold longer.', 'autonewshost' ),
						entry.shot_label,
						String( entry.min )
					) )
				) )
			),
			el( 'h3', null, __( 'Camera of each block', 'autonewshost' ) ),
			el(
				'ol',
				{ className: 'anh-s-list' },
				cut.blocks.map( ( block ) => el(
					'li',
					{ key: block.block },
					name( block ),
					( cut.labels[ block.automatic ] || block.automatic ) + ( block.insert ? ' · + ' + ( cut.labels[ block.insert ] || block.insert ) : '' ),
					el( SelectControl, {
						label: __( 'Camera', 'autonewshost' ),
						hideLabelFromVision: true,
						value: draft.cameras[ block.block ] || '',
						options: choices,
						onChange: ( value ) => give( block.block, value ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				) )
			),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => save( { rules: draft.rules, cameras: draft.cameras } ) }, __( 'Save the cut', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', isBusy: busy, onClick: () => save( { rules: {}, cameras: {} } ) }, __( 'Back to the standard cut', 'autonewshost' ) )
			),
			el( 'p', { className: 'anh-s-soft' }, __( 'The cut counts for the next video of this episode. A video that is already there is not made again.', 'autonewshost' ) )
		);
	}

	/* The own start pictures of one episode: the outfit of this episode, the pictures its script needs,
	what they cost, and why the episode keeps the fixed pictures when something went wrong (#561). */
	function OwnPictures( { id, data, onSaved } ) {
		const own = data.startbilder;
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( null );
		const act = async ( path, body, message ) => {
			if ( busy ) {
				return;
			}
			setBusy( true );
			setError( null );
			try {
				await wp.apiFetch( { path: '/autonewshost/v1/startbilder/folgen/' + id + path, method: 'POST', data: body } );
				notify( message );
				onSaved();
			} catch ( failure ) {
				setError( failure );
			}
			setBusy( false );
		};
		const decide = ( picture, take ) => act(
			'/bilder/' + picture.key,
			{ action: take ? 'take' : 'drop', image: picture.image.id },
			take ? __( 'Picture taken.', 'autonewshost' ) : __( 'Picture refused; the episode keeps the fixed start pictures.', 'autonewshost' )
		);
		const again = () => act( '/nochmal', {}, __( 'The episode tries again.', 'autonewshost' ) );
		const states = {
			new: __( 'being made', 'autonewshost' ),
			review: __( 'ready to be looked at', 'autonewshost' ),
			refused: __( 'not taken', 'autonewshost' ),
			taken: __( 'taken', 'autonewshost' ),
			failed: __( 'failed', 'autonewshost' ),
		};

		return el(
			'div',
			{ className: 'anh-s-body' },
			error && el( Failure, { error } ),
			own.mode !== 'episode' && el( 'p', { className: 'anh-s-soft' }, __( 'This show keeps its start pictures for every episode. Turn “new pictures for every episode” on at the start pictures of the show.', 'autonewshost' ) ),
			own.mode === 'episode' && el(
				Fragment,
				null,
				el( 'p', { className: 'anh-s-soft' }, __( 'Before the video one outfit is taken out of the wardrobe, and only the scenes this script needs are made from it. Look at every picture: what you do not take sends the whole episode to the fixed start pictures, and nothing is ordered again by itself.', 'autonewshost' ) ),
				own.outfit.image && el( 'p', null, sprintf( /* translators: %s: name of the outfit. */ __( 'Outfit of this episode: %s', 'autonewshost' ), own.outfit.name || __( 'from the wardrobe', 'autonewshost' ) ) ),
				own.outfit.image && el( 'img', { className: 'anh-s-own-image', src: own.outfit.image.preview, alt: '', width: 160 } ),
				el( 'p', { className: 'anh-s-soft' }, sprintf(
					/* translators: 1: amount spent, 2: limit per episode. */
					__( 'These pictures cost %1$s US dollars so far; one episode may cost at most %2$s US dollars. The price is checked against every limit before anything is ordered.', 'autonewshost' ),
					dollars( own.usd ),
					dollars( own.per_episode )
				) ),
				own.fallback && el( 'p', { className: 'anh-r-note', role: 'status' }, sprintf( /* translators: %s: reason. */ __( 'This episode keeps the fixed start pictures: %s', 'autonewshost' ), own.fallback ) ),
				own.fallback && el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: again }, __( 'Try again', 'autonewshost' ) ),
				own.pictures.length === 0 && el( 'p', { className: 'anh-s-soft' }, __( 'No own picture of this episode yet. It is made before the next video.', 'autonewshost' ) ),
				own.pictures.length > 0 && el( 'h3', null, __( 'Pictures of this episode', 'autonewshost' ) ),
				own.pictures.length > 0 && el(
					'ul',
					{ className: 'anh-s-checks' },
					own.pictures.map( ( picture ) => el(
						'li',
						{ key: picture.key },
						el( 'strong', null, picture.label ),
						el( 'span', { className: 'anh-s-soft' }, states[ picture.state ] || picture.state ),
						picture.image && el( 'img', { className: 'anh-s-own-image', src: picture.image.preview, alt: '', width: 200 } ),
						picture.error && el( 'span', { className: 'anh-s-soft' }, picture.error ),
						picture.state === 'review' && el(
							'span',
							{ className: 'anh-r-actions' },
							el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( picture, true ) }, __( 'Take', 'autonewshost' ) ),
							el( Button, { variant: 'tertiary', isBusy: busy, 'aria-disabled': busy, onClick: () => decide( picture, false ) }, __( 'Do not take', 'autonewshost' ) )
						)
					) )
				)
			)
		);
	}

	function Episode( { id } ) {
		const episode = useData( REST + '/folgen/' + id );
		const reels = useData( REST + '/folgen/' + id + '/reels' );
		const [ busy, run ] = useAction();
		// The block being changed: { index, hash } with the version it was opened in.
		const [ writing, setWriting ] = useState( null );
		// The own video being put in or changed: { at, hash }.
		const [ placing, setPlacing ] = useState( null );
		const data = episode.data;
		const reelList = reels.data || [];
		const working = Boolean( data ) && ( data.status === 'planned' || ( data.status === 'approved' && ! data.media && ( data.work || {} ).status !== 'failed' ) );
		const reelling = reelList.some( ( reel ) => [ 'queued', 'running' ].includes( reel.status ) );

		useEffect( () => {
			if ( ! working && ! reelling ) {
				return undefined;
			}
			const timer = setInterval( () => {
				if ( ! document.hidden ) {
					episode.reload();
					reels.reload();
				}
			}, 10000 );
			return () => clearInterval( timer );
		}, [ working, reelling ] );

		if ( ! data ) {
			return episode.error ? el( Failure, { error: episode.error, retry: episode.reload } ) : el( Loading );
		}

		const refresh = () => {
			episode.reload();
			reels.reload();
		};
		// If somebody else was faster, the page shows the new state.
		const decide = ( name, path, text, method ) =>
			run(
				name,
				async () => {
					try {
						await post( '/folgen/' + id + path, { hash: data.hash }, method );
					} finally {
						refresh();
					}
				},
				text
			);
		const makeReel = ( event ) => run( 'reel' + event, async () => {
			await post( '/folgen/' + id + '/reels', { event_id: event } );
			reels.reload();
		}, __( 'The reel has been requested.', 'autonewshost' ) );

		const saveText = ( text ) => run( 'edit', async () => {
			await post( '/folgen/' + id + '/sprechtext', { hash: writing.hash, segment: writing.index, text } );
			setWriting( null );
			refresh();
		}, __( 'Text saved. It waits for approval.', 'autonewshost' ) );

		// Own videos: `at` is the block that is changed, null for a new one.
		const [ ...order ] = data.script ? data.script.segments.keys() : [];
		const arrange = async ( next ) => {
			await post( '/folgen/' + id + '/videos', { hash: placing ? placing.hash : data.hash, order: next } );
			setPlacing( null );
			refresh();
		};
		const placeForm = () => {
			const rest = order.filter( ( index ) => index !== placing.at );
			const name = ( index ) => {
				const segment = data.script.segments[ index ];
				const words = segment.video ? segment.video.title : segment.text;
				return ( segments[ segment.type ] || segment.type ) + ': ' + ( words.length > 50 ? words.slice( 0, 50 ) + ' …' : words );
			};
			return el( VideoFields, {
				key: placing.at,
				newsroom: data.newsroom_id,
				limits: data.videos,
				start: placing.at === null ? undefined : data.script.segments[ placing.at ].video,
				where: {
					name: 'position',
					value: placing.at === null ? 1 : placing.at,
					/* translators: %s: a part of the episode, such as "Greeting: Good evening …". */
					options: [ { value: 0, label: places.start }, ...rest.map( ( index, at ) => ( { value: at + 1, label: sprintf( __( 'After “%s”', 'autonewshost' ), name( index ) ) } ) ) ],
				},
				submit: placing.at === null ? __( 'Add video', 'autonewshost' ) : __( 'Save', 'autonewshost' ),
				onSave: ( video, position ) => arrange( [ ...rest.slice( 0, position ), { ...video, ...( placing.at === null ? {} : { segment: placing.at } ) }, ...rest.slice( position ) ] ),
				onCancel: () => setPlacing( null ),
			} );
		};

		const failed = data.rules.filter( ( rule ) => ! rule.ok );
		const passed = data.rules.filter( ( rule ) => rule.ok );
		const text = workText( data );
		const work = data.work || {};
		const waiting = ( work.start || work.videos || work.avatar ) && { ...work, episode_id: data.id, show_id: data.show_id, type: data.status === 'planned' ? 'episode' : 'render' };
		const facts = [
			data.status_label,
			...( data.breaking ? [ __( 'Breaking news', 'autonewshost' ) ] : [] ),
			...( data.auto_approved ? [ __( 'approved automatically', 'autonewshost' ) ] : [] ),
			/* translators: %d: seconds. */
			...( data.seconds ? [ sprintf( __( 'about %d seconds', 'autonewshost' ), data.seconds ) ] : [] ),
		].join( ' · ' );
		const shown = {};
		const several = data.script && new Set( data.script.segments.filter( ( segment ) => ! segment.video ).map( ( segment ) => segment.speaker ) ).size > 1;

		return el(
			Page,
			null,
			el(
				Header,
				{ title: when( data.planned_at || data.created_at ), intro: facts, back: { href: link( AREA, data.show_id ), label: data.show } },
				data.url && el( Button, { variant: 'secondary', href: data.url }, __( 'View on the website', 'autonewshost' ) ),
				HAS_CLIPS && el( Button, { variant: 'secondary', href: link( 'clips', id ) }, __( 'Clips', 'autonewshost' ) ),
				data.can.approve && el( Action, { name: 'approve', busy, variant: 'primary', onClick: () => decide( 'approve', '/freigeben', __( 'Episode approved.', 'autonewshost' ) ) }, __( 'Approve', 'autonewshost' ) ),
				data.can.withdraw && el( Action, { name: 'withdraw', busy, onClick: () => decide( 'withdraw', '/zuruecknehmen', __( 'Approval withdrawn.', 'autonewshost' ) ) }, __( 'Withdraw approval', 'autonewshost' ) ),
				data.can.reject && ! data.can.withdraw && el( Action, { name: 'reject', busy, onClick: () => decide( 'reject', '/ablehnen', __( 'Episode rejected.', 'autonewshost' ) ) }, __( 'Reject', 'autonewshost' ) ),
				data.can.delete && el( Careful, { name: 'delete', busy, label: __( 'Delete', 'autonewshost' ), question: __( 'Delete for good', 'autonewshost' ), onClick: () => decide( 'delete', '', __( 'Episode deleted.', 'autonewshost' ), 'DELETE' ) } )
			),
			el( ByWhom, { writing: data.writing, production: data.production } ),
			waiting && el( 'div', { className: 'anh-r-note', role: 'status' }, el( Waits, { job: waiting, reload: episode.reload } ) ),
			text && ! waiting && el( Working, { running: working && ! ( data.status === 'planned' && work.error ), error: work.status === 'failed' }, text ),
			data.can.retry && el( 'p', null, el( Action, { name: 'retry', busy, onClick: () => decide( 'retry', '/video-neu', __( 'The video is being made again.', 'autonewshost' ) ) }, __( 'Try the video again', 'autonewshost' ) ) ),
			data.why && el( Part, { title: __( 'Reason', 'autonewshost' ), state: '', open: true }, el( Skipped, { episode: data } ) ),
			/* translators: %s: reason. */
			data.voice_note && el( 'p', { className: 'anh-r-note' }, sprintf( __( 'The voice service did not speak, Piper does: %s', 'autonewshost' ), data.voice_note ) ),
			data.media &&
				el( data.media.mime.startsWith( 'audio/' ) ? 'audio' : 'video', { className: 'anh-s-media', src: data.media.url, controls: true, preload: 'metadata', 'aria-label': __( 'Episode', 'autonewshost' ) } ),
			data.eilmeldung && el( Took, { times: data.eilmeldung.times } ),
			data.cut && data.cut.can &&
				el(
					Part,
					{
						title: __( 'Cut', 'autonewshost' ),
						state: data.cut.own && ( Object.keys( data.cut.own.rules || {} ).length || Object.keys( data.cut.own.cameras || {} ).length ) ? __( 'with own rules', 'autonewshost' ) : __( 'as the script says', 'autonewshost' ),
					},
					el( Cut, { key: data.hash, id, data, onSaved: refresh } )
				),
			data.startbilder &&
				el(
					Part,
					{
						title: __( 'Start pictures of this episode', 'autonewshost' ),
						state: data.startbilder.fallback ? __( 'fixed pictures', 'autonewshost' ) : ( data.startbilder.ready ? __( 'own pictures', 'autonewshost' ) : '' ),
					},
					el( OwnPictures, { key: data.hash, id, data, onSaved: refresh } )
				),
			data.rules.length > 0 &&
				el(
					Part,
					{
						title: __( 'Check rules', 'autonewshost' ),
						/* translators: %d: number of rules. */
						state: failed.length ? sprintf( _n( '%d rule is not met', '%d rules are not met', failed.length, 'autonewshost' ), failed.length ) : __( 'All met', 'autonewshost' ),
						open: failed.length > 0,
					},
					failed.length > 0 && el( RuleList, { rules: failed } ),
					passed.length > 0 && el( More, { label: __( 'Rules that are met', 'autonewshost' ) }, el( RuleList, { rules: passed } ) )
				),
			data.script &&
				el(
					Part,
					{ title: __( 'Spoken text', 'autonewshost' ), state: '', open: true },
					reels.error && el( Failure, { error: reels.error, retry: reels.reload } ),
					el( VideoNotes, { notes: data.script.notes } ),
					el( SectionNote, { notes: data.script.notes } ),
					el(
						'ol',
						{ className: 'anh-s-script' },
						data.script.segments.map( ( segment, index ) => {
							// One reel for each story, below its first text; the section has none.
							const reel = segment.event_id && ! segment.section && ! shown[ segment.event_id ] ? reelList.find( ( entry ) => entry.event_id === segment.event_id ) : null;
							shown[ segment.event_id ] = true;
							return el(
								'li',
								{ key: index },
								el( 'strong', null, ( segment.section ? __( 'Commentary section', 'autonewshost' ) + ' · ' : '' ) + ( segments[ segment.type ] || segment.type ) + ( roles[ segment.role ] ? ' · ' + roles[ segment.role ] : '' ) + ( reel && reel.title ? ': ' + reel.title : '' ) ),
								/* translators: %s: name of the presenter. */
								several && ! segment.video && el( 'span', { className: 'anh-s-soft' }, sprintf( __( 'Speaks: %s', 'autonewshost' ), segment.speaker_name || '–' ) ),
								segment.video && el( VideoBlock, { segment, problem: data.videos.problems.find( ( entry ) => entry.segment === index ), leftOut: data.videos.left_out.find( ( entry ) => entry.segment === index ) } ),
								segment.video && placing && placing.at === index && placeForm(),
								segment.video && segment.origin === 'person' && el( 'span', { className: 'anh-s-soft' }, __( 'Put in by hand', 'autonewshost' ) ),
								segment.video && data.can.edit && ! writing && ! placing && el(
									'div',
									{ className: 'anh-r-actions' },
									el( Button, { variant: 'secondary', onClick: () => setPlacing( { at: index, hash: data.hash } ) }, __( 'Change or move video', 'autonewshost' ) ),
									el( Action, { name: 'video' + index, busy, variant: 'tertiary', destructive: true, onClick: () => run( 'video' + index, () => arrange( order.filter( ( at ) => at !== index ) ), __( 'Video removed. The episode waits for approval.', 'autonewshost' ) ) }, __( 'Remove video', 'autonewshost' ) )
								),
								! segment.video && ( data.can.edit && writing && writing.index === index
									? el( Write, { segment, busy, onSave: saveText, onCancel: () => setWriting( null ) } )
									: el( 'p', null, segment.text ) ),
								segment.role === 'comment' && segment.origin !== 'person' && data.can.edit && el( 'p', { className: 'anh-r-note' }, __( 'Write the commentary after the name. The episode cannot be approved without it.', 'autonewshost' ) ),
								segment.role === 'counter' && data.counter && data.counter.events.includes( segment.event_id ) && ! writing && ! placing && el(
									'div',
									{ className: 'anh-r-actions' },
									el( Careful, {
										name: 'counter' + segment.event_id,
										busy,
										/* translators: %s: price in US dollars. */
										label: sprintf( __( 'Search the web for counter positions (about %s)', 'autonewshost' ), data.counter.estimate ),
										question: __( 'Search now, which costs money', 'autonewshost' ),
										onClick: () => run( 'counter' + segment.event_id, async () => {
											try {
												await post( '/folgen/' + id + '/gegenpositionen', { hash: data.hash, event_id: segment.event_id } );
											} finally {
												refresh();
											}
										}, __( 'The search has been made. A new text waits for approval.', 'autonewshost' ) ),
									} )
								),
								segment.claims.length > 0 && ! ( writing && writing.index === index ) && el(
									More,
									{ label: __( 'Claims this rests on', 'autonewshost' ) },
									el( 'ul', { className: 'anh-s-list' }, segment.claims.map( ( claim, place ) => el( 'li', { key: place }, claim ) ) )
								),
								segment.origin === 'person' && ! segment.video && ! ( writing && writing.index === index ) && el( 'span', { className: 'anh-s-soft' }, __( 'Changed by hand', 'autonewshost' ) ),
								data.can.edit && ! writing && ! placing && ! segment.video &&
									el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setWriting( { index, hash: data.hash } ) }, __( 'Change text', 'autonewshost' ) ) ),
								reel && el( Reel, { reel, may: data.can.reel, busy, onMake: () => makeReel( reel.event_id ) } )
							);
						} )
					),
					placing && placing.at === null && placeForm(),
					HAS_VIDEOS && data.can.edit && ! writing && ! placing && data.script.segments.filter( ( segment ) => segment.video ).length < data.videos.most && el(
						Fragment,
						null,
						el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setPlacing( { at: null, hash: data.hash } ) }, __( 'Add own video', 'autonewshost' ) ) ),
						el( 'p', { className: 'anh-s-soft' }, __( 'Every change of a video makes a new version that a person has to approve.', 'autonewshost' ) )
					)
				),
			data.can.send && [ 'approved', 'draft', 'rejected', 'discarded' ].includes( data.status ) && el( Distribution, { key: data.status + data.approved_at, id, approved: data.status === 'approved', onChange: episode.reload } ),
			data.log &&
				el(
					Part,
					{ title: __( 'Log', 'autonewshost' ), state: sprintf( /* translators: %d: number of entries. */ _n( '%d entry', '%d entries', data.log.length, 'autonewshost' ), data.log.length ) },
					data.log.length > 0 &&
						el(
							'ul',
							{ className: 'anh-s-list' },
							data.log.map( ( entry, index ) => el( 'li', { key: index }, [ when( entry.at ), logText( entry, data.needs ), entry.actor_type === 'virtual' ? __( 'virtual', 'autonewshost' ) : __( 'person', 'autonewshost' ) ].join( ' · ' ) ) )
						)
				)
		);
	}

	/* The page of one episode, routed by sendungen.js. */
	window.anhFolge = { Episode };

}( window.wp, window.anhRedaktion ) );
