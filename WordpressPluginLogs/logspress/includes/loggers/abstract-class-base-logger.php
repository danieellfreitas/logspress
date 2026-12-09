<?php
/**
 * Base class for loggers. A logger hooks into WordPress and calls Logger::log().
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Logger;

defined( 'ABSPATH' ) || exit;

abstract class Base_Logger {

	/**
	 * Registers the WordPress hooks of this logger.
	 */
	abstract public function register(): void;

	/**
	 * @see Logger::log()
	 */
	protected function log( string $event, array $args = array() ): int {
		return Logger::log( $event, $args );
	}
}
