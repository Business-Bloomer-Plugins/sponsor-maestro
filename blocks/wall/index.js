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
			var tierOptions = [ opt( __( 'All tiers', 'sponsorship-agent' ), '' ) ].concat(
				tiers.map( function ( t ) {
					return opt( t.name, t.slug );
				} )
			);
			var template = a.template || 'grid';
			var logos = [ 'grid', 'strip', 'rows', 'cards', 'featured' ].indexOf( template ) !== -1;
			var perTier = __( 'One number, or one per tier, top tier first: 3, 4, 6', 'sponsorship-agent' );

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
						{ title: __( 'Sponsors', 'sponsorship-agent' ) },
						field( c.SelectControl, {
							label: __( 'Show', 'sponsorship-agent' ),
							value: a.status,
							options: [
								opt( __( 'Default (settings)', 'sponsorship-agent' ), '' ),
								opt( __( 'Current sponsors', 'sponsorship-agent' ), 'current' ),
								opt( __( 'Past sponsors', 'sponsorship-agent' ), 'past' ),
								opt( __( 'All sponsors', 'sponsorship-agent' ), 'all' ),
							],
							onChange: function ( v ) { set( { status: v } ); },
						} ),
						field( c.SelectControl, {
							label: __( 'Tier', 'sponsorship-agent' ),
							value: a.tier,
							options: tierOptions,
							onChange: function ( v ) { set( { tier: v } ); },
						} ),
						field( c.SelectControl, {
							label: __( 'Order', 'sponsorship-agent' ),
							value: a.sort,
							options: [
								opt( __( 'Default (settings)', 'sponsorship-agent' ), '' ),
								opt( __( 'By tier, then manual order', 'sponsorship-agent' ), 'tier' ),
								opt( __( 'Manual order', 'sponsorship-agent' ), 'manual' ),
								opt( __( 'Name', 'sponsorship-agent' ), 'name' ),
								opt( __( 'Newest first', 'sponsorship-agent' ), 'newest' ),
								opt( __( 'Random', 'sponsorship-agent' ), 'random' ),
							],
							onChange: function ( v ) { set( { sort: v } ); },
						} ),
						field( c.RangeControl, {
							label: __( 'Max sponsors (0 = all)', 'sponsorship-agent' ),
							value: a.limit,
							min: 0,
							max: 100,
							onChange: function ( v ) { set( { limit: v || 0 } ); },
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'Layout', 'sponsorship-agent' ) },
						field( c.SelectControl, {
							label: __( 'Template', 'sponsorship-agent' ),
							value: a.template,
							options: [
								opt( __( 'Default (settings)', 'sponsorship-agent' ), '' ),
								opt( __( 'Logo grid', 'sponsorship-agent' ), 'grid' ),
								opt( __( 'Logo strip (one row that wraps)', 'sponsorship-agent' ), 'strip' ),
								opt( __( 'Tier rows (tier name left, logos right)', 'sponsorship-agent' ), 'rows' ),
								opt( __( 'Cards (logo + description)', 'sponsorship-agent' ), 'cards' ),
								opt( __( 'Featured (big logo + description + button)', 'sponsorship-agent' ), 'featured' ),
								opt( __( 'Names only', 'sponsorship-agent' ), 'list' ),
								opt( __( 'Email HTML', 'sponsorship-agent' ), 'email' ),
							],
							onChange: function ( v ) { set( { template: v } ); },
						} ),
						'rows' !== template && field( c.ToggleControl, {
							label: __( 'Group by tier, with headings', 'sponsorship-agent' ),
							checked: a.group,
							onChange: function ( v ) { set( { group: v } ); },
						} ),
						( a.group || 'rows' === template ) && field( c.SelectControl, {
							label: __( 'Tier heading', 'sponsorship-agent' ),
							value: a.heading,
							options: [ opt( 'H2', 'h2' ), opt( 'H3', 'h3' ), opt( 'H4', 'h4' ), opt( __( 'Paragraph', 'sponsorship-agent' ), 'p' ) ],
							onChange: function ( v ) { set( { heading: v } ); },
						} ),
						( a.group || 'rows' === template ) && field( c.ToggleControl, {
							label: __( 'Show tier description under the heading', 'sponsorship-agent' ),
							help: __( 'Edit it in Sponsors > Tiers.', 'sponsorship-agent' ),
							checked: a.tierDesc,
							onChange: function ( v ) { set( { tierDesc: v } ); },
						} ),
						'strip' !== template && 'featured' !== template && 'email' !== template && field( c.TextControl, {
							label: __( 'Columns', 'sponsorship-agent' ),
							help: perTier,
							value: a.columns,
							onChange: function ( v ) { set( { columns: v } ); },
						} ),
						logos && field( c.TextControl, {
							label: __( 'Logo height (px)', 'sponsorship-agent' ),
							help: perTier,
							value: a.logoHeight,
							onChange: function ( v ) { set( { logoHeight: v } ); },
						} ),
						logos && field( c.SelectControl, {
							label: __( 'Alignment', 'sponsorship-agent' ),
							value: a.logoAlign,
							options: [ opt( __( 'Center', 'sponsorship-agent' ), 'center' ), opt( __( 'Left', 'sponsorship-agent' ), 'left' ) ],
							onChange: function ( v ) { set( { logoAlign: v } ); },
						} ),
						logos && 'strip' !== template && field( c.SelectControl, {
							label: __( 'Tiles', 'sponsorship-agent' ),
							value: a.tile,
							options: [
								opt( __( 'Border', 'sponsorship-agent' ), 'border' ),
								opt( __( 'Background', 'sponsorship-agent' ), 'background' ),
								opt( __( 'None', 'sponsorship-agent' ), 'none' ),
							],
							onChange: function ( v ) { set( { tile: v } ); },
						} ),
						logos && field( c.SelectControl, {
							label: __( 'Logo colours', 'sponsorship-agent' ),
							value: a.greyscale,
							options: [
								opt( __( 'Full colour', 'sponsorship-agent' ), '' ),
								opt( __( 'Greyscale, colour on hover', 'sponsorship-agent' ), 'grey' ),
								opt( __( 'Faded, full on hover', 'sponsorship-agent' ), 'dim' ),
							],
							onChange: function ( v ) { set( { greyscale: v } ); },
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'Content and links', 'sponsorship-agent' ), initialOpen: false },
						'list' !== template && field( c.ToggleControl, {
							label: __( 'Show sponsor name', 'sponsorship-agent' ),
							checked: a.showName,
							onChange: function ( v ) { set( { showName: v } ); },
						} ),
						( 'cards' === template || 'featured' === template ) && field( c.ToggleControl, {
							label: __( 'Show description', 'sponsorship-agent' ),
							checked: a.showDesc,
							onChange: function ( v ) { set( { showDesc: v } ); },
						} ),
						field( c.ToggleControl, {
							label: __( 'Link to sponsor websites', 'sponsorship-agent' ),
							help: __( 'Turn off for past sponsors whose sites may be gone.', 'sponsorship-agent' ),
							checked: false !== a.links,
							onChange: function ( v ) { set( { links: v } ); },
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'Become a sponsor card', 'sponsorship-agent' ), initialOpen: !! a.ctaUrl },
						field( c.TextControl, {
							label: __( 'Link', 'sponsorship-agent' ),
							help: __( 'Full URL or a path like /sponsors/#tiers. Leave empty for no card.', 'sponsorship-agent' ),
							value: a.ctaUrl,
							onChange: function ( v ) { set( { ctaUrl: v } ); },
						} ),
						field( c.TextControl, {
							label: __( 'Title', 'sponsorship-agent' ),
							placeholder: __( 'Your logo here', 'sponsorship-agent' ),
							value: a.ctaTitle,
							onChange: function ( v ) { set( { ctaTitle: v } ); },
						} ),
						field( c.TextControl, {
							label: __( 'Text', 'sponsorship-agent' ),
							value: a.ctaText,
							onChange: function ( v ) { set( { ctaText: v } ); },
						} ),
						field( c.TextControl, {
							label: __( 'Link text', 'sponsorship-agent' ),
							placeholder: __( 'Become a sponsor', 'sponsorship-agent' ),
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
