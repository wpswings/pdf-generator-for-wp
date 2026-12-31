<?php
/**
 * Chat with PDF / Flipbook tests (WPS-8654).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * PDF index (extraction, chunks, BM25) and chat answers.
 */
class Test_PGFW_AI_Chat extends WP_UnitTestCase {

	/**
	 * Mock AI provider.
	 *
	 * @var PGFW_AI_Mock
	 */
	private $ai;

	/**
	 * PDF attachment.
	 *
	 * @var int
	 */
	private $pdf;

	/**
	 * Set up: a 3-page PDF in the Media Library.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_AI_Chat::OPTION );
		PGFW_PDF_Index::install();
		$this->ai = PGFW_AI_Mock::start(
			'openai',
			array(
				'monthly_cap' => 0,
				'cache'       => 0,
			)
		);
		$this->ai->otherwise(
			array(
				'answer' => 'Feed the colony fondant or thick sugar syrup in winter (p. 2).',
				'pages'  => array( 2 ),
			)
		);
		PGFW_AI_Chat::save( array( 'enabled' => 1 ) );
		$this->pdf = $this->make_pdf();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		$this->ai->stop();
		parent::tear_down();
	}

	/**
	 * Create the PDF.
	 *
	 * @return int Attachment ID.
	 */
	private function make_pdf() {
		$filler = str_repeat( 'General notes about the garden season and the weather. ', 40 );
		$html   = '<html><body>'
			. '<h1>Bee keeping guide</h1><p>Honeybees live in colonies with one queen. ' . $filler . '</p>'
			. '<div style="page-break-before:always"><h2>Feeding</h2><p>In winter, feed the colony with fondant or thick sugar syrup when stores run low. ' . $filler . '</p></div>'
			. '<div style="page-break-before:always"><h2>Swarming</h2><p>Swarms happen in spring when the hive is crowded. Add a super to give the bees more space. ' . $filler . '</p></div>'
			. '</body></html>';
		$engine = pgfw_get_engine();
		$engine->load_html( $html );
		$engine->render();
		$upload = wp_upload_bits( 'bee-guide.pdf', null, $engine->output() );
		$id     = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'Bee guide',
				'file'           => $upload['file'],
			)
		);
		update_attached_file( $id, $upload['file'] );
		return $id;
	}

	/**
	 * Tokenizer: lower case, stop words, simple plurals.
	 */
	public function test_tokenize() {
		$this->assertSame( array( 'colony', 'queen', 'bee', 'class' ), PGFW_PDF_Index::tokenize( 'The Colonies have a QUEEN, bees & class!' ) );
		$this->assertSame( array( 'über', 'größe', '2026' ), PGFW_PDF_Index::tokenize( 'Über Größe 2026' ) );
	}

	/**
	 * Chunks stay on their page and overlap.
	 */
	public function test_chunks() {
		$chunks = PGFW_PDF_Index::chunks(
			array(
				1 => str_repeat( 'word ', 300 ),
				2 => 'short page',
			)
		);
		$this->assertCount( 4, $chunks, 'words 0-159, 130-289, 260-299, then page 2' );
		$this->assertSame( array( 1, 1, 1, 2 ), wp_list_pluck( $chunks, 'page' ) );
		$this->assertSame( 160, str_word_count( $chunks[0]['content'] ) );
	}

	/**
	 * Real PDF: extracted per page, indexed, best passage on the right page.
	 */
	public function test_index_and_search() {
		$status = PGFW_PDF_Index::build( 'attachment', $this->pdf );
		$this->assertSame( 'ok', $status['status'] );
		$this->assertSame( 3, $status['pages'] );
		$this->assertTrue( PGFW_PDF_Index::is_current( 'attachment', $this->pdf ) );

		$hits = PGFW_PDF_Index::search( 'attachment', $this->pdf, 'What should I feed bees in winter?' );
		$this->assertSame( 2, $hits[0]['page'] );
		$this->assertStringContainsString( 'fondant', $hits[0]['content'] );
		$this->assertSame( 3, PGFW_PDF_Index::search( 'attachment', $this->pdf, 'Why do swarms happen?' )[0]['page'] );
		$this->assertSame( array(), PGFW_PDF_Index::search( 'attachment', $this->pdf, 'the and of' ) );
		$this->assertSame( array(), PGFW_PDF_Index::search( 'attachment', $this->pdf, 'xylophone' ) );

		PGFW_PDF_Index::build( 'attachment', $this->pdf );
		global $wpdb;
		$this->assertSame( (string) $status['chunks'], $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . PGFW_PDF_Index::table() . ' WHERE doc = %s', 'attachment:' . $this->pdf ) ), 'rebuild replaces chunks' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Flipbook PDFs are found from their URL; missing files give a clear error.
	 */
	public function test_flipbook_source() {
		$book = self::factory()->post->create( array( 'post_type' => 'flipbook' ) );
		update_post_meta( $book, '_fb_pdf_url', wp_get_attachment_url( $this->pdf ) );
		$this->assertSame( get_attached_file( $this->pdf ), PGFW_PDF_Index::source_file( 'flipbook', $book ) );
		update_post_meta( $book, '_fb_pdf_url', 'https://elsewhere.example/a.pdf' );
		$this->assertWPError( PGFW_PDF_Index::source_file( 'flipbook', $book ) );
		$error = PGFW_PDF_Index::build( 'flipbook', $book );
		$this->assertSame( 'error', PGFW_PDF_Index::status( $book )['status'] );
		$this->assertSame( $error->get_error_message(), PGFW_PDF_Index::status( $book )['error'] );
	}

	/**
	 * Answers: AI from the best passages with sources; search-only without AI; nothing found.
	 */
	public function test_answers() {
		update_post_meta( $this->pdf, PGFW_AI_Chat::ENABLED, 1 );
		PGFW_PDF_Index::build( 'attachment', $this->pdf );
		$result = PGFW_AI_Chat::answer( $this->pdf, 'What should I feed bees in winter?' );
		$this->assertSame( 'ai', $result['mode'] );
		$this->assertStringContainsString( 'fondant', $result['answer'] );
		$this->assertSame( array( 2 ), wp_list_pluck( $result['sources'], 'page' ), 'only cited pages' );
		$user = $this->ai->last()['prompt'];
		$this->assertStringContainsString( 'Document: Bee guide', $user );
		$this->assertStringContainsString( '[p. 2]', $user );
		$this->assertStringContainsString( 'Question: What should I feed bees in winter?', $user );

		$this->assertSame( 'none', PGFW_AI_Chat::answer( $this->pdf, 'xylophone' )['mode'] );
		$this->assertSame( 1, $this->ai->count(), 'no AI call when nothing matches' );

		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'enabled' => 0 ) ) );
		$search = PGFW_AI_Chat::answer( $this->pdf, 'swarm' );
		$this->assertSame( 'search', $search['mode'] );
		$this->assertSame( 3, $search['sources'][0]['page'] );
	}

	/**
	 * Permissions, REST and rate limit.
	 */
	public function test_rest_permissions() {
		$request = new WP_REST_Request( 'POST', '/pgfw/v2/chat' );
		$request->set_body_params(
			array(
				'id'       => $this->pdf,
				'question' => 'feeding in winter',
			)
		);
		$this->assertSame( 404, rest_do_request( $request )->get_status(), 'chat off for this PDF' );
		update_post_meta( $this->pdf, PGFW_AI_Chat::ENABLED, 1 );
		$this->assertSame( 409, rest_do_request( $request )->get_status(), 'not indexed' );
		PGFW_PDF_Index::build( 'attachment', $this->pdf );
		PGFW_AI_Chat::save( array_merge( PGFW_AI_Chat::settings(), array( 'visitor_limit' => 1 ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'ai', $response->get_data()['mode'] );
		$this->assertSame( 429, rest_do_request( $request )->get_status() );
		$post = self::factory()->post->create();
		$request->set_param( 'id', $post );
		$this->assertSame( 404, rest_do_request( $request )->get_status(), 'not a PDF' );
		PGFW_AI_Chat::save( array_merge( PGFW_AI_Chat::settings(), array( 'audience' => 'logged_in', 'visitor_limit' => 0 ) ) );
		$this->assertSame( 401, PGFW_AI_Chat::can_chat( $this->pdf )->get_error_data()['status'] );
	}

	/**
	 * No answers from locked documents: lead gate, flipbook password, private or protected parent page (#229).
	 */
	public function test_locked_documents() {
		$ask  = function ( $id ) {
			$request = new WP_REST_Request( 'POST', '/pgfw/v2/chat' );
			$request->set_body_params(
				array(
					'id'       => $id,
					'question' => 'feeding in winter',
				)
			);
			return rest_do_request( $request )->get_status();
		};
		$book = self::factory()->post->create( array( 'post_type' => 'flipbook' ) );
		update_post_meta( $book, '_fb_pdf_url', wp_get_attachment_url( $this->pdf ) );
		update_post_meta( $book, PGFW_AI_Chat::ENABLED, 1 );
		update_post_meta( $this->pdf, PGFW_AI_Chat::ENABLED, 1 );
		PGFW_PDF_Index::build( 'flipbook', $book );
		PGFW_PDF_Index::build( 'attachment', $this->pdf );
		$this->assertSame( 200, $ask( $book ) );
		$this->assertSame( 200, $ask( $this->pdf ) );

		$gate = function ( $required, $source ) {
			return 'flipbook' === $source ? true : $required;
		};
		add_filter( 'pgfw_lead_gate_required', $gate, 99, 2 );
		$this->assertSame( 403, $ask( $book ), 'lead form not filled in' );
		$this->assertSame( '', PGFW_AI_Chat::widget( $book ) );
		remove_filter( 'pgfw_lead_gate_required', $gate, 99 );

		wp_update_post(
			array(
				'ID'            => $book,
				'post_password' => 'secret',
			)
		);
		$this->assertSame( 403, $ask( $book ), 'flipbook password' );
		$this->assertSame( '', PGFW_AI_Chat::widget( $book ) );

		$page = self::factory()->post->create( array( 'post_status' => 'private' ) );
		wp_update_post(
			array(
				'ID'          => $this->pdf,
				'post_parent' => $page,
			)
		);
		$this->assertSame( 404, $ask( $this->pdf ), 'PDF of a private page' );
		wp_update_post(
			array(
				'ID'            => $page,
				'post_status'   => 'publish',
				'post_password' => 'secret',
			)
		);
		$this->assertSame( 403, $ask( $this->pdf ), 'PDF of a password-protected page' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, $ask( $this->pdf ), 'editors can always ask' );
		$this->assertSame( 200, $ask( $book ) );
	}

	/**
	 * Widget, shortcode, flipbook auto display, block.
	 */
	public function test_widget_placements() {
		$this->assertSame( '', do_shortcode( '[pgfw_pdf_chat id="' . $this->pdf . '"]' ), 'hidden until ready' );
		update_post_meta( $this->pdf, PGFW_AI_Chat::ENABLED, 1 );
		PGFW_PDF_Index::build( 'attachment', $this->pdf );
		$html = do_shortcode( '[pgfw_pdf_chat id="' . $this->pdf . '"]' );
		$this->assertStringContainsString( 'class="pgfw-chat" data-id="' . $this->pdf . '"', $html );
		$this->assertStringContainsString( 'Ask this document', $html );
		$this->assertTrue( wp_script_is( 'pgfw-pdf-chat', 'enqueued' ) );
		$this->assertStringContainsString( 'pgfw-chat', PGFW_AI_Chat::after_flipbook( '<div>book</div>', 'flipbook', array( 'id' => $this->pdf ) ) );
		$this->assertSame( '<div>x</div>', PGFW_AI_Chat::after_flipbook( '<div>x</div>', 'gallery', array( 'id' => $this->pdf ) ) );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'pgfw/pdf-chat' ) );
		$this->assertStringContainsString( 'pgfw-chat', render_block( array( 'blockName' => 'pgfw/pdf-chat', 'attrs' => array( 'id' => $this->pdf ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ) );
		$this->assertArrayHasKey( $this->pdf, PGFW_AI_Chat::documents() );
	}
}
