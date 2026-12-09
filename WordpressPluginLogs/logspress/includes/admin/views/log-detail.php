<?php
/**
 * Single log entry with the visual diff of every change.
 *
 * @package LogsPress
 * @var object|null $log
 */

defined( 'ABSPATH' ) || exit;

$logspress_back = admin_url( 'admin.php?page=logspress' );
?>
<div class="wrap logspress-wrap">
	<?php if ( ! $log ) : ?>
		<h1><?php esc_html_e( 'Log not found', 'logspress' ); ?></h1>
		<p><a href="<?php echo esc_url( $logspress_back ); ?>">&larr; <?php esc_html_e( 'Back to logs', 'logspress' ); ?></a></p>
	</div>
		<?php
		return;
	endif;

	$logspress_context = json_decode( (string) $log->context, true );
	$logspress_context = is_array( $logspress_context ) ? $logspress_context : array();
	$logspress_changes = isset( $logspress_context['changes'] ) && is_array( $logspress_context['changes'] ) ? array_filter( $logspress_context['changes'] ) : array();
	$logspress_request = isset( $logspress_context['request'] ) && is_array( $logspress_context['request'] ) ? $logspress_context['request'] : array();
	unset( $logspress_context['changes'], $logspress_context['request'] );

	$logspress_labels   = \LogsPress\severities();
	$logspress_edit_url = '';
	if ( $log->object_id && 'post' === $log->object_type && get_post( (int) $log->object_id ) ) {
		$logspress_edit_url = get_edit_post_link( (int) $log->object_id, 'raw' );
	} elseif ( $log->object_id && 'user' === $log->object_type && get_userdata( (int) $log->object_id ) ) {
		$logspress_edit_url = get_edit_user_link( (int) $log->object_id );
	}
	$logspress_history_url = $log->object_id ? add_query_arg(
		array(
			'page'        => 'logspress',
			'object_type' => $log->object_type,
			'object_id'   => (int) $log->object_id,
		),
		admin_url( 'admin.php' )
	) : '';
	?>
	<h1>
		<?php
		/* translators: %d: log ID. */
		echo esc_html( sprintf( __( 'Log #%d', 'logspress' ), (int) $log->id ) );
		?>
		<span class="logspress-badge logspress-sev-<?php echo esc_attr( $log->severity ); ?>"><?php echo esc_html( $logspress_labels[ $log->severity ] ?? $log->severity ); ?></span>
	</h1>
	<p><a href="<?php echo esc_url( $logspress_back ); ?>">&larr; <?php esc_html_e( 'Back to logs', 'logspress' ); ?></a></p>

	<table class="widefat striped logspress-detail">
		<tbody>
			<tr>
				<th><?php esc_html_e( 'Message', 'logspress' ); ?></th>
				<td><strong><?php echo esc_html( $log->message ); ?></strong></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Date', 'logspress' ); ?></th>
				<td><?php echo esc_html( \LogsPress\format_date( $log->created_at ) ); ?> <span class="logspress-muted">(<?php echo esc_html( $log->created_at ); ?> UTC)</span></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Event', 'logspress' ); ?></th>
				<td><code><?php echo esc_html( $log->event ); ?></code></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Object', 'logspress' ); ?></th>
				<td>
					<?php
					if ( '' === (string) $log->object_type ) {
						echo '&mdash;';
					} else {
						echo esc_html( $log->object_type . ': ' . $log->object_name . ( $log->object_id ? ' #' . $log->object_id : '' ) );
					}
					?>
					<?php if ( $logspress_edit_url ) : ?>
						&nbsp;<a href="<?php echo esc_url( $logspress_edit_url ); ?>"><?php esc_html_e( 'Edit', 'logspress' ); ?></a>
					<?php endif; ?>
					<?php if ( $logspress_history_url ) : ?>
						&nbsp;|&nbsp;<a href="<?php echo esc_url( $logspress_history_url ); ?>"><?php esc_html_e( 'Full history', 'logspress' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'User', 'logspress' ); ?></th>
				<td>
					<?php
					if ( (int) $log->user_id ) {
						echo esc_html( $log->user_login . ' (#' . $log->user_id . ') — ' . \LogsPress\role_label( (string) $log->user_role ) );
					} else {
						esc_html_e( 'System / visitor', 'logspress' );
					}
					?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'IP', 'logspress' ); ?></th>
				<td><?php echo $log->ip ? esc_html( $log->ip ) : '&mdash;'; ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'User agent', 'logspress' ); ?></th>
				<td><?php echo $log->user_agent ? esc_html( $log->user_agent ) : '&mdash;'; ?></td>
			</tr>
			<?php if ( $logspress_request ) : ?>
				<tr>
					<th><?php esc_html_e( 'Request', 'logspress' ); ?></th>
					<td>
						<code><?php echo esc_html( strtoupper( (string) ( $logspress_request['method'] ?? '' ) ) . ' ' . ( $logspress_request['path'] ?? '' ) ); ?></code>
						<span class="logspress-muted"><?php echo esc_html( (string) ( $logspress_request['source'] ?? '' ) ); ?></span>
					</td>
				</tr>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $logspress_changes ) : ?>
		<h2>
			<?php
			/* translators: %d: number of changes. */
			echo esc_html( sprintf( _n( '%d change', '%d changes', count( $logspress_changes ), 'logspress' ), count( $logspress_changes ) ) );
			?>
		</h2>
		<?php foreach ( $logspress_changes as $logspress_key => $logspress_change ) : ?>
			<div class="logspress-change">
				<h3>
					<?php echo esc_html( $logspress_change['label'] ?? $logspress_key ); ?>
					<?php if ( ! empty( $logspress_change['masked'] ) ) : ?>
						<span class="logspress-muted"><?php esc_html_e( '(value hidden)', 'logspress' ); ?></span>
					<?php endif; ?>
					<?php if ( isset( $logspress_change['diff'] ) ) : ?>
						<span class="logspress-muted">
							<?php
							/* translators: 1: old size, 2: new size. */
							echo esc_html( sprintf( __( 'large value, showing changed lines only (%1$s → %2$s)', 'logspress' ), size_format( (int) ( $logspress_change['old_length'] ?? 0 ) ), size_format( (int) ( $logspress_change['new_length'] ?? 0 ) ) ) );
							?>
						</span>
					<?php endif; ?>
				</h3>
				<?php echo \LogsPress\Diff::render( (array) $logspress_change ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Diff::render(). ?>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>

	<?php if ( $logspress_context ) : ?>
		<h2><?php esc_html_e( 'Details', 'logspress' ); ?></h2>
		<pre class="logspress-json"><?php echo esc_html( (string) wp_json_encode( $logspress_context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
	<?php endif; ?>
</div>
