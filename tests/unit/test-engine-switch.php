<?php
/**
 * Render engine registry / switch tests.
 *
 * @package Pdf_Generator_For_Wp
 */

if ( class_exists( 'PGFW_Engine_Dompdf' ) && ! class_exists( 'PGFW_Test_Fake_Engine' ) ) {
	/**
	 * Fake engine (re-uses Dompdf rendering).
	 */
	class PGFW_Test_Fake_Engine extends PGFW_Engine_Dompdf {
		/**
		 * Name.
		 *
		 * @return string
		 */
		public function get_name() {
			return 'fake';
		}
	}

	/**
	 * Class that does not implement the engine interface.
	 */
	class PGFW_Test_Not_An_Engine {
		/**
		 * Constructor.
		 *
		 * @param array $options Options.
		 */
		public function __construct( $options = array() ) {}
	}
}

/**
 * PGFW_Engine_Switch_Test.
 *
 * @covers PGFW_Engines
 */
class PGFW_Engine_Switch_Test extends WP_UnitTestCase {

	/**
	 * Register the fake engines.
	 *
	 * @param array $engines Engines.
	 * @return array
	 */
	public function register_fakes( $engines ) {
		$engines['fake']   = array(
			'class' => 'PGFW_Test_Fake_Engine',
			'label' => 'Fake',
		);
		$engines['broken'] = array(
			'class' => 'PGFW_Test_Not_An_Engine',
			'label' => 'Broken',
		);
		$engines['ghost']  = array(
			'class' => 'PGFW_Class_That_Does_Not_Exist',
			'label' => 'Ghost',
		);
		return $engines;
	}

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_Engines::OPTION );
		delete_option( 'pgfw_general_settings_save' );
		add_filter( 'pgfw_render_engines', array( $this, 'register_fakes' ) );
	}

	public function test_default_engine_is_dompdf() {
		$this->assertSame( 'dompdf', PGFW_Engines::get_active_name() );
		$this->assertInstanceOf( 'PGFW_Engine_Dompdf', PGFW_Engines::create() );
	}

	public function test_options_only_list_available_engines() {
		$options = PGFW_Engines::get_options();
		$this->assertArrayHasKey( 'dompdf', $options );
		$this->assertArrayHasKey( 'fake', $options );
		$this->assertArrayNotHasKey( 'ghost', $options );
	}

	public function test_switch_by_option() {
		update_option( PGFW_Engines::OPTION, 'fake' );
		$this->assertSame( 'fake', PGFW_Engines::get_active_name() );
		$this->assertSame( 'fake', PGFW_Engines::create()->get_name() );
	}

	public function test_general_setting_wins_over_option() {
		update_option( PGFW_Engines::OPTION, 'dompdf' );
		update_option( 'pgfw_general_settings_save', array( 'pgfw_render_engine' => 'fake' ) );
		$this->assertSame( 'fake', PGFW_Engines::get_active_name() );
	}

	public function test_active_engine_filter() {
		add_filter(
			'pgfw_active_render_engine',
			function () {
				return 'fake';
			}
		);
		$this->assertSame( 'fake', PGFW_Engines::get_active_name() );
	}

	public function test_unavailable_engine_falls_back_to_dompdf() {
		update_option( PGFW_Engines::OPTION, 'ghost' );
		$this->assertSame( 'dompdf', PGFW_Engines::get_active_name() );
		$this->assertInstanceOf( 'PGFW_Engine_Dompdf', PGFW_Engines::create( 'ghost' ) );
	}

	public function test_class_without_interface_falls_back_to_dompdf() {
		$engine = PGFW_Engines::create( 'broken' );
		$this->assertInstanceOf( 'PGFW_Engine_Interface', $engine );
		$this->assertSame( 'dompdf', $engine->get_name() );
	}

	public function test_instance_filter_can_replace_engine() {
		add_filter(
			'pgfw_render_engine_instance',
			function ( $engine, $options ) {
				return new PGFW_Test_Fake_Engine( $options );
			},
			10,
			2
		);
		$this->assertSame( 'fake', PGFW_Engines::create( 'dompdf' )->get_name() );
	}

	public function test_helper_returns_engine() {
		$this->assertInstanceOf( 'PGFW_Engine_Interface', pgfw_get_engine( array(), 'fake' ) );
	}

	public function test_dompdf_engine_renders_pdf() {
		$engine = PGFW_Engines::create( 'dompdf' );
		$engine->load_html( '<p>Hello PDF</p>' );
		$engine->set_paper( 'A4', 'portrait' );
		$engine->render();
		$this->assertStringStartsWith( '%PDF-', $engine->output() );
	}
}
