<?php
/**
 * Lead gate: visitors leave their email (and GDPR consent) before a gated PDF download.
 *
 * Gated downloads: the "Download PDF" button on posts/pages (?action=genpdf) and the public catalog
 * link. A modal collects the lead on the page; without JavaScript the download URL shows a simple
 * form page instead. A signed cookie then unlocks downloads for the configured number of days.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lead gate.
 */
class PGFW_Lead_Gate {

	/**
	 * Unlock cookie.
	 */
	const COOKIE = 'pgfw_lead';

	/**
	 * AJAX action / nonce action.
	 */
	const ACTION = 'pgfw_lead_submit';

	/**
	 * Unlocked during this request (cookie just set).
	 *
	 * @var bool
	 */
	private static $unlocked_now = false;

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'gate_download_button' ), 15 );
		add_action( 'admin_post_nopriv_pgfw_catalog_download', array( __CLASS__, 'gate_catalog' ), 1 );
		add_action( 'admin_post_pgfw_catalog_download', array( __CLASS__, 'gate_catalog' ), 1 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'ajax_submit' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'modal' ) );
	}

	/**
	 * Whether a download needs a lead first.
	 *
	 * @param string $source    download_button or catalog.
	 * @param int    $object_id Post ID (download button).
	 * @return bool
	 */
	public static function required( $source, $object_id = 0 ) {
		$settings = PGFW_Lead_Settings::get();
		$required = $settings['enabled']
			&& ! empty( $settings[ 'gate_' . $source ] )
			&& ! ( $settings['skip_logged_in'] && is_user_logged_in() )
			&& ! self::is_unlocked();

		/**
		 * Filter whether a download is behind the lead gate.
		 *
		 * @since 1.7.0
		 * @param bool   $required  Required.
		 * @param string $source    download_button or catalog.
		 * @param int    $object_id Post ID for the download button.
		 */
		return (bool) apply_filters( 'pgfw_lead_gate_required', $required, $source, (int) $object_id );
	}

	/**
	 * Whether the visitor already left a lead (valid unlock cookie).
	 *
	 * @return bool
	 */
	public static function is_unlocked() {
		if ( self::$unlocked_now ) {
			return true;
		}
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return false;
		}
		$parts = explode( '.', sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
		if ( 2 !== count( $parts ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return false;
		}
		return (int) $parts[0] >= time();
	}

	/**
	 * Unlock downloads for the visitor (sets the cookie).
	 *
	 * @return string Cookie value.
	 */
	public static function unlock() {
		$days    = (int) PGFW_Lead_Settings::get()['remember_days'];
		$expires = time() + ( $days > 0 ? $days * DAY_IN_SECONDS : DAY_IN_SECONDS );
		$value   = $expires . '.' . self::sign( (string) $expires );
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $value, $days > 0 ? $expires : 0, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		$_COOKIE[ self::COOKIE ] = $value;
		self::$unlocked_now      = true;
		return $value;
	}

	/**
	 * Forget the unlock of this request (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$unlocked_now = false;
		unset( $_COOKIE[ self::COOKIE ] );
	}

	/**
	 * Cookie signature.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function sign( $value ) {
		return substr( hash_hmac( 'sha256', $value, wp_salt( 'auth' ) . '|pgfw-lead' ), 0, 32 );
	}

	/**
	 * Validate and store a lead, queue the CRM push and unlock downloads.
	 *
	 * @param array  $input     email, name, consent, website (honeypot).
	 * @param string $source    download_button or catalog.
	 * @param int    $object_id Post ID.
	 * @param string $page_url  Page the lead came from.
	 * @return int|WP_Error Lead ID.
	 */
	public static function submit( array $input, $source, $object_id = 0, $page_url = '' ) {
		$settings = PGFW_Lead_Settings::get();
		if ( ! empty( $input['website'] ) ) {
			return new WP_Error( 'pgfw_lead_spam', __( 'Your request could not be processed.', 'pdf-generator-for-wp' ) );
		}
		$email = isset( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '';
		$name  = isset( $input['name'] ) && $settings['ask_name'] ? sanitize_text_field( (string) $input['name'] ) : '';
		$errors = new WP_Error();
		if ( ! is_email( $email ) ) {
			$errors->add( 'pgfw_lead_email', __( 'Please enter a valid email address.', 'pdf-generator-for-wp' ) );
		}
		if ( $settings['ask_name'] && $settings['require_name'] && '' === $name ) {
			$errors->add( 'pgfw_lead_name', __( 'Please enter your name.', 'pdf-generator-for-wp' ) );
		}
		$consent = ! empty( $input['consent'] );
		if ( $settings['consent_required'] && ! $consent ) {
			$errors->add( 'pgfw_lead_consent', __( 'Please accept the terms to continue.', 'pdf-generator-for-wp' ) );
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}

		$ip   = PGFW_Watermark::client_ip();
		$key  = 'pgfw_lead_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );
		if ( $hits >= (int) apply_filters( 'pgfw_lead_rate_limit', 20 ) ) {
			return new WP_Error( 'pgfw_lead_rate', __( 'Too many requests. Please try again later.', 'pdf-generator-for-wp' ) );
		}
		set_transient( $key, $hits + 1, HOUR_IN_SECONDS );

		$lead_id = PGFW_Leads::add(
			array(
				'email'        => $email,
				'name'         => $name,
				'consent'      => $consent,
				'consent_text' => $consent ? wp_strip_all_tags( PGFW_Lead_Settings::consent_html( $settings ) ) : '',
				'source'       => $source,
				'object_id'    => $object_id,
				'page_url'     => $page_url,
				'ip'           => $ip,
				'user_id'      => get_current_user_id(),
			)
		);
		if ( ! $lead_id ) {
			return new WP_Error( 'pgfw_lead_save', __( 'Your details could not be saved. Please try again.', 'pdf-generator-for-wp' ) );
		}
		self::unlock();
		PGFW_Lead_CRM::queue( $lead_id );

		/**
		 * Fires after a lead is captured.
		 *
		 * @since 1.7.0
		 * @param int    $lead_id   Lead ID.
		 * @param string $source    Source.
		 * @param int    $object_id Post ID.
		 */
		do_action( 'pgfw_lead_captured', $lead_id, $source, (int) $object_id );
		return $lead_id;
	}

	/**
	 * AJAX: modal submit.
	 *
	 * @return void
	 */
	public static function ajax_submit() {
		check_ajax_referer( self::ACTION, 'nonce' );
		$source = isset( $_POST['source'] ) && 'catalog' === $_POST['source'] ? 'catalog' : 'download_button';
		$result = self::submit(
			array(
				'email'   => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
				'name'    => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'consent' => ! empty( $_POST['consent'] ),
				'website' => isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '',
			),
			$source,
			isset( $_POST['object_id'] ) ? absint( $_POST['object_id'] ) : 0,
			isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : ''
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'messages' => $result->get_error_messages() ), 400 );
		}
		wp_send_json_success( array( 'lead' => (int) $result ) );
	}

	/**
	 * Gate the "Download PDF" button (runs before the PDF is generated).
	 *
	 * @return void
	 */
	public static function gate_download_button() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public download endpoint.
		if ( ! isset( $_GET['action'], $_GET['id'] ) || 'genpdf' !== $_GET['action'] ) {
			return;
		}
		$post_id = absint( $_GET['id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::required( 'download_button', $post_id ) ) {
			self::gate_request( 'download_button', $post_id );
		}
	}

	/**
	 * Gate the public catalog link.
	 *
	 * @return void
	 */
	public static function gate_catalog() {
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( self::required( 'catalog' ) ) {
			self::gate_request( 'catalog', 0 );
		}
	}

	/**
	 * Server-side gate: handle the posted form, or show the form page and stop.
	 * Returns (the download continues) once the lead is stored.
	 *
	 * @param string $source    Source.
	 * @param int    $object_id Post ID.
	 * @return void
	 */
	public static function gate_request( $source, $object_id ) {
		$errors = array();
		if ( isset( $_POST['pgfw_lead_nonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfw_lead_nonce'] ) ), self::ACTION ) ) {
				$errors[] = __( 'Your session has expired. Please try again.', 'pdf-generator-for-wp' );
			} else {
				$result = self::submit(
					array(
						'email'   => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
						'name'    => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
						'consent' => ! empty( $_POST['consent'] ),
						'website' => isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '',
					),
					$source,
					$object_id,
					wp_get_referer() ? wp_get_referer() : ( 'download_button' === $source ? (string) get_permalink( $object_id ) : '' )
				);
				if ( ! is_wp_error( $result ) ) {
					return;
				}
				$errors = $result->get_error_messages();
			}
		}
		nocache_headers();
		status_header( 200 );
		header( 'X-Robots-Tag: noindex, nofollow' );
		$pgfw_gate = array(
			'settings' => PGFW_Lead_Settings::get(),
			'errors'   => $errors,
			'title'    => 'download_button' === $source ? get_the_title( $object_id ) : __( 'Product catalog', 'pdf-generator-for-wp' ),
			'back'     => wp_get_referer(),
			'posted'   => array(
				'email' => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- refill only.
				'name'  => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- refill only.
			),
		);
		include __DIR__ . '/views/gate-page.php';
		exit;
	}

	/**
	 * Front-end script and styles for the modal.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$settings = PGFW_Lead_Settings::get();
		if ( ! $settings['enabled'] ) {
			return;
		}
		$base = PDF_GENERATOR_FOR_WP_DIR_URL . 'includes/foundation/leads/assets/';
		wp_enqueue_style( 'pgfw-lead-gate', $base . 'lead-gate.css', array(), PDF_GENERATOR_FOR_WP_VERSION );
		wp_enqueue_script( 'pgfw-lead-gate', $base . 'lead-gate.js', array(), PDF_GENERATOR_FOR_WP_VERSION, true );
		wp_localize_script(
			'pgfw-lead-gate',
			'pgfwLeadGate',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'gate'    => array(
					'download_button' => self::required( 'download_button' ),
					'catalog'         => self::required( 'catalog' ),
				),
				'i18n'    => array(
					'error' => __( 'Something went wrong. Please try again.', 'pdf-generator-for-wp' ),
				),
			)
		);
	}

	/**
	 * Modal markup (footer).
	 *
	 * @return void
	 */
	public static function modal() {
		$settings = PGFW_Lead_Settings::get();
		if ( ! $settings['enabled'] || ! ( self::required( 'download_button' ) || self::required( 'catalog' ) ) ) {
			return;
		}
		$pgfw_gate = array( 'settings' => $settings );
		include __DIR__ . '/views/modal.php';
	}
}
