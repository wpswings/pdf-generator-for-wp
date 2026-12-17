<?php
/**
 * {{post.*}} resolver.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Smart_Tag_Resolver_Post.
 */
class PGFW_Smart_Tag_Resolver_Post implements PGFW_Smart_Tag_Resolver {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'post';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'id'             => __( 'Post ID', 'pdf-generator-for-wp' ),
			'title'          => __( 'Post title', 'pdf-generator-for-wp' ),
			'content'        => __( 'Post content (HTML)', 'pdf-generator-for-wp' ),
			'excerpt'        => __( 'Post excerpt', 'pdf-generator-for-wp' ),
			'url'            => __( 'Post URL', 'pdf-generator-for-wp' ),
			'slug'           => __( 'Post slug', 'pdf-generator-for-wp' ),
			'type'           => __( 'Post type', 'pdf-generator-for-wp' ),
			'status'         => __( 'Post status', 'pdf-generator-for-wp' ),
			'date'           => __( 'Publish date', 'pdf-generator-for-wp' ),
			'modified'       => __( 'Last modified date', 'pdf-generator-for-wp' ),
			'author'         => __( 'Author name', 'pdf-generator-for-wp' ),
			'categories'     => __( 'Categories (comma separated)', 'pdf-generator-for-wp' ),
			'tags'           => __( 'Tags (comma separated)', 'pdf-generator-for-wp' ),
			'featured_image' => __( 'Featured image URL', 'pdf-generator-for-wp' ),
			'meta.KEY'       => __( 'Custom field value (public keys only)', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return string|int|null
	 */
	public function resolve( $key, array $context ) {
		$post = isset( $context['post'] ) ? $context['post'] : null;
		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		if ( 0 === strpos( $key, 'meta.' ) ) {
			$meta_key = substr( $key, 5 );
			if ( '' === $meta_key || ( is_protected_meta( $meta_key, 'post' ) && ! apply_filters( 'pgfw_smart_tag_allow_protected_meta', false, $meta_key, $post ) ) ) {
				return null;
			}
			$value = get_post_meta( $post->ID, $meta_key, true );
			return is_scalar( $value ) ? $value : null;
		}

		switch ( $key ) {
			case 'id':
				return $post->ID;
			case 'title':
				return get_the_title( $post );
			case 'content':
				return apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
			case 'excerpt':
				return get_the_excerpt( $post );
			case 'url':
				return get_permalink( $post );
			case 'slug':
				return $post->post_name;
			case 'type':
				return $post->post_type;
			case 'status':
				return $post->post_status;
			case 'date':
				return get_the_date( '', $post );
			case 'modified':
				return get_the_modified_date( '', $post );
			case 'author':
				return get_the_author_meta( 'display_name', $post->post_author );
			case 'categories':
				return $this->term_list( $post, 'category' );
			case 'tags':
				return $this->term_list( $post, 'post_tag' );
			case 'featured_image':
				$url = get_the_post_thumbnail_url( $post, 'full' );
				return $url ? $url : '';
		}
		return null;
	}

	/**
	 * Content is HTML.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		return 'content' === $key;
	}

	/**
	 * Comma-separated term names.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $taxonomy Taxonomy.
	 * @return string
	 */
	private function term_list( $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		return ( is_array( $terms ) ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
	}
}
