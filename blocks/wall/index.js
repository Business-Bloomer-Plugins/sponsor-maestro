( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;

	function opt( label, value ) {
		return { label: label, value: value };
	}

	wp.blocks.registerBlockType( 'spag/wall', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var tiers = wp.data.useSelect( function ( select ) {
				return select( 'core' ).getEntityRecords( 'taxonomy', 'spag_tier', { per_page: -1 } ) || [];
			}, [] );
			var tierOptions = [ opt( __( 'All tiers', 'sponsor-maestro' ), '' ) ].concat(
				tiers.map( function ( t ) {
					return opt( t.name, t.slug );
				} )
			);
			var template = a.template || 'grid';
			var logos = [ 'grid', 'strip', 'rows', 'cards', 'featured' ].indexOf( template ) !== -1;
			var perTier = __( 'One number, or one per tier, top tier first: 3, 4, 6', 'sponsor-maestro' );

			var field = function ( Control, extra ) {
				return el( Control, Object.assign( { __nextHasNoMarginBottom: true }, extra ) );
			};

			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					{},
					el(
						c.PanelBody,
						{ title: __( 'Sponsors', 'sponsor-maestro' ) },
						field( c.SelectControl, {
							label: __( 'Show', 'sponsor-maestro' ),
							value: a.status,
							options: [
								opt( __( 'Default (settings)', 'sponsor-maestro' ), '' ),
								opt( __( 'Current sponsors', 'sponsor-maestro' ), 'current' ),
								opt( __( 'Past sponsors', 'sponsor-maestro' ), 'past' ),
								opt( __( 'All sponsors', 'sponsor-maestro' ), 'all' ),
							],
							onChange: function ( v ) { set( { status: v } ); },
						} ),
						field( c.SelectControl, {
							label: __( 'Tier', 'sponsor-maestro' ),
							value: a.tier,
							options: tierOptions,
							onChange: function ( v ) { set( { tier: v } ); },
						} ),
						field( c.SelectControl, {
							label: __( 'Order', 'sponsor-maestro' ),
							value: a.sort,
							options: [
								opt( __( 'Default (settings)', 'sponsor-maestro' ), '' ),
								opt( __( 'By tier, then manual order', 'sponsor-maestro' ), 'tier' ),
								opt( __( 'Manual order', 'sponsor-maestro' ), 'manual' ),
								opt( __( 'Name', 'sponsor-maestro' ), 'name' ),
								opt( __( 'Newest first', 'sponsor-maestro' ), 'newest' ),
								opt( __( 'Random', 'sponsor-maestro' ), 'random' ),
							],
							onChange: function ( v ) { set( { sort: v } ); },
						} ),
						field( c.RangeControl, {
							label: __( 'Max sponsors (0 = all)', 'sponsor-maestro' ),
							value: a.limit,
							min: 0,
							max: 100,
							onChange: function ( v ) { set( { limit: v || 0 } ); },
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'Layout', 'sponsor-maestro' ) },
						field( c.SelectControl, {
							label: __( 'Template', 'sponsor-maestro' ),
							value: a.template,
							options: [
								opt( __( 'Default (settings)', 'sponsor-maestro' ), '' ),
								opt( __( 'Logo grid', 'sponsor-maestro' ), 'grid' ),
								opt( __( 'Logo strip (one row that wraps)', 'sponsor-maestro' ), 'strip' ),
								opt( __( 'Tier rows (tier name left, logos right)', 'sponsor-maestro' ), 'rows' ),
								opt( __( 'Cards (logo + description)', 'sponsor-maestro' ), 'cards' ),
								opt( __( 'Featured (big logo + description + button)', 'sponsor-maestro' ), 'featured' ),
								opt( __( 'Names only', 'sponsor-maestro' ), 'list' ),
								opt( __( 'Email HTML', 'sponsor-maestro' ), 'email' ),
							],
							onChange: function ( v ) { set( { template: v } ); },
						} ),
						'rows' !== template && field( c.ToggleControl, {
							label: __( 'Group by tier, with headings', 'sponsor-maestro' ),
							checked: a.group,
							onChange: function ( v ) { set( { group: v } ); },
						} ),
						( a.group || 'rows' === template ) && field( c.SelectControl, {
							label: __( 'Tier heading', 'sponsor-maestro' ),
							value: a.heading,
							options: [ opt( 'H2', 'h2' ), opt( 'H3', 'h3' ), opt( 'H4', 'h4' ), opt( __( 'Paragraph', 'sponsor-maestro' ), 'p' ) ],
							onChange: function ( v ) { set( { heading: v } ); },
						} ),
						( a.group || 'rows' === template ) && field( c.ToggleControl, {
							label: __( 'Show tier description under the heading', 'sponsor-maestro' ),
							help: __( 'Edit it in Sponsors > Tiers.', 'sponsor-maestro' ),
							checked: a.tierDesc,
							onChange: function ( v ) { set( { tierDesc: v } ); },
						} ),
						'strip' !== template && 'featured' !== template && 'email' !== template && field( c.TextControl, {
							label: __( 'Columns', 'sponsor-maestro' ),
							help: perTier,
							value: a.columns,
							onChange: function ( v ) { set( { columns: v } ); },
						} ),
						logos && field( c.TextControl, {
							label: __( 'Logo height (px)', 'sponsor-maestro' ),
							help: perTier,
							value: a.logoHeight,
							onChange: function ( v ) { set( { logoHeight: v } ); },
						} ),
						logos && field( c.SelectControl, {
							label: __( 'Alignment', 'sponsor-maestro' ),
							value: a.logoAlign,
							options: [ opt( __( 'Center', 'sponsor-maestro' ), 'center' ), opt( __( 'Left', 'sponsor-maestro' ), 'left' ) ],
							onChange: function ( v ) { set( { logoAlign: v } ); },
						} ),
						logos && 'strip' !== template && field( c.SelectControl, {
							label: __( 'Tiles', 'sponsor-maestro' ),
							value: a.tile,
							options: [
								opt( __( 'Border', 'sponsor-maestro' ), 'border' ),
								opt( __( 'Background', 'sponsor-maestro' ), 'background' ),
								opt( __( 'None', 'sponsor-maestro' ), 'none' ),
							],
							onChange: function ( v ) { set( { tile: v } ); },
						} ),
						logos && field( c.SelectControl, {
							label: __( 'Logo colours', 'sponsor-maestro' ),
							value: a.greyscale,
							options: [
								opt( __( 'Full colour', 'sponsor-maestro' ), '' ),
								opt( __( 'Greyscale, colour on hover', 'sponsor-maestro' ), 'grey' ),
								opt( __( 'Faded, full on hover', 'sponsor-maestro' ), 'dim' ),
							],
							onChange: function ( v ) { set( { greyscale: v } ); },
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'Content and links', 'sponsor-maestro' ), initialOpen: false },
						'list' !== template && field( c.ToggleControl, {
							label: __( 'Show sponsor name', 'sponsor-maestro' ),
							checked: a.showName,
							onChange: function ( v ) { set( { showName: v } ); },
						} ),
						( 'cards' === template || 'featured' === template ) && field( c.ToggleControl, {
							label: __( 'Show description', 'sponsor-maestro' ),
							checked: a.showDesc,
							onChange: function ( v ) { set( { showDesc: v } ); },
						} ),
						field( c.ToggleControl, {
							label: __( 'Link to sponsor websites', 'sponsor-maestro' ),
							help: __( 'Turn off for past sponsors whose sites may be gone.', 'sponsor-maestro' ),
							checked: false !== a.links,
							onChange: function ( v ) { set( { links: v } ); },
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'Become a sponsor card', 'sponsor-maestro' ), initialOpen: !! a.ctaUrl },
						field( c.TextControl, {
							label: __( 'Link', 'sponsor-maestro' ),
							help: __( 'Full URL or a path like /sponsors/#tiers. Leave empty for no card.', 'sponsor-maestro' ),
							value: a.ctaUrl,
							onChange: function ( v ) { set( { ctaUrl: v } ); },
						} ),
						field( c.TextControl, {
							label: __( 'Title', 'sponsor-maestro' ),
							placeholder: __( 'Your logo here', 'sponsor-maestro' ),
							value: a.ctaTitle,
							onChange: function ( v ) { set( { ctaTitle: v } ); },
						} ),
						field( c.TextControl, {
							label: __( 'Text', 'sponsor-maestro' ),
							value: a.ctaText,
							onChange: function ( v ) { set( { ctaText: v } ); },
						} ),
						field( c.TextControl, {
							label: __( 'Link text', 'sponsor-maestro' ),
							placeholder: __( 'Become a sponsor', 'sponsor-maestro' ),
							value: a.ctaLabel,
							onChange: function ( v ) { set( { ctaLabel: v } ); },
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
