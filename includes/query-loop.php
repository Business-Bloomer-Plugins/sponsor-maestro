<?php
/**
 * Native Query Loop support: a "Sponsors" variation of core/query.
 *
 * Core drops post types and taxonomies that are not public from Query Loop
 * queries, so the variation carries its own settings in the query attribute
 * (spagStatus, spagTier, spagSort) and the plugin builds the query here.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'enqueue_block_editor_assets',
	function () {
		wp_enqueue_script(
			'spag-query-loop',
			SPAG_URL . 'assets/query-loop.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-core-data', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			SPAG_VERSION,
			true
		);
		wp_set_script_translations( 'spag-query-loop', 'sponsorship-agent' );
	}
);

add_filter( 'query_loop_block_query_vars', 'spag_query_loop_vars', 10, 2 );

/**
 * Query vars for a Query Loop that shows sponsors.
 *
 * @param array    $query Query vars built by core.
 * @param WP_Block $block Post Template block.
 * @return array
 */
function spag_query_loop_vars( $query, $block ) {
	$context = isset( $block->context['query'] ) ? (array) $block->context['query'] : array();
	if ( empty( $context['postType'] ) || 'spag_sponsor' !== $context['postType'] ) {
		return $query;
	}

	$sponsors = spag_get_wall_sponsors(
		array(
			'status' => $context['spagStatus'] ?? 'current',
			'tier'   => $context['spagTier'] ?? '',
			'sort'   => $context['spagSort'] ?? 'tier',
		)
	);
	$ids      = wp_list_pluck( $sponsors, 'id' );

	$query['post_type']   = 'spag_sponsor';
	$query['post__in']    = $ids ? $ids : array( 0 );
	$query['orderby']     = 'post__in';
	$query['tax_query']   = array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Clears core's tax filter; tiers are applied above.
	$query['post_parent__in'] = array();
	unset( $query['order'] );
	return $query;
}

add_filter( 'rest_spag_sponsor_query', 'spag_rest_query_loop_vars', 10, 2 );

/**
 * The editor preview of a Sponsors Query Loop sends its status, tier and order
 * settings to the REST API. Show the same sponsors the published page shows.
 *
 * @param array           $args    WP_Query args.
 * @param WP_REST_Request $request Request.
 * @return array
 */
function spag_rest_query_loop_vars( $args, $request ) {
	if ( null === $request->get_param( 'spagStatus' ) && null === $request->get_param( 'spagTier' ) ) {
		return $args;
	}
	$sponsors = spag_get_wall_sponsors(
		array(
			'status' => sanitize_key( (string) ( $request->get_param( 'spagStatus' ) ?? 'current' ) ),
			'tier'   => sanitize_key( (string) ( $request->get_param( 'spagTier' ) ?? '' ) ),
			'sort'   => sanitize_key( (string) ( $request->get_param( 'spagSort' ) ?? 'tier' ) ),
		)
	);
	$ids                = wp_list_pluck( $sponsors, 'id' );
	$args['post__in']   = $ids ? $ids : array( 0 );
	$args['orderby']    = 'post__in';
	$args['post_status'] = 'publish';
	unset( $args['order'] );
	return $args;
}

add_filter( 'post_type_link', 'spag_sponsor_permalink', 10, 2 );

/**
 * Sponsors have no page of their own, so their link is where they point to.
 * This makes the Title and Featured Image blocks link to the sponsor.
 *
 * @param string  $link Permalink.
 * @param WP_Post $post Post.
 * @return string
 */
function spag_sponsor_permalink( $link, $post ) {
	if ( 'spag_sponsor' !== $post->post_type ) {
		return $link;
	}
	list( $url ) = spag_sponsor_link( $post->ID );
	return $url ? $url : $link;
}

add_filter( 'render_block_core/post-title', 'spag_sponsor_block_link', 10, 3 );
add_filter( 'render_block_core/post-featured-image', 'spag_sponsor_block_link', 10, 3 );

/**
 * Sponsor links in Title and Featured Image blocks get the sponsor's link settings
 * (rel and new tab). A rel typed in the block itself wins.
 *
 * @param string   $content  Block HTML.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function spag_sponsor_block_link( $content, $block, $instance ) {
	$post_id = (int) ( $instance->context['postId'] ?? 0 );
	if ( ! $post_id || 'spag_sponsor' !== get_post_type( $post_id ) || false === strpos( $content, '<a' ) ) {
		return $content;
	}
	list( $url, $internal ) = spag_sponsor_link( $post_id );
	if ( '' === (string) $url ) {
		// No website: show the logo or name without a link.
		return preg_replace( '#<a\b[^>]*>(.*?)</a>#is', '$1', $content );
	}
	if ( $internal ) {
		return $content;
	}
	$link = spag_link_settings( $post_id );
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag( 'a' ) ) {
		return $content;
	}
	if ( '' === trim( (string) ( $block['attrs']['rel'] ?? '' ) ) ) {
		if ( '' !== $link['rel'] ) {
			$tags->set_attribute( 'rel', $link['rel'] );
		} else {
			$tags->remove_attribute( 'rel' );
		}
	}
	if ( '_blank' !== ( $block['attrs']['linkTarget'] ?? '' ) ) {
		if ( $link['new_tab'] ) {
			$tags->set_attribute( 'target', '_blank' );
		} else {
			$tags->remove_attribute( 'target' );
		}
	}
	return $tags->get_updated_html();
}

add_filter( 'render_block_core/post-featured-image', 'spag_sponsor_logo_balance', 11, 3 );

/**
 * Sponsor logos in Query Loops get the same visual weight: wide logos come out
 * shorter, square ones taller. The block's Height setting is the base size.
 *
 * @param string   $content  Block HTML.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function spag_sponsor_logo_balance( $content, $block, $instance ) {
	$post_id = (int) ( $instance->context['postId'] ?? 0 );
	if ( ! $post_id || '' === $content || 'spag_sponsor' !== get_post_type( $post_id ) ) {
		return $content;
	}
	$meta = wp_get_attachment_metadata( (int) get_post_thumbnail_id( $post_id ) );
	if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return $content;
	}
	// A 3:1 logo keeps the base height; others scale so they cover the same area.
	$ratio = $meta['width'] / $meta['height'];
	$scale = min( 1.5, sqrt( 3 / $ratio ) );
	$tags  = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag( 'figure' ) ) {
		return $content;
	}
	$tags->add_class( 'spag-logo-balanced' );
	$vars = '--spag-logo-scale:' . round( $scale, 3 ) . ';--spag-logo-ratio:' . round( $ratio, 3 );
	// The block's own Height setting is the logo size.
	$height = (string) ( $block['attrs']['height'] ?? '' );
	if ( preg_match( '/^\d+(\.\d+)?(px|em|rem|vw|vh)$/', $height ) ) {
		$vars .= ';--spag-logo-h:' . $height;
	}
	$style = (string) $tags->get_attribute( 'style' );
	$tags->set_attribute( 'style', rtrim( $style, '; ' ) . ( '' === $style ? '' : ';' ) . $vars );
	return $tags->get_updated_html();
}

add_filter( 'render_block_core/post-template', 'spag_sponsor_cta_card', 10, 3 );

/**
 * Optional last card in a Sponsors loop that invites new sponsors.
 *
 * @param string   $content  Block HTML.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function spag_sponsor_cta_card( $content, $block, $instance ) {
	$query = (array) ( $instance->context['query'] ?? array() );
	if ( 'spag_sponsor' !== ( $query['postType'] ?? '' ) || empty( $query['spagCtaUrl'] ) ) {
		return $content;
	}
	$pos = strrpos( $content, '</ul>' );
	if ( false === $pos ) {
		return $content;
	}
	return substr_replace( $content, spag_cta_card_html( $query ), $pos, 0 );
}

/**
 * Markup of the "Become a sponsor" card.
 *
 * @param array $query Query attributes with spagCtaUrl, spagCtaTitle, spagCtaText, spagCtaLabel.
 * @return string
 */
function spag_cta_card_html( $query ) {
	$url   = (string) $query['spagCtaUrl'];
	$title = (string) ( $query['spagCtaTitle'] ?? '' );
	$text  = (string) ( $query['spagCtaText'] ?? '' );
	$label = (string) ( $query['spagCtaLabel'] ?? '' );
	$title = '' !== $title ? $title : __( 'Your logo here', 'sponsorship-agent' );
	$label = '' !== $label ? $label : __( 'Become a sponsor', 'sponsorship-agent' );

	$html  = '<li class="wp-block-post spag-cta-card">';
	$html .= '<p class="spag-cta-card__title">' . esc_html( $title ) . '</p>';
	if ( '' !== $text ) {
		$html .= '<p class="spag-cta-card__text">' . esc_html( $text ) . '</p>';
	}
	$html .= '<a class="spag-cta-card__link" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	return $html . '</li>';
}

add_action( 'init', 'spag_query_loop_styles' );

/**
 * Logo sizing styles, loaded only where a Featured Image block is used, and a
 * Greyscale style for the Featured Image block (colour comes back on hover).
 */
function spag_query_loop_styles() {
	wp_enqueue_block_style(
		'core/post-featured-image',
		array(
			'handle' => 'spag-query-loop',
			'src'    => SPAG_URL . 'assets/query-loop.css',
			'path'   => SPAG_DIR . 'assets/query-loop.css',
			'ver'    => SPAG_VERSION,
		)
	);
	wp_enqueue_block_style(
		'core/post-template',
		array(
			'handle' => 'spag-query-loop',
			'src'    => SPAG_URL . 'assets/query-loop.css',
			'path'   => SPAG_DIR . 'assets/query-loop.css',
			'ver'    => SPAG_VERSION,
		)
	);
	register_block_style(
		'core/post-featured-image',
		array(
			'name'  => 'spag-greyscale',
			'label' => __( 'Greyscale', 'sponsorship-agent' ),
		)
	);
}

add_filter( 'render_block_core/post-content', 'spag_sponsor_content_links', 10, 3 );

/**
 * Sponsor descriptions shown with the Content block: links in them follow the link settings.
 *
 * @param string   $content  Block HTML.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function spag_sponsor_content_links( $content, $block, $instance ) {
	$post_id = (int) ( $instance->context['postId'] ?? 0 );
	if ( ! $post_id || 'spag_sponsor' !== get_post_type( $post_id ) ) {
		return $content;
	}
	return spag_desc_links( $content, $post_id );
}

add_filter( 'post_class', 'spag_sponsor_post_class', 10, 3 );

/**
 * Tier and state classes on each sponsor in a Query Loop, for styling.
 *
 * @param string[] $classes Classes.
 * @param string[] $css     Extra classes passed in.
 * @param int      $post_id Post ID.
 * @return string[]
 */
function spag_sponsor_post_class( $classes, $css, $post_id ) {
	if ( 'spag_sponsor' !== get_post_type( $post_id ) ) {
		return $classes;
	}
	$tiers = wp_get_object_terms( $post_id, 'spag_tier', array( 'fields' => 'slugs' ) );
	if ( $tiers && ! is_wp_error( $tiers ) ) {
		foreach ( $tiers as $slug ) {
			$classes[] = 'spag-tier-' . sanitize_html_class( $slug );
		}
	}
	$classes[] = spag_is_active( $post_id ) ? 'spag-current' : 'spag-past';
	return $classes;
}

add_action(
	'rest_api_init',
	function () {
		// Sponsors keep their description in the content. The Excerpt block in the
		// editor reads the REST excerpt, so expose a trimmed one like the front end shows.
		register_rest_field(
			'spag_sponsor',
			'excerpt',
			array(
				'get_callback' => function ( $data ) {
					$post = get_post( $data['id'] );
					$text = $post ? wp_trim_excerpt( '', $post ) : '';
					return array(
						'raw'       => '',
						'rendered'  => wpautop( $text ),
						'protected' => false,
					);
				},
				'schema'       => null,
			)
		);
	}
);
