<?php
/**
 * Admin menu registration.
 *
 * @package ABTestingForElementor\Admin
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Admin;

use ABTestingForElementor\Admin\Pages\ExperimentsPage;
use ABTestingForElementor\Admin\Pages\SettingsPage;

/**
 * Class Menu
 *
 * Registers the top-level admin menu and any sub-pages.
 */
class Menu {

    /** @var string Capability required for all plugin admin pages. */
    const CAPABILITY = 'manage_options';

    /** @var string Top-level menu slug. */
    const MENU_SLUG = 'ab-testing-for-elementor';

    /** @var string Settings submenu slug. */
    const SETTINGS_SLUG = 'abte-settings';

    /**
     * Hook into admin_menu.
     */
    public function register(): void {
        add_action( 'admin_menu', [ $this, 'add_menu_pages' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
    }

    /**
     * Register admin menu pages.
     */
    public function add_menu_pages(): void {

        $hook = add_menu_page(
            __( 'A/B Tests for Elementor', 'ab-testing-for-elementor' ),
            __( 'A/B Tests for Elementor', 'ab-testing-for-elementor' ),
            self::CAPABILITY,
            self::MENU_SLUG,
            [ ExperimentsPage::class, 'render' ],
            'dashicons-chart-bar',
            58
        );

        if ( $hook ) {
            add_action( 'load-' . $hook, [ ExperimentsPage::class, 'maybe_redirect_after_action' ], 5 );
        }

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Experiments', 'ab-testing-for-elementor' ),
            __( 'Experiments', 'ab-testing-for-elementor' ),
            self::CAPABILITY,
            self::MENU_SLUG,
            [ ExperimentsPage::class, 'render' ]
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Settings', 'ab-testing-for-elementor' ),
            __( 'Settings', 'ab-testing-for-elementor' ),
            self::CAPABILITY,
            self::SETTINGS_SLUG,
            [ SettingsPage::class, 'render' ]
        );
    }

    /**
     * Enqueue CSS/JS on our own admin screens only.
     *
     * @param string $hook_suffix The current admin page hook suffix.
     */
    public function enqueue_admin_assets( string $hook_suffix ): void {
        // Only load on our pages.
        if ( false === strpos( $hook_suffix, self::MENU_SLUG ) && false === strpos( $hook_suffix, self::SETTINGS_SLUG ) ) {
            return;
        }

        wp_enqueue_style(
            'abte-admin',
            ABTE_PLUGIN_URL . 'assets/css/admin.css',
            [],
            ABTE_VERSION
        );

        wp_enqueue_script(
            'abte-admin',
            ABTE_PLUGIN_URL . 'assets/js/admin.js',
            [ 'jquery' ],
            ABTE_VERSION,
            true
        );
    }
}
