<?php
/**
 * Plan sources: WP Swings Membership For WooCommerce and Subscriptions For WooCommerce.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/access
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads plans and what a user holds from the WP Swings plugins.
 */
class PGFW_Access_Providers {

	/**
	 * Per-request cache of user plans.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Clear the cache (tests, or after a plan change in the same request).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Whether Membership For WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function has_membership() {
		return (bool) apply_filters( 'pgfw_access_has_membership', post_type_exists( 'wps_cpt_membership' ) || defined( 'MEMBERSHIP_FOR_WOOCOMMERCE_VERSION' ) );
	}

	/**
	 * Whether Subscriptions For WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function has_subscriptions() {
		return (bool) apply_filters( 'pgfw_access_has_subscriptions', function_exists( 'wps_sfw_get_meta_data' ) || defined( 'SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION' ) );
	}

	/**
	 * Membership plans: ID => title.
	 *
	 * @return array
	 */
	public static function membership_plans() {
		if ( ! self::has_membership() ) {
			return array();
		}
		$plans = array();
		$posts = get_posts(
			array(
				'post_type'      => 'wps_cpt_membership',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$plans[ $post->ID ] = $post->post_title;
		}
		return $plans;
	}

	/**
	 * Subscription products: ID => name.
	 *
	 * @return array
	 */
	public static function subscription_products() {
		if ( ! self::has_subscriptions() || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$products = array();
		$ids      = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'meta_key'       => '_wps_sfw_product', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
			)
		);
		foreach ( $ids as $id ) {
			$products[ $id ] = get_the_title( $id );
		}
		asort( $products );
		return $products;
	}

	/**
	 * Active membership plan IDs of a user.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function user_plans( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || ! self::has_membership() ) {
			return array();
		}
		if ( isset( self::$cache[ 'plans' . $user_id ] ) ) {
			return self::$cache[ 'plans' . $user_id ];
		}
		$plans   = array();
		$members = get_user_meta( $user_id, 'mfw_membership_id', true );
		foreach ( array_filter( (array) $members ) as $member_id ) {
			if ( 'complete' !== self::meta( $member_id, 'member_status' ) ) {
				continue;
			}
			$plan = self::meta( $member_id, 'plan_obj' );
			if ( is_array( $plan ) && ! empty( $plan['ID'] ) ) {
				$plans[] = (int) $plan['ID'];
			}
		}

		/**
		 * Filter the active membership plans of a user.
		 *
		 * @since 1.7.0
		 * @param int[] $plans   Plan IDs.
		 * @param int   $user_id User ID.
		 */
		$plans = array_values( array_unique( array_map( 'intval', (array) apply_filters( 'pgfw_access_user_plans', $plans, $user_id ) ) ) );

		self::$cache[ 'plans' . $user_id ] = $plans;
		return $plans;
	}

	/**
	 * Product IDs of a user's active subscriptions.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function user_subscriptions( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || ! self::has_subscriptions() ) {
			return array();
		}
		if ( isset( self::$cache[ 'subs' . $user_id ] ) ) {
			return self::$cache[ 'subs' . $user_id ];
		}
		$args = array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
				array(
					'key'   => 'wps_customer_id',
					'value' => $user_id,
				),
			),
		);
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() && function_exists( 'wc_get_orders' ) ) {
			$ids = wc_get_orders(
				array_merge(
					$args,
					array(
						'type'   => 'wps_subscriptions',
						'return' => 'ids',
						'limit'  => -1,
					)
				)
			);
		} else {
			$ids = get_posts(
				array_merge(
					$args,
					array(
						'post_type'   => 'wps_subscriptions',
						'post_status' => 'any',
						'numberposts' => -1,
						'fields'      => 'ids',
					)
				)
			);
		}
		$products = array();
		foreach ( (array) $ids as $id ) {
			if ( 'active' === self::meta( $id, 'wps_subscription_status', 'subscription' ) ) {
				$products[] = (int) self::meta( $id, 'product_id', 'subscription' );
			}
		}

		/**
		 * Filter the product IDs of a user's active subscriptions.
		 *
		 * @since 1.7.0
		 * @param int[] $products Product IDs.
		 * @param int   $user_id  User ID.
		 */
		$products = array_values( array_unique( array_map( 'intval', (array) apply_filters( 'pgfw_access_user_subscriptions', $products, $user_id ) ) ) );

		self::$cache[ 'subs' . $user_id ] = $products;
		return $products;
	}

	/**
	 * Meta through the plugins' HPOS-aware helpers when available.
	 *
	 * @param int    $id     Object ID.
	 * @param string $key    Key.
	 * @param string $source membership or subscription.
	 * @return mixed
	 */
	private static function meta( $id, $key, $source = 'membership' ) {
		if ( 'subscription' === $source && function_exists( 'wps_sfw_get_meta_data' ) ) {
			return wps_sfw_get_meta_data( $id, $key, true );
		}
		if ( 'membership' === $source && function_exists( 'wps_membership_get_meta_data' ) ) {
			return wps_membership_get_meta_data( $id, $key, true );
		}
		return get_post_meta( $id, $key, true );
	}
}
