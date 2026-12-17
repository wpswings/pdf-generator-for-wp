<?php
/**
 * Conditional show/hide for Builder blocks.
 *
 * A block may carry:
 *   'conditions' => array(
 *     'action' => 'show' | 'hide',   // what to do when the rules match
 *     'match'  => 'all' | 'any',
 *     'rules'  => array( array( 'field' => 'meta:price', 'operator' => 'gt', 'value' => '10' ), ... ),
 *   )
 *
 * Field forms:
 *   meta:KEY        post meta of the rendered post (arrays joined with ", ")
 *   group.key       any smart tag without braces, e.g. post.title, form.field.your-email, order.status
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/builder
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builder block conditions.
 */
class PGFW_Builder_Conditions {

	/**
	 * Operators: key => label.
	 *
	 * @return array
	 */
	public static function operators() {
		return array(
			'is'           => __( 'is', 'pdf-generator-for-wp' ),
			'is_not'       => __( 'is not', 'pdf-generator-for-wp' ),
			'contains'     => __( 'contains', 'pdf-generator-for-wp' ),
			'not_contains' => __( 'does not contain', 'pdf-generator-for-wp' ),
			'starts_with'  => __( 'starts with', 'pdf-generator-for-wp' ),
			'ends_with'    => __( 'ends with', 'pdf-generator-for-wp' ),
			'in'           => __( 'is one of (comma separated)', 'pdf-generator-for-wp' ),
			'empty'        => __( 'is empty', 'pdf-generator-for-wp' ),
			'not_empty'    => __( 'is not empty', 'pdf-generator-for-wp' ),
			'gt'           => __( 'greater than', 'pdf-generator-for-wp' ),
			'gte'          => __( 'greater than or equal', 'pdf-generator-for-wp' ),
			'lt'           => __( 'less than', 'pdf-generator-for-wp' ),
			'lte'          => __( 'less than or equal', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Sanitize a block's conditions. Returns an empty array when there are no usable rules.
	 *
	 * @param mixed $conditions Raw conditions.
	 * @return array
	 */
	public static function sanitize( $conditions ) {
		if ( ! is_array( $conditions ) || empty( $conditions['rules'] ) || ! is_array( $conditions['rules'] ) ) {
			return array();
		}
		$operators = self::operators();
		$rules     = array();
		foreach ( $conditions['rules'] as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$field    = isset( $rule['field'] ) ? preg_replace( '/[^A-Za-z0-9_\-\.:]/', '', (string) $rule['field'] ) : '';
			$operator = isset( $rule['operator'] ) ? (string) $rule['operator'] : 'is';
			if ( '' === $field ) {
				continue;
			}
			$rules[] = array(
				'field'    => $field,
				'operator' => isset( $operators[ $operator ] ) ? $operator : 'is',
				'value'    => isset( $rule['value'] ) ? sanitize_text_field( (string) $rule['value'] ) : '',
			);
		}
		if ( ! $rules ) {
			return array();
		}
		return array(
			'action' => isset( $conditions['action'] ) && 'hide' === $conditions['action'] ? 'hide' : 'show',
			'match'  => isset( $conditions['match'] ) && 'any' === $conditions['match'] ? 'any' : 'all',
			'rules'  => $rules,
		);
	}

	/**
	 * Whether a block is visible for the given context.
	 *
	 * @param array $block   Block (v1 or v2 shape; reads $block['conditions']).
	 * @param array $context Smart tag context ('post' => WP_Post|int, 'form_entry', 'order', ...).
	 * @return bool
	 */
	public static function is_visible( array $block, array $context = array() ) {
		$conditions = self::sanitize( isset( $block['conditions'] ) ? $block['conditions'] : array() );
		$visible    = true;
		if ( $conditions ) {
			$matched = self::matches( $conditions, $context );
			$visible = 'show' === $conditions['action'] ? $matched : ! $matched;
		}

		/**
		 * Filter whether a Builder block is rendered.
		 *
		 * @param bool  $visible Visible.
		 * @param array $block   Block.
		 * @param array $context Context.
		 */
		return (bool) apply_filters( 'pgfw_builder_block_visible', $visible, $block, $context );
	}

	/**
	 * Whether the rules match.
	 *
	 * @param array $conditions Sanitized conditions.
	 * @param array $context    Context.
	 * @return bool
	 */
	public static function matches( array $conditions, array $context ) {
		$any = 'any' === $conditions['match'];
		foreach ( $conditions['rules'] as $rule ) {
			$result = self::compare( self::field_value( $rule['field'], $context ), $rule['operator'], $rule['value'] );
			if ( $any && $result ) {
				return true;
			}
			if ( ! $any && ! $result ) {
				return false;
			}
		}
		return ! $any;
	}

	/**
	 * Value of a condition field (plain text).
	 *
	 * @param string $field   Field.
	 * @param array  $context Context.
	 * @return string
	 */
	public static function field_value( $field, array $context ) {
		$value = null;
		if ( 0 === strpos( $field, 'meta:' ) ) {
			$post = isset( $context['post'] ) ? get_post( $context['post'] ) : null;
			if ( $post ) {
				$meta  = get_post_meta( $post->ID, substr( $field, 5 ), true );
				$value = is_array( $meta ) ? implode( ', ', array_filter( array_map( 'strval', array_filter( $meta, 'is_scalar' ) ), 'strlen' ) ) : (string) $meta;
			}
		} elseif ( class_exists( 'PGFW_Smart_Tags' ) && preg_match( '/^[a-z0-9_]+\.[a-z0-9_\-\.]+$/i', $field ) ) {
			$tag   = '{{' . $field . '}}';
			$value = PGFW_Smart_Tags::parse( $tag, $context );
			$value = $tag === $value ? '' : html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' );
		}

		/**
		 * Filter the value a Builder condition compares.
		 *
		 * @param string|null $value   Value (null when the field form is unknown).
		 * @param string      $field   Field.
		 * @param array       $context Context.
		 */
		return trim( (string) apply_filters( 'pgfw_builder_condition_value', $value, $field, $context ) );
	}

	/**
	 * Compare a value (case-insensitive for text, numeric for gt/lt).
	 *
	 * @param string $actual   Actual value.
	 * @param string $operator Operator.
	 * @param string $expected Expected value.
	 * @return bool
	 */
	public static function compare( $actual, $operator, $expected ) {
		$a = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $actual ) : strtolower( (string) $actual );
		$e = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $expected ) ) : strtolower( trim( (string) $expected ) );

		switch ( $operator ) {
			case 'is':
				return $a === $e;
			case 'is_not':
				return $a !== $e;
			case 'contains':
				return '' !== $e && false !== strpos( $a, $e );
			case 'not_contains':
				return '' === $e || false === strpos( $a, $e );
			case 'starts_with':
				return '' !== $e && 0 === strpos( $a, $e );
			case 'ends_with':
				return '' !== $e && substr( $a, -strlen( $e ) ) === $e;
			case 'in':
				return in_array( $a, array_map( 'trim', explode( ',', $e ) ), true );
			case 'empty':
				return '' === $a;
			case 'not_empty':
				return '' !== $a;
			case 'gt':
			case 'gte':
			case 'lt':
			case 'lte':
				$x = self::to_number( $actual );
				$y = self::to_number( $expected );
				if ( null === $x || null === $y ) {
					return false;
				}
				if ( 'gt' === $operator ) {
					return $x > $y;
				}
				if ( 'gte' === $operator ) {
					return $x >= $y;
				}
				return 'lt' === $operator ? $x < $y : $x <= $y;
		}
		return false;
	}

	/**
	 * Number from text such as "$1,234.50" (null when there is none).
	 *
	 * @param string $value Value.
	 * @return float|null
	 */
	private static function to_number( $value ) {
		$clean = preg_replace( '/[^0-9.\-]/', '', (string) $value );
		return is_numeric( $clean ) ? (float) $clean : null;
	}
}
