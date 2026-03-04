<?php
/**
 * REST API: experiment stats, start, stop, apply winner (admin).
 *
 * @package ABTestingForElementor\REST
 */

declare( strict_types=1 );

namespace ABTestingForElementor\REST;

use ABTestingForElementor\Admin\Menu;
use ABTestingForElementor\Data\ExperimentRepository;
use ABTestingForElementor\Data\TrackingRepository;
use ABTestingForElementor\Elementor\DocumentHelper;
use ABTestingForElementor\Frontend\ActiveExperimentCache;
use ABTestingForElementor\Frontend\NoCachePages;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class ExperimentsController
 */
class ExperimentsController {

    const NAMESPACE = 'abte/v1';

    /**
     * Register routes.
     */
    public static function register_routes(): void {
        register_rest_route( self::NAMESPACE, '/experiments/(?P<id>\d+)/stats', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ __CLASS__, 'get_stats' ],
            'permission_callback' => [ __CLASS__, 'check_admin' ],
            'args'                => [ 'id' => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ] ],
        ] );

        register_rest_route( self::NAMESPACE, '/experiments/(?P<id>\d+)/start', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'start' ],
            'permission_callback' => [ __CLASS__, 'check_admin' ],
            'args'                => [ 'id' => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ] ],
        ] );

        register_rest_route( self::NAMESPACE, '/experiments/(?P<id>\d+)/stop', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'stop' ],
            'permission_callback' => [ __CLASS__, 'check_admin' ],
            'args'                => [ 'id' => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ] ],
        ] );

        register_rest_route( self::NAMESPACE, '/experiments/create-full-page', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'create_full_page' ],
            'permission_callback' => [ __CLASS__, 'check_admin' ],
            'args'                => [
                'page_id'              => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ],
                'name'                 => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'goal_type'            => [ 'type' => 'string', 'enum' => [ 'url', 'form', 'engagement', 'cta' ], 'default' => 'url' ],
                'goal_page_id'         => [ 'type' => 'integer', 'sanitize_callback' => 'absint' ],
                'goal_url'             => [ 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ],
                'goal_form_selector'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'goal_scroll_pct'      => [ 'type' => 'integer', 'default' => 75 ],
                'goal_time_sec'        => [ 'type' => 'integer', 'default' => 30 ],
                'traffic_split'        => [ 'type' => 'integer', 'default' => 50 ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/experiments/create-section', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'create_section' ],
            'permission_callback' => [ __CLASS__, 'check_admin' ],
            'args'                => [
                'page_id'             => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ],
                'control_element_id' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'name'               => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/experiments/(?P<id>\d+)/apply-winner', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'apply_winner' ],
            'permission_callback' => [ __CLASS__, 'check_admin' ],
            'args'                => [
                'id'      => [ 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ],
                'winner'  => [ 'required' => true, 'type' => 'string', 'enum' => [ 'control', 'variant' ] ],
            ],
        ] );
    }

    public static function check_admin( WP_REST_Request $request ): bool {
        return current_user_can( Menu::CAPABILITY );
    }

    /**
     * Create full-page experiment: duplicate page as draft (variant B), set noindex, create experiment.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function create_full_page( WP_REST_Request $request ): WP_REST_Response {
        $page_id = $request->get_param( 'page_id' );
        $name    = $request->get_param( 'name' ) ?: sprintf( __( 'A/B Test: %s', 'ab-testing-for-elementor' ), get_the_title( $page_id ) );

        $post = get_post( $page_id );
        if ( ! $post || $post->post_type === 'revision' ) {
            return new WP_REST_Response( [ 'error' => 'invalid_page' ], 400 );
        }

        $variant_post = [
            'post_title'   => $post->post_title . ' (Variant B)',
            'post_content' => $post->post_content,
            'post_status'  => 'draft',
            'post_type'    => $post->post_type,
            'post_author'  => $post->post_author,
        ];
        $variant_id = wp_insert_post( $variant_post );
        if ( is_wp_error( $variant_id ) ) {
            return new WP_REST_Response( [ 'error' => 'create_failed' ], 500 );
        }

        // Copy all Elementor-related post meta so layout, CSS, and structure are preserved.
        global $wpdb;
        $meta_list = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
                $page_id,
                $wpdb->esc_like( '_elementor_' ) . '%'
            ),
            ARRAY_A
        );
        foreach ( $meta_list as $row ) {
            update_post_meta( $variant_id, $row['meta_key'], maybe_unserialize( $row['meta_value'] ) );
        }

        // Ensure the variant is treated as an Elementor document: copy core Elementor meta explicitly
        // and clear post_content so Elementor does not try to import the rendered HTML as a single widget.
        $elementor_data = get_post_meta( $page_id, '_elementor_data', true );
        if ( is_string( $elementor_data ) && $elementor_data !== '' ) {
            update_post_meta( $variant_id, '_elementor_data', $elementor_data );
            $edit_mode = get_post_meta( $page_id, '_elementor_edit_mode', true );
            update_post_meta( $variant_id, '_elementor_edit_mode', $edit_mode ?: 'builder' );
            $template_type = get_post_meta( $page_id, '_elementor_template_type', true );
            if ( is_string( $template_type ) && $template_type !== '' ) {
                update_post_meta( $variant_id, '_elementor_template_type', $template_type );
            }
            // Clear content; Elementor will render from _elementor_data.
            wp_update_post(
                [
                    'ID'           => $variant_id,
                    'post_content' => '',
                ]
            );
        }

        update_post_meta( $variant_id, '_yoast_wpseo_meta_robots_noindex', '1' );

        $traffic = (int) $request->get_param( 'traffic_split' );
        if ( $traffic <= 0 || $traffic > 100 ) {
            $traffic = (int) \ABTestingForElementor\Settings::get( 'traffic_split_default', 50 );
        }
        $traffic = min( 100, max( 0, $traffic ) );

        $goal_type = $request->get_param( 'goal_type' );
        if ( ! in_array( $goal_type, [ 'url', 'form', 'engagement', 'cta' ], true ) ) {
            $goal_type = 'url';
        }
        $goal_url = '';
        if ( $goal_type === 'url' ) {
            $goal_page_id = $request->get_param( 'goal_page_id' );
            if ( $goal_page_id && get_post( $goal_page_id ) ) {
                $goal_url = (string) get_permalink( $goal_page_id );
            }
            if ( $goal_url === '' ) {
                $goal_url = $request->get_param( 'goal_url' ) ?: '';
            }
        }
        $config = [
            'goal_type'           => $goal_type,
            'goal_url'            => $goal_url,
            'goal_form_selector'  => $goal_type === 'form' ? ( $request->get_param( 'goal_form_selector' ) ?: '' ) : '',
            'goal_scroll_pct'     => min( 100, max( 1, (int) $request->get_param( 'goal_scroll_pct' ) ?: 75 ) ),
            'goal_time_sec'       => min( 3600, max( 1, (int) $request->get_param( 'goal_time_sec' ) ?: 30 ) ),
        ];
        $repo   = new ExperimentRepository();
        $exp_id = $repo->create( [
            'name'            => $name,
            'type'            => 'full_page',
            'status'          => 'draft',
            'page_id'         => $page_id,
            'variant_page_id' => $variant_id,
            'traffic_split'   => $traffic,
            'config_json'     => $config,
        ] );

        if ( ! $exp_id ) {
            return new WP_REST_Response( [ 'error' => 'create_failed' ], 500 );
        }

        $elementor_edit_url = admin_url( 'post.php?post=' . $variant_id . '&action=elementor' );

        return new WP_REST_Response( [
            'ok'                => true,
            'experiment_id'     => $exp_id,
            'variant_page_id'   => $variant_id,
            'edit_variant_url'  => $elementor_edit_url,
        ], 200 );
    }

    /**
     * Create section experiment: duplicate section in document, create experiment record.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function create_section( WP_REST_Request $request ): WP_REST_Response {
        $page_id             = $request->get_param( 'page_id' );
        $control_element_id  = $request->get_param( 'control_element_id' );
        $name                = $request->get_param( 'name' ) ?: sprintf( __( 'Section A/B Test: %s', 'ab-testing-for-elementor' ), get_the_title( $page_id ) );

        $post = get_post( $page_id );
        if ( ! $post ) {
            return new WP_REST_Response( [ 'error' => 'invalid_page' ], 400 );
        }

        $data = get_post_meta( $page_id, '_elementor_data', true );
        if ( ! is_string( $data ) ) {
            return new WP_REST_Response( [ 'error' => 'no_elementor_data' ], 400 );
        }
        $content = json_decode( $data, true );
        if ( ! is_array( $content ) ) {
            return new WP_REST_Response( [ 'error' => 'invalid_data' ], 400 );
        }

        $result = DocumentHelper::duplicate_element_in_content( $content, $control_element_id );
        if ( $result['variant_element_id'] === null ) {
            return new WP_REST_Response( [ 'error' => 'element_not_found' ], 400 );
        }

        update_post_meta( $page_id, '_elementor_data', wp_json_encode( $result['content'] ) );

        $traffic = (int) \ABTestingForElementor\Settings::get( 'traffic_split_default', 50 );
        $config  = [
            'control_element_id' => $control_element_id,
            'variant_element_id' => $result['variant_element_id'],
            'goal_type'          => 'engagement',
            'goal_scroll_pct'    => 75,
            'goal_time_sec'      => 30,
        ];

        $repo   = new ExperimentRepository();
        $exp_id = $repo->create( [
            'name'            => $name,
            'type'            => 'section',
            'status'          => 'draft',
            'page_id'         => $page_id,
            'variant_page_id' => 0,
            'traffic_split'   => $traffic,
            'config_json'     => $config,
        ] );

        if ( ! $exp_id ) {
            return new WP_REST_Response( [ 'error' => 'create_failed' ], 500 );
        }

        ActiveExperimentCache::invalidate( $page_id );

        return new WP_REST_Response( [
            'ok'                 => true,
            'experiment_id'      => $exp_id,
            'variant_element_id' => $result['variant_element_id'],
        ], 200 );
    }

    /**
     * GET stats for experiment (impressions, conversions, rates).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function get_stats( WP_REST_Request $request ): WP_REST_Response {
        $id = $request->get_param( 'id' );
        $repo_exp = new ExperimentRepository();
        $exp = $repo_exp->find( $id );
        if ( ! $exp ) {
            return new WP_REST_Response( [ 'error' => 'not_found' ], 404 );
        }

        $tracking = new TrackingRepository();
        $stats = $tracking->get_stats( $id );

        $control_imp = $stats['control']['impressions'] ?? 0;
        $control_conv = $stats['control']['conversions'] ?? 0;
        $variant_imp  = $stats['variant']['impressions'] ?? 0;
        $variant_conv = $stats['variant']['conversions'] ?? 0;

        $control_rate = $control_imp > 0 ? round( 100 * $control_conv / $control_imp, 2 ) : 0;
        $variant_rate = $variant_imp > 0 ? round( 100 * $variant_conv / $variant_imp, 2 ) : 0;

        // Simple significance: both cells have at least 30 and rate difference > 0.
        $significant = ( $control_imp >= 30 && $variant_imp >= 30 ) && ( abs( $control_rate - $variant_rate ) > 0 );

        $control_avg_scroll = $stats['control']['avg_scroll_depth'] ?? 0;
        $control_avg_time   = $stats['control']['avg_time_on_page'] ?? 0;
        $variant_avg_scroll = $stats['variant']['avg_scroll_depth'] ?? 0;
        $variant_avg_time   = $stats['variant']['avg_time_on_page'] ?? 0;

        return new WP_REST_Response( [
            'experiment_id' => $id,
            'status'        => $exp['status'] ?? 'draft',
            'control'       => [
                'impressions'     => $control_imp,
                'conversions'     => $control_conv,
                'rate'            => $control_rate,
                'avg_scroll_depth' => $control_avg_scroll,
                'avg_time_on_page' => $control_avg_time,
            ],
            'variant'       => [
                'impressions'     => $variant_imp,
                'conversions'     => $variant_conv,
                'rate'            => $variant_rate,
                'avg_scroll_depth' => $variant_avg_scroll,
                'avg_time_on_page' => $variant_avg_time,
            ],
            'significant'   => $significant,
        ], 200 );
    }

    /**
     * Start experiment (status -> running).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function start( WP_REST_Request $request ): WP_REST_Response {
        $id = $request->get_param( 'id' );
        $repo = new ExperimentRepository();
        $exp = $repo->find( $id );
        if ( ! $exp ) {
            return new WP_REST_Response( [ 'error' => 'not_found' ], 404 );
        }
        $repo->update( $id, [ 'status' => 'running' ] );
        ActiveExperimentCache::invalidate_experiment_pages(
            (int) $exp['page_id'],
            (int) ( $exp['variant_page_id'] ?? 0 )
        );

        $purge_ids = array_filter( [
            (int) $exp['page_id'],
            (int) ( $exp['variant_page_id'] ?? 0 ),
        ] );
        NoCachePages::refresh( $purge_ids );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }

    /**
     * Stop experiment (status -> paused).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function stop( WP_REST_Request $request ): WP_REST_Response {
        $id = $request->get_param( 'id' );
        $repo = new ExperimentRepository();
        $exp = $repo->find( $id );
        if ( ! $exp ) {
            return new WP_REST_Response( [ 'error' => 'not_found' ], 404 );
        }
        $repo->update( $id, [ 'status' => 'paused' ] );
        ActiveExperimentCache::invalidate_experiment_pages(
            (int) $exp['page_id'],
            (int) ( $exp['variant_page_id'] ?? 0 )
        );

        $purge_ids = array_filter( [
            (int) $exp['page_id'],
            (int) ( $exp['variant_page_id'] ?? 0 ),
        ] );
        NoCachePages::refresh( $purge_ids );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }

    /**
     * Apply winner: section test = remove loser section and badge; full page = import winner into original, trash loser.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function apply_winner( WP_REST_Request $request ): WP_REST_Response {
        $id     = $request->get_param( 'id' );
        $winner = $request->get_param( 'winner' );

        $repo = new ExperimentRepository();
        $exp  = $repo->find( $id );
        if ( ! $exp ) {
            return new WP_REST_Response( [ 'error' => 'not_found' ], 404 );
        }

        $apply = new \ABTestingForElementor\Admin\ApplyWinner( $repo );
        $err   = $apply->apply( $id, $winner );
        if ( $err ) {
            return new WP_REST_Response( [ 'error' => $err ], 400 );
        }

        ActiveExperimentCache::invalidate_experiment_pages(
            (int) $exp['page_id'],
            (int) ( $exp['variant_page_id'] ?? 0 )
        );

        $purge_ids = array_filter( [
            (int) $exp['page_id'],
            (int) ( $exp['variant_page_id'] ?? 0 ),
        ] );
        NoCachePages::refresh( $purge_ids );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }
}
