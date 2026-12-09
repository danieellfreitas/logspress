<?php
/**
 * Captures PHP fatal errors.
 *
 * WordPress' own fatal error handler (recovery mode) runs first on shutdown and usually ends the
 * request with wp_die(), so the error is captured through the `wp_php_error_message` filter it
 * applies; our own shutdown function covers the case where that handler is disabled.
 *
 * Messages are not translated on purpose: this may run before translations are available.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Error_Monitor {

	const FATAL_TYPES = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/**
	 * @var bool
	 */
	private static $handled = false;

	public static function register(): void {
		register_shutdown_function( array( self::class, 'on_shutdown' ) );
		add_filter( 'wp_php_error_message', array( self::class, 'on_wp_error_message' ), 10, 2 );
	}

	/**
	 * @param string $message HTML message (returned untouched).
	 * @param array  $error   error_get_last() data.
	 * @return string
	 */
	public static function on_wp_error_message( $message, $error ) {
		self::record( is_array( $error ) ? $error : array() );
		return $message;
	}

	public static function on_shutdown(): void {
		$error = error_get_last();
		if ( is_array( $error ) ) {
			self::record( $error );
		}
	}

	private static function record( array $error ): void {
		if ( self::$handled || empty( $error['type'] ) || ! in_array( (int) $error['type'], self::FATAL_TYPES, true ) ) {
			return;
		}
		self::$handled = true;

		try {
			$file    = (string) ( $error['file'] ?? '' );
			$line    = (int) ( $error['line'] ?? 0 );
			$message = (string) ( $error['message'] ?? '' );

			if ( false !== strpos( $message, 'Allowed memory size' ) && function_exists( 'wp_raise_memory_limit' ) ) {
				wp_raise_memory_limit( 'admin' );
			}

			// Same file + line is logged at most once per hour.
			$key = 'logspress_fatal_' . md5( $file . ':' . $line );
			if ( get_transient( $key ) ) {
				return;
			}
			set_transient( $key, 1, HOUR_IN_SECONDS );

			$first_line = (string) strtok( $message, "\n" );
			$relative   = 0 === strpos( $file, ABSPATH ) ? substr( $file, strlen( ABSPATH ) ) : $file;

			Logger::log(
				'php_fatal_error',
				array(
					'severity'    => 'critical',
					'object_type' => 'php',
					'object_name' => $relative . ':' . $line,
					'message'     => 'PHP fatal error: ' . mb_substr( $first_line, 0, 300 ),
					'context'     => array(
						'type'    => (int) $error['type'],
						'file'    => $relative,
						'line'    => $line,
						'details' => mb_substr( $message, 0, 5000 ),
					),
				)
			);
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Never make a fatal error worse.
		}
	}
}
