<?php
/**
 * Data access for impressions and conversions.
 *
 * @package ABTestingForElementor\Data
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Data;

/**
 * Class TrackingRepository
 */
class TrackingRepository {

    /**
     * Impressions table name.
     */
    public static function table_impressions(): string {
        global $wpdb;
        return $wpdb->prefix . 'abte_impressions';
    }

    /**
     * Conversions table name.
     */
    public static function table_conversions(): string {
        global $wpdb;
        return $wpdb->prefix . 'abte_conversions';
    }

    /**
     * Session metrics table (scroll depth, time on page per session).
     */
    public static function table_session_metrics(): string {
        global $wpdb;
        return $wpdb->prefix . 'abte_session_metrics';
    }

    /**
     * Record an impression.
     *
     * @param int    $experiment_id Experiment ID.
     * @param string $variant       'control' or 'variant'.
     * @param string $session_id   Session identifier.
     * @param int    $page_id      Page ID.
     * @return bool
     */
    public function record_impression( int $experiment_id, string $variant, string $session_id, int $page_id ): bool {
        global $wpdb;

        $variant = in_array( $variant, [ 'control', 'variant' ], true ) ? $variant : 'control';

        $result = $wpdb->insert(
            self::table_impressions(),
            [
                'experiment_id' => $experiment_id,
                'variant'       => $variant,
                'session_id'    => sanitize_text_field( $session_id ),
                'page_id'       => absint( $page_id ),
                'created_at'    => current_time( 'mysql', true ),
            ],
            [ '%d', '%s', '%s', '%d', '%s' ]
        );

        return false !== $result;
    }

    /**
     * Record a conversion.
     *
     * @param int    $experiment_id Experiment ID.
     * @param string $variant       'control' or 'variant'.
     * @param string $session_id   Session identifier.
     * @param int    $page_id      Page ID.
     * @param string $goal_type    url|form|engagement|cta.
     * @return bool
     */
    public function record_conversion( int $experiment_id, string $variant, string $session_id, int $page_id, string $goal_type = 'url' ): bool {
        global $wpdb;

        $variant   = in_array( $variant, [ 'control', 'variant' ], true ) ? $variant : 'control';
        $goal_type = in_array( $goal_type, [ 'url', 'form', 'engagement', 'cta' ], true ) ? $goal_type : 'url';

        $result = $wpdb->insert(
            self::table_conversions(),
            [
                'experiment_id' => $experiment_id,
                'variant'       => $variant,
                'session_id'    => sanitize_text_field( $session_id ),
                'page_id'       => absint( $page_id ),
                'goal_type'     => $goal_type,
                'created_at'    => current_time( 'mysql', true ),
            ],
            [ '%d', '%s', '%s', '%d', '%s', '%s' ]
        );

        return false !== $result;
    }

    /**
     * Record session metrics (scroll depth, time on page). Called on visibilitychange/pagehide.
     *
     * @param int    $experiment_id   Experiment ID.
     * @param string $variant         'control' or 'variant'.
     * @param string $session_id     Session identifier.
     * @param int    $page_id        Page ID.
     * @param float  $scroll_depth_pct 0-100.
     * @param int    $time_on_page_sec Seconds.
     * @return bool
     */
    public function record_session_metrics( int $experiment_id, string $variant, string $session_id, int $page_id, float $scroll_depth_pct, int $time_on_page_sec ): bool {
        global $wpdb;

        $variant = in_array( $variant, [ 'control', 'variant' ], true ) ? $variant : 'control';
        $scroll_depth_pct   = min( 100.0, max( 0.0, (float) $scroll_depth_pct ) );
        $time_on_page_sec   = max( 0, (int) $time_on_page_sec );

        $table = self::table_session_metrics();
        // Upsert: one row per session per experiment (update if exists).
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$table} WHERE experiment_id = %d AND variant = %s AND session_id = %s AND page_id = %d",
            $experiment_id,
            $variant,
            sanitize_text_field( $session_id ),
            $page_id
        ) );

        if ( $existing ) {
            $result = $wpdb->update(
                $table,
                [
                    'scroll_depth_pct'  => $scroll_depth_pct,
                    'time_on_page_sec'  => $time_on_page_sec,
                    'created_at'        => current_time( 'mysql', true ),
                ],
                [
                    'experiment_id' => $experiment_id,
                    'variant'       => $variant,
                    'session_id'    => sanitize_text_field( $session_id ),
                    'page_id'       => $page_id,
                ],
                [ '%f', '%d', '%s' ],
                [ '%d', '%s', '%s', '%d' ]
            );
        } else {
            $result = $wpdb->insert(
                $table,
                [
                    'experiment_id'     => $experiment_id,
                    'variant'           => $variant,
                    'session_id'        => sanitize_text_field( $session_id ),
                    'page_id'           => $page_id,
                    'scroll_depth_pct'  => $scroll_depth_pct,
                    'time_on_page_sec'  => $time_on_page_sec,
                    'created_at'        => current_time( 'mysql', true ),
                ],
                [ '%d', '%s', '%s', '%d', '%f', '%d', '%s' ]
            );
        }

        return false !== $result;
    }

    /**
     * Get stats for an experiment (impressions, conversions, avg scroll depth, avg time on page per variant).
     *
     * @param int $experiment_id Experiment ID.
     * @return array{control: array{impressions: int, conversions: int}, variant: array{impressions: int, conversions: int}}
     */
    public function get_stats( int $experiment_id ): array {
        global $wpdb;

        $impressions_table = self::table_impressions();
        $conversions_table = self::table_conversions();
        $experiment_id     = absint( $experiment_id );

        $stats = [
            'control' => [ 'impressions' => 0, 'conversions' => 0, 'avg_scroll_depth' => 0.0, 'avg_time_on_page' => 0 ],
            'variant' => [ 'impressions' => 0, 'conversions' => 0, 'avg_scroll_depth' => 0.0, 'avg_time_on_page' => 0 ],
        ];

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $impressions = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT variant, COUNT(*) as cnt FROM {$impressions_table} WHERE experiment_id = %d GROUP BY variant",
                $experiment_id
            ),
            ARRAY_A
        );

        foreach ( $impressions as $row ) {
            $v = $row['variant'] ?? 'control';
            if ( isset( $stats[ $v ] ) ) {
                $stats[ $v ]['impressions'] = (int) $row['cnt'];
            }
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $conversions = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT variant, COUNT(*) as cnt FROM {$conversions_table} WHERE experiment_id = %d GROUP BY variant",
                $experiment_id
            ),
            ARRAY_A
        );

        foreach ( $conversions as $row ) {
            $v = $row['variant'] ?? 'control';
            if ( isset( $stats[ $v ] ) ) {
                $stats[ $v ]['conversions'] = (int) $row['cnt'];
            }
        }

        $metrics_table = self::table_session_metrics();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $metrics = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT variant, AVG(scroll_depth_pct) as avg_scroll, AVG(time_on_page_sec) as avg_time FROM {$metrics_table} WHERE experiment_id = %d GROUP BY variant",
                $experiment_id
            ),
            ARRAY_A
        );

        foreach ( $metrics as $row ) {
            $v = $row['variant'] ?? 'control';
            if ( isset( $stats[ $v ] ) ) {
                $stats[ $v ]['avg_scroll_depth']  = round( (float) ( $row['avg_scroll'] ?? 0 ), 1 );
                $stats[ $v ]['avg_time_on_page']  = (int) round( (float) ( $row['avg_time'] ?? 0 ) );
            }
        }

        return $stats;
    }
}
