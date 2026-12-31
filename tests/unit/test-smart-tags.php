<?php
/**
 * Smart Tag parser tests.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * PGFW_Smart_Tags_Test.
 *
 * @covers PGFW_Smart_Tags
 */
class PGFW_Smart_Tags_Test extends WP_UnitTestCase {

	/**
	 * Post used as context.
	 *
	 * @var WP_Post
	 */
	private $post;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Smart_Tags::reset();
		$this->post = self::factory()->post->create_and_get(
			array(
				'post_title'   => 'Tom & Jerry',
				'post_content' => 'Body',
				'post_date'    => '2026-01-15 10:00:00',
			)
		);
		update_post_meta( $this->post->ID, 'price', '1234.5' );
		update_post_meta( $this->post->ID, '_secret', 'hidden' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		PGFW_Smart_Tags::reset();
		parent::tear_down();
	}

	/**
	 * Parse helper.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function parse( $text ) {
		return PGFW_Smart_Tags::parse( $text, array( 'post' => $this->post->ID ) );
	}

	public function test_tokenize_reads_group_key_and_modifiers() {
		$tokens = PGFW_Smart_Tags::tokenize( 'A {{ post.title|upper }} B {{date.today|format:Y}}' );
		$this->assertCount( 2, $tokens );
		$this->assertSame( 'post', $tokens[0]['group'] );
		$this->assertSame( 'title', $tokens[0]['key'] );
		$this->assertSame( 'date', $tokens[1]['group'] );
	}

	public function test_post_title_is_escaped_once() {
		$this->assertSame( 'Tom &amp; Jerry', $this->parse( '{{post.title}}' ) );
	}

	public function test_post_id_and_meta() {
		$this->assertSame( (string) $this->post->ID, $this->parse( '{{post.id}}' ) );
		$this->assertSame( '1234.5', $this->parse( '{{post.meta.price}}' ) );
	}

	public function test_protected_meta_is_blocked() {
		$this->assertNotSame( 'hidden', $this->parse( '{{post.meta._secret}}' ) );
	}

	public function test_protected_meta_can_be_allowed_by_filter() {
		add_filter( 'pgfw_smart_tag_allow_protected_meta', '__return_true' );
		$this->assertSame( 'hidden', $this->parse( '{{post.meta._secret}}' ) );
	}

	public function test_unknown_tags_are_left_untouched() {
		$this->assertSame( '{{nope.thing}} {{post.nope}}', $this->parse( '{{nope.thing}} {{post.nope}}' ) );
	}

	public function test_modifiers_upper_lower_trim_title() {
		$this->assertSame( 'TOM &amp; JERRY', $this->parse( '{{post.title|upper}}' ) );
		$this->assertSame( 'tom &amp; jerry', $this->parse( '{{post.title|lower}}' ) );
		$this->assertSame( 'Tom &amp; Jerry', $this->parse( '{{post.title|lower|title}}' ) );
	}

	public function test_modifier_default_for_empty_value() {
		$this->assertSame( 'n/a', $this->parse( '{{post.meta.missing|default:n/a}}' ) );
	}

	public function test_modifier_number() {
		$this->assertSame( number_format_i18n( 1234.5, 2 ), $this->parse( '{{post.meta.price|number:2}}' ) );
	}

	public function test_modifier_format_on_date_context() {
		$now = strtotime( '2026-03-04 12:00:00 UTC' );
		$this->assertSame( '2026', PGFW_Smart_Tags::parse( '{{date.timestamp|format:Y}}', array( 'now' => $now ) ) );
	}

	public function test_raw_modifier_skips_escaping() {
		$this->assertSame( 'Tom & Jerry', $this->parse( '{{post.title|raw}}' ) );
		$this->assertSame( '&#123;&#123;post.title&#125;&#125; &lt;b&gt;', PGFW_Smart_Tags::escape_text( '{{post.title}} <b>' ) );
	}

	public function test_site_and_user_resolvers() {
		$user = self::factory()->user->create_and_get( array( 'display_name' => 'Ada & Co' ) );
		$this->assertSame( esc_html( get_bloginfo( 'name' ) ), PGFW_Smart_Tags::parse( '{{site.name}}' ) );
		$this->assertSame( 'Ada &amp; Co', PGFW_Smart_Tags::parse( '{{user.display_name}}', array( 'user' => $user->ID ) ) );
	}

	public function test_custom_modifier_filter() {
		add_filter(
			'pgfw_smart_tag_modifier_reverse',
			function ( $value ) {
				return strrev( (string) $value );
			}
		);
		$this->assertSame( 'cba', $this->parse( '{{post.meta.missing|default:abc|reverse}}' ) );
	}

	public function test_value_filter() {
		add_filter(
			'pgfw_smart_tag_value',
			function ( $value, $group, $key ) {
				return 'post' === $group && 'title' === $key ? 'Filtered' : $value;
			},
			10,
			3
		);
		$this->assertSame( 'Filtered', $this->parse( '{{post.title}}' ) );
	}

	public function test_available_tags_lists_core_groups() {
		$tags = PGFW_Smart_Tags::get_available_tags();
		foreach ( array( '{{post.title}}', '{{user.display_name}}', '{{site.name}}', '{{date.today}}' ) as $tag ) {
			$this->assertArrayHasKey( $tag, $tags );
		}
	}

	public function test_helper_function() {
		$this->assertSame( 'Tom &amp; Jerry', pgfw_parse_smart_tags( '{{post.title}}', array( 'post' => $this->post->ID ) ) );
	}
}
