<?php
/**
 * Users: creation, deletion, profile changes and role changes.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;
use function LogsPress\role_label;
use function LogsPress\user_primary_role;

defined( 'ABSPATH' ) || exit;

class Users_Logger extends Base_Logger {

	public function register(): void {
		add_action( 'user_register', array( $this, 'on_register' ), 10, 1 );
		add_action( 'delete_user', array( $this, 'on_delete' ), 10, 2 );
		add_action( 'profile_update', array( $this, 'on_profile_update' ), 10, 2 );
		add_action( 'set_user_role', array( $this, 'on_set_role' ), 10, 3 );
		add_action( 'add_user_role', array( $this, 'on_add_role' ), 10, 2 );
		add_action( 'remove_user_role', array( $this, 'on_remove_role' ), 10, 2 );
	}

	/**
	 * @param int $user_id User ID.
	 */
	public function on_register( $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$role     = user_primary_role( $user );
		$is_admin = in_array( 'administrator', (array) $user->roles, true );

		$this->log(
			'user_created',
			array(
				'severity'    => $is_admin ? 'critical' : 'notice',
				'object_type' => 'user',
				'object_id'   => $user->ID,
				'object_name' => $user->user_login,
				/* translators: 1: user login, 2: role name. */
				'message'     => sprintf( __( 'User "%1$s" created with role %2$s', 'logspress' ), $user->user_login, role_label( $role ) ),
				'context'     => array(
					'email' => $user->user_email,
					'roles' => array_values( (array) $user->roles ),
				),
			)
		);
	}

	/**
	 * @param int      $user_id  User ID.
	 * @param int|null $reassign User ID receiving the content.
	 */
	public function on_delete( $user_id, $reassign = null ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$is_admin = in_array( 'administrator', (array) $user->roles, true );

		$this->log(
			'user_deleted',
			array(
				'severity'    => $is_admin ? 'critical' : 'warning',
				'object_type' => 'user',
				'object_id'   => $user->ID,
				'object_name' => $user->user_login,
				/* translators: %s: user login. */
				'message'     => sprintf( __( 'User "%s" deleted', 'logspress' ), $user->user_login ),
				'context'     => array(
					'email'       => $user->user_email,
					'roles'       => array_values( (array) $user->roles ),
					'reassign_to' => $reassign ? (int) $reassign : null,
				),
			)
		);
	}

	/**
	 * @param int      $user_id       User ID.
	 * @param \WP_User $old_user_data User object before the update.
	 */
	public function on_profile_update( $user_id, $old_user_data ): void {
		$new = get_userdata( $user_id );
		if ( ! $new || ! $old_user_data instanceof \WP_User ) {
			return;
		}

		$fields  = array(
			'user_login'    => __( 'Username', 'logspress' ),
			'user_email'    => __( 'E-mail', 'logspress' ),
			'user_url'      => __( 'Website', 'logspress' ),
			'display_name'  => __( 'Display name', 'logspress' ),
			'user_nicename' => __( 'Nicename', 'logspress' ),
			'user_pass'     => __( 'Password', 'logspress' ),
		);
		$changes = array();

		foreach ( $fields as $field => $label ) {
			$change = Diff::compare( $old_user_data->data->$field ?? '', $new->data->$field ?? '', $label, 'user_pass' === $field );
			if ( $change ) {
				$changes[ $field ] = $change;
			}
		}

		if ( ! $changes ) {
			return;
		}

		$is_admin  = in_array( 'administrator', (array) $new->roles, true );
		$sensitive = isset( $changes['user_email'] ) || isset( $changes['user_pass'] );

		$this->log(
			'user_updated',
			array(
				'severity'    => $is_admin && $sensitive ? 'warning' : 'info',
				'object_type' => 'user',
				'object_id'   => $new->ID,
				'object_name' => $new->user_login,
				/* translators: 1: user login, 2: list of changed fields. */
				'message'     => sprintf( __( 'User "%1$s" updated: %2$s', 'logspress' ), $new->user_login, implode( ', ', wp_list_pluck( $changes, 'label' ) ) ),
				'context'     => array( 'changes' => $changes ),
			)
		);
	}

	/**
	 * @param int      $user_id   User ID.
	 * @param string   $role      New role.
	 * @param string[] $old_roles Previous roles.
	 */
	public function on_set_role( $user_id, $role, $old_roles ): void {
		// Empty old roles = the role assignment of a brand new user (logged by user_created).
		if ( empty( $old_roles ) ) {
			return;
		}
		$user       = get_userdata( $user_id );
		$old_roles  = array_values( (array) $old_roles );
		$became_adm = 'administrator' === $role && ! in_array( 'administrator', $old_roles, true );

		$this->log(
			'user_role_changed',
			array(
				'severity'    => $became_adm ? 'critical' : 'notice',
				'object_type' => 'user',
				'object_id'   => (int) $user_id,
				'object_name' => $user ? $user->user_login : '',
				'message'     => sprintf(
					/* translators: 1: user login, 2: old roles, 3: new role. */
					__( 'Role of user "%1$s" changed from %2$s to %3$s', 'logspress' ),
					$user ? $user->user_login : '#' . $user_id,
					implode( ', ', array_map( 'LogsPress\\role_label', $old_roles ) ),
					$role ? role_label( $role ) : __( '(none)', 'logspress' )
				),
				'context'     => array(
					'changes' => array_filter(
						array(
							'role' => Diff::compare( implode( ', ', $old_roles ), (string) $role, __( 'Role', 'logspress' ) ),
						)
					),
				),
			)
		);
	}

	/**
	 * @param int    $user_id User ID.
	 * @param string $role    Role added.
	 */
	public function on_add_role( $user_id, $role ): void {
		$user = get_userdata( $user_id );
		$this->log(
			'user_role_added',
			array(
				'severity'    => 'administrator' === $role ? 'critical' : 'notice',
				'object_type' => 'user',
				'object_id'   => (int) $user_id,
				'object_name' => $user ? $user->user_login : '',
				/* translators: 1: role name, 2: user login. */
				'message'     => sprintf( __( 'Role %1$s added to user "%2$s"', 'logspress' ), role_label( (string) $role ), $user ? $user->user_login : '#' . $user_id ),
			)
		);
	}

	/**
	 * @param int    $user_id User ID.
	 * @param string $role    Role removed.
	 */
	public function on_remove_role( $user_id, $role ): void {
		$user = get_userdata( $user_id );
		$this->log(
			'user_role_removed',
			array(
				'severity'    => 'notice',
				'object_type' => 'user',
				'object_id'   => (int) $user_id,
				'object_name' => $user ? $user->user_login : '',
				/* translators: 1: role name, 2: user login. */
				'message'     => sprintf( __( 'Role %1$s removed from user "%2$s"', 'logspress' ), role_label( (string) $role ), $user ? $user->user_login : '#' . $user_id ),
			)
		);
	}
}
