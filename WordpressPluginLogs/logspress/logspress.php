<?php
/**
 * Plugin Name:       LogsPress
 * Description:       Activity logs, detailed change tracking (with diffs), site health monitoring and alerts for critical events.
 * Version:           0.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Daniel Freitas
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       logspress
 * Domain Path:       /languages
 *
 * @package LogsPress
 */

defined( 'ABSPATH' ) || exit;

define( 'LOGSPRESS_VERSION', '0.0.1' );
define( 'LOGSPRESS_DB_VERSION', '1' );
define( 'LOGSPRESS_FILE', __FILE__ );
define( 'LOGSPRESS_DIR', plugin_dir_path( __FILE__ ) );
define( 'LOGSPRESS_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoloader.
 *
 * LogsPress\Foo_Bar           => includes/class-foo-bar.php
 * LogsPress\Loggers\Foo_Bar   => includes/loggers/class-foo-bar.php (or abstract-class-foo-bar.php)
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'LogsPress\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class, strlen( $prefix ) ) );
		$name  = strtolower( str_replace( '_', '-', array_pop( $parts ) ) );
		$dir   = LOGSPRESS_DIR . 'includes/';
		if ( $parts ) {
			$dir .= strtolower( implode( '/', $parts ) ) . '/';
		}

		foreach ( array( 'class-', 'abstract-class-' ) as $file_prefix ) {
			$file = $dir . $file_prefix . $name . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
);

require_once LOGSPRESS_DIR . 'includes/helpers.php';

register_activation_hook( __FILE__, array( \LogsPress\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \LogsPress\Installer::class, 'deactivate' ) );

// Registered as early as possible so fatal errors from later plugins/themes are caught.
\LogsPress\Error_Monitor::register();

add_action( 'plugins_loaded', array( \LogsPress\Plugin::class, 'instance' ) );
