<?php
/**
 * AI Translate PDF: visitors pick a language and get the article as a translated PDF.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each translation is made once per post and language, and reused until the post changes. When WPML or
 * Polylang has a human translation of the post in that language, it is used instead of AI.
 * Generation follows the same pattern as the AI Summary: background job, browser polls, poll helps
 * after a few seconds when no queue runner is active.
 */
class PGFW_AI_Translate {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_translate';

	/**
	 * Post meta: lang => hash, file_id, time, human.
	 */
	const META = '_pgfw_ai_translations';

	/**
	 * Background job type.
	 */
	const JOB = 'ai_translate';

	/**
	 * Cache version (bump when the output changes).
	 */
	const VERSION = 1;

	/**
	 * Seconds before a poll helps a pending job.
	 */
	const ASSIST_AFTER = 4;

	/**
	 * Seconds after which a running job counts as stuck.
	 */
	const STALE_AFTER = 300;

	/**
	 * Characters of HTML per AI call.
	 */
	const PART_CHARS = 6000;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
		add_filter( 'the_content', array( __CLASS__, 'content_picker' ), 26 );
		add_shortcode( 'pgfw_ai_translate', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Languages that can be offered: code => name.
	 *
	 * @return array
	 */
	public static function languages() {
		$languages = array(
			'en'    => 'English',
			'fr'    => 'French',
			'de'    => 'German',
			'es'    => 'Spanish',
			'it'    => 'Italian',
			'pt'    => 'Portuguese',
			'nl'    => 'Dutch',
			'pl'    => 'Polish',
			'sv'    => 'Swedish',
			'da'    => 'Danish',
			'fi'    => 'Finnish',
			'cs'    => 'Czech',
			'ro'    => 'Romanian',
			'hu'    => 'Hungarian',
			'el'    => 'Greek',
			'tr'    => 'Turkish',
			'ru'    => 'Russian',
			'uk'    => 'Ukrainian',
			'ar'    => 'Arabic',
			'he'    => 'Hebrew',
			'hi'    => 'Hindi',
			'id'    => 'Indonesian',
			'vi'    => 'Vietnamese',
			'ja'    => 'Japanese',
			'ko'    => 'Korean',
			'zh-cn' => 'Chinese (Simplified)',
		);
		$languages = array_diff_key( $languages, array_flip( self::unsupported_languages() ) );

		/**
		 * Filter the languages offered for AI translation (after the ones the PDF engine cannot show are removed).
		 *
		 * @since 1.7.0
		 * @param array $languages Code => English name.
		 */
		return (array) apply_filters( 'pgfw_ai_translate_languages', $languages );
	}

	/**
	 * Languages the active PDF engine cannot show with the bundled DejaVu font. Chinese, Japanese, Korean and
	 * Hindi have no letters in the font; Arabic and Hebrew need right-to-left text, which only mPDF (Pro) can lay out.
	 *
	 * @return string[] Codes.
	 */
	public static function unsupported_languages() {
		$engine = class_exists( 'PGFW_Engines' ) ? PGFW_Engines::get_active_name() : 'dompdf';
		$codes  = array( 'hi', 'ja', 'ko', 'zh-cn' );
		if ( 'mpdf' !== $engine ) {
			array_unshift( $codes, 'ar', 'he' );
		}

		/**
		 * Filter the languages not offered because the PDF would be unreadable. Remove a code when your
		 * translation template (theme/pdf-generator-for-wp/ai/translation.php) uses a font that supports it.
		 *
		 * @since 1.7.0
		 * @param string[] $codes  Language codes.
		 * @param string   $engine Active PDF engine.
		 */
		return (array) apply_filters( 'pgfw_ai_translate_unsupported_languages', $codes, $engine );
	}

	/**
	 * Right-to-left languages.
	 *
	 * @param string $lang Code.
	 * @return bool
	 */
	public static function is_rtl( $lang ) {
		return in_array( strtok( $lang, '-' ), array( 'ar', 'he', 'fa', 'ur' ), true );
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $raw Raw.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$types = isset( $raw['post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $raw['post_types'] ), 'post_type_exists' ) ) : array( 'post' );
		$langs = isset( $raw['languages'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) $raw['languages'] ), array_keys( self::languages() ) ) ) : array( 'fr', 'de', 'es' );
		$label = isset( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '';
		return array(
			'enabled'       => ! empty( $raw['enabled'] ),
			'post_types'    => $types,
			'languages'     => $langs,
			'label'         => '' !== $label ? $label : __( 'Download PDF in', 'pdf-generator-for-wp' ),
			'audience'      => isset( $raw['audience'] ) && 'logged_in' === $raw['audience'] ? 'logged_in' : 'everyone',
			'position'      => isset( $raw['position'] ) && in_array( $raw['position'], array( 'after_content', 'before_content', 'shortcode' ), true ) ? $raw['position'] : 'after_content',
			'human'         => ! isset( $raw['human'] ) || ! empty( $raw['human'] ),
			'max_chars'     => isset( $raw['max_chars'] ) ? min( 400000, max( 1000, (int) $raw['max_chars'] ) ) : 60000,
			'visitor_limit' => isset( $raw['visitor_limit'] ) ? max( 0, (int) $raw['visitor_limit'] ) : 5,
		);
	}

	/**
	 * Save settings.
	 *
	 * @param array $raw Raw.
	 * @return array
	 */
	public static function save( array $raw ) {
		$settings = self::sanitize( $raw );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Register the job.
	 *
	 * @return void
	 */
	public static function register_job() {
		PGFW_Job::register( self::JOB, array( __CLASS__, 'run_job' ) );
	}

	/**
	 * REST route.
	 *
	 * @return void
	 */
	public static function register_route() {
		register_rest_route(
			'pgfw/v2',
			'/ai/translate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'lang'    => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Language of a post in WPML or Polylang ('' when unknown).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_language( $post_id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			return (string) pll_get_post_language( $post_id, 'slug' );
		}
		$details = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
		return is_array( $details ) && ! empty( $details['language_code'] ) ? strtolower( (string) $details['language_code'] ) : '';
	}

	/**
	 * Published human translation of a post in WPML or Polylang.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return int Post ID or 0.
	 */
	public static function human_translation( $post_id, $lang ) {
		if ( ! self::settings()['human'] ) {
			return 0;
		}
		$id = 0;
		if ( function_exists( 'pll_get_post' ) ) {
			$id = (int) pll_get_post( $post_id, $lang );
		} else {
			$id = (int) apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), false, $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
		}

		/**
		 * Filter the human translation used instead of AI.
		 *
		 * @since 1.7.0
		 * @param int    $id      Translated post ID (0 for none).
		 * @param int    $post_id Original post.
		 * @param string $lang    Language code.
		 */
		$id = (int) apply_filters( 'pgfw_ai_translate_human', $id, $post_id, $lang );
		return $id && $id !== (int) $post_id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Languages offered for a post (its own language left out).
	 *
	 * @param int $post_id Post ID.
	 * @return array Code => name.
	 */
	public static function offered( $post_id ) {
		$all  = self::languages();
		$own  = self::post_language( $post_id );
		$own  = '' !== $own ? $own : strtolower( substr( get_locale(), 0, 2 ) );
		$list = array();
		foreach ( self::settings()['languages'] as $code ) {
			if ( isset( $all[ $code ] ) && strtok( $code, '-' ) !== strtok( $own, '-_' ) ) {
				$list[ $code ] = $all[ $code ];
			}
		}
		return $list;
	}

	/**
	 * Whether the current visitor may translate a post into a language.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return true|WP_Error
	 */
	public static function can_translate( $post_id, $lang ) {
		$settings = self::settings();
		$post     = get_post( $post_id );
		if ( ! $settings['enabled'] || ! PGFW_AI_Client::is_ready() ) {
			return new WP_Error( 'pgfw_ai_translate_off', __( 'Translated PDFs are not available.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		if ( ! $post || ! in_array( $post->post_type, $settings['post_types'], true ) ) {
			return new WP_Error( 'pgfw_ai_translate_post', __( 'This content cannot be translated.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		$readable = is_post_publicly_viewable( $post ) ? ! post_password_required( $post ) : current_user_can( 'read_post', $post->ID );
		if ( ! $readable ) {
			return new WP_Error( 'pgfw_ai_translate_post', __( 'This content cannot be translated.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		if ( ! isset( self::offered( $post->ID )[ $lang ] ) ) {
			return new WP_Error( 'pgfw_ai_translate_lang', __( 'This language is not available.', 'pdf-generator-for-wp' ), array( 'status' => 400 ) );
		}
		if ( 'logged_in' === $settings['audience'] && ! is_user_logged_in() ) {
			return new WP_Error( 'pgfw_ai_translate_login', __( 'Please log in to get a translated PDF.', 'pdf-generator-for-wp' ), array( 'status' => 401 ) );
		}
		if ( class_exists( 'PGFW_Access' ) && ! PGFW_Access::can( $post->ID ) ) {
			return new WP_Error( 'pgfw_ai_translate_plan', __( 'Your plan does not include this content.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}

		/**
		 * Filter whether the current visitor may get a translated PDF.
		 *
		 * @since 1.7.0
		 * @param true|WP_Error $allowed Allowed.
		 * @param WP_Post       $post    Post.
		 * @param string        $lang    Language code.
		 */
		return apply_filters( 'pgfw_ai_translate_allowed', true, $post, $lang );
	}

	/**
	 * POST /pgfw/v2/ai/translate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest( $request ) {
		$post_id = (int) $request['post_id'];
		$lang    = sanitize_key( (string) $request['lang'] );
		$allowed = self::can_translate( $post_id, $lang );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$result = self::request( $post_id, $lang );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Get the translated PDF, starting or advancing its generation.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return array|WP_Error
	 */
	public static function request( $post_id, $lang ) {
		$hash  = self::hash( $post_id, $lang );
		$ready = self::ready( $post_id, $lang, $hash );
		if ( $ready ) {
			$ready['cached'] = true;
			return $ready;
		}
		$state = self::state( $post_id, $lang );
		if ( $state && $hash === $state['hash'] ) {
			$age = time() - (int) $state['time'];
			if ( 'error' === $state['status'] ) {
				self::forget_state( $post_id, $lang );
				return new WP_Error( 'pgfw_ai_translate_failed', $state['error'], array( 'status' => 502 ) );
			}
			$run = ( 'pending' === $state['status'] && $age >= self::ASSIST_AFTER ) || ( 'running' === $state['status'] && $age >= self::STALE_AFTER );
			if ( ! $run ) {
				return self::pending();
			}
		} else {
			$limited = self::human_translation( $post_id, $lang ) ? true : self::rate_limited();
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
			self::set_state( $post_id, $lang, $hash, 'pending' );
			if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch(
				self::JOB,
				array(
					'post_id' => $post_id,
					'lang'    => $lang,
					'hash'    => $hash,
				)
			) ) {
				return self::pending();
			}
		}
		$built = self::build( $post_id, $lang, $hash );
		if ( is_wp_error( $built ) ) {
			self::forget_state( $post_id, $lang );
			return $built;
		}
		$ready = self::ready( $post_id, $lang, $hash );
		if ( ! $ready ) {
			return new WP_Error( 'pgfw_ai_translate_failed', __( 'The translated PDF could not be created.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}
		$ready['cached'] = false;
		return $ready;
	}

	/**
	 * Job handler.
	 *
	 * @param array $payload post_id, lang, hash.
	 * @return void
	 */
	public static function run_job( $payload ) {
		$post_id = isset( $payload['post_id'] ) ? (int) $payload['post_id'] : 0;
		$lang    = isset( $payload['lang'] ) ? sanitize_key( (string) $payload['lang'] ) : '';
		$hash    = isset( $payload['hash'] ) ? (string) $payload['hash'] : '';
		$state   = self::state( $post_id, $lang );
		if ( ! $post_id || ! $state || $hash !== $state['hash'] || 'pending' !== $state['status'] ) {
			return;
		}
		self::build( $post_id, $lang, $hash );
	}

	/**
	 * Article HTML prepared for the PDF.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function article_html( $post ) {
		$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$html = class_exists( 'PGFW_AI_Cleanup' ) ? PGFW_AI_Cleanup::clean_post( $html, $post->ID ) : $html;
		if ( class_exists( 'PGFW_AI_Alt_Text' ) && class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$html = PGFW_AI_Alt_Text::fill_alts( $html );
		}

		/**
		 * Filter the article HTML that is translated.
		 *
		 * @since 1.7.0
		 * @param string  $html HTML.
		 * @param WP_Post $post Post.
		 */
		return (string) apply_filters( 'pgfw_ai_translate_content', $html, $post );
	}

	/**
	 * Split HTML into parts of about PART_CHARS characters, cut at top-level elements.
	 *
	 * @param string $html HTML.
	 * @param int    $max  Most characters in all.
	 * @return string[]
	 */
	public static function parts( $html, $max ) {
		$parts   = array();
		$current = '';
		$total   = 0;
		foreach ( PGFW_AI_Cleanup::split( $html ) as $node ) {
			if ( $total + strlen( $node ) > $max ) {
				break;
			}
			$total += strlen( $node );
			if ( '' !== $current && strlen( $current ) + strlen( $node ) > self::PART_CHARS ) {
				$parts[] = $current;
				$current = '';
			}
			$current .= $node;
		}
		if ( '' !== trim( $current ) ) {
			$parts[] = $current;
		}
		return $parts;
	}

	/**
	 * Translate a post.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $lang Language code.
	 * @return array|WP_Error title, html.
	 */
	public static function translate( $post, $lang ) {
		$language = self::languages()[ $lang ];
		$title    = wp_strip_all_tags( get_the_title( $post ) );
		$out      = array(
			'title' => '',
			'html'  => '',
		);
		$parts    = self::parts( self::article_html( $post ), self::settings()['max_chars'] );
		if ( ! $parts ) {
			$parts = array( '' );
		}
		foreach ( $parts as $i => $part ) {
			$prompt = PGFW_AI_Prompts::get(
				'translate',
				array(
					'language' => $language,
					'title'    => 0 === $i ? $title : '',
					'html'     => $part,
				)
			);
			if ( is_wp_error( $prompt ) ) {
				return $prompt;
			}
			$data = PGFW_AI_Client::complete_json(
				array_merge(
					$prompt,
					array(
						'feature'     => 'translate',
						'required'    => '' !== $part ? 'html' : '',
						'object_type' => 'post',
						'object_id'   => $post->ID,
						'max_tokens'  => max( 2000, (int) ceil( strlen( $part ) / 2 ) + 1000 ),
					)
				)
			);
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( 0 === $i ) {
				$out['title'] = isset( $data['title'] ) && is_string( $data['title'] ) && '' !== trim( $data['title'] ) ? sanitize_text_field( $data['title'] ) : $title;
			}
			if ( '' !== $part && ( ! isset( $data['html'] ) || ! is_string( $data['html'] ) || '' === trim( $data['html'] ) ) ) {
				return new WP_Error( 'pgfw_ai_bad_json', __( 'The AI answer did not contain the translation. Please try again.', 'pdf-generator-for-wp' ) );
			}
			$out['html'] .= isset( $data['html'] ) && is_string( $data['html'] ) ? $data['html'] : '';
		}
		$out['html'] = wp_kses_post( $out['html'] );
		return $out;
	}

	/**
	 * Create the translated PDF and remember it.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @param string $hash    Hash.
	 * @return int|WP_Error Generated-file ID.
	 */
	public static function build( $post_id, $lang, $hash ) {
		$post = get_post( $post_id );
		if ( ! $post || ! isset( self::languages()[ $lang ] ) ) {
			return new WP_Error( 'pgfw_ai_translate_post', __( 'This content cannot be translated.', 'pdf-generator-for-wp' ) );
		}
		self::set_state( $post_id, $lang, $hash, 'running' );
		$human = self::human_translation( $post_id, $lang );
		if ( $human ) {
			$source = get_post( $human );
			$result = array(
				'title' => wp_strip_all_tags( get_the_title( $source ) ),
				'html'  => wp_kses_post( self::article_html( $source ) ),
			);
		} else {
			$result = self::translate( $post, $lang );
		}
		if ( is_wp_error( $result ) ) {
			self::set_state( $post_id, $lang, $hash, 'error', $result->get_error_message() );
			return $result;
		}
		$id = PGFW_Pdf_Service::generate_html(
			self::render( $human ? get_post( $human ) : $post, $result, $lang, (bool) $human ),
			array(
				'title'       => $result['title'],
				'filename'    => sanitize_title( get_the_title( $post ) ) . '-' . $lang,
				'object_type' => 'ai_translation',
				'object_id'   => $post->ID,
				'owner_id'    => 0,
			)
		);
		if ( is_wp_error( $id ) ) {
			self::set_state( $post_id, $lang, $hash, 'error', $id->get_error_message() );
			return $id;
		}
		$all = get_post_meta( $post->ID, self::META, true );
		$all = is_array( $all ) ? $all : array();
		if ( ! empty( $all[ $lang ]['file_id'] ) && (int) $all[ $lang ]['file_id'] !== (int) $id ) {
			PGFW_Generated_Files::delete( (int) $all[ $lang ]['file_id'] );
		}
		$all[ $lang ] = array(
			'hash'    => $hash,
			'file_id' => (int) $id,
			'time'    => time(),
			'human'   => $human,
		);
		update_post_meta( $post->ID, self::META, $all );
		self::forget_state( $post->ID, $lang );

		/**
		 * Fires after a translated PDF is created.
		 *
		 * @since 1.7.0
		 * @param int     $id    Generated-file ID.
		 * @param WP_Post $post  Original post.
		 * @param string  $lang  Language code.
		 * @param int     $human Human translation used (0 for AI).
		 */
		do_action( 'pgfw_ai_translation_generated', (int) $id, $post, $lang, $human );
		return (int) $id;
	}

	/**
	 * PDF HTML.
	 *
	 * @param WP_Post $post   Post (the human translation when used).
	 * @param array   $result title, html.
	 * @param string  $lang   Language code.
	 * @param bool    $human  Human translation.
	 * @return string
	 */
	public static function render( $post, array $result, $lang, $human ) {
		$template  = locate_template( 'pdf-generator-for-wp/ai/translation.php' );
		$template  = '' !== $template ? $template : __DIR__ . '/templates/translation.php';
		$title     = $result['title'];
		$html      = $result['html'];
		$language  = self::languages()[ $lang ];
		$rtl       = self::is_rtl( $lang );
		$site      = get_bloginfo( 'name' );
		$date      = wp_date( get_option( 'date_format' ) );
		$permalink = get_permalink( $post );
		ob_start();
		include $template;

		/**
		 * Filter the translated PDF HTML.
		 *
		 * @since 1.7.0
		 * @param string  $html   HTML.
		 * @param WP_Post $post   Post.
		 * @param string  $lang   Language code.
		 * @param array   $result title, html.
		 */
		return (string) apply_filters( 'pgfw_ai_translate_html', (string) ob_get_clean(), $post, $lang, $result );
	}

	/**
	 * Hash of everything that changes a translation.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return string
	 */
	public static function hash( $post_id, $lang ) {
		$post   = get_post( $post_id );
		$human  = self::human_translation( $post_id, $lang );
		$prompt = PGFW_AI_Prompts::locate( 'translate' );
		return md5(
			implode(
				'|',
				array(
					self::VERSION,
					$lang,
					$post ? $post->post_modified_gmt . md5( $post->post_title . $post->post_content ) : '',
					$human ? $human . get_post_field( 'post_modified_gmt', $human ) : '',
					$human ? '' : PGFW_AI_Client::settings()['provider'] . PGFW_AI_Client::model(),
					'' !== $prompt ? md5_file( $prompt ) : '',
					self::settings()['max_chars'],
					class_exists( 'PGFW_AI_Cleanup' ) ? md5( wp_json_encode( array( PGFW_AI_Cleanup::settings(), get_post_meta( $post_id, PGFW_AI_Cleanup::META, true ), get_post_meta( $post_id, PGFW_AI_Cleanup::OFF, true ) ) ) ) : '',
				)
			)
		);
	}

	/**
	 * Ready response when the stored translation matches.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @param string $hash    Hash.
	 * @return array|null
	 */
	private static function ready( $post_id, $lang, $hash ) {
		$all  = get_post_meta( $post_id, self::META, true );
		$meta = is_array( $all ) && isset( $all[ $lang ] ) ? $all[ $lang ] : null;
		if ( ! is_array( $meta ) || empty( $meta['file_id'] ) || ! hash_equals( (string) $meta['hash'], (string) $hash ) ) {
			return null;
		}
		$row = PGFW_Generated_Files::get( (int) $meta['file_id'] );
		if ( ! $row || ! is_readable( $row['path'] ) ) {
			return null;
		}
		return array(
			'status'  => 'ready',
			'file_id' => (int) $meta['file_id'],
			'url'     => PGFW_AI_Summary::download_url( (int) $meta['file_id'] ),
			'human'   => ! empty( $meta['human'] ),
		);
	}

	/**
	 * Pending response.
	 *
	 * @return array
	 */
	private static function pending() {
		return array(
			'status'      => 'pending',
			'retry_after' => 3,
		);
	}

	/**
	 * Visitors (not editors) may start only N new translations per hour per IP.
	 *
	 * @return true|WP_Error
	 */
	private static function rate_limited() {
		$limit = self::settings()['visitor_limit'];
		if ( ! $limit || current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$ip    = class_exists( 'PGFW_Watermark' ) ? PGFW_Watermark::client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$key   = 'pgfw_ai_tr_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'pgfw_ai_translate_rate', __( 'Too many translation requests. Please try again later.', 'pdf-generator-for-wp' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * State transient key.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return string
	 */
	private static function state_key( $post_id, $lang ) {
		return 'pgfw_ai_tr_' . (int) $post_id . '_' . $lang;
	}

	/**
	 * Generation state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return array|null
	 */
	private static function state( $post_id, $lang ) {
		$state = get_transient( self::state_key( $post_id, $lang ) );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Store the generation state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @param string $hash    Hash.
	 * @param string $status  Status.
	 * @param string $error   Error.
	 * @return void
	 */
	private static function set_state( $post_id, $lang, $hash, $status, $error = '' ) {
		set_transient(
			self::state_key( $post_id, $lang ),
			array(
				'hash'   => $hash,
				'status' => $status,
				'time'   => time(),
				'error'  => $error,
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Forget the generation state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return void
	 */
	public static function forget_state( $post_id, $lang ) {
		delete_transient( self::state_key( $post_id, $lang ) );
	}

	/**
	 * Whether the picker shows for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function show_for( $post_id ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! in_array( get_post_type( $post_id ), $settings['post_types'], true ) || ! PGFW_AI_Client::is_ready() || ! self::offered( $post_id ) ) {
			return false;
		}
		if ( 'logged_in' === $settings['audience'] && ! is_user_logged_in() ) {
			return false;
		}
		return ! class_exists( 'PGFW_Access' ) || PGFW_Access::can( $post_id );
	}

	/**
	 * Picker markup.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $label   Label.
	 * @return string
	 */
	public static function picker( $post_id, $label = '' ) {
		self::enqueue();
		$label   = '' !== $label ? $label : self::settings()['label'];
		$options = '';
		foreach ( self::offered( $post_id ) as $code => $name ) {
			$options .= sprintf( '<option value="%s">%s</option>', esc_attr( $code ), esc_html( self::native_name( $code, $name ) ) );
		}
		$id = 'pgfw-ai-tr-' . (int) $post_id . '-' . wp_rand( 100, 999 );
		return sprintf(
			'<div class="pgfw-ai-translate" data-post="%1$d" style="margin:1em 0;"><label for="%2$s" style="margin-right:.5em;">%3$s</label><select id="%2$s" style="margin-right:.5em;">%4$s</select><button type="button" class="pgfw-ai-translate-button wp-element-button">%5$s</button> <span class="pgfw-ai-translate-status" aria-live="polite" style="margin-left:.5em;font-size:.9em;"></span></div>',
			(int) $post_id,
			esc_attr( $id ),
			esc_html( $label ),
			$options,
			esc_html__( 'Download', 'pdf-generator-for-wp' )
		);
	}

	/**
	 * Language name in that language (falls back to the English name).
	 *
	 * @param string $code Code.
	 * @param string $name English name.
	 * @return string
	 */
	private static function native_name( $code, $name ) {
		$native = array(
			'fr'    => 'Français',
			'de'    => 'Deutsch',
			'es'    => 'Español',
			'it'    => 'Italiano',
			'pt'    => 'Português',
			'nl'    => 'Nederlands',
			'pl'    => 'Polski',
			'sv'    => 'Svenska',
			'da'    => 'Dansk',
			'fi'    => 'Suomi',
			'cs'    => 'Čeština',
			'ro'    => 'Română',
			'hu'    => 'Magyar',
			'el'    => 'Ελληνικά',
			'tr'    => 'Türkçe',
			'ru'    => 'Русский',
			'uk'    => 'Українська',
			'ar'    => 'العربية',
			'he'    => 'עברית',
			'hi'    => 'हिन्दी',
			'id'    => 'Bahasa Indonesia',
			'vi'    => 'Tiếng Việt',
			'ja'    => '日本語',
			'ko'    => '한국어',
			'zh-cn' => '简体中文',
		);
		return isset( $native[ $code ] ) ? $native[ $code ] : $name;
	}

	/**
	 * Add the picker to single posts.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content_picker( $content ) {
		$settings = self::settings();
		if ( 'shortcode' === $settings['position'] || ! is_singular() || ! in_the_loop() || ! is_main_query() || ! self::show_for( get_the_ID() ) ) {
			return $content;
		}
		$picker = self::picker( get_the_ID() );
		return 'before_content' === $settings['position'] ? $picker . $content : $content . $picker;
	}

	/**
	 * [pgfw_ai_translate id="" label=""].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts(
			array(
				'id'    => 0,
				'label' => '',
			),
			$atts,
			'pgfw_ai_translate'
		);
		$post_id = $atts['id'] ? (int) $atts['id'] : (int) get_the_ID();
		return $post_id && self::show_for( $post_id ) ? self::picker( $post_id, sanitize_text_field( $atts['label'] ) ) : '';
	}

	/**
	 * Front-end script.
	 *
	 * @return void
	 */
	private static function enqueue() {
		if ( wp_script_is( 'pgfw-ai-translate', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'pgfw-ai-translate', plugins_url( 'assets/translate.js', __FILE__ ), array(), PDF_GENERATOR_FOR_WP_VERSION, true );
		wp_add_inline_script(
			'pgfw-ai-translate',
			'window.pgfwAiTranslate = ' . wp_json_encode(
				array(
					'endpoint' => rest_url( 'pgfw/v2/ai/translate' ),
					'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'timeout'  => 300,
					'i18n'     => array(
						'working' => __( 'Translating…', 'pdf-generator-for-wp' ),
						'wait'    => __( 'The AI is translating the article. Long articles can take a few minutes.', 'pdf-generator-for-wp' ),
						'failed'  => __( 'The translated PDF could not be created. Please try again.', 'pdf-generator-for-wp' ),
						'slow'    => __( 'This is taking longer than expected. Please try again in a minute.', 'pdf-generator-for-wp' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
