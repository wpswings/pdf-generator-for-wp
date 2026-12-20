<?php
/**
 * Analytics dashboard tab and CSV export.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/analytics
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin: PDF Generator > Analytics.
 */
class PGFW_Analytics_Admin {

	/**
	 * Tab slug.
	 */
	const TAB = 'pdf-generator-for-wp-analytics';

	/**
	 * Export action.
	 */
	const EXPORT = 'pgfw_analytics_export';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'Analytics', 'pdf-generator-for-wp' ),
			'name'  => self::TAB,
		);
		return $tabs;
	}

	/**
	 * Point the dashboard at our view.
	 *
	 * @param string $file Resolved file.
	 * @param string $path Requested relative path.
	 * @return string
	 */
	public static function tab_view( $file, $path ) {
		if ( 'admin/partials/' . self::TAB . '.php' === $path ) {
			return __DIR__ . '/views/dashboard.php';
		}
		return $file;
	}

	/**
	 * Who may see analytics.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filter the capability needed to see analytics and export them.
		 *
		 * @since 1.7.0
		 * @param string $capability Capability.
		 */
		return (string) apply_filters( 'pgfw_analytics_capability', 'manage_options' );
	}

	/**
	 * Range from the request (preset days or from/to).
	 *
	 * @param array $input Request data.
	 * @return array From PGFW_Analytics::range(), plus preset.
	 */
	public static function request_range( array $input ) {
		$preset = isset( $input['range'] ) ? sanitize_key( $input['range'] ) : '30';
		if ( 'custom' === $preset ) {
			$range = PGFW_Analytics::range( isset( $input['from'] ) ? sanitize_text_field( $input['from'] ) : '', isset( $input['to'] ) ? sanitize_text_field( $input['to'] ) : '' );
		} else {
			$days   = in_array( $preset, array( '7', '30', '90', '365' ), true ) ? (int) $preset : 30;
			$preset = (string) $days;
			$range  = PGFW_Analytics::range( gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) );
		}
		$range['preset'] = $preset;
		return $range;
	}

	/**
	 * Tab URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function tab_url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page'     => 'pdf_generator_for_wp_menu',
					'pgfw_tab' => self::TAB,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Export URL.
	 *
	 * @param string $report posts, users or activity.
	 * @param array  $range  Range.
	 * @return string
	 */
	public static function export_url( $report, array $range ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::EXPORT,
					'report' => $report,
					'range'  => 'custom',
					'from'   => $range['from'],
					'to'     => $range['to'],
				),
				admin_url( 'admin-post.php' )
			),
			self::EXPORT
		);
	}

	/**
	 * CSV download.
	 *
	 * @return void
	 */
	public static function export() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'pdf-generator-for-wp' ), 403 );
		}
		check_admin_referer( self::EXPORT );
		$report = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : 'posts';
		$report = in_array( $report, array( 'posts', 'users', 'activity' ), true ) ? $report : 'posts';
		$range  = self::request_range( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in request_range().
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="pdf-analytics-' . $report . '-' . $range['from'] . '-to-' . $range['to'] . '.csv"' );
		echo PGFW_Analytics::csv( $report, $range ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		if ( ! defined( 'PGFW_ANALYTICS_NO_EXIT' ) ) {
			exit;
		}
	}

	/**
	 * Inline SVG bar chart of a daily series (native tooltips on each bar).
	 *
	 * @param array  $series Y-m-d => count.
	 * @param string $label  Metric label.
	 * @return string
	 */
	public static function chart( array $series, $label ) {
		$width  = 900;
		$height = 220;
		$left   = 40;
		$bottom = 24;
		$top    = 10;
		$plot_h = $height - $bottom - $top;
		$count  = max( 1, count( $series ) );
		$max    = max( 1, max( $series ? $series : array( 0 ) ) );
		$step   = self::nice_step( $max );
		$axis   = (int) ( ceil( $max / $step ) * $step );
		$slot   = ( $width - $left ) / $count;
		$bar    = max( 1, $slot - 2 );
		$svg    = '<svg class="pgfw-an-chart" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="' . esc_attr( $label ) . '" preserveAspectRatio="none">';
		for ( $v = 0; $v <= $axis; $v += $step ) {
			$y    = $top + $plot_h - ( $v / $axis ) * $plot_h;
			$svg .= '<line x1="' . $left . '" x2="' . $width . '" y1="' . round( $y, 1 ) . '" y2="' . round( $y, 1 ) . '" class="pgfw-an-grid"/>';
			$svg .= '<text x="' . ( $left - 6 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" class="pgfw-an-tick">' . esc_html( number_format_i18n( $v ) ) . '</text>';
		}
		$i     = 0;
		$every = max( 1, (int) ceil( $count / 8 ) );
		foreach ( $series as $day => $value ) {
			$x = $left + $i * $slot + 1;
			$h = $value > 0 ? max( 2, ( $value / $axis ) * $plot_h ) : 0;
			$y = $top + $plot_h - $h;
			/* translators: 1: date, 2: count, 3: metric */
			$tip = sprintf( __( '%1$s: %2$s %3$s', 'pdf-generator-for-wp' ), wp_date( get_option( 'date_format' ), strtotime( $day . ' 12:00:00 UTC' ) ), number_format_i18n( $value ), $label );
			// Hit area covers the whole slot, bigger than the bar.
			$svg .= '<g class="pgfw-an-bar"><title>' . esc_html( $tip ) . '</title><rect x="' . round( $x - 1, 1 ) . '" y="' . $top . '" width="' . round( $slot, 1 ) . '" height="' . $plot_h . '" class="pgfw-an-hit"/>';
			if ( $h > 0 ) {
				$r    = min( 4, $bar / 2, $h );
				$svg .= '<path d="' . self::bar_path( $x, $y, $bar, $h, $r ) . '" class="pgfw-an-mark"/>';
			}
			$svg .= '</g>';
			if ( 0 === $i % $every ) {
				$svg .= '<text x="' . round( $x + $bar / 2, 1 ) . '" y="' . ( $height - 6 ) . '" text-anchor="middle" class="pgfw-an-tick">' . esc_html( wp_date( 'M j', strtotime( $day . ' 12:00:00 UTC' ) ) ) . '</text>';
			}
			++$i;
		}
		$svg .= '<line x1="' . $left . '" x2="' . $width . '" y1="' . ( $top + $plot_h ) . '" y2="' . ( $top + $plot_h ) . '" class="pgfw-an-axis"/></svg>';
		return $svg;
	}

	/**
	 * Bar with rounded top corners, anchored to the baseline.
	 *
	 * @param float $x X.
	 * @param float $y Top.
	 * @param float $w Width.
	 * @param float $h Height.
	 * @param float $r Radius.
	 * @return string
	 */
	private static function bar_path( $x, $y, $w, $h, $r ) {
		$f = function ( $n ) {
			return round( $n, 2 );
		};
		return 'M' . $f( $x ) . ' ' . $f( $y + $h ) . 'V' . $f( $y + $r ) . 'Q' . $f( $x ) . ' ' . $f( $y ) . ' ' . $f( $x + $r ) . ' ' . $f( $y ) . 'H' . $f( $x + $w - $r ) . 'Q' . $f( $x + $w ) . ' ' . $f( $y ) . ' ' . $f( $x + $w ) . ' ' . $f( $y + $r ) . 'V' . $f( $y + $h ) . 'Z';
	}

	/**
	 * Axis step: 1, 2 or 5 times a power of ten, about four gridlines.
	 *
	 * @param int $max Largest value.
	 * @return int
	 */
	public static function nice_step( $max ) {
		$raw   = max( 1, $max / 4 );
		$power = pow( 10, floor( log10( $raw ) ) );
		foreach ( array( 1, 2, 5, 10 ) as $m ) {
			if ( $m * $power >= $raw ) {
				return (int) max( 1, $m * $power );
			}
		}
		return (int) ( 10 * $power );
	}
}
