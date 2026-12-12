<?php
/**
 * Abilities (WordPress Abilities API), exposed to MCP clients and AI agents.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_categories_init',
	function () {
		wp_register_ability_category(
			'sponsorship-agent',
			array(
				'label'       => __( 'Sponsorship Agent', 'sponsorship-agent' ),
				'description' => __( 'Sponsors, tiers and bookings.', 'sponsorship-agent' ),
			)
		);
	}
);

add_action( 'wp_abilities_api_init', 'spag_register_abilities' );

/**
 * Full data of a sponsor for abilities.
 *
 * @param int $id Sponsor ID.
 * @return array
 */
function spag_ability_sponsor( $id ) {
	$post = get_post( $id );
	return array(
		'id'        => $post->ID,
		'name'      => $post->post_title,
		'short'     => $post->post_excerpt,
		'long'      => $post->post_content,
		'url'       => (string) get_post_meta( $post->ID, 'spag_url', true ),
		'status'    => get_post_meta( $post->ID, 'spag_status', true ) ?: 'auto',
		'active'    => spag_is_active( $post->ID ),
		'tier'      => spag_sponsor_tier( $post->ID ),
		'top_tier'  => spag_sponsor_top_tier( $post->ID ),
		'logo_id'   => (int) get_post_thumbnail_id( $post ),
		'logo_url'  => (string) get_the_post_thumbnail_url( $post, 'full' ),
		'bookings'  => spag_get_bookings( $post->ID ),
		'edit_link' => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
	);
}

/**
 * Register abilities.
 */
function spag_register_abilities() {

	$can_edit = function () {
		return current_user_can( 'edit_posts' );
	};
	$meta     = function ( $readonly, $extra = array() ) {
		return array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
			'annotations'  => array_merge( array( 'readonly' => $readonly ), $extra ),
		);
	};
	$booking  = spag_booking_schema();
	$tier_enum = wp_list_pluck( spag_get_tiers(), 'slug' );
	if ( $tier_enum ) {
		$booking['properties']['tier']['enum'] = $tier_enum;
	}

	wp_register_ability(
		'sponsorship-agent/list-sponsors',
		array(
			'label'               => __( 'List sponsors', 'sponsorship-agent' ),
			'description'         => __( 'List sponsors with descriptions, URL, logo, tier, active state and bookings. Filter by name, tier or status.', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'search' => array( 'type' => 'string', 'description' => 'Name search.' ),
					'tier'   => array( 'type' => 'string', 'description' => 'Tier slug.' ),
					'status' => array(
						'type' => 'string',
						'enum' => array( 'current', 'past', 'all' ),
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input = array() ) {
				$ids    = get_posts(
					array(
						'post_type'      => 'spag_sponsor',
						'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
						's'              => $input['search'] ?? '',
						'fields'         => 'ids',
					)
				);
				$status = $input['status'] ?? 'all';
				$out    = array();
				foreach ( $ids as $id ) {
					$s = spag_ability_sponsor( $id );
					if ( ( 'current' === $status && ! $s['active'] ) || ( 'past' === $status && $s['active'] ) ) {
						continue;
					}
					if ( ! empty( $input['tier'] ) && $input['tier'] !== ( $s['active'] ? $s['tier'] : $s['top_tier'] ) ) {
						continue;
					}
					$out[] = $s;
				}
				return array( 'sponsors' => $out );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( true ),
		)
	);

	wp_register_ability(
		'sponsorship-agent/save-sponsors',
		array(
			'label'               => __( 'Save sponsors', 'sponsorship-agent' ),
			'description'         => __( 'Create or update sponsors. Matches by id, else exact name, else creates. Only fields sent change. logo_url downloads the image into the media library. bookings replaces the whole list; to add one booking use add-booking.', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'sponsors' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'       => array( 'type' => 'integer' ),
								'name'     => array( 'type' => 'string', 'description' => 'Company name.' ),
								'short'    => array( 'type' => 'string', 'description' => 'Short description (ad copy).' ),
								'long'     => array( 'type' => 'string', 'description' => 'Long description, HTML allowed.' ),
								'url'      => array( 'type' => 'string' ),
								'status'   => array(
									'type'        => 'string',
									'enum'        => array( 'auto', 'active', 'hidden' ),
									'description' => 'auto = shown while a booking runs; active = always shown; hidden = never.',
								),
								'tier'     => array( 'type' => 'string', 'description' => 'Tier slug, for sponsors without bookings.' ),
								'logo_id'  => array( 'type' => 'integer' ),
								'logo_url' => array( 'type' => 'string' ),
								'post_status' => array(
									'type' => 'string',
									'enum' => array( 'publish', 'draft' ),
								),
								'bookings' => array(
									'type'  => 'array',
									'items' => $booking,
								),
							),
						),
					),
				),
				'required'             => array( 'sponsors' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => 'spag_ability_save_sponsors',
			'permission_callback' => $can_edit,
			'meta'                => $meta( false, array( 'destructive' => false, 'idempotent' => true ) ),
		)
	);

	wp_register_ability(
		'sponsorship-agent/add-booking',
		array(
			'label'               => __( 'Add booking', 'sponsorship-agent' ),
			'description'         => __( 'Add a booking (tier, start, end) to a sponsor. With a ref it is idempotent: the same ref updates the booking.', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'sponsor_id' => array( 'type' => 'integer' ),
					'booking'    => $booking,
				),
				'required'             => array( 'sponsor_id', 'booking' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				return spag_ability_result( spag_add_booking( (int) $input['sponsor_id'], $input['booking'] ) );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( false, array( 'idempotent' => true ) ),
		)
	);

	wp_register_ability(
		'sponsorship-agent/change-booking',
		array(
			'label'               => __( 'Extend or end booking', 'sponsorship-agent' ),
			'description'         => __( 'Find a booking by ref and either extend it to a new end date (renewal) or end it (cancel, refund).', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'ref'    => array( 'type' => 'string' ),
					'action' => array(
						'type' => 'string',
						'enum' => array( 'extend', 'end' ),
					),
					'end'    => array( 'type' => 'string', 'description' => 'YYYY-MM-DD. Required to extend; to end, defaults to yesterday.' ),
				),
				'required'             => array( 'ref', 'action' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				if ( 'extend' === $input['action'] ) {
					return spag_ability_result( spag_extend_booking( $input['ref'], $input['end'] ?? '' ) );
				}
				return spag_ability_result( spag_end_booking( $input['ref'], $input['end'] ?? '' ) );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( false, array( 'destructive' => false ) ),
		)
	);

	wp_register_ability(
		'sponsorship-agent/tier-availability',
		array(
			'label'               => __( 'Tier availability', 'sponsorship-agent' ),
			'description'         => __( 'Spots, booked and left for each tier in the period (month or year) containing a date.', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'date' => array( 'type' => 'string', 'description' => 'YYYY-MM-DD, default today.' ),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input = array() ) {
				$out = array();
				foreach ( spag_get_tiers() as $t ) {
					$out[] = spag_tier_availability( $t['slug'], $input['date'] ?? '' ) + array( 'name' => $t['name'] );
				}
				return array( 'tiers' => $out );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( true ),
		)
	);

	wp_register_ability(
		'sponsorship-agent/get-wall-html',
		array(
			'label'               => __( 'Get sponsor wall HTML', 'sponsorship-agent' ),
			'description'         => __( 'Render a sponsor wall. Use template "email" for newsletter-safe HTML of a tier.', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'template'  => array(
						'type' => 'string',
						'enum' => array_keys( spag_templates() ),
					),
					'tier'      => array( 'type' => 'string' ),
					'status'    => array(
						'type' => 'string',
						'enum' => array( 'current', 'past', 'all' ),
					),
					'show_desc' => array( 'type' => 'boolean' ),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input = array() ) {
				return array( 'html' => spag_render_wall( $input ) );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( true ),
		)
	);
}

/**
 * Turn a WP_Error into an ability error.
 *
 * @param mixed $result Result.
 * @return mixed
 */
function spag_ability_result( $result ) {
	return is_wp_error( $result ) ? $result : array( 'booking' => $result );
}

/**
 * Save sponsors ability.
 *
 * @param array $input Input.
 * @return array
 */
function spag_ability_save_sponsors( $input ) {
	$out = array();
	foreach ( $input['sponsors'] as $s ) {
		$id = (int) ( $s['id'] ?? 0 );
		if ( ! $id && ! empty( $s['name'] ) ) {
			$id = spag_get_sponsor_by_name( $s['name'] );
		}
		$post = array( 'post_type' => 'spag_sponsor' );
		$map  = array(
			'name'        => 'post_title',
			'short'       => 'post_excerpt',
			'long'        => 'post_content',
			'post_status' => 'post_status',
		);
		foreach ( $map as $from => $to ) {
			if ( isset( $s[ $from ] ) ) {
				$post[ $to ] = 'long' === $from ? wp_kses_post( $s[ $from ] ) : sanitize_textarea_field( $s[ $from ] );
			}
		}
		if ( $id ) {
			$post['ID'] = $id;
			$id         = wp_update_post( $post, true );
		} else {
			$post['post_status'] = $post['post_status'] ?? 'publish';
			$id                  = wp_insert_post( $post, true );
		}
		if ( is_wp_error( $id ) ) {
			$out[] = array(
				'name'  => $s['name'] ?? '',
				'error' => $id->get_error_message(),
			);
			continue;
		}
		$errors = array();
		if ( isset( $s['url'] ) ) {
			update_post_meta( $id, 'spag_url', esc_url_raw( $s['url'] ) );
		}
		if ( isset( $s['status'] ) ) {
			update_post_meta( $id, 'spag_status', sanitize_key( $s['status'] ) );
		}
		if ( ! empty( $s['tier'] ) ) {
			wp_set_object_terms( $id, sanitize_title( $s['tier'] ), 'spag_tier' );
		}
		if ( isset( $s['bookings'] ) ) {
			$r = spag_set_bookings( $id, $s['bookings'] );
			if ( is_wp_error( $r ) ) {
				$errors[] = $r->get_error_message();
			}
		}
		if ( ! empty( $s['logo_id'] ) ) {
			set_post_thumbnail( $id, (int) $s['logo_id'] );
		} elseif ( ! empty( $s['logo_url'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$media = media_sideload_image( esc_url_raw( $s['logo_url'] ), $id, get_the_title( $id ) . ' logo', 'id' );
			if ( is_wp_error( $media ) ) {
				$errors[] = 'Logo: ' . $media->get_error_message();
			} else {
				set_post_thumbnail( $id, $media );
			}
		}
		$row = array(
			'id'   => $id,
			'name' => get_the_title( $id ),
		);
		if ( $errors ) {
			$row['errors'] = $errors;
		}
		$out[] = $row;
	}
	return array( 'saved' => $out );
}
