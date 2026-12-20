<?php
/**
 * AI Cover Page and AI Catalog Copy tests (WPS-8649).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * AI cover and catalog copy.
 */
class Test_PGFW_AI_Cover_Copy extends PGFW_Woo_TestCase {

	/**
	 * AI calls.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION, PGFW_AI_Cover::OPTION, PGFW_AI_Catalog_Copy::OPTION, PGFW_AI_Catalog_Copy::RUN, PGFW_AI_Catalog_Copy::VERSION ) as $option ) {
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
		PGFW_AI_Cover::save( array( 'enabled' => 1 ) );
		PGFW_AI_Catalog_Copy::save( array( 'enabled' => 1 ) );
		PGFW_Events::reset();
		$this->calls = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		PGFW_Events::reset();
		parent::tear_down();
	}

	/**
	 * Fake OpenAI: cover JSON or copy JSON depending on the prompt.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock_http( $pre, $args, $url ) {
		$body          = json_decode( $args['body'], true );
		$this->calls[] = $body;
		$user          = end( $body['messages'] )['content'];
		$answer        = 0 === strpos( $user, 'Product:' )
			? array( 'copy' => 'Copy for ' . trim( strtok( substr( $user, 9 ), "\n" ) ) . '.' )
			: array(
				'title'    => 'A Field Guide to Bees',
				'subtitle' => 'Why pollinators matter and how to help',
				'blurb'    => 'A short guide to the bees in your garden.',
			);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => wp_json_encode( $answer ) ) ) ),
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
	 * Run the document HTML filter as the PDF engine would.
	 *
	 * @param array $context Context.
	 * @return string
	 */
	private function document_html( array $context ) {
		return apply_filters( 'pgfw_document_html', '<html><body class="x"><p>Article</p></body></html>', $context, null );
	}

	/**
	 * Generate a cover; it is added as the first page of that post's PDF only.
	 */
	public function test_cover_generate_and_inject() {
		$post  = self::factory()->post->create(
			array(
				'post_title'   => 'Bees',
				'post_content' => 'Bees pollinate crops.',
			)
		);
		$other = self::factory()->post->create();
		$cover = PGFW_AI_Cover::generate( $post );
		$this->assertSame( 'A Field Guide to Bees', $cover['title'] );
		$this->assertSame( 'ai', PGFW_AI_Cover::get( $post )['source'] );
		$this->assertStringContainsString( 'Original title: Bees', end( $this->calls[0]['messages'] )['content'] );

		$html = $this->document_html(
			array(
				'source'    => 'post',
				'object_id' => $post,
				'mode'      => 'download_locally',
			)
		);
		$this->assertMatchesRegularExpression( '/<body class="x"><div class="pgfw-ai-cover pgfw-ai-cover-classic"/', $html );
		$this->assertStringContainsString( 'Why pollinators matter', $html );
		$this->assertStringContainsString( 'page-break-after:always', $html );
		$this->assertSame( 1, substr_count( apply_filters( 'pgfw_document_html', $html, array( 'source' => 'post', 'object_id' => $post ), null ), 'pgfw-ai-cover-classic' ), 'not added twice' );

		$plain = '<html><body class="x"><p>Article</p></body></html>';
		$this->assertSame( $plain, $this->document_html( array( 'source' => 'post', 'object_id' => $other ) ), 'no cover stored' );
		$this->assertSame( $plain, $this->document_html( array( 'source' => 'post', 'object_id' => array( $post, $other ) ) ), 'bulk' );
		$this->assertSame( $plain, $this->document_html( array( 'source' => 'woo', 'object_id' => $post ) ) );
		$this->assertStringContainsString( 'pgfw-ai-cover', $this->document_html( array( 'source' => 'post', 'object_id' => array( $post ) ) ) );

		PGFW_AI_Cover::save( array_merge( PGFW_AI_Cover::settings(), array( 'layout' => 'bold' ) ) );
		$this->assertStringContainsString( 'pgfw-ai-cover-bold', $this->document_html( array( 'source' => 'post', 'object_id' => $post ) ) );
		PGFW_AI_Cover::save( array_merge( PGFW_AI_Cover::settings(), array( 'post_types' => array( 'page' ) ) ) );
		$this->assertSame( $plain, $this->document_html( array( 'source' => 'post', 'object_id' => $post ) ) );
	}

	/**
	 * The classic cover is dropped only when the AI cover is used.
	 */
	public function test_classic_cover_suppressed() {
		$post = self::factory()->post->create();
		PGFW_Events::push(
			array(
				'source'    => 'post',
				'object_id' => $post,
			)
		);
		$this->assertSame( '<div>classic</div>', apply_filters( 'wps_pgfw_add_cover_page_template_to_single_pdf', '<div>classic</div>' ) );
		update_post_meta( $post, PGFW_AI_Cover::META, array( 'title' => 'T' ) );
		$this->assertSame( '', apply_filters( 'wps_pgfw_add_cover_page_template_to_single_pdf', '<div>classic</div>' ) );
		PGFW_Events::pop();
	}

	/**
	 * Engine run: the cover reaches the rendered document.
	 */
	public function test_cover_in_rendered_pdf() {
		$post = self::factory()->post->create( array( 'post_title' => 'Bees' ) );
		update_post_meta(
			$post,
			PGFW_AI_Cover::META,
			array(
				'title'    => 'Cover Title Here',
				'subtitle' => 'Sub',
				'blurb'    => 'Blurb',
			)
		);
		$text = '';
		add_action(
			'pgfw_before_render',
			function ( $engine ) use ( &$text ) {
				$text = $engine->get_native()->getDom()->textContent;
			}
		);
		PGFW_Events::push(
			array(
				'source'    => 'post',
				'object_id' => $post,
			)
		);
		$engine = pgfw_get_engine();
		$engine->load_html( '<html><body><p>Body text</p></body></html>' );
		$engine->render();
		PGFW_Events::pop();
		$this->assertLessThan( strpos( $text, 'Body text' ), strpos( $text, 'Cover Title Here' ) );
		$this->assertSame( '%PDF', substr( $engine->output(), 0, 4 ) );
	}

	/**
	 * Meta box save: manual text, unchanged text keeps "ai", empty title removes the cover.
	 */
	public function test_cover_meta_box_save() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$post = self::factory()->post->create();
		PGFW_AI_Cover::generate( $post );
		$_POST['pgfw_ai_cover_nonce'] = wp_create_nonce( 'pgfw_ai_cover_save' );
		$_POST['pgfw_ai_cover']       = PGFW_AI_Cover::get( $post );
		PGFW_AI_Cover::save_meta_box( $post, get_post( $post ) );
		$this->assertSame( 'ai', PGFW_AI_Cover::get( $post )['source'] );
		$_POST['pgfw_ai_cover']['title'] = 'My own title';
		PGFW_AI_Cover::save_meta_box( $post, get_post( $post ) );
		$this->assertSame( array( 'My own title', 'manual' ), array( PGFW_AI_Cover::get( $post )['title'], PGFW_AI_Cover::get( $post )['source'] ) );
		$_POST['pgfw_ai_cover']['title'] = '';
		PGFW_AI_Cover::save_meta_box( $post, get_post( $post ) );
		$this->assertNull( PGFW_AI_Cover::get( $post ) );
		unset( $_POST['pgfw_ai_cover_nonce'], $_POST['pgfw_ai_cover'] );
	}

	/**
	 * Automatic covers on first publish (queued), job skips posts that got a cover meanwhile.
	 */
	public function test_cover_auto_on_publish() {
		PGFW_AI_Cover::save( array_merge( PGFW_AI_Cover::settings(), array( 'auto' => 1 ) ) );
		$post = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		wp_publish_post( $post );
		$this->assertTrue( as_has_scheduled_action( PGFW_Job::HOOK ) );
		$this->assertSame( array(), $this->calls, 'nothing during the save' );
		PGFW_AI_Cover::run_job( array( 'post_id' => $post ) );
		$this->assertSame( 'A Field Guide to Bees', PGFW_AI_Cover::get( $post )['title'] );
		PGFW_AI_Cover::run_job( array( 'post_id' => $post ) );
		$this->assertCount( 1, $this->calls );
	}

	/**
	 * Catalog copy replaces the catalog description, changes the catalog cache key, and follows product changes.
	 */
	public function test_catalog_copy() {
		$product = new WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->set_short_description( 'A 300 ml ceramic mug.' );
		$product->save();
		$settings = array_merge( PGFW_Catalog_Settings::get(), array( 'show_description' => true ) );
		$this->assertSame( 'A 300 ml ceramic mug.', PGFW_Catalog::product_data( $product, $settings )['description'] );

		$key = PGFW_AI_Catalog_Copy::cache_key( array() );
		$this->assertSame( 'Copy for Blue Mug.', PGFW_AI_Catalog_Copy::generate( $product->get_id() ) );
		$this->assertNotSame( $key, PGFW_AI_Catalog_Copy::cache_key( array() ) );
		$this->assertSame( 'Copy for Blue Mug.', PGFW_Catalog::product_data( $product, $settings )['description'] );
		$this->assertSame( '', PGFW_Catalog::product_data( $product, array_merge( $settings, array( 'show_description' => false ) ) )['description'], 'descriptions off stay off' );
		$this->assertStringContainsString( 'at most 25 words', $this->calls[0]['messages'][0]['content'] );

		$this->assertFalse( PGFW_AI_Catalog_Copy::needs_copy( $product ) );
		$product->set_short_description( 'Now 350 ml.' );
		$product->save();
		$this->assertTrue( PGFW_AI_Catalog_Copy::needs_copy( wc_get_product( $product->get_id() ) ) );

		PGFW_AI_Catalog_Copy::save( array_merge( PGFW_AI_Catalog_Copy::settings(), array( 'enabled' => 0 ) ) );
		$this->assertSame( 'Now 350 ml.', PGFW_Catalog::product_data( wc_get_product( $product->get_id() ), $settings )['description'] );
	}

	/**
	 * Bulk run in batches; hand-written copy is kept; a second run writes nothing.
	 */
	public function test_bulk_run() {
		$ids = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_name( 'Item ' . $i );
			$product->set_status( 'publish' );
			$product->save();
			$ids[] = $product->get_id();
		}
		update_post_meta(
			$ids[0],
			PGFW_AI_Catalog_Copy::META,
			array(
				'text'   => 'Mine.',
				'hash'   => 'old',
				'manual' => true,
			)
		);
		$this->assertTrue( PGFW_AI_Catalog_Copy::start() );
		$this->assertSame( 'running', PGFW_AI_Catalog_Copy::run_state()['status'] );
		PGFW_AI_Catalog_Copy::run_job( array( 'page' => 1 ) );
		$this->assertSame( 'running', PGFW_AI_Catalog_Copy::run_state()['status'], 'next batch queued' );
		PGFW_AI_Catalog_Copy::run_job( array( 'page' => 2 ) );
		$state = PGFW_AI_Catalog_Copy::run_state();
		$this->assertSame( array( 'done', 11, 0, 1 ), array( $state['status'], $state['done'], $state['failed'], $state['skipped'] ) );
		$this->assertSame( 'Mine.', PGFW_AI_Catalog_Copy::get( $ids[0] )['text'] );
		$this->assertSame( 'Copy for Item 12.', PGFW_AI_Catalog_Copy::get( $ids[11] )['text'] );
		$this->assertSame( 12, PGFW_AI_Catalog_Copy::coverage()['with'] );

		PGFW_AI_Catalog_Copy::start();
		PGFW_AI_Catalog_Copy::run_job( array( 'page' => 1 ) );
		PGFW_AI_Catalog_Copy::run_job( array( 'page' => 2 ) );
		$this->assertCount( 11, $this->calls, 'nothing rewritten' );
	}

	/**
	 * The token limit stops the bulk run.
	 */
	public function test_bulk_stops_at_cap() {
		for ( $i = 1; $i <= 3; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_name( 'Cap ' . $i );
			$product->save();
		}
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'monthly_cap' => 300 ) ) );
		PGFW_AI_Catalog_Copy::start();
		PGFW_AI_Catalog_Copy::run_job( array( 'page' => 1 ) );
		$state = PGFW_AI_Catalog_Copy::run_state();
		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( 1, $state['failed'] );
		$this->assertStringContainsString( 'token limit', $state['error'] );
	}

	/**
	 * Hand edits in the product box are marked as manual.
	 */
	public function test_copy_meta_box_save() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$product = new WC_Product_Simple();
		$product->set_name( 'Lamp' );
		$product->save();
		PGFW_AI_Catalog_Copy::generate( $product->get_id() );
		$_POST['pgfw_ai_copy_nonce'] = wp_create_nonce( 'pgfw_ai_copy_save' );
		$_POST['pgfw_ai_copy']       = 'Copy for Lamp.';
		PGFW_AI_Catalog_Copy::save_meta_box( $product->get_id() );
		$this->assertFalse( PGFW_AI_Catalog_Copy::get( $product->get_id() )['manual'], 'unchanged' );
		$_POST['pgfw_ai_copy'] = 'A warm desk lamp.';
		PGFW_AI_Catalog_Copy::save_meta_box( $product->get_id() );
		$this->assertTrue( PGFW_AI_Catalog_Copy::get( $product->get_id() )['manual'] );
		$_POST['pgfw_ai_copy'] = '';
		PGFW_AI_Catalog_Copy::save_meta_box( $product->get_id() );
		$this->assertNull( PGFW_AI_Catalog_Copy::get( $product->get_id() ) );
		unset( $_POST['pgfw_ai_copy_nonce'], $_POST['pgfw_ai_copy'] );
	}
}
