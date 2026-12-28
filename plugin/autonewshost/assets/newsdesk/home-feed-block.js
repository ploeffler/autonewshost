( function ( blocks, element, i18n, components, blockEditor, serverSideRender ) {
	var el = element.createElement;
	var __ = i18n.__;
	var data = window.anhNdHomeFeed || {};
	var choices = function ( label, list ) {
		return [ { label: label, value: '' } ].concat( list || [] );
	};
	var setter = function ( props ) {
		return function ( key ) {
			return function ( value ) {
				var patch = {};
				patch[ key ] = value;
				props.setAttributes( patch );
			};
		};
	};
	blocks.registerBlockType( 'factchecker/home-feed', {
		title: __( 'Front page feed', 'autonewshost' ),
		description: __( 'Rows of cards and lists with the latest reports.', 'autonewshost' ),
		icon: 'grid-view',
		category: 'widgets',
		attributes: {
			rows: { type: 'number', default: 9 },
			cycle: { type: 'string', default: 'cards3,list5,cards4' },
			columns: { type: 'number', default: 0 },
			image: { type: 'boolean', default: true },
			title: { type: 'boolean', default: true },
			subtitle: { type: 'string', default: 'auto' },
			date: { type: 'boolean', default: true },
			time: { type: 'boolean', default: true },
			auto: { type: 'boolean', default: true },
			source: { type: 'boolean', default: true },
			ressort: { type: 'string', default: '' },
			focus: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			var set = setter( props );
			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Rows', 'autonewshost' ), initialOpen: true },
						el( components.RangeControl, {
							label: __( 'Number of rows', 'autonewshost' ),
							min: 1,
							max: 30,
							value: props.attributes.rows,
							onChange: set( 'rows' )
						} ),
						el( components.TextControl, {
							label: __( 'Cycle of rows', 'autonewshost' ),
							value: props.attributes.cycle,
							onChange: set( 'cycle' ),
							help: __( 'One row per entry: cards3 for three cards, list5 for five list lines. The cycle repeats until the number of rows is reached.', 'autonewshost' )
						} )
					),
					el(
						components.PanelBody,
						{ title: __( 'Cards', 'autonewshost' ), initialOpen: false },
						el( components.RangeControl, {
							label: __( 'Columns', 'autonewshost' ),
							min: 0,
							max: 4,
							value: props.attributes.columns,
							onChange: set( 'columns' ),
							help: __( '0 keeps the default look: three columns, four cards side by side.', 'autonewshost' )
						} ),
						el( components.ToggleControl, {
							label: __( 'Show picture', 'autonewshost' ),
							checked: props.attributes.image,
							onChange: set( 'image' )
						} ),
						el( components.ToggleControl, {
							label: __( 'Show title', 'autonewshost' ),
							checked: props.attributes.title,
							onChange: set( 'title' )
						} ),
						el( components.SelectControl, {
							label: __( 'Subtitle', 'autonewshost' ),
							value: props.attributes.subtitle,
							onChange: set( 'subtitle' ),
							options: [
								{ label: __( 'Automatic: lists only', 'autonewshost' ), value: 'auto' },
								{ label: _x( 'Show', 'newsdesk', 'autonewshost' ), value: '1' },
								{ label: __( 'Hide', 'autonewshost' ), value: '0' }
							]
						} ),
						el( components.ToggleControl, {
							label: __( 'Show date', 'autonewshost' ),
							checked: props.attributes.date,
							onChange: set( 'date' )
						} ),
						el( components.ToggleControl, {
							label: __( 'Show time', 'autonewshost' ),
							checked: props.attributes.time,
							onChange: set( 'time' )
						} ),
						el( components.ToggleControl, {
							label: __( 'Show “Created automatically”', 'autonewshost' ),
							checked: props.attributes.auto,
							onChange: set( 'auto' )
						} ),
						el( components.ToggleControl, {
							label: __( 'Show source and folder', 'autonewshost' ),
							checked: props.attributes.source,
							onChange: set( 'source' )
						} )
					),
					el(
						components.PanelBody,
						{ title: __( 'Filters', 'autonewshost' ), initialOpen: false },
						el( components.SelectControl, {
							label: __( 'Section', 'autonewshost' ),
							value: props.attributes.ressort,
							onChange: set( 'ressort' ),
							options: choices( __( 'All sections', 'autonewshost' ), data.ressorts )
						} ),
						el( components.SelectControl, {
							label: __( 'Focus topic', 'autonewshost' ),
							value: props.attributes.focus,
							onChange: set( 'focus' ),
							options: choices( __( 'All focus topics', 'autonewshost' ), data.focus )
						} )
					)
				),
				el( serverSideRender, { block: 'factchecker/home-feed', attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.components, window.wp.blockEditor, window.wp.serverSideRender );
