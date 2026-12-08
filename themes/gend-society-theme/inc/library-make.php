<?php
/**
 * Canvas Block Library, round 8b (2026-12-08): "make me a variant".
 *
 * Leo (Gemini on gend.me) rewrites a library template's markup to a member's request. The result goes only into that
 * member's saved blocks on their own site (POST gend-builder/v1/library/saved); the public library never changes.
 * This file holds what gend.me needs for it: the classes the template's stylesheets define (so the model restyles
 * with real classes) and the checks every generated block passes before it is saved.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classes the library stylesheets define for a family (base.css plus the family's own), for the model's prompt.
 *
 * @param string $family Family slug.
 * @return string[]
 */
function gend_builder_lib_make_classes( $family ) {
	$dir   = dirname( __DIR__, 3 ) . '/assets/runtime/tpl/';
	$found = array();
	foreach ( array( 'base', sanitize_key( (string) $family ) ) as $f ) {
		$css = is_readable( $dir . $f . '.css' ) ? (string) file_get_contents( $dir . $f . '.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local stylesheet.
		if ( preg_match_all( '/\.(gs[lb]-[a-z0-9_-]+)/', $css, $m ) ) {
			$found = array_merge( $found, $m[1] );
		}
	}
	$found = array_values( array_unique( $found ) );
	sort( $found );
	return array_slice( $found, 0, 500 );
}

/**
 * The template's own URLs (pictures, backgrounds): the only ones a generated block may use.
 *
 * @param string $html Template HTML.
 * @return string[]
 */
function gend_builder_lib_make_urls( $html ) {
	preg_match_all( '#https?://[^\s"\'()<>]+#', (string) $html, $m );
	return array_values( array_unique( $m[0] ) );
}

/**
 * Checks a generated block against the template it came from, and tidies it.
 *
 * Rules: one <section>; at most 40 KB; ordinary page elements only (no script, iframe, form, object, embed, use…);
 * no event handlers or scripted links; pictures and backgrounds only from the template's own URLs; the template's
 * content parts (data-gsb-slot) kept, none invented; it survives WordPress's HTML filter. The library marker
 * (data-gsb-tpl) is replaced by data-gsb-from, so the block is never mistaken for the template or "upgraded" over.
 *
 * @param string $html Generated HTML (model output; code fences and chatter around it are dropped).
 * @param string $base The template's HTML.
 * @return array{ok:bool,html:string,errors:string[]}
 */
function gend_builder_lib_make_check( $html, $base ) {
	$errors = array();
	$html   = (string) $html;
	$start  = stripos( $html, '<section' );
	$end    = strripos( $html, '</section>' );
	if ( false === $start || false === $end || $end < $start ) {
		return array( 'ok' => false, 'html' => '', 'errors' => array( 'The answer has no <section> block.' ) );
	}
	$html = substr( $html, $start, $end - $start + 10 );
	if ( strlen( $html ) > 40000 ) {
		return array( 'ok' => false, 'html' => '', 'errors' => array( 'The block is larger than 40 KB.' ) );
	}

	list( , $wrap, $xp ) = gend_builder_lib_dom( $html );
	$roots               = array_values( array_filter( iterator_to_array( $wrap->childNodes ), static fn( $n ) => XML_ELEMENT_NODE === $n->nodeType ) );
	if ( 1 !== count( $roots ) || 'section' !== strtolower( $roots[0]->nodeName ) ) {
		return array( 'ok' => false, 'html' => '', 'errors' => array( 'The block must be exactly one <section> element.' ) );
	}
	$root = $roots[0];

	list( , $bwrap, $bxp ) = gend_builder_lib_dom( (string) $base );
	$base_root             = gend_builder_lib_dom_first( $bwrap );
	$base_tags             = array();
	foreach ( $bxp->query( '//*', $bwrap ) as $e ) {
		$base_tags[ strtolower( $e->nodeName ) ] = true;
	}
	$allowed = array_merge(
		array_fill_keys(
			array( 'section', 'div', 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'a', 'img', 'figure', 'figcaption', 'picture', 'strong', 'em', 'b', 'i', 'small', 'mark', 'sup', 'sub', 'br', 'hr', 'blockquote', 'cite', 'q', 'abbr', 'time', 'dl', 'dt', 'dd', 'details', 'summary', 'button', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'header', 'footer', 'article', 'aside', 'nav' ),
			true
		),
		$base_tags
	);
	unset( $allowed['script'], $allowed['iframe'], $allowed['object'], $allowed['embed'], $allowed['form'], $allowed['input'], $allowed['textarea'], $allowed['select'], $allowed['use'], $allowed['foreignobject'], $allowed['style'], $allowed['link'], $allowed['meta'], $allowed['base'] );
	$urls = gend_builder_lib_make_urls( (string) $base );

	$bad_tags = array();
	foreach ( iterator_to_array( $xp->query( 'descendant-or-self::*', $root ) ) as $e ) {
		$tag = strtolower( $e->nodeName );
		if ( ! isset( $allowed[ $tag ] ) ) {
			$bad_tags[ $tag ] = true;
			continue;
		}
		foreach ( iterator_to_array( $e->attributes ) as $a ) {
			$name = strtolower( $a->nodeName );
			$val  = (string) $a->nodeValue;
			if ( 0 === strpos( $name, 'on' ) || in_array( $name, array( 'srcdoc', 'formaction', 'action', 'xlink:href' ), true ) ) {
				$errors[] = 'The attribute ' . $name . ' is not allowed.';
				continue;
			}
			if ( preg_match( '/(java|vb)script\s*:|expression\s*\(|@import|behavior\s*:|-moz-binding/i', $val ) ) {
				$errors[] = 'Scripted values are not allowed (' . $name . ').';
				continue;
			}
			if ( 'href' === $name && preg_match( '/^\s*data:/i', $val ) ) {
				$errors[] = 'Data links are not allowed.';
			}
			if ( in_array( $name, array( 'src', 'srcset', 'poster' ), true ) || 'style' === $name ) {
				preg_match_all( '#(?:url\(\s*[\'"]?)?((?:https?:)?//[^\s"\'()<>,]+|data:[^\s"\'()<>]+)#i', $val, $m );
				foreach ( $m[1] as $u ) {
					if ( ! in_array( $u, $urls, true ) ) {
						$errors[] = 'Pictures can only be the template\'s own (' . wp_html_excerpt( $u, 60, '…' ) . ').';
					}
				}
			}
		}
	}
	if ( $bad_tags ) {
		$errors[] = 'These elements are not allowed: ' . implode( ', ', array_keys( $bad_tags ) ) . '.';
	}

	// Content parts: keep the template's, invent none.
	$slots = static function ( DOMXPath $x, DOMElement $r ) {
		$out = array();
		foreach ( $x->query( 'descendant-or-self::*[@data-gsb-slot]', $r ) as $e ) {
			$out[ (string) $e->getAttribute( 'data-gsb-slot' ) ] = true;
		}
		return $out;
	};
	$had = $base_root ? $slots( $bxp, $base_root ) : array();
	$has = $slots( $xp, $root );
	if ( $extra = array_diff_key( $has, $had ) ) {
		$errors[] = 'Content parts the template does not have: ' . implode( ', ', array_keys( $extra ) ) . '.';
	}
	foreach ( array( 'title', 'item' ) as $must ) {
		if ( isset( $had[ $must ] ) && ! isset( $has[ $must ] ) ) {
			$errors[] = 'The ' . ( 'item' === $must ? 'list items' : 'heading' ) . ' (data-gsb-slot="' . $must . '") must stay.';
		}
	}

	if ( $errors ) {
		return array( 'ok' => false, 'html' => '', 'errors' => array_values( array_unique( $errors ) ) );
	}

	// Not the template any more: say where it came from instead.
	$from = $base_root ? (string) $base_root->getAttribute( 'data-gsb-tpl' ) : '';
	foreach ( iterator_to_array( $xp->query( 'descendant-or-self::*[@data-gsb-tpl]', $root ) ) as $e ) {
		$e->removeAttribute( 'data-gsb-tpl' );
	}
	if ( '' !== $from ) {
		$root->setAttribute( 'data-gsb-from', $from );
	}
	$out = gend_builder_lib_dom_inner( $wrap );

	// It must survive WordPress's HTML filter as it stands (members without unfiltered_html save through it).
	$filtered = wp_kses_post( $out );
	if ( substr_count( $filtered, '<' ) !== substr_count( $out, '<' ) || substr_count( $filtered, 'data-gsb-slot=' ) !== substr_count( $out, 'data-gsb-slot=' ) ) {
		return array( 'ok' => false, 'html' => '', 'errors' => array( 'Part of the block would be removed by WordPress\'s HTML filter.' ) );
	}
	return array( 'ok' => true, 'html' => $out, 'errors' => array() );
}
