<?php
/**
 * Writes a text watermark into the pages of an existing PDF.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works on PDFs with a classic cross-reference table, as Dompdf and mPDF write them. The changes are added as
 * an incremental update: the original bytes stay, and every page gets one more content stream that draws a
 * form with its own font and opacity. Encrypted PDFs cannot be changed.
 */
class PGFW_Pdf_Stamp {

	/**
	 * Helvetica widths of the characters 32-126 (1/1000 of the font size).
	 */
	const WIDTHS = array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584 );

	/**
	 * Add the watermark to every page.
	 *
	 * @param string $pdf   PDF bytes.
	 * @param string $text  Text.
	 * @param array  $style watermark_size, watermark_angle (clockwise degrees), watermark_color, watermark_opacity.
	 * @return string|null New PDF, null when it cannot be changed.
	 */
	public static function apply( $pdf, $text, array $style ) {
		$text = self::encode( $text );
		if ( '' === $text || ! preg_match( '/startxref\s+(\d+)\s+%%EOF\s*$/', substr( $pdf, -1024 ), $start ) ) {
			return null;
		}
		$file = self::read( $pdf, (int) $start[1] );
		if ( ! $file || false !== strpos( $file['trailer'], '/Encrypt' ) || ! preg_match( '/\/Size\s+(\d+)/', $file['trailer'], $size ) || ! preg_match( '/\/Root\s+(\d+\s+\d+\s+R)/', $file['trailer'], $root ) ) {
			return null;
		}
		$catalog = self::resolve( $pdf, $file['offsets'], $root[1] );
		$pages   = array();
		self::pages( $pdf, $file['offsets'], self::entry( $catalog, 'Pages' ), array(), $pages );
		if ( ! $pages ) {
			return null;
		}

		$next    = (int) $size[1];
		$objects = array();
		$forms   = array();
		$open    = $next++;

		$objects[ $open ] = self::stream( '', "q\n" );
		foreach ( $pages as $id => $page ) {
			$box = array_map( 'floatval', preg_split( '/[\s\[\]]+/', $page['MediaBox'], -1, PREG_SPLIT_NO_EMPTY ) );
			if ( 4 !== count( $box ) ) {
				return null;
			}
			$key = implode( ' ', $box );
			if ( ! isset( $forms[ $key ] ) ) {
				$forms[ $key ]             = $next++;
				$objects[ $forms[ $key ] ] = self::form( $box, $text, $style );
			}
			$close             = $next++;
			$objects[ $close ] = self::stream( '', "\nQ\nq /PGFWmark Do Q\n" );

			// Resources of the page (own, shared or inherited), plus the watermark form.
			$resources = self::resolve( $pdf, $file['offsets'], $page['Resources'] );
			$resources = 0 === strpos( $resources, '<<' ) ? $resources : '<< >>';
			$xobjects  = self::resolve( $pdf, $file['offsets'], self::entry( $resources, 'XObject' ) );
			$xobjects  = 0 === strpos( $xobjects, '<<' ) ? $xobjects : '<< >>';
			$resources = self::set( $resources, 'XObject', self::set( $xobjects, 'PGFWmark', $forms[ $key ] . ' 0 R' ) );

			$contents = trim( self::entry( $page['dict'], 'Contents' ) );
			if ( preg_match( '/^\d+\s+\d+\s+R$/', $contents ) ) {
				// The reference may point to an array of streams.
				$target   = self::resolve( $pdf, $file['offsets'], $contents );
				$contents = 0 === strpos( $target, '[' ) ? $target : $contents;
			}
			$contents       = trim( $contents, "[] \r\n\t" );
			$dict           = self::set( $page['dict'], 'Contents', '[' . $open . ' 0 R ' . $contents . ' ' . $close . ' 0 R]' );
			$objects[ $id ] = self::set( $dict, 'Resources', $resources );
		}

		ksort( $objects );
		$pdf     = rtrim( $pdf, "\r\n" ) . "\n";
		$offsets = '';
		foreach ( $objects as $id => $body ) {
			$offsets .= $id . " 1\n" . sprintf( '%010d 00000 n ', strlen( $pdf ) ) . "\n";
			$pdf     .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$keep = '';
		foreach ( array( 'Info', 'ID' ) as $name ) {
			$value = self::entry( $file['trailer'], $name );
			$keep .= '' !== $value ? ' /' . $name . ' ' . $value : '';
		}
		$xref = strlen( $pdf );
		return $pdf . "xref\n" . $offsets . "trailer\n<</Size " . $next . ' /Root ' . $root[1] . $keep . ' /Prev ' . $start[1] . ">>\nstartxref\n" . $xref . "\n%%EOF\n";
	}

	/**
	 * Form with the watermark text, three times on the page (as in the viewer).
	 *
	 * @param float[] $box   Page box.
	 * @param string  $text  Encoded text.
	 * @param array   $style Style.
	 * @return string Object body.
	 */
	private static function form( array $box, $text, array $style ) {
		$width  = $box[2] - $box[0];
		$height = $box[3] - $box[1];
		$size   = ( isset( $style['watermark_size'] ) ? (float) $style['watermark_size'] : 28 ) * $width / 595;
		$angle  = deg2rad( -1 * ( isset( $style['watermark_angle'] ) ? (float) $style['watermark_angle'] : -35 ) );
		$alpha  = min( 1, max( 0, isset( $style['watermark_opacity'] ) ? (float) $style['watermark_opacity'] : 0.15 ) );
		$color  = ltrim( isset( $style['watermark_color'] ) ? (string) $style['watermark_color'] : '#888888', '#' );
		$color  = 3 === strlen( $color ) ? $color[0] . $color[0] . $color[1] . $color[1] . $color[2] . $color[2] : $color;
		$rgb    = array_map( 'hexdec', str_split( preg_match( '/^[0-9a-f]{6}$/i', $color ) ? $color : '888888', 2 ) );

		$length = 0;
		foreach ( str_split( $text ) as $char ) {
			$code    = ord( $char ) - 32;
			$widths  = self::WIDTHS;
			$length += isset( $widths[ $code ] ) ? $widths[ $code ] : 556;
		}
		$half = $length * $size / 2000;
		$draw = sprintf( "/PGFWgs gs\n%.3F %.3F %.3F rg\nBT\n/PGFWf %.2F Tf\n", $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $size );
		foreach ( array( 0.2, 0.5, 0.8 ) as $top ) {
			$x     = $box[0] + $width / 2 - $half * cos( $angle );
			$y     = $box[1] + $height * ( 1 - $top ) - $half * sin( $angle );
			$draw .= sprintf( "%.4F %.4F %.4F %.4F %.2F %.2F Tm\n(%s) Tj\n", cos( $angle ), sin( $angle ), -1 * sin( $angle ), cos( $angle ), $x, $y, addcslashes( $text, '\\()' ) );
		}
		$dict = '/Type /XObject /Subtype /Form /BBox [' . implode( ' ', array_map( array( __CLASS__, 'number' ), $box ) ) . '] /Resources <</Font <</PGFWf <</Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding>>>>'
			. ' /ExtGState <</PGFWgs <</Type /ExtGState /ca ' . sprintf( '%.2F', $alpha ) . '>>>>>>';
		return self::stream( $dict, $draw . "ET\n" );
	}

	/**
	 * Number for a PDF.
	 *
	 * @param float $number Number.
	 * @return string
	 */
	private static function number( $number ) {
		return sprintf( '%.3F', $number );
	}

	/**
	 * Stream object body.
	 *
	 * @param string $dict Dictionary entries.
	 * @param string $data Data.
	 * @return string
	 */
	private static function stream( $dict, $data ) {
		return '<<' . $dict . ' /Length ' . strlen( $data ) . ">>\nstream\n" . $data . "\nendstream";
	}

	/**
	 * Text in the encoding of the standard fonts.
	 *
	 * @param string $text UTF-8 text.
	 * @return string
	 */
	private static function encode( $text ) {
		$out = '';
		foreach ( (array) preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			$byte = 1 === strlen( $char ) ? $char : mb_convert_encoding( $char, 'Windows-1252', 'UTF-8' );
			if ( '?' === $byte && '?' !== $char ) {
				$plain = remove_accents( $char );
				$byte  = preg_match( '/^[\x20-\x7e]+$/', $plain ) ? $plain : '?';
			}
			$out .= $byte;
		}
		return trim( (string) preg_replace( '/[\x00-\x1f\x7f]/', ' ', $out ) );
	}

	/**
	 * Object offsets and the newest trailer.
	 *
	 * @param string $pdf  PDF.
	 * @param int    $xref Offset of the newest cross-reference table.
	 * @return array|null offsets, trailer.
	 */
	private static function read( $pdf, $xref ) {
		$offsets = array();
		$trailer = '';
		$seen    = array();
		while ( null !== $xref ) {
			if ( isset( $seen[ $xref ] ) || 'xref' !== substr( $pdf, $xref, 4 ) ) {
				return null; // Cross-reference streams are not supported.
			}
			$seen[ $xref ] = true;
			$pos           = $xref + 4;
			while ( preg_match( '/\G\s*(\d+)[ ]+(\d+)[ ]*[\r\n]+/', $pdf, $m, 0, $pos ) ) {
				$pos += strlen( $m[0] );
				for ( $i = 0; $i < (int) $m[2]; $i++ ) {
					if ( ! preg_match( '/\G\s*(\d{10}) (\d{5}) ([nf])/', $pdf, $row, 0, $pos ) ) {
						return null;
					}
					$pos += strlen( $row[0] );
					$id   = (int) $m[1] + $i;
					if ( ! isset( $offsets[ $id ] ) ) {
						$offsets[ $id ] = 'n' === $row[3] ? (int) $row[1] : 0;
					}
				}
			}
			if ( ! preg_match( '/\G\s*trailer\s*/', $pdf, $m, 0, $pos ) ) {
				return null;
			}
			$dict    = self::value( $pdf, $pos + strlen( $m[0] ) );
			$trailer = '' === $trailer ? $dict : $trailer;
			if ( '' !== self::entry( $dict, 'XRefStm' ) ) {
				return null;
			}
			$prev = self::entry( $dict, 'Prev' );
			$xref = '' !== $prev ? (int) $prev : null;
		}
		return '' === $trailer ? null : compact( 'offsets', 'trailer' );
	}

	/**
	 * Pages of the page tree in order, with inherited values.
	 *
	 * @param string $pdf       PDF.
	 * @param array  $offsets   Object offsets.
	 * @param string $ref       Reference of a node.
	 * @param array  $inherited Resources and MediaBox of the parents.
	 * @param array  $pages     Filled: object number => dict, Resources, MediaBox.
	 * @param int    $depth     Depth.
	 * @return void
	 */
	private static function pages( $pdf, array $offsets, $ref, array $inherited, array &$pages, $depth = 0 ) {
		$node = self::resolve( $pdf, $offsets, $ref );
		if ( $depth > 30 || 0 !== strpos( $node, '<<' ) ) {
			return;
		}
		foreach ( array( 'Resources', 'MediaBox' ) as $name ) {
			$value              = self::entry( $node, $name );
			$inherited[ $name ] = '' !== $value ? $value : ( isset( $inherited[ $name ] ) ? $inherited[ $name ] : '' );
		}
		$kids = self::resolve( $pdf, $offsets, self::entry( $node, 'Kids' ) );
		if ( '' === $kids ) {
			$inherited['MediaBox'] = self::resolve( $pdf, $offsets, $inherited['MediaBox'] );
			$pages[ (int) $ref ]   = $inherited + array( 'dict' => $node );
			return;
		}
		preg_match_all( '/\d+\s+\d+\s+R/', $kids, $refs );
		foreach ( $refs[0] as $kid ) {
			self::pages( $pdf, $offsets, $kid, $inherited, $pages, $depth + 1 );
		}
	}

	/**
	 * Value of a reference ("12 0 R"), or the value itself.
	 *
	 * @param string $pdf     PDF.
	 * @param array  $offsets Object offsets.
	 * @param string $value   Value.
	 * @return string
	 */
	private static function resolve( $pdf, array $offsets, $value ) {
		if ( ! preg_match( '/^\s*(\d+)\s+\d+\s+R\s*$/', $value, $m ) ) {
			return trim( $value );
		}
		$id = (int) $m[1];
		if ( empty( $offsets[ $id ] ) || ! preg_match( '/\G\s*' . $id . '\s+\d+\s+obj\s*/', $pdf, $head, 0, $offsets[ $id ] ) ) {
			return '';
		}
		return self::value( $pdf, $offsets[ $id ] + strlen( $head[0] ) );
	}

	/**
	 * One value (dictionary, array, reference, name, number, string) at a position.
	 *
	 * @param string $data Data.
	 * @param int    $pos  Position.
	 * @return string
	 */
	private static function value( $data, $pos ) {
		if ( preg_match( '/\G\d+\s+\d+\s+R\b/', $data, $m, 0, $pos ) ) {
			return $m[0];
		}
		$start = $pos;
		$depth = 0;
		$token = '/\G(?:\s+|%[^\r\n]*|(<<|\[)|(>>|\])|\((?:[^()\\\\]|\\\\.|(\((?:[^()\\\\]|\\\\.|(?3))*\)))*\)|<[0-9A-Fa-f\s]*>|\/[^\s\/<>\[\]()%]*|[^\s\/<>\[\]()%]+)/s';
		while ( preg_match( $token, $data, $m, 0, $pos ) && '' !== $m[0] ) {
			$pos += strlen( $m[0] );
			if ( ! empty( $m[1] ) ) {
				++$depth;
			} elseif ( ! empty( $m[2] ) ) {
				--$depth;
			}
			if ( $depth <= 0 && '' !== trim( $m[0] ) ) {
				return trim( substr( $data, $start, $pos - $start ) );
			}
		}
		return '';
	}

	/**
	 * Position of an entry of a dictionary (not of the dictionaries inside it).
	 *
	 * @param string $dict Dictionary.
	 * @param string $name Entry name.
	 * @return array|null Start of the name, value.
	 */
	private static function find( $dict, $name ) {
		if ( 0 !== strpos( $dict, '<<' ) ) {
			return null;
		}
		$pos = 2;
		while ( preg_match( '/\G\s*(\/[^\s\/<>\[\]()%]*)\s*/', $dict, $m, 0, $pos ) ) {
			$value = self::value( $dict, $pos + strlen( $m[0] ) );
			$end   = $pos + strlen( $m[0] ) + strlen( $value );
			if ( '/' . $name === $m[1] ) {
				return array( $pos, $end, $value );
			}
			$pos = $end;
		}
		return null;
	}

	/**
	 * Value of a dictionary entry ('' when missing).
	 *
	 * @param string $dict Dictionary.
	 * @param string $name Entry name.
	 * @return string
	 */
	private static function entry( $dict, $name ) {
		$found = self::find( $dict, $name );
		return $found ? $found[2] : '';
	}

	/**
	 * Dictionary with an entry replaced or added.
	 *
	 * @param string $dict  Dictionary.
	 * @param string $name  Entry name.
	 * @param string $value Value.
	 * @return string
	 */
	private static function set( $dict, $name, $value ) {
		$found = self::find( $dict, $name );
		if ( $found ) {
			$dict = substr( $dict, 0, $found[0] ) . substr( $dict, $found[1] );
		}
		return '<</' . $name . ' ' . $value . ' ' . ltrim( substr( $dict, 2 ) );
	}
}
