<?php
/**
 * Product catalog settings (WooCommerce → PDF catalog).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/catalog
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog settings: one catalog configuration stored in an option.
 */
class PGFW_Catalog_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'pgfw_catalog_settings';

	/**
	 * Product sources.
	 */
	const SOURCES = array( 'shop', 'category', 'selected' );

	/**
	 * Layouts.
	 */
	const LAYOUTS = array( 'grid', 'list' );

	/**
	 * Sort orders.
	 */
	const ORDERS = array( 'menu_order', 'title', 'price', 'price-desc', 'date', 'sku' );

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'source'               => 'shop',
			'categories'           => array(),
			'products'             => array(),
			'include_out_of_stock' => true,
			'orderby'              => 'menu_order',
			'layout'               => 'grid',
			'columns'              => 3,
			'cover'                => true,
			/* translators: %s: site name */
			'cover_title'          => sprintf( __( '%s Product Catalog', 'pdf-generator-for-wp' ), get_bloginfo( 'name' ) ),
			'cover_subtitle'       => '',
			'cover_image'          => 0,
			'toc'                  => true,
			'show_image'           => true,
			'show_price'           => true,
			'show_stock'           => true,
			'show_sku'             => true,
			'show_description'     => true,
			'paper'                => 'A4',
			'orientation'          => 'portrait',
			'filename'             => 'product-catalog',
			'public_link'          => false,
		);
	}

	/**
	 * Saved settings merged with the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$settings = self::sanitize( is_array( $saved ) ? $saved : array() );

		/**
		 * Filter the catalog settings.
		 *
		 * @since 1.7.0
		 * @param array $settings Settings.
		 */
		return (array) apply_filters( 'pgfw_catalog_settings', $settings );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw input.
	 * @return array Saved settings.
	 */
	public static function set( array $input ) {
		$settings = self::sanitize( $input );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Sanitize settings. Unknown keys are dropped; missing keys take the default.
	 * Checkbox keys must be present in $input to be on (a missing key means off) only when
	 * $input['_form'] is set, i.e. the input came from the settings form.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults = self::defaults();
		$from_form = ! empty( $input['_form'] );
		$out       = array();

		$out['source']  = self::choice( $input, 'source', self::SOURCES, $defaults['source'] );
		$out['layout']  = self::choice( $input, 'layout', self::LAYOUTS, $defaults['layout'] );
		$out['orderby'] = self::choice( $input, 'orderby', self::ORDERS, $defaults['orderby'] );
		$out['paper']   = isset( $input['paper'] ) && preg_match( '/^[A-Za-z0-9 #\/\.-]{1,40}$/', (string) $input['paper'] ) ? (string) $input['paper'] : $defaults['paper'];

		$out['orientation'] = self::choice( $input, 'orientation', array( 'portrait', 'landscape' ), $defaults['orientation'] );
		$out['columns']     = isset( $input['columns'] ) ? min( 4, max( 2, (int) $input['columns'] ) ) : $defaults['columns'];
		$out['categories']  = self::ids( isset( $input['categories'] ) ? $input['categories'] : array() );
		$out['products']    = self::ids( isset( $input['products'] ) ? $input['products'] : array() );
		$out['cover_image'] = isset( $input['cover_image'] ) ? absint( $input['cover_image'] ) : 0;

		foreach ( array( 'cover_title', 'cover_subtitle' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : $defaults[ $key ];
		}
		$filename        = isset( $input['filename'] ) ? sanitize_file_name( (string) $input['filename'] ) : '';
		$filename        = preg_replace( '/\.pdf$/i', '', $filename );
		$out['filename'] = '' !== $filename ? $filename : $defaults['filename'];

		foreach ( array( 'include_out_of_stock', 'cover', 'toc', 'show_image', 'show_price', 'show_stock', 'show_sku', 'show_description', 'public_link' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = (bool) $input[ $key ] && 'no' !== $input[ $key ];
			} else {
				$out[ $key ] = $from_form ? false : $defaults[ $key ];
			}
		}
		return $out;
	}

	/**
	 * One of a list of values.
	 *
	 * @param array  $input   Input.
	 * @param string $key     Key.
	 * @param array  $allowed Allowed values.
	 * @param string $default Default.
	 * @return string
	 */
	private static function choice( array $input, $key, array $allowed, $default ) {
		return isset( $input[ $key ] ) && in_array( (string) $input[ $key ], $allowed, true ) ? (string) $input[ $key ] : $default;
	}

	/**
	 * List of positive IDs from an array or a comma-separated string.
	 *
	 * @param mixed $value Value.
	 * @return int[]
	 */
	private static function ids( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
	}
}
