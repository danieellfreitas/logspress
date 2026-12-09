<?php
/**
 * Activation, deactivation, database schema and cron scheduling.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Installer {

	const DB_VERSION_OPTION = 'logspress_db_version';
	const CRON_PURGE        = 'logspress_purge_logs';
	const CRON_HEALTH       = 'logspress_health_check';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logspress_logs';
	}

	public static function activate(): void {
		self::create_tables();
		self::ensure_schedule();

		Logger::log(
			'plugin_activated',
			array(
				'severity'    => 'notice',
				'object_type' => 'plugin',
				'object_name' => 'LogsPress',
				'message'     => __( 'Plugin "LogsPress" activated', 'logspress' ),
			)
		);
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_PURGE );
		wp_clear_scheduled_hook( self::CRON_HEALTH );
	}

	/**
	 * Creates/updates the table when the schema version changes (also covers new multisite sites).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== LOGSPRESS_DB_VERSION ) {
			self::create_tables();
		}
	}

	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  severity varchar(20) NOT NULL DEFAULT 'info',
  event varchar(64) NOT NULL DEFAULT '',
  object_type varchar(32) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned DEFAULT NULL,
  object_name varchar(255) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_login varchar(60) NOT NULL DEFAULT '',
  user_role varchar(64) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  message text NOT NULL,
  context longtext NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY event (event),
  KEY severity (severity),
  KEY user_id (user_id),
  KEY object (object_type,object_id)
) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, LOGSPRESS_DB_VERSION );
	}

	public static function ensure_schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PURGE );
		}
		if ( ! wp_next_scheduled( self::CRON_HEALTH ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HEALTH );
		}
	}
}
