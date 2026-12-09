<?php
/**
 * Authentication: login, logout, failed logins (with brute force detection) and password resets.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Settings;
use function LogsPress\get_client_ip;
use function LogsPress\role_label;
use function LogsPress\user_primary_role;

defined( 'ABSPATH' ) || exit;

class Auth_Logger extends Base_Logger {

	public function register(): void {
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'wp_logout', array( $this, 'on_logout' ), 10, 1 );
		add_action( 'wp_login_failed', array( $this, 'on_login_failed' ), 10, 1 );
		add_action( 'retrieve_password', array( $this, 'on_retrieve_password' ), 10, 1 );
		add_action( 'after_password_reset', array( $this, 'on_password_reset' ), 10, 1 );
	}

	/**
	 * @param string   $user_login Login.
	 * @param \WP_User $user       User.
	 */
	public function on_login( $user_login, $user ): void {
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$this->log(
			'user_login',
			array(
				'object_type' => 'user',
				'object_id'   => $user->ID,
				'object_name' => $user->user_login,
				'user_id'     => $user->ID,
				/* translators: 1: user login, 2: role name. */
				'message'     => sprintf( __( 'User "%1$s" logged in (%2$s)', 'logspress' ), $user->user_login, role_label( user_primary_role( $user ) ) ),
			)
		);
	}

	/**
	 * @param int $user_id User ID (WP 5.5+).
	 */
	public function on_logout( $user_id = 0 ): void {
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return;
		}
		$this->log(
			'user_logout',
			array(
				'object_type' => 'user',
				'object_id'   => $user->ID,
				'object_name' => $user->user_login,
				'user_id'     => $user->ID,
				/* translators: %s: user login. */
				'message'     => sprintf( __( 'User "%s" logged out', 'logspress' ), $user->user_login ),
			)
		);
	}

	/**
	 * Logs failed logins and detects brute force attempts per IP.
	 * Once the threshold is reached, individual failures from that IP stop being logged until the window ends.
	 *
	 * @param string $username Username or e-mail used.
	 */
	public function on_login_failed( $username ): void {
		$username = sanitize_user( (string) $username );
		$raw_ip   = get_client_ip( false );
		$limit    = (int) Settings::get( 'bruteforce_attempts' );
		$minutes  = (int) Settings::get( 'bruteforce_minutes' );
		$key      = 'logspress_bf_' . md5( $raw_ip );

		$state = get_transient( $key );
		if ( ! is_array( $state ) ) {
			$state = array(
				'count'   => 0,
				'start'   => time(),
				'alerted' => false,
			);
		}
		++$state['count'];

		if ( $state['count'] <= $limit ) {
			$this->log(
				'user_login_failed',
				array(
					'severity'    => 'warning',
					'object_type' => 'user',
					'object_id'   => $this->user_id_for( $username ),
					'object_name' => $username,
					'user_id'     => 0,
					/* translators: %s: username. */
					'message'     => sprintf( __( 'Failed login for "%s"', 'logspress' ), $username ),
					'context'     => array( 'user_exists' => (bool) $this->user_id_for( $username ) ),
				)
			);
		}

		if ( $state['count'] >= $limit && ! $state['alerted'] ) {
			$state['alerted'] = true;
			$this->log(
				'login_bruteforce',
				array(
					'severity'    => 'critical',
					'object_type' => 'user',
					'object_name' => $username,
					'user_id'     => 0,
					/* translators: 1: number of attempts, 2: IP address, 3: minutes. */
					'message'     => sprintf( __( 'Possible brute force: %1$d failed logins from IP %2$s in less than %3$d minutes', 'logspress' ), $state['count'], get_client_ip(), $minutes ),
					'context'     => array(
						'attempts'      => $state['count'],
						'last_username' => $username,
						'window_min'    => $minutes,
					),
				)
			);
		}

		$ttl = max( 1, $minutes * MINUTE_IN_SECONDS - ( time() - (int) $state['start'] ) );
		set_transient( $key, $state, $ttl );
	}

	/**
	 * @param string $user_login Login.
	 */
	public function on_retrieve_password( $user_login ): void {
		$this->log(
			'password_reset_requested',
			array(
				'severity'    => 'notice',
				'object_type' => 'user',
				'object_id'   => $this->user_id_for( (string) $user_login ),
				'object_name' => (string) $user_login,
				/* translators: %s: user login. */
				'message'     => sprintf( __( 'Password reset requested for "%s"', 'logspress' ), $user_login ),
			)
		);
	}

	/**
	 * @param \WP_User $user User.
	 */
	public function on_password_reset( $user ): void {
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$this->log(
			'password_reset',
			array(
				'severity'    => in_array( 'administrator', (array) $user->roles, true ) ? 'warning' : 'notice',
				'object_type' => 'user',
				'object_id'   => $user->ID,
				'object_name' => $user->user_login,
				'user_id'     => $user->ID,
				/* translators: %s: user login. */
				'message'     => sprintf( __( 'Password reset completed for "%s"', 'logspress' ), $user->user_login ),
			)
		);
	}

	private function user_id_for( string $login ): ?int {
		if ( '' === $login ) {
			return null;
		}
		$user = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		return $user ? (int) $user->ID : null;
	}
}
