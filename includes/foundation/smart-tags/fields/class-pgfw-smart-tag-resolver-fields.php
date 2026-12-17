<?php
/**
 * Base for custom-field plugin smart tags (ACF, Meta Box, JetEngine).
 *
 * Key forms (GROUP is acf, metabox or jetengine):
 *   {{GROUP.FIELD}}             field of the context post
 *   {{GROUP.FIELD.SUB}}         part of an array value: {{acf.photo.alt}}, {{acf.gallery.url}}, {{acf.link.title}}
 *   {{GROUP.FIELD.img}}         image field as <img> tag(s)
 *   {{GROUP.user.FIELD}}        field of the context user
 *   {{GROUP.option.FIELD}}      options page field (Meta Box / JetEngine: {{GROUP.option.PAGE.FIELD}})
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags/fields
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom field resolver base.
 */
abstract class PGFW_Smart_Tag_Resolver_Fields implements PGFW_Smart_Tag_Resolver {

	/**
	 * Field types whose value is HTML.
	 *
	 * @var string[]
	 */
	protected $html_types = array( 'wysiwyg', 'oembed' );

	/**
	 * Field types holding attachments.
	 *
	 * @var string[]
	 */
	protected $media_types = array( 'image', 'file', 'gallery', 'media', 'single_image', 'image_advanced', 'image_upload', 'file_advanced', 'file_upload', 'single_file' );

	/**
	 * Whether the field plugin is active.
	 *
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * Raw value of a field.
	 *
	 * @param string $name  Field name.
	 * @param array  $scope Parsed scope: type (post|user|option), id, page.
	 * @return mixed
	 */
	abstract protected function get_value( $name, array $scope );

	/**
	 * Field type ('' when unknown).
	 *
	 * @param string $name  Field name.
	 * @param array  $scope Scope.
	 * @return string
	 */
	abstract protected function get_type( $name, array $scope );

	/**
	 * Known fields: name => label.
	 *
	 * @return array
	 */
	abstract protected function get_field_list();

	/**
	 * Whether option keys carry a page segment ({{GROUP.option.PAGE.FIELD}}).
	 *
	 * @var bool
	 */
	protected $option_pages = true;

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		$group = $this->get_group();
		$tags  = array(
			'FIELD'                                              => __( 'Field of the current post', 'pdf-generator-for-wp' ),
			'FIELD.SUB'                                          => __( 'Part of an array value, e.g. photo.alt, link.title', 'pdf-generator-for-wp' ),
			'FIELD.img'                                          => __( 'Image field as an image (HTML)', 'pdf-generator-for-wp' ),
			'user.FIELD'                                         => __( 'Field of the user', 'pdf-generator-for-wp' ),
			( $this->option_pages ? 'option.PAGE.FIELD' : 'option.FIELD' ) => __( 'Options page field', 'pdf-generator-for-wp' ),
		);
		foreach ( $this->safe_field_list() as $name => $label ) {
			/* translators: %s: field label */
			$tags[ $name ] = sprintf( __( 'Field: %s', 'pdf-generator-for-wp' ), $label );
		}

		/**
		 * Filter the listed custom field tags.
		 *
		 * @param array  $tags  Tags.
		 * @param string $group Group.
		 */
		return (array) apply_filters( 'pgfw_field_smart_tags', $tags, $group );
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return string|null
	 */
	public function resolve( $key, array $context ) {
		$parsed = $this->parse_key( $key, $context );
		if ( ! $parsed ) {
			return null;
		}
		list( $name, $sub, $scope ) = $parsed;

		try {
			$value = $this->get_value( $name, $scope );
			$type  = $this->get_type( $name, $scope );
		} catch ( Throwable $e ) {
			return '';
		}

		/**
		 * Filter a custom field value before it is turned into text.
		 *
		 * @param mixed  $value Value.
		 * @param string $name  Field name.
		 * @param string $type  Field type.
		 * @param array  $scope Scope.
		 * @param string $group Group (acf, metabox, jetengine).
		 */
		$value = apply_filters( 'pgfw_field_smart_tag_value', $value, $name, $type, $scope, $this->get_group() );

		if ( 'img' === $sub ) {
			return $this->images_html( $value );
		}
		$value = $this->normalize( $value, $type, $name );
		if ( in_array( $type, $this->media_types, true ) ) {
			$value = $this->expand_attachments( $value );
		}
		if ( '' !== $sub ) {
			$value = $this->pluck( $value, $sub );
		}
		return $this->to_text( $value );
	}

	/**
	 * HTML keys: .img and HTML field types.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		$parsed = $this->parse_key( $key, array() );
		if ( ! $parsed ) {
			return false;
		}
		if ( 'img' === $parsed[1] ) {
			return true;
		}
		try {
			return '' === $parsed[1] && in_array( $this->get_type( $parsed[0], $parsed[2] ), $this->html_types, true );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Split a key into field name, sub key and scope.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return array|null array( name, sub, scope )
	 */
	protected function parse_key( $key, array $context ) {
		$parts = explode( '.', (string) $key );
		$scope = array(
			'type' => 'post',
			'id'   => 0,
			'page' => '',
		);

		if ( 'user' === $parts[0] && count( $parts ) > 1 ) {
			array_shift( $parts );
			$user          = isset( $context['user'] ) ? $context['user'] : null;
			$scope['type'] = 'user';
			$scope['id']   = $user instanceof WP_User ? (int) $user->ID : (int) $user;
		} elseif ( 'option' === $parts[0] && count( $parts ) > ( $this->option_pages ? 2 : 1 ) ) {
			array_shift( $parts );
			$scope['type'] = 'option';
			if ( $this->option_pages ) {
				$scope['page'] = array_shift( $parts );
			}
		} else {
			$post        = isset( $context['post'] ) ? $context['post'] : null;
			$scope['id'] = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
		}

		$name = array_shift( $parts );
		if ( null === $name || '' === $name ) {
			return null;
		}
		return array( $name, implode( '.', $parts ), $scope );
	}

	/**
	 * Plugin-specific value clean-up before text conversion.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Field type.
	 * @param string $name  Field name.
	 * @return mixed
	 */
	protected function normalize( $value, $type, $name ) {
		unset( $type, $name );
		return $value;
	}

	/**
	 * IDs (single, list or comma string) to objects with a loader, e.g. get_post.
	 *
	 * @param mixed    $value  Value.
	 * @param callable $loader Loader.
	 * @return mixed
	 */
	protected function load_ids( $value, $loader ) {
		if ( is_string( $value ) && preg_match( '/^\d+(\s*,\s*\d+)*$/', $value ) ) {
			$value = array_map( 'intval', explode( ',', $value ) );
		}
		if ( is_numeric( $value ) ) {
			$object = call_user_func( $loader, (int) $value );
			return $object ? $object : '';
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $item ) {
				$out[] = is_numeric( $item ) ? call_user_func( $loader, (int) $item ) : $item;
			}
			return array_values( array_filter( $out ) );
		}
		return $value;
	}

	/**
	 * Field list without failing the whole tag list.
	 *
	 * @return array
	 */
	protected function safe_field_list() {
		try {
			return (array) $this->get_field_list();
		} catch ( Throwable $e ) {
			return array();
		}
	}

	/**
	 * Attachment IDs (or lists / comma strings of them) to attachment arrays.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	protected function expand_attachments( $value ) {
		if ( is_string( $value ) && preg_match( '/^\d+(\s*,\s*\d+)*$/', $value ) ) {
			$value = array_map( 'intval', explode( ',', $value ) );
			return 1 === count( $value ) ? $this->attachment( $value[0] ) : array_map( array( $this, 'attachment' ), $value );
		}
		if ( is_int( $value ) ) {
			return $this->attachment( $value );
		}
		if ( is_array( $value ) && $value && ! isset( $value['url'] ) ) {
			$out = array();
			foreach ( $value as $item ) {
				$out[] = is_numeric( $item ) ? $this->attachment( (int) $item ) : $item;
			}
			return $out;
		}
		return $value;
	}

	/**
	 * Attachment array (id, url, alt, title, caption, filename).
	 *
	 * @param int $id Attachment ID.
	 * @return array|string
	 */
	protected function attachment( $id ) {
		$url = wp_get_attachment_url( $id );
		if ( ! $url ) {
			return '';
		}
		return array(
			'id'       => $id,
			'url'      => $url,
			'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'title'    => get_the_title( $id ),
			'caption'  => wp_get_attachment_caption( $id ),
			'filename' => wp_basename( $url ),
		);
	}

	/**
	 * Take a sub key from an array/object value (or from each item of a list).
	 *
	 * @param mixed  $value Value.
	 * @param string $sub   Sub key (dots for deeper levels).
	 * @return mixed
	 */
	protected function pluck( $value, $sub ) {
		foreach ( explode( '.', $sub ) as $part ) {
			if ( is_object( $value ) ) {
				$value = isset( $value->$part ) ? $value->$part : '';
			} elseif ( is_array( $value ) && array_key_exists( $part, $value ) ) {
				$value = $value[ $part ];
			} elseif ( is_array( $value ) && wp_is_numeric_array( $value ) ) {
				$items = array();
				foreach ( $value as $item ) {
					$items[] = $this->pluck( $item, $part );
				}
				$value = $items;
			} else {
				return '';
			}
		}
		return $value;
	}

	/**
	 * Plain text of any field value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	protected function to_text( $value ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? __( 'Yes', 'pdf-generator-for-wp' ) : __( 'No', 'pdf-generator-for-wp' );
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		if ( $value instanceof WP_Post ) {
			return get_the_title( $value );
		}
		if ( $value instanceof WP_User ) {
			return $value->display_name;
		}
		if ( $value instanceof WP_Term ) {
			return $value->name;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return '';
		}
		// Single attachment, link or file.
		if ( isset( $value['url'] ) && is_scalar( $value['url'] ) ) {
			return (string) $value['url'];
		}
		$rows  = wp_is_numeric_array( $value ) && $value && count( array_filter( $value, 'is_array' ) ) === count( $value ) && ! isset( reset( $value )['url'] );
		$parts = array();
		foreach ( $value as $item ) {
			$text = $this->to_text( $item );
			if ( '' !== $text ) {
				$parts[] = $text;
			}
		}
		return implode( $rows ? '; ' : ', ', $parts );
	}

	/**
	 * <img> tags for an image value (ID, URL, attachment array or list).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	protected function images_html( $value ) {
		$value = $this->expand_attachments( $value );
		$list  = is_array( $value ) && wp_is_numeric_array( $value ) ? $value : array( $value );
		$html  = '';
		foreach ( $list as $item ) {
			$url = is_array( $item ) && isset( $item['url'] ) ? $item['url'] : ( is_string( $item ) ? $item : '' );
			if ( ! is_string( $url ) || ! preg_match( '#^(https?:)?//|^/#i', $url ) ) {
				continue;
			}
			$alt   = is_array( $item ) && isset( $item['alt'] ) ? $item['alt'] : '';
			$html .= '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" style="max-width:100%;height:auto;">';
		}
		return $html;
	}
}
