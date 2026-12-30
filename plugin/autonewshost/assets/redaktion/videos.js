/*
 * Area "Own videos" of the newsroom workspace.
 *
 *   #/videos            videos of the newsroom
 *   #/videos/neu        upload one
 *   #/videos/12         one video: preview, check, approval, details, new version
 */
( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { Button, TextControl, TextareaControl } = wp.components;
	const { __, sprintf } = wp.i18n;
	const { Failure, Header, List, Loading, go, link, notify, useData } = api;

	const AREA = 'videos';
	const REST = '/autonewshost/v1/videos';

	const CSS = `
.anh-v { display: flex; flex-direction: column; gap: 24px; }
.anh-v-main { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(280px, 1fr); gap: 24px 32px; align-items: start; }
.anh-v-main > * { min-width: 0; }
.anh-v-player { display: block; width: 100%; max-height: 70vh; border-radius: 14px; background: #000; }
.anh-v-part { display: flex; flex-direction: column; gap: 14px; padding-top: 20px; border-top: 1px solid var(--line, #d5dde5); }
.anh-v-part > * { max-width: 760px; margin: 0; }
.anh-v-side { display: flex; flex-direction: column; gap: 14px; }
.anh-v-side > * { margin: 0; }
.anh-v-soft { color: var(--ink-soft, #4b5d70); }
.anh-v-state { font-weight: 700; }
.anh-v-state::before { content: ''; display: inline-block; width: 10px; height: 10px; margin-right: 8px; border-radius: 50%; background: #7a4b00; }
.anh-v-state.is-approved::before { background: #1c6b36; }
.anh-v-state.is-rejected::before { background: #8c1d13; }
.anh-v-facts { display: grid; grid-template-columns: minmax(120px, auto) minmax(0, 1fr); margin: 0; }
.anh-v-facts dt, .anh-v-facts dd { margin: 0; padding: 8px 0; border-top: 1px solid var(--line, #d5dde5); overflow-wrap: anywhere; }
.anh-v-facts dt { padding-right: 16px; color: var(--ink-soft, #4b5d70); }
.anh-v-facts .is-unchecked { color: #7a4b00; font-weight: 700; }
.anh-v-facts small { display: block; font-size: 14px; }
.anh-v-form { display: flex; flex-direction: column; gap: 18px; max-width: 640px; }
.anh-v-file { display: flex; flex-direction: column; gap: 6px; }
.anh-v-file label { font-size: 15px; font-weight: 600; }
.anh-v input[type="file"] { max-width: 100%; min-height: 44px; font: inherit; }
.anh-v input[type="text"], .anh-v textarea { min-height: 44px; font-size: 16px; line-height: 1.5; }
.anh-v .components-base-control__label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-v progress { width: 100%; height: 14px; accent-color: var(--link, #07647a); }
.anh-v details > summary { display: flex; align-items: center; min-height: 44px; color: var(--link, #07647a); font-weight: 600; cursor: pointer; }
.anh-v details > summary::before { content: '+'; flex: none; width: 20px; }
.anh-v details[open] > summary::before { content: '\\2212'; }
@media (min-width: 783px) { .anh-v th { overflow-wrap: normal; word-break: normal; } }
.anh-v-log { margin: 0; padding: 0; list-style: none; }
.anh-v-log li { margin: 0; padding: 8px 0; border-top: 1px solid var(--line, #d5dde5); }
.anh-v .anh-r-actions .components-button { height: auto; min-height: 44px; max-width: 100%; white-space: normal; text-align: left; }
@media (max-width: 782px) {
	.anh-v-main { grid-template-columns: minmax(0, 1fr); }
	.anh-v .anh-r-actions { flex-wrap: wrap; }
}
`;

	const states = {
		new: __( 'Not approved yet', 'autonewshost' ),
		approved: __( 'Approved', 'autonewshost' ),
		rejected: __( 'Rejected', 'autonewshost' ),
	};

	const features = {
		container: __( 'File format', 'autonewshost' ),
		codec: __( 'Picture and sound format', 'autonewshost' ),
		length: __( 'Length', 'autonewshost' ),
		size: __( 'Picture size', 'autonewshost' ),
		rate: __( 'Pictures per second', 'autonewshost' ),
		sound: __( 'Sound track', 'autonewshost' ),
		decode: __( 'Played through once', 'autonewshost' ),
	};

	const reasons = {
		unknown: __( 'The check could not find this out.', 'autonewshost' ),
		no_ffmpeg: __( 'This server has no FFmpeg. The values come from the file itself; whether it plays to its end is not certain. Watch it completely before you approve it.', 'autonewshost' ),
		too_long: __( 'The time or memory for it was not enough. Watch the video completely before you approve it.', 'autonewshost' ),
	};

	const actions = {
		uploaded: __( 'Uploaded', 'autonewshost' ),
		version_added: __( 'New version uploaded', 'autonewshost' ),
		changed: __( 'Details changed', 'autonewshost' ),
		approved: __( 'Approved', 'autonewshost' ),
		rejected: __( 'Rejected', 'autonewshost' ),
	};

	/* Helpers. */

	const locale = () => document.documentElement.lang || undefined;
	const number = ( value, digits = 0 ) => value.toLocaleString( locale(), { maximumFractionDigits: digits } );
	const day = ( time ) => new Date( time * 1000 ).toLocaleString( locale(), { dateStyle: 'medium', timeStyle: 'short' } );
	const errorText = ( error ) => ( error && error.message ) || __( 'Something went wrong.', 'autonewshost' );
	/* translators: %s: size of a file. */
	const megabytes = ( bytes ) => sprintf( __( '%s MB', 'autonewshost' ), number( bytes / 1048576, bytes < 10485760 ? 1 : 0 ) );
	/* translators: 1: name of a person, 2: date and time. */
	const by = ( { person, at } ) => ( person ? sprintf( __( '%1$s, %2$s', 'autonewshost' ), person, day( at ) ) : day( at ) );
	const field = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	function clock( seconds ) {
		const all = Math.round( seconds );
		const rest = String( all % 60 ).padStart( 2, '0' );
		return all < 3600 ? Math.floor( all / 60 ) + ':' + rest : Math.floor( all / 3600 ) + ':' + String( Math.floor( all / 60 ) % 60 ).padStart( 2, '0' ) + ':' + rest;
	}

	/*
	 * Sends a form with files. fetch() cannot tell how much has been sent, XMLHttpRequest can.
	 * The request before it renews an expired nonce, so that a long upload is not in vain.
	 */
	async function send( url, renew, body, onProgress ) {
		await wp.apiFetch( { path: renew } );
		return new Promise( ( resolve, reject ) => {
			const request = new window.XMLHttpRequest();
			request.open( 'POST', url );
			request.setRequestHeader( 'X-WP-Nonce', wp.apiFetch.nonceMiddleware.nonce );
			request.upload.onprogress = ( event ) => event.lengthComputable && onProgress( event.loaded / event.total );
			request.onerror = () => reject( { message: __( 'The connection was lost. Try again.', 'autonewshost' ) } );
			request.onload = () => {
				let answer = null;
				try {
					answer = JSON.parse( request.responseText );
				} catch ( error ) {
					// The web server itself has answered, for example because the file is too large for it.
				}
				if ( request.status >= 200 && request.status < 300 && answer ) {
					resolve( answer );
				} else if ( answer && answer.message ) {
					reject( answer );
				} else {
					/* translators: %d: number of an HTTP status, such as 413. */
					reject( { message: request.status === 413 ? __( 'The file is too large for this server.', 'autonewshost' ) : sprintf( __( 'The server has not accepted the file (status %d).', 'autonewshost' ), request.status ) } );
				}
			};
			request.send( body );
		} );
	}

	/* What is wrong with a chosen video, before anything is sent. */
	function wrongFile( file, limits ) {
		if ( ! /\.(mp4|webm)$/i.test( file.name ) ) {
			return __( 'Choose a video in the format MP4 or WebM.', 'autonewshost' );
		}
		/* translators: 1: size of the file, 2: largest size. */
		return file.size > limits.bytes ? sprintf( __( 'The file has %1$s; at most %2$s are possible here.', 'autonewshost' ), megabytes( file.size ), megabytes( limits.bytes ) ) : '';
	}

	function State( { state } ) {
		return el( 'span', { className: 'anh-v-state is-' + state }, states[ state ] || state );
	}

	function Part( { title, children } ) {
		return el( 'section', { className: 'anh-v-part' }, el( 'h2', null, title ), children );
	}

	function FileField( { id, label, help, accept, required, onChange } ) {
		return el(
			'div',
			{ className: 'anh-v-file' },
			el( 'label', { htmlFor: id }, label ),
			el( 'input', { id, type: 'file', accept, required, 'aria-describedby': help ? id + '-help' : undefined, onChange: ( event ) => onChange( event.target.files[ 0 ] || null ) } ),
			help && el( 'span', { id: id + '-help', className: 'anh-v-soft' }, help )
		);
	}

	/*
	 * Fields of a video. `video` true asks for the file, `texts` for title and description.
	 * onSend( FormData, progress ) returns a promise.
	 */
	function VideoForm( { start, limits, video, texts, submit, onSend } ) {
		const [ values, setValues ] = useState( { title: '', description: '', source: '', rights: '', language: '', ...start } );
		const [ file, setFile ] = useState( null );
		const [ subtitles, setSubtitles ] = useState( null );
		const [ progress, setProgress ] = useState( null );
		const [ error, setError ] = useState( null );
		const alert = useRef( null );
		const busy = progress !== null;
		const set = ( name ) => ( value ) => setValues( ( before ) => ( { ...before, [ name ]: value } ) );
		const wrong = file ? wrongFile( file, limits ) : '';

		useEffect( () => {
			if ( error && alert.current ) {
				alert.current.scrollIntoView( { block: 'center' } );
			}
		}, [ error ] );
		useEffect( () => {
			if ( ! busy ) {
				return undefined;
			}
			const stay = ( event ) => event.preventDefault();
			window.addEventListener( 'beforeunload', stay );
			return () => window.removeEventListener( 'beforeunload', stay );
		}, [ busy ] );

		function choose( chosen ) {
			setFile( chosen );
			if ( chosen && texts && ! values.title ) {
				set( 'title' )( chosen.name.replace( /\.[^.]+$/, '' ).replace( /[_-]+/g, ' ' ) );
			}
		}

		async function save( event ) {
			event.preventDefault();
			if ( busy || wrong ) {
				return;
			}
			const body = new window.FormData();
			[ ...( texts ? [ 'title', 'description' ] : [] ), 'source', 'rights' ].forEach( ( name ) => body.append( name, values[ name ] ) );
			if ( subtitles || start?.language ) {
				body.append( 'language', values.language );
			}
			if ( subtitles ) {
				body.append( 'subtitles', subtitles );
			}
			if ( video ) {
				body.append( 'file', file );
			}
			setError( null );
			setProgress( 0 );
			try {
				await onSend( body, setProgress );
			} catch ( failure ) {
				setError( failure );
			}
			setProgress( null );
		}

		return el(
			'form',
			{ className: 'anh-v-form', onSubmit: save },
			error && el( 'div', { ref: alert }, el( Failure, { error } ) ),
			video && el( FileField, {
				id: 'anh-v-file',
				label: __( 'Video', 'autonewshost' ),
				accept: '.mp4,.webm,video/mp4,video/webm',
				required: true,
				/* translators: 1: size of a file, 2: number of minutes. */
				help: sprintf( __( 'MP4 (H.264 with AAC or MP3) or WebM (VP8 or VP9 with Opus or Vorbis), at most %1$s and %2$s minutes. The file is stored unchanged.', 'autonewshost' ), megabytes( limits.bytes ), number( limits.seconds / 60, 1 ) ),
				onChange: choose,
			} ),
			wrong && el( 'p', { className: 'anh-r-note is-error', role: 'alert' }, wrong ),
			texts && el( TextControl, { ...field, label: __( 'Title', 'autonewshost' ), value: values.title, required: true, maxLength: 200, onChange: set( 'title' ) } ),
			texts && el( TextareaControl, { __nextHasNoMarginBottom: true, label: __( 'Description', 'autonewshost' ), value: values.description, rows: 3, maxLength: 2000, onChange: set( 'description' ) } ),
			el( TextControl, { ...field, label: __( 'Author or source', 'autonewshost' ), help: __( 'Who made the video or where it comes from.', 'autonewshost' ), value: values.source, required: true, maxLength: 300, onChange: set( 'source' ) } ),
			el( TextControl, { ...field, label: __( 'Right of use', 'autonewshost' ), help: __( 'Why you may show it, for example “own recording” or the licence.', 'autonewshost' ), value: values.rights, required: true, maxLength: 300, onChange: set( 'rights' ) } ),
			el( FileField, {
				id: 'anh-v-subtitles',
				label: start?.language ? __( 'Replace the subtitles', 'autonewshost' ) : __( 'Subtitles (optional)', 'autonewshost' ),
				accept: '.vtt,.srt,text/vtt',
				help: __( 'VTT or SRT. Only the text and its times are taken over.', 'autonewshost' ),
				onChange: setSubtitles,
			} ),
			( subtitles || start?.language ) && el( TextControl, { ...field, label: __( 'Language of the subtitles', 'autonewshost' ), help: __( 'Short form, for example “de” or “en”.', 'autonewshost' ), value: values.language, required: true, maxLength: 10, onChange: set( 'language' ) } ),
			busy && ( video || subtitles ) && el(
				'div',
				{ role: 'status' },
				el( 'progress', { value: progress < 1 ? progress : undefined, max: 1, 'aria-label': __( 'Progress of the upload', 'autonewshost' ) } ),
				/* translators: %s: percentage. */
				el( 'p', { className: 'anh-v-soft' }, progress < 1 ? sprintf( __( '%s %% uploaded', 'autonewshost' ), number( Math.floor( progress * 100 ) ) ) : __( 'The file has arrived and is being checked.', 'autonewshost' ) )
			),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'primary', type: 'submit', isBusy: busy, 'aria-disabled': busy || Boolean( wrong ) }, submit ) )
		);
	}

	function Videos( { newsroom } ) {
		const list = useData( REST + '?newsroom=' + newsroom );
		const data = list.data;
		return el(
			Fragment,
			null,
			el(
				Header,
				{ title: __( 'Own videos', 'autonewshost' ), intro: __( 'Videos of your own for the shows of this newsroom. Each one needs an approval before it can be used. The files are not public.', 'autonewshost' ), back: { href: link( 'sendungen' ), label: __( 'All shows', 'autonewshost' ) } },
				data && data.can.edit && el( Button, { variant: 'primary', href: link( AREA, 'neu' ) }, __( 'Upload video', 'autonewshost' ) )
			),
			list.error && el( Failure, { error: list.error, retry: list.reload } ),
			! list.error && ! data && el( Loading ),
			data && el( List, {
				label: __( 'Own videos', 'autonewshost' ),
				rows: data.videos,
				href: ( video ) => link( AREA, video.id ),
				empty: __( 'There is no video yet.', 'autonewshost' ),
				columns: [
					{ key: 'title', label: __( 'Title', 'autonewshost' ) },
					{ key: 'state', label: __( 'Approval', 'autonewshost' ), render: ( video ) => el( State, { state: video.state } ) },
					{ key: 'seconds', label: __( 'Length', 'autonewshost' ), render: ( video ) => clock( video.seconds ) },
					{ key: 'source', label: __( 'Source', 'autonewshost' ) },
					{ key: 'uploaded', label: __( 'Uploaded', 'autonewshost' ), render: ( video ) => by( video.uploaded ) },
				],
			} )
		);
	}

	function Upload( { newsroom } ) {
		const path = REST + '?newsroom=' + newsroom;
		const list = useData( path );
		const data = list.data;
		async function store( body, onProgress ) {
			body.append( 'newsroom', newsroom );
			const video = await send( data.upload, path, body, onProgress );
			notify( __( 'The video is stored. It needs an approval before it can be used.', 'autonewshost' ) );
			go( AREA, video.id );
		}
		let content = el( Loading );
		if ( list.error ) {
			content = el( Failure, { error: list.error, retry: list.reload } );
		} else if ( data ) {
			content = data.can.edit
				? el( VideoForm, { limits: data.limits, video: true, texts: true, submit: __( 'Upload and check', 'autonewshost' ), onSend: store } )
				: el( 'p', { className: 'anh-r-note' }, __( 'You are not allowed to upload videos in this newsroom.', 'autonewshost' ) );
		}
		return el( Fragment, null, el( Header, { title: __( 'Upload video', 'autonewshost' ), back: { href: link( AREA ), label: __( 'Own videos', 'autonewshost' ) } } ), content );
	}

	/* Preview with subtitles. The address only works while you are logged in. */
	function Player( { entry, title } ) {
		const [ broken, setBroken ] = useState( false );
		if ( ! entry.present ) {
			return el( 'p', { className: 'anh-r-note is-error' }, __( 'The file of this video is missing on the server.', 'autonewshost' ) );
		}
		return el(
			Fragment,
			null,
			el(
				'video',
				/* translators: %s: title of a video. */
				{ className: 'anh-v-player', src: entry.url, controls: true, preload: 'metadata', playsInline: true, 'aria-label': sprintf( __( 'Preview: %s', 'autonewshost' ), title ), onError: () => setBroken( true ) },
				entry.subtitles && el( 'track', { kind: 'subtitles', src: entry.subtitles.url, srcLang: entry.subtitles.language, label: entry.subtitles.language, default: true } )
			),
			broken && el( 'p', { className: 'anh-r-note is-error', role: 'alert' }, __( 'Your browser cannot play this video. Reload the page; if that does not help, save the video again as MP4 with H.264.', 'autonewshost' ) )
		);
	}

	function Check( { entry } ) {
		const values = {
			container: entry.type === 'webm' ? 'WebM' : 'MP4',
			codec: [ entry.picture, entry.sound ].filter( Boolean ).join( ', ' ),
			length: clock( entry.seconds ),
			size: entry.width + ' × ' + entry.height,
			rate: entry.rate ? number( entry.rate, 2 ) : '',
			sound: entry.sound ? __( 'yes', 'autonewshost' ) : __( 'none, the video is silent', 'autonewshost' ),
			decode: __( 'yes, without errors', 'autonewshost' ),
		};
		return el(
			'dl',
			{ className: 'anh-v-facts' },
			entry.checks.map( ( check ) => el(
				Fragment,
				{ key: check.feature },
				el( 'dt', null, features[ check.feature ] || check.feature ),
				el(
					'dd',
					null,
					check.result === 'passed'
						? values[ check.feature ]
						: el( Fragment, null, el( 'span', { className: 'is-unchecked' }, __( 'not checked', 'autonewshost' ) ), el( 'small', null, reasons[ check.reason ] || reasons.unknown ) )
				)
			) ),
			el( 'dt', null, __( 'File', 'autonewshost' ) ),
			el( 'dd', null, entry.name + ', ' + megabytes( entry.bytes ) )
		);
	}

	/* The approval applies to exactly what is shown here; `seal` tells the server what that was. */
	function Approval( { video, entry, onChange } ) {
		const [ rejecting, setRejecting ] = useState( false );
		const [ note, setNote ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		async function decide( decision ) {
			if ( busy ) {
				return;
			}
			setBusy( true );
			try {
				onChange( await wp.apiFetch( { path: REST + '/' + video.id + '/freigabe', method: 'POST', data: { decision, seal: entry.seal, note: decision === 'rejected' ? note : '' } } ) );
				notify( decision === 'approved' ? __( 'The video is approved.', 'autonewshost' ) : __( 'The video is rejected.', 'autonewshost' ) );
				setRejecting( false );
				setNote( '' );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				if ( error && error.code === 'anh_approval_stale' ) {
					onChange( null );
				}
			}
			setBusy( false );
		}
		const button = ( variant, onClick, text ) => el( Button, { variant, isBusy: busy && variant === 'primary', 'aria-disabled': busy, onClick }, text );
		return el(
			'div',
			{ className: 'anh-v-side' },
			el( 'h2', null, __( 'Approval', 'autonewshost' ) ),
			el( 'p', null, el( State, { state: entry.state } ) ),
			entry.decided && el( 'p', { className: 'anh-v-soft' }, by( entry.decided ) ),
			entry.decided && entry.decided.note && el( 'p', null, entry.decided.note ),
			el(
				'dl',
				{ className: 'anh-v-facts' },
				el( 'dt', null, __( 'Author or source', 'autonewshost' ) ),
				el( 'dd', null, entry.source ),
				el( 'dt', null, __( 'Right of use', 'autonewshost' ) ),
				el( 'dd', null, entry.rights ),
				el( 'dt', null, __( 'Version', 'autonewshost' ) ),
				el( 'dd', null, entry.version, el( 'small', { className: 'anh-v-soft' }, by( entry.uploaded ) ) ),
				entry.subtitles && el( 'dt', null, __( 'Subtitles', 'autonewshost' ) ),
				entry.subtitles && el( 'dd', null, entry.subtitles.language )
			),
			! video.can.approve && entry.state === 'new' && el( 'p', { className: 'anh-v-soft' }, __( 'Somebody who may approve episodes has to approve this video.', 'autonewshost' ) ),
			video.can.approve && ! rejecting && el(
				'div',
				{ className: 'anh-r-actions' },
				entry.state !== 'approved' && entry.present && button( 'primary', () => decide( 'approved' ), __( 'Approve', 'autonewshost' ) ),
				entry.state !== 'rejected' && button( 'secondary', () => setRejecting( true ), entry.state === 'approved' ? __( 'Withdraw approval', 'autonewshost' ) : __( 'Reject', 'autonewshost' ) )
			),
			video.can.approve && rejecting && el(
				Fragment,
				null,
				el( TextControl, { ...field, label: __( 'Reason (optional)', 'autonewshost' ), value: note, maxLength: 300, onChange: setNote } ),
				el( 'div', { className: 'anh-r-actions' }, button( 'primary', () => decide( 'rejected' ), __( 'Really reject', 'autonewshost' ) ), button( 'tertiary', () => setRejecting( false ), __( 'Cancel', 'autonewshost' ) ) )
			)
		);
	}

	function Edit( { video, entry, onChange } ) {
		const path = REST + '/' + video.id;
		const [ sure, setSure ] = useState( false );
		const language = entry.subtitles ? entry.subtitles.language : '';

		async function change( body, onProgress ) {
			onChange( await send( video.upload, path, body, onProgress ) );
			notify( __( 'Saved.', 'autonewshost' ) );
		}
		async function replace( body, onProgress ) {
			onChange( await send( video.upload + '/fassungen', path, body, onProgress ) );
			notify( __( 'The new version is stored. It needs an approval before it can be used.', 'autonewshost' ) );
			window.scrollTo( 0, 0 );
		}
		async function noSubtitles() {
			try {
				onChange( await wp.apiFetch( { path, method: 'POST', data: { subtitles: 'none' } } ) );
				notify( __( 'Subtitles removed.', 'autonewshost' ) );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
			}
		}
		async function remove() {
			try {
				await wp.apiFetch( { path, method: 'DELETE' } );
				notify( __( 'The video is deleted.', 'autonewshost' ) );
				go( AREA );
			} catch ( error ) {
				notify( errorText( error ), 'error' );
				setSure( false );
			}
		}

		return el(
			Part,
			{ title: __( 'Change', 'autonewshost' ) },
			el(
				'details',
				null,
				el( 'summary', null, __( 'Details and subtitles', 'autonewshost' ) ),
				el( 'p', { className: 'anh-v-soft' }, __( 'If the source, the right of use or the subtitles change, the video needs a new approval.', 'autonewshost' ) ),
				el( VideoForm, {
					key: entry.seal,
					start: { title: video.title, description: video.description, source: entry.source, rights: entry.rights, language },
					limits: video.limits,
					texts: true,
					submit: __( 'Save', 'autonewshost' ),
					onSend: change,
				} ),
				language && el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', onClick: noSubtitles }, __( 'Remove the subtitles', 'autonewshost' ) ) )
			),
			el(
				'details',
				null,
				el( 'summary', null, __( 'Upload a new version', 'autonewshost' ) ),
				el( 'p', { className: 'anh-v-soft' }, __( 'The new file needs its own approval. Episodes in progress keep the version they were made with.', 'autonewshost' ) ),
				el( VideoForm, {
					key: 'version-' + entry.seal,
					start: { source: entry.source, rights: entry.rights },
					limits: video.limits,
					video: true,
					submit: __( 'Upload and check', 'autonewshost' ),
					onSend: replace,
				} )
			),
			el(
				'div',
				{ className: 'anh-r-actions' },
				sure && el( Button, { variant: 'primary', isDestructive: true, onClick: remove }, __( 'Really delete with all versions', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', isDestructive: ! sure, onClick: () => setSure( ! sure ) }, sure ? __( 'Cancel', 'autonewshost' ) : __( 'Delete video', 'autonewshost' ) )
			)
		);
	}

	function Uses( { uses } ) {
		return uses.length > 0 && el(
			Part,
			{ title: __( 'Used in', 'autonewshost' ) },
			el(
				'ul',
				{ className: 'anh-v-log' },
				uses.map( ( use, index ) => el(
					'li',
					{ key: index },
					use.type === 'episode'
						/* translators: 1: title of a show, 2: number of an episode. */
						? el( 'a', { href: link( 'sendungen', 'folgen', use.id ) }, sprintf( __( '%1$s, episode %2$d', 'autonewshost' ), use.title, use.id ) )
						: el( 'a', { href: link( 'sendungen', use.id ) }, use.title )
				) )
			)
		);
	}

	function Video( { id } ) {
		const loaded = useData( REST + '/' + encodeURIComponent( id ) );
		const [ changed, setChanged ] = useState( null );
		const video = changed || loaded.data;
		if ( ! video ) {
			return loaded.error ? el( Failure, { error: loaded.error, retry: loaded.reload } ) : el( Loading );
		}
		const [ entry, ...older ] = video.versions;
		function update( next ) {
			setChanged( next );
			if ( ! next ) {
				loaded.reload();
			}
		}
		return el(
			Fragment,
			null,
			el( Header, { title: video.title, intro: video.description, back: { href: link( AREA ), label: __( 'Own videos', 'autonewshost' ) } } ),
			el(
				'div',
				{ className: 'anh-v-main' },
				el( 'div', { className: 'anh-v-side' }, el( Player, { key: entry.version + entry.seal, entry, title: video.title } ) ),
				el( Approval, { video, entry, onChange: update } )
			),
			el( Part, { title: __( 'Check of the file', 'autonewshost' ) }, el( Check, { entry } ) ),
			el( Uses, { uses: video.uses } ),
			older.length > 0 && el(
				Part,
				{ title: __( 'Older versions', 'autonewshost' ) },
				el( 'p', { className: 'anh-v-soft' }, __( 'They stay as long as an open episode uses them, and the last approved one until a newer version is approved.', 'autonewshost' ) ),
				older.map( ( old ) => el(
					'details',
					{ key: old.version },
					/* translators: 1: number of a version, 2: state such as "Approved", 3: person and time. */
					el( 'summary', null, sprintf( __( 'Version %1$d: %2$s (%3$s)', 'autonewshost' ), old.version, states[ old.state ], by( old.uploaded ) ) ),
					el( Player, { entry: old, title: video.title } )
				) )
			),
			video.can.edit && el( Edit, { video, entry, onChange: update } ),
			video.log && el(
				Part,
				{ title: __( 'Log', 'autonewshost' ) },
				el(
					'ul',
					{ className: 'anh-v-log' },
					[ ...video.log ].reverse().map( ( row, index ) => el(
						'li',
						{ key: index },
						/* translators: 1: what was done, 2: number of the version. */
						sprintf( __( '%1$s (version %2$d)', 'autonewshost' ), actions[ row.action ] || row.action, row.version ),
						row.reopened && ' · ' + __( 'the approval is no longer valid', 'autonewshost' ),
						el( 'div', { className: 'anh-v-soft' }, by( row ) )
					) )
				)
			)
		);
	}

	api.register( AREA, function ( { newsroom, path } ) {
		let page = el( Videos, { newsroom } );
		if ( path[ 0 ] === 'neu' ) {
			page = el( Upload, { newsroom } );
		} else if ( path[ 0 ] ) {
			page = el( Video, { key: path[ 0 ], id: path[ 0 ] } );
		}
		return el( 'div', { className: 'anh-v' }, el( 'style', null, CSS ), page );
	} );
}( window.wp, window.anhRedaktion ) );
