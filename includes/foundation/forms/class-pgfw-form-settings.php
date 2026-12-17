<?php
/**
 * Per-form PDF settings, stored in one option keyed "source:form_id".
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form PDF settings.
 */
class PGFW_Form_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'pgfw_form_pdf_settings';

	/**
	 * Default settings of one form.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'        => false,
			'template'       => 'default',
			'custom_html'    => '',
			'filename'       => '{{form.title}}-{{form.entry_id}}',
			'attach'         => true,
			'retention_days' => 30,
		);
	}

	/**
	 * Key of a form.
	 *
	 * @param string     $source  Adapter ID.
	 * @param int|string $form_id Form ID.
	 * @return string
	 */
	public static function key( $source, $form_id ) {
		return sanitize_key( $source ) . ':' . preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $form_id );
	}

	/**
	 * All stored settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Settings of one form, defaults filled in.
	 *
	 * @param string     $source  Adapter ID.
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public static function get( $source, $form_id ) {
		$all      = self::get_all();
		$key      = self::key( $source, $form_id );
		$settings = wp_parse_args( isset( $all[ $key ] ) ? (array) $all[ $key ] : array(), self::defaults() );

		/**
		 * Filter the PDF settings of a form.
		 *
		 * @param array      $settings Settings.
		 * @param string     $source   Adapter ID.
		 * @param int|string $form_id  Form ID.
		 */
		return (array) apply_filters( 'pgfw_form_pdf_settings', $settings, $source, $form_id );
	}

	/**
	 * Save the settings of one form.
	 *
	 * @param string     $source   Adapter ID.
	 * @param int|string $form_id  Form ID.
	 * @param array      $settings Raw settings.
	 * @return array Saved settings.
	 */
	public static function set( $source, $form_id, array $settings ) {
		$all         = self::get_all();
		$key         = self::key( $source, $form_id );
		$all[ $key ] = self::sanitize( $settings );
		update_option( self::OPTION, $all, false );
		return $all[ $key ];
	}

	/**
	 * Sanitize one form's settings.
	 *
	 * @param array $raw Raw values.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$defaults = self::defaults();
		$template = isset( $raw['template'] ) ? sanitize_key( $raw['template'] ) : $defaults['template'];
		if ( ! in_array( $template, array( 'default', 'custom' ), true ) && ! ctype_digit( $template ) ) {
			$template = 'default';
		}
		$filename = isset( $raw['filename'] ) ? trim( sanitize_text_field( $raw['filename'] ) ) : '';

		return array(
			'enabled'        => ! empty( $raw['enabled'] ),
			'template'       => $template,
			'custom_html'    => isset( $raw['custom_html'] ) ? wp_kses_post( $raw['custom_html'] ) : '',
			'filename'       => '' !== $filename ? $filename : $defaults['filename'],
			'attach'         => ! empty( $raw['attach'] ),
			'retention_days' => isset( $raw['retention_days'] ) ? min( 3650, absint( $raw['retention_days'] ) ) : $defaults['retention_days'],
		);
	}
}
