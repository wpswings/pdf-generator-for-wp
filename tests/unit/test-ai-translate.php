<?php
/**
 * AI Translate PDF tests (WPS-8651).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Translated PDFs.
 */
class Test_PGFW_AI_Translate extends WP_UnitTestCase {

	/**
	 * AI request bodies.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Test post.
	 *
	 * @var int
	 */
	private $post;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION, PGFW_AI_Translate::OPTION, PGFW_AI_Cleanup::OPTION ) as $option ) {
			delete_option( $option );
		}
		PGFW_AI_Client::save(
			array(
				'enabled'     => 1,
				'provider'    => 'openai',
				'monthly_cap' => 0,
			)
		);
		PGFW_AI_Client::clear_cache();
		PGFW_AI_Key_Store::set( 'openai', 'sk-test' );
		// Dompdf cannot show Arabic; the tests use it as their right-to-left language.
		add_filter( 'pgfw_ai_translate_unsupported_languages', '__return_empty_array' );
		PGFW_AI_Translate::save(
			array(
				'enabled'   => 1,
				'languages' => array( 'fr', 'de', 'en', 'ar' ),
			)
		);
		$this->post  = self::factory()->post->create(
			array(
				'post_title'   => 'Bees matter',
				'post_content' => '<p>Bees pollinate crops.</p><div class="sharedaddy">Share</div><h2>How to help</h2><p>Plant flowers.</p>',
			)
		);
		$this->calls = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		remove_all_filters( 'pgfw_ai_translate_human' );
		parent::tear_down();
	}

	/**
	 * Fake translator: "Bees" → "Abeilles", adds a script that must be stripped.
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
		preg_match( '/^Title: (.*)$/m', $user, $title );
		$html = (string) substr( $user, strpos( $user, "HTML:\n" ) + 6 );
		$text = wp_json_encode(
			array(
				'title' => '' !== $title[1] ? str_replace( 'Bees', 'Les abeilles', $title[1] ) : '',
				'html'  => str_replace( array( 'Bees', 'Plant flowers' ), array( 'Les abeilles', 'Plantez des fleurs' ), $html ) . '<script>bad()</script>',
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
	 * Text of a generated PDF.
	 *
	 * @param int $file_id File ID.
	 * @return string
	 */
	private function pdf_html_sent( $file_id ) {
		return (string) PGFW_Generated_Files::get( $file_id )['path'];
	}

	/**
	 * Queue, build in the job, reuse; per-language cache; changes rebuild.
	 */
	public function test_translate_queue_build_reuse() {
		$html = '';
		add_filter(
			'pgfw_ai_translate_html',
			function ( $h ) use ( &$html ) {
				$html = $h;
				return $h;
			}
		);
		$this->assertSame( 'pending', PGFW_AI_Translate::request( $this->post, 'fr' )['status'] );
		$this->assertSame( array(), $this->calls );
		PGFW_AI_Translate::run_job(
			array(
				'post_id' => $this->post,
				'lang'    => 'fr',
				'hash'    => PGFW_AI_Translate::hash( $this->post, 'fr' ),
			)
		);
		$this->assertCount( 1, $this->calls );
		$this->assertStringContainsString( 'into French', $this->calls[0]['messages'][0]['content'] );
		$this->assertStringNotContainsString( 'Share', end( $this->calls[0]['messages'] )['content'], 'cleaned before sending' );
		$this->assertStringContainsString( 'Les abeilles pollinate crops.', $html );
		$this->assertStringContainsString( '<h1>Les abeilles matter</h1>', $html );
		$this->assertStringNotContainsString( 'bad()', $html );
		$this->assertStringContainsString( 'lang="fr" dir="ltr"', $html );
		$this->assertStringContainsString( 'by AI', $html );

		$ready = PGFW_AI_Translate::request( $this->post, 'fr' );
		$this->assertSame( array( 'ready', true ), array( $ready['status'], $ready['cached'] ) );
		$this->assertSame( 'ai_translation', PGFW_Generated_Files::get( $ready['file_id'] )['object_type'] );
		$this->assertStringContainsString( 'bees-matter-fr', basename( $this->pdf_html_sent( $ready['file_id'] ) ) );
		$this->assertCount( 1, $this->calls );

		$this->assertSame( 'pending', PGFW_AI_Translate::request( $this->post, 'de' )['status'], 'other language not cached' );

		wp_update_post(
			array(
				'ID'           => $this->post,
				'post_content' => '<p>Bees changed.</p>',
			)
		);
		$this->assertSame( 'pending', PGFW_AI_Translate::request( $this->post, 'fr' )['status'], 'post changed' );
	}

	/**
	 * Long articles are split into parts at top-level elements; RTL languages.
	 */
	public function test_parts_and_rtl() {
		$block = '<p>' . str_repeat( 'Bees fly. ', 250 ) . '</p>';
		$parts = PGFW_AI_Translate::parts( str_repeat( $block, 5 ), 60000 );
		$this->assertCount( 3, $parts );
		$this->assertSame( 5, substr_count( implode( '', $parts ), '<p>' ) );
		$cut = PGFW_AI_Translate::parts( str_repeat( $block, 5 ), 7000 );
		$this->assertSame( 2, substr_count( implode( '', $cut ), '<p>' ), 'cut at max length' );

		wp_update_post(
			array(
				'ID'           => $this->post,
				'post_content' => str_repeat( $block, 3 ),
			)
		);
		$result = PGFW_AI_Translate::translate( get_post( $this->post ), 'ar' );
		$this->assertCount( 2, $this->calls );
		$this->assertSame( 'Les abeilles matter', $result['title'] );
		$this->assertMatchesRegularExpression( '/^Title: $/m', end( $this->calls[1]['messages'] )['content'], 'title only in the first part' );
		$this->assertTrue( PGFW_AI_Translate::is_rtl( 'ar' ) );
		$this->assertStringContainsString( 'dir="rtl"', PGFW_AI_Translate::render( get_post( $this->post ), $result, 'ar', false ) );
	}

	/**
	 * Human translation (WPML/Polylang) is used without AI.
	 */
	public function test_human_translation() {
		$fr = self::factory()->post->create(
			array(
				'post_title'   => 'Les abeilles comptent',
				'post_content' => '<p>Traduction humaine.</p>',
			)
		);
		add_filter(
			'pgfw_ai_translate_human',
			function ( $id, $post_id, $lang ) use ( $fr ) {
				return 'fr' === $lang ? $fr : $id;
			},
			10,
			3
		);
		$html = '';
		add_filter(
			'pgfw_ai_translate_html',
			function ( $h ) use ( &$html ) {
				$html = $h;
				return $h;
			}
		);
		PGFW_AI_Translate::request( $this->post, 'fr' );
		PGFW_AI_Translate::run_job(
			array(
				'post_id' => $this->post,
				'lang'    => 'fr',
				'hash'    => PGFW_AI_Translate::hash( $this->post, 'fr' ),
			)
		);
		$this->assertSame( array(), $this->calls );
		$this->assertStringContainsString( 'Traduction humaine.', $html );
		$this->assertStringContainsString( 'French version', $html );
		$this->assertTrue( PGFW_AI_Translate::request( $this->post, 'fr' )['human'] );

		PGFW_AI_Translate::save( array_merge( PGFW_AI_Translate::settings(), array( 'human' => 0 ) ) );
		$this->assertSame( 0, PGFW_AI_Translate::human_translation( $this->post, 'fr' ) );
	}

	/**
	 * Permissions and offered languages.
	 */
	public function test_permissions() {
		$this->assertArrayNotHasKey( 'en', PGFW_AI_Translate::offered( $this->post ), 'site language left out' );
		$this->assertArrayHasKey( 'fr', PGFW_AI_Translate::offered( $this->post ) );
		$this->assertTrue( PGFW_AI_Translate::can_translate( $this->post, 'fr' ) );
		$this->assertSame( 'pgfw_ai_translate_lang', PGFW_AI_Translate::can_translate( $this->post, 'en' )->get_error_code() );
		$this->assertSame( 'pgfw_ai_translate_lang', PGFW_AI_Translate::can_translate( $this->post, 'xx' )->get_error_code() );
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->assertSame( 404, PGFW_AI_Translate::can_translate( $draft, 'fr' )->get_error_data()['status'] );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertWPError( PGFW_AI_Translate::can_translate( $page, 'fr' ) );
		PGFW_AI_Translate::save( array_merge( PGFW_AI_Translate::settings(), array( 'audience' => 'logged_in' ) ) );
		$this->assertSame( 401, PGFW_AI_Translate::can_translate( $this->post, 'fr' )->get_error_data()['status'] );
		$this->assertFalse( PGFW_AI_Translate::show_for( $this->post ) );
	}

	/**
	 * REST route and visitor rate limit (cached translations do not count).
	 */
	public function test_rest_and_rate_limit() {
		PGFW_AI_Translate::save( array_merge( PGFW_AI_Translate::settings(), array( 'visitor_limit' => 1 ) ) );
		$request = new WP_REST_Request( 'POST', '/pgfw/v2/ai/translate' );
		$request->set_body_params(
			array(
				'post_id' => $this->post,
				'lang'    => 'fr',
			)
		);
		$this->assertSame( 'pending', rest_do_request( $request )->get_data()['status'] );
		$this->assertSame( 'pending', rest_do_request( $request )->get_data()['status'], 'polling does not count' );
		$request->set_param( 'lang', 'de' );
		$this->assertSame( 429, rest_do_request( $request )->get_status() );
	}

	/**
	 * The post's AI clean-up analysis also applies to the translated text.
	 */
	public function test_uses_cleanup_analysis() {
		PGFW_AI_Cleanup::save(
			array(
				'enabled' => 1,
				'ai'      => 1,
			)
		);
		$blocks = PGFW_AI_Cleanup::blocks( PGFW_AI_Cleanup::clean( apply_filters( 'the_content', get_post( $this->post )->post_content ) ) );
		update_post_meta(
			$this->post,
			PGFW_AI_Cleanup::META,
			array(
				'remove' => array( $blocks[0]['fp'] ),
				'breaks' => array(),
			)
		);
		$before = PGFW_AI_Translate::hash( $this->post, 'fr' );
		$html   = PGFW_AI_Translate::article_html( get_post( $this->post ) );
		$this->assertStringNotContainsString( 'pollinate', $html );
		$this->assertStringContainsString( 'Plant flowers', $html );
		update_post_meta( $this->post, PGFW_AI_Cleanup::OFF, 1 );
		$this->assertStringContainsString( 'pollinate', PGFW_AI_Translate::article_html( get_post( $this->post ) ) );
		$this->assertNotSame( $before, PGFW_AI_Translate::hash( $this->post, 'fr' ), 'clean-up changes rebuild the translation' );
	}

	/**
	 * Picker on single posts with native language names.
	 */
	public function test_picker() {
		$html = PGFW_AI_Translate::picker( $this->post );
		$this->assertStringContainsString( '<option value="fr">Français</option>', $html );
		$this->assertStringContainsString( '<option value="ar">العربية</option>', $html );
		$this->assertStringNotContainsString( 'value="en"', $html );
		$this->assertStringContainsString( 'Download PDF in', $html );
		$this->assertTrue( wp_script_is( 'pgfw-ai-translate', 'enqueued' ) );
		$this->assertStringContainsString( 'pgfw-ai-translate', do_shortcode( '[pgfw_ai_translate id="' . $this->post . '"]' ) );
	}

	/**
	 * Only languages the PDF engine can show are offered (#240).
	 */
	public function test_unreadable_languages_are_not_offered() {
		$this->assertArrayHasKey( 'ar', PGFW_AI_Translate::offered( $this->post ) );
		remove_filter( 'pgfw_ai_translate_unsupported_languages', '__return_empty_array' );
		foreach ( array( 'ar', 'he', 'hi', 'ja', 'ko', 'zh-cn' ) as $code ) {
			$this->assertArrayNotHasKey( $code, PGFW_AI_Translate::languages(), $code );
		}
		foreach ( array( 'en', 'fr', 'el', 'ru', 'uk', 'vi', 'tr', 'pl' ) as $code ) {
			$this->assertArrayHasKey( $code, PGFW_AI_Translate::languages(), $code );
		}
		$this->assertArrayNotHasKey( 'ar', PGFW_AI_Translate::offered( $this->post ), 'saved earlier, not shown any more' );

		// A site with its own font template can bring a language back.
		$allow = function ( $codes ) {
			return array_diff( $codes, array( 'ja' ) );
		};
		add_filter( 'pgfw_ai_translate_unsupported_languages', $allow );
		$this->assertArrayHasKey( 'ja', PGFW_AI_Translate::languages() );
		$this->assertArrayNotHasKey( 'ko', PGFW_AI_Translate::languages() );
		remove_filter( 'pgfw_ai_translate_unsupported_languages', $allow );
	}
}
