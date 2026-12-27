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
