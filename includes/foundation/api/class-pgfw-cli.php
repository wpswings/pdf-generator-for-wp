<?php
/**
 * WP-CLI: wp pgfw generate | bulk | regenerate | list | delete.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/api
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generate and manage PDFs from the command line.
 *
 * ## EXAMPLES
 *
 *     # PDF of post 42, also copied to the current folder.
 *     $ wp pgfw generate --post=42 --output=.
 *
 *     # PDFs of all published products into a folder.
 *     $ wp pgfw bulk --type=product --output-dir=./pdfs
 *
 *     # Rebuild every stored post PDF after a template change.
 *     $ wp pgfw regenerate --all
 */
class PGFW_CLI {

	/**
	 * Generate the PDF of a post, page or product (same output as its Download PDF button).
	 *
	 * ## OPTIONS
	 *
	 * --post=<id>
	 * : Post ID.
	 *
	 * [--output=<path>]
	 * : Also copy the PDF to this file or folder.
	 *
	 * [--expires=<minutes>]
	 * : Delete the stored file after this many minutes. Default: keep.
	 *
	 * [--porcelain]
	 * : Output only the document ID.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp pgfw generate --post=42
	 *     Success: Generated document 7 for post 42 (hello-world.pdf, 24 KB).
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function generate( $args, $assoc_args ) {
		$post_id = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'post', 0 );
		if ( ! $post_id ) {
			WP_CLI::error( 'Pass --post=<id>.' );
		}
		$id = PGFW_Pdf_Service::generate_post(
			$post_id,
			array(
				'expires'  => (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'expires', 0 ),
				'owner_id' => get_current_user_id(),
			)
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		$row = PGFW_Generated_Files::get( $id );
		$out = \WP_CLI\Utils\get_flag_value( $assoc_args, 'output', '' );
		if ( '' !== $out ) {
			$out = $this->copy( $row, $out );
		}
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'porcelain', false ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( sprintf( 'Generated document %d for post %d (%s, %s).%s', $id, $post_id, $this->name( $row ), size_format( (int) $row['size'] ), $out ? ' Copied to ' . $out . '.' : '' ) );
	}

	/**
	 * Generate PDFs for many posts at once.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<post_type>]
	 * : Post type. Default: post.
	 *
	 * [--status=<status>]
	 * : Post status. Default: publish.
	 *
	 * [--ids=<ids>]
	 * : Comma-separated post IDs (instead of type/status).
	 *
	 * [--limit=<number>]
	 * : At most this many posts. Default: all.
	 *
	 * [--output-dir=<dir>]
	 * : Also copy every PDF into this folder.
	 *
	 * [--expires=<minutes>]
	 * : Delete the stored files after this many minutes. Default: keep.
	 *
	 * [--format=<format>]
	 * : Result format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - ids
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp pgfw bulk --type=product --output-dir=./catalog
	 *     $ wp pgfw bulk --ids=12,15,19 --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function bulk( $args, $assoc_args ) {
		$ids = \WP_CLI\Utils\get_flag_value( $assoc_args, 'ids', '' );
		if ( '' !== $ids ) {
			$ids = array_filter( array_map( 'absint', explode( ',', $ids ) ) );
		} else {
			$type = \WP_CLI\Utils\get_flag_value( $assoc_args, 'type', 'post' );
			if ( ! post_type_exists( $type ) ) {
				WP_CLI::error( sprintf( 'Unknown post type "%s".', $type ) );
			}
			$limit = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'limit', 0 );
			$ids   = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => \WP_CLI\Utils\get_flag_value( $assoc_args, 'status', 'publish' ),
					'posts_per_page' => $limit > 0 ? $limit : -1,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
		}
		if ( ! $ids ) {
			WP_CLI::warning( 'No posts found.' );
			return;
		}
		$dir     = \WP_CLI\Utils\get_flag_value( $assoc_args, 'output-dir', '' );
		$format  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$results = array();
		$failed  = 0;
		$bar     = 'table' === $format ? \WP_CLI\Utils\make_progress_bar( sprintf( 'Generating %d PDFs', count( $ids ) ), count( $ids ) ) : null;
		foreach ( $ids as $post_id ) {
			$id = PGFW_Pdf_Service::generate_post(
				(int) $post_id,
				array(
					'expires'  => (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'expires', 0 ),
					'owner_id' => get_current_user_id(),
				)
			);
			if ( is_wp_error( $id ) ) {
				++$failed;
				$results[] = array(
					'post'     => (int) $post_id,
					'document' => '',
					'file'     => '',
					'size'     => '',
					'status'   => 'error: ' . $id->get_error_message(),
				);
			} else {
				$row       = PGFW_Generated_Files::get( $id );
				$results[] = array(
					'post'     => (int) $post_id,
					'document' => $id,
					'file'     => '' !== $dir ? $this->copy( $row, $dir ) : $this->name( $row ),
					'size'     => size_format( (int) $row['size'] ),
					'status'   => 'ok',
				);
			}
			if ( $bar ) {
				$bar->tick();
			}
			// Long runs: keep memory flat.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
		if ( $bar ) {
			$bar->finish();
		}
		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', array_filter( wp_list_pluck( $results, 'document' ) ) ) );
		} else {
			\WP_CLI\Utils\format_items( $format, $results, array( 'post', 'document', 'file', 'size', 'status' ) );
		}
		$done = count( $results ) - $failed;
		if ( $failed ) {
			WP_CLI::warning( sprintf( '%d generated, %d failed.', $done, $failed ) );
		} elseif ( 'table' === $format ) {
			WP_CLI::success( sprintf( '%d PDFs generated.', $done ) );
		}
	}

	/**
	 * Regenerate stored PDFs in place (same document IDs), e.g. after a template or settings change.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Document IDs to regenerate.
	 *
	 * [--post=<id>]
	 * : Regenerate the stored PDFs of this post.
	 *
	 * [--all]
	 * : Regenerate every stored post PDF.
	 *
	 * [--catalog]
	 * : Rebuild the WooCommerce product catalog PDF.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp pgfw regenerate 7 8
	 *     $ wp pgfw regenerate --post=42
	 *     $ wp pgfw regenerate --all --catalog
	 *
	 * @param array $args       Document IDs.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function regenerate( $args, $assoc_args ) {
		$rows    = array();
		$post_id = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'post', 0 );
		$catalog = \WP_CLI\Utils\get_flag_value( $assoc_args, 'catalog', false );
		if ( $args ) {
			foreach ( $args as $id ) {
				$row = PGFW_Generated_Files::get( (int) $id );
				if ( ! $row ) {
					WP_CLI::warning( sprintf( 'Document %d not found.', $id ) );
					continue;
				}
				$rows[] = $row;
			}
		} elseif ( $post_id ) {
			$rows = PGFW_Generated_Files::get_for_object( 'post', $post_id );
		} elseif ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false ) ) {
			$page = 1;
			do {
				$chunk = PGFW_Generated_Files::query(
					array(
						'object_type' => 'post',
						'per_page'    => 100,
						'page'        => $page++,
					)
				);
				$rows  = array_merge( $rows, $chunk['rows'] );
				$more  = $chunk['rows'] && count( $rows ) < $chunk['total'];
			} while ( $more );
		} elseif ( ! $catalog ) {
			WP_CLI::error( 'Pass document IDs, --post=<id>, --all or --catalog.' );
		}

		$done = 0;
		foreach ( $rows as $row ) {
			$result = self::regenerate_row( $row );
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( sprintf( 'Document %d: %s', $row['id'], $result->get_error_message() ) );
				continue;
			}
			++$done;
			WP_CLI::log( sprintf( 'Regenerated document %d (%s %d).', $row['id'], $row['object_type'], $row['object_id'] ) );
		}
		if ( $rows ) {
			WP_CLI::success( sprintf( '%d of %d documents regenerated.', $done, count( $rows ) ) );
		} elseif ( ! $catalog ) {
			WP_CLI::warning( 'No stored PDFs to regenerate.' );
		}

		if ( $catalog ) {
			if ( ! class_exists( 'PGFW_Catalog' ) ) {
				WP_CLI::error( 'The product catalog needs WooCommerce.' );
			}
			$file = PGFW_Catalog::generate( true );
			if ( is_wp_error( $file ) ) {
				WP_CLI::error( $file->get_error_message() );
			}
			WP_CLI::success( 'Product catalog rebuilt.' );
		}
	}

	/**
	 * Rewrite one stored post PDF with a fresh render.
	 *
	 * @param array $row Generated-file row.
	 * @return true|WP_Error
	 */
	public static function regenerate_row( array $row ) {
		if ( 'post' !== $row['object_type'] || ! $row['object_id'] ) {
			return new WP_Error( 'pgfw_not_regenerable', 'Only PDFs made from a post can be regenerated.' );
		}
		$bytes = PGFW_Pdf_Service::render_post( (int) $row['object_id'] );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		$dir = PGFW_Pdf_Service::dir();
		if ( is_wp_error( $dir ) || 0 !== strpos( wp_normalize_path( $row['path'] ), wp_normalize_path( $dir ) ) ) {
			return new WP_Error( 'pgfw_not_regenerable', 'The file is not in the API folder.' );
		}
		if ( false === file_put_contents( $row['path'], $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'pgfw_write_failed', 'The PDF could not be saved.' );
		}
		PGFW_Generated_Files::refresh( (int) $row['id'] );

		/**
		 * Fires after a stored PDF is regenerated.
		 *
		 * @since 1.7.0
		 * @param int $id Generated-file row ID.
		 */
		do_action( 'pgfw_api_document_regenerated', (int) $row['id'] );
		return true;
	}

	/**
	 * List stored PDFs.
	 *
	 * ## OPTIONS
	 *
	 * [--source=<source>]
	 * : post, html, catalog, form, order ...
	 *
	 * [--post=<id>]
	 * : PDFs of this post.
	 *
	 * [--per-page=<number>]
	 * : Default 50.
	 *
	 * [--page=<number>]
	 * : Default 1.
	 *
	 * [--format=<format>]
	 * : table, csv, json, ids, count. Default: table.
	 *
	 * @subcommand list
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$query = array(
			'per_page' => (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'per-page', 50 ),
			'page'     => (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'page', 1 ),
		);
		$post  = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'post', 0 );
		if ( $post ) {
			$query['object_type'] = 'post';
			$query['object_id']   = $post;
		}
		$source = \WP_CLI\Utils\get_flag_value( $assoc_args, 'source', '' );
		if ( '' !== $source ) {
			$query['object_type'] = $source;
		}
		$result = PGFW_Generated_Files::query( $query );
		$format = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		if ( 'count' === $format ) {
			WP_CLI::line( (string) $result['total'] );
			return;
		}
		$items = array();
		foreach ( $result['rows'] as $row ) {
			$items[] = array(
				'id'         => (int) $row['id'],
				'source'     => $row['object_type'],
				'source_id'  => (int) $row['object_id'],
				'file'       => $this->name( $row ),
				'size'       => size_format( (int) $row['size'] ),
				'created_at' => $row['created_at'],
				'expires_at' => (string) $row['expires_at'],
				'path'       => $row['path'],
			);
		}
		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', wp_list_pluck( $items, 'id' ) ) );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $items, array( 'id', 'source', 'source_id', 'file', 'size', 'created_at', 'expires_at' ) );
	}

	/**
	 * Delete stored PDFs (row and file).
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : Document IDs.
	 *
	 * @param array $args       Document IDs.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function delete( $args, $assoc_args ) {
		$deleted = 0;
		foreach ( $args as $id ) {
			if ( PGFW_Generated_Files::delete( (int) $id ) ) {
				++$deleted;
			} else {
				WP_CLI::warning( sprintf( 'Document %d not found.', $id ) );
			}
		}
		WP_CLI::success( sprintf( 'Deleted %d of %d documents.', $deleted, count( $args ) ) );
	}

	/**
	 * Download name of a row.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private function name( array $row ) {
		return (string) preg_replace( '/-[a-z0-9]{12}\.pdf$/', '.pdf', basename( (string) $row['path'] ) );
	}

	/**
	 * Copy a stored PDF to a file or folder.
	 *
	 * @param array  $row    Row.
	 * @param string $target File or folder.
	 * @return string Written path.
	 */
	private function copy( array $row, $target ) {
		if ( is_dir( $target ) || '/' === substr( $target, -1 ) || '.pdf' !== strtolower( substr( $target, -4 ) ) ) {
			if ( ! is_dir( $target ) && ! wp_mkdir_p( $target ) ) {
				WP_CLI::error( sprintf( 'Cannot create folder %s.', $target ) );
			}
			$target = trailingslashit( $target ) . $this->name( $row );
		}
		if ( ! copy( $row['path'], $target ) ) {
			WP_CLI::error( sprintf( 'Cannot write %s.', $target ) );
		}
		return $target;
	}
}
