<?php
/**
 * Flipbook tools: text search, lead gate before viewing, view tracking.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/flipbook
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds search, the lead gate and view statistics to the [flipbook] shortcode.
 */
class PGFW_Flipbook_Tools {

	/**
	 * Page text meta (array: PDF page index => text).
	 */
	const TEXT_META = '_fb_page_text';

	/**
	 * Signature of the PDF the text came from.
	 */
	const SIG_META = '_fb_text_sig';

	/**
	 * Statistics meta.
	 */
	const STATS_META = '_fb_stats';

	/**
	 * Days of daily view counts kept.
	 */
	const DAYS = 90;

	/**
	 * Most characters stored per page.
	 */
	const PAGE_CHARS = 20000;

	/**
	 * REST namespace.
	 */
	const NS = 'pgfw/v1';

	/**
	 * Lead form errors of this request (flipbook ID => messages).
	 *
	 * @var array
	 */
	private static $errors = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'shortcode_output' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_lead_form' ) );
		add_action( 'save_post_flipbook', array( __CLASS__, 'index_text' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'manage_flipbook_posts_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_flipbook_posts_custom_column', array( __CLASS__, 'column' ), 20, 2 );
		add_action( 'add_meta_boxes_flipbook', array( __CLASS__, 'metabox' ) );
	}

	/* ------------------------------------------------------------------ Text search */

	/**
	 * Store the text of each page when the flipbook's PDF changes.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return void
	 */
	public static function index_text( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		self::build_text( $post_id );
	}

	/**
	 * Build (or clear) the page text of a flipbook.
	 *
	 * @param int  $post_id Flipbook ID.
	 * @param bool $force   Rebuild even when the PDF did not change.
	 * @return int Pages with text.
	 */
	public static function build_text( $post_id, $force = false ) {
		if ( ! class_exists( 'PGFW_PDF_Index' ) ) {
			return 0;
		}
		$file = PGFW_PDF_Index::source_file( 'flipbook', $post_id );
		if ( is_wp_error( $file ) ) {
			delete_post_meta( $post_id, self::TEXT_META );
			delete_post_meta( $post_id, self::SIG_META );
			return 0;
		}
		$sig = md5( $file . '|' . filesize( $file ) . '|' . filemtime( $file ) );
		if ( ! $force && get_post_meta( $post_id, self::SIG_META, true ) === $sig ) {
			return count( self::page_text( $post_id ) );
		}
		$pages = PGFW_PDF_Index::extract( $file );
		$text  = array();
		if ( ! is_wp_error( $pages ) ) {
			foreach ( array_values( $pages ) as $i => $page ) {
				$page       = trim( preg_replace( '/\s+/u', ' ', (string) $page ) );
				$text[ $i ] = function_exists( 'mb_substr' ) ? mb_substr( $page, 0, self::PAGE_CHARS ) : substr( $page, 0, self::PAGE_CHARS );
			}
		}

		/**
		 * Filter the searchable text of each flipbook page.
		 *
		 * @since 1.7.0
		 * @param string[] $text    PDF page index (0-based) => text.
		 * @param int      $post_id Flipbook ID.
		 */
		$text = (array) apply_filters( 'pgfw_flipbook_page_text', $text, (int) $post_id );
		update_post_meta( $post_id, self::TEXT_META, $text );
		update_post_meta( $post_id, self::SIG_META, $sig );
		return count( array_filter( $text, 'strlen' ) );
	}

	/**
	 * Stored page text.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return string[]
	 */
	public static function page_text( $post_id ) {
		$text = get_post_meta( $post_id, self::TEXT_META, true );
		return is_array( $text ) ? $text : array();
	}

	/**
	 * Flipbook page number of PDF page 1 minus one (the front cover image comes first).
	 *
	 * @param int $post_id Flipbook ID.
	 * @return int
	 */
	public static function page_offset( $post_id ) {
		return ( 1 === (int) get_post_meta( $post_id, '_fb_show_cover', true ) && get_post_meta( $post_id, '_fb_cover_image', true ) ) ? 1 : 0;
	}

	/**
	 * Whether search is offered for a flipbook.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return bool
	 */
	public static function search_enabled( $post_id ) {
		$enabled = '' !== implode( '', self::page_text( $post_id ) );

		/**
		 * Filter whether a flipbook shows the search box.
		 *
		 * @since 1.7.0
		 * @param bool $enabled Enabled (default: the PDF has text).
		 * @param int  $post_id Flipbook ID.
		 */
		return (bool) apply_filters( 'pgfw_flipbook_search_enabled', $enabled, (int) $post_id );
	}

	/**
	 * Search the page text.
	 *
	 * @param int    $post_id Flipbook ID.
	 * @param string $query   Text to find.
	 * @param int    $limit   Most results.
	 * @return array[] page (flipbook page, 1-based), snippet, count.
	 */
	public static function search( $post_id, $query, $limit = 50 ) {
		$query = trim( preg_replace( '/\s+/u', ' ', (string) $query ) );
		if ( self::length( $query ) < 2 ) {
			return array();
		}
		$offset  = self::page_offset( $post_id );
		$results = array();
		foreach ( self::page_text( $post_id ) as $index => $text ) {
			$pos = mb_stripos( $text, $query );
			if ( false === $pos ) {
				continue;
			}
			$start     = max( 0, $pos - 60 );
			$snippet   = ( $start > 0 ? '… ' : '' ) . mb_substr( $text, $start, self::length( $query ) + 120 );
			$snippet  .= ( $start + self::length( $query ) + 120 < self::length( $text ) ) ? ' …' : '';
			$results[] = array(
				'page'    => (int) $index + 1 + $offset,
				'snippet' => $snippet,
				'count'   => substr_count( mb_strtolower( $text ), mb_strtolower( $query ) ),
			);
			if ( count( $results ) >= $limit ) {
				break;
			}
		}
		return $results;
	}

	/**
	 * String length (multibyte).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	/* ------------------------------------------------------------------ Lead gate */

	/**
	 * Whether a visitor must leave their email before viewing.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return bool
	 */
	public static function gated( $post_id ) {
		return class_exists( 'PGFW_Lead_Gate' ) && PGFW_Lead_Gate::required( 'flipbook', $post_id );
	}

	/**
	 * Handle the lead form posted from a gated flipbook (then reload the page).
	 *
	 * @return void
	 */
	public static function handle_lead_form() {
		if ( empty( $_POST['pgfw_lead_flipbook'] ) || ! class_exists( 'PGFW_Lead_Gate' ) ) {
			return;
		}
		$post_id = absint( $_POST['pgfw_lead_flipbook'] );
		if ( ! isset( $_POST['pgfw_lead_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfw_lead_nonce'] ) ), PGFW_Lead_Gate::ACTION ) ) {
			self::$errors[ $post_id ] = array( __( 'Your session has expired. Please try again.', 'pdf-generator-for-wp' ) );
			return;
		}
		if ( 'flipbook' !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		$page   = home_url( add_query_arg( array() ) );
		$result = PGFW_Lead_Gate::submit(
			array(
				'email'   => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
				'name'    => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'consent' => ! empty( $_POST['consent'] ),
				'website' => isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '',
			),
			'flipbook',
			$post_id,
			$page
		);
		if ( is_wp_error( $result ) ) {
			self::$errors[ $post_id ] = $result->get_error_messages();
			return;
		}
		if ( ! defined( 'PGFW_FLIPBOOK_NO_REDIRECT' ) ) {
			wp_safe_redirect( $page . '#pgfw-flipbook-' . $post_id, 303 );
			exit;
		}
	}

	/**
	 * Lead form shown instead of a gated flipbook.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return string
	 */
	public static function gate_html( $post_id ) {
		$settings  = PGFW_Lead_Settings::get();
		$errors    = isset( self::$errors[ $post_id ] ) ? self::$errors[ $post_id ] : array();
		$pgfw_gate = array(
			'settings' => $settings,
			'posted'   => array(
				'email' => $errors && isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- refill only.
				'name'  => $errors && isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- refill only.
			),
		);
		wp_enqueue_style( 'pgfw-flipbook-tools' );
		$cover = (string) get_post_meta( $post_id, '_fb_cover_image', true );
		ob_start();
		?>
		<div class="pgfw-fb-gate" id="pgfw-flipbook-<?php echo (int) $post_id; ?>">
			<?php if ( $cover ) : ?>
				<img class="pgfw-fb-gate-cover" src="<?php echo esc_url( $cover ); ?>" alt="">
			<?php endif; ?>
			<div class="pgfw-fb-gate-body">
				<h3><?php echo esc_html( get_the_title( $post_id ) ); ?></h3>
				<p><?php echo esc_html( apply_filters( 'pgfw_flipbook_gate_text', __( 'Enter your email address to read this flipbook.', 'pdf-generator-for-wp' ), (int) $post_id ) ); ?></p>
				<?php if ( $errors ) : ?>
					<div class="pgfw-lead-errors" role="alert">
						<?php foreach ( $errors as $message ) : ?>
							<p><?php echo esc_html( $message ); ?></p>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<form class="pgfw-lead-form pgfw-fb-gate-form" method="post" action="#pgfw-flipbook-<?php echo (int) $post_id; ?>">
					<input type="hidden" name="pgfw_lead_flipbook" value="<?php echo (int) $post_id; ?>">
					<?php
					$settings['button'] = __( 'Read now', 'pdf-generator-for-wp' );
					$pgfw_gate['settings'] = $settings;
					include PDF_GENERATOR_FOR_WP_DIR_PATH . 'includes/foundation/leads/views/form-fields.php';
					?>
				</form>
			</div>
		</div>
		<?php
		return str_replace( array( 'id="pgfw-lead-name"', 'for="pgfw-lead-name"', 'id="pgfw-lead-email"', 'for="pgfw-lead-email"' ), array( 'id="pgfw-fb-name-' . $post_id . '"', 'for="pgfw-fb-name-' . $post_id . '"', 'id="pgfw-fb-email-' . $post_id . '"', 'for="pgfw-fb-email-' . $post_id . '"' ), (string) ob_get_clean() );
	}

	/* ------------------------------------------------------------------ Shortcode */

	/**
	 * Add search and tracking to the flipbook, or show the lead form.
	 *
	 * @param string       $output Shortcode output.
	 * @param string       $tag    Shortcode tag.
	 * @param array|string $attr   Attributes.
	 * @return string
	 */
	public static function shortcode_output( $output, $tag, $attr ) {
		if ( 'flipbook' !== $tag || ! is_string( $output ) || false === strpos( $output, 'flipbook-wrap' ) ) {
			return $output;
		}
		$post_id = isset( $attr['id'] ) ? absint( $attr['id'] ) : 0;
		if ( ! $post_id ) {
			return $output;
		}
		if ( self::gated( $post_id ) ) {
			return self::gate_html( $post_id );
		}
		wp_enqueue_style( 'pgfw-flipbook-tools' );
		wp_enqueue_script( 'pgfw-flipbook-tools' );

		$search = '';
		if ( self::search_enabled( $post_id ) ) {
			$search = '<form class="pgfw-fb-search wps-no-print" role="search">'
				. '<label class="screen-reader-text" for="pgfw-fb-q-{{ID}}">' . esc_html__( 'Search this flipbook', 'pdf-generator-for-wp' ) . '</label>'
				. '<input type="search" id="pgfw-fb-q-{{ID}}" name="q" minlength="2" placeholder="' . esc_attr__( 'Search this flipbook', 'pdf-generator-for-wp' ) . '">'
				. '<button type="submit">' . esc_html__( 'Search', 'pdf-generator-for-wp' ) . '</button>'
				. '<div class="pgfw-fb-results" aria-live="polite" hidden></div></form>';
		}
		$attrs = ' data-pgfw-id="' . (int) $post_id . '" data-pgfw-track="' . ( self::track_enabled( $post_id ) ? '1' : '0' ) . '"';
		return preg_replace_callback(
			'/<div class="flipbook-wrap"([^>]*)>/',
			function ( $m ) use ( $search, $attrs ) {
				return '<div class="flipbook-wrap"' . $m[1] . $attrs . '>' . str_replace( '{{ID}}', wp_unique_id(), $search );
			},
			$output,
			1
		);
	}

	/**
	 * Register front-end assets.
	 *
	 * @return void
	 */
	public static function register_assets() {
		$base = PDF_GENERATOR_FOR_WP_DIR_URL . 'includes/foundation/flipbook/assets/';
		wp_register_style( 'pgfw-flipbook-tools', $base . 'flipbook-tools.css', array(), PDF_GENERATOR_FOR_WP_VERSION );
		wp_register_script( 'pgfw-flipbook-tools', $base . 'flipbook-tools.js', array(), PDF_GENERATOR_FOR_WP_VERSION, true );
		wp_localize_script(
			'pgfw-flipbook-tools',
			'pgfwFlipbook',
			array(
				'rest'  => esc_url_raw( rest_url( self::NS . '/flipbook/' ) ),
				'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'i18n'  => array(
					/* translators: %d: page number */
					'page'    => __( 'Page %d', 'pdf-generator-for-wp' ),
					'none'    => __( 'No matches found.', 'pdf-generator-for-wp' ),
					/* translators: %d: number of pages */
					'found'   => __( 'Found on %d pages', 'pdf-generator-for-wp' ),
					'foundOne' => __( 'Found on 1 page', 'pdf-generator-for-wp' ),
					'error'   => __( 'Search is not available right now.', 'pdf-generator-for-wp' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ REST */

	/**
	 * REST routes.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/flipbook/(?P<id>\d+)/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_search' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/flipbook/(?P<id>\d+)/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_track' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
			)
		);
	}

	/**
	 * Published flipbook that the visitor may see (lead left when gated).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function can_view( $request ) {
		$post_id = (int) $request['id'];
		if ( 'flipbook' !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
			return new WP_Error( 'pgfw_flipbook_not_found', __( 'Flipbook not found.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		if ( self::gated( $post_id ) ) {
			return new WP_Error( 'pgfw_flipbook_gated', __( 'Leave your email address to read this flipbook.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_search( $request ) {
		$post_id = (int) $request['id'];
		if ( ! self::search_enabled( $post_id ) ) {
			return new WP_Error( 'pgfw_flipbook_no_search', __( 'This flipbook cannot be searched.', 'pdf-generator-for-wp' ), array( 'status' => 400 ) );
		}
		$query = sanitize_text_field( (string) $request['q'] );
		return rest_ensure_response(
			array(
				'query'   => $query,
				'results' => self::search( $post_id, $query ),
			)
		);
	}

	/**
	 * POST track: event view (unique 0/1) or read (pages).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_track( $request ) {
		$post_id = (int) $request['id'];
		if ( ! self::track_enabled( $post_id ) ) {
			return rest_ensure_response( array( 'tracked' => false ) );
		}
		$ip   = class_exists( 'PGFW_Watermark' ) ? PGFW_Watermark::client_ip() : '';
		$key  = 'pgfw_fb_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );
		if ( $hits >= (int) apply_filters( 'pgfw_flipbook_track_rate_limit', 120 ) ) {
			return new WP_Error( 'pgfw_flipbook_rate', __( 'Too many requests.', 'pdf-generator-for-wp' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $hits + 1, HOUR_IN_SECONDS );

		$event = 'read' === $request['event'] ? 'read' : 'view';
		self::record( $post_id, $event, 'view' === $event ? ! empty( $request['unique'] ) : absint( $request['pages'] ) );
		return rest_ensure_response( array( 'tracked' => true ) );
	}

	/* ------------------------------------------------------------------ Statistics */

	/**
	 * Whether views of a flipbook are counted.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return bool
	 */
	public static function track_enabled( $post_id ) {
		/**
		 * Filter whether flipbook views are counted.
		 *
		 * @since 1.7.0
		 * @param bool $enabled Enabled.
		 * @param int  $post_id Flipbook ID.
		 */
		return (bool) apply_filters( 'pgfw_flipbook_track', true, (int) $post_id );
	}

	/**
	 * Record a view or a read.
	 *
	 * @param int      $post_id Flipbook ID.
	 * @param string   $event   view or read.
	 * @param bool|int $value   View: first view by this visitor today. Read: furthest page reached.
	 * @return array Statistics.
	 */
	public static function record( $post_id, $event, $value ) {
		$stats = self::stats( $post_id );
		if ( 'view' === $event ) {
			$today = gmdate( 'Y-m-d', time() );
			++$stats['views'];
			$stats['unique']        += $value ? 1 : 0;
			$stats['daily'][ $today ] = ( isset( $stats['daily'][ $today ] ) ? $stats['daily'][ $today ] : 0 ) + 1;
			$stats['last']           = time();
			ksort( $stats['daily'] );
			$stats['daily'] = array_slice( $stats['daily'], -self::DAYS, null, true );
		} else {
			$pages = (int) $value;
			if ( $pages < 1 ) {
				return $stats;
			}
			$total = self::page_count( $post_id );
			++$stats['reads'];
			$stats['pages'] += $total ? min( $pages, $total ) : $pages;
		}
		update_post_meta( $post_id, self::STATS_META, $stats );

		/**
		 * Fires after a flipbook view or read is recorded.
		 *
		 * @since 1.7.0
		 * @param int      $post_id Flipbook ID.
		 * @param string   $event   view or read.
		 * @param bool|int $value   Unique view / furthest page.
		 */
		do_action( 'pgfw_flipbook_tracked', (int) $post_id, $event, $value );
		return $stats;
	}

	/**
	 * Statistics with defaults.
	 *
	 * @param int $post_id Flipbook ID.
	 * @return array views, unique, reads, pages, daily, last.
	 */
	public static function stats( $post_id ) {
		$stats = get_post_meta( $post_id, self::STATS_META, true );
		$stats = wp_parse_args(
			is_array( $stats ) ? $stats : array(),
			array(
				'views'  => 0,
				'unique' => 0,
				'reads'  => 0,
				'pages'  => 0,
				'daily'  => array(),
				'last'   => 0,
			)
		);
		foreach ( array( 'views', 'unique', 'reads', 'pages', 'last' ) as $key ) {
			$stats[ $key ] = (int) $stats[ $key ];
		}
		$stats['daily'] = (array) $stats['daily'];
		return $stats;
	}

	/**
	 * Views in the last N days.
	 *
	 * @param array $stats Statistics.
	 * @param int   $days  Days.
	 * @return int
	 */
	public static function recent_views( array $stats, $days = 30 ) {
		$since = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$total = 0;
		foreach ( $stats['daily'] as $day => $count ) {
			$total += $day >= $since ? (int) $count : 0;
		}
		return $total;
	}

	/**
	 * Pages in a flipbook (images, plus covers).
	 *
	 * @param int $post_id Flipbook ID.
	 * @return int
	 */
	public static function page_count( $post_id ) {
		$images = json_decode( (string) get_post_meta( $post_id, '_fb_image_urls', true ), true );
		$count  = is_array( $images ) ? count( $images ) : 0;
		if ( ! $count ) {
			$count = preg_match_all( '/<img\b/i', (string) get_post_meta( $post_id, '_fb_pdf_html', true ) );
		}
		if ( 1 === (int) get_post_meta( $post_id, '_fb_show_cover', true ) ) {
			$count += get_post_meta( $post_id, '_fb_cover_image', true ) ? 1 : 0;
			$count += get_post_meta( $post_id, '_fb_back_image', true ) ? 1 : 0;
		}
		return (int) $count;
	}

	/* ------------------------------------------------------------------ Admin */

	/**
	 * Views column on the flipbook list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$columns['pgfw_views'] = __( 'Views', 'pdf-generator-for-wp' );
		return $columns;
	}

	/**
	 * Views column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Flipbook ID.
	 * @return void
	 */
	public static function column( $column, $post_id ) {
		if ( 'pgfw_views' !== $column ) {
			return;
		}
		$stats = self::stats( $post_id );
		echo (int) $stats['views'];
		/* translators: %d: views in the last 30 days */
		echo '<br><small>' . esc_html( sprintf( __( '%d in 30 days', 'pdf-generator-for-wp' ), self::recent_views( $stats ) ) ) . '</small>';
	}

	/**
	 * Statistics and search metabox.
	 *
	 * @return void
	 */
	public static function metabox() {
		add_meta_box( 'pgfw_flipbook_stats', __( 'Views and search', 'pdf-generator-for-wp' ), array( __CLASS__, 'render_metabox' ), 'flipbook', 'side' );
	}

	/**
	 * Metabox content.
	 *
	 * @param WP_Post $post Flipbook.
	 * @return void
	 */
	public static function render_metabox( $post ) {
		$stats = self::stats( $post->ID );
		$text  = array_filter( self::page_text( $post->ID ), 'strlen' );
		$rows  = array(
			__( 'Views', 'pdf-generator-for-wp' )                => number_format_i18n( $stats['views'] ),
			__( 'Unique visitors', 'pdf-generator-for-wp' )      => number_format_i18n( $stats['unique'] ),
			__( 'Views in 30 days', 'pdf-generator-for-wp' )     => number_format_i18n( self::recent_views( $stats ) ),
			__( 'Average pages read', 'pdf-generator-for-wp' )   => $stats['reads'] ? number_format_i18n( $stats['pages'] / $stats['reads'], 1 ) : '–',
			__( 'Last viewed', 'pdf-generator-for-wp' )          => $stats['last'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stats['last'] ) : '–',
			__( 'Searchable pages', 'pdf-generator-for-wp' )     => $text ? number_format_i18n( count( $text ) ) : __( 'None (needs a PDF from the Media Library)', 'pdf-generator-for-wp' ),
		);
		echo '<table class="widefat striped" style="border:0">';
		foreach ( $rows as $label => $value ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td><strong>' . esc_html( $value ) . '</strong></td></tr>';
		}
		echo '</table>';
		if ( class_exists( 'PGFW_Lead_Settings' ) ) {
			$settings = PGFW_Lead_Settings::get();
			$state    = $settings['enabled'] && $settings['gate_flipbook'] ? __( 'Visitors leave their email address before reading.', 'pdf-generator-for-wp' ) : __( 'Off. Turn it on under Lead capture > "Flipbooks".', 'pdf-generator-for-wp' );
			echo '<p><strong>' . esc_html__( 'Lead gate:', 'pdf-generator-for-wp' ) . '</strong> ' . esc_html( $state ) . '</p>';
		}
	}
}
