<?php
/**
 * Push leads to HubSpot, Mailchimp, Brevo and a generic webhook (background job).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRM push.
 */
class PGFW_Lead_CRM {

	/**
	 * Job type.
	 */
	const JOB = 'lead_crm_push';

	/**
	 * Provider labels.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'hubspot'   => 'HubSpot',
			'mailchimp' => 'Mailchimp',
			'brevo'     => 'Brevo',
			'webhook'   => __( 'Webhook', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Register the job handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
	}

	/**
	 * Register the queue handler.
	 *
	 * @return void
	 */
	public static function register_job() {
		PGFW_Job::register( self::JOB, array( __CLASS__, 'run_job' ) );
	}

	/**
	 * Queue handler.
	 *
	 * @param array $payload array( id ).
	 * @return void
	 */
	public static function run_job( $payload = array() ) {
		self::push( isset( $payload['id'] ) ? (int) $payload['id'] : 0 );
	}

	/**
	 * Providers that are on and configured.
	 *
	 * @param array|null $settings Settings.
	 * @return string[]
	 */
	public static function active_providers( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : PGFW_Lead_Settings::get();
		$active   = array();
		foreach ( $settings['providers'] as $provider => $config ) {
			if ( empty( $config['enabled'] ) ) {
				continue;
			}
			$ready = array(
				'hubspot'   => ! empty( $config['token'] ),
				'mailchimp' => ! empty( $config['api_key'] ) && ! empty( $config['list_id'] ) && false !== strpos( $config['api_key'], '-' ),
				'brevo'     => ! empty( $config['api_key'] ),
				'webhook'   => ! empty( $config['url'] ),
			);
			if ( ! empty( $ready[ $provider ] ) ) {
				$active[] = $provider;
			}
		}
		return $active;
	}

	/**
	 * Queue the push of a new lead (runs at once without the queue).
	 *
	 * @param int $lead_id Lead ID.
	 * @return void
	 */
	public static function queue( $lead_id ) {
		if ( ! self::active_providers() ) {
			return;
		}
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, array( 'id' => (int) $lead_id ) ) ) {
			return;
		}
		self::push( $lead_id );
	}

	/**
	 * Send a lead to every active provider and record the results on the lead.
	 *
	 * Marketing lists (HubSpot, Mailchimp, Brevo) get the lead only with consent, or when the gate does
	 * not ask for consent. The webhook always gets it, with the consent flag.
	 *
	 * @param int $lead_id Lead ID.
	 * @return array provider => array( ok, message, time ).
	 */
	public static function push( $lead_id ) {
		$lead = PGFW_Leads::get( $lead_id );
		if ( ! $lead ) {
			return array();
		}
		$settings = PGFW_Lead_Settings::get();
		$results  = $lead['crm'];
		$marketing_ok = ! empty( $lead['consent'] ) || ! $settings['consent_required'];

		/**
		 * Filter the providers a lead is sent to.
		 *
		 * @since 1.7.0
		 * @param string[] $providers Provider keys.
		 * @param array    $lead      Lead.
		 */
		$providers = (array) apply_filters( 'pgfw_lead_push_providers', self::active_providers( $settings ), $lead );

		foreach ( $providers as $provider ) {
			if ( ! empty( $results[ $provider ]['ok'] ) ) {
				continue; // Already sent.
			}
			if ( 'webhook' !== $provider && ! $marketing_ok ) {
				$results[ $provider ] = array(
					'ok'      => false,
					'skipped' => true,
					'message' => __( 'Skipped: no marketing consent.', 'pdf-generator-for-wp' ),
					'time'    => time(),
				);
				continue;
			}
			$config = $settings['providers'][ $provider ];
			switch ( $provider ) {
				case 'hubspot':
					$response = self::hubspot( $lead, $config );
					break;
				case 'mailchimp':
					$response = self::mailchimp( $lead, $config );
					break;
				case 'brevo':
					$response = self::brevo( $lead, $config );
					break;
				case 'webhook':
					$response = self::webhook( $lead, $config );
					break;
				default:
					/**
					 * Send a lead to a custom provider.
					 *
					 * @since 1.7.0
					 * @param true|WP_Error|null $response Result (null: not handled).
					 * @param array              $lead     Lead.
					 * @param string             $provider Provider key.
					 */
					$response = apply_filters( 'pgfw_lead_push_custom', null, $lead, $provider );
					if ( null === $response ) {
						continue 2;
					}
			}
			$results[ $provider ] = array(
				'ok'      => true === $response,
				'message' => is_wp_error( $response ) ? $response->get_error_message() : '',
				'time'    => time(),
			);
		}
		PGFW_Leads::set_crm( $lead_id, $results );

		/**
		 * Fires after a lead was sent to the CRM providers.
		 *
		 * @since 1.7.0
		 * @param array $results Results per provider.
		 * @param array $lead    Lead.
		 */
		do_action( 'pgfw_lead_pushed', $results, $lead );
		return $results;
	}

	/**
	 * First and last name from the name field.
	 *
	 * @param string $name Name.
	 * @return string[]
	 */
	private static function split_name( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ), 2 );
		return array( isset( $parts[0] ) ? $parts[0] : '', isset( $parts[1] ) ? $parts[1] : '' );
	}

	/**
	 * Result of an HTTP response.
	 *
	 * @param array|WP_Error $response Response.
	 * @param int[]          $ok       Accepted status codes.
	 * @param string         $provider Provider label.
	 * @return true|WP_Error
	 */
	private static function result( $response, array $ok, $provider ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, $ok, true ) ) {
			return true;
		}
		$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$message = '';
		if ( is_array( $body ) ) {
			foreach ( array( 'message', 'detail', 'title', 'error' ) as $key ) {
				if ( ! empty( $body[ $key ] ) && is_string( $body[ $key ] ) ) {
					$message = $body[ $key ];
					break;
				}
			}
		}
		/* translators: 1: provider, 2: HTTP status, 3: message */
		return new WP_Error( 'pgfw_crm_http', trim( sprintf( __( '%1$s returned HTTP %2$d. %3$s', 'pdf-generator-for-wp' ), $provider, $code, $message ) ) );
	}

	/**
	 * HubSpot: create the contact, or update it when it exists (private app token, crm.objects.contacts.write).
	 *
	 * @param array $lead   Lead.
	 * @param array $config Config.
	 * @return true|WP_Error
	 */
	public static function hubspot( array $lead, array $config ) {
		list( $first, $last ) = self::split_name( $lead['name'] );
		$properties           = array_filter(
			array(
				'email'     => $lead['email'],
				'firstname' => $first,
				'lastname'  => $last,
			)
		);
		$args                 = array(
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $config['token'],
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array( 'properties' => $properties ) ),
		);
		$response             = wp_remote_post( 'https://api.hubapi.com/crm/v3/objects/contacts', $args );
		if ( ! is_wp_error( $response ) && 409 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$args['method'] = 'PATCH';
			$response       = wp_remote_request( 'https://api.hubapi.com/crm/v3/objects/contacts/' . rawurlencode( $lead['email'] ) . '?idProperty=email', $args );
		}
		return self::result( $response, array( 200, 201 ), 'HubSpot' );
	}

	/**
	 * Mailchimp: add or update the list member (API key "key-dc", audience ID).
	 *
	 * @param array $lead   Lead.
	 * @param array $config Config.
	 * @return true|WP_Error
	 */
	public static function mailchimp( array $lead, array $config ) {
		$dc   = substr( strrchr( $config['api_key'], '-' ), 1 );
		$hash = md5( strtolower( $lead['email'] ) );
		$body = array(
			'email_address' => $lead['email'],
			'status_if_new' => $config['double_optin'] ? 'pending' : 'subscribed',
		);
		list( $first, $last ) = self::split_name( $lead['name'] );
		if ( '' !== $first ) {
			$body['merge_fields'] = array_filter(
				array(
					'FNAME' => $first,
					'LNAME' => $last,
				)
			);
		}
		$url      = 'https://' . rawurlencode( $dc ) . '.api.mailchimp.com/3.0/lists/' . rawurlencode( $config['list_id'] ) . '/members/' . $hash;
		$response = wp_remote_request(
			$url,
			array(
				'method'  => 'PUT',
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( 'pgfw:' . $config['api_key'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		$result   = self::result( $response, array( 200 ), 'Mailchimp' );
		$tags     = array_filter( array_map( 'trim', explode( ',', (string) $config['tags'] ) ) );
		if ( true === $result && $tags ) {
			wp_remote_post(
				$url . '/tags',
				array(
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Basic ' . base64_encode( 'pgfw:' . $config['api_key'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'tags' => array_map(
								function ( $tag ) {
									return array(
										'name'   => $tag,
										'status' => 'active',
									);
								},
								array_values( $tags )
							),
						)
					),
				)
			);
		}
		return $result;
	}

	/**
	 * Brevo: create or update the contact, optionally in a list.
	 *
	 * @param array $lead   Lead.
	 * @param array $config Config.
	 * @return true|WP_Error
	 */
	public static function brevo( array $lead, array $config ) {
		list( $first, $last ) = self::split_name( $lead['name'] );
		$body                 = array(
			'email'         => $lead['email'],
			'updateEnabled' => true,
		);
		$attributes           = array_filter(
			array(
				'FIRSTNAME' => $first,
				'LASTNAME'  => $last,
			)
		);
		if ( $attributes ) {
			$body['attributes'] = $attributes;
		}
		if ( ! empty( $config['list_id'] ) ) {
			$body['listIds'] = array( (int) $config['list_id'] );
		}
		$response = wp_remote_post(
			'https://api.brevo.com/v3/contacts',
			array(
				'timeout' => 15,
				'headers' => array(
					'api-key'      => $config['api_key'],
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		return self::result( $response, array( 200, 201, 204 ), 'Brevo' );
	}

	/**
	 * Generic webhook: POST JSON { event, lead, site }, signed with X-PGFW-Signature: sha256=HMAC(body, secret).
	 *
	 * @param array $lead   Lead.
	 * @param array $config Config.
	 * @return true|WP_Error
	 */
	public static function webhook( array $lead, array $config ) {
		$payload = array(
			'event' => 'pgfw.lead.created',
			'lead'  => array(
				'id'         => (int) $lead['id'],
				'email'      => $lead['email'],
				'name'       => $lead['name'],
				'consent'    => (bool) $lead['consent'],
				'consent_text' => $lead['consent_text'],
				'source'     => $lead['source'],
				'object_id'  => (int) $lead['object_id'],
				'page_url'   => $lead['page_url'],
				'ip'         => $lead['ip'],
				'created_at' => $lead['created_at'],
			),
			'site'  => home_url( '/' ),
		);

		/**
		 * Filter the webhook payload.
		 *
		 * @since 1.7.0
		 * @param array $payload Payload.
		 * @param array $lead    Lead.
		 */
		$body    = (string) wp_json_encode( apply_filters( 'pgfw_lead_webhook_payload', $payload, $lead ) );
		$headers = array( 'Content-Type' => 'application/json' );
		if ( '' !== $config['secret'] ) {
			$headers['X-PGFW-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $config['secret'] );
		}
		$response = wp_safe_remote_post(
			$config['url'],
			array(
				'timeout' => 15,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		/* translators: %d: HTTP status */
		return ( $code >= 200 && $code < 300 ) ? true : new WP_Error( 'pgfw_crm_http', sprintf( __( 'Webhook returned HTTP %d.', 'pdf-generator-for-wp' ), $code ) );
	}
}
