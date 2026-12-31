<?php
/**
 * Smart Tag parser and resolver registry.
 *
 * Syntax: {{group.key}} with optional modifiers {{group.key|modifier:arg|...}}.
 * Modifiers: default:<text>, upper, lower, title, trim, format:<date format>, number:<decimals>, raw.
 * Values are HTML-escaped unless the resolver marks them as HTML or "raw" is used.
 * Unknown groups/keys are left in place so later passes (or other resolvers) can handle them.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Smart_Tags.
 */
class PGFW_Smart_Tags {

	/**
	 * Tag pattern.
	 */
	const PATTERN = '/\{\{\s*([a-z0-9_]+)\.([a-z0-9_\-\.]+)\s*((?:\|\s*[a-z_]+(?:\s*:[^|}]*)?\s*)*)\}\}/i';

	/**
	 * Cached resolvers.
	 *
	 * @var PGFW_Smart_Tag_Resolver[]|null
	 */
	private static $resolvers = null;

	/**
	 * Registered resolvers, keyed by group.
	 *
	 * @return PGFW_Smart_Tag_Resolver[]
	 */
	public static function get_resolvers() {
		if ( null === self::$resolvers ) {
			$defaults = array(
				new PGFW_Smart_Tag_Resolver_Post(),
				new PGFW_Smart_Tag_Resolver_User(),
				new PGFW_Smart_Tag_Resolver_Site(),
				new PGFW_Smart_Tag_Resolver_Date(),
			);

			/**
			 * Filter the smart tag resolvers.
			 *
			 * @since 1.7.0
			 * @param PGFW_Smart_Tag_Resolver[] $resolvers Resolver instances.
			 */
			$list = (array) apply_filters( 'pgfw_smart_tag_resolvers', $defaults );

			self::$resolvers = array();
			foreach ( $list as $resolver ) {
				if ( $resolver instanceof PGFW_Smart_Tag_Resolver ) {
					self::$resolvers[ strtolower( $resolver->get_group() ) ] = $resolver;
				}
			}
		}
		return self::$resolvers;
	}

	/**
	 * Clear the resolver cache (after adding a filter late, and in tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$resolvers = null;
	}

	/**
	 * All available tags: "{{group.key}}" => label.
	 *
	 * @return array
	 */
	public static function get_available_tags() {
		$tags = array();
		foreach ( self::get_resolvers() as $group => $resolver ) {
			foreach ( $resolver->get_tags() as $key => $label ) {
				$tags[ '{{' . $group . '.' . $key . '}}' ] = $label;
			}
		}
		return $tags;
	}

	/**
	 * Find tags in a string.
	 *
	 * @param string $text Text.
	 * @return array[] Each: tag, group, key, modifiers (array of [name, arg|null]).
	 */
	public static function tokenize( $text ) {
		$tokens = array();
		if ( ! is_string( $text ) || false === strpos( $text, '{{' ) ) {
			return $tokens;
		}
		preg_match_all( self::PATTERN, $text, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$tokens[] = array(
				'tag'       => $match[0],
				'group'     => strtolower( $match[1] ),
				'key'       => $match[2],
				'modifiers' => self::parse_modifiers( $match[3] ),
			);
		}
		return $tokens;
	}

	/**
	 * Replace smart tags.
	 *
	 * @param string $text    Text.
	 * @param array  $context Context.
	 * @return string
	 */
	public static function parse( $text, array $context = array() ) {
		if ( ! is_string( $text ) || false === strpos( $text, '{{' ) ) {
			return (string) $text;
		}
		$context   = self::normalise_context( $context );
		$resolvers = self::get_resolvers();

		return preg_replace_callback(
			self::PATTERN,
			function ( $match ) use ( $context, $resolvers ) {
				$group = strtolower( $match[1] );
				$key   = $match[2];
				if ( ! isset( $resolvers[ $group ] ) ) {
					return $match[0];
				}
				$resolver  = $resolvers[ $group ];
				$value     = $resolver->resolve( $key, $context );
				$modifiers = self::parse_modifiers( $match[3] );

				/**
				 * Filter a resolved smart tag value before modifiers run.
				 *
				 * @since 1.7.0
				 * @param mixed  $value   Value (null = unresolved).
				 * @param string $group   Group.
				 * @param string $key     Key.
				 * @param array  $context Context.
				 */
				$value = apply_filters( 'pgfw_smart_tag_value', $value, $group, $key, $context );

				if ( null === $value && ! self::has_modifier( $modifiers, 'default' ) ) {
					return $match[0];
				}
				if ( self::is_user_input( $resolver, $group, $key ) ) {
					// Text typed by customers and visitors is always escaped: never honour "|raw" for it.
					$modifiers = array_filter(
						$modifiers,
						function ( $modifier ) {
							return 'raw' !== $modifier[0];
						}
					);
				}
				return self::apply_modifiers( $value, $modifiers, $resolver->is_html( $key ) );
			},
			$text
		);
	}

	/**
	 * Whether a tag's value may hold text typed by a customer or visitor (order, customer, form, ...).
	 *
	 * @param PGFW_Smart_Tag_Resolver $resolver Resolver.
	 * @param string                  $group    Group.
	 * @param string                  $key      Key.
	 * @return bool
	 */
	private static function is_user_input( $resolver, $group, $key ) {
		$is = in_array( $group, array( 'order', 'customer', 'refund', 'items', 'form', 'user' ), true ) && ! $resolver->is_html( $key );

		/**
		 * Filter whether a smart tag holds text typed by customers or visitors. Such values are always
		 * escaped, also with the |raw modifier.
		 *
		 * @since 1.7.0
		 * @param bool   $is    User input.
		 * @param string $group Group.
		 * @param string $key   Key.
		 */
		return (bool) apply_filters( 'pgfw_smart_tag_is_user_input', $is, $group, $key );
	}

	/**
	 * Text to place in a template that is parsed later: escaped, and "{{...}}" in it stays plain text.
	 *
	 * @param string $text Text (e.g. a customer note).
	 * @return string HTML.
	 */
	public static function escape_text( $text ) {
		return str_replace( array( '{', '}' ), array( '&#123;', '&#125;' ), esc_html( (string) $text ) );
	}

	/**
	 * Parse "|upper|default:N/A" into a list.
	 *
	 * @param string $raw Raw modifier string.
	 * @return array
	 */
	private static function parse_modifiers( $raw ) {
		$modifiers = array();
		foreach ( array_filter( array_map( 'trim', explode( '|', (string) $raw ) ), 'strlen' ) as $part ) {
			$pieces      = explode( ':', $part, 2 );
			$modifiers[] = array( strtolower( trim( $pieces[0] ) ), isset( $pieces[1] ) ? trim( $pieces[1] ) : null );
		}
		return $modifiers;
	}

	/**
	 * Whether a modifier is present.
	 *
	 * @param array  $modifiers Modifiers.
	 * @param string $name      Name.
	 * @return bool
	 */
	private static function has_modifier( array $modifiers, $name ) {
		foreach ( $modifiers as $modifier ) {
			if ( $name === $modifier[0] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Apply modifiers and escape.
	 *
	 * @param mixed $value     Value.
	 * @param array $modifiers Modifiers.
	 * @param bool  $is_html   Whether the value is trusted HTML.
	 * @return string
	 */
	private static function apply_modifiers( $value, array $modifiers, $is_html ) {
		$raw = $is_html;
		if ( ! $is_html && is_string( $value ) ) {
			// WordPress often returns entity-encoded text (titles, site name); work on plain text and escape once at the end.
			$value = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
		}
		foreach ( $modifiers as $modifier ) {
			list( $name, $arg ) = $modifier;
			switch ( $name ) {
				case 'default':
					if ( null === $value || '' === $value ) {
						$value = (string) $arg;
					}
					break;
				case 'upper':
					$value = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $value ) : strtoupper( (string) $value );
					break;
				case 'lower':
					$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $value ) : strtolower( (string) $value );
					break;
				case 'title':
					$value = ucwords( (string) $value );
					break;
				case 'trim':
					$value = trim( (string) $value );
					break;
				case 'format':
					$timestamp = is_numeric( $value ) ? (int) $value : strtotime( (string) $value );
					if ( $timestamp && null !== $arg ) {
						$value = wp_date( $arg, $timestamp );
					}
					break;
				case 'number':
					if ( is_numeric( $value ) ) {
						$value = number_format_i18n( (float) $value, null === $arg ? 0 : absint( $arg ) );
					}
					break;
				case 'raw':
					$raw = true;
					break;
				default:
					/**
					 * Apply a custom smart tag modifier.
					 *
					 * @since 1.7.0
					 * @param mixed       $value Value.
					 * @param string|null $arg   Modifier argument.
					 */
					$value = apply_filters( 'pgfw_smart_tag_modifier_' . $name, $value, $arg );
			}
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		return $raw ? $value : esc_html( $value );
	}

	/**
	 * Fill post/user defaults and turn IDs into objects.
	 *
	 * @param array $context Context.
	 * @return array
	 */
	private static function normalise_context( array $context ) {
		if ( ! array_key_exists( 'post', $context ) ) {
			$context['post'] = get_post();
		} elseif ( is_numeric( $context['post'] ) ) {
			$context['post'] = get_post( (int) $context['post'] );
		}
		if ( ! array_key_exists( 'user', $context ) ) {
			$context['user'] = wp_get_current_user();
		} elseif ( is_numeric( $context['user'] ) ) {
			$context['user'] = get_userdata( (int) $context['user'] );
		}
		return $context;
	}
}
