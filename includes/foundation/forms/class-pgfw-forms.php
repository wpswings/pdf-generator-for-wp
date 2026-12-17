<?php
/**
 * Registry of form adapters.
 *
 * Adapters are added with the `pgfw_form_adapters` filter (class name or instance):
 *
 *   add_filter( 'pgfw_form_adapters', function ( $adapters ) {
 *       $adapters['my_forms'] = 'My_Forms_PGFW_Adapter';
 *       return $adapters;
 *   } );
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Forms registry.
 */
class PGFW_Forms {

	/**
	 * Adapter instances by ID.
	 *
	 * @var PGFW_Form_Adapter[]|null
	 */
	private static $adapters = null;

	/**
	 * Adapters whose hooks were added.
	 *
	 * @var array
	 */
	private static $hooked = array();

	/**
	 * All registered adapters.
	 *
	 * @return PGFW_Form_Adapter[]
	 */
	public static function get_adapters() {
		if ( null === self::$adapters ) {
			self::$adapters = array();

			/**
			 * Register form adapters: id => class name or PGFW_Form_Adapter instance.
			 *
			 * @param array $adapters Adapters.
			 */
			$registered = (array) apply_filters( 'pgfw_form_adapters', array() );

			foreach ( $registered as $adapter ) {
				if ( is_string( $adapter ) && class_exists( $adapter ) ) {
					$adapter = new $adapter();
				}
				if ( $adapter instanceof PGFW_Form_Adapter ) {
					self::$adapters[ $adapter->get_id() ] = $adapter;
				}
			}
		}
		return self::$adapters;
	}

	/**
	 * Adapters whose form plugin is active.
	 *
	 * @return PGFW_Form_Adapter[]
	 */
	public static function get_active() {
		$active = array();
		foreach ( self::get_adapters() as $id => $adapter ) {
			if ( $adapter->is_active() ) {
				$active[ $id ] = $adapter;
			}
		}
		return $active;
	}

	/**
	 * One adapter.
	 *
	 * @param string $id Adapter ID.
	 * @return PGFW_Form_Adapter|null
	 */
	public static function get( $id ) {
		$adapters = self::get_adapters();
		return isset( $adapters[ $id ] ) ? $adapters[ $id ] : null;
	}

	/**
	 * Hook submissions and notifications of active adapters. Runs on init.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( self::get_active() as $id => $adapter ) {
			if ( isset( self::$hooked[ $id ] ) ) {
				continue;
			}
			self::$hooked[ $id ] = true;
			$adapter->hook_submission();
			$adapter->hook_notifications();
		}
	}

	/**
	 * Forget adapters (tests, or after registering a new one late).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$adapters = null;
		self::$hooked   = array();
	}
}
