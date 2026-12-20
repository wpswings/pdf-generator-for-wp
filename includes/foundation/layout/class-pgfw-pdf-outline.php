<?php
/**
 * Adds bookmarks (the PDF outline) to a finished PDF as an incremental update.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/layout
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dompdf cannot write bookmarks, so they are appended after output: new outline objects, an updated catalog
 * and a new cross-reference section. The original bytes are kept unchanged.
 */
class PGFW_PDF_Outline {

	/**
	 * Append bookmarks.
	 *
	 * @param string $pdf   PDF bytes.
	 * @param array  $items Bookmarks in document order: title, level (1-6), page (1-based), y (points from the page bottom).
	 * @return string PDF bytes (unchanged when the PDF cannot be updated, e.g. encrypted).
	 */
	public static function append( $pdf, array $items ) {
		if ( ! $items || ! preg_match( '/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf, $startxref ) ) {
			return $pdf;
		}
		$trailer = (string) substr( $pdf, (int) strrpos( $pdf, 'trailer' ) );
		if ( false !== strpos( $trailer, '/Encrypt' ) || ! preg_match( '/\/Size (\d+)/', $trailer, $size ) || ! preg_match( '/\/Root (\d+) 0 R/', $trailer, $root ) ) {
			return $pdf;
		}
		$catalog = self::object( $pdf, (int) $root[1] );
		$pages   = null === $catalog || ! preg_match( '/\/Pages (\d+) 0 R/', $catalog, $m ) ? null : self::object( $pdf, (int) $m[1] );
		if ( null === $pages || ! preg_match( '/\/Kids\s*\[([^\]]*)\]/', $pages, $kids ) ) {
			return $pdf;
		}
		preg_match_all( '/(\d+) 0 R/', $kids[1], $refs );
		$page_ids = array_map( 'intval', $refs[1] );

		$next  = (int) $size[1];
		$root_id = $next++;
		$nodes = array();
		$stack = array();
		foreach ( $items as $item ) {
			$page = isset( $item['page'] ) ? (int) $item['page'] : 0;
			if ( ! isset( $page_ids[ $page - 1 ] ) || '' === trim( (string) $item['title'] ) ) {
				continue;
			}
			$level = min( 6, max( 1, (int) $item['level'] ) );
			while ( $stack && $nodes[ end( $stack ) ]['level'] >= $level ) {
				array_pop( $stack );
			}
			$id           = $next++;
			$nodes[ $id ] = array(
				'title'  => (string) $item['title'],
				'level'  => $level,
				'page'   => $page_ids[ $page - 1 ],
				'y'      => isset( $item['y'] ) ? max( 0, (float) $item['y'] ) : 0,
				'parent' => $stack ? end( $stack ) : $root_id,
				'kids'   => array(),
			);
			if ( $stack ) {
				$nodes[ end( $stack ) ]['kids'][] = $id;
			}
			$stack[] = $id;
		}
		$top = array_keys(
			array_filter(
				$nodes,
				function ( $node ) use ( $root_id ) {
					return $root_id === $node['parent'];
				}
			)
		);
		if ( ! $top ) {
			return $pdf;
		}
		$objects = array();
		$link    = function ( array $ids, $i ) {
			$out = '';
			if ( $i > 0 ) {
				$out .= ' /Prev ' . $ids[ $i - 1 ] . ' 0 R';
			}
			if ( isset( $ids[ $i + 1 ] ) ) {
				$out .= ' /Next ' . $ids[ $i + 1 ] . ' 0 R';
			}
			return $out;
		};
		$siblings = array( $root_id => $top );
		foreach ( $nodes as $id => $node ) {
			$siblings[ $id ] = $node['kids'];
		}
		foreach ( $nodes as $id => $node ) {
			$group = $siblings[ $node['parent'] ];
			$dict  = '<</Title ' . self::text( $node['title'] ) . ' /Parent ' . $node['parent'] . ' 0 R' . $link( $group, array_search( $id, $group, true ) );
			if ( $node['kids'] ) {
				$dict .= ' /First ' . $node['kids'][0] . ' 0 R /Last ' . end( $node['kids'] ) . ' 0 R /Count ' . count( $node['kids'] );
			}
			$objects[ $id ] = $dict . sprintf( ' /Dest [%d 0 R /XYZ 0 %.2F null]>>', $node['page'], $node['y'] );
		}
		$objects[ $root_id ] = '<</Type /Outlines /First ' . $top[0] . ' 0 R /Last ' . end( $top ) . ' 0 R /Count ' . count( $top ) . '>>';

		$catalog                   = preg_replace( array( '/\/Outlines \d+ 0 R/', '/\/PageMode \/\w+/' ), '', $catalog );
		$pos                       = strrpos( $catalog, '>>' );
		$objects[ (int) $root[1] ] = substr( $catalog, 0, $pos ) . ' /Outlines ' . $root_id . ' 0 R /PageMode /UseOutlines >>';
		ksort( $objects );

		$pdf     = rtrim( $pdf, "\r\n" ) . "\n";
		$update  = '';
		$offsets = array();
		foreach ( $objects as $id => $body ) {
			$offsets[ $id ] = strlen( $pdf ) + strlen( $update );
			$update        .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref    = strlen( $pdf ) + strlen( $update );
		$update .= "xref\n";
		foreach ( $offsets as $id => $offset ) {
			$update .= $id . " 1\n" . sprintf( '%010d 00000 n ', $offset ) . "\n";
		}
		$keep = '';
		foreach ( array( '/Info \d+ 0 R', '/ID\s*\[[^\]]*\]' ) as $key ) {
			if ( preg_match( '#' . $key . '#', $trailer, $m ) ) {
				$keep .= ' ' . $m[0];
			}
		}
		return $pdf . $update . 'trailer' . "\n" . '<</Size ' . $next . ' /Root ' . $root[1] . ' 0 R' . $keep . ' /Prev ' . $startxref[1] . ">>\nstartxref\n" . $xref . "\n%%EOF\n";
	}

	/**
	 * Body of a dictionary object ("<< … >>"), or null.
	 *
	 * @param string $pdf PDF.
	 * @param int    $id  Object number.
	 * @return string|null
	 */
	public static function object( $pdf, $id ) {
		if ( ! preg_match_all( '/(?:^|[\r\n])' . (int) $id . ' 0 obj\s*(.*?)\s*endobj/s', $pdf, $m ) ) {
			return null;
		}
		$body = end( $m[1] );
		return 0 === strpos( $body, '<<' ) && false === strpos( $body, 'stream' ) ? $body : null;
	}

	/**
	 * PDF text string (UTF-16BE hex).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function text( $text ) {
		return '<FEFF' . strtoupper( bin2hex( mb_convert_encoding( $text, 'UTF-16BE', 'UTF-8' ) ) ) . '>';
	}
}
