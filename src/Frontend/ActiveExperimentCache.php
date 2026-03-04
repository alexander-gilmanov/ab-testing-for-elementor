<?php
/**
 * Transient cache for active experiment per page (avoid DB on every request).
 *
 * @package ABTestingForElementor\Frontend
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Frontend;

use ABTestingForElementor\Data\ExperimentRepository;

/**
 * Class ActiveExperimentCache
 */
class ActiveExperimentCache {

    const TRANSIENT_PREFIX = 'abte_page_';
    const TTL             = 300; // 5 minutes

    /**
     * Get running experiment for a page (from cache or DB).
     *
     * @param int $page_id Post ID.
     * @return array|null Experiment row or null.
     */
    public static function get_for_page( int $page_id ): ?array {
        $page_id = absint( $page_id );
        if ( ! $page_id ) {
            return null;
        }

        $key = self::TRANSIENT_PREFIX . $page_id;
        $cached = get_transient( $key );
        if ( is_array( $cached ) && ! empty( $cached['id'] ) ) {
            return $cached;
        }

        $repo = new ExperimentRepository();
        $experiments = $repo->find_running_for_page( $page_id );
        $experiment = $experiments[0] ?? null;

        if ( $experiment ) {
            set_transient( $key, $experiment, self::TTL );
        }

        return $experiment;
    }

    /**
     * Invalidate cache for a page (call when experiment started/stopped/updated).
     *
     * @param int $page_id Post ID.
     */
    public static function invalidate( int $page_id ): void {
        delete_transient( self::TRANSIENT_PREFIX . absint( $page_id ) );
    }

    /**
     * Invalidate for both control and variant page.
     *
     * @param int $page_id       Control page ID.
     * @param int $variant_page_id Variant page ID (0 for section test).
     */
    public static function invalidate_experiment_pages( int $page_id, int $variant_page_id = 0 ): void {
        self::invalidate( $page_id );
        if ( $variant_page_id > 0 ) {
            self::invalidate( $variant_page_id );
        }
    }
}
