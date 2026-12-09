<?php
/**
 * Alerts: e-mail and webhook notifications for critical (or selected) events.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Alerts {

	public function register(): void {
		add_action( 'logspress_event_logged', array( $this, 'maybe_alert' ), 10, 2 );
		add_action( 'wp_ajax_logspress_test_alert', array( $this, 'ajax_test_alert' ) );
	}

	/**
	 * @param int   $id   Log ID.
	 * @param array $data Log row.
	 */
	public function maybe_alert( $id, $data ): void {
		if ( ! is_array( $data ) || ! self::should_alert( $data ) ) {
			return;
		}

		// Throttle: the same event on the same object alerts at most once per window.
		$key = 'logspress_alert_' . md5( $data['event'] . '|' . $data['object_type'] . '|' . $data['object_id'] . '|' . $data['object_name'] );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, (int) apply_filters( 'logspress_alert_throttle', 10 * MINUTE_IN_SECONDS, $data ) );

		self::send( (int) $id, $data, false );
	}

	public static function should_alert( array $data ): bool {
		$min    = (string) Settings::get( 'alert_min_severity' );
		$events = (array) Settings::get( 'alert_events' );
		$alert  = severity_rank( (string) $data['severity'] ) >= severity_rank( $min ) || in_array( $data['event'], $events, true );

		return (bool) apply_filters( 'logspress_should_alert', $alert, $data );
	}

	/**
	 * Sends the alert through every configured channel.
	 *
	 * @param int   $id       Log ID (0 for test alerts).
	 * @param array $data     Log row.
	 * @param bool  $blocking Wait for the webhook response (used by the test button).
	 * @return array{email:bool,webhook:bool|null}
	 */
	public static function send( int $id, array $data, bool $blocking ): array {
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$message = (string) $data['message'];
		$link    = $id ? admin_url( 'admin.php?page=logspress&log=' . $id ) : admin_url( 'admin.php?page=logspress' );
		$user    = $data['user_login'] ? $data['user_login'] . ( $data['user_role'] ? ' (' . $data['user_role'] . ')' : '' ) : __( 'System / visitor', 'logspress' );
		$date    = format_date( (string) $data['created_at'] );

		// E-mail.
		$lines = array(
			/* translators: %s: site name. */
			sprintf( __( 'LogsPress alert on %s', 'logspress' ), $site ),
			'',
			__( 'Event:', 'logspress' ) . ' ' . $data['event'],
			__( 'Severity:', 'logspress' ) . ' ' . strtoupper( (string) $data['severity'] ),
			__( 'Message:', 'logspress' ) . ' ' . $message,
			__( 'Object:', 'logspress' ) . ' ' . trim( $data['object_type'] . ' ' . $data['object_name'] . ( $data['object_id'] ? ' #' . $data['object_id'] : '' ) ),
			__( 'User:', 'logspress' ) . ' ' . $user,
			__( 'IP:', 'logspress' ) . ' ' . ( $data['ip'] ? $data['ip'] : '-' ),
			__( 'Date:', 'logspress' ) . ' ' . $date,
			__( 'Site:', 'logspress' ) . ' ' . home_url( '/' ),
			'',
			__( 'Details:', 'logspress' ) . ' ' . $link,
		);

		$recipients = self::recipients();
		$subject    = sprintf( '[LogsPress][%1$s] %2$s', $site, mb_substr( $message, 0, 150 ) );
		$email      = $recipients ? (bool) wp_mail( $recipients, $subject, implode( "\n", $lines ) ) : false;

		// Webhook.
		$webhook = null;
		$url     = (string) Settings::get( 'webhook_url' );
		if ( $url ) {
			$text     = sprintf( "[%1\$s] %2\$s\n%3\$s\n%4\$s: %5\$s | IP: %6\$s\n%7\$s", strtoupper( (string) $data['severity'] ), $site, $message, __( 'User', 'logspress' ), $user, $data['ip'] ? $data['ip'] : '-', $link );
			$response = wp_safe_remote_post(
				$url,
				array(
					'timeout'  => $blocking ? 10 : 3,
					'blocking' => $blocking,
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'body'     => wp_json_encode( self::webhook_payload( $text, $id, $data, $link ) ),
				)
			);
			if ( is_wp_error( $response ) ) {
				$webhook = false;
			} elseif ( $blocking ) {
				$code    = (int) wp_remote_retrieve_response_code( $response );
				$webhook = $code >= 200 && $code < 300;
			} else {
				$webhook = true;
			}
		}

		do_action( 'logspress_alert_sent', $id, $data, $email, $webhook );

		return array(
			'email'   => $email,
			'webhook' => $webhook,
		);
	}

	/**
	 * AJAX: "Send test alert" button on the settings screen.
	 */
	public function ajax_test_alert(): void {
		check_ajax_referer( 'logspress_test_alert', 'nonce' );
		if ( ! current_user_can( capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$user   = wp_get_current_user();
		$result = self::send(
			0,
			array(
				'event'       => 'test_alert',
				'severity'    => 'critical',
				'message'     => __( 'This is a LogsPress test alert. If you received it, alerts are working.', 'logspress' ),
				'object_type' => '',
				'object_id'   => null,
				'object_name' => '',
				'user_login'  => $user->user_login,
				'user_role'   => user_primary_role( $user ),
				'ip'          => get_client_ip(),
				'created_at'  => current_time( 'mysql', true ),
			),
			true
		);

		wp_send_json_success( $result );
	}

	/**
	 * @return string[]
	 */
	private static function recipients(): array {
		$emails = preg_split( '/[\s,;]+/', (string) Settings::get( 'alert_emails' ), -1, PREG_SPLIT_NO_EMPTY );
		$emails = array_filter( (array) $emails, 'is_email' );
		if ( ! $emails ) {
			$emails = array( (string) get_option( 'admin_email' ) );
		}
		return array_values( array_filter( (array) apply_filters( 'logspress_alert_recipients', $emails ) ) );
	}

	private static function webhook_payload( string $text, int $id, array $data, string $link ): array {
		switch ( Settings::get( 'webhook_format' ) ) {
			case 'slack':
				$payload = array( 'text' => $text );
				break;
			case 'discord':
				$payload = array( 'content' => mb_substr( $text, 0, 1900 ) );
				break;
			default:
				$payload = array(
					'text'   => $text,
					'site'   => home_url( '/' ),
					'log_id' => $id,
					'url'    => $link,
					'event'  => array(
						'event'       => $data['event'],
						'severity'    => $data['severity'],
						'message'     => $data['message'],
						'object_type' => $data['object_type'],
						'object_id'   => $data['object_id'],
						'object_name' => $data['object_name'],
						'user_login'  => $data['user_login'],
						'ip'          => $data['ip'],
						'created_at'  => $data['created_at'],
					),
				);
		}
		return (array) apply_filters( 'logspress_webhook_payload', $payload, $data );
	}
}
