<?php
/**
 * Comments: new comments, moderation (approve, spam, trash) and deletion.
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

defined( 'ABSPATH' ) || exit;

class Comments_Logger extends Base_Logger {

	public function register(): void {
		add_action( 'wp_insert_comment', array( $this, 'on_inserted' ), 10, 2 );
		add_action( 'transition_comment_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'delete_comment', array( $this, 'on_deleted' ), 10, 2 );
	}

	/**
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment    Comment.
	 */
	public function on_inserted( $comment_id, $comment ): void {
		// Spam caught on arrival is not interesting activity.
		if ( ! $comment instanceof \WP_Comment || 'spam' === $comment->comment_approved ) {
			return;
		}
		$this->log(
			'comment_created',
			array(
				'object_type' => 'comment',
				'object_id'   => (int) $comment_id,
				'object_name' => get_the_title( $comment->comment_post_ID ),
				/* translators: 1: comment author, 2: post title. */
				'message'     => sprintf( __( 'New comment by "%1$s" on "%2$s"', 'logspress' ), $comment->comment_author, get_the_title( $comment->comment_post_ID ) ),
				'context'     => array(
					'post_id'  => (int) $comment->comment_post_ID,
					'approved' => $comment->comment_approved,
				),
			)
		);
	}

	/**
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment.
	 */
	public function on_status( $new_status, $old_status, $comment ): void {
		if ( $new_status === $old_status || ! $comment instanceof \WP_Comment ) {
			return;
		}
		$this->log(
			'comment_status_changed',
			array(
				'object_type' => 'comment',
				'object_id'   => (int) $comment->comment_ID,
				'object_name' => get_the_title( $comment->comment_post_ID ),
				/* translators: 1: comment author, 2: old status, 3: new status. */
				'message'     => sprintf( __( 'Comment by "%1$s" changed from %2$s to %3$s', 'logspress' ), $comment->comment_author, $old_status, $new_status ),
				'context'     => array( 'post_id' => (int) $comment->comment_post_ID ),
			)
		);
	}

	/**
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment    Comment.
	 */
	public function on_deleted( $comment_id, $comment = null ): void {
		$comment = $comment instanceof \WP_Comment ? $comment : get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}
		$this->log(
			'comment_deleted',
			array(
				'severity'    => 'notice',
				'object_type' => 'comment',
				'object_id'   => (int) $comment_id,
				'object_name' => get_the_title( $comment->comment_post_ID ),
				/* translators: 1: comment author, 2: post title. */
				'message'     => sprintf( __( 'Comment by "%1$s" on "%2$s" permanently deleted', 'logspress' ), $comment->comment_author, get_the_title( $comment->comment_post_ID ) ),
			)
		);
	}
}
