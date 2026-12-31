<?php
/**
 * Sequential invoice numbering (HPOS-safe).
 *
 * - Number = prefix + zero-padded counter + suffix. Prefix/suffix accept {Y}, {y}, {m}, {d}
 *   (invoice date).
 * - The counter is incremented atomically in the database, so two orders paid at the
 *   same moment never get the same number.
 * - Yearly reset: when a renew month/date is set, the counter restarts at 1 on the first
 *   invoice on/after that date each year (no cron needed).
 * - Stored on the order through the WooCommerce CRUD API, so it works with HPOS and
 *   with posts storage.
 *
 * Settings: PDF Generator > Invoice page settings > Invoice Number / Invoice Number Renew Date.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoice numbers.
 */
class PGFW_Woo_Document_Number {

	const COUNTER_OPTION = 'wpg_current_invoice_id';
	const PERIOD_OPTION  = 'wpg_invoice_number_period';
	const META_NUMBER    = 'wpg_order_invoice_id';
	const META_SEQUENCE  = '_wpg_invoice_sequence';
	const META_DATE      = '_wpg_invoice_date';

	/**
	 * Invoice number of an order; assigns the next one if the order has none.
	 *
	 * @param WC_Order|int $order Order or ID.
	 * @return string Empty string for an invalid order.
	 */
	public static function get( $order ) {
		$order = is_numeric( $order ) ? wc_get_order( (int) $order ) : $order;
		if ( ! $order instanceof WC_Order ) {
			return '';
		}
		$number = (string) $order->get_meta( self::META_NUMBER, true );
		if ( '' !== $number ) {
			return $number;
		}
		return self::assign( $order );
	}

	/**
	 * Whether the order already has an invoice number.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function has( $order ) {
		return $order instanceof WC_Order && '' !== (string) $order->get_meta( self::META_NUMBER, true );
	}

	/**
	 * Invoice number to print on a document. Only an invoice takes a new number; other documents show
	 * the number of an invoice that already exists, or nothing.
	 *
	 * @param WC_Order|int $order Order or order ID.
	 * @param string       $type  Document type.
	 * @return string
	 */
	public static function for_document( $order, $type ) {
		if ( 'invoice' === $type ) {
			return (string) self::get( $order );
		}
		$order = is_numeric( $order ) ? wc_get_order( (int) $order ) : $order;
		return $order instanceof WC_Order ? (string) $order->get_meta( self::META_NUMBER, true ) : '';
	}

	/**
	 * Invoice date (timestamp) of an order, 0 if none.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	public static function get_date( $order ) {
		return $order instanceof WC_Order ? (int) $order->get_meta( self::META_DATE, true ) : 0;
	}

	/**
	 * Assign the next number to an order and save it.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function assign( WC_Order $order ) {
		$now      = time();
		$sequence = self::next_sequence( $now );
		$number   = self::format( $sequence, $now );

		/**
		 * Filter a newly assigned invoice number.
		 *
		 * @param string   $number   Formatted number.
		 * @param int      $sequence Counter value.
		 * @param WC_Order $order    Order.
		 */
		$number = (string) apply_filters( 'pgfw_invoice_number', $number, $sequence, $order );

		$order->update_meta_data( self::META_NUMBER, $number );
		$order->update_meta_data( self::META_SEQUENCE, $sequence );
		$order->update_meta_data( self::META_DATE, $now );
		$order->save_meta_data();

		return $number;
	}

	/**
	 * Format a counter value with prefix, padding and suffix.
	 *
	 * @param int $sequence  Counter value.
	 * @param int $timestamp Invoice date.
	 * @return string
	 */
	public static function format( $sequence, $timestamp = 0 ) {
		$timestamp = $timestamp ? $timestamp : time();
		$digits    = absint( get_option( 'wpg_invoice_number_digit' ) );
		$digits    = $digits ? min( $digits, 11 ) : 4;
		$prefix    = self::replace_placeholders( (string) get_option( 'wpg_invoice_number_prefix', '' ), $timestamp );
		$suffix    = self::replace_placeholders( (string) get_option( 'wpg_invoice_number_suffix', '' ), $timestamp );

		return $prefix . str_pad( (string) absint( $sequence ), $digits, '0', STR_PAD_LEFT ) . $suffix;
	}

	/**
	 * Replace {Y}, {y}, {m}, {d} with the invoice date (site timezone).
	 *
	 * @param string $text      Prefix or suffix.
	 * @param int    $timestamp Timestamp.
	 * @return string
	 */
	public static function replace_placeholders( $text, $timestamp ) {
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		return strtr(
			$text,
			array(
				'{Y}' => wp_date( 'Y', $timestamp ),
				'{y}' => wp_date( 'y', $timestamp ),
				'{m}' => wp_date( 'm', $timestamp ),
				'{d}' => wp_date( 'd', $timestamp ),
			)
		);
	}

	/**
	 * Start date (Y-m-d) of the numbering period that contains $timestamp, or '' when
	 * numbering never resets.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	public static function get_period_start( $timestamp ) {
		$month = get_option( 'wpg_invoice_number_renew_month' );
		if ( '' === (string) $month || 'never' === $month || ! absint( $month ) ) {
			return '';
		}
		$month = min( 12, absint( $month ) );
		$day   = max( 1, absint( get_option( 'wpg_invoice_number_renew_date', 1 ) ) );
		$year  = (int) wp_date( 'Y', $timestamp );
		$today = wp_date( 'Y-m-d', $timestamp );

		$start = self::make_date( $year, $month, $day );
		if ( $start > $today ) {
			$start = self::make_date( $year - 1, $month, $day );
		}
		return $start;
	}

	/**
	 * Y-m-d, clamping the day to the month length (e.g. 31 Feb -> 28/29 Feb).
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @param int $day   Day.
	 * @return string
	 */
	private static function make_date( $year, $month, $day ) {
		$last = (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) );
		return sprintf( '%04d-%02d-%02d', $year, $month, min( $day, $last ) );
	}

	/**
	 * Atomically increment the counter (resetting it first when a new period started).
	 *
	 * @param int $timestamp Invoice date.
	 * @return int
	 */
	public static function next_sequence( $timestamp ) {
		add_option( self::COUNTER_OPTION, 0, '', false );
		self::maybe_start_new_period( $timestamp );

		return self::increment( self::COUNTER_OPTION );
	}

	/**
	 * Atomically increment a numeric option and return the new value.
	 *
	 * @param string $option Option name.
	 * @return int
	 */
	public static function increment( $option ) {
		global $wpdb;

		add_option( $option, 0, '', false );
		// Read-and-increment in one statement: LAST_INSERT_ID( expr ) returns this connection's value.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( CAST( option_value AS UNSIGNED ) + 1 ) WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$value = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		self::flush_option_cache( $option );
		return max( 1, $value );
	}

	/**
	 * Reset the counter when the current numbering period differs from the stored one.
	 * Only the request that wins the conditional UPDATE performs the reset.
	 *
	 * @param int $timestamp Timestamp.
	 * @return void
	 */
	private static function maybe_start_new_period( $timestamp ) {
		global $wpdb;

		$period = self::get_period_start( $timestamp );
		if ( ! add_option( self::PERIOD_OPTION, $period, '', false ) ) {
			$stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PERIOD_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $stored === $period || ( '' !== $period && '' !== $stored && $period < $stored ) ) {
				return; // Same period, or the reset date was moved: never go back to an earlier period.
			}
			$won = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $period, self::PERIOD_OPTION, $stored ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::flush_option_cache( self::PERIOD_OPTION );
			// A new period after a "never" setting (stored '') keeps counting; only a real period change resets.
			if ( ! $won || '' === $period || '' === $stored || ! self::is_next_period( $stored, $period ) ) {
				return;
			}
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = '0' WHERE option_name = %s", self::COUNTER_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::flush_option_cache( self::COUNTER_OPTION );
			/**
			 * Fires when invoice numbering restarts for a new period.
			 *
			 * @param string $period New period start (Y-m-d).
			 * @param string $stored Previous period start.
			 */
			do_action( 'pgfw_invoice_number_reset', $period, $stored );
		}
	}

	/**
	 * Whether a later period really follows the stored one, instead of being the result of a changed reset date.
	 *
	 * With an unchanged date every later period is a new one. After a change the counter goes on until the
	 * stored period has lasted a full year, so numbers of the current year are not issued twice.
	 *
	 * @param string $stored Stored period start (Y-m-d).
	 * @param string $period New period start (Y-m-d).
	 * @return bool
	 */
	private static function is_next_period( $stored, $period ) {
		list( $year, $month, $day ) = array_map( 'absint', explode( '-', $stored ) );
		$expected                   = self::make_date(
			$year,
			min( 12, max( 1, absint( get_option( 'wpg_invoice_number_renew_month' ) ) ) ),
			max( 1, absint( get_option( 'wpg_invoice_number_renew_date', 1 ) ) )
		);
		return $expected === $stored || $period >= self::make_date( $year + 1, $month, $day );
	}

	/**
	 * Drop an option from the object cache after a direct query.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	private static function flush_option_cache( $option ) {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$alloptions = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $alloptions ) && isset( $alloptions[ $option ] ) ) {
			unset( $alloptions[ $option ] );
			wp_cache_set( 'alloptions', $alloptions, 'options' );
		}
	}
}
