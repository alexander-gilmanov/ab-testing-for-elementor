<?php
/**
 * Plugin settings page.
 *
 * @package ABTestingForElementor\Admin\Pages
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Admin\Pages;

use ABTestingForElementor\Admin\Menu;
use ABTestingForElementor\Settings;

/**
 * Class SettingsPage
 */
class SettingsPage {

    /**
     * Render settings page and handle save.
     */
    public static function render(): void {
        if ( ! current_user_can( Menu::CAPABILITY ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'ab-testing-for-elementor' ) );
        }

        if ( isset( $_POST['abte_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['abte_settings_nonce'] ) ), 'abte_settings' ) ) {
            $traffic = isset( $_POST['traffic_split_default'] ) ? min( 100, max( 0, (int) $_POST['traffic_split_default'] ) ) : 50;
            $email  = isset( $_POST['email_notifications'] );
            $losing = isset( $_POST['losing_page_behaviour'] ) && $_POST['losing_page_behaviour'] === 'delete' ? 'delete' : 'trash';
            Settings::update( [
                'traffic_split_default' => $traffic,
                'email_notifications'   => $email,
                'losing_page_behaviour' => $losing,
            ] );
            echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'ab-testing-for-elementor' ) . '</p></div>';
        }

        $settings = Settings::get_all();
        $menu_slug = Menu::MENU_SLUG;
        include ABTE_PLUGIN_DIR . 'templates/admin/settings-page.php';
    }
}
