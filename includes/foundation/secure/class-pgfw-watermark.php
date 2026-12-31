<?php
/**
 * Dynamic watermark: the viewer's email, IP address and the date, drawn on every page while the PDF
 * is rendered.
 *
 * It is added only inside a watermark context: the front-end "Download PDF" button (when enabled)
 * and PDFs of posts delivered through signed links / the secure viewer. Shared files (invoices,
 * catalogs, form PDFs) are never watermarked with one visitor's details; the secure viewer
 * shows the watermark over them instead.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic watermark.
 */
class PGFW_Watermark {

	/**
	 * Active contexts (nesting depth).
	 *
	 * @var string[]
	 */
	private static $contexts = array();

	/**
	 * Hook the engine filter and the "Download PDF" button context.
	 *
	 * @return void
	 */
	public static function init() {
		// After the table of contents (20): the watermark must be the first thing in the body to be on every page.
		add_filter( 'pgfw_engine_html', array( __CLASS__, 'filter_html' ), 30, 2 );
		add_action( 'init', array( __CLASS__, 'maybe_begin_for_download_button' ), 5 );
	}

	/**
	 * The plugin's "Download PDF" button runs on init (action=genpdf); watermark those PDFs.
	 *
	 * @return void
	 */
	public static function maybe_begin_for_download_button() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the public PDF endpoint.
		if ( isset( $_GET['action'] ) && 'genpdf' === $_GET['action'] ) {
			$settings = PGFW_Secure_Settings::get();
			if ( $settings['watermark_enabled'] && $settings['watermark_download_button'] ) {
				self::begin( 'download_button' );
			}
		}
	}

	/**
	 * Start a watermark context.
	 *
	 * @param string $context Context name.
	 * @return void
	 */
	public static function begin( $context ) {
		self::$contexts[] = (string) $context;
	}

	/**
	 * End the latest watermark context.
	 *
	 * @return void
	 */
	public static function end() {
		array_pop( self::$contexts );
	}

	/**
	 * Current context ('' when none).
	 *
	 * @return string
	 */
	public static function context() {
		return self::$contexts ? (string) end( self::$contexts ) : '';
	}

	/**
	 * Clear all contexts (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$contexts = array();
	}

	/**
	 * Engine filter: add the watermark inside a context. Engines that draw watermarks natively
	 * (a set_watermark_text( $text, $settings ) method, e.g. the Pro mPDF engine) get the text;
	 * others get a fixed-position block in the HTML.
	 *
	 * @param string      $html   HTML.
	 * @param object|null $engine Engine.
	 * @return string
	 */
	public static function filter_html( $html, $engine = null ) {
		$context  = self::context();
		$settings = PGFW_Secure_Settings::get();
		$apply    = '' !== $context && $settings['watermark_enabled'];

		/**
		 * Filter whether the dynamic watermark is added to the PDF being rendered.
		 *
		 * @since 1.7.0
		 * @param bool   $apply   Apply.
		 * @param string $context Context ('' outside a watermark context).
		 * @param string $html    HTML.
		 */
		if ( ! apply_filters( 'pgfw_watermark_apply', $apply, $context, $html ) ) {
			return $html;
		}
		if ( is_object( $engine ) && method_exists( $engine, 'set_watermark_text' ) ) {
			$engine->set_watermark_text( self::text(), $settings );
			return $html;
		}
		return self::add_to_html( (string) $html, self::text(), $settings );
	}

	/**
	 * Client IP address (REMOTE_ADDR; proxies can be handled with the pgfw_watermark_ip filter).
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';

		/**
		 * Filter the visitor IP address used by the watermark and IP-bound links.
		 *
		 * @since 1.7.0
		 * @param string $ip IP address.
		 */
		return (string) apply_filters( 'pgfw_watermark_ip', $ip );
	}

	/**
	 * Watermark text for the current visitor.
	 *
	 * Placeholders: {user_email}, {user_name}, {user_login}, {user_id}, {ip}, {date}, {time}, {site}.
	 *
	 * @param string|null $template Template (default: from settings).
	 * @param array       $extra    Extra placeholder => value pairs.
	 * @return string
	 */
	public static function text( $template = null, array $extra = array() ) {
		$settings = PGFW_Secure_Settings::get();
		$template = null === $template ? $settings['watermark_text'] : (string) $template;
		$user     = wp_get_current_user();
		$guest    = __( 'Guest', 'pdf-generator-for-wp' );
		$values   = array_merge(
			array(
				'{user_email}' => $user->exists() ? $user->user_email : $guest,
				'{user_name}'  => $user->exists() ? $user->display_name : $guest,
				'{user_login}' => $user->exists() ? $user->user_login : $guest,
				'{user_id}'    => $user->exists() ? (string) $user->ID : '0',
				'{ip}'         => self::client_ip(),
				'{date}'       => wp_date( get_option( 'date_format' ) ),
				'{time}'       => wp_date( get_option( 'time_format' ) ),
				'{site}'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			$extra
		);

		/**
		 * Filter the watermark placeholders.
		 *
		 * @since 1.7.0
		 * @param array   $values Placeholder => value.
		 * @param WP_User $user   Current user.
		 */
		$values = (array) apply_filters( 'pgfw_watermark_placeholders', $values, $user );
		$text   = strtr( $template, array_map( 'strval', $values ) );
		$text   = trim( preg_replace( '/\s+/', ' ', $text ) );

		/**
		 * Filter the final watermark text.
		 *
		 * @since 1.7.0
		 * @param string $text     Text.
		 * @param string $template Template.
		 */
		return (string) apply_filters( 'pgfw_watermark_text', $text, $template );
	}

	/**
	 * Add the watermark block to a PDF HTML document (fixed-position elements repeat on every page).
	 *
	 * @param string $html     HTML.
	 * @param string $text     Watermark text.
	 * @param array  $settings Settings.
	 * @return string
	 */
	public static function add_to_html( $html, $text, array $settings ) {
		if ( '' === $text || false !== strpos( $html, 'class="pgfw-watermark' ) ) {
			return $html;
		}
		$style = sprintf(
			'position:fixed;left:-25%%;width:150%%;text-align:center;white-space:nowrap;font-family:\'DejaVu Sans\',sans-serif;font-size:%1$dpx;color:%2$s;opacity:%3$s;transform:rotate(%4$ddeg);rotate:%4$d;z-index:1000;',
			(int) $settings['watermark_size'],
			esc_attr( $settings['watermark_color'] ),
			esc_attr( (string) $settings['watermark_opacity'] ),
			(int) $settings['watermark_angle']
		);
		// Numeric entities keep non-ASCII characters intact whatever the document encoding.
		$safe  = esc_html( $text );
		$safe  = function_exists( 'mb_encode_numericentity' ) ? mb_encode_numericentity( $safe, array( 0x80, 0x10FFFF, 0, 0x1FFFFF ), 'UTF-8' ) : $safe;
		$block = '';
		foreach ( array( 18, 48, 78 ) as $top ) {
			$block .= '<div class="pgfw-watermark" style="' . $style . 'top:' . $top . '%;">' . $safe . '</div>';
		}

		/**
		 * Filter the watermark markup added to the PDF.
		 *
		 * @since 1.7.0
		 * @param string $block    Markup.
		 * @param string $text     Text.
		 * @param array  $settings Settings.
		 */
		$block = (string) apply_filters( 'pgfw_watermark_html', $block, $text, $settings );

		if ( preg_match( '/<body[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE ) ) {
			$at = $match[0][1] + strlen( $match[0][0] );
			return substr( $html, 0, $at ) . $block . substr( $html, $at );
		}
		return $block . $html;
	}
}
