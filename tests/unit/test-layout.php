<?php
/**
 * Layout tools tests (WPS-8658): TOC, bookmarks, page numbers, page break / hide shortcodes and blocks.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * PGFW_Layout and PGFW_PDF_Outline.
 */
class Test_PGFW_Layout extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( 'pgfw_body_save_settings' );
		delete_option( 'pgfw_footer_setting_submit' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		while ( PGFW_Events::context() ) {
			PGFW_Events::pop();
		}
		parent::tear_down();
	}

	/**
	 * Turn settings on.
	 *
	 * @param array $body   Body settings.
	 * @param array $footer Footer settings.
	 */
	private function settings( array $body, array $footer = array() ) {
		update_option( 'pgfw_body_save_settings', $body );
		update_option( 'pgfw_footer_setting_submit', $footer );
	}

	/**
	 * Document HTML.
	 *
	 * @param string $extra Extra body HTML.
	 * @return string
	 */
	private function doc( $extra = '' ) {
		$filler = str_repeat( '<p>' . str_repeat( 'Garden notes and weather. ', 30 ) . '</p>', 6 );
		return '<html><body>' . $extra . '<h1>Guide</h1><p>Intro</p><h2>Planning</h2>' . $filler . '<h3 id="sun">Sunny &amp; dry</h3><p>Sun.</p>'
			. '<div style="page-break-after:always"></div><h2>Water</h2>' . $filler . '<h4>Deep detail</h4><p>x</p></body></html>';
	}

	/**
	 * Shortcodes: page break and toc only in PDFs; hide works both ways.
	 */
	public function test_shortcodes_web_and_pdf() {
		$this->assertSame( '', do_shortcode( '[pgfw_pagebreak]' ) );
		$this->assertSame( '', do_shortcode( '[pgfw_toc]' ) );
		$this->assertSame( 'web', do_shortcode( '[pgfw_hide]web[/pgfw_hide]' ) );
		$this->assertSame( '', do_shortcode( '[pgfw_hide in="web"]pdf[/pgfw_hide]' ) );

		PGFW_Events::push( array( 'source' => 'post' ) );
		$this->assertStringContainsString( 'page-break-after:always', do_shortcode( '[pgfw_pagebreak]' ) );
		$this->assertSame( '<div class="pgfw-toc-placeholder"></div>', do_shortcode( '[pgfw_toc]' ) );
		$this->assertSame( '', do_shortcode( '[pgfw_hide]web[/pgfw_hide]' ) );
		$this->assertSame( 'pdf [b]', do_shortcode( '[pgfw_hide in="web"]pdf [b][/pgfw_hide]' ) );
	}

	/**
	 * Blocks are registered and render like the shortcodes.
	 */
	public function test_blocks() {
		foreach ( array( 'pgfw/page-break', 'pgfw/toc', 'pgfw/hide' ) as $name ) {
			$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( $name ), $name );
		}
		$hide = '<!-- wp:pgfw/hide --><p>web only</p><!-- /wp:pgfw/hide --><!-- wp:pgfw/hide {"in":"web"} --><p>pdf only</p><!-- /wp:pgfw/hide --><!-- wp:pgfw/page-break /-->';
		$web  = do_blocks( $hide );
		$this->assertStringContainsString( 'web only', $web );
		$this->assertStringNotContainsString( 'pdf only', $web );
		$this->assertStringNotContainsString( 'pgfw-page-break', $web );
		PGFW_Events::push( array( 'source' => 'post' ) );
		$pdf = do_blocks( $hide );
		$this->assertStringNotContainsString( 'web only', $pdf );
		$this->assertStringContainsString( 'pdf only', $pdf );
		$this->assertStringContainsString( 'pgfw-page-break', $pdf );
	}

	/**
	 * Real Dompdf render: TOC with the right page numbers and bookmarks in the outline.
	 */
	public function test_toc_and_bookmarks_dompdf() {
		$this->settings(
			array(
				'pgfw_toc_enable'       => 'yes',
				'pgfw_toc_depth'        => '3',
				'pgfw_toc_title'        => 'In this guide',
				'pgfw_bookmarks_enable' => 'yes',
			)
		);
		PGFW_Events::push( array( 'source' => 'post' ) );
		$engine = new PGFW_Engine_Dompdf();
		$engine->load_html( $this->doc() );
		$engine->set_paper( 'A4' );
		$engine->render();
		$pdf = $engine->output();

		$text = $this->text( $pdf );
		$this->assertStringContainsString( 'In this guide', $text );
		$this->assertMatchesRegularExpression( '/Planning\s+2/', $text, 'TOC is page 1, content starts on page 2' );
		$this->assertMatchesRegularExpression( '/Water\s+[3-9]/', $text );
		$this->assertStringContainsString( 'Sunny & dry', $text );
		$this->assertStringNotContainsString( 'Deep detail ', substr( $text, 0, strpos( $text, 'Guide' ) ), 'H4 deeper than the TOC depth' );
		$this->assertStringNotContainsString( '{{PGFW_TOC_PAGE', $pdf );

		$this->assertStringContainsString( '/Type /Outlines', $pdf );
		$this->assertStringContainsString( '/PageMode /UseOutlines', $pdf );
		$this->assertStringContainsString( PGFW_PDF_Outline::text( 'Sunny & dry' ), $pdf );
		$this->assertStringContainsString( PGFW_PDF_Outline::text( 'Deep detail' ), $pdf, 'bookmarks include all levels' );
		$this->assertSame( 2, substr_count( $pdf, '%%EOF' ), 'one incremental update' );
	}

	/**
	 * Downloads ( stream() ) have the same bookmarks as saved files (#237).
	 */
	public function test_bookmarks_in_downloads() {
		$this->settings( array( 'pgfw_bookmarks_enable' => 'yes' ) );
		PGFW_Events::push( array( 'source' => 'post' ) );
		foreach ( array( 0, 1 ) as $compress ) {
			$engine = new PGFW_Engine_Dompdf();
			$engine->load_html( $this->doc() );
			$engine->render();
			ob_start();
			$engine->stream( 'My guide.pdf', array( 'compress' => $compress ) );
			$pdf = (string) ob_get_clean();
			$this->assertStringStartsWith( '%PDF', $pdf );
			$this->assertStringContainsString( '/Type /Outlines', $pdf );
			$this->assertStringContainsString( PGFW_PDF_Outline::text( 'Deep detail' ), $pdf );
		}
	}

	/**
	 * The dynamic watermark stays on every page when a table of contents is added (#238).
	 */
	public function test_toc_keeps_watermark() {
		$this->settings( array( 'pgfw_toc_enable' => 'yes' ) );
		PGFW_Secure_Settings::set(
			array(
				'watermark_enabled' => true,
				'watermark_text'    => 'WMARK',
				'watermark_angle'   => 0,
			)
		);
		PGFW_Events::push( array( 'source' => 'post' ) );
		PGFW_Watermark::begin( 'signed_link' );
		$engine = new PGFW_Engine_Dompdf();
		$engine->load_html( $this->doc() );
		$engine->set_paper( 'A4' );
		$engine->render();
		$pdf = $engine->output();
		PGFW_Watermark::end();
		delete_option( PGFW_Secure_Settings::OPTION );

		$pages = array_filter( array_map( 'trim', explode( "\f", $this->text( $pdf ) ) ) );
		$this->assertGreaterThan( 2, count( $pages ) );
		$this->assertStringContainsString( 'Contents', $pages[0] );
		foreach ( $pages as $i => $page ) {
			$this->assertStringContainsString( 'WMARK', $page, 'page ' . ( $i + 1 ) );
		}
	}

	/**
	 * Off by default; only post/bulk PDFs get the automatic TOC; [pgfw_toc] places it anywhere.
	 */
	public function test_scope_and_placeholder() {
		$engine = new PGFW_Engine_Dompdf();
		$this->assertSame( $this->doc(), PGFW_Layout::prepare_html( $this->doc(), $engine ), 'off by default' );

		$this->settings( array( 'pgfw_toc_enable' => 'yes' ) );
		$this->assertStringNotContainsString( 'pgfw-toc', PGFW_Layout::prepare_html( $this->doc(), $engine ), 'no PDF context' );
		PGFW_Events::push( array( 'source' => 'form' ) );
		$this->assertStringNotContainsString( 'pgfw-toc', PGFW_Layout::prepare_html( $this->doc(), $engine ), 'form PDFs: no automatic TOC' );
		$html = PGFW_Layout::prepare_html( $this->doc( '<p>Before</p><div class="pgfw-toc-placeholder"></div>' ), $engine );
		$this->assertGreaterThan( strpos( $html, 'Before' ), strpos( $html, 'class="pgfw-toc"' ), 'placed where [pgfw_toc] is' );
		PGFW_Events::pop();

		PGFW_Events::push( array( 'source' => 'post' ) );
		$cover = '<div class="pgfw-ai-cover pgfw-ai-cover-bold" style="page-break-after:always;"><div><h1>Cover title</h1></div></div>';
		$html  = PGFW_Layout::prepare_html( $this->doc( $cover ), $engine );
		$this->assertGreaterThan( strpos( $html, 'Cover title' ), strpos( $html, 'class="pgfw-toc"' ), 'after the cover page' );
		$toc = substr( $html, strpos( $html, 'class="pgfw-toc"' ), 2000 );
		$this->assertStringNotContainsString( 'Cover title', $toc, 'cover heading not listed' );
		$this->assertStringContainsString( 'href="#sun"', $toc, 'existing ids kept' );
		$this->assertStringContainsString( 'id="pgfw-h-', $html );
	}

	/**
	 * Page numbers: format and placement presets.
	 */
	public function test_page_numbers() {
		$this->settings(
			array(),
			array(
				'pgfw_pageno_format' => 'Page {PAGE_NUM} of {PAGE_COUNT}',
				'pgfw_pageno_preset' => 'bottom-center',
			)
		);
		$engine = new PGFW_Engine_Dompdf();
		$engine->load_html( $this->doc() );
		$engine->set_paper( 'A4' );
		$engine->render();
		PGFW_Layout::page_numbers( $engine, 100, 100 );
		$text = $this->text( $engine->output() );
		$this->assertMatchesRegularExpression( '/Page 1 of [2-9]/', $text );
		$this->assertSame( '{PAGE_NUM}/{PAGE_COUNT}', ( delete_option( 'pgfw_footer_setting_submit' ) ? PGFW_Layout::settings() : array() )['page_format'], 'default keeps the old format' );
	}

	/**
	 * Outline writer: nesting, skipped items, encrypted PDFs untouched.
	 */
	public function test_outline_writer() {
		$engine = new PGFW_Engine_Dompdf();
		$engine->load_html( '<p>a</p><div style="page-break-after:always"></div><p>b</p>' );
		$engine->render();
		$pdf = $engine->output();
		$out = PGFW_PDF_Outline::append(
			$pdf,
			array(
				array( 'title' => 'One', 'level' => 1, 'page' => 1, 'y' => 800 ),
				array( 'title' => 'One.A', 'level' => 2, 'page' => 2, 'y' => 700 ),
				array( 'title' => 'Missing page', 'level' => 1, 'page' => 9, 'y' => 0 ),
				array( 'title' => 'Two', 'level' => 1, 'page' => 2, 'y' => 600 ),
			)
		);
		$this->assertStringContainsString( '/Count 2>>', $out, 'two top-level items' );
		$this->assertStringNotContainsString( PGFW_PDF_Outline::text( 'Missing page' ), $out );
		$this->assertSame( 0, strpos( $out, $pdf ), 'original bytes kept' );
		$this->assertSame( $pdf, PGFW_PDF_Outline::append( $pdf, array() ) );

		$locked = new PGFW_Engine_Dompdf();
		$locked->load_html( '<p>a</p>' );
		$locked->render();
		$locked->set_password( 'x' );
		$bytes = $locked->output();
		$this->assertSame( $bytes, PGFW_PDF_Outline::append( $bytes, array( array( 'title' => 'T', 'level' => 1, 'page' => 1 ) ) ) );
	}

	/**
	 * Text of a PDF (pdftotext when available, else skip).
	 *
	 * @param string $pdf PDF.
	 * @return string
	 */
	private function text( $pdf ) {
		$bin = trim( (string) shell_exec( 'command -v pdftotext' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
		if ( '' === $bin ) {
			$this->markTestSkipped( 'pdftotext not installed.' );
		}
		$file = wp_tempnam( 'pgfw-layout' );
		file_put_contents( $file, $pdf ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$text = (string) shell_exec( 'env -u LD_LIBRARY_PATH ' . escapeshellarg( $bin ) . ' -layout ' . escapeshellarg( $file ) . ' - 2>/dev/null' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
		unlink( $file );
		return preg_replace( '/[ \t]+/', ' ', $text );
	}
}
