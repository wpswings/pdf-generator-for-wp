<?php
/**
 * Generic background job queue built on Action Scheduler.
 *
 * Job types (bulk export, AI jobs, catalog generation, ...) register a handler once,
 * then dispatch jobs with a payload. Every job runs through a single Action Scheduler
 * hook so that handlers stay decoupled from the queue backend.
 *
 * Usage:
 *   PGFW_Job::register( 'bulk_export', 'my_callback' );          // callback( array $payload, int $action_id ).
 *   PGFW_Job::dispatch( 'bulk_export', array( 'ids' => [1,2] ) ); // Run as soon as possible.
 *   PGFW_Job::schedule( 'bulk_export', $payload, time() + 600 ); // Run later.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/queue
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Job queue wrapper.
 */
class PGFW_Job {

	/**
	 * Action Scheduler hook every job runs through.
	 */
	const HOOK = 'pgfw_run_job';

	/**
	 * Action Scheduler group for all plugin jobs.
	 */
	const GROUP = 'pdf-generator-for-wp';

	/**
	 * Registered handlers, keyed by job type.
	 *
	 * @var callable[]
	 */
	private static $handlers = array();

	/**
	 * ID of the Action Scheduler action being executed.
	 *
	 * @var int
	 */
	private static $current_action_id = 0;

	/**
	 * Hook the job runner into Action Scheduler.
	 *
	 * @return void
	 */
	public static function register_runner() {
		if ( ! has_action( self::HOOK, array( __CLASS__, 'run' ) ) ) {
			add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 2 );
			add_action( 'action_scheduler_before_execute', array( __CLASS__, 'track_action_id' ), 10, 1 );
		}

		/**
		 * Fires once the job queue is ready, so modules can register their job handlers.
		 *
		 * @since 1.7.0
		 */
		do_action( 'pgfw_register_jobs' );
	}

	/**
	 * Whether Action Scheduler is loaded.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_schedule_single_action' );
	}

	/**
	 * Register a handler for a job type.
	 *
	 * @param string   $type     Job type, e.g. "bulk_export".
	 * @param callable $callback Receives ( array $payload, int $action_id ).
	 * @return void
	 */
	public static function register( $type, $callback ) {
		self::$handlers[ sanitize_key( $type ) ] = $callback;
	}

	/**
	 * Whether a handler exists for a job type.
	 *
	 * @param string $type Job type.
	 * @return bool
	 */
	public static function has_handler( $type ) {
		return isset( self::$handlers[ sanitize_key( $type ) ] );
	}

	/**
	 * Queue a job to run as soon as possible.
	 *
	 * @param string $type    Job type.
	 * @param array  $payload Job data (must be serialisable).
	 * @param bool   $unique  Skip if an identical pending job exists.
	 * @return int Action ID, or 0 when the job could not be queued.
	 */
	public static function dispatch( $type, array $payload = array(), $unique = false ) {
		if ( ! self::is_available() ) {
			return 0;
		}
		$args = self::build_args( $type, $payload );
		if ( $unique && self::is_pending( $type, $payload ) ) {
			return 0;
		}
		return (int) as_enqueue_async_action( self::HOOK, $args, self::GROUP );
	}

	/**
	 * Schedule a job to run at a given time.
	 *
	 * @param string $type      Job type.
	 * @param array  $payload   Job data.
	 * @param int    $timestamp Unix timestamp.
	 * @return int Action ID, or 0 when the job could not be scheduled.
	 */
	public static function schedule( $type, array $payload, $timestamp ) {
		if ( ! self::is_available() ) {
			return 0;
		}
		return (int) as_schedule_single_action( (int) $timestamp, self::HOOK, self::build_args( $type, $payload ), self::GROUP );
	}

	/**
	 * Whether an identical job is already pending.
	 *
	 * @param string $type    Job type.
	 * @param array  $payload Job data.
	 * @return bool
	 */
	public static function is_pending( $type, array $payload = array() ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}
		return (bool) as_has_scheduled_action( self::HOOK, self::build_args( $type, $payload ), self::GROUP );
	}

	/**
	 * Cancel all pending jobs of a type.
	 *
	 * @param string $type Job type.
	 * @return int Number of cancelled jobs.
	 */
	public static function cancel_all( $type ) {
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! function_exists( 'as_unschedule_action' ) ) {
			return 0;
		}
		$ids = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'group'    => self::GROUP,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => -1,
			),
			'ids'
		);
		$count = 0;
		foreach ( $ids as $id ) {
			$action = ActionScheduler::store()->fetch_action( $id );
			$args   = $action->get_args();
			if ( isset( $args['type'] ) && sanitize_key( $type ) === $args['type'] ) {
				ActionScheduler::store()->cancel_action( $id );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Action Scheduler callback: run one job.
	 *
	 * @param string $type    Job type.
	 * @param array  $payload Job data.
	 * @return void
	 * @throws Exception When no handler is registered, so Action Scheduler marks the job failed.
	 */
	public static function run( $type, $payload = array() ) {
		$type = sanitize_key( $type );
		if ( ! isset( self::$handlers[ $type ] ) || ! is_callable( self::$handlers[ $type ] ) ) {
			/* translators: %s: job type. */
			throw new Exception( sprintf( esc_html__( 'No handler registered for PDF job "%s".', 'pdf-generator-for-wp' ), esc_html( $type ) ) );
		}

		/**
		 * Fires before a PDF job runs.
		 *
		 * @since 1.7.0
		 * @param string $type    Job type.
		 * @param array  $payload Job data.
		 */
		do_action( 'pgfw_job_before_run', $type, (array) $payload );

		call_user_func( self::$handlers[ $type ], (array) $payload, self::current_action_id() );

		/**
		 * Fires after a PDF job ran without throwing.
		 *
		 * @since 1.7.0
		 * @param string $type    Job type.
		 * @param array  $payload Job data.
		 */
		do_action( 'pgfw_job_after_run', $type, (array) $payload );
	}

	/**
	 * Build the Action Scheduler args for a job.
	 *
	 * @param string $type    Job type.
	 * @param array  $payload Job data.
	 * @return array
	 */
	private static function build_args( $type, array $payload ) {
		return array(
			'type'    => sanitize_key( $type ),
			'payload' => $payload,
		);
	}

	/**
	 * Remember which Action Scheduler action is executing.
	 *
	 * @param int $action_id Action ID.
	 * @return void
	 */
	public static function track_action_id( $action_id ) {
		self::$current_action_id = (int) $action_id;
	}

	/**
	 * ID of the action being run, when known.
	 *
	 * @return int
	 */
	private static function current_action_id() {
		return self::$current_action_id;
	}
}
