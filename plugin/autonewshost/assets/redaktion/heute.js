/* Area "Today" of the newsroom workspace: what waits, what runs, what comes next and what went wrong. */
( function ( wp, api ) {
	const { createElement: el, useEffect, useState } = wp.element;
	const { Button } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Header, List, Loading, Failure, Skipped } = api;
	const REFRESH = 60000;

	const STACK = { display: 'flex', flexDirection: 'column', gap: '12px' };

	/* Times are those of the website, like in the schedules. */
	function formatter( timeZone ) {
		const options = { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' };
		const locale = document.documentElement.lang || undefined;
		let format;
		try {
			format = new Intl.DateTimeFormat( locale, { ...options, timeZone } );
		} catch ( error ) {
			// Older browsers do not know offsets such as +02:00.
			format = new Intl.DateTimeFormat( locale, options );
		}
		return ( seconds ) => ( seconds ? format.format( new Date( seconds * 1000 ) ) : '–' );
	}

	/* Single words stay in one piece in narrow columns. */
	const word = ( text ) => el( 'span', { style: { whiteSpace: 'nowrap' } }, text );

	function Section( { title, intro, children } ) {
		return el( 'section', { style: STACK, 'aria-label': title }, el( 'h2', null, title ), intro && el( 'p', { className: 'anh-r-sub' }, intro ), children );
	}

	/* The lists hold the newest ones only; the area has all of them. */
	function More( { total, shown, area, label } ) {
		return total > shown && el( 'p', null, el( 'a', { href: api.link( area ) }, sprintf( label, total ) ) );
	}

	function episodeRow( episode, time ) {
		return {
			id: 'episode-' + episode.id,
			title: episode.show || '#' + episode.id,
			kind: __( 'Episode', 'autonewshost' ),
			state: episode.status_label,
			time: time( episode.planned_at || episode.created_at ),
			href: api.link( 'sendungen', 'folgen', episode.id ),
		};
	}

	function storyRow( story, seconds, time ) {
		return {
			id: 'story-' + story.id,
			title: story.title,
			kind: __( 'Story', 'autonewshost' ),
			state: __( 'Waiting for approval', 'autonewshost' ),
			time: time( seconds ),
			href: api.link( 'meldungen', story.id ),
		};
	}

	function Waiting( { data, time } ) {
		const { episodes, stories } = data;
		const rows = [
			...episodes.waiting.items.map( ( episode ) => episodeRow( episode, time ) ),
			...( stories ? stories.waiting.items.map( ( story ) => storyRow( story, story.last_at, time ) ) : [] ),
		];
		const title = __( 'Waiting for approval', 'autonewshost' );
		return el(
			Section,
			{ title },
			el( List, {
				label: title,
				columns: [
					{ key: 'title', label: __( 'Title', 'autonewshost' ) },
					{ key: 'kind', label: __( 'Kind', 'autonewshost' ) },
					{ key: 'state', label: __( 'State', 'autonewshost' ) },
					{ key: 'time', label: __( 'Time', 'autonewshost' ) },
				],
				rows,
				href: ( row ) => row.href,
				empty: __( 'Nothing is waiting for approval.', 'autonewshost' ),
			} ),
			/* translators: %d: number of episodes. */
			el( More, { total: episodes.waiting.total, shown: episodes.waiting.items.length, area: 'sendungen', label: __( 'All %d waiting episodes', 'autonewshost' ) } ),
			/* translators: %d: number of stories. */
			stories && el( More, { total: stories.waiting.total, shown: stories.waiting.items.length, area: 'meldungen', label: __( 'All %d waiting stories', 'autonewshost' ) } )
		);
	}

	function Breaking( { found, time } ) {
		const title = __( 'Breaking news now', 'autonewshost' );
		return el(
			Section,
			{ title },
			el( List, {
				label: title,
				columns: [
					{ key: 'title', label: __( 'Title', 'autonewshost' ) },
					{ key: 'breaking_until', label: __( 'Until', 'autonewshost' ), render: ( story ) => time( story.breaking_until ) },
				],
				rows: found.items,
				href: ( story ) => api.link( 'meldungen', story.id ),
			} ),
			/* translators: %d: number of stories. */
			el( More, { total: found.total, shown: found.items.length, area: 'meldungen', label: __( 'All %d breaking stories', 'autonewshost' ) } )
		);
	}

	function Running( { data, time } ) {
		const { running } = data.episodes;
		const title = __( 'In progress', 'autonewshost' );
		const jobs = [
			/* translators: %d: number of jobs. */
			sprintf( _n( '%d job is running', '%d jobs are running', data.jobs.running, 'autonewshost' ), data.jobs.running ),
			/* translators: %d: number of jobs. */
			sprintf( _n( '%d job is waiting', '%d jobs are waiting', data.jobs.queued, 'autonewshost' ), data.jobs.queued ),
		].join( ' · ' );
		return el(
			Section,
			{ title, intro: jobs },
			el( List, {
				label: title,
				columns: [
					{ key: 'title', label: __( 'Episode', 'autonewshost' ) },
					{ key: 'state', label: __( 'State', 'autonewshost' ) },
					{ key: 'time', label: __( 'Time', 'autonewshost' ) },
				],
				rows: running.items.map( ( episode ) => episodeRow( episode, time ) ),
				href: ( row ) => row.href,
				empty: __( 'No episode is being made.', 'autonewshost' ),
			} ),
			/* translators: %d: number of episodes. */
			el( More, { total: running.total, shown: running.items.length, area: 'sendungen', label: __( 'All %d episodes in progress', 'autonewshost' ) } )
		);
	}

	/* Shows that found nothing to report, with the reason. */
	function Empty( { episodes, time } ) {
		const title = __( 'Skipped episodes', 'autonewshost' );
		return el(
			Section,
			{ title, intro: __( 'The last one of each show in the past two days.', 'autonewshost' ) },
			el( List, {
				label: title,
				columns: [
					{ key: 'show', label: __( 'Show', 'autonewshost' ), render: ( episode ) => episode.show || '#' + episode.id },
					{ key: 'time', label: __( 'Time', 'autonewshost' ), render: ( episode ) => word( time( episode.planned_at || episode.created_at ) ) },
					{ key: 'why', label: __( 'Reason', 'autonewshost' ), render: ( episode ) => el( Skipped, { episode } ) },
				],
				rows: episodes,
				href: ( episode ) => api.link( 'sendungen', 'folgen', episode.id ),
			} )
		);
	}

	function Next( { slots, time } ) {
		const title = __( 'Next episodes', 'autonewshost' );
		return el(
			Section,
			{ title },
			el( List, {
				label: title,
				columns: [
					{ key: 'show', label: __( 'Show', 'autonewshost' ) },
					{ key: 'at', label: __( 'Next run', 'autonewshost' ), render: ( slot ) => time( slot.at ) },
					{ key: 'runs', label: __( 'Runs in 24 hours', 'autonewshost' ) },
				],
				rows: slots.map( ( slot ) => ( { ...slot, id: slot.show_id } ) ),
				href: ( slot ) => api.link( 'sendungen', slot.show_id ),
				empty: __( 'Nothing is planned for the next 24 hours.', 'autonewshost' ),
			} )
		);
	}

	/* An episode that waits for start pictures: which ones, and the two ways on. */
	function StartPictures( { job, reload } ) {
		const [ busy, setBusy ] = useState( false );
		const scenes = {
			total: __( 'Wide view', 'autonewshost' ),
			desk: __( 'Desk', 'autonewshost' ),
			screen: __( 'Desk with screen', 'autonewshost' ),
			pair: __( 'Desk for two', 'autonewshost' ),
			talk: __( 'Conversation', 'autonewshost' ),
			round: __( 'Discussion round', 'autonewshost' ),
			close: __( 'Close view', 'autonewshost' ),
			breaking: __( 'Breaking news', 'autonewshost' ),
		};
		if ( ! job.start.length ) {
			return __( 'All start pictures are there now. The work goes on with the next background run.', 'autonewshost' );
		}
		async function portrait() {
			if ( busy ) {
				return;
			}
			setBusy( true );
			try {
				await wp.apiFetch( { path: '/autonewshost/v1/startbilder/folgen/' + job.episode_id, method: 'POST' } );
				api.notify( __( 'This episode is made with the portrait.', 'autonewshost' ) );
				reload();
			} catch ( error ) {
				api.notify( error.message || __( 'Something went wrong.', 'autonewshost' ), 'error' );
			}
			setBusy( false );
		}
		return el(
			'div',
			{ style: STACK },
			el( 'span', null, __( 'The video waits, because start pictures are missing:', 'autonewshost' ) ),
			el(
				'ul',
				{ style: { margin: 0, paddingLeft: '20px' } },
				job.start.map( ( { key, name, scene, format } ) => el( 'li', { key }, [ name, scenes[ scene ] || scene, format === 'portrait' ? '9:16' : '16:9' ].join( ', ' ) ) )
			),
			( job.can.pictures || job.can.portrait ) && el(
				'div',
				{ className: 'anh-r-actions' },
				job.can.pictures && el( Button, { variant: 'primary', href: api.link( 'startbilder', job.show_id ) }, __( 'Add the pictures', 'autonewshost' ) ),
				job.can.portrait && el( Button, { variant: 'secondary', isBusy: busy, 'aria-disabled': busy, onClick: portrait }, __( 'Make this episode with the portrait', 'autonewshost' ) )
			)
		);
	}

	function reason( job, missing, reload ) {
		if ( job.start ) {
			return el( StartPictures, { job, reload } );
		}
		return missing[ job.error ] ? sprintf( missing[ job.error ], job.needs ) : job.error || '–';
	}

	function Problems( { jobs, time, reload } ) {
		const title = __( 'Errors and waiting jobs', 'autonewshost' );
		const kinds = {
			episode: __( 'Episode', 'autonewshost' ),
			render: __( 'Rendering', 'autonewshost' ),
			reel: __( 'Reel', 'autonewshost' ),
		};
		// Shows for several presenters wait for them.
		const missing = {
			/* translators: %d: number of presenters, at least 2. */
			'missing: presenters': __( 'This show needs %d active presenters. The work goes on as soon as the newsroom has them.', 'autonewshost' ),
			/* translators: %d: number of voices, at least 2. */
			'missing: voices': __( 'This show needs %d different voices. The work goes on as soon as each of its presenters has their own.', 'autonewshost' ),
		};
		const failed = ( job ) => job.status === 'failed';
		return el(
			Section,
			{ title },
			el( List, {
				label: title,
				columns: [
					{
						key: 'show',
						label: __( 'Show', 'autonewshost' ),
						render: ( job ) => ( job.episode_id ? el( 'a', { href: api.link( 'sendungen', 'folgen', job.episode_id ) }, job.show || '#' + job.episode_id ) : job.show || '–' ),
					},
					{ key: 'type', label: __( 'Job', 'autonewshost' ), render: ( job ) => word( kinds[ job.type ] || job.type ) },
					{ key: 'status', label: __( 'State', 'autonewshost' ), render: ( job ) => word( failed( job ) ? __( 'Failed', 'autonewshost' ) : __( 'Waiting', 'autonewshost' ) ) },
					{ key: 'error', label: __( 'Reason', 'autonewshost' ), render: ( job ) => reason( job, missing, reload ) },
					{ key: 'time', label: __( 'Time', 'autonewshost' ), render: ( job ) => time( failed( job ) ? job.finished_at : job.available_at ) },
				],
				rows: jobs,
				empty: __( 'Nothing to report.', 'autonewshost' ),
			} )
		);
	}

	function Stale( { tick, time } ) {
		return el(
			'div',
			{ className: 'anh-r-note is-error', role: 'alert' },
			el(
				'p',
				null,
				tick.at
					/* translators: %s: date and time. */
					? sprintf( __( 'The automation has not run since %s. New episodes are not made until it runs again.', 'autonewshost' ), time( tick.at ) )
					: __( 'The automation has never run. Episodes are not made until it runs.', 'autonewshost' )
			)
		);
	}

	/* Steps of the setup that are still open, for administrators until somebody closes the line. */
	const STEPS = {
		ki: __( 'AI connection', 'autonewshost' ),
		quellen: __( 'Sources', 'autonewshost' ),
		sendung: __( 'First show', 'autonewshost' ),
		folge: __( 'First episode', 'autonewshost' ),
	};

	function Setup( { steps, reload } ) {
		const [ busy, setBusy ] = useState( false );
		function close() {
			setBusy( true );
			wp.apiFetch( { path: '/autonewshost/v1/einrichtung/ende', method: 'POST' } )
				.then( reload, ( error ) => api.notify( error.message, 'error' ) )
				.then( () => setBusy( false ) );
		}
		return el(
			'div',
			{ className: 'anh-r-note', role: 'group', 'aria-label': __( 'Setup', 'autonewshost' ) },
			/* translators: %s: names of steps. */
			el( 'p', null, sprintf( __( 'The setup is not finished. Still open: %s.', 'autonewshost' ), steps.map( ( step ) => STEPS[ step ] ).join( ', ' ) ) ),
			el(
				'div',
				{ className: 'anh-r-actions' },
				el( Button, { variant: 'primary', href: api.link( 'einrichtung' ) }, __( 'Continue the setup', 'autonewshost' ) ),
				el( Button, { variant: 'tertiary', isBusy: busy, 'aria-disabled': busy, onClick: close }, __( 'Do not show again', 'autonewshost' ) )
			)
		);
	}

	function Today( { newsroom } ) {
		const { data, error, loading, reload } = api.useData( '/autonewshost/v1/heute?newsroom=' + newsroom );
		const waiting = data ? data.episodes.waiting.total + ( data.stories ? data.stories.waiting.total : 0 ) : null;

		useEffect( () => {
			if ( waiting !== null ) {
				api.setCount( 'heute', waiting );
			}
		}, [ waiting ] );

		useEffect( () => {
			const timer = setInterval( () => document.hidden || reload(), REFRESH );
			return () => clearInterval( timer );
		}, [] );

		const time = data && formatter( data.timezone );
		return el(
			wp.element.Fragment,
			null,
			el(
				Header,
				{
					title: __( 'Today', 'autonewshost' ),
					/* translators: %s: date and time. */
					intro: data && sprintf( __( 'As of %s', 'autonewshost' ), time( data.now ) ),
				},
				el( Button, { variant: 'secondary', onClick: reload, isBusy: loading, 'aria-disabled': loading }, __( 'Refresh', 'autonewshost' ) )
			),
			error && el( Failure, { error, retry: reload } ),
			! data && ! error && el( Loading ),
			data && data.setup && el( Setup, { steps: data.setup, reload } ),
			data && data.tick && data.tick.stale && el( Stale, { tick: data.tick, time } ),
			data && ! data.stories && el( 'p', { className: 'anh-r-note' }, __( 'The newsdesk is not running on this site, so no stories are listed here.', 'autonewshost' ) ),
			data && data.stories && data.stories.breaking.total > 0 && el( Breaking, { found: data.stories.breaking, time } ),
			data && el( Waiting, { data, time } ),
			data && el( Running, { data, time } ),
			data && data.episodes.skipped.length > 0 && el( Empty, { episodes: data.episodes.skipped, time } ),
			data && el( Next, { slots: data.next, time } ),
			data && data.problems && el( Problems, { jobs: data.problems, time, reload } )
		);
	}

	api.register( 'heute', Today );
}( window.wp, window.anhRedaktion ) );
