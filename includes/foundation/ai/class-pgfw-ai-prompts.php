<?php
/**
 * Prompt templates for AI features.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prompts live in includes/foundation/ai/prompts/{feature}.txt: the system part, a line "---USER---",
 * then the user part. {{name}} placeholders are replaced with variables. A theme can override a file
 * at {theme}/pdf-generator-for-wp/ai-prompts/{feature}.txt, and code with the pgfw_ai_prompt_{feature} filter.
 */
class PGFW_AI_Prompts {

	/**
	 * Separator between the system and user parts.
	 */
	const SEPARATOR = '---USER---';

	/**
	 * Build the system and user prompts for a feature.
	 *
	 * @param string $feature Feature key (file name without .txt).
	 * @param array  $vars    Placeholder values.
	 * @return array{system:string,prompt:string}|WP_Error
	 */
	public static function get( $feature, array $vars = array() ) {
		$feature = sanitize_key( $feature );
		$file    = self::locate( $feature );
		if ( '' === $file ) {
			/* translators: %s: feature */
			return new WP_Error( 'pgfw_ai_no_prompt', sprintf( __( 'No AI prompt found for "%s".', 'pdf-generator-for-wp' ), $feature ) );
		}
		$parts  = explode( self::SEPARATOR, (string) file_get_contents( $file ), 2 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$prompt = array(
			'system' => trim( 2 === count( $parts ) ? $parts[0] : '' ),
			'prompt' => trim( 2 === count( $parts ) ? $parts[1] : $parts[0] ),
		);
		$prompt = array_map(
			function ( $text ) use ( $vars ) {
				return self::fill( $text, $vars );
			},
			$prompt
		);

		/**
		 * Filter the prompt of one AI feature (e.g. pgfw_ai_prompt_summary).
		 *
		 * @since 1.7.0
		 * @param array $prompt [ system, prompt ].
		 * @param array $vars   Placeholder values.
		 */
		return (array) apply_filters( 'pgfw_ai_prompt_' . $feature, $prompt, $vars );
	}

	/**
	 * Prompt file path ('' when missing).
	 *
	 * @param string $feature Feature.
	 * @return string
	 */
	public static function locate( $feature ) {
		$theme = locate_template( 'pdf-generator-for-wp/ai-prompts/' . $feature . '.txt' );
		if ( '' !== $theme ) {
			return $theme;
		}
		$file = __DIR__ . '/prompts/' . $feature . '.txt';
		return is_readable( $file ) ? $file : '';
	}

	/**
	 * Plain text of a post for a prompt: blocks rendered, shortcodes and tags removed, cut at $max characters.
	 *
	 * @param WP_Post $post Post.
	 * @param int     $max  Maximum characters.
	 * @return string
	 */
	public static function post_text( $post, $max = 12000 ) {
		$text = do_blocks( strip_shortcodes( (string) $post->post_content ) );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		return mb_strlen( $text ) > $max ? mb_substr( $text, 0, $max ) . ' […]' : $text;
	}

	/**
	 * Replace {{name}} placeholders; unknown ones become empty.
	 *
	 * @param string $text Text.
	 * @param array  $vars Values.
	 * @return string
	 */
	public static function fill( $text, array $vars ) {
		return (string) preg_replace_callback(
			'/\{\{\s*([a-z0-9_]+)\s*\}\}/i',
			function ( $m ) use ( $vars ) {
				return isset( $vars[ $m[1] ] ) && is_scalar( $vars[ $m[1] ] ) ? (string) $vars[ $m[1] ] : '';
			},
			$text
		);
	}
}
