<?php
/**
 * Custom field plugin smart tags (ACF, Meta Box, JetEngine), registered when the plugin is active.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags/fields
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-smart-tag-resolver-fields.php';
require_once __DIR__ . '/class-pgfw-smart-tag-resolver-acf.php';
require_once __DIR__ . '/class-pgfw-smart-tag-resolver-metabox.php';
require_once __DIR__ . '/class-pgfw-smart-tag-resolver-jetengine.php';

add_filter(
	'pgfw_smart_tag_resolvers',
	static function ( $resolvers ) {
		foreach ( array( 'PGFW_Smart_Tag_Resolver_ACF', 'PGFW_Smart_Tag_Resolver_Metabox', 'PGFW_Smart_Tag_Resolver_JetEngine' ) as $pgfw_class ) {
			$pgfw_resolver = new $pgfw_class();
			if ( $pgfw_resolver->is_active() ) {
				$resolvers[] = $pgfw_resolver;
			}
		}
		return $resolvers;
	}
);
