<?php
/**
 * Shared behaviour for render engines.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/engine
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Engine_Base.
 */
abstract class PGFW_Engine_Base implements PGFW_Engine_Interface {

	/**
	 * Features this engine supports.
	 *
	 * @var string[]
	 */
	protected $features = array();

	/**
	 * Constructor options.
	 *
	 * @var array
	 */
	protected $options = array();

	/**
	 * Constructor.
	 *
	 * @param array $options See PGFW_Engine_Interface.
	 */
	public function __construct( array $options = array() ) {
		$this->options = wp_parse_args(
			$options,
			array(
				'remote'       => true,
				'html5'        => false,
				'http_headers' => true,
			)
		);
	}

	/**
	 * Whether a feature is supported.
	 *
	 * @param string $feature Feature slug.
	 * @return bool
	 */
	public function supports( $feature ) {
		return in_array( $feature, $this->features, true );
	}

	/**
	 * Stream output with standard headers. Engines with a native stream may override.
	 *
	 * @param string $file_name File name.
	 * @param array  $args      Attachment, compress.
	 * @return void
	 */
	public function stream( $file_name, array $args = array() ) {
		$pdf         = $this->output();
		$disposition = ( isset( $args['Attachment'] ) && ! $args['Attachment'] ) ? 'inline' : 'attachment';
		if ( ! headers_sent() ) {
			header( 'Content-Type: application/pdf' );
			header( 'Content-Length: ' . strlen( $pdf ) );
			header( sprintf( 'Content-Disposition: %s; filename="%s"', $disposition, rawurlencode( basename( $file_name ) ) ) );
		}
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF.
	}

	/**
	 * Stream context used when fetching remote assets.
	 *
	 * @return resource
	 */
	protected function http_context() {
		$context = array(
			'ssl' => array(
				'verify_peer'       => false,
				'verify_peer_name'  => false,
				'allow_self_signed' => true,
			),
		);
		if ( ! empty( $this->options['http_headers'] ) ) {
			$context['http'] = array(
				'header'     => "Content-type: application/x-www-form-urlencoded\r\n",
				'method'     => 'GET',
				'user_agent' => 'Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.1)',
			);
		}
		return stream_context_create( $context );
	}

	/**
	 * Normalise a permission list (accepts list or associative true/false map).
	 *
	 * @param array $permissions Permissions.
	 * @return string[]
	 */
	protected function normalise_permissions( array $permissions ) {
		$list = array();
		foreach ( $permissions as $key => $value ) {
			if ( is_string( $key ) ) {
				if ( $value ) {
					$list[] = $key;
				}
			} else {
				$list[] = (string) $value;
			}
		}
		return $list;
	}
}
