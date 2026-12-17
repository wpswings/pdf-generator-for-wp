<?php
/**
 * Render engine registry and factory.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/engine
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Engines.
 */
class PGFW_Engines {

	/**
	 * Option that stores the active engine slug.
	 */
	const OPTION = 'pgfw_render_engine';

	/**
	 * Engine used when nothing else is available.
	 */
	const DEFAULT_ENGINE = 'dompdf';

	/**
	 * Registered engines: slug => array( class, label ).
	 *
	 * @return array
	 */
	public static function get_registered() {
		$engines = array(
			'dompdf' => array(
				'class' => 'PGFW_Engine_Dompdf',
				'label' => 'Dompdf',
			),
		);

		/**
		 * Filter the available render engines.
		 *
		 * @since 1.7.0
		 * @param array $engines slug => array( 'class' => string, 'label' => string ).
		 */
		return (array) apply_filters( 'pgfw_render_engines', $engines );
	}

	/**
	 * Slug of the active engine (falls back to Dompdf if the saved one is unavailable).
	 *
	 * Read from General settings ("PDF Render Engine"), then the pgfw_render_engine option.
	 *
	 * @return string
	 */
	public static function get_active_name() {
		$general = get_option( 'pgfw_general_settings_save', array() );
		$name    = ( is_array( $general ) && ! empty( $general['pgfw_render_engine'] ) )
			? (string) $general['pgfw_render_engine']
			: (string) get_option( self::OPTION, self::DEFAULT_ENGINE );

		/**
		 * Filter the active render engine slug.
		 *
		 * @since 1.7.0
		 * @param string $name Engine slug.
		 */
		$name = (string) apply_filters( 'pgfw_active_render_engine', $name );

		return self::is_available( $name ) ? $name : self::DEFAULT_ENGINE;
	}

	/**
	 * Available engines for a settings dropdown: slug => label.
	 *
	 * @return array
	 */
	public static function get_options() {
		$options = array();
		foreach ( self::get_registered() as $slug => $engine ) {
			if ( self::is_available( $slug ) ) {
				$options[ $slug ] = isset( $engine['label'] ) ? $engine['label'] : $slug;
			}
		}
		return $options;
	}

	/**
	 * Whether an engine is registered and its class exists.
	 *
	 * @param string $name Engine slug.
	 * @return bool
	 */
	public static function is_available( $name ) {
		$engines = self::get_registered();
		return isset( $engines[ $name ]['class'] ) && class_exists( $engines[ $name ]['class'] );
	}

	/**
	 * Create an engine.
	 *
	 * @param string|null $name    Engine slug; null for the active engine.
	 * @param array       $options Engine options.
	 * @return PGFW_Engine_Interface
	 */
	public static function create( $name = null, array $options = array() ) {
		$name    = ( null === $name || ! self::is_available( $name ) ) ? self::get_active_name() : $name;
		$engines = self::get_registered();
		$class   = $engines[ $name ]['class'];
		$engine  = new $class( $options );

		if ( ! $engine instanceof PGFW_Engine_Interface ) {
			$engine = new PGFW_Engine_Dompdf( $options );
		}

		/**
		 * Filter a newly created render engine.
		 *
		 * @since 1.7.0
		 * @param PGFW_Engine_Interface $engine  Engine.
		 * @param array                 $options Options.
		 */
		return apply_filters( 'pgfw_render_engine_instance', $engine, $options );
	}
}
