<?php
/**
 * Signed, expiring links to PDFs.
 *
 * A link carries a token: base64url( JSON payload ) . "." . HMAC-SHA256 signature. The payload names
 * the target (a generated file or a post's PDF), the mode (download, inline, viewer or raw viewer
 * data), the expiry time and, optionally, the user and IP address it is bound to. Nothing is stored
 * on the server; changing the WordPress salts revokes every link.
 *
 * Usage:
 *   pgfw_signed_url( 'post', 123 );                                   // Download link, default expiry.
 *   pgfw_signed_url( 'file', 45, array( 'mode' => 'viewer', 'ttl' => 600 ) );
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed links.
 */
class PGFW_Signed_Links {

	/**
	 * Query var.
	 */
	const QUERY_VAR = 'pgfw_secure';

	/**
	 * Target types: short code => name.
	 */
	const TYPES = array(
		'f' => 'file',
		'p' => 'post',
	);

	/**
	 * Modes: short code => name.
	 */
	const MODES = array(
		'd' => 'download',
		'i' => 'inline',
		'v' => 'viewer',
		'r' => 'raw',
	);

	/**
	 * Fixed "now" for tests.
	 *
	 * @var int|null
	 */
	public static $now = null;

	/**
	 * Current time.
	 *
	 * @return int
	 */
	public static function now() {
		return null === self::$now ? time() : (int) self::$now;
	}

	/**
	 * Create a token.
	 *
	 * @param string $type Target type: file or post.
	 * @param int    $id   Target ID (generated-file row ID or post ID).
	 * @param array  $args mode (download|inline|viewer|raw), ttl (seconds; default from settings),
	 *                     user (user ID to bind to; default: current user when "Bind links to the user" is on; 0 for anyone),
	 *                     ip (bool, bind to the current IP; default from settings).
	 * @return string
	 */
	public static function create_token( $type, $id, array $args = array() ) {
		$settings = PGFW_Secure_Settings::get();
		$args     = wp_parse_args(
			$args,
			array(
				'mode' => 'download',
				'ttl'  => $settings['link_ttl'] * MINUTE_IN_SECONDS,
				'user' => $settings['bind_user'] ? get_current_user_id() : 0,
				'ip'   => $settings['bind_ip'],
			)
		);
		$payload  = array(
			't' => (string) array_search( $type, self::TYPES, true ),
			'i' => absint( $id ),
			'm' => (string) array_search( $args['mode'], self::MODES, true ),
			'e' => self::now() + max( 1, (int) $args['ttl'] ),
			'u' => absint( $args['user'] ),
		);
		if ( '' === $payload['t'] ) {
			$payload['t'] = 'f';
		}
		if ( '' === $payload['m'] ) {
			$payload['m'] = 'd';
		}
		if ( $args['ip'] ) {
			$payload['a'] = self::ip_hash( PGFW_Watermark::client_ip() );
		}
		$body = self::b64( (string) wp_json_encode( $payload ) );
		return $body . '.' . self::sign( $body );
	}

	/**
	 * Signed URL.
	 *
	 * @param string $type Target type: file or post.
	 * @param int    $id   Target ID.
	 * @param array  $args See create_token().
	 * @return string
	 */
	public static function url( $type, $id, array $args = array() ) {
		return add_query_arg( self::QUERY_VAR, self::create_token( $type, $id, $args ), home_url( '/' ) );
	}

	/**
	 * Check a token.
	 *
	 * @param string $token Token.
	 * @return array|WP_Error type, id, mode, expires, user.
	 */
	public static function verify( $token ) {
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) || '' === $parts[0] || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return new WP_Error( 'pgfw_link_invalid', __( 'This link is not valid.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		$payload = json_decode( (string) self::unb64( $parts[0] ), true );
		if ( ! is_array( $payload ) || ! isset( $payload['t'], $payload['i'], $payload['m'], $payload['e'], self::TYPES[ $payload['t'] ], self::MODES[ $payload['m'] ] ) ) {
			return new WP_Error( 'pgfw_link_invalid', __( 'This link is not valid.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		if ( (int) $payload['e'] < self::now() ) {
			return new WP_Error( 'pgfw_link_expired', __( 'This link has expired.', 'pdf-generator-for-wp' ), array( 'status' => 410 ) );
		}
		if ( ! empty( $payload['u'] ) && get_current_user_id() !== (int) $payload['u'] ) {
			return new WP_Error( 'pgfw_link_user', __( 'This link was created for another account. Please log in with that account.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		if ( ! empty( $payload['a'] ) && ! hash_equals( (string) $payload['a'], self::ip_hash( PGFW_Watermark::client_ip() ) ) ) {
			return new WP_Error( 'pgfw_link_ip', __( 'This link cannot be used from this network.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		return array(
			'type'    => self::TYPES[ $payload['t'] ],
			'id'      => absint( $payload['i'] ),
			'mode'    => self::MODES[ $payload['m'] ],
			'expires' => (int) $payload['e'],
			'user'    => isset( $payload['u'] ) ? absint( $payload['u'] ) : 0,
			'ip'      => ! empty( $payload['a'] ),
		);
	}

	/**
	 * Signature.
	 *
	 * @param string $body Encoded payload.
	 * @return string
	 */
	private static function sign( $body ) {
		return self::b64( hash_hmac( 'sha256', $body, wp_salt( 'auth' ) . '|pgfw-signed-links', true ) );
	}

	/**
	 * Short hash of an IP address.
	 *
	 * @param string $ip IP.
	 * @return string
	 */
	private static function ip_hash( $ip ) {
		return substr( self::b64( hash_hmac( 'sha256', (string) $ip, wp_salt( 'nonce' ), true ) ), 0, 16 );
	}

	/**
	 * Base64url encode.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Base64url decode.
	 *
	 * @param string $data Data.
	 * @return string|false
	 */
	private static function unb64( $data ) {
		return base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * File path of a generated-file row, when it is safe to serve.
	 *
	 * @param int $file_id Row ID.
	 * @return string '' when missing.
	 */
	public static function file_path( $file_id ) {
		if ( ! class_exists( 'PGFW_Generated_Files' ) ) {
			return '';
		}
		$row = PGFW_Generated_Files::get( $file_id );
		if ( ! $row || empty( $row['path'] ) || PGFW_Generated_Files::is_expired( $row ) ) {
			return '';
		}
		$path    = wp_normalize_path( (string) $row['path'] );
		$uploads = wp_normalize_path( trailingslashit( wp_upload_dir()['basedir'] ) );
		$real    = realpath( $path );
		if ( ! $real || 0 !== strpos( wp_normalize_path( $real ), wp_normalize_path( (string) realpath( $uploads ) ) ) || ! is_readable( $real ) ) {
			return '';
		}
		return $real;
	}

	/**
	 * Whether a token's post may be rendered: published and viewable, or readable by the current user.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function post_available( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		$ok = ( 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) || current_user_can( 'read_post', $post->ID );

		/**
		 * Filter whether a post's PDF may be delivered through a signed link.
		 *
		 * @since 1.7.0
		 * @param bool    $ok   Allowed.
		 * @param WP_Post $post Post.
		 */
		return (bool) apply_filters( 'pgfw_signed_link_post_available', $ok, $post );
	}
}
