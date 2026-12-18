<?php
/**
 * AI Form Mapper tests (WPS-8652).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Field mapping between templates and forms.
 */
class Test_PGFW_AI_Form_Mapper extends WP_UnitTestCase {

	/**
	 * Test adapter.
	 *
	 * @var PGFW_Test_Form_Adapter
	 */
	private $adapter;

	/**
	 * AI request bodies.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Template used in the tests.
	 *
	 * @var string
	 */
	private $template = '<h1>Request</h1><p>Customer name: {{form.field.name}}</p><p>E-mail address: {{ form.field.email | upper }}</p><p>Phone: {{form.field.phone}}</p><p>{{form.label.topics}}: {{form.field.topics}}</p>';

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->adapter = new PGFW_Test_Form_Adapter();
		$adapter       = $this->adapter;
		add_filter(
			'pgfw_form_adapters',
			function ( $adapters ) use ( $adapter ) {
				$adapters['test'] = $adapter;
				return $adapters;
			}
		);
		PGFW_Forms::reset();
		delete_option( PGFW_Form_Settings::OPTION );
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION ) as $option ) {
			delete_option( $option );
		}
		PGFW_AI_Client::save(
			array(
				'enabled'     => 1,
				'provider'    => 'openai',
				'monthly_cap' => 0,
				'cache'       => 0,
			)
		);
		PGFW_AI_Key_Store::set( 'openai', 'sk-test' );
		$this->calls = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		PGFW_Forms::reset();
		parent::tear_down();
	}

	/**
	 * Fake AI: maps name and email, an invented key for phone, and a key that is not a placeholder.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->calls[] = json_decode( $args['body'], true );
		$text          = wp_json_encode(
			array(
				'map' => array(
					'name'  => 'your-name',
					'email' => 'your-email',
					'phone' => 'your-phone',
					'other' => 'topics',
				),
			)
		);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => $text ) ) ),
					'usage'   => array(
						'prompt_tokens'     => 10,
						'completion_tokens' => 10,
					),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Template keys with nearby text; modifiers and spaces are handled.
	 */
	public function test_template_keys() {
		$keys = PGFW_Form_Settings::template_keys( $this->template );
		$this->assertSame( array( 'name', 'email', 'phone', 'topics' ), array_keys( $keys ) );
		$this->assertSame( 'Customer name:', $keys['name'] );
		$this->assertSame( 'E-mail address:', $keys['email'] );
		$this->assertSame( array(), PGFW_Form_Settings::template_keys( '<p>{{form.all_fields}}</p>' ) );
	}

	/**
	 * The map is sanitised and stored with the form settings.
	 */
	public function test_map_saved() {
		$saved = PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'   => 1,
				'field_map' => array(
					'name'        => 'your-name',
					'email<b>'    => 'your-email',
					'same'        => 'same',
					'empty'       => '',
					'arr'         => array( 'x' ),
				),
			)
		);
		$this->assertSame(
			array(
				'name'  => 'your-name',
				'emailb' => 'your-email',
			),
			$saved['field_map']
		);
		$this->assertSame( array(), PGFW_Form_Settings::get( 'test', 8 )['field_map'] );
	}

	/**
	 * Mapped placeholders are filled in the PDF; the all-fields table does not list them twice.
	 */
	public function test_map_applied_in_pdf() {
		$html = '';
		add_filter(
			'pgfw_form_pdf_html',
			function ( $h ) use ( &$html ) {
				$html = $h;
				return $h;
			}
		);
		$settings = PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'     => 1,
				'template'    => 'custom',
				'custom_html' => $this->template . '{{form.all_fields}}',
				'field_map'   => array(
					'name'  => 'your-name',
					'email' => 'your-email',
				),
			)
		);
		$entry    = $this->adapter->normalise_entry(
			7,
			array(
				'fields' => array(
					'your-name'  => 'Ada',
					'your-email' => 'ada@example.com',
					'topics'     => 'Bees',
				),
			)
		);
		$path     = PGFW_Form_PDF::generate( $entry, $this->adapter, $settings );
		$this->assertFileExists( $path );
		$this->assertStringContainsString( 'Customer name: Ada', $html );
		$this->assertStringContainsString( 'ADA@EXAMPLE.COM', $html );
		$this->assertStringContainsString( 'Topics: Bees', $html, 'same key needs no map' );
		$this->assertSame( 1, substr_count( $html, '>Ada<' ), 'not listed twice in all_fields' );
		wp_delete_file( $path );
	}

	/**
	 * AI suggestion: only unmatched placeholders are sent; invented field keys and unknown placeholders are dropped.
	 */
	public function test_suggest() {
		$fields = $this->adapter->get_fields( 7 );
		$rows   = PGFW_AI_Form_Mapper::rows( PGFW_Form_Settings::template_keys( $this->template ), $fields, array() );
		$this->assertSame( array( false, false, false, true ), wp_list_pluck( $rows, 'matched' ) );
		$open = array();
		foreach ( $rows as $row ) {
			if ( ! $row['matched'] ) {
				$open[ $row['key'] ] = $row['context'];
			}
		}
		$map = PGFW_AI_Form_Mapper::suggest( 'Contact', $open, $fields );
		$this->assertSame(
			array(
				'name'  => 'your-name',
				'email' => 'your-email',
			),
			$map
		);
		$sent = end( $this->calls[0]['messages'] )['content'];
		$this->assertStringContainsString( '- email: E-mail address:', $sent );
		$this->assertStringContainsString( '- your-email | Email | email', $sent );
		$this->assertStringNotContainsString( '- topics:', $sent );
		$this->assertSame( array(), PGFW_AI_Form_Mapper::suggest( 'Contact', array(), $fields ) );
		$this->assertCount( 1, $this->calls );
	}

	/**
	 * Mapping box in the Forms tab.
	 */
	public function test_box() {
		$doc = self::factory()->post->create(
			array(
				'post_type'    => PGFW_Document_CPT::POST_TYPE,
				'post_content' => $this->template,
			)
		);
		$form = array(
			'id'       => '7',
			'title'    => 'Contact',
			'fields'   => $this->adapter->get_fields( 7 ),
			'settings' => PGFW_Form_Settings::set(
				'test',
				7,
				array(
					'template'  => (string) $doc,
					'field_map' => array( 'name' => 'your-name' ),
				)
			),
		);
		ob_start();
		PGFW_AI_Form_Mapper::box( 'test', $form, 'pgfw_forms[test][7]' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="pgfw_forms[test][7][field_map][name]"', $html );
		$this->assertMatchesRegularExpression( '/<option value="your-name"\s+selected/', $html );
		$this->assertStringContainsString( 'Same key as a form field', $html );
		$this->assertStringNotContainsString( '[field_map][topics]', $html );
		$this->assertStringContainsString( 'Map fields with AI', $html );
		$this->assertStringNotContainsString( 'disabled>', $html );
	}
}
