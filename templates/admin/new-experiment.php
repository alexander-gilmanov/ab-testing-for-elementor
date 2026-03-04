<?php
/**
 * Template: New experiment (full-page) — postbox layout, goal config.
 *
 * @var array  $pages      List of WP_Post (pages with Elementor).
 * @var array  $goal_pages List of WP_Post (all published pages, for URL goal dropdown).
 * @var string $menu_slug  Admin menu slug.
 *
 * @package ABTestingForElementor\Admin\Pages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
$error = isset( $_REQUEST['error'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['error'] ) ) : '';
?>
<div class="wrap abte-admin-wrap">
    <h1 class="wp-heading-inline abte-admin-title"><?php esc_html_e( 'Add New Experiment', 'ab-testing-for-elementor' ); ?></h1>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $menu_slug ) ); ?>" class="page-title-action"><?php esc_html_e( '&larr; Back to experiments', 'ab-testing-for-elementor' ); ?></a>
    <hr class="wp-header-end">

    <?php if ( $error ) : ?>
        <div class="notice notice-error is-dismissible"><p>
            <?php
            if ( $error === 'no_page' || $error === 'invalid' ) {
                esc_html_e( 'Please select a page.', 'ab-testing-for-elementor' );
            } elseif ( $error === 'create_failed' ) {
                esc_html_e( 'Failed to create variant page.', 'ab-testing-for-elementor' );
            } elseif ( $error === 'no_goal_page' ) {
                esc_html_e( 'Please select a goal page for the URL goal.', 'ab-testing-for-elementor' );
            } else {
                echo esc_html( $error );
            }
            ?>
        </p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . $menu_slug . '&action=create_full_page' ) ); ?>" id="abte-new-experiment-form">
        <?php wp_nonce_field( 'abte_create', 'abte_create_nonce' ); ?>

        <div class="abte-postbox-wrap">
            <div class="postbox">
                <div class="postbox-header">
                    <h2 class="hndle"><?php esc_html_e( 'Experiment details', 'ab-testing-for-elementor' ); ?></h2>
                </div>
                <div class="inside">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="abte-page-id"><?php esc_html_e( 'Page to test', 'ab-testing-for-elementor' ); ?></label></th>
                            <td>
                                <select name="page_id" id="abte-page-id" required class="regular-text">
                                    <option value=""><?php esc_html_e( '— Select a page —', 'ab-testing-for-elementor' ); ?></option>
                                    <?php foreach ( $pages as $p ) : ?>
                                        <option value="<?php echo esc_attr( (string) $p->ID ); ?>"><?php echo esc_html( $p->post_title ); ?> (ID: <?php echo esc_html( (string) $p->ID ); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e( 'Only Elementor-built pages are listed.', 'ab-testing-for-elementor' ); ?></p>
                                <p class="abte-field-error" id="abte-error-page" style="display:none;"></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="abte-name"><?php esc_html_e( 'Experiment name', 'ab-testing-for-elementor' ); ?></label></th>
                            <td>
                                <input type="text" name="experiment_name" id="abte-name" class="regular-text" placeholder="<?php esc_attr_e( 'Optional — default: A/B Test: [Page title]', 'ab-testing-for-elementor' ); ?>" />
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="postbox">
                <div class="postbox-header">
                    <h2 class="hndle"><?php esc_html_e( 'Conversion goal', 'ab-testing-for-elementor' ); ?></h2>
                </div>
                <div class="inside">
                    <p class="description" style="margin-bottom: 12px;"><?php esc_html_e( 'Choose what counts as a conversion for this experiment.', 'ab-testing-for-elementor' ); ?></p>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Goal type', 'ab-testing-for-elementor' ); ?></th>
                            <td>
                                <fieldset class="abte-goal-type">
                                    <label><input type="radio" name="goal_type" value="url" checked /> <?php esc_html_e( 'URL — visitor reaches a thank-you or target page', 'ab-testing-for-elementor' ); ?></label><br>
                                    <label><input type="radio" name="goal_type" value="form" /> <?php esc_html_e( 'Form submission', 'ab-testing-for-elementor' ); ?></label><br>
                                    <label><input type="radio" name="goal_type" value="engagement" /> <?php esc_html_e( 'Engagement — scroll depth + time on page', 'ab-testing-for-elementor' ); ?></label><br>
                                    <label><input type="radio" name="goal_type" value="cta" /> <?php esc_html_e( 'CTA click — click on a button or link', 'ab-testing-for-elementor' ); ?></label>
                                </fieldset>
                            </td>
                        </tr>
                        <tr class="abte-goal-row abte-goal-url">
                            <th scope="row"><label for="abte-goal-page-id"><?php esc_html_e( 'Goal page', 'ab-testing-for-elementor' ); ?></label></th>
                            <td>
                                <select name="goal_page_id" id="abte-goal-page-id" class="regular-text">
                                    <option value=""><?php esc_html_e( '— Select a page —', 'ab-testing-for-elementor' ); ?></option>
                                    <?php
                                    if ( ! empty( $goal_pages ) ) {
                                        foreach ( $goal_pages as $gp ) {
                                            echo '<option value="' . esc_attr( (string) $gp->ID ) . '">' . esc_html( $gp->post_title ) . ' (ID: ' . esc_html( (string) $gp->ID ) . ')</option>';
                                        }
                                    }
                                    ?>
                                </select>
                                <p class="description"><?php esc_html_e( 'When the visitor lands on this page (same session), it counts as a conversion.', 'ab-testing-for-elementor' ); ?></p>
                                <p class="abte-field-error" id="abte-error-goal-page" style="display:none;"></p>
                            </td>
                        </tr>
                        <tr class="abte-goal-row abte-goal-form" style="display:none;">
                            <th scope="row"><?php esc_html_e( 'Setup', 'ab-testing-for-elementor' ); ?></th>
                            <td>
                                <p class="description">
                                    <?php
                                    echo wp_kses(
                                        __( 'Add the CSS class <code>abte-cta</code> to your form in Elementor: select the form widget or shortcode → Advanced → Layout → CSS classes. When the form is submitted (even via AJAX), a conversion is recorded (once per session).', 'ab-testing-for-elementor' ),
                                        [ 'code' => [] ]
                                    );
                                    ?>
                                </p>
                            </td>
                        </tr>
                        <tr class="abte-goal-row abte-goal-engagement" style="display:none;">
                            <th scope="row"><?php esc_html_e( 'Engagement thresholds', 'ab-testing-for-elementor' ); ?></th>
                            <td>
                                <label><?php esc_html_e( 'Scroll depth (%)', 'ab-testing-for-elementor' ); ?> <input type="number" name="goal_scroll_pct" value="75" min="1" max="100" style="width: 70px;" /> %</label>
                                <span style="margin: 0 8px;"><?php esc_html_e( 'or', 'ab-testing-for-elementor' ); ?></span>
                                <label><?php esc_html_e( 'Time on page', 'ab-testing-for-elementor' ); ?> <input type="number" name="goal_time_sec" value="30" min="1" max="3600" style="width: 70px;" /> <?php esc_html_e( 'seconds', 'ab-testing-for-elementor' ); ?></label>
                                <p class="description"><?php esc_html_e( 'Conversion when either threshold is reached. Scroll depth and time are always recorded for reporting.', 'ab-testing-for-elementor' ); ?></p>
                                <p class="abte-field-error" id="abte-error-engagement" style="display:none;"></p>
                            </td>
                        </tr>
                        <tr class="abte-goal-row abte-goal-cta" style="display:none;">
                            <th scope="row"><?php esc_html_e( 'Setup', 'ab-testing-for-elementor' ); ?></th>
                            <td>
                                <p class="description"><?php echo wp_kses( __( 'Add the CSS class <code>abte-cta</code> to your button or link in Elementor: select the widget → Advanced → Layout → CSS classes. A click on that element counts as a conversion (once per session).', 'ab-testing-for-elementor' ), [ 'code' => [] ] ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        <p class="submit">
            <button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Create A/B test', 'ab-testing-for-elementor' ); ?></button>
        </p>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('abte-new-experiment-form');
    if (!form) return;

    var goalTypes = form.querySelectorAll('input[name="goal_type"]');
    var rows = { url: form.querySelectorAll('.abte-goal-url'), form: form.querySelectorAll('.abte-goal-form'), engagement: form.querySelectorAll('.abte-goal-engagement'), cta: form.querySelectorAll('.abte-goal-cta') };
    var pageSelect = form.querySelector('#abte-page-id');
    var goalPageSelect = form.querySelector('#abte-goal-page-id');
    var scrollInput = form.querySelector('input[name="goal_scroll_pct"]');
    var timeInput = form.querySelector('input[name="goal_time_sec"]');
    var submitBtn = form.querySelector('button[type="submit"]');

    var errorPage = document.getElementById('abte-error-page');
    var errorGoalPage = document.getElementById('abte-error-goal-page');
    var errorEngagement = document.getElementById('abte-error-engagement');

    var msgs = {
        selectPage: <?php echo wp_json_encode( __( 'Please select a page to test.', 'ab-testing-for-elementor' ) ); ?>,
        selectGoalPage: <?php echo wp_json_encode( __( 'Please select a goal page for the URL goal.', 'ab-testing-for-elementor' ) ); ?>,
        engagementThreshold: <?php echo wp_json_encode( __( 'Enter at least one engagement threshold (scroll depth or time on page).', 'ab-testing-for-elementor' ) ); ?>
    };

    var submitted = false;

    function showGoalRows(v) {
        [ 'url', 'form', 'engagement', 'cta' ].forEach(function (k) {
            rows[k].forEach(function (el) { el.style.display = (k === v ? '' : 'none'); });
        });
    }

    function getSelectedGoalType() {
        var el = form.querySelector('input[name="goal_type"]:checked');
        return (el && el.value) || 'url';
    }

    function isFormValid() {
        if (!pageSelect || !pageSelect.value) {
            return false;
        }
        var goalType = getSelectedGoalType();
        if (goalType === 'url') {
            if (!goalPageSelect || !goalPageSelect.value) {
                return false;
            }
        }
        if (goalType === 'engagement') {
            var scroll = parseInt(scrollInput && scrollInput.value, 10) || 0;
            var time = parseInt(timeInput && timeInput.value, 10) || 0;
            if (scroll <= 0 && time <= 0) {
                return false;
            }
        }
        return true;
    }

    function setError(el, msg) {
        if (!el) return;
        if (msg) {
            el.textContent = msg;
            el.style.display = '';
        } else {
            el.textContent = '';
            el.style.display = 'none';
        }
    }

    function updateErrors() {
        if (!submitted) return;
        var goalType = getSelectedGoalType();

        setError(errorPage, (!pageSelect || !pageSelect.value) ? msgs.selectPage : '');
        setError(errorGoalPage, (goalType === 'url' && (!goalPageSelect || !goalPageSelect.value)) ? msgs.selectGoalPage : '');

        var showEngErr = false;
        if (goalType === 'engagement') {
            var scroll = parseInt(scrollInput && scrollInput.value, 10) || 0;
            var time = parseInt(timeInput && timeInput.value, 10) || 0;
            showEngErr = (scroll <= 0 && time <= 0);
        }
        setError(errorEngagement, showEngErr ? msgs.engagementThreshold : '');
    }

    function updateSubmitState() {
        if (!submitBtn) return;
        submitBtn.disabled = !isFormValid();
        updateErrors();
    }

    goalTypes.forEach(function (radio) {
        radio.addEventListener('change', function () {
            showGoalRows(this.value);
            updateSubmitState();
        });
    });

    if (pageSelect) {
        pageSelect.addEventListener('change', updateSubmitState);
    }
    if (goalPageSelect) {
        goalPageSelect.addEventListener('change', updateSubmitState);
    }
    if (scrollInput) {
        scrollInput.addEventListener('input', updateSubmitState);
    }
    if (timeInput) {
        timeInput.addEventListener('input', updateSubmitState);
    }

    form.addEventListener('submit', function (e) {
        submitted = true;
        if (!isFormValid()) {
            e.preventDefault();
            updateSubmitState();
        }
    });

    updateSubmitState();
});
</script>
