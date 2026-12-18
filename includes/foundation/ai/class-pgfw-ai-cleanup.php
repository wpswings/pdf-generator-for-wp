<?php
/**
 * AI Content Cleanup: print-ready post PDFs without shortcode leftovers, ads, navigation or share boxes,
 * with optional AI-suggested page breaks.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMDocument properties.

/**
 * Two layers, applied to the post content while its PDF is being made:
 * 1. Basic clean-up (no AI): leftover shortcodes, scripts, forms, iframes and blocks whose class or id
 *    looks like ads, share buttons, related posts, newsletter boxes and similar.
 * 2. AI analysis (per post, stored): blocks to leave out and blocks to start on a new page. Blocks are
 *    identified by a fingerprint of their text, so small edits elsewhere in the post do not shift them.
 */
class PGFW_AI_Cleanup {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_cleanup';

	/**
	 * Post meta with the AI analysis.
	 */
	const META = '_pgfw_ai_cleanup';

	/**
	 * Post meta: skip clean-up for this post.
	 */
	const OFF = '_pgfw_cleanup_off';

	/**
	 * AJAX action.
	 */
	const AJAX = 'pgfw_ai_cleanup';

	/**
	 * Background job type.
	 */
	const JOB = 'ai_cleanup';

	/**
	 * Most blocks sent to the AI.
	 */
	const MAX_BLOCKS = 150;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 999 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'maybe_queue' ), 20, 2 );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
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
		return array(
			'enabled'    => ! empty( $raw['enabled'] ),
			'ai'         => ! empty( $raw['ai'] ),
			'auto'       => ! empty( $raw['auto'] ),
			'post_types' => isset( $raw['post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $raw['post_types'] ), 'post_type_exists' ) ) : array( 'post', 'page' ),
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
	 * Class/id patterns of blocks that are not article content.
	 *
	 * @return string Regex.
	 */
	public static function noise_pattern() {
		/**
		 * Filter the class/id words that mark a block as noise (ads, share buttons…).
		 *
		 * @since 1.7.0
		 * @param string[] $words Words (matched as whole words or with - and _).
		 */
		$words = (array) apply_filters(
			'pgfw_cleanup_noise_words',
			array( 'advert', 'advertisement', 'ads', 'ad-slot', 'adsbygoogle', 'sponsored', 'share', 'sharing', 'sharedaddy', 'social', 'jp-relatedposts', 'related-posts', 'related', 'newsletter', 'subscribe', 'breadcrumb', 'breadcrumbs', 'cookie', 'popup', 'pgfw-ai-summary', 'pgfw-ai-translate', 'wps-pgfw-pdf-generate-icon__wrapper-frontend' )
		);
		$words = array_map(
			function ( $word ) {
				return preg_quote( (string) $word, '/' );
			},
			array_filter( $words )
		);
		return '/(^|[\s_-])(' . implode( '|', $words ) . ')($|[\s_-])/i';
	}

	/**
	 * Remove leftover (unregistered) shortcodes.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function strip_shortcodes( $html ) {
		return (string) preg_replace_callback(
			'/\[(\/?)([a-z][a-z0-9_\-]*)((?:\s+[^\]]*)?)\s*(\/?)\]/i',
			function ( $m ) use ( $html ) {
				$looks_like_code = '' !== $m[1] || '' !== $m[4] || false !== strpos( $m[3], '=' ) || preg_match( '/[_\-]/', $m[2] ) || false !== stripos( $html, '[/' . $m[2] . ']' );
				return $looks_like_code ? '' : $m[0];
			},
			$html
		);
	}

	/**
	 * Load an HTML fragment into a DOM wrapper.
	 *
	 * @param string $html HTML.
	 * @return array{0:DOMDocument,1:DOMElement}|null
	 */
	private static function load( $html ) {
		if ( ! class_exists( 'DOMDocument' ) || '' === trim( $html ) ) {
			return null;
		}
		$dom      = new DOMDocument();
		$internal = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML( '<?xml encoding="utf-8"?><html><body><div id="pgfw-clean-root">' . $html . '</div></body></html>', LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $internal );
		$root = $loaded ? $dom->getElementById( 'pgfw-clean-root' ) : null;
		return $root ? array( $dom, $root ) : null;
	}

	/**
	 * Inner HTML of the wrapper.
	 *
	 * @param DOMDocument $dom  Document.
	 * @param DOMElement  $root Wrapper.
	 * @return string
	 */
	private static function save_html( $dom, $root ) {
		$html = '';
		foreach ( iterator_to_array( $root->childNodes ) as $child ) {
			$html .= $dom->saveHTML( $child );
		}
		return $html;
	}

	/**
	 * Outer HTML of each top-level node (for splitting long content into parts).
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function split( $html ) {
		$loaded = self::load( $html );
		if ( ! $loaded ) {
			return '' === trim( (string) $html ) ? array() : array( (string) $html );
		}
		list( $dom, $root ) = $loaded;
		$parts              = array();
		foreach ( $root->childNodes as $node ) {
			$part = $dom->saveHTML( $node );
			if ( '' !== trim( $part ) ) {
				$parts[] = $part;
			}
		}
		return $parts;
	}

	/**
	 * Fingerprint of a block.
	 *
	 * @param DOMNode     $node Node.
	 * @param DOMDocument $dom  Document.
	 * @return string
	 */
	private static function fingerprint( $node, $dom ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) );
		return substr( md5( $node->nodeName . '|' . ( '' !== $text ? mb_substr( $text, 0, 500 ) : $dom->saveHTML( $node ) ) ), 0, 16 );
	}

	/**
	 * Top-level blocks of content: [ fingerprint, tag, text ].
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function blocks( $html ) {
		$loaded = self::load( $html );
		if ( ! $loaded ) {
			return array();
		}
		list( $dom, $root ) = $loaded;
		$blocks             = array();
		foreach ( $root->childNodes as $node ) {
			if ( XML_ELEMENT_NODE !== $node->nodeType ) {
				continue;
			}
			$text = trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) );
			if ( '' === $text ) {
				$img  = $node->getElementsByTagName( 'img' )->item( 0 );
				$text = 'img' === $node->nodeName || $img ? '(image)' : '(' . $node->nodeName . ')';
			}
			$blocks[] = array(
				'fp'   => self::fingerprint( $node, $dom ),
				'tag'  => $node->nodeName,
				'text' => mb_substr( $text, 0, 300 ),
			);
		}
		return $blocks;
	}

	/**
	 * Clean HTML: basic noise always, plus the given fingerprints.
	 *
	 * @param string   $html   HTML.
	 * @param string[] $remove Fingerprints of blocks to leave out.
	 * @param string[] $breaks Fingerprints of blocks to start on a new page.
	 * @return string
	 */
	public static function clean( $html, array $remove = array(), array $breaks = array() ) {
		$html   = self::strip_shortcodes( (string) $html );
		$loaded = self::load( $html );
		if ( ! $loaded ) {
			return $html;
		}
		list( $dom, $root ) = $loaded;
		$xpath              = new DOMXPath( $dom );
		foreach ( iterator_to_array( $xpath->query( './/script|.//style|.//noscript|.//iframe|.//form|.//nav|.//button|.//input|.//select|.//textarea', $root ) ) as $node ) {
			$node->parentNode->removeChild( $node );
		}
		$pattern = self::noise_pattern();
		foreach ( iterator_to_array( $xpath->query( './/*[@class or @id]', $root ) ) as $node ) {
			if ( $node->parentNode && ( preg_match( $pattern, (string) $node->getAttribute( 'class' ) ) || preg_match( $pattern, (string) $node->getAttribute( 'id' ) ) ) ) {
				$node->parentNode->removeChild( $node );
			}
		}
		foreach ( iterator_to_array( $root->childNodes ) as $node ) {
			if ( XML_ELEMENT_NODE !== $node->nodeType ) {
				continue;
			}
			$fp = self::fingerprint( $node, $dom );
			if ( in_array( $fp, $remove, true ) ) {
				$root->removeChild( $node );
			} elseif ( in_array( $fp, $breaks, true ) ) {
				$node->setAttribute( 'style', 'page-break-before:always;' . $node->getAttribute( 'style' ) );
			}
		}
		return self::save_html( $dom, $root );
	}

	/**
	 * Clean HTML of one post for a PDF: basic clean-up, plus its AI analysis when enabled.
	 *
	 * @param string $html    HTML.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function clean_post( $html, $post_id ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || get_post_meta( $post_id, self::OFF, true ) ) {
			return self::clean( $html );
		}
		$analysis = $settings['ai'] ? get_post_meta( $post_id, self::META, true ) : null;
		return is_array( $analysis ) ? self::clean( $html, (array) $analysis['remove'], (array) $analysis['breaks'] ) : self::clean( $html );
	}

	/**
	 * Posts being turned into a PDF right now.
	 *
	 * @return int[]
	 */
	private static function pdf_posts() {
		$context = class_exists( 'PGFW_Events' ) ? PGFW_Events::context() : array();
		if ( 'post' !== ( isset( $context['source'] ) ? $context['source'] : '' ) || empty( $context['object_id'] ) ) {
			return array();
		}
		return array_map( 'intval', (array) $context['object_id'] );
	}

	/**
	 * Clean the_content while a post PDF is being made.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		$settings = self::settings();
		$posts    = $settings['enabled'] ? self::pdf_posts() : array();
		$posts    = array_values(
			array_filter(
				$posts,
				function ( $id ) use ( $settings ) {
					return in_array( get_post_type( $id ), $settings['post_types'], true ) && ! get_post_meta( $id, self::OFF, true );
				}
			)
		);
		if ( ! $posts ) {
			return $content;
		}
		$remove = array();
		$breaks = array();
		if ( $settings['ai'] ) {
			foreach ( $posts as $id ) {
				$analysis = get_post_meta( $id, self::META, true );
				if ( is_array( $analysis ) ) {
					$remove = array_merge( $remove, (array) $analysis['remove'] );
					$breaks = array_merge( $breaks, (array) $analysis['breaks'] );
				}
			}
		}

		/**
		 * Filter the cleaned PDF content of a post.
		 *
		 * @since 1.7.0
		 * @param string $clean    Cleaned HTML.
		 * @param string $content  Original HTML.
		 * @param int[]  $post_ids Posts in the PDF.
		 */
		return (string) apply_filters( 'pgfw_cleanup_content', self::clean( $content, $remove, $breaks ), $content, $posts );
	}

	/**
	 * Hash of a post's content (to know when an analysis is outdated).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function hash( $post ) {
		return md5( $post->post_content );
	}

	/**
	 * Ask the AI which blocks to leave out and where to break pages.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error Stored analysis.
	 */
	public static function analyse( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'pgfw_ai_cleanup_post', __( 'Post not found.', 'pdf-generator-for-wp' ) );
		}
		$html   = self::clean( (string) apply_filters( 'the_content', $post->post_content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$blocks = array_slice( self::blocks( $html ), 0, self::MAX_BLOCKS );
		$list   = '';
		foreach ( $blocks as $i => $block ) {
			$list .= '[' . ( $i + 1 ) . '] <' . $block['tag'] . '> ' . $block['text'] . "\n";
		}
		$analysis = array(
			'hash'    => self::hash( $post ),
			'remove'  => array(),
			'breaks'  => array(),
			'removed' => array(),
			'notes'   => '',
			'time'    => time(),
		);
		if ( count( $blocks ) >= 2 ) {
			$prompt = PGFW_AI_Prompts::get(
				'cleanup',
				array(
					'title'  => wp_strip_all_tags( get_the_title( $post ) ),
					'blocks' => $list,
				)
			);
			if ( is_wp_error( $prompt ) ) {
				return $prompt;
			}
			$data = PGFW_AI_Client::complete_json(
				array_merge(
					$prompt,
					array(
						'feature'     => 'cleanup',
						'object_type' => 'post',
						'object_id'   => $post->ID,
					)
				)
			);
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$pick = function ( $key ) use ( $data, $blocks ) {
				$out = array();
				foreach ( isset( $data[ $key ] ) ? (array) $data[ $key ] : array() as $n ) {
					$n = (int) $n - 1;
					if ( isset( $blocks[ $n ] ) && $n >= 0 ) {
						$out[ $n ] = $blocks[ $n ];
					}
				}
				return $out;
			};
			$removed              = $pick( 'remove' );
			$breaks               = array_diff_key( $pick( 'page_breaks' ), $removed, array( 0 => true ) );
			$analysis['remove']   = array_values( wp_list_pluck( $removed, 'fp' ) );
			$analysis['breaks']   = array_values( wp_list_pluck( $breaks, 'fp' ) );
			$analysis['removed']  = array_values(
				array_map(
					function ( $b ) {
						return mb_substr( $b['text'], 0, 80 );
					},
					$removed
				)
			);
			$analysis['breaktxt'] = array_values(
				array_map(
					function ( $b ) {
						return mb_substr( $b['text'], 0, 60 );
					},
					$breaks
				)
			);
			$analysis['notes']    = isset( $data['notes'] ) && is_string( $data['notes'] ) ? sanitize_text_field( $data['notes'] ) : '';
		}
		update_post_meta( $post->ID, self::META, $analysis );
		return $analysis;
	}

	/**
	 * Human summary of an analysis.
	 *
	 * @param array|null $analysis Analysis.
	 * @return string
	 */
	public static function describe( $analysis ) {
		if ( ! is_array( $analysis ) ) {
			return __( 'Not analysed yet.', 'pdf-generator-for-wp' );
		}
		$lines = array();
		/* translators: %d: number of blocks */
		$lines[] = sprintf( _n( '%d block left out:', '%d blocks left out:', count( $analysis['removed'] ), 'pdf-generator-for-wp' ), count( $analysis['removed'] ) );
		foreach ( $analysis['removed'] as $text ) {
			$lines[] = '– ' . $text;
		}
		$breaks = isset( $analysis['breaktxt'] ) ? (array) $analysis['breaktxt'] : array();
		/* translators: %d: number of page breaks */
		$lines[] = sprintf( _n( '%d new page before:', '%d new pages before:', count( $breaks ), 'pdf-generator-for-wp' ), count( $breaks ) );
		foreach ( $breaks as $text ) {
			$lines[] = '– ' . $text;
		}
		if ( '' !== $analysis['notes'] ) {
			$lines[] = $analysis['notes'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Meta box.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		$settings = self::settings();
		if ( $settings['enabled'] ) {
			foreach ( $settings['post_types'] as $type ) {
				add_meta_box( 'pgfw-ai-cleanup', __( 'PDF clean-up', 'pdf-generator-for-wp' ), array( __CLASS__, 'meta_box' ), $type, 'side' );
			}
		}
	}

	/**
	 * Meta box content.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function meta_box( $post ) {
		$settings = self::settings();
		$analysis = get_post_meta( $post->ID, self::META, true );
		wp_nonce_field( 'pgfw_cleanup_save', 'pgfw_cleanup_nonce' );
		echo '<div class="pgfw-ai-box">';
		printf( '<p><label><input type="checkbox" name="pgfw_cleanup_off" value="1" %s> %s</label></p>', checked( (bool) get_post_meta( $post->ID, self::OFF, true ), true, false ), esc_html__( 'Do not clean up this post\'s PDF', 'pdf-generator-for-wp' ) );
		if ( $settings['ai'] ) {
			if ( is_array( $analysis ) && self::hash( $post ) !== $analysis['hash'] ) {
				echo '<p class="description">' . esc_html__( 'The post changed since the last analysis.', 'pdf-generator-for-wp' ) . '</p>';
			}
			printf( '<textarea class="widefat" rows="6" readonly data-field="summary">%s</textarea>', esc_textarea( self::describe( $analysis ) ) );
			PGFW_AI_Meta_Box::button( self::AJAX, $post->ID, __( 'Analyse with AI', 'pdf-generator-for-wp' ) );
		}
		echo '</div>';
	}

	/**
	 * Save the "do not clean" checkbox.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['pgfw_cleanup_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfw_cleanup_nonce'] ) ), 'pgfw_cleanup_save' ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['pgfw_cleanup_off'] ) ) {
			update_post_meta( $post_id, self::OFF, 1 );
		} else {
			delete_post_meta( $post_id, self::OFF );
		}
	}

	/**
	 * AJAX: analyse a post.
	 *
	 * @return void
	 */
	public static function ajax() {
		$post_id  = PGFW_AI_Meta_Box::check_ajax( self::AJAX );
		$analysis = self::analyse( $post_id );
		if ( is_wp_error( $analysis ) ) {
			wp_send_json_error( array( 'message' => $analysis->get_error_message() ) );
		}
		wp_send_json_success( array( 'fields' => array( 'summary' => self::describe( $analysis ) ) ) );
	}

	/**
	 * Analyse published posts in the background when their content changes (if automatic is on).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function maybe_queue( $post_id, $post ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! $settings['ai'] || ! $settings['auto'] || wp_is_post_revision( $post_id ) || 'publish' !== $post->post_status || ! in_array( $post->post_type, $settings['post_types'], true ) || ! PGFW_AI_Client::is_ready() ) {
			return;
		}
		$analysis = get_post_meta( $post_id, self::META, true );
		if ( is_array( $analysis ) && self::hash( $post ) === $analysis['hash'] ) {
			return;
		}
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() ) {
			PGFW_Job::dispatch( self::JOB, array( 'post_id' => (int) $post_id ), true );
		}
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
	 * Job.
	 *
	 * @param array $payload post_id.
	 * @return void
	 */
	public static function run_job( $payload ) {
		if ( ! empty( $payload['post_id'] ) ) {
			self::analyse( (int) $payload['post_id'] );
		}
	}
}
