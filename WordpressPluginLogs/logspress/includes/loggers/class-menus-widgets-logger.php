<?php
/**
 * Navigation menus and widgets.
 *
 * Saving a menu touches every item; menu activity is aggregated into one entry per menu on shutdown.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;

defined( 'ABSPATH' ) || exit;

class Menus_Widgets_Logger extends Base_Logger {

	/**
	 * Menu activity: menu_id => [ saved => int, added => int, removed => int ].
	 *
	 * @var array<int,array<string,int>>
	 */
	private $menus = array();

	/**
	 * Menu names captured before deletion.
	 *
	 * @var array<int,string>
	 */
	private $menu_names = array();

	public function register(): void {
		add_action( 'wp_create_nav_menu', array( $this, 'on_menu_created' ), 10, 1 );
		add_action( 'wp_update_nav_menu', array( $this, 'on_menu_touched' ), 10, 1 );
		add_action( 'wp_update_nav_menu_item', array( $this, 'on_item_saved' ), 10, 2 );
		add_action( 'wp_add_nav_menu_item', array( $this, 'on_item_added' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'on_item_deleted' ), 10, 1 );
		add_action( 'pre_delete_term', array( $this, 'capture_menu_name' ), 10, 2 );
		add_action( 'wp_delete_nav_menu', array( $this, 'on_menu_deleted' ), 10, 1 );
		add_action( 'update_option_sidebars_widgets', array( $this, 'on_sidebars_updated' ), 10, 2 );
		add_action( 'updated_option', array( $this, 'on_widget_option_updated' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/**
	 * @param int $menu_id Menu term ID.
	 */
	public function on_menu_created( $menu_id ): void {
		$name = $this->menu_name( (int) $menu_id );
		$this->log(
			'menu_created',
			array(
				'object_type' => 'menu',
				'object_id'   => (int) $menu_id,
				'object_name' => $name,
				/* translators: %s: menu name. */
				'message'     => sprintf( __( 'Menu "%s" created', 'logspress' ), $name ),
			)
		);
	}

	/**
	 * @param int $menu_id Menu term ID.
	 */
	public function on_menu_touched( $menu_id ): void {
		$this->track( (int) $menu_id );
	}

	/**
	 * @param int $menu_id Menu term ID.
	 * @param int $item_id Item ID.
	 */
	public function on_item_saved( $menu_id, $item_id ): void {
		if ( $this->track( (int) $menu_id ) ) {
			++$this->menus[ (int) $menu_id ]['saved'];
		}
	}

	/**
	 * @param int $menu_id Menu term ID.
	 * @param int $item_id Item ID.
	 */
	public function on_item_added( $menu_id, $item_id ): void {
		if ( $this->track( (int) $menu_id ) ) {
			++$this->menus[ (int) $menu_id ]['added'];
		}
	}

	/**
	 * @param int $post_id Post ID.
	 */
	public function on_item_deleted( $post_id ): void {
		if ( 'nav_menu_item' !== get_post_type( $post_id ) ) {
			return;
		}
		$menus = wp_get_object_terms( $post_id, 'nav_menu', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $menus ) ) {
			return;
		}
		foreach ( $menus as $menu_id ) {
			if ( $this->track( (int) $menu_id ) ) {
				++$this->menus[ (int) $menu_id ]['removed'];
			}
		}
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function capture_menu_name( $term_id, $taxonomy ): void {
		if ( 'nav_menu' === $taxonomy ) {
			$this->menu_names[ (int) $term_id ] = $this->menu_name( (int) $term_id );
		}
	}

	/**
	 * @param int $menu_id Menu term ID.
	 */
	public function on_menu_deleted( $menu_id ): void {
		unset( $this->menus[ (int) $menu_id ] );
		$name = $this->menu_names[ (int) $menu_id ] ?? '#' . $menu_id;
		$this->log(
			'menu_deleted',
			array(
				'severity'    => 'notice',
				'object_type' => 'menu',
				'object_id'   => (int) $menu_id,
				'object_name' => $name,
				/* translators: %s: menu name. */
				'message'     => sprintf( __( 'Menu "%s" deleted', 'logspress' ), $name ),
			)
		);
	}

	/**
	 * Widgets moved between sidebars, added or removed.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 */
	public function on_sidebars_updated( $old, $new ): void {
		if ( ! get_current_user_id() || ! is_array( $old ) || ! is_array( $new ) ) {
			return;
		}

		global $wp_registered_sidebars;
		$changes = array();

		foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $sidebar ) {
			if ( 'array_version' === $sidebar ) {
				continue;
			}
			$before = isset( $old[ $sidebar ] ) && is_array( $old[ $sidebar ] ) ? $old[ $sidebar ] : array();
			$after  = isset( $new[ $sidebar ] ) && is_array( $new[ $sidebar ] ) ? $new[ $sidebar ] : array();
			$label  = $wp_registered_sidebars[ $sidebar ]['name'] ?? $sidebar;
			$change = Diff::compare( implode( "\n", $before ), implode( "\n", $after ), (string) $label );
			if ( $change ) {
				$changes[ $sidebar ] = $change;
			}
		}

		if ( ! $changes ) {
			return;
		}

		$this->log(
			'widgets_updated',
			array(
				'object_type' => 'widget',
				'object_name' => implode( ', ', wp_list_pluck( $changes, 'label' ) ),
				/* translators: %s: list of sidebars. */
				'message'     => sprintf( __( 'Widgets changed in: %s', 'logspress' ), implode( ', ', wp_list_pluck( $changes, 'label' ) ) ),
				'context'     => array( 'changes' => $changes ),
			)
		);
	}

	/**
	 * Widget settings are stored in `widget_*` options.
	 *
	 * @param string $option Option name.
	 * @param mixed  $old    Old value.
	 * @param mixed  $new    New value.
	 */
	public function on_widget_option_updated( $option, $old, $new ): void {
		if ( 0 !== strpos( (string) $option, 'widget_' ) || ! did_action( 'init' ) || ! get_current_user_id() ) {
			return;
		}
		$change = Diff::compare( $old, $new, (string) $option );
		if ( ! $change ) {
			return;
		}
		$this->log(
			'widget_settings_updated',
			array(
				'object_type' => 'widget',
				'object_name' => (string) $option,
				/* translators: %s: widget type (option name). */
				'message'     => sprintf( __( 'Widget settings updated (%s)', 'logspress' ), substr( (string) $option, 7 ) ),
				'context'     => array( 'changes' => array( $option => $change ) ),
			)
		);
	}

	public function flush(): void {
		foreach ( $this->menus as $menu_id => $counts ) {
			$name = $this->menu_name( $menu_id );
			$this->log(
				'menu_updated',
				array(
					'object_type' => 'menu',
					'object_id'   => $menu_id,
					'object_name' => $name,
					/* translators: 1: menu name, 2: items saved, 3: items added, 4: items removed. */
					'message'     => sprintf( __( 'Menu "%1$s" saved (%2$d items saved, %3$d added, %4$d removed)', 'logspress' ), $name, $counts['saved'], $counts['added'], $counts['removed'] ),
					'context'     => $counts,
				)
			);
		}
		$this->menus = array();
	}

	private function track( int $menu_id ): bool {
		if ( ! $menu_id ) {
			return false;
		}
		if ( ! isset( $this->menus[ $menu_id ] ) ) {
			$this->menus[ $menu_id ] = array(
				'saved'   => 0,
				'added'   => 0,
				'removed' => 0,
			);
		}
		return true;
	}

	private function menu_name( int $menu_id ): string {
		$menu = wp_get_nav_menu_object( $menu_id );
		return $menu ? $menu->name : '#' . $menu_id;
	}
}
