<?php
/**
 * Lead storage: {prefix}pgfw_leads table, CSV export and WordPress privacy exporter / eraser.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Leads.
 */
class PGFW_Leads {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Schema version option.
	 */
	const DB_VERSION_OPTION = 'pgfw_leads_db_version';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pgfw_leads';
	}

	/**
	 * Hook the privacy tools.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Create or update the table when needed.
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
			email varchar(190) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			consent tinyint(1) NOT NULL DEFAULT 0,
			consent_text text NULL,
			source varchar(32) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			page_url varchar(2048) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			crm longtext NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY email (email),
			KEY source (source,object_id),
			KEY created_at (created_at)
		) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Store a lead.
	 *
	 * @param array $data email, name, consent, consent_text, source, object_id, page_url, ip, user_id.
	 * @return int Lead ID, 0 on failure.
	 */
	public static function add( array $data ) {
		global $wpdb;
		self::maybe_install();
		$email = sanitize_email( isset( $data['email'] ) ? (string) $data['email'] : '' );
		if ( ! is_email( $email ) ) {
			return 0;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'email'        => strtolower( $email ),
				'name'         => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
				'consent'      => empty( $data['consent'] ) ? 0 : 1,
				'consent_text' => isset( $data['consent_text'] ) ? sanitize_text_field( (string) $data['consent_text'] ) : '',
				'source'       => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : '',
				'object_id'    => isset( $data['object_id'] ) ? absint( $data['object_id'] ) : 0,
				'page_url'     => isset( $data['page_url'] ) ? esc_url_raw( (string) $data['page_url'] ) : '',
				'ip'           => isset( $data['ip'] ) ? substr( (string) $data['ip'], 0, 45 ) : '',
				'user_id'      => isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0,
				'crm'          => '',
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One lead.
	 *
	 * @param int $id Lead ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $row ) {
			$row['crm'] = self::decode_crm( $row['crm'] );
		}
		return $row;
	}

	/**
	 * Save the CRM results of a lead.
	 *
	 * @param int   $id      Lead ID.
	 * @param array $results provider => array( ok, message, time ).
	 * @return void
	 */
	public static function set_crm( $id, array $results ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'crm' => wp_json_encode( $results ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Latest leads.
	 *
	 * @param int $limit  Limit.
	 * @param int $offset Offset.
	 * @return array[]
	 */
	public static function latest( $limit = 50, $offset = 0 ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as &$row ) {
			$row['crm'] = self::decode_crm( $row['crm'] );
		}
		return $rows;
	}

	/**
	 * Number of leads.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Leads of an email address.
	 *
	 * @param string $email Email.
	 * @return array[]
	 */
	public static function by_email( $email ) {
		global $wpdb;
		self::maybe_install();
		$table = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id", strtolower( (string) $email ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * CSV of all leads.
	 *
	 * @return string
	 */
	public static function csv() {
		$columns = array( 'id', 'created_at', 'email', 'name', 'consent', 'consent_text', 'source', 'object_id', 'page_url', 'ip' );
		$handle  = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $handle, $columns );
		$offset = 0;
		do {
			$rows = self::latest( 500, $offset );
			foreach ( $rows as $row ) {
				$line = array();
				foreach ( $columns as $column ) {
					$value = (string) $row[ $column ];
					// Keep spreadsheet apps from running cell content as a formula.
					$line[] = preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
				}
				fputcsv( $handle, $line );
			}
			$offset += 500;
			$more    = 500 === count( $rows );
		} while ( $more );
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $csv;
	}

	/**
	 * Register the privacy exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['pdf-generator-for-wp-leads'] = array(
			'exporter_friendly_name' => __( 'PDF Generator leads', 'pdf-generator-for-wp' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the privacy eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['pdf-generator-for-wp-leads'] = array(
			'eraser_friendly_name' => __( 'PDF Generator leads', 'pdf-generator-for-wp' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Privacy exporter.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export_personal_data( $email, $page = 1 ) {
		$data = array();
		foreach ( self::by_email( $email ) as $row ) {
			$data[] = array(
				'group_id'    => 'pgfw-leads',
				'group_label' => __( 'PDF download leads', 'pdf-generator-for-wp' ),
				'item_id'     => 'pgfw-lead-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Email', 'pdf-generator-for-wp' ),
						'value' => $row['email'],
					),
					array(
						'name'  => __( 'Name', 'pdf-generator-for-wp' ),
						'value' => $row['name'],
					),
					array(
						'name'  => __( 'Consent', 'pdf-generator-for-wp' ),
						'value' => $row['consent'] ? $row['consent_text'] : __( 'No', 'pdf-generator-for-wp' ),
					),
					array(
						'name'  => __( 'Page', 'pdf-generator-for-wp' ),
						'value' => $row['page_url'],
					),
					array(
						'name'  => __( 'IP address', 'pdf-generator-for-wp' ),
						'value' => $row['ip'],
					),
					array(
						'name'  => __( 'Date', 'pdf-generator-for-wp' ),
						'value' => $row['created_at'],
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Privacy eraser: deletes the leads of an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase_personal_data( $email, $page = 1 ) {
		global $wpdb;
		self::maybe_install();
		$removed = (int) $wpdb->delete( self::table(), array( 'email' => strtolower( (string) $email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Decode the CRM column.
	 *
	 * @param string|null $value JSON.
	 * @return array
	 */
	private static function decode_crm( $value ) {
		$decoded = json_decode( (string) $value, true );
		return is_array( $decoded ) ? $decoded : array();
	}
}
