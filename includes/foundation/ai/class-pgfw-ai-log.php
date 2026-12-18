<?php
/**
 * AI usage and cost log.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row per AI request (successful, served from cache, or failed).
 */
class PGFW_AI_Log {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Schema version option.
	 */
	const DB_VERSION_OPTION = 'pgfw_ai_log_db_version';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
		add_action( 'pgfw_ai_request_completed', array( __CLASS__, 'on_completed' ), 10, 2 );
		add_action( 'pgfw_ai_cache_hit', array( __CLASS__, 'on_cache_hit' ), 10, 2 );
		add_action( 'pgfw_ai_request_failed', array( __CLASS__, 'on_failed' ), 10, 2 );
		add_action( 'pgfw_purge_expired_files', array( __CLASS__, 'purge' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pgfw_ai_log';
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
			feature varchar(40) NOT NULL DEFAULT '',
			provider varchar(20) NOT NULL DEFAULT '',
			model varchar(100) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'ok',
			input_tokens int(10) unsigned NOT NULL DEFAULT 0,
			output_tokens int(10) unsigned NOT NULL DEFAULT 0,
			cost decimal(12,6) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_type varchar(32) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			error varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY feature (feature)
		) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Estimated prices in USD per million tokens [ input, output ].
	 *
	 * @return array
	 */
	public static function prices() {
		/**
		 * Filter the estimated model prices (USD per 1M tokens: [ input, output ]).
		 *
		 * @since 1.7.0
		 * @param array $prices model => [ input, output ].
		 */
		return (array) apply_filters(
			'pgfw_ai_prices',
			array(
				'claude-opus-5-5'   => array( 4.00, 20.00 ),
				'claude-sonnet-5-5' => array( 2.00, 10.00 ),
				'claude-haiku-5-5'  => array( 0.10, 0.50 ),
				'gpt-5'             => array( 1.25, 10.00 ),
				'gpt-5-mini'        => array( 0.25, 2.00 ),
				'gpt-4.1-mini'      => array( 0.40, 1.60 ),
				'gemini-2.5-pro'    => array( 1.25, 10.00 ),
				'gemini-2.5-flash'  => array( 0.30, 2.50 ),
			)
		);
	}

	/**
	 * Estimated cost of one call (0 when the model has no known price).
	 *
	 * @param string $model  Model (dated variants match their base ID).
	 * @param int    $input  Input tokens.
	 * @param int    $output Output tokens.
	 * @return float
	 */
	public static function cost( $model, $input, $output ) {
		$prices = self::prices();
		$price  = null;
		foreach ( $prices as $id => $pair ) {
			if ( (string) $model === $id || 0 === strpos( (string) $model, $id . '-' ) ) {
				if ( null === $price || strlen( $id ) > strlen( $price[0] ) ) {
					$price = array( $id, $pair );
				}
			}
		}
		if ( null === $price ) {
			return 0.0;
		}
		return round( ( $input * (float) $price[1][0] + $output * (float) $price[1][1] ) / 1000000, 6 );
	}

	/**
	 * Insert a row.
	 *
	 * @param array $row Columns.
	 * @return int
	 */
	public static function add( array $row ) {
		global $wpdb;
		self::maybe_install();
		$row = array(
			'created_at'    => current_time( 'mysql', true ),
			'feature'       => substr( sanitize_key( isset( $row['feature'] ) ? $row['feature'] : '' ), 0, 40 ),
			'provider'      => substr( sanitize_key( isset( $row['provider'] ) ? $row['provider'] : '' ), 0, 20 ),
			'model'         => substr( sanitize_text_field( isset( $row['model'] ) ? (string) $row['model'] : '' ), 0, 100 ),
			'status'        => isset( $row['status'] ) && in_array( $row['status'], array( 'ok', 'cached', 'error' ), true ) ? $row['status'] : 'ok',
			'input_tokens'  => max( 0, (int) ( isset( $row['input_tokens'] ) ? $row['input_tokens'] : 0 ) ),
			'output_tokens' => max( 0, (int) ( isset( $row['output_tokens'] ) ? $row['output_tokens'] : 0 ) ),
			'cost'          => isset( $row['cost'] ) ? (float) $row['cost'] : 0.0,
			'user_id'       => get_current_user_id(),
			'object_type'   => substr( sanitize_key( isset( $row['object_type'] ) ? $row['object_type'] : '' ), 0, 32 ),
			'object_id'     => max( 0, (int) ( isset( $row['object_id'] ) ? $row['object_id'] : 0 ) ),
			'error'         => substr( sanitize_text_field( isset( $row['error'] ) ? (string) $row['error'] : '' ), 0, 255 ),
		);
		$wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Log a successful call.
	 *
	 * @param array $result  Result.
	 * @param array $request Request.
	 * @return void
	 */
	public static function on_completed( $result, $request ) {
		self::add(
			array(
				'feature'       => $request['feature'],
				'provider'      => $result['provider'],
				'model'         => $result['model'],
				'input_tokens'  => $result['input_tokens'],
				'output_tokens' => $result['output_tokens'],
				'cost'          => self::cost( $result['model'], (int) $result['input_tokens'], (int) $result['output_tokens'] ),
				'object_type'   => isset( $request['object_type'] ) ? $request['object_type'] : '',
				'object_id'     => isset( $request['object_id'] ) ? $request['object_id'] : 0,
			)
		);
	}

	/**
	 * Log a cache hit (no tokens, no cost).
	 *
	 * @param array $result  Cached result.
	 * @param array $request Request.
	 * @return void
	 */
	public static function on_cache_hit( $result, $request ) {
		self::add(
			array(
				'feature'     => $request['feature'],
				'provider'    => $result['provider'],
				'model'       => $result['model'],
				'status'      => 'cached',
				'object_type' => isset( $request['object_type'] ) ? $request['object_type'] : '',
				'object_id'   => isset( $request['object_id'] ) ? $request['object_id'] : 0,
			)
		);
	}

	/**
	 * Log a failed call.
	 *
	 * @param WP_Error $error   Error.
	 * @param array    $request Request.
	 * @return void
	 */
	public static function on_failed( $error, $request ) {
		$settings = PGFW_AI_Client::settings();
		self::add(
			array(
				'feature'     => isset( $request['feature'] ) ? $request['feature'] : '',
				'provider'    => $settings['provider'],
				'model'       => PGFW_AI_Client::model( $settings ),
				'status'      => 'error',
				'object_type' => isset( $request['object_type'] ) ? $request['object_type'] : '',
				'object_id'   => isset( $request['object_id'] ) ? $request['object_id'] : 0,
				'error'       => $error->get_error_message(),
			)
		);
	}

	/**
	 * Totals since a GMT date.
	 *
	 * @param string $since Y-m-d H:i:s GMT.
	 * @return array requests, ok, cached, errors, input, output, cost.
	 */
	public static function totals( $since ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS requests, SUM(status='ok') AS ok, SUM(status='cached') AS cached, SUM(status='error') AS errors, SUM(input_tokens) AS input, SUM(output_tokens) AS output, SUM(cost) AS cost FROM {$table} WHERE created_at >= %s", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( array( 'requests', 'ok', 'cached', 'errors', 'input', 'output' ) as $k ) {
			$out[ $k ] = (int) ( isset( $row[ $k ] ) ? $row[ $k ] : 0 );
		}
		$out['cost'] = (float) ( isset( $row['cost'] ) ? $row['cost'] : 0 );
		return $out;
	}

	/**
	 * Per-feature totals since a GMT date.
	 *
	 * @param string $since Y-m-d H:i:s GMT.
	 * @return array
	 */
	public static function by_feature( $since ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT feature, COUNT(*) AS requests, SUM(status='cached') AS cached, SUM(status='error') AS errors, SUM(input_tokens + output_tokens) AS tokens, SUM(cost) AS cost FROM {$table} WHERE created_at >= %s GROUP BY feature ORDER BY tokens DESC", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Tokens per day for the last N days (oldest first, every day present).
	 *
	 * @param int $days Days.
	 * @return array Y-m-d => tokens.
	 */
	public static function by_day( $days = 30 ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		$since = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) AS d, SUM(input_tokens + output_tokens) AS tokens FROM {$table} WHERE created_at >= %s GROUP BY DATE(created_at)", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$map   = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$map[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( $rows as $r ) {
			if ( isset( $map[ $r['d'] ] ) ) {
				$map[ $r['d'] ] = (int) $r['tokens'];
			}
		}
		return $map;
	}

	/**
	 * Latest rows.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function recent( $limit = 50 ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Delete rows older than the retention period (daily cron).
	 *
	 * @return int Rows deleted.
	 */
	public static function purge() {
		global $wpdb;
		/**
		 * Filter how many days AI log rows are kept.
		 *
		 * @since 1.7.0
		 * @param int $days Days (default 90).
		 */
		$days  = max( 1, (int) apply_filters( 'pgfw_ai_log_days', 90 ) );
		$table = self::table();
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Delete every row.
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;
		$table = self::table();
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
