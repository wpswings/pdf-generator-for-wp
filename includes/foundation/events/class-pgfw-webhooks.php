<?php
/**
 * Outgoing webhooks: POST a signed JSON payload to Zapier, Make, n8n or any URL when a PDF is
 * generated, downloaded or emailed.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/events
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhooks.
 */
class PGFW_Webhooks {

	/**
	 * Webhooks option.
	 */
	const OPTION = 'pgfw_webhooks';

	/**
	 * Delivery log option.
	 */
	const LOG = 'pgfw_webhook_log';

	/**
	 * Queue job.
	 */
	const JOB = 'webhook_delivery';

	/**
	 * Attempts per delivery.
	 */
	const ATTEMPTS = 3;

	/**
	 * Event names: standard event type => webhook event.
	 */
	const EVENTS = array(
		'generate' => 'document.generated',
		'download' => 'document.downloaded',
		'email'    => 'document.emailed',
	);

	/**
	 * Hook the events and the queue.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array_keys( self::EVENTS ) as $type ) {
			add_action(
				'pgfw_after_' . $type,
				function ( $event ) use ( $type ) {
					PGFW_Webhooks::handle( $type, (array) $event );
				}
			);
		}
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
	}

	/**
	 * Register the delivery job.
	 *
	 * @return void
	 */
	public static function register_job() {
		PGFW_Job::register( self::JOB, array( __CLASS__, 'run_job' ) );
	}

	/**
	 * Event labels.
	 *
	 * @return array
	 */
	public static function event_labels() {
		return array(
			'document.generated'  => __( 'PDF generated', 'pdf-generator-for-wp' ),
			'document.downloaded' => __( 'PDF downloaded / opened', 'pdf-generator-for-wp' ),
			'document.emailed'    => __( 'PDF emailed', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Source labels.
	 *
	 * @return array
	 */
	public static function source_labels() {
		return array(
			'post'        => __( 'Posts / pages (Download PDF button, email, bulk)', 'pdf-generator-for-wp' ),
			'api'         => __( 'REST API and WP-CLI', 'pdf-generator-for-wp' ),
			'woo'         => __( 'WooCommerce invoices and documents', 'pdf-generator-for-wp' ),
			'form'        => __( 'Form entry PDFs', 'pdf-generator-for-wp' ),
			'catalog'     => __( 'Product catalog', 'pdf-generator-for-wp' ),
			'signed_link' => __( 'Signed links / secure viewer', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * All webhooks.
	 *
	 * @return array[] id => webhook.
	 */
	public static function all() {
		$hooks = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( is_array( $hooks ) ? $hooks : array() as $hook ) {
			if ( is_array( $hook ) && ! empty( $hook['id'] ) ) {
				$out[ $hook['id'] ] = self::sanitize( $hook );
			}
		}
		return $out;
	}

	/**
	 * One webhook.
	 *
	 * @param string $id ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Create or update a webhook. An empty secret keeps the saved one.
	 *
	 * @param array $input Raw webhook (id to update).
	 * @return array|WP_Error Saved webhook.
	 */
	public static function save( array $input ) {
		$all     = self::all();
		$id      = isset( $input['id'] ) && isset( $all[ $input['id'] ] ) ? $input['id'] : '';
		$current = $id ? $all[ $id ] : array();
		if ( $id && ( ! isset( $input['secret'] ) || '' === trim( (string) $input['secret'] ) ) && empty( $input['clear_secret'] ) ) {
			$input['secret'] = $current['secret'];
		}
		$input['id'] = $id ? $id : 'wh_' . strtolower( wp_generate_password( 10, false ) );
		$hook        = self::sanitize( $input );
		if ( '' === $hook['url'] ) {
			return new WP_Error( 'pgfw_webhook_url', __( 'Enter a valid http(s) URL.', 'pdf-generator-for-wp' ) );
		}
		if ( ! $hook['events'] ) {
			return new WP_Error( 'pgfw_webhook_events', __( 'Choose at least one event.', 'pdf-generator-for-wp' ) );
		}
		$all[ $hook['id'] ] = $hook;
		update_option( self::OPTION, array_values( $all ), false );
		return $hook;
	}

	/**
	 * Delete a webhook.
	 *
	 * @param string $id ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::OPTION, array_values( $all ), false );
		return true;
	}

	/**
	 * Sanitize a webhook.
	 *
	 * @param array $hook Raw.
	 * @return array
	 */
	public static function sanitize( array $hook ) {
		$events  = isset( $hook['events'] ) ? array_values( array_intersect( (array) $hook['events'], array_keys( self::event_labels() ) ) ) : array();
		$sources = isset( $hook['sources'] ) ? array_values( array_intersect( (array) $hook['sources'], array_keys( self::source_labels() ) ) ) : array();
		return array(
			'id'           => isset( $hook['id'] ) ? sanitize_key( $hook['id'] ) : '',
			'name'         => isset( $hook['name'] ) ? sanitize_text_field( (string) $hook['name'] ) : '',
			'url'          => isset( $hook['url'] ) ? esc_url_raw( trim( (string) $hook['url'] ), array( 'http', 'https' ) ) : '',
			'secret'       => isset( $hook['secret'] ) ? sanitize_text_field( trim( (string) $hook['secret'] ) ) : '',
			'events'       => $events,
			'sources'      => $sources,
			'include_link' => ! empty( $hook['include_link'] ),
			'link_ttl'     => isset( $hook['link_ttl'] ) ? min( 10080, max( 1, (int) $hook['link_ttl'] ) ) : 1440,
			'active'       => ! array_key_exists( 'active', $hook ) || ! empty( $hook['active'] ),
		);
	}

	/**
	 * Queue deliveries for a standard event.
	 *
	 * @param string $type  generate, download or email.
	 * @param array  $event Event.
	 * @return int Deliveries queued.
	 */
	public static function handle( $type, array $event ) {
		if ( ! isset( self::EVENTS[ $type ] ) ) {
			return 0;
		}
		$name    = self::EVENTS[ $type ];
		$matches = array();
		foreach ( self::all() as $hook ) {
			if ( $hook['active'] && in_array( $name, $hook['events'], true ) && ( ! $hook['sources'] || in_array( $event['source'], $hook['sources'], true ) ) ) {
				$matches[] = $hook;
			}
		}
		foreach ( $matches as $hook ) {
			self::queue( $hook, self::payload( $name, $event, $hook ) );
		}
		return count( $matches );
	}

	/**
	 * Payload for an event.
	 *
	 * @param string $name  Webhook event.
	 * @param array  $event Standard event.
	 * @param array  $hook  Webhook.
	 * @return array
	 */
	public static function payload( $name, array $event, array $hook ) {
		$document = array(
			'source'    => $event['source'],
			'object_id' => (int) $event['object_id'],
			'filename'  => $event['filename'],
			'size'      => (int) $event['size'],
			'mode'      => $event['mode'],
		);
		if ( 'post' === $event['source'] && $event['object_id'] ) {
			$document['title']     = get_the_title( $event['object_id'] );
			$document['permalink'] = get_permalink( $event['object_id'] );
		}
		foreach ( (array) $event['extra'] as $key => $value ) {
			$document[ $key ] = $value;
		}
		if ( $hook['include_link'] ) {
			$document['download_url'] = self::link( $event, $hook );
		}
		$user    = $event['user_id'] ? get_userdata( $event['user_id'] ) : null;
		$payload = array(
			'id'         => wp_generate_uuid4(),
			'event'      => $name,
			'created_at' => gmdate( 'c', (int) $event['time'] ),
			'site'       => array(
				'name' => get_bloginfo( 'name' ),
				'url'  => home_url( '/' ),
			),
			'document'   => $document,
			'user'       => $user ? array(
				'id'    => (int) $user->ID,
				'email' => $user->user_email,
				'name'  => $user->display_name,
			) : null,
		);

		/**
		 * Filter a webhook payload.
		 *
		 * @since 1.7.0
		 * @param array $payload Payload.
		 * @param array $event   Standard event.
		 * @param array $hook    Webhook.
		 */
		return (array) apply_filters( 'pgfw_webhook_payload', $payload, $event, $hook );
	}

	/**
	 * Signed download link for an event, when one can be made.
	 *
	 * @param array $event Event.
	 * @param array $hook  Webhook.
	 * @return string|null
	 */
	private static function link( array $event, array $hook ) {
		if ( ! class_exists( 'PGFW_Signed_Links' ) ) {
			return null;
		}
		$args = array(
			'mode' => 'download',
			'ttl'  => $hook['link_ttl'] * MINUTE_IN_SECONDS,
			'user' => 0,
			'ip'   => false,
		);
		if ( ! empty( $event['extra']['document_id'] ) ) {
			return PGFW_Signed_Links::url( 'file', (int) $event['extra']['document_id'], $args );
		}
		if ( '' !== $event['path'] && is_file( $event['path'] ) && class_exists( 'PGFW_Generated_Files' ) ) {
			$row = PGFW_Generated_Files::find_by_hash( hash_file( 'sha256', $event['path'] ) );
			if ( $row ) {
				return PGFW_Signed_Links::url( 'file', (int) $row['id'], $args );
			}
		}
		if ( 'post' === $event['source'] && $event['object_id'] ) {
			return PGFW_Signed_Links::url( 'post', (int) $event['object_id'], $args );
		}
		return null;
	}

	/**
	 * Queue a delivery (or send it now without the queue).
	 *
	 * @param array $hook    Webhook.
	 * @param array $payload Payload.
	 * @return void
	 */
	public static function queue( array $hook, array $payload ) {
		$job = array(
			'hook'    => $hook['id'],
			'body'    => (string) wp_json_encode( $payload ),
			'event'   => $payload['event'],
			'id'      => $payload['id'],
			'attempt' => 1,
		);
		/**
		 * Filter whether webhooks are sent in the background (Action Scheduler). False sends during the request.
		 *
		 * @since 1.7.0
		 * @param bool  $async Async.
		 * @param array $hook  Webhook.
		 */
		$async = (bool) apply_filters( 'pgfw_webhook_async', true, $hook );
		if ( $async && class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, $job ) ) {
			return;
		}
		self::run_job( $job );
	}

	/**
	 * Queue handler: send, log, retry on failure.
	 *
	 * @param array $job hook, body, event, id, attempt.
	 * @return void
	 */
	public static function run_job( $job = array() ) {
		$hook = isset( $job['hook'] ) ? self::get( $job['hook'] ) : null;
		if ( ! $hook || ! $hook['active'] ) {
			return;
		}
		$attempt = isset( $job['attempt'] ) ? (int) $job['attempt'] : 1;
		$result  = self::send( $hook, (string) $job['body'], (string) $job['event'], (string) $job['id'] );
		self::log( $hook, $job, $attempt, $result );
		if ( ! $result['ok'] && $attempt < self::ATTEMPTS && class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() ) {
			$job['attempt'] = $attempt + 1;
			PGFW_Job::schedule( self::JOB, $job, time() + 60 * (int) pow( 5, $attempt - 1 ) );
		}
	}

	/**
	 * POST a payload.
	 *
	 * @param array  $hook     Webhook.
	 * @param string $body     JSON.
	 * @param string $event    Event name.
	 * @param string $delivery Delivery ID.
	 * @return array ok, code, message.
	 */
	public static function send( array $hook, $body, $event, $delivery ) {
		$headers = array(
			'Content-Type'    => 'application/json',
			'User-Agent'      => 'PDF-Generator-for-WP-Webhooks/' . ( defined( 'PDF_GENERATOR_FOR_WP_VERSION' ) ? PDF_GENERATOR_FOR_WP_VERSION : '1' ),
			'X-PGFW-Event'    => $event,
			'X-PGFW-Delivery' => $delivery,
		);
		if ( '' !== $hook['secret'] ) {
			$headers['X-PGFW-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $hook['secret'] );
		}

		/**
		 * Filter the HTTP arguments of a webhook request.
		 *
		 * @since 1.7.0
		 * @param array $args Request args.
		 * @param array $hook Webhook.
		 */
		$args     = (array) apply_filters(
			'pgfw_webhook_request_args',
			array(
				'timeout' => 10,
				'headers' => $headers,
				'body'    => $body,
			),
			$hook
		);
		$response = wp_safe_remote_post( $hook['url'], $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				'message' => $response->get_error_message(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return array(
			'ok'      => $code >= 200 && $code < 300,
			'code'    => $code,
			'message' => $code >= 200 && $code < 300 ? '' : substr( wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) ), 0, 200 ),
		);
	}

	/**
	 * Send a test event now.
	 *
	 * @param string $id Webhook ID.
	 * @return array|WP_Error Result.
	 */
	public static function test( $id ) {
		$hook = self::get( $id );
		if ( ! $hook ) {
			return new WP_Error( 'pgfw_webhook_missing', __( 'Webhook not found.', 'pdf-generator-for-wp' ) );
		}
		$payload = self::payload(
			'webhook.test',
			PGFW_Events::event(
				'post',
				0,
				'',
				array(
					'filename' => 'test.pdf',
					'size'     => 1024,
					'mode'     => 'test',
				)
			),
			array_merge( $hook, array( 'include_link' => false ) )
		);
		$job     = array(
			'body'  => (string) wp_json_encode( $payload ),
			'event' => 'webhook.test',
			'id'    => $payload['id'],
		);
		$result  = self::send( $hook, $job['body'], $job['event'], $job['id'] );
		self::log( $hook, $job, 1, $result );
		return $result;
	}

	/**
	 * Add to the delivery log (last 50).
	 *
	 * @param array $hook    Webhook.
	 * @param array $job     Job.
	 * @param int   $attempt Attempt.
	 * @param array $result  Result.
	 * @return void
	 */
	private static function log( array $hook, array $job, $attempt, array $result ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'     => time(),
				'hook'     => $hook['id'],
				'name'     => '' !== $hook['name'] ? $hook['name'] : $hook['url'],
				'event'    => $job['event'],
				'delivery' => $job['id'],
				'attempt'  => (int) $attempt,
				'ok'       => (bool) $result['ok'],
				'code'     => (int) $result['code'],
				'message'  => (string) $result['message'],
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 50 ), false );
	}

	/**
	 * Delivery log.
	 *
	 * @return array[]
	 */
	public static function get_log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}
}
