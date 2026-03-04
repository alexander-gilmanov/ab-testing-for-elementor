<?php
/**
 * Plugin bootstrap (singleton).
 *
 * @package ABTestingForElementor
 */

declare( strict_types=1 );

namespace ABTestingForElementor;

use ABTestingForElementor\Admin\Menu;
use ABTestingForElementor\Elementor\Integration;
use ABTestingForElementor\Frontend\FrontendVariant;
use ABTestingForElementor\REST\ExperimentsController;
use ABTestingForElementor\REST\TrackingController;

/**
 * Class Plugin
 *
 * Central orchestrator — registers admin UI, Elementor integration, REST, frontend variant.
 */
final class Plugin {

    /** @var string Minimum Elementor version we support. */
    const MIN_ELEMENTOR_VERSION = '3.18.0';

    /** @var self|null */
    private static ?self $instance = null;

    /**
     * Singleton accessor.
     */
    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor — hooks everything.
     */
    private function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );

        if ( is_admin() ) {
            ( new Menu() )->register();
        }

        if ( ! is_admin() ) {
            FrontendVariant::register();
        }

        $this->maybe_init_elementor();
    }

    /**
     * Register REST API routes.
     */
    public function register_rest_routes(): void {
        TrackingController::register_routes();
        ExperimentsController::register_routes();
    }

    /**
     * Conditionally initialise Elementor integration.
     */
    private function maybe_init_elementor(): void {
        // Elementor not active at all.
        if ( ! did_action( 'elementor/loaded' ) ) {
            add_action( 'admin_notices', [ $this, 'admin_notice_elementor_missing' ] );
            return;
        }

        // Elementor version too low.
        if ( ! version_compare( ELEMENTOR_VERSION, self::MIN_ELEMENTOR_VERSION, '>=' ) ) {
            add_action( 'admin_notices', [ $this, 'admin_notice_elementor_version' ] );
            return;
        }

        // All good — boot the integration on elementor/init.
        add_action( 'elementor/init', static function () {
            Integration::instance();
        } );
    }

    /*--------------------------------------------------------------
     * Admin notices
     *-------------------------------------------------------------*/

    /**
     * Notice: Elementor not installed / active.
     */
    public function admin_notice_elementor_missing(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
            esc_html__(
                'A/B Testing for Elementor requires the Elementor plugin to be installed and activated for full functionality. The admin dashboard is still accessible.',
                'ab-testing-for-elementor'
            )
        );
    }

    /**
     * Notice: Elementor version too low.
     */
    public function admin_notice_elementor_version(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
            sprintf(
                /* translators: %s: Minimum Elementor version */
                esc_html__(
                    'A/B Testing for Elementor requires Elementor %s or later. Please update Elementor.',
                    'ab-testing-for-elementor'
                ),
                esc_html( self::MIN_ELEMENTOR_VERSION )
            )
        );
    }
}
