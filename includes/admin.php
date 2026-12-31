<?php
/**
 * Admin: sponsor fields, dates, tier fields, settings and email HTML.
 *
 * @package SponsorMaestro
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Sponsor edit screen ---------- */

// A sponsor is a record, not a page: the classic screen keeps every box in view.
// For a full page with blocks, link the sponsor to a normal page (see "Link to").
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
		// Sidebar order: Publish, Logo, Tier, Order. "default" sits right after core boxes such as Publish.
		foreach ( array( 'postimagediv', 'spag_tierdiv', 'pageparentdiv' ) as $box ) {
			remove_meta_box( $box, 'spag_sponsor', 'side' );
		}
		add_meta_box( 'postimagediv', __( 'Logo', 'sponsor-maestro' ), 'post_thumbnail_meta_box', 'spag_sponsor', 'side', 'default' );
		add_meta_box( 'spag_tierdiv', __( 'Tier', 'sponsor-maestro' ), 'spag_tier_meta_box', 'spag_sponsor', 'side', 'default' );
		add_meta_box( 'pageparentdiv', __( 'Order', 'sponsor-maestro' ), 'page_attributes_meta_box', 'spag_sponsor', 'side', 'default' );
		global $post;
		if ( $post && spag_get_pending( $post->ID ) ) {
			add_meta_box( 'spag_review', __( 'Changes to review', 'sponsor-maestro' ), 'spag_review_box', 'spag_sponsor', 'normal', 'high' );
		}
		add_meta_box( 'spag_details', __( 'Sponsorship', 'sponsor-maestro' ), 'spag_details_box', 'spag_sponsor', 'normal', 'high' );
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

add_filter(
	'enter_title_here',
	function ( $text, $post ) {
		return 'spag_sponsor' === $post->post_type ? __( 'Company name', 'sponsor-maestro' ) : $text;
	},
	10,
	2
);

// Label the editor.
add_action(
	'edit_form_after_title',
	function ( $post ) {
		if ( 'spag_sponsor' === $post->post_type ) {
			$limit = spag_word_limit();
			/* translators: %d: word limit */
			echo '<h2 style="padding:16px 0 4px;font-size:14px">' . esc_html__( 'Description', 'sponsor-maestro' ) . ( $limit ? ' <span style="font-weight:400;color:#646970">(' . esc_html( sprintf( __( 'limit %d words', 'sponsor-maestro' ), $limit ) ) . ')</span>' : '' ) . '</h2>';
		}
	}
);

/**
 * Tier box: one tier per sponsor, as radio buttons.
 *
 * @param WP_Post $post Sponsor.
 */
function spag_tier_meta_box( $post ) {
	$current = wp_get_object_terms( $post->ID, 'spag_tier', array( 'fields' => 'ids' ) );
	$current = $current && ! is_wp_error( $current ) ? (int) $current[0] : 0;
	echo '<input type="hidden" name="tax_input[spag_tier][]" value="0">';
	foreach ( spag_get_tiers() as $t ) {
		printf(
			'<label style="display:block;margin:4px 0"><input type="radio" name="tax_input[spag_tier][]" value="%1$d" %2$s> %3$s</label>',
			(int) $t['id'],
			checked( $current, $t['id'], false ),
			esc_html( $t['name'] )
		);
	}
	printf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( 'edit-tags.php?taxonomy=spag_tier&post_type=spag_sponsor' ) ), esc_html__( 'Manage tiers', 'sponsor-maestro' ) );
}

/**
 * Logo advice per tier, keyed by term ID, plus the default.
 *
 * @return array
 */
function spag_logo_hints() {
	$hints = array( 0 => spag_logo_hint() );
	foreach ( spag_get_tiers() as $t ) {
		$hints[ $t['id'] ] = spag_logo_hint( $t );
	}
	return $hints;
}

// Logo box: size advice for the chosen tier, and import from a URL.
add_filter(
	'admin_post_thumbnail_html',
	function ( $html, $post_id ) {
		if ( 'spag_sponsor' !== get_post_type( $post_id ) ) {
			return $html;
		}
		$tier  = wp_get_object_terms( $post_id, 'spag_tier', array( 'fields' => 'ids' ) );
		$tier  = $tier && ! is_wp_error( $tier ) ? (int) $tier[0] : 0;
		$hints = spag_logo_hints();
		ob_start();
		?>
		<p class="description spag-logo-hint" data-hints="<?php echo esc_attr( wp_json_encode( $hints ) ); ?>"><?php echo esc_html( $hints[ $tier ] ?? $hints[0] ); ?></p>
		<p style="display:flex;gap:6px">
			<input type="url" class="spag-logo-url" placeholder="<?php esc_attr_e( 'or paste an image URL', 'sponsor-maestro' ); ?>" style="flex:1;min-width:0">
			<button type="button" class="button spag-logo-import" data-post="<?php echo (int) $post_id; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'spag_import_logo' ) ); ?>"><?php esc_html_e( 'Import', 'sponsor-maestro' ); ?></button>
		</p>
		<?php
		return $html . ob_get_clean();
	},
	10,
	2
);

add_action(
	'wp_ajax_spag_import_logo',
	function () {
		check_ajax_referer( 'spag_import_logo' );
		$post_id = absint( $_POST['post'] ?? 0 );
		if ( 'spag_sponsor' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'sponsor-maestro' ) );
		}
		if ( ! empty( $_FILES['file'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked as a PNG in spag_upload_logo().
			$id = spag_upload_logo( $post_id, $_FILES['file'] );
		} else {
			$id = spag_import_logo( $post_id, esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ) );
		}
		if ( is_wp_error( $id ) ) {
			$data = $id->get_error_data();
			if ( 'spag_svg' === $id->get_error_code() && ! empty( $data['svg'] ) ) {
				wp_send_json_success( array( 'svg' => $data['svg'] ) );
			}
			wp_send_json_error( $id->get_error_message() );
		}
		wp_send_json_success( array( 'html' => _wp_post_thumbnail_html( $id, $post_id ) ) );
	}
);

/**
 * Sponsorship meta box: link, visibility and dates.
 *
 * @param WP_Post $post Sponsor.
 */
function spag_details_box( $post ) {
	wp_nonce_field( 'spag_save', 'spag_nonce' );
	$url     = get_post_meta( $post->ID, 'spag_url', true );
	$link_to = get_post_meta( $post->ID, 'spag_link_to', true ) ?: 'url';
	$page_id = (int) get_post_meta( $post->ID, 'spag_page_id', true );
	$status  = spag_get_status( $post->ID );
	$dates   = spag_get_dates( $post->ID );
	$ref     = get_post_meta( $post->ID, 'spag_ref', true );
	?>
	<p>
		<label for="spag_url"><strong><?php esc_html_e( 'Website address', 'sponsor-maestro' ); ?></strong></label><br>
		<input type="url" id="spag_url" name="spag_url" value="<?php echo esc_attr( $url ); ?>" class="widefat" placeholder="https://" pattern="https://.+" title="<?php esc_attr_e( 'Starts with https://', 'sponsor-maestro' ); ?>">
	</p>
	<?php if ( spag_extra_link_label() ) : ?>
	<p>
		<label for="spag_extra_url"><strong><?php echo esc_html( spag_extra_link_label() ); ?></strong></label><br>
		<input type="url" id="spag_extra_url" name="spag_extra_url" value="<?php echo esc_attr( get_post_meta( $post->ID, 'spag_extra_url', true ) ); ?>" class="widefat" placeholder="https://" pattern="https://.+" title="<?php esc_attr_e( 'Starts with https://', 'sponsor-maestro' ); ?>">
	</p>
	<?php endif; ?>
	<p><strong><?php esc_html_e( 'Walls link to', 'sponsor-maestro' ); ?></strong></p>
	<p>
		<label><input type="radio" name="spag_link_to" value="url" <?php checked( $link_to, 'url' ); ?>> <?php esc_html_e( 'The website address', 'sponsor-maestro' ); ?></label>
		&nbsp;&nbsp;
		<label><input type="radio" name="spag_link_to" value="page" <?php checked( $link_to, 'page' ); ?>> <?php esc_html_e( 'A sponsor page on this site, which links to the website', 'sponsor-maestro' ); ?></label>
	</p>
	<?php
	$own_rel = (string) get_post_meta( $post->ID, 'spag_link_rel', true );
	$own_tab = (string) get_post_meta( $post->ID, 'spag_link_new_tab', true );
	$custom  = '' !== $own_rel || '' !== $own_tab;
	$default = spag_link_settings();
	$eff     = spag_link_settings( $post->ID );
	?>
	<p><strong><?php esc_html_e( 'Link attributes', 'sponsor-maestro' ); ?></strong></p>
	<p>
		<label><input type="radio" name="spag_link_mode" value="default" <?php checked( ! $custom ); ?>> <?php
		/* translators: %s: default rel and tab, e.g. "sponsored nofollow, new tab" */
		echo esc_html( sprintf( __( 'Default (%s)', 'sponsor-maestro' ), spag_link_summary( $default ) ) );
		?></label>
		&nbsp;&nbsp;
		<label><input type="radio" name="spag_link_mode" value="custom" <?php checked( $custom ); ?>> <?php esc_html_e( 'Custom for this sponsor', 'sponsor-maestro' ); ?></label>
	</p>
	<div class="spag-when" data-field="spag_link_mode" data-value="custom">
		<?php spag_link_fields( 'spag_link_rel[]', 'spag_link_new_tab', explode( ' ', $eff['rel'] ), $eff['new_tab'] ); ?>
	</div>
	<div class="spag-when" data-field="spag_link_to" data-value="page">
		<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
			<select name="spag_page_id">
				<option value="0"><?php esc_html_e( 'Choose a sponsor page', 'sponsor-maestro' ); ?></option>
				<?php
				$pages = get_posts(
					array(
						'post_type'      => 'spag_page',
						'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				);
				foreach ( $pages as $pg ) {
					printf( '<option value="%d" %s>%s</option>', (int) $pg->ID, selected( $page_id, $pg->ID, false ), esc_html( $pg->post_title . ( 'publish' === $pg->post_status ? '' : ' (' . $pg->post_status . ')' ) ) );
				}
				?>
			</select>
			<?php if ( $page_id && get_post( $page_id ) ) : ?>
				<a class="button" href="<?php echo esc_url( get_edit_post_link( $page_id ) ); ?>" target="_blank"><?php esc_html_e( 'Edit page', 'sponsor-maestro' ); ?></a>
				<?php if ( 'publish' !== get_post_status( $page_id ) ) : ?>
					<span class="description"><?php esc_html_e( 'Draft: walls link to it once it is published.', 'sponsor-maestro' ); ?></span>
				<?php endif; ?>
			<?php else : ?>
				<button type="submit" name="spag_create_page" value="1" class="button"><?php esc_html_e( 'Create sponsor page', 'sponsor-maestro' ); ?></button>
			<?php endif; ?>
		</p>
		<p class="description">
			<?php
			/* translators: %s: example URL */
			echo esc_html( sprintf( __( 'A public page built with the block editor, at %s. "Create sponsor page" starts a draft with the logo and description.', 'sponsor-maestro' ), wp_make_link_relative( home_url( '/' . spag_page_base() . '/company-name/' ) ) ) );
			?>
		</p>
	</div>

	<p style="margin-top:16px"><strong><?php esc_html_e( 'Show on walls', 'sponsor-maestro' ); ?></strong></p>
	<p>
		<label><input type="radio" name="spag_status" value="active" <?php checked( $status, 'active' ); ?>> <?php esc_html_e( 'Always show', 'sponsor-maestro' ); ?></label><br>
		<label><input type="radio" name="spag_status" value="auto" <?php checked( $status, 'auto' ); ?>> <?php esc_html_e( 'Between the start and end dates', 'sponsor-maestro' ); ?></label><br>
		<label><input type="radio" name="spag_status" value="hidden" <?php checked( $status, 'hidden' ); ?>> <?php esc_html_e( 'Hide', 'sponsor-maestro' ); ?></label>
	</p>
	<div class="spag-when" data-field="spag_status" data-value="auto">
		<p style="display:flex;gap:16px;flex-wrap:wrap">
			<?php
			// New start dates: today or later. A start already in the past (a running sponsorship) stays allowed.
			$min_start = $dates['start'] && $dates['start'] < spag_today() ? $dates['start'] : spag_today();
			?>
			<label><?php esc_html_e( 'Start date', 'sponsor-maestro' ); ?><br>
				<input type="date" name="spag_start" min="<?php echo esc_attr( $min_start ); ?>" value="<?php echo esc_attr( $dates['start'] ); ?>"></label>
			<label><?php esc_html_e( 'End date', 'sponsor-maestro' ); ?><br>
				<input type="date" name="spag_end" min="<?php echo esc_attr( $dates['start'] ? $dates['start'] : $min_start ); ?>" value="<?php echo esc_attr( $dates['end'] ); ?>"></label>
		</p>
		<p class="description"><?php esc_html_e( 'Shown from 00:00 on the start date to 23:59 on the end date (site timezone). The start date is today or later; the end date is the start date or later. Leave Start empty if it is already running, End empty for no end date.', 'sponsor-maestro' ); ?></p>
		<?php if ( $ref ) : ?>
			<p class="description">
				<?php
				/* translators: %s: external reference, e.g. woo:1234 */
				echo esc_html( sprintf( __( 'Latest order: %s', 'sponsor-maestro' ), $ref ) );
				?>
			</p>
		<?php endif; ?>
	</div>

	<p style="margin-top:16px"><strong><?php esc_html_e( 'Sponsor form', 'sponsor-maestro' ); ?></strong></p>
	<p style="display:flex;gap:8px;flex-wrap:wrap">
		<input type="text" readonly class="spag-form-url" value="<?php echo esc_attr( spag_form_url( $post->ID ) ); ?>" style="flex:1;min-width:280px" onfocus="this.select()">
		<button type="button" class="button spag-copy-url"><?php esc_html_e( 'Copy', 'sponsor-maestro' ); ?></button>
		<a class="button" href="<?php echo esc_url( spag_form_url( $post->ID ) ); ?>" target="_blank"><?php esc_html_e( 'Open', 'sponsor-maestro' ); ?></a>
		<button type="submit" name="spag_new_key" value="1" class="button" onclick="return confirm( <?php echo esc_attr( wp_json_encode( __( 'The current link will stop working. Continue?', 'sponsor-maestro' ) ) ); ?> )"><?php esc_html_e( 'New link', 'sponsor-maestro' ); ?></button>
	</p>
	<p class="description"><?php esc_html_e( 'Send this private link to the sponsor so they can enter or update their company name, description, logo and website. Their changes wait here for your review.', 'sponsor-maestro' ); ?></p>
	<?php
}

/**
 * Review box: what is live next to what the sponsor sent, which you can edit before approving.
 *
 * @param WP_Post $post Sponsor.
 */
function spag_review_box( $post ) {
	$p    = spag_get_pending( $post->ID );
	$text = function ( $key, $label ) use ( $p ) {
		return sprintf( '<input type="text" name="spag_review[%s]" value="%s" aria-label="%s" style="width:100%%">', esc_attr( $key ), esc_attr( $p[ $key ] ?? '' ), esc_attr( $label ) );
	};
	$live = array(
		'name'        => $post->post_title,
		'url'         => (string) get_post_meta( $post->ID, 'spag_url', true ),
		'description' => wp_kses( wpautop( $post->post_content ), spag_desc_tags() ),
		'extra_url'   => (string) get_post_meta( $post->ID, 'spag_extra_url', true ),
	);
	$rows = array(
		'name'        => __( 'Company name', 'sponsor-maestro' ),
		'url'         => __( 'Website address', 'sponsor-maestro' ),
		'description' => __( 'Description', 'sponsor-maestro' ),
		'logo'        => __( 'Logo', 'sponsor-maestro' ),
	);
	if ( spag_extra_link_label() ) {
		$rows['extra_url'] = spag_extra_link_label();
	}
	?>
	<p>
		<?php
		/* translators: %s: date and time */
		echo esc_html( sprintf( __( 'Sent by the sponsor on %s through their sponsor form.', 'sponsor-maestro' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $p['submitted'] ) ) );
		echo ' ' . esc_html__( 'You can edit the proposed text before you approve it.', 'sponsor-maestro' );
		?>
	</p>
	<input type="hidden" name="spag_review_sent" value="<?php echo (int) $p['submitted']; ?>">
	<table class="widefat striped" style="table-layout:fixed">
		<thead><tr><th style="width:120px"></th><th style="width:35%"><?php esc_html_e( 'Now', 'sponsor-maestro' ); ?></th><th><?php esc_html_e( 'Proposed', 'sponsor-maestro' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $rows as $key => $label ) : ?>
			<?php
			if ( 'logo' === $key ) {
				$same = empty( $p['logo_id'] ) || (int) $p['logo_id'] === (int) get_post_thumbnail_id( $post );
			} elseif ( 'description' === $key ) {
				$same = wp_kses( wpautop( $p['description'] ), spag_desc_tags() ) === $live['description'];
			} else {
				$same = esc_html( $p[ $key ] ?? '' ) === esc_html( $live[ $key ] ); // Saved names can hold &amp; for &.
			}
			?>
			<tr>
				<th><?php echo esc_html( $label ); ?></th>
				<td style="overflow-wrap:anywhere">
					<?php
					if ( 'logo' === $key ) {
						echo get_the_post_thumbnail( $post, 'medium', array( 'style' => 'max-width:200px;height:auto' ) );
					} else {
						echo 'description' === $key ? wp_kses( $live[ $key ], spag_desc_tags() ) : esc_html( $live[ $key ] );
					}
					?>
				</td>
				<td style="<?php echo $same ? 'color:#787c82' : 'background:#fcf9e8'; ?>">
					<?php
					if ( $same ) {
						esc_html_e( 'No change', 'sponsor-maestro' );
					} elseif ( 'logo' === $key ) {
						echo wp_get_attachment_image( $p['logo_id'], 'medium', false, array( 'style' => 'max-width:200px;height:auto' ) );
					} elseif ( 'description' === $key ) {
						wp_editor(
							$p['description'],
							'spag_review_description',
							array(
								'textarea_name' => 'spag_review[description]',
								'textarea_rows' => 8,
								'media_buttons' => false,
								'teeny'         => true,
								'quicktags'     => false,
								'tinymce'       => array(
									'toolbar1'       => 'bold,italic,link,unlink',
									'toolbar2'       => '',
									'valid_elements' => 'p,br,strong/b,em/i,a[href]',
								),
							)
						);
					} else {
						echo $text( $key, $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p>
		<button type="submit" name="spag_review_do" value="approve" class="button button-primary"><?php esc_html_e( 'Approve changes', 'sponsor-maestro' ); ?></button>
		<button type="submit" name="spag_review_do" value="discard" class="button" onclick="return confirm( <?php echo esc_attr( wp_json_encode( __( 'Discard the sponsor\'s changes?', 'sponsor-maestro' ) ) ); ?> )"><?php esc_html_e( 'Discard', 'sponsor-maestro' ); ?></button>
		<span class="description"><?php esc_html_e( 'Your other edits on this screen are saved too.', 'sponsor-maestro' ); ?></span>
	</p>
	<?php
}

// After the sponsor's own fields are saved (priority 10): keep edits to the proposed text, then approve or discard.
add_action(
	'save_post_spag_sponsor',
	function ( $post_id ) {
		if ( ! isset( $_POST['spag_review_sent'], $_POST['spag_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['spag_nonce'] ), 'spag_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$p    = spag_get_pending( $post_id );
		$sent = absint( $_POST['spag_review_sent'] );
		$do   = sanitize_key( wp_unslash( $_POST['spag_review_do'] ?? '' ) );
		$in   = isset( $_POST['spag_review'] ) && is_array( $_POST['spag_review'] ) ? wp_unslash( $_POST['spag_review'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is cleaned below.
		unset( $_POST['spag_review_sent'] ); // Approving saves the sponsor again: run once.
		if ( ! $p ) {
			return;
		}
		$fail = function ( $message ) {
			$key = 'spag_error_' . get_current_user_id();
			set_transient( $key, trim( get_transient( $key ) . ' ' . $message ), 60 );
		};
		if ( (int) $p['submitted'] !== $sent ) {
			$fail( __( 'The sponsor sent newer changes while you had this page open. Please review them again.', 'sponsor-maestro' ) );
			return;
		}
		if ( 'discard' === $do ) {
			spag_discard_pending( $post_id );
			return;
		}

		$bad = false;
		if ( isset( $in['name'] ) ) {
			$name = sanitize_text_field( $in['name'] );
			$bad  = '' === $name;
			$p['name'] = $bad ? $p['name'] : $name;
		}
		foreach ( array( 'url', 'extra_url' ) as $key ) {
			if ( isset( $in[ $key ] ) ) {
				$raw = sanitize_text_field( $in[ $key ] );
				$url = spag_clean_url( $raw );
				if ( '' === $url && ( 'url' === $key || '' !== $raw ) ) {
					$bad = true;
				} else {
					$p[ $key ] = $url;
				}
			}
		}
		if ( isset( $in['description'] ) ) {
			$p['description'] = wp_kses( $in['description'], spag_desc_tags() );
		}
		if ( 'approve' === $do && ! $bad ) {
			// Rows shown as "No change" have no field: keep what is live, including edits saved just now.
			$p['name']        = isset( $in['name'] ) ? $p['name'] : get_post_field( 'post_title', $post_id, 'raw' );
			$p['description'] = isset( $in['description'] ) ? $p['description'] : get_post_field( 'post_content', $post_id, 'raw' );
			$p['url']         = isset( $in['url'] ) ? $p['url'] : (string) get_post_meta( $post_id, 'spag_url', true );
			$p['extra_url']   = isset( $in['extra_url'] ) ? $p['extra_url'] : (string) get_post_meta( $post_id, 'spag_extra_url', true );
		}
		update_post_meta( $post_id, 'spag_pending', wp_slash( $p ) );
		if ( $bad ) {
			$fail( __( 'Proposed changes: please enter a company name and a full address starting with https://. Nothing was approved.', 'sponsor-maestro' ) );
		} elseif ( 'approve' === $do ) {
			spag_approve_pending( $post_id );
		}
	},
	20
);

// A draft the sponsor filled in: say so, publishing is all that is left.
add_action(
	'edit_form_top',
	function ( $post ) {
		$time = 'spag_sponsor' === $post->post_type ? spag_draft_filled_in( $post->ID ) : 0;
		if ( $time ) {
			/* translators: %s: date and time */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'The sponsor filled in these details on %s. Check them, edit what you like and publish.', 'sponsor-maestro' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) ) . '</p></div>';
		}
	}
);

// Edit screen behaviour: show fields for the chosen option, logo import, logo advice per tier.
add_action(
	'admin_footer-post.php',
	'spag_edit_screen_js'
);
add_action(
	'admin_footer-post-new.php',
	'spag_edit_screen_js'
);

/**
 * Inline JS for the sponsor edit screen.
 */
function spag_edit_screen_js() {
	if ( 'spag_sponsor' !== get_post_type() ) {
		return;
	}
	?>
	<?php ob_start(); ?>
	( function () {
		function sync() {
			document.querySelectorAll( '.spag-when' ).forEach( function ( box ) {
				var on = document.querySelector( 'input[name="' + box.dataset.field + '"]:checked' );
				box.hidden = ! on || on.value !== box.dataset.value;
			} );
			var hint = document.querySelector( '.spag-logo-hint' );
			var tier = document.querySelector( '#spag_tierdiv input[type=radio]:checked' );
			if ( hint ) {
				var hints = JSON.parse( hint.dataset.hints );
				hint.textContent = hints[ tier ? tier.value : 0 ] || hints[ 0 ];
			}
		}
		document.addEventListener( 'change', sync );
		sync();

		// Render SVG markup to a PNG, longest side up to 1200 px, transparent background.
		function svgToPng( markup ) {
			return new Promise( function ( resolve, reject ) {
				var doc = new DOMParser().parseFromString( markup, 'image/svg+xml' );
				var svg = doc.documentElement;
				if ( ! svg || 'svg' !== svg.nodeName.toLowerCase() ) {
					return reject( new Error( <?php echo wp_json_encode( __( 'This SVG could not be read.', 'sponsor-maestro' ) ); ?> ) );
				}
				var vb = ( svg.getAttribute( 'viewBox' ) || '' ).split( /[\s,]+/ ).map( parseFloat );
				var size = function ( attr ) {
					var v = svg.getAttribute( attr ) || '';
					return -1 === v.indexOf( '%' ) ? parseFloat( v ) : 0;
				};
				var w = size( 'width' ) || vb[ 2 ] || 300;
				var h = size( 'height' ) || vb[ 3 ] || 150;
				if ( ! svg.getAttribute( 'viewBox' ) ) {
					svg.setAttribute( 'viewBox', '0 0 ' + w + ' ' + h );
				}
				var scale = 1200 / Math.max( w, h );
				var cw = Math.round( w * scale ), ch = Math.round( h * scale );
				svg.setAttribute( 'width', cw );
				svg.setAttribute( 'height', ch );
				var src = URL.createObjectURL( new Blob( [ new XMLSerializer().serializeToString( svg ) ], { type: 'image/svg+xml' } ) );
				var img = new Image();
				img.onload = function () {
					var c = document.createElement( 'canvas' );
					c.width = cw;
					c.height = ch;
					c.getContext( '2d' ).drawImage( img, 0, 0, cw, ch );
					URL.revokeObjectURL( src );
					c.toBlob( function ( blob ) {
						blob ? resolve( blob ) : reject( new Error( 'PNG' ) );
					}, 'image/png' );
				};
				img.onerror = function () {
					reject( new Error( <?php echo wp_json_encode( __( 'This SVG could not be drawn.', 'sponsor-maestro' ) ); ?> ) );
				};
				img.src = src;
			} );
		}

		function spagHttps( el ) {
			var v = el.value.trim();
			if ( v && ! /^[a-z][a-z0-9+.-]*:\/\//i.test( v ) ) { v = 'https://' + v.replace( /^\/+/, '' ); }
			el.value = v.replace( /^http:\/\//i, 'https://' );
		}
		var site = document.getElementById( 'spag_url' );
		if ( site ) { site.addEventListener( 'blur', function () { spagHttps( site ); } ); }
		var extra = document.getElementById( 'spag_extra_url' );
		if ( extra ) { extra.addEventListener( 'blur', function () { spagHttps( extra ); } ); }
		document.addEventListener( 'click', function ( e ) {
			var copy = e.target.closest( '.spag-copy-url' );
			if ( copy ) {
				navigator.clipboard.writeText( document.querySelector( '.spag-form-url' ).value );
				copy.textContent = <?php echo wp_json_encode( __( 'Copied', 'sponsor-maestro' ) ); ?>;
				return;
			}
			var b = e.target.closest( '.spag-logo-import' );
			if ( ! b ) {
				return;
			}
			var box = document.querySelector( '#postimagediv .inside' );
			var url = box.querySelector( '.spag-logo-url' ).value;
			if ( ! url ) {
				return;
			}
			b.disabled = true;
			function post( extra ) {
				var body = new FormData();
				body.append( 'action', 'spag_import_logo' );
				body.append( '_ajax_nonce', b.dataset.nonce );
				body.append( 'post', b.dataset.post );
				Object.keys( extra ).forEach( function ( k ) {
					if ( 'file' === k ) {
						body.append( k, extra[ k ], 'logo.png' );
					} else {
						body.append( k, extra[ k ] );
					}
				} );
				return fetch( ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
					return r.json();
				} );
			}
			function done( r ) {
				if ( r.success && r.data.svg ) {
					// SVG: draw it to a canvas and upload the PNG.
					return svgToPng( r.data.svg ).then( function ( png ) {
						return post( { file: png } );
					} ).then( done );
				}
				if ( r.success ) {
					box.innerHTML = r.data.html;
					sync();
				} else {
					window.alert( r.data );
					b.disabled = false;
				}
			}
			post( { url: url } ).then( done ).catch( function ( err ) {
				window.alert( err.message || err );
				b.disabled = false;
			} );
		} );
	} )();
	<?php wp_print_inline_script_tag( (string) ob_get_clean() ); ?>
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
		update_post_meta( $post_id, 'spag_url', spag_clean_url( sanitize_text_field( wp_unslash( $_POST['spag_url'] ?? '' ) ) ) );
		if ( isset( $_POST['spag_extra_url'] ) ) {
			update_post_meta( $post_id, 'spag_extra_url', spag_clean_url( sanitize_text_field( wp_unslash( $_POST['spag_extra_url'] ) ) ) );
		}
		update_post_meta( $post_id, 'spag_link_to', 'page' === sanitize_key( wp_unslash( $_POST['spag_link_to'] ?? '' ) ) ? 'page' : 'url' );
		update_post_meta( $post_id, 'spag_page_id', absint( $_POST['spag_page_id'] ?? 0 ) );
		if ( 'custom' === sanitize_key( wp_unslash( $_POST['spag_link_mode'] ?? '' ) ) ) {
			$rel = spag_clean_rel( array_map( 'sanitize_key', (array) wp_unslash( $_POST['spag_link_rel'] ?? array() ) ) );
			// Store "dofollow" for an empty rel so the override is not mistaken for "use the default".
			update_post_meta( $post_id, 'spag_link_rel', $rel ? implode( ' ', $rel ) : 'dofollow' );
			update_post_meta( $post_id, 'spag_link_new_tab', empty( $_POST['spag_link_new_tab'] ) ? 'no' : 'yes' );
		} else {
			delete_post_meta( $post_id, 'spag_link_rel' );
			delete_post_meta( $post_id, 'spag_link_new_tab' );
		}
		$status = sanitize_key( $_POST['spag_status'] ?? 'active' );
		update_post_meta( $post_id, 'spag_status', in_array( $status, array( 'auto', 'active', 'hidden' ), true ) ? $status : 'active' );

		$errors = array();
		$start  = spag_clean_date( sanitize_text_field( wp_unslash( $_POST['spag_start'] ?? '' ) ) );
		$end    = spag_clean_date( sanitize_text_field( wp_unslash( $_POST['spag_end'] ?? '' ) ) );
		$old    = spag_get_dates( $post_id );
		if ( $start && $start !== $old['start'] && $start < spag_today() ) {
			$errors[] = __( 'Dates not saved: the start date must be today or later.', 'sponsor-maestro' );
		} else {
			$r = spag_set_dates( $post_id, $start, $end );
			if ( is_wp_error( $r ) ) {
				$errors[] = __( 'Dates not saved:', 'sponsor-maestro' ) . ' ' . $r->get_error_message();
			}
		}
		$limit = spag_word_limit();
		$words = spag_word_count( get_post_field( 'post_content', $post_id ) );
		if ( $limit && $words > $limit ) {
			/* translators: 1: words, 2: limit */
			$errors[] = sprintf( __( 'Note: the description has %1$d words, over the %2$d-word limit sponsors get on their form.', 'sponsor-maestro' ), $words, $limit );
		}
		if ( $errors ) {
			set_transient( 'spag_error_' . get_current_user_id(), implode( ' ', $errors ), 60 );
		}

		if ( ! empty( $_POST['spag_new_key'] ) ) {
			spag_form_key( $post_id, true );
		}
		if ( ! empty( $_POST['spag_create_page'] ) && current_user_can( 'edit_posts' ) ) {
			$page = spag_create_sponsor_page( $post_id );
			if ( ! is_wp_error( $page ) ) {
				update_post_meta( $post_id, 'spag_link_to', 'page' );
				update_post_meta( $post_id, 'spag_page_id', $page );
			}
		}
	}
);

/**
 * Create a draft sponsor page: logo, description and website button as blocks.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return int|WP_Error Page ID.
 */
function spag_create_sponsor_page( $sponsor_id ) {
	$sponsor = get_post( $sponsor_id );
	$blocks  = '';
	$logo    = (int) get_post_thumbnail_id( $sponsor );
	if ( $logo ) {
		$src     = wp_get_attachment_image_url( $logo, 'large' );
		$blocks .= '<!-- wp:image {"id":' . $logo . ',"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="' . esc_url( $src ) . '" alt="' . esc_attr( $sponsor->post_title ) . '" class="wp-image-' . $logo . '"/></figure><!-- /wp:image -->' . "\n\n";
	}
	foreach ( preg_split( '/\n\s*\n/', trim( $sponsor->post_content ) ) as $para ) {
		if ( '' !== trim( $para ) ) {
			$blocks .= '<!-- wp:paragraph --><p>' . wp_kses_post( trim( $para ) ) . '</p><!-- /wp:paragraph -->' . "\n\n";
		}
	}
	$url = get_post_meta( $sponsor_id, 'spag_url', true );
	if ( $url ) {
		$blocks .= '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $url ) . '"' . spag_link_attrs_tail( $sponsor_id ) . '>' . esc_html__( 'Visit website', 'sponsor-maestro' ) . '</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
	}
	return wp_insert_post(
		array(
			'post_type'    => 'spag_page',
			'post_status'  => 'draft',
			'post_title'   => $sponsor->post_title,
			'post_content' => $blocks,
		),
		true
	);
}

add_action(
	'admin_notices',
	function () {
		$err = get_transient( 'spag_error_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'spag_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( $err ) . '</p></div>';
		}
	}
);

/* ---------- Sponsors list columns ---------- */

add_filter(
	'manage_spag_sponsor_posts_columns',
	function ( $cols ) {
		// Title first, Status after it, Logo last. Date stays.
		$new = array( 'cb' => $cols['cb'] ?? '', 'title' => $cols['title'] ?? __( 'Title', 'sponsor-maestro' ) );
		$new['spag_status'] = __( 'Status', 'sponsor-maestro' );
		foreach ( $cols as $k => $v ) {
			if ( ! isset( $new[ $k ] ) ) {
				$new[ $k ] = $v;
			}
		}
		$new['spag_logo'] = __( 'Logo', 'sponsor-maestro' );
		if ( isset( $new['taxonomy-spag_tier'] ) ) {
			$new['taxonomy-spag_tier'] = __( 'Tier', 'sponsor-maestro' );
		}
		return $new;
	}
);

add_action(
	'manage_spag_sponsor_posts_custom_column',
	function ( $col, $id ) {
		if ( 'spag_logo' === $col ) {
			$logo = get_the_post_thumbnail( $id, 'medium' );
			$data = spag_sponsor_data( get_post( $id ) );
			// Same link as on walls: website or sponsor page, new tab per settings.
			echo $logo && $data['url'] ? '<a' . spag_link_attrs( $data['url'], $data['internal'], $id ) . '>' . $logo . '</a>' : $logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image HTML and escaped attributes.
		} elseif ( 'spag_status' === $col ) {
			$on = spag_is_active( $id );
			printf(
				'<span class="spag-status spag-status--%1$s">%2$s</span><br><span class="spag-why">%3$s</span>',
				$on ? 'active' : 'hidden',
				$on ? esc_html__( 'Active', 'sponsor-maestro' ) : esc_html__( 'Hidden', 'sponsor-maestro' ),
				esc_html( spag_status_reason( $id ) )
			);
			if ( spag_get_pending( $id ) ) {
				echo '<br><span class="spag-status spag-status--review">' . esc_html__( 'Changes to review', 'sponsor-maestro' ) . '</span>';
			} elseif ( spag_draft_filled_in( $id ) ) {
				echo '<br><span class="spag-status spag-status--review">' . esc_html__( 'Ready to publish', 'sponsor-maestro' ) . '</span>';
			}
		}
	},
	10,
	2
);

add_action(
	'admin_enqueue_scripts',
	function () {
		wp_register_style( 'spag-admin', false, array(), SPAG_VERSION );
		wp_enqueue_style( 'spag-admin' );
		wp_add_inline_style( 'spag-admin', '.spag-status{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;line-height:1.6;font-weight:600}.spag-status--active{background:#edfaef;color:#007017}.spag-status--hidden{background:#f0f0f1;color:#646970}.spag-why{font-size:12px;color:#646970}.spag-status--review{background:#fcf9e8;color:#8a6d00;margin-top:4px}.column-spag_logo{width:150px}.column-spag_logo img{display:block;max-height:40px!important;max-width:120px!important;width:auto!important;height:auto!important}.taxonomy-spag_tier .term-parent-wrap{display:none}' );
	}
);

/**
 * Status filter options for the Sponsors list.
 *
 * @return array key => label
 */
function spag_status_filters() {
	return array(
		'active' => __( 'Active', 'sponsor-maestro' ),
		'hidden' => __( 'Hidden', 'sponsor-maestro' ),
		'review' => __( 'Changes to review', 'sponsor-maestro' ),
	);
}

add_filter(
	'manage_edit-spag_sponsor_sortable_columns',
	function ( $cols ) {
		$cols['spag_status']        = 'spag_status';
		$cols['taxonomy-spag_tier'] = 'spag_tier';
		$cols['spag_logo']          = 'spag_logo';
		return $cols;
	}
);

// Filters above the Sponsors list: status, tier, logo.
add_action(
	'restrict_manage_posts',
	function ( $type ) {
		if ( 'spag_sponsor' !== $type ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
		$status = sanitize_key( $_GET['spag_status'] ?? '' );
		$tier   = sanitize_title( wp_unslash( $_GET['spag_tier'] ?? '' ) );
		$logo   = sanitize_key( $_GET['spag_logo'] ?? '' );
		// phpcs:enable
		echo '<select name="spag_status"><option value="">' . esc_html__( 'All statuses', 'sponsor-maestro' ) . '</option>';
		foreach ( spag_status_filters() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><select name="spag_tier"><option value="">' . esc_html__( 'All tiers', 'sponsor-maestro' ) . '</option>';
		foreach ( spag_get_tiers() as $t ) {
			echo '<option value="' . esc_attr( $t['slug'] ) . '"' . selected( $tier, $t['slug'], false ) . '>' . esc_html( $t['name'] ) . '</option>';
		}
		echo '</select><select name="spag_logo"><option value="">' . esc_html__( 'Logo or not', 'sponsor-maestro' ) . '</option>';
		echo '<option value="yes"' . selected( $logo, 'yes', false ) . '>' . esc_html__( 'With logo', 'sponsor-maestro' ) . '</option>';
		echo '<option value="no"' . selected( $logo, 'no', false ) . '>' . esc_html__( 'Without logo', 'sponsor-maestro' ) . '</option></select>';
	}
);

// Apply the list filters and sorting. Status depends on today's date, so status
// filtering and sorting by status, tier or logo happen in PHP and feed post__in.
add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || 'spag_sponsor' !== $q->get( 'post_type' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
		$status = sanitize_key( $_GET['spag_status'] ?? '' );
		$tier   = sanitize_title( wp_unslash( $_GET['spag_tier'] ?? '' ) );
		$logo   = sanitize_key( $_GET['spag_logo'] ?? '' );
		// phpcs:enable
		$orderby = $q->get( 'orderby' );

		if ( $tier ) {
			$q->set(
				'tax_query',
				array(
					array(
						'taxonomy' => 'spag_tier',
						'field'    => 'slug',
						'terms'    => $tier,
					),
				)
			);
		}
		if ( 'yes' === $logo || 'no' === $logo ) {
			$q->set(
				'meta_query',
				array(
					array(
						'key'     => '_thumbnail_id',
						'compare' => 'yes' === $logo ? 'EXISTS' : 'NOT EXISTS',
					),
				)
			);
		}

		// Default: active, scheduled (soonest start first), ended (latest end first), no dates, set to hide.
		$orderby = $orderby ? $orderby : 'spag_default';
		$sorts   = array( 'spag_default', 'spag_status', 'spag_tier', 'spag_logo' );
		if ( ! $status && ! in_array( $orderby, $sorts, true ) ) {
			return;
		}

		$ids = get_posts(
			array(
				'post_type'      => 'spag_sponsor',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		if ( $status ) {
			$ids = array_values(
				array_filter(
					$ids,
					function ( $id ) use ( $status ) {
						if ( 'review' === $status ) {
							return spag_get_pending( $id ) || spag_draft_filled_in( $id );
						}
						return ( 'active' === $status ) === spag_is_active( $id );
					}
				)
			);
		}
		if ( in_array( $orderby, $sorts, true ) ) {
			// Active first (dated, then always shown), then hidden: starting soon, expired, no dates, set to hide.
			$order = array_flip( array( 'active', 'visible', 'upcoming', 'expired', 'none', 'hidden' ) );
			$key   = function ( $id ) use ( $orderby, $order ) {
				if ( 'spag_default' === $orderby ) {
					$st = spag_status_key( $id );
					$d  = spag_get_dates( $id );
					if ( 'upcoming' === $st ) {
						return sprintf( '1-%020d', strtotime( $d['start'] ) );
					}
					if ( 'expired' === $st ) {
						return sprintf( '2-%020d', 9999999999 - strtotime( $d['end'] ) );
					}
					$group = array(
						'active'  => 0,
						'visible' => 0,
						'none'    => 3,
						'hidden'  => 4,
					);
					// Newest first inside the other groups.
					return sprintf( '%d-%020d', $group[ $st ] ?? 4, PHP_INT_MAX - $id );
				}
				if ( 'spag_status' === $orderby ) {
					$d  = spag_get_dates( $id );
					$st = spag_status_key( $id );
					// Group by status. Inside a group: soonest end (or start) first; expired: most recent first.
					$date = 'upcoming' === $st ? $d['start'] : $d['end'];
					$ts   = $date ? strtotime( $date ) : 0;
					return sprintf( '%d-%010d', $order[ $st ], 'expired' === $st ? 9999999999 - $ts : $ts );
				}
				if ( 'spag_tier' === $orderby ) {
					$t = spag_sponsor_tier( $id );
					$t = $t ? spag_tier_data( get_term_by( 'slug', $t, 'spag_tier' ) ) : array();
					return sprintf( '%05d', 99999 - ( $t['rank'] ?? -1 ) );
				}
				return has_post_thumbnail( $id ) ? '0' : '1';
			};
			$keys = array();
			foreach ( $ids as $i => $id ) {
				$keys[ $id ] = $key( $id ) . sprintf( '-%05d', $i ); // Title order breaks ties.
			}
			asort( $keys, SORT_STRING );
			$ids = array_keys( $keys );
			if ( 'desc' === strtolower( $q->get( 'order' ) ) ) {
				$ids = array_reverse( $ids );
			}
			$q->set( 'orderby', 'post__in' );
		}
		$q->set( 'post__in', $ids ? $ids : array( 0 ) );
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
		'spag_rank'       => array( __( 'Rank', 'sponsor-maestro' ), __( 'Higher rank = more important tier. Used for sorting and for "highest tier" on past sponsor walls.', 'sponsor-maestro' ) ),
		'spag_logo_width' => array( __( 'Logo width (px)', 'sponsor-maestro' ), __( 'Logo size on walls and in email HTML for this tier. 0 = full width.', 'sponsor-maestro' ) ),
		'spag_spots'      => array( __( 'Spots per period', 'sponsor-maestro' ), __( 'How many sponsors this tier can have at once. 0 = unlimited. Store integrations can replace this with their own stock.', 'sponsor-maestro' ) ),
	);
}

add_action(
	'spag_tier_add_form_fields',
	function () {
		foreach ( spag_tier_fields() as $key => $f ) {
			printf( '<div class="form-field"><label for="%1$s">%2$s</label><input type="number" min="0" name="%1$s" id="%1$s" value=""><p>%3$s</p></div>', esc_attr( $key ), esc_html( $f[0] ), esc_html( $f[1] ) );
		}
		echo '<div class="form-field"><label for="spag_logo_shape">' . esc_html__( 'Logo shape', 'sponsor-maestro' ) . '</label>' . spag_shape_select( 'free' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in spag_shape_select().
		echo '<div class="form-field"><label for="spag_period">' . esc_html__( 'Period', 'sponsor-maestro' ) . '</label><select name="spag_period" id="spag_period"><option value="month">' . esc_html__( 'Month', 'sponsor-maestro' ) . '</option><option value="year">' . esc_html__( 'Year', 'sponsor-maestro' ) . '</option></select></div>';
		wp_nonce_field( 'spag_tier', 'spag_tier_nonce' );
	}
);

add_action(
	'spag_tier_edit_form_fields',
	function ( $term ) {
		foreach ( spag_tier_fields() as $key => $f ) {
			printf( '<tr class="form-field"><th><label for="%1$s">%2$s</label></th><td><input type="number" min="0" name="%1$s" id="%1$s" value="%3$s"><p class="description">%4$s</p></td></tr>', esc_attr( $key ), esc_html( $f[0] ), esc_attr( get_term_meta( $term->term_id, $key, true ) ), esc_html( $f[1] ) );
		}
		echo '<tr class="form-field"><th><label for="spag_logo_shape">' . esc_html__( 'Logo shape', 'sponsor-maestro' ) . '</label></th><td>' . spag_shape_select( get_term_meta( $term->term_id, 'spag_logo_shape', true ) ?: 'free' ) . '<p class="description">' . esc_html__( 'Boxes fit every logo inside the same shape, so a row of logos lines up. The sponsor edit screen tells people what size to upload.', 'sponsor-maestro' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in spag_shape_select().
		$period = get_term_meta( $term->term_id, 'spag_period', true ) ?: 'month';
		echo '<tr class="form-field"><th><label for="spag_period">' . esc_html__( 'Period', 'sponsor-maestro' ) . '</label></th><td><select name="spag_period" id="spag_period"><option value="month"' . selected( $period, 'month', false ) . '>' . esc_html__( 'Month', 'sponsor-maestro' ) . '</option><option value="year"' . selected( $period, 'year', false ) . '>' . esc_html__( 'Year', 'sponsor-maestro' ) . '</option></select></td></tr>';
		wp_nonce_field( 'spag_tier', 'spag_tier_nonce' );
	}
);

/**
 * Logo shape select.
 *
 * @param string $value Current shape.
 * @return string
 */
function spag_shape_select( $value ) {
	$html = '<select name="spag_logo_shape" id="spag_logo_shape">';
	foreach ( spag_logo_shapes() as $k => $shape ) {
		$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $value, $k, false ) . '>' . esc_html( $shape[0] ) . '</option>';
	}
	return $html . '</select>';
}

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
	update_term_meta( $term_id, 'spag_period', 'year' === sanitize_key( wp_unslash( $_POST['spag_period'] ?? '' ) ) ? 'year' : 'month' );
	$shape = sanitize_key( $_POST['spag_logo_shape'] ?? 'free' );
	update_term_meta( $term_id, 'spag_logo_shape', isset( spag_logo_shapes()[ $shape ] ) ? $shape : 'free' );
}
add_action( 'created_spag_tier', 'spag_save_tier' );
add_action( 'edited_spag_tier', 'spag_save_tier' );

add_filter(
	'manage_edit-spag_tier_columns',
	function ( $cols ) {
		unset( $cols['description'] );
		$cols['spag_rank']  = __( 'Rank', 'sponsor-maestro' );
		$cols['spag_width'] = __( 'Logo', 'sponsor-maestro' );
		$cols['spag_stock'] = __( 'This period', 'sponsor-maestro' );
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
			return esc_html( ( $t['logo_width'] ? $t['logo_width'] . 'px' : __( 'Full width', 'sponsor-maestro' ) ) . ', ' . strtolower( spag_logo_shapes()[ $t['logo_shape'] ][0] ?? '' ) );
		}
		if ( 'spag_stock' === $col ) {
			$a = spag_tier_availability( $t['slug'] );
			/* translators: %d: booked count */
			return esc_html( spag_availability_text( $t['slug'] ) . ' (' . sprintf( _n( '%d booked', '%d booked', $a['booked'], 'sponsor-maestro' ), $a['booked'] ) . ')' );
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
		add_submenu_page( 'edit.php?post_type=spag_sponsor', __( 'Show your sponsors', 'sponsor-maestro' ), __( 'Show & export', 'sponsor-maestro' ), 'edit_posts', 'spag-display', 'spag_display_page' );
		add_submenu_page( 'edit.php?post_type=spag_sponsor', __( 'Sponsor Maestro settings', 'sponsor-maestro' ), __( 'Settings', 'sponsor-maestro' ), 'manage_options', 'spag-settings', 'spag_settings_page' );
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
					// Unticked boxes are not sent by the form: they mean off / none.
					foreach ( array( 'new_tab', 'exclude_expired', 'show_desc' ) as $k ) {
						$in[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
					}
					$in['link_rel'] = (array) ( $in['link_rel'] ?? array() );
					return spag_sanitize_settings( $in );
				},
			)
		);
	}
);

/* ---------- Settings > Permalinks: sponsor page base ---------- */

add_action(
	'admin_init',
	function () {
		add_settings_field( 'spag_base', __( 'Sponsor pages', 'sponsor-maestro' ), 'spag_permalink_field', 'permalink', 'optional' );
	}
);

/**
 * Sponsor page base choice on Settings > Permalinks.
 */
function spag_permalink_field() {
	$page = (int) spag_setting( 'page' );
	$slug = spag_setting( 'slug' );
	$mode = $page ? 'page' : ( 'sponsors' !== $slug ? 'custom' : 'default' );
	$home = esc_html( home_url( '/' ) );
	wp_nonce_field( 'spag_base', 'spag_base_nonce' );
	?>
	<fieldset id="spag-base">
		<label><input type="radio" name="spag_base_mode" value="default" <?php checked( $mode, 'default' ); ?>> <?php esc_html_e( 'Default', 'sponsor-maestro' ); ?> <code><?php echo $home; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>sponsors/company-name/</code></label><br>
		<label><input type="radio" name="spag_base_mode" value="page" <?php checked( $mode, 'page' ); ?>> <?php esc_html_e( 'Under a page', 'sponsor-maestro' ); ?></label>
		<?php
		wp_dropdown_pages(
			array(
				'name'              => 'spag_base_page',
				'selected'          => absint( $page ),
				'show_option_none'  => esc_html__( 'Choose a page', 'sponsor-maestro' ),
				'option_none_value' => 0,
			)
		);
		?>
		<code><?php echo $home . esc_html( $page ? get_page_uri( $page ) : __( 'page', 'sponsor-maestro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>/company-name/</code><br>
		<label><input type="radio" name="spag_base_mode" value="custom" <?php checked( $mode, 'custom' ); ?>> <?php esc_html_e( 'Custom base', 'sponsor-maestro' ); ?></label>
		<code><?php echo $home; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></code><input type="text" name="spag_base_slug" value="<?php echo esc_attr( 'custom' === $mode ? $slug : '' ); ?>" class="regular-text code" style="width:10em" placeholder="sponsors"><code>/company-name/</code>
		<p class="description"><?php esc_html_e( 'Sponsor pages have no list page of their own, so the base address stays free for a normal page, such as one asking for sponsors. Avoid a page with child pages of its own.', 'sponsor-maestro' ); ?></p>
	</fieldset>
	<?php
}

// Save it: the Permalinks screen does not save custom fields by itself.
add_action(
	'load-options-permalink.php',
	function () {
		if ( ! isset( $_POST['spag_base_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['spag_base_nonce'] ), 'spag_base' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$mode     = sanitize_key( $_POST['spag_base_mode'] ?? 'default' );
		$settings = spag_setting();
		$page     = absint( $_POST['spag_base_page'] ?? 0 );
		$slug     = sanitize_title( wp_unslash( $_POST['spag_base_slug'] ?? '' ) );

		$settings['page'] = 'page' === $mode ? $page : 0;
		$settings['slug'] = 'custom' === $mode && $slug ? $slug : 'sponsors';
		update_option( 'spag_settings', $settings );
		delete_option( 'spag_flush' );
		spag_register_content(); // Re-register with the new base, then rebuild the rules now.
		flush_rewrite_rules();
	}
);

// Sponsor page URLs change with the sponsors page or URL base.
add_action(
	'update_option_spag_settings',
	function ( $old, $new ) {
		if ( ( $old['slug'] ?? '' ) !== ( $new['slug'] ?? '' ) || ( $old['page'] ?? 0 ) !== ( $new['page'] ?? 0 ) ) {
			update_option( 'spag_flush', 1 );
		}
	},
	10,
	2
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
		<h1><?php esc_html_e( 'Sponsor Maestro settings', 'sponsor-maestro' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'spag_settings' ); ?>
			<h2><?php esc_html_e( 'Wall defaults', 'sponsor-maestro' ); ?></h2>
			<p><?php esc_html_e( 'Every Sponsor Wall block and [spag_wall] shortcode uses these unless it sets its own.', 'sponsor-maestro' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Template', 'sponsor-maestro' ); ?></th><td><select name="spag_settings[template]">
					<?php foreach ( spag_templates() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['template'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<tr><th><?php esc_html_e( 'Sort', 'sponsor-maestro' ); ?></th><td><select name="spag_settings[sort]">
					<?php
					$sorts = array(
						'tier'   => __( 'Tier, then manual order', 'sponsor-maestro' ),
						'manual' => __( 'Manual order (Order field)', 'sponsor-maestro' ),
						'name'   => __( 'Name', 'sponsor-maestro' ),
						'newest' => __( 'Newest sponsor first', 'sponsor-maestro' ),
						'random' => __( 'Random', 'sponsor-maestro' ),
					);
					foreach ( $sorts as $k => $label ) :
						?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['sort'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<?php
				$check( 'exclude_expired', __( 'Expired sponsors', 'sponsor-maestro' ), __( 'Hide expired sponsors by default (walls can still ask for "past" or "all").', 'sponsor-maestro' ) );
				$check( 'show_desc', __( 'Descriptions', 'sponsor-maestro' ), __( 'Show descriptions in cards, spotlight and email HTML.', 'sponsor-maestro' ) );
				?>
				<tr><th><?php esc_html_e( 'Sponsor links', 'sponsor-maestro' ); ?></th><td>
					<?php spag_link_fields( 'spag_settings[link_rel][]', 'spag_settings[new_tab]', (array) $s['link_rel'], (bool) $s['new_tab'] ); ?>
					<p class="description"><?php esc_html_e( 'Default rel and tab for links to sponsor websites. Each sponsor can override them. Links to sponsor pages on this site have no rel and open in the same tab.', 'sponsor-maestro' ); ?></p>
				</td></tr>
			</table>
			<h2><?php esc_html_e( 'Sponsor form and imports', 'sponsor-maestro' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><label for="spag_word_limit"><?php esc_html_e( 'Description word limit', 'sponsor-maestro' ); ?></label></th><td>
					<input type="number" min="0" id="spag_word_limit" name="spag_settings[word_limit]" value="<?php echo (int) $s['word_limit']; ?>" class="small-text">
					<p class="description"><?php esc_html_e( 'Sponsors cannot send a longer description through their form, and AI imports are refused. In admin you only get a warning. 0 = no limit.', 'sponsor-maestro' ); ?></p>
				</td></tr>
				<tr><th><label for="spag_max_logo_kb"><?php esc_html_e( 'Max logo size (KB)', 'sponsor-maestro' ); ?></label></th><td>
					<input type="number" min="50" step="1" id="spag_max_logo_kb" name="spag_settings[max_logo_kb]" value="<?php echo (int) $s['max_logo_kb']; ?>" class="small-text">
					<p class="description"><?php esc_html_e( 'For logos sent through the sponsor form or imported from a URL. 1024 KB = 1 MB.', 'sponsor-maestro' ); ?></p>
				</td></tr>
				<tr><th><?php esc_html_e( 'Extra link field', 'sponsor-maestro' ); ?></th><td>
					<input type="hidden" name="spag_settings[extra_link]" value="0">
					<label><input type="checkbox" name="spag_settings[extra_link]" value="1" <?php checked( ! empty( $s['extra_link'] ) ); ?>> <?php esc_html_e( 'Ask sponsors for one more link, for example their X, LinkedIn or Instagram profile', 'sponsor-maestro' ); ?></label>
					<p><label for="spag_extra_label"><?php esc_html_e( 'Field name', 'sponsor-maestro' ); ?></label><br>
					<input type="text" id="spag_extra_label" name="spag_settings[extra_label]" value="<?php echo esc_attr( $s['extra_label'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Social profile', 'sponsor-maestro' ); ?>"></p>
					<p class="description"><?php esc_html_e( 'Optional for sponsors. It takes a web address starting with https://, shows on the sponsor edit screen and the sponsor form, and is available to AI tools.', 'sponsor-maestro' ); ?></p>
				</td></tr>
			</table>
			<h2><?php esc_html_e( 'Emails to you', 'sponsor-maestro' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><label for="spag_reminder_days"><?php esc_html_e( 'Remind me', 'sponsor-maestro' ); ?></label></th><td>
					<input type="number" min="0" max="365" id="spag_reminder_days" name="spag_settings[reminder_days]" value="<?php echo (int) $s['reminder_days']; ?>" class="small-text"> <?php esc_html_e( 'days before a sponsor ends', 'sponsor-maestro' ); ?>
					<p class="description"><?php esc_html_e( 'One email a day at most, listing sponsors with an end date in that window. Each sponsor is listed once per end date. 0 = off.', 'sponsor-maestro' ); ?></p>
				</td></tr>
				<tr><th><?php esc_html_e( 'Sponsor changes', 'sponsor-maestro' ); ?></th><td>
					<input type="hidden" name="spag_settings[notify_changes]" value="0">
					<label><input type="checkbox" name="spag_settings[notify_changes]" value="1" <?php checked( ! empty( $s['notify_changes'] ) ); ?>> <?php esc_html_e( 'Email me when a sponsor sends new details through their form', 'sponsor-maestro' ); ?></label>
					<p class="description"><?php esc_html_e( 'The changes wait for your approval on the sponsor edit screen.', 'sponsor-maestro' ); ?></p>
				</td></tr>
				<tr><th><label for="spag_reminder_to"><?php esc_html_e( 'Send to', 'sponsor-maestro' ); ?></label></th><td>
					<input type="email" id="spag_reminder_to" name="spag_settings[reminder_to]" value="<?php echo esc_attr( $s['reminder_to'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty to use the site admin email.', 'sponsor-maestro' ); ?></p>
				</td></tr>
			</table>
			<p><?php
			printf(
				/* translators: %s: link to Settings > Permalinks */
				esc_html__( 'Sponsor page addresses are set in %s.', 'sponsor-maestro' ),
				'<a href="' . esc_url( admin_url( 'options-permalink.php#spag-base' ) ) . '">' . esc_html__( 'Settings > Permalinks', 'sponsor-maestro' ) . '</a>'
			);
			?></p>
			<?php submit_button(); ?>
		</form>
		<h2><?php esc_html_e( 'How to show sponsors', 'sponsor-maestro' ); ?></h2>
		<p><?php esc_html_e( 'Block: add "Sponsor Wall" in the editor. Shortcode:', 'sponsor-maestro' ); ?> <code>[spag_wall template="cards" tier="gold" status="current"]</code></p>
		<p><?php esc_html_e( 'Stock line:', 'sponsor-maestro' ); ?> <code>[spag_availability tier="gold"]</code> <?php esc_html_e( 'or bind a Paragraph block to the "spag/availability" source.', 'sponsor-maestro' ); ?></p>
	</div>
	<?php
}

/**
 * Display options for the builder screen: arg => array( label, type, choices ).
 *
 * @return array
 */
function spag_display_fields() {
	$tiers = array( '' => __( 'All tiers', 'sponsor-maestro' ) );
	foreach ( spag_get_tiers() as $t ) {
		$tiers[ $t['slug'] ] = $t['name'];
	}
	$per_tier = __( 'One number, or one per tier, top tier first: 3, 4, 6', 'sponsor-maestro' );
	return array(
		'status'      => array( __( 'Show', 'sponsor-maestro' ), 'select', array( 'current' => __( 'Current sponsors', 'sponsor-maestro' ), 'past' => __( 'Past sponsors', 'sponsor-maestro' ), 'all' => __( 'All sponsors', 'sponsor-maestro' ) ) ),
		'tier'        => array( __( 'Tier', 'sponsor-maestro' ), 'select', $tiers ),
		'template'    => array( __( 'Template', 'sponsor-maestro' ), 'select', spag_templates() ),
		'group'       => array( __( 'Group by tier, with headings', 'sponsor-maestro' ), 'check' ),
		'heading'     => array( __( 'Tier heading', 'sponsor-maestro' ), 'select', array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'p' => __( 'Paragraph', 'sponsor-maestro' ) ) ),
		'tier_desc'   => array( __( 'Tier description under the heading', 'sponsor-maestro' ), 'check' ),
		'columns'     => array( __( 'Columns', 'sponsor-maestro' ), 'text', $per_tier ),
		'logo_height' => array( __( 'Logo height (px)', 'sponsor-maestro' ), 'text', $per_tier ),
		'align'       => array( __( 'Alignment', 'sponsor-maestro' ), 'select', array( 'center' => __( 'Center', 'sponsor-maestro' ), 'left' => __( 'Left', 'sponsor-maestro' ) ) ),
		'tile'        => array( __( 'Tiles', 'sponsor-maestro' ), 'select', array( 'border' => __( 'Border', 'sponsor-maestro' ), 'background' => __( 'Background', 'sponsor-maestro' ), 'none' => __( 'None', 'sponsor-maestro' ) ) ),
		'greyscale'   => array( __( 'Logo colours', 'sponsor-maestro' ), 'select', array( '' => __( 'Full colour', 'sponsor-maestro' ), 'grey' => __( 'Greyscale, colour on hover', 'sponsor-maestro' ), 'dim' => __( 'Faded, full on hover', 'sponsor-maestro' ) ) ),
		'show_name'   => array( __( 'Show sponsor name', 'sponsor-maestro' ), 'check' ),
		'show_desc'   => array( __( 'Show description (cards, featured)', 'sponsor-maestro' ), 'check' ),
		'links'       => array( __( 'Link to sponsor websites', 'sponsor-maestro' ), 'check' ),
		'sort'        => array( __( 'Order', 'sponsor-maestro' ), 'select', array( 'tier' => __( 'By tier, then manual order', 'sponsor-maestro' ), 'manual' => __( 'Manual order', 'sponsor-maestro' ), 'name' => __( 'Name', 'sponsor-maestro' ), 'newest' => __( 'Newest first', 'sponsor-maestro' ), 'random' => __( 'Random', 'sponsor-maestro' ) ) ),
		'limit'       => array( __( 'Max sponsors (0 = all)', 'sponsor-maestro' ), 'number' ),
		'cta_url'     => array( __( 'Become a sponsor card: link', 'sponsor-maestro' ), 'text', __( 'Full URL or a path like /sponsors/#tiers. Empty = no card.', 'sponsor-maestro' ) ),
		'cta_title'   => array( __( 'Card title', 'sponsor-maestro' ), 'text', __( 'Your logo here', 'sponsor-maestro' ) ),
		'cta_text'    => array( __( 'Card text', 'sponsor-maestro' ), 'text', '' ),
		'cta_label'   => array( __( 'Card link text', 'sponsor-maestro' ), 'text', __( 'Become a sponsor', 'sponsor-maestro' ) ),
	);
}

/**
 * "Show & export": pick display settings once, get the shortcode, the web HTML and the email HTML.
 */
function spag_display_page() {
	$fields  = spag_display_fields();
	$checks  = array( 'group', 'tier_desc', 'show_name', 'show_desc', 'links' );
	$sent    = isset( $_GET['spag_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['spag_nonce'] ) ), 'spag_display' );
	$values  = array(
		'status'    => 'current',
		'template'  => 'grid',
		'group'     => 1,
		'heading'   => 'h3',
		'tier_desc' => 1,
		'align'     => 'center',
		'tile'      => 'border',
		'show_desc' => 1,
		'links'     => 1,
		'sort'      => 'tier',
		'limit'     => 0,
	);
	if ( $sent ) {
		foreach ( $fields as $key => $f ) {
			if ( in_array( $key, $checks, true ) ) {
				$values[ $key ] = empty( $_GET[ $key ] ) ? 0 : 1;
			} elseif ( isset( $_GET[ $key ] ) ) {
				$values[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
	}
	$args = spag_wall_args( $values );

	// Shortcode with only what differs from the defaults of [spag_wall].
	$defaults = spag_wall_args( array() );
	$parts    = array();
	foreach ( array_keys( $fields ) as $key ) {
		$v = $args[ $key ];
		$d = $defaults[ $key ];
		if ( is_array( $v ) ) {
			$v = implode( ',', $v );
			$d = implode( ',', (array) $d );
		}
		if ( is_bool( $v ) ) {
			$v = (int) $v;
			$d = (int) $d;
		}
		if ( (string) $v !== (string) $d ) {
			$parts[] = $key . '="' . str_replace( '"', '', (string) $v ) . '"';
		}
	}
	$shortcode = '[spag_wall' . ( $parts ? ' ' . implode( ' ', $parts ) : '' ) . ']';

	$html = spag_render_wall( $args );
	$web  = $html;
	if ( 'email' !== $args['template'] && '' !== $html ) {
		$css = (string) file_get_contents( SPAG_DIR . 'assets/wall.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$web = '<style>' . trim( $css ) . '</style>' . "\n" . $html;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Show your sponsors', 'sponsor-maestro' ); ?></h1>
		<p><?php esc_html_e( 'There are four ways to show sponsors. They all use the same sponsors, tiers and link settings:', 'sponsor-maestro' ); ?></p>
		<ol>
			<li><?php esc_html_e( 'Query Loop (full design control): add a Query Loop block and pick the "Sponsors" variation. Use native blocks for the layout; the Sponsors panel picks current or past sponsors, tier and order. The Featured Image block gets balanced logo sizes, a Greyscale style and alignment.', 'sponsor-maestro' ); ?></li>
			<li><?php esc_html_e( 'Sponsor Wall block: every setting below, in the block sidebar.', 'sponsor-maestro' ); ?></li>
			<li><?php esc_html_e( 'Shortcode, for classic themes and page builders: build it below and paste it anywhere.', 'sponsor-maestro' ); ?></li>
			<li><?php esc_html_e( 'HTML export, for newsletters or other sites: same settings, copy the HTML. Pick the Email HTML template for email tools.', 'sponsor-maestro' ); ?></li>
		</ol>

		<form method="get" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px 24px;align-items:end;background:#fff;border:1px solid #dcdcde;padding:16px;margin:16px 0">
			<input type="hidden" name="post_type" value="spag_sponsor">
			<input type="hidden" name="page" value="spag-display">
			<?php wp_nonce_field( 'spag_display', 'spag_nonce', false ); ?>
			<?php
			foreach ( $fields as $key => $f ) :
				$value = $values[ $key ] ?? '';
				$id    = 'spag-f-' . $key;
				?>
				<p style="margin:0">
					<?php if ( 'check' === $f[1] ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $value ) ); ?>> <?php echo esc_html( $f[0] ); ?></label>
					<?php else : ?>
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $f[0] ); ?></label><br>
						<?php if ( 'select' === $f[1] ) : ?>
							<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" style="width:100%">
								<?php foreach ( $f[2] as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) $value, (string) $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<input id="<?php echo esc_attr( $id ); ?>" type="<?php echo 'number' === $f[1] ? 'number' : 'text'; ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $f[2] ?? '' ); ?>" style="width:100%" min="0">
						<?php endif; ?>
					<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<p style="margin:0"><button class="button button-primary"><?php esc_html_e( 'Update preview', 'sponsor-maestro' ); ?></button></p>
		</form>

		<h2><?php esc_html_e( 'Shortcode', 'sponsor-maestro' ); ?></h2>
		<div><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $shortcode ); ?>"> <p><button type="button" class="button spag-copy"><?php esc_html_e( 'Copy shortcode', 'sponsor-maestro' ); ?></button></p></div>

		<h2><?php esc_html_e( 'Preview', 'sponsor-maestro' ); ?></h2>
		<div style="background:#fff;border:1px solid #dcdcde;padding:24px">
			<?php
			if ( '' === $html ) {
				echo '<p><em>' . esc_html__( 'No sponsors match these settings.', 'sponsor-maestro' ) . '</em></p>';
			} else {
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			}
			?>
		</div>

		<?php if ( '' !== $html ) : ?>
			<h2><?php echo 'email' === $args['template'] ? esc_html__( 'Email HTML', 'sponsor-maestro' ) : esc_html__( 'HTML with styles', 'sponsor-maestro' ); ?></h2>
			<div>
				<textarea class="large-text code" rows="10" readonly><?php echo esc_textarea( $web ); ?></textarea>
				<p><button type="button" class="button spag-copy"><?php esc_html_e( 'Copy HTML', 'sponsor-maestro' ); ?></button></p>
			</div>
		<?php endif; ?>
	</div>
	<?php ob_start(); ?>
	document.querySelectorAll( '.spag-copy' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var t = b.closest( 'div' ).querySelector( 'textarea, input' );
			navigator.clipboard.writeText( t.value ).then( function () {
				var label = b.textContent;
				b.textContent = <?php echo wp_json_encode( __( 'Copied', 'sponsor-maestro' ) ); ?>;
				setTimeout( function () { b.textContent = label; }, 1500 );
			} );
		} );
	} );
	<?php wp_print_inline_script_tag( (string) ob_get_clean() ); ?>
	<?php
}

/**
 * Rel checkboxes plus the new tab box. Dofollow and sponsored/nofollow exclude each other.
 *
 * @param string   $rel_name Field name for rel tokens.
 * @param string   $tab_name Field name for the new tab box.
 * @param string[] $rel      Selected tokens.
 * @param bool     $new_tab  Open in a new tab.
 */
function spag_link_fields( $rel_name, $tab_name, $rel, $new_tab ) {
	static $js = false;
	$rel = spag_clean_rel( $rel );
	if ( ! array_intersect( array( 'sponsored', 'nofollow' ), $rel ) ) {
		$rel[] = 'dofollow';
	}
	echo '<span class="spag-rel">';
	foreach ( spag_rel_options() as $token => $label ) {
		printf(
			'<label style="margin-right:14px"><input type="checkbox" name="%1$s" value="%2$s" %3$s> <code>%4$s</code></label>',
			esc_attr( $rel_name ),
			esc_attr( $token ),
			checked( in_array( $token, $rel, true ), true, false ),
			esc_html( $label )
		);
	}
	echo '</span><br><label><input type="checkbox" name="' . esc_attr( $tab_name ) . '" value="1" ' . checked( $new_tab, true, false ) . '> ' . esc_html__( 'Open in a new tab', 'sponsor-maestro' ) . '</label>';
	if ( ! $js ) {
		$js = true;
		?>
		<?php ob_start(); ?>
		document.addEventListener( 'change', function ( e ) {
			var box = e.target.closest( '.spag-rel' );
			if ( ! box || ! e.target.checked ) {
				return;
			}
			var off = 'dofollow' === e.target.value ? [ 'sponsored', 'nofollow' ] : ( [ 'sponsored', 'nofollow' ].indexOf( e.target.value ) > -1 ? [ 'dofollow' ] : [] );
			off.forEach( function ( v ) {
				var o = box.querySelector( 'input[value="' + v + '"]' );
				if ( o ) {
					o.checked = false;
				}
			} );
		} );
		<?php wp_print_inline_script_tag( (string) ob_get_clean() ); ?>
		<?php
	}
}

/**
 * Short text for link settings, e.g. "sponsored nofollow noopener, new tab".
 *
 * @param array $link From spag_link_settings().
 * @return string
 */
function spag_link_summary( $link ) {
	$rel = preg_match( '/\b(sponsored|nofollow)\b/', $link['rel'] ) ? $link['rel'] : trim( 'dofollow ' . $link['rel'] );
	return $rel . ', ' . ( $link['new_tab'] ? __( 'new tab', 'sponsor-maestro' ) : __( 'same tab', 'sponsor-maestro' ) );
}

add_filter(
	'plugin_action_links_' . plugin_basename( SPAG_FILE ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'edit.php?post_type=spag_sponsor&page=spag-settings' ) ) . '">' . esc_html__( 'Settings', 'sponsor-maestro' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'edit.php?post_type=spag_sponsor' ) ) . '">' . esc_html__( 'Sponsors', 'sponsor-maestro' ) . '</a>'
		);
		return $links;
	}
);
