<?php
/**
 * "Catalog" tab on WP Swings → PDF Generator, catalog download handler and [pgfw_catalog_link] shortcode.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/catalog
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog admin.
 */
class PGFW_Catalog_Admin {

	/**
	 * Tab key (also the partial name the dashboard looks for).
	 */
	const TAB = 'pdf-generator-for-wp-catalog';

	/**
	 * Save action.
	 */
	const ACTION = 'pgfw_save_catalog';

	/**
	 * Download action.
	 */
	const DOWNLOAD = 'pgfw_catalog_download';

	/**
	 * Shortcode.
	 */
	const SHORTCODE = 'pgfw_catalog_link';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::DOWNLOAD, array( __CLASS__, 'download' ) );
		add_action( 'admin_post_nopriv_' . self::DOWNLOAD, array( __CLASS__, 'download' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Add the "Catalog" tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'Catalog', 'pdf-generator-for-wp' ),
			'name'  => self::TAB,
		);
		return $tabs;
	}

	/**
	 * Point the dashboard at our view for the tab.
	 *
	 * @param string $file Resolved file.
	 * @param string $path Requested relative path.
	 * @return string
	 */
	public static function tab_view( $file, $path ) {
		if ( 'admin/partials/' . self::TAB . '.php' === $path ) {
			return __DIR__ . '/views/catalog-settings.php';
		}
		return $file;
	}

	/**
	 * Product search, category picker and media library on the tab.
	 *
	 * @return void
	 */
	public static function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'], $_GET['pgfw_tab'] ) || 'pdf_generator_for_wp_menu' !== $_GET['page'] || self::TAB !== $_GET['pgfw_tab'] ) {
			return;
		}
		wp_enqueue_media();
		if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
	}

	/**
	 * Admin URL of the tab.
	 *
	 * @param array $args Extra query args.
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
	 * Save handler (admin-post). "Save and generate" also queues the catalog.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$posted          = isset( $_POST['pgfw_catalog'] ) && is_array( $_POST['pgfw_catalog'] ) ? wp_unslash( $_POST['pgfw_catalog'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_Catalog_Settings::sanitize().
		$posted['_form'] = 1;
		PGFW_Catalog_Settings::set( $posted );

		$args = array( 'updated' => 'true' );
		if ( isset( $_POST['pgfw_catalog_generate'] ) ) {
			$args['generated'] = PGFW_Catalog::queue( true );
		}
		wp_safe_redirect( self::tab_url( $args ) );
		exit;
	}

	/**
	 * Download URL of the catalog.
	 *
	 * @param bool $public URL for visitors (no nonce; works when "Public download link" is on).
	 * @return string
	 */
	public static function download_url( $public = false ) {
		$url = add_query_arg( 'action', self::DOWNLOAD, admin_url( 'admin-post.php' ) );
		return $public ? $url : wp_nonce_url( $url, self::DOWNLOAD );
	}

	/**
	 * Whether the current request may download the catalog.
	 *
	 * @return bool
	 */
	public static function can_download() {
		if ( current_user_can( 'manage_options' ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::DOWNLOAD ) ) {
			return true;
		}
		$settings = PGFW_Catalog_Settings::get();

		/**
		 * Filter whether the current visitor may download the catalog through the public link.
		 *
		 * @since 1.7.0
		 * @param bool  $allowed  Allowed.
		 * @param array $settings Settings.
		 */
		return (bool) apply_filters( 'pgfw_catalog_public_download', ! empty( $settings['public_link'] ), $settings );
	}

	/**
	 * Stream the latest catalog. A stale catalog is still served, and a rebuild is queued.
	 *
	 * @return void
	 */
	public static function download() {
		if ( ! self::can_download() ) {
			wp_die( esc_html__( 'The catalog is not available.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		$path = PGFW_Catalog::get_cached_file();
		if ( '' === $path ) {
			$latest = PGFW_Catalog::get_latest_file();
			if ( '' !== $latest ) {
				PGFW_Catalog::queue();
				$path = $latest;
			} else {
				$result = PGFW_Catalog::generate();
				$path   = is_wp_error( $result ) ? '' : $result;
			}
		}
		if ( '' === $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'The catalog has not been generated yet.', 'pdf-generator-for-wp' ), '', array( 'response' => 404 ) );
		}
		$settings = PGFW_Catalog_Settings::get();
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( isset( $_GET['inline'] ) ? 'inline' : 'attachment' ) . '; filename="' . $settings['filename'] . '.pdf"' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * [pgfw_catalog_link label="Download our catalog" class=""] — shown when "Public download link" is on.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts     = shortcode_atts(
			array(
				'label' => __( 'Download catalog (PDF)', 'pdf-generator-for-wp' ),
				'class' => '',
			),
			$atts,
			self::SHORTCODE
		);
		$settings = PGFW_Catalog_Settings::get();
		if ( empty( $settings['public_link'] ) || '' === PGFW_Catalog::get_latest_file() ) {
			return '';
		}
		return sprintf(
			'<a class="pgfw-catalog-link %1$s" href="%2$s" rel="nofollow">%3$s</a>',
			esc_attr( $atts['class'] ),
			esc_url( self::download_url( true ) ),
			esc_html( $atts['label'] )
		);
	}
}
