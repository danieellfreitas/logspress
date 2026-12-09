<?php
/**
 * Site health screen.
 *
 * @package LogsPress
 * @var array $snapshot { time: int, checks: array }
 */

defined( 'ABSPATH' ) || exit;

$logspress_status_labels = array(
	'good'     => __( 'Good', 'logspress' ),
	'warning'  => __( 'Warning', 'logspress' ),
	'critical' => __( 'Critical', 'logspress' ),
);
$logspress_checks        = isset( $snapshot['checks'] ) && is_array( $snapshot['checks'] ) ? $snapshot['checks'] : array();
$logspress_counts        = array_count_values( wp_list_pluck( $logspress_checks, 'status' ) );
?>
<div class="wrap logspress-wrap">
	<h1><?php esc_html_e( 'Site Health', 'logspress' ); ?></h1>

	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<?php if ( ! empty( $_GET['checked'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Checks completed.', 'logspress' ); ?></p></div>
	<?php endif; ?>

	<div class="logspress-health-summary">
		<span class="logspress-badge logspress-status-critical"><?php echo esc_html( $logspress_status_labels['critical'] . ': ' . ( $logspress_counts['critical'] ?? 0 ) ); ?></span>
		<span class="logspress-badge logspress-status-warning"><?php echo esc_html( $logspress_status_labels['warning'] . ': ' . ( $logspress_counts['warning'] ?? 0 ) ); ?></span>
		<span class="logspress-badge logspress-status-good"><?php echo esc_html( $logspress_status_labels['good'] . ': ' . ( $logspress_counts['good'] ?? 0 ) ); ?></span>
	</div>

	<p>
		<?php
		if ( ! empty( $snapshot['time'] ) ) {
			/* translators: 1: date, 2: human readable time difference. */
			echo esc_html( sprintf( __( 'Last check: %1$s (%2$s ago). Checks run automatically every hour.', 'logspress' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $snapshot['time'] ), human_time_diff( (int) $snapshot['time'] ) ) );
		}
		?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="logspress_run_health">
		<?php wp_nonce_field( 'logspress_run_health' ); ?>
		<?php submit_button( __( 'Run checks now', 'logspress' ), 'secondary', 'submit', false ); ?>
	</form>

	<table class="widefat striped logspress-health">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Status', 'logspress' ); ?></th>
				<th><?php esc_html_e( 'Check', 'logspress' ); ?></th>
				<th><?php esc_html_e( 'Value', 'logspress' ); ?></th>
				<th><?php esc_html_e( 'Recommendation', 'logspress' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $logspress_checks as $logspress_check ) : ?>
				<tr>
					<td><span class="logspress-badge logspress-status-<?php echo esc_attr( $logspress_check['status'] ); ?>"><?php echo esc_html( $logspress_status_labels[ $logspress_check['status'] ] ?? $logspress_check['status'] ); ?></span></td>
					<td><strong><?php echo esc_html( $logspress_check['label'] ); ?></strong></td>
					<td><?php echo esc_html( $logspress_check['value'] ); ?></td>
					<td><?php echo $logspress_check['description'] ? esc_html( $logspress_check['description'] ) : '&mdash;'; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<p class="description">
		<?php esc_html_e( 'A check that becomes critical is written to the activity log and triggers an alert. These results also appear in Tools › Site Health.', 'logspress' ); ?>
	</p>
</div>
