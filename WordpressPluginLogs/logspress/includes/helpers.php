<?php
/**
 * Small helper functions shared across the plugin.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

/**
 * Severity ranks (lowest to highest). Kept untranslated so it is safe to use before `init`.
 */
const SEVERITY_RANKS = array(
	'info'     => 0,
	'notice'   => 1,
	'warning'  => 2,
	'critical' => 3,
);

/**
 * Capability required to see LogsPress screens.
 */
function capability(): string {
	return (string) apply_filters( 'logspress_capability', 'manage_options' );
}

/**
 * Translated severity labels.
 *
 * @return array<string,string>
 */
function severities(): array {
	return array(
		'info'     => __( 'Info', 'logspress' ),
		'notice'   => __( 'Notice', 'logspress' ),
		'warning'  => __( 'Warning', 'logspress' ),
		'critical' => __( 'Critical', 'logspress' ),
	);
}

/**
 * Numeric rank of a severity (unknown = info).
 */
function severity_rank( string $severity ): int {
	return is_valid_severity( $severity ) ? SEVERITY_RANKS[ $severity ] : 0;
}

function is_valid_severity( string $severity ): bool {
	return array_key_exists( $severity, SEVERITY_RANKS );
}

/**
 * Client IP address. Uses REMOTE_ADDR only; sites behind a proxy/CDN should use the
 * `logspress_client_ip` filter (proxy headers can be spoofed).
 *
 * @param bool $for_storage When true, applies the "anonymize IP" setting.
 */
function get_client_ip( bool $for_storage = true ): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ip = (string) apply_filters( 'logspress_client_ip', $ip );

	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return '';
	}

	if ( $for_storage && Settings::get( 'anonymize_ip' ) ) {
		$ip = wp_privacy_anonymize_ip( $ip );
	}

	return $ip;
}

/**
 * Current request user agent (truncated).
 */
function get_user_agent(): string {
	$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	return substr( $agent, 0, 255 );
}

/**
 * Where the current request comes from (admin, rest, ajax:action, cron, wp-cli...).
 */
function request_source(): string {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return 'wp-cli';
	}
	if ( wp_doing_cron() ) {
		return 'cron';
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return 'rest';
	}
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return 'xmlrpc';
	}
	if ( wp_doing_ajax() ) {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $action ? 'ajax:' . $action : 'ajax';
	}
	if ( is_admin() ) {
		return 'admin';
	}
	return 'frontend';
}

/**
 * Request metadata stored with every log. The query string is dropped on purpose
 * (it may contain secrets such as password reset keys).
 *
 * @return array<string,string>
 */
function request_info(): array {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = (string) strtok( $uri, '?' );

	return array(
		'source' => request_source(),
		'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '',
		'path'   => substr( $path, 0, 255 ),
	);
}

/**
 * Primary role slug of a user.
 *
 * @param \WP_User $user User.
 */
function user_primary_role( $user ): string {
	if ( ! $user instanceof \WP_User || empty( $user->roles ) ) {
		return '';
	}
	$roles = array_values( (array) $user->roles );
	return (string) $roles[0];
}

/**
 * Translated role name for a role slug.
 */
function role_label( string $role ): string {
	if ( '' === $role ) {
		return '';
	}
	$names = wp_roles()->role_names;
	return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;
}

/**
 * Format a UTC MySQL datetime in the site timezone.
 */
function format_date( string $utc ): string {
	$timestamp = strtotime( $utc . ' UTC' );
	if ( ! $timestamp ) {
		return $utc;
	}
	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

/**
 * Singular label of a post type (falls back to the slug).
 */
function post_type_label( string $post_type ): string {
	$object = get_post_type_object( $post_type );
	return $object ? $object->labels->singular_name : $post_type;
}
