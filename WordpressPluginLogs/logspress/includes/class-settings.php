<?php
/**
 * Plugin settings (single option array).
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION = 'logspress_settings';
	const GROUP  = 'logspress_settings_group';

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'retention_days'         => 90,
			'anonymize_ip'           => 0,
			'log_options'            => 1,
			'alert_emails'           => '',
			'alert_min_severity'     => 'critical',
			'alert_events'           => array( 'plugin_installed', 'theme_installed', 'logspress_settings_updated' ),
			'webhook_url'            => '',
			'webhook_format'         => 'generic',
			'bruteforce_attempts'    => 5,
			'bruteforce_minutes'     => 10,
			'keep_data_on_uninstall' => 0,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function register_hooks(): void {
		add_action( 'update_option_' . self::OPTION, array( self::class, 'on_updated' ), 10, 2 );
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$in       = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		$out['retention_days']         = min( 3650, max( 1, absint( $in['retention_days'] ?? $defaults['retention_days'] ) ) );
		$out['anonymize_ip']           = empty( $in['anonymize_ip'] ) ? 0 : 1;
		$out['log_options']            = empty( $in['log_options'] ) ? 0 : 1;
		$out['keep_data_on_uninstall'] = empty( $in['keep_data_on_uninstall'] ) ? 0 : 1;

		// E-mails: comma or newline separated.
		$emails = preg_split( '/[\s,;]+/', (string) ( $in['alert_emails'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
		$emails = array_filter( array_map( 'sanitize_email', (array) $emails ), 'is_email' );
		$out['alert_emails'] = implode( ', ', array_unique( $emails ) );

		$severity                  = sanitize_key( $in['alert_min_severity'] ?? '' );
		$out['alert_min_severity'] = is_valid_severity( $severity ) ? $severity : $defaults['alert_min_severity'];

		$events = $in['alert_events'] ?? array();
		if ( ! is_array( $events ) ) {
			$events = preg_split( '/[\s,;]+/', (string) $events, -1, PREG_SPLIT_NO_EMPTY );
		}
		$out['alert_events'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $events ) ) ) );

		$url = esc_url_raw( trim( (string) ( $in['webhook_url'] ?? '' ) ) );
		if ( '' !== $url && 0 !== strpos( $url, 'https://' ) ) {
			add_settings_error( self::OPTION, 'logspress_webhook', __( 'The webhook URL must use https://. It was not saved.', 'logspress' ) );
			$url = '';
		}
		$out['webhook_url'] = $url;

		$format                = sanitize_key( $in['webhook_format'] ?? '' );
		$out['webhook_format'] = in_array( $format, array( 'generic', 'slack', 'discord' ), true ) ? $format : 'generic';

		$out['bruteforce_attempts'] = min( 1000, max( 2, absint( $in['bruteforce_attempts'] ?? $defaults['bruteforce_attempts'] ) ) );
		$out['bruteforce_minutes']  = min( 1440, max( 1, absint( $in['bruteforce_minutes'] ?? $defaults['bruteforce_minutes'] ) ) );

		return $out;
	}

	/**
	 * Logs changes to LogsPress' own settings (someone disabling alerts is worth knowing about).
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 */
	public static function on_updated( $old, $new ): void {
		$old     = wp_parse_args( is_array( $old ) ? $old : array(), self::defaults() );
		$new     = wp_parse_args( is_array( $new ) ? $new : array(), self::defaults() );
		$changes = array();

		foreach ( $new as $key => $value ) {
			$change = Diff::compare( $old[ $key ] ?? null, $value, $key, 'webhook_url' === $key );
			if ( $change ) {
				$changes[ $key ] = $change;
			}
		}

		if ( ! $changes ) {
			return;
		}

		Logger::log(
			'logspress_settings_updated',
			array(
				'severity'    => 'warning',
				'object_type' => 'plugin',
				'object_name' => 'LogsPress',
				/* translators: %s: comma separated list of setting names. */
				'message'     => sprintf( __( 'LogsPress settings updated: %s', 'logspress' ), implode( ', ', array_keys( $changes ) ) ),
				'context'     => array( 'changes' => $changes ),
			)
		);
	}
}
