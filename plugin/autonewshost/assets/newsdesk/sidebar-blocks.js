( function ( blocks, element, i18n, components, blockEditor, serverSideRender ) {
	var el = element.createElement;
	var __ = i18n.__;
	( window.anhNdSidebar || [] ).forEach( function ( def ) {
		var name = 'factchecker/' + def.slug;
		blocks.registerBlockType( name, {
			title: def.title,
			description: def.description,
			icon: def.icon,
			category: 'widgets',
			attributes: {
				title: { type: 'string', default: def.title },
				compact: { type: 'boolean', default: false },
				count: { type: 'number', default: def.count },
			},
			usesContext: [ 'postId' ],
			edit: function ( props ) {
				var controls = [
					el( components.TextControl, {
						key: 'title',
						label: __( 'Title', 'autonewshost' ),
						value: props.attributes.title,
						onChange: function ( value ) {
							props.setAttributes( { title: value } );
						},
					} ),
				];
				if ( def.count > 0 ) {
					controls.push(
						el( components.RangeControl, {
							key: 'count',
							label: __( 'Maximum number of entries', 'autonewshost' ),
							min: 1,
							max: 50,
							value: props.attributes.count,
							onChange: function ( value ) {
								props.setAttributes( { count: value } );
							},
						} )
					);
				}
				controls.push(
					el( components.ToggleControl, {
						key: 'compact',
						label: __( 'Compact (for narrow columns)', 'autonewshost' ),
						checked: props.attributes.compact,
						onChange: function ( value ) {
							props.setAttributes( { compact: value } );
						},
					} )
				);
				return el(
					element.Fragment,
					null,
					el( blockEditor.InspectorControls, null, el( components.PanelBody, { title: __( 'Settings', 'autonewshost' ) }, controls ) ),
					el( serverSideRender, { block: name, attributes: props.attributes } )
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.components, window.wp.blockEditor, window.wp.serverSideRender );
