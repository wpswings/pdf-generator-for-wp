<?php
/**
 * {{user.*}} resolver (the context user, default: current user).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Smart_Tag_Resolver_User.
 */
class PGFW_Smart_Tag_Resolver_User implements PGFW_Smart_Tag_Resolver {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'user';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'id'           => __( 'User ID', 'pdf-generator-for-wp' ),
			'display_name' => __( 'Display name', 'pdf-generator-for-wp' ),
			'first_name'   => __( 'First name', 'pdf-generator-for-wp' ),
			'last_name'    => __( 'Last name', 'pdf-generator-for-wp' ),
			'email'        => __( 'Email', 'pdf-generator-for-wp' ),
			'login'        => __( 'Username', 'pdf-generator-for-wp' ),
			'role'         => __( 'Role', 'pdf-generator-for-wp' ),
			'registered'   => __( 'Registration date', 'pdf-generator-for-wp' ),
			'meta.KEY'     => __( 'User meta value (public keys only)', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve. Guests resolve to empty strings.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return string|int|null
	 */
	public function resolve( $key, array $context ) {
		$user = isset( $context['user'] ) ? $context['user'] : null;
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return array_key_exists( strtok( $key, '.' ), $this->get_tags() ) || 0 === strpos( $key, 'meta.' ) ? '' : null;
		}

		if ( 0 === strpos( $key, 'meta.' ) ) {
			$meta_key = substr( $key, 5 );
			if ( '' === $meta_key || is_protected_meta( $meta_key, 'user' ) || in_array( $meta_key, array( 'session_tokens', 'user_pass' ), true ) ) {
				return null;
			}
			$value = get_user_meta( $user->ID, $meta_key, true );
			return is_scalar( $value ) ? $value : null;
		}

		switch ( $key ) {
			case 'id':
				return $user->ID;
			case 'display_name':
				return $user->display_name;
			case 'first_name':
				return $user->first_name;
			case 'last_name':
				return $user->last_name;
			case 'email':
				return $user->user_email;
			case 'login':
				return $user->user_login;
			case 'role':
				$roles = $user->roles;
				return $roles ? translate_user_role( ucfirst( (string) reset( $roles ) ) ) : '';
			case 'registered':
				return mysql2date( get_option( 'date_format' ), $user->user_registered );
		}
		return null;
	}

	/**
	 * Never HTML.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		return false;
	}
}
