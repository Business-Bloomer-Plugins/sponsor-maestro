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
					[ 'core/post-featured-image', { isLink: true } ],
					[ 'core/post-title', { level: 3, isLink: true } ],
					[ 'core/post-content' ],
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
						__( 'The editor preview shows the same sponsors as the published page.', 'sponsorship-agent' )
					)
				),
				el(
					c.PanelBody,
					{ title: __( 'Become a sponsor card', 'sponsorship-agent' ), initialOpen: !! query.spagCtaUrl },
					el( c.TextControl, {
						label: __( 'Link', 'sponsorship-agent' ),
						help: __( 'Full URL or a path like /sponsors/#tiers. Leave empty for no card.', 'sponsorship-agent' ),
						value: query.spagCtaUrl || '',
						onChange: function ( v ) {
							set( 'spagCtaUrl', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( c.TextControl, {
						label: __( 'Title', 'sponsorship-agent' ),
						placeholder: __( 'Your logo here', 'sponsorship-agent' ),
						value: query.spagCtaTitle || '',
						onChange: function ( v ) {
							set( 'spagCtaTitle', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( c.TextControl, {
						label: __( 'Text', 'sponsorship-agent' ),
						value: query.spagCtaText || '',
						onChange: function ( v ) {
							set( 'spagCtaText', v );
						},
						__nextHasNoMarginBottom: true,
					} ),
					el( c.TextControl, {
						label: __( 'Link text', 'sponsorship-agent' ),
						placeholder: __( 'Become a sponsor', 'sponsorship-agent' ),
						value: query.spagCtaLabel || '',
						onChange: function ( v ) {
							set( 'spagCtaLabel', v );
						},
						__nextHasNoMarginBottom: true,
					} )
				)
		);
	}

	wp.hooks.addFilter( 'editor.BlockEdit', 'spag/sponsor-controls', withSponsorControls );

	// Featured Image blocks inside a Sponsors loop: same balanced logo sizes as the published page.
	var withBalancedLogo = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var ctx = props.context || {};
			var isSponsor = 'core/post-featured-image' === props.name && 'spag_sponsor' === ctx.postType && ctx.postId;
			var media = wp.data.useSelect(
				function ( select ) {
					if ( ! isSponsor ) {
						return null;
					}
					var core = select( 'core' );
					var post = core.getEntityRecord( 'postType', 'spag_sponsor', ctx.postId );
					return post && post.featured_media ? core.getMedia( post.featured_media, { context: 'view' } ) : null;
				},
				[ isSponsor, ctx.postId ]
			);
			var size = media && media.media_details;
			if ( ! size || ! size.width || ! size.height ) {
				return el( BlockEdit, props );
			}
			var ratio = size.width / size.height;
			return el(
				'div',
				{
					className: 'spag-logo-balanced' + ( props.attributes.align ? ' align' + props.attributes.align : '' ),
					style: Object.assign(
						{
							'--spag-logo-scale': Math.min( 1.5, Math.sqrt( 3 / ratio ) ).toFixed( 3 ),
							'--spag-logo-ratio': ratio.toFixed( 3 ),
						},
						/^\d+(\.\d+)?(px|em|rem|vw|vh)$/.test( props.attributes.height || '' ) ? { '--spag-logo-h': props.attributes.height } : {}
					),
				},
				el( BlockEdit, props )
			);
		};
	}, 'withBalancedLogo' );

	wp.hooks.addFilter( 'editor.BlockEdit', 'spag/balanced-logo', withBalancedLogo );

	// Preview of the "Become a sponsor" card under the Post Template in the editor.
	var withCtaPreview = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var q = ( props.context && props.context.query ) || {};
			if ( 'core/post-template' !== props.name || 'spag_sponsor' !== q.postType || ! q.spagCtaUrl ) {
				return el( BlockEdit, props );
			}
			return el(
				wp.element.Fragment,
				null,
				el( BlockEdit, props ),
				el(
					'ul',
					{ className: 'spag-cta-preview', style: { listStyle: 'none', padding: 0, margin: '16px 0 0', maxWidth: '360px' } },
					el(
						'li',
						{ className: 'wp-block-post spag-cta-card' },
						el( 'p', { className: 'spag-cta-card__title' }, q.spagCtaTitle || __( 'Your logo here', 'sponsorship-agent' ) ),
						q.spagCtaText ? el( 'p', { className: 'spag-cta-card__text' }, q.spagCtaText ) : null,
						el( 'span', { className: 'spag-cta-card__link' }, q.spagCtaLabel || __( 'Become a sponsor', 'sponsorship-agent' ) )
					)
				)
			);
		};
	}, 'withCtaPreview' );

	wp.hooks.addFilter( 'editor.BlockEdit', 'spag/cta-preview', withCtaPreview );
} )( window.wp );
