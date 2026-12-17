<?php
/**
 * Meta Box smart tags: {{metabox.FIELD}}, {{metabox.user.FIELD}}, {{metabox.option.OPTION_NAME.FIELD}}.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags/fields
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta Box resolver.
 */
class PGFW_Smart_Tag_Resolver_Metabox extends PGFW_Smart_Tag_Resolver_Fields {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'metabox';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return function_exists( 'rwmb_get_value' );
	}

	/**
	 * Meta Box args + object ID for a scope.
	 *
	 * @param array $scope Scope.
	 * @return array|null array( args, object_id )
	 */
	private function target( array $scope ) {
		if ( 'option' === $scope['type'] ) {
			return array( array( 'object_type' => 'setting' ), $scope['page'] );
		}
		if ( ! $scope['id'] ) {
			return null;
		}
		return array( 'user' === $scope['type'] ? array( 'object_type' => 'user' ) : array(), $scope['id'] );
	}

	/**
	 * Value.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return mixed
	 */
	protected function get_value( $name, array $scope ) {
		$target = $this->target( $scope );
		return $target ? rwmb_get_value( $name, $target[0], $target[1] ) : null;
	}

	/**
	 * Type from the registered meta boxes.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return string
	 */
	protected function get_type( $name, array $scope ) {
		$field = $this->find_field( $name );
		return $field && isset( $field['type'] ) ? (string) $field['type'] : '';
	}

	/**
	 * Turn stored IDs into posts, users and terms.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @param string $name  Name.
	 * @return mixed
	 */
	protected function normalize( $value, $type, $name ) {
		if ( 'post' === $type ) {
			return $this->load_ids( $value, 'get_post' );
		}
		if ( 'user' === $type ) {
			return $this->load_ids( $value, 'get_userdata' );
		}
		if ( in_array( $type, array( 'select', 'select_advanced', 'radio', 'checkbox_list', 'button_group', 'image_select' ), true ) ) {
			$field   = $this->find_field( $name );
			$options = $field && isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
			if ( $options ) {
				$map = function ( $v ) use ( $options ) {
					return is_scalar( $v ) && isset( $options[ $v ] ) && is_scalar( $options[ $v ] ) ? $options[ $v ] : $v;
				};
				return is_array( $value ) ? array_map( $map, $value ) : $map( $value );
			}
		}
		if ( 'checkbox' === $type || 'switch' === $type ) {
			return (bool) $value;
		}
		return $value;
	}

	/**
	 * All registered fields (top level), by ID.
	 *
	 * @return array
	 */
	private function fields() {
		$fields = array();
		if ( ! function_exists( 'rwmb_get_registry' ) ) {
			return $fields;
		}
		foreach ( rwmb_get_registry( 'meta_box' )->all() as $meta_box ) {
			$config = isset( $meta_box->meta_box ) && is_array( $meta_box->meta_box ) ? $meta_box->meta_box : array();
			foreach ( isset( $config['fields'] ) ? (array) $config['fields'] : array() as $field ) {
				if ( ! empty( $field['id'] ) && ! isset( $fields[ $field['id'] ] ) ) {
					$fields[ $field['id'] ] = $field;
				}
			}
		}
		return $fields;
	}

	/**
	 * Field settings by ID.
	 *
	 * @param string $name ID.
	 * @return array|null
	 */
	private function find_field( $name ) {
		$fields = $this->fields();
		return isset( $fields[ $name ] ) ? $fields[ $name ] : null;
	}

	/**
	 * Field list.
	 *
	 * @return array
	 */
	protected function get_field_list() {
		$list = array();
		foreach ( $this->fields() as $id => $field ) {
			$list[ $id ] = ! empty( $field['name'] ) ? $field['name'] : $id;
		}
		return $list;
	}
}
