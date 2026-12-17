<?php
/**
 * JetEngine smart tags: {{jetengine.FIELD}}, {{jetengine.user.FIELD}}, {{jetengine.option.PAGE_SLUG.FIELD}}.
 *
 * JetEngine stores plain meta, so values are read from post/user meta and options
 * and formatted from the registered field settings (checkbox, switcher, timestamps, posts, media, repeater).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags/fields
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JetEngine resolver.
 */
class PGFW_Smart_Tag_Resolver_JetEngine extends PGFW_Smart_Tag_Resolver_Fields {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'jetengine';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return function_exists( 'jet_engine' );
	}

	/**
	 * Value.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return mixed
	 */
	protected function get_value( $name, array $scope ) {
		if ( 'option' === $scope['type'] ) {
			$page = get_option( $scope['page'], array() );
			if ( is_array( $page ) && array_key_exists( $name, $page ) ) {
				return $page[ $name ];
			}
			// Options pages set to store each field separately.
			return get_option( $scope['page'] . '_' . $name, null );
		}
		if ( ! $scope['id'] ) {
			return null;
		}
		return 'user' === $scope['type'] ? get_user_meta( $scope['id'], $name, true ) : get_post_meta( $scope['id'], $name, true );
	}

	/**
	 * Type.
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
	 * Format by field type.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @param string $name  Name.
	 * @return mixed
	 */
	protected function normalize( $value, $type, $name ) {
		$field = $this->find_field( $name );
		switch ( $type ) {
			case 'switcher':
				return in_array( $value, array( true, 'true', 1, '1', 'on', 'yes' ), true );
			case 'checkbox':
				$checked = array();
				foreach ( (array) $value as $k => $v ) {
					if ( is_string( $k ) && ! is_numeric( $k ) ) {
						if ( in_array( $v, array( true, 'true', 1, '1' ), true ) ) {
							$checked[] = $k;
						}
					} elseif ( '' !== (string) $v ) {
						$checked[] = $v;
					}
				}
				return $this->option_labels( $checked, $field );
			case 'select':
			case 'radio':
				return $this->option_labels( $value, $field );
			case 'date':
			case 'datetime-local':
			case 'time':
				if ( ! empty( $field['is_timestamp'] ) && is_numeric( $value ) ) {
					$formats = array(
						'date'           => get_option( 'date_format' ),
						'time'           => get_option( 'time_format' ),
						'datetime-local' => get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
					);
					return wp_date( $formats[ $type ], (int) $value );
				}
				return $value;
			case 'posts':
				return $this->load_ids( $value, 'get_post' );
			case 'repeater':
				return is_array( $value ) ? array_values( $value ) : $value;
		}
		return $value;
	}

	/**
	 * Option values to labels.
	 *
	 * @param mixed      $value Value(s).
	 * @param array|null $field Field.
	 * @return mixed
	 */
	private function option_labels( $value, $field ) {
		$labels = array();
		foreach ( $field && ! empty( $field['options'] ) ? (array) $field['options'] : array() as $key => $option ) {
			if ( is_array( $option ) && isset( $option['key'] ) ) {
				$labels[ $option['key'] ] = isset( $option['value'] ) ? $option['value'] : $option['key'];
			} elseif ( is_scalar( $option ) ) {
				$labels[ $key ] = $option;
			}
		}
		$map = function ( $v ) use ( $labels ) {
			return is_scalar( $v ) && isset( $labels[ $v ] ) ? $labels[ $v ] : $v;
		};
		return is_array( $value ) ? array_map( $map, $value ) : $map( $value );
	}

	/**
	 * Registered fields by name.
	 *
	 * @return array
	 */
	private function fields() {
		$groups = array();
		$engine = function_exists( 'jet_engine' ) ? jet_engine() : null;
		if ( $engine && isset( $engine->meta_boxes ) && is_object( $engine->meta_boxes ) && method_exists( $engine->meta_boxes, 'get_registered_fields' ) ) {
			$groups = (array) $engine->meta_boxes->get_registered_fields();
		}

		/**
		 * Filter the JetEngine field definitions: array( object => array( field settings ) ).
		 *
		 * @param array $groups Groups of field settings.
		 */
		$groups = (array) apply_filters( 'pgfw_jetengine_fields', $groups );

		$fields = array();
		foreach ( $groups as $group ) {
			foreach ( (array) $group as $field ) {
				if ( is_array( $field ) && ! empty( $field['name'] ) && ( empty( $field['object_type'] ) || 'field' === $field['object_type'] ) && ! isset( $fields[ $field['name'] ] ) ) {
					$fields[ $field['name'] ] = $field;
				}
			}
		}
		return $fields;
	}

	/**
	 * Field by name.
	 *
	 * @param string $name Name.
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
		foreach ( $this->fields() as $name => $field ) {
			$list[ $name ] = ! empty( $field['title'] ) ? $field['title'] : $name;
		}
		return $list;
	}
}
