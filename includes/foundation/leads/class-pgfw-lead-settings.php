<?php
/**
 * Lead gate and CRM settings.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lead gate settings.
 */
class PGFW_Lead_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'pgfw_lead_settings';

	/**
	 * Boolean keys.
	 */
	const FLAGS = array( 'enabled', 'gate_download_button', 'gate_catalog', 'gate_flipbook', 'skip_logged_in', 'ask_name', 'require_name', 'consent_required' );

	/**
	 * Provider fields: provider => field => type (flag, secret, text, url, int).
	 */
	const PROVIDERS = array(
		'hubspot'   => array(
			'enabled' => 'flag',
			'token'   => 'secret',
		),
		'mailchimp' => array(
			'enabled'      => 'flag',
			'api_key'      => 'secret',
			'list_id'      => 'text',
			'double_optin' => 'flag',
			'tags'         => 'text',
		),
		'brevo'     => array(
			'enabled' => 'flag',
			'api_key' => 'secret',
			'list_id' => 'int',
		),
		'webhook'   => array(
			'enabled' => 'flag',
			'url'     => 'url',
			'secret'  => 'secret',
		),
	);

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		$providers = array();
		foreach ( self::PROVIDERS as $provider => $fields ) {
			foreach ( $fields as $field => $type ) {
				$providers[ $provider ][ $field ] = 'flag' === $type ? false : ( 'int' === $type ? 0 : '' );
			}
		}
		return array(
			'enabled'              => false,
			'gate_download_button' => true,
			'gate_catalog'         => true,
			'gate_flipbook'        => false,
			'skip_logged_in'       => true,
			'ask_name'             => true,
			'require_name'         => false,
			'consent_required'     => true,
			'consent_text'         => __( 'I agree to receive emails from this site and accept the {privacy_policy}.', 'pdf-generator-for-wp' ),
			'title'                => __( 'Get your PDF', 'pdf-generator-for-wp' ),
			'description'          => __( 'Enter your email address to download this document.', 'pdf-generator-for-wp' ),
			'button'               => __( 'Download PDF', 'pdf-generator-for-wp' ),
			'remember_days'        => 30,
			'providers'            => $providers,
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
		 * Filter the lead gate settings.
		 *
		 * @since 1.7.0
		 * @param array $settings Settings.
		 */
		return (array) apply_filters( 'pgfw_lead_settings', self::sanitize( is_array( $saved ) ? $saved : array() ) );
	}

	/**
	 * Save settings. A secret posted empty keeps the saved value (the form never shows secrets).
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function set( array $input ) {
		$current = get_option( self::OPTION, array() );
		foreach ( self::PROVIDERS as $provider => $fields ) {
			foreach ( $fields as $field => $type ) {
				if ( 'secret' === $type && ( ! isset( $input['providers'][ $provider ][ $field ] ) || '' === trim( (string) $input['providers'][ $provider ][ $field ] ) ) && ! empty( $current['providers'][ $provider ][ $field ] ) && empty( $input['providers'][ $provider ][ 'clear_' . $field ] ) ) {
					$input['providers'][ $provider ][ $field ] = $current['providers'][ $provider ][ $field ];
				}
			}
		}
		$settings = self::sanitize( $input );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Sanitize. With $input['_form'] set, a missing checkbox means off.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults  = self::defaults();
		$from_form = ! empty( $input['_form'] );
		$out       = array();

		foreach ( self::FLAGS as $key ) {
			$out[ $key ] = array_key_exists( $key, $input ) ? ( (bool) $input[ $key ] && 'no' !== $input[ $key ] ) : ( $from_form ? false : $defaults[ $key ] );
		}
		foreach ( array( 'title', 'description', 'button' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
			$out[ $key ] = '' !== $value ? $value : $defaults[ $key ];
		}
		$consent             = isset( $input['consent_text'] ) ? sanitize_text_field( (string) $input['consent_text'] ) : '';
		$out['consent_text'] = '' !== $consent ? $consent : $defaults['consent_text'];
		$out['remember_days'] = isset( $input['remember_days'] ) ? min( 365, max( 0, (int) $input['remember_days'] ) ) : $defaults['remember_days'];

		$out['providers'] = array();
		foreach ( self::PROVIDERS as $provider => $fields ) {
			$raw = isset( $input['providers'][ $provider ] ) && is_array( $input['providers'][ $provider ] ) ? $input['providers'][ $provider ] : array();
			foreach ( $fields as $field => $type ) {
				$value = isset( $raw[ $field ] ) ? $raw[ $field ] : null;
				switch ( $type ) {
					case 'flag':
						$value = null === $value ? ( $from_form ? false : $defaults['providers'][ $provider ][ $field ] ) : ( (bool) $value && 'no' !== $value );
						break;
					case 'int':
						$value = absint( $value );
						break;
					case 'url':
						$value = esc_url_raw( trim( (string) $value ), array( 'https', 'http' ) );
						break;
					default:
						$value = sanitize_text_field( trim( (string) $value ) );
				}
				$out['providers'][ $provider ][ $field ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Consent text with {privacy_policy} turned into a link (HTML).
	 *
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function consent_html( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get();
		$text     = esc_html( $settings['consent_text'] );
		$url      = get_privacy_policy_url();
		$link     = $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'pdf-generator-for-wp' ) . '</a>' : esc_html__( 'privacy policy', 'pdf-generator-for-wp' );
		return str_replace( '{privacy_policy}', $link, $text );
	}
}
