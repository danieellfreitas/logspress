<?php
/**
 * Central logging API.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Logger {

	/**
	 * Re-entrancy guard (a hook fired while writing a log must not write another log).
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Writes a log entry.
	 *
	 * @param string $event Event slug, e.g. `post_updated`.
	 * @param array  $args {
	 *     @type string   $severity    info|notice|warning|critical. Default info.
	 *     @type string   $object_type post, user, plugin, option...
	 *     @type int|null $object_id   Object ID.
	 *     @type string   $object_name Human readable object name.
	 *     @type string   $message     Human readable message.
	 *     @type array    $context     Extra data (changes, diffs...). Stored as JSON.
	 *     @type int|null $user_id     Acting user. Defaults to the current user.
	 * }
	 * @return int Log ID, or 0 when nothing was written.
	 */
	public static function log( string $event, array $args = array() ): int {
		global $wpdb;

		if ( self::$writing ) {
			return 0;
		}

		$args = wp_parse_args(
			$args,
			array(
				'severity'    => 'info',
				'object_type' => '',
				'object_id'   => null,
				'object_name' => '',
				'message'     => '',
				'context'     => array(),
				'user_id'     => null,
			)
		);

		if ( ! apply_filters( 'logspress_should_log', true, $event, $args ) ) {
			return 0;
		}

		self::$writing = true;

		try {
			$user_id = null !== $args['user_id']
				? (int) $args['user_id']
				: ( function_exists( 'get_current_user_id' ) && did_action( 'plugins_loaded' ) ? get_current_user_id() : 0 );
			$user    = $user_id && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;

			$context            = is_array( $args['context'] ) ? $args['context'] : array();
			$context['request'] = request_info();

			$data = array(
				'created_at'  => current_time( 'mysql', true ),
				'severity'    => is_valid_severity( (string) $args['severity'] ) ? $args['severity'] : 'info',
				'event'       => substr( sanitize_key( $event ), 0, 64 ),
				'object_type' => substr( sanitize_key( (string) $args['object_type'] ), 0, 32 ),
				'object_id'   => null !== $args['object_id'] && '' !== $args['object_id'] ? absint( $args['object_id'] ) : null,
				'object_name' => mb_substr( wp_strip_all_tags( (string) $args['object_name'] ), 0, 255 ),
				'user_id'     => $user ? (int) $user->ID : 0,
				'user_login'  => $user ? substr( $user->user_login, 0, 60 ) : '',
				'user_role'   => $user ? substr( user_primary_role( $user ), 0, 64 ) : '',
				'ip'          => substr( get_client_ip(), 0, 45 ),
				'user_agent'  => get_user_agent(),
				'message'     => wp_strip_all_tags( (string) $args['message'] ),
				'context'     => wp_json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ),
			);

			$data = apply_filters( 'logspress_log_data', $data, $event, $args );
			if ( ! is_array( $data ) ) {
				return 0;
			}

			if ( ! $wpdb->insert( Installer::table(), $data ) ) {
				return 0;
			}

			$id = (int) $wpdb->insert_id;
		} finally {
			self::$writing = false;
		}

		/**
		 * Fires after a log entry was written. Alerts listen here.
		 *
		 * @param int   $id   Log ID.
		 * @param array $data Row data.
		 */
		do_action( 'logspress_event_logged', $id, $data );

		return $id;
	}
}
