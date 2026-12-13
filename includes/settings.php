<?php
/**
 * Plugin settings with defaults.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 *
 * @return array
 */
function spag_default_settings() {
	return array(
		'same_tab'        => 0,
		'exclude_expired' => 1,
		'template'        => 'grid',
		'sort'            => 'tier',
		'show_desc'       => 1,
		'page'            => 0,
		'slug'            => 'sponsors',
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
