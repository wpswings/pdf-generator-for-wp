<?php
/**
 * Encrypted storage for the AI provider API key (BYOK).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keys are encrypted with sodium secretbox; the encryption key is derived from AUTH_KEY,
 * so a database dump alone does not reveal them. A PGFW_AI_API_KEY constant in wp-config.php wins.
 */
class PGFW_AI_Key_Store {

	/**
	 * Option holding provider => ciphertext.
	 */
	const OPTION = 'pgfw_ai_keys';

	/**
	 * Ciphertext prefix (format version).
	 */
	const PREFIX = 'pgfw1:';

	/**
	 * Save (or clear, with '') a provider key.
	 *
	 * @param string $provider Provider id.
	 * @param string $key      Plain API key.
	 * @return bool
	 */
	public static function set( $provider, $key ) {
		$provider = sanitize_key( $provider );
		$keys     = self::raw();
		$key      = trim( (string) $key );
		if ( '' === $key ) {
			unset( $keys[ $provider ] );
		} else {
			$cipher = self::encrypt( $key );
			if ( '' === $cipher ) {
				return false;
			}
			$keys[ $provider ] = $cipher;
		}
		return update_option( self::OPTION, $keys, false ) || self::raw() === $keys;
	}

	/**
	 * Plain key for a provider ('' when none or unreadable).
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function get( $provider ) {
		if ( defined( 'PGFW_AI_API_KEY' ) && '' !== (string) PGFW_AI_API_KEY ) {
			return (string) PGFW_AI_API_KEY;
		}
		$keys = self::raw();
		return isset( $keys[ $provider ] ) ? self::decrypt( $keys[ $provider ] ) : '';
	}

	/**
	 * Key state for the settings screen.
	 *
	 * @param string $provider Provider id.
	 * @return array{state:string,hint:string} state: constant|saved|unreadable|none.
	 */
	public static function status( $provider ) {
		if ( defined( 'PGFW_AI_API_KEY' ) && '' !== (string) PGFW_AI_API_KEY ) {
			return array(
				'state' => 'constant',
				'hint'  => self::mask( (string) PGFW_AI_API_KEY ),
			);
		}
		$keys = self::raw();
		if ( empty( $keys[ $provider ] ) ) {
			return array(
				'state' => 'none',
				'hint'  => '',
			);
		}
		$plain = self::decrypt( $keys[ $provider ] );
		return array(
			'state' => '' === $plain ? 'unreadable' : 'saved',
			'hint'  => self::mask( $plain ),
		);
	}

	/**
	 * Last four characters only.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function mask( $key ) {
		return '' === $key ? '' : '••••' . substr( $key, -4 );
	}

	/**
	 * Encrypt.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::secret() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext.
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Decrypt ('' when tampered or AUTH_KEY changed).
	 *
	 * @param string $cipher Stored value.
	 * @return string
	 */
	public static function decrypt( $cipher ) {
		if ( 0 !== strpos( (string) $cipher, self::PREFIX ) ) {
			return '';
		}
		$raw = base64_decode( substr( $cipher, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		try {
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::secret() );
		} catch ( Exception $e ) {
			return '';
		}
		return false === $plain ? '' : $plain;
	}

	/**
	 * 32-byte key derived from AUTH_KEY (falls back to the auth salt).
	 *
	 * @return string
	 */
	private static function secret() {
		$material = defined( 'AUTH_KEY' ) && '' !== AUTH_KEY ? AUTH_KEY : wp_salt( 'auth' );
		return sodium_crypto_generichash( 'pgfw-ai-key|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Stored map.
	 *
	 * @return array
	 */
	private static function raw() {
		$keys = get_option( self::OPTION, array() );
		return is_array( $keys ) ? $keys : array();
	}
}
