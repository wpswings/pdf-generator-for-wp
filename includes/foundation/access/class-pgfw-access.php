<?php
/**
 * Restrict PDF access by plan: WordPress roles, WP Swings Membership plans and
 * WP Swings Subscriptions. A site-wide default rule plus a per-post override.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/access
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access rules and their enforcement.
 */
class PGFW_Access {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_access_settings';

	/**
	 * Per-post rule meta.
	 */
	const META = '_pgfw_access';

	/**
	 * Rule modes.
	 */
	const MODES = array( 'everyone', 'logged_in', 'restricted' );

	/**
	 * Hook the enforcement points.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'guard_download' ), 14 );
		add_filter( 'pgfw_pdf_download_button_filter', array( __CLASS__, 'filter_button' ), 20, 2 );
		add_filter( 'pgfw_secure_pdf_post_allowed', array( __CLASS__, 'filter_secure_post' ), 10, 2 );
		add_filter( 'pgfw_signed_link_allowed', array( __CLASS__, 'filter_signed_link' ), 10, 2 );
		add_filter( 'pgfw_secure_pdf_denied_html', array( __CLASS__, 'secure_denied_html' ), 10, 2 );
		add_filter( 'pgfw_lead_gate_required', array( __CLASS__, 'filter_lead_gate' ), 10, 3 );
	}

	/**
	 * An empty rule.
	 *
	 * @param string $mode Mode.
	 * @return array
	 */
	public static function empty_rule( $mode = 'everyone' ) {
		return array(
			'mode'             => $mode,
			'roles'            => array(),
			'plans'            => array(),
			'subscriptions'    => array(),
			'any_subscription' => false,
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'     => false,
			'default'     => self::empty_rule(),
			'hide_button' => false,
			'message'     => __( 'This PDF is available to members only. {login} or {plans} to get access.', 'pdf-generator-for-wp' ),
			'plans_url'   => '',
		);
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function save( array $input ) {
		$settings = self::sanitize( $input );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Sanitize settings. With $input['_form'] set, a missing checkbox means off.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults = self::defaults();
		$form     = ! empty( $input['_form'] );
		$out      = array();
		foreach ( array( 'enabled', 'hide_button' ) as $key ) {
			$out[ $key ] = array_key_exists( $key, $input ) ? (bool) $input[ $key ] : ( $form ? false : $defaults[ $key ] );
		}
		$out['default'] = self::sanitize_rule( isset( $input['default'] ) && is_array( $input['default'] ) ? $input['default'] : array(), false );
		$message        = isset( $input['message'] ) ? sanitize_text_field( (string) $input['message'] ) : '';
		$out['message']   = '' !== $message ? $message : $defaults['message'];
		$out['plans_url'] = isset( $input['plans_url'] ) ? esc_url_raw( trim( (string) $input['plans_url'] ) ) : '';
		return $out;
	}

	/**
	 * Sanitize a rule.
	 *
	 * @param array $rule          Raw rule.
	 * @param bool  $allow_inherit Allow the inherit mode (per post).
	 * @return array
	 */
	public static function sanitize_rule( array $rule, $allow_inherit = true ) {
		$modes = $allow_inherit ? array_merge( array( 'inherit' ), self::MODES ) : self::MODES;
		$mode  = isset( $rule['mode'] ) && in_array( $rule['mode'], $modes, true ) ? $rule['mode'] : $modes[0];
		$roles = isset( $rule['roles'] ) ? array_map( 'sanitize_key', (array) $rule['roles'] ) : array();
		return array(
			'mode'             => $mode,
			'roles'            => array_values( array_intersect( $roles, array_keys( wp_roles()->get_names() ) ) ),
			'plans'            => isset( $rule['plans'] ) ? array_values( array_filter( array_map( 'absint', (array) $rule['plans'] ) ) ) : array(),
			'subscriptions'    => isset( $rule['subscriptions'] ) ? array_values( array_filter( array_map( 'absint', (array) $rule['subscriptions'] ) ) ) : array(),
			'any_subscription' => ! empty( $rule['any_subscription'] ),
		);
	}

	/**
	 * The rule of a post (the default when the post inherits).
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function rule_for( $post_id ) {
		$settings = self::settings();
		$meta     = get_post_meta( (int) $post_id, self::META, true );
		$rule     = is_array( $meta ) ? self::sanitize_rule( $meta ) : self::empty_rule( 'inherit' );
		if ( 'inherit' === $rule['mode'] ) {
			$rule = $settings['default'];
		}

		/**
		 * Filter the access rule of a post's PDF.
		 *
		 * @since 1.7.0
		 * @param array $rule    Rule: mode, roles, plans, subscriptions, any_subscription.
		 * @param int   $post_id Post ID.
		 */
		return (array) apply_filters( 'pgfw_access_rule', $rule, (int) $post_id );
	}

	/**
	 * Whether a user may get a post's PDF.
	 *
	 * @param int      $post_id Post ID.
	 * @param int|null $user_id User ID (default: current user).
	 * @return bool
	 */
	public static function can( $post_id, $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		$allowed = true;
		if ( self::settings()['enabled'] && ! ( $user_id && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'edit_post', $post_id ) ) ) ) {
			$allowed = self::rule_allows( self::rule_for( $post_id ), $user_id );
		}

		/**
		 * Filter whether a user may get a post's PDF.
		 *
		 * @since 1.7.0
		 * @param bool $allowed Allowed.
		 * @param int  $post_id Post ID.
		 * @param int  $user_id User ID.
		 */
		return (bool) apply_filters( 'pgfw_access_can', $allowed, (int) $post_id, $user_id );
	}

	/**
	 * Whether a rule lets a user in.
	 *
	 * @param array $rule    Rule.
	 * @param int   $user_id User ID.
	 * @return bool
	 */
	public static function rule_allows( array $rule, $user_id ) {
		if ( 'everyone' === $rule['mode'] || 'inherit' === $rule['mode'] ) {
			return true;
		}
		if ( ! $user_id ) {
			return false;
		}
		if ( 'logged_in' === $rule['mode'] ) {
			return true;
		}
		$user = get_userdata( $user_id );
		if ( $user && array_intersect( (array) $user->roles, $rule['roles'] ) ) {
			return true;
		}
		if ( $rule['plans'] && array_intersect( PGFW_Access_Providers::user_plans( $user_id ), $rule['plans'] ) ) {
			return true;
		}
		if ( $rule['subscriptions'] || $rule['any_subscription'] ) {
			$subs = PGFW_Access_Providers::user_subscriptions( $user_id );
			if ( ( $rule['any_subscription'] && $subs ) || array_intersect( $subs, $rule['subscriptions'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Names of what a rule accepts, for the denied message.
	 *
	 * @param array $rule Rule.
	 * @return string[]
	 */
	public static function requirement_names( array $rule ) {
		$names = array();
		$roles = wp_roles()->get_names();
		foreach ( $rule['roles'] as $role ) {
			if ( isset( $roles[ $role ] ) ) {
				$names[] = translate_user_role( $roles[ $role ] );
			}
		}
		foreach ( $rule['plans'] as $plan ) {
			$names[] = get_the_title( $plan );
		}
		foreach ( $rule['subscriptions'] as $product ) {
			$names[] = get_the_title( $product );
		}
		if ( $rule['any_subscription'] ) {
			$names[] = __( 'any active subscription', 'pdf-generator-for-wp' );
		}
		return array_values( array_filter( array_unique( $names ) ) );
	}

	/**
	 * Denied message HTML.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function denied_html( $post_id ) {
		$settings = self::settings();
		$login    = is_user_logged_in() ? esc_html__( 'Log in with another account', 'pdf-generator-for-wp' ) : esc_html__( 'Log in', 'pdf-generator-for-wp' );
		$login    = '<a href="' . esc_url( wp_login_url( (string) get_permalink( $post_id ) ) ) . '">' . $login . '</a>';
		$plans    = esc_html__( 'get a plan', 'pdf-generator-for-wp' );
		if ( $settings['plans_url'] ) {
			$plans = '<a href="' . esc_url( $settings['plans_url'] ) . '">' . $plans . '</a>';
		}
		$html  = '<p class="pgfw-access-message">' . str_replace( array( '{login}', '{plans}' ), array( $login, $plans ), esc_html( $settings['message'] ) ) . '</p>';
		$names = self::requirement_names( self::rule_for( $post_id ) );
		if ( $names ) {
			$html .= '<p class="pgfw-access-plans">' . esc_html__( 'Available with:', 'pdf-generator-for-wp' ) . ' ' . esc_html( implode( ', ', $names ) ) . '</p>';
		}

		/**
		 * Filter the access denied message.
		 *
		 * @since 1.7.0
		 * @param string $html    HTML.
		 * @param int    $post_id Post ID.
		 */
		return (string) apply_filters( 'pgfw_access_denied_html', $html, (int) $post_id );
	}

	/**
	 * Stop the "Download PDF" request (?action=genpdf) of a user without access.
	 *
	 * @return void
	 */
	public static function guard_download() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public download endpoint.
		if ( ! isset( $_GET['action'], $_GET['id'] ) || 'genpdf' !== $_GET['action'] ) {
			return;
		}
		$post_id = absint( $_GET['id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id && ! self::can( $post_id ) ) {
			self::deny( $post_id );
		}
	}

	/**
	 * Show the access denied page (403) and stop.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function deny( $post_id ) {
		nocache_headers();
		wp_die(
			wp_kses_post( self::denied_html( $post_id ) ),
			esc_html__( 'Members only', 'pdf-generator-for-wp' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}

	/**
	 * Replace the Download button when the visitor has no access.
	 *
	 * @param string $html    Button HTML.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function filter_button( $html, $post_id ) {
		if ( self::can( (int) $post_id ) ) {
			return $html;
		}
		return self::settings()['hide_button'] ? '' : '<div class="pgfw-access-denied">' . self::denied_html( (int) $post_id ) . '</div>';
	}

	/**
	 * Signed links: access is checked again each time a link is opened, so a link stops working as soon
	 * as a membership or subscription ends (and does not work for anyone without access).
	 *
	 * @param true|WP_Error $allowed Allowed.
	 * @param array         $payload Verified link payload.
	 * @return true|WP_Error
	 */
	public static function filter_signed_link( $allowed, $payload ) {
		if ( is_wp_error( $allowed ) || empty( $payload['type'] ) ) {
			return $allowed;
		}
		$post_id = 'post' === $payload['type'] ? (int) $payload['id'] : 0;
		if ( 'file' === $payload['type'] && class_exists( 'PGFW_Generated_Files' ) ) {
			// A stored PDF of a post follows the rule of that post.
			$row     = PGFW_Generated_Files::get( (int) $payload['id'] );
			$post_id = $row && 'post' === $row['object_type'] ? (int) $row['object_id'] : 0;
		}
		if ( ! $post_id || self::can( $post_id ) ) {
			return $allowed;
		}
		return new WP_Error( 'pgfw_link_access', __( 'You do not have access to this PDF. It is available to members only.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
	}

	/**
	 * [pgfw_secure_pdf post=...]: only for users with access.
	 *
	 * @param bool $allowed Allowed.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public static function filter_secure_post( $allowed, $post_id ) {
		return $allowed && self::can( (int) $post_id );
	}

	/**
	 * Message shown instead of [pgfw_secure_pdf].
	 *
	 * @param string $html    HTML.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function secure_denied_html( $html, $post_id ) {
		return '' !== $html ? $html : '<div class="pgfw-access-denied">' . self::denied_html( (int) $post_id ) . '</div>';
	}

	/**
	 * No lead gate for downloads the visitor cannot get anyway.
	 *
	 * @param bool   $required  Required.
	 * @param string $source    Source.
	 * @param int    $object_id Post ID.
	 * @return bool
	 */
	public static function filter_lead_gate( $required, $source, $object_id ) {
		return $required && ! ( 'download_button' === $source && $object_id && ! self::can( (int) $object_id ) );
	}
}
