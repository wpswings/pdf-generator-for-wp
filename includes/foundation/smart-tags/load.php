<?php
/**
 * Smart Tag module: {{group.key|modifier}} placeholders for templates.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-pgfw-smart-tag-resolver.php';
require_once __DIR__ . '/class-pgfw-smart-tags.php';
require_once __DIR__ . '/resolvers/class-pgfw-smart-tag-resolver-post.php';
require_once __DIR__ . '/resolvers/class-pgfw-smart-tag-resolver-user.php';
require_once __DIR__ . '/resolvers/class-pgfw-smart-tag-resolver-site.php';
require_once __DIR__ . '/resolvers/class-pgfw-smart-tag-resolver-date.php';
require_once __DIR__ . '/fields/load.php';

if ( ! function_exists( 'pgfw_parse_smart_tags' ) ) {
	/**
	 * Replace smart tags in a string.
	 *
	 * @since 1.7.0
	 * @param string $text    Template text.
	 * @param array  $context Context: post (WP_Post|int), user (WP_User|int), plus any keys other resolvers need.
	 * @return string
	 */
	function pgfw_parse_smart_tags( $text, array $context = array() ) {
		return PGFW_Smart_Tags::parse( $text, $context );
	}
}
