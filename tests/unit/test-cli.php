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

	/**
	 * Posts with different templates in one process, as "wp pgfw bulk" does (#239).
	 */
	public function test_different_templates_in_one_process() {
		$file = get_temp_dir() . 'pgfw-cli-custom-template.php';
		file_put_contents( $file, "<?php\nfunction return_ob_html( \$post_id, \$template_name = '' ) {\n\treturn '<p>CUSTOM ' . \$post_id . '</p>';\n}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$post   = self::factory()->post->create( array( 'post_title' => 'Default design' ) );
		$other  = self::factory()->post->create();
		$custom = function ( $path, $name, $post_id ) use ( $file, $other ) {
			return $post_id === $other ? $file : $path;
		};
		$html   = array();
		$spy    = function ( $value ) use ( &$html ) {
			$html[] = $value;
			return $value;
		};
		add_filter( 'pgfw_load_templates_for_pdf_html', $custom, 10, 3 );
		add_filter( 'pgfw_engine_html', $spy );
		$service = array();
		foreach ( array( $post, $other, $post, $other ) as $id ) {
			$service[] = PGFW_Pdf_Service::render_post( $id );
		}
		remove_filter( 'pgfw_load_templates_for_pdf_html', $custom, 10 );
		remove_filter( 'pgfw_engine_html', $spy );
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		foreach ( $service as $result ) {
			$this->assertNotWPError( $result );
		}
		$this->assertCount( 4, $html );
		foreach ( array( 0, 2 ) as $i ) {
			$this->assertStringContainsString( 'Default design', $html[ $i ] );
			$this->assertStringContainsString( 'CUSTOM ' . $other, $html[ $i + 1 ] );
		}
	}
}
