<?php
/**
 * Sponsorship dates: the only place a sponsor's start and end change.
 *
 * Each sponsor has one start date and one end date. Dates are whole days in
 * the site timezone: a sponsor shows from 00:00 on the start date until 23:59
 * on the end date. Store integrations call spag_renew() or spag_end_sponsorship()
 * (or the matching ability) and listen to the actions to send emails.
 *
 * @package SponsorMaestro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Today in the site timezone, Y-m-d.
 *
 * @return string
 */
function spag_today() {
	return wp_date( 'Y-m-d' );
}

/**
 * A date as Y-m-d, or '' if empty or invalid.
 *
 * @param mixed $d Date.
 * @return string
 */
function spag_clean_date( $d ) {
	$d = substr( (string) $d, 0, 10 );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
}

/**
 * Start and end date of a sponsor.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return array start, end (Y-m-d or '').
 */
function spag_get_dates( $sponsor_id ) {
	return array(
		'start' => (string) get_post_meta( $sponsor_id, 'spag_start', true ),
		'end'   => (string) get_post_meta( $sponsor_id, 'spag_end', true ),
	);
}

/**
 * Set the start and end date. Empty start = already running, empty end = no end date.
 *
 * @param int         $sponsor_id Sponsor ID.
 * @param string      $start      Y-m-d or ''.
 * @param string      $end        Y-m-d or ''.
 * @param string|null $ref        External reference (latest order, subscription...). Null leaves it.
 * @return array|WP_Error New dates.
 */
function spag_set_dates( $sponsor_id, $start, $end, $ref = null ) {
	if ( 'spag_sponsor' !== get_post_type( $sponsor_id ) ) {
		return new WP_Error( 'spag_bad_sponsor', 'Sponsor not found.' );
	}
	$start = spag_clean_date( $start );
	$end   = spag_clean_date( $end );
	if ( $start && $end && $end < $start ) {
		return new WP_Error( 'spag_bad_end', __( 'End date is before start date.', 'sponsor-maestro' ) );
	}
	$old = spag_get_dates( $sponsor_id );
	update_post_meta( $sponsor_id, 'spag_start', $start );
	update_post_meta( $sponsor_id, 'spag_end', $end );
	if ( null !== $ref ) {
		update_post_meta( $sponsor_id, 'spag_ref', sanitize_text_field( $ref ) );
	}
	$new = spag_get_dates( $sponsor_id );
	if ( $new !== $old ) {
		/**
		 * Sponsorship dates changed.
		 *
		 * @param int   $sponsor_id Sponsor ID.
		 * @param array $new        start, end.
		 * @param array $old        start, end before the change.
		 */
		do_action( 'spag_dates_changed', $sponsor_id, $new, $old );
	}
	return $new;
}

/**
 * Purchase, renewal or extension. Moves the end date forward; if the
 * sponsorship had lapsed (a pause), it restarts from $start or today.
 *
 * @param int         $sponsor_id Sponsor ID.
 * @param string      $end        New end date, Y-m-d.
 * @param string      $start      Optional start date for a new run, Y-m-d.
 * @param string|null $ref        External reference.
 * @return array|WP_Error New dates.
 */
function spag_renew( $sponsor_id, $end, $start = '', $ref = null ) {
	$end   = spag_clean_date( $end );
	$start = spag_clean_date( $start );
	if ( ! $end ) {
		return new WP_Error( 'spag_bad_end', 'End date must be YYYY-MM-DD.' );
	}
	$cur       = spag_get_dates( $sponsor_id );
	$yesterday = wp_date( 'Y-m-d', strtotime( '-1 day' ) );
	$running   = $cur['start'] || $cur['end'];
	$lapsed    = $running && $cur['end'] && $cur['end'] < ( $start ? wp_date( 'Y-m-d', strtotime( $start . ' -1 day' ) ) : $yesterday );
	if ( ! $running || $lapsed ) {
		$new_start = $start ? $start : spag_today();
		$new_end   = $end;
	} else {
		$new_start = $cur['start'];
		$new_end   = ( $cur['end'] && $cur['end'] > $end ) ? $cur['end'] : $end;
	}
	$r = spag_set_dates( $sponsor_id, $new_start, $new_end, $ref );
	if ( ! is_wp_error( $r ) ) {
		// A paid sponsorship runs on its dates (unless someone chose to hide it).
		if ( 'hidden' !== spag_get_status( $sponsor_id ) ) {
			update_post_meta( $sponsor_id, 'spag_status', 'auto' );
		}
		/**
		 * A sponsorship was bought, renewed or extended.
		 *
		 * @param int   $sponsor_id Sponsor ID.
		 * @param array $r          start, end.
		 */
		do_action( 'spag_sponsor_renewed', $sponsor_id, $r );
	}
	return $r;
}

/**
 * End a sponsorship early (cancelled, refunded). Defaults to yesterday so it stops showing today.
 *
 * @param int    $sponsor_id Sponsor ID.
 * @param string $end        Last day, Y-m-d.
 * @return array|WP_Error New dates.
 */
function spag_end_sponsorship( $sponsor_id, $end = '' ) {
	$end   = spag_clean_date( $end );
	$end   = $end ? $end : wp_date( 'Y-m-d', strtotime( '-1 day' ) );
	$start = spag_get_dates( $sponsor_id )['start'];
	$r     = spag_set_dates( $sponsor_id, $start && $start > $end ? $end : $start, $end );
	if ( ! is_wp_error( $r ) ) {
		do_action( 'spag_sponsor_ended', $sponsor_id, $r );
	}
	return $r;
}

/**
 * "Show on walls" setting: active = always show (the default), auto = between the dates, hidden = hide.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return string
 */
function spag_get_status( $sponsor_id ) {
	$status = get_post_meta( $sponsor_id, 'spag_status', true );
	return in_array( $status, array( 'active', 'auto', 'hidden' ), true ) ? $status : 'active';
}

/**
 * Is a sponsor showing on a date?
 *
 * @param int    $sponsor_id Sponsor ID.
 * @param string $date       Y-m-d, default today.
 * @return bool
 */
function spag_is_active( $sponsor_id, $date = '' ) {
	$status = spag_get_status( $sponsor_id );
	if ( 'hidden' === $status ) {
		return false;
	}
	if ( 'active' === $status ) {
		return true;
	}
	$d    = spag_get_dates( $sponsor_id );
	$date = $date ? $date : spag_today();
	if ( ! $d['start'] && ! $d['end'] ) {
		return false;
	}
	return ( ! $d['start'] || $d['start'] <= $date ) && ( ! $d['end'] || $d['end'] >= $date );
}

/**
 * Booked but not started yet.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return bool
 */
function spag_is_upcoming( $sponsor_id ) {
	$start = spag_get_dates( $sponsor_id )['start'];
	return 'auto' === spag_get_status( $sponsor_id ) && $start > spag_today();
}

/**
 * Tier slug of a sponsor.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return string
 */
function spag_sponsor_tier( $sponsor_id ) {
	$terms = wp_get_object_terms( $sponsor_id, 'spag_tier', array( 'fields' => 'slugs' ) );
	return $terms && ! is_wp_error( $terms ) ? $terms[0] : '';
}

/**
 * Spots left in a tier for the period that contains a date.
 *
 * @param string $tier_slug Tier slug.
 * @param string $date      Y-m-d, default today.
 * @return array spots (0 = unlimited), booked, left, period_start, period_end.
 */
function spag_tier_availability( $tier_slug, $date = '' ) {
	$tier = get_term_by( 'slug', $tier_slug, 'spag_tier' );
	if ( ! $tier ) {
		return array();
	}
	$data  = spag_tier_data( $tier );
	$date  = spag_clean_date( (string) $date );
	$date  = $date ? $date : spag_today();
	$ts    = strtotime( $date );
	$start = 'year' === $data['period'] ? gmdate( 'Y-01-01', $ts ) : gmdate( 'Y-m-01', $ts );
	$end   = 'year' === $data['period'] ? gmdate( 'Y-12-31', $ts ) : gmdate( 'Y-m-t', $ts );

	// Paid sponsorships with dates overlapping the period take a spot; "always" friends do not.
	$booked = 0;
	$ids    = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'spag_tier',
					'field'    => 'slug',
					'terms'    => $tier_slug,
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		if ( 'auto' !== spag_get_status( $id ) ) {
			continue;
		}
		$d = spag_get_dates( $id );
		if ( ( $d['start'] || $d['end'] ) && ( ! $d['start'] || $d['start'] <= $end ) && ( ! $d['end'] || $d['end'] >= $start ) ) {
			++$booked;
		}
	}

	$result = array(
		'tier'         => $tier_slug,
		'spots'        => $data['spots'],
		'booked'       => $booked,
		'left'         => $data['spots'] ? max( 0, $data['spots'] - $booked ) : null,
		'period'       => $data['period'],
		'period_start' => $start,
		'period_end'   => $end,
	);

	/**
	 * Let a store integration replace the stock count with its own.
	 *
	 * @param array  $result    Availability.
	 * @param string $tier_slug Tier slug.
	 * @param string $date      Date asked for.
	 */
	return apply_filters( 'spag_tier_availability', $result, $tier_slug, $date );
}

/**
 * Find a sponsor by exact name.
 *
 * @param string $name Company name.
 * @return int Sponsor ID or 0.
 */
function spag_get_sponsor_by_name( $name ) {
	$ids = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'any',
			'title'          => $name,
			'fields'         => 'ids',
			'posts_per_page' => 1,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Find a sponsor by external reference (e.g. woo:1234).
 *
 * @param string $ref Reference.
 * @return int Sponsor ID or 0.
 */
function spag_get_sponsor_by_ref( $ref ) {
	if ( '' === (string) $ref ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => 'spag_ref', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $ref, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Import a logo from a URL into the media library and set it.
 *
 * WordPress does not accept SVG uploads, so an SVG comes back as a
 * spag_svg error carrying the SVG markup: the edit screen turns it into a PNG
 * in the browser and uploads that instead (see spag_upload_logo()).
 *
 * @param int    $sponsor_id Sponsor ID.
 * @param string $url        Image URL.
 * @return int|WP_Error Attachment ID.
 */
function spag_import_logo( $sponsor_id, $url ) {

	// Download with the logo size cap. wp_safe_remote_get() refuses local and private addresses, redirects included.
	$limit = spag_max_logo_bytes();
	// REST and cron requests (AI abilities) do not load the admin file functions.
	if ( ! function_exists( 'wp_tempnam' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$tmp   = wp_tempnam( 'spag-logo' );
	$res   = wp_safe_remote_get(
		esc_url_raw( $url ),
		array(
			'timeout'             => 30,
			'stream'              => true,
			'filename'            => $tmp,
			'limit_response_size' => $limit,
		)
	);
	if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
		wp_delete_file( $tmp );
		return is_wp_error( $res ) ? $res : new WP_Error( 'spag_download', __( 'The logo could not be downloaded.', 'sponsor-maestro' ) );
	}
	if ( filesize( $tmp ) >= $limit ) {
		wp_delete_file( $tmp );
		/* translators: %s: size, e.g. 1 MB */
		return new WP_Error( 'spag_too_big', sprintf( __( 'The logo is larger than %s.', 'sponsor-maestro' ), spag_max_logo_label() ) );
	}
	$head = (string) file_get_contents( $tmp, false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
	if ( false !== stripos( $head, '<svg' ) ) {
		$svg = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
		wp_delete_file( $tmp );
		return new WP_Error( 'spag_svg', __( 'This logo is an SVG, which WordPress does not accept. Paste the URL into the Logo box on the sponsor screen to convert it to PNG, or use a PNG or WebP URL.', 'sponsor-maestro' ), array( 'svg' => $svg ) );
	}

	// Name the file from the URL; add an extension from the content when the URL has none.
	$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	$mime = wp_get_image_mime( $tmp );
	$exts = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);
	if ( ! $mime || ! isset( $exts[ $mime ] ) ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'spag_not_image', __( 'That URL is not a PNG, JPG, GIF, WebP or SVG image.', 'sponsor-maestro' ) );
	}
	if ( ! preg_match( '/\.(png|jpe?g|gif|webp|avif)$/i', $name ) ) {
		$name = sanitize_title( get_the_title( $sponsor_id ) ) . '-logo.' . $exts[ $mime ];
	}
	return spag_attach_logo( $sponsor_id, $tmp, $name );
}

/**
 * Save an uploaded PNG (an SVG the browser converted) as the logo.
 *
 * @param int   $sponsor_id Sponsor ID.
 * @param array $file       Entry from $_FILES.
 * @return int|WP_Error Attachment ID.
 */
function spag_upload_logo( $sponsor_id, $file ) {
	if ( empty( $file['tmp_name'] ) || 'image/png' !== wp_get_image_mime( $file['tmp_name'] ) ) {
		return new WP_Error( 'spag_not_png', __( 'The converted logo is not a PNG.', 'sponsor-maestro' ) );
	}
	if ( filesize( $file['tmp_name'] ) > spag_max_logo_bytes() ) {
		/* translators: %s: size, e.g. 1 MB */
		return new WP_Error( 'spag_too_big', sprintf( __( 'The converted logo is larger than %s. Try a simpler SVG or a PNG.', 'sponsor-maestro' ), spag_max_logo_label() ) );
	}
	return spag_attach_logo( $sponsor_id, $file['tmp_name'], sanitize_title( get_the_title( $sponsor_id ) ) . '-logo.png' );
}

/**
 * Add a local image file to the media library and set it as the logo.
 *
 * @param int    $sponsor_id Sponsor ID.
 * @param string $path       Temp file path.
 * @param string $name       File name.
 * @return int|WP_Error Attachment ID.
 */
function spag_attach_logo( $sponsor_id, $path, $name ) {
	$file = array(
		'name'     => $name,
		'tmp_name' => $path,
	);
	// REST and cron requests (AI abilities) do not load the admin media functions.
	if ( ! function_exists( 'media_handle_sideload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
	}
	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$id = media_handle_sideload( $file, $sponsor_id, get_the_title( $sponsor_id ) . ' logo' );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $path );
		return $id;
	}
	set_post_thumbnail( $sponsor_id, $id );
	return $id;
}

add_action( 'spag_daily', 'spag_daily_sync' );
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'spag_daily' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 00:05' ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'daily', 'spag_daily' );
		}
	}
);

/**
 * Once a day: fire start and expiry actions.
 */
function spag_daily_sync() {
	$ids = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		$now = spag_is_active( $id );
		$was = (bool) get_post_meta( $id, 'spag_was_active', true );
		if ( $now !== $was ) {
			update_post_meta( $id, 'spag_was_active', $now ? 1 : 0 );
			/**
			 * A sponsor started or stopped showing.
			 *
			 * @param int $id Sponsor ID.
			 */
			if ( $now ) {
				do_action( 'spag_sponsor_started', $id );
			} else {
				do_action( 'spag_sponsor_expired', $id );
			}
		}
	}
	spag_send_expiry_reminders( $ids );
}

/**
 * Sponsors that end within the reminder window and were not reminded yet for
 * that end date. A renewal moves the end date, so the next reminder comes again.
 *
 * @param int[] $ids Sponsor IDs.
 * @return array Sponsor ID => days left.
 */
function spag_expiring_sponsors( $ids ) {
	$days = absint( spag_setting( 'reminder_days' ) );
	if ( ! $days ) {
		return array();
	}
	$today = spag_today();
	$out   = array();
	foreach ( $ids as $id ) {
		if ( 'active' !== spag_status_key( $id ) ) {
			continue;
		}
		$end = spag_get_dates( $id )['end'];
		if ( ! $end || get_post_meta( $id, 'spag_reminded', true ) === $end ) {
			continue;
		}
		$left = (int) round( ( strtotime( $end ) - strtotime( $today ) ) / DAY_IN_SECONDS );
		if ( $left >= 0 && $left <= $days ) {
			$out[ $id ] = $left;
		}
	}
	/**
	 * Filter the sponsors the admin is reminded about, e.g. to leave out
	 * the ones that renew by themselves.
	 *
	 * @param array $out Sponsor ID => days left.
	 */
	return (array) apply_filters( 'spag_expiring_sponsors', $out );
}

/**
 * Email the admin one list of sponsors about to expire, then fire
 * spag_sponsor_expiring for each (Pro uses it to email the sponsor).
 *
 * @param int[] $ids Sponsor IDs.
 */
function spag_send_expiry_reminders( $ids ) {
	$expiring = spag_expiring_sponsors( $ids );
	if ( ! $expiring ) {
		return;
	}
	asort( $expiring );
	$to    = spag_setting( 'reminder_to' );
	$to    = is_email( $to ) ? $to : get_option( 'admin_email' );
	$lines = array();
	foreach ( $expiring as $id => $left ) {
		$end     = spag_get_dates( $id )['end'];
		$when    = date_i18n( get_option( 'date_format' ), strtotime( $end ) );
		$lines[] = sprintf(
			/* translators: 1: sponsor name, 2: date, 3: days left, 4: edit link */
			_n( '- %1$s: ends %2$s (%3$d day left)', '- %1$s: ends %2$s (%3$d days left)', $left, 'sponsor-maestro' ),
			get_the_title( $id ),
			$when,
			$left
		) . "\n  " . admin_url( 'post.php?post=' . $id . '&action=edit' );
	}
	$subject = sprintf(
		/* translators: 1: site name, 2: number of sponsors */
		_n( '[%1$s] %2$d sponsor is about to expire', '[%1$s] %2$d sponsors are about to expire', count( $expiring ), 'sponsor-maestro' ),
		wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		count( $expiring )
	);
	$body = __( 'These sponsors stop showing on your walls after their end date:', 'sponsor-maestro' ) . "\n\n"
		. implode( "\n\n", $lines ) . "\n\n"
		. __( 'To keep one, renew it or move its end date. To stop these emails, go to Sponsors > Settings.', 'sponsor-maestro' );
	/**
	 * Filter the admin expiry reminder before it is sent.
	 *
	 * @param array $email    Keys: to, subject, body.
	 * @param array $expiring Sponsor ID => days left.
	 */
	$email = apply_filters( 'spag_expiry_reminder_email', compact( 'to', 'subject', 'body' ), $expiring );
	if ( $email && wp_mail( $email['to'], $email['subject'], $email['body'] ) ) {
		foreach ( $expiring as $id => $left ) {
			update_post_meta( $id, 'spag_reminded', spag_get_dates( $id )['end'] );
		}
	}
	foreach ( $expiring as $id => $left ) {
		// Kept apart from the email: if sending fails it is tried again, but this still fires once.
		$end = spag_get_dates( $id )['end'];
		if ( get_post_meta( $id, 'spag_warned', true ) === $end ) {
			continue;
		}
		update_post_meta( $id, 'spag_warned', $end );
		/**
		 * A sponsor ends within the reminder window (fires once per end date).
		 *
		 * @param int $id   Sponsor ID.
		 * @param int $left Days left.
		 */
		do_action( 'spag_sponsor_expiring', $id, $left );
	}
}

/**
 * Status of a sponsor: visible (always), hidden (always), active, upcoming, expired or none.
 *
 * @param int $id Sponsor ID.
 * @return string
 */
function spag_status_key( $id ) {
	$status = spag_get_status( $id );
	if ( 'hidden' === $status ) {
		return 'hidden';
	}
	if ( 'active' === $status ) {
		return 'visible';
	}
	if ( spag_is_active( $id ) ) {
		return 'active';
	}
	if ( spag_is_upcoming( $id ) ) {
		return 'upcoming';
	}
	return spag_get_dates( $id )['end'] ? 'expired' : 'none';
}

/**
 * Why a sponsor is active or hidden, from the "Show on walls" setting and the dates.
 *
 * @param int $id Sponsor ID.
 * @return string
 */
function spag_status_reason( $id ) {
	$d   = spag_get_dates( $id );
	$fmt = function ( $date ) {
		return date_i18n( get_option( 'date_format' ), strtotime( $date ) );
	};
	switch ( spag_status_key( $id ) ) {
		case 'hidden':
			return __( 'Set to hide', 'sponsor-maestro' );
		case 'visible':
			return __( 'Set to always show', 'sponsor-maestro' );
		case 'active':
			/* translators: %s: date */
			return $d['end'] ? sprintf( __( 'Until %s', 'sponsor-maestro' ), $fmt( $d['end'] ) ) : __( 'No end date', 'sponsor-maestro' );
		case 'upcoming':
			/* translators: %s: date */
			return sprintf( __( 'Starts %s', 'sponsor-maestro' ), $fmt( $d['start'] ) );
		case 'expired':
			/* translators: %s: date */
			return sprintf( __( 'Expired %s', 'sponsor-maestro' ), $fmt( $d['end'] ) );
	}
	return __( 'No dates set', 'sponsor-maestro' );
}

/**
 * Status label: "Active" or "Hidden", with the reason.
 *
 * @param int $id Sponsor ID.
 * @return string
 */
function spag_status_label( $id ) {
	return ( spag_is_active( $id ) ? __( 'Active', 'sponsor-maestro' ) : __( 'Hidden', 'sponsor-maestro' ) ) . ': ' . spag_status_reason( $id );
}
