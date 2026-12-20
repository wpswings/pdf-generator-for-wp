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
			'field_map'      => array(),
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
			'field_map'      => isset( $raw['field_map'] ) && is_array( $raw['field_map'] ) ? self::sanitize_map( $raw['field_map'] ) : array(),
		);
	}

	/**
	 * Sanitize a field map: template field key => form field key (empty values dropped).
	 *
	 * @param array $map Raw map.
	 * @return array
	 */
	public static function sanitize_map( array $map ) {
		$clean = array();
		foreach ( $map as $from => $to ) {
			$from = self::sanitize_field_key( $from );
			$to   = is_scalar( $to ) ? self::sanitize_field_key( $to ) : '';
			if ( '' !== $from && '' !== $to && $from !== $to ) {
				$clean[ $from ] = $to;
			}
		}
		return $clean;
	}

	/**
	 * Field key as used in smart tags.
	 *
	 * @param mixed $key Key.
	 * @return string
	 */
	public static function sanitize_field_key( $key ) {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_\-\.]/', '', (string) $key ), 0, 100 );
	}

	/**
	 * Field keys a template uses ({{form.field.KEY}}, {{form.label.KEY}}, {{form.image.KEY}}), with nearby text.
	 *
	 * @param string $html Template HTML.
	 * @return array key => context text.
	 */
	public static function template_keys( $html ) {
		$keys = array();
		if ( preg_match_all( '/\{\{\s*form\.(?:field|label|image)\.([a-z0-9_\-\.]+)/i', (string) $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches as $match ) {
				$key = $match[1][0];
				if ( isset( $keys[ $key ] ) ) {
					continue;
				}
				$start        = max( 0, $match[0][1] - 300 );
				$before       = (string) preg_replace( '/\{\{[^}]*\}\}/', ' ', substr( (string) $html, $start, $match[0][1] - $start ) );
				$lines        = array_filter( array_map( 'trim', explode( "\n", (string) preg_replace( '/<[^>]*>|^[^<]*>/', "\n", $before ) ) ), 'strlen' );
				$text         = $lines ? (string) end( $lines ) : '';
				$keys[ $key ] = mb_substr( html_entity_decode( (string) preg_replace( '/\s+/u', ' ', $text ), ENT_QUOTES, 'UTF-8' ), -60 );
			}
		}
		return $keys;
	}

	/**
	 * Entry with mapped fields added under the template's keys.
	 *
	 * @param array $entry Normalised entry.
	 * @param array $map   Field map.
	 * @return array
	 */
	public static function apply_map( array $entry, array $map ) {
		if ( empty( $entry['fields'] ) || ! is_array( $entry['fields'] ) ) {
			return $entry;
		}
		foreach ( $map as $from => $to ) {
			if ( ! isset( $entry['fields'][ $from ] ) && isset( $entry['fields'][ $to ] ) ) {
				$entry['fields'][ $from ]          = $entry['fields'][ $to ];
				$entry['fields'][ $from ]['alias'] = $to;
			}
		}
		return $entry;
	}
}
