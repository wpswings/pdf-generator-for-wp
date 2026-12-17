<?php
/**
 * {{date.*}} resolver. Use |format:<php date format> to change the output.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Smart_Tag_Resolver_Date.
 */
class PGFW_Smart_Tag_Resolver_Date implements PGFW_Smart_Tag_Resolver {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'date';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'today'     => __( 'Today (site date format)', 'pdf-generator-for-wp' ),
			'now'       => __( 'Date and time now', 'pdf-generator-for-wp' ),
			'time'      => __( 'Time now', 'pdf-generator-for-wp' ),
			'year'      => __( 'Current year', 'pdf-generator-for-wp' ),
			'month'     => __( 'Current month name', 'pdf-generator-for-wp' ),
			'day'       => __( 'Day of the month', 'pdf-generator-for-wp' ),
			'timestamp' => __( 'Unix timestamp (use with |format)', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve. A context "now" timestamp makes output deterministic.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return string|int|null
	 */
	public function resolve( $key, array $context ) {
		$now = isset( $context['now'] ) ? (int) $context['now'] : time();
		switch ( $key ) {
			case 'today':
				return wp_date( get_option( 'date_format' ), $now );
			case 'now':
				return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $now );
			case 'time':
				return wp_date( get_option( 'time_format' ), $now );
			case 'year':
				return wp_date( 'Y', $now );
			case 'month':
				return wp_date( 'F', $now );
			case 'day':
				return wp_date( 'j', $now );
			case 'timestamp':
				return $now;
		}
		return null;
	}

	/**
	 * Never HTML.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		return false;
	}
}
