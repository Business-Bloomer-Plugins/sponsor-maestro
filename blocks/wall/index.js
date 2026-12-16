( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;

	wp.blocks.registerBlockType( 'spag/wall', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var tiers = wp.data.useSelect( function ( select ) {
				return select( 'core' ).getEntityRecords( 'taxonomy', 'spag_tier', { per_page: -1 } ) || [];
			}, [] );
			var tierOptions = [ { label: __( 'All tiers', 'sponsorship-agent' ), value: '' } ].concat(
				tiers.map( function ( t ) {
					return { label: t.name, value: t.slug };
				} )
			);

			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					{},
					el(
						c.PanelBody,
						{ title: __( 'Wall', 'sponsorship-agent' ) },
						el( c.SelectControl, {
							label: __( 'Template', 'sponsorship-agent' ),
							value: a.template,
							options: [
								{ label: __( 'Default (settings)', 'sponsorship-agent' ), value: '' },
								{ label: __( 'Logo grid', 'sponsorship-agent' ), value: 'grid' },
								{ label: __( 'Cards', 'sponsorship-agent' ), value: 'cards' },
								{ label: __( 'Spotlight', 'sponsorship-agent' ), value: 'spotlight' },
								{ label: __( 'Text list', 'sponsorship-agent' ), value: 'list' },
							],
							onChange: function ( v ) { set( { template: v } ); },
						} ),
						el( c.SelectControl, {
							label: __( 'Tier', 'sponsorship-agent' ),
							value: a.tier,
							options: tierOptions,
							onChange: function ( v ) { set( { tier: v } ); },
						} ),
						el( c.SelectControl, {
							label: __( 'Sponsors', 'sponsorship-agent' ),
							value: a.status,
							options: [
								{ label: __( 'Default (settings)', 'sponsorship-agent' ), value: '' },
								{ label: __( 'Current', 'sponsorship-agent' ), value: 'current' },
								{ label: __( 'Past (by highest tier)', 'sponsorship-agent' ), value: 'past' },
								{ label: __( 'All', 'sponsorship-agent' ), value: 'all' },
							],
							onChange: function ( v ) { set( { status: v } ); },
						} ),
						el( c.SelectControl, {
							label: __( 'Sort', 'sponsorship-agent' ),
							value: a.sort,
							options: [
								{ label: __( 'Default (settings)', 'sponsorship-agent' ), value: '' },
								{ label: __( 'Tier, then manual order', 'sponsorship-agent' ), value: 'tier' },
								{ label: __( 'Manual order', 'sponsorship-agent' ), value: 'manual' },
								{ label: __( 'Name', 'sponsorship-agent' ), value: 'name' },
								{ label: __( 'Newest first', 'sponsorship-agent' ), value: 'newest' },
								{ label: __( 'Random', 'sponsorship-agent' ), value: 'random' },
							],
							onChange: function ( v ) { set( { sort: v } ); },
						} ),
						el( c.RangeControl, {
							label: __( 'Max sponsors (0 = all)', 'sponsorship-agent' ),
							value: a.limit,
							min: 0,
							max: 100,
							onChange: function ( v ) { set( { limit: v || 0 } ); },
						} ),
						el( c.ToggleControl, {
							label: __( 'Show short description', 'sponsorship-agent' ),
							checked: a.showDesc,
							onChange: function ( v ) { set( { showDesc: v } ); },
						} ),
						el( c.ToggleControl, {
							label: __( 'Group by tier with headings', 'sponsorship-agent' ),
							checked: a.group,
							onChange: function ( v ) { set( { group: v } ); },
						} ),
						el( c.ToggleControl, {
							label: __( 'Link logos to sponsor websites', 'sponsorship-agent' ),
							checked: false !== a.links,
							onChange: function ( v ) { set( { links: v } ); },
						} )
					)
				),
				el( wp.serverSideRender, { block: 'spag/wall', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
