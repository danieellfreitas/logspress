<?php
/**
 * Plugin bootstrap: wires every module.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * @var Plugin|null
	 */
	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		Installer::maybe_upgrade();
		Settings::register_hooks();

		foreach ( $this->loggers() as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$logger = new $class();
			if ( $logger instanceof Loggers\Base_Logger ) {
				$logger->register();
			}
		}

		Health_Monitor::register();
		( new Alerts() )->register();

		add_action( 'init', array( $this, 'on_init' ) );
		add_action( 'logspress_purge_logs', array( Log_Repository::class, 'purge_expired' ) );

		if ( is_admin() ) {
			( new Admin\Admin() )->register();
		}
	}

	public function on_init(): void {
		Installer::ensure_schedule();
	}

	/**
	 * Logger classes to load. Use the `logspress_loggers` filter to add or remove loggers.
	 *
	 * @return string[]
	 */
	private function loggers(): array {
		return (array) apply_filters(
			'logspress_loggers',
			array(
				Loggers\Posts_Logger::class,
				Loggers\Users_Logger::class,
				Loggers\Auth_Logger::class,
				Loggers\Plugins_Themes_Logger::class,
				Loggers\Core_Logger::class,
				Loggers\Options_Logger::class,
				Loggers\Media_Logger::class,
				Loggers\Comments_Logger::class,
				Loggers\Terms_Logger::class,
				Loggers\Menus_Widgets_Logger::class,
			)
		);
	}
}
