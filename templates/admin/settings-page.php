<?php
/**
 * Template: Settings page.
 *
 * @var array $settings Plugin settings.
 * @var string $menu_slug Admin menu slug.
 *
 * @package ABTestingForElementor\Admin\Pages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="wrap abte-admin-wrap">
    <div class="abte-admin-panel">
        <h1 class="abte-admin-title"><?php esc_html_e( 'A/B Testing Settings', 'ab-testing-for-elementor' ); ?></h1>
        <p class="abte-admin-subtitle"><?php esc_html_e( 'Defaults and behaviour for new experiments.', 'ab-testing-for-elementor' ); ?></p>

    <form method="post" action="">
        <?php wp_nonce_field( 'abte_settings', 'abte_settings_nonce' ); ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Default traffic split', 'ab-testing-for-elementor' ); ?></th>
                <td>
                    <input type="number" name="traffic_split_default" value="<?php echo esc_attr( (string) ( $settings['traffic_split_default'] ?? 50 ) ); ?>" min="0" max="100" /> %
                    <p class="description"><?php esc_html_e( 'Percentage of traffic to Variant B (0–100). Default 50.', 'ab-testing-for-elementor' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Email notifications', 'ab-testing-for-elementor' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="email_notifications" value="1" <?php checked( ! empty( $settings['email_notifications'] ) ); ?> />
                        <?php esc_html_e( 'Send email when a test reaches significance or when auto-winner is applied.', 'ab-testing-for-elementor' ); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Losing page on test end', 'ab-testing-for-elementor' ); ?></th>
                <td>
                    <select name="losing_page_behaviour">
                        <option value="trash" <?php selected( ( $settings['losing_page_behaviour'] ?? 'trash' ) === 'trash' ); ?>><?php esc_html_e( 'Move to Trash', 'ab-testing-for-elementor' ); ?></option>
                        <option value="delete" <?php selected( ( $settings['losing_page_behaviour'] ?? '' ) === 'delete' ); ?>><?php esc_html_e( 'Delete permanently', 'ab-testing-for-elementor' ); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e( 'For full-page tests: what to do with the losing variant page.', 'ab-testing-for-elementor' ); ?></p>
                </td>
            </tr>
        </table>

        <?php submit_button( __( 'Save settings', 'ab-testing-for-elementor' ), 'primary', 'submit', false ); ?>
    </form>
    </div>
</div>
