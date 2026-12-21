<?php
/**
 * Plugin settings with defaults.
 *
 * @package SponsorMaestro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 *
 * @return array
 */
function spag_default_settings() {
	return array(
		'link_rel'        => array( 'sponsored', 'nofollow', 'noopener', 'noreferrer' ),
		'new_tab'         => 1,
		'exclude_expired' => 1,
		'template'        => 'grid',
		'sort'            => 'tier',
		'show_desc'       => 1,
		'max_logo_kb'     => 1024,
		'word_limit'      => 0,
		'page'            => 0,
		'slug'            => 'sponsors',
		'extra_link'      => 0,
		'extra_label'     => '',
		'reminder_days'   => 7,
		'reminder_to'     => '',
		'notify_changes'  => 1,
	);
}

/**
 * Get one setting, or all of them.
 *
 * @param string $key Setting key.
 * @return mixed
 */
function spag_setting( $key = '' ) {
	$settings = wp_parse_args( (array) get_option( 'spag_settings', array() ), spag_default_settings() );
	return $key ? ( $settings[ $key ] ?? null ) : $settings;
}

/**
 * URL base of sponsor pages: the chosen sponsors page's path (e.g. "whatever"
 * or "about/whatever"), else the typed base, else "sponsors".
 *
 * @return string
 */
function spag_page_base() {
	$page = (int) spag_setting( 'page' );
	if ( $page && 'page' === get_post_type( $page ) && 'trash' !== get_post_status( $page ) ) {
		$uri = get_page_uri( $page );
		if ( $uri ) {
			return $uri;
		}
	}
	return sanitize_title( spag_setting( 'slug' ) ) ?: 'sponsors';
}

/**
 * Label of the optional extra link field (e.g. "X profile"), or "" when the field is off.
 *
 * @return string
 */
function spag_extra_link_label() {
	if ( ! spag_setting( 'extra_link' ) ) {
		return '';
	}
	$label = trim( (string) spag_setting( 'extra_label' ) );
	return '' !== $label ? $label : __( 'Social profile', 'sponsor-maestro' );
}

/**
 * Clean a website address: https only, needs a real domain.
 *
 * @param string $url Address.
 * @return string
 */
function spag_clean_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
		$url = 'https://' . ltrim( $url, '/' );
	}
	$url  = esc_url_raw( preg_replace( '#^http://#i', 'https://', $url ), array( 'https' ) );
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	// Needs a real domain: "#", "javascript:..." or a bare word come back empty.
	return $url && false !== strpos( $host, '.' ) && filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
}

/**
 * Words in a description (HTML ignored).
 *
 * @param string $html Description.
 * @return int
 */
function spag_word_count( $html ) {
	$text = trim( wp_strip_all_tags( (string) $html ) );
	return '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
}

/**
 * Description word limit, 0 = none.
 *
 * @return int
 */
function spag_word_limit() {
	return (int) spag_setting( 'word_limit' );
}

/**
 * Largest logo a sponsor (or an import) may send, in bytes.
 *
 * @return int
 */
function spag_max_logo_bytes() {
	return max( 50, (int) spag_setting( 'max_logo_kb' ) ) * KB_IN_BYTES;
}

/**
 * Human size of the logo limit, e.g. "1 MB" or "500 KB".
 *
 * @return string
 */
function spag_max_logo_label() {
	$kb = (int) ( spag_max_logo_bytes() / KB_IN_BYTES );
	return 0 === $kb % 1024 ? ( $kb / 1024 ) . ' MB' : $kb . ' KB';
}

/**
 * Link rel options. "dofollow" means neither sponsored nor nofollow.
 *
 * @return array token => label
 */
function spag_rel_options() {
	return array(
		'dofollow'   => 'dofollow',
		'sponsored'  => 'sponsored',
		'nofollow'   => 'nofollow',
		'noopener'   => 'noopener',
		'noreferrer' => 'noreferrer',
	);
}

/**
 * Clean rel tokens. Dofollow wins over sponsored and nofollow; "dofollow" itself is dropped.
 *
 * @param array|string $tokens Tokens, array or space separated.
 * @return string[]
 */
function spag_clean_rel( $tokens ) {
	$tokens = is_array( $tokens ) ? $tokens : preg_split( '/\s+/', (string) $tokens );
	$tokens = array_values( array_intersect( array_keys( spag_rel_options() ), array_map( 'sanitize_key', $tokens ) ) );
	if ( in_array( 'dofollow', $tokens, true ) ) {
		$tokens = array_diff( $tokens, array( 'sponsored', 'nofollow' ) );
	}
	return array_values( array_diff( $tokens, array( 'dofollow' ) ) );
}

/**
 * Link rel and tab for a sponsor: its own override, else the site default.
 *
 * @param int $post_id Sponsor ID, 0 = site default.
 * @return array { rel: string, new_tab: bool }
 */
function spag_link_settings( $post_id = 0 ) {
	$rel     = spag_clean_rel( (array) spag_setting( 'link_rel' ) );
	$new_tab = (bool) spag_setting( 'new_tab' );
	if ( $post_id ) {
		$own = (string) get_post_meta( $post_id, 'spag_link_rel', true );
		if ( '' !== $own ) {
			$rel = spag_clean_rel( $own );
		}
		$tab = (string) get_post_meta( $post_id, 'spag_link_new_tab', true );
		if ( '' !== $tab ) {
			$new_tab = 'yes' === $tab;
		}
	}
	return array(
		'rel'     => implode( ' ', $rel ),
		'new_tab' => $new_tab,
	);
}

/**
 * Clean settings. Keys left out keep their current value, so partial updates work.
 *
 * @param array $in Raw settings.
 * @return array
 */
function spag_sanitize_settings( $in ) {
	$in  = (array) $in;
	$cur = spag_setting();
	$get = function ( $k ) use ( $in, $cur ) {
		return array_key_exists( $k, $in ) ? $in[ $k ] : $cur[ $k ];
	};
	$template = (string) $get( 'template' );
	$sort     = (string) $get( 'sort' );
	return array(
		'link_rel'        => spag_clean_rel( (array) $get( 'link_rel' ) ),
		'new_tab'         => empty( $get( 'new_tab' ) ) ? 0 : 1,
		'exclude_expired' => empty( $get( 'exclude_expired' ) ) ? 0 : 1,
		'show_desc'       => empty( $get( 'show_desc' ) ) ? 0 : 1,
		'max_logo_kb'     => max( 50, absint( $get( 'max_logo_kb' ) ) ),
		'word_limit'      => absint( $get( 'word_limit' ) ),
		'page'            => absint( $get( 'page' ) ),
		'slug'            => sanitize_title( (string) $get( 'slug' ) ) ? sanitize_title( (string) $get( 'slug' ) ) : 'sponsors',
		'template'        => array_key_exists( $template, spag_templates() ) ? $template : 'grid',
		'sort'            => in_array( $sort, array( 'tier', 'manual', 'name', 'random', 'newest' ), true ) ? $sort : 'tier',
		'extra_link'      => empty( $get( 'extra_link' ) ) ? 0 : 1,
		'extra_label'     => sanitize_text_field( (string) $get( 'extra_label' ) ),
		'reminder_days'   => min( 365, absint( $get( 'reminder_days' ) ) ),
		'reminder_to'     => is_email( (string) $get( 'reminder_to' ) ) ? sanitize_email( (string) $get( 'reminder_to' ) ) : '',
		'notify_changes'  => empty( $get( 'notify_changes' ) ) ? 0 : 1,
	);
}
