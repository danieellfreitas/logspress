<?php
/**
 * WordPress core updates and the built-in theme/plugin file editor.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;

defined( 'ABSPATH' ) || exit;

class Core_Logger extends Base_Logger {

	/**
	 * Version running when the request started.
	 *
	 * @var string
	 */
	private $old_version = '';

	public function register(): void {
		$this->old_version = (string) get_bloginfo( 'version' );
		add_action( '_core_updated_successfully', array( $this, 'on_core_updated' ), 10, 1 );
		// Priority 1: runs before WordPress writes the file, so the old content can still be read.
		add_action( 'wp_ajax_edit-theme-plugin-file', array( $this, 'on_file_edit' ), 1 );
	}

	/**
	 * @param string $new_version New WordPress version.
	 */
	public function on_core_updated( $new_version ): void {
		$this->log(
			'core_updated',
			array(
				'severity'    => 'notice',
				'object_type' => 'core',
				'object_name' => 'WordPress',
				/* translators: 1: old version, 2: new version. */
				'message'     => sprintf( __( 'WordPress updated from %1$s to %2$s', 'logspress' ), $this->old_version, $new_version ),
				'context'     => array(
					'old_version' => $this->old_version,
					'new_version' => (string) $new_version,
				),
			)
		);
	}

	/**
	 * Logs a file saved through Appearance > Theme File Editor or Plugins > Plugin File Editor,
	 * including a diff of the file.
	 */
	public function on_file_edit(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified below with wp_verify_nonce().
		$file   = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$plugin = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';
		$theme  = isset( $_POST['theme'] ) ? sanitize_text_field( wp_unslash( $_POST['theme'] ) ) : '';
		$nonce  = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$new    = isset( $_POST['newcontent'] ) ? wp_unslash( $_POST['newcontent'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw file content, only stored as data and escaped on output.
		// phpcs:enable

		if ( '' === $file || 0 !== validate_file( $file ) ) {
			return;
		}

		if ( $theme ) {
			if ( ! current_user_can( 'edit_themes' ) || ! wp_verify_nonce( $nonce, 'edit-theme_' . $theme . '_' . $file ) ) {
				return;
			}
			$wp_theme = wp_get_theme( $theme );
			$path     = $wp_theme->exists() ? $wp_theme->get_stylesheet_directory() . '/' . $file : '';
			$where    = __( 'theme', 'logspress' ) . ' ' . $wp_theme->get( 'Name' );
		} elseif ( $plugin ) {
			if ( ! current_user_can( 'edit_plugins' ) || ! wp_verify_nonce( $nonce, 'edit-plugin_' . $file ) ) {
				return;
			}
			$path  = WP_PLUGIN_DIR . '/' . $file;
			$where = __( 'plugin', 'logspress' ) . ' ' . $plugin;
		} else {
			return;
		}

		$old     = ( $path && is_readable( $path ) ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$change  = Diff::compare( $old, (string) $new, $file );
		$context = array(
			'file'   => $file,
			'theme'  => $theme,
			'plugin' => $plugin,
			'note'   => __( 'WordPress may roll back the edit if it detects a fatal error.', 'logspress' ),
		);
		if ( $change ) {
			$context['changes'] = array( 'file' => $change );
		}

		$this->log(
			'file_edited',
			array(
				'severity'    => 'critical',
				'object_type' => 'file',
				'object_name' => $file,
				/* translators: 1: file path, 2: "theme X" or "plugin Y". */
				'message'     => sprintf( __( 'File "%1$s" edited through the built-in editor (%2$s)', 'logspress' ), $file, $where ),
				'context'     => $context,
			)
		);
	}
}
