/*
 * "On this day": settings of one show of this type, the events of its day, their source and their
 * release. An area of the newsroom workspace.
 *
 *   GET  /heute-vor/<show>             settings, the offer and what the collection holds
 *   POST /heute-vor/<show>             saves the settings
 *   GET  /heute-vor/<show>/vorrat      the events of the day, 300 at most
 *   POST /heute-vor/<show>/tag         reads the day article now and checks its first events
 *   POST /heute-vor/ereignis/<id>      releases an event, takes the release back, blocks it or
 *                                      writes its wording
 *
 * Only a person releases an event. The number of years is calculated on the server, and the server
 * refuses a script whose event nobody released, whatever the page sends.
 */
( function ( wp, api ) {
        const { createElement: el, Fragment, useEffect, useState } = wp.element;
        const { Button, CheckboxControl, SelectControl, TextControl, TextareaControl } = wp.components;
        const { __, sprintf } = wp.i18n;

        const AREA = 'heute-vor';
        const REST = '/autonewshost/v1/heute-vor';
        const SHOWS = '/autonewshost/v1/sendungen?per_page=100';
        const KIND = 'on_this_day';

        const CSS = `
.anh-otd-list { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.anh-otd-row { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 10px; padding: 12px; border: 1px solid var(--field, #7d8d9d); border-radius: 12px; background: var(--surface, #fff); }
.anh-otd-row > div { flex: 1 1 320px; min-width: 0; }
.anh-otd-row p { margin: 0; line-height: 1.4; overflow-wrap: anywhere; }
.anh-otd-row small { display: block; margin-top: 4px; color: var(--ink-soft, #4b5d70); font-size: 14px; }
.anh-otd-row.is-blocked { opacity: .7; }
.anh-otd-tag { display: inline-block; margin-right: 6px; padding: 1px 8px; border-radius: 999px; background: var(--soft, #edf1f5); color: var(--ink-soft, #4b5d70); font-size: 13px; }
.anh-otd-years { font-weight: 600; }
.anh-otd-wait { padding: 10px 12px; border-left: 4px solid var(--warn, #a86b00); background: var(--soft, #edf1f5); }
.anh-otd-fail { padding: 10px 12px; border-left: 4px solid var(--err, #a30000); background: var(--soft, #edf1f5); }
`;

        /* Whether the app has the area "sendungen", where the shows are made. */
        const HAS_SHOWS = ( window.anhRedaktionSettings.areas || [] ).some( ( area ) => area.key === 'sendungen' );

        function when( at ) {
                if ( ! at ) {
                        return __( 'Never', 'autonewshost' );
                }
                return new Date( at * 1000 ).toLocaleDateString( undefined, { dateStyle: 'medium' } );
        }

        /* A card of the page that can be opened and closed. */
        function Section( { title, state, open, children } ) {
                return el(
                        'details',
                        { className: 'anh-s-card', open },
                        el( 'summary', { className: 'anh-s-head' }, el( 'h2', { key: 'title' }, title ), state && el( 'span', { key: 'state' }, state ) ),
                        el( 'div', { className: 'anh-s-body' }, children )
                );
        }

        /* The settings of one show, as a form. */
        function Settings( { id, loaded, reload } ) {
                const settings = loaded.data.settings;
                const offer = loaded.data.offer;
                const [ values, setValues ] = useState( settings );
                const [ busy, setBusy ] = useState( false );
                const edit = loaded.data.can.edit;

                useEffect( () => setValues( settings ), [ loaded ] );

                const change = ( name, value ) => setValues( { ...values, [ name ]: value } );

                async function save() {
                        setBusy( true );
                        try {
                                await wp.apiFetch( { path: REST + '/' + id, method: 'POST', data: values } );
                                api.notify( __( 'Saved.', 'autonewshost' ) );
                                reload();
                        } catch ( error ) {
                                api.notify( error.message || __( 'Not saved.', 'autonewshost' ), 'error' );
                        } finally {
                                setBusy( false );
                        }
                }

                const tone = offer.tones.find( ( entry ) => entry.id === values.tone );

                return el(
                        Section,
                        { title: __( 'Settings of this show', 'autonewshost' ), open: true },
                        el( SelectControl, {
                                label: __( 'War, attacks and disasters', 'autonewshost' ),
                                help: tone ? tone.help : '',
                                value: values.tone,
                                disabled: ! edit,
                                options: offer.tones.map( ( entry ) => ( { value: entry.id, label: entry.label } ) ),
                                onChange: ( value ) => change( 'tone', value ),
                                __nextHasNoMarginBottom: true,
                        } ),
                        el( TextControl, {
                                type: 'number',
                                min: 1,
                                max: 100,
                                label: __( 'Years an event stays out after it ran', 'autonewshost' ),
                                help: __( 'Never twice on one day. A round anniversary is suggested first.', 'autonewshost' ),
                                value: String( values.repeat_years ),
                                disabled: ! edit,
                                onChange: ( value ) => change( 'repeat_years', Number( value ) ),
                                __nextHasNoMarginBottom: true,
                        } ),
                        el( CheckboxControl, {
                                label: __( 'A model suggests the events and words the text', 'autonewshost' ),
                                help: __( 'The model chooses only events of the day article and may not name a year. Its text waits here until a person releases it. Without a model, a person writes the text.', 'autonewshost' ),
                                checked: Boolean( values.ai ),
                                disabled: ! edit,
                                onChange: ( value ) => change( 'ai', value ),
                                __nextHasNoMarginBottom: true,
                        } ),
                        edit &&
                                el(
                                        'p',
                                        { className: 'anh-f-actions' },
                                        el( Button, { variant: 'primary', onClick: save, isBusy: busy, disabled: busy }, __( 'Save settings', 'autonewshost' ) )
                                ),
                        ! edit && el( 'p', { className: 'anh-f-help' }, __( 'You may look at these settings, but not change them.', 'autonewshost' ) )
                );
        }

        /* One event of the day, with its source, its rights and its release. */
        function Row( { row, can, onChanged } ) {
                const [ busy, setBusy ] = useState( false );
                const [ text, setText ] = useState( row.text || '' );
                const [ writing, setWriting ] = useState( false );

                async function send( data ) {
                        setBusy( true );
                        try {
                                await wp.apiFetch( { path: REST + '/ereignis/' + row.id, method: 'POST', data } );
                                api.notify( data.approved === false ? __( 'Taken back.', 'autonewshost' ) : __( 'Saved.', 'autonewshost' ) );
                                onChanged();
                                return true;
                        } catch ( error ) {
                                api.notify( error.message || __( 'Not changed.', 'autonewshost' ), 'error' );
                                return false;
                        } finally {
                                setBusy( false );
                        }
                }

                return el(
                        'li',
                        { className: 'anh-otd-row' + ( row.blocked ? ' is-blocked' : '' ) },
                        el(
                                'div',
                                null,
                                el(
                                        'p',
                                        null,
                                        el( 'span', { className: 'anh-otd-tag' }, row.section || __( 'Event', 'autonewshost' ) ),
                                        el( 'span', { className: 'anh-otd-years' }, sprintf( /* translators: %d: number of years. */ __( '%d years ago', 'autonewshost' ), row.years ) ),
                                        ' · ',
                                        row.url
                                                ? el( 'a', { href: row.url, target: '_blank', rel: 'noreferrer' }, row.article || row.url )
                                                : __( 'no article', 'autonewshost' )
                                ),
                                el( 'p', null, row.headline ),
                                row.sensitive && el( 'small', null, __( 'War, an attack or a disaster: told plainly or left out, as the setting says.', 'autonewshost' ) ),
                                el(
                                        'small',
                                        null,
                                        sprintf(
                                                /* translators: 1: rights note, 2: when the event last ran. */
                                                __( 'Source and rights: %1$s · Last on air: %2$s', 'autonewshost' ),
                                                row.rights || '–',
                                                when( row.used_at )
                                        )
                                ),
                                row.text && el( 'p', null, el( 'em', null, row.text ) ),
                                writing &&
                                        el( TextareaControl, {
                                                label: __( 'Wording of this event', 'autonewshost' ),
                                                help: __( 'Your own words, no sentence from Wikipedia and no year: the number of years is calculated.', 'autonewshost' ),
                                                value: text,
                                                disabled: ! can || busy,
                                                onChange: setText,
                                                rows: 4,
                                                __nextHasNoMarginBottom: true,
                                        } )
                        ),
                        can &&
                                el(
                                        Fragment,
                                        null,
                                        row.approved
                                                ? el( Button, { variant: 'secondary', isBusy: busy, disabled: busy, onClick: () => send( { approved: false } ) }, __( 'Take the release back', 'autonewshost' ) )
                                                : el( Button, { variant: 'primary', isBusy: busy, disabled: busy, onClick: () => send( { approved: true } ) }, __( 'Release', 'autonewshost' ) ),
                                        el(
                                                Button,
                                                {
                                                        variant: 'tertiary',
                                                        isBusy: busy,
                                                        disabled: busy,
                                                        onClick: () => {
                                                                if ( ! writing ) {
                                                                        setWriting( true );
                                                                        return;
                                                                }
                                                                send( { text } ).then( ( ok ) => {
                                                                        if ( ok ) {
                                                                                setWriting( false );
                                                                        }
                                                                } );
                                                        },
                                                },
                                                writing ? __( 'Save wording', 'autonewshost' ) : __( 'Write the wording', 'autonewshost' )
                                        ),
                                        el(
                                                Button,
                                                { variant: 'tertiary', isDestructive: ! row.blocked, isBusy: busy, disabled: busy, onClick: () => send( { blocked: ! row.blocked } ) },
                                                row.blocked ? __( 'Use again', 'autonewshost' ) : __( 'Take out of use', 'autonewshost' )
                                        )
                                )
                );
        }

        /* The events of the day: the source, the fetch and the release. */
        function Day( { id, loaded } ) {
                const day = api.useData( REST + '/' + id + '/vorrat' );
                const [ busy, setBusy ] = useState( false );
                const [ failure, setFailure ] = useState( '' );
                const [ read, setRead ] = useState( null );

                if ( day.loading && ! day.data ) {
                        return el( api.Loading );
                }
                if ( day.error ) {
                        return el( api.Failure, { error: day.error, retry: day.reload } );
                }
                const can = loaded.data.can.edit;
                const rows = day.data.events || [];
                const source = loaded.data.offer.source;

                async function fetch() {
                        setBusy( true );
                        setFailure( '' );
                        try {
                                const answer = await wp.apiFetch( { path: REST + '/' + id + '/tag', method: 'POST' } );
                                setRead( answer.read || null );
                                api.notify( sprintf( /* translators: %d: number of events read. */ __( '%d events read.', 'autonewshost' ), ( answer.read && answer.read.events ) || 0 ) );
                                day.reload();
                        } catch ( error ) {
                                setFailure( error.message || __( 'The day article could not be read.', 'autonewshost' ) );
                        } finally {
                                setBusy( false );
                        }
                }

                return el(
                        Section,
                        { title: __( 'Events of this day', 'autonewshost' ), state: sprintf( /* translators: %d: number of events. */ __( '%d events', 'autonewshost' ), day.data.total ), open: true },
                        el(
                                'p',
                                null,
                                __( 'Source:', 'autonewshost' ),
                                ' ',
                                el( 'a', { href: day.data.day.url, target: '_blank', rel: 'noreferrer' }, sprintf( /* translators: %s: title of the day article. */ __( 'Wikipedia, %s', 'autonewshost' ), day.data.day.title ) ),
                                ' · ',
                                el( 'span', null, source.rights )
                        ),
                        el(
                                'p',
                                null,
                                el( Button, { variant: 'secondary', onClick: fetch, isBusy: busy, disabled: busy || ! can }, __( 'Read the day article now', 'autonewshost' ) ),
                                ' ',
                                read && sprintf( /* translators: 1: events read, 2: events new. */ __( '%1$d events read, %2$d new.', 'autonewshost' ), read.events, read.added )
                        ),
                        failure && el( 'p', { className: 'anh-otd-fail', role: 'alert' }, failure ),
                        day.data.waiting > 0 &&
                                el(
                                        'p',
                                        { className: 'anh-otd-wait' },
                                        sprintf(
                                                /* translators: %d: number of events that wait for a person. */
                                                __( '%d events wait for a person to release them.', 'autonewshost' ),
                                                day.data.waiting
                                        )
                                ),
                        rows.length === 0 && el( 'p', null, __( 'No event of this day in the collection yet.', 'autonewshost' ) ),
                        rows.length > 0 &&
                                el(
                                        'ul',
                                        { className: 'anh-otd-list' },
                                        rows.map( ( row ) => el( Row, { key: row.id, row, can, onChanged: day.reload } ) )
                                )
                );
        }

        /* What the last episode of this show told. */
        function Last( { loaded } ) {
                const used = loaded.data.stock.used;
                if ( ! used.id ) {
                        return null;
                }
                return el(
                        'p',
                        null,
                        sprintf(
                                /* translators: 1: when it ran, 2: whether a model worded it. */
                                __( 'Last on air: %1$s · Wording: %2$s', 'autonewshost' ),
                                when( used.at ),
                                used.ai ? __( 'a model, released by a person', 'autonewshost' ) : __( 'a person', 'autonewshost' )
                        )
                );
        }

        function Show( { id } ) {
                const loaded = api.useData( REST + '/' + id );

                if ( loaded.loading && ! loaded.data ) {
                        return el( api.Loading );
                }
                if ( loaded.error ) {
                        return el( api.Failure, { error: loaded.error, retry: loaded.reload } );
                }
                return el(
                        Fragment,
                        null,
                        el( api.Header, { title: loaded.data.show.title, intro: __( 'One event that happened on this day in an earlier year, with its article and its rights, released by a person.', 'autonewshost' ) } ),
                        el( 'style', null, CSS ),
                        el( Last, { loaded } ),
                        el( Settings, { id, loaded, reload: loaded.reload } ),
                        el( Day, { id, loaded } )
                );
        }

        /* The shows of this type; every other show type is not ours. */
        function List( { newsroom } ) {
                const shows = api.useData( SHOWS + '&newsroom=' + newsroom );

                if ( shows.loading && ! shows.data ) {
                        return el( api.Loading );
                }
                if ( shows.error ) {
                        return el( api.Failure, { error: shows.error, retry: shows.reload } );
                }
                const mine = ( shows.data || [] ).filter( ( show ) => show.format === KIND );
                return el(
                        Fragment,
                        null,
                        el( api.Header, {
                                title: __( 'On this day', 'autonewshost' ),
                                intro: __( 'A show type without news: one event of the day per episode, from the day article of Wikipedia, with its source and its rights, released by a person.', 'autonewshost' ),
                        } ),
                        el( 'style', null, CSS ),
                        mine.length === 0 &&
                                el(
                                        'p',
                                        null,
                                        __( 'No show of this type yet.', 'autonewshost' ),
                                        ' ',
                                        HAS_SHOWS && api.link( 'sendungen', 'neu' ) && el( Button, { variant: 'primary', href: api.link( 'sendungen', 'neu' ) }, __( 'Add show', 'autonewshost' ) )
                                ),
                        mine.length > 0 &&
                                el( api.List, {
                                        label: __( 'Shows with events of the day', 'autonewshost' ),
                                        rows: mine,
                                        href: ( show ) => api.link( AREA, show.id ),
                                        columns: [
                                                { key: 'title', label: __( 'Title', 'autonewshost' ) },
                                                { key: 'active', label: __( 'State', 'autonewshost' ), render: ( show ) => ( show.active ? __( 'Active', 'autonewshost' ) : __( 'Deactivated', 'autonewshost' ) ) },
                                        ],
                                } )
                );
        }

        function Area( { newsroom, path } ) {
                const id = Number( path[ 0 ] || 0 );
                return id > 0 ? el( Show, { id } ) : el( List, { newsroom } );
        }

        api.register( AREA, Area );
}( window.wp, window.anhRedaktion ) );
