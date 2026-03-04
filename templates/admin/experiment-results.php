<?php
/**
 * Template: Single experiment results.
 *
 * @var array $exp    Experiment row.
 * @var array $stats  Stats from TrackingRepository::get_stats().
 * @var string $menu_slug Menu slug.
 *
 * @package ABTestingForElementor\Admin\Pages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$control = $stats['control'] ?? [ 'impressions' => 0, 'conversions' => 0 ];
$variant = $stats['variant'] ?? [ 'impressions' => 0, 'conversions' => 0 ];
$c_rate = $control['impressions'] > 0 ? round( 100 * $control['conversions'] / $control['impressions'], 2 ) : 0;
$v_rate = $variant['impressions'] > 0 ? round( 100 * $variant['conversions'] / $variant['impressions'], 2 ) : 0;
$significant = ( $control['impressions'] >= 30 && $variant['impressions'] >= 30 );
?>
<div class="wrap abte-admin-wrap">
    <div class="abte-admin-panel">
        <h1 class="abte-admin-title"><?php echo esc_html( $exp['name'] ?? __( 'Experiment', 'ab-testing-for-elementor' ) ); ?></h1>
        <p class="abte-back-link">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $menu_slug ) ); ?>">&larr; <?php esc_html_e( 'Back to experiments', 'ab-testing-for-elementor' ); ?></a>
        </p>

        <table class="abte-stats-table widefat">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Variant', 'ab-testing-for-elementor' ); ?></th>
                <th><?php esc_html_e( 'Impressions', 'ab-testing-for-elementor' ); ?></th>
                <th><?php esc_html_e( 'Conversions', 'ab-testing-for-elementor' ); ?></th>
                <th><?php esc_html_e( 'Conversion rate', 'ab-testing-for-elementor' ); ?></th>
                <th><?php esc_html_e( 'Avg. scroll depth', 'ab-testing-for-elementor' ); ?></th>
                <th><?php esc_html_e( 'Avg. time on page', 'ab-testing-for-elementor' ); ?></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong><?php esc_html_e( 'Control (A)', 'ab-testing-for-elementor' ); ?></strong></td>
                <td><?php echo esc_html( (string) $control['impressions'] ); ?></td>
                <td><?php echo esc_html( (string) $control['conversions'] ); ?></td>
                <td><?php echo esc_html( $c_rate . '%' ); ?></td>
                <td><?php echo isset( $control['avg_scroll_depth'] ) ? esc_html( $control['avg_scroll_depth'] . '%' ) : '—'; ?></td>
                <td><?php echo isset( $control['avg_time_on_page'] ) ? esc_html( (string) $control['avg_time_on_page'] . 's' ) : '—'; ?></td>
            </tr>
            <tr>
                <td><strong><?php esc_html_e( 'Variant (B)', 'ab-testing-for-elementor' ); ?></strong></td>
                <td><?php echo esc_html( (string) $variant['impressions'] ); ?></td>
                <td><?php echo esc_html( (string) $variant['conversions'] ); ?></td>
                <td><?php echo esc_html( $v_rate . '%' ); ?></td>
                <td><?php echo isset( $variant['avg_scroll_depth'] ) ? esc_html( $variant['avg_scroll_depth'] . '%' ) : '—'; ?></td>
                <td><?php echo isset( $variant['avg_time_on_page'] ) ? esc_html( (string) $variant['avg_time_on_page'] . 's' ) : '—'; ?></td>
            </tr>
        </tbody>
    </table>

        <p class="abte-significance">
            <?php
            $status = $exp['status'] ?? 'draft';
            if ( 'running' === $status ) {
                if ( $significant ) {
                    echo '<span class="abte-significance-yes">' . esc_html__( 'Enough data for significance.', 'ab-testing-for-elementor' ) . '</span>';
                } else {
                    echo '<span class="abte-significance-no">' . esc_html__( 'Still collecting data.', 'ab-testing-for-elementor' ) . '</span>';
                }
            } elseif ( 'draft' === $status ) {
                echo '<span class="abte-significance-no">' . esc_html__( 'Experiment not started yet.', 'ab-testing-for-elementor' ) . '</span>';
            } elseif ( 'paused' === $status ) {
                echo '<span class="abte-significance-no">' . esc_html__( 'Experiment paused.', 'ab-testing-for-elementor' ) . '</span>';
                if ( $significant ) {
                    echo ' <span class="abte-significance-yes">' . esc_html__( 'Enough data for significance.', 'ab-testing-for-elementor' ) . '</span>';
                }
            } else {
                // completed or any other terminal status.
                echo '<span class="abte-significance-no">' . esc_html__( 'Experiment ended.', 'ab-testing-for-elementor' ) . '</span>';
                if ( $significant ) {
                    echo ' <span class="abte-significance-yes">' . esc_html__( 'Enough data for significance.', 'ab-testing-for-elementor' ) . '</span>';
                } else {
                    echo ' <span class="abte-significance-no">' . esc_html__( 'Not enough data for significance.', 'ab-testing-for-elementor' ) . '</span>';
                }
            }
            ?>
        </p>

        <?php if ( ( $exp['status'] ?? '' ) === 'running' ) : ?>
        <p class="abte-result-actions">
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $menu_slug . '&action=stop&id=' . (int) $exp['id'] ), 'abte_action' ) ); ?>" class="button"><?php esc_html_e( 'Stop experiment', 'ab-testing-for-elementor' ); ?></a>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $menu_slug . '&action=apply_winner&id=' . (int) $exp['id'] . '&winner=variant' ), 'abte_action' ) ); ?>" class="button abte-btn-primary" onclick="return confirm('<?php echo esc_js( __( 'Apply Variant B as winner?', 'ab-testing-for-elementor' ) ); ?>');"><?php esc_html_e( 'Apply winner (B)', 'ab-testing-for-elementor' ); ?></a>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $menu_slug . '&action=apply_winner&id=' . (int) $exp['id'] . '&winner=control' ), 'abte_action' ) ); ?>" class="button abte-btn-secondary" onclick="return confirm('<?php echo esc_js( __( 'Apply Control as winner?', 'ab-testing-for-elementor' ) ); ?>');"><?php esc_html_e( 'Apply winner (A)', 'ab-testing-for-elementor' ); ?></a>
        </p>
        <?php endif; ?>
    </div>
</div>
