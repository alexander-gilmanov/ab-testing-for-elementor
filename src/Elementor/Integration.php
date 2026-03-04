<?php
/**
 * Elementor integration scaffold.
 *
 * Follows the patterns from developers.elementor.com:
 *  - Hook into `elementor/init` to bootstrap.
 *  - Register widgets via `elementor/widgets/register`.
 *  - Register controls via `elementor/controls/register`.
 *  - Enqueue editor scripts/styles via `elementor/editor/after_enqueue_scripts`.
 *  - Enqueue frontend scripts via `elementor/frontend/after_enqueue_scripts`.
 *
 * @package ABTestingForElementor\Elementor
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Elementor;

use ABTestingForElementor\Data\ExperimentRepository;

/**
 * Class Integration
 *
 * Singleton that bootstraps all Elementor-specific functionality.
 * Only instantiated when Elementor is active and version is compatible.
 */
final class Integration {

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
     * Constructor — register all Elementor hooks.
     */
    private function __construct() {
        // Widget registration (future).
        add_action( 'elementor/widgets/register', [ $this, 'register_widgets' ] );

        // Control registration (future).
        add_action( 'elementor/controls/register', [ $this, 'register_controls' ] );

        // Editor scripts & styles.
        add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_scripts' ] );
        add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'enqueue_editor_styles' ] );

        // Frontend / preview scripts.
        add_action( 'elementor/frontend/after_enqueue_scripts', [ $this, 'enqueue_frontend_scripts' ] );

        // Register custom widget categories (optional, for future).
        add_action( 'elementor/elements/categories_registered', [ $this, 'register_widget_categories' ] );
    }

    /*--------------------------------------------------------------
     * Widgets
     *-------------------------------------------------------------*/

    /**
     * Register custom Elementor widgets.
     *
     * @param \Elementor\Widgets_Manager $widgets_manager Elementor widget manager.
     */
    public function register_widgets( $widgets_manager ): void {
        // TODO v0.3+: Register an "AB Test Wrapper" widget or similar.
        //
        // Example (uncomment when widget class exists):
        // require_once ABTE_PLUGIN_DIR . 'src/Elementor/Widgets/ABTestWidget.php';
        // $widgets_manager->register( new Widgets\ABTestWidget() );
    }

    /*--------------------------------------------------------------
     * Controls
     *-------------------------------------------------------------*/

    /**
     * Register custom Elementor controls.
     *
     * @param \Elementor\Controls_Manager $controls_manager Elementor controls manager.
     */
    public function register_controls( $controls_manager ): void {
        // TODO v0.4+: Register controls for variant selection panel, etc.
    }

    /*--------------------------------------------------------------
     * Widget Categories
     *-------------------------------------------------------------*/

    /**
     * Register a custom widget category for our A/B widgets.
     *
     * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
     */
    public function register_widget_categories( $elements_manager ): void {
        $elements_manager->add_category(
            'ab-testing',
            [
                'title' => __( 'A/B Testing', 'ab-testing-for-elementor' ),
                'icon'  => 'fa fa-flask',
            ]
        );
    }

    /*--------------------------------------------------------------
     * Editor Assets
     *-------------------------------------------------------------*/

    /**
     * Enqueue scripts in the Elementor editor.
     */
    public function enqueue_editor_scripts(): void {
        $post_id     = get_the_ID() ?: ( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
        $post_status = $post_id ? get_post_status( $post_id ) : '';

        wp_enqueue_script(
            'abte-elementor-editor',
            ABTE_PLUGIN_URL . 'assets/js/elementor-editor.js',
            [ 'elementor-editor' ],
            ABTE_VERSION,
            true
        );
        $experiment_for_editor = null;
        if ( $post_id ) {
            $repo                 = new ExperimentRepository();
            // For the editor we care about any full-page experiment (draft, running, paused, completed).
            $experiment_for_editor = $repo->find_full_page_for_page( $post_id );
        }

        $editor_experiment = [];
        if ( $experiment_for_editor ) {
            $control_id = (int) $experiment_for_editor['page_id'];
            $variant_id = (int) ( $experiment_for_editor['variant_page_id'] ?? 0 );
            $is_control = ( $post_id === $control_id );
            $status     = (string) ( $experiment_for_editor['status'] ?? 'draft' );
            $editor_experiment = [
                'hasExperiment'   => true,
                'experimentId'    => (int) $experiment_for_editor['id'],
                'status'          => $status,
                'isControl'       => $is_control,
                'controlPageId'   => $control_id,
                'variantPageId'   => $variant_id,
                'controlEditUrl'  => $variant_id ? admin_url( 'post.php?post=' . $control_id . '&action=elementor' ) : '',
                'variantEditUrl'  => $variant_id ? admin_url( 'post.php?post=' . $variant_id . '&action=elementor' ) : '',
            ];
        } else {
            $editor_experiment = [ 'hasExperiment' => false ];
        }

        $goal_pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );
        $goal_pages_json = [];
        foreach ( $goal_pages as $p ) {
            $goal_pages_json[] = [
                'id'    => (int) $p->ID,
                'title' => $p->post_title,
                'url'   => (string) get_permalink( $p ),
            ];
        }

        wp_localize_script( 'abte-elementor-editor', 'abteEditor', array_merge( [
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'restUrl'    => rest_url( 'abte/v1/' ),
            'nonce'      => wp_create_nonce( 'wp_rest' ),
            'adminUrl'   => admin_url( 'admin.php?page=ab-testing-for-elementor' ),
            'postStatus' => $post_status,
            'goalPages'  => $goal_pages_json,
            'i18n'      => [
                'panelTitle'    => __( 'A/B Testing', 'ab-testing-for-elementor' ),
                'startPageTest' => __( 'A/B Test this page', 'ab-testing-for-elementor' ),
                'goToExperimentSettings' => __( 'Go to experiment settings', 'ab-testing-for-elementor' ),
                'loading'      => __( 'Loading…', 'ab-testing-for-elementor' ),
                'applyWinner'   => __( 'Apply winner', 'ab-testing-for-elementor' ),
                'control'      => __( 'Control (A)', 'ab-testing-for-elementor' ),
                'variant'      => __( 'Variant (B)', 'ab-testing-for-elementor' ),
                'impressions'  => __( 'Impressions', 'ab-testing-for-elementor' ),
                'conversions'  => __( 'Conversions', 'ab-testing-for-elementor' ),
                'rate'           => __( 'Rate', 'ab-testing-for-elementor' ),
                'avgScrollDepth' => __( 'Avg. scroll', 'ab-testing-for-elementor' ),
                'avgTimeOnPage'   => __( 'Avg. time', 'ab-testing-for-elementor' ),
                'sectionTest'     => __( 'Section test', 'ab-testing-for-elementor' ),
                'selectSectionFirst' => __( 'Select a section or container first (click it in the canvas), then click Section test.', 'ab-testing-for-elementor' ),
                'elementNotFound' => __( 'Element not found. Select a section or container.', 'ab-testing-for-elementor' ),
                'experimentName'  => __( 'Experiment name', 'ab-testing-for-elementor' ),
                'startExperiment' => __( 'Start experiment', 'ab-testing-for-elementor' ),
                'publishVariantFirst' => __( 'Please publish the variant page before starting the experiment.', 'ab-testing-for-elementor' ),
                'goalType'        => __( 'Goal type', 'ab-testing-for-elementor' ),
                'goalPage'        => __( 'Goal page', 'ab-testing-for-elementor' ),
                'selectGoalPage'  => __( '— Select a page —', 'ab-testing-for-elementor' ),
                'goalFormSelector' => __( 'Add the CSS class <code>abte-cta</code> to your form in Elementor: select the form widget or shortcode → Advanced → Layout → CSS classes. When the form is submitted (even via AJAX), a conversion is recorded (once per session).', 'ab-testing-for-elementor' ),
                'goalScrollPct'   => __( 'Scroll depth (%)', 'ab-testing-for-elementor' ),
                'goalTimeSec'     => __( 'Time on page (seconds)', 'ab-testing-for-elementor' ),
                'trafficSplit'    => __( 'Traffic to variant (%)', 'ab-testing-for-elementor' ),
                'goalTypeUrl'     => __( 'URL — visitor reaches a thank-you page', 'ab-testing-for-elementor' ),
                'goalTypeForm'    => __( 'Form submission', 'ab-testing-for-elementor' ),
                'goalTypeEngagement' => __( 'Engagement — scroll + time on page', 'ab-testing-for-elementor' ),
                'goalTypeCta'     => __( 'CTA click — click on a button or link', 'ab-testing-for-elementor' ),
                'goalCtaInstructions' => __( 'Add the CSS class <code>abte-cta</code> to your button or link in Elementor: select the widget → Advanced → Layout → CSS classes. A click on that element counts as a conversion (once per session).', 'ab-testing-for-elementor' ),
                'createExperiment' => __( 'Create A/B test', 'ab-testing-for-elementor' ),
                'cancel'          => __( 'Cancel', 'ab-testing-for-elementor' ),
                'seeAbTestResults'    => __( 'See A/B test results', 'ab-testing-for-elementor' ),
                'thisIsControlVersion'   => __( 'This is the Control (A) version', 'ab-testing-for-elementor' ),
                'thisIsVariantVersion'   => __( 'This is the Variant (B) version', 'ab-testing-for-elementor' ),
                'goToControlVersion'     => __( 'Go to Control (A) version', 'ab-testing-for-elementor' ),
                'goToVariantVersion'     => __( 'Go to Variant (B) version', 'ab-testing-for-elementor' ),
                'endExperimentDefineWinner' => __( 'End experiment and define winner', 'ab-testing-for-elementor' ),
                'applyWinnerA' => __( 'Apply winner (A)', 'ab-testing-for-elementor' ),
                'applyWinnerB' => __( 'Apply winner (B)', 'ab-testing-for-elementor' ),
                'close' => __( 'Close', 'ab-testing-for-elementor' ),
                'validationName'       => __( 'Please enter an experiment name.', 'ab-testing-for-elementor' ),
                'validationGoalPage'   => __( 'Please select a goal page for the URL goal.', 'ab-testing-for-elementor' ),
                'validationEngagement' => __( 'Enter at least one engagement threshold (scroll depth or time on page).', 'ab-testing-for-elementor' ),
            ],
        ], $editor_experiment ) );
    }

    /**
     * Enqueue styles in the Elementor editor.
     */
    public function enqueue_editor_styles(): void {
        wp_enqueue_style(
            'abte-elementor-editor',
            ABTE_PLUGIN_URL . 'assets/css/elementor-editor.css',
            [],
            ABTE_VERSION
        );
    }

    /*--------------------------------------------------------------
     * Frontend / Preview Assets
     *-------------------------------------------------------------*/

    /**
     * Enqueue scripts on the frontend when Elementor is rendering.
     *
     * This is where the variant-routing JS will live in future versions.
     */
    public function enqueue_frontend_scripts(): void {
        // TODO v0.5+: Enqueue the variant switcher / tracking JS.
        //
        // wp_enqueue_script(
        //     'abte-variant-router',
        //     ABTE_PLUGIN_URL . 'assets/js/variant-router.js',
        //     [],
        //     ABTE_VERSION,
        //     true
        // );
    }
}
