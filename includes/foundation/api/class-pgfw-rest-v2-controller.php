<?php
/**
 * REST API v2: generate, list, read, download and delete PDFs.
 *
 *   POST   /wp-json/pgfw/v2/generate                 { post_id } or { html, title, paper, orientation }
 *   GET    /wp-json/pgfw/v2/documents                ?page, per_page, post_id, source
 *   GET    /wp-json/pgfw/v2/documents/{id}
 *   GET    /wp-json/pgfw/v2/documents/{id}/download  (the PDF itself)
 *   DELETE /wp-json/pgfw/v2/documents/{id}
 *
 * Authentication: any WordPress REST method, e.g. Application Passwords (Users → Profile) with
 * HTTP Basic auth, or the cookie + X-WP-Nonce from inside WordPress.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/api
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API v2.
 */
class PGFW_REST_V2_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'pgfw/v2';
		$this->rest_base = 'documents';
	}

	/**
	 * Routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/generate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate' ),
					'permission_callback' => array( $this, 'can_use' ),
					'args'                => array(
						'post_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Post, page or product to turn into a PDF (same output as its Download PDF button).', 'pdf-generator-for-wp' ),
						),
						'html'        => array(
							'type'        => 'string',
							'description' => __( 'HTML to turn into a PDF (instead of post_id). Needs the unfiltered_html capability.', 'pdf-generator-for-wp' ),
						),
						'title'       => array( 'type' => 'string' ),
						'filename'    => array( 'type' => 'string' ),
						'paper'       => array(
							'type'    => 'string',
							'default' => 'a4',
						),
						'orientation' => array(
							'type'    => 'string',
							'enum'    => array( 'portrait', 'landscape' ),
							'default' => 'portrait',
						),
						'expires'     => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'default'     => 0,
							'description' => __( 'Delete the file after this many minutes (0 = keep).', 'pdf-generator-for-wp' ),
						),
						'return'      => array(
							'type'    => 'string',
							'enum'    => array( 'url', 'base64' ),
							'default' => 'url',
						),
						'share'       => $this->share_arg(),
						'share_ttl'   => $this->share_ttl_arg(),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'can_use' ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
						'post_id'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'source'   => array(
							'type'        => 'string',
							'description' => __( 'Filter by source: post, html, catalog, form, order ...', 'pdf-generator-for-wp' ),
						),
						'author'   => array(
							'type'        => 'integer',
							'description' => __( 'Admins only: documents of this user.', 'pdf-generator-for-wp' ),
						),
						'share'     => $this->share_arg(),
						'share_ttl' => $this->share_ttl_arg(),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_access_item' ),
					'args'                => array(
						'share'     => $this->share_arg(),
						'share_ttl' => $this->share_ttl_arg(),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'can_access_item' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/download',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'download' ),
					'permission_callback' => array( $this, 'can_access_item' ),
				),
			)
		);
	}

	/**
	 * Longest life of a share link, in minutes (7 days).
	 */
	const MAX_SHARE_TTL = 10080;

	/**
	 * Share argument.
	 *
	 * @return array
	 */
	private function share_arg() {
		return array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => __( 'Also return a signed, expiring link that works without authentication.', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Share TTL argument.
	 *
	 * @return array
	 */
	private function share_ttl_arg() {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => self::MAX_SHARE_TTL,
			'default'     => 60,
			'description' => __( 'Minutes the signed link stays valid.', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Capability needed to use the API.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filter the capability needed to use the REST API v2 (and WP-CLI runs as admin).
		 *
		 * @since 1.7.0
		 * @param string $capability Default edit_posts.
		 */
		return (string) apply_filters( 'pgfw_api_capability', 'edit_posts' );
	}

	/**
	 * Permission: authenticated user with the API capability.
	 *
	 * @return true|WP_Error
	 */
	public function can_use() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication required. Use an Application Password.', 'pdf-generator-for-wp' ), array( 'status' => 401 ) );
		}
		if ( ! current_user_can( self::capability() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to use the PDF API.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Permission: the API, and the document is the user's own (admins: any).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_access_item( $request ) {
		$ok = $this->can_use();
		if ( true !== $ok ) {
			return $ok;
		}
		$row = PGFW_Generated_Files::get( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'pgfw_document_not_found', __( 'Document not found.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		if ( get_current_user_id() !== (int) $row['owner_id'] && ! current_user_can( 'manage_options' ) ) {
			// Same answer as a missing document, so IDs of others cannot be probed.
			return new WP_Error( 'pgfw_document_not_found', __( 'Document not found.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		// Expired: gone, even before the daily clean-up removes the file. It can still be deleted.
		if ( WP_REST_Server::DELETABLE !== $request->get_method() && PGFW_Generated_Files::is_expired( $row ) ) {
			return new WP_Error( 'pgfw_document_expired', __( 'This document has expired.', 'pdf-generator-for-wp' ), array( 'status' => 410 ) );
		}
		return true;
	}

	/**
	 * POST /generate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate( $request ) {
		$args = array(
			'filename'    => (string) $request['filename'],
			'title'       => (string) $request['title'],
			'paper'       => (string) $request['paper'],
			'orientation' => (string) $request['orientation'],
			'expires'     => (int) $request['expires'],
			'owner_id'    => get_current_user_id(),
		);
		if ( ! empty( $request['post_id'] ) ) {
			$post_id = (int) $request['post_id'];
			if ( ! get_post( $post_id ) ) {
				return new WP_Error( 'pgfw_post_not_found', __( 'Post not found.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
			}
			if ( ! $this->can_read_post( $post_id ) ) {
				return new WP_Error( 'rest_forbidden', __( 'You are not allowed to access this post.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
			}
			$id = PGFW_Pdf_Service::generate_post( $post_id, $args );
		} elseif ( null !== $request['html'] && '' !== (string) $request['html'] ) {
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				return new WP_Error( 'rest_forbidden', __( 'Only users who may post unfiltered HTML can generate PDFs from HTML.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
			}
			$id = PGFW_Pdf_Service::generate_html( (string) $request['html'], $args );
		} else {
			return new WP_Error( 'rest_missing_callback_param', __( 'Send post_id or html.', 'pdf-generator-for-wp' ), array( 'status' => 400 ) );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row  = PGFW_Generated_Files::get( $id );
		$data = $this->prepare_item_for_response( $row, $request )->get_data();
		if ( 'base64' === $request['return'] ) {
			$data['content'] = base64_encode( (string) file_get_contents( $row['path'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		$response = rest_ensure_response( $data );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( $this->namespace . '/' . $this->rest_base . '/' . $id ) );
		return $response;
	}

	/**
	 * Whether the current user may read a post (status, password, PDF access rules).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function can_read_post( $post_id ) {
		if ( ! class_exists( 'Pdf_Generator_For_Wp_Common' ) ) {
			require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'common/class-pdf-generator-for-wp-common.php';
		}
		$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
		if ( ! $common->pgfw_current_user_can_access_post( $post_id ) ) {
			return false;
		}
		return ! class_exists( 'PGFW_Access' ) || PGFW_Access::can( $post_id );
	}

	/**
	 * GET /documents.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		$query = array(
			'page'         => (int) $request['page'],
			'per_page'     => (int) $request['per_page'],
			'owner_id'     => get_current_user_id(),
			'hide_expired' => true,
		);
		if ( current_user_can( 'manage_options' ) ) {
			$query['owner_id'] = $request['author'] ? (int) $request['author'] : null;
		}
		if ( $request['source'] ) {
			$query['object_type'] = sanitize_key( $request['source'] );
		}
		if ( $request['post_id'] ) {
			$query['object_id'] = (int) $request['post_id'];
			if ( ! $request['source'] ) {
				$query['object_type'] = 'post';
			}
		}
		$result = PGFW_Generated_Files::query( $query );
		$items  = array();
		foreach ( $result['rows'] as $row ) {
			$items[] = $this->prepare_response_for_collection( $this->prepare_item_for_response( $row, $request ) );
		}
		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, (int) $request['per_page'] ) ) );
		return $response;
	}

	/**
	 * GET /documents/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_item( $request ) {
		return $this->prepare_item_for_response( PGFW_Generated_Files::get( (int) $request['id'] ), $request );
	}

	/**
	 * DELETE /documents/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$row      = PGFW_Generated_Files::get( (int) $request['id'] );
		$previous = $this->prepare_item_for_response( $row, $request )->get_data();
		if ( ! PGFW_Generated_Files::delete( (int) $row['id'] ) ) {
			return new WP_Error( 'pgfw_delete_failed', __( 'The document could not be deleted.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after a document is deleted through the REST API.
		 *
		 * @since 1.7.0
		 * @param array $row Deleted row.
		 */
		do_action( 'pgfw_api_document_deleted', $row );
		return rest_ensure_response(
			array(
				'deleted'  => true,
				'previous' => $previous,
			)
		);
	}

	/**
	 * GET /documents/{id}/download: answered with the PDF by serve_download().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function download( $request ) {
		$row = PGFW_Generated_Files::get( (int) $request['id'] );
		if ( ! $row || ! is_readable( $row['path'] ) ) {
			return new WP_Error( 'pgfw_file_missing', __( 'The file no longer exists.', 'pdf-generator-for-wp' ), array( 'status' => 410 ) );
		}
		$response = new WP_REST_Response( array( 'id' => (int) $row['id'] ) );
		$response->header( 'X-PGFW-File', (string) $row['id'] );
		return $response;
	}

	/**
	 * Send the file instead of JSON for the download route.
	 *
	 * @param bool             $served  Already served.
	 * @param WP_HTTP_Response $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @param WP_REST_Server   $server  Server.
	 * @return bool
	 */
	public static function serve_download( $served, $result, $request, $server ) {
		if ( $served || ! preg_match( '#^/pgfw/v2/documents/\d+/download$#', $request->get_route() ) || 200 !== $result->get_status() ) {
			return $served;
		}
		$headers = $result->get_headers();
		$row     = empty( $headers['X-PGFW-File'] ) ? null : PGFW_Generated_Files::get( (int) $headers['X-PGFW-File'] );
		if ( ! $row || ! is_readable( $row['path'] ) ) {
			return $served;
		}
		/**
		 * Fires before a PDF is sent through the REST API.
		 *
		 * @since 1.7.0
		 * @param array $row Generated-file row.
		 */
		do_action( 'pgfw_api_document_downloaded', $row );
		$server->send_header( 'Content-Type', 'application/pdf' );
		$server->send_header( 'Content-Length', (string) filesize( $row['path'] ) );
		$server->send_header( 'Content-Disposition', 'attachment; filename="' . self::download_name( $row ) . '"' );
		readfile( $row['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		return true;
	}

	/**
	 * File name for downloads (stored name without the random suffix).
	 *
	 * @param array $row Row.
	 * @return string
	 */
	public static function download_name( array $row ) {
		return PGFW_Pdf_Service::download_name( $row['path'] );
	}

	/**
	 * Item for the response.
	 *
	 * @param array           $row     Row.
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function prepare_item_for_response( $row, $request ) {
		$id   = (int) $row['id'];
		$data = array(
			'id'           => $id,
			'source'       => $row['object_type'],
			'source_id'    => (int) $row['object_id'],
			'filename'     => self::download_name( $row ),
			'size'         => (int) $row['size'],
			'hash'         => $row['hash'],
			'author'       => (int) $row['owner_id'],
			'created_at'   => mysql_to_rfc3339( $row['created_at'] ),
			'expires_at'   => $row['expires_at'] ? mysql_to_rfc3339( $row['expires_at'] ) : null,
			'exists'       => is_readable( $row['path'] ),
			'download_url' => rest_url( $this->namespace . '/' . $this->rest_base . '/' . $id . '/download' ),
		);
		if ( ! empty( $request['share'] ) && class_exists( 'PGFW_Signed_Links' ) && ! PGFW_Generated_Files::is_expired( $row ) ) {
			$ttl = min( self::MAX_SHARE_TTL, max( 1, (int) $request['share_ttl'] ) ) * MINUTE_IN_SECONDS;
			if ( $row['expires_at'] ) {
				$ttl = min( $ttl, max( 1, (int) strtotime( $row['expires_at'] . ' UTC' ) - time() ) ); // Not longer than the file.
			}
			$data['share_url'] = PGFW_Signed_Links::url(
				'file',
				$id,
				array(
					'mode' => 'download',
					'ttl'  => $ttl,
					'user' => 0,
					'ip'   => false,
				)
			);
		}

		/**
		 * Filter a document in REST API v2 responses.
		 *
		 * @since 1.7.0
		 * @param array $data Data.
		 * @param array $row  Generated-file row.
		 */
		$response = rest_ensure_response( apply_filters( 'pgfw_api_document_data', $data, $row ) );
		$response->add_link( 'self', rest_url( $this->namespace . '/' . $this->rest_base . '/' . $id ) );
		return $response;
	}

	/**
	 * Item schema.
	 *
	 * @return array
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'pgfw-document',
			'type'       => 'object',
			'properties' => array(
				'id'           => array( 'type' => 'integer' ),
				'source'       => array( 'type' => 'string' ),
				'source_id'    => array( 'type' => 'integer' ),
				'filename'     => array( 'type' => 'string' ),
				'size'         => array( 'type' => 'integer' ),
				'hash'         => array( 'type' => 'string' ),
				'author'       => array( 'type' => 'integer' ),
				'created_at'   => array(
					'type'   => 'string',
					'format' => 'date-time',
				),
				'expires_at'   => array( 'type' => array( 'string', 'null' ) ),
				'exists'       => array( 'type' => 'boolean' ),
				'download_url' => array(
					'type'   => 'string',
					'format' => 'uri',
				),
				'share_url'    => array(
					'type'   => 'string',
					'format' => 'uri',
				),
			),
		);
	}
}
