<?php
/**
 * Import tiers and sponsors from a JSON file.
 *
 * Format: { "tiers": [ { slug, name, rank, logo_width, spots, period, logo_shape } ],
 *           "sponsors": [ same fields as the save-sponsors ability ] }
 * Sponsors match by id, else exact name, so importing the same file twice updates
 * instead of duplicating.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'edit.php?post_type=spag_sponsor', __( 'Import sponsors', 'sponsorship-agent' ), __( 'Import', 'sponsorship-agent' ), 'manage_options', 'spag-import', 'spag_import_page' );
	},
	20
);

/**
 * Import screen.
 */
function spag_import_page() {
	$report = get_transient( 'spag_import_' . get_current_user_id() );
	delete_transient( 'spag_import_' . get_current_user_id() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Import sponsors', 'sponsorship-agent' ); ?></h1>
		<?php if ( $report ) : ?>
			<div class="notice notice-<?php echo empty( $report['errors'] ) ? 'success' : 'warning'; ?>">
				<p><?php echo esc_html( $report['summary'] ); ?></p>
				<?php if ( ! empty( $report['errors'] ) ) : ?>
					<ul style="list-style:disc;margin-left:20px">
						<?php foreach ( $report['errors'] as $e ) : ?>
							<li><?php echo esc_html( $e ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Upload a JSON file with "tiers" and "sponsors". Sponsors are matched by ID, else by exact name, so the same file can be imported again to update them.', 'sponsorship-agent' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="spag_import">
			<?php wp_nonce_field( 'spag_import' ); ?>
			<p><input type="file" name="spag_file" accept=".json,application/json" required></p>
			<?php submit_button( __( 'Import', 'sponsorship-agent' ) ); ?>
		</form>
	</div>
	<?php
}

add_action( 'admin_post_spag_import', 'spag_handle_import' );

/**
 * Run an uploaded import.
 */
function spag_handle_import() {
	check_admin_referer( 'spag_import' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to import sponsors.', 'sponsorship-agent' ) );
	}
	$tmp  = isset( $_FILES['spag_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['spag_file']['tmp_name'] ) ) : '';
	$data = null;
	if ( $tmp && is_uploaded_file( $tmp ) && filesize( $tmp ) <= 5 * MB_IN_BYTES ) {
		$data = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded file.
	}
	$report = is_array( $data ) ? spag_import( $data ) : array(
		'summary' => __( 'The file is not valid JSON (or is larger than 5 MB). Nothing was imported.', 'sponsorship-agent' ),
		'errors'  => array(),
	);
	set_transient( 'spag_import_' . get_current_user_id(), $report, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'edit.php?post_type=spag_sponsor&page=spag-import' ) );
	exit;
}

/**
 * Import tiers and sponsors.
 *
 * @param array $data Decoded file.
 * @return array summary, errors.
 */
function spag_import( $data ) {
	$errors = array();
	$tiers  = 0;
	foreach ( (array) ( $data['tiers'] ?? array() ) as $t ) {
		$slug = sanitize_title( $t['slug'] ?? ( $t['name'] ?? '' ) );
		if ( '' === $slug ) {
			continue;
		}
		$term = get_term_by( 'slug', $slug, 'spag_tier' );
		$id   = $term ? $term->term_id : 0;
		if ( ! $id ) {
			$new = wp_insert_term( sanitize_text_field( $t['name'] ?? $slug ), 'spag_tier', array( 'slug' => $slug ) );
			if ( is_wp_error( $new ) ) {
				$errors[] = $slug . ': ' . $new->get_error_message();
				continue;
			}
			$id = $new['term_id'];
		}
		foreach ( array( 'rank', 'logo_width', 'spots' ) as $k ) {
			if ( isset( $t[ $k ] ) ) {
				update_term_meta( $id, 'spag_' . $k, absint( $t[ $k ] ) );
			}
		}
		if ( isset( $t['period'] ) ) {
			update_term_meta( $id, 'spag_period', 'year' === $t['period'] ? 'year' : 'month' );
		}
		if ( isset( $t['logo_shape'] ) ) {
			update_term_meta( $id, 'spag_logo_shape', sanitize_key( $t['logo_shape'] ) );
		}
		++$tiers;
	}

	$sponsors = array_values( array_filter( (array) ( $data['sponsors'] ?? array() ), 'is_array' ) );
	$saved    = 0;
	if ( $sponsors ) {
		if ( ! function_exists( 'spag_ability_save_sponsors' ) ) {
			require_once SPAG_DIR . 'includes/abilities.php';
		}
		$result = spag_ability_save_sponsors( array( 'sponsors' => $sponsors ) );
		foreach ( $result['saved'] as $row ) {
			if ( ! empty( $row['error'] ) ) {
				$errors[] = $row['name'] . ': ' . $row['error'];
				continue;
			}
			++$saved;
			foreach ( $row['errors'] ?? array() as $e ) {
				$errors[] = $row['name'] . ': ' . $e;
			}
		}
	}

	return array(
		/* translators: 1: tiers, 2: sponsors */
		'summary' => sprintf( __( 'Imported %1$d tiers and %2$d sponsors.', 'sponsorship-agent' ), $tiers, $saved ),
		'errors'  => $errors,
	);
}
