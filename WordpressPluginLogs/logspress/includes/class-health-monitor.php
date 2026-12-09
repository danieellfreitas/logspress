<?php
/**
 * Site health checks: run hourly by cron, shown in LogsPress > Site Health and in Tools > Site Health.
 * A check turning critical is logged (and therefore alerted); recovering is logged too.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Health_Monitor {

	const OPTION = 'logspress_health_last';

	public static function register(): void {
		add_action( Installer::CRON_HEALTH, array( self::class, 'run_and_store' ) );
		add_filter( 'site_status_tests', array( self::class, 'register_site_health_test' ) );
	}

	/**
	 * Runs all checks, logs status transitions and stores the snapshot.
	 *
	 * @return array{time:int,checks:array}
	 */
	public static function run_and_store(): array {
		$checks   = self::run_checks();
		$previous = get_option( self::OPTION, array() );
		$before   = array();

		if ( ! empty( $previous['checks'] ) && is_array( $previous['checks'] ) ) {
			foreach ( $previous['checks'] as $check ) {
				$before[ $check['id'] ] = $check['status'];
			}
		}

		foreach ( $checks as $check ) {
			$was = $before[ $check['id'] ] ?? 'good';

			if ( 'critical' === $check['status'] && 'critical' !== $was ) {
				Logger::log(
					'health_critical',
					array(
						'severity'    => 'critical',
						'object_type' => 'health',
						'object_name' => $check['label'],
						/* translators: 1: check label, 2: current value. */
						'message'     => sprintf( __( 'Site health critical: %1$s (%2$s)', 'logspress' ), $check['label'], $check['value'] ),
						'context'     => array( 'check' => $check ),
					)
				);
			} elseif ( 'critical' !== $check['status'] && 'critical' === $was ) {
				Logger::log(
					'health_recovered',
					array(
						'object_type' => 'health',
						'object_name' => $check['label'],
						/* translators: 1: check label, 2: current value. */
						'message'     => sprintf( __( 'Site health recovered: %1$s (%2$s)', 'logspress' ), $check['label'], $check['value'] ),
						'context'     => array( 'check' => $check ),
					)
				);
			}
		}

		$snapshot = array(
			'time'   => time(),
			'checks' => $checks,
		);
		update_option( self::OPTION, $snapshot, false );

		return $snapshot;
	}

	/**
	 * @return array<int,array{id:string,label:string,status:string,value:string,description:string}>
	 */
	public static function run_checks(): array {
		$methods = array(
			'check_php',
			'check_wordpress',
			'check_updates',
			'check_https',
			'check_debug_display',
			'check_file_editor',
			'check_disk',
			'check_memory',
			'check_uploads',
			'check_cron',
			'check_fatal_errors',
			'check_failed_logins',
			'check_admins',
			'check_database',
		);

		$checks = array();
		foreach ( $methods as $method ) {
			try {
				$check = self::{$method}();
				if ( $check ) {
					$checks[] = $check;
				}
			} catch ( \Throwable $e ) {
				$checks[] = self::result( $method, $method, 'warning', __( 'Check failed', 'logspress' ), $e->getMessage() );
			}
		}

		return (array) apply_filters( 'logspress_health_checks', $checks );
	}

	/* ------------------------------------------------------------------ */
	/* Checks                                                              */
	/* ------------------------------------------------------------------ */

	private static function check_php(): array {
		$status = 'good';
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			$status = 'critical';
		} elseif ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
			$status = 'warning';
		}
		return self::result(
			'php_version',
			__( 'PHP version', 'logspress' ),
			$status,
			PHP_VERSION,
			'good' === $status ? '' : __( 'This PHP version no longer receives security updates. Ask your host to upgrade PHP.', 'logspress' )
		);
	}

	private static function check_wordpress(): array {
		$current = (string) get_bloginfo( 'version' );
		$latest  = '';
		$updates = get_site_transient( 'update_core' );

		if ( is_object( $updates ) && ! empty( $updates->updates ) ) {
			foreach ( $updates->updates as $update ) {
				if ( isset( $update->response ) && 'upgrade' === $update->response ) {
					$latest = (string) $update->current;
					break;
				}
			}
		}

		return self::result(
			'wp_version',
			__( 'WordPress version', 'logspress' ),
			$latest ? 'warning' : 'good',
			$latest ? $current . ' → ' . $latest : $current,
			$latest ? __( 'A WordPress update is available.', 'logspress' ) : ''
		);
	}

	private static function check_updates(): array {
		$plugins = get_site_transient( 'update_plugins' );
		$themes  = get_site_transient( 'update_themes' );
		$p       = is_object( $plugins ) && ! empty( $plugins->response ) ? count( (array) $plugins->response ) : 0;
		$t       = is_object( $themes ) && ! empty( $themes->response ) ? count( (array) $themes->response ) : 0;

		return self::result(
			'pending_updates',
			__( 'Plugin and theme updates', 'logspress' ),
			$p + $t > 0 ? 'warning' : 'good',
			/* translators: 1: number of plugins, 2: number of themes. */
			sprintf( __( '%1$d plugin(s), %2$d theme(s) pending', 'logspress' ), $p, $t ),
			$p + $t > 0 ? __( 'Outdated plugins and themes are the most common way sites get hacked.', 'logspress' ) : ''
		);
	}

	private static function check_https(): array {
		$https = function_exists( 'wp_is_using_https' ) ? wp_is_using_https() : 0 === strpos( home_url(), 'https://' );
		return self::result(
			'https',
			__( 'HTTPS', 'logspress' ),
			$https ? 'good' : 'warning',
			$https ? __( 'Enabled', 'logspress' ) : __( 'Not used', 'logspress' ),
			$https ? '' : __( 'The site URL does not use HTTPS.', 'logspress' )
		);
	}

	private static function check_debug_display(): array {
		$display = defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
		return self::result(
			'debug_display',
			__( 'Error display', 'logspress' ),
			$display ? 'warning' : 'good',
			$display ? __( 'Errors are shown to visitors', 'logspress' ) : __( 'Hidden', 'logspress' ),
			$display ? __( 'WP_DEBUG_DISPLAY is on: PHP errors can leak paths and details. Turn it off in production.', 'logspress' ) : ''
		);
	}

	private static function check_file_editor(): array {
		$disabled = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
		return self::result(
			'file_editor',
			__( 'Built-in file editor', 'logspress' ),
			$disabled ? 'good' : 'warning',
			$disabled ? __( 'Disabled', 'logspress' ) : __( 'Enabled', 'logspress' ),
			$disabled ? '' : __( "Add define( 'DISALLOW_FILE_EDIT', true ); to wp-config.php so a stolen admin account cannot edit PHP files.", 'logspress' )
		);
	}

	private static function check_disk(): ?array {
		if ( ! function_exists( 'disk_free_space' ) ) {
			return null;
		}
		$free = @disk_free_space( ABSPATH ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $free ) {
			return null;
		}

		$critical = (int) apply_filters( 'logspress_disk_critical_bytes', 200 * MB_IN_BYTES );
		$warning  = (int) apply_filters( 'logspress_disk_warning_bytes', GB_IN_BYTES );
		$status   = 'good';
		if ( $free < $critical ) {
			$status = 'critical';
		} elseif ( $free < $warning ) {
			$status = 'warning';
		}

		return self::result(
			'disk_space',
			__( 'Free disk space', 'logspress' ),
			$status,
			size_format( $free, 1 ),
			'good' === $status ? '' : __( 'The server is running out of disk space: uploads, updates and backups may fail.', 'logspress' )
		);
	}

	private static function check_memory(): array {
		$limit  = (string) ini_get( 'memory_limit' );
		$bytes  = '-1' === $limit ? -1 : wp_convert_hr_to_bytes( $limit );
		$status = 'good';
		if ( -1 !== $bytes && $bytes < 64 * MB_IN_BYTES ) {
			$status = 'critical';
		} elseif ( -1 !== $bytes && $bytes < 128 * MB_IN_BYTES ) {
			$status = 'warning';
		}

		return self::result(
			'memory_limit',
			__( 'PHP memory limit', 'logspress' ),
			$status,
			/* translators: 1: PHP memory_limit, 2: WP_MEMORY_LIMIT. */
			sprintf( __( '%1$s (WP_MEMORY_LIMIT: %2$s)', 'logspress' ), '-1' === $limit ? __( 'unlimited', 'logspress' ) : $limit, defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '?' ),
			'good' === $status ? '' : __( 'A low memory limit causes fatal errors on heavier pages (page builders, WooCommerce...).', 'logspress' )
		);
	}

	private static function check_uploads(): array {
		$uploads  = wp_upload_dir( null, false );
		$writable = empty( $uploads['error'] ) && wp_is_writable( $uploads['basedir'] );
		return self::result(
			'uploads_writable',
			__( 'Uploads folder', 'logspress' ),
			$writable ? 'good' : 'critical',
			$writable ? __( 'Writable', 'logspress' ) : __( 'Not writable', 'logspress' ),
			$writable ? '' : __( 'Media uploads will fail. Check the folder permissions.', 'logspress' )
		);
	}

	private static function check_cron(): array {
		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$overdue  = 0;
		$crons    = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();

		foreach ( (array) $crons as $timestamp => $hooks ) {
			if ( (int) $timestamp < time() - HOUR_IN_SECONDS ) {
				$overdue += count( (array) $hooks );
			}
		}

		$description = '';
		if ( $overdue ) {
			$description = __( 'Scheduled tasks are running late: backups, scheduled posts and update checks may not run.', 'logspress' );
		}
		if ( $disabled ) {
			$description .= ' ' . __( 'DISABLE_WP_CRON is set: make sure a real server cron job calls wp-cron.php.', 'logspress' );
		}

		return self::result(
			'cron',
			__( 'Scheduled tasks (WP-Cron)', 'logspress' ),
			$overdue ? 'warning' : 'good',
			/* translators: %d: number of overdue events. */
			sprintf( __( '%d overdue by more than 1 hour', 'logspress' ), $overdue ),
			trim( $description )
		);
	}

	private static function check_fatal_errors(): array {
		$count  = Log_Repository::count_since( 'php_fatal_error', DAY_IN_SECONDS );
		$status = 'good';
		if ( $count >= 10 ) {
			$status = 'critical';
		} elseif ( $count > 0 ) {
			$status = 'warning';
		}
		return self::result(
			'fatal_errors',
			__( 'PHP fatal errors (24h)', 'logspress' ),
			$status,
			(string) $count,
			$count ? __( 'Check the "php_fatal_error" entries in the activity log.', 'logspress' ) : ''
		);
	}

	private static function check_failed_logins(): array {
		$count = Log_Repository::count_since( 'user_login_failed', DAY_IN_SECONDS );
		return self::result(
			'failed_logins',
			__( 'Failed logins (24h)', 'logspress' ),
			$count > 50 ? 'warning' : 'good',
			(string) $count,
			$count > 50 ? __( 'Many failed logins: consider a login rate limiter or two-factor authentication.', 'logspress' ) : ''
		);
	}

	private static function check_admins(): array {
		$admins = get_users(
			array(
				'role'        => 'administrator',
				'fields'      => 'ID',
				'number'      => 100,
				'count_total' => false,
			)
		);
		$count  = count( $admins );
		return self::result(
			'administrators',
			__( 'Administrator accounts', 'logspress' ),
			$count > 5 ? 'warning' : 'good',
			(string) $count,
			$count > 5 ? __( 'Many administrator accounts: review who really needs full access.', 'logspress' ) : ''
		);
	}

	private static function check_database(): array {
		global $wpdb;
		$size = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s', DB_NAME )
		);
		$logs = Log_Repository::count_all();

		return self::result(
			'database',
			__( 'Database', 'logspress' ),
			'good',
			/* translators: 1: database size, 2: number of log entries. */
			sprintf( __( '%1$s · %2$s log entries', 'logspress' ), $size ? size_format( $size, 1 ) : '?', number_format_i18n( $logs ) ),
			''
		);
	}

	/* ------------------------------------------------------------------ */
	/* Tools > Site Health integration                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function register_site_health_test( $tests ) {
		$tests['direct']['logspress'] = array(
			'label' => __( 'LogsPress monitoring', 'logspress' ),
			'test'  => array( self::class, 'site_health_test' ),
		);
		return $tests;
	}

	public static function site_health_test(): array {
		$checks = self::run_checks();
		$issues = array_filter(
			$checks,
			static function ( $check ) {
				return 'good' !== $check['status'];
			}
		);
		$worst  = $issues ? 'recommended' : 'good';
		if ( in_array( 'critical', wp_list_pluck( $issues, 'status' ), true ) ) {
			$worst = 'critical';
		}

		$description = '<p>' . esc_html__( 'Checks performed by the LogsPress plugin.', 'logspress' ) . '</p>';
		if ( $issues ) {
			$description .= '<ul>';
			foreach ( $issues as $issue ) {
				$description .= '<li><strong>' . esc_html( $issue['label'] ) . ':</strong> ' . esc_html( $issue['value'] ) . ( $issue['description'] ? ' — ' . esc_html( $issue['description'] ) : '' ) . '</li>';
			}
			$description .= '</ul>';
		}

		return array(
			'label'       => $issues
				/* translators: %d: number of issues. */
				? sprintf( _n( 'LogsPress found %d issue', 'LogsPress found %d issues', count( $issues ), 'logspress' ), count( $issues ) )
				: __( 'LogsPress: all monitored checks passed', 'logspress' ),
			'status'      => $worst,
			'badge'       => array(
				'label' => __( 'Security', 'logspress' ),
				'color' => 'blue',
			),
			'description' => $description,
			'actions'     => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=logspress-health' ) ), esc_html__( 'Open LogsPress Site Health', 'logspress' ) ),
			'test'        => 'logspress',
		);
	}

	private static function result( string $id, string $label, string $status, string $value, string $description = '' ): array {
		return array(
			'id'          => $id,
			'label'       => $label,
			'status'      => $status,
			'value'       => $value,
			'description' => $description,
		);
	}
}
