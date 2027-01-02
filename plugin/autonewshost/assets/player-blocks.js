/* Editor side of the episode blocks; no build step. */
( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	function edit( name, fields ) {
		return function ( props ) {
			var controls = fields.map( function ( field ) {
				return el( components.TextControl, {
					key: field.key,
					label: field.label,
					type: 'number',
					value: props.attributes[ field.key ] || '',
					onChange: function ( value ) {
						var change = {};
						change[ field.key ] = parseInt( value, 10 ) || 0;
						props.setAttributes( change );
					},
				} );
			} );
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( blockEditor.InspectorControls, null, el( components.PanelBody, null, controls ) ),
				el( ServerSideRender, { block: name, attributes: props.attributes } )
			);
		};
	}

	/* Names of newsrooms and shows, see Episode\Broadcasts::editor_choices(). */
	var choices = window.anhShowChoices || {};

	/* Shows of a newsroom, all of them when no newsroom is chosen. */
	function showsOf( newsroom ) {
		return ( choices.shows || [] ).filter( function ( show ) {
			return ! newsroom || Number( show.newsroom ) === newsroom;
		} );
	}

	/* Whether a show belongs to a newsroom; a missing show fits everywhere. */
	function fits( show, newsroom ) {
		return ! show || showsOf( newsroom ).some( function ( item ) {
			return Number( item.value ) === show;
		} );
	}

	function select( props, key, label, all, list ) {
		return el( components.SelectControl, {
			key: key,
			label: label,
			value: String( props.attributes[ key ] || 0 ),
			options: [ { value: '0', label: all } ].concat(
				( list || [] ).map( function ( item ) {
					return { value: String( item.value ), label: item.label };
				} )
			),
			onChange: function ( value ) {
				var change = {};
				change[ key ] = parseInt( value, 10 ) || 0;
				props.setAttributes( change );
			},
		} );
	}

	blocks.registerBlockType( 'autonewshost/sendungen', {
		edit: function ( props ) {
			var newsroom = Number( props.attributes.newsroom ) || 0;
			var shows = showsOf( newsroom );
			// Both filters apply, so a show of another newsroom would leave the playlist empty.
			element.useEffect( function () {
				if ( choices.shows && ! fits( Number( props.attributes.show ) || 0, newsroom ) ) {
					props.setAttributes( { show: 0 } );
				}
			}, [ newsroom, props.attributes.show ] );
			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						null,
						select( props, 'newsroom', __( 'Newsroom', 'autonewshost' ), __( 'All newsrooms', 'autonewshost' ), choices.newsrooms ),
						select( props, 'show', __( 'Show', 'autonewshost' ), __( 'All shows', 'autonewshost' ), shows ),
						el( components.RangeControl, {
							label: __( 'Number of episodes', 'autonewshost' ),
							min: 1,
							max: 50,
							value: props.attributes.limit,
							onChange: function ( value ) {
								props.setAttributes( { limit: value || 10 } );
							},
						} ),
						el( components.ToggleControl, {
							label: __( 'Show short videos', 'autonewshost' ),
							checked: props.attributes.reels,
							onChange: function ( value ) {
								props.setAttributes( { reels: value } );
							},
						} )
					)
				),
				// Links and player belong to the page, not to the editor.
				el( 'div', { inert: '' }, el( ServerSideRender, { block: 'autonewshost/sendungen', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
	blocks.registerBlockType( 'autonewshost/episode', {
		edit: edit( 'autonewshost/episode', [ { key: 'id', label: __( 'Post ID of the episode', 'autonewshost' ) } ] ),
		save: function () {
			return null;
		},
	} );
	blocks.registerBlockType( 'autonewshost/episodes', {
		edit: edit( 'autonewshost/episodes', [
			{ key: 'limit', label: __( 'Number of episodes', 'autonewshost' ) },
			{ key: 'show', label: __( 'Show ID (empty: all shows)', 'autonewshost' ) },
		] ),
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
