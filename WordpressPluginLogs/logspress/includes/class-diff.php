<?php
/**
 * Value comparison and diff rendering.
 *
 * A "change" is an array stored in the log context:
 *   [ 'label' => string, 'old' => string, 'new' => string ]            small values, stored verbatim
 *   [ 'label' => string, 'diff' => string, 'old_length' => int, ... ]   large values, stored as a line diff
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Diff {

	/** Up to this many bytes (old + new) both values are stored verbatim. */
	const INLINE_LIMIT = 30000;

	/** Hard cap for any stored diff. */
	const MAX_LENGTH = 65000;

	const MASK = '••••••';

	/**
	 * Compares two values. Returns null when they are equal.
	 *
	 * @param mixed  $old   Old value.
	 * @param mixed  $new   New value.
	 * @param string $label Human readable label.
	 * @param bool   $mask  Hide the values (passwords, secrets), only record that it changed.
	 * @return array|null
	 */
	public static function compare( $old, $new, string $label = '', bool $mask = false ): ?array {
		$a = self::to_text( $old );
		$b = self::to_text( $new );

		if ( $a === $b ) {
			return null;
		}

		$change = array( 'label' => $label );

		if ( $mask ) {
			$change['old']    = '' === $a ? '' : self::MASK;
			$change['new']    = '' === $b ? '' : self::MASK;
			$change['masked'] = true;
			return $change;
		}

		if ( strlen( $a ) + strlen( $b ) <= self::INLINE_LIMIT ) {
			$change['old'] = $a;
			$change['new'] = $b;
			return $change;
		}

		$change['diff']       = self::truncate( self::line_diff( $a, $b ) );
		$change['old_length'] = strlen( $a );
		$change['new_length'] = strlen( $b );
		$change['old_hash']   = md5( $a );
		$change['new_hash']   = md5( $b );

		return $change;
	}

	/**
	 * Normalizes any value to comparable/displayable text. Arrays and JSON strings are pretty printed
	 * so diffs are line based (e.g. Elementor's `_elementor_data`).
	 *
	 * @param mixed $value Value.
	 */
	public static function to_text( $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_scalar( $value ) ) {
			$value   = (string) $value;
			$decoded = self::maybe_json( $value );
			return null !== $decoded ? self::pretty( $decoded ) : $value;
		}
		return self::pretty( $value );
	}

	/**
	 * Line based diff with 3 lines of context. Lines are prefixed with "+", "-", " " or "@@".
	 */
	public static function line_diff( string $old, string $new, int $context = 3 ): string {
		if ( ! class_exists( 'Text_Diff', false ) ) {
			require_once ABSPATH . WPINC . '/wp-diff.php';
		}

		$a    = explode( "\n", str_replace( "\r\n", "\n", $old ) );
		$b    = explode( "\n", str_replace( "\r\n", "\n", $new ) );
		$diff = new \Text_Diff( 'native', array( $a, $b ) );
		$ops  = $diff->getDiff();
		$last = count( $ops ) - 1;
		$out  = array();

		foreach ( $ops as $i => $op ) {
			if ( $op instanceof \Text_Diff_Op_copy ) {
				$lines = is_array( $op->orig ) ? $op->orig : array();
				$count = count( $lines );
				$head  = 0 === $i ? array() : array_slice( $lines, 0, $context );
				$tail  = $i === $last ? array() : array_slice( $lines, -$context );

				if ( 0 !== $i && $i !== $last && $count <= $context * 2 ) {
					$head = $lines;
					$tail = array();
				}

				foreach ( $head as $line ) {
					$out[] = ' ' . $line;
				}
				if ( $count > count( $head ) + count( $tail ) ) {
					$out[] = '@@ …';
				}
				foreach ( $tail as $line ) {
					$out[] = ' ' . $line;
				}
				continue;
			}

			foreach ( is_array( $op->orig ) ? $op->orig : array() as $line ) {
				$out[] = '-' . $line;
			}
			foreach ( is_array( $op->final ) ? $op->final : array() as $line ) {
				$out[] = '+' . $line;
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * HTML for a stored change (escaped).
	 */
	public static function render( array $change ): string {
		if ( isset( $change['diff'] ) ) {
			$html = '<pre class="logspress-linediff">';
			foreach ( explode( "\n", (string) $change['diff'] ) as $line ) {
				$first = substr( $line, 0, 1 );
				$class = '';
				if ( '+' === $first ) {
					$class = 'add';
				} elseif ( '-' === $first ) {
					$class = 'del';
				} elseif ( '@' === $first ) {
					$class = 'hunk';
				}
				$html .= '<span class="' . esc_attr( $class ) . '">' . esc_html( $line ) . "</span>\n";
			}
			return $html . '</pre>';
		}

		$old = (string) ( $change['old'] ?? '' );
		$new = (string) ( $change['new'] ?? '' );

		$table = wp_text_diff(
			$old,
			$new,
			array(
				'title_left'      => esc_html__( 'Before', 'logspress' ),
				'title_right'     => esc_html__( 'After', 'logspress' ),
				'show_split_view' => true,
			)
		);

		if ( $table ) {
			return $table;
		}

		// wp_text_diff() ignores whitespace-only changes; show both values instead.
		return '<div class="logspress-sidebyside"><div><strong>' . esc_html__( 'Before', 'logspress' ) . '</strong><pre>' . esc_html( $old ) . '</pre></div>'
			. '<div><strong>' . esc_html__( 'After', 'logspress' ) . '</strong><pre>' . esc_html( $new ) . '</pre></div></div>';
	}

	/**
	 * @return array|null Decoded JSON array/object, or null when the string is not JSON.
	 */
	private static function maybe_json( string $value ) {
		$trimmed = ltrim( $value );
		if ( '' === $trimmed || ( '{' !== $trimmed[0] && '[' !== $trimmed[0] ) ) {
			return null;
		}
		$decoded = json_decode( $value, true );
		return ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) ? $decoded : null;
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function pretty( $value ): string {
		$json = wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		if ( false !== $json ) {
			return $json;
		}
		return is_scalar( $value ) ? (string) $value : gettype( $value );
	}

	private static function truncate( string $text ): string {
		if ( strlen( $text ) <= self::MAX_LENGTH ) {
			return $text;
		}
		$cut = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, self::MAX_LENGTH, 'UTF-8' ) : substr( $text, 0, self::MAX_LENGTH );
		return $cut . "\n@@ … [truncated]";
	}
}
