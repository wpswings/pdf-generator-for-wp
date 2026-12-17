<?php
/**
 * Secure delivery settings: signed links, secure viewer, dynamic watermark.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure delivery settings.
 */
class PGFW_Secure_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'pgfw_secure_settings';

	/**
	 * Boolean keys.
	 */
	const FLAGS = array( 'bind_user', 'bind_ip', 'viewer_no_download', 'viewer_no_print', 'watermark_enabled', 'watermark_download_button', 'watermark_secure' );

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'link_ttl'                  => 60,
			'bind_user'                 => true,
			'bind_ip'                   => false,
			'viewer_no_download'        => true,
			'viewer_no_print'           => true,
			'watermark_enabled'         => false,
			'watermark_text'            => '{user_email} · {ip} · {date}',
			'watermark_opacity'         => 0.15,
			'watermark_size'            => 28,
			'watermark_color'           => '#888888',
			'watermark_angle'           => -35,
			'watermark_download_button' => true,
			'watermark_secure'          => true,
		);
	}

	/**
	 * Saved settings merged with the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );

		/**
		 * Filter the secure delivery settings.
		 *
		 * @since 1.7.0
		 * @param array $settings Settings.
		 */
		return (array) apply_filters( 'pgfw_secure_settings', self::sanitize( is_array( $saved ) ? $saved : array() ) );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function set( array $input ) {
		$settings = self::sanitize( $input );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Sanitize. With $input['_form'] set (settings form), a missing checkbox means off.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults  = self::defaults();
		$from_form = ! empty( $input['_form'] );
		$out       = array();

		$out['link_ttl']          = isset( $input['link_ttl'] ) ? min( 43200, max( 1, (int) $input['link_ttl'] ) ) : $defaults['link_ttl'];
		$out['watermark_text']    = isset( $input['watermark_text'] ) ? sanitize_text_field( (string) $input['watermark_text'] ) : $defaults['watermark_text'];
		$out['watermark_opacity'] = isset( $input['watermark_opacity'] ) ? round( min( 1, max( 0.03, (float) $input['watermark_opacity'] ) ), 2 ) : $defaults['watermark_opacity'];
		$out['watermark_size']    = isset( $input['watermark_size'] ) ? min( 96, max( 6, (int) $input['watermark_size'] ) ) : $defaults['watermark_size'];
		$out['watermark_angle']   = isset( $input['watermark_angle'] ) ? min( 90, max( -90, (int) $input['watermark_angle'] ) ) : $defaults['watermark_angle'];
		$color                    = isset( $input['watermark_color'] ) ? sanitize_hex_color( (string) $input['watermark_color'] ) : '';
		$out['watermark_color']   = $color ? $color : $defaults['watermark_color'];
		if ( '' === trim( $out['watermark_text'] ) ) {
			$out['watermark_text'] = $defaults['watermark_text'];
		}

		foreach ( self::FLAGS as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = (bool) $input[ $key ] && 'no' !== $input[ $key ];
			} else {
				$out[ $key ] = $from_form ? false : $defaults[ $key ];
			}
		}
		return $out;
	}
}
