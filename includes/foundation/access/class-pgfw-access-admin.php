<?php
/**
 * "Access by plan" tab and the "PDF access" box on posts.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/access
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access admin.
 */
class PGFW_Access_Admin {

	/**
	 * Tab key.
	 */
	const TAB = 'pdf-generator-for-wp-access';

	/**
	 * Save action.
	 */
	const ACTION = 'pgfw_save_access';

	/**
	 * Meta box nonce.
	 */
	const NONCE = 'pgfw_access_meta';

	/**
	 * Hook the tab, meta box and handlers.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'Access by plan', 'pdf-generator-for-wp' ),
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
			return __DIR__ . '/views/access-settings.php';
		}
		return $file;
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$posted          = isset( $_POST['pgfw_access'] ) && is_array( $_POST['pgfw_access'] ) ? wp_unslash( $_POST['pgfw_access'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_Access::sanitize().
		$posted['_form'] = 1;
		PGFW_Access::save( $posted );
		PGFW_Access_Providers::flush();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'pdf_generator_for_wp_menu',
					'pgfw_tab' => self::TAB,
					'updated'  => 'true',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Post types that get the box.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );

		/**
		 * Filter the post types with a "PDF access" box.
		 *
		 * @since 1.7.0
		 * @param string[] $types Post types.
		 */
		return (array) apply_filters( 'pgfw_access_post_types', array_values( $types ) );
	}

	/**
	 * Add the box when the feature is on.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		if ( ! PGFW_Access::settings()['enabled'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		add_meta_box( 'pgfw-access', __( 'PDF access', 'pdf-generator-for-wp' ), array( __CLASS__, 'render_meta_box' ), self::post_types(), 'side' );
	}

	/**
	 * Box content.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_meta_box( $post ) {
		$meta = get_post_meta( $post->ID, PGFW_Access::META, true );
		$rule = is_array( $meta ) ? PGFW_Access::sanitize_rule( $meta ) : PGFW_Access::empty_rule( 'inherit' );
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<p class="description">' . esc_html__( 'Who can download this PDF (button, shortcodes). Admins and editors of this post always can.', 'pdf-generator-for-wp' ) . '</p>';
		self::rule_fields( 'pgfw_access_rule', $rule, true );
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$raw  = isset( $_POST['pgfw_access_rule'] ) && is_array( $_POST['pgfw_access_rule'] ) ? wp_unslash( $_POST['pgfw_access_rule'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$rule = PGFW_Access::sanitize_rule( $raw );
		if ( 'inherit' === $rule['mode'] ) {
			delete_post_meta( $post_id, PGFW_Access::META );
		} else {
			update_post_meta( $post_id, PGFW_Access::META, $rule );
		}
	}

	/**
	 * Rule fields (tab default and post box).
	 *
	 * @param string $name          Input name prefix.
	 * @param array  $rule          Rule.
	 * @param bool   $allow_inherit Show "Use the default".
	 * @return void
	 */
	public static function rule_fields( $name, array $rule, $allow_inherit ) {
		$modes = array(
			'everyone'   => __( 'Everyone', 'pdf-generator-for-wp' ),
			'logged_in'  => __( 'Logged-in users', 'pdf-generator-for-wp' ),
			'restricted' => __( 'Only these roles / plans / subscriptions', 'pdf-generator-for-wp' ),
		);
		if ( $allow_inherit ) {
			$modes = array( 'inherit' => __( 'Use the default (Access by plan tab)', 'pdf-generator-for-wp' ) ) + $modes;
		}
		$id = sanitize_html_class( $name );
		echo '<div class="pgfw-access-rule" id="' . esc_attr( $id ) . '">';
		foreach ( $modes as $value => $label ) {
			printf(
				'<label style="display:block;margin:2px 0;"><input type="radio" name="%1$s[mode]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $value ),
				checked( $rule['mode'], $value, false ),
				esc_html( $label )
			);
		}

		$groups = array(
			'roles' => array( __( 'Roles', 'pdf-generator-for-wp' ), array_map( 'translate_user_role', wp_roles()->get_names() ), '' ),
			'plans' => array(
				__( 'Membership plans', 'pdf-generator-for-wp' ),
				PGFW_Access_Providers::membership_plans(),
				PGFW_Access_Providers::has_membership() ? __( 'No plans yet.', 'pdf-generator-for-wp' ) : __( 'Install Membership For WooCommerce by WP Swings to restrict by plan.', 'pdf-generator-for-wp' ),
			),
			'subscriptions' => array(
				__( 'Active subscription to', 'pdf-generator-for-wp' ),
				PGFW_Access_Providers::subscription_products(),
				PGFW_Access_Providers::has_subscriptions() ? __( 'No subscription products yet.', 'pdf-generator-for-wp' ) : __( 'Install Subscriptions For WooCommerce by WP Swings to restrict by subscription.', 'pdf-generator-for-wp' ),
			),
		);
		echo '<div class="pgfw-access-who" style="margin:6px 0 0 22px;">';
		foreach ( $groups as $key => $group ) {
			echo '<p style="margin:8px 0 2px;"><strong>' . esc_html( $group[0] ) . '</strong></p>';
			if ( ! $group[1] ) {
				echo '<p class="description" style="margin:0;">' . esc_html( $group[2] ) . '</p>';
			}
			echo '<div style="max-height:150px;overflow:auto;">';
			foreach ( $group[1] as $value => $label ) {
				printf(
					'<label style="display:block;"><input type="checkbox" name="%1$s[%2$s][]" value="%3$s" %4$s> %5$s</label>',
					esc_attr( $name ),
					esc_attr( $key ),
					esc_attr( $value ),
					checked( in_array( 'roles' === $key ? (string) $value : (int) $value, $rule[ $key ], true ), true, false ),
					esc_html( $label )
				);
			}
			echo '</div>';
			if ( 'subscriptions' === $key && PGFW_Access_Providers::has_subscriptions() ) {
				printf(
					'<label style="display:block;margin-top:2px;"><input type="checkbox" name="%1$s[any_subscription]" value="1" %2$s> %3$s</label>',
					esc_attr( $name ),
					checked( $rule['any_subscription'], true, false ),
					esc_html__( 'Any active subscription', 'pdf-generator-for-wp' )
				);
			}
		}
		echo '<p class="description" style="margin-top:6px;">' . esc_html__( 'A user who matches any one of the ticked items gets access.', 'pdf-generator-for-wp' ) . '</p>';
		echo '</div></div>';
	}
}
