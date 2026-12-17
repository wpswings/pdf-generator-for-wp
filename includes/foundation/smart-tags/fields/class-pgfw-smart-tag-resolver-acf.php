<?php
/**
 * Advanced Custom Fields smart tags: {{acf.FIELD}}, {{acf.user.FIELD}}, {{acf.option.FIELD}}.
 *
 * Values come from get_field(), so they follow each field's "return format".
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags/fields
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ACF resolver.
 */
class PGFW_Smart_Tag_Resolver_ACF extends PGFW_Smart_Tag_Resolver_Fields {

	/**
	 * ACF options pages share one store: {{acf.option.FIELD}}.
	 *
	 * @var bool
	 */
	protected $option_pages = false;

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'acf';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return function_exists( 'get_field' ) && function_exists( 'acf_get_field' );
	}

	/**
	 * ACF post ID for a scope.
	 *
	 * @param array $scope Scope.
	 * @return string|int|null
	 */
	private function acf_id( array $scope ) {
		if ( 'option' === $scope['type'] ) {
			return 'option';
		}
		if ( ! $scope['id'] ) {
			return null;
		}
		return 'user' === $scope['type'] ? 'user_' . $scope['id'] : $scope['id'];
	}

	/**
	 * Value.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return mixed
	 */
	protected function get_value( $name, array $scope ) {
		$id = $this->acf_id( $scope );
		return null === $id ? null : get_field( $name, $id );
	}

	/**
	 * Type.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return string
	 */
	protected function get_type( $name, array $scope ) {
		$id    = $this->acf_id( $scope );
		$field = $id ? get_field_object( $name, $id, false, false ) : false;
		if ( ! $field ) {
			$field = acf_get_field( $name );
		}
		return is_array( $field ) && isset( $field['type'] ) ? (string) $field['type'] : '';
	}

	/**
	 * Fields of all field groups.
	 *
	 * @return array
	 */
	protected function get_field_list() {
		$list = array();
		if ( ! function_exists( 'acf_get_field_groups' ) ) {
			return $list;
		}
		foreach ( acf_get_field_groups() as $group ) {
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				if ( ! empty( $field['name'] ) ) {
					$list[ $field['name'] ] = $field['label'];
				}
			}
		}
		return $list;
	}
}
