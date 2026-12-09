<?php
/**
 * Posts, pages and custom post types: creation, deletion, status changes and every field/meta/term change.
 *
 * Saving a post fires many hooks (fields, meta, terms). Changes are collected during the request and
 * written as ONE log entry per post on `shutdown`.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;
use function LogsPress\post_type_label;

defined( 'ABSPATH' ) || exit;

class Posts_Logger extends Base_Logger {

	/** Meta keys that change on every save and carry no useful information. */
	const IGNORED_META = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_encloseme',
		'_pingme',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_trash_meta_comments_status',
		'_wp_desired_post_slug',
		'_elementor_css',
		'_elementor_page_assets',
		'_elementor_element_cache',
		'_elementor_controls_usage',
		'_elementor_screenshot',
		'_elementor_screenshot_failed',
	);

	const IGNORED_META_PREFIXES = array( '_oembed_', '_transient_' );

	/**
	 * Pending changes per post ID.
	 *
	 * @var array<int,array>
	 */
	private $pending = array();

	/**
	 * Posts deleted during this request.
	 *
	 * @var array<int,bool>
	 */
	private $deleted = array();

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_filter( 'update_post_metadata', array( $this, 'capture_old_meta' ), 10, 3 );
		add_filter( 'delete_post_metadata', array( $this, 'capture_old_meta' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'on_meta_saved' ), 10, 4 );
		add_action( 'updated_post_meta', array( $this, 'on_meta_saved' ), 10, 4 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta_deleted' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'on_terms_set' ), 10, 6 );
		add_action( 'before_delete_post', array( $this, 'on_before_delete' ), 10, 1 );
		add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Hooks                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_transition( $new_status, $old_status, $post ): void {
		if ( $new_status === $old_status || 'auto-draft' === $new_status || ! $this->is_tracked( $post ) ) {
			return;
		}

		$this->ensure( $post->ID );

		if ( in_array( $old_status, array( 'new', 'auto-draft' ), true ) ) {
			$this->pending[ $post->ID ]['created'] = true;
			return;
		}

		if ( null === $this->pending[ $post->ID ]['status_from'] ) {
			$this->pending[ $post->ID ]['status_from'] = $old_status;
		}
		$this->pending[ $post->ID ]['status_to'] = $new_status;
	}

	/**
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $after   Post after the update.
	 * @param \WP_Post $before  Post before the update.
	 */
	public function on_post_updated( $post_id, $after, $before ): void {
		if ( ! $this->is_tracked( $after ) || 'auto-draft' === $before->post_status ) {
			return;
		}

		$this->ensure( $post_id );

		foreach ( array_keys( $this->fields() ) as $field ) {
			// Drafts get a fresh post_date on every save; that is noise, not a change.
			if ( 'post_date' === $field && in_array( $before->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
				continue;
			}
			if ( ! array_key_exists( $field, $this->pending[ $post_id ]['fields'] ) ) {
				$this->pending[ $post_id ]['fields'][ $field ] = array( 'old' => $before->$field );
			}
			$this->pending[ $post_id ]['fields'][ $field ]['new'] = $after->$field;
		}
	}

	/**
	 * Filter callback (update_post_metadata / delete_post_metadata): stores the value before it changes.
	 *
	 * @param mixed  $check     Short-circuit value (returned untouched).
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @return mixed
	 */
	public function capture_old_meta( $check, $object_id, $meta_key ) {
		if ( null !== $check || ! $meta_key || $this->is_ignored_meta( $meta_key ) || ! $this->is_tracked( $object_id ) ) {
			return $check;
		}

		$this->ensure( (int) $object_id );
		if ( ! isset( $this->pending[ $object_id ]['meta'][ $meta_key ] ) ) {
			$this->pending[ $object_id ]['meta'][ $meta_key ] = array( 'old' => get_post_meta( $object_id, $meta_key, true ) );
		}

		return $check;
	}

	/**
	 * added_post_meta / updated_post_meta.
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 */
	public function on_meta_saved( $meta_id, $object_id, $meta_key, $meta_value ): void {
		if ( $this->is_ignored_meta( $meta_key ) || ! $this->is_tracked( $object_id ) ) {
			return;
		}

		$this->ensure( (int) $object_id );
		if ( ! isset( $this->pending[ $object_id ]['meta'][ $meta_key ] ) ) {
			$this->pending[ $object_id ]['meta'][ $meta_key ] = array( 'old' => null );
		}
		$this->pending[ $object_id ]['meta'][ $meta_key ]['new']     = $meta_value;
		$this->pending[ $object_id ]['meta'][ $meta_key ]['touched'] = true;
	}

	/**
	 * @param string[] $meta_ids  Meta IDs.
	 * @param int      $object_id Post ID.
	 * @param string   $meta_key  Meta key.
	 */
	public function on_meta_deleted( $meta_ids, $object_id, $meta_key ): void {
		if ( ! is_numeric( $object_id ) || $this->is_ignored_meta( $meta_key ) || ! $this->is_tracked( $object_id ) ) {
			return;
		}

		$this->ensure( (int) $object_id );
		if ( ! isset( $this->pending[ $object_id ]['meta'][ $meta_key ] ) ) {
			$this->pending[ $object_id ]['meta'][ $meta_key ] = array( 'old' => null );
		}
		$this->pending[ $object_id ]['meta'][ $meta_key ]['new']     = null;
		$this->pending[ $object_id ]['meta'][ $meta_key ]['touched'] = true;
	}

	/**
	 * @param int    $object_id  Post ID.
	 * @param array  $terms      Terms passed in.
	 * @param array  $tt_ids     New term taxonomy IDs.
	 * @param string $taxonomy   Taxonomy.
	 * @param bool   $append     Append mode.
	 * @param array  $old_tt_ids Old term taxonomy IDs.
	 */
	public function on_terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
		if ( ! $this->is_tracked( $object_id ) ) {
			return;
		}

		$old = array_map( 'intval', (array) $old_tt_ids );
		$new = array_map( 'intval', (array) $tt_ids );
		if ( $append ) {
			$new = array_unique( array_merge( $old, $new ) );
		}
		sort( $old );
		sort( $new );
		if ( $old === $new && ! isset( $this->pending[ $object_id ]['terms'][ $taxonomy ] ) ) {
			return;
		}

		$this->ensure( (int) $object_id );
		if ( ! isset( $this->pending[ $object_id ]['terms'][ $taxonomy ] ) ) {
			$this->pending[ $object_id ]['terms'][ $taxonomy ] = array( 'old' => $this->term_names( $old, $taxonomy ) );
		}
		$this->pending[ $object_id ]['terms'][ $taxonomy ]['new'] = $this->term_names( $new, $taxonomy );
	}

	/**
	 * @param int $post_id Post ID.
	 */
	public function on_before_delete( $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || ! $this->is_tracked( $post ) ) {
			return;
		}

		$this->deleted[ $post->ID ] = true;
		unset( $this->pending[ $post->ID ] );

		$this->log(
			'post_deleted',
			array(
				'severity'    => 'warning',
				'object_type' => 'post',
				'object_id'   => $post->ID,
				'object_name' => $post->post_title,
				/* translators: 1: post type label, 2: post title. */
				'message'     => sprintf( __( '%1$s "%2$s" permanently deleted', 'logspress' ), post_type_label( $post->post_type ), $this->title( $post ) ),
				'context'     => array(
					'post_type'   => $post->post_type,
					'post_status' => $post->post_status,
					'post_name'   => $post->post_name,
				),
			)
		);
	}

	/**
	 * Writes one log entry per changed post.
	 */
	public function flush(): void {
		$pending       = $this->pending;
		$this->pending = array();

		foreach ( $pending as $post_id => $entry ) {
			if ( isset( $this->deleted[ $post_id ] ) ) {
				continue;
			}
			$post = get_post( $post_id );
			if ( ! $post ) {
				continue;
			}

			$changes = $entry['created'] ? array() : $this->collect_changes( $entry );
			$from    = $entry['status_from'];
			$to      = $entry['status_to'];
			$status  = $to && $from !== $to;

			if ( ! $entry['created'] && ! $status && ! $changes ) {
				continue;
			}

			list( $event, $severity, $message ) = $this->describe( $post, $entry, $changes );

			$context = array(
				'post_type'   => $post->post_type,
				'post_status' => $post->post_status,
				'permalink'   => get_permalink( $post ),
			);
			if ( $status ) {
				$context['status_change'] = array(
					'from' => $from,
					'to'   => $to,
				);
			}
			if ( $changes ) {
				$context['changes'] = $changes;
			}
			if ( $entry['autosave'] ) {
				$context['autosave'] = true;
			}

			$this->log(
				$event,
				array(
					'severity'    => $severity,
					'object_type' => 'post',
					'object_id'   => $post->ID,
					'object_name' => $post->post_title,
					'message'     => $message,
					'context'     => $context,
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Internals                                                           */
	/* ------------------------------------------------------------------ */

	private function collect_changes( array $entry ): array {
		$changes = array();
		$labels  = $this->fields();

		foreach ( $entry['fields'] as $field => $values ) {
			$change = Diff::compare( $values['old'] ?? null, $values['new'] ?? null, $labels[ $field ] ?? $field, 'post_password' === $field );
			if ( $change ) {
				$changes[ $field ] = $change;
			}
		}

		foreach ( $entry['meta'] as $key => $values ) {
			if ( empty( $values['touched'] ) ) {
				continue;
			}
			$change = Diff::compare( $values['old'] ?? null, $values['new'] ?? null, $this->meta_label( $key ) );
			if ( $change ) {
				$changes[ 'meta:' . $key ] = $change;
			}
		}

		foreach ( $entry['terms'] as $taxonomy => $values ) {
			$tax    = get_taxonomy( $taxonomy );
			$change = Diff::compare( $values['old'] ?? '', $values['new'] ?? '', $tax ? $tax->labels->name : $taxonomy );
			if ( $change ) {
				$changes[ 'tax:' . $taxonomy ] = $change;
			}
		}

		return $changes;
	}

	/**
	 * @return array{0:string,1:string,2:string} Event, severity, message.
	 */
	private function describe( \WP_Post $post, array $entry, array $changes ): array {
		$type  = post_type_label( $post->post_type );
		$title = $this->title( $post );
		$from  = $entry['status_from'];
		$to    = $entry['status_to'];

		if ( $entry['created'] ) {
			return array(
				'post_created',
				'info',
				/* translators: 1: post type label, 2: post title, 3: post status. */
				sprintf( __( '%1$s "%2$s" created (status: %3$s)', 'logspress' ), $type, $title, $post->post_status ),
			);
		}

		if ( $to && $from !== $to ) {
			if ( 'trash' === $to ) {
				/* translators: 1: post type label, 2: post title. */
				return array( 'post_trashed', 'warning', sprintf( __( '%1$s "%2$s" moved to trash', 'logspress' ), $type, $title ) );
			}
			if ( 'trash' === $from ) {
				/* translators: 1: post type label, 2: post title. */
				return array( 'post_restored', 'notice', sprintf( __( '%1$s "%2$s" restored from trash', 'logspress' ), $type, $title ) );
			}
			if ( 'publish' === $to ) {
				/* translators: 1: post type label, 2: post title. */
				return array( 'post_published', 'notice', sprintf( __( '%1$s "%2$s" published', 'logspress' ), $type, $title ) );
			}
			if ( 'future' === $to ) {
				/* translators: 1: post type label, 2: post title. */
				return array( 'post_scheduled', 'info', sprintf( __( '%1$s "%2$s" scheduled', 'logspress' ), $type, $title ) );
			}
			if ( 'publish' === $from ) {
				/* translators: 1: post type label, 2: post title, 3: new status. */
				return array( 'post_unpublished', 'notice', sprintf( __( '%1$s "%2$s" unpublished (now %3$s)', 'logspress' ), $type, $title, $to ) );
			}
		}

		$labels = wp_list_pluck( $changes, 'label' );
		$shown  = array_slice( $labels, 0, 5 );
		$more   = count( $labels ) - count( $shown );
		$list   = implode( ', ', $shown ) . ( $more > 0 ? ' +' . $more : '' );

		return array(
			'post_updated',
			'info',
			/* translators: 1: post type label, 2: post title, 3: list of changed fields. */
			sprintf( __( '%1$s "%2$s" updated: %3$s', 'logspress' ), $type, $title, $list ? $list : __( 'status', 'logspress' ) ) . ( $entry['autosave'] ? ' ' . __( '(autosave)', 'logspress' ) : '' ),
		);
	}

	private function ensure( int $post_id ): void {
		if ( ! isset( $this->pending[ $post_id ] ) ) {
			$this->pending[ $post_id ] = array(
				'created'     => false,
				'status_from' => null,
				'status_to'   => null,
				'fields'      => array(),
				'meta'        => array(),
				'terms'       => array(),
				'autosave'    => defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE,
			);
		}
	}

	/**
	 * @param int|\WP_Post $post Post or ID.
	 */
	private function is_tracked( $post ): bool {
		$post = get_post( $post );
		if ( ! $post || isset( $this->deleted[ $post->ID ] ) || 'auto-draft' === $post->post_status ) {
			return false;
		}

		$ignored = (array) apply_filters(
			'logspress_ignored_post_types',
			array( 'revision', 'attachment', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_navigation_link' )
		);

		return ! in_array( $post->post_type, $ignored, true );
	}

	private function is_ignored_meta( $key ): bool {
		$key = (string) $key;
		if ( in_array( $key, (array) apply_filters( 'logspress_ignored_meta_keys', self::IGNORED_META ), true ) ) {
			return true;
		}
		foreach ( self::IGNORED_META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<string,string> Tracked post fields and their labels.
	 */
	private function fields(): array {
		return array(
			'post_title'     => __( 'Title', 'logspress' ),
			'post_content'   => __( 'Content', 'logspress' ),
			'post_excerpt'   => __( 'Excerpt', 'logspress' ),
			'post_status'    => __( 'Status', 'logspress' ),
			'post_name'      => __( 'Slug', 'logspress' ),
			'post_parent'    => __( 'Parent', 'logspress' ),
			'menu_order'     => __( 'Order', 'logspress' ),
			'post_author'    => __( 'Author', 'logspress' ),
			'post_password'  => __( 'Password', 'logspress' ),
			'comment_status' => __( 'Comments', 'logspress' ),
			'ping_status'    => __( 'Pings', 'logspress' ),
			'post_date'      => __( 'Publish date', 'logspress' ),
		);
	}

	private function meta_label( string $key ): string {
		$known = array(
			'_elementor_data'          => __( 'Elementor content', 'logspress' ),
			'_elementor_page_settings' => __( 'Elementor page settings', 'logspress' ),
			'_elementor_edit_mode'     => __( 'Elementor edit mode', 'logspress' ),
			'_wp_page_template'        => __( 'Template', 'logspress' ),
			'_thumbnail_id'            => __( 'Featured image', 'logspress' ),
		);
		/* translators: %s: meta key. */
		return $known[ $key ] ?? sprintf( __( 'Meta: %s', 'logspress' ), $key );
	}

	/**
	 * @param int[] $tt_ids Term taxonomy IDs.
	 */
	private function term_names( array $tt_ids, string $taxonomy ): string {
		$names = array();
		foreach ( $tt_ids as $tt_id ) {
			$term    = get_term_by( 'term_taxonomy_id', $tt_id, $taxonomy );
			$names[] = $term ? $term->name : '#' . $tt_id;
		}
		sort( $names );
		return implode( ', ', $names );
	}

	private function title( \WP_Post $post ): string {
		return '' !== $post->post_title ? $post->post_title : __( '(no title)', 'logspress' );
	}
}
