<?php
/**
 * PII redaction and privacy policy text for AI features.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy helpers.
 */
class PGFW_AI_Privacy {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
	}

	/**
	 * Redaction patterns, applied in order: placeholder => regex, or [ pattern, min_digits, max_digits, skip ]
	 * where a match is only replaced when its digit count fits and it does not match "skip".
	 *
	 * @return array
	 */
	public static function patterns() {
		/**
		 * Filter the personal-data patterns removed before text is sent to the AI provider.
		 *
		 * @since 1.7.0
		 * @param array $patterns placeholder => PCRE pattern or [ pattern, min_digits, max_digits, skip ].
		 */
		return (array) apply_filters(
			'pgfw_ai_redact_patterns',
			array(
				'[EMAIL]' => '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
				'[IBAN]'  => '/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{4}){2,7}(?:[ ]?[A-Z0-9]{1,3})?\b/',
				'[CARD]'  => array( '/\b\d(?:[ \-]?\d){12,18}\b/', 13, 19, '' ),
				'[IP]'    => '/\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b/',
				'[PHONE]' => array( '/(?<![\w+])\+?\(?\d[\d\s().\-]{5,}\d(?![\w])/', 8, 15, '/^\d{4}[\-.\/]\d{1,2}[\-.\/]\d{1,2}$|^\d{1,2}[\-.\/]\d{1,2}[\-.\/]\d{2,4}$/' ),
			)
		);
	}

	/**
	 * Replace personal data with placeholders.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function redact( $text ) {
		foreach ( self::patterns() as $placeholder => $rule ) {
			$rule     = is_array( $rule ) ? array_pad( array_values( $rule ), 4, '' ) : array( $rule, 0, 0, '' );
			$replaced = @preg_replace_callback( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- filtered patterns may be invalid.
				(string) $rule[0],
				function ( $m ) use ( $placeholder, $rule ) {
					$digits = strlen( (string) preg_replace( '/\D/', '', $m[0] ) );
					if ( ( $rule[1] && $digits < $rule[1] ) || ( $rule[2] && $digits > $rule[2] ) || ( '' !== $rule[3] && preg_match( $rule[3], trim( $m[0] ) ) ) ) {
						return $m[0];
					}
					return $placeholder;
				},
				$text
			);
			if ( null !== $replaced ) {
				$text = $replaced;
			}
		}
		return $text;
	}

	/**
	 * Suggested privacy notice text.
	 *
	 * @return string
	 */
	public static function notice_text() {
		$settings  = PGFW_AI_Client::settings();
		$providers = PGFW_AI_Client::providers();
		$provider  = isset( $providers[ $settings['provider'] ] ) ? $providers[ $settings['provider'] ] : $settings['provider'];
		/* translators: %s: AI provider name */
		$text = sprintf( __( 'Some PDF features on this site (such as summaries, translations and generated text) use an AI service, %s. When you use them, the text of the page or document involved is sent to that service to produce the result. ', 'pdf-generator-for-wp' ), $provider );
		$text .= $settings['redact_pii']
			? __( 'Email addresses, phone numbers, card and bank numbers and IP addresses are removed before the text is sent. ', 'pdf-generator-for-wp' )
			: '';
		$text .= __( 'Results may be stored on this site for a limited time so the same request is not sent again.', 'pdf-generator-for-wp' );
		return $text;
	}

	/**
	 * Add the text to the WordPress privacy policy guide.
	 *
	 * @return void
	 */
	public static function policy_content() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) && PGFW_AI_Client::settings()['enabled'] ) {
			wp_add_privacy_policy_content( 'PDF Generator for WP – AI', wpautop( esc_html( self::notice_text() ) ) );
		}
	}
}
