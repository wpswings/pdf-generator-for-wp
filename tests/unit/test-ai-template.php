<?php
/**
 * AI Template Generator tests (WPS-8653).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Prompt → Builder JSON v2.
 */
class Test_PGFW_AI_Template extends WP_UnitTestCase {

	/**
	 * AI request bodies.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Answer the fake AI gives.
	 *
	 * @var mixed
	 */
	private $answer;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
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
		$this->calls  = array();
		$this->answer = $this->layout();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * A layout with problems the cleaner must fix.
	 *
	 * @return array
	 */
	private function layout() {
		$page = array(
			'id'     => 'page_1',
			'blocks' => array(
				array(
					'type'  => 'rectangle',
					'frame' => array( 'x' => 0, 'y' => 0, 'width' => 794, 'height' => 120 ),
					'style' => array( 'background' => '#14532d' ),
				),
				array(
					'type'  => 'text',
					'frame' => array( 'x' => 40, 'y' => 30, 'width' => 700, 'height' => 50 ),
					'style' => array( 'font_size' => 200, 'color' => '#ffffff', 'bold' => true ),
					'data'  => array( 'source' => 'post_title' ),
				),
				array(
					'type'  => 'text',
					'frame' => array( 'x' => 700, 'y' => 1100, 'width' => 400, 'height' => 80 ),
					'data'  => array( 'source' => 'magic', 'content' => '<p>{{site.name}}</p><script>x()</script>' ),
				),
				array(
					'type'  => 'image',
					'frame' => array( 'x' => 40, 'y' => 140, 'width' => 300, 'height' => 200 ),
					'data'  => array( 'source' => 'static', 'content' => 'https://evil.example/x.png' ),
				),
				array(
					'type' => 'meta',
					'frame' => array( 'x' => 40, 'y' => 360, 'width' => 300, 'height' => 30 ),
					'data' => array( 'meta_key' => 'price', 'label' => 'Price' ),
				),
				array(
					'type' => 'meta',
					'frame' => array( 'x' => 40, 'y' => 400, 'width' => 300, 'height' => 30 ),
					'data' => array( 'meta_key' => 'secret_key', 'label' => 'Secret' ),
				),
				array(
					'type'  => 'signature',
					'frame' => array( 'x' => 40, 'y' => 440, 'width' => 300, 'height' => 30 ),
				),
			),
		);
		return array(
			'schema'  => 'pgfw-builder',
			'version' => 2,
			'page'    => array( 'width' => 100, 'height' => 100 ),
			'pages'   => array( $page, $page, $page, $page ),
		);
	}

	/**
	 * Fake AI.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->calls[] = json_decode( $args['body'], true );
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => is_string( $this->answer ) ? $this->answer : wp_json_encode( $this->answer ) ) ) ),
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
	 * Generate: prompt has the context; result is a clean, valid v2 document.
	 */
	public function test_generate_and_clean() {
		$doc = PGFW_AI_Template::generate(
			'A green magazine layout',
			array(
				'post_type' => 'product',
				'width'     => 794,
				'height'    => 1123,
				'meta_keys' => array( 'price', 'sku' ),
			)
		);
		$this->assertNotWPError( $doc );
		$system = $this->calls[0]['messages'][0]['content'];
		$this->assertStringContainsString( '794 x 1123 px', $system );
		$this->assertStringContainsString( 'one of: price, sku', $system );
		$this->assertStringContainsString( 'filled with each product', $system );
		$this->assertStringContainsString( 'A green magazine layout', end( $this->calls[0]['messages'] )['content'] );

		$this->assertTrue( PGFW_Builder_Schema::validate( $doc ) );
		$this->assertSame( array( 794, 1123 ), array( $doc['page']['width'], $doc['page']['height'] ), 'page size from the Builder' );
		$this->assertCount( 3, $doc['pages'], 'at most 3 pages' );
		$blocks = $doc['pages'][0]['blocks'];
		$this->assertSame( array( 'rectangle', 'text', 'text', 'image', 'meta' ), wp_list_pluck( $blocks, 'type' ), 'unknown meta key and signature dropped' );
		$this->assertSame( 96, $blocks[1]['style']['font_size'] );
		$this->assertSame( 'static', $blocks[2]['data']['source'] );
		$this->assertSame( '{{site.name}}', $blocks[2]['data']['content'], 'plain text, tags and scripts removed' );
		$this->assertSame( array( 394, 1043 ), array( $blocks[2]['frame']['x'], $blocks[2]['frame']['y'] ), 'kept inside the page' );
		$this->assertSame( array( 'featured_image', '' ), array( $blocks[3]['data']['source'], $blocks[3]['data']['content'] ) );
		$this->assertSame( 'price', $blocks[4]['data']['meta_key'] );

		$v1 = PGFW_Builder_Schema::to_v1( $doc );
		$this->assertSame( 'post_title', $v1['pages'][0]['blocks'][1]['source'] );
		$this->assertSame( '#14532d', $v1['pages'][0]['blocks'][0]['background_color'] );
	}

	/**
	 * Invalid or empty answers give clear errors.
	 */
	public function test_errors() {
		$this->assertSame( 'pgfw_ai_template_empty', PGFW_AI_Template::generate( '  ', array() )->get_error_code() );
		$this->answer = array( 'schema' => 'other' );
		$this->assertSame( 'pgfw_ai_template_invalid', PGFW_AI_Template::generate( 'x', array() )->get_error_code() );
		$this->answer = array(
			'pages' => array(
				array(
					'blocks' => array(
						array(
							'type'  => 'signature',
							'frame' => array( 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10 ),
						),
					),
				),
			),
		);
		$this->assertSame( 'pgfw_ai_template_empty', PGFW_AI_Template::generate( 'x', array() )->get_error_code(), 'schema header added, nothing usable' );
		$this->answer = 'not json';
		$this->assertWPError( PGFW_AI_Template::generate( 'x', array() ) );
	}

	/**
	 * Builder markup: button disabled until AI is set up.
	 */
	public function test_markup() {
		ob_start();
		PGFW_AI_Template::markup();
		$this->assertStringNotContainsString( 'disabled', ob_get_clean() );
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'enabled' => 0 ) ) );
		ob_start();
		PGFW_AI_Template::markup();
		$this->assertStringContainsString( 'disabled', ob_get_clean() );
		ob_start();
		PGFW_AI_Template::dialog();
		$this->assertStringContainsString( 'pgfw-ai-builder-prompt', ob_get_clean() );
	}
}
