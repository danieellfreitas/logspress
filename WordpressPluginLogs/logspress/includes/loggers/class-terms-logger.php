<?php
/**
 * Taxonomy terms (categories, tags, custom taxonomies).
 *
 * @package LogsPress
 */

namespace LogsPress\Loggers;

use LogsPress\Diff;

defined( 'ABSPATH' ) || exit;

class Terms_Logger extends Base_Logger {

	/**
	 * Terms captured before an update.
	 *
	 * @var array<int,\WP_Term>
	 */
	private $before = array();

	public function register(): void {
		add_action( 'created_term', array( $this, 'on_created' ), 10, 3 );
		add_action( 'edit_terms', array( $this, 'capture' ), 10, 2 );
		add_action( 'edited_term', array( $this, 'on_edited' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'on_deleted' ), 10, 4 );
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_created( $term_id, $tt_id, $taxonomy ): void {
		if ( $this->is_ignored( $taxonomy ) ) {
			return;
		}
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		$this->log(
			'term_created',
			array(
				'object_type' => 'term',
				'object_id'   => (int) $term_id,
				'object_name' => $term->name,
				/* translators: 1: taxonomy label, 2: term name. */
				'message'     => sprintf( __( '%1$s "%2$s" created', 'logspress' ), $this->label( $taxonomy ), $term->name ),
				'context'     => array(
					'taxonomy' => $taxonomy,
					'slug'     => $term->slug,
				),
			)
		);
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function capture( $term_id, $taxonomy ): void {
		$term = get_term( $term_id, $taxonomy );
		if ( $term instanceof \WP_Term ) {
			$this->before[ (int) $term_id ] = $term;
		}
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_edited( $term_id, $tt_id, $taxonomy ): void {
		if ( $this->is_ignored( $taxonomy ) ) {
			return;
		}
		$old = $this->before[ (int) $term_id ] ?? null;
		$new = get_term( $term_id, $taxonomy );
		if ( ! $old || ! $new instanceof \WP_Term ) {
			return;
		}

		$fields  = array(
			'name'        => __( 'Name', 'logspress' ),
			'slug'        => __( 'Slug', 'logspress' ),
			'description' => __( 'Description', 'logspress' ),
			'parent'      => __( 'Parent', 'logspress' ),
		);
		$changes = array();
		foreach ( $fields as $field => $label ) {
			$change = Diff::compare( $old->$field, $new->$field, $label );
			if ( $change ) {
				$changes[ $field ] = $change;
			}
		}
		if ( ! $changes ) {
			return;
		}

		$this->log(
			'term_updated',
			array(
				'object_type' => 'term',
				'object_id'   => (int) $term_id,
				'object_name' => $new->name,
				/* translators: 1: taxonomy label, 2: term name, 3: list of changed fields. */
				'message'     => sprintf( __( '%1$s "%2$s" updated: %3$s', 'logspress' ), $this->label( $taxonomy ), $new->name, implode( ', ', wp_list_pluck( $changes, 'label' ) ) ),
				'context'     => array(
					'taxonomy' => $taxonomy,
					'changes'  => $changes,
				),
			)
		);
	}

	/**
	 * @param int      $term_id      Term ID.
	 * @param int      $tt_id        Term taxonomy ID.
	 * @param string   $taxonomy     Taxonomy.
	 * @param \WP_Term $deleted_term Deleted term.
	 */
	public function on_deleted( $term_id, $tt_id, $taxonomy, $deleted_term ): void {
		if ( $this->is_ignored( $taxonomy ) ) {
			return;
		}
		$name = $deleted_term instanceof \WP_Term ? $deleted_term->name : '#' . $term_id;
		$this->log(
			'term_deleted',
			array(
				'severity'    => 'notice',
				'object_type' => 'term',
				'object_id'   => (int) $term_id,
				'object_name' => $name,
				/* translators: 1: taxonomy label, 2: term name. */
				'message'     => sprintf( __( '%1$s "%2$s" deleted', 'logspress' ), $this->label( $taxonomy ), $name ),
				'context'     => array( 'taxonomy' => $taxonomy ),
			)
		);
	}

	private function is_ignored( $taxonomy ): bool {
		$ignored = (array) apply_filters( 'logspress_ignored_taxonomies', array( 'nav_menu', 'post_format', 'wp_theme', 'wp_template_part_area' ) );
		return in_array( (string) $taxonomy, $ignored, true );
	}

	private function label( string $taxonomy ): string {
		$tax = get_taxonomy( $taxonomy );
		return $tax ? $tax->labels->singular_name : $taxonomy;
	}
}
