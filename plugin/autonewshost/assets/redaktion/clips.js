/*
 * Area "Clips of an episode" of the newsroom workspace.
 *
 *   #/clips/12          clips of episode 12: state, length, price, check, and making one again
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Header, Loading, Running, link, notify, useData } = api;

	const REST = '/autonewshost/v1/clips/';
	const POLL = 15000;

	const CSS = `
.anh-c { display: flex; flex-direction: column; gap: 24px; }
.anh-c-list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; border-top: 1px solid var(--line); }
.anh-c-list > li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(200px, 260px); gap: 8px 32px; margin: 0; padding: 20px 0; border-bottom: 1px solid var(--line); }
.anh-c-list h2 { margin: 0; font-size: 18px; }
.anh-c-list p { margin: 6px 0 0; overflow-wrap: anywhere; }
.anh-c-soft { color: var(--ink-soft); }
.anh-c-state { font-weight: 700; }
.anh-c-state.is-error, .anh-c-error { color: #8c1d13; }
.anh-c-check { margin: 10px 0 0; }
.anh-c-check summary { display: flex; align-items: center; min-height: 44px; color: var(--link); cursor: pointer; }
.anh-c-check summary::before { content: '+'; width: 1.2em; font-weight: 700; }
.anh-c-check[open] summary::before { content: '\\2212'; }
.anh-c-check dl { display: grid; grid-template-columns: minmax(0, 1fr) auto; margin: 0; font-variant-numeric: tabular-nums; }
.anh-c-check dt, .anh-c-check dd { margin: 0; padding: 6px 0; border-top: 1px solid var(--line); }
.anh-c-check dd { padding-left: 16px; text-align: right; }
.anh-c-check small { display: block; color: var(--ink-soft); font-size: 13px; }
.anh-c-check .is-failed { color: #8c1d13; font-weight: 700; }
.anh-c-check .is-conspicuous { color: #7a4b00; font-weight: 700; }
.anh-c-check .is-unchecked { color: var(--ink-soft); }
.anh-c-frames { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 8px; margin: 12px 0 0; padding: 0; list-style: none; }
.anh-c-frames li { margin: 0; }
.anh-c-frames img { display: block; width: 100%; height: auto; }
.anh-c-side { font-variant-numeric: tabular-nums; }
.anh-c-side > p:first-child { margin-top: 0; }
.anh-c-again { grid-column: 1 / -1; }
.anh-c .anh-r-actions .components-button { height: auto; min-height: 44px; max-width: 100%; white-space: normal; text-align: left; }
@media (max-width: 782px) {
	.anh-c-list > li { grid-template-columns: minmax(0, 1fr); }
}
`;

	const types = {
		intro: __( 'Opening', 'autonewshost' ),
		alert: __( 'Breaking news', 'autonewshost' ),
		headlines: __( 'Headlines', 'autonewshost' ),
		story: __( 'Story', 'autonewshost' ),
		recap: __( 'Recap', 'autonewshost' ),
		outro: __( 'Closing', 'autonewshost' ),
	};

	const states = {
		open: __( 'Not started yet', 'autonewshost' ),
		speaking: __( 'Voice is being made', 'autonewshost' ),
		spoken: __( 'Voice ready, video not ordered yet', 'autonewshost' ),
		filming: __( 'Video is being made', 'autonewshost' ),
		done: __( 'Finished', 'autonewshost' ),
		failed: __( 'Failed', 'autonewshost' ),
		asked: __( 'Will be ordered again in a moment', 'autonewshost' ),
		rejected: __( 'Has not passed the check', 'autonewshost' ),
		replaced: __( 'Replaced by the still picture', 'autonewshost' ),
	};

	const features = {
		black: __( 'Black picture', 'autonewshost' ),
		frozen: __( 'Frozen picture', 'autonewshost' ),
		flicker: __( 'Flicker', 'autonewshost' ),
		missing: __( 'Length', 'autonewshost' ),
		sound: __( 'Sound', 'autonewshost' ),
		offset: __( 'Lips in time', 'autonewshost' ),
		lips: __( 'Lips and loudness', 'autonewshost' ),
		face: __( 'Face as in the start picture', 'autonewshost' ),
	};

	const results = {
		passed: __( 'passed', 'autonewshost' ),
		conspicuous: __( 'conspicuous', 'autonewshost' ),
		failed: __( 'failed', 'autonewshost' ),
		unchecked: __( 'not checked', 'autonewshost' ),
	};

	const phases = {
		none: __( 'This episode has no clips. They only exist for episodes made with an avatar service that takes a finished voice.', 'autonewshost' ),
		waiting: __( 'Clips have failed or not passed the check, and too many of them to show the still picture instead, or their sound or picture is missing. They count as paid, so they are only ordered again if you say so. Without an answer another way to make the video takes over after about three hours, if there is one.', 'autonewshost' ),
		finished: __( 'The episode is finished and its clips have been deleted. New clips are made after a new approval.', 'autonewshost' ),
		remaking: __( 'The episode is finished, and a clip is being made again. Until it has arrived and passed the check, the video stays as it is.', 'autonewshost' ),
		stopped: __( 'The avatar service is not making this episode.', 'autonewshost' ),
	};

	const number = ( value, digits ) => value.toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: digits, maximumFractionDigits: digits } );
	/* translators: %s: amount of money. */
	const dollars = ( amount ) => sprintf( __( '%s US dollars', 'autonewshost' ), number( amount, 2 ) );
	const day = ( time ) => new Date( time * 1000 ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'long', timeStyle: 'short' } );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );

	/* What was measured, in words. */
	function measured( { feature, value } ) {
		if ( value === null ) {
			return '';
		}
		if ( feature === 'sound' && value < 0 ) {
			return __( 'no sound track', 'autonewshost' );
		}
		if ( [ 'sound', 'lips', 'face' ].includes( feature ) ) {
			/* translators: %s: percentage. */
			return sprintf( __( '%s %% match', 'autonewshost' ), number( value * 100, 0 ) );
		}
		if ( feature === 'flicker' ) {
			/* translators: %s: number of jumps in brightness. */
			return sprintf( __( '%s jumps in one second', 'autonewshost' ), number( value, 0 ) );
		}
		if ( feature === 'missing' ) {
			/* translators: %s: number of seconds. */
			return sprintf( __( '%s seconds missing', 'autonewshost' ), number( value, 1 ) );
		}
		if ( feature === 'offset' && value !== 0 ) {
			/* translators: %s: number of seconds. */
			return sprintf( value > 0 ? __( '%s seconds too late', 'autonewshost' ) : __( '%s seconds too early', 'autonewshost' ), number( Math.abs( value ), 2 ) );
		}
		/* translators: %s: number of seconds. */
		return sprintf( __( '%s seconds', 'autonewshost' ), number( value, 1 ) );
	}

	/* Limit of a feature, in words. */
	function limit( { feature, limit: value } ) {
		return [ 'sound', 'lips', 'face' ].includes( feature )
			/* translators: %s: percentage. */
			? sprintf( __( 'at least %s %%', 'autonewshost' ), number( value * 100, 0 ) )
			/* translators: %s: highest value. */
			: sprintf( __( 'at most %s', 'autonewshost' ), number( value, feature === 'flicker' ? 0 : 1 ) );
	}

	/* Result of the check, with pictures of the clip as soon as it is opened. */
	function Check( { clip, path } ) {
		const [ frames, setFrames ] = useState( null );
		const bad = clip.check.filter( ( entry ) => entry.result === 'failed' );
		const odd = clip.check.filter( ( entry ) => entry.result === 'conspicuous' );
		const none = clip.check.every( ( entry ) => entry.result === 'unchecked' );
		const names = ( list ) => list.map( ( entry ) => features[ entry.feature ] || entry.feature ).join( ', ' );
		let title = none ? __( 'Check: not checked', 'autonewshost' ) : __( 'Check: passed', 'autonewshost' );
		if ( bad.length ) {
			/* translators: %s: list of features. */
			title = sprintf( __( 'Check: failed (%s)', 'autonewshost' ), names( bad ) );
		} else if ( odd.length ) {
			/* translators: %s: list of features. */
			title = sprintf( __( 'Check: conspicuous (%s)', 'autonewshost' ), names( odd ) );
		}
		async function open( event ) {
			if ( ! event.currentTarget.open || frames || ! clip.frames ) {
				return;
			}
			try {
				setFrames( ( await wp.apiFetch( { path: path + '/' + clip.id + '/frames' } ) ).frames );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
		}
		return el(
			'details',
			{ className: 'anh-c-check', onToggle: open },
			el( 'summary', null, title ),
			el(
				'dl',
				null,
				clip.check.map( ( entry ) => el(
					Fragment,
					{ key: entry.feature },
					el( 'dt', null, features[ entry.feature ] || entry.feature, el( 'small', null, limit( entry ) ) ),
					el( 'dd', null, el( 'span', { className: 'is-' + entry.result }, results[ entry.result ] || entry.result ), el( 'small', null, measured( entry ) ) )
				) )
			),
			frames && frames.length > 0 && el(
				'ul',
				{ className: 'anh-c-frames' },
				/* translators: 1: number of a picture, 2: number of a clip. */
				frames.map( ( src, index ) => el( 'li', { key: index }, el( 'img', { src, alt: sprintf( __( 'Picture %1$d from clip %2$d', 'autonewshost' ), index + 1, clip.id ) } ) ) )
			)
		);
	}

	/* A button with the price, then the order itself. */
	function Again( { clip, onOrder, published } ) {
		const [ sure, setSure ] = useState( false );
		const [ busy, setBusy ] = useState( false );
		async function order() {
			setBusy( true );
			await onOrder( clip );
			setBusy( false );
			setSure( false );
		}
		return el(
			'div',
			{ className: 'anh-r-actions anh-c-again' },
			published && el( 'p', { className: 'anh-c-soft' }, __( 'If the new clip passes the check, the video on the website is exchanged. Posts already sent to other channels keep the old video; nothing is sent again.', 'autonewshost' ) ),
			sure
				? el(
					Fragment,
					null,
					/* translators: %s: price. */
					el( Button, { variant: 'primary', isBusy: busy, 'aria-disabled': busy, onClick: () => busy || order() }, sprintf( __( 'Really order for %s', 'autonewshost' ), dollars( clip.price ) ) ),
					el( Button, { variant: 'tertiary', onClick: () => setSure( false ) }, __( 'Cancel', 'autonewshost' ) )
				)
				/* translators: %s: price. */
				: el( Button, { variant: 'secondary', onClick: () => setSure( true ) }, sprintf( __( 'Make again for %s', 'autonewshost' ), dollars( clip.price ) ) )
		);
	}

	function Item( { clip, can, onOrder, path, published } ) {
		const seconds = number( clip.seconds, clip.exact ? 1 : 0 );
		return el(
			'li',
			null,
			el(
				'div',
				null,
				/* translators: 1: number of a clip, 2: number of a section, 3: kind of section, such as "Story". */
				el( 'h2', null, sprintf( types[ clip.type ] ? __( 'Clip %1$d, section %2$d: %3$s', 'autonewshost' ) : __( 'Clip %1$d, section %2$d', 'autonewshost' ), clip.id, clip.block, types[ clip.type ] ) ),
				el( 'p', { className: 'anh-c-soft' }, clip.text ),
				clip.error && el( 'p', { className: 'anh-c-error' }, clip.error ),
				clip.still && el( 'p', null, __( 'The still picture of the person is shown here, with the same sound.', 'autonewshost' ) ),
				clip.check && el( Check, { clip, path } )
			),
			el(
				'div',
				{ className: 'anh-c-side' },
				el(
					'p',
					{ className: 'anh-c-state' + ( [ 'failed', 'rejected' ].includes( clip.state ) ? ' is-error' : '' ) },
					[ 'speaking', 'filming' ].includes( clip.state ) && el( Running ),
					states[ clip.state ] || clip.state
				),
				clip.person && el( 'p', null, clip.person ),
				/* translators: %s: number of seconds. */
				el( 'p', null, sprintf( clip.exact ? __( '%s seconds', 'autonewshost' ) : __( 'about %s seconds', 'autonewshost' ), seconds ) ),
				/* translators: %s: price. */
				can.costs && el( 'p', null, clip.paid > 0 ? sprintf( __( '%s paid', 'autonewshost' ), dollars( clip.paid ) ) : __( 'Nothing paid yet', 'autonewshost' ) )
			),
			can.again && typeof clip.price === 'number' && el( Again, { clip, onOrder, published } )
		);
	}

	function Episode( { id } ) {
		const path = REST + encodeURIComponent( id );
		const loaded = useData( path );
		const [ data, setData ] = useState( null );
		// The page stays while it loads again.
		useEffect( () => {
			if ( loaded.data ) {
				setData( loaded.data );
			}
		}, [ loaded.data ] );
		const active = Boolean( data ) && [ 'working', 'waiting', 'remaking' ].includes( data.state );
		useEffect( () => {
			if ( ! active || loaded.loading ) {
				return undefined;
			}
			const timer = setTimeout( loaded.reload, POLL );
			return () => clearTimeout( timer );
		}, [ active, loaded.loading ] );

		async function order( clip ) {
			try {
				setData( await wp.apiFetch( { path: path + '/' + clip.id, method: 'POST', data: { round: clip.round, price: clip.price } } ) );
				notify( __( 'The clip will be ordered again.', 'autonewshost' ) );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				loaded.reload();
			}
		}

		if ( loaded.error && ! data ) {
			return el( Failure, { error: loaded.error, retry: loaded.reload } );
		}
		if ( ! data ) {
			return el( Loading );
		}
		const done = data.clips.filter( ( clip ) => [ 'done', 'replaced' ].includes( clip.state ) ).length;
		const facts = [
			/* translators: 1: number of finished clips, 2: number of clips. */
			sprintf( _n( '%1$d of %2$d clip finished', '%1$d of %2$d clips finished', data.clips.length, 'autonewshost' ), done, data.clips.length ),
			/* translators: %s: price. */
			data.can.costs && sprintf( __( '%s paid so far', 'autonewshost' ), dollars( data.paid ) ),
		].filter( Boolean );
		const published = [ 'finished', 'remaking' ].includes( data.state );
		const phase = data.state === 'finished' && data.until
			/* translators: %s: date and time. */
			? sprintf( __( 'The episode is finished. The still picture stands in for some clips. You can have them made again until %s; after that the files are deleted.', 'autonewshost' ), day( data.until ) )
			: phases[ data.state ];
		return el(
			Fragment,
			null,
			el( Header, {
				title: __( 'Clips of an episode', 'autonewshost' ),
				/* translators: 1: name of a show, 2: number of the episode. */
				intro: sprintf( __( '%1$s, episode %2$d. The video consists of several clips that are made one by one.', 'autonewshost' ), data.title, data.id ),
				back: { href: link( 'sendungen', 'folgen', data.id ), label: __( 'Back to the episode', 'autonewshost' ) },
			} ),
			( phase || data.message ) && el( 'p', { className: 'anh-r-note' + ( data.state === 'waiting' ? ' is-error' : '' ), role: 'status' }, [ phase, data.message ].filter( Boolean ).join( ' ' ) ),
			data.clips.length > 0 && el( 'p', { className: 'anh-c-state' }, facts.join( ' · ' ) ),
			data.clips.length > 0 && el( 'ol', { className: 'anh-c-list' }, data.clips.map( ( clip ) => el( Item, { key: clip.id + '-' + clip.round, clip, can: data.can, onOrder: order, path, published } ) ) )
		);
	}

	api.register( 'clips', function ( { path } ) {
		return el(
			'div',
			{ className: 'anh-c' },
			el( 'style', null, CSS ),
			path[ 0 ]
				? el( Episode, { key: path[ 0 ], id: path[ 0 ] } )
				: el( Fragment, null, el( Header, { title: __( 'Clips of an episode', 'autonewshost' ) } ), el( 'p', { className: 'anh-r-empty' }, __( 'Open an episode first.', 'autonewshost' ) ) )
		);
	} );
}( window.wp, window.anhRedaktion ) );
