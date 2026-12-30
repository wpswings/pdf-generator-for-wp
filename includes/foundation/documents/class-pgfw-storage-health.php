<?php
/**
 * Site Health check: are the folders with generated PDFs closed to visitors?
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/documents
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The folders have an .htaccess with a deny rule. Servers such as nginx ignore it: the file addresses are
 * secret there, and this check shows the rule to add to close the folders completely.
 */
class PGFW_Storage_Health {

	/**
	 * Folders in uploads that never need a public address.
	 */
	const FOLDERS = array( 'pgfw-api', 'pgfw-forms' );

	/**
	 * Add the test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function register( $tests ) {
		$tests['direct']['pgfw_storage'] = array(
			'label' => __( 'PDF folders', 'pdf-generator-for-wp' ),
			'test'  => array( __CLASS__, 'test' ),
		);
		return $tests;
	}

	/**
	 * Folders that a visitor can read (checked with a small test file).
	 *
	 * @return string[]
	 */
	public static function open_folders() {
		$upload = wp_upload_dir();
		$open   = array();
		foreach ( self::FOLDERS as $folder ) {
			$dir = trailingslashit( $upload['basedir'] ) . $folder;
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$name = 'pgfw-check-' . strtolower( wp_generate_password( 12, false ) ) . '.txt';
			if ( false === file_put_contents( $dir . '/' . $name, 'pgfw' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				continue;
			}
			$response = wp_remote_get( trailingslashit( $upload['baseurl'] ) . $folder . '/' . $name, array( 'timeout' => 5 ) );
			wp_delete_file( $dir . '/' . $name );
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) && 'pgfw' === trim( wp_remote_retrieve_body( $response ) ) ) {
				$open[] = $folder;
			}
		}
		return $open;
	}

	/**
	 * Site Health result.
	 *
	 * @return array
	 */
	public static function test() {
		$open   = self::open_folders();
		$result = array(
			'label'       => __( 'Generated PDFs are closed to visitors', 'pdf-generator-for-wp' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'pdf-generator-for-wp' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'PDFs made from forms and through the API cannot be opened by their file address.', 'pdf-generator-for-wp' ) . '</p>',
			'actions'     => '',
			'test'        => 'pgfw_storage',
		);
		if ( $open ) {
			$path                  = (string) wp_parse_url( wp_upload_dir()['baseurl'], PHP_URL_PATH );
			$result['label']       = __( 'Your web server does not block the PDF folders', 'pdf-generator-for-wp' );
			$result['status']      = 'recommended';
			$result['description'] = '<p>' . esc_html__( 'The files have secret addresses, but anyone who has the address can open them. The .htaccess rule of the plugin does not work on this server. On nginx, add this rule to the site configuration:', 'pdf-generator-for-wp' ) . '</p>'
				. '<pre><code>' . esc_html( 'location ~ ^' . trailingslashit( $path ) . '(' . implode( '|', self::FOLDERS ) . ')/ { deny all; }' ) . '</code></pre>';
		}
		return $result;
	}
}
