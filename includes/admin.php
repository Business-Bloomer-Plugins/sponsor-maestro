<?php
/**
 * Admin: sponsor fields, bookings, tier fields, settings and email HTML.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Sponsor edit screen ---------- */

// A sponsor is a record, not a page: the classic screen keeps all fields on one view.
add_filter(
	'use_block_editor_for_post_type',
	function ( $use, $type ) {
		return 'spag_sponsor' === $type ? false : $use;
	},
	10,
	2
);

add_action(
	'add_meta_boxes_spag_sponsor',
	function () {
		add_meta_box( 'spag_details', __( 'Sponsorship', 'sponsorship-agent' ), 'spag_details_box', 'spag_sponsor', 'normal', 'high' );
	}
);

// Plugin meta is edited in the Sponsorship box, not in Custom Fields.
add_filter(
	'is_protected_meta',
	function ( $protected, $key ) {
		return 0 === strpos( $key, 'spag_' ) ? true : $protected;
	},
	10,
	2
);

// Rename the excerpt box so its role is clear.
add_filter(
	'gettext',
	function ( $text, $original, $domain ) {
		if ( 'default' === $domain && 'Excerpt' === $original && 'spag_sponsor' === get_post_type() ) {
			return __( 'Short description', 'sponsorship-agent' );
		}
		return $text;
	},
	10,
	3
);

add_filter(
	'enter_title_here',
	function ( $text, $post ) {
		return 'spag_sponsor' === $post->post_type ? __( 'Company name', 'sponsorship-agent' ) : $text;
	},
	10,
	2
);

/**
 * Sponsorship meta box: URL, status, bookings.
 *
 * @param WP_Post $post Sponsor.
 */
function spag_details_box( $post ) {
	wp_nonce_field( 'spag_save', 'spag_nonce' );
	$url      = get_post_meta( $post->ID, 'spag_url', true );
	$status   = get_post_meta( $post->ID, 'spag_status', true ) ?: 'auto';
	$bookings = spag_get_bookings( $post->ID );
	$tiers    = spag_get_tiers();
	$current  = spag_current_booking( $post->ID );
	?>
	<p>
		<label for="spag_url"><strong><?php esc_html_e( 'Link URL', 'sponsorship-agent' ); ?></strong></label><br>
		<input type="url" id="spag_url" name="spag_url" value="<?php echo esc_attr( $url ); ?>" class="widefat" placeholder="https://">
	</p>
	<p>
		<strong><?php esc_html_e( 'Show on walls', 'sponsorship-agent' ); ?></strong><br>
		<label><input type="radio" name="spag_status" value="auto" <?php checked( $status, 'auto' ); ?>> <?php esc_html_e( 'While a booking is running (active/expired from dates)', 'sponsorship-agent' ); ?></label><br>
		<label><input type="radio" name="spag_status" value="active" <?php checked( $status, 'active' ); ?>> <?php esc_html_e( 'Always (friends, partners)', 'sponsorship-agent' ); ?></label><br>
		<label><input type="radio" name="spag_status" value="hidden" <?php checked( $status, 'hidden' ); ?>> <?php esc_html_e( 'Never', 'sponsorship-agent' ); ?></label>
	</p>
	<p>
		<strong><?php esc_html_e( 'Now', 'sponsorship-agent' ); ?>:</strong>
		<?php echo esc_html( spag_status_label( $post->ID ) ); ?>
	</p>

	<h4><?php esc_html_e( 'Bookings', 'sponsorship-agent' ); ?></h4>
	<p class="description"><?php esc_html_e( 'Each booking is a tier for a date range. Store integrations add these automatically; the reference (e.g. woo:1234) keeps them from being added twice. Leave End empty for no end date.', 'sponsorship-agent' ); ?></p>
	<style>.spag-bookings{table-layout:fixed}.spag-bookings th:last-child{width:28px}.spag-bookings input,.spag-bookings select{width:100%;max-width:100%}</style>
	<table class="widefat striped spag-bookings">
		<thead><tr>
			<th><?php esc_html_e( 'Tier', 'sponsorship-agent' ); ?></th>
			<th><?php esc_html_e( 'Start', 'sponsorship-agent' ); ?></th>
			<th><?php esc_html_e( 'End', 'sponsorship-agent' ); ?></th>
			<th><?php esc_html_e( 'Reference', 'sponsorship-agent' ); ?></th>
			<th><?php esc_html_e( 'Note', 'sponsorship-agent' ); ?></th>
			<th></th>
		</tr></thead>
		<tbody>
		<?php
		$rows   = $bookings;
		$rows[] = array(); // Template row.
		foreach ( $rows as $i => $b ) :
			$is_tpl = ! $b;
			$name   = $is_tpl ? 'spag_tpl' : 'spag_bookings[' . $i . ']';
			$live   = $current && ! $is_tpl && $b === $current;
			?>
			<tr <?php echo $is_tpl ? 'class="spag-tpl" hidden' : ''; ?> <?php echo $live ? 'style="font-weight:600"' : ''; ?>>
				<td><select data-k="tier" name="<?php echo esc_attr( $name ); ?>[tier]">
					<?php foreach ( $tiers as $t ) : ?>
						<option value="<?php echo esc_attr( $t['slug'] ); ?>" <?php selected( $b['tier'] ?? '', $t['slug'] ); ?>><?php echo esc_html( $t['name'] ); ?></option>
					<?php endforeach; ?>
				</select></td>
				<td><input data-k="start" type="date" name="<?php echo esc_attr( $name ); ?>[start]" value="<?php echo esc_attr( $b['start'] ?? '' ); ?>"></td>
				<td><input data-k="end" type="date" name="<?php echo esc_attr( $name ); ?>[end]" value="<?php echo esc_attr( $b['end'] ?? '' ); ?>"></td>
				<td><input data-k="ref" type="text" name="<?php echo esc_attr( $name ); ?>[ref]" value="<?php echo esc_attr( $b['ref'] ?? '' ); ?>" size="14"></td>
				<td><input data-k="note" type="text" name="<?php echo esc_attr( $name ); ?>[note]" value="<?php echo esc_attr( $b['note'] ?? '' ); ?>"></td>
				<td><button type="button" class="button-link spag-del" aria-label="<?php esc_attr_e( 'Remove booking', 'sponsorship-agent' ); ?>">&times;</button></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p><button type="button" class="button spag-add"><?php esc_html_e( 'Add booking', 'sponsorship-agent' ); ?></button></p>
	<input type="hidden" name="spag_bookings_sent" value="1">
	<script>
	( function () {
		var box = document.getElementById( 'spag_details' );
		var body = box.querySelector( '.spag-bookings tbody' );
		var n = body.rows.length;
		box.querySelector( '.spag-add' ).addEventListener( 'click', function () {
			var row = body.querySelector( '.spag-tpl' ).cloneNode( true );
			row.hidden = false;
			row.classList.remove( 'spag-tpl' );
			row.querySelectorAll( '[data-k]' ).forEach( function ( f ) {
				f.name = 'spag_bookings[' + n + '][' + f.dataset.k + ']';
			} );
			n++;
			body.insertBefore( row, body.querySelector( '.spag-tpl' ) );
		} );
		body.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'spag-del' ) ) {
				e.target.closest( 'tr' ).remove();
			}
		} );
	} )();
	</script>
	<?php
}

add_action(
	'save_post_spag_sponsor',
	function ( $post_id ) {
		if ( ! isset( $_POST['spag_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['spag_nonce'] ), 'spag_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, 'spag_url', esc_url_raw( wp_unslash( $_POST['spag_url'] ?? '' ) ) );
		$status = sanitize_key( $_POST['spag_status'] ?? 'auto' );
		update_post_meta( $post_id, 'spag_status', in_array( $status, array( 'auto', 'active', 'hidden' ), true ) ? $status : 'auto' );

		if ( isset( $_POST['spag_bookings_sent'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in spag_clean_booking().
			$rows = array_values( (array) wp_unslash( $_POST['spag_bookings'] ?? array() ) );
			$rows = array_filter(
				$rows,
				function ( $r ) {
					return ! empty( $r['start'] );
				}
			);
			$r = spag_set_bookings( $post_id, $rows );
			if ( is_wp_error( $r ) ) {
				set_transient( 'spag_error_' . get_current_user_id(), $r->get_error_message(), 60 );
			}
		}
	}
);

add_action(
	'admin_notices',
	function () {
		$err = get_transient( 'spag_error_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'spag_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Bookings not saved:', 'sponsorship-agent' ) . ' ' . esc_html( $err ) . '</p></div>';
		}
	}
);

/* ---------- Sponsors list columns ---------- */

add_filter(
	'manage_spag_sponsor_posts_columns',
	function ( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			if ( 'title' === $k ) {
				$new['spag_logo'] = __( 'Logo', 'sponsorship-agent' );
			}
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['spag_status'] = __( 'Status', 'sponsorship-agent' );
			}
		}
		unset( $new['date'] );
		return $new;
	}
);

add_action(
	'manage_spag_sponsor_posts_custom_column',
	function ( $col, $id ) {
		if ( 'spag_logo' === $col ) {
			echo get_the_post_thumbnail( $id, 'medium', array( 'style' => 'max-width:120px;max-height:40px;width:auto;height:auto' ) );
		} elseif ( 'spag_status' === $col ) {
			$active = spag_is_active( $id );
			printf( '<span style="color:%s">%s</span>', $active ? '#008a20' : '#787c82', esc_html( spag_status_label( $id ) ) );
		}
	},
	10,
	2
);

add_action(
	'admin_head',
	function () {
		echo '<style>.column-spag_logo{width:130px}.taxonomy-spag_tier .term-parent-wrap{display:none}</style>';
	}
);

// Sponsors list: alphabetical by default.
add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( $q->is_main_query() && 'spag_sponsor' === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
			$q->set( 'orderby', 'title' );
			$q->set( 'order', 'ASC' );
		}
	}
);

/* ---------- Tier fields ---------- */

/**
 * Tier field definitions.
 *
 * @return array
 */
function spag_tier_fields() {
	return array(
		'spag_rank'       => array( __( 'Rank', 'sponsorship-agent' ), __( 'Higher rank = more important tier. Used for sorting and for "highest tier" on past sponsor walls.', 'sponsorship-agent' ) ),
		'spag_logo_width' => array( __( 'Logo width (px)', 'sponsorship-agent' ), __( 'Logo size on walls and in email HTML for this tier.', 'sponsorship-agent' ) ),
		'spag_spots'      => array( __( 'Spots per period', 'sponsorship-agent' ), __( 'How many sponsors this tier can have at once. 0 = unlimited. Store integrations can replace this with their own stock.', 'sponsorship-agent' ) ),
	);
}

add_action(
	'spag_tier_add_form_fields',
	function () {
		foreach ( spag_tier_fields() as $key => $f ) {
			printf( '<div class="form-field"><label for="%1$s">%2$s</label><input type="number" min="0" name="%1$s" id="%1$s" value=""><p>%3$s</p></div>', esc_attr( $key ), esc_html( $f[0] ), esc_html( $f[1] ) );
		}
		echo '<div class="form-field"><label for="spag_period">' . esc_html__( 'Period', 'sponsorship-agent' ) . '</label><select name="spag_period" id="spag_period"><option value="month">' . esc_html__( 'Month', 'sponsorship-agent' ) . '</option><option value="year">' . esc_html__( 'Year', 'sponsorship-agent' ) . '</option></select></div>';
		wp_nonce_field( 'spag_tier', 'spag_tier_nonce' );
	}
);

add_action(
	'spag_tier_edit_form_fields',
	function ( $term ) {
		foreach ( spag_tier_fields() as $key => $f ) {
			printf( '<tr class="form-field"><th><label for="%1$s">%2$s</label></th><td><input type="number" min="0" name="%1$s" id="%1$s" value="%3$s"><p class="description">%4$s</p></td></tr>', esc_attr( $key ), esc_html( $f[0] ), esc_attr( get_term_meta( $term->term_id, $key, true ) ), esc_html( $f[1] ) );
		}
		$period = get_term_meta( $term->term_id, 'spag_period', true ) ?: 'month';
		echo '<tr class="form-field"><th><label for="spag_period">' . esc_html__( 'Period', 'sponsorship-agent' ) . '</label></th><td><select name="spag_period" id="spag_period"><option value="month"' . selected( $period, 'month', false ) . '>' . esc_html__( 'Month', 'sponsorship-agent' ) . '</option><option value="year"' . selected( $period, 'year', false ) . '>' . esc_html__( 'Year', 'sponsorship-agent' ) . '</option></select></td></tr>';
		wp_nonce_field( 'spag_tier', 'spag_tier_nonce' );
	}
);

/**
 * Save tier fields.
 *
 * @param int $term_id Term ID.
 */
function spag_save_tier( $term_id ) {
	if ( ! isset( $_POST['spag_tier_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['spag_tier_nonce'] ), 'spag_tier' ) || ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	foreach ( array_keys( spag_tier_fields() ) as $key ) {
		if ( isset( $_POST[ $key ] ) ) {
			update_term_meta( $term_id, $key, absint( $_POST[ $key ] ) );
		}
	}
	update_term_meta( $term_id, 'spag_period', 'year' === ( $_POST['spag_period'] ?? '' ) ? 'year' : 'month' );
}
add_action( 'created_spag_tier', 'spag_save_tier' );
add_action( 'edited_spag_tier', 'spag_save_tier' );

add_filter(
	'manage_edit-spag_tier_columns',
	function ( $cols ) {
		unset( $cols['description'] );
		$cols['spag_rank']  = __( 'Rank', 'sponsorship-agent' );
		$cols['spag_width'] = __( 'Logo width', 'sponsorship-agent' );
		$cols['spag_stock'] = __( 'This period', 'sponsorship-agent' );
		return $cols;
	}
);

add_filter(
	'manage_spag_tier_custom_column',
	function ( $out, $col, $term_id ) {
		$t = spag_tier_data( $term_id );
		if ( 'spag_rank' === $col ) {
			return (string) $t['rank'];
		}
		if ( 'spag_width' === $col ) {
			return $t['logo_width'] . 'px';
		}
		if ( 'spag_stock' === $col ) {
			$a = spag_tier_availability( $t['slug'] );
			/* translators: %d: booked count */
			return esc_html( spag_availability_text( $t['slug'] ) . ' (' . sprintf( _n( '%d booked', '%d booked', $a['booked'], 'sponsorship-agent' ), $a['booked'] ) . ')' );
		}
		return $out;
	},
	10,
	3
);

/* ---------- Settings + Email HTML pages ---------- */

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'edit.php?post_type=spag_sponsor', __( 'Email HTML', 'sponsorship-agent' ), __( 'Email HTML', 'sponsorship-agent' ), 'edit_posts', 'spag-email', 'spag_email_page' );
		add_submenu_page( 'edit.php?post_type=spag_sponsor', __( 'Sponsorship Agent settings', 'sponsorship-agent' ), __( 'Settings', 'sponsorship-agent' ), 'manage_options', 'spag-settings', 'spag_settings_page' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'spag_settings',
			'spag_settings',
			array(
				'type'              => 'object',
				'sanitize_callback' => function ( $in ) {
					$in = (array) $in;
					return array(
						'same_tab'        => empty( $in['same_tab'] ) ? 0 : 1,
						'exclude_expired' => empty( $in['exclude_expired'] ) ? 0 : 1,
						'show_desc'       => empty( $in['show_desc'] ) ? 0 : 1,
						'single_pages'    => empty( $in['single_pages'] ) ? 0 : 1,
						'template'        => array_key_exists( $in['template'] ?? '', spag_templates() ) ? $in['template'] : 'grid',
						'sort'            => in_array( $in['sort'] ?? '', array( 'tier', 'manual', 'name', 'random', 'newest' ), true ) ? $in['sort'] : 'tier',
						'slug'            => sanitize_title( $in['slug'] ?? 'sponsors' ) ?: 'sponsors',
					);
				},
			)
		);
	}
);

// Rewrite rules change when sponsor pages are switched on or the slug changes.
add_action(
	'update_option_spag_settings',
	function () {
		update_option( 'spag_flush', 1 );
	}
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
 * Settings page.
 */
function spag_settings_page() {
	$s = spag_setting();
	$check = function ( $key, $label, $help = '' ) use ( $s ) {
		printf(
			'<tr><th>%2$s</th><td><label><input type="checkbox" name="spag_settings[%1$s]" value="1" %3$s> %4$s</label></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			checked( $s[ $key ], 1, false ),
			esc_html( $help )
		);
	};
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Sponsorship Agent settings', 'sponsorship-agent' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'spag_settings' ); ?>
			<h2><?php esc_html_e( 'Wall defaults', 'sponsorship-agent' ); ?></h2>
			<p><?php esc_html_e( 'Every Sponsor Wall block and [spag_wall] shortcode uses these unless it sets its own.', 'sponsorship-agent' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Template', 'sponsorship-agent' ); ?></th><td><select name="spag_settings[template]">
					<?php foreach ( spag_templates() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['template'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<tr><th><?php esc_html_e( 'Sort', 'sponsorship-agent' ); ?></th><td><select name="spag_settings[sort]">
					<?php
					$sorts = array(
						'tier'   => __( 'Tier, then manual order', 'sponsorship-agent' ),
						'manual' => __( 'Manual order (Order field)', 'sponsorship-agent' ),
						'name'   => __( 'Name', 'sponsorship-agent' ),
						'newest' => __( 'Newest sponsor first', 'sponsorship-agent' ),
						'random' => __( 'Random', 'sponsorship-agent' ),
					);
					foreach ( $sorts as $k => $label ) :
						?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['sort'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<?php
				$check( 'exclude_expired', __( 'Expired sponsors', 'sponsorship-agent' ), __( 'Hide expired sponsors by default (walls can still ask for "past" or "all").', 'sponsorship-agent' ) );
				$check( 'show_desc', __( 'Descriptions', 'sponsorship-agent' ), __( 'Show short descriptions in cards, spotlight and email HTML.', 'sponsorship-agent' ) );
				$check( 'same_tab', __( 'Links', 'sponsorship-agent' ), __( 'Open sponsor links in the same tab (default: new tab).', 'sponsorship-agent' ) );
				?>
			</table>
			<h2><?php esc_html_e( 'Sponsor pages', 'sponsorship-agent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php $check( 'single_pages', __( 'Public pages', 'sponsorship-agent' ), __( 'Give each sponsor a public page with the long description, linked from cards.', 'sponsorship-agent' ) ); ?>
				<tr><th><?php esc_html_e( 'URL base', 'sponsorship-agent' ); ?></th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" name="spag_settings[slug]" value="<?php echo esc_attr( $s['slug'] ); ?>" class="regular-text" style="width:12em"><code>/company-name/</code></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<h2><?php esc_html_e( 'How to show sponsors', 'sponsorship-agent' ); ?></h2>
		<p><?php esc_html_e( 'Block: add "Sponsor Wall" in the editor. Shortcode:', 'sponsorship-agent' ); ?> <code>[spag_wall template="cards" tier="gold" status="current"]</code></p>
		<p><?php esc_html_e( 'Stock line:', 'sponsorship-agent' ); ?> <code>[spag_availability tier="gold"]</code> <?php esc_html_e( 'or bind a Paragraph block to the "spag/availability" source.', 'sponsorship-agent' ); ?></p>
	</div>
	<?php
}

/**
 * Email HTML page: one copy/paste block per tier.
 */
function spag_email_page() {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Email HTML', 'sponsorship-agent' ); ?></h1>
		<p><?php esc_html_e( 'Current sponsors per tier as newsletter-safe HTML (tables, inline styles, full image URLs). Copy and paste into your email tool.', 'sponsorship-agent' ); ?></p>
		<?php
		foreach ( spag_get_tiers() as $t ) :
			$html = spag_render_wall(
				array(
					'template' => 'email',
					'tier'     => $t['slug'],
					'status'   => 'current',
				)
			);
			?>
			<h2><?php echo esc_html( $t['name'] ); ?></h2>
			<?php if ( ! $html ) : ?>
				<p><em><?php esc_html_e( 'No current sponsors in this tier.', 'sponsorship-agent' ); ?></em></p>
				<?php
				continue;
			endif;
			?>
			<div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap">
				<div style="flex:1 1 420px;background:#fff;border:1px solid #dcdcde;padding:10px"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
				<div style="flex:1 1 420px">
					<textarea class="large-text code" rows="10" readonly><?php echo esc_textarea( $html ); ?></textarea>
					<p><button type="button" class="button button-primary spag-copy"><?php esc_html_e( 'Copy HTML', 'sponsorship-agent' ); ?></button></p>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<script>
	document.querySelectorAll( '.spag-copy' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var t = b.closest( 'div' ).querySelector( 'textarea' );
			navigator.clipboard.writeText( t.value ).then( function () {
				var label = b.textContent;
				b.textContent = <?php echo wp_json_encode( __( 'Copied', 'sponsorship-agent' ) ); ?>;
				setTimeout( function () { b.textContent = label; }, 1500 );
			} );
		} );
	} );
	</script>
	<?php
}
