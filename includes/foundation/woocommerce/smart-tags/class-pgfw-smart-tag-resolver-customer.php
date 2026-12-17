<?php
/**
 * {{customer.*}} smart tags (order billing/shipping details).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer resolver.
 */
class PGFW_Smart_Tag_Resolver_Customer extends PGFW_Smart_Tag_Resolver_Order_Base {

	/**
	 * HTML keys.
	 *
	 * @var string[]
	 */
	protected $html_keys = array( 'billing_address', 'shipping_address' );

	/**
	 * Address fields allowed in billing.FIELD / shipping.FIELD.
	 *
	 * @var string[]
	 */
	private $address_fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'customer';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'id'               => __( 'Customer user ID (0 for guests)', 'pdf-generator-for-wp' ),
			'name'             => __( 'Billing full name', 'pdf-generator-for-wp' ),
			'first_name'       => __( 'Billing first name', 'pdf-generator-for-wp' ),
			'last_name'        => __( 'Billing last name', 'pdf-generator-for-wp' ),
			'company'          => __( 'Billing company', 'pdf-generator-for-wp' ),
			'email'            => __( 'Billing email', 'pdf-generator-for-wp' ),
			'phone'            => __( 'Billing phone', 'pdf-generator-for-wp' ),
			'billing_address'  => __( 'Formatted billing address (HTML)', 'pdf-generator-for-wp' ),
			'shipping_address' => __( 'Formatted shipping address (HTML)', 'pdf-generator-for-wp' ),
			'billing.FIELD'    => __( 'Billing field: first_name, last_name, company, address_1, address_2, city, state, postcode, country, email, phone', 'pdf-generator-for-wp' ),
			'shipping.FIELD'   => __( 'Shipping field: first_name, last_name, company, address_1, address_2, city, state, postcode, country, phone', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return mixed
	 */
	public function resolve( $key, array $context ) {
		$order = $this->get_order( $context );
		if ( ! $order ) {
			return $this->empty_value( $key );
		}
		$parts = explode( '.', $key, 2 );
		if ( 2 === count( $parts ) && in_array( $parts[0], array( 'billing', 'shipping' ), true ) ) {
			if ( ! in_array( $parts[1], $this->address_fields, true ) ) {
				return null;
			}
			$getter = 'get_' . $parts[0] . '_' . $parts[1];
			return is_callable( array( $order, $getter ) ) ? $order->$getter() : '';
		}
		switch ( $key ) {
			case 'id':
				return $order->get_customer_id();
			case 'name':
				return trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			case 'first_name':
				return $order->get_billing_first_name();
			case 'last_name':
				return $order->get_billing_last_name();
			case 'company':
				return $order->get_billing_company();
			case 'email':
				return $order->get_billing_email();
			case 'phone':
				return $order->get_billing_phone();
			case 'billing_address':
				return wp_kses_post( (string) $order->get_formatted_billing_address() );
			case 'shipping_address':
				return wp_kses_post( (string) $order->get_formatted_shipping_address() );
		}
		return null;
	}
}
