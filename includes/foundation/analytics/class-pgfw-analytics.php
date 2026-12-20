<?php
/**
 * Activity log and reports.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/analytics
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records document events (generate, download, email), flipbook views and leads, and reports on them
 * together with the AI usage log.
 */
class PGFW_Analytics {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Schema version option.
	 */
	const DB_VERSION_OPTION = 'pgfw_activity_db_version';

	/**
	 * Activity types (report columns), in display order.
	 */
	const TYPES = array( 'generate', 'download', 'email', 'view', 'lead' );

	/**
	 * Files generated in this request (path => post ID), so emails can be tied to their post.
	 *
	 * @var array
	 */
	private static $paths = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
		foreach ( array( 'generate', 'download', 'email' ) as $type ) {
			add_action(
				'pgfw_after_' . $type,
				function ( $event ) use ( $type ) {
					PGFW_Analytics::on_document_event( $type, $event );
				}
			);
		}
		add_action( 'pgfw_flipbook_tracked', array( __CLASS__, 'on_flipbook' ), 10, 2 );
		add_action( 'pgfw_lead_captured', array( __CLASS__, 'on_lead' ), 10, 3 );
		add_action( 'pgfw_purge_expired_files', array( __CLASS__, 'purge' ) );
		add_action( 'deleted_user', array( __CLASS__, 'forget_user' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pgfw_activity';
	}

	/**
	 * Install when the schema version changes.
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
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			type varchar(20) NOT NULL DEFAULT '',
			source varchar(32) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			detail varchar(190) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY type_created (type,created_at),
			KEY created_at (created_at),
			KEY object_id (object_id),
			KEY user_id (user_id)
		) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Add a row.
	 *
	 * @param string $type One of TYPES (or a custom type).
	 * @param array  $data source, object_id, user_id, size, detail, created_at (GMT).
	 * @return int Row ID (0 when dropped).
	 */
	public static function record( $type, array $data = array() ) {
		global $wpdb;
		$row = array(
			'created_at' => isset( $data['created_at'] ) ? (string) $data['created_at'] : current_time( 'mysql', true ),
			'type'       => substr( sanitize_key( $type ), 0, 20 ),
			'source'     => isset( $data['source'] ) ? substr( sanitize_key( $data['source'] ), 0, 32 ) : '',
			'object_id'  => isset( $data['object_id'] ) ? absint( $data['object_id'] ) : 0,
			'user_id'    => isset( $data['user_id'] ) ? absint( $data['user_id'] ) : get_current_user_id(),
			'size'       => isset( $data['size'] ) ? absint( $data['size'] ) : 0,
			'detail'     => isset( $data['detail'] ) ? mb_substr( sanitize_text_field( (string) $data['detail'] ), 0, 190 ) : '',
		);

		/**
		 * Filter an analytics row before it is stored. Return false to skip it.
		 *
		 * @since 1.7.0
		 * @param array|false $row Row.
		 */
		$row = apply_filters( 'pgfw_analytics_record', $row );
		if ( ! is_array( $row ) || '' === $row['type'] ) {
			return 0;
		}
		self::maybe_install();
		$wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Document event (pgfw_after_generate / download / email).
	 *
	 * @param string $type  generate, download or email.
	 * @param array  $event Event from PGFW_Events::event().
	 * @return void
	 */
	public static function on_document_event( $type, $event ) {
		if ( ! is_array( $event ) ) {
			return;
		}
		$path = isset( $event['path'] ) ? (string) $event['path'] : '';
		if ( 'generate' === $type && '' !== $path && ! empty( $event['object_id'] ) ) {
			self::$paths[ $path ] = (int) $event['object_id'];
		}
		if ( 'email' === $type && empty( $event['object_id'] ) && '' !== $path ) {
			$event['object_id'] = self::object_of_file( $path );
		}
		$ids = isset( $event['extra']['post_ids'] ) && is_array( $event['extra']['post_ids'] ) ? array_map( 'absint', $event['extra']['post_ids'] ) : array( isset( $event['object_id'] ) ? (int) $event['object_id'] : 0 );
		foreach ( array_slice( array_unique( $ids ), 0, 200 ) as $object_id ) {
			self::record(
				$type,
				array(
					'source'    => isset( $event['source'] ) ? $event['source'] : '',
					'object_id' => $object_id,
					'user_id'   => isset( $event['user_id'] ) ? (int) $event['user_id'] : get_current_user_id(),
					'size'      => isset( $event['size'] ) ? (int) $event['size'] : 0,
					'detail'    => isset( $event['filename'] ) ? $event['filename'] : '',
				)
			);
		}
	}

	/**
	 * Post a generated file belongs to (this request, else the generated files table).
	 *
	 * @param string $path File path.
	 * @return int
	 */
	public static function object_of_file( $path ) {
		global $wpdb;
		if ( isset( self::$paths[ $path ] ) ) {
			return self::$paths[ $path ];
		}
		if ( ! class_exists( 'PGFW_Generated_Files' ) ) {
			return 0;
		}
		$table = PGFW_Generated_Files::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM {$table} WHERE path = %s ORDER BY id DESC LIMIT 1", $path ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Flipbook view (reads are kept in the flipbook's own statistics).
	 *
	 * @param int    $post_id Flipbook ID.
	 * @param string $event   view or read.
	 * @return void
	 */
	public static function on_flipbook( $post_id, $event ) {
		if ( 'view' === $event ) {
			self::record(
				'view',
				array(
					'source'    => 'flipbook',
					'object_id' => $post_id,
				)
			);
		}
	}

	/**
	 * Lead captured.
	 *
	 * @param int    $lead_id   Lead ID.
	 * @param string $source    Source.
	 * @param int    $object_id Post ID.
	 * @return void
	 */
	public static function on_lead( $lead_id, $source, $object_id ) {
		self::record(
			'lead',
			array(
				'source'    => $source,
				'object_id' => $object_id,
				'detail'    => 'lead #' . (int) $lead_id,
			)
		);
	}

	/**
	 * Delete rows older than the retention period.
	 *
	 * @return int Rows deleted.
	 */
	public static function purge() {
		global $wpdb;
		/**
		 * Filter how many days of analytics are kept (0 keeps everything).
		 *
		 * @since 1.7.0
		 * @param int $days Days. Default 365.
		 */
		$days = (int) apply_filters( 'pgfw_analytics_retention_days', 365 );
		if ( $days <= 0 ) {
			return 0;
		}
		$table = self::table();
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Anonymize a deleted user's rows.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function forget_user( $user_id ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'user_id' => 0 ), array( 'user_id' => (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ------------------------------------------------------------------ Reports */

	/**
	 * Normalize a date range (GMT days, inclusive).
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array from, to (Y-m-d), start, end (Y-m-d H:i:s), days.
	 */
	public static function range( $from, $to ) {
		$valid = function ( $date ) {
			return is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && strtotime( $date . ' 00:00:00 UTC' );
		};
		$to   = $valid( $to ) ? $to : gmdate( 'Y-m-d' );
		$from = $valid( $from ) ? $from : gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - 29 * DAY_IN_SECONDS );
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
		$days = (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
		if ( $days > 731 ) {
			$from = gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - 730 * DAY_IN_SECONDS );
			$days = 731;
		}
		return array(
			'from'  => $from,
			'to'    => $to,
			'start' => $from . ' 00:00:00',
			'end'   => $to . ' 23:59:59',
			'days'  => $days,
		);
	}

	/**
	 * Whether the AI usage log is available.
	 *
	 * @return bool
	 */
	private static function has_ai() {
		return class_exists( 'PGFW_AI_Log' );
	}

	/**
	 * Totals per type, plus AI requests, tokens and cost.
	 *
	 * @param array $range From range().
	 * @return array type => count, ai_requests, ai_tokens, ai_cost, bytes.
	 */
	public static function totals( array $range ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT type, COUNT(*) AS n, SUM(size) AS bytes FROM {$table} WHERE created_at BETWEEN %s AND %s GROUP BY type", $range['start'], $range['end'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array_fill_keys( self::TYPES, 0 );
		$bytes = 0;
		foreach ( $rows as $row ) {
			$out[ $row['type'] ] = (int) $row['n'];
			$bytes              += 'generate' === $row['type'] ? (int) $row['bytes'] : 0;
		}
		$out['bytes']       = $bytes;
		$out['ai_requests'] = 0;
		$out['ai_tokens']   = 0;
		$out['ai_cost']     = 0.0;
		if ( self::has_ai() ) {
			PGFW_AI_Log::maybe_install();
			$ai                 = PGFW_AI_Log::table();
			$row                = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(input_tokens + output_tokens) AS tokens, SUM(cost) AS cost FROM {$ai} WHERE created_at BETWEEN %s AND %s", $range['start'], $range['end'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out['ai_requests'] = (int) $row['n'];
			$out['ai_tokens']   = (int) $row['tokens'];
			$out['ai_cost']     = (float) $row['cost'];
		}
		return $out;
	}

	/**
	 * Count per day for one metric (every day of the range present).
	 *
	 * @param array  $range  From range().
	 * @param string $metric A type or "ai".
	 * @return array Y-m-d => count.
	 */
	public static function daily( array $range, $metric ) {
		global $wpdb;
		$map = array();
		for ( $i = 0; $i < $range['days']; $i++ ) {
			$map[ gmdate( 'Y-m-d', strtotime( $range['from'] . ' 00:00:00 UTC' ) + $i * DAY_IN_SECONDS ) ] = 0;
		}
		if ( 'ai' === $metric ) {
			if ( ! self::has_ai() ) {
				return $map;
			}
			PGFW_AI_Log::maybe_install();
			$table = PGFW_AI_Log::table();
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) AS d, COUNT(*) AS n FROM {$table} WHERE created_at BETWEEN %s AND %s GROUP BY DATE(created_at)", $range['start'], $range['end'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			self::maybe_install();
			$table = self::table();
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) AS d, COUNT(*) AS n FROM {$table} WHERE type = %s AND created_at BETWEEN %s AND %s GROUP BY DATE(created_at)", $metric, $range['start'], $range['end'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		foreach ( $rows as $row ) {
			if ( isset( $map[ $row['d'] ] ) ) {
				$map[ $row['d'] ] = (int) $row['n'];
			}
		}
		return $map;
	}

	/**
	 * Counts grouped by post or by user.
	 *
	 * @param array  $range From range().
	 * @param string $by    object_id or user_id.
	 * @param int    $limit Most rows (0 = all).
	 * @return array[] id, label, generate, download, email, view, lead, ai, ai_tokens, ai_cost, total.
	 */
	public static function breakdown( array $range, $by = 'object_id', $limit = 20 ) {
		global $wpdb;
		$by = 'user_id' === $by ? 'user_id' : 'object_id';
		self::maybe_install();
		$table = self::table();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$by} AS id, type, COUNT(*) AS n FROM {$table} WHERE created_at BETWEEN %s AND %s GROUP BY {$by}, type", $range['start'], $range['end'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$empty = array_fill_keys( self::TYPES, 0 ) + array(
			'ai'        => 0,
			'ai_tokens' => 0,
			'ai_cost'   => 0.0,
		);
		$out   = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $empty;
			}
			if ( isset( $out[ $id ][ $row['type'] ] ) ) {
				$out[ $id ][ $row['type'] ] = (int) $row['n'];
			}
		}
		if ( self::has_ai() ) {
			PGFW_AI_Log::maybe_install();
			$ai   = PGFW_AI_Log::table();
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$by} AS id, COUNT(*) AS n, SUM(input_tokens + output_tokens) AS tokens, SUM(cost) AS cost FROM {$ai} WHERE created_at BETWEEN %s AND %s GROUP BY {$by}", $range['start'], $range['end'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = $empty;
				}
				$out[ $id ]['ai']        = (int) $row['n'];
				$out[ $id ]['ai_tokens'] = (int) $row['tokens'];
				$out[ $id ]['ai_cost']   = (float) $row['cost'];
			}
		}
		$list = array();
		foreach ( $out as $id => $counts ) {
			$counts['id']    = $id;
			$counts['label'] = self::label( $by, $id );
			$counts['total'] = array_sum( array_intersect_key( $counts, array_flip( self::TYPES ) ) ) + $counts['ai'];
			$list[]          = $counts;
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $b['total'] !== $a['total'] ? $b['total'] <=> $a['total'] : $a['id'] <=> $b['id'];
			}
		);
		return $limit > 0 ? array_slice( $list, 0, $limit ) : $list;
	}

	/**
	 * Name of a post or user.
	 *
	 * @param string $by object_id or user_id.
	 * @param int    $id ID.
	 * @return string
	 */
	public static function label( $by, $id ) {
		if ( 'user_id' === $by ) {
			if ( ! $id ) {
				return __( 'Guests', 'pdf-generator-for-wp' );
			}
			$user = get_userdata( $id );
			/* translators: %d: user ID */
			return $user ? $user->display_name : sprintf( __( 'Deleted user #%d', 'pdf-generator-for-wp' ), $id );
		}
		if ( ! $id ) {
			return __( 'Not tied to a post (catalog, forms, bulk)', 'pdf-generator-for-wp' );
		}
		$title = get_the_title( $id );
		/* translators: %d: post ID */
		return '' !== $title ? $title : sprintf( __( '#%d (no title)', 'pdf-generator-for-wp' ), $id );
	}

	/**
	 * Raw rows of a range (CSV export).
	 *
	 * @param array $range  From range().
	 * @param int   $limit  Limit.
	 * @param int   $offset Offset.
	 * @return array[]
	 */
	public static function rows( array $range, $limit = 500, $offset = 0 ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, type, source, object_id, user_id, size, detail FROM {$table} WHERE created_at BETWEEN %s AND %s ORDER BY id ASC LIMIT %d OFFSET %d", $range['start'], $range['end'], $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * CSV of a report.
	 *
	 * @param string $report posts, users or activity.
	 * @param array  $range  From range().
	 * @return string
	 */
	public static function csv( $report, array $range ) {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$put    = function ( array $line ) use ( $handle ) {
			foreach ( $line as $i => $value ) {
				$value      = (string) $value;
				$line[ $i ] = preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
			}
			fputcsv( $handle, $line );
		};
		if ( 'activity' === $report ) {
			$put( array( 'id', 'created_at_gmt', 'type', 'source', 'object_id', 'object', 'user_id', 'user', 'size', 'detail' ) );
			$offset = 0;
			do {
				$rows = self::rows( $range, 500, $offset );
				foreach ( $rows as $row ) {
					$put( array( $row['id'], $row['created_at'], $row['type'], $row['source'], $row['object_id'], self::label( 'object_id', (int) $row['object_id'] ), $row['user_id'], self::label( 'user_id', (int) $row['user_id'] ), $row['size'], $row['detail'] ) );
				}
				$offset += 500;
				$more    = 500 === count( $rows );
			} while ( $more );
		} else {
			$by = 'users' === $report ? 'user_id' : 'object_id';
			$put( array_merge( array( 'user_id' === $by ? 'user_id' : 'post_id', 'user_id' === $by ? 'user' : 'post' ), self::TYPES, array( 'ai_requests', 'ai_tokens', 'ai_cost_usd', 'total' ) ) );
			foreach ( self::breakdown( $range, $by, 0 ) as $row ) {
				$line = array( $row['id'], $row['label'] );
				foreach ( self::TYPES as $type ) {
					$line[] = $row[ $type ];
				}
				$put( array_merge( $line, array( $row['ai'], $row['ai_tokens'], number_format( $row['ai_cost'], 6, '.', '' ), $row['total'] ) ) );
			}
		}
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $csv;
	}
}
