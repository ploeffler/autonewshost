( function ( blocks, element, i18n, components, blockEditor, serverSideRender ) {
	var el = element.createElement;
	var __ = i18n.__;
	blocks.registerBlockType( 'factchecker/events', {
		title: __( 'Checked events', 'autonewshost' ),
		description: __( 'Latest events with rating, claims and outlets.', 'autonewshost' ),
		icon: 'list-view',
		category: 'widgets',
		attributes: {
			count: { type: 'number', default: 10 },
			filters: { type: 'boolean', default: true },
			style: { type: 'string', default: '' },
			ressort: { type: 'string', default: '' },
			rating: { type: 'string', default: '' },
			country: { type: 'string', default: '' },
			tag: { type: 'string', default: '' },
			days: { type: 'number', default: 0 },
			focus: { type: 'string', default: '' },
			per_source: { type: 'number', default: 0 },
			per_ressort: { type: 'number', default: 0 },
			mix: { type: 'boolean', default: false },
		},
		edit: function ( props ) {
			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Settings', 'autonewshost' ) },
						el( components.RangeControl, {
							label: __( 'Number of events', 'autonewshost' ),
							min: 1,
							max: 50,
							value: props.attributes.count,
							onChange: function ( value ) {
								props.setAttributes( { count: value } );
							},
						} ),
						el( components.ToggleControl, {
							label: __( 'Let visitors filter by section, rating and country', 'autonewshost' ),
							checked: props.attributes.filters,
							onChange: function ( value ) {
								props.setAttributes( { filters: value } );
							},
						} ),
						el( components.SelectControl, {
							label: __( 'Display style', 'autonewshost' ),
							value: props.attributes.style,
							options: [
								{ label: __( 'As in the settings', 'autonewshost' ), value: '' },
								{ label: __( 'Default', 'autonewshost' ), value: 'mixed' },
								{ label: 'A', value: 'a' },
								{ label: 'B', value: 'b' },
								{ label: 'C', value: 'c' },
							],
							onChange: function ( value ) {
								props.setAttributes( { style: value } );
							},
						} ),
						[
							[ 'ressort', __( 'Section (slug), empty for all', 'autonewshost' ) ],
							[ 'rating', __( 'Rating (slug), empty for all', 'autonewshost' ) ],
							[ 'country', __( 'Country (slug), empty for all', 'autonewshost' ) ],
							[ 'tag', __( 'Keywords (slugs separated by commas)', 'autonewshost' ) ],
							[ 'focus', __( 'Focus topic (slug)', 'autonewshost' ) ],
						].map( function ( field ) {
							return el( components.TextControl, {
								key: field[ 0 ],
								label: field[ 1 ],
								value: props.attributes[ field[ 0 ] ],
								onChange: function ( value ) {
									var o = {};
									o[ field[ 0 ] ] = value;
									props.setAttributes( o );
								},
							} );
						} ),
						el( components.TextControl, {
							type: 'number',
							label: __( 'At most per source (0 = no limit)', 'autonewshost' ),
							value: props.attributes.per_source,
							onChange: function ( value ) {
								props.setAttributes( { per_source: parseInt( value, 10 ) || 0 } );
							},
						} ),
						el( components.TextControl, {
							type: 'number',
							label: __( 'At most per section (0 = no limit)', 'autonewshost' ),
							value: props.attributes.per_ressort,
							onChange: function ( value ) {
								props.setAttributes( { per_ressort: parseInt( value, 10 ) || 0 } );
							},
						} ),
						el( components.ToggleControl, {
							label: __( 'Mix sources', 'autonewshost' ),
							checked: props.attributes.mix,
							onChange: function ( value ) {
								props.setAttributes( { mix: value } );
							},
						} ),
						el( components.TextControl, {
							type: 'number',
							label: __( 'Only the last days (0 = all)', 'autonewshost' ),
							value: props.attributes.days,
							onChange: function ( value ) {
								props.setAttributes( { days: parseInt( value, 10 ) || 0 } );
							},
						} )
					)
				),
				el( serverSideRender, { block: 'factchecker/events', attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.components, window.wp.blockEditor, window.wp.serverSideRender );
