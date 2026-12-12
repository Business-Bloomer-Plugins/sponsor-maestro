<?php
/**
 * Bookings API: the only place sponsor dates and tiers change.
 *
 * Integrations (WooCommerce, subscriptions, Stripe...) call these functions
 * or the matching abilities, and listen to the actions to send emails.
 *
 * @package SponsorshipAgent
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
 * Bookings of a sponsor, sorted by start date.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return array[]
 */
function spag_get_bookings( $sponsor_id ) {
	$bookings = get_post_meta( $sponsor_id, 'spag_bookings', true );
	return is_array( $bookings ) ? $bookings : array();
}

/**
 * Clean one booking.
 *
 * @param array $b Booking.
 * @return array|WP_Error
 */
function spag_clean_booking( $b ) {
	$tier = get_term_by( 'slug', sanitize_title( $b['tier'] ?? '' ), 'spag_tier' );
	if ( ! $tier ) {
		return new WP_Error( 'spag_bad_tier', sprintf( 'Unknown tier "%s".', $b['tier'] ?? '' ) );
	}
	$date = function ( $d ) {
		$d = substr( (string) $d, 0, 10 );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
	};
	$start = $date( $b['start'] ?? '' );
	if ( ! $start ) {
		return new WP_Error( 'spag_bad_start', 'Start date must be YYYY-MM-DD.' );
	}
	$end = $date( $b['end'] ?? '' );
	if ( $end && $end < $start ) {
		return new WP_Error( 'spag_bad_end', 'End date is before start date.' );
	}
	return array(
		'tier'  => $tier->slug,
		'start' => $start,
		'end'   => $end,
		'ref'   => sanitize_text_field( $b['ref'] ?? '' ),
		'note'  => sanitize_text_field( $b['note'] ?? '' ),
	);
}

/**
 * Replace all bookings of a sponsor.
 *
 * @param int   $sponsor_id Sponsor ID.
 * @param array $bookings   Bookings.
 * @return true|WP_Error
 */
function spag_set_bookings( $sponsor_id, $bookings ) {
	$clean = array();
	foreach ( (array) $bookings as $b ) {
		$b = spag_clean_booking( $b );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$clean[] = $b;
	}
	usort(
		$clean,
		function ( $a, $b ) {
			return strcmp( $a['start'], $b['start'] );
		}
	);
	update_post_meta( $sponsor_id, 'spag_bookings', $clean );
	spag_sync_sponsor( $sponsor_id );
	return true;
}

/**
 * Find the sponsor and index of a booking by its external reference.
 *
 * @param string $ref External reference.
 * @return array|null [ sponsor_id, index ]
 */
function spag_find_booking( $ref ) {
	if ( '' === (string) $ref ) {
		return null;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => 'spag_bookings',
					'value'   => '"' . $ref . '"',
					'compare' => 'LIKE',
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		foreach ( spag_get_bookings( $id ) as $i => $b ) {
			if ( $b['ref'] === $ref ) {
				return array( $id, $i );
			}
		}
	}
	return null;
}

/**
 * Add a booking. Idempotent: a booking with the same ref is updated instead.
 *
 * @param int   $sponsor_id Sponsor ID.
 * @param array $booking    tier, start, end, ref, note.
 * @return array|WP_Error The saved booking.
 */
function spag_add_booking( $sponsor_id, $booking ) {
	if ( 'spag_sponsor' !== get_post_type( $sponsor_id ) ) {
		return new WP_Error( 'spag_bad_sponsor', 'Sponsor not found.' );
	}
	$booking = spag_clean_booking( $booking );
	if ( is_wp_error( $booking ) ) {
		return $booking;
	}
	$bookings = spag_get_bookings( $sponsor_id );
	$found    = $booking['ref'] ? spag_find_booking( $booking['ref'] ) : null;
	if ( $found && (int) $found[0] === (int) $sponsor_id ) {
		$bookings[ $found[1] ] = $booking;
	} else {
		$bookings[] = $booking;
	}
	$saved = spag_set_bookings( $sponsor_id, $bookings );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}

	/**
	 * A booking was added or updated.
	 *
	 * @param int   $sponsor_id Sponsor ID.
	 * @param array $booking    Booking.
	 */
	do_action( $found ? 'spag_booking_updated' : 'spag_booking_added', $sponsor_id, $booking );
	return $booking;
}

/**
 * Move the end date of a booking (renewal).
 *
 * @param string $ref External reference.
 * @param string $end New end date, YYYY-MM-DD.
 * @return array|WP_Error
 */
function spag_extend_booking( $ref, $end ) {
	$found = spag_find_booking( $ref );
	if ( ! $found ) {
		return new WP_Error( 'spag_no_booking', 'Booking not found.' );
	}
	list( $sponsor_id, $i ) = $found;
	$bookings              = spag_get_bookings( $sponsor_id );
	$bookings[ $i ]['end'] = $end;
	$saved                 = spag_set_bookings( $sponsor_id, $bookings );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	$booking = spag_get_bookings( $sponsor_id )[ $i ];
	do_action( 'spag_booking_extended', $sponsor_id, $booking );
	return $booking;
}

/**
 * End a booking early (cancelled, refunded). Defaults to yesterday so it stops showing today.
 *
 * @param string $ref External reference.
 * @param string $end Last day, YYYY-MM-DD.
 * @return array|WP_Error
 */
function spag_end_booking( $ref, $end = '' ) {
	$found = spag_find_booking( $ref );
	if ( ! $found ) {
		return new WP_Error( 'spag_no_booking', 'Booking not found.' );
	}
	list( $sponsor_id, $i ) = $found;
	$bookings = spag_get_bookings( $sponsor_id );
	$end      = $end ? $end : wp_date( 'Y-m-d', strtotime( '-1 day' ) );
	if ( $end < $bookings[ $i ]['start'] ) {
		$end = $bookings[ $i ]['start'];
	}
	$bookings[ $i ]['end'] = $end;
	spag_set_bookings( $sponsor_id, $bookings );
	$booking = spag_get_bookings( $sponsor_id )[ $i ];
	do_action( 'spag_booking_ended', $sponsor_id, $booking );
	return $booking;
}

/**
 * Booking running on a date, highest tier wins if several overlap.
 *
 * @param int    $sponsor_id Sponsor ID.
 * @param string $date       YYYY-MM-DD, default today.
 * @return array|null
 */
function spag_current_booking( $sponsor_id, $date = '' ) {
	$date = $date ? $date : spag_today();
	$best = null;
	foreach ( spag_get_bookings( $sponsor_id ) as $b ) {
		if ( $b['start'] <= $date && ( '' === $b['end'] || $b['end'] >= $date ) ) {
			if ( ! $best || spag_tier_rank( $b['tier'] ) > spag_tier_rank( $best['tier'] ) ) {
				$best = $b;
			}
		}
	}
	return $best;
}

/**
 * Rank of a tier slug.
 *
 * @param string $slug Tier slug.
 * @return int
 */
function spag_tier_rank( $slug ) {
	static $cache = array();
	if ( ! isset( $cache[ $slug ] ) ) {
		$term           = get_term_by( 'slug', $slug, 'spag_tier' );
		$cache[ $slug ] = $term ? (int) get_term_meta( $term->term_id, 'spag_rank', true ) : 0;
	}
	return $cache[ $slug ];
}

/**
 * Is a sponsor showing on a date?
 *
 * @param int    $sponsor_id Sponsor ID.
 * @param string $date       YYYY-MM-DD.
 * @return bool
 */
function spag_is_active( $sponsor_id, $date = '' ) {
	$status = get_post_meta( $sponsor_id, 'spag_status', true );
	if ( 'hidden' === $status ) {
		return false;
	}
	if ( 'active' === $status ) {
		return true;
	}
	return (bool) spag_current_booking( $sponsor_id, $date );
}

/**
 * Tier a sponsor shows in right now: current booking, else the assigned tier.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return string Tier slug.
 */
function spag_sponsor_tier( $sponsor_id ) {
	$b = spag_current_booking( $sponsor_id );
	if ( $b ) {
		return $b['tier'];
	}
	$terms = wp_get_object_terms( $sponsor_id, 'spag_tier', array( 'fields' => 'slugs' ) );
	return $terms && ! is_wp_error( $terms ) ? $terms[0] : '';
}

/**
 * Highest tier slug a sponsor ever booked, else the assigned tier.
 *
 * @param int $sponsor_id Sponsor ID.
 * @return string
 */
function spag_sponsor_top_tier( $sponsor_id ) {
	$term = get_term( (int) get_post_meta( $sponsor_id, 'spag_top_tier', true ), 'spag_tier' );
	return $term && ! is_wp_error( $term ) ? $term->slug : spag_sponsor_tier( $sponsor_id );
}

/**
 * Keep the tier term and top tier meta in step with the bookings.
 *
 * @param int $sponsor_id Sponsor ID.
 */
function spag_sync_sponsor( $sponsor_id ) {
	$bookings = spag_get_bookings( $sponsor_id );
	if ( ! $bookings ) {
		return;
	}
	$top = '';
	foreach ( $bookings as $b ) {
		if ( '' === $top || spag_tier_rank( $b['tier'] ) > spag_tier_rank( $top ) ) {
			$top = $b['tier'];
		}
	}
	$current = spag_current_booking( $sponsor_id );
	$last    = end( $bookings );
	$tier    = $current ? $current['tier'] : $last['tier'];
	wp_set_object_terms( $sponsor_id, $tier, 'spag_tier' );
	$term = get_term_by( 'slug', $top, 'spag_tier' );
	update_post_meta( $sponsor_id, 'spag_top_tier', $term ? $term->term_id : 0 );
}

/**
 * Spots left in a tier for the period that contains a date.
 *
 * @param string $tier_slug Tier slug.
 * @param string $date      YYYY-MM-DD, default today.
 * @return array spots (0 = unlimited), booked, left, period_start, period_end.
 */
function spag_tier_availability( $tier_slug, $date = '' ) {
	$tier = get_term_by( 'slug', $tier_slug, 'spag_tier' );
	if ( ! $tier ) {
		return array();
	}
	$data  = spag_tier_data( $tier );
	$date  = $date ? $date : spag_today();
	$ts    = strtotime( $date );
	$start = 'year' === $data['period'] ? gmdate( 'Y-01-01', $ts ) : gmdate( 'Y-m-01', $ts );
	$end   = 'year' === $data['period'] ? gmdate( 'Y-12-31', $ts ) : gmdate( 'Y-m-t', $ts );

	$booked = 0;
	$ids    = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		foreach ( spag_get_bookings( $id ) as $b ) {
			if ( $b['tier'] === $tier_slug && $b['start'] <= $end && ( '' === $b['end'] || $b['end'] >= $start ) ) {
				++$booked;
				break;
			}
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
 * Once a day: move tier terms with the calendar and fire start/expiry actions.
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
		spag_sync_sponsor( $id );
		$now = spag_is_active( $id );
		$was = (bool) get_post_meta( $id, 'spag_was_active', true );
		if ( $now !== $was ) {
			update_post_meta( $id, 'spag_was_active', $now ? 1 : 0 );
			/**
			 * A sponsor started or stopped showing.
			 *
			 * @param int $id Sponsor ID.
			 */
			do_action( $now ? 'spag_sponsor_started' : 'spag_sponsor_expired', $id );
		}
	}
}

/**
 * Plain status label.
 *
 * @param int $id Sponsor ID.
 * @return string
 */
function spag_status_label( $id ) {
	$status = get_post_meta( $id, 'spag_status', true );
	if ( 'hidden' === $status ) {
		return __( 'Hidden', 'sponsorship-agent' );
	}
	if ( 'active' === $status ) {
		return __( 'Always active', 'sponsorship-agent' );
	}
	$b = spag_current_booking( $id );
	if ( $b ) {
		/* translators: %s: date */
		return $b['end'] ? sprintf( __( 'Active until %s', 'sponsorship-agent' ), date_i18n( get_option( 'date_format' ), strtotime( $b['end'] ) ) ) : __( 'Active, no end date', 'sponsorship-agent' );
	}
	foreach ( spag_get_bookings( $id ) as $bk ) {
		if ( $bk['start'] > spag_today() ) {
			/* translators: %s: date */
			return sprintf( __( 'Starts %s', 'sponsorship-agent' ), date_i18n( get_option( 'date_format' ), strtotime( $bk['start'] ) ) );
		}
	}
	return spag_get_bookings( $id ) ? __( 'Expired', 'sponsorship-agent' ) : __( 'No bookings', 'sponsorship-agent' );
}
