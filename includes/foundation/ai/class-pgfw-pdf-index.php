<?php
/**
 * PDF text index: text extraction (smalot/pdfparser), page-aware chunks and BM25 search.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A document is a flipbook (its PDF) or a PDF in the Media Library: "flipbook:12" / "attachment:34".
 * Chunks are stored in {prefix}pgfw_pdf_chunks with their normalised terms, so search needs no external service.
 */
class PGFW_PDF_Index {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Schema version option.
	 */
	const DB_VERSION_OPTION = 'pgfw_pdf_chunks_db_version';

	/**
	 * Post meta with the index status.
	 */
	const META = '_pgfw_pdf_index';

	/**
	 * Words per chunk.
	 */
	const CHUNK_WORDS = 160;

	/**
	 * Words shared by neighbouring chunks.
	 */
	const OVERLAP = 30;

	/**
	 * Most pages read.
	 */
	const MAX_PAGES = 1000;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pgfw_pdf_chunks';
	}

	/**
	 * Create the table when needed.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc varchar(64) NOT NULL DEFAULT '',
			chunk int(10) unsigned NOT NULL DEFAULT 0,
			page int(10) unsigned NOT NULL DEFAULT 0,
			len int(10) unsigned NOT NULL DEFAULT 0,
			content longtext NOT NULL,
			terms longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY doc (doc)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Document key.
	 *
	 * @param string $type flipbook or attachment.
	 * @param int    $id   Post ID.
	 * @return string
	 */
	public static function key( $type, $id ) {
		return sanitize_key( $type ) . ':' . (int) $id;
	}

	/**
	 * Local file of a document's PDF.
	 *
	 * @param string $type flipbook or attachment.
	 * @param int    $id   Post ID.
	 * @return string|WP_Error
	 */
	public static function source_file( $type, $id ) {
		$file = '';
		if ( 'attachment' === $type ) {
			$file = 'application/pdf' === get_post_mime_type( $id ) ? (string) get_attached_file( $id ) : '';
		} elseif ( 'flipbook' === $type && 'flipbook' === get_post_type( $id ) ) {
			$url = (string) get_post_meta( $id, '_fb_pdf_url', true );
			if ( '' !== $url ) {
				$attachment = attachment_url_to_postid( $url );
				if ( $attachment ) {
					$file = (string) get_attached_file( $attachment );
				} else {
					$uploads = wp_get_upload_dir();
					$base    = set_url_scheme( $uploads['baseurl'] );
					$url     = set_url_scheme( strtok( $url, '?' ) );
					if ( 0 === strpos( $url, $base . '/' ) ) {
						$file = $uploads['basedir'] . '/' . rawurldecode( substr( $url, strlen( $base ) + 1 ) );
					}
				}
			}
		}

		/**
		 * Filter the local PDF file of a chat document.
		 *
		 * @since 1.7.0
		 * @param string $file File path ('' when unknown).
		 * @param string $type Document type.
		 * @param int    $id   Post ID.
		 */
		$file = (string) apply_filters( 'pgfw_pdf_index_file', $file, $type, (int) $id );
		if ( '' === $file || false !== strpos( $file, '..' ) || ! is_readable( $file ) || '.pdf' !== strtolower( substr( $file, -4 ) ) ) {
			return new WP_Error( 'pgfw_pdf_index_file', __( 'The PDF file was not found. Upload the PDF to the Media Library and select it.', 'pdf-generator-for-wp' ) );
		}
		return $file;
	}

	/**
	 * Text of each page.
	 *
	 * @param string $file PDF file.
	 * @return string[]|WP_Error Page number (1-based) => text.
	 */
	public static function extract( $file ) {
		if ( ! function_exists( 'mb_convert_encoding' ) ) {
			return new WP_Error( 'pgfw_pdf_index_mbstring', __( 'Reading PDF text needs the PHP mbstring extension.', 'pdf-generator-for-wp' ) );
		}
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'package/lib/pdfparser/autoload.php';
		try {
			$config = new \Smalot\PdfParser\Config();
			$config->setRetainImageContent( false );
			$parser = new \Smalot\PdfParser\Parser( array(), $config );
			$pdf    = $parser->parseFile( $file );
			$pages  = array();
			foreach ( array_slice( $pdf->getPages(), 0, self::MAX_PAGES ) as $i => $page ) {
				$pages[ $i + 1 ] = (string) $page->getText();
			}
		} catch ( Throwable $e ) {
			/* translators: %s: parser error */
			return new WP_Error( 'pgfw_pdf_index_parse', sprintf( __( 'The PDF could not be read: %s', 'pdf-generator-for-wp' ), $e->getMessage() ) );
		}
		return $pages;
	}

	/**
	 * Split pages into overlapping chunks (never across pages).
	 *
	 * @param string[] $pages Page => text.
	 * @return array[] page, content.
	 */
	public static function chunks( array $pages ) {
		$chunks = array();
		foreach ( $pages as $page => $text ) {
			$words = preg_split( '/\s+/u', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY );
			$count = count( $words );
			for ( $start = 0; $start < $count; $start += self::CHUNK_WORDS - self::OVERLAP ) {
				$chunks[] = array(
					'page'    => (int) $page,
					'content' => implode( ' ', array_slice( $words, $start, self::CHUNK_WORDS ) ),
				);
				if ( $start + self::CHUNK_WORDS >= $count ) {
					break;
				}
			}
		}
		return $chunks;
	}

	/**
	 * Normalised search terms of a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function tokenize( $text ) {
		static $stop = null;
		if ( null === $stop ) {
			/**
			 * Filter the words ignored by PDF search.
			 *
			 * @since 1.7.0
			 * @param string[] $words Stop words.
			 */
			$stop = array_flip( (array) apply_filters( 'pgfw_pdf_index_stopwords', explode( ' ', 'a an and are as at be but by can do does for from had has have how i if in into is it its me my no not of on or our so than that the their them then there these they this to was we were what when where which who why will with you your about after all also any been before being both did each few more most other over same should some such too under until very would' ) ) );
		}
		$terms = array();
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			if ( mb_strlen( $word ) < 2 || isset( $stop[ $word ] ) ) {
				continue;
			}
			if ( mb_strlen( $word ) > 4 && 'ies' === substr( $word, -3 ) ) {
				$word = substr( $word, 0, -3 ) . 'y';
			} elseif ( mb_strlen( $word ) > 3 && 's' === substr( $word, -1 ) && 'ss' !== substr( $word, -2 ) ) {
				$word = substr( $word, 0, -1 );
			}
			$terms[] = $word;
		}
		return $terms;
	}

	/**
	 * Hash of the source file (to know when the index is outdated).
	 *
	 * @param string $file File.
	 * @return string
	 */
	public static function file_hash( $file ) {
		return md5( $file . '|' . filesize( $file ) . '|' . filemtime( $file ) );
	}

	/**
	 * Index a document.
	 *
	 * @param string $type flipbook or attachment.
	 * @param int    $id   Post ID.
	 * @return array|WP_Error Status.
	 */
	public static function build( $type, $id ) {
		global $wpdb;
		self::maybe_install();
		$file = self::source_file( $type, $id );
		$text = is_wp_error( $file ) ? $file : self::extract( $file );
		if ( is_wp_error( $text ) ) {
			self::set_status(
				$id,
				array(
					'status' => 'error',
					'error' => $text->get_error_message(),
				)
			);
			return $text;
		}
		$chunks = self::chunks( $text );
		if ( ! $chunks ) {
			$error = new WP_Error( 'pgfw_pdf_index_empty', __( 'No text was found in the PDF. Scanned PDFs (images only) cannot be searched.', 'pdf-generator-for-wp' ) );
			self::set_status(
				$id,
				array(
					'status' => 'error',
					'error' => $error->get_error_message(),
				)
			);
			return $error;
		}
		self::delete( $type, $id );
		$key   = self::key( $type, $id );
		$total = 0;
		foreach ( $chunks as $i => $chunk ) {
			$terms  = self::tokenize( $chunk['content'] );
			$total += count( $terms );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				self::table(),
				array(
					'doc'     => $key,
					'chunk'   => $i,
					'page'    => $chunk['page'],
					'len'     => count( $terms ),
					'content' => $chunk['content'],
					'terms'   => ' ' . implode( ' ', $terms ) . ' ',
				),
				array( '%s', '%d', '%d', '%d', '%s', '%s' )
			);
		}
		$status = array(
			'status' => 'ok',
			'hash'   => self::file_hash( $file ),
			'pages'  => count( $text ),
			'chunks' => count( $chunks ),
			'avgdl'  => $total / count( $chunks ),
			'time'   => time(),
			'error'  => '',
		);
		self::set_status( $id, $status );

		/**
		 * Fires after a PDF was indexed for chat.
		 *
		 * @since 1.7.0
		 * @param string $type   Document type.
		 * @param int    $id     Post ID.
		 * @param array  $status Status.
		 */
		do_action( 'pgfw_pdf_indexed', $type, (int) $id, $status );
		return $status;
	}

	/**
	 * Store the status.
	 *
	 * @param int   $id     Post ID.
	 * @param array $status Status.
	 * @return void
	 */
	private static function set_status( $id, array $status ) {
		update_post_meta( $id, self::META, array_merge( array( 'time' => time() ), $status ) );
	}

	/**
	 * Index status of a document.
	 *
	 * @param int $id Post ID.
	 * @return array|null
	 */
	public static function status( $id ) {
		$status = get_post_meta( $id, self::META, true );
		return is_array( $status ) ? $status : null;
	}

	/**
	 * Whether the index matches the current file.
	 *
	 * @param string $type Document type.
	 * @param int    $id   Post ID.
	 * @return bool
	 */
	public static function is_current( $type, $id ) {
		$status = self::status( $id );
		$file   = self::source_file( $type, $id );
		return $status && 'ok' === $status['status'] && ! is_wp_error( $file ) && self::file_hash( $file ) === $status['hash'];
	}

	/**
	 * Best passages for a question (BM25).
	 *
	 * @param string $type  Document type.
	 * @param int    $id    Post ID.
	 * @param string $query Question.
	 * @param int    $limit Most passages.
	 * @return array[] page, content, score.
	 */
	public static function search( $type, $id, $query, $limit = 4 ) {
		global $wpdb;
		$status = self::status( $id );
		$terms  = array_values( array_unique( self::tokenize( $query ) ) );
		if ( ! $status || 'ok' !== $status['status'] || ! $terms ) {
			return array();
		}
		$terms = array_slice( $terms, 0, 12 );
		$like  = array();
		$args  = array( self::key( $type, $id ) );
		foreach ( $terms as $term ) {
			$like[] = 'terms LIKE %s';
			$args[] = '% ' . $wpdb->esc_like( $term ) . ' %';
		}
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT page, content, terms, len FROM {$table} WHERE doc = %s AND (" . implode( ' OR ', $like ) . ') LIMIT 3000', $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one LIKE placeholder per term.
		if ( ! $rows ) {
			return array();
		}
		$n     = max( 1, (int) $status['chunks'] );
		$avgdl = max( 1, (float) $status['avgdl'] );
		$df    = array();
		foreach ( $terms as $term ) {
			$df[ $term ] = 0;
			foreach ( $rows as $row ) {
				if ( false !== strpos( $row['terms'], ' ' . $term . ' ' ) ) {
					++$df[ $term ];
				}
			}
		}
		$k1 = 1.2;
		$b  = 0.75;
		foreach ( $rows as $i => $row ) {
			$score = 0.0;
			foreach ( $terms as $term ) {
				$tf = substr_count( $row['terms'], ' ' . $term . ' ' );
				if ( ! $tf ) {
					continue;
				}
				$idf    = log( 1 + ( $n - $df[ $term ] + 0.5 ) / ( $df[ $term ] + 0.5 ) );
				$score += $idf * ( $tf * ( $k1 + 1 ) ) / ( $tf + $k1 * ( 1 - $b + $b * (int) $row['len'] / $avgdl ) );
			}
			$rows[ $i ] = array(
				'page'    => (int) $row['page'],
				'content' => $row['content'],
				'score'   => round( $score, 4 ),
			);
		}
		usort(
			$rows,
			function ( $x, $y ) {
				return $y['score'] <=> $x['score'];
			}
		);
		return array_slice( $rows, 0, max( 1, (int) $limit ) );
	}

	/**
	 * Remove a document's chunks.
	 *
	 * @param string $type Document type.
	 * @param int    $id   Post ID.
	 * @return void
	 */
	public static function delete( $type, $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'doc' => self::key( $type, $id ) ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Clean up when a flipbook or PDF is deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_delete( $post_id ) {
		$type = get_post_type( $post_id );
		if ( in_array( $type, array( 'flipbook', 'attachment' ), true ) && self::status( $post_id ) ) {
			self::delete( $type, $post_id );
		}
	}
}
