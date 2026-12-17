<?php
/**
 * PGFW_Form_Adapter base class and PGFW_Forms registry.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Form adapter tests.
 */
class Test_PGFW_Form_Adapter extends WP_UnitTestCase {

	/**
	 * Adapter registered for the test.
	 *
	 * @var PGFW_Test_Form_Adapter
	 */
	private $adapter;

	/**
	 * Register the dummy adapter.
	 */
	public function set_up() {
		parent::set_up();
		$this->adapter = new PGFW_Test_Form_Adapter();
		$adapter       = $this->adapter;
		add_filter(
			'pgfw_form_adapters',
			function ( $adapters ) use ( $adapter ) {
				$adapters['test'] = $adapter;
				return $adapters;
			}
		);
		PGFW_Forms::reset();
	}

	/**
	 * Clean registry.
	 */
	public function tear_down() {
		PGFW_Forms::reset();
		parent::tear_down();
	}

	public function test_registry_returns_adapter_by_id() {
		$this->assertSame( $this->adapter, PGFW_Forms::get( 'test' ) );
		$this->assertNull( PGFW_Forms::get( 'missing' ) );
		$this->assertArrayHasKey( 'test', PGFW_Forms::get_adapters() );
	}

	public function test_registry_accepts_class_names_and_skips_invalid() {
		add_filter(
			'pgfw_form_adapters',
			function ( $adapters ) {
				$adapters['by_class'] = 'PGFW_Test_Form_Adapter';
				$adapters['bad']      = 'stdClass';
				$adapters['missing']  = 'No_Such_Class';
				return $adapters;
			}
		);
		PGFW_Forms::reset();
		$adapters = PGFW_Forms::get_adapters();
		// The class-name adapter has the same ID ("test"), so it replaces the instance; invalid ones are skipped.
		$this->assertInstanceOf( 'PGFW_Test_Form_Adapter', $adapters['test'] );
		$this->assertNotSame( $this->adapter, $adapters['test'] );
		foreach ( $adapters as $id => $adapter ) {
			$this->assertInstanceOf( 'PGFW_Form_Adapter', $adapter );
			$this->assertSame( $id, $adapter->get_id() );
		}
	}

	public function test_init_hooks_only_active_adapters_once() {
		PGFW_Forms::init();
		PGFW_Forms::init();
		$this->assertSame( 1, $this->adapter->hooked );

		$this->adapter->active = false;
		PGFW_Forms::reset();
		$this->assertArrayNotHasKey( 'test', PGFW_Forms::get_active() );
		PGFW_Forms::init();
		$this->assertSame( 1, $this->adapter->hooked );
	}

	public function test_normalise_entry_uses_field_labels_and_formats_values() {
		$entry = $this->adapter->normalise_entry(
			7,
			array(
				'entry_id' => 12,
				'fields'   => array(
					'your-name'  => '  Jane  ',
					'topics'     => array( 'PDF', '', 'Forms' ),
					'agree'      => array(
						'value' => true,
						'label' => 'Agree',
						'type'  => 'checkbox',
					),
					'bad key!'   => 'x',
					'***'        => 'dropped',
				),
			)
		);

		$this->assertSame( 'test', $entry['source'] );
		$this->assertSame( '7', $entry['form_id'] );
		$this->assertSame( '12', $entry['entry_id'] );
		$this->assertSame( 'Your name', $entry['fields']['your-name']['label'] );
		$this->assertSame( 'Jane', $entry['fields']['your-name']['value'] );
		$this->assertSame( 'PDF, Forms', $entry['fields']['topics']['value'] );
		$this->assertSame( 'checkbox', $entry['fields']['topics']['type'] );
		$this->assertSame( array( 'PDF', '', 'Forms' ), $entry['fields']['topics']['raw'] );
		$this->assertSame( 'Yes', $entry['fields']['agree']['value'] );
		$this->assertSame( 'Agree', $entry['fields']['agree']['label'] );
		$this->assertArrayHasKey( 'bad_key', $entry['fields'] );
		$this->assertSame( 'bad_key', $entry['fields']['bad_key']['label'] );
		$this->assertCount( 4, $entry['fields'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $entry['date'] );
	}

	public function test_handle_submission_fires_actions_and_keeps_entry() {
		$seen = array();
		add_action(
			'pgfw_form_submitted',
			function ( $entry, $adapter ) use ( &$seen ) {
				$seen[] = array( 'generic', $entry['fields']['your-email']['value'], $adapter->get_id() );
			},
			10,
			2
		);
		add_action(
			'pgfw_form_submitted_test',
			function ( $entry ) use ( &$seen ) {
				$seen[] = array( 'specific', $entry['form_id'] );
			}
		);

		$this->adapter->submit( 7, array( 'your-email' => 'jane@example.com' ) );

		$this->assertSame(
			array(
				array( 'generic', 'jane@example.com', 'test' ),
				array( 'specific', '7' ),
			),
			$seen
		);
		$last = $this->adapter->get_last_entry( 7 );
		$this->assertSame( 'jane@example.com', $last['fields']['your-email']['value'] );
		$this->assertNull( $this->adapter->get_last_entry( 99 ) );
	}

	public function test_entries_without_id_are_all_kept() {
		$this->adapter->submit( 7, array( 'your-name' => 'A' ) );
		$this->adapter->submit( 7, array( 'your-name' => 'B' ) );
		$this->adapter->submit( 7, array( 'your-name' => 'C' ), 50 );

		$names = wp_list_pluck( wp_list_pluck( $this->adapter->get_handled_entries( 7 ), 'fields' ), 'your-name' );
		$this->assertSame( array( 'A', 'B', 'C' ), wp_list_pluck( $names, 'value' ) );
		$this->assertSame( 'C', $this->adapter->get_last_entry( 7 )['fields']['your-name']['value'] );
	}

	public function test_entry_and_value_filters() {
		add_filter(
			'pgfw_form_field_value',
			function ( $value, $type ) {
				return 'email' === $type ? strtoupper( $value ) : $value;
			},
			10,
			2
		);
		add_filter(
			'pgfw_form_entry',
			function ( $entry ) {
				$entry['meta']['extra'] = 'yes';
				return $entry;
			}
		);
		$entry = $this->adapter->submit( 7, array( 'your-email' => 'jane@example.com' ) );
		$this->assertSame( 'JANE@EXAMPLE.COM', $entry['fields']['your-email']['value'] );
		$this->assertSame( 'yes', $entry['meta']['extra'] );
	}

	public function test_get_entry_returns_stored_entry_or_null() {
		$this->adapter->submit( 7, array( 'your-name' => 'Stored' ), 33 );
		$this->assertSame( 'Stored', $this->adapter->get_entry( 33 )['fields']['your-name']['value'] );
		$this->assertNull( $this->adapter->get_entry( 34 ) );
	}

	public function test_broken_get_fields_does_not_stop_submission() {
		$adapter = $this->getMockBuilder( 'PGFW_Test_Form_Adapter' )->onlyMethods( array( 'get_fields' ) )->getMock();
		$adapter->method( 'get_fields' )->willThrowException( new RuntimeException( 'plugin error' ) );
		$entry = $adapter->submit( 7, array( 'your-name' => 'Still works' ) );
		$this->assertSame( 'your-name', $entry['fields']['your-name']['label'] );
		$this->assertSame( 'Still works', $entry['fields']['your-name']['value'] );
	}

	public function test_module_hooks_init() {
		$this->assertSame( 20, has_action( 'init', array( 'PGFW_Forms', 'init' ) ) );
	}
}
