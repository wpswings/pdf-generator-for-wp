<?php
/**
 * Standard document events and developer hooks.
 *
 * Every module reports in its own words (pgfw_catalog_generated, pgfw_form_pdf_generated ...).
 * This class turns them into three events with one payload shape, which webhooks and add-ons use:
 *
 *   do_action( 'pgfw_after_generate', array $event )
 *   do_action( 'pgfw_after_download', array $event )
 *   do_action( 'pgfw_after_email',    array $event )
 *
 * $event: source (post, api, catalog, form, woo, signed_link), object_id, path, filename, size,
 *         mode, user_id, extra (array), time.
 *
 * It also adds pgfw_document_html (filter on every document's HTML, any engine) with the current
 * generation context, see context().
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/events
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Document events.
 */
class PGFW_Events {

	/**
	 * Generation context stack.
	 *
	 * @var array[]
	 */
	private static $context = array();

	/**
	 * Suppress pgfw_after_generate from the legacy generator (nesting level).
	 *
	 * @var int
	 */
	private static $quiet = 0;

	/**
	 * Hook the module actions.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pgfw_engine_html', array( __CLASS__, 'document_html' ), 5, 2 );
		add_action( 'pgfw_api_document_generated', array( __CLASS__, 'on_api_generated' ), 10, 3 );
		add_action( 'pgfw_api_document_regenerated', array( __CLASS__, 'on_api_regenerated' ) );
		add_action( 'pgfw_api_document_downloaded', array( __CLASS__, 'on_api_downloaded' ) );
		add_action( 'pgfw_catalog_generated', array( __CLASS__, 'on_catalog_generated' ), 10, 2 );
		add_action( 'pgfw_form_pdf_generated', array( __CLASS__, 'on_form_generated' ), 10, 2 );
		add_action( 'pgfw_woo_document_generated', array( __CLASS__, 'on_woo_generated' ), 10, 3 );
		add_action( 'pgfw_signed_link_deliver', array( __CLASS__, 'on_signed_link' ) );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'on_mail_succeeded' ) );
	}

	/**
	 * Start a generation context (what is being generated). Read it with context().
	 *
	 * @param array $context source, object_id, mode ...
	 * @return void
	 */
	public static function push( array $context ) {
		self::$context[] = $context;
	}

	/**
	 * End the current generation context.
	 *
	 * @return void
	 */
	public static function pop() {
		array_pop( self::$context );
	}

	/**
	 * Current generation context (empty array when unknown).
	 *
	 * @return array
	 */
	public static function context() {
		return self::$context ? end( self::$context ) : array();
	}

	/**
	 * Reset (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$context = array();
		self::$quiet   = 0;
	}

	/**
	 * Run a callback without the legacy generator's own events (its caller reports instead).
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function quietly( callable $callback ) {
		++self::$quiet;
		try {
			return $callback();
		} finally {
			--self::$quiet;
		}
	}

	/**
	 * Whether legacy events are suppressed.
	 *
	 * @return bool
	 */
	public static function is_quiet() {
		return self::$quiet > 0;
	}

	/**
	 * Bridge to pgfw_document_html, with the generation context.
	 *
	 * @param string $html   HTML.
	 * @param object $engine Engine.
	 * @return string
	 */
	public static function document_html( $html, $engine = null ) {
		/**
		 * Filter the HTML of every document before it is rendered (any engine, any source).
		 *
		 * @since 1.7.0
		 * @param string $html    HTML.
		 * @param array  $context source, object_id, mode ... (may be empty).
		 * @param object $engine  Render engine (PGFW_Engine_Interface).
		 */
		return (string) apply_filters( 'pgfw_document_html', $html, self::context(), $engine );
	}

	/**
	 * Build an event.
	 *
	 * @param string $source    Source.
	 * @param int    $object_id Object ID.
	 * @param string $path      File path (may be empty when only streamed).
	 * @param array  $extra     More data.
	 * @return array
	 */
	public static function event( $source, $object_id, $path = '', array $extra = array() ) {
		$path = (string) $path;
		$mode = isset( $extra['mode'] ) ? (string) $extra['mode'] : '';
		unset( $extra['mode'] );
		return array(
			'source'    => (string) $source,
			'object_id' => (int) $object_id,
			'path'      => $path,
			'filename'  => isset( $extra['filename'] ) ? (string) $extra['filename'] : ( '' !== $path ? basename( $path ) : '' ),
			'size'      => isset( $extra['size'] ) ? (int) $extra['size'] : ( '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0 ),
			'mode'      => $mode,
			'user_id'   => get_current_user_id(),
			'extra'     => $extra,
			'time'      => time(),
		);
	}

	/**
	 * Fire a standard event.
	 *
	 * @param string $type  generate, download or email.
	 * @param array  $event Event.
	 * @return void
	 */
	public static function fire( $type, array $event ) {
		/**
		 * Filter a document event before it is fired. Return false to drop it.
		 *
		 * @since 1.7.0
		 * @param array|false $event Event.
		 * @param string      $type  generate, download or email.
		 */
		$event = apply_filters( 'pgfw_document_event', $event, $type );
		if ( ! is_array( $event ) ) {
			return;
		}
		/**
		 * Fires after a PDF is generated (any source).
		 *
		 * @since 1.7.0
		 * @param array $event source, object_id, path, filename, size, mode, user_id, extra, time.
		 */
		/**
		 * Fires after a PDF is sent to a visitor (download, open in browser, signed link, REST download).
		 *
		 * @since 1.7.0
		 * @param array $event Event.
		 */
		/**
		 * Fires after an email with a PDF attachment was sent.
		 *
		 * @since 1.7.0
		 * @param array $event Event (extra: to, subject).
		 */
		do_action( 'pgfw_after_' . $type, $event );
	}

	/**
	 * Legacy generator (Download PDF button, email, bulk): called from Pdf_Generator_For_Wp_Common.
	 *
	 * @param int|int[] $post_ids Post ID(s).
	 * @param string    $mode     Generate mode.
	 * @param string    $path     File path when saved.
	 * @param int       $size     PDF size.
	 * @return void
	 */
	public static function legacy_generated( $post_ids, $mode, $path, $size ) {
		if ( self::is_quiet() || 'preview' === $mode ) {
			return;
		}
		$ids   = array_values( array_map( 'intval', (array) $post_ids ) );
		$extra = array(
			'mode' => $mode,
			'size' => (int) $size,
		);
		if ( count( $ids ) > 1 ) {
			$extra['post_ids'] = $ids;
		}
		$event = self::event( 'post', $ids ? $ids[0] : 0, '' !== (string) $path && is_file( $path ) ? $path : '', $extra );
		if ( '' === $event['filename'] && $ids ) {
			$event['filename'] = sanitize_title( get_the_title( $ids[0] ) ) . '.pdf';
		}
		self::fire( 'generate', $event );
		if ( in_array( $mode, array( 'download_locally', 'open_window' ), true ) ) {
			self::fire( 'download', $event );
		}
	}

	/**
	 * REST API / WP-CLI generated.
	 *
	 * @param int    $id          Row ID.
	 * @param string $object_type Source type.
	 * @param int    $object_id   Object ID.
	 * @return void
	 */
	public static function on_api_generated( $id, $object_type, $object_id ) {
		$row = PGFW_Generated_Files::get( $id );
		self::fire(
			'generate',
			self::event(
				'api',
				(int) $object_id,
				$row ? $row['path'] : '',
				array(
					'document_id' => (int) $id,
					'object_type' => $object_type,
					'filename'    => $row ? PGFW_Pdf_Service::download_name( $row['path'] ) : '',
					'mode'        => defined( 'WP_CLI' ) && WP_CLI ? 'cli' : 'rest',
				)
			)
		);
	}

	/**
	 * Regenerated through WP-CLI.
	 *
	 * @param int $id Row ID.
	 * @return void
	 */
	public static function on_api_regenerated( $id ) {
		$row = PGFW_Generated_Files::get( $id );
		if ( $row ) {
			self::fire(
				'generate',
				self::event(
					'api',
					(int) $row['object_id'],
					$row['path'],
					array(
						'document_id' => (int) $id,
						'object_type' => $row['object_type'],
						'filename'    => PGFW_Pdf_Service::download_name( $row['path'] ),
						'mode'        => 'regenerate',
					)
				)
			);
		}
	}

	/**
	 * REST download.
	 *
	 * @param array $row Row.
	 * @return void
	 */
	public static function on_api_downloaded( $row ) {
		self::fire(
			'download',
			self::event(
				'api',
				(int) $row['object_id'],
				$row['path'],
				array(
					'document_id' => (int) $row['id'],
					'object_type' => $row['object_type'],
					'filename'    => PGFW_Pdf_Service::download_name( $row['path'] ),
					'mode'        => 'rest',
				)
			)
		);
	}

	/**
	 * Product catalog generated.
	 *
	 * @param string $path File.
	 * @param int[]  $ids  Products.
	 * @return void
	 */
	public static function on_catalog_generated( $path, $ids ) {
		self::fire( 'generate', self::event( 'catalog', 0, $path, array( 'products' => count( (array) $ids ) ) ) );
	}

	/**
	 * Form entry PDF generated.
	 *
	 * @param string $path  File.
	 * @param array  $entry Entry.
	 * @return void
	 */
	public static function on_form_generated( $path, $entry ) {
		$entry = (array) $entry;
		self::fire(
			'generate',
			self::event(
				'form',
				isset( $entry['form_id'] ) ? (int) $entry['form_id'] : 0,
				$path,
				array(
					'plugin'   => isset( $entry['source'] ) ? (string) $entry['source'] : '',
					'entry_id' => isset( $entry['entry_id'] ) ? (string) $entry['entry_id'] : '',
				)
			)
		);
	}

	/**
	 * WooCommerce document generated.
	 *
	 * @param string   $path  File.
	 * @param WC_Order $order Order.
	 * @param string   $type  invoice, packing_slip ...
	 * @return void
	 */
	public static function on_woo_generated( $path, $order, $type ) {
		self::fire(
			'generate',
			self::event(
				'woo',
				is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
				$path,
				array( 'document_type' => (string) $type )
			)
		);
	}

	/**
	 * Signed link / secure viewer delivered.
	 *
	 * @param array $payload Verified payload.
	 * @return void
	 */
	public static function on_signed_link( $payload ) {
		if ( isset( $payload['mode'] ) && 'viewer' === $payload['mode'] ) {
			return; // The viewer page itself; the PDF follows through a raw link.
		}
		$path = '';
		if ( 'file' === $payload['type'] && class_exists( 'PGFW_Generated_Files' ) ) {
			$row  = PGFW_Generated_Files::get( (int) $payload['id'] );
			$path = $row ? $row['path'] : '';
		}
		self::fire(
			'download',
			self::event(
				'signed_link',
				(int) $payload['id'],
				$path,
				array(
					'target' => (string) $payload['type'],
					'mode'   => (string) $payload['mode'],
				)
			)
		);
	}

	/**
	 * An email went out: report each attached PDF made by this plugin.
	 *
	 * @param array $mail to, subject, message, headers, attachments.
	 * @return void
	 */
	public static function on_mail_succeeded( $mail ) {
		$attachments = isset( $mail['attachments'] ) ? (array) $mail['attachments'] : array();
		foreach ( $attachments as $file ) {
			if ( ! is_string( $file ) || ! self::is_plugin_pdf( $file ) ) {
				continue;
			}
			self::fire(
				'email',
				self::event(
					self::source_of( $file ),
					0,
					$file,
					array(
						'to'      => array_values( (array) $mail['to'] ),
						'subject' => isset( $mail['subject'] ) ? (string) $mail['subject'] : '',
					)
				)
			);
		}
	}

	/**
	 * Whether a file is a PDF this plugin wrote (in one of its upload folders).
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function is_plugin_pdf( $file ) {
		$file = wp_normalize_path( (string) $file );
		$base = trailingslashit( wp_normalize_path( wp_upload_dir()['basedir'] ) );
		if ( '.pdf' !== strtolower( substr( $file, -4 ) ) || 0 !== strpos( $file, $base ) ) {
			return false;
		}
		$folder = strtok( substr( $file, strlen( $base ) ), '/' );
		$ok     = in_array( $folder, array( 'post_to_pdf', 'bulk_pdf', 'invoices' ), true ) || 0 === strpos( (string) $folder, 'pgfw-' );

		/**
		 * Filter whether an emailed attachment counts as a plugin PDF (pgfw_after_email).
		 *
		 * @since 1.7.0
		 * @param bool   $ok   Plugin PDF.
		 * @param string $file Path.
		 */
		return (bool) apply_filters( 'pgfw_is_plugin_pdf', $ok, $file );
	}

	/**
	 * Source of a plugin PDF from its folder.
	 *
	 * @param string $file Path.
	 * @return string
	 */
	private static function source_of( $file ) {
		$map = array(
			'/pgfw-api/'           => 'api',
			'/pgfw-catalogs/'      => 'catalog',
			'/pgfw-forms/'         => 'form',
			'/pgfw-woo-documents/' => 'woo',
			'/invoices/'           => 'woo',
		);
		foreach ( $map as $needle => $source ) {
			if ( false !== strpos( wp_normalize_path( $file ), $needle ) ) {
				return $source;
			}
		}
		return 'post';
	}
}
