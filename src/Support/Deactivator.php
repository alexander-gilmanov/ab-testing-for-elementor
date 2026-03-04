<?php
/**
 * Plugin deactivation routines.
 *
 * @package ABTestingForElementor\Support
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Support;

/**
 * Class Deactivator
 *
 * Runs on `register_deactivation_hook`.
 * We intentionally do NOT drop tables or delete data here.
 * Data cleanup happens only in uninstall.php.
 */
class Deactivator {

    /**
     * Deactivation callback.
     */
    public static function deactivate(): void {
        // Clear any scheduled cron events owned by this plugin.
        wp_clear_scheduled_hook( 'abte_daily_cleanup' );

        // Flush rewrite rules if we registered any (future-proofing).
        flush_rewrite_rules();
    }
}
