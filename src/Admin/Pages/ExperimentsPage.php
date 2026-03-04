<?php
/**
 * Experiments list admin page.
 *
 * @package ABTestingForElementor\Admin\Pages
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Admin\Pages;

use ABTestingForElementor\Admin\Menu;
use ABTestingForElementor\Admin\Tables\ExperimentsTable;
use ABTestingForElementor\Data\ExperimentRepository;
use ABTestingForElementor\Frontend\ActiveExperimentCache;
use ABTestingForElementor\Frontend\NoCachePages;

/**
 * Class ExperimentsPage
 *
 * Renders the "Experiments" screen in WP-Admin.
 */
class ExperimentsPage {

    /**
     * Run on load-{page_hook}: process apply_winner/delete/start/stop and redirect before any output.
     * Prevents "headers already sent" when redirecting.
     */
    public static function maybe_redirect_after_action(): void {
        $action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore
        if ( $action !== '' && $action !== '-1' && in_array( $action, [ 'delete', 'start', 'stop', 'apply_winner', 'create_full_page' ], true ) ) {
            self::handle_actions();
            return;
        }
    }

    /**
     * Process any form actions, then render the page.
     */
    public static function render(): void {

        if ( ! current_user_can( Menu::CAPABILITY ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'ab-testing-for-elementor' ) );
        }

        $action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore
        $id    = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;

        if ( $action === 'results' && $id > 0 ) {
            self::render_single_results( $id );
            return;
        }

        if ( $action === 'new' ) {
            self::render_new_experiment();
            return;
        }

        $table   = new ExperimentsTable();
        $table->prepare_items();
        $menu_slug = Menu::MENU_SLUG;
        include ABTE_PLUGIN_DIR . 'templates/admin/experiments-page.php';
    }

    /**
     * Handle row/bulk actions (nonce-verified).
     */
    private static function handle_actions(): void {
        $action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore
        if ( $action === '' || $action === '-1' ) {
            return;
        }

        if ( ! wp_verify_nonce( isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '', 'abte_action' ) &&
             ! wp_verify_nonce( isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '', 'bulk-experiments' ) ) {
            if ( in_array( $action, [ 'delete', 'start', 'stop', 'apply_winner' ], true ) ) {
                wp_die( esc_html__( 'Security check failed.', 'ab-testing-for-elementor' ) );
            }
        }

        // Handle create_full_page early (before output) to avoid header warnings.
        if ( $action === 'create_full_page' && isset( $_POST['abte_create_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['abte_create_nonce'] ) ), 'abte_create' ) ) {
            self::handle_create_full_page();
            return;
        }

        $repo = new ExperimentRepository();
        $ids  = [];
        if ( ! empty( $_REQUEST['experiment_ids'] ) && is_array( $_REQUEST['experiment_ids'] ) ) { // phpcs:ignore
            $ids = array_map( 'absint', wp_unslash( $_REQUEST['experiment_ids'] ) ); // phpcs:ignore
        }
        $single_id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
        if ( $single_id > 0 ) {
            $ids[] = $single_id;
        }

        $all_purge_ids = [];
        foreach ( $ids as $experiment_id ) {
            $exp = $repo->find( $experiment_id );
            if ( ! $exp ) {
                continue;
            }
            $page_id = (int) $exp['page_id'];
            $variant_page_id = (int) ( $exp['variant_page_id'] ?? 0 );
            $all_purge_ids[] = $page_id;
            if ( $variant_page_id ) {
                $all_purge_ids[] = $variant_page_id;
            }

            switch ( $action ) {
                case 'delete':
                    $repo->delete( $experiment_id );
                    ActiveExperimentCache::invalidate_experiment_pages( $page_id, $variant_page_id );
                    break;
                case 'start':
                    $repo->update( $experiment_id, [ 'status' => 'running' ] );
                    ActiveExperimentCache::invalidate_experiment_pages( $page_id, $variant_page_id );
                    break;
                case 'stop':
                case 'pause':
                    $repo->update( $experiment_id, [ 'status' => 'paused' ] );
                    ActiveExperimentCache::invalidate_experiment_pages( $page_id, $variant_page_id );
                    break;
                case 'apply_winner':
                    $winner = isset( $_REQUEST['winner'] ) && $_REQUEST['winner'] === 'control' ? 'control' : 'variant'; // phpcs:ignore
                    $apply = new \ABTestingForElementor\Admin\ApplyWinner( $repo );
                    $apply->apply( $experiment_id, $winner );
                    ActiveExperimentCache::invalidate_experiment_pages( $page_id, $variant_page_id );
                    break;
            }
        }

        NoCachePages::refresh( array_unique( array_filter( $all_purge_ids ) ) );
        wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::MENU_SLUG ) );
        exit;
    }

    /**
     * Render "New experiment" form (select page, create full-page test).
     */
    private static function render_new_experiment(): void {
        $pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'meta_query'     => [ [ 'key' => '_elementor_edit_mode', 'value' => 'builder' ] ],
        ] );
        // Exclude pages that already participate in a running full-page experiment (as control or variant).
        $repo        = new ExperimentRepository();
        $filtered    = [];
        foreach ( $pages as $p ) {
            $running = $repo->find_running_full_page_for_page( (int) $p->ID );
            if ( $running ) {
                continue;
            }
            $filtered[] = $p;
        }
        $pages = $filtered;
        $goal_pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );
        $menu_slug = Menu::MENU_SLUG;
        include ABTE_PLUGIN_DIR . 'templates/admin/new-experiment.php';
    }

    /**
     * Create full-page experiment (duplicate page, create experiment record).
     */
    private static function handle_create_full_page(): void {
        $page_id = isset( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0;
        if ( ! $page_id ) {
            wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::MENU_SLUG . '&action=new&error=no_page' ) );
            exit;
        }
        $post = get_post( $page_id );
        if ( ! $post ) {
            wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::MENU_SLUG . '&action=new&error=invalid' ) );
            exit;
        }
        $name = isset( $_POST['experiment_name'] ) ? sanitize_text_field( wp_unslash( $_POST['experiment_name'] ) ) : '';
        if ( $name === '' ) {
            $name = sprintf( __( 'A/B Test: %s', 'ab-testing-for-elementor' ), $post->post_title );
        }

        $goal_type = isset( $_POST['goal_type'] ) && in_array( $_POST['goal_type'], [ 'url', 'form', 'engagement', 'cta' ], true ) ? sanitize_text_field( wp_unslash( $_POST['goal_type'] ) ) : 'url';
        $goal_url = '';
        if ( $goal_type === 'url' ) {
            $goal_page_id = isset( $_POST['goal_page_id'] ) ? absint( $_POST['goal_page_id'] ) : 0;
            if ( $goal_page_id && get_post( $goal_page_id ) ) {
                $goal_url = (string) get_permalink( $goal_page_id );
            }
            if ( $goal_url === '' && ! empty( $_POST['goal_url'] ) ) {
                $goal_url = esc_url_raw( wp_unslash( $_POST['goal_url'] ) );
            }
            // Require at least a goal page or explicit URL for URL goals.
            if ( $goal_url === '' ) {
                wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::MENU_SLUG . '&action=new&error=no_goal_page' ) );
                exit;
            }
        }
        $config = [
            'goal_type'           => $goal_type,
            'goal_url'            => $goal_url,
            'goal_form_selector'  => $goal_type === 'form' && ! empty( $_POST['goal_form_selector'] ) ? sanitize_text_field( wp_unslash( $_POST['goal_form_selector'] ) ) : '',
            'goal_scroll_pct'     => $goal_type === 'engagement' && isset( $_POST['goal_scroll_pct'] ) ? min( 100, max( 1, (int) $_POST['goal_scroll_pct'] ) ) : 75,
            'goal_time_sec'       => $goal_type === 'engagement' && isset( $_POST['goal_time_sec'] ) ? min( 3600, max( 1, (int) $_POST['goal_time_sec'] ) ) : 30,
        ];

        $variant_post = [
            'post_title'   => $post->post_title . ' (Variant B)',
            'post_content' => $post->post_content,
            'post_status'  => 'draft',
            'post_type'    => $post->post_type,
            'post_author'  => $post->post_author,
        ];
        $variant_id = wp_insert_post( $variant_post );
        if ( is_wp_error( $variant_id ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::MENU_SLUG . '&action=new&error=create_failed' ) );
            exit;
        }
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

        // Ensure the variant is treated as an Elementor document and not plain HTML.
        $elementor_data = get_post_meta( $page_id, '_elementor_data', true );
        if ( is_string( $elementor_data ) && $elementor_data !== '' ) {
            update_post_meta( $variant_id, '_elementor_data', $elementor_data );
            $edit_mode = get_post_meta( $page_id, '_elementor_edit_mode', true );
            update_post_meta( $variant_id, '_elementor_edit_mode', $edit_mode ?: 'builder' );
            $template_type = get_post_meta( $page_id, '_elementor_template_type', true );
            if ( is_string( $template_type ) && $template_type !== '' ) {
                update_post_meta( $variant_id, '_elementor_template_type', $template_type );
            }
            wp_update_post(
                [
                    'ID'           => $variant_id,
                    'post_content' => '',
                ]
            );
        }

        update_post_meta( $variant_id, '_yoast_wpseo_meta_robots_noindex', '1' );
        $traffic = (int) \ABTestingForElementor\Settings::get( 'traffic_split_default', 50 );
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
        // After creating from the Experiments screen, open the variant in Elementor so the user can edit it.
        $elementor_edit_url = admin_url( 'post.php?post=' . $variant_id . '&action=elementor' );
        wp_safe_redirect( $elementor_edit_url );
        exit;
    }

    /**
     * Render single experiment results view.
     *
     * @param int $id Experiment ID.
     */
    private static function render_single_results( int $id ): void {
        $repo = new ExperimentRepository();
        $exp  = $repo->find( $id );
        if ( ! $exp ) {
            wp_die( esc_html__( 'Experiment not found.', 'ab-testing-for-elementor' ) );
        }
        $tracking = new \ABTestingForElementor\Data\TrackingRepository();
        $stats    = $tracking->get_stats( $id );
        $menu_slug = Menu::MENU_SLUG;
        include ABTE_PLUGIN_DIR . 'templates/admin/experiment-results.php';
    }
}
