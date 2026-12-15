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
				'description' => __( 'Sponsors, tiers and sponsorship dates.', 'sponsorship-agent' ),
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
		'description' => $post->post_content,
		'url'       => (string) get_post_meta( $post->ID, 'spag_url', true ),
		'link_to'   => get_post_meta( $post->ID, 'spag_link_to', true ) ?: 'url',
		'page_id'   => (int) get_post_meta( $post->ID, 'spag_page_id', true ),
		'status'    => spag_get_status( $post->ID ),
		'active'    => spag_is_active( $post->ID ),
		'tier'      => spag_sponsor_tier( $post->ID ),
		'start'     => (string) get_post_meta( $post->ID, 'spag_start', true ),
		'end'       => (string) get_post_meta( $post->ID, 'spag_end', true ),
		'ref'       => (string) get_post_meta( $post->ID, 'spag_ref', true ),
		'logo_id'   => (int) get_post_thumbnail_id( $post ),
		'logo_url'  => (string) get_the_post_thumbnail_url( $post, 'full' ),
		'edit_link' => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		'form_url'  => spag_form_url( $post->ID ),
		'pending'   => spag_get_pending( $post->ID ),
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
	$tier = array(
		'type'        => 'string',
		'description' => 'Tier slug.',
	);
	$tier_enum = wp_list_pluck( spag_get_tiers(), 'slug' );
	if ( $tier_enum ) {
		$tier['enum'] = $tier_enum;
	}

	wp_register_ability(
		'sponsorship-agent/list-sponsors',
		array(
			'label'               => __( 'List sponsors', 'sponsorship-agent' ),
			'description'         => __( 'List sponsors with descriptions, URL, logo, tier, start and end dates and active state. Filter by name, tier or status.', 'sponsorship-agent' ),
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
					if ( ! empty( $input['tier'] ) && $input['tier'] !== $s['tier'] ) {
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
			'description'         => __( 'Create or update sponsors. Matches by id, else exact name, else creates. Only fields sent change. logo_url downloads the image into the media library. For a purchase or renewal use change-dates, which handles pauses.', 'sponsorship-agent' ),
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
								'description' => array( 'type' => 'string', 'description' => 'Description shown on walls. HTML allowed: strong, em, a, p.' . ( spag_word_limit() ? ' Max ' . spag_word_limit() . ' words.' : '' ) ),
								'url'      => array( 'type' => 'string', 'description' => 'Website address. Saved as https.' ),
								'link_to'  => array(
									'type'        => 'string',
									'enum'        => array( 'url', 'page' ),
									'description' => 'url = link to the website; page = link to the sponsor page page_id.',
								),
								'page_id'  => array( 'type' => 'integer', 'description' => 'Sponsor page ID (post type spag_page), used when link_to is page.' ),
								'status'   => array(
									'type'        => 'string',
									'enum'        => array( 'auto', 'active', 'hidden' ),
									'description' => 'active = always shown (default); auto = shown between start and end; hidden = never. Sending start or end without status switches to auto.',
								),
								'tier'     => $tier,
								'start'    => array( 'type' => 'string', 'description' => 'First day, YYYY-MM-DD. Empty = already running.' ),
								'end'      => array( 'type' => 'string', 'description' => 'Last day, YYYY-MM-DD. Empty = no end date.' ),
								'ref'      => array( 'type' => 'string', 'description' => 'External reference of the latest order or subscription, e.g. woo:1234.' ),
								'logo_id'  => array( 'type' => 'integer' ),
								'logo_url' => array( 'type' => 'string' ),
								'post_status' => array(
									'type' => 'string',
									'enum' => array( 'publish', 'draft' ),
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
		'sponsorship-agent/change-dates',
		array(
			'label'               => __( 'Renew or end sponsorship', 'sponsorship-agent' ),
			'description'         => __( 'renew: a purchase, renewal or extension moves the end date forward; if the sponsorship had lapsed it restarts from start (or today). end: cancel or refund, last day defaults to yesterday. Find the sponsor by sponsor_id or ref.', 'sponsorship-agent' ),
			'category'            => 'sponsorship-agent',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'sponsor_id' => array( 'type' => 'integer' ),
					'ref'        => array( 'type' => 'string', 'description' => 'External reference. Saved on renew, used to find the sponsor when sponsor_id is missing.' ),
					'action'     => array(
						'type' => 'string',
						'enum' => array( 'renew', 'end' ),
					),
					'end'        => array( 'type' => 'string', 'description' => 'YYYY-MM-DD. Required to renew.' ),
					'start'      => array( 'type' => 'string', 'description' => 'YYYY-MM-DD, renew only: start of a new run after a pause.' ),
				),
				'required'             => array( 'action' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				$ref = $input['ref'] ?? '';
				$id  = (int) ( $input['sponsor_id'] ?? 0 );
				$id  = $id ? $id : spag_get_sponsor_by_ref( $ref );
				if ( ! $id || 'spag_sponsor' !== get_post_type( $id ) ) {
					return new WP_Error( 'spag_bad_sponsor', 'Sponsor not found.' );
				}
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return new WP_Error( 'spag_forbidden', 'You are not allowed to edit this sponsor.' );
				}
				$r = 'renew' === $input['action']
					? spag_renew( $id, $input['end'] ?? '', $input['start'] ?? '', '' !== $ref ? $ref : null )
					: spag_end_sponsorship( $id, $input['end'] ?? '' );
				return is_wp_error( $r ) ? $r : array( 'sponsor' => spag_ability_sponsor( $id ) );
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
			'description' => 'post_content',
			'post_status' => 'post_status',
		);
		if ( isset( $s['description'] ) && spag_word_limit() && spag_word_count( $s['description'] ) > spag_word_limit() ) {
			$out[] = array(
				'name'  => $s['name'] ?? '',
				/* translators: 1: words, 2: limit */
				'error' => sprintf( 'Description has %1$d words; the limit is %2$d. Shorten it and save again.', spag_word_count( $s['description'] ), spag_word_limit() ),
			);
			continue;
		}
		foreach ( $map as $from => $to ) {
			if ( isset( $s[ $from ] ) ) {
				$post[ $to ] = 'description' === $from ? wp_kses_post( $s[ $from ] ) : sanitize_textarea_field( $s[ $from ] );
			}
		}
		if ( $id && 'spag_sponsor' !== get_post_type( $id ) ) {
			$out[] = array(
				'name'  => $s['name'] ?? '',
				'error' => 'No sponsor with this ID.',
			);
			continue;
		}
		// Same rights as the admin screens: edit this sponsor, publish only if allowed.
		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			$out[] = array(
				'name'  => $s['name'] ?? '',
				'error' => 'You are not allowed to edit this sponsor.',
			);
			continue;
		}
		$can_publish = current_user_can( get_post_type_object( 'spag_sponsor' )->cap->publish_posts );
		if ( $id ) {
			$post['ID'] = $id;
			if ( 'publish' === ( $post['post_status'] ?? '' ) && 'publish' !== get_post_status( $id ) && ! $can_publish ) {
				$post['post_status'] = 'pending';
			}
			$id = wp_update_post( $post, true );
		} else {
			$post['post_status'] = $post['post_status'] ?? 'publish';
			if ( 'publish' === $post['post_status'] && ! $can_publish ) {
				$post['post_status'] = 'pending';
			}
			$id = wp_insert_post( $post, true );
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
			update_post_meta( $id, 'spag_url', spag_clean_url( $s['url'] ) );
		}
		if ( isset( $s['link_to'] ) ) {
			update_post_meta( $id, 'spag_link_to', 'page' === $s['link_to'] ? 'page' : 'url' );
		}
		if ( isset( $s['page_id'] ) ) {
			update_post_meta( $id, 'spag_page_id', absint( $s['page_id'] ) );
		}
		if ( isset( $s['status'] ) ) {
			update_post_meta( $id, 'spag_status', sanitize_key( $s['status'] ) );
		}
		if ( ! empty( $s['tier'] ) ) {
			wp_set_object_terms( $id, sanitize_title( $s['tier'] ), 'spag_tier' );
		}
		if ( ( isset( $s['start'] ) || isset( $s['end'] ) ) && ! isset( $s['status'] ) ) {
			update_post_meta( $id, 'spag_status', 'auto' );
		}
		if ( isset( $s['start'] ) || isset( $s['end'] ) ) {
			$cur = spag_get_dates( $id );
			$r   = spag_set_dates( $id, $s['start'] ?? $cur['start'], $s['end'] ?? $cur['end'], $s['ref'] ?? null );
			if ( is_wp_error( $r ) ) {
				$errors[] = $r->get_error_message();
			}
		} elseif ( isset( $s['ref'] ) ) {
			update_post_meta( $id, 'spag_ref', sanitize_text_field( $s['ref'] ) );
		}
		if ( ! empty( $s['logo_id'] ) ) {
			set_post_thumbnail( $id, (int) $s['logo_id'] );
		} elseif ( ! empty( $s['logo_url'] ) && ! current_user_can( 'upload_files' ) ) {
			$errors[] = 'Logo: you are not allowed to upload files.';
		} elseif ( ! empty( $s['logo_url'] ) ) {
			$media = spag_import_logo( $id, $s['logo_url'] );
			if ( is_wp_error( $media ) ) {
				$errors[] = 'Logo: ' . $media->get_error_message();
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
