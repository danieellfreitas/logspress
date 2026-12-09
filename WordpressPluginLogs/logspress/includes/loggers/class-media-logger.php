<?php
/**
 * Media library: uploads, edits (title, caption, description, alt text) and deletions.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;

defined( 'ABSPATH' ) || exit;

class Media_Logger extends Base_Logger {

	/**
	 * Pending changes per attachment ID, written on shutdown.
	 *
	 * @var array<int,array>
	 */
	private $pending = array();

	/**
	 * Attachments uploaded in this request (their follow-up changes are not "edits").
	 *
	 * @var array<int,bool>
	 */
	private $uploaded = array();

	public function register(): void {
		add_action( 'add_attachment', array( $this, 'on_added' ), 10, 1 );
		add_action( 'attachment_updated', array( $this, 'on_updated' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 10, 4 );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 10, 4 );
		add_filter( 'update_post_metadata', array( $this, 'capture_alt' ), 10, 3 );
		add_action( 'delete_attachment', array( $this, 'on_deleted' ), 10, 1 );
		add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/**
	 * @param int $post_id Attachment ID.
	 */
	public function on_added( $post_id ): void {
		$this->uploaded[ (int) $post_id ] = true;
		$file = get_attached_file( $post_id );

		$this->log(
			'media_uploaded',
			array(
				'object_type' => 'attachment',
				'object_id'   => (int) $post_id,
				'object_name' => get_the_title( $post_id ),
				/* translators: %s: file name. */
				'message'     => sprintf( __( 'Media "%s" uploaded', 'logspress' ), $file ? wp_basename( $file ) : get_the_title( $post_id ) ),
				'context'     => array(
					'mime_type' => get_post_mime_type( $post_id ),
					'parent'    => (int) wp_get_post_parent_id( $post_id ),
				),
			)
		);
	}

	/**
	 * @param int      $post_id Attachment ID.
	 * @param \WP_Post $after   After.
	 * @param \WP_Post $before  Before.
	 */
	public function on_updated( $post_id, $after, $before ): void {
		if ( isset( $this->uploaded[ (int) $post_id ] ) ) {
			return;
		}
		$fields = array(
			'post_title'   => __( 'Title', 'logspress' ),
			'post_excerpt' => __( 'Caption', 'logspress' ),
			'post_content' => __( 'Description', 'logspress' ),
			'post_name'    => __( 'Slug', 'logspress' ),
			'post_parent'  => __( 'Attached to', 'logspress' ),
		);
		foreach ( $fields as $field => $label ) {
			$change = Diff::compare( $before->$field, $after->$field, $label );
			if ( $change ) {
				$this->pending[ (int) $post_id ][ $field ] = $change;
			}
		}
	}

	/**
	 * Captures the alt text before it changes.
	 *
	 * @param mixed  $check     Short-circuit value (returned untouched).
	 * @param int    $object_id Attachment ID.
	 * @param string $meta_key  Meta key.
	 * @return mixed
	 */
	public function capture_alt( $check, $object_id, $meta_key ) {
		if ( '_wp_attachment_image_alt' === $meta_key && null === $check ) {
			$this->pending[ (int) $object_id ]['_alt_old'] = (string) get_post_meta( $object_id, '_wp_attachment_image_alt', true );
		}
		return $check;
	}

	/**
	 * @param int    $meta_id    Meta ID.
	 * @param int    $object_id  Attachment ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value.
	 */
	public function on_meta( $meta_id, $object_id, $meta_key, $meta_value ): void {
		if ( '_wp_attachment_image_alt' !== $meta_key || isset( $this->uploaded[ (int) $object_id ] ) ) {
			return;
		}
		$old    = $this->pending[ (int) $object_id ]['_alt_old'] ?? '';
		$change = Diff::compare( $old, $meta_value, __( 'Alternative text', 'logspress' ) );
		if ( $change ) {
			$this->pending[ (int) $object_id ]['alt'] = $change;
		}
	}

	/**
	 * @param int $post_id Attachment ID.
	 */
	public function on_deleted( $post_id ): void {
		unset( $this->pending[ (int) $post_id ] );
		$file = get_attached_file( $post_id );

		$this->log(
			'media_deleted',
			array(
				'severity'    => 'notice',
				'object_type' => 'attachment',
				'object_id'   => (int) $post_id,
				'object_name' => get_the_title( $post_id ),
				/* translators: %s: file name. */
				'message'     => sprintf( __( 'Media "%s" deleted', 'logspress' ), $file ? wp_basename( $file ) : get_the_title( $post_id ) ),
				'context'     => array( 'mime_type' => get_post_mime_type( $post_id ) ),
			)
		);
	}

	public function flush(): void {
		foreach ( $this->pending as $post_id => $changes ) {
			unset( $changes['_alt_old'] );
			if ( ! $changes || ! get_post( $post_id ) ) {
				continue;
			}
			$this->log(
				'media_updated',
				array(
					'object_type' => 'attachment',
					'object_id'   => $post_id,
					'object_name' => get_the_title( $post_id ),
					/* translators: 1: media title, 2: list of changed fields. */
					'message'     => sprintf( __( 'Media "%1$s" updated: %2$s', 'logspress' ), get_the_title( $post_id ), implode( ', ', wp_list_pluck( $changes, 'label' ) ) ),
					'context'     => array( 'changes' => $changes ),
				)
			);
		}
		$this->pending = array();
	}
}
