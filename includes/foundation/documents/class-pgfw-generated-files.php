<?php
/**
 * Generated-files table: every PDF the plugin writes to disk (path, hash, owner, expiry).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/documents
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Generated_Files.
 */
class PGFW_Generated_Files {

	/**
	 * Schema version; bump to run dbDelta again.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Option storing the installed schema version.
	 */
	const DB_VERSION_OPTION = 'pgfw_generated_files_db_version';

	/**
	 * Daily cron hook that removes expired files.
	 */
	const CRON_HOOK = 'pgfw_purge_expired_files';

	/**
	 * Table name with prefix.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pgfw_generated_files';
	}

	/**
	 * Install or upgrade the table when the schema version changes.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Create/upgrade the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			document_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_type varchar(32) NOT NULL DEFAULT '',
			path varchar(1024) NOT NULL DEFAULT '',
			hash char(64) NOT NULL DEFAULT '',
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			expires_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY document_id (document_id),
			KEY object (object_type,object_id),
			KEY hash (hash),
			KEY owner_id (owner_id),
			KEY expires_at (expires_at)
		) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Record a generated file. Hash and size are read from disk when not given.
	 *
	 * @param array $data path (required), document_id, object_id, object_type, owner_id, expires_at (Y-m-d H:i:s GMT or timestamp), hash, size.
	 * @return int Row ID, 0 on failure.
	 */
	public static function add( array $data ) {
		global $wpdb;
		if ( empty( $data['path'] ) ) {
			return 0;
		}
		$path = (string) $data['path'];
		$row  = array(
			'document_id' => isset( $data['document_id'] ) ? absint( $data['document_id'] ) : 0,
			'object_id'   => isset( $data['object_id'] ) ? absint( $data['object_id'] ) : 0,
			'object_type' => isset( $data['object_type'] ) ? sanitize_key( $data['object_type'] ) : '',
			'path'        => $path,
			'hash'        => isset( $data['hash'] ) ? (string) $data['hash'] : ( is_readable( $path ) ? hash_file( 'sha256', $path ) : '' ),
			'size'        => isset( $data['size'] ) ? absint( $data['size'] ) : ( is_readable( $path ) ? (int) filesize( $path ) : 0 ),
			'owner_id'    => isset( $data['owner_id'] ) ? absint( $data['owner_id'] ) : get_current_user_id(),
			'created_at'  => current_time( 'mysql', true ),
			'expires_at'  => self::normalise_date( isset( $data['expires_at'] ) ? $data['expires_at'] : null ),
		);
		$ok   = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One row.
	 *
	 * @param int $id Row ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Whether a row's expiry time has passed (the daily purge removes it later).
	 *
	 * @param array $row Row.
	 * @return bool
	 */
	public static function is_expired( array $row ) {
		return ! empty( $row['expires_at'] ) && (int) strtotime( $row['expires_at'] . ' UTC' ) <= time();
	}

	/**
	 * Latest row with a given hash (to reuse an identical file).
	 *
	 * @param string $hash SHA-256.
	 * @return array|null
	 */
	public static function find_by_hash( $hash ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE hash = %s ORDER BY id DESC LIMIT 1", $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Rows for a source object (post, order ...).
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return array[]
	 */
	public static function get_for_object( $object_type, $object_id ) {
		global $wpdb;
		$table = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE object_type = %s AND object_id = %d ORDER BY id DESC", sanitize_key( $object_type ), $object_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Rows matching filters, newest first.
	 *
	 * @param array $args object_type, object_id, owner_id, document_id, per_page (1-100, default 20), page (default 1),
	 *                    hide_expired (default false).
	 * @return array array( rows => array[], total => int ).
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		self::maybe_install();
		$table  = self::table();
		$where  = array( '1=1' );
		$values = array();
		$columns = array(
			'object_type' => '%s',
			'object_id'   => '%d',
			'owner_id'    => '%d',
			'document_id' => '%d',
		);
		foreach ( $columns as $column => $format ) {
			if ( isset( $args[ $column ] ) && '' !== $args[ $column ] && null !== $args[ $column ] ) {
				$where[]  = "{$column} = {$format}";
				$values[] = '%s' === $format ? sanitize_key( $args[ $column ] ) : (int) $args[ $column ];
			}
		}
		if ( ! empty( $args['hide_expired'] ) ) {
			$where[]  = '( expires_at IS NULL OR expires_at > %s )';
			$values[] = current_time( 'mysql', true );
		}
		$per_page = isset( $args['per_page'] ) ? min( 100, max( 1, (int) $args['per_page'] ) ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$sql      = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( $values ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql}", $values ) : "SELECT COUNT(*) FROM {$table} WHERE {$sql}" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Re-read hash and size of a row's file (after it was rewritten) and stamp the time.
	 *
	 * @param int $id Row ID.
	 * @return bool
	 */
	public static function refresh( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || ! is_readable( $row['path'] ) ) {
			return false;
		}
		clearstatcache( true, $row['path'] );
		return false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'hash'       => hash_file( 'sha256', $row['path'] ),
				'size'       => (int) filesize( $row['path'] ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Delete a row and, optionally, its file.
	 *
	 * @param int  $id          Row ID.
	 * @param bool $delete_file Also delete the file on disk.
	 * @return bool
	 */
	public static function delete( $id, $delete_file = true ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		if ( $delete_file && self::is_safe_path( $row['path'] ) && file_exists( $row['path'] ) ) {
			wp_delete_file( $row['path'] );
			$dir = dirname( $row['path'] );
			if ( preg_match( '/^[a-z0-9]{32}$/', basename( $dir ) ) && is_dir( $dir ) && ! array_diff( (array) scandir( $dir ), array( '.', '..' ) ) ) {
				rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the file's own, now empty folder.
			}
		}
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Remove rows (and files) of a deleted pgfw_document.
	 *
	 * @param int $post_id Post ID being deleted.
	 * @return void
	 */
	public static function delete_for_document( $post_id ) {
		global $wpdb;
		if ( PGFW_Document_CPT::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$table = self::table();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE document_id = %d", $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $id ) {
			self::delete( (int) $id );
		}
	}

	/**
	 * Delete expired files. Runs daily.
	 *
	 * @param int $limit Max rows per run.
	 * @return int Rows deleted.
	 */
	public static function purge_expired( $limit = 200 ) {
		global $wpdb;
		$table = self::table();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE expires_at IS NOT NULL AND expires_at <= %s ORDER BY expires_at ASC LIMIT %d", current_time( 'mysql', true ), (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = 0;
		foreach ( $ids as $id ) {
			if ( self::delete( (int) $id ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Schedule the daily purge.
	 *
	 * @return void
	 */
	public static function schedule_purge() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Only delete files inside the uploads directory.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private static function is_safe_path( $path ) {
		$uploads = wp_normalize_path( trailingslashit( wp_upload_dir()['basedir'] ) );
		$real    = realpath( $path );
		return $real && 0 === strpos( wp_normalize_path( $real ), $uploads );
	}

	/**
	 * Expiry to MySQL GMT datetime.
	 *
	 * @param mixed $value Timestamp, date string or null.
	 * @return string|null
	 */
	private static function normalise_date( $value ) {
		if ( empty( $value ) ) {
			return null;
		}
		$timestamp = is_numeric( $value ) ? (int) $value : strtotime( (string) $value . ' UTC' );
		return $timestamp ? gmdate( 'Y-m-d H:i:s', $timestamp ) : null;
	}
}
