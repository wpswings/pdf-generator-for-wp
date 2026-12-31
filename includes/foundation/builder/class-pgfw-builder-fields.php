<?php
/**
 * Builder "signature" and fillable "field" blocks.
 *
 * Signature block: a PNG drawn in the editor (data URL in content) or a value read from a
 * field (meta:KEY, a smart tag such as form.field.signature, or a plain meta key) holding
 * an image URL, data URL or attachment ID. Rendered as an image above a signing line.
 *
 * Field block: text, textarea, checkbox or select. When the active render engine supports
 * "acroform" (mPDF in the Pro plugin) it becomes a fillable PDF form field; otherwise it is
 * drawn as a static box with its default value.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/builder
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signature and form field blocks.
 */
class PGFW_Builder_Fields {

	/**
	 * Largest drawn signature kept (bytes of the data URL).
	 */
	const MAX_SIGNATURE_BYTES = 300000;

	/**
	 * Cached engine check.
	 *
	 * @var bool|null
	 */
	private static $acroform = null;

	/**
	 * Fillable field types.
	 *
	 * @return array
	 */
	public static function field_types() {
		return array(
			'text'     => __( 'Text', 'pdf-generator-for-wp' ),
			'textarea' => __( 'Multi-line text', 'pdf-generator-for-wp' ),
			'checkbox' => __( 'Checkbox', 'pdf-generator-for-wp' ),
			'select'   => __( 'Dropdown', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Keep a PNG/JPEG data URL or a plain URL; anything else becomes ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_image_source( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, 'data:' ) ) {
			return strlen( $value ) <= self::MAX_SIGNATURE_BYTES && preg_match( '#^data:image/(png|jpe?g);base64,[A-Za-z0-9+/]+=*$#', $value ) ? $value : '';
		}
		return preg_match( '#^(https?:)?//#i', $value ) ? esc_url_raw( $value ) : '';
	}

	/**
	 * Image sent by a visitor: a PNG/JPEG data URL (drawn signature) or a file in this site's uploads.
	 *
	 * The PDF engine downloads image URLs from the server, so any other address is refused.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_visitor_image( $value ) {
		$src = self::sanitize_image_source( $value );
		if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
			return $src;
		}
		$strip   = function ( $url ) {
			return (string) preg_replace( '#^(https?:)?//#i', '', $url );
		};
		$uploads = trailingslashit( $strip( (string) wp_get_upload_dir()['baseurl'] ) );
		$path    = rawurldecode( $strip( $src ) );
		$allowed = 0 === stripos( $path, $uploads ) && false === strpos( $path, '..' );

		/**
		 * Filter whether an image URL sent through a form may be loaded into the PDF.
		 *
		 * @since 1.7.0
		 * @param bool   $allowed Allowed (default: only this site's uploads).
		 * @param string $src     URL.
		 */
		return apply_filters( 'pgfw_form_image_allowed', $allowed, $src ) ? $src : '';
	}

	/**
	 * Field name safe for a PDF form.
	 *
	 * @param mixed  $name     Name.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function sanitize_field_name( $name, $fallback = '' ) {
		$name = preg_replace( '/[^A-Za-z0-9_\-]/', '', preg_replace( '/\s+/', '_', trim( (string) $name ) ) );
		return '' !== $name ? substr( $name, 0, 64 ) : $fallback;
	}

	/**
	 * Image source of a signature block for a post.
	 *
	 * @param array   $block Block (v1).
	 * @param WP_Post $post  Post.
	 * @param array   $context Smart tag context, e.g. form_entry (default: the post).
	 * @return string Data URL, URL or ''.
	 */
	public static function signature_source( array $block, $post, array $context = array() ) {
		if ( isset( $block['source'] ) && 'field' === $block['source'] ) {
			$ref = isset( $block['meta_key'] ) ? trim( (string) $block['meta_key'] ) : '';
			if ( '' === $ref ) {
				return '';
			}
			if ( false === strpos( $ref, ':' ) && false === strpos( $ref, '.' ) ) {
				$ref = 'meta:' . $ref;
			}
			$value = class_exists( 'PGFW_Builder_Conditions' ) ? PGFW_Builder_Conditions::field_value( $ref, $context ? $context : array( 'post' => $post ) ) : '';
			if ( ctype_digit( $value ) ) {
				$value = (string) wp_get_attachment_url( (int) $value );
			}
			$src = 0 === strpos( $ref, 'form.' ) ? self::sanitize_visitor_image( $value ) : self::sanitize_image_source( $value );
		} else {
			$src = self::sanitize_image_source( isset( $block['content'] ) ? $block['content'] : '' );
		}

		/**
		 * Filter the image of a signature block.
		 *
		 * @param string  $src   Data URL or URL.
		 * @param array   $block Block.
		 * @param WP_Post $post  Post.
		 */
		return (string) apply_filters( 'pgfw_builder_signature_source', $src, $block, $post );
	}

	/**
	 * Signature block HTML.
	 *
	 * @param array   $block     Block.
	 * @param WP_Post $post      Post.
	 * @param string  $box_style Position/box CSS.
	 * @param array   $context Smart tag context, e.g. form_entry (default: the post).
	 * @return string
	 */
	public static function render_signature( array $block, $post, $box_style, array $context = array() ) {
		$h       = isset( $block['height'] ) ? max( 1, (int) $block['height'] ) : 80;
		$label   = isset( $block['label'] ) ? trim( (string) $block['label'] ) : '';
		$color   = ! empty( $block['color'] ) && sanitize_hex_color( $block['color'] ) ? sanitize_hex_color( $block['color'] ) : '#333333';
		$caption = '' !== $label ? 14 : 0;
		$img_h   = max( 1, $h - $caption - 2 );
		$src     = self::signature_source( $block, $post, $context );

		$img = '' !== $src ? sprintf( '<img src="%1$s" alt="" style="max-width:100%%;max-height:%2$dpx;" />', esc_attr( $src ), $img_h ) : '';

		return sprintf(
			'<div class="pgfw-signature" style="%1$s"><div style="height:%2$dpx;border-bottom:1px solid %3$s;text-align:center;overflow:hidden;">%4$s</div>%5$s</div>',
			esc_attr( $box_style ),
			$img_h,
			esc_attr( $color ),
			$img,
			'' !== $label ? sprintf( '<div style="font-size:10px;line-height:%1$dpx;color:%2$s;text-align:center;">%3$s</div>', $caption, esc_attr( $color ), esc_html( $label ) ) : ''
		);
	}

	/**
	 * Fillable field block HTML.
	 *
	 * @param array   $block      Block.
	 * @param WP_Post $post       Post.
	 * @param string  $text_style Position + font CSS.
	 * @param bool    $acroform   Emit real form fields.
	 * @param array   $context Smart tag context, e.g. form_entry (default: the post).
	 * @return string
	 */
	public static function render_field( array $block, $post, $text_style, $acroform, array $context = array() ) {
		$types   = self::field_types();
		$type    = isset( $block['field_type'] ) && isset( $types[ $block['field_type'] ] ) ? $block['field_type'] : 'text';
		$name    = self::sanitize_field_name( isset( $block['field_name'] ) ? $block['field_name'] : '', 'field_' . self::sanitize_field_name( isset( $block['id'] ) ? $block['id'] : uniqid() ) );
		$label   = isset( $block['label'] ) ? trim( (string) $block['label'] ) : '';
		$options = array_values( array_filter( array_map( 'trim', explode( ',', isset( $block['options'] ) ? (string) $block['options'] : '' ) ), 'strlen' ) );
		$value   = isset( $block['content'] ) ? (string) $block['content'] : '';
		if ( '' !== $value && class_exists( 'PGFW_Smart_Tags' ) ) {
			$value = html_entity_decode( wp_strip_all_tags( PGFW_Smart_Tags::parse( $value, $context ? $context : array( 'post' => $post ) ) ), ENT_QUOTES, 'UTF-8' );
		}
		$checked = in_array( strtolower( trim( $value ) ), array( '1', 'yes', 'true', 'on', 'checked' ), true );
		$h       = isset( $block['height'] ) ? max( 1, (int) $block['height'] ) : 30;
		$label_h = ( '' !== $label && 'checkbox' !== $type ) ? 14 : 0;
		$field_h = max( 10, $h - $label_h - 2 );
		$label_html = $label_h ? '<div style="font-size:10px;line-height:14px;">' . esc_html( $label ) . '</div>' : '';

		if ( $acroform ) {
			switch ( $type ) {
				case 'textarea':
					$field = sprintf( '<textarea name="%1$s" rows="%2$d" style="width:100%%;height:%3$dpx;">%4$s</textarea>', esc_attr( $name ), max( 2, (int) floor( $field_h / 14 ) ), $field_h, esc_textarea( $value ) );
					break;
				case 'checkbox':
					$field = sprintf( '<input type="checkbox" name="%1$s" value="Yes"%2$s /> %3$s', esc_attr( $name ), $checked ? ' checked="checked"' : '', esc_html( $label ) );
					break;
				case 'select':
					$field = '<select name="' . esc_attr( $name ) . '" style="width:100%;">';
					foreach ( $options ? $options : array( '' ) as $option ) {
						$field .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $option ), $option === $value ? ' selected="selected"' : '', esc_html( $option ) );
					}
					$field .= '</select>';
					break;
				default:
					$field = sprintf( '<input type="text" name="%1$s" value="%2$s" style="width:100%%;height:%3$dpx;" />', esc_attr( $name ), esc_attr( $value ), $field_h );
			}
		} else {
			switch ( $type ) {
				case 'checkbox':
					$field = '<span style="font-family:DejaVu Sans, sans-serif;">' . ( $checked ? '&#9745;' : '&#9744;' ) . '</span> ' . esc_html( $label );
					break;
				case 'select':
					$shown = '' !== $value ? $value : ( $options ? $options[0] : '' );
					$field = sprintf( '<div style="height:%1$dpx;border:1px solid #999;padding:0 4px;overflow:hidden;">%2$s<span style="float:right;font-family:DejaVu Sans, sans-serif;">&#9662;</span></div>', $field_h, esc_html( $shown ) );
					break;
				default:
					$field = sprintf( '<div style="height:%1$dpx;border-bottom:1px solid #999;overflow:hidden;">%2$s</div>', $field_h, nl2br( esc_html( $value ) ) );
			}
		}

		return sprintf( '<div class="pgfw-form-field pgfw-form-field-%1$s" style="%2$s">%3$s%4$s</div>', esc_attr( $type ), esc_attr( $text_style ), $label_html, $field );
	}

	/**
	 * Whether the active render engine makes fillable fields.
	 *
	 * @return bool
	 */
	public static function engine_supports_acroform() {
		if ( null === self::$acroform ) {
			$supported = false;
			if ( class_exists( 'PGFW_Engines' ) ) {
				try {
					$supported = PGFW_Engines::create()->supports( 'acroform' );
				} catch ( Throwable $e ) {
					$supported = false;
				}
			}

			/**
			 * Filter whether Builder field blocks are output as fillable form fields.
			 *
			 * @param bool $supported Engine supports AcroForms.
			 */
			self::$acroform = (bool) apply_filters( 'pgfw_builder_acroform', $supported );
		}
		return self::$acroform;
	}

	/**
	 * Forget the cached engine check (engine switch, tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$acroform = null;
	}
}
