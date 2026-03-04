<?php
/**
 * Experiments WP_List_Table.
 *
 * @package ABTestingForElementor\Admin\Tables
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Admin\Tables;

use ABTestingForElementor\Admin\Menu;
use ABTestingForElementor\Data\ExperimentRepository;
use ABTestingForElementor\Data\TrackingRepository;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class ExperimentsTable
 */
class ExperimentsTable extends \WP_List_Table {

    /** @var ExperimentRepository */
    private ExperimentRepository $repo;

    /** @var TrackingRepository */
    private TrackingRepository $tracking;

    public function __construct() {
        parent::__construct( [
            'singular' => 'experiment',
            'plural'   => 'experiments',
            'ajax'     => false,
            'screen'   => 'ab-testing-for-elementor',
        ] );
        $this->repo    = new ExperimentRepository();
        $this->tracking = new TrackingRepository();
    }

    public function get_columns(): array {
        return [
            'cb'         => '<input type="checkbox" />',
            'name'       => __( 'Experiment', 'ab-testing-for-elementor' ),
            'type'       => __( 'Type', 'ab-testing-for-elementor' ),
            'status'     => __( 'Status', 'ab-testing-for-elementor' ),
            'page_id'    => __( 'Page', 'ab-testing-for-elementor' ),
            'stats'      => __( 'Results', 'ab-testing-for-elementor' ),
            'created_at' => __( 'Created', 'ab-testing-for-elementor' ),
        ];
    }

    protected function get_sortable_columns(): array {
        return [
            'name'       => [ 'name', false ],
            'status'     => [ 'status', false ],
            'type'       => [ 'type', false ],
            'created_at' => [ 'created_at', true ],
        ];
    }

    protected function column_cb( $item ): string {
        return sprintf( '<input type="checkbox" name="experiment_ids[]" value="%d" />', absint( $item['id'] ) );
    }

    protected function column_name( $item ): string {
        $page_slug = Menu::MENU_SLUG;
        $id        = absint( $item['id'] );
        $status    = $item['status'] ?? 'draft';

        $actions = [
            'results' => sprintf(
                '<a href="%s"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span> %s</a>',
                esc_url( admin_url( 'admin.php?page=' . $page_slug . '&action=results&id=' . $id ) ),
                esc_html__( 'View results', 'ab-testing-for-elementor' )
            ),
        ];

        if ( $status === 'draft' || $status === 'paused' ) {
            $actions['start'] = sprintf(
                '<a href="%s"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span> %s</a>',
                esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $page_slug . '&action=start&id=' . $id ), 'abte_action' ) ),
                esc_html__( 'Start', 'ab-testing-for-elementor' )
            );
        }
        if ( $status === 'running' ) {
            $actions['stop'] = sprintf(
                '<a href="%s"><span class="dashicons dashicons-controls-pause" aria-hidden="true"></span> %s</a>',
                esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $page_slug . '&action=stop&id=' . $id ), 'abte_action' ) ),
                esc_html__( 'Stop', 'ab-testing-for-elementor' )
            );
            $actions['apply'] = sprintf(
                '<a href="%s" onclick="return confirm(\'%s\');"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> %s</a>',
                esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $page_slug . '&action=apply_winner&id=' . $id . '&winner=variant' ), 'abte_action' ) ),
                esc_js( __( 'Apply Variant B as winner?', 'ab-testing-for-elementor' ) ),
                esc_html__( 'Apply winner (B)', 'ab-testing-for-elementor' )
            );
            $actions['apply_control'] = sprintf(
                '<a href="%s" onclick="return confirm(\'%s\');"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> %s</a>',
                esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $page_slug . '&action=apply_winner&id=' . $id . '&winner=control' ), 'abte_action' ) ),
                esc_js( __( 'Apply Control as winner?', 'ab-testing-for-elementor' ) ),
                esc_html__( 'Apply winner (A)', 'ab-testing-for-elementor' )
            );
        }

        $actions['delete'] = sprintf(
            '<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');"><span class="dashicons dashicons-trash" aria-hidden="true"></span> %s</a>',
            esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . $page_slug . '&action=delete&id=' . $id ), 'abte_action' ) ),
            esc_js( __( 'Are you sure?', 'ab-testing-for-elementor' ) ),
            esc_html__( 'Delete', 'ab-testing-for-elementor' )
        );

        return sprintf( '<strong>%s</strong>%s', esc_html( $item['name'] ?? '' ), $this->row_actions( $actions ) );
    }

    protected function column_type( $item ): string {
        $type = $item['type'] ?? 'full_page';
        return $type === 'section' ? esc_html__( 'Section', 'ab-testing-for-elementor' ) : esc_html__( 'Full page', 'ab-testing-for-elementor' );
    }

    protected function column_status( $item ): string {
        $s = $item['status'] ?? 'draft';
        return esc_html( ucfirst( $s ) );
    }

    protected function column_page_id( $item ): string {
        $page_id = absint( $item['page_id'] ?? 0 );
        $variant_page_id = absint( $item['variant_page_id'] ?? 0 );
        $out = '';
        if ( $page_id && get_post( $page_id ) ) {
            $out .= sprintf( '<a href="%s">%s</a>', esc_url( get_edit_post_link( $page_id ) ?? '' ), esc_html( get_the_title( $page_id ) ) );
        } else {
            $out .= '—';
        }
        if ( $variant_page_id && ( $item['type'] ?? '' ) === 'full_page' ) {
            $out .= ' <span class="abte-sep">/</span> ';
            $out .= sprintf( '<a href="%s">%s (B)</a>', esc_url( get_edit_post_link( $variant_page_id ) ?? '' ), esc_html( get_the_title( $variant_page_id ) ) );
        }
        return $out ?: '—';
    }

    protected function column_stats( $item ): string {
        $stats = $this->tracking->get_stats( (int) $item['id'] );
        $c_imp  = $stats['control']['impressions'] ?? 0;
        $c_conv = $stats['control']['conversions'] ?? 0;
        $v_imp  = $stats['variant']['impressions'] ?? 0;
        $v_conv = $stats['variant']['conversions'] ?? 0;
        $c_rate = $c_imp > 0 ? round( 100 * $c_conv / $c_imp, 1 ) : 0;
        $v_rate = $v_imp > 0 ? round( 100 * $v_conv / $v_imp, 1 ) : 0;

        $imp_label = __( 'imp', 'ab-testing-for-elementor' );
        $conv_label = __( 'conv', 'ab-testing-for-elementor' );

        $block_a = sprintf(
            '<span class="abte-stat-variant abte-stat-a"><span class="abte-stat-label">A</span> <span class="abte-stat-num" title="%s">👁 %d</span> <span class="abte-stat-num" title="%s">✓ %d</span> <span class="abte-stat-pct">%.1f%%</span></span>',
            esc_attr( $imp_label ),
            $c_imp,
            esc_attr( $conv_label ),
            $c_conv,
            $c_rate
        );
        $block_b = sprintf(
            '<span class="abte-stat-variant abte-stat-b"><span class="abte-stat-label">B</span> <span class="abte-stat-num" title="%s">👁 %d</span> <span class="abte-stat-num" title="%s">✓ %d</span> <span class="abte-stat-pct">%.1f%%</span></span>',
            esc_attr( $imp_label ),
            $v_imp,
            esc_attr( $conv_label ),
            $v_conv,
            $v_rate
        );

        return '<div class="abte-stats-inline">' . $block_a . $block_b . '</div>';
    }

    protected function column_default( $item, $column_name ): string {
        if ( $column_name === 'created_at' ) {
            return esc_html( $item['created_at'] ?? '' );
        }
        return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
    }

    protected function get_bulk_actions(): array {
        return [
            'delete' => __( 'Delete', 'ab-testing-for-elementor' ),
            'start'  => __( 'Start', 'ab-testing-for-elementor' ),
            'stop'   => __( 'Stop', 'ab-testing-for-elementor' ),
        ];
    }

    public function prepare_items(): void {
        $per_page    = $this->get_items_per_page( 'abte_experiments_per_page', 20 );
        $orderby     = $this->get_orderby();
        $order       = $this->get_order();
        $search      = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore
        $current_page = $this->get_pagenum();
        $offset      = ( $current_page - 1 ) * $per_page;

        $items       = $this->repo->find_all( $per_page, $offset, $orderby, $order, $search );
        $total_items = $this->repo->count_all( $search );

        $this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns() ];
        $this->items           = $items;
        $this->set_pagination_args( [
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => (int) ceil( $total_items / $per_page ),
        ] );
    }

    public function no_items(): void {
        esc_html_e( 'No experiments yet. Click "A/B Test this page" in the Elementor editor (bottom-right button) or Add New Experiment above to create one.', 'ab-testing-for-elementor' );
    }

    private function get_orderby(): string {
        $allowed = array_keys( $this->get_sortable_columns() );
        $orderby = isset( $_REQUEST['orderby'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['orderby'] ) ) : 'created_at'; // phpcs:ignore
        return in_array( $orderby, $allowed, true ) ? $orderby : 'created_at';
    }

    private function get_order(): string {
        $order = isset( $_REQUEST['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_REQUEST['order'] ) ) ) : 'DESC'; // phpcs:ignore
        return in_array( $order, [ 'ASC', 'DESC' ], true ) ? $order : 'DESC';
    }
}
