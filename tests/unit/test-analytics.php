<?php
/**
 * Analytics tests (WPS-8660): activity log, reports, CSV export.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * PGFW_Analytics and PGFW_Analytics_Admin.
 */
class Test_PGFW_Analytics extends WP_UnitTestCase {

	/**
	 * Posts.
	 *
	 * @var int[]
	 */
	private $posts;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Analytics::maybe_install();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . PGFW_Analytics::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'DELETE FROM ' . PGFW_AI_Log::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->posts = array(
			self::factory()->post->create( array( 'post_title' => 'Alpha' ) ),
			self::factory()->post->create( array( 'post_title' => '=Beta' ) ),
		);
	}

	/**
	 * Range of the last 30 days.
	 *
	 * @return array
	 */
	private function range() {
		return PGFW_Analytics::range( gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) );
	}

	/**
	 * Document events, flipbook views and leads are recorded.
	 */
	public function test_records_events() {
		$user = self::factory()->user->create( array( 'display_name' => 'Ana' ) );
		wp_set_current_user( $user );
		PGFW_Events::fire( 'generate', PGFW_Events::event( 'post', $this->posts[0], '', array( 'size' => 1000 ) ) );
		PGFW_Events::fire( 'download', PGFW_Events::event( 'post', $this->posts[0] ) );
		PGFW_Events::fire( 'generate', PGFW_Events::event( 'bulk', $this->posts[0], '', array( 'post_ids' => $this->posts ) ) );
		do_action( 'pgfw_flipbook_tracked', $this->posts[1], 'view', true );
		do_action( 'pgfw_flipbook_tracked', $this->posts[1], 'read', 3 );
		do_action( 'pgfw_lead_captured', 5, 'flipbook', $this->posts[1] );

		$totals = PGFW_Analytics::totals( $this->range() );
		$this->assertSame( 3, $totals['generate'], 'bulk counts each post' );
		$this->assertSame( 1, $totals['download'] );
		$this->assertSame( 1, $totals['view'], 'reads are not views' );
		$this->assertSame( 1, $totals['lead'] );
		$this->assertSame( 1000, $totals['bytes'] );

		$rows = PGFW_Analytics::rows( $this->range() );
		$this->assertSame( $user, (int) $rows[0]['user_id'] );

		wp_set_current_user( 0 );
		wp_delete_user( $user );
		$this->assertSame( 0, (int) PGFW_Analytics::rows( $this->range() )[0]['user_id'], 'deleted users are anonymized' );
	}

	/**
	 * Emails are tied to the post whose file they attach.
	 */
	public function test_email_tied_to_post() {
		$file = wp_upload_dir()['basedir'] . '/pgfw-an-test.pdf';
		PGFW_Events::fire( 'generate', PGFW_Events::event( 'post', $this->posts[1], $file ) );
		PGFW_Events::fire( 'email', PGFW_Events::event( 'post', 0, $file, array( 'to' => array( 'a@example.com' ) ) ) );
		$rows = PGFW_Analytics::breakdown( $this->range(), 'object_id' );
		$this->assertSame( $this->posts[1], $rows[0]['id'] );
		$this->assertSame( 1, $rows[0]['email'] );
		$this->assertStringNotContainsString( 'a@example.com', PGFW_Analytics::csv( 'activity', $this->range() ), 'recipients are not stored' );
	}

	/**
	 * Breakdown per post and per user merges AI usage, sorted by total.
	 */
	public function test_breakdown_with_ai() {
		$user = self::factory()->user->create( array( 'display_name' => 'Writer' ) );
		PGFW_Analytics::record( 'generate', array( 'object_id' => $this->posts[0], 'user_id' => $user ) );
		PGFW_Analytics::record( 'download', array( 'object_id' => $this->posts[1], 'user_id' => 0 ) );
		PGFW_Analytics::record( 'download', array( 'object_id' => $this->posts[1], 'user_id' => 0 ) );
		PGFW_Analytics::record( 'email', array( 'object_id' => $this->posts[0], 'user_id' => $user ) );
		wp_set_current_user( $user );
		PGFW_AI_Log::add(
			array(
				'feature'       => 'summary',
				'input_tokens'  => 100,
				'output_tokens' => 50,
				'cost'          => 0.5,
				'user_id'       => $user,
				'object_type'   => 'post',
				'object_id'     => $this->posts[0],
			)
		);
		PGFW_Analytics::record( 'generate', array( 'object_id' => $this->posts[0], 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ) ) );

		$posts = PGFW_Analytics::breakdown( $this->range(), 'object_id' );
		$this->assertSame( array( $this->posts[0], $this->posts[1] ), wp_list_pluck( $posts, 'id' ), 'sorted by total' );
		$this->assertSame( 1, $posts[0]['generate'], 'rows outside the range are left out' );
		$this->assertSame( 1, $posts[0]['ai'] );
		$this->assertSame( 150, $posts[0]['ai_tokens'] );
		$this->assertSame( 'Alpha', $posts[0]['label'] );

		$users = PGFW_Analytics::breakdown( $this->range(), 'user_id' );
		$this->assertSame( 'Writer', $users[0]['label'] );
		$this->assertSame( 3, $users[0]['total'] );
		$this->assertSame( 'Guests', $users[1]['label'] );

		$totals = PGFW_Analytics::totals( $this->range() );
		$this->assertSame( 1, $totals['ai_requests'] );
		$this->assertEqualsWithDelta( 0.5, $totals['ai_cost'], 0.0001 );

		$daily = PGFW_Analytics::daily( $this->range(), 'download' );
		$this->assertCount( 30, $daily );
		$this->assertSame( 2, $daily[ gmdate( 'Y-m-d' ) ] );
		$this->assertSame( 1, PGFW_Analytics::daily( $this->range(), 'ai' )[ gmdate( 'Y-m-d' ) ] );
	}

	/**
	 * Range: defaults, swapped dates, invalid input, two-year cap.
	 */
	public function test_range() {
		$default = PGFW_Analytics::range( '', '' );
		$this->assertSame( 30, $default['days'] );
		$this->assertSame( gmdate( 'Y-m-d' ), $default['to'] );
		$swap = PGFW_Analytics::range( '2026-03-10', '2026-03-01' );
		$this->assertSame( array( '2026-03-01', '2026-03-10', 10 ), array( $swap['from'], $swap['to'], $swap['days'] ) );
		$this->assertSame( 731, PGFW_Analytics::range( '2000-01-01', '2026-01-01' )['days'] );
		$this->assertSame( 30, PGFW_Analytics::range( "1' OR 1=1", 'x' )['days'] );
		$this->assertSame( 7, PGFW_Analytics_Admin::request_range( array( 'range' => '7' ) )['days'] );
		$this->assertSame( 30, PGFW_Analytics_Admin::request_range( array( 'range' => '9999' ) )['days'] );
	}

	/**
	 * CSV: headers, formula cells escaped, per post totals.
	 */
	public function test_csv() {
		PGFW_Analytics::record( 'generate', array( 'object_id' => $this->posts[1], 'detail' => '=HYPERLINK("x")' ) );
		$csv = PGFW_Analytics::csv( 'posts', $this->range() );
		$this->assertStringStartsWith( 'post_id,post,generate,download,email,view,lead,ai_requests,ai_tokens,ai_cost_usd,total', $csv );
		$this->assertStringContainsString( "'=Beta", $csv, 'formula-like titles are escaped' );
		$activity = PGFW_Analytics::csv( 'activity', $this->range() );
		$this->assertStringContainsString( "'=HYPERLINK", $activity );
		$this->assertStringStartsWith( 'user_id,user,', PGFW_Analytics::csv( 'users', $this->range() ) );
	}

	/**
	 * Export needs the capability and a nonce.
	 */
	public function test_export_permissions() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		try {
			PGFW_Analytics_Admin::export();
			$this->fail( 'editors cannot export' );
		} catch ( WPDieException $e ) {
			$this->assertStringContainsString( 'not allowed', $e->getMessage() );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		PGFW_Analytics::record( 'generate', array( 'object_id' => $this->posts[0] ) );
		$_GET = $_REQUEST = array(
			'report'   => 'posts',
			'_wpnonce' => wp_create_nonce( PGFW_Analytics_Admin::EXPORT ),
		);
		if ( ! defined( 'PGFW_ANALYTICS_NO_EXIT' ) ) {
			define( 'PGFW_ANALYTICS_NO_EXIT', true );
		}
		ob_start();
		@PGFW_Analytics_Admin::export(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- headers already sent in CLI.
		$out    = ob_get_clean();
		$_GET   = array();
		$_REQUEST = array();
		$this->assertStringContainsString( 'Alpha', $out );
	}

	/**
	 * Retention purge and the chart markup.
	 */
	public function test_purge_and_chart() {
		PGFW_Analytics::record( 'generate', array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS ) ) );
		PGFW_Analytics::record( 'generate', array() );
		$this->assertSame( 1, PGFW_Analytics::purge() );
		add_filter( 'pgfw_analytics_retention_days', '__return_zero' );
		$this->assertSame( 0, PGFW_Analytics::purge() );
		remove_filter( 'pgfw_analytics_retention_days', '__return_zero' );

		$svg = PGFW_Analytics_Admin::chart( array( '2026-12-01' => 0, '2026-12-02' => 7, '2026-12-03' => 3 ), 'Downloads' );
		$this->assertSame( 3, substr_count( $svg, '<title>' ), 'every day has a tooltip' );
		$this->assertSame( 2, substr_count( $svg, 'pgfw-an-mark' ), 'no bar for zero' );
		$this->assertStringContainsString( '7 Downloads', $svg );
		$this->assertSame( 2, PGFW_Analytics_Admin::nice_step( 7 ) );
		$this->assertSame( 50, PGFW_Analytics_Admin::nice_step( 180 ) );
	}
}
