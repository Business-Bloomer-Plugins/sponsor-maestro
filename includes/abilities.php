<?php
/**
 * Abilities (WordPress Abilities API), exposed to MCP clients and AI agents.
 *
 * @package SponsorMaestro
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_categories_init',
	function () {
		wp_register_ability_category(
			'sponsor-maestro',
			array(
				'label'       => __( 'Sponsor Maestro', 'sponsor-maestro' ),
				'description' => __( 'Sponsors, tiers and sponsorship dates.', 'sponsor-maestro' ),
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
		'extra_url' => (string) get_post_meta( $post->ID, 'spag_extra_url', true ),
		'link_to'   => get_post_meta( $post->ID, 'spag_link_to', true ) ?: 'url',
		'page_id'   => (int) get_post_meta( $post->ID, 'spag_page_id', true ),
		'status'    => spag_get_status( $post->ID ),
		'active'    => spag_is_active( $post->ID ),
		'tier'      => spag_sponsor_tier( $post->ID ),
		'start'     => (string) get_post_meta( $post->ID, 'spag_start', true ),
		'end'       => (string) get_post_meta( $post->ID, 'spag_end', true ),
		'ref'       => (string) get_post_meta( $post->ID, 'spag_ref', true ),
		'link_rel'  => (string) get_post_meta( $post->ID, 'spag_link_rel', true ),
		'link_new_tab' => (string) get_post_meta( $post->ID, 'spag_link_new_tab', true ),
		'logo_id'   => (int) get_post_thumbnail_id( $post ),
		'logo_url'  => (string) get_the_post_thumbnail_url( $post, 'full' ),
		'edit_link' => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		'form_url'  => get_post_meta( $post->ID, 'spag_key', true ) ? spag_form_url( $post->ID ) : '',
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
	// Explicit hints: MCP clients treat a missing "destructive" as true.
	$meta     = function ( $readonly, $extra = array() ) {
		$base = $readonly
			? array( 'readonly' => true, 'destructive' => false, 'idempotent' => true )
			: array( 'readonly' => false, 'destructive' => false, 'idempotent' => false );
		return array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
			'annotations'  => array_merge( $base, $extra ),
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
		'sponsor-maestro/list-sponsors',
		array(
			'label'               => __( 'List sponsors', 'sponsor-maestro' ),
			'description'         => __( 'List sponsors with descriptions, URL, logo, tier, start and end dates and active state. Filter by name, tier or status.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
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
					// Drafts, private sponsors and form links: only for sponsors this user can edit.
					if ( ! current_user_can( 'edit_post', $id ) ) {
						continue;
					}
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
		'sponsor-maestro/save-sponsors',
		array(
			'label'               => __( 'Save sponsors', 'sponsor-maestro' ),
			'description'         => __( 'Create or update sponsors. Matches by id, else exact name, else creates. Only fields sent change. logo_url downloads the image into the media library. For a purchase or renewal use change-dates, which handles pauses.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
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
								'extra_url' => array( 'type' => 'string', 'description' => 'Extra link (the site names it in settings, e.g. an X or LinkedIn profile). https only. Empty clears it.' ),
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
								'link_rel' => array( 'type' => 'string', 'description' => 'Own link rel, space separated from: dofollow sponsored nofollow noopener noreferrer. Empty = site default.' ),
								'link_new_tab' => array(
									'type'        => 'string',
									'enum'        => array( '', 'yes', 'no' ),
									'description' => 'Own new tab choice. Empty = site default.',
								),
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
		'sponsor-maestro/change-dates',
		array(
			'label'               => __( 'Renew or end sponsorship', 'sponsor-maestro' ),
			'description'         => __( 'renew: a purchase, renewal or extension moves the end date forward; if the sponsorship had lapsed it restarts from start (or today). end: cancel or refund, last day defaults to yesterday. Find the sponsor by sponsor_id or ref.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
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
		'sponsor-maestro/tier-availability',
		array(
			'label'               => __( 'Tier availability', 'sponsor-maestro' ),
			'description'         => __( 'Spots, booked and left for each tier in the period (month or year) containing a date.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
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
		'sponsor-maestro/get-wall-html',
		array(
			'label'               => __( 'Get sponsor wall HTML', 'sponsor-maestro' ),
			'description'         => __( 'Render a sponsor wall. Use template "email" for newsletter-safe HTML of a tier.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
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

	$can_manage = function () {
		return current_user_can( 'manage_categories' );
	};

	wp_register_ability(
		'sponsor-maestro/list-tiers',
		array(
			'label'               => __( 'List tiers', 'sponsor-maestro' ),
			'description'         => __( 'List sponsorship tiers with rank, logo width, spots per period, period and sponsor count.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
			),
			'execute_callback'    => function () {
				$out = array();
				foreach ( spag_get_tiers() as $t ) {
					$term       = get_term( $t['id'], 'spag_tier' );
					$t['count'] = $term && ! is_wp_error( $term ) ? (int) $term->count : 0;
					$out[]      = $t;
				}
				return array( 'tiers' => $out );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( true ),
		)
	);

	wp_register_ability(
		'sponsor-maestro/save-tiers',
		array(
			'label'               => __( 'Save tiers', 'sponsor-maestro' ),
			'description'         => __( 'Create or update tiers, matched by slug. Only fields sent change. Higher rank shows first.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'tiers' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'slug'       => array( 'type' => 'string' ),
								'name'       => array( 'type' => 'string' ),
								'rank'       => array( 'type' => 'integer', 'description' => 'Higher shows first.' ),
								'logo_width' => array( 'type' => 'integer', 'description' => 'Logo width in px on walls, 0 = full width.' ),
								'spots'      => array( 'type' => 'integer', 'description' => 'Sponsors per period, 0 = unlimited.' ),
								'period'     => array(
									'type' => 'string',
									'enum' => array( 'month', 'year' ),
								),
								'logo_shape' => array(
									'type' => 'string',
									'enum' => array_keys( spag_logo_shapes() ),
								),
							),
						),
					),
				),
				'required'             => array( 'tiers' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				$out = array();
				foreach ( $input['tiers'] as $t ) {
					$id    = spag_upsert_tier( $t );
					$out[] = is_wp_error( $id )
						? array(
							'slug'  => $t['slug'] ?? ( $t['name'] ?? '' ),
							'error' => $id->get_error_message(),
						)
						: spag_tier_data( $id );
				}
				return array( 'saved' => $out );
			},
			'permission_callback' => $can_manage,
			'meta'                => $meta( false, array( 'idempotent' => true ) ),
		)
	);

	wp_register_ability(
		'sponsor-maestro/delete-tier',
		array(
			'label'               => __( 'Delete tier', 'sponsor-maestro' ),
			'description'         => __( 'Delete a tier. Refused while sponsors use it, unless move_to names a tier to move them to.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'slug'    => array( 'type' => 'string' ),
					'move_to' => array( 'type' => 'string', 'description' => 'Tier slug that takes its sponsors.' ),
				),
				'required'             => array( 'slug' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				$term = get_term_by( 'slug', sanitize_title( $input['slug'] ), 'spag_tier' );
				if ( ! $term ) {
					return new WP_Error( 'spag_bad_tier', 'Tier not found.' );
				}
				$ids = get_objects_in_term( $term->term_id, 'spag_tier' );
				if ( $ids && ! is_wp_error( $ids ) ) {
					$to = empty( $input['move_to'] ) ? null : get_term_by( 'slug', sanitize_title( $input['move_to'] ), 'spag_tier' );
					if ( ! $to || $to->term_id === $term->term_id ) {
						return new WP_Error( 'spag_tier_in_use', sprintf( '%d sponsors use this tier. Send move_to to move them first.', count( $ids ) ) );
					}
					foreach ( $ids as $sid ) {
						wp_set_object_terms( (int) $sid, (int) $to->term_id, 'spag_tier' );
					}
				}
				$r = wp_delete_term( $term->term_id, 'spag_tier' );
				return is_wp_error( $r ) ? $r : array(
					'deleted' => $term->slug,
					'moved'   => is_array( $ids ) ? count( $ids ) : 0,
				);
			},
			'permission_callback' => $can_manage,
			'meta'                => $meta( false, array( 'destructive' => true ) ),
		)
	);

	wp_register_ability(
		'sponsor-maestro/delete-sponsor',
		array(
			'label'               => __( 'Delete sponsor', 'sponsor-maestro' ),
			'description'         => __( 'Delete a sponsor, for example after a refund. Moves it to the trash unless force is true. delete_logo also deletes its logo from the media library when no other post uses it. To only stop showing a sponsor, save it with status hidden instead.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'          => array( 'type' => 'integer' ),
					'force'       => array(
						'type'        => 'boolean',
						'description' => 'true = delete permanently; false (default) = move to the trash.',
					),
					'delete_logo' => array(
						'type'        => 'boolean',
						'description' => 'Also delete the logo image, if no other post uses it. Default false.',
					),
				),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				$id   = (int) $input['id'];
				$post = get_post( $id );
				if ( ! $post || 'spag_sponsor' !== $post->post_type ) {
					return new WP_Error( 'spag_not_found', 'Sponsor not found.' );
				}
				if ( ! current_user_can( 'delete_post', $id ) ) {
					return new WP_Error( 'spag_forbidden', 'You cannot delete this sponsor.' );
				}
				$logo     = (int) get_post_thumbnail_id( $id );
				$logo_del = false;
				$force    = ! empty( $input['force'] );
				$r        = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );
				if ( ! $r ) {
					return new WP_Error( 'spag_delete_failed', 'The sponsor could not be deleted.' );
				}
				if ( $logo && ! empty( $input['delete_logo'] ) && current_user_can( 'delete_post', $logo ) ) {
					$others = get_posts(
						array(
							'post_type'      => 'any',
							'post_status'    => 'any',
							'fields'         => 'ids',
							'posts_per_page' => 1,
							'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off lookup on delete.
							'meta_value'     => $logo, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off lookup on delete.
						)
					);
					if ( ! $others ) {
						$logo_del = (bool) wp_delete_attachment( $logo, true );
					}
				}
				return array(
					'deleted'      => $post->post_title,
					'trashed'      => ! $force,
					'logo_deleted' => $logo_del,
				);
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( false, array( 'destructive' => true ) ),
		)
	);

	wp_register_ability(
		'sponsor-maestro/get-settings',
		array(
			'label'               => __( 'Get settings', 'sponsor-maestro' ),
			'description'         => __( 'Read the plugin settings: default link rel and new tab, wall defaults, description word limit, max logo size.', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
			),
			'execute_callback'    => function () {
				return array( 'settings' => spag_setting() );
			},
			'permission_callback' => $can_edit,
			'meta'                => $meta( true ),
		)
	);

	wp_register_ability(
		'sponsor-maestro/update-settings',
		array(
			'label'               => __( 'Update settings', 'sponsor-maestro' ),
			'description'         => __( 'Change plugin settings. Only keys sent change. link_rel: array of dofollow, sponsored, nofollow, noopener, noreferrer (dofollow drops sponsored and nofollow).', 'sponsor-maestro' ),
			'category'            => 'sponsor-maestro',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'link_rel'        => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => array_keys( spag_rel_options() ),
						),
					),
					'new_tab'         => array( 'type' => 'boolean' ),
					'exclude_expired' => array( 'type' => 'boolean' ),
					'show_desc'       => array( 'type' => 'boolean' ),
					'word_limit'      => array( 'type' => 'integer', 'description' => '0 = no limit.' ),
					'max_logo_kb'     => array( 'type' => 'integer' ),
					'extra_link'      => array( 'type' => 'boolean', 'description' => 'Ask sponsors for one extra link (e.g. a social profile).' ),
					'extra_label'     => array( 'type' => 'string', 'description' => 'Name of the extra link field, e.g. "X profile".' ),
					'reminder_days'   => array( 'type' => 'integer', 'description' => 'Email the admin this many days before a sponsor ends. 0 = off.' ),
					'reminder_to'     => array( 'type' => 'string', 'description' => 'Address for the admin emails (expiry reminders, sponsor changes). Empty = site admin email.' ),
					'notify_changes'  => array( 'type' => 'boolean', 'description' => 'Email the admin when a sponsor sends new details through their form.' ),
					'template'        => array(
						'type' => 'string',
						'enum' => array_keys( spag_templates() ),
					),
					'sort'            => array(
						'type' => 'string',
						'enum' => array( 'tier', 'manual', 'name', 'random', 'newest' ),
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => function ( $input ) {
				update_option( 'spag_settings', spag_sanitize_settings( array_merge( spag_setting(), (array) $input ) ) );
				return array( 'settings' => spag_setting() );
			},
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'meta'                => $meta( false, array( 'idempotent' => true ) ),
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
		if ( isset( $s['extra_url'] ) ) {
			update_post_meta( $id, 'spag_extra_url', spag_clean_url( $s['extra_url'] ) );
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
			// Only existing tiers: creating one needs the manage-tiers ability.
			$tier_term = get_term_by( 'slug', sanitize_title( $s['tier'] ), 'spag_tier' );
			if ( $tier_term ) {
				wp_set_object_terms( $id, (int) $tier_term->term_id, 'spag_tier' );
			} else {
				$errors[] = 'Tier: "' . sanitize_title( $s['tier'] ) . '" does not exist. Create it first with save-tiers.';
			}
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
		if ( isset( $s['link_rel'] ) ) {
			update_post_meta( $id, 'spag_link_rel', $s['link_rel'] );
		}
		if ( isset( $s['link_new_tab'] ) ) {
			update_post_meta( $id, 'spag_link_new_tab', in_array( $s['link_new_tab'], array( 'yes', 'no' ), true ) ? $s['link_new_tab'] : '' );
		}
		if ( ! empty( $s['logo_id'] ) ) {
			// Only an image from the media library that this user may edit.
			if ( wp_attachment_is_image( (int) $s['logo_id'] ) && current_user_can( 'edit_post', (int) $s['logo_id'] ) ) {
				set_post_thumbnail( $id, (int) $s['logo_id'] );
			} else {
				$errors[] = 'Logo: media ' . (int) $s['logo_id'] . ' is not an image you can use.';
			}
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
