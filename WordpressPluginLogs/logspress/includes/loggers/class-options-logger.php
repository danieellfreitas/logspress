<?php
/**
 * Site options (Settings screens, Customizer, plugin settings...).
 *
 * To keep noise low, only changes made by logged-in users are recorded, except for
 * critical options which are always recorded.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;
use LogsPress\Settings;

defined( 'ABSPATH' ) || exit;

class Options_Logger extends Base_Logger {

	/** Changes to these options are logged as critical. */
	const CRITICAL = array( 'siteurl', 'home', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role' );

	/** Changes to these options are logged as warning. */
	const WARNING = array( 'blog_public', 'permalink_structure', 'auto_update_plugins', 'auto_update_themes' );

	/** Options that are noise or already covered by other loggers. */
	const IGNORED = array(
		'cron',
		'rewrite_rules',
		'active_plugins',
		'recently_activated',
		'recently_edited',
		'uninstall_plugins',
		'template',
		'stylesheet',
		'current_theme',
		'theme_switched',
		'sidebars_widgets',
		'nav_menu_options',
		'can_compress_scripts',
		'db_upgraded',
		'fresh_site',
		'recovery_keys',
		'recovery_mode_email_last_sent',
		'https_detection_errors',
		'auto_core_update_notified',
		'core_updater.lock',
		'auto_updater.lock',
		'user_count',
		'admin_email_lifespan',
		'elementor_log',
	);

	const IGNORED_PREFIXES = array( '_transient', '_site_transient', 'logspress_', 'widget_', '_elementor_', 'elementor_remote_info_', 'action_scheduler_' );

	public function register(): void {
		add_action( 'updated_option', array( $this, 'on_updated' ), 10, 3 );
	}

	/**
	 * @param string $option Option name.
	 * @param mixed  $old    Old value.
	 * @param mixed  $new    New value.
	 */
	public function on_updated( $option, $old, $new ): void {
		$option = (string) $option;

		if ( $this->is_ignored( $option ) ) {
			return;
		}

		$critical = in_array( $option, self::CRITICAL, true );
		if ( ! $critical ) {
			if ( ! Settings::get( 'log_options' ) || ! did_action( 'init' ) || ! get_current_user_id() ) {
				return;
			}
		}

		$change = Diff::compare( $old, $new, $option, $this->is_sensitive( $option ) );
		if ( ! $change ) {
			return;
		}

		$severity = 'info';
		if ( $critical ) {
			$severity = 'critical';
		} elseif ( in_array( $option, self::WARNING, true ) ) {
			$severity = 'warning';
		}

		$this->log(
			'option_updated',
			array(
				'severity'    => $severity,
				'object_type' => 'option',
				'object_name' => $option,
				/* translators: %s: option name. */
				'message'     => sprintf( __( 'Option "%s" updated', 'logspress' ), $option ),
				'context'     => array( 'changes' => array( $option => $change ) ),
			)
		);
	}

	private function is_ignored( string $option ): bool {
		if ( in_array( $option, (array) apply_filters( 'logspress_ignored_options', self::IGNORED ), true ) ) {
			return true;
		}
		foreach ( self::IGNORED_PREFIXES as $prefix ) {
			if ( 0 === strpos( $option, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Options that probably hold secrets: the change is recorded, the values are not.
	 */
	private function is_sensitive( string $option ): bool {
		$sensitive = (bool) preg_match( '/pass|secret|token|api_?key|license|private|salt|auth_?key|credential/i', $option );
		return (bool) apply_filters( 'logspress_sensitive_option', $sensitive, $option );
	}
}
