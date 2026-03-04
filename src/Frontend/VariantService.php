<?php
/**
 * Variant assignment (server-side, session-based).
 *
 * @package ABTestingForElementor\Frontend
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Frontend;

use ABTestingForElementor\Data\ExperimentRepository;

/**
 * Class VariantService
 *
 * Assigns control or variant per session. Uses PHP session (PHPSESSID).
 */
class VariantService {

    /** Session key for variant assignment per experiment. */
    const SESSION_KEY = 'abte_variants';

    /** Cookie name prefix for variant (fallback when session unavailable). */
    const COOKIE_PREFIX = 'abte_v';

    /**
     * Ensure PHP session is started (only on frontend when needed).
     */
    public static function ensure_session(): void {
        if ( session_status() === PHP_SESSION_NONE && ! headers_sent() ) {
            session_start();
        }
    }

    /**
     * Get or assign variant for an experiment (control or variant).
     * Uses cookie first (so it works without session), then session, then random assignment.
     *
     * @param array $experiment Row from abte_experiments (id, traffic_split).
     * @return string 'control' or 'variant'
     */
    public static function get_or_assign_variant( array $experiment ): string {
        $id = (int) ( $experiment['id'] ?? 0 );
        if ( $id <= 0 ) {
            return 'control';
        }

        $cookie_name = self::COOKIE_PREFIX . $id;
        $assign      = '';

        if ( isset( $_COOKIE[ $cookie_name ] ) && in_array( $_COOKIE[ $cookie_name ], [ 'control', 'variant' ], true ) ) {
            $assign = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );
        }

        if ( $assign === '' ) {
            self::ensure_session();
            if ( isset( $_SESSION[ self::SESSION_KEY ][ $id ] ) ) {
                $v = $_SESSION[ self::SESSION_KEY ][ $id ];
                $assign = ( $v === 'variant' || $v === 'control' ) ? $v : '';
            }
        }

        if ( $assign === '' ) {
            $split = 50;
            foreach ( [ 'traffic_split', 'traffic_split_pct' ] as $key ) {
                if ( isset( $experiment[ $key ] ) && $experiment[ $key ] !== '' ) {
                    $split = (int) $experiment[ $key ];
                    break;
                }
            }
            $split = min( 100, max( 0, $split ) );
            if ( $split <= 0 ) {
                $split = 50;
            }
            $assign = ( mt_rand( 1, 100 ) <= $split ) ? 'variant' : 'control';
        }

        self::ensure_session();
        if ( ! isset( $_SESSION[ self::SESSION_KEY ] ) || ! is_array( $_SESSION[ self::SESSION_KEY ] ) ) {
            $_SESSION[ self::SESSION_KEY ] = [];
        }
        $_SESSION[ self::SESSION_KEY ][ $id ] = $assign;

        // Used for section tests only (full-page tests use client-side assignment).
        if ( ! headers_sent() ) {
            $path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
            $domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
            setcookie( $cookie_name, $assign, time() + ( 30 * DAY_IN_SECONDS ), $path, $domain, is_ssl(), false );
        }

        return $assign;
    }

    /**
     * Get current variant for experiment from session (no new assignment).
     *
     * @param int $experiment_id Experiment ID.
     * @return string 'control' or 'variant', or '' if not set.
     */
    public static function get_current_variant( int $experiment_id ): string {
        self::ensure_session();

        $v = $_SESSION[ self::SESSION_KEY ][ $experiment_id ] ?? '';
        return ( $v === 'variant' || $v === 'control' ) ? $v : '';
    }
}
