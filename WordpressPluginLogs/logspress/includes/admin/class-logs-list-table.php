<?php
/**
 * Activity log list table.
 *
 * @package LogsPress
 */

namespace LogsPress\Admin;

use LogsPress\Log_Repository;
use function LogsPress\format_date;
use function LogsPress\role_label;
use function LogsPress\severities;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Logs_List_Table extends \WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * @var array<string,mixed>
	 */
	private $filters = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Filters from the query string (sanitized).
	 *
	 * @return array<string,mixed>
	 */
	public static function current_filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$get = static function ( string $key ): string {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		// phpcs:enable
		$date = static function ( string $value ): string {
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
		};

		return array(
			'severity'    => sanitize_key( $get( 'severity' ) ),
			'event'       => sanitize_key( $get( 'event' ) ),
			'object_type' => sanitize_key( $get( 'object_type' ) ),
			'object_id'   => absint( $get( 'object_id' ) ),
			'user_id'     => absint( $get( 'user_id' ) ),
			'date_from'   => $date( $get( 'date_from' ) ),
			'date_to'     => $date( $get( 'date_to' ) ),
			'search'      => $get( 's' ),
			'orderby'     => sanitize_key( $get( 'orderby' ) ),
			'order'       => $get( 'order' ),
		);
	}

	public function get_columns() {
		return array(
			'created_at' => __( 'Date', 'logspress' ),
			'severity'   => __( 'Severity', 'logspress' ),
			'event'      => __( 'Event', 'logspress' ),
			'message'    => __( 'Message', 'logspress' ),
			'object'     => __( 'Object', 'logspress' ),
			'user'       => __( 'User', 'logspress' ),
			'ip'         => __( 'IP', 'logspress' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'created_at' => array( 'created_at', true ),
			'severity'   => array( 'severity', false ),
			'event'      => array( 'event', false ),
		);
	}

	public function prepare_items() {
		$this->filters = self::current_filters();

		$result = Log_Repository::query(
			array_merge(
				$this->filters,
				array(
					'per_page' => self::PER_PAGE,
					'page'     => $this->get_pagenum(),
				)
			)
		);

		$this->items = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
				'total_pages' => (int) ceil( $result['total'] / self::PER_PAGE ),
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'message' );
	}

	public function no_items() {
		esc_html_e( 'No logs found.', 'logspress' );
	}

	/**
	 * @param object $item   Row.
	 * @param string $column Column.
	 */
	protected function column_default( $item, $column ) {
		return isset( $item->$column ) ? esc_html( (string) $item->$column ) : '';
	}

	protected function column_created_at( $item ) {
		$timestamp = strtotime( $item->created_at . ' UTC' );
		/* translators: %s: human readable time difference. */
		$ago = sprintf( __( '%s ago', 'logspress' ), human_time_diff( $timestamp ) );
		return esc_html( format_date( $item->created_at ) ) . '<br><span class="logspress-muted">' . esc_html( $ago ) . '</span>';
	}

	protected function column_severity( $item ) {
		$labels = severities();
		return sprintf(
			'<a href="%1$s" class="logspress-badge logspress-sev-%2$s">%3$s</a>',
			esc_url( $this->filter_url( array( 'severity' => $item->severity ) ) ),
			esc_attr( $item->severity ),
			esc_html( $labels[ $item->severity ] ?? $item->severity )
		);
	}

	protected function column_event( $item ) {
		return sprintf(
			'<a href="%1$s"><code>%2$s</code></a>',
			esc_url( $this->filter_url( array( 'event' => $item->event ) ) ),
			esc_html( $item->event )
		);
	}

	protected function column_message( $item ) {
		$url = $this->detail_url( (int) $item->id );
		$out = sprintf( '<a class="row-title" href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $item->message ) );
		return $out . $this->row_actions(
			array(
				'view' => sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'View details', 'logspress' ) ),
			)
		);
	}

	protected function column_object( $item ) {
		if ( '' === (string) $item->object_type ) {
			return '&mdash;';
		}
		$out = '<span class="logspress-muted">' . esc_html( $item->object_type ) . '</span><br>' . esc_html( $item->object_name );
		if ( $item->object_id ) {
			$url  = $this->filter_url(
				array(
					'object_type' => $item->object_type,
					'object_id'   => (int) $item->object_id,
				)
			);
			$out .= sprintf(
				' <a href="%1$s" title="%2$s">#%3$d</a>',
				esc_url( $url ),
				esc_attr__( 'History of this object', 'logspress' ),
				(int) $item->object_id
			);
		}
		return $out;
	}

	protected function column_user( $item ) {
		if ( ! (int) $item->user_id ) {
			return '<span class="logspress-muted">' . esc_html__( 'System / visitor', 'logspress' ) . '</span>';
		}
		return sprintf(
			'<a href="%1$s">%2$s</a><br><span class="logspress-muted">%3$s</span>',
			esc_url( $this->filter_url( array( 'user_id' => (int) $item->user_id ) ) ),
			esc_html( $item->user_login ),
			esc_html( role_label( (string) $item->user_role ) )
		);
	}

	protected function column_ip( $item ) {
		return $item->ip ? esc_html( $item->ip ) : '&mdash;';
	}

	/**
	 * @param string $which top|bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$f      = $this->filters;
		$active = array_filter( array( $f['severity'], $f['event'], $f['object_type'], $f['object_id'], $f['user_id'], $f['date_from'], $f['date_to'], $f['search'] ) );
		?>
		<div class="alignleft actions logspress-filters">
			<select name="severity" aria-label="<?php esc_attr_e( 'Severity', 'logspress' ); ?>">
				<option value=""><?php esc_html_e( 'All severities', 'logspress' ); ?></option>
				<?php foreach ( severities() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $f['severity'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="event" aria-label="<?php esc_attr_e( 'Event', 'logspress' ); ?>">
				<option value=""><?php esc_html_e( 'All events', 'logspress' ); ?></option>
				<?php foreach ( Log_Repository::distinct( 'event' ) as $value ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $f['event'], $value ); ?>><?php echo esc_html( $value ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="object_type" aria-label="<?php esc_attr_e( 'Object type', 'logspress' ); ?>">
				<option value=""><?php esc_html_e( 'All objects', 'logspress' ); ?></option>
				<?php foreach ( Log_Repository::distinct( 'object_type' ) as $value ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $f['object_type'], $value ); ?>><?php echo esc_html( $value ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="logspress-date-from"><?php esc_html_e( 'From', 'logspress' ); ?></label>
			<input type="date" id="logspress-date-from" name="date_from" value="<?php echo esc_attr( $f['date_from'] ); ?>">
			<label class="screen-reader-text" for="logspress-date-to"><?php esc_html_e( 'To', 'logspress' ); ?></label>
			<input type="date" id="logspress-date-to" name="date_to" value="<?php echo esc_attr( $f['date_to'] ); ?>">
			<?php if ( $f['user_id'] ) : ?>
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $f['user_id'] ); ?>">
			<?php endif; ?>
			<?php if ( $f['object_id'] ) : ?>
				<input type="hidden" name="object_id" value="<?php echo esc_attr( (string) $f['object_id'] ); ?>">
			<?php endif; ?>
			<?php submit_button( __( 'Filter', 'logspress' ), '', 'filter_action', false ); ?>
			<?php if ( $active ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=logspress' ) ); ?>"><?php esc_html_e( 'Reset', 'logspress' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * URL keeping the current filters and overriding some.
	 *
	 * @param array $args Filters to set.
	 */
	private function filter_url( array $args ): string {
		$keep    = array( 'severity', 'event', 'object_type', 'object_id', 'user_id', 'date_from', 'date_to' );
		$current = array_filter( array_intersect_key( $this->filters, array_flip( $keep ) ) );
		return add_query_arg( array_merge( array( 'page' => 'logspress' ), $current, $args ), admin_url( 'admin.php' ) );
	}

	private function detail_url( int $id ): string {
		return add_query_arg(
			array(
				'page' => 'logspress',
				'log'  => $id,
			),
			admin_url( 'admin.php' )
		);
	}
}
