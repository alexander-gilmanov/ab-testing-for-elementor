<?php
/**
 * Data access layer for experiments.
 *
 * ARCHITECTURE DECISION — Custom Table vs. Custom Post Type
 * ──────────────────────────────────────────────────────────
 * We use a **custom table** (`{prefix}abte_experiments`) because:
 *
 *  1. Experiments have a rigid, well-defined schema (name, status, page_id,
 *     traffic_split, goal configuration). A custom table lets us enforce types
 *     and add proper indexes — impossible with the EAV-like wp_postmeta.
 *
 *  2. The frontend variant-routing logic needs fast, single-query reads by
 *     page_id + status. A purpose-built index beats meta_query any day.
 *
 *  3. Experiments are not "content" — they don't need revisions, author
 *     attribution, comments, or the REST API endpoints a CPT brings.
 *
 *  4. We avoid polluting wp_posts / wp_postmeta with high-write tracking data
 *     that will grow over time (impressions, conversions).
 *
 * Trade-offs accepted:
 *  - We own the migration lifecycle (dbDelta in Activator).
 *  - We must build the admin list table ourselves (WP_List_Table — done).
 *  - No free REST API; we'll add a slim REST controller later if needed.
 *
 * @package ABTestingForElementor\Data
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Data;

/**
 * Class ExperimentRepository
 *
 * CRUD operations for the abte_experiments table via $wpdb.
 */
class ExperimentRepository {

    /**
     * Full table name (with prefix).
     */
    public static function table_name(): string {
        global $wpdb;
        return $wpdb->prefix . 'abte_experiments';
    }

    /*--------------------------------------------------------------
     * CREATE
     *-------------------------------------------------------------*/

    /**
     * Insert a new experiment.
     *
     * @param array $data {
     *     @type string $name            Experiment name.
     *     @type string $type            section|full_page.
     *     @type string $status          draft|running|paused|completed.
     *     @type int    $page_id         Control page ID.
     *     @type int    $variant_page_id Variant B page ID (full_page only).
     *     @type int    $traffic_split   0-100, % to variant.
     *     @type string $config_json     JSON for goal and section element ids.
     * }
     * @return int|false Inserted row ID or false on failure.
     */
    public function create( array $data ) {
        global $wpdb;

        $defaults = [
            'name'            => '',
            'type'            => 'full_page',
            'status'          => 'draft',
            'page_id'         => 0,
            'variant_page_id' => 0,
            'traffic_split'   => 50,
            'config_json'     => '{}',
            'created_at'      => current_time( 'mysql', true ),
            'updated_at'      => current_time( 'mysql', true ),
        ];

        $data = wp_parse_args( $data, $defaults );

        $config = is_string( $data['config_json'] ) ? $data['config_json'] : wp_json_encode( $data['config_json'] );
        if ( is_array( $data['config_json'] ) ) {
            $config = wp_json_encode( $data['config_json'] );
        }

        $inserted = $wpdb->insert(
            self::table_name(),
            [
                'name'            => sanitize_text_field( $data['name'] ),
                'type'            => in_array( $data['type'], [ 'section', 'full_page' ], true ) ? $data['type'] : 'full_page',
                'status'          => sanitize_key( $data['status'] ),
                'page_id'         => absint( $data['page_id'] ),
                'variant_page_id' => absint( $data['variant_page_id'] ),
                'traffic_split'   => min( 100, max( 0, (int) $data['traffic_split'] ) ),
                'config_json'     => $config,
                'created_at'      => $data['created_at'],
                'updated_at'      => $data['updated_at'],
            ],
            [ '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' ]
        );

        return false !== $inserted ? (int) $wpdb->insert_id : false;
    }

    /*--------------------------------------------------------------
     * READ
     *-------------------------------------------------------------*/

    /**
     * Find a single experiment by ID.
     *
     * @param int $id Experiment ID.
     * @return array|null Associative array or null.
     */
    public function find( int $id ): ?array {
        global $wpdb;
        $table = self::table_name();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

        return is_array( $row ) ? $row : null;
    }

    /**
     * List experiments (paginated, sortable, searchable).
     *
     * @param int    $limit   Number of rows.
     * @param int    $offset  Offset.
     * @param string $orderby Column name (already validated in caller).
     * @param string $order   ASC|DESC.
     * @param string $search  Search term for name LIKE.
     * @return array<int, array>
     */
    public function find_all( int $limit = 20, int $offset = 0, string $orderby = 'created_at', string $order = 'DESC', string $search = '' ): array {
        global $wpdb;
        $table = self::table_name();

        // Whitelist orderby to prevent SQL injection.
        $allowed_orderby = [ 'name', 'status', 'type', 'created_at' ];
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
            $orderby = 'created_at';
        }
        $order = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';

        $where = '';
        if ( '' !== $search ) {
            $like  = '%' . $wpdb->esc_like( $search ) . '%';
            $where = $wpdb->prepare( 'WHERE name LIKE %s', $like );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Count all experiments (optionally filtered by search).
     *
     * @param string $search Search term.
     * @return int
     */
    public function count_all( string $search = '' ): int {
        global $wpdb;
        $table = self::table_name();

        $where = '';
        if ( '' !== $search ) {
            $like  = '%' . $wpdb->esc_like( $search ) . '%';
            $where = $wpdb->prepare( 'WHERE name LIKE %s', $like );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
    }

    /**
     * Find active experiments for a specific page.
     *
     * @param int $page_id WordPress page ID.
     * @return array<int, array>
     */
    public function find_running_for_page( int $page_id ): array {
        global $wpdb;
        $table = self::table_name();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE page_id = %d AND status = %s ORDER BY created_at DESC",
                $page_id,
                'running'
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Find a single running full-page experiment where the given page is control or variant.
     *
     * @param int $page_id WordPress page ID (control or variant).
     * @return array|null Experiment row or null.
     */
    public function find_running_full_page_for_page( int $page_id ): ?array {
        global $wpdb;
        $table = self::table_name();
        $page_id = absint( $page_id );
        if ( ! $page_id ) {
            return null;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE status = %s AND type = %s AND (page_id = %d OR variant_page_id = %d) ORDER BY created_at DESC LIMIT 1",
                'running',
                'full_page',
                $page_id,
                $page_id
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Find the latest full-page experiment for a page (any status).
     *
     * Used in the Elementor editor to:
     * - Show "Start experiment" on the variant when the experiment is still a draft/paused.
     * - Show "See A/B test results" when the experiment is running or completed.
     *
     * @param int $page_id WordPress page ID (control or variant).
     * @return array|null Experiment row or null.
     */
    public function find_full_page_for_page( int $page_id ): ?array {
        global $wpdb;
        $table   = self::table_name();
        $page_id = absint( $page_id );
        if ( ! $page_id ) {
            return null;
        }

        // Exclude completed experiments so that, after defining a winner,
        // the editor can offer to create a brand new experiment again.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE type = %s AND status != %s AND (page_id = %d OR variant_page_id = %d) ORDER BY created_at DESC LIMIT 1",
                'full_page',
                'completed',
                $page_id,
                $page_id
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Find running full-page experiments whose URL goal matches the given URL (e.g. thank-you page).
     * Used to load tracking on the goal page so landing there records a conversion.
     *
     * @param string $url Canonical URL of the current page (e.g. get_permalink).
     * @return array<int, array>
     */
    public function find_running_full_pages_by_goal_url( string $url ): array {
        global $wpdb;
        $table = self::table_name();
        $url   = trim( $url );
        if ( $url === '' ) {
            return [];
        }
        $normalized = rtrim( $url, '/' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE status = %s AND type = %s ORDER BY created_at DESC",
                'running',
                'full_page'
            ),
            ARRAY_A
        );
        if ( ! is_array( $rows ) ) {
            return [];
        }
        $out = [];
        foreach ( $rows as $row ) {
            $config = is_string( $row['config_json'] ?? '' ) ? json_decode( $row['config_json'], true ) : [];
            if ( ! is_array( $config ) || ( $config['goal_type'] ?? '' ) !== 'url' ) {
                continue;
            }
            $goal_url = isset( $config['goal_url'] ) ? trim( (string) $config['goal_url'] ) : '';
            if ( $goal_url === '' ) {
                continue;
            }
            $goal_normalized = rtrim( $goal_url, '/' );
            if ( $goal_normalized === $normalized || $goal_url === $url ) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /*--------------------------------------------------------------
     * UPDATE
     *-------------------------------------------------------------*/

    /**
     * Update an experiment.
     *
     * @param int   $id   Experiment ID.
     * @param array $data Columns to update (name, type, status, page_id, variant_page_id, traffic_split, config_json).
     * @return bool
     */
    public function update( int $id, array $data ): bool {
        global $wpdb;

        $allowed = [ 'name', 'type', 'status', 'page_id', 'variant_page_id', 'traffic_split', 'config_json', 'updated_at' ];
        $data    = array_intersect_key( $data, array_flip( $allowed ) );
        $data['updated_at'] = current_time( 'mysql', true );

        if ( isset( $data['config_json'] ) && is_array( $data['config_json'] ) ) {
            $data['config_json'] = wp_json_encode( $data['config_json'] );
        }

        $formats = [];
        foreach ( $data as $key => $value ) {
            $formats[] = in_array( $key, [ 'page_id', 'variant_page_id', 'traffic_split' ], true ) ? '%d' : '%s';
        }

        $updated = $wpdb->update(
            self::table_name(),
            $data,
            [ 'id' => $id ],
            $formats,
            [ '%d' ]
        );

        return false !== $updated;
    }

    /*--------------------------------------------------------------
     * DELETE
     *-------------------------------------------------------------*/

    /**
     * Delete an experiment by ID.
     *
     * @param int $id Experiment ID.
     * @return bool
     */
    public function delete( int $id ): bool {
        global $wpdb;
        return false !== $wpdb->delete( self::table_name(), [ 'id' => $id ], [ '%d' ] );
    }
}
