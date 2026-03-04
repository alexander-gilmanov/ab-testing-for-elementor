<?php
/**
 * Plugin Name:       A/B Testing for Elementor
 * Plugin URI:        https://alexandergilmanov.com/2026/03/03/a-b-testing-for-elementor/
 * Description:       Run split-test experiments on any Elementor page — measure what converts.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Melograno Venture Studio
 * Author URI:        https://melograno.io
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ab-testing-for-elementor
 * Domain Path:       /languages
 * Requires Plugins:  elementor
 *
 * @package ABTestingForElementor
 */

// Abort if called directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*--------------------------------------------------------------
 * Constants
 *-------------------------------------------------------------*/
define( 'ABTE_VERSION', '0.1.0' );
define( 'ABTE_PLUGIN_FILE', __FILE__ );
define( 'ABTE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ABTE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ABTE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/*--------------------------------------------------------------
 * Composer Autoloader
 *-------------------------------------------------------------*/
if ( file_exists( ABTE_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once ABTE_PLUGIN_DIR . 'vendor/autoload.php';
}

/*--------------------------------------------------------------
 * Activation / Deactivation
 * Load these classes explicitly so activation/deactivation work
 * even when vendor/ is missing (e.g. before running composer install).
 *-------------------------------------------------------------*/
require_once ABTE_PLUGIN_DIR . 'src/Data/ExperimentRepository.php';
require_once ABTE_PLUGIN_DIR . 'src/Data/TrackingRepository.php';
require_once ABTE_PLUGIN_DIR . 'src/Support/Activator.php';
require_once ABTE_PLUGIN_DIR . 'src/Support/Deactivator.php';
register_activation_hook( __FILE__, [ \ABTestingForElementor\Support\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \ABTestingForElementor\Support\Deactivator::class, 'deactivate' ] );

/*--------------------------------------------------------------
 * Cache-friendly A/B testing.
 *
 * Full-page tests use client-side variant assignment via a tiny
 * inline <script> in <head>.  The default (bare) URL always serves
 * the control and is fully cacheable.  Visitors assigned to the
 * variant are redirected to ?abte_var=1, which is cached separately.
 *
 * Section tests still need server-side assignment (both variants
 * live in one page), so we keep DONOTCACHEPAGE for those and purge
 * host caches via NoCachePages::refresh() when experiments change.
 *-------------------------------------------------------------*/

/**
 * When a control or variant page is deleted/trashed, clean up any related
 * experiments and tracking data so the admin UI and stats do not reference
 * non-existent pages.
 */
add_action(
	'before_delete_post',
	static function ( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}

		$repo_exp = new \ABTestingForElementor\Data\ExperimentRepository();
		$repo_trk = new \ABTestingForElementor\Data\TrackingRepository();

		global $wpdb;
		$table_exp = $repo_exp::table_name();

		// Find all experiments where this post is either control or variant page.
		$experiments = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$table_exp} WHERE page_id = %d OR variant_page_id = %d",
				$post_id,
				$post_id
			),
			ARRAY_A
		);

		if ( empty( $experiments ) ) {
			return;
		}

		$exp_ids = array_map(
			static function ( $row ) {
				return (int) ( $row['id'] ?? 0 );
			},
			$experiments
		);
		$exp_ids = array_filter( $exp_ids );
		if ( empty( $exp_ids ) ) {
			return;
		}

		$placeholders = implode( ',', array_fill( 0, count( $exp_ids ), '%d' ) );

		// Delete experiment rows.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"DELETE FROM {$table_exp} WHERE id IN ({$placeholders})",
				...$exp_ids
			)
		);

		// Delete tracking rows for those experiments.
		$tables_trk = [
			$repo_trk::table_impressions(),
			$repo_trk::table_conversions(),
			$repo_trk::table_session_metrics(),
		];

		foreach ( $tables_trk as $table ) {
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"DELETE FROM {$table} WHERE experiment_id IN ({$placeholders})",
					...$exp_ids
				)
			);
		}
	},
	10
);

/*--------------------------------------------------------------
 * Boot the plugin (requires Composer autoloader)
 *-------------------------------------------------------------*/
if ( file_exists( ABTE_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	add_action( 'plugins_loaded', static function () {
		\ABTestingForElementor\Plugin::instance();
	} );
} else {
	add_action( 'admin_notices', static function () {
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'plugins' ) === false ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>A/B Testing for Elementor:</strong> ';
		echo esc_html__( 'Run "composer install" in the plugin directory to finish setup.', 'ab-testing-for-elementor' );
		echo '</p></div>';
	} );
}
