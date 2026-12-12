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
		'single_pages'    => 0,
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
