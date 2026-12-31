<?php
/**
 * Sponsor form: a private link where a sponsor enters or revises their
 * company name, description, logo and website. Edits wait for approval.
 *
 * URL: /{sponsor page base}/manage/{key}/. The key is the access: no account needed.
 *
 * @package SponsorMaestro
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		add_rewrite_rule( '^' . preg_quote( spag_page_base(), '#' ) . '/manage/([A-Za-z0-9]{20,64})/?$', 'index.php?spag_manage=$matches[1]', 'top' );
	}
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'spag_manage';
		return $vars;
	}
);

/**
 * Private form key of a sponsor, created on first use.
 *
 * @param int  $sponsor_id Sponsor ID.
 * @param bool $renew      Replace the key (old links stop working).
 * @return string
 */
function spag_form_key( $sponsor_id, $renew = false ) {
	$key = (string) get_post_meta( $sponsor_id, 'spag_key', true );
	if ( ! $key || $renew ) {
		$key = wp_generate_password( 32, false );
		update_post_meta( $sponsor_id, 'spag_key', $key );
	}
	return $key;
}

/**
 * Private form URL of a sponsor.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return string
 */
function spag_form_url( $sponsor_id ) {
	return home_url( user_trailingslashit( spag_page_base() . '/manage/' . spag_form_key( $sponsor_id ) ) );
}

/**
 * Sponsor that owns a key.
 *
 * @param string $key Key.
 * @return int Sponsor ID or 0.
 */
function spag_get_sponsor_by_key( $key ) {
	if ( ! preg_match( '/^[A-Za-z0-9]{20,64}$/', (string) $key ) ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => 'spag_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids && hash_equals( (string) get_post_meta( $ids[0], 'spag_key', true ), $key ) ? (int) $ids[0] : 0;
}

/**
 * Changes a sponsor submitted and you have not reviewed yet.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return array name, description, url, logo_id, submitted; empty if none.
 */
function spag_get_pending( $sponsor_id ) {
	$p = get_post_meta( $sponsor_id, 'spag_pending', true );
	return is_array( $p ) ? $p : array();
}

/**
 * Apply submitted changes to the sponsor.
 *
 * @param int $sponsor_id Sponsor ID.
 */
function spag_approve_pending( $sponsor_id ) {
	$p = spag_get_pending( $sponsor_id );
	if ( ! $p ) {
		return;
	}
	spag_apply_details( $sponsor_id, $p );
	delete_post_meta( $sponsor_id, 'spag_pending' );
	do_action( 'spag_changes_approved', $sponsor_id, $p );
}

/**
 * Copy submitted details into the sponsor's own fields. The post status does not change.
 *
 * @param int   $sponsor_id Sponsor ID.
 * @param array $p          Submitted values, see spag_get_pending().
 */
function spag_apply_details( $sponsor_id, $p ) {
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $sponsor_id,
				'post_title'   => $p['name'],
				'post_content' => $p['description'],
			)
		)
	);
	update_post_meta( $sponsor_id, 'spag_url', $p['url'] );
	if ( isset( $p['extra_url'] ) ) {
		update_post_meta( $sponsor_id, 'spag_extra_url', $p['extra_url'] );
	}
	if ( ! empty( $p['logo_id'] ) ) {
		set_post_thumbnail( $sponsor_id, (int) $p['logo_id'] );
	}
}

/**
 * Whether a sponsor is an unpublished draft with no details yet. What the sponsor sends then goes
 * straight into the normal fields: there is nothing to compare it with, and publishing is the approval.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return bool
 */
function spag_is_empty_draft( $sponsor_id ) {
	return in_array( get_post_status( $sponsor_id ), array( 'draft', 'pending' ), true )
		&& '' === trim( (string) get_post_field( 'post_content', $sponsor_id, 'raw' ) )
		&& ! get_post_meta( $sponsor_id, 'spag_url', true )
		&& ! get_post_thumbnail_id( $sponsor_id );
}

/**
 * When the sponsor filled in this draft, if you have not published it yet.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return int Timestamp or 0.
 */
function spag_draft_filled_in( $sponsor_id ) {
	return in_array( get_post_status( $sponsor_id ), array( 'draft', 'pending' ), true ) ? (int) get_post_meta( $sponsor_id, 'spag_filled_in', true ) : 0;
}

/**
 * Throw submitted changes away, including an uploaded logo.
 *
 * @param int $sponsor_id Sponsor ID.
 */
function spag_discard_pending( $sponsor_id ) {
	$p = spag_get_pending( $sponsor_id );
	if ( ! empty( $p['logo_id'] ) && current_user_can( 'delete_post', (int) $p['logo_id'] ) && spag_is_unused_upload( (int) $p['logo_id'], $sponsor_id ) ) {
		wp_delete_attachment( (int) $p['logo_id'], true );
	}
	delete_post_meta( $sponsor_id, 'spag_pending' );
}

/**
 * Whether a logo is a sponsor's own upload that nothing uses: attached to that sponsor, and no post's
 * featured image (the sponsor's current logo included). Only such logos are deleted when discarded or replaced.
 *
 * @param int $logo_id    Attachment ID.
 * @param int $sponsor_id Sponsor ID.
 * @return bool
 */
function spag_is_unused_upload( $logo_id, $sponsor_id ) {
	if ( 'attachment' !== get_post_type( $logo_id ) || (int) wp_get_post_parent_id( $logo_id ) !== (int) $sponsor_id || (int) get_post_thumbnail_id( $sponsor_id ) === (int) $logo_id ) {
		return false;
	}
	$users = get_posts(
		array(
			'post_type'      => get_post_types(), // Every type: "any" skips types hidden from search, sponsors included.
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off lookup on delete.
			'meta_value'     => $logo_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off lookup on delete.
		)
	);
	return ! $users;
}

/**
 * Allowed description HTML: paragraphs, line breaks, bold, italic, links.
 *
 * @return array
 */
function spag_desc_tags() {
	return array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'a'      => array( 'href' => true ),
	);
}

/**
 * Save a form submission as pending changes, or directly in the sponsor's fields if it is an empty draft.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return true|WP_Error
 */
function spag_handle_form( $sponsor_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
	$name = sanitize_text_field( wp_unslash( $_POST['spag_name'] ?? '' ) );
	$desc = wp_kses( wp_unslash( $_POST['spag_description'] ?? '' ), spag_desc_tags() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_kses.
	$url  = spag_clean_url( sanitize_text_field( wp_unslash( $_POST['spag_website'] ?? '' ) ) );
	$extra_raw = sanitize_text_field( wp_unslash( $_POST['spag_extra_url'] ?? '' ) );
	$extra     = spag_clean_url( $extra_raw );
	// phpcs:enable
	if ( spag_extra_link_label() && '' !== $extra_raw && '' === $extra ) {
		/* translators: %s: field name, e.g. X profile */
		return new WP_Error( 'spag_extra', sprintf( __( 'Please check the %s address. It should start with https://', 'sponsor-maestro' ), spag_extra_link_label() ) );
	}
	if ( '' === $name ) {
		return new WP_Error( 'spag_name', __( 'Please enter your company name.', 'sponsor-maestro' ) );
	}
	if ( '' === $url ) {
		return new WP_Error( 'spag_url', __( 'Please enter your website address, starting with https://', 'sponsor-maestro' ) );
	}
	$limit = spag_word_limit();
	if ( $limit && spag_word_count( $desc ) > $limit ) {
		/* translators: 1: words used, 2: word limit */
		return new WP_Error( 'spag_words', sprintf( __( 'Your description has %1$d words. Please keep it to %2$d words or fewer.', 'sponsor-maestro' ), spag_word_count( $desc ), $limit ) );
	}

	$old  = spag_get_pending( $sponsor_id );
	$logo = (int) ( $old['logo_id'] ?? 0 );
	if ( ! empty( $_FILES['spag_logo']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$file = $_FILES['spag_logo']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- checked below.
		if ( $file['size'] > spag_max_logo_bytes() ) {
			/* translators: %s: size, e.g. 1 MB */
			return new WP_Error( 'spag_big', sprintf( __( 'The logo is larger than %s. Please send a smaller file.', 'sponsor-maestro' ), spag_max_logo_label() ) );
		}
		$mime = wp_get_image_mime( $file['tmp_name'] );
		if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ), true ) ) {
			return new WP_Error( 'spag_type', __( 'The logo must be a PNG, JPG, WebP, GIF or SVG image.', 'sponsor-maestro' ) );
		}
		// The sponsor form runs on the front end, where the admin media functions are not loaded.
		if ( ! function_exists( 'media_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$new = media_handle_upload( 'spag_logo', $sponsor_id, array( 'post_title' => $name . ' logo' ), array( 'test_form' => false ) );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		// A newer upload replaces an earlier one that was never approved.
		// The sponsor is not a site user: the private form link is their permission, for their own upload only.
		if ( $logo && spag_is_unused_upload( $logo, $sponsor_id ) ) {
			wp_delete_attachment( $logo, true );
		}
		$logo = (int) $new;
	}

	$pending = array(
		'name'        => $name,
		'description' => $desc,
		'url'         => $url,
		'extra_url'   => spag_extra_link_label() ? $extra : get_post_meta( $sponsor_id, 'spag_extra_url', true ),
		'logo_id'     => $logo,
		'submitted'   => time(),
	);
	update_post_meta( $sponsor_id, 'spag_pending', $pending );

	/**
	 * A sponsor sent changes through their form. Use it to notify the site owner.
	 *
	 * @param int   $sponsor_id Sponsor ID.
	 * @param array $pending    Submitted values.
	 */
	do_action( 'spag_changes_submitted', $sponsor_id, $pending );

	if ( spag_is_empty_draft( $sponsor_id ) ) {
		// The sponsor is not logged in, so WordPress would save "&" in the name as "&amp;". The name is already plain text.
		$kses = has_filter( 'title_save_pre', 'wp_filter_kses' );
		remove_filter( 'title_save_pre', 'wp_filter_kses' );
		spag_apply_details( $sponsor_id, $pending );
		if ( false !== $kses ) {
			add_filter( 'title_save_pre', 'wp_filter_kses', $kses );
		}
		delete_post_meta( $sponsor_id, 'spag_pending' );
		update_post_meta( $sponsor_id, 'spag_filled_in', $pending['submitted'] );
	}
	return true;
}

add_action( 'spag_changes_submitted', 'spag_notify_changes', 10, 2 );

/**
 * Email the site owner that a sponsor sent new details, with what changed and
 * a link to approve. One email per sponsor every 10 minutes at most.
 *
 * @param int   $sponsor_id Sponsor ID.
 * @param array $pending    Submitted values.
 */
function spag_notify_changes( $sponsor_id, $pending ) {
	if ( ! spag_setting( 'notify_changes' ) || get_transient( 'spag_notified_' . $sponsor_id ) ) {
		return;
	}
	$was     = array(
		'name'        => get_post_field( 'post_title', $sponsor_id, 'raw' ),
		'description' => get_post_field( 'post_content', $sponsor_id, 'raw' ),
		'url'         => (string) get_post_meta( $sponsor_id, 'spag_url', true ),
		'extra_url'   => (string) get_post_meta( $sponsor_id, 'spag_extra_url', true ),
	);
	$labels  = array(
		'name'        => __( 'Name', 'sponsor-maestro' ),
		'description' => __( 'Description', 'sponsor-maestro' ),
		'url'         => __( 'Website', 'sponsor-maestro' ),
		'extra_url'   => spag_extra_link_label() ? spag_extra_link_label() : __( 'Extra link', 'sponsor-maestro' ),
	);
	$same    = function ( $text ) {
		return trim( (string) preg_replace( '/\s+/', ' ', wp_specialchars_decode( (string) $text, ENT_QUOTES ) ) );
	};
	$changed = array();
	foreach ( $labels as $key => $label ) {
		if ( isset( $pending[ $key ] ) && $same( $pending[ $key ] ) !== $same( $was[ $key ] ) ) {
			$changed[] = 'description' === $key ? '- ' . $label : '- ' . $label . ': ' . ( '' === (string) $pending[ $key ] ? __( '(empty)', 'sponsor-maestro' ) : wp_strip_all_tags( (string) $pending[ $key ] ) );
		}
	}
	if ( ! empty( $pending['logo_id'] ) && (int) $pending['logo_id'] !== (int) get_post_thumbnail_id( $sponsor_id ) ) {
		$changed[] = '- ' . __( 'Logo', 'sponsor-maestro' );
	}
	if ( ! $changed ) {
		return; // Sent again without changes.
	}
	$name    = wp_specialchars_decode( (string) $pending['name'], ENT_QUOTES );
	$to      = spag_setting( 'reminder_to' );
	$to      = is_email( $to ) ? $to : get_option( 'admin_email' );
	$subject = sprintf(
		/* translators: 1: site name, 2: sponsor name */
		__( '[%1$s] %2$s sent new sponsor details', 'sponsor-maestro' ),
		wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		$name
	);
	$body = sprintf(
		/* translators: %s: sponsor name */
		__( '%s changed:', 'sponsor-maestro' ),
		$name
	) . "\n\n" . implode( "\n", $changed ) . "\n\n"
		. ( spag_is_empty_draft( $sponsor_id )
			? __( 'The details are saved in the draft. Check them, edit what you like and publish:', 'sponsor-maestro' )
			: __( 'Nothing changes on your site until you approve. Review it here:', 'sponsor-maestro' ) ) . "\n"
		. admin_url( 'post.php?post=' . $sponsor_id . '&action=edit' ) . "\n\n"
		. __( 'To stop these emails, go to Sponsors > Settings.', 'sponsor-maestro' );
	/**
	 * Filter the "sponsor sent new details" email before it is sent. Return false to skip it.
	 *
	 * @param array|false $email      Keys: to, subject, body.
	 * @param int         $sponsor_id Sponsor ID.
	 * @param array       $pending    Submitted values.
	 */
	$email = apply_filters( 'spag_changes_email', compact( 'to', 'subject', 'body' ), $sponsor_id, $pending );
	if ( $email && wp_mail( $email['to'], $email['subject'], $email['body'] ) ) {
		set_transient( 'spag_notified_' . $sponsor_id, 1, 10 * MINUTE_IN_SECONDS );
	}
}

add_action(
	'template_redirect',
	function () {
		$key = get_query_var( 'spag_manage' );
		if ( ! $key ) {
			return;
		}
		$id = spag_get_sponsor_by_key( $key );
		if ( ! $id ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		nocache_headers();
		add_filter( 'wp_robots', 'wp_robots_no_robots' );

		$result = null;
		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			$result = isset( $_POST['spag_form_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['spag_form_nonce'] ), 'spag_form_' . $id )
				? spag_handle_form( $id )
				: new WP_Error( 'spag_nonce', __( 'The form expired. Please try again.', 'sponsor-maestro' ) );
		}
		spag_render_form_page( $id, $result );
		exit;
	}
);

/**
 * Full page: theme header and footer around the form.
 *
 * @param int                $id     Sponsor ID.
 * @param true|WP_Error|null $result Submission result.
 */
function spag_render_form_page( $id, $result ) {
	add_filter(
		'document_title_parts',
		function ( $parts ) {
			$parts['title'] = __( 'Your sponsor details', 'sponsor-maestro' );
			return $parts;
		}
	);
	if ( wp_is_block_theme() ) {
		$header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
		$footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
		</head>
		<body <?php body_class( 'spag-form-page' ); ?>>
		<?php wp_body_open(); ?>
		<div class="wp-site-blocks">
			<?php echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
			<main class="wp-block-group has-global-padding is-layout-constrained" style="padding-top:2rem;padding-bottom:3rem">
				<?php spag_form_html( $id, $result ); ?>
			</main>
			<?php echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
		</div>
		<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		return;
	}
	get_header();
	echo '<main class="spag-form-main" style="max-width:720px;margin:2rem auto 3rem;padding:0 1rem">';
	spag_form_html( $id, $result );
	echo '</main>';
	get_footer();
}

/**
 * The form itself.
 *
 * @param int                $id     Sponsor ID.
 * @param true|WP_Error|null $result Submission result.
 */
function spag_form_html( $id, $result ) {
	$post    = get_post( $id );
	$pending = spag_get_pending( $id );
	// Show what they sent last time (still waiting), else what is live.
	$name = $pending['name'] ?? $post->post_title;
	$desc = $pending['description'] ?? $post->post_content;
	$url  = $pending['url'] ?? get_post_meta( $id, 'spag_url', true );
	$extra = $pending['extra_url'] ?? get_post_meta( $id, 'spag_extra_url', true );
	$logo = ! empty( $pending['logo_id'] ) ? (int) $pending['logo_id'] : (int) get_post_thumbnail_id( $id );
	$tier = spag_sponsor_tier( $id );
	$hint = spag_logo_hint( $tier ? spag_tier_data( get_term_by( 'slug', $tier, 'spag_tier' ) ) : array() );
	if ( is_wp_error( $result ) ) {
		// Keep what they typed.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$name = sanitize_text_field( wp_unslash( $_POST['spag_name'] ?? $name ) );
		$desc = wp_kses( wp_unslash( $_POST['spag_description'] ?? $desc ), spag_desc_tags() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_kses.
		$url  = sanitize_text_field( wp_unslash( $_POST['spag_website'] ?? $url ) );
		$extra = sanitize_text_field( wp_unslash( $_POST['spag_extra_url'] ?? $extra ) );
		// phpcs:enable
	}
	?>
	<?php
	wp_register_style( 'spag-form', false, array(), SPAG_VERSION );
	wp_enqueue_style( 'spag-form' );
	wp_add_inline_style( 'spag-form', '.spag-form input[type=text],.spag-form input[type=url]{width:100%;box-sizing:border-box;padding:10px 12px;font:inherit;border:1px solid #c3c4c7;border-radius:4px;background:#fff}.spag-form label strong{display:inline-block;margin-bottom:4px}' );
	?>
	<div class="spag-form" style="max-width:640px;margin:0 auto">
		<h1><?php esc_html_e( 'Your sponsor details', 'sponsor-maestro' ); ?></h1>
		<?php if ( true === $result ) : ?>
			<p class="spag-form__ok" style="padding:12px 16px;border-left:4px solid #00a32a;background:#f0f6f0"><?php esc_html_e( 'Thank you! We received your details and will review them before they go live. You can come back to this page any time to change them.', 'sponsor-maestro' ); ?></p>
		<?php elseif ( is_wp_error( $result ) ) : ?>
			<p class="spag-form__error" style="padding:12px 16px;border-left:4px solid #d63638;background:#fcf0f1"><?php echo esc_html( $result->get_error_message() ); ?></p>
		<?php elseif ( $pending ) : ?>
			<p style="padding:12px 16px;border-left:4px solid #dba617;background:#fcf9e8"><?php esc_html_e( 'Your last changes are waiting for review. You can still edit them below.', 'sponsor-maestro' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'This is how your company appears on our sponsor walls and in our newsletter. Changes are reviewed before they go live.', 'sponsor-maestro' ); ?></p>
		<?php endif; ?>

		<form method="post" enctype="multipart/form-data" class="spag-form__form">
			<?php wp_nonce_field( 'spag_form_' . $id, 'spag_form_nonce' ); ?>
			<p>
				<label for="spag_name"><strong><?php esc_html_e( 'Company name', 'sponsor-maestro' ); ?></strong></label><br>
				<input type="text" id="spag_name" name="spag_name" value="<?php echo esc_attr( $name ); ?>" required style="width:100%">
			</p>
			<p>
				<label for="spag_website"><strong><?php esc_html_e( 'Website address', 'sponsor-maestro' ); ?></strong></label><br>
				<input type="url" id="spag_website" name="spag_website" value="<?php echo esc_attr( $url ); ?>" placeholder="https://" pattern="https://.+" title="<?php esc_attr_e( 'Starts with https://', 'sponsor-maestro' ); ?>" required style="width:100%">
			</p>
			<?php if ( spag_extra_link_label() ) : ?>
			<p>
				<label for="spag_extra_url"><strong><?php echo esc_html( spag_extra_link_label() ); ?></strong> <?php esc_html_e( '(optional)', 'sponsor-maestro' ); ?></label><br>
				<input type="url" id="spag_extra_url" name="spag_extra_url" value="<?php echo esc_attr( $extra ); ?>" placeholder="https://" pattern="https://.+" title="<?php esc_attr_e( 'Starts with https://', 'sponsor-maestro' ); ?>" style="width:100%">
			</p>
			<?php endif; ?>
			<div>
				<label for="spag_description"><strong><?php esc_html_e( 'Description', 'sponsor-maestro' ); ?></strong></label>
				<?php if ( spag_word_limit() ) : ?>
					<small class="spag-words" data-limit="<?php echo (int) spag_word_limit(); ?>" style="float:right"></small>
				<?php endif; ?>
				<?php
				wp_editor(
					$desc,
					'spag_description',
					array(
						'textarea_rows' => 8,
						'media_buttons' => false,
						'teeny'         => true,
						'quicktags'     => false,
						'tinymce'       => array(
							'toolbar1'      => 'bold,italic,link,unlink',
							'toolbar2'      => '',
							'valid_elements' => 'p,br,strong/b,em/i,a[href]',
						),
					)
				);
				?>
			</div>
			<p>
				<strong><?php esc_html_e( 'Logo', 'sponsor-maestro' ); ?></strong><br>
				<?php if ( $logo ) : ?>
					<?php echo wp_get_attachment_image( $logo, 'medium', false, array( 'style' => 'max-width:240px;max-height:100px;width:auto;height:auto;display:block;margin:6px 0' ) ); ?>
				<?php endif; ?>
				<input type="file" id="spag_logo" name="spag_logo" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml"><br>
				<small><?php echo esc_html( $hint ); ?> <?php
				/* translators: %s: size, e.g. 1 MB */
				echo esc_html( sprintf( __( 'SVG files are turned into PNG. Max %s.', 'sponsor-maestro' ), spag_max_logo_label() ) );
				?></small>
			</p>
			<p><button type="submit" class="wp-element-button"><?php esc_html_e( 'Send for review', 'sponsor-maestro' ); ?></button></p>
		</form>
	</div>
	<?php ob_start(); ?>
	// Website address: add https:// when missing, upgrade http://.
	function spagHttps( el ) {
		var v = el.value.trim();
		if ( v && ! /^[a-z][a-z0-9+.-]*:\/\//i.test( v ) ) { v = 'https://' + v.replace( /^\/+/, '' ); }
		el.value = v.replace( /^http:\/\//i, 'https://' );
	}
	document.getElementById( 'spag_website' ).addEventListener( 'blur', function () { spagHttps( this ); } );
	document.querySelector( '.spag-form__form' ).addEventListener( 'submit', function () { spagHttps( document.getElementById( 'spag_website' ) ); }, true );
	var spagExtra = document.getElementById( 'spag_extra_url' );
	if ( spagExtra ) {
		spagExtra.addEventListener( 'blur', function () { spagHttps( this ); } );
		document.querySelector( '.spag-form__form' ).addEventListener( 'submit', function () { spagHttps( spagExtra ); }, true );
	}
	// Word counter for the description.
	( function () {
		var out = document.querySelector( '.spag-words' );
		if ( ! out ) {
			return;
		}
		var limit = parseInt( out.dataset.limit, 10 );
		function count() {
			var ed = window.tinymce && tinymce.get( 'spag_description' );
			var text = ed ? ed.getContent( { format: 'text' } ) : document.getElementById( 'spag_description' ).value.replace( /<[^>]+>/g, ' ' );
			var n = text.trim() ? text.trim().split( /\s+/ ).length : 0;
			out.textContent = n + ' / ' + limit + ' ' + <?php echo wp_json_encode( __( 'words', 'sponsor-maestro' ) ); ?>;
			out.style.color = n > limit ? '#d63638' : '';
		}
		var tries = 0, wait = setInterval( function () {
			var ed = window.tinymce && tinymce.get( 'spag_description' );
			if ( ed || ++tries > 40 ) {
				clearInterval( wait );
				if ( ed ) { ed.on( 'keyup change input SetContent', count ); }
				document.getElementById( 'spag_description' ).addEventListener( 'input', count );
				count();
			}
		}, 250 );
	} )();
	// Logo size check before upload.
	document.getElementById( 'spag_logo' ).addEventListener( 'change', function () {
		var f = this.files[ 0 ];
		if ( f && ! /svg/i.test( f.type + f.name ) && f.size > <?php echo (int) spag_max_logo_bytes(); ?> ) {
			window.alert( <?php echo wp_json_encode( sprintf( /* translators: %s: size */ __( 'The logo is larger than %s. Please choose a smaller file.', 'sponsor-maestro' ), spag_max_logo_label() ) ); ?> );
			this.value = '';
		}
	} );
	// SVG logos: draw them to a PNG in the browser before upload (WordPress does not accept SVG).
	document.getElementById( 'spag_logo' ).addEventListener( 'change', function () {
		var input = this, file = input.files[ 0 ];
		if ( ! file || ! /svg/i.test( file.type + file.name ) ) {
			return;
		}
		file.text().then( function ( markup ) {
			var svg = new DOMParser().parseFromString( markup, 'image/svg+xml' ).documentElement;
			var vb = ( svg.getAttribute( 'viewBox' ) || '' ).split( /[\s,]+/ ).map( parseFloat );
			var size = function ( a ) { var v = svg.getAttribute( a ) || ''; return -1 === v.indexOf( '%' ) ? parseFloat( v ) : 0; };
			var w = size( 'width' ) || vb[ 2 ] || 300, h = size( 'height' ) || vb[ 3 ] || 150;
			if ( ! svg.getAttribute( 'viewBox' ) ) { svg.setAttribute( 'viewBox', '0 0 ' + w + ' ' + h ); }
			var s = 1200 / Math.max( w, h ), cw = Math.round( w * s ), ch = Math.round( h * s );
			svg.setAttribute( 'width', cw );
			svg.setAttribute( 'height', ch );
			var img = new Image();
			img.onload = function () {
				var c = document.createElement( 'canvas' );
				c.width = cw;
				c.height = ch;
				c.getContext( '2d' ).drawImage( img, 0, 0, cw, ch );
				c.toBlob( function ( blob ) {
					var dt = new DataTransfer();
					dt.items.add( new File( [ blob ], file.name.replace( /\.svg$/i, '' ) + '.png', { type: 'image/png' } ) );
					input.files = dt.files;
				}, 'image/png' );
			};
			img.onerror = function () {
				window.alert( <?php echo wp_json_encode( __( 'This SVG could not be read. Please use a PNG instead.', 'sponsor-maestro' ) ); ?> );
				input.value = '';
			};
			img.src = URL.createObjectURL( new Blob( [ new XMLSerializer().serializeToString( svg ) ], { type: 'image/svg+xml' } ) );
		} );
	} );
	<?php wp_print_inline_script_tag( (string) ob_get_clean() ); ?>
	<?php
}
