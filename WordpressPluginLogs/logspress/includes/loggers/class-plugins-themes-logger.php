<?php
/**
 * Plugins and themes: install, activate, deactivate, update, delete, switch.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

defined( 'ABSPATH' ) || exit;

class Plugins_Themes_Logger extends Base_Logger {

	/**
	 * Versions captured before an update ("plugin:file" / "theme:stylesheet" => version).
	 *
	 * @var array<string,string>
	 */
	private $old_versions = array();

	/**
	 * Names captured before deletion.
	 *
	 * @var array<string,string>
	 */
	private $names = array();

	public function register(): void {
		add_action( 'activated_plugin', array( $this, 'on_activated' ), 10, 2 );
		add_action( 'deactivated_plugin', array( $this, 'on_deactivated' ), 10, 2 );
		add_filter( 'upgrader_pre_install', array( $this, 'capture_versions' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 10, 2 );
		add_action( 'delete_plugin', array( $this, 'before_delete_plugin' ), 10, 1 );
		add_action( 'deleted_plugin', array( $this, 'on_deleted_plugin' ), 10, 2 );
		add_action( 'switch_theme', array( $this, 'on_switch_theme' ), 10, 3 );
		add_action( 'delete_theme', array( $this, 'before_delete_theme' ), 10, 1 );
		add_action( 'deleted_theme', array( $this, 'on_deleted_theme' ), 10, 2 );
	}

	/**
	 * @param string $plugin       Plugin file.
	 * @param bool   $network_wide Network activation.
	 */
	public function on_activated( $plugin, $network_wide = false ): void {
		$data = $this->plugin_data( $plugin );
		$this->log(
			'plugin_activated',
			array(
				'severity'    => 'notice',
				'object_type' => 'plugin',
				'object_name' => $data['Name'],
				/* translators: %s: plugin name. */
				'message'     => sprintf( __( 'Plugin "%s" activated', 'logspress' ), $data['Name'] ) . ( $network_wide ? ' ' . __( '(network wide)', 'logspress' ) : '' ),
				'context'     => array(
					'plugin'  => $plugin,
					'version' => $data['Version'],
				),
			)
		);
	}

	/**
	 * @param string $plugin       Plugin file.
	 * @param bool   $network_wide Network deactivation.
	 */
	public function on_deactivated( $plugin, $network_wide = false ): void {
		$data = $this->plugin_data( $plugin );
		$self = plugin_basename( LOGSPRESS_FILE ) === $plugin;

		$this->log(
			'plugin_deactivated',
			array(
				// Someone turning off the monitoring is always worth an alert.
				'severity'    => $self ? 'critical' : 'notice',
				'object_type' => 'plugin',
				'object_name' => $data['Name'],
				/* translators: %s: plugin name. */
				'message'     => sprintf( __( 'Plugin "%s" deactivated', 'logspress' ), $data['Name'] ) . ( $network_wide ? ' ' . __( '(network wide)', 'logspress' ) : '' ),
				'context'     => array(
					'plugin'  => $plugin,
					'version' => $data['Version'],
				),
			)
		);
	}

	/**
	 * Filter callback: remembers versions before the upgrader overwrites files.
	 *
	 * @param mixed $response   Filter value (returned untouched).
	 * @param array $hook_extra Upgrader extra data.
	 * @return mixed
	 */
	public function capture_versions( $response, $hook_extra ) {
		if ( ! empty( $hook_extra['plugin'] ) ) {
			$data = $this->plugin_data( $hook_extra['plugin'] );
			$this->old_versions[ 'plugin:' . $hook_extra['plugin'] ] = $data['Version'];
		}
		if ( ! empty( $hook_extra['theme'] ) ) {
			$this->old_versions[ 'theme:' . $hook_extra['theme'] ] = (string) wp_get_theme( $hook_extra['theme'] )->get( 'Version' );
		}
		return $response;
	}

	/**
	 * @param \WP_Upgrader $upgrader   Upgrader.
	 * @param array        $hook_extra Extra data.
	 */
	public function on_upgrader_complete( $upgrader, $hook_extra ): void {
		$type   = $hook_extra['type'] ?? '';
		$action = $hook_extra['action'] ?? '';

		if ( 'plugin' === $type && 'install' === $action ) {
			$file = is_object( $upgrader ) && method_exists( $upgrader, 'plugin_info' ) ? (string) $upgrader->plugin_info() : '';
			$data = $file ? $this->plugin_data( $file ) : array( 'Name' => '', 'Version' => '' );
			$name = ! empty( $upgrader->new_plugin_data['Name'] ) ? $upgrader->new_plugin_data['Name'] : $data['Name'];

			$this->log(
				'plugin_installed',
				array(
					'severity'    => 'warning',
					'object_type' => 'plugin',
					'object_name' => $name ? $name : __( 'Unknown plugin', 'logspress' ),
					/* translators: 1: plugin name, 2: version. */
					'message'     => sprintf( __( 'Plugin "%1$s" %2$s installed', 'logspress' ), $name, $data['Version'] ),
					'context'     => array(
						'plugin'    => $file,
						'version'   => $data['Version'],
						'overwrite' => $hook_extra['overwrite'] ?? '',
					),
				)
			);
			return;
		}

		if ( 'plugin' === $type && 'update' === $action ) {
			$plugins = $hook_extra['plugins'] ?? ( isset( $hook_extra['plugin'] ) ? array( $hook_extra['plugin'] ) : array() );
			foreach ( (array) $plugins as $plugin ) {
				$data = $this->plugin_data( $plugin );
				$old  = $this->old_versions[ 'plugin:' . $plugin ] ?? '';
				$this->log(
					'plugin_updated',
					array(
						'object_type' => 'plugin',
						'object_name' => $data['Name'],
						/* translators: 1: plugin name, 2: old version, 3: new version. */
						'message'     => sprintf( __( 'Plugin "%1$s" updated from %2$s to %3$s', 'logspress' ), $data['Name'], $old ? $old : '?', $data['Version'] ),
						'context'     => array(
							'plugin'      => $plugin,
							'old_version' => $old,
							'new_version' => $data['Version'],
						),
					)
				);
			}
			return;
		}

		if ( 'theme' === $type && 'install' === $action ) {
			$theme = is_object( $upgrader ) && method_exists( $upgrader, 'theme_info' ) ? $upgrader->theme_info() : false;
			$name  = $theme instanceof \WP_Theme ? $theme->get( 'Name' ) : __( 'Unknown theme', 'logspress' );

			$this->log(
				'theme_installed',
				array(
					'severity'    => 'warning',
					'object_type' => 'theme',
					'object_name' => $name,
					/* translators: %s: theme name. */
					'message'     => sprintf( __( 'Theme "%s" installed', 'logspress' ), $name ),
					'context'     => array(
						'stylesheet' => $theme instanceof \WP_Theme ? $theme->get_stylesheet() : '',
						'version'    => $theme instanceof \WP_Theme ? $theme->get( 'Version' ) : '',
					),
				)
			);
			return;
		}

		if ( 'theme' === $type && 'update' === $action ) {
			$themes = $hook_extra['themes'] ?? ( isset( $hook_extra['theme'] ) ? array( $hook_extra['theme'] ) : array() );
			foreach ( (array) $themes as $stylesheet ) {
				$theme = wp_get_theme( $stylesheet );
				$old   = $this->old_versions[ 'theme:' . $stylesheet ] ?? '';
				$this->log(
					'theme_updated',
					array(
						'object_type' => 'theme',
						'object_name' => $theme->get( 'Name' ),
						/* translators: 1: theme name, 2: old version, 3: new version. */
						'message'     => sprintf( __( 'Theme "%1$s" updated from %2$s to %3$s', 'logspress' ), $theme->get( 'Name' ), $old ? $old : '?', $theme->get( 'Version' ) ),
						'context'     => array(
							'stylesheet'  => $stylesheet,
							'old_version' => $old,
							'new_version' => $theme->get( 'Version' ),
						),
					)
				);
			}
		}
	}

	/**
	 * @param string $plugin Plugin file.
	 */
	public function before_delete_plugin( $plugin ): void {
		$this->names[ 'plugin:' . $plugin ] = $this->plugin_data( $plugin )['Name'];
	}

	/**
	 * @param string $plugin  Plugin file.
	 * @param bool   $deleted Whether it was deleted.
	 */
	public function on_deleted_plugin( $plugin, $deleted ): void {
		if ( ! $deleted ) {
			return;
		}
		$name = $this->names[ 'plugin:' . $plugin ] ?? $plugin;
		$this->log(
			'plugin_deleted',
			array(
				'severity'    => 'warning',
				'object_type' => 'plugin',
				'object_name' => $name,
				/* translators: %s: plugin name. */
				'message'     => sprintf( __( 'Plugin "%s" deleted', 'logspress' ), $name ),
				'context'     => array( 'plugin' => $plugin ),
			)
		);
	}

	/**
	 * @param string    $new_name  New theme name.
	 * @param \WP_Theme $new_theme New theme.
	 * @param \WP_Theme $old_theme Old theme.
	 */
	public function on_switch_theme( $new_name, $new_theme, $old_theme = null ): void {
		$old_name = $old_theme instanceof \WP_Theme ? $old_theme->get( 'Name' ) : '?';
		$this->log(
			'theme_switched',
			array(
				'severity'    => 'warning',
				'object_type' => 'theme',
				'object_name' => (string) $new_name,
				/* translators: 1: old theme name, 2: new theme name. */
				'message'     => sprintf( __( 'Theme switched from "%1$s" to "%2$s"', 'logspress' ), $old_name, $new_name ),
			)
		);
	}

	/**
	 * @param string $stylesheet Theme stylesheet.
	 */
	public function before_delete_theme( $stylesheet ): void {
		$this->names[ 'theme:' . $stylesheet ] = (string) wp_get_theme( $stylesheet )->get( 'Name' );
	}

	/**
	 * @param string $stylesheet Theme stylesheet.
	 * @param bool   $deleted    Whether it was deleted.
	 */
	public function on_deleted_theme( $stylesheet, $deleted ): void {
		if ( ! $deleted ) {
			return;
		}
		$name = $this->names[ 'theme:' . $stylesheet ] ?? $stylesheet;
		$this->log(
			'theme_deleted',
			array(
				'severity'    => 'warning',
				'object_type' => 'theme',
				'object_name' => $name,
				/* translators: %s: theme name. */
				'message'     => sprintf( __( 'Theme "%s" deleted', 'logspress' ), $name ),
				'context'     => array( 'stylesheet' => $stylesheet ),
			)
		);
	}

	/**
	 * @return array{Name:string,Version:string}
	 */
	private function plugin_data( string $plugin ): array {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $plugin;
		if ( '' === $plugin || 0 !== validate_file( $plugin ) || ! is_file( $path ) ) {
			return array(
				'Name'    => $plugin,
				'Version' => '',
			);
		}
		$data = get_plugin_data( $path, false, false );
		return array(
			'Name'    => ! empty( $data['Name'] ) ? $data['Name'] : $plugin,
			'Version' => (string) ( $data['Version'] ?? '' ),
		);
	}
}
