<?php
/**
 * Sponsor post type, tier taxonomy and meta.
 *
 * Sponsor post: title = company name, content = description (classic editor,
 * bold, italic, links), featured image = logo. A sponsor can link to its website
 * or to a normal page on the site (built with the block editor).
 *
 * @package SponsorMaestro
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'spag_register_content' );

/**
 * Register the post type, taxonomy and meta.
 */
function spag_register_content() {

	register_post_type(
		'spag_sponsor',
		array(
			'labels'             => array(
				'name'               => __( 'Sponsors', 'sponsor-maestro' ),
				'singular_name'      => __( 'Sponsor', 'sponsor-maestro' ),
				'add_new_item'       => __( 'Add sponsor', 'sponsor-maestro' ),
				'edit_item'          => __( 'Edit sponsor', 'sponsor-maestro' ),
				'new_item'           => __( 'New sponsor', 'sponsor-maestro' ),
				'view_item'          => __( 'View sponsor', 'sponsor-maestro' ),
				'search_items'       => __( 'Search sponsors', 'sponsor-maestro' ),
				'not_found'          => __( 'No sponsors found.', 'sponsor-maestro' ),
				'featured_image'     => __( 'Logo', 'sponsor-maestro' ),
				'set_featured_image' => __( 'Set logo', 'sponsor-maestro' ),
				'remove_featured_image' => __( 'Remove logo', 'sponsor-maestro' ),
				'use_featured_image' => __( 'Use as logo', 'sponsor-maestro' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'exclude_from_search' => true,
			'show_ui'            => true,
			'show_in_rest'       => true,
			'has_archive'        => false,
			'rewrite'            => false,
			'menu_icon'          => 'dashicons-megaphone',
			'menu_position'      => 26,
			'supports'           => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'page-attributes' ),
		)
	);

	// Sponsor pages: optional public pages built with the block editor, e.g. /sponsors/acme/.
	// They live under the chosen sponsors page, else under the URL base. No archive,
	// so the base address itself stays free for a normal page (or nothing).
	register_post_type(
		'spag_page',
		array(
			'labels'        => array(
				'name'          => __( 'Sponsor pages', 'sponsor-maestro' ),
				'singular_name' => __( 'Sponsor page', 'sponsor-maestro' ),
				'add_new_item'  => __( 'Add sponsor page', 'sponsor-maestro' ),
				'edit_item'     => __( 'Edit sponsor page', 'sponsor-maestro' ),
				'new_item'      => __( 'New sponsor page', 'sponsor-maestro' ),
				'view_item'     => __( 'View sponsor page', 'sponsor-maestro' ),
				'search_items'  => __( 'Search sponsor pages', 'sponsor-maestro' ),
				'not_found'     => __( 'No sponsor pages found.', 'sponsor-maestro' ),
				'all_items'     => __( 'Sponsor pages', 'sponsor-maestro' ),
			),
			'public'        => true,
			'show_in_menu'  => 'edit.php?post_type=spag_sponsor',
			'show_in_rest'  => true,
			'has_archive'   => false,
			'rewrite'       => array(
				'slug'       => spag_page_base(),
				'with_front' => false,
			),
			'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
		)
	);

	register_taxonomy(
		'spag_tier',
		'spag_sponsor',
		array(
			'labels'            => array(
				'name'          => __( 'Tiers', 'sponsor-maestro' ),
				'singular_name' => __( 'Tier', 'sponsor-maestro' ),
				'add_new_item'  => __( 'Add tier', 'sponsor-maestro' ),
				'edit_item'     => __( 'Edit tier', 'sponsor-maestro' ),
				'search_items'  => __( 'Search tiers', 'sponsor-maestro' ),
				'not_found'     => __( 'No tiers found.', 'sponsor-maestro' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'rewrite'           => false,
			'meta_box_cb'       => 'spag_tier_meta_box',
		)
	);

	$auth = function () {
		return current_user_can( 'edit_posts' );
	};

	register_post_meta(
		'spag_sponsor',
		'spag_url',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'spag_clean_url',
			'auth_callback'     => $auth,
		)
	);

	register_post_meta(
		'spag_sponsor',
		'spag_extra_url',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'spag_clean_url',
			'auth_callback'     => $auth,
		)
	);

	// active = always shown (default); auto = shown between the start and end dates; hidden = never shown.
	register_post_meta(
		'spag_sponsor',
		'spag_status',
		array(
			'type'          => 'string',
			'single'        => true,
			'default'       => 'active',
			'auth_callback' => $auth,
			'show_in_rest'  => array(
				'schema' => array(
					'type' => 'string',
					'enum' => array( 'auto', 'active', 'hidden' ),
				),
			),
		)
	);

	// Link target: url = the sponsor's website, page = a page on this site.
	register_post_meta(
		'spag_sponsor',
		'spag_link_to',
		array(
			'type'          => 'string',
			'single'        => true,
			'default'       => 'url',
			'auth_callback' => $auth,
			'show_in_rest'  => array(
				'schema' => array(
					'type' => 'string',
					'enum' => array( 'url', 'page' ),
				),
			),
		)
	);
	register_post_meta(
		'spag_sponsor',
		'spag_page_id',
		array(
			'type'          => 'integer',
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => $auth,
		)
	);

	// Whole days, Y-m-d, site timezone. Empty start = already running, empty end = no end date.
	foreach ( array( 'spag_start', 'spag_end', 'spag_ref' ) as $key ) {
		register_post_meta(
			'spag_sponsor',
			$key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'spag_ref' === $key ? 'sanitize_text_field' : 'spag_clean_date',
				'auth_callback'     => $auth,
			)
		);
	}

	// Own link settings; empty = site default. Rel is space-separated tokens or "dofollow".
	register_post_meta(
		'spag_sponsor',
		'spag_link_rel',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => function ( $v ) {
				$rel = spag_clean_rel( $v );
				return '' === trim( (string) $v ) ? '' : ( $rel ? implode( ' ', $rel ) : 'dofollow' );
			},
			'auth_callback'     => $auth,
		)
	);
	register_post_meta(
		'spag_sponsor',
		'spag_link_new_tab',
		array(
			'type'          => 'string',
			'single'        => true,
			'auth_callback' => $auth,
			'show_in_rest'  => array(
				'schema' => array(
					'type' => 'string',
					'enum' => array( '', 'yes', 'no' ),
				),
			),
		)
	);

	foreach ( array( 'spag_rank', 'spag_logo_width', 'spag_spots' ) as $key ) {
		register_term_meta(
			'spag_tier',
			$key,
			array(
				'type'         => 'integer',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
	}
	register_term_meta(
		'spag_tier',
		'spag_logo_shape',
		array(
			'type'         => 'string',
			'single'       => true,
			'default'      => 'free',
			'show_in_rest' => true,
		)
	);
	register_term_meta(
		'spag_tier',
		'spag_period',
		array(
			'type'         => 'string',
			'single'       => true,
			'default'      => 'month',
			'show_in_rest' => true,
		)
	);
}

/**
 * Tier settings.
 *
 * @param WP_Term|int $term Tier.
 * @return array
 */
function spag_tier_data( $term ) {
	$term = get_term( $term, 'spag_tier' );
	if ( ! $term || is_wp_error( $term ) ) {
		return array();
	}
	return array(
		'id'         => $term->term_id,
		'slug'       => $term->slug,
		'name'       => $term->name,
		'rank'       => (int) get_term_meta( $term->term_id, 'spag_rank', true ),
		'logo_width' => (int) get_term_meta( $term->term_id, 'spag_logo_width', true ), // 0 = full width.
		'logo_shape' => get_term_meta( $term->term_id, 'spag_logo_shape', true ) ?: 'free',
		'spots'      => (int) get_term_meta( $term->term_id, 'spag_spots', true ),
		'period'     => get_term_meta( $term->term_id, 'spag_period', true ) ?: 'month',
	);
}

/**
 * All tiers, highest rank first.
 *
 * @return array[]
 */
function spag_get_tiers() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'spag_tier',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$tiers = array_map( 'spag_tier_data', $terms );
	usort(
		$tiers,
		function ( $a, $b ) {
			return $b['rank'] <=> $a['rank'];
		}
	);
	return $tiers;
}

/**
 * Logo shapes a tier can use.
 *
 * @return array slug => [ label, CSS aspect ratio or '' ]
 */
function spag_logo_shapes() {
	return array(
		'free'   => array( __( 'As uploaded (landscape logos)', 'sponsor-maestro' ), '' ),
		'wide'   => array( __( 'Wide box, 3:1', 'sponsor-maestro' ), '3/1' ),
		'square' => array( __( 'Square box, 1:1 (icon or thumbnail)', 'sponsor-maestro' ), '1/1' ),
	);
}

/**
 * Upload advice for a tier's logo, e.g. "Square logo or icon, at least 240 x 240 px".
 *
 * @param array $t Tier data.
 * @return string
 */
function spag_logo_hint( $t = array() ) {
	$w     = ! empty( $t ) ? ( $t['logo_width'] ? 2 * $t['logo_width'] : 1200 ) : 600;
	$shape = $t['logo_shape'] ?? 'free';
	$full  = ! empty( $t ) && ! $t['logo_width'];
	if ( 'square' === $shape ) {
		/* translators: 1: px, 2: px */
		$size = sprintf( __( 'Square logo or icon, at least %1$d x %2$d px.', 'sponsor-maestro' ), $w, $w );
	} elseif ( 'wide' === $shape ) {
		/* translators: 1: px, 2: px */
		$size = sprintf( __( 'Wide logo, 3:1, at least %1$d x %2$d px.', 'sponsor-maestro' ), $w, (int) round( $w / 3 ) );
	} else {
		/* translators: %d: px */
		$size = sprintf( __( 'Landscape logo, at least %d px wide.', 'sponsor-maestro' ), $w );
	}
	$intro = ! empty( $t )
		/* translators: 1: tier name, 2: width */
		? sprintf( __( '%1$s tier shows logos %2$s.', 'sponsor-maestro' ), $t['name'], $full ? __( 'full width', 'sponsor-maestro' ) : $t['logo_width'] . ' px wide' ) . ' '
		: '';
	return $intro . $size . ' ' . __( 'Transparent PNG or WebP.', 'sponsor-maestro' );
}

// Sponsor page URLs follow the sponsors page: refresh rewrite rules when its address changes.
add_action(
	'post_updated',
	function ( $id, $after, $before ) {
		if ( (int) spag_setting( 'page' ) === (int) $id && ( $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent || $after->post_status !== $before->post_status ) ) {
			update_option( 'spag_flush', 1 );
		}
	},
	10,
	3
);
add_action(
	'init',
	function () {
		if ( get_option( 'spag_flush' ) ) {
			delete_option( 'spag_flush' );
			flush_rewrite_rules();
		}
	},
	99
);

/**
 * Create or update a tier.
 *
 * @param array $t slug or name, plus optional name, rank, logo_width, spots, period (month|year), logo_shape.
 * @return int|WP_Error Term ID.
 */
function spag_upsert_tier( $t ) {
	$slug = sanitize_title( $t['slug'] ?? ( $t['name'] ?? '' ) );
	if ( '' === $slug ) {
		return new WP_Error( 'spag_bad_tier', 'A tier needs a slug or a name.' );
	}
	$term = get_term_by( 'slug', $slug, 'spag_tier' );
	if ( $term ) {
		$id = $term->term_id;
		if ( ! empty( $t['name'] ) && $t['name'] !== $term->name ) {
			wp_update_term( $id, 'spag_tier', array( 'name' => sanitize_text_field( $t['name'] ) ) );
		}
	} else {
		$new = wp_insert_term( sanitize_text_field( $t['name'] ?? $slug ), 'spag_tier', array( 'slug' => $slug ) );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$id = $new['term_id'];
	}
	foreach ( array( 'rank', 'logo_width', 'spots' ) as $k ) {
		if ( isset( $t[ $k ] ) ) {
			update_term_meta( $id, 'spag_' . $k, absint( $t[ $k ] ) );
		}
	}
	if ( isset( $t['period'] ) ) {
		update_term_meta( $id, 'spag_period', 'year' === $t['period'] ? 'year' : 'month' );
	}
	if ( isset( $t['logo_shape'] ) && array_key_exists( $t['logo_shape'], spag_logo_shapes() ) ) {
		update_term_meta( $id, 'spag_logo_shape', $t['logo_shape'] );
	}
	return (int) $id;
}
