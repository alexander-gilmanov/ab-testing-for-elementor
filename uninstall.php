<?php
/**
 * Fired when the plugin is uninstalled (deleted).
 *
 * This is the ONLY place we drop tables and remove options.
 * Deactivation does NOT remove data — uninstall does.
 *
 * @package ABTestingForElementor
 * @see     https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/
 */

// Abort if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

/*--------------------------------------------------------------
 * 1. Drop custom tables.
 *-------------------------------------------------------------*/
$prefix = $wpdb->prefix;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$prefix}abte_session_metrics" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$prefix}abte_conversions" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$prefix}abte_impressions" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$prefix}abte_experiments" );

/*--------------------------------------------------------------
 * 2. Remove options.
 *-------------------------------------------------------------*/
delete_option( 'abte_db_version' );
delete_option( 'abte_settings' );

/*--------------------------------------------------------------
 * 3. Remove any user meta owned by this plugin.
 *-------------------------------------------------------------*/
// delete_metadata( 'user', 0, 'abte_dismissed_notices', '', true );

/*--------------------------------------------------------------
 * 4. Clear transients.
 *-------------------------------------------------------------*/
// delete_transient( 'abte_cache_key' );
