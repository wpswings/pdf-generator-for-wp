<?php
/**
 * Restrict PDF access by plan tests (WPS-8640).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Access by plan.
 */
class Test_PGFW_Access extends WP_UnitTestCase {

	/**
	 * Set up: simulate Membership For WooCommerce and Subscriptions For WooCommerce data.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_Access::OPTION );
		update_option( 'woocommerce_custom_orders_table_enabled', 'no' );
		if ( ! post_type_exists( 'wps_cpt_membership' ) ) {
			register_post_type( 'wps_cpt_membership' );
			register_post_type( 'wps_cpt_members' );
			register_post_type( 'wps_subscriptions' );
		}
		add_filter( 'pgfw_access_has_subscriptions', '__return_true' );
		PGFW_Access_Providers::flush();
		wp_set_current_user( 0 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pgfw_access_has_subscriptions', '__return_true' );
		PGFW_Access_Providers::flush();
		parent::tear_down();
	}

	/**
	 * A membership plan.
	 *
	 * @param string $title Title.
	 * @return int
	 */
	private function plan( $title ) {
		return self::factory()->post->create(
			array(
				'post_type'  => 'wps_cpt_membership',
				'post_title' => $title,
			)
		);
	}

	/**
	 * Give a user a membership (as the plugin stores it).
	 *
	 * @param int    $user_id User.
	 * @param int    $plan_id Plan.
	 * @param string $status  member_status.
	 */
	private function give_membership( $user_id, $plan_id, $status = 'complete' ) {
		$member  = self::factory()->post->create(
			array(
				'post_type'   => 'wps_cpt_members',
				'post_author' => $user_id,
			)
		);
		update_post_meta( $member, 'member_status', $status );
		update_post_meta( $member, 'plan_obj', array_merge( get_post( $plan_id, ARRAY_A ), array( 'wps_membership_plan_price' => '10' ) ) );
		$members   = (array) get_user_meta( $user_id, 'mfw_membership_id', true );
		$members[] = $member;
		update_user_meta( $user_id, 'mfw_membership_id', array_filter( $members ) );
		PGFW_Access_Providers::flush();
	}

	/**
	 * Give a user a subscription (as the plugin stores it).
	 *
	 * @param int    $user_id    User.
	 * @param int    $product_id Product.
	 * @param string $status     wps_subscription_status.
	 * @return int Subscription ID.
	 */
	private function give_subscription( $user_id, $product_id, $status = 'active' ) {
		$sub = self::factory()->post->create(
			array(
				'post_type'   => 'wps_subscriptions',
				'post_status' => 'wc-wps_renewal',
			)
		);
		update_post_meta( $sub, 'wps_customer_id', $user_id );
		update_post_meta( $sub, 'product_id', $product_id );
		update_post_meta( $sub, 'wps_subscription_status', $status );
		PGFW_Access_Providers::flush();
		return $sub;
	}

	/**
	 * Enable with a default rule.
	 *
	 * @param array $rule  Default rule.
	 * @param array $extra More settings.
	 */
	private function enable( array $rule, array $extra = array() ) {
		PGFW_Access::save(
			array_merge(
				array(
					'enabled' => 1,
					'default' => $rule,
				),
				$extra
			)
		);
	}

	/**
	 * Off by default: everyone can.
	 */
	public function test_off_by_default() {
		$post = self::factory()->post->create();
		$this->assertTrue( PGFW_Access::can( $post ) );
		$this->enable( array( 'mode' => 'logged_in' ) );
		$this->assertFalse( PGFW_Access::can( $post ) );
		$this->assertTrue( PGFW_Access::can( $post, self::factory()->user->create() ) );
	}

	/**
	 * Membership plans: only complete memberships of the listed plans count.
	 */
	public function test_membership_plans() {
		$gold   = $this->plan( 'Gold' );
		$silver = $this->plan( 'Silver' );
		$post   = self::factory()->post->create();
		$this->enable(
			array(
				'mode'  => 'restricted',
				'plans' => array( $gold ),
			)
		);
		$member  = self::factory()->user->create();
		$other   = self::factory()->user->create();
		$expired = self::factory()->user->create();
		$this->give_membership( $member, $gold );
		$this->give_membership( $other, $silver );
		$this->give_membership( $expired, $gold, 'expired' );

		$this->assertSame( array( $gold ), PGFW_Access_Providers::user_plans( $member ) );
		$this->assertTrue( PGFW_Access::can( $post, $member ) );
		$this->assertFalse( PGFW_Access::can( $post, $other ) );
		$this->assertFalse( PGFW_Access::can( $post, $expired ) );
		$this->assertFalse( PGFW_Access::can( $post, 0 ) );
		$this->assertEqualsCanonicalizing( array( 'Gold', 'Silver' ), array_values( PGFW_Access_Providers::membership_plans() ) );
	}

	/**
	 * Subscriptions: a listed product or any active subscription.
	 */
	public function test_subscriptions() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$another = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$post    = self::factory()->post->create();
		$this->enable(
			array(
				'mode'          => 'restricted',
				'subscriptions' => array( $product ),
			)
		);
		$active    = self::factory()->user->create();
		$cancelled = self::factory()->user->create();
		$elsewhere = self::factory()->user->create();
		$this->give_subscription( $active, $product );
		$this->give_subscription( $cancelled, $product, 'cancelled' );
		$this->give_subscription( $elsewhere, $another );

		$this->assertTrue( PGFW_Access::can( $post, $active ) );
		$this->assertFalse( PGFW_Access::can( $post, $cancelled ) );
		$this->assertFalse( PGFW_Access::can( $post, $elsewhere ) );

		$this->enable(
			array(
				'mode'             => 'restricted',
				'any_subscription' => 1,
			)
		);
		$this->assertTrue( PGFW_Access::can( $post, $elsewhere ), 'Any active subscription.' );
		$this->assertFalse( PGFW_Access::can( $post, $cancelled ) );
	}

	/**
	 * Roles; admins and the post's editors always pass.
	 */
	public function test_roles_and_bypass() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$post   = self::factory()->post->create( array( 'post_author' => $author ) );
		$this->enable(
			array(
				'mode'  => 'restricted',
				'roles' => array( 'editor', 'not-a-role' ),
			)
		);
		$this->assertSame( array( 'editor' ), PGFW_Access::settings()['default']['roles'] );
		$this->assertTrue( PGFW_Access::can( $post, self::factory()->user->create( array( 'role' => 'editor' ) ) ) );
		$this->assertFalse( PGFW_Access::can( $post, self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) );
		$this->assertTrue( PGFW_Access::can( $post, self::factory()->user->create( array( 'role' => 'administrator' ) ) ) );
		$this->assertTrue( PGFW_Access::can( $post, $author ), 'Own post.' );
	}

	/**
	 * Per-post rule overrides the default.
	 */
	public function test_post_override() {
		$open   = self::factory()->post->create();
		$locked = self::factory()->post->create();
		$this->enable( array( 'mode' => 'everyone' ) );
		update_post_meta(
			$locked,
			PGFW_Access::META,
			array(
				'mode'  => 'restricted',
				'roles' => array( 'editor' ),
			)
		);
		update_post_meta( $open, PGFW_Access::META, array( 'mode' => 'inherit' ) );
		$this->assertTrue( PGFW_Access::can( $open ) );
		$this->assertFalse( PGFW_Access::can( $locked ) );
		$this->assertSame( 'restricted', PGFW_Access::rule_for( $locked )['mode'] );
		$this->assertSame( 'everyone', PGFW_Access::rule_for( $open )['mode'] );
	}

	/**
	 * Button, secure shortcode and lead gate follow the rule; the message lists the plans.
	 */
	public function test_enforcement_points() {
		$gold = $this->plan( 'Gold' );
		$post = self::factory()->post->create();
		$this->enable(
			array(
				'mode'  => 'restricted',
				'plans' => array( $gold ),
			),
			array( 'plans_url' => 'https://example.org/plans' )
		);
		$button = apply_filters( 'pgfw_pdf_download_button_filter', '<a class="btn">PDF</a>', $post );
		$this->assertStringNotContainsString( 'class="btn"', $button );
		$this->assertStringContainsString( 'Available with: Gold', $button );
		$this->assertStringContainsString( 'https://example.org/plans', $button );
		$this->assertStringContainsString( 'wp-login.php', $button );

		$this->assertStringContainsString( 'pgfw-access-denied', do_shortcode( '[pgfw_secure_pdf post="' . $post . '"]' ) );
		$this->assertFalse( apply_filters( 'pgfw_lead_gate_required', true, 'download_button', $post ) );
		$this->assertTrue( apply_filters( 'pgfw_lead_gate_required', true, 'catalog', 0 ) );

		PGFW_Access::save(
			array(
				'enabled'     => 1,
				'default'     => array(
					'mode'  => 'restricted',
					'plans' => array( $gold ),
				),
				'hide_button' => 1,
			)
		);
		$this->assertSame( '', apply_filters( 'pgfw_pdf_download_button_filter', '<a class="btn">PDF</a>', $post ) );

		$member = self::factory()->user->create();
		$this->give_membership( $member, $gold );
		wp_set_current_user( $member );
		$this->assertSame( '<a class="btn">PDF</a>', apply_filters( 'pgfw_pdf_download_button_filter', '<a class="btn">PDF</a>', $post ) );
		$this->assertStringContainsString( 'pgfw-secure-viewer-frame', do_shortcode( '[pgfw_secure_pdf post="' . $post . '"]' ) );
	}

	/**
	 * Signed links stop working when the subscription ends, also links not bound to a user (#226).
	 */
	public function test_signed_links_check_access() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$post    = self::factory()->post->create( array( 'post_title' => 'Members guide' ) );
		$member  = self::factory()->user->create();
		$this->enable(
			array(
				'mode'          => 'restricted',
				'subscriptions' => array( $product ),
			)
		);
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'pgfw-access-test/';
		wp_mkdir_p( $dir );
		file_put_contents( $dir . 'guide.pdf', '%PDF-1.4' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$file  = PGFW_Generated_Files::add(
			array(
				'path'        => $dir . 'guide.pdf',
				'object_type' => 'post',
				'object_id'   => $post,
			)
		);
		$links = array(
			array(
				'type' => 'file',
				'id'   => $file,
				'mode' => 'download',
			),
			array(
				'type' => 'post',
				'id'   => $post,
				'mode' => 'raw',
			),
		);
		$open  = function ( $link ) {
			ob_start();
			$result = PGFW_Secure_Viewer::deliver( $link );
			ob_end_clean();
			return $result;
		};

		foreach ( $links as $link ) {
			$this->assertSame( 'pgfw_link_access', $open( $link )->get_error_code(), 'guest' );
			$this->assertSame( 403, $open( $link )->get_error_data()['status'] );
		}

		$sub = $this->give_subscription( $member, $product );
		wp_set_current_user( $member );
		$this->assertTrue( $open( $links[0] ) );
		$this->assertTrue( apply_filters( 'pgfw_signed_link_allowed', true, $links[1] ) );

		update_post_meta( $sub, 'wps_subscription_status', 'cancelled' );
		PGFW_Access_Providers::flush();
		foreach ( $links as $link ) {
			$this->assertSame( 'pgfw_link_access', $open( $link )->get_error_code(), 'subscription ended' );
		}

		// The viewer page itself is refused too.
		$_GET[ PGFW_Signed_Links::QUERY_VAR ] = PGFW_Signed_Links::create_token( 'post', $post, array( 'mode' => 'viewer' ) );
		$die                                  = function () {
			return function ( $message, $title, $args ) {
				throw new Exception( $args['response'] . '|' . $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			};
		};
		add_filter( 'wp_die_handler', $die );
		try {
			PGFW_Secure_Viewer::maybe_handle();
			$this->fail( 'Expected wp_die.' );
		} catch ( Exception $e ) {
			$this->assertStringStartsWith( '403|', $e->getMessage() );
		}
		remove_filter( 'wp_die_handler', $die );
		unset( $_GET[ PGFW_Signed_Links::QUERY_VAR ] );

		// Rules off: links work as before.
		delete_option( PGFW_Access::OPTION );
		wp_set_current_user( 0 );
		$this->assertTrue( $open( $links[0] ) );
		unlink( $dir . 'guide.pdf' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	/**
	 * "Email me this PDF" follows the member access rule and the lead gate (#225).
	 */
	public function test_email_pdf_is_guarded() {
		$post = self::factory()->post->create();
		$die  = function () {
			return function ( $message, $title, $args ) {
				throw new Exception( ( isset( $args['response'] ) ? $args['response'] : 200 ) . '|' . $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			};
		};
		add_filter( 'wp_die_handler', $die );
		$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
		$submit = function () use ( $post, $common ) {
			$_POST    = array(
				'nonce'   => wp_create_nonce( 'pgfw_common_nonce' ),
				'email'   => 'not-an-email',
				'post_id' => (string) $post,
			);
			$_REQUEST = $_POST;
			ob_start();
			try {
				$common->wps_pgfw_generate_pdf_single_and_mail();
			} catch ( Exception $e ) {
				return $e->getMessage();
			} finally {
				ob_end_clean();
			}
			return '';
		};

		$this->enable( array( 'mode' => 'logged_in' ) );
		$this->assertStringContainsString( 'members only', $submit() );
		$this->assertStringStartsWith( '403|', $submit() );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertStringStartsWith( '200|', $submit(), 'Members get past the guard.' );

		// Lead gate.
		wp_set_current_user( 0 );
		delete_option( PGFW_Access::OPTION );
		add_filter( 'pgfw_lead_gate_required', '__return_true', 99 );
		$this->assertStringContainsString( 'leave your details', $submit() );
		$this->assertStringStartsWith( '403|', $submit() );
		remove_filter( 'pgfw_lead_gate_required', '__return_true', 99 );
		$this->assertStringStartsWith( '200|', $submit() );

		remove_filter( 'wp_die_handler', $die );
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * The genpdf request of a visitor without access stops with a 403.
	 */
	public function test_guard_download() {
		$post = self::factory()->post->create();
		$this->enable( array( 'mode' => 'logged_in' ) );
		$_GET['action'] = 'genpdf';
		$_GET['id']     = (string) $post;
		$handler        = function () {
			return function ( $message, $title, $args ) {
				throw new Exception( (string) $args['response'] . '|' . $message );
			};
		};
		add_filter( 'wp_die_handler', $handler );
		try {
			PGFW_Access::guard_download();
			$this->fail( 'Expected wp_die.' );
		} catch ( Exception $e ) {
			$this->assertStringStartsWith( '403|', $e->getMessage() );
			$this->assertStringContainsString( 'members only', $e->getMessage() );
		}
		remove_filter( 'wp_die_handler', $handler );
		wp_set_current_user( self::factory()->user->create() );
		PGFW_Access::guard_download(); // No exception.
		unset( $_GET['action'], $_GET['id'] );
		$this->assertTrue( true );
	}
}
