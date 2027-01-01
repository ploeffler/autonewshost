/*
 * The common picture import: several pictures or one ZIP, checked, matched to fixed names,
 * previewed, and only then taken into the media library.
 *
 *   window.anhBildImport.Import( { group, targets, source, rights, ownFields, onTaken, onClose } )
 *     group     'studio' or 'person', see Import\Targets
 *     targets   optional: the places of the caller, as [ 'desk', ... ] or [ { key, label } ];
 *               without it the places of the server are shown
 *     ownFields false when the caller asks for the source and the rights itself; then only its
 *               values count, and the import shows no fields of its own
 *     onTaken   awaited after taking over, with [ { target, id, name, url, source, rights } ];
 *               only when it is done are the pictures in their place, and only then does the
 *               import say that it worked. A failed call leaves the pictures in the media
 *               library, and the import offers to put them in their place without a new upload.
 *
 * Whoever offers the import only has to render the component, for example in a scene of a
 * studio or in the page of a person; the routes live under /autonewshost/v1/bilder/import.
 */
( function ( wp, api ) {
        const { createElement: el, Fragment, useEffect, useMemo, useState } = wp.element;
        const { Button, SelectControl, TextControl } = wp.components;
        const { __, sprintf } = wp.i18n;
        const { Failure, notify } = api;

        const REST = '/autonewshost/v1/bilder/import';
        const MIME = 'image/png,image/jpeg,image/webp';
        const MAX_FILES = 40;

        const CSS = `
.anh-i { display: flex; flex-direction: column; gap: 18px; max-width: 900px; }
.anh-i > * { max-width: 100%; }
.anh-i-step { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; color: var(--ink-soft); }
.anh-i-step strong { color: var(--ink); }
.anh-i-fields { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
.anh-i input[type="file"] { max-width: 100%; min-height: 44px; font: inherit; }
.anh-i-list { display: flex; flex-direction: column; gap: 14px; margin: 0; padding: 0; list-style: none; }
.anh-i-item { display: grid; gap: 12px; grid-template-columns: 132px 1fr; align-items: start; padding: 12px; border: 1px solid var(--line); border-radius: 14px; }
.anh-i-item img, .anh-i-none { display: block; width: 132px; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 10px; background: var(--paper, #edf1f5); }
.anh-i-none { display: flex; align-items: center; justify-content: center; color: var(--ink-soft); font-size: 13px; text-align: center; }
.anh-i-text { display: flex; flex-direction: column; gap: 8px; min-width: 0; overflow-wrap: anywhere; }
.anh-i-name { font-weight: 600; }
.anh-i-soft { color: var(--ink-soft); }
.anh-i-note { color: #5b3f00; }
.anh-i .components-base-control__label { font-size: 15px !important; font-weight: 600 !important; text-transform: none !important; }
.anh-i .components-select-control select { min-height: 44px !important; font-size: 16px !important; }
.anh-i-box { display: flex; flex-direction: column; gap: 10px; padding: 12px 14px; border-radius: 12px; background: var(--soft, #edf1f5); overflow-wrap: anywhere; }
.anh-i-box ul { margin: 0; padding-left: 20px; }
.anh-i-details > summary { min-height: 44px; display: flex; align-items: center; color: var(--link); font-weight: 600; cursor: pointer; }
.anh-i-details > summary::before { content: "+"; flex: none; width: 20px; }
.anh-i-details[open] > summary::before { content: "–"; }
@media (max-width: 782px) {
        .anh-i-item { grid-template-columns: 1fr; }
        .anh-i-item img, .anh-i-none { width: 100%; }
}
`;

        const MB = ( bytes ) => sprintf( __( '%s MB', 'autonewshost' ), ( bytes / 1048576 ).toFixed( 1 ) );

        /* The places the server offers, plus the ones the caller names. */
        function places( targets, server ) {
                const all = server || {};
                const own = ( targets || [] ).map( ( target ) => ( typeof target === 'string' ? { key: target } : target ) );
                if ( own.length ) {
                        return own.map( ( target ) => ( {
                                key: target.key,
                                label: target.label || all[ target.key ] || target.key,
                        } ) );
                }
                return Object.keys( all ).map( ( key ) => ( { key, label: all[ key ] || key } ) );
        }

        function Import( { group, targets, source = '', rights = '', ownFields = true, onTaken, onClose } ) {
                const [ pictures, setPictures ] = useState( [] );
                const [ archive, setArchive ] = useState( null );
                const [ own, setOwn ] = useState( { source, rights } );
                // With ownFields false the caller holds the values, so they follow it as it changes them.
                const fields = ownFields ? own : { source: source || '', rights: rights || '' };
                const [ answer, setAnswer ] = useState( null );
                const [ choices, setChoices ] = useState( {} );
                const [ errors, setErrors ] = useState( [] );
                const [ busy, setBusy ] = useState( '' );
                const [ failed, setFailed ] = useState( null );
                const [ taken, setTaken ] = useState( [] );
                const [ unsaved, setUnsaved ] = useState( false );

                function changeField( name ) {
                        return ( value ) => {
                                if ( ownFields ) {
                                        setOwn( ( current ) => ( { ...current, [ name ]: value } ) );
                                }
                        };
                }

                /* Pictures are shown from the browser itself, not from the server. */
                const previews = useMemo( () => {
                        const urls = {};
                        pictures.forEach( ( file ) => {
                                urls[ file.name ] = URL.createObjectURL( file );
                        } );
                        return urls;
                }, [ pictures ] );
                useEffect( () => () => Object.keys( previews ).forEach( ( name ) => URL.revokeObjectURL( previews[ name ] ) ), [ previews ] );

                const offers = places( targets, ( answer && answer.targets ) || {} );
                const chosen = Object.keys( choices ).filter( ( key ) => choices[ key ].target );

                function choose( selected ) {
                        const files = Array.from( selected || [] ).filter( ( file ) => file.type.startsWith( 'image/' ) );
                        setPictures( files.slice( 0, MAX_FILES ) );
                        setArchive( null );
                        setAnswer( null );
                        setTaken( [] );
                        setChoices( {} );
                        setFailed( null );
                        setErrors(
                                files.length > MAX_FILES
                                        ? [ sprintf( __( 'At most %d pictures at once. The selection was shortened.', 'autonewshost' ), MAX_FILES ) ]
                                        : []
                        );
                }

                async function send() {
                        const form = new FormData();
                        form.append( 'group', group );
                        form.append( 'source', fields.source );
                        form.append( 'rights', fields.rights );
                        pictures.forEach( ( file ) => form.append( 'files[]', file ) );
                        if ( archive ) {
                                form.append( 'archive', archive );
                        }
                        setBusy( 'upload' );
                        setFailed( null );
                        try {
                                const data = await wp.apiFetch( { path: REST, method: 'POST', body: form } );
                                const start = {};
                                ( data.files || [] ).forEach( ( file ) => {
                                        start[ file.key ] = { target: file.target || '', source: '', rights: '' };
                                } );
                                setChoices( start );
                                setErrors( data.errors || [] );
                                setAnswer( data );
                        } catch ( error ) {
                                setFailed( error );
                        } finally {
                                setBusy( '' );
                        }
                }

                /* Hands the pictures to the caller; without one they are only in the media library. */
                async function handOver( files ) {
                        if ( ! files.length || ! onTaken ) {
                                return;
                        }
                        await onTaken( files );
                }

                async function take() {
                        setBusy( 'take' );
                        setFailed( null );
                        let files = [];
                        try {
                                const choicesToSend = {};
                                Object.keys( choices ).forEach( ( key ) => {
                                        choicesToSend[ key ] = {
                                                target: choices[ key ].target,
                                                source: choices[ key ].source,
                                                rights: choices[ key ].rights,
                                        };
                                } );
                                const data = await wp.apiFetch( {
                                        path: REST + '/' + answer.token + '/uebernehmen',
                                        method: 'POST',
                                        data: { files: choicesToSend, source: fields.source, rights: fields.rights },
                                } );
                                const left = data.left || [];
                                const rest = {};
                                left.forEach( ( file ) => {
                                        rest[ file.key ] = { target: file.target || '', source: '', rights: '' };
                                } );
                                files = data.files || [];
                                setTaken( files );
                                setErrors( data.errors || [] );
                                setAnswer( left.length ? ( current ) => ( { ...current, files: left } ) : null );
                                setChoices( rest );
                                if ( ! left.length ) {
                                        setPictures( [] );
                                        setArchive( null );
                                }
                                // What the server answered for each picture is what its place needs.
                                await handOver( files );
                                setUnsaved( false );
                                if ( files.length && ! onTaken ) {
                                        notify( sprintf( __( '%d pictures taken over.', 'autonewshost' ), files.length ) );
                                }
                        } catch ( error ) {
                                setFailed( error );
                                setUnsaved( files.length > 0 );
                        } finally {
                                setBusy( '' );
                        }
                }

                /* The pictures are in the media library already; only their place is missing. */
                async function handOverAgain() {
                        setBusy( 'again' );
                        setFailed( null );
                        try {
                                await handOver( taken );
                                setUnsaved( false );
                        } catch ( error ) {
                                setFailed( error );
                        } finally {
                                setBusy( '' );
                        }
                }

                async function drop() {
                        setBusy( 'drop' );
                        try {
                                if ( answer && answer.token ) {
                                        await wp.apiFetch( { path: REST + '/' + answer.token + '/verwerfen', method: 'POST' } );
                                }
                                setPictures( [] );
                                setArchive( null );
                                setAnswer( null );
                                setTaken( [] );
                                setErrors( [] );
                                setChoices( {} );
                                if ( onClose ) {
                                        onClose();
                                }
                        } catch ( error ) {
                                setFailed( error );
                        } finally {
                                setBusy( '' );
                        }
                }

                function item( file ) {
                        const choice = choices[ file.key ] || { target: '', source: '', rights: '' };
                        const preview = previews[ file.name ];
                        return el(
                                'li',
                                { key: file.key, className: 'anh-i-item' },
                                preview
                                        ? el( 'img', { src: preview, alt: file.name, loading: 'lazy' } )
                                        : el( 'span', { className: 'anh-i-none' }, __( 'No preview', 'autonewshost' ) ),
                                el(
                                        'div',
                                        { className: 'anh-i-text' },
                                        el( 'span', { className: 'anh-i-name' }, file.name ),
                                        el( 'span', { className: 'anh-i-soft' }, MB( file.size ) ),
                                        el( SelectControl, {
                                                label: __( 'Place', 'autonewshost' ),
                                                value: choice.target,
                                                options: [ { value: '', label: __( 'Not assigned', 'autonewshost' ) } ].concat(
                                                        offers.map( ( place ) => ( {
                                                                value: place.key,
                                                                label: place.label === place.key ? place.key : place.label + ' (' + place.key + ')',
                                                        } ) )
                                                ),
                                                onChange: ( target ) =>
                                                        setChoices( ( current ) => ( { ...current, [ file.key ]: { ...choice, target } } ) ),
                                        } ),
                                        file.note ? el( 'span', { className: 'anh-i-note' }, file.note ) : null,
                                        el(
                                                'details',
                                                { className: 'anh-i-details' },
                                                el( 'summary', null, __( 'Own source and rights', 'autonewshost' ) ),
                                                el( TextControl, {
                                                        label: __( 'Source', 'autonewshost' ),
                                                        value: choice.source,
                                                        placeholder: fields.source,
                                                        onChange: ( value ) =>
                                                                setChoices( ( current ) => ( { ...current, [ file.key ]: { ...choice, source: value } } ) ),
                                                } ),
                                                el( TextControl, {
                                                        label: __( 'Rights of use', 'autonewshost' ),
                                                        value: choice.rights,
                                                        placeholder: fields.rights,
                                                        onChange: ( value ) =>
                                                                setChoices( ( current ) => ( { ...current, [ file.key ]: { ...choice, rights: value } } ) ),
                                                } )
                                        )
                                )
                        );
                }

                return el(
                        'div',
                        { className: 'anh-i' },
                        el( 'style', null, CSS ),
                        el(
                                'div',
                                { className: 'anh-i-step' },
                                el( 'strong', null, __( 'Pictures', 'autonewshost' ) ),
                                el( 'span', null, '›' ),
                                el( 'span', null, __( 'Check and assign', 'autonewshost' ) ),
                                el( 'span', null, '›' ),
                                el( 'span', null, __( 'Take over', 'autonewshost' ) )
                        ),
                        failed ? el( Failure, { error: failed, retry: null } ) : null,
                        answer || taken.length
                                ? el(
                                        'div',
                                        { className: 'anh-i-box' },
                                        el(
                                                'p',
                                                null,
                                                sprintf(
                                                        __( '%1$d pictures are checked. %2$d of them have a place.', 'autonewshost' ),
                                                        ( answer ? ( answer.files || [] ).length : 0 ) + taken.length,
                                                        ( answer ? ( answer.files || [] ).filter( ( file ) => file.target ).length : 0 ) + taken.length
                                                )
                                        ),
                                        taken.length
                                                ? el(
                                                        'ul',
                                                        null,
                                                        taken.map( ( file, index ) =>
                                                                el(
                                                                        'li',
                                                                        { key: index },
                                                                        sprintf( __( '%1$s: taken over as %2$s.', 'autonewshost' ), file.target, file.name )
                                                                )
                                                        )
                                                )
                                                : null,
                                        unsaved && taken.length
                                                ? el(
                                                        'div',
                                                        { className: 'anh-i-text' },
                                                        el( 'span', null, __( 'The pictures are in the media library, but not yet in their place.', 'autonewshost' ) ),
                                                        el( Button, {
                                                                variant: 'secondary',
                                                                disabled: busy === 'again',
                                                                isBusy: busy === 'again',
                                                                onClick: handOverAgain,
                                                        }, __( 'Put them in their place again, without a new upload', 'autonewshost' ) )
                                                )
                                                : null
                                )
                                : null,
                        answer
                                ? el(
                                        Fragment,
                                        null,
                                        errors.length
                                                ? el(
                                                        'div',
                                                        { className: 'anh-i-box' },
                                                        el( 'strong', null, __( 'Not taken:', 'autonewshost' ) ),
                                                        el(
                                                                'ul',
                                                                null,
                                                                errors.map( ( error, index ) =>
                                                                        el( 'li', { key: index }, ( error.name ? error.name + ': ' : '' ) + ( error.message || error ) )
                                                                )
                                                        )
                                                )
                                                : null,
                                        el( 'ul', { className: 'anh-i-list' }, ( answer.files || [] ).map( item ) ),
                                        el(
                                                'div',
                                                { className: 'anh-i-fields' },
                                                el( Button, {
                                                        variant: 'primary',
                                                        disabled: ! chosen.length || busy === 'take',
                                                        isBusy: busy === 'take',
                                                        onClick: take,
                                                }, chosen.length
                                                        ? sprintf( __( 'Take over %d pictures', 'autonewshost' ), chosen.length )
                                                        : __( 'Take over', 'autonewshost' ) ),
                                                el( Button, { variant: 'tertiary', onClick: drop, disabled: busy === 'drop' }, __( 'Drop the import', 'autonewshost' ) ),
                                                el( Button, { variant: 'secondary', onClick: send, disabled: busy === 'upload' }, __( 'Check again', 'autonewshost' ) )
                                        )
                                )
                                : el(
                                        Fragment,
                                        null,
                                        el(
                                                'label',
                                                { className: 'anh-i-text' },
                                                el( 'strong', null, __( 'Pictures', 'autonewshost' ) ),
                                                el( 'span', { className: 'anh-i-soft' }, sprintf( __( 'Up to %d pictures at once, JPEG, PNG or WebP.', 'autonewshost' ), MAX_FILES ) ),
                                                el( 'input', {
                                                        type: 'file',
                                                        multiple: true,
                                                        accept: MIME,
                                                        onChange: ( event ) => choose( event.target.files ),
                                                } )
                                        ),
                                        el(
                                                'label',
                                                { className: 'anh-i-text' },
                                                el( 'strong', null, __( 'Or a ZIP with the pictures', 'autonewshost' ) ),
                                                el( 'span', { className: 'anh-i-soft' }, __( 'The names in it decide the place: desk.png becomes the desk.', 'autonewshost' ) ),
                                                el( 'input', {
                                                        type: 'file',
                                                        accept: '.zip,application/zip',
                                                        onChange: ( event ) => {
                                                                setPictures( [] );
                                                                setAnswer( null );
                                                                setTaken( [] );
                                                                setErrors( [] );
                                                                setArchive( ( event.target.files || [] )[ 0 ] || null );
                                                        },
                                                } )
                                        ),
                                        ownFields
                                                ? el(
                                                        'div',
                                                        { className: 'anh-i-fields' },
                                                        el( TextControl, {
                                                                label: __( 'Source', 'autonewshost' ),
                                                                help: __( 'For all pictures; each one may have its own.', 'autonewshost' ),
                                                                value: fields.source,
                                                                onChange: changeField( 'source' ),
                                                        } ),
                                                        el( TextControl, {
                                                                label: __( 'Rights of use', 'autonewshost' ),
                                                                value: fields.rights,
                                                                onChange: changeField( 'rights' ),
                                                        } )
                                                )
                                                : null,
                                        el( Button, {
                                                variant: 'primary',
                                                disabled: ( ! pictures.length && ! archive ) || busy === 'upload',
                                                isBusy: busy === 'upload',
                                                onClick: send,
                                        }, __( 'Check the pictures', 'autonewshost' ) )
                                )
                );
        }

        window.anhBildImport = {
                Import,
                REST,
                upload: ( form ) => wp.apiFetch( { path: REST, method: 'POST', body: form } ),
                assign: ( token, data ) => wp.apiFetch( { path: REST + '/' + token + '/zuordnen', method: 'POST', data } ),
                take: ( token, data ) => wp.apiFetch( { path: REST + '/' + token + '/uebernehmen', method: 'POST', data } ),
                drop: ( token ) => wp.apiFetch( { path: REST + '/' + token + '/verwerfen', method: 'POST' } ),
        };
}( window.wp, window.anhRedaktion ) );
