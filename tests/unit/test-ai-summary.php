<?php
/**
 * AI Summary PDF tests (WPS-8648).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * AI Summary PDF.
 */
class Test_PGFW_AI_Summary extends WP_UnitTestCase {

	/**
	 * AI calls made.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Mocked answer text.
	 *
	 * @var string
	 */
	private $answer = '';

	/**
	 * Post.
	 *
	 * @var int
	 */
	private $post;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION, PGFW_AI_Summary::OPTION ) as $option ) {
			delete_option( $option );
		}
		PGFW_Generated_Files::install();
		PGFW_AI_Client::save(
			array(
				'enabled'     => 1,
				'provider'    => 'openai',
				'monthly_cap' => 0,
			)
		);
		PGFW_AI_Key_Store::set( 'openai', 'sk-test' );
		PGFW_AI_Summary::save(
			array(
				'enabled'    => 1,
				'post_types' => array( 'post' ),
			)
		);
		$this->calls  = array();
		$this->answer = wp_json_encode(
			array(
				'tldr'       => 'Solar panels pay back in about seven years.',
				'key_points' => array( 'Costs fell 60% in ten years.', 'Net metering matters.', '', 42, 'Batteries are optional.' ),
				'takeaway'   => 'Get three quotes before buying.',
			)
		);
		$this->post   = self::factory()->post->create(
			array(
				'post_title'   => 'Going solar',
				'post_content' => '<!-- wp:paragraph --><p>Solar panels are cheaper than ever. [gallery ids="1"] Call 555-0100.</p><!-- /wp:paragraph -->',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		foreach ( (array) glob( wp_upload_dir()['basedir'] . '/' . PGFW_Pdf_Service::DIR . '/*.pdf' ) as $file ) {
			wp_delete_file( $file );
		}
		parent::tear_down();
	}

	/**
	 * Fake OpenAI.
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
					'choices' => array( array( 'message' => array( 'content' => $this->answer ) ) ),
					'usage'   => array(
						'prompt_tokens'     => 50,
						'completion_tokens' => 40,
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
	 * Age the queued state so the next poll runs it.
	 */
	private function age_state() {
		$state         = get_transient( 'pgfw_ai_sum_' . $this->post );
		$state['time'] = time() - 60;
		set_transient( 'pgfw_ai_sum_' . $this->post, $state, HOUR_IN_SECONDS );
	}

	/**
	 * First request queues a job; the job builds the PDF; next request is ready and served without AI.
	 */
	public function test_queue_build_and_reuse() {
		$first = PGFW_AI_Summary::request( $this->post );
		$this->assertSame( 'pending', $first['status'] );
		$this->assertSame( array(), $this->calls, 'nothing sent during the click' );
		$this->assertSame( 'pending', PGFW_AI_Summary::request( $this->post )['status'], 'young job is left to the queue' );

		PGFW_AI_Summary::run_job(
			array(
				'post_id' => $this->post,
				'hash'    => PGFW_AI_Summary::hash( $this->post ),
			)
		);
		$this->assertCount( 1, $this->calls );
		$sent = end( $this->calls[0]['messages'] )['content'];
		$this->assertStringContainsString( 'Title: Going solar', $sent );
		$this->assertStringContainsString( 'Solar panels are cheaper than ever.', $sent );
		$this->assertStringNotContainsString( '[gallery', $sent );
		$this->assertStringNotContainsString( '<p>', $sent );

		$ready = PGFW_AI_Summary::request( $this->post );
		$this->assertSame( 'ready', $ready['status'] );
		$this->assertTrue( $ready['cached'] );
		$this->assertStringContainsString( 'pgfw_secure=', $ready['url'] );
		$row = PGFW_Generated_Files::get( $ready['file_id'] );
		$this->assertSame( 'ai_summary', $row['object_type'] );
		$this->assertSame( (string) $this->post, (string) $row['object_id'] );
		$this->assertSame( '%PDF', substr( (string) file_get_contents( $row['path'] ), 0, 4 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 'going-solar-summary.pdf', PGFW_Pdf_Service::download_name( $row['path'] ) );
		$this->assertCount( 1, $this->calls, 'reused' );
	}

	/**
	 * A poll that finds the job still waiting runs it; editing the post rebuilds and removes the old file.
	 */
	public function test_poll_assist_and_rebuild_on_edit() {
		PGFW_AI_Summary::request( $this->post );
		$this->age_state();
		$ready = PGFW_AI_Summary::request( $this->post );
		$this->assertSame( 'ready', $ready['status'] );
		$this->assertFalse( $ready['cached'] );
		$old_path = PGFW_Generated_Files::get( $ready['file_id'] )['path'];

		wp_update_post(
			array(
				'ID'           => $this->post,
				'post_content' => 'Updated text about wind power.',
			)
		);
		$this->assertSame( 'pending', PGFW_AI_Summary::request( $this->post )['status'] );
		$this->age_state();
		$again = PGFW_AI_Summary::request( $this->post );
		$this->assertSame( 'ready', $again['status'] );
		$this->assertNotSame( $ready['file_id'], $again['file_id'] );
		$this->assertFileDoesNotExist( $old_path );
		$this->assertNull( PGFW_Generated_Files::get( $ready['file_id'] ) );
		$this->assertCount( 2, $this->calls );
	}

	/**
	 * Summary data is cleaned; template renders it.
	 */
	public function test_summary_and_template() {
		$summary = PGFW_AI_Summary::summarize( get_post( $this->post ) );
		$this->assertSame( array( 'Costs fell 60% in ten years.', 'Net metering matters.', 'Batteries are optional.' ), $summary['key_points'] );
		$html = PGFW_AI_Summary::render( get_post( $this->post ), $summary );
		foreach ( array( 'Going solar', 'TL;DR', 'seven years', 'Net metering matters.', 'Get three quotes', 'may contain mistakes' ) as $needle ) {
			$this->assertStringContainsString( $needle, $html );
		}
		$this->answer = '{"key_points":[]}';
		PGFW_AI_Client::clear_cache();
		$this->assertWPError( PGFW_AI_Summary::summarize( get_post( $this->post ) ) );
	}

	/**
	 * An AI failure is reported once, then a new attempt is possible.
	 */
	public function test_error_reported() {
		$this->answer = 'not json at all';
		PGFW_AI_Summary::request( $this->post );
		$this->age_state();
		$error = PGFW_AI_Summary::request( $this->post );
		$this->assertWPError( $error );
		$this->assertSame( 'pending', PGFW_AI_Summary::request( $this->post )['status'], 'can retry' );
	}

	/**
	 * Who may summarise.
	 */
	public function test_access() {
		$this->assertTrue( PGFW_AI_Summary::can_summarize( $this->post ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( 'pgfw_ai_summary_post', PGFW_AI_Summary::can_summarize( $page )->get_error_code() );
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$this->assertWPError( PGFW_AI_Summary::can_summarize( $private ) );
		$locked = self::factory()->post->create( array( 'post_password' => 'x' ) );
		$this->assertWPError( PGFW_AI_Summary::can_summarize( $locked ) );

		PGFW_AI_Summary::save( array_merge( PGFW_AI_Summary::settings(), array( 'audience' => 'logged_in' ) ) );
		$this->assertSame( 'pgfw_ai_summary_login', PGFW_AI_Summary::can_summarize( $this->post )->get_error_code() );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertTrue( PGFW_AI_Summary::can_summarize( $this->post ) );

		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'enabled' => 0 ) ) );
		$this->assertSame( 'pgfw_ai_summary_off', PGFW_AI_Summary::can_summarize( $this->post )->get_error_code() );
	}

	/**
	 * Visitors are limited per hour; ready summaries do not count.
	 */
	public function test_visitor_rate_limit() {
		PGFW_AI_Summary::save( array_merge( PGFW_AI_Summary::settings(), array( 'visitor_limit' => 2 ) ) );
		$posts = self::factory()->post->create_many( 3 );
		$this->assertSame( 'pending', PGFW_AI_Summary::request( $posts[0] )['status'] );
		$this->assertSame( 'pending', PGFW_AI_Summary::request( $posts[0] )['status'], 'polling does not count' );
		$this->assertSame( 'pending', PGFW_AI_Summary::request( $posts[1] )['status'] );
		$this->assertSame( 'pgfw_ai_summary_rate', PGFW_AI_Summary::request( $posts[2] )->get_error_code() );
	}

	/**
	 * REST endpoint and button.
	 */
	public function test_rest_and_button() {
		$request = new WP_REST_Request( 'POST', '/pgfw/v2/ai/summary' );
		$request->set_param( 'post_id', $this->post );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'pending', $response->get_data()['status'] );
		$request->set_param( 'post_id', 999999 );
		$this->assertSame( 404, rest_do_request( $request )->get_status() );

		$this->assertStringContainsString( 'data-post="' . $this->post . '"', do_shortcode( '[pgfw_ai_summary id="' . $this->post . '" label="Quick read"]' ) );
		$this->assertStringContainsString( '>Quick read<', do_shortcode( '[pgfw_ai_summary id="' . $this->post . '" label="Quick read"]' ) );
		$this->assertTrue( wp_script_is( 'pgfw-ai-summary', 'enqueued' ) );
		PGFW_AI_Summary::save( array_merge( PGFW_AI_Summary::settings(), array( 'enabled' => 0 ) ) );
		$this->assertSame( '', do_shortcode( '[pgfw_ai_summary id="' . $this->post . '"]' ) );
	}
}
