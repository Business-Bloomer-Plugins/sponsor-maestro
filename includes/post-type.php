<?php
/**
 * Sponsor post type, tier taxonomy and meta.
 *
 * Sponsor post: title = company name, excerpt = short description,
 * content = long description, featured image = logo.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'spag_register_content' );

/**
 * Register the post type, taxonomy and meta.
 */
function spag_register_content() {

	$public = (bool) spag_setting( 'single_pages' );

	register_post_type(
		'spag_sponsor',
		array(
			'labels'             => array(
				'name'               => __( 'Sponsors', 'sponsorship-agent' ),
				'singular_name'      => __( 'Sponsor', 'sponsorship-agent' ),
				'add_new_item'       => __( 'Add sponsor', 'sponsorship-agent' ),
				'edit_item'          => __( 'Edit sponsor', 'sponsorship-agent' ),
				'new_item'           => __( 'New sponsor', 'sponsorship-agent' ),
				'view_item'          => __( 'View sponsor', 'sponsorship-agent' ),
				'search_items'       => __( 'Search sponsors', 'sponsorship-agent' ),
				'not_found'          => __( 'No sponsors found.', 'sponsorship-agent' ),
				'featured_image'     => __( 'Logo', 'sponsorship-agent' ),
				'set_featured_image' => __( 'Set logo', 'sponsorship-agent' ),
				'remove_featured_image' => __( 'Remove logo', 'sponsorship-agent' ),
				'use_featured_image' => __( 'Use as logo', 'sponsorship-agent' ),
			),
			'public'             => $public,
			'publicly_queryable' => $public,
			'exclude_from_search' => true,
			'show_ui'            => true,
			'show_in_rest'       => true,
			'has_archive'        => false,
			'rewrite'            => $public ? array( 'slug' => sanitize_title( spag_setting( 'slug' ) ), 'with_front' => false ) : false,
			'menu_icon'          => 'dashicons-megaphone',
			'menu_position'      => 26,
			'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'page-attributes' ),
		)
	);

	register_taxonomy(
		'spag_tier',
		'spag_sponsor',
		array(
			'labels'            => array(
				'name'          => __( 'Tiers', 'sponsorship-agent' ),
				'singular_name' => __( 'Tier', 'sponsorship-agent' ),
				'add_new_item'  => __( 'Add tier', 'sponsorship-agent' ),
				'edit_item'     => __( 'Edit tier', 'sponsorship-agent' ),
				'search_items'  => __( 'Search tiers', 'sponsorship-agent' ),
				'not_found'     => __( 'No tiers found.', 'sponsorship-agent' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'rewrite'           => false,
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
			'sanitize_callback' => 'esc_url_raw',
			'auth_callback'     => $auth,
		)
	);

	// auto = active while a booking covers today; active = always shown (friends); hidden = never shown.
	register_post_meta(
		'spag_sponsor',
		'spag_status',
		array(
			'type'          => 'string',
			'single'        => true,
			'default'       => 'auto',
			'show_in_rest'  => true,
			'auth_callback' => $auth,
		)
	);

	register_post_meta(
		'spag_sponsor',
		'spag_bookings',
		array(
			'type'          => 'array',
			'single'        => true,
			'default'       => array(),
			'auth_callback' => $auth,
			'show_in_rest'  => array(
				'schema' => array(
					'type'  => 'array',
					'items' => spag_booking_schema(),
				),
			),
		)
	);

	// Highest tier ever booked (term ID), kept in sync from bookings.
	register_post_meta(
		'spag_sponsor',
		'spag_top_tier',
		array(
			'type'          => 'integer',
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => $auth,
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
 * JSON schema of a booking.
 *
 * @return array
 */
function spag_booking_schema() {
	return array(
		'type'       => 'object',
		'properties' => array(
			'tier'  => array(
				'type'        => 'string',
				'description' => 'Tier slug.',
			),
			'start' => array(
				'type'        => 'string',
				'description' => 'Start date, YYYY-MM-DD.',
			),
			'end'   => array(
				'type'        => 'string',
				'description' => 'End date, YYYY-MM-DD. Empty for no end.',
			),
			'ref'   => array(
				'type'        => 'string',
				'description' => 'External reference, unique per booking, e.g. woo:1234 or stripe:sub_abc.',
			),
			'note'  => array( 'type' => 'string' ),
		),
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
		'logo_width' => (int) get_term_meta( $term->term_id, 'spag_logo_width', true ) ?: 160,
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
