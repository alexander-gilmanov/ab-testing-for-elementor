<?php
/**
 * Plugin activation routines.
 *
 * @package ABTestingForElementor\Support
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Support;

use ABTestingForElementor\Data\ExperimentRepository;
use ABTestingForElementor\Data\TrackingRepository;

/**
 * Class Activator
 *
 * Runs on `register_activation_hook`.
 * Creates the custom database tables using dbDelta().
 *
 * @see https://developer.wordpress.org/plugins/creating-tables-with-plugins/
 */
class Activator {

    /** @var string Option key that stores the DB schema version. */
    const DB_VERSION_OPTION = 'abte_db_version';

    /** @var string Current schema version (bump when you change the schema). */
    const DB_VERSION = '2.1.0';

    /**
     * Activation callback.
     */
    public static function activate(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        self::create_tables();
        self::set_default_options();

        $installed = get_option( self::DB_VERSION_OPTION, '0' );
        if ( version_compare( $installed, self::DB_VERSION, '<' ) ) {
            update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
        }
    }

    /**
     * Create or update plugin tables via dbDelta.
     */
    private static function create_tables(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $experiments     = ExperimentRepository::table_name();
        $impressions      = TrackingRepository::table_impressions();
        $conversions      = TrackingRepository::table_conversions();
        $session_metrics  = TrackingRepository::table_session_metrics();

        // Experiments: type (section|full_page), variant_page_id, traffic_split, goal + element ids in config_json.
        $sql = "CREATE TABLE {$experiments} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL DEFAULT '',
            type varchar(20) NOT NULL DEFAULT 'full_page',
            status varchar(20) NOT NULL DEFAULT 'draft',
            page_id bigint(20) unsigned NOT NULL DEFAULT 0,
            variant_page_id bigint(20) unsigned NOT NULL DEFAULT 0,
            traffic_split smallint(5) unsigned NOT NULL DEFAULT 50,
            config_json longtext NOT NULL,
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY status (status),
            KEY page_id (page_id),
            KEY type (type),
            KEY status_page (status, page_id)
        ) {$charset_collate};";
        dbDelta( $sql );

        // Impressions: experiment_id, variant (control|variant), session_id, page_id.
        $sql = "CREATE TABLE {$impressions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            experiment_id bigint(20) unsigned NOT NULL,
            variant varchar(20) NOT NULL DEFAULT 'control',
            session_id varchar(191) NOT NULL DEFAULT '',
            page_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY experiment_id (experiment_id),
            KEY experiment_variant (experiment_id, variant)
        ) {$charset_collate};";
        dbDelta( $sql );

        // Conversions: experiment_id, variant, session_id, page_id, goal_type.
        $sql = "CREATE TABLE {$conversions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            experiment_id bigint(20) unsigned NOT NULL,
            variant varchar(20) NOT NULL DEFAULT 'control',
            session_id varchar(191) NOT NULL DEFAULT '',
            page_id bigint(20) unsigned NOT NULL DEFAULT 0,
            goal_type varchar(30) NOT NULL DEFAULT 'url',
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY experiment_id (experiment_id),
            KEY experiment_variant (experiment_id, variant)
        ) {$charset_collate};";
        dbDelta( $sql );

        // Session metrics: scroll depth and time on page per session (for reporting averages).
        $sql = "CREATE TABLE {$session_metrics} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            experiment_id bigint(20) unsigned NOT NULL,
            variant varchar(20) NOT NULL DEFAULT 'control',
            session_id varchar(191) NOT NULL DEFAULT '',
            page_id bigint(20) unsigned NOT NULL DEFAULT 0,
            scroll_depth_pct decimal(5,2) NOT NULL DEFAULT 0,
            time_on_page_sec int unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY experiment_id (experiment_id),
            KEY experiment_variant (experiment_id, variant)
        ) {$charset_collate};";
        dbDelta( $sql );
    }

    /**
     * Set any default plugin options.
     */
    private static function set_default_options(): void {
        $defaults = [
            'traffic_split_default' => 50,
            'email_notifications'   => true,
            'losing_page_behaviour' => 'trash',
        ];
        $current = get_option( 'abte_settings', [] );
        update_option( 'abte_settings', array_merge( $defaults, is_array( $current ) ? $current : [] ) );
    }
}
