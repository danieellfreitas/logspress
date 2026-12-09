<?php
/**
 * Admin screens: Logs, Site Health, Settings.
 *
 * @package LogsPress
 */

namespace LogsPress\Admin;

use LogsPress\Health_Monitor;
use LogsPress\Log_Repository;
use LogsPress\Settings;
use function LogsPress\capability;

defined( 'ABSPATH' ) || exit;

class Admin {

	/**
	 * Screen hook suffixes of our pages.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'clean_list_url' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_logspress_run_health', array( $this, 'handle_run_health' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LOGSPRESS_FILE ), array( $this, 'action_links' ) );
		add_filter( 'option_page_capability_' . Settings::GROUP, 'LogsPress\\capability' );
	}

	public function menu(): void {
		$cap = capability();

		$this->hooks[] = add_menu_page( __( 'LogsPress', 'logspress' ), __( 'LogsPress', 'logspress' ), $cap, 'logspress', array( $this, 'render_logs' ), 'dashicons-list-view', 80 );
		$this->hooks[] = add_submenu_page( 'logspress', __( 'Activity Logs', 'logspress' ), __( 'Logs', 'logspress' ), $cap, 'logspress', array( $this, 'render_logs' ) );
		$this->hooks[] = add_submenu_page( 'logspress', __( 'Site Health', 'logspress' ), __( 'Site Health', 'logspress' ), $cap, 'logspress-health', array( $this, 'render_health' ) );
		$this->hooks[] = add_submenu_page( 'logspress', __( 'LogsPress Settings', 'logspress' ), __( 'Settings', 'logspress' ), $cap, 'logspress-settings', array( $this, 'render_settings' ) );
	}

	public function register_settings(): void {
		register_setting(
			Settings::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * The list table is a GET form: drop the nonce/referer WP_List_Table adds, to keep URLs short and shareable.
	 */
	public function clean_list_url(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['page'] ) || 'logspress' !== $_GET['page'] || empty( $_GET['_wp_http_referer'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		// phpcs:enable
		wp_safe_redirect( remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'filter_action' ), esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) );
		exit;
	}

	/**
	 * @param string $hook Current screen hook suffix.
	 */
	public function assets( $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'logspress-admin', LOGSPRESS_URL . 'assets/css/admin.css', array(), LOGSPRESS_VERSION );
		wp_enqueue_script( 'logspress-admin', LOGSPRESS_URL . 'assets/js/admin.js', array(), LOGSPRESS_VERSION, true );
		wp_localize_script(
			'logspress-admin',
			'LogsPress',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'logspress_test_alert' ),
				'i18n'    => array(
					'sending'     => __( 'Sending…', 'logspress' ),
					'failed'      => __( 'Request failed.', 'logspress' ),
					'emailOk'     => __( 'E-mail: sent', 'logspress' ),
					'emailFail'   => __( 'E-mail: failed (check your mail setup)', 'logspress' ),
					'webhookOk'   => __( 'Webhook: OK', 'logspress' ),
					'webhookFail' => __( 'Webhook: failed', 'logspress' ),
					'webhookNone' => __( 'Webhook: not configured', 'logspress' ),
				),
			)
		);
	}

	public function render_logs(): void {
		$this->authorize();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$log_id = isset( $_GET['log'] ) ? absint( $_GET['log'] ) : 0;
		if ( $log_id ) {
			$log = Log_Repository::find( $log_id );
			require LOGSPRESS_DIR . 'includes/admin/views/log-detail.php';
			return;
		}

		$table = new Logs_List_Table();
		$table->prepare_items();
		require LOGSPRESS_DIR . 'includes/admin/views/logs.php';
	}

	public function render_health(): void {
		$this->authorize();

		$snapshot = get_option( Health_Monitor::OPTION );
		if ( empty( $snapshot['checks'] ) ) {
			$snapshot = Health_Monitor::run_and_store();
		}
		require LOGSPRESS_DIR . 'includes/admin/views/health.php';
	}

	public function render_settings(): void {
		$this->authorize();
		$settings = Settings::all();
		require LOGSPRESS_DIR . 'includes/admin/views/settings.php';
	}

	public function handle_run_health(): void {
		$this->authorize();
		check_admin_referer( 'logspress_run_health' );

		Health_Monitor::run_and_store();

		wp_safe_redirect( admin_url( 'admin.php?page=logspress-health&checked=1' ) );
		exit;
	}

	/**
	 * @param string[] $links Plugin action links.
	 * @return string[]
	 */
	public function action_links( $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=logspress' ) ) . '">' . esc_html__( 'Logs', 'logspress' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=logspress-settings' ) ) . '">' . esc_html__( 'Settings', 'logspress' ) . '</a>'
		);
		return $links;
	}

	private function authorize(): void {
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'logspress' ), 403 );
		}
	}
}
