<?php
/**
 * WP-CLI helpers tests (WPS-8643). The commands themselves are exercised with WP-CLI.
 *
 * @package Pdf_Generator_For_Wp
 */

require_once dirname( __DIR__, 2 ) . '/includes/foundation/api/class-pgfw-cli.php';

/**
 * WP-CLI helpers.
 */
class Test_PGFW_CLI extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Generated_Files::install();
	}

	/**
	 * Regenerating rewrites the file in place and refreshes hash and size.
	 */
	public function test_regenerate_row_in_place() {
		$post = self::factory()->post->create( array( 'post_content' => 'Short.' ) );
		$id   = PGFW_Pdf_Service::generate_post( $post );
		$this->assertIsInt( $id );
		$before = PGFW_Generated_Files::get( $id );

		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => str_repeat( 'A much longer body after an edit. ', 60 ),
			)
		);
		$this->assertTrue( PGFW_CLI::regenerate_row( $before ) );
		$after = PGFW_Generated_Files::get( $id );
		$this->assertSame( $before['path'], $after['path'] );
		$this->assertNotSame( $before['hash'], $after['hash'] );
		$this->assertSame( hash_file( 'sha256', $after['path'] ), $after['hash'] );
		$this->assertSame( (string) filesize( $after['path'] ), (string) $after['size'] );
		wp_delete_file( $after['path'] );
	}

	/**
	 * Only post PDFs inside the API folder can be regenerated.
	 */
	public function test_regenerate_row_refuses_others() {
		$html = PGFW_Pdf_Service::store( '%PDF-1.4 test', 'html', 0 );
		$this->assertWPError( PGFW_CLI::regenerate_row( PGFW_Generated_Files::get( $html ) ) );

		$outside = PGFW_Generated_Files::add(
			array(
				'path'        => wp_upload_dir()['basedir'] . '/elsewhere.pdf',
				'object_type' => 'post',
				'object_id'   => self::factory()->post->create(),
			)
		);
		$this->assertSame( 'pgfw_not_regenerable', PGFW_CLI::regenerate_row( PGFW_Generated_Files::get( $outside ) )->get_error_code() );
		$this->assertFalse( PGFW_Generated_Files::refresh( 999999 ) );
		wp_delete_file( PGFW_Generated_Files::get( $html )['path'] );
	}
}
