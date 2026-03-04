<?php
/**
 * Template: Experiments list admin page.
 *
 * Variables provided by ExperimentsPage::render():
 *
 * @var \ABTestingForElementor\Admin\Tables\ExperimentsTable $table  Prepared list table instance.
 * @var string                                                $menu_slug Admin page slug (for form action and links).
 *
 * @package ABTestingForElementor\Admin\Pages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap abte-admin-wrap">
	<h1 class="wp-heading-inline abte-admin-title">
		<?php esc_html_e( 'Experiments', 'ab-testing-for-elementor' ); ?>
	</h1>

	<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $menu_slug . '&action=new' ) ); ?>"
		class="page-title-action">
		<?php esc_html_e( 'Add New Experiment', 'ab-testing-for-elementor' ); ?>
	</a>

	<hr class="wp-header-end">

	<?php settings_errors( 'abte_messages' ); ?>

	<div class="abte-admin-panel abte-admin-panel--experiments">
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( $menu_slug ); ?>" />
			<?php
			$table->search_box(
				__( 'Search Experiments', 'ab-testing-for-elementor' ),
				'abte-search'
			);
			$table->display();
			?>
		</form>
	</div>
</div>
