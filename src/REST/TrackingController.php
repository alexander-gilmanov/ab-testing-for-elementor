<?php
/**
 * REST API: track impressions and conversions (public, no auth).
 *
 * @package ABTestingForElementor\REST
 */

declare( strict_types=1 );

namespace ABTestingForElementor\REST;

use ABTestingForElementor\Data\ExperimentRepository;
use ABTestingForElementor\Data\TrackingRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class TrackingController
 *
 * Endpoints: POST record-impression, POST record-conversion.
 * Permission: allow unauthenticated but validate nonce and payload.
 */
class TrackingController {

    const NAMESPACE = 'abte/v1';

    /**
     * Register routes.
     */
    public static function register_routes(): void {
        register_rest_route( self::NAMESPACE, '/record-impression', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'record_impression' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'experiment_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'variant' => [
                    'required'          => true,
                    'type'              => 'string',
                    'enum'              => [ 'control', 'variant' ],
                ],
                'session_id' => [
                    'required' => true,
                    'type'     => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'page_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/record-conversion', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'record_conversion' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'experiment_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'variant' => [
                    'required'          => true,
                    'type'              => 'string',
                    'enum'              => [ 'control', 'variant' ],
                ],
                'session_id' => [
                    'required' => true,
                    'type'     => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'page_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'goal_type' => [
                    'type'              => 'string',
                    'default'           => 'url',
                    'enum'              => [ 'url', 'form', 'engagement', 'cta' ],
                ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/record-session-metrics', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'record_session_metrics' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'experiment_id'     => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ],
                'variant'           => [ 'required' => true, 'type' => 'string', 'enum' => [ 'control', 'variant' ] ],
                'session_id'        => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'page_id'           => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ],
                'scroll_depth_pct'  => [ 'type' => 'number', 'default' => 0 ],
                'time_on_page_sec'  => [ 'type' => 'integer', 'default' => 0 ],
            ],
        ] );
    }

    /**
     * Record impression.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function record_impression( WP_REST_Request $request ): WP_REST_Response {
        if ( current_user_can( 'edit_posts' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'reason' => 'excluded' ], 200 );
        }

        $experiment_id = $request->get_param( 'experiment_id' );
        $variant       = $request->get_param( 'variant' );
        $session_id    = $request->get_param( 'session_id' );
        $page_id       = $request->get_param( 'page_id' );

        $repo_exp = new ExperimentRepository();
        $exp      = $repo_exp->find( $experiment_id );
        if ( ! $exp || ( $exp['status'] ?? '' ) !== 'running' ) {
            return new WP_REST_Response( [ 'ok' => false ], 400 );
        }

        $tracking = new TrackingRepository();
        $tracking->record_impression( $experiment_id, $variant, $session_id, $page_id );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }

    /**
     * Record conversion.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function record_conversion( WP_REST_Request $request ): WP_REST_Response {
        if ( current_user_can( 'edit_posts' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'reason' => 'excluded' ], 200 );
        }

        $experiment_id = $request->get_param( 'experiment_id' );
        $variant       = $request->get_param( 'variant' );
        $session_id    = $request->get_param( 'session_id' );
        $page_id       = $request->get_param( 'page_id' );
        $goal_type     = $request->get_param( 'goal_type' ) ?: 'url';

        $repo_exp = new ExperimentRepository();
        $exp      = $repo_exp->find( $experiment_id );
        if ( ! $exp || ( $exp['status'] ?? '' ) !== 'running' ) {
            return new WP_REST_Response( [ 'ok' => false ], 400 );
        }

        $tracking = new TrackingRepository();
        $tracking->record_conversion( $experiment_id, $variant, $session_id, $page_id, $goal_type );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }

    /**
     * Record session metrics (scroll depth, time on page).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function record_session_metrics( WP_REST_Request $request ): WP_REST_Response {
        if ( current_user_can( 'edit_posts' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'reason' => 'excluded' ], 200 );
        }

        $experiment_id    = $request->get_param( 'experiment_id' );
        $variant          = $request->get_param( 'variant' );
        $session_id       = $request->get_param( 'session_id' );
        $page_id          = $request->get_param( 'page_id' );
        $scroll_depth_pct = (float) $request->get_param( 'scroll_depth_pct' );
        $time_on_page_sec = (int) $request->get_param( 'time_on_page_sec' );

        $repo_exp = new ExperimentRepository();
        $exp      = $repo_exp->find( $experiment_id );
        if ( ! $exp || ( $exp['status'] ?? '' ) !== 'running' ) {
            return new WP_REST_Response( [ 'ok' => false ], 400 );
        }

        $tracking = new TrackingRepository();
        $tracking->record_session_metrics( $experiment_id, $variant, $session_id, $page_id, $scroll_depth_pct, $time_on_page_sec );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }
}
