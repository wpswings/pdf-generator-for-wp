<?php
/**
 * Queue module loader: bundles Action Scheduler and the PGFW_Job wrapper.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/queue
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Action Scheduler picks the newest copy when several plugins bundle it, so this is safe alongside WooCommerce.
$pgfw_action_scheduler = dirname( __DIR__, 3 ) . '/package/lib/action-scheduler/action-scheduler.php';
if ( file_exists( $pgfw_action_scheduler ) ) {
	require_once $pgfw_action_scheduler;
}
unset( $pgfw_action_scheduler );

require_once __DIR__ . '/class-pgfw-job.php';

add_action( 'init', array( 'PGFW_Job', 'register_runner' ) );
