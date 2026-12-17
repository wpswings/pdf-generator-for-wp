<?php
/**
 * Settings REST controller.
 *
 * GET    /pgfw/v1/settings          All groups.
 * GET    /pgfw/v1/settings/{group}  One group (values + field list).
 * POST   /pgfw/v1/settings/{group}  Partial update; only fields that exist on the settings tab are accepted.
 *
 * Secrets (password/token/secret fields) are masked as "********" in responses; sending the mask back keeps the stored value.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/rest
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Settings_REST_Controller.
 */
class PGFW_Settings_REST_Controller extends WP_REST_Controller {

	/**
	 * Mask returned for secret values.
	 */
	const MASK = '********';

	/**
	 * Admin instance used to read field definitions.
	 *
	 * @var Pdf_Generator_For_Wp_Admin|null
	 */
	private $admin = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'pgfw/v1';
		$this->rest_base = 'settings';
	}

	/**
	 * Settings groups: slug => [ option, admin method ].
	 *
	 * @return array
	 */
	public function get_groups() {
		$groups = array(
			'general'       => array( 'pgfw_general_settings_save', 'pgfw_admin_general_settings_page' ),
			'display'       => array( 'pgfw_save_admin_display_settings', 'pgfw_admin_display_settings_page' ),
			'header'        => array( 'pgfw_header_setting_submit', 'pgfw_admin_header_settings_page' ),
			'footer'        => array( 'pgfw_footer_setting_submit', 'pgfw_admin_footer_settings_page' ),
			'body'          => array( 'pgfw_body_save_settings', 'pgfw_admin_body_settings_page' ),
			'advanced'      => array( 'pgfw_advanced_save_settings', 'pgfw_admin_advanced_settings_page' ),
			'meta_fields'   => array( 'pgfw_meta_fields_save_settings', 'pgfw_admin_meta_fields_settings_page' ),
			'pdf_upload'    => array( 'pgfw_pdf_upload_save_settings', 'pgfw_admin_pdf_upload_settings_page' ),
			'cloud_storage' => array( 'pgfw_cloud_storage_save_settings', 'pgfw_admin_cloud_storage_settings_page' ),
		);

		/**
		 * Filter the settings groups exposed over REST.
		 *
		 * @since 1.7.0
		 * @param array $groups slug => array( option name, Pdf_Generator_For_Wp_Admin method ).
		 */
		return (array) apply_filters( 'pgfw_rest_settings_groups', $groups );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<group>[a-z_]+)',
			array(
				'args' => array(
					'group' => array(
						'type' => 'string',
						'enum' => array_keys( $this->get_groups() ),
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Only admins.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function permissions_check( $request ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to manage PDF settings.', 'pdf-generator-for-wp' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * All groups.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		$data = array();
		foreach ( array_keys( $this->get_groups() ) as $group ) {
			$data[ $group ] = $this->get_values( $group );
		}
		return rest_ensure_response( $data );
	}

	/**
	 * One group.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$group = $request['group'];
		if ( ! isset( $this->get_groups()[ $group ] ) ) {
			return new WP_Error( 'pgfw_rest_unknown_group', __( 'Unknown settings group.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'group'  => $group,
				'values' => $this->get_values( $group ),
				'fields' => $this->get_fields( $group ),
			)
		);
	}

	/**
	 * Partial update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$group  = $request['group'];
		$groups = $this->get_groups();
		if ( ! isset( $groups[ $group ] ) ) {
			return new WP_Error( 'pgfw_rest_unknown_group', __( 'Unknown settings group.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		$input = $request->get_json_params();
		if ( empty( $input ) ) {
			$input = $request->get_body_params();
		}
		if ( ! is_array( $input ) || empty( $input ) ) {
			return new WP_Error( 'pgfw_rest_empty', __( 'No settings were sent.', 'pdf-generator-for-wp' ), array( 'status' => 400 ) );
		}

		$fields  = $this->get_fields( $group );
		$option  = $groups[ $group ][0];
		$stored  = get_option( $option, array() );
		$stored  = is_array( $stored ) ? $stored : array();
		$changed = array();
		$ignored = array();

		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $fields[ $key ] ) || 'file' === $fields[ $key ] ) {
				$ignored[] = $key;
				continue;
			}
			if ( self::MASK === $value && $this->is_secret( $key, $fields[ $key ] ) ) {
				continue;
			}
			$stored[ $key ]  = is_array( $value ) ? map_deep( $value, 'sanitize_text_field' ) : sanitize_text_field( (string) $value );
			$changed[ $key ] = true;
		}

		if ( $changed ) {
			update_option( $option, $stored );

			/**
			 * Fires after settings were updated over REST.
			 *
			 * @since 1.7.0
			 * @param string $group   Group slug.
			 * @param array  $changed Changed keys.
			 * @param array  $stored  Full option value.
			 */
			do_action( 'pgfw_rest_settings_updated', $group, array_keys( $changed ), $stored );
		}

		return rest_ensure_response(
			array(
				'group'   => $group,
				'updated' => array_keys( $changed ),
				'ignored' => $ignored,
				'values'  => $this->get_values( $group ),
			)
		);
	}

	/**
	 * Stored values of a group, secrets masked.
	 *
	 * @param string $group Group.
	 * @return array
	 */
	public function get_values( $group ) {
		$groups = $this->get_groups();
		$values = get_option( $groups[ $group ][0], array() );
		$values = is_array( $values ) ? $values : array();
		$fields = $this->get_fields( $group );
		foreach ( $values as $key => $value ) {
			if ( $this->is_secret( $key, isset( $fields[ $key ] ) ? $fields[ $key ] : '' ) && '' !== $value && null !== $value ) {
				$values[ $key ] = self::MASK;
			}
		}
		return $values;
	}

	/**
	 * Editable fields of a group: id => type, read from the settings tab definition.
	 *
	 * @param string $group Group.
	 * @return array
	 */
	public function get_fields( $group ) {
		$groups = $this->get_groups();
		$admin  = $this->admin();
		$method = $groups[ $group ][1];
		if ( ! $admin || ! is_callable( array( $admin, $method ) ) ) {
			return array();
		}
		$definition = (array) call_user_func( array( $admin, $method ), array() );
		$fields     = array();
		foreach ( $definition as $field ) {
			if ( ! is_array( $field ) || empty( $field['type'] ) || in_array( $field['type'], array( 'button', 'submit', 'reset' ), true ) ) {
				continue;
			}
			if ( 'multi' === $field['type'] && ! empty( $field['value'] ) && is_array( $field['value'] ) ) {
				foreach ( $field['value'] as $sub ) {
					if ( ! empty( $sub['id'] ) ) {
						$fields[ $sub['id'] ] = isset( $sub['type'] ) ? $sub['type'] : 'text';
					}
				}
			} elseif ( 'multiwithcheck' === $field['type'] && ! empty( $field['value'] ) && is_array( $field['value'] ) ) {
				foreach ( $field['value'] as $sub ) {
					if ( ! empty( $sub['name'] ) ) {
						$fields[ $sub['name'] ] = isset( $sub['type'] ) ? $sub['type'] : 'text';
					}
					if ( ! empty( $sub['checkbox_id'] ) ) {
						$fields[ $sub['checkbox_id'] ] = 'checkbox';
					}
				}
			} elseif ( ! empty( $field['id'] ) ) {
				$fields[ $field['id'] ] = $field['type'];
			}
		}
		return $fields;
	}

	/**
	 * Whether a field holds a secret.
	 *
	 * @param string $key  Field ID.
	 * @param string $type Field type.
	 * @return bool
	 */
	private function is_secret( $key, $type ) {
		return 'password' === $type || (bool) preg_match( '/(password|secret|token)/i', $key );
	}

	/**
	 * Admin class instance (not loaded on REST requests by default).
	 *
	 * @return Pdf_Generator_For_Wp_Admin|null
	 */
	private function admin() {
		if ( null === $this->admin ) {
			if ( ! class_exists( 'Pdf_Generator_For_Wp_Admin' ) ) {
				require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/class-pdf-generator-for-wp-admin.php';
			}
			$this->admin = class_exists( 'Pdf_Generator_For_Wp_Admin' ) ? new Pdf_Generator_For_Wp_Admin( 'pdf-generator-for-wp', defined( 'PDF_GENERATOR_FOR_WP_VERSION' ) ? PDF_GENERATOR_FOR_WP_VERSION : '' ) : null;
		}
		return $this->admin;
	}
}
