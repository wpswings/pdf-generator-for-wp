<?php
/**
 * Contract for a smart tag group resolver ("post", "user", "order" ...).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Smart_Tag_Resolver.
 */
interface PGFW_Smart_Tag_Resolver {

	/**
	 * Group prefix, e.g. "post" for {{post.title}}.
	 *
	 * @return string
	 */
	public function get_group();

	/**
	 * Tags this resolver offers, for pickers and docs: key => label.
	 *
	 * @return array
	 */
	public function get_tags();

	/**
	 * Value for a key, or null when it cannot be resolved.
	 *
	 * @param string $key     Key after the group, e.g. "title" or "meta.price".
	 * @param array  $context Parse context.
	 * @return string|int|float|null
	 */
	public function resolve( $key, array $context );

	/**
	 * Whether the value is trusted HTML (not escaped).
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key );
}
