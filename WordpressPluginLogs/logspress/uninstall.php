<?php
/**
 * Removes LogsPress data when the plugin is deleted (unless "keep data" is enabled).
 *
 * @package LogsPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$logspress_settings = get_option( 'logspress_settings', array() );
if ( is_array( $logspress_settings ) && ! empty( $logspress_settings['keep_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}logspress_logs" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange

delete_option( 'logspress_settings' );
delete_option( 'logspress_db_version' );
delete_option( 'logspress_health_last' );

wp_clear_scheduled_hook( 'logspress_purge_logs' );
wp_clear_scheduled_hook( 'logspress_health_check' );

// Transients (brute force counters, alert throttles, fatal error dedupe).
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_logspress_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_logspress_' ) . '%'
	)
);
