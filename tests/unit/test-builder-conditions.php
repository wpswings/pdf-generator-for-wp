<?php
/**
 * Conditional show/hide for Builder blocks.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Builder conditions tests.
 */
class Test_PGFW_Builder_Conditions extends WP_UnitTestCase {

	/**
	 * Rule helper.
	 *
	 * @param string $field    Field.
	 * @param string $operator Operator.
	 * @param string $value    Value.
	 * @return array
	 */
	private function rule( $field, $operator, $value = '' ) {
		return array(
			'field'    => $field,
			'operator' => $operator,
			'value'    => $value,
		);
	}

	public function test_operators() {
		$c = 'PGFW_Builder_Conditions';
		$this->assertTrue( $c::compare( 'Paid', 'is', 'paid' ) );
		$this->assertFalse( $c::compare( 'Paid', 'is_not', ' PAID ' ) );
		$this->assertTrue( $c::compare( 'Express shipping', 'contains', 'express' ) );
		$this->assertFalse( $c::compare( 'abc', 'contains', '' ) );
		$this->assertTrue( $c::compare( 'abc', 'not_contains', 'x' ) );
		$this->assertTrue( $c::compare( 'Invoice-12', 'starts_with', 'invoice' ) );
		$this->assertTrue( $c::compare( 'file.pdf', 'ends_with', '.PDF' ) );
		$this->assertTrue( $c::compare( 'Red', 'in', 'blue, red ,green' ) );
		$this->assertFalse( $c::compare( 'Re', 'in', 'blue,red' ) );
		$this->assertTrue( $c::compare( '', 'empty', '' ) );
		$this->assertTrue( $c::compare( '0', 'not_empty', '' ) );
		$this->assertTrue( $c::compare( '$1,234.50', 'gt', '1000' ) );
		$this->assertTrue( $c::compare( '10', 'gte', '10' ) );
		$this->assertTrue( $c::compare( '-5', 'lt', '0' ) );
		$this->assertTrue( $c::compare( '3', 'lte', '3.0' ) );
		$this->assertFalse( $c::compare( 'n/a', 'gt', '1' ), 'Non-numbers never compare.' );
		$this->assertFalse( $c::compare( 'x', 'bogus', 'x' ) );
	}

	public function test_sanitize() {
		$this->assertSame( array(), PGFW_Builder_Conditions::sanitize( 'x' ) );
		$this->assertSame( array(), PGFW_Builder_Conditions::sanitize( array( 'rules' => array( array( 'field' => '' ) ) ) ) );

		$clean = PGFW_Builder_Conditions::sanitize(
			array(
				'action' => 'weird',
				'match'  => 'any',
				'rules'  => array(
					array(
						'field'    => 'meta:<b>price</b>',
						'operator' => 'nope',
						'value'    => '<script>x</script>5',
					),
					'junk',
				),
			)
		);
		$this->assertSame( 'show', $clean['action'] );
		$this->assertSame( 'any', $clean['match'] );
		$this->assertSame( array( $this->rule( 'meta:bpriceb', 'is', '5' ) ), $clean['rules'] );
	}

	public function test_field_values_from_meta_and_smart_tags() {
		$post = self::factory()->post->create_and_get( array( 'post_title' => 'Hello & welcome' ) );
		update_post_meta( $post->ID, 'price', '25' );
		update_post_meta( $post->ID, 'colors', array( 'red', 'blue' ) );
		$context = array( 'post' => $post );

		$this->assertSame( '25', PGFW_Builder_Conditions::field_value( 'meta:price', $context ) );
		$this->assertSame( 'red, blue', PGFW_Builder_Conditions::field_value( 'meta:colors', $context ) );
		$this->assertSame( '', PGFW_Builder_Conditions::field_value( 'meta:missing', $context ) );
		$this->assertSame( 'Hello & welcome', PGFW_Builder_Conditions::field_value( 'post.title', $context ) );
		$this->assertSame( '', PGFW_Builder_Conditions::field_value( 'nogroup.key', $context ) );
		$this->assertSame( '', PGFW_Builder_Conditions::field_value( 'bad field', $context ) );

		$entry = array(
			'source'   => 'test',
			'form_id'  => '7',
			'entry_id' => '1',
			'date'     => '2026-12-17 08:00:00',
			'user_id'  => 0,
			'fields'   => array(
				'plan' => array(
					'label' => 'Plan',
					'type'  => 'select',
					'value' => 'Premium',
					'raw'   => 'Premium',
				),
			),
			'meta'     => array(),
		);
		$this->assertSame( 'Premium', PGFW_Builder_Conditions::field_value( 'form.field.plan', array( 'form_entry' => $entry ) ) );
	}

	public function test_visibility_show_hide_all_any() {
		$post = self::factory()->post->create_and_get();
		update_post_meta( $post->ID, 'price', '25' );
		update_post_meta( $post->ID, 'status', 'paid' );
		$ctx = array( 'post' => $post );

		$block = array( 'type' => 'text' );
		$this->assertTrue( PGFW_Builder_Conditions::is_visible( $block, $ctx ), 'No conditions: always visible.' );

		$block['conditions'] = array(
			'action' => 'show',
			'match'  => 'all',
			'rules'  => array( $this->rule( 'meta:price', 'gt', '20' ), $this->rule( 'meta:status', 'is', 'Paid' ) ),
		);
		$this->assertTrue( PGFW_Builder_Conditions::is_visible( $block, $ctx ) );

		$block['conditions']['rules'][1]['value'] = 'refunded';
		$this->assertFalse( PGFW_Builder_Conditions::is_visible( $block, $ctx ), 'All: one failing rule hides.' );

		$block['conditions']['match'] = 'any';
		$this->assertTrue( PGFW_Builder_Conditions::is_visible( $block, $ctx ), 'Any: one matching rule shows.' );

		$block['conditions']['action'] = 'hide';
		$this->assertFalse( PGFW_Builder_Conditions::is_visible( $block, $ctx ), 'Hide when matched.' );

		add_filter( 'pgfw_builder_block_visible', '__return_true' );
		$this->assertTrue( PGFW_Builder_Conditions::is_visible( $block, $ctx ) );
		remove_filter( 'pgfw_builder_block_visible', '__return_true' );
	}

	public function test_builder_render_skips_hidden_blocks() {
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/partials/pdf_templates/pdf-generator-for-wp-builder-render.php';
		$post = self::factory()->post->create_and_get( array( 'post_title' => 'Doc' ) );
		update_post_meta( $post->ID, 'vip', 'yes' );

		$text = function ( $content, $conditions = array() ) {
			return array(
				'id'         => sanitize_key( $content ),
				'type'       => 'text',
				'source'     => 'static',
				'content'    => $content,
				'conditions' => $conditions,
			);
		};
		update_option(
			'pgfw_pdf_builder_settings',
			array(
				'pgfw_pdf_builder_enable' => 'yes',
				'layouts'                 => array(
					'post' => array(
						'pages' => array(
							array(
								'blocks' => array(
									$text( 'ALWAYS' ),
									$text(
										'VIPONLY',
										array(
											'action' => 'show',
											'rules'  => array( $this->rule( 'meta:vip', 'is', 'yes' ) ),
										)
									),
									$text(
										'HIDDENFORVIP',
										array(
											'action' => 'hide',
											'rules'  => array( $this->rule( 'meta:vip', 'not_empty' ) ),
										)
									),
								),
							),
						),
					),
				),
			)
		);

		$html = pgfw_builder_maybe_render( $post->ID );
		$this->assertStringContainsString( 'ALWAYS', $html );
		$this->assertStringContainsString( 'VIPONLY', $html );
		$this->assertStringNotContainsString( 'HIDDENFORVIP', $html );

		delete_post_meta( $post->ID, 'vip' );
		$html = pgfw_builder_maybe_render( $post->ID );
		$this->assertStringNotContainsString( 'VIPONLY', $html );
		$this->assertStringContainsString( 'HIDDENFORVIP', $html );
		delete_option( 'pgfw_pdf_builder_settings' );
	}

	public function test_conditions_survive_save_and_v2_round_trip() {
		$conditions = array(
			'action' => 'hide',
			'match'  => 'any',
			'rules'  => array( $this->rule( 'post.status', 'is', 'draft' ) ),
		);
		$v1 = array(
			'type'       => 'text',
			'content'    => 'x',
			'conditions' => $conditions,
		);

		if ( ! class_exists( 'Pdf_Generator_For_Wp_Admin' ) ) {
			require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/class-pdf-generator-for-wp-admin.php';
		}
		$admin  = new Pdf_Generator_For_Wp_Admin( 'pdf-generator-for-wp', '1.7.0' );
		$method = new ReflectionMethod( $admin, 'pgfw_sanitize_builder_block' );
		$method->setAccessible( true );
		$this->assertSame( $conditions, $method->invoke( $admin, $v1 )['conditions'] );

		$v2 = PGFW_Builder_Schema::block_from_v1( $v1 );
		$this->assertSame( $conditions, $v2['conditions'] );

		$doc                       = PGFW_Builder_Schema::empty_document();
		$doc['pages'][0]['blocks'] = array( $v2 );
		$back                      = PGFW_Builder_Schema::to_v1( $doc );
		$this->assertSame( $conditions, $back['pages'][0]['blocks'][0]['conditions'] );

		$schema = PGFW_Builder_Schema::json_schema();
		$this->assertArrayHasKey( 'conditions', $schema['$defs']['block']['properties'] );
	}

	/**
	 * Rules, text, fields and signatures read the form entry (#236).
	 */
	public function test_builder_render_uses_form_entry() {
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/partials/pdf_templates/pdf-generator-for-wp-builder-render.php';
		$png   = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
		$entry = array(
			'source'   => 'cf7',
			'form_id'  => '7',
			'entry_id' => '1',
			'date'     => '2026-12-22 10:00:00',
			'user_id'  => 0,
			'meta'     => array(),
			'fields'   => array(
				'your-name' => array(
					'label' => 'Name',
					'type'  => 'text',
					'value' => 'Tester',
				),
				'signature' => array(
					'label' => 'Signature',
					'type'  => 'signature',
					'value' => $png,
				),
			),
		);
		$block = function ( $content, $action = '' ) {
			return array(
				'type'       => 'text',
				'source'     => 'static',
				'content'    => $content,
				'conditions' => $action ? array(
					'action' => $action,
					'rules'  => array( $this->rule( 'form.field.your-name', 'is', 'Tester' ) ),
				) : array(),
			);
		};
		$layout = array(
			'pages' => array(
				array(
					'blocks' => array(
						$block( 'SHOWIF', 'show' ),
						$block( 'HIDEIF', 'hide' ),
						$block( 'Hello {{form.field.your-name}}' ),
						array(
							'type'     => 'signature',
							'source'   => 'field',
							'meta_key' => 'form.field.signature', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						),
						array(
							'type'       => 'field',
							'field_type' => 'text',
							'content'    => '{{form.field.your-name}}',
						),
						array(
							'type'   => 'text',
							'source' => 'post_title',
						),
					),
				),
			),
		);
		$html = pgfw_builder_render_pages(
			$layout,
			array(
				'form_entry' => $entry,
				'post'       => null,
			)
		);
		$this->assertStringContainsString( 'SHOWIF', $html );
		$this->assertStringNotContainsString( 'HIDEIF', $html );
		$this->assertStringContainsString( 'Hello Tester', $html );
		$this->assertStringContainsString( 'src="' . $png . '"', $html );
		$this->assertSame( 2, substr_count( $html, 'Tester' ), 'text and field block' );

		$entry['fields']['your-name']['value'] = 'Other';
		$html = pgfw_builder_render_pages( $layout, array( 'form_entry' => $entry ) );
		$this->assertStringNotContainsString( 'SHOWIF', $html );
		$this->assertStringContainsString( 'HIDEIF', $html );
	}
}
