<?php
/**
 * AI Content Cleanup and AI Alt-text tests (WPS-8650).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Cleanup and alt text.
 */
class Test_PGFW_AI_Cleanup_Alt extends WP_UnitTestCase {

	/**
	 * Captured AI requests: [ url, body ].
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION, PGFW_AI_Cleanup::OPTION, PGFW_AI_Alt_Text::OPTION, PGFW_AI_Alt_Text::RUN ) as $option ) {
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
		PGFW_AI_Key_Store::set( 'anthropic', 'sk-ant' );
		PGFW_AI_Key_Store::set( 'gemini', 'g-key' );
		PGFW_AI_Cleanup::save(
			array(
				'enabled' => 1,
				'ai'      => 1,
			)
		);
		PGFW_AI_Alt_Text::save( array( 'enabled' => 1 ) );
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
	 * Fake providers.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock_http( $pre, $args, $url ) {
		$body          = json_decode( $args['body'], true );
		$this->calls[] = array( $url, $body );
		$all           = wp_json_encode( $body );
		$answer        = false !== strpos( $all, 'alternative text' ) || false !== strpos( $all, 'alt text' )
			? array( 'alt' => 'A red square on a white background.' )
			: array(
				'remove'      => array( 2, 99 ),
				'page_breaks' => array( 1, 2, 4 ),
				'notes'       => 'Removed a sponsored box.',
			);
		$text = wp_json_encode( $answer );
		if ( false !== strpos( $url, 'anthropic' ) ) {
			$out = array(
				'content'     => array(
					array(
						'type' => 'text',
						'text' => $text,
					),
				),
				'stop_reason' => 'end_turn',
				'usage'       => array(
					'input_tokens'  => 5,
					'output_tokens' => 5,
				),
			);
		} elseif ( false !== strpos( $url, 'generativelanguage' ) ) {
			$out = array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => $text ) ) ) ) ) );
		} else {
			$out = array(
				'choices' => array( array( 'message' => array( 'content' => $text ) ) ),
				'usage'   => array(
					'prompt_tokens'     => 5,
					'completion_tokens' => 5,
				),
			);
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $out ),
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Article used in the tests.
	 *
	 * @return string
	 */
	private function article() {
		return '<p>Bees pollinate crops — très important.</p>'
			. '<div class="promo-box"><p>Buy our honey today! 20% off.</p></div>'
			. '<div class="sharedaddy"><a href="#">Share on X</a></div>'
			. '<p>[my_form id="3"] Wild bees nest in the ground.</p>'
			. '<h2>How to help</h2>'
			. '<p>Plant native flowers [1] and leave lawn unmown.</p>'
			. '<script>track();</script><form><input name="q"></form>'
			. '<div class="wp-block-group"><p>Keep this</p><ul class="jp-relatedposts"><li>Related: wasps</li></ul></div>';
	}

	/**
	 * Basic clean-up without AI.
	 */
	public function test_basic_clean() {
		$clean = PGFW_AI_Cleanup::clean( $this->article() );
		$this->assertStringNotContainsString( 'Share on X', $clean );
		$this->assertStringNotContainsString( 'my_form', $clean );
		$this->assertStringNotContainsString( 'track()', $clean );
		$this->assertStringNotContainsString( '<form', $clean );
		$this->assertStringNotContainsString( 'Related: wasps', $clean );
		$this->assertStringContainsString( 'Keep this', $clean );
		$this->assertStringContainsString( 'très important', $clean, 'UTF-8 kept' );
		$this->assertStringContainsString( 'flowers [1] and', $clean, 'footnote kept' );
		$this->assertStringContainsString( 'Buy our honey', $clean, 'only the AI removes this' );
		$this->assertSame( '', PGFW_AI_Cleanup::clean( '' ) );
	}

	/**
	 * Only post PDFs are cleaned.
	 */
	public function test_filter_only_in_pdf() {
		$post = self::factory()->post->create( array( 'post_content' => $this->article() ) );
		$this->assertStringContainsString( 'Share on X', apply_filters( 'the_content', $this->article() ) );
		PGFW_Events::push(
			array(
				'source'    => 'post',
				'object_id' => $post,
			)
		);
		$this->assertStringNotContainsString( 'Share on X', apply_filters( 'the_content', $this->article() ) );
		update_post_meta( $post, PGFW_AI_Cleanup::OFF, 1 );
		$this->assertStringContainsString( 'Share on X', apply_filters( 'the_content', $this->article() ), 'off for this post' );
		delete_post_meta( $post, PGFW_AI_Cleanup::OFF );
		PGFW_AI_Cleanup::save( array_merge( PGFW_AI_Cleanup::settings(), array( 'post_types' => array( 'page' ) ) ) );
		$this->assertStringContainsString( 'Share on X', apply_filters( 'the_content', $this->article() ), 'other type' );
		PGFW_Events::pop();
	}

	/**
	 * AI analysis: block 2 left out, page breaks (not before the first or a removed block), stable after edits elsewhere.
	 */
	public function test_ai_analysis() {
		$post     = self::factory()->post->create(
			array(
				'post_title'   => 'Bees',
				'post_content' => $this->article(),
			)
		);
		$analysis = PGFW_AI_Cleanup::analyse( $post );
		$prompt   = end( $this->calls[0][1]['messages'] )['content'];
		$this->assertStringContainsString( '[2] <div> Buy our honey today!', $prompt );
		$this->assertStringNotContainsString( 'Share on X', $prompt, 'basic noise not sent' );
		$this->assertCount( 1, $analysis['remove'] );
		$this->assertCount( 1, $analysis['breaks'] );
		$this->assertStringContainsString( 'Buy our honey', PGFW_AI_Cleanup::describe( $analysis ) );
		$this->assertStringContainsString( 'Removed a sponsored box.', PGFW_AI_Cleanup::describe( $analysis ) );

		PGFW_Events::push(
			array(
				'source'    => 'post',
				'object_id' => $post,
			)
		);
		$html = apply_filters( 'the_content', get_post( $post )->post_content );
		$this->assertStringNotContainsString( 'Buy our honey', $html );
		$this->assertMatchesRegularExpression( '/<h2[^>]*style="page-break-before:always;"[^>]*>How to help/', $html );

		$edited = str_replace( 'Wild bees nest', 'Many wild bees nest', get_post( $post )->post_content );
		$html   = apply_filters( 'the_content', $edited );
		$this->assertStringNotContainsString( 'Buy our honey', $html, 'still matched' );

		PGFW_AI_Cleanup::save( array_merge( PGFW_AI_Cleanup::settings(), array( 'ai' => 0 ) ) );
		$this->assertStringContainsString( 'Buy our honey', apply_filters( 'the_content', $edited ), 'AI part off' );
		PGFW_Events::pop();
	}

	/**
	 * Automatic analysis queued when a published post changes, not when it is unchanged.
	 */
	public function test_auto_queue() {
		PGFW_AI_Cleanup::save( array_merge( PGFW_AI_Cleanup::settings(), array( 'auto' => 1 ) ) );
		$post = self::factory()->post->create( array( 'post_content' => $this->article() ) );
		$this->assertTrue( as_has_scheduled_action( PGFW_Job::HOOK ) );
		as_unschedule_all_actions( PGFW_Job::HOOK );
		PGFW_AI_Cleanup::run_job( array( 'post_id' => $post ) );
		wp_update_post(
			array(
				'ID'         => $post,
				'post_title' => 'New title',
			)
		);
		$this->assertFalse( as_has_scheduled_action( PGFW_Job::HOOK ), 'content unchanged' );
	}

	/**
	 * A small real image.
	 *
	 * @return int Attachment ID.
	 */
	private function image() {
		$file = wp_tempnam( 'pgfw-img' ) . '.png';
		$img  = imagecreatetruecolor( 40, 30 );
		imagefill( $img, 0, 0, imagecolorallocate( $img, 255, 0, 0 ) );
		imagepng( $img, $file );
		$id = self::factory()->attachment->create_upload_object( $file );
		wp_delete_file( $file );
		return $id;
	}

	/**
	 * Alt text: image sent to the model, saved, existing alt kept unless asked.
	 */
	public function test_alt_text_generate() {
		$id  = $this->image();
		$alt = PGFW_AI_Alt_Text::generate( $id );
		$this->assertSame( 'A red square on a white background.', $alt );
		$this->assertSame( $alt, get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( '1', get_post_meta( $id, PGFW_AI_Alt_Text::MARK, true ) );
		$content = end( $this->calls[0][1]['messages'] )['content'];
		$this->assertSame( 'image_url', $content[1]['type'] );
		$this->assertStringStartsWith( 'data:image/jpeg;base64,', $content[1]['image_url']['url'] );
		$this->assertStringContainsString( 'en_US', $this->calls[0][1]['messages'][0]['content'] );

		update_post_meta( $id, '_wp_attachment_image_alt', 'Mine' );
		$this->assertSame( 'Mine', PGFW_AI_Alt_Text::generate( $id ) );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'A red square on a white background.', PGFW_AI_Alt_Text::generate( $id, true ) );
	}

	/**
	 * Image payloads for Anthropic and Gemini.
	 */
	public function test_image_payloads() {
		$image = array(
			'mime' => 'image/png',
			'data' => 'QUJD',
		);
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'provider' => 'anthropic' ) ) );
		$this->assertNotWPError( PGFW_AI_Client::complete( array( 'prompt' => 'Describe', 'images' => array( $image, array( 'mime' => 'text/html', 'data' => 'x' ) ) ) ) );
		$content = $this->calls[0][1]['messages'][0]['content'];
		$this->assertSame( array( 'image', 'base64', 'image/png', 'QUJD' ), array( $content[0]['type'], $content[0]['source']['type'], $content[0]['source']['media_type'], $content[0]['source']['data'] ) );
		$this->assertSame( 'Describe', $content[1]['text'] );
		$this->assertCount( 2, $content, 'unsupported type dropped' );

		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'provider' => 'gemini' ) ) );
		PGFW_AI_Client::complete( array( 'prompt' => 'Describe', 'images' => array( $image ) ) );
		$parts = $this->calls[1][1]['contents'][0]['parts'];
		$this->assertSame( 'image/png', $parts[0]['inlineData']['mimeType'] );
		$this->assertSame( 'Describe', $parts[1]['text'] );

		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'provider' => 'openai' ) ) );
		PGFW_AI_Client::complete( array( 'prompt' => 'Plain' ) );
		$this->assertSame( 'Plain', end( $this->calls[2][1]['messages'] )['content'], 'text-only unchanged' );
	}

	/**
	 * Images in post PDFs get alt text from the Media Library.
	 */
	public function test_fill_alts_in_pdf() {
		$id = $this->image();
		update_post_meta( $id, '_wp_attachment_image_alt', 'Red & square' );
		$html = '<img class="wp-image-' . $id . '" src="x.png"><img src="' . wp_get_attachment_url( $id ) . '" alt=""><img src="y.png" alt="Own">';
		$this->assertStringNotContainsString( 'Red &amp; square', apply_filters( 'the_content', $html ), 'not a PDF' );
		PGFW_Events::push( array( 'source' => 'post' ) );
		$out = PGFW_AI_Alt_Text::filter_content( $html );
		PGFW_Events::pop();
		$this->assertSame( 2, substr_count( $out, 'alt="Red &amp; square"' ) );
		$this->assertStringContainsString( 'alt="Own"', $out );
	}

	/**
	 * Bulk run over images without alt, failures are skipped next time.
	 */
	public function test_alt_bulk() {
		$a = $this->image();
		$b = $this->image();
		$c = $this->image();
		update_post_meta( $b, '_wp_attachment_image_alt', 'Has one' );
		$svg = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'file'           => 'missing.png',
			)
		);
		$this->assertSame( 3, PGFW_AI_Alt_Text::missing_count() );
		PGFW_AI_Alt_Text::start();
		PGFW_AI_Alt_Text::run_job( array( 'bulk' => 1 ) );
		$state = PGFW_AI_Alt_Text::run_state();
		$this->assertSame( array( 'done', 2, 1 ), array( $state['status'], $state['done'], $state['failed'] ) );
		$this->assertSame( 'Has one', get_post_meta( $b, '_wp_attachment_image_alt', true ) );
		$this->assertNotEmpty( get_post_meta( $c, '_wp_attachment_image_alt', true ) );
		$this->assertNotEmpty( get_post_meta( $svg, PGFW_AI_Alt_Text::FAILED, true ) );
		$this->assertSame( 0, PGFW_AI_Alt_Text::missing_count() );
		$this->assertNotEmpty( get_post_meta( $a, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Upload queues a description only when automatic is on.
	 */
	public function test_alt_on_upload() {
		$this->image();
		$this->assertFalse( as_has_scheduled_action( PGFW_Job::HOOK ) );
		PGFW_AI_Alt_Text::save( array_merge( PGFW_AI_Alt_Text::settings(), array( 'auto' => 1 ) ) );
		$this->image();
		$this->assertTrue( as_has_scheduled_action( PGFW_Job::HOOK ) );
		$this->assertSame( array(), $this->calls );
	}
}
