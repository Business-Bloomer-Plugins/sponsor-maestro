( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var c = wp.components;
	var NS = 'spag/sponsors';

	wp.blocks.registerBlockVariation( 'core/query', {
		name: NS,
		title: __( 'Sponsors', 'sponsorship-agent' ),
		description: __( 'Show sponsors with native blocks: logo, name, description.', 'sponsorship-agent' ),
		icon: 'megaphone',
		keywords: [ 'sponsors', 'logos', 'partners' ],
		isActive: [ 'namespace' ],
		scope: [ 'inserter' ],
		allowedControls: [],
		attributes: {
			namespace: NS,
			query: {
				postType: 'spag_sponsor',
				perPage: 100,
				offset: 0,
				inherit: false,
				spagStatus: 'current',
				spagTier: '',
				spagSort: 'tier',
			},
		},
		innerBlocks: [
			[
				'core/post-template',
				{ layout: { type: 'grid', columnCount: 3 } },
				[
					[ 'core/post-featured-image', { isLink: true, linkTarget: '_blank' } ],
					[ 'core/post-title', { level: 3, isLink: true, linkTarget: '_blank' } ],
					[ 'core/post-excerpt' ],
				],
			],
		],
	} );

	var withSponsorControls = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( 'core/query' !== props.name || NS !== props.attributes.namespace ) {
				return el( BlockEdit, props );
			}
			return el( wp.element.Fragment, null, el( BlockEdit, props ), el( SponsorPanel, props ) );
		};
	}, 'spagSponsorControls' );

	function SponsorPanel( props ) {
		var query = props.attributes.query || {};
		var set = function ( key, value ) {
			var next = Object.assign( {}, query );
			next[ key ] = value;
			props.setAttributes( { query: next } );
		};
		var tiers = wp.data.useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', 'spag_tier', { per_page: -1 } ) || [];
		}, [] );

		return el(
				wp.blockEditor.InspectorControls,
				null,
				el(
					c.PanelBody,
					{ title: __( 'Sponsors', 'sponsorship-agent' ) },
					el( c.SelectControl, {
						label: __( 'Show', 'sponsorship-agent' ),
						value: query.spagStatus || 'current',
						options: [
							{ label: __( 'Current sponsors', 'sponsorship-agent' ), value: 'current' },
							{ label: __( 'Past sponsors', 'sponsorship-agent' ), value: 'past' },
							{ label: __( 'All sponsors', 'sponsorship-agent' ), value: 'all' },
						],
						onChange: function ( v ) {
							set( 'spagStatus', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( c.SelectControl, {
						label: __( 'Tier', 'sponsorship-agent' ),
						value: query.spagTier || '',
						options: [ { label: __( 'All tiers', 'sponsorship-agent' ), value: '' } ].concat(
							tiers.map( function ( t ) {
								return { label: t.name, value: t.slug };
							} )
						),
						onChange: function ( v ) {
							set( 'spagTier', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( c.SelectControl, {
						label: __( 'Order', 'sponsorship-agent' ),
						value: query.spagSort || 'tier',
						options: [
							{ label: __( 'By tier, then manual order', 'sponsorship-agent' ), value: 'tier' },
							{ label: __( 'Manual order', 'sponsorship-agent' ), value: 'manual' },
							{ label: __( 'Name', 'sponsorship-agent' ), value: 'name' },
							{ label: __( 'Newest first', 'sponsorship-agent' ), value: 'newest' },
							{ label: __( 'Random', 'sponsorship-agent' ), value: 'random' },
						],
						onChange: function ( v ) {
							set( 'spagSort', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el(
						'p',
						{ className: 'components-base-control__help' },
						__( 'The editor preview lists every sponsor. The published page shows only the ones chosen here.', 'sponsorship-agent' )
					)
				)
		);
	}

	wp.hooks.addFilter( 'editor.BlockEdit', 'spag/sponsor-controls', withSponsorControls );
} )( window.wp );
