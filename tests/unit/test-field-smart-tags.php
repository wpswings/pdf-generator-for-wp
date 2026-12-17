<?php
/**
 * ACF, Meta Box and JetEngine smart tags.
 *
 * ACF and Meta Box run for real when loaded through PGFW_TESTS_FORM_PLUGINS; JetEngine
 * (commercial) is driven through its field definitions filter.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Field smart tag tests.
 */
class Test_PGFW_Field_Smart_Tags extends WP_UnitTestCase {

	/**
	 * Post.
	 *
	 * @var WP_Post
	 */
	private $post;

	/**
	 * Image attachment ID.
	 *
	 * @var int
	 */
	private $image;

	/**
	 * Fresh post and image.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Smart_Tags::reset();
		$this->post  = self::factory()->post->create_and_get( array( 'post_title' => 'Doc' ) );
		$this->image = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'guid'           => 'http://example.org/wp-content/uploads/photo.png',
				'post_title'     => 'Photo',
			)
		);
		update_post_meta( $this->image, '_wp_attached_file', 'photo.png' );
		update_post_meta( $this->image, '_wp_attachment_image_alt', 'A photo' );
	}

	/**
	 * Reset resolvers.
	 */
	public function tear_down() {
		PGFW_Smart_Tags::reset();
		parent::tear_down();
	}

	/**
	 * Parse for the test post.
	 *
	 * @param string $text Text.
	 * @param array  $ctx  Extra context.
	 * @return string
	 */
	private function parse( $text, array $ctx = array() ) {
		return PGFW_Smart_Tags::parse( $text, array_merge( array( 'post' => $this->post ), $ctx ) );
	}

	public function test_base_text_conversion_and_sub_keys() {
		$r      = new PGFW_Test_Fields_Resolver();
		$r->set = array(
			'bool'    => true,
			'list'    => array( 'a', '', 'b' ),
			'rows'    => array(
				array(
					'n' => 'x',
					'q' => 1,
				),
				array(
					'n' => 'y',
					'q' => 2,
				),
			),
			'link'    => array(
				'url'   => 'https://example.com',
				'title' => 'Example',
			),
			'post'    => $this->post,
			'nested'  => array( 'a' => array( 'b' => 'deep' ) ),
			'image'   => $this->image,
			'gallery' => (string) $this->image . ',' . $this->image,
		);
		$ctx = array( 'post' => $this->post );
		$this->assertSame( 'Yes', $r->resolve( 'bool', $ctx ) );
		$this->assertSame( 'a, b', $r->resolve( 'list', $ctx ) );
		$this->assertSame( 'x, 1; y, 2', $r->resolve( 'rows', $ctx ) );
		$this->assertSame( 'x, y', $r->resolve( 'rows.n', $ctx ) );
		$this->assertSame( 'https://example.com', $r->resolve( 'link', $ctx ) );
		$this->assertSame( 'Example', $r->resolve( 'link.title', $ctx ) );
		$this->assertSame( 'Doc', $r->resolve( 'post', $ctx ) );
		$this->assertSame( 'deep', $r->resolve( 'nested.a.b', $ctx ) );
		$this->assertSame( '', $r->resolve( 'nested.zz', $ctx ) );
		$this->assertStringEndsWith( '/photo.png', $r->resolve( 'image', $ctx ) );
		$this->assertSame( 'A photo', $r->resolve( 'image.alt', $ctx ) );
		$this->assertSame( 'photo.png, photo.png', $r->resolve( 'gallery.filename', $ctx ) );
		$this->assertSame( 2, substr_count( $r->resolve( 'gallery.img', $ctx ), '<img src="http' ) );
		$this->assertTrue( $r->is_html( 'image.img' ) );
		$this->assertFalse( $r->is_html( 'image' ) );

		$this->assertSame( array( 'user', 5, '' ), array( $r->last_scope( 'user.bio', array( 'user' => 5 ) )['type'], $r->last_scope( 'user.bio', array( 'user' => 5 ) )['id'], $r->last_scope( 'user.bio', array( 'user' => 5 ) )['page'] ) );
		$this->assertSame( 'settings', $r->last_scope( 'option.settings.logo', array() )['page'] );
		$this->assertNull( $r->resolve( '', $ctx ) );
	}

	public function test_acf() {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			$this->markTestSkipped( 'ACF not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		acf_add_local_field_group(
			array(
				'key'      => 'group_pgfw',
				'title'    => 'PGFW',
				'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				'fields'   => array(
					array( 'key' => 'field_pgfw_subtitle', 'name' => 'subtitle', 'label' => 'Subtitle', 'type' => 'text' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'key' => 'field_pgfw_photo', 'name' => 'photo', 'label' => 'Photo', 'type' => 'image', 'return_format' => 'array' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'key' => 'field_pgfw_featured', 'name' => 'featured', 'label' => 'Featured', 'type' => 'true_false' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'key' => 'field_pgfw_colors', 'name' => 'colors', 'label' => 'Colors', 'type' => 'select', 'multiple' => 1, 'return_format' => 'label', 'choices' => array( 'r' => 'Red', 'g' => 'Green' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'key' => 'field_pgfw_related', 'name' => 'related', 'label' => 'Related', 'type' => 'relationship', 'return_format' => 'object' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'key' => 'field_pgfw_notes', 'name' => 'notes', 'label' => 'Notes', 'type' => 'wysiwyg' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'key' => 'field_pgfw_tagline', 'name' => 'tagline', 'label' => 'Tagline', 'type' => 'text' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
			)
		);
		$other = self::factory()->post->create( array( 'post_title' => 'Other post' ) );
		update_field( 'subtitle', 'Fast & <safe>', $this->post->ID );
		update_field( 'photo', $this->image, $this->post->ID );
		update_field( 'featured', 1, $this->post->ID );
		update_field( 'colors', array( 'r', 'g' ), $this->post->ID );
		update_field( 'related', array( $other ), $this->post->ID );
		update_field( 'notes', '<p>Hello <strong>there</strong></p>', $this->post->ID );
		update_field( 'tagline', 'Site wide', 'option' );
		$user = self::factory()->user->create();
		update_field( 'subtitle', 'User sub', 'user_' . $user );

		$this->assertSame( 'Fast &amp; &lt;safe&gt;', $this->parse( '{{acf.subtitle}}' ) );
		$this->assertStringEndsWith( '/photo.png', $this->parse( '{{acf.photo}}' ) );
		$this->assertSame( 'A photo', $this->parse( '{{acf.photo.alt}}' ) );
		$this->assertStringContainsString( '<img src="http', $this->parse( '{{acf.photo.img}}' ) );
		$this->assertSame( 'Yes', $this->parse( '{{acf.featured}}' ) );
		$this->assertSame( 'Red, Green', $this->parse( '{{acf.colors}}' ) );
		$this->assertSame( 'Other post', $this->parse( '{{acf.related}}' ) );
		$this->assertStringContainsString( '<strong>there</strong>', $this->parse( '{{acf.notes}}' ), 'WYSIWYG keeps HTML.' );
		$this->assertSame( 'Site wide', $this->parse( '{{acf.option.tagline}}' ) );
		$this->assertSame( 'User sub', $this->parse( '{{acf.user.subtitle}}', array( 'user' => $user ) ) );
		$this->assertSame( '', $this->parse( '{{acf.missing}}' ) );
		$this->assertArrayHasKey( '{{acf.subtitle}}', PGFW_Smart_Tags::get_available_tags() );
	}

	public function test_metabox() {
		if ( ! function_exists( 'rwmb_get_registry' ) ) {
			$this->markTestSkipped( 'Meta Box not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$meta_box = rwmb_get_registry( 'meta_box' )->make(
			array(
				'id'         => 'pgfw_mb',
				'title'      => 'PGFW',
				'post_types' => array( 'post' ),
				'fields'     => array(
					array( 'id' => 'mb_text', 'name' => 'Text', 'type' => 'text' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'mb_select', 'name' => 'Size', 'type' => 'select', 'options' => array( 's' => 'Small', 'l' => 'Large' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'mb_list', 'name' => 'Extras', 'type' => 'checkbox_list', 'options' => array( 'gift' => 'Gift wrap', 'card' => 'Card' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'mb_check', 'name' => 'Agree', 'type' => 'checkbox' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'mb_image', 'name' => 'Image', 'type' => 'single_image' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'mb_post', 'name' => 'Linked', 'type' => 'post', 'post_type' => 'post' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
			)
		);
		$meta_box->register_fields();
		$other = self::factory()->post->create( array( 'post_title' => 'Linked post' ) );
		update_post_meta( $this->post->ID, 'mb_text', 'Hello MB' );
		update_post_meta( $this->post->ID, 'mb_select', 'l' );
		add_post_meta( $this->post->ID, 'mb_list', 'gift' );
		add_post_meta( $this->post->ID, 'mb_list', 'card' );
		update_post_meta( $this->post->ID, 'mb_check', 1 );
		update_post_meta( $this->post->ID, 'mb_image', $this->image );
		update_post_meta( $this->post->ID, 'mb_post', $other );

		$this->assertSame( 'Hello MB', $this->parse( '{{metabox.mb_text}}' ) );
		$this->assertSame( 'Large', $this->parse( '{{metabox.mb_select}}' ) );
		$this->assertSame( 'Gift wrap, Card', $this->parse( '{{metabox.mb_list}}' ) );
		$this->assertSame( 'Yes', $this->parse( '{{metabox.mb_check}}' ) );
		$this->assertStringEndsWith( 'photo.png', $this->parse( '{{metabox.mb_image}}' ) );
		$this->assertSame( 'A photo', $this->parse( '{{metabox.mb_image.alt}}' ) );
		$this->assertSame( 'Linked post', $this->parse( '{{metabox.mb_post}}' ) );
		$this->assertArrayHasKey( '{{metabox.mb_text}}', PGFW_Smart_Tags::get_available_tags() );
	}

	public function test_jetengine() {
		$fields = array(
			'post' => array(
				array( 'name' => 'je_text', 'title' => 'Text', 'type' => 'text' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_switch', 'title' => 'Switch', 'type' => 'switcher' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_checks', 'title' => 'Checks', 'type' => 'checkbox', 'options' => array( array( 'key' => 'a', 'value' => 'Alpha' ), array( 'key' => 'b', 'value' => 'Beta' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_date', 'title' => 'Date', 'type' => 'date', 'is_timestamp' => true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_media', 'title' => 'Media', 'type' => 'media' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_gallery', 'title' => 'Gallery', 'type' => 'gallery' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_posts', 'title' => 'Posts', 'type' => 'posts' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				array( 'name' => 'je_rows', 'title' => 'Rows', 'type' => 'repeater' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			),
		);
		add_filter(
			'pgfw_jetengine_fields',
			function () use ( $fields ) {
				return $fields;
			}
		);
		$resolver = new PGFW_Smart_Tag_Resolver_JetEngine();
		add_filter(
			'pgfw_smart_tag_resolvers',
			function ( $resolvers ) use ( $resolver ) {
				$resolvers[] = $resolver;
				return $resolvers;
			}
		);
		update_option( 'date_format', 'Y-m-d' );
		$other = self::factory()->post->create( array( 'post_title' => 'Picked' ) );
		$id    = $this->post->ID;
		update_post_meta( $id, 'je_text', 'Jet' );
		update_post_meta( $id, 'je_switch', 'true' );
		update_post_meta(
			$id,
			'je_checks',
			array(
				'a' => 'true',
				'b' => 'false',
			)
		);
		update_post_meta( $id, 'je_date', gmmktime( 12, 0, 0, 12, 17, 2026 ) );
		update_post_meta( $id, 'je_media', (string) $this->image );
		update_post_meta( $id, 'je_gallery', $this->image . ',' . $this->image );
		update_post_meta( $id, 'je_posts', array( (string) $other ) );
		update_post_meta(
			$id,
			'je_rows',
			array(
				'item-0' => array( 'name' => 'One' ),
				'item-1' => array( 'name' => 'Two' ),
			)
		);
		update_option( 'site-settings', array( 'phone' => '555-0100' ) );

		$this->assertSame( 'Jet', $this->parse( '{{jetengine.je_text}}' ) );
		$this->assertSame( 'Yes', $this->parse( '{{jetengine.je_switch}}' ) );
		$this->assertSame( 'Alpha', $this->parse( '{{jetengine.je_checks}}' ) );
		$this->assertSame( '2026-12-17', $this->parse( '{{jetengine.je_date}}' ) );
		$this->assertStringEndsWith( 'photo.png', $this->parse( '{{jetengine.je_media}}' ) );
		$this->assertSame( 2, substr_count( $this->parse( '{{jetengine.je_gallery.img}}' ), '<img ' ) );
		$this->assertSame( 'Picked', $this->parse( '{{jetengine.je_posts}}' ) );
		$this->assertSame( 'One; Two', $this->parse( '{{jetengine.je_rows}}' ) );
		$this->assertSame( 'One, Two', $this->parse( '{{jetengine.je_rows.name}}' ) );
		$this->assertSame( '555-0100', $this->parse( '{{jetengine.option.site-settings.phone}}' ) );
		$this->assertArrayHasKey( '{{jetengine.je_text}}', PGFW_Smart_Tags::get_available_tags() );
		$this->assertFalse( $resolver->is_active() );
	}

	public function test_inactive_plugins_are_not_registered() {
		$groups = array_keys( PGFW_Smart_Tags::get_resolvers() );
		$this->assertSame( function_exists( 'get_field' ), in_array( 'acf', $groups, true ) );
		$this->assertSame( function_exists( 'rwmb_get_value' ), in_array( 'metabox', $groups, true ) );
		$this->assertNotContains( 'jetengine', $groups );
		$this->assertSame( '{{acfx.subtitle}}', $this->parse( '{{acfx.subtitle}}' ) );
	}
}

/**
 * In-memory resolver for the base class.
 */
class PGFW_Test_Fields_Resolver extends PGFW_Smart_Tag_Resolver_Fields {

	/**
	 * Values.
	 *
	 * @var array
	 */
	public $set = array();

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'testfields';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return true;
	}

	/**
	 * Value.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return mixed
	 */
	protected function get_value( $name, array $scope ) {
		return isset( $this->set[ $name ] ) ? $this->set[ $name ] : null;
	}

	/**
	 * Type.
	 *
	 * @param string $name  Name.
	 * @param array  $scope Scope.
	 * @return string
	 */
	protected function get_type( $name, array $scope ) {
		return in_array( $name, array( 'image', 'gallery' ), true ) ? 'image' : '';
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	protected function get_field_list() {
		return array();
	}

	/**
	 * Parsed scope (test helper).
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return array
	 */
	public function last_scope( $key, array $context ) {
		return $this->parse_key( $key, $context )[2];
	}
}
