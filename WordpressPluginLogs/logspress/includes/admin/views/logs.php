<?php
/**
 * Logs list screen.
 *
 * @package LogsPress
 * @var \LogsPress\Admin\Logs_List_Table $table
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap logspress-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Activity Logs', 'logspress' ); ?></h1>
	<hr class="wp-header-end">

	<form method="get">
		<input type="hidden" name="page" value="logspress">
		<?php
		$table->search_box( __( 'Search logs', 'logspress' ), 'logspress-search' );
		$table->display();
		?>
	</form>
</div>
