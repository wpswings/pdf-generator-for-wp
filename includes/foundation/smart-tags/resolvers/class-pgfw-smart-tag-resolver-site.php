<?php
/**
 * {{site.*}} resolver.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Smart_Tag_Resolver_Site.
 */
class PGFW_Smart_Tag_Resolver_Site implements PGFW_Smart_Tag_Resolver {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'site';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'name'        => __( 'Site title', 'pdf-generator-for-wp' ),
			'description' => __( 'Tagline', 'pdf-generator-for-wp' ),
			'url'         => __( 'Site URL', 'pdf-generator-for-wp' ),
			'admin_email' => __( 'Admin email', 'pdf-generator-for-wp' ),
			'logo'        => __( 'Site logo URL', 'pdf-generator-for-wp' ),
			'language'    => __( 'Site language', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return string|null
	 */
	public function resolve( $key, array $context ) {
		switch ( $key ) {
			case 'name':
				return get_bloginfo( 'name' );
			case 'description':
				return get_bloginfo( 'description' );
			case 'url':
				return home_url( '/' );
			case 'admin_email':
				return get_option( 'admin_email' );
			case 'logo':
				$logo_id = (int) get_theme_mod( 'custom_logo' );
				$url     = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
				return $url ? $url : '';
			case 'language':
				return get_bloginfo( 'language' );
		}
		return null;
	}

	/**
	 * Never HTML.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		return false;
	}
}
