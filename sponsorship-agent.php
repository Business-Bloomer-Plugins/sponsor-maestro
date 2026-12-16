<?php
/**
 * Plugin Name:       Sponsorship Agent – Sponsor Wall, Tiers & Bookings, Ready for AI
 * Plugin URI:        https://wordpress.org/plugins/sponsorship-agent/
 * Description:       Manage sponsors over time: tiers, start and end dates, limited spots and sponsor history. Show them with a sponsor wall block, shortcode or copy/paste email HTML. Ships with abilities and hooks so AI agents and store plugins can add and renew sponsors.
 * Version:           0.9.10
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Business Bloomer
 * Author URI:        https://www.businessbloomer.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sponsorship-agent
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

define( 'SPAG_VERSION', '0.9.10' );
define( 'SPAG_FILE', __FILE__ );
define( 'SPAG_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPAG_URL', plugin_dir_url( __FILE__ ) );

require_once SPAG_DIR . 'includes/settings.php';
require_once SPAG_DIR . 'includes/post-type.php';
require_once SPAG_DIR . 'includes/dates.php';
require_once SPAG_DIR . 'includes/wall.php';
require_once SPAG_DIR . 'includes/query-loop.php';
require_once SPAG_DIR . 'includes/sponsor-form.php';
if ( function_exists( 'wp_register_ability' ) ) {
	require_once SPAG_DIR . 'includes/abilities.php';
}

if ( is_admin() ) {
	require_once SPAG_DIR . 'includes/admin.php';
	require_once SPAG_DIR . 'includes/import.php';
}

register_activation_hook( __FILE__, 'spag_activate' );

/**
 * Register content and create default tiers on first activation.
 */
function spag_activate() {
	spag_register_content();
	if ( ! get_terms( array( 'taxonomy' => 'spag_tier', 'hide_empty' => false, 'fields' => 'ids' ) ) ) {
		$defaults = array(
			array( 'Gold', 3, 280, 1 ),
			array( 'Silver', 2, 200, 4 ),
			array( 'Bronze', 1, 140, 0 ),
		);
		foreach ( $defaults as $tier ) {
			$term = wp_insert_term( $tier[0], 'spag_tier' );
			if ( ! is_wp_error( $term ) ) {
				update_term_meta( $term['term_id'], 'spag_rank', $tier[1] );
				update_term_meta( $term['term_id'], 'spag_logo_width', $tier[2] );
				update_term_meta( $term['term_id'], 'spag_spots', $tier[3] );
				update_term_meta( $term['term_id'], 'spag_period', 'month' );
			}
		}
	}
	flush_rewrite_rules();
}

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'spag_daily' );
	}
);
