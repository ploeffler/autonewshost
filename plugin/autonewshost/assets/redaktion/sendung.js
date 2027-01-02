/*
 * The page of one show in the newsroom workspace: #/sendungen/12, with every part of the show.
 *
 * The page stands in a file of its own, because the area is long. The building blocks, labels and
 * constants come from sendungen.js (window.anhSendungen), which is loaded before this script; the
 * parts for own videos that the page of an episode needs too are handed on in window.anhSendung.
 */

( function ( wp, api ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { Button } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const { Failure, Form, Header, List, Loading, StylePicker, TelegramTest, link, go, notify, useData } = api;
	const { AREA, REST, HAS_START, HAS_VIDEOS, HAS_FAL, levels, ratings, failures, channels, weekdays, lookWhy, missing, gone, ways, reasons, options, post, lines, words, dollars, when, ticks, ticked, waits, useAction, Action, InPicture, Part, More, Edit, Specialist, without, Typed, TypedMore, Page, Copy, SetAt } = window.anhSendungen;

	/* One show. Every part saves on its own and hands the answer to onShow. */

	function Content( { show, formats, format, newsroom, newsrooms, onShow } ) {
		const sections = show.sections.map( ( row ) => row.section );
		const save = async ( values ) => onShow( await post( '/' + show.id, values ) );
		const known = ( newsroom && newsroom.ressorts ) || [];
		const optional = Boolean( format && format.focus_optional );
		const themed = optional || Boolean( format && format.focus );
		const topics = useData( themed ? REST + '/schwerpunkte' : '' );
		const list = themed && topics.data;
		const chosen = ( list || [] ).find( ( topic ) => topic.slug === show.focus );
		const state = [ format ? format.label : show.format, ...( chosen ? [ chosen.name ] : [] ), sections.length ? sections.join( ', ' ) : __( 'All sections of the newsroom', 'autonewshost' ) ].join( ' · ' );
		const told = ( format && format.roles ) || [];
		// Whether this show type may carry an analysis or a commentary as a section after its stories.
		const section = Boolean( format && format.commentary );
		const lengths = formats
			/* translators: 1: type of a show, 2: shortest, 3: longest length in seconds. */
			.map( ( entry ) => sprintf( __( '%1$s: %2$d to %3$d', 'autonewshost' ), entry.label, entry.duration.min, entry.duration.max ) )
			.join( ', ' );
		return el(
			Part,
			{ title: __( 'Content', 'autonewshost' ), state },
			topics.error && el( Failure, { error: topics.error, retry: topics.reload } ),
			list && ! chosen && ( ! optional || show.focus ) && el(
				'p',
				{ className: 'anh-r-note' },
				list.length
					? __( 'Choose the focus topic of this show. Without one its episodes are skipped.', 'autonewshost' )
					: __( 'There is no focus topic yet. Without one the episodes of this show are skipped.', 'autonewshost' )
			),
			told.includes( 'open' ) && ! show.include_unverifiable && el( 'p', { className: 'anh-s-soft' }, __( 'What is still open is told more fully if the release rules also allow events that cannot be verified.', 'autonewshost' ) ),
			told.includes( 'analysis' ) && el( 'p', { className: 'anh-s-soft' }, __( 'An analysis is written from the documented facts. The words of a commentary come from the person named, who writes them into each episode before it can be approved. A story that only a single source reports is never enough for an episode on its own.', 'autonewshost' ) ),
			told.includes( 'difference' ) && ! show.include_contradictory && el( 'p', { className: 'anh-s-soft' }, __( 'Media that contradict each other only appear if the release rules also allow events with contradictory sources.', 'autonewshost' ) ),
			told.includes( 'position' ) && el( 'p', { className: 'anh-s-soft' }, __( 'Each episode takes up one story on which media take different positions. If there is none, the episode is skipped.', 'autonewshost' ) ),
			told.includes( 'position' ) && ! show.include_contradictory && el( 'p', { className: 'anh-r-note' }, __( 'Stories on which media contradict each other are left out until the release rules allow events with contradictory sources.', 'autonewshost' ) ),
			show.can.edit && el( Typed, {
				format,
				values: { title: show.title, format: show.format, ...( told.includes( 'analysis' ) || section ? { commentary: show.commentary, comment_author: show.comment_author, commentary_section: show.commentary_section } : {} ), ...( list ? { focus: chosen ? show.focus : '' } : {} ), sections: show.sections.map( ( row ) => ( row.weight === 1 ? row.section : row.section + ':' + row.weight ) ).join( '\n' ) },
				fields: [
					{ name: 'title', label: __( 'Title', 'autonewshost' ), required: true },
					{ name: 'format', label: __( 'Show type', 'autonewshost' ), type: 'select', options: formats.map( ( entry ) => ( { value: entry.id, label: entry.label } ) ) },
					...( told.includes( 'analysis' ) || section ? [
						...( section ? [ { name: 'commentary_section', label: __( 'Analysis or commentary after the stories', 'autonewshost' ), type: 'checkbox', help: __( 'The section takes up one story of the episode: the first that does not rest on a single source alone. It says itself what it is; the episode keeps its name and its label.', 'autonewshost' ) } ] : [] ),
						{ name: 'commentary', label: __( 'Kind', 'autonewshost' ), type: 'select', options: [ { value: 'analysis', label: __( 'Analysis', 'autonewshost' ) }, { value: 'comment', label: __( 'Commentary of a person', 'autonewshost' ) } ] },
						{ name: 'comment_author', label: __( 'Name of the person who writes the commentary', 'autonewshost' ), help: __( 'Required for a commentary. The name is spoken at the start and at the end.', 'autonewshost' ) },
					] : [] ),
					...( list ? [ {
						name: 'focus',
						label: __( 'Focus topic', 'autonewshost' ),
						type: 'select',
						options: options( Object.fromEntries( list.map( ( topic ) => [ topic.slug, topic.name ] ) ), __( 'None chosen', 'autonewshost' ) ),
						help: optional ? __( 'If one is chosen, the show only takes up stories of this topic.', 'autonewshost' ) : __( 'The show only tells stories of this topic.', 'autonewshost' ),
					} ] : [] ),
					{
						name: 'sections',
						label: __( 'Sections and weights', 'autonewshost' ),
						type: 'textarea',
						help: __( 'One per line, "name" or "name:weight" (1 to 100). Empty means all sections of the newsroom.', 'autonewshost' )
							/* translators: %s: list of sections. */
							+ ( known.length ? ' ' + sprintf( __( 'The newsroom has: %s.', 'autonewshost' ), known.join( ', ' ) ) : '' ),
					},
				],
				onSave: ( values ) => save( { ...values, sections: lines( values.sections ) } ),
			} ),
			show.can.edit && el( TypedMore, {
				format,
				values: {
					length: show.length,
					max_items: show.max_items,
					language: show.language,
					blocked_sources: show.blocked_sources.join( '\n' ),
					blocked_terms: show.blocked_terms.join( '\n' ),
					newsroom_id: show.newsroom_id,
				},
				fields: [
					/* translators: %s: list of show types with their shortest and longest length. */
					{ name: 'length', label: __( 'Length in seconds', 'autonewshost' ), type: 'number', min: 0, help: __( '0 takes the length of the show type.', 'autonewshost' ) + ' ' + sprintf( __( 'Possible: %s.', 'autonewshost' ), lengths ) },
					{ name: 'max_items', label: __( 'Maximum number of stories', 'autonewshost' ), type: 'number', min: 0, help: __( '0 takes the number of the show type.', 'autonewshost' ) },
					{ name: 'language', label: __( 'Language', 'autonewshost' ), help: __( 'Code such as de or en_US. Empty takes the language of the newsroom.', 'autonewshost' ) },
					{ name: 'blocked_sources', label: __( 'Blocked sources', 'autonewshost' ), type: 'textarea', help: __( 'One domain per line.', 'autonewshost' ) },
					{ name: 'blocked_terms', label: __( 'Blocked terms', 'autonewshost' ), type: 'textarea', help: __( 'One per line.', 'autonewshost' ) },
					...( newsrooms.length > 1 ? [ { name: 'newsroom_id', label: __( 'Newsroom', 'autonewshost' ), type: 'select', options: newsrooms.map( ( room ) => ( { value: room.id, label: room.name } ) ) } ] : [] ),
				],
				onSave: ( values ) => save( { ...values, blocked_sources: lines( values.blocked_sources ), blocked_terms: lines( values.blocked_terms ) } ),
			} ),
		);
	}

	const DAYS = [ 1, 2, 3, 4, 5, 6, 7 ];

	function planText( plan ) {
		if ( ! plan ) {
			return __( 'No fixed times', 'autonewshost' );
		}
		const parts = [ ...plan.times ];
		if ( plan.interval ) {
			/* translators: 1: minutes, 2: first, 3: last time of a day. */
			parts.push( sprintf( __( 'every %1$d minutes from %2$s to %3$s', 'autonewshost' ), plan.interval, plan.from, plan.to ) );
		}
		const days = plan.weekdays.length && plan.weekdays.length < 7 ? plan.weekdays.map( ( day ) => weekdays[ day - 1 ] ).join( ', ' ) : __( 'daily', 'autonewshost' );
		const text = parts.length ? parts.join( ', ' ) + ' · ' + days : __( 'No fixed times', 'autonewshost' );
		return plan.enabled ? text : __( 'Paused', 'autonewshost' ) + ' · ' + text;
	}

	/*
	 * A schedule is a record of its own that several shows may follow. Here it is part of the show:
	 * if others follow it too, saving gives this show its own one, so that theirs does not change.
	 */
	function Times( { show, onShow, format } ) {
		const plan = useData( show.schedule_id ? REST + '/zeitplaene/' + show.schedule_id : '' );
		const title = __( 'Times', 'autonewshost' );
		const gone = plan.error && plan.error.data && plan.error.data.status === 404;
		// A show type that never runs at fixed times does without them.
		if ( without( format, 'schedule_id' ) ) {
			return null;
		}
		if ( show.schedule_id && ! plan.data && ! gone ) {
			return el( Part, { title, state: plan.error ? plan.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		const others = plan.data ? plan.data.shows.filter( ( other ) => other.id !== show.id ) : [];
		const hidden = plan.data ? plan.data.other_shows : 0;
		const shared = others.length + hidden > 0;
		const start = plan.data || { enabled: true, times: [], interval: 0, from: '00:00', to: '23:59', weekdays: [], exceptions: [] };
		const state = planText( plan.data ) + ( show.next ? ' · ' + sprintf( /* translators: %s: date and time. */ __( 'next: %s', 'autonewshost' ), when( show.next ) ) : '' );
		// Only active shows can get a schedule.
		const editable = show.can.schedule && ( show.active || ( plan.data && ! shared ) );

		async function save( values ) {
			const days = ticked( 'day', DAYS, values );
			if ( ! days.length ) {
				throw { message: __( 'Choose at least one day.', 'autonewshost' ) }; // eslint-disable-line no-throw-literal
			}
			const data = {
				enabled: values.enabled,
				times: words( values.times ),
				interval: values.interval || 0,
				from: values.from,
				to: values.to,
				weekdays: days.length === 7 ? [] : days,
				exceptions: words( values.exceptions ),
			};
			if ( plan.data && ! shared ) {
				await post( '/zeitplaene/' + show.schedule_id, data );
				plan.reload();
			} else {
				await post( '/zeitplaene', { ...data, title: show.title, shows: [ show.id ] } );
			}
			onShow();
		}

		return el(
			Part,
			{ title, state },
			show.can.schedule && ! editable && el( 'p', { className: 'anh-s-soft' }, __( 'Activate the show to set its times.', 'autonewshost' ) ),
			editable && shared &&
				el(
					'p',
					{ className: 'anh-r-note' },
					sprintf(
						/* translators: %s: names or number of shows. */
						__( 'These times also apply to: %s. If you save, this show gets its own times; the others keep theirs.', 'autonewshost' ),
						[
							...others.map( ( other ) => other.title ),
							/* translators: %d: number of shows. */
							...( hidden ? [ sprintf( _n( '%d show of another newsroom', '%d shows of other newsrooms', hidden, 'autonewshost' ), hidden ) ] : [] ),
						].join( ', ' )
					)
				),
			editable && el( Edit, {
				values: {
					times: start.times.join( ' ' ),
					...ticks( 'day', DAYS, start.weekdays.length ? start.weekdays : DAYS ),
					enabled: start.enabled,
					interval: start.interval,
					from: start.from,
					to: start.to,
					exceptions: start.exceptions.join( ' ' ),
				},
				fields: [
					{ name: 'times', label: __( 'Fixed times', 'autonewshost' ), help: __( 'HH:MM, separated by spaces, in the time zone of the website.', 'autonewshost' ) },
					...DAYS.map( ( day ) => ( { name: 'day' + day, label: weekdays[ day - 1 ], type: 'checkbox' } ) ),
					{ name: 'interval', label: __( 'Interval in minutes', 'autonewshost' ), type: 'number', min: 0, max: 1440, help: __( 'Additional times at this interval; 0 switches it off.', 'autonewshost' ) },
					{ name: 'from', label: __( 'Interval from', 'autonewshost' ), type: 'time' },
					{ name: 'to', label: __( 'Interval to', 'autonewshost' ), type: 'time' },
					{ name: 'exceptions', label: __( 'Days without an episode', 'autonewshost' ), help: __( 'YYYY-MM-DD, separated by spaces.', 'autonewshost' ) },
					{ name: 'enabled', label: __( 'Produce episodes at these times', 'autonewshost' ), type: 'checkbox' },
				],
				onSave: save,
			} )
		);
	}

	function Presenters( { show, formats, format, onShow } ) {
		const staff = useData( '/autonewshost/v1/redaktion/mitarbeiter?role=presenter&active=1&per_page=100&newsroom=' + show.newsroom_id );
		const title = __( 'Presenters', 'autonewshost' );
		if ( ! staff.data ) {
			return el( Part, { title, state: staff.error ? staff.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		if ( ! staff.data.length ) {
			return el( Part, { title, state: __( 'This newsroom has no presenter.', 'autonewshost' ) }, el( 'a', { href: link( 'redaktion' ) }, __( 'Open the newsroom', 'autonewshost' ) ) );
		}
		const type = formats.find( ( format ) => format.id === show.format ) || { presenters: { min: 1, max: 1 } };
		const { min, max } = type.presenters;
		const talk = ( type.roles || [] ).includes( 'question' );
		const discussion = ( type.roles || [] ).includes( 'position' );
		const count = Math.min( Math.max( show.presenters.count, min ), max );
		const ids = staff.data.map( ( member ) => member.id );
		const chosen = staff.data.filter( ( member ) => show.presenters.ids.includes( member.id ) );
		const speaking = chosen.length ? chosen : staff.data;
		const names = speaking.map( ( member ) => member.name ).join( ', ' );
		// Who of them the videos show as a neutral place: no figure, no own picture, or a picture that is gone.
		const unseen = speaking.filter( ( member ) => member.avatar && member.avatar.why );
		const state = [
			/* translators: %s: names of presenters. */
			chosen.length ? names : sprintf( __( 'Everybody: %s', 'autonewshost' ), names ),
			/* translators: %d: number of presenters. */
			...( count > 1 ? [ sprintf( __( '%d per episode', 'autonewshost' ), count ) ] : [] ),
		].join( ' · ' );
		return el(
			Part,
			{ title, state },
			max > staff.data.length && el(
				'p',
				{ className: count > staff.data.length ? 'anh-r-note' : 'anh-s-soft' },
				/* translators: %d: number of presenters. */
				min > staff.data.length ? sprintf( missing.presenters, min ) : sprintf( _n( 'This newsroom has only %d active presenter. With more of them, several can speak in one episode.', 'This newsroom has only %d active presenters. With more of them, more can speak in one episode.', staff.data.length, 'autonewshost' ), staff.data.length ),
				' ',
				el( 'a', { href: link( 'redaktion', 'team' ) }, __( 'Open the team', 'autonewshost' ) )
			),
			unseen.length > 0 && el(
				'p',
				{ className: 'anh-r-note is-error' },
				__( 'The videos cannot show:', 'autonewshost' ),
				' ',
				unseen.map( ( member, index ) =>
					el(
						Fragment,
						{ key: member.id },
						index > 0 ? ', ' : '',
						el( 'a', { href: link( 'redaktion', 'team', member.id ) }, member.name ),
						' (' + ( lookWhy[ member.avatar.why ] || member.avatar.why ) + ')'
					)
				),
				'. ',
				el( 'a', { href: link( 'redaktion', 'team' ) }, __( 'Set an appearance in the team', 'autonewshost' ) )
			),
			talk && el( 'p', { className: 'anh-s-soft' }, __( 'Two presenters talk: the first one asks, the second one answers. Each needs their own voice.', 'autonewshost' ) ),
			discussion && el( 'p', { className: 'anh-s-soft' }, __( 'The first presenter leads the discussion, the others report the positions of the sources. If a story has only two positions, two of them take part. Each needs their own voice.', 'autonewshost' ) ),
			show.can.edit && el( Edit, {
				values: { ...ticks( 'p', ids, show.presenters.ids ), mode: show.presenters.mode, count },
				fields: [
					...( max > min ? [ {
						name: 'count',
						label: __( 'Presenters per episode', 'autonewshost' ),
						type: 'select',
						options: Array.from( { length: max - min + 1 }, ( _, index ) => ( { value: min + index, label: String( min + index ) } ) ),
						help: discussion ? '' : __( 'Several presenters take turns story by story. The first one also speaks the greeting and the sign-off.', 'autonewshost' ),
					} ] : [] ),
					...staff.data.map( ( member ) => ( { name: 'p' + member.id, label: member.name, type: 'checkbox' } ) ),
					{
						name: 'mode',
						label: __( 'Rotation', 'autonewshost' ),
						type: 'select',
						options: options( { fixed: __( 'Always the first one', 'autonewshost' ), rotate: __( 'Take turns, episode by episode', 'autonewshost' ) } ),
						help: __( 'Nobody ticked means all presenters of the newsroom. If none of the ticked ones can appear, another presenter steps in.', 'autonewshost' ),
					},
				],
				// Deactivated presenters are not listed, but stay chosen.
				onSave: async ( values ) =>
					onShow( await post( '/' + show.id + '/moderation', { mode: values.mode, count: Number( values.count ), presenters: [ ...ticked( 'p', ids, values ), ...show.presenters.ids.filter( ( id ) => ! ids.includes( id ) ) ] } ) ),
			} ),
			show.can.edit && count === 2 && ! discussion && ! without( format, 'together' ) && el( Edit, {
				values: { together: show.together },
				fields: [ {
					name: 'together',
					label: __( 'Two presenters in the picture', 'autonewshost' ),
					type: 'select',
					options: options( { alternate: __( 'In turns', 'autonewshost' ), ends: __( 'Together for greeting and sign-off', 'autonewshost' ), always: __( 'Together throughout', 'autonewshost' ) } ),
					help: __( 'With one of the two “together” choices, both presenters share the greeting and the sign-off.', 'autonewshost' ) + ' ' + __( 'The video with both in one picture (avatar service) is still untested.', 'autonewshost' ),
				} ],
				onSave: async ( values ) => onShow( await post( '/' + show.id, values ) ),
			} )
		);
	}

	/* Who writes and who makes the video of the next episode. */
	function WhoMakes( { makes } ) {
		if ( ! makes ) {
			return null;
		}
		const texts = makes.texts.join( ', ' ) || __( 'no AI', 'autonewshost' );
		const video = ways[ makes.video ] || makes.video || __( 'no video', 'autonewshost' );
		return el(
			'p',
			{ className: 'anh-s-soft' },
			/* translators: 1: names of AI services, 2: way the video is made. */
			sprintf( __( 'Text: %1$s. Video: %2$s.', 'autonewshost' ), texts, video ),
			makes.settings && el( Fragment, null, ' ', el( 'a', { href: makes.settings }, __( 'Change under Connections', 'autonewshost' ) ) )
		);
	}

	/* Breaking news: whether an episode could be made right now, and what happens if not. */
	function Breaking( { show, onShow } ) {
		const { on, minutes, person, deputy, ready, checks, ways: chain, service } = show.eilmeldung;
		const staff = useData( show.can.edit ? '/autonewshost/v1/redaktion/mitarbeiter?role=presenter&active=1&per_page=100&newsroom=' + show.newsroom_id : '' );
		const why = ( reason ) => reasons[ reason ] || ( reason.startsWith( 'This episode costs ' ) ? __( 'One episode costs more than a limit allows.', 'autonewshost' ) : reason );
		const team = [ link( 'redaktion', 'team' ), __( 'Open the team', 'autonewshost' ) ];
		const lacks = {
			picture: __( 'has no picture', 'autonewshost' ),
			start: __( 'start pictures are missing', 'autonewshost' ),
			voice: __( 'has no voice in the language of the show', 'autonewshost' ),
		};
		const rows = checks.map( ( check ) => {
			if ( check.key === 'person' || check.key === 'deputy' ) {
				const links = [];
				if ( check.lacks.includes( 'start' ) && HAS_START ) {
					links.push( [ link( 'startbilder', show.id ), __( 'To the start pictures', 'autonewshost' ) ] );
				}
				if ( check.id && check.lacks.some( ( name ) => name !== 'start' ) ) {
					links.push( [ link( 'redaktion', 'team', check.id ), __( 'Add picture and voice', 'autonewshost' ) ] );
				}
				if ( ! check.id && staff.data && staff.data.length < 2 ) {
					links.push( team );
				}
				return {
					...check,
					title: check.key === 'person' ? __( 'Person', 'autonewshost' ) : __( 'Deputy', 'autonewshost' ),
					text: check.id ? [ check.name, ...( check.ok ? [ __( 'picture and voice are there', 'autonewshost' ) ] : check.lacks.map( ( name ) => lacks[ name ] ) ) ].join( ' · ' ) : __( 'Nobody is chosen.', 'autonewshost' ),
					links,
				};
			}
			if ( check.key === 'service' ) {
				return {
					...check,
					title: __( 'Service', 'autonewshost' ),
					text: check.ok ? ways[ check.way ] || check.way : __( 'No way of making a video or sound is set up.', 'autonewshost' ) + ( check.reason ? ' ' + why( check.reason ) : '' ),
					links: service && check.way !== 'avatar' ? [ [ service, __( 'Set up the avatar service', 'autonewshost' ) ] ] : [],
				};
			}
			return {
				...check,
				title: __( 'Costs', 'autonewshost' ),
				text: [
					check.ok ? __( 'fit into all limits', 'autonewshost' ) : why( check.reason || '' ) || __( 'A limit is reached.', 'autonewshost' ),
					/* translators: %s: amount in US dollars. */
					...( check.usd ? [ sprintf( __( 'about %s US dollars per episode', 'autonewshost' ), dollars( check.usd ) ) ] : [] ),
				].join( ' · ' ),
				links: service && ! check.ok ? [ [ service, __( 'Change the daily limit or the reserve', 'autonewshost' ) ] ] : [],
			};
		} );
		const names = ( staff.data || [] ).map( ( member ) => ( { value: member.id, label: member.name } ) );
		const nobody = { value: 0, label: __( 'Nobody', 'autonewshost' ) };
		let state = __( 'Switched off: this show waits for its video like any other', 'autonewshost' );
		if ( on ) {
			state = ready ? __( 'Ready: an episode could be made right now', 'autonewshost' ) : __( 'Not ready yet', 'autonewshost' );
		}
		return el(
			Part,
			{ title: __( 'Breaking news', 'autonewshost' ), state, open: ! on || ! ready },
			el(
				'ul',
				{ className: 'anh-s-checks' },
				rows.map( ( row ) =>
					el(
						'li',
						{ key: row.key },
						el( 'strong', null, row.title ),
						el( 'span', null, el( 'span', { className: row.ok ? 'anh-s-ok' : 'anh-s-bad' }, row.ok ? __( 'All set', 'autonewshost' ) : __( 'Missing', 'autonewshost' ) ), ' · ' + row.text ),
						show.can.edit && row.links.map( ( [ href, label ] ) => el( 'a', { key: href, href }, label ) )
					)
				)
			),
			el(
				'div',
				null,
				el( 'p', null, el( 'strong', null, __( 'In an emergency', 'autonewshost' ) ) ),
				el(
					'ol',
					{ className: 'anh-s-list' },
					chain.map( ( way ) => el( 'li', { key: way.id }, ( way.ok && ! way.video && way.id === 'local' ? __( 'Sound only (this server)', 'autonewshost' ) : ways[ way.id ] || way.id ) + ( way.ok ? '' : ' · ' + __( 'not available', 'autonewshost' ) + ( way.reason ? ': ' + why( way.reason ) : '' ) ) ) ),
					el(
						'li',
						{ key: 'text' },
						on
							/* translators: %d: number of minutes. */
							? sprintf( _n( 'Text with sources and rating: at once if nothing else works, at the latest %d minute after the approval. A video that is finished later takes its place.', 'Text with sources and rating: at once if nothing else works, at the latest %d minutes after the approval. A video that is finished later takes its place.', minutes, 'autonewshost' ), minutes )
							: __( 'No text: that needs the switch below.', 'autonewshost' )
					)
				)
			),
			show.can.edit && staff.error && el( Failure, { error: staff.error, retry: staff.reload } ),
			show.can.edit && staff.data && el( Edit, {
				values: { on, person, deputy, minutes: String( minutes ) },
				fields: [
					{ name: 'on', label: __( 'Keep this show ready for breaking news', 'autonewshost' ), type: 'checkbox', help: __( 'The deputy takes over if the first person lacks a picture or a voice, or has a day off. Nothing is published without an approval.', 'autonewshost' ) },
					{ name: 'person', label: __( 'Person', 'autonewshost' ), type: 'select', options: [ nobody, ...names ] },
					{ name: 'deputy', label: __( 'Deputy', 'autonewshost' ), type: 'select', options: [ nobody, ...names ] },
					{ name: 'minutes', label: __( 'Minutes from the approval until the text goes out', 'autonewshost' ), type: 'number' },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/eilmeldung', { on: Boolean( values.on ), person: Number( values.person ), deputy: Number( values.deputy ), minutes: values.minutes } ) ),
			} )
		);
	}

	function Studio( { show, onShow, format } ) {
		const studios = useData( REST + '/studios?per_page=100' );
		const title = __( 'Studio', 'autonewshost' );
		// A show type whose videos need no studio does without it.
		if ( without( format, 'studio_id' ) ) {
			return null;
		}
		if ( ! studios.data ) {
			return el( Part, { title, state: studios.error ? studios.error.message : __( 'Loading …', 'autonewshost' ) } );
		}
		const studio = studios.data.find( ( entry ) => entry.id === show.studio_id );
		const standard = __( 'Standard studio', 'autonewshost' );
		const state = [
			studio ? studio.title : standard,
			/* translators: %s: name of the station. */
			show.station_name ? sprintf( __( 'Station name: %s', 'autonewshost' ), show.station_name ) : __( 'without a station name', 'autonewshost' ),
		].join( ' · ' );
		return el(
			Part,
			{ title, state },
			show.can.studio && el( Edit, {
				values: { studio_id: studio ? studio.id : 0 },
				fields: [
					{
						name: 'studio_id',
						label: __( 'Studio', 'autonewshost' ),
						type: 'select',
						options: [ { value: 0, label: standard }, ...studios.data.map( ( entry ) => ( { value: entry.id, label: entry.title } ) ) ],
						help: __( 'The studio holds the station name, colours, logo, intro and sounds.', 'autonewshost' ),
					},
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/studio', { studio_id: Number( values.studio_id ) } ) ),
			} ),
			show.can.studio &&
				el(
					'div',
					{ className: 'anh-r-actions' },
					studio && el( Button, { variant: 'secondary', href: link( AREA, 'studios', studio.id, show.id ) }, __( 'Edit this studio', 'autonewshost' ) ),
					studio && studio.can.edit && HAS_FAL && el( Button, { variant: 'secondary', href: link( 'fal', 'studio', studio.id, 'background' ) }, __( 'Choose from fal', 'autonewshost' ) ),
					el( Button, { variant: 'secondary', href: link( AREA, 'studios', 'assistent', show.id ) }, __( 'Create a studio', 'autonewshost' ) ),
					el( Button, { variant: 'tertiary', href: link( AREA, 'studios' ) }, __( 'All studios', 'autonewshost' ) )
				)
		);
	}

	/* The announcement of the station before and after each episode. */
	function Announcement( { show, onShow, format } ) {
		if ( without( format, 'announcement' ) ) {
			return null;
		}
		const { announcement: on, announcement_opening: opening, announcement_closing: closing, station_voice: voice } = show;
		return el(
			Part,
			{ title: __( 'Station announcement', 'autonewshost' ), state: on ? __( 'Switched on', 'autonewshost' ) : __( 'Switched off', 'autonewshost' ) },
			el(
				'p',
				{ className: 'anh-s-soft' },
				voice
					/* translators: %s: name of a voice. */
					? sprintf( __( 'The voice of the station speaks it: %s.', 'autonewshost' ), voice )
					: __( 'Without a voice of the service for the station the presenter speaks it. Without a voice service this server speaks it. A voice for the station is chosen in the station style.', 'autonewshost' )
			),
			el( 'p', { className: 'anh-s-soft' }, __( 'A video of the avatar service shows and speaks the announcement with the presenter. The AI disclosure is part of the opening announcement.', 'autonewshost' ) ),
			show.can.edit && el( Edit, {
				values: { announcement: on, announcement_opening: opening, announcement_closing: closing },
				fields: [
					{ name: 'announcement', label: __( 'Announce the station before and after each episode', 'autonewshost' ), type: 'checkbox', help: __( 'It applies to episodes written from now on.', 'autonewshost' ) },
					{ name: 'announcement_opening', label: __( 'Text at the beginning', 'autonewshost' ), type: 'textarea', help: __( 'Short, at most 300 characters. Empty: nothing at this end.', 'autonewshost' ) },
					{ name: 'announcement_closing', label: __( 'Text at the end', 'autonewshost' ), type: 'textarea' },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id, { ...values, announcement: Boolean( values.announcement ) } ) ),
			} )
		);
	}

	/* The visual style of new pictures. Saving only stores it. */
	function VisualStyle( { show, onShow, format } ) {
		const { data: choices, error, reload } = useData( REST + '/stile' );
		const title = __( 'Visual style', 'autonewshost' );
		const [ look, setLook ] = useState( { style: show.style, text: show.style_text } );
		const [ busy, run ] = useAction();
		useEffect( () => setLook( { style: show.style, text: show.style_text } ), [ show.style, show.style_text ] );
		if ( without( format, 'style' ) ) {
			return null;
		}
		if ( ! choices ) {
			return el( Part, { title, state: error ? error.message : __( 'Loading …', 'autonewshost' ) }, error && el( Failure, { error, retry: reload } ) );
		}
		const named = choices.find( ( choice ) => choice.id === show.style );
		const state = show.style === 'own'
			/* translators: %s: description of a visual style. */
			? sprintf( __( 'Own style: %s', 'autonewshost' ), show.style_text )
			: ( named ? named.name : __( 'No visual style', 'autonewshost' ) );
		return el(
			Part,
			{ title, state },
			show.can.edit && el( 'p', { className: 'anh-s-soft' }, __( 'It applies to new start pictures of this show, and to new pictures of its studio if you open the scenes from this show. Pictures that exist stay as they are; start pictures are marked as outdated. Saving orders nothing and costs nothing.', 'autonewshost' ) ),
			show.can.edit && el( StylePicker, { choices, ...look, onChange: setLook } ),
			show.can.edit && el(
				'div',
				{ className: 'anh-r-actions' },
				el( Action, { name: 'save', busy, variant: 'primary', onClick: () => run( 'save', async () => onShow( await post( '/' + show.id, { style: look.style, style_text: look.text } ) ), __( 'Saved.', 'autonewshost' ) ) }, __( 'Save', 'autonewshost' ) )
			)
		);
	}

	/* Whether the start pictures are complete. They have their own area. */
	function StartPictures( { show } ) {
		const { on, total, ready, stale, waits: held } = show.startbilder;
		const state = on
			? [
				/* translators: 1: number of pictures that are there, 2: number of pictures needed. */
				sprintf( __( '%1$d of %2$d ready', 'autonewshost' ), ready, total ),
				/* translators: %d: number of pictures. */
				...( stale ? [ sprintf( _n( '%d outdated', '%d outdated', stale, 'autonewshost' ), stale ) ] : [] ),
			].join( ' · ' )
			: __( 'Switched off', 'autonewshost' );
		return el(
			Part,
			{ title: __( 'Start pictures', 'autonewshost' ), state, open: held },
			el( 'p', { className: 'anh-s-soft' }, held ? __( 'The videos of this show wait until all pictures are there.', 'autonewshost' ) : __( 'Each presenter in each scene of the studio. The clips of the avatar service begin with these pictures.', 'autonewshost' ) ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', href: link( 'startbilder', show.id ) }, __( 'To the start pictures', 'autonewshost' ) ) )
		);
	}

	function Release( { show, onShow, format } ) {
		const same = __( 'As usual', 'autonewshost' );
		/* translators: %s: rating such as "Several sources". */
		const state = levels[ show.level ] + ' · ' + sprintf( __( 'at least: %s', 'autonewshost' ), ratings[ show.min_rating ] );
		return el(
			Part,
			{ title: __( 'Release', 'autonewshost' ), state },
			show.can.edit && ! show.can.release && el( 'p', { className: 'anh-s-soft' }, __( 'Only people who may approve episodes can change the release rules of a show.', 'autonewshost' ) ),
			show.can.release && show.level !== show.approval &&
				/* translators: %s: approval level. */
				el( 'p', { className: 'anh-r-note' }, sprintf( __( 'The newsroom is stricter than this show, so this counts: %s.', 'autonewshost' ), levels[ show.level ] ) ),
			show.can.release && el( Typed, {
				format,
				values: {
					approval: show.approval,
					min_rating: show.min_rating,
					include_contradictory: show.include_contradictory,
					include_unverifiable: show.include_unverifiable,
				},
				fields: [
					{ name: 'approval', label: __( 'Approval', 'autonewshost' ), type: 'select', options: options( levels ) },
					{ name: 'min_rating', label: __( 'Minimum rating', 'autonewshost' ), type: 'select', options: options( ratings ) },
					{ name: 'include_contradictory', label: __( 'Also use events with contradictory sources', 'autonewshost' ), type: 'checkbox' },
					{ name: 'include_unverifiable', label: __( 'Also use events that cannot be verified', 'autonewshost' ), type: 'checkbox' },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id, values ) ),
			} ),
			show.can.release && el(
				More,
				null,
				el( Edit, {
					values: {
						breaking_level: show.release.breaking_level,
						on_failure: show.release.on_failure,
						max_per_day: show.release.max_per_day,
						second_review: show.release.second_review,
					},
					fields: [
						{ name: 'breaking_level', label: __( 'Level for breaking news', 'autonewshost' ), type: 'select', options: options( levels, same ) },
						{ name: 'on_failure', label: __( 'If a rule fails', 'autonewshost' ), type: 'select', options: options( failures ) },
						{ name: 'max_per_day', label: __( 'Approved episodes per day at most', 'autonewshost' ), type: 'number', min: 0 },
						{ name: 'second_review', label: __( 'Another virtual staff member checks the text with the AI.', 'autonewshost' ), type: 'checkbox' },
					],
					onSave: async ( values ) => onShow( await post( '/' + show.id + '/freigaberegeln', values ) ),
				} )
			)
		);
	}

	function Channels( { show, onShow, format } ) {
		// A show type that publishes nowhere needs neither channels nor feeds.
		if ( without( format, 'channels' ) ) {
			return null;
		}
		const all = Object.keys( channels );
		const names = all.filter( ( key ) => show.channels.includes( key ) ).map( ( key ) => channels[ key ] );
		const chat = show.telegram && show.channels.includes( 'telegram' );
		return el(
			Part,
			{ title: __( 'Channels', 'autonewshost' ), state: names.length ? names.join( ', ' ) : __( 'None: episodes stay internal', 'autonewshost' ) },
			show.can.edit && el( Edit, {
				values: ticks( '', all, show.channels ),
				fields: all.map( ( key ) => ( { name: key, label: channels[ key ], type: 'checkbox' } ) ),
				onSave: async ( values ) => onShow( await post( '/' + show.id, { channels: ticked( '', all, values ) } ) ),
			} ),
			chat && el( Edit, {
				values: { chat: show.telegram.chat },
				fields: [
					{
						name: 'chat',
						label: __( 'Telegram chat of this show', 'autonewshost' ),
						help: show.telegram.default
							? ( show.telegram.default === 'newsroom'
								? __( 'Channel name such as @name, a numeric chat id or a link to a post in the channel. Empty: the chat of the newsroom.', 'autonewshost' )
								: __( 'Channel name such as @name, a numeric chat id or a link to a post in the channel. Empty: the default chat.', 'autonewshost' ) )
							: __( 'Channel name such as @name, a numeric chat id or a link to a post in the channel. There is no default chat, so nothing is sent without one.', 'autonewshost' ),
						after: ( value, onChange ) => el( TelegramTest, { path: REST + '/' + show.id + '/telegram/test', value, onChange } ),
					},
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/telegram', { chat: values.chat.trim() } ) ),
			} ),
			show.feeds && el( Copy, { label: __( 'Podcast feed', 'autonewshost' ), value: show.feeds.podcast } ),
			show.feeds && el( Copy, { label: __( 'Video feed', 'autonewshost' ), value: show.feeds.video } ),
			show.feeds && ! show.channels.includes( 'website' ) &&
				el( 'p', { className: 'anh-r-note' }, __( 'The feeds list episodes that are published on the website. Without the channel "Website" they stay empty.', 'autonewshost' ) )
		);
	}

	function Budget( { show, onShow } ) {
		const { limits } = show;
		if ( ! limits ) {
			return null;
		}
		const monthly = limits.max_month_usd !== null;
		const state = [
			/* translators: 1: spent, 2: limit, both in US dollars. */
			sprintf( __( 'today %1$s of %2$s USD', 'autonewshost' ), dollars( limits.spent_day_micro / 1e6 ), dollars( limits.max_cost_usd ) ),
			monthly
				/* translators: 1: spent, 2: limit, both in US dollars. */
				? sprintf( __( 'this month %1$s of %2$s USD', 'autonewshost' ), dollars( limits.spent_month_micro / 1e6 ), dollars( limits.max_month_usd ) )
				/* translators: %s: amount in US dollars. */
				: sprintf( __( 'this month %s USD', 'autonewshost' ), dollars( limits.spent_month_micro / 1e6 ) ),
			...( limits.reached ? [ __( 'limit reached', 'autonewshost' ) ] : [] ),
		].join( ' · ' );
		return el(
			Part,
			{ title: __( 'Budget', 'autonewshost' ), state },
			show.can.limit && el( Edit, {
				values: { max_cost_usd: limits.max_cost_usd, max_month_usd: monthly ? limits.max_month_usd : '' },
				fields: [
					{ name: 'max_cost_usd', label: __( 'Daily limit in USD', 'autonewshost' ), type: 'number', min: 0, step: 'any', required: true, help: __( 'A daily limit of 0 pauses the show.', 'autonewshost' ) },
					{ name: 'max_month_usd', label: __( 'Monthly limit in USD', 'autonewshost' ), type: 'number', min: 0, step: 'any', help: __( 'Empty means no monthly limit.', 'autonewshost' ) },
				],
				onSave: async ( values ) => onShow( await post( '/' + show.id + '/grenzen', values ) ),
			} )
		);
	}

	function Episodes( { show } ) {
		const [ page, setPage ] = useState( 1 );
		const episodes = useData( REST + '/folgen?per_page=10&show=' + show.id + '&page=' + page );
		let content = el( Loading );
		if ( episodes.error ) {
			content = el( Failure, { error: episodes.error, retry: episodes.reload } );
		} else if ( episodes.data ) {
			content = el( List, {
				label: __( 'Episodes', 'autonewshost' ),
				rows: episodes.data,
				href: ( episode ) => link( AREA, 'folgen', episode.id ),
				empty: __( 'No episodes yet.', 'autonewshost' ),
				page,
				pages: episodes.pages,
				onPage: setPage,
				columns: [
					{ key: 'planned_at', label: __( 'Episode', 'autonewshost' ), render: ( episode ) => when( episode.planned_at || episode.created_at ) },
					{ key: 'status_label', label: __( 'State', 'autonewshost' ) },
					{ key: 'url', label: __( 'Website', 'autonewshost' ), render: ( episode ) => ( episode.url ? el( 'a', { href: episode.url }, __( 'Published', 'autonewshost' ) ) : '–' ) },
				],
			} );
		}
		return el(
			Part,
			{ title: __( 'Episodes', 'autonewshost' ), state: episodes.data ? sprintf( /* translators: %d: number of episodes. */ _n( '%d episode', '%d episodes', episodes.total, 'autonewshost' ), episodes.total ) : '', open: true },
			content
		);
	}

	/*
	 * Settings of a show type. A part that comes with a format — spruch.js for "saying", wetter.js for
	 * "weather", heute-vor.js for "on_this_day" — hangs one block under the id of its format; this area
	 * and every later format stay as they are:
	 *
	 *   ( window.anhSendungenTypen = window.anhSendungenTypen || {} ).saying = function Saying( shared ) {
	 *           const { show, format, save, Part, Edit, useAction, post } = shared;
	 *           const [ busy, run ] = useAction();
	 *           return el( Part, { title: … , state: … }, el( Edit, { values: … , fields: [ … ], onSave: save } ) );
	 *   };
	 *
	 * The block is a component of its own, so it may use hooks; give it a name with a capital letter,
	 * because the lint rule for the hooks looks at it. It stands on the page of every show of that
	 * type, right below "Content", and gets:
	 *
	 *   show    the whole show as GET /sendungen/<id> returns it; show.can.edit tells whether the
	 *           person may change it, and the block may then show nothing
	 *   format  its entry from GET /sendungen/formate: id, label, duration, max_items, presenters,
	 *           focus, focus_optional, positions, roles, commentary, source, section, hidden
	 *   save( values )  stores fields of the show like the parts of this page: it posts them to the
	 *           show, puts the answer on the page and throws the message of the server on failure
	 *   Part, Edit, Action, useAction, post, notify  the building blocks of this page, so that the block
	 *           looks like the rest and needs nothing of its own
	 *
	 * A block that returns nothing shows nothing, so one block may serve several types. The part sets
	 * its block when it is loaded and this page reads it when it renders; the order of the scripts does
	 * not matter.
	 */
	function Show( { id, newsrooms } ) {
		const loaded = useData( REST + '/' + id );
		const formats = useData( REST + '/formate' );
		const [ saved, setSaved ] = useState( null );
		const [ busy, run ] = useAction();
		const show = saved || loaded.data;
		const newsroom = useData( show ? '/autonewshost/v1/redaktion/' + show.newsroom_id : '' );
		const error = loaded.error || formats.error;
		if ( error ) {
			return el( Failure, { error, retry: loaded.error ? loaded.reload : formats.reload } );
		}
		if ( ! show || ! formats.data ) {
			return el( Loading );
		}
		// The answer to a change is the whole show; without one it is loaded again.
		function onShow( next = null ) {
			setSaved( next );
			if ( ! next ) {
				loaded.reload();
			}
		}
		const format = formats.data.find( ( entry ) => entry.id === show.format ) || null;
		// The block that a part brought along for this show type (see the comment above).
		const ofType = ( window.anhSendungenTypen || {} )[ show.format ];
		const save = async ( values ) => onShow( await post( '/' + show.id, values ) );
		const props = { show, onShow };
		return el(
			Page,
			null,
			el(
				Header,
				{
					title: show.title,
					intro: show.active ? '' : __( 'This show is deactivated: no episodes are made.', 'autonewshost' ),
					back: { href: link( AREA ), label: __( 'All shows', 'autonewshost' ) },
				},
				show.can.edit &&
					el(
						Action,
						{
							name: 'status',
							busy,
							onClick: () => run( 'status', async () => onShow( await post( '/' + id + '/status', { active: ! show.active } ) ), show.active ? __( 'Show deactivated.', 'autonewshost' ) : __( 'Show activated.', 'autonewshost' ) ),
						},
						show.active ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' )
					),
				show.can.produce && show.active &&
					el(
						Action,
						{
							name: 'produce',
							busy,
							variant: 'primary',
							onClick: () => run( 'produce', async () => go( AREA, 'folgen', ( await post( '/' + id + '/folge' ) ).episode_id ), __( 'The episode has been requested.', 'autonewshost' ) ),
						},
						__( 'Make an episode now', 'autonewshost' )
					)
			),
			show.can.produce && el( WhoMakes, { makes: show.makes } ),
			// Both roles read here which model writes the texts and which ways the show goes; chosen
			// are both at their member in the team (issues 589 and 590).
			el(
				Part,
				{ title: __( 'Who writes the texts', 'autonewshost' ), state: show.writing ? show.writing.text : '' },
				el( SetAt, {
					member: show.writing ? show.writing.member : 0,
					show: show.id,
					kind: 'schreiben',
					label: __( 'Change at the script editor', 'autonewshost' ),
					none: __( 'This newsroom has no active member "Script editor": what "Connections" sets counts. Add the role in the team.', 'autonewshost' ),
				} )
			),
			el(
				Part,
				{ title: __( 'How the videos are made', 'autonewshost' ), state: show.ways_state ? show.ways_state.text : '' },
				el( SetAt, {
					member: show.ways_state ? show.ways_state.member : 0,
					show: show.id,
					kind: 'wege',
					label: __( 'Change at the production', 'autonewshost' ),
					none: __( 'This newsroom has no active member "Producer": the website\'s choice counts. Add the role in the team.', 'autonewshost' ),
				} )
			),
			el( Episodes, props ),
			el( Content, { ...props, formats: formats.data, format, newsroom: newsroom.data, newsrooms } ),
			// The settings that came with this show type (see the comment above).
			ofType ? el( ofType, { key: show.format, show, format, save, Part, Edit, Action, useAction, post, notify } ) : null,
			// A show of a type without news names the member who keeps its sources and its words.
			el( Specialist, { show, save } ),
			el( Times, { ...props, format } ),
			show.eilmeldung && el( Breaking, props ),
			// A show that stays ready chooses its people there.
			! ( show.eilmeldung && show.eilmeldung.on ) && el( Presenters, { ...props, formats: formats.data, format } ),
			show.videos && HAS_VIDEOS && el( OwnVideos, props ),
			el( Studio, { ...props, format } ),
			show.startbilder && el(
				Part,
				{
					title: __( 'Moderation in the picture', 'autonewshost' ),
					state: 'scene' === show.startbilder.in_picture ? __( 'In the scene', 'autonewshost' ) : __( 'Embedded', 'autonewshost' ),
				},
				el( InPicture, props )
			),
			el( Announcement, { ...props, format } ),
			el( VisualStyle, { ...props, format } ),
			HAS_START && show.can.edit && show.startbilder && el( StartPictures, props ),
			el( Release, { ...props, format } ),
			el( Channels, { ...props, format } ),
			el( Budget, props )
		);
	}

	/* Own videos as parts of a show or an episode. */

	const places = {
		start: __( 'At the very beginning', 'autonewshost' ),
		intro: __( 'After the greeting', 'autonewshost' ),
		headlines: __( 'After the headlines', 'autonewshost' ),
		close: __( 'Before the sign-off', 'autonewshost' ),
		end: __( 'At the very end', 'autonewshost' ),
	};
	/* translators: %d: position of a story in the show. */
	const placeText = ( place ) => places[ place ] || sprintf( __( 'After story %d', 'autonewshost' ), Number( place.replace( 'story_', '' ) ) );

	const fits = {
		pad: __( 'Show everything, with a border if needed', 'autonewshost' ),
		crop: __( 'Fill the picture, cut off what does not fit', 'autonewshost' ),
	};

	const clock = ( seconds ) => Math.floor( Math.round( seconds ) / 60 ) + ':' + String( Math.round( seconds ) % 60 ).padStart( 2, '0' );

	/* What is set for a video, in one line. */
	function videoText( video ) {
		return [
			video.end > 0
				/* translators: 1: start, 2: end of a part of a video, such as 0:05. */
				? sprintf( __( '%1$s to %2$s', 'autonewshost' ), clock( video.start ), clock( video.end ) )
				/* translators: %s: start of a part of a video, such as 0:05. */
				: sprintf( __( 'from %s to the end', 'autonewshost' ), clock( video.start ) ),
			/* translators: %d: volume in percent. */
			video.sound ? sprintf( __( 'sound at %d %%', 'autonewshost' ), video.volume ) : __( 'without sound', 'autonewshost' ),
			video.fit === 'crop' ? __( 'cut to fill the picture', 'autonewshost' ) : __( 'shown completely', 'autonewshost' ),
			video.missing === 'skip' ? __( 'left out if it cannot be used', 'autonewshost' ) : __( 'the episode waits if it cannot be used', 'autonewshost' ),
		].join( ' · ' );
	}

	/* Why a video cannot be used now, and what that means. */
	function VideoProblem( { problem } ) {
		return el(
			'p',
			{ className: 'anh-r-note is-error' },
			problem.message + ' ' + ( problem.missing === 'skip' ? __( 'It is left out until it can be used.', 'autonewshost' ) : __( 'The episode waits until it can be used.', 'autonewshost' ) ),
			HAS_VIDEOS && problem.reason !== 'anh_video_missing' && el( Fragment, null, ' ', el( 'a', { href: link( 'videos', problem.id ) }, __( 'Open the video', 'autonewshost' ) ) )
		);
	}

	/*
	 * Puts in or changes a video. `where` is the field that chooses the place, `limits` what is
	 * possible (Show\Videos::options()), `start` the video that is changed.
	 */
	function VideoFields( { newsroom, start, limits, where, submit, onSave, onCancel } ) {
		const videos = useData( '/autonewshost/v1/videos?newsroom=' + newsroom );
		const [ values, setValues ] = useState( () => ( {
			sound: true,
			volume: 100,
			fit: 'pad',
			...start,
			id: start ? String( start.id ) : '',
			start: start ? start.start : 0,
			end: start && start.end > 0 ? start.end : '',
			missing: limits.may_wait ? ( start || {} ).missing || 'wait' : 'skip',
			[ where.name ]: where.value,
		} ) );
		const chosen = useData( values.id && videos.data && videos.data.videos.some( ( video ) => String( video.id ) === values.id ) ? '/autonewshost/v1/videos/' + values.id : '' );
		if ( ! videos.data ) {
			return videos.error ? el( Failure, { error: videos.error, retry: videos.reload } ) : el( Loading );
		}
		const usable = videos.data.videos.filter( ( video ) => video.state === 'approved' || String( video.id ) === values.id );
		if ( ! usable.length && ! start ) {
			return el(
				'div',
				{ className: 'anh-s-write' },
				el( 'p', null, __( 'There is no approved video in this newsroom yet.', 'autonewshost' ) ),
				el(
					'div',
					{ className: 'anh-r-actions' },
					el( Button, { variant: 'secondary', href: link( 'videos' ) }, __( 'To the own videos', 'autonewshost' ) ),
					el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) )
				)
			);
		}
		const entry = chosen.data && ( chosen.data.versions.find( ( version ) => version.state === 'approved' ) || chosen.data.versions[ 0 ] );
		const length = entry ? Math.max( 0, ( Number( values.end ) || entry.seconds ) - ( Number( values.start ) || 0 ) ) : 0;
		const listed = usable.map( ( video ) => ( { value: String( video.id ), label: video.title + ' (' + clock( video.seconds ) + ')' } ) );
		if ( start && ! usable.some( ( video ) => video.id === start.id ) ) {
			// It was deleted; another one can take its place.
			listed.unshift( { value: String( start.id ), label: start.title } );
		}
		return el(
			'div',
			{ className: 'anh-s-write' },
			entry && entry.present && el( 'video', { key: entry.url, className: 'anh-s-media anh-s-reel', src: entry.url, controls: true, preload: 'metadata', playsInline: true, 'aria-label': chosen.data.title } ),
			limits.openhands && el(
				'p',
				{ className: 'anh-r-note' },
				limits.openhands === 'file'
					? __( 'If OpenHands makes the video of the episode, the whole file is transferred to its environment, because this server cannot cut out the chosen part without FFmpeg.', 'autonewshost' )
					: __( 'If OpenHands makes the video of the episode, the chosen part is transferred to its environment.', 'autonewshost' )
			),
			el( Form, {
				values,
				onChange: ( changed ) => setValues( ( before ) => ( { ...before, ...changed, ...( changed.id && changed.id !== before.id ? { start: 0, end: '' } : {} ) } ) ),
				submit,
				fields: [
					{ name: 'id', label: __( 'Video', 'autonewshost' ), type: 'select', required: true, options: [ ...( values.id ? [] : [ { value: '', label: __( 'Choose …', 'autonewshost' ) } ] ), ...listed ], help: __( 'Only approved videos can be chosen.', 'autonewshost' ) },
					{ name: where.name, label: __( 'Place', 'autonewshost' ), type: 'select', options: where.options, help: where.help },
					{ name: 'start', label: __( 'Start in seconds', 'autonewshost' ), type: 'number', min: 0, step: 'any' },
					{
						name: 'end',
						label: __( 'End in seconds', 'autonewshost' ),
						type: 'number',
						min: 0,
						step: 'any',
						/* translators: %d: number of seconds. */
						help: sprintf( __( 'Empty means until the end of the video. At most %d seconds at once.', 'autonewshost' ), limits.longest ),
						/* translators: %s: length, such as 0:20. */
						after: entry && el( 'p', { className: length > limits.longest + 0.1 || length < 1 ? 'anh-s-bad' : 'anh-s-soft' }, sprintf( __( 'Length in the episode: %s', 'autonewshost' ), clock( length ) ) ),
					},
					{ name: 'sound', label: __( 'With the sound of the video', 'autonewshost' ), type: 'checkbox' },
					...( values.sound ? [ { name: 'volume', label: __( 'Volume in percent', 'autonewshost' ), type: 'number', min: 1, max: limits.loudest, help: __( '100 is as loud as the voice.', 'autonewshost' ) } ] : [] ),
					{
						name: 'fit',
						label: __( 'Picture', 'autonewshost' ),
						type: 'select',
						options: options( fits ),
						after: values.fit === 'crop' && el( 'p', { className: 'anh-r-note' }, __( 'What stands at the edge of the video can be cut off, also a label such as “made with AI”. Check that before you use it.', 'autonewshost' ) ),
					},
					...( limits.may_wait ? [ {
						name: 'missing',
						label: __( 'If the video cannot be used', 'autonewshost' ),
						type: 'select',
						options: options( { wait: __( 'The episode waits', 'autonewshost' ), skip: __( 'The episode is made without it', 'autonewshost' ) } ),
						help: __( 'For example because its approval was withdrawn. You always see the reason.', 'autonewshost' ),
					} ] : [] ),
				],
				onSave: ( all ) => onSave( {
					id: Number( all.id ),
					start: Number( all.start ) || 0,
					end: Number( all.end ) || 0,
					sound: Boolean( all.sound ),
					volume: Number( all.volume ) || 100,
					fit: all.fit,
					missing: all.missing,
				}, all[ where.name ] ),
			} ),
			el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'tertiary', onClick: onCancel }, __( 'Cancel', 'autonewshost' ) ) )
		);
	}

	/* Own videos in every episode of a show. */
	function OwnVideos( { show, onShow } ) {
		const { list: stored, problems, ...limits } = show.videos;
		// Index of the video that is changed, -1 for a new one.
		const [ open, setOpen ] = useState( null );
		const [ busy, run ] = useAction();
		const rank = ( video ) => limits.places.indexOf( video.place );
		const list = [ ...stored ].sort( ( a, b ) => rank( a ) - rank( b ) );
		const waiting = problems.filter( ( problem ) => problem.missing === 'wait' ).length;
		const state = [
			/* translators: %d: number of videos. */
			list.length ? sprintf( _n( '%d in every episode', '%d in every episode', list.length, 'autonewshost' ), list.length ) : __( 'No videos', 'autonewshost' ),
			...( problems.length ? [ waiting ? __( 'new episodes wait', 'autonewshost' ) : __( 'not all can be used', 'autonewshost' ) ] : [] ),
		].join( ' · ' );
		const save = async ( videos ) => {
			onShow( await post( '/' + show.id + '/videos', { videos } ) );
			setOpen( null );
		};
		const act = ( name, videos, text ) => run( name, () => save( videos ), text );
		const swap = ( index ) => list.map( ( video, at ) => ( { [ index ]: list[ index + 1 ], [ index + 1 ]: list[ index ] } )[ at ] || video );
		const form = ( index ) => el( VideoFields, {
			key: index,
			newsroom: show.newsroom_id,
			limits,
			start: list[ index ],
			where: {
				name: 'place',
				value: list[ index ] ? list[ index ].place : 'intro',
				options: limits.places.map( ( place ) => ( { value: place, label: placeText( place ) } ) ),
				help: __( 'If an episode does not have this place, the next one before it counts. The episode tells you so.', 'autonewshost' ),
			},
			submit: list[ index ] ? __( 'Save', 'autonewshost' ) : __( 'Add video', 'autonewshost' ),
			onSave: ( video, place ) => save( list[ index ] ? list.map( ( entry, at ) => ( at === index ? { ...video, place } : entry ) ) : [ ...list, { ...video, place } ] ),
			onCancel: () => setOpen( null ),
		} );
		return el(
			Part,
			{ title: __( 'Own videos', 'autonewshost' ), state, open: problems.length > 0 },
			problems.map( ( problem, index ) => el( VideoProblem, { key: index, problem } ) ),
			el( 'p', { className: 'anh-s-soft' }, __( 'They run in every new episode. An own video is never evidence for a story, and its source is shown in the picture.', 'autonewshost' ) ),
			list.length > 0 && el(
				'ol',
				{ className: 'anh-s-script' },
				list.map( ( video, index ) => el(
					'li',
					{ key: index },
					el( 'strong', null, placeText( video.place ) ),
					el( 'p', null, video.title ),
					el( 'span', { className: 'anh-s-soft' }, videoText( video ) ),
					open === index && form( index ),
					show.can.edit && open === null && el(
						'div',
						{ className: 'anh-r-actions' },
						el( Button, { variant: 'secondary', onClick: () => setOpen( index ) }, __( 'Change', 'autonewshost' ) ),
						list[ index + 1 ] && list[ index + 1 ].place === video.place && el( Action, { name: 'move' + index, busy, onClick: () => act( 'move' + index, swap( index ), __( 'Saved.', 'autonewshost' ) ) }, __( 'Swap with the next one', 'autonewshost' ) ),
						el( Action, { name: 'remove' + index, busy, variant: 'tertiary', destructive: true, onClick: () => act( 'remove' + index, list.filter( ( entry, at ) => at !== index ), __( 'Removed.', 'autonewshost' ) ) }, __( 'Remove', 'autonewshost' ) )
					)
				) )
			),
			open === -1 && form( -1 ),
			show.can.edit && open === null && ( list.length < limits.most
				? el( 'div', { className: 'anh-r-actions' }, el( Button, { variant: 'secondary', onClick: () => setOpen( -1 ) }, __( 'Add own video', 'autonewshost' ) ) )
				/* translators: %d: number of videos. */
				: el( 'p', { className: 'anh-s-soft' }, sprintf( __( 'At most %d own videos are possible.', 'autonewshost' ), limits.most ) ) )
		);
	}

	/* What the page of an episode takes from here. */
	window.anhSendung = { places, placeText, videoText, VideoProblem, VideoFields, Show };

}( window.wp, window.anhRedaktion ) );
