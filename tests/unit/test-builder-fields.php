<?php
/**
 * Builder signature and fillable field blocks.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Signature / field block tests.
 */
class Test_PGFW_Builder_Fields extends WP_UnitTestCase {

	/**
	 * A 1x1 PNG.
	 */
	const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/**
	 * Load the renderer.
	 */
	public function set_up() {
		parent::set_up();
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/partials/pdf_templates/pdf-generator-for-wp-builder-render.php';
		PGFW_Builder_Fields::reset();
	}

	/**
	 * Reset cache.
	 */
	public function tear_down() {
		PGFW_Builder_Fields::reset();
		parent::tear_down();
	}

	public function test_sanitize_image_source_and_names() {
		$this->assertSame( self::PNG, PGFW_Builder_Fields::sanitize_image_source( self::PNG ) );
		$this->assertSame( '', PGFW_Builder_Fields::sanitize_image_source( 'data:image/svg+xml;base64,PHN2Zz4=' ) );
		$this->assertSame( '', PGFW_Builder_Fields::sanitize_image_source( 'data:image/png;base64,"><script>' ) );
		$this->assertSame( '', PGFW_Builder_Fields::sanitize_image_source( 'data:image/png;base64,' . str_repeat( 'A', PGFW_Builder_Fields::MAX_SIGNATURE_BYTES ) ) );
		$this->assertSame( 'https://example.com/sig.png', PGFW_Builder_Fields::sanitize_image_source( ' https://example.com/sig.png ' ) );
		$this->assertSame( '', PGFW_Builder_Fields::sanitize_image_source( 'javascript:alert(1)' ) );
		$this->assertSame( 'first_name-2', PGFW_Builder_Fields::sanitize_field_name( 'first name<>-2' ) );
		$this->assertSame( 'fb', PGFW_Builder_Fields::sanitize_field_name( '!!', 'fb' ) );
	}

	/**
	 * Form values: only drawn signatures and this site's uploads, never other servers (#232).
	 */
	public function test_visitor_images_are_local_only() {
		$uploads = wp_get_upload_dir()['baseurl'];
		$this->assertSame( self::PNG, PGFW_Builder_Fields::sanitize_visitor_image( self::PNG ) );
		$this->assertSame( $uploads . '/forms/a.png', PGFW_Builder_Fields::sanitize_visitor_image( $uploads . '/forms/a.png' ) );
		$this->assertNotSame( '', PGFW_Builder_Fields::sanitize_visitor_image( set_url_scheme( $uploads, 'https' ) . '/a.png' ), 'http or https' );
		$host = wp_parse_url( $uploads, PHP_URL_HOST );
		foreach ( array(
			'https://webhook.test/hit.png',
			'//webhook.test/hit.png',
			'http://127.0.0.1:8080/',
			'http://169.254.169.254/latest/meta-data/',
			$uploads . '/../../wp-login.php',
			$uploads . '/%2e%2e/%2e%2e/wp-login.php',
			$uploads . '.evil.test/a.png',
			'http://' . $host . '@evil.test/wp-content/uploads/a.png',
			'http://' . $host . '/?download=1',
		) as $url ) {
			$this->assertSame( '', PGFW_Builder_Fields::sanitize_visitor_image( $url ), $url );
		}

		$entry = array(
			'form_entry' => array(
				'source'   => 'cf7',
				'form_id'  => '1',
				'entry_id' => '',
				'date'     => '2026-12-22 10:00:00',
				'user_id'  => 0,
				'meta'     => array(),
				'fields'   => array(
					'your-url'  => array(
						'label' => 'URL',
						'type'  => 'url',
						'value' => 'https://webhook.test/hit.png',
					),
					'signature' => array(
						'label' => 'Sign',
						'type'  => 'signature',
						'value' => self::PNG,
					),
				),
			),
		);
		$this->assertSame( '', PGFW_Smart_Tags::parse( '{{form.image.your-url}}', $entry ) );
		$this->assertStringContainsString( self::PNG, PGFW_Smart_Tags::parse( '{{form.image.signature}}', $entry ) );

		add_filter( 'pgfw_form_image_allowed', '__return_true' );
		$this->assertStringContainsString( 'webhook.test', PGFW_Smart_Tags::parse( '{{form.image.your-url}}', $entry ), 'filter' );
		remove_filter( 'pgfw_form_image_allowed', '__return_true' );
	}

	public function test_signature_sources() {
		$post = self::factory()->post->create_and_get();
		update_post_meta( $post->ID, 'sig', self::PNG );
		update_post_meta( $post->ID, 'sig_url', 'https://example.com/s.png' );
		$attachment = self::factory()->attachment->create( array( 'guid' => 'http://example.org/wp-content/uploads/s.png' ) );
		update_post_meta( $attachment, '_wp_attached_file', 's.png' );
		update_post_meta( $post->ID, 'sig_id', $attachment );

		$drawn = array(
			'type'    => 'signature',
			'source'  => 'drawn',
			'content' => self::PNG,
		);
		$this->assertSame( self::PNG, PGFW_Builder_Fields::signature_source( $drawn, $post ) );

		$field = array(
			'type'   => 'signature',
			'source' => 'field',
		);
		$this->assertSame( self::PNG, PGFW_Builder_Fields::signature_source( $field + array( 'meta_key' => 'sig' ), $post ), 'Plain meta key.' );
		$this->assertSame( 'https://example.com/s.png', PGFW_Builder_Fields::signature_source( $field + array( 'meta_key' => 'meta:sig_url' ), $post ) );
		$this->assertStringEndsWith( '/s.png', PGFW_Builder_Fields::signature_source( $field + array( 'meta_key' => 'sig_id' ), $post ), 'Attachment ID.' );
		$this->assertSame( '', PGFW_Builder_Fields::signature_source( $field + array( 'meta_key' => 'missing' ), $post ) );
		$this->assertSame( '', PGFW_Builder_Fields::signature_source( $field, $post ) );

		$html = PGFW_Builder_Fields::render_signature( $drawn + array( 'height' => 80, 'label' => 'Customer <b>' ), $post, 'position:absolute;' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertStringContainsString( '<img src="' . self::PNG . '"', $html );
		$this->assertStringContainsString( 'max-height:64px', $html );
		$this->assertStringContainsString( 'Customer &lt;b&gt;', $html );
		$this->assertStringContainsString( 'border-bottom:1px solid #333333', $html );
	}

	public function test_fields_static_and_acroform() {
		$post = self::factory()->post->create_and_get( array( 'post_title' => 'Order 7' ) );
		$base = array(
			'id'         => 'b1',
			'type'       => 'field',
			'height'     => 40,
			'field_name' => 'customer',
			'content'    => 'For {{post.title}}',
		);

		$static = PGFW_Builder_Fields::render_field( $base, $post, '', false );
		$this->assertStringNotContainsString( '<input', $static );
		$this->assertStringContainsString( 'For Order 7', $static );

		$text = PGFW_Builder_Fields::render_field( $base + array( 'label' => 'Name' ), $post, '', true );
		$this->assertStringContainsString( '<input type="text" name="customer" value="For Order 7"', $text );
		$this->assertStringContainsString( '>Name</div>', $text );

		$area = PGFW_Builder_Fields::render_field( array( 'field_type' => 'textarea' ) + $base, $post, '', true );
		$this->assertStringContainsString( '<textarea name="customer"', $area );

		$check = array(
			'field_type' => 'checkbox',
			'content'    => 'yes',
			'label'      => 'I agree',
		) + $base;
		$this->assertStringContainsString( '<input type="checkbox" name="customer" value="Yes" checked="checked" /> I agree', PGFW_Builder_Fields::render_field( $check, $post, '', true ) );
		$this->assertStringContainsString( '&#9745;</span> I agree', PGFW_Builder_Fields::render_field( $check, $post, '', false ) );
		$check['content'] = 'no';
		$this->assertStringContainsString( '&#9744;</span> I agree', PGFW_Builder_Fields::render_field( $check, $post, '', false ) );

		$select = array(
			'field_type' => 'select',
			'options'    => 'Small, Medium,,Large',
			'content'    => 'Medium',
		) + $base;
		$html   = PGFW_Builder_Fields::render_field( $select, $post, '', true );
		$this->assertSame( 3, substr_count( $html, '<option ' ) );
		$this->assertStringContainsString( '<option value="Medium" selected="selected">Medium</option>', $html );

		$unnamed = PGFW_Builder_Fields::render_field( array( 'field_name' => '' ) + $base, $post, '', true );
		$this->assertStringContainsString( 'name="field_b1"', $unnamed );
	}

	public function test_acroform_follows_engine_and_filter() {
		$this->assertFalse( PGFW_Builder_Fields::engine_supports_acroform(), 'Dompdf has no AcroForms.' );
		PGFW_Builder_Fields::reset();
		add_filter( 'pgfw_builder_acroform', '__return_true' );
		$this->assertTrue( PGFW_Builder_Fields::engine_supports_acroform() );
		remove_filter( 'pgfw_builder_acroform', '__return_true' );
	}

	public function test_render_layout_and_save() {
		$post = self::factory()->post->create_and_get();
		update_option(
			'pgfw_pdf_builder_settings',
			array(
				'pgfw_pdf_builder_enable' => 'yes',
				'layouts'                 => array(
					'post' => array(
						'pages' => array(
							array(
								'blocks' => array(
									array(
										'id'      => 's',
										'type'    => 'signature',
										'source'  => 'drawn',
										'content' => self::PNG,
										'label'   => 'Signed',
										'height'  => 80,
									),
									array(
										'id'         => 'f',
										'type'       => 'field',
										'field_type' => 'text',
										'field_name' => 'company',
									),
								),
							),
						),
					),
				),
			)
		);
		$html = pgfw_builder_maybe_render( $post->ID );
		$this->assertStringContainsString( 'class="pgfw-signature"', $html );
		$this->assertStringContainsString( 'class="pgfw-form-field pgfw-form-field-text"', $html );

		// Dompdf turns the layout into a PDF with the signature image.
		$engine = pgfw_get_engine( array(), 'dompdf' );
		$engine->load_html( '<html><body>' . $html . '</body></html>' );
		$engine->render();
		$pdf = $engine->output();
		$this->assertSame( '%PDF', substr( $pdf, 0, 4 ) );
		$this->assertStringContainsString( '/Subtype /Image', $pdf );
		delete_option( 'pgfw_pdf_builder_settings' );

		// Editor save keeps the new keys and drops unsafe signature data.
		if ( ! class_exists( 'Pdf_Generator_For_Wp_Admin' ) ) {
			require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/class-pdf-generator-for-wp-admin.php';
		}
		$admin  = new Pdf_Generator_For_Wp_Admin( 'pdf-generator-for-wp', '1.7.0' );
		$method = new ReflectionMethod( $admin, 'pgfw_sanitize_builder_block' );
		$method->setAccessible( true );
		$saved = $method->invoke(
			$admin,
			array(
				'type'       => 'field',
				'field_type' => 'Select',
				'field_name' => 'my field',
				'options'    => '<b>A</b>,B',
			)
		);
		$this->assertSame( array( 'field', 'select', 'my_field', 'A,B' ), array( $saved['type'], $saved['field_type'], $saved['field_name'], $saved['options'] ) );
		$this->assertSame( '', $method->invoke( $admin, array( 'type' => 'signature', 'content' => 'data:text/html;base64,PHA+' ) )['content'] );
		$this->assertSame( self::PNG, $method->invoke( $admin, array( 'type' => 'signature', 'content' => self::PNG ) )['content'] );

		// v2 round trip.
		$v2 = PGFW_Builder_Schema::block_from_v1( $saved );
		$this->assertSame( 'my_field', $v2['data']['field_name'] );
		$doc                       = PGFW_Builder_Schema::empty_document();
		$doc['pages'][0]['blocks'] = array( $v2 );
		$this->assertSame( 'A,B', PGFW_Builder_Schema::to_v1( $doc )['pages'][0]['blocks'][0]['options'] );
		$this->assertContains( 'signature', PGFW_Builder_Schema::block_types() );
	}

	public function test_form_image_smart_tag() {
		$entry = array(
			'source'   => 'test',
			'form_id'  => '1',
			'entry_id' => '',
			'date'     => '2026-12-17 00:00:00',
			'user_id'  => 0,
			'meta'     => array(),
			'fields'   => array(
				'signature' => array(
					'label' => 'Signature',
					'type'  => 'signature',
					'value' => wp_get_upload_dir()['baseurl'] . '/sig.png',
					'raw'   => '',
				),
				'drawn'     => array(
					'label' => 'Drawn',
					'type'  => 'signature',
					'value' => self::PNG,
					'raw'   => '',
				),
				'bad'       => array(
					'label' => 'Bad',
					'type'  => 'text',
					'value' => 'javascript:alert(1)',
					'raw'   => '',
				),
			),
		);
		$ctx = array( 'form_entry' => $entry );
		$this->assertSame( '<img src="' . wp_get_upload_dir()['baseurl'] . '/sig.png" alt="" style="max-width:100%;max-height:120px;" />', PGFW_Smart_Tags::parse( '{{form.image.signature}}', $ctx ) );
		$this->assertStringContainsString( 'src="' . self::PNG . '"', PGFW_Smart_Tags::parse( '{{form.image.drawn}}', $ctx ) );
		$this->assertSame( '', PGFW_Smart_Tags::parse( '{{form.image.bad}}', $ctx ) );
	}
}
