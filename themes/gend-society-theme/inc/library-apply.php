<?php
/**
 * Canvas Block Library, round 4: template settings and content on the server.
 *
 * The canvas editor (builder.js tplRead / tplWrite) and the showcase posts (gcb-show.js) change a template's look in the
 * browser. Leo works on stored page content, so the same rules are applied here: a settings field names a target
 * (CSS variable, style property, attribute, class prefix, text, link or picture) inside the block and only
 * schema-listed values are written. Content (headline, words, buttons, picture, list items) goes into the template's
 * slots. Template blocks are found in stored content by their data-gsb-tpl marker.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* --------------------------------------------------------------------------------------------
 * HTML fragments.
 * ------------------------------------------------------------------------------------------ */

/**
 * Parses an HTML fragment.
 *
 * @param string $html Fragment.
 * @return array [DOMDocument, DOMElement wrapper, DOMXPath]
 */
function gend_builder_lib_dom( $html ) {
	$doc  = new DOMDocument( '1.0', 'UTF-8' );
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="UTF-8"?><html><body><div id="gsb-apply-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$xp   = new DOMXPath( $doc );
	$wrap = $xp->query( '//div[@id="gsb-apply-root"]' )->item( 0 );
	return array( $doc, $wrap, $xp );
}

/**
 * Inner HTML of a node.
 *
 * @param DOMNode $node Node.
 * @return string
 */
function gend_builder_lib_dom_inner( DOMNode $node ) {
	$out = '';
	foreach ( $node->childNodes as $c ) {
		$out .= $node->ownerDocument->saveHTML( $c );
	}
	return $out;
}

/**
 * The first element child of the wrapper (the template's root).
 *
 * @param DOMElement $wrap Wrapper.
 * @return DOMElement|null
 */
function gend_builder_lib_dom_first( DOMElement $wrap ) {
	foreach ( $wrap->childNodes as $c ) {
		if ( XML_ELEMENT_NODE === $c->nodeType ) {
			return $c;
		}
	}
	return null;
}

/* --------------------------------------------------------------------------------------------
 * Selectors: the small CSS subset the schemas use (classes, attributes, tag names, descendant and child
 * combinators, comma lists, :root) as XPath.
 * ------------------------------------------------------------------------------------------ */

/**
 * One compound selector (tag, .class, [attr], [attr="value"]) as an XPath step test, or null.
 *
 * @param string $c Compound selector.
 * @return string|null
 */
function gend_builder_lib_xp_compound( $c ) {
	if ( ! preg_match( '/^([a-z][a-z0-9-]*|\*)?((?:\.[A-Za-z0-9_-]+|\[[^\]]+\])*)$/', $c, $m ) || '' === $c ) {
		return null;
	}
	$step = ( isset( $m[1] ) && '' !== $m[1] ) ? strtolower( $m[1] ) : '*';
	if ( ! empty( $m[2] ) ) {
		preg_match_all( '/\.([A-Za-z0-9_-]+)|\[([A-Za-z0-9_:-]+)(?:=(?:"([^"]*)"|\'([^\']*)\'|([^\]]*)))?\]/', $m[2], $all, PREG_SET_ORDER );
		foreach ( $all as $p ) {
			if ( isset( $p[1] ) && '' !== $p[1] ) {
				$step .= "[contains(concat(' ', normalize-space(@class), ' '), ' " . $p[1] . " ')]";
				continue;
			}
			$attr = $p[2];
			if ( count( $p ) <= 3 ) {
				$step .= '[@' . $attr . ']';
				continue;
			}
			$val = isset( $p[3] ) && '' !== $p[3] ? $p[3] : ( isset( $p[4] ) && '' !== $p[4] ? $p[4] : ( isset( $p[5] ) ? $p[5] : '' ) );
			if ( false !== strpos( $val, "'" ) ) {
				return null;
			}
			$step .= '[@' . $attr . "='" . $val . "']";
		}
	}
	return $step;
}

/**
 * A selector list as XPath relative to a context element (its descendants). '' when unsupported.
 *
 * @param string $sel Selector.
 * @return array{xpath:string,self:string} self = XPath test for the context element itself ('' when not simple).
 */
function gend_builder_lib_xp( $sel ) {
	$paths = array();
	$selfs = array();
	foreach ( explode( ',', (string) $sel ) as $one ) {
		$one = trim( $one );
		if ( '' === $one ) {
			continue;
		}
		$tokens = preg_split( '/\s*(>)\s*|\s+/', $one, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$path   = '';
		$axis   = 'descendant::';
		$single = 1 === count( $tokens );
		foreach ( $tokens as $t ) {
			if ( '>' === $t ) {
				$axis = 'child::';
				continue;
			}
			$step = gend_builder_lib_xp_compound( $t );
			if ( null === $step ) {
				return array( 'xpath' => '', 'self' => '' );
			}
			$path .= ( '' === $path ? '' : '/' ) . $axis . $step;
			$axis  = 'descendant::';
		}
		$paths[] = $path;
		if ( $single ) {
			$selfs[] = 'self::' . gend_builder_lib_xp_compound( $tokens[0] );
		}
	}
	return array( 'xpath' => implode( ' | ', $paths ), 'self' => implode( ' | ', $selfs ) );
}

/**
 * Elements a field target points at (same rule as the canvas: no selector or :root = the block itself; the block is
 * included when it matches).
 *
 * @param DOMXPath   $xp   XPath.
 * @param DOMElement $root Template root.
 * @param array      $t    Target.
 * @return DOMElement[]
 */
function gend_builder_lib_targets( DOMXPath $xp, DOMElement $root, array $t ) {
	$sel = isset( $t['sel'] ) && is_string( $t['sel'] ) ? $t['sel'] : '';
	if ( '' === $sel ) {
		foreach ( array( 'text', 'href', 'src' ) as $k ) {
			if ( isset( $t[ $k ] ) && is_string( $t[ $k ] ) && '' !== $t[ $k ] ) {
				$sel = $t[ $k ];
				break;
			}
		}
	}
	if ( '' === $sel || ':root' === $sel ) {
		return array( $root );
	}
	$q = gend_builder_lib_xp( $sel );
	if ( '' === $q['xpath'] ) {
		return array();
	}
	$out = array();
	if ( '' !== $q['self'] && $xp->query( $q['self'], $root )->length ) {
		$out[] = $root;
	}
	foreach ( $xp->query( $q['xpath'], $root ) as $e ) {
		$out[] = $e;
	}
	return $out;
}

/* --------------------------------------------------------------------------------------------
 * Inline style declarations.
 * ------------------------------------------------------------------------------------------ */

/**
 * Splits a style attribute into [prop => value] (keeps order; semicolons inside brackets or quotes are kept).
 *
 * @param string $style Style.
 * @return array
 */
function gend_builder_lib_style_parse( $style ) {
	$out   = array();
	$buf   = '';
	$depth = 0;
	$quote = '';
	$len   = strlen( (string) $style );
	for ( $i = 0; $i <= $len; $i++ ) {
		$ch = $i < $len ? $style[ $i ] : ';';
		if ( '' !== $quote ) {
			$buf .= $ch;
			if ( $ch === $quote ) {
				$quote = '';
			}
			continue;
		}
		if ( '"' === $ch || "'" === $ch ) {
			$quote = $ch;
		} elseif ( '(' === $ch ) {
			++$depth;
		} elseif ( ')' === $ch ) {
			$depth = max( 0, $depth - 1 );
		} elseif ( ';' === $ch && 0 === $depth ) {
			$pos = strpos( $buf, ':' );
			if ( false !== $pos ) {
				$prop = strtolower( trim( substr( $buf, 0, $pos ) ) );
				$val  = trim( substr( $buf, $pos + 1 ) );
				if ( '' !== $prop ) {
					$out[ $prop ] = $val;
				}
			}
			$buf = '';
			continue;
		}
		$buf .= $ch;
	}
	return $out;
}

/**
 * Reads one style property of an element.
 *
 * @param DOMElement $e    Element.
 * @param string     $prop Property.
 * @return string
 */
function gend_builder_lib_style_get( DOMElement $e, $prop ) {
	$s = gend_builder_lib_style_parse( $e->getAttribute( 'style' ) );
	return isset( $s[ strtolower( $prop ) ] ) ? $s[ strtolower( $prop ) ] : '';
}

/**
 * Sets ('' removes) one style property of an element.
 *
 * @param DOMElement $e    Element.
 * @param string     $prop Property.
 * @param string     $val  Value.
 */
function gend_builder_lib_style_set( DOMElement $e, $prop, $val ) {
	$s    = gend_builder_lib_style_parse( $e->getAttribute( 'style' ) );
	$prop = strtolower( $prop );
	if ( '' === $val ) {
		unset( $s[ $prop ] );
	} else {
		$s[ $prop ] = $val;
	}
	$parts = array();
	foreach ( $s as $k => $v ) {
		$parts[] = $k . ': ' . $v;
	}
	if ( $parts ) {
		$e->setAttribute( 'style', implode( '; ', $parts ) . ';' );
	} elseif ( $e->hasAttribute( 'style' ) ) {
		$e->setAttribute( 'style', '' );
	}
}

/* --------------------------------------------------------------------------------------------
 * Settings.
 * ------------------------------------------------------------------------------------------ */

/** Field types a setting can be changed through (content types go through the content fill). */
function gend_builder_lib_setting_types() {
	return array( 'select', 'seg', 'segmented', 'range', 'toggle', 'color' );
}

/**
 * A field's options as [[value, label], …].
 *
 * @param array $f Field.
 * @return array
 */
function gend_builder_lib_field_options( array $f ) {
	$out = array();
	foreach ( isset( $f['options'] ) && is_array( $f['options'] ) ? $f['options'] : array() as $o ) {
		$out[] = is_array( $o ) ? array( (string) $o[0], (string) ( isset( $o[1] ) ? $o[1] : $o[0] ) ) : array( (string) $o, (string) $o );
	}
	return $out;
}

/**
 * Reads a field's current value from the block (same rules as builder tplRead).
 *
 * @param DOMXPath   $xp   XPath.
 * @param DOMElement $root Template root.
 * @param array      $f    Field.
 * @return string
 */
function gend_builder_lib_field_read( DOMXPath $xp, DOMElement $root, array $f ) {
	$t   = isset( $f['target'] ) && is_array( $f['target'] ) ? $f['target'] : array();
	$els = gend_builder_lib_targets( $xp, $root, $t );
	if ( ! $els ) {
		return '';
	}
	$e0 = $els[0];
	if ( ! empty( $t['var'] ) ) {
		return gend_builder_lib_style_get( $root, $t['var'] );
	}
	if ( ! empty( $t['prop'] ) ) {
		return gend_builder_lib_style_get( $e0, $t['prop'] );
	}
	if ( ! empty( $t['props'] ) && is_array( $t['props'] ) ) {
		return gend_builder_lib_style_get( $e0, $t['props'][0] );
	}
	if ( ! empty( $t['attr'] ) ) {
		return $e0->getAttribute( $t['attr'] );
	}
	if ( ! empty( $t['class']['prefix'] ) ) {
		return preg_match( '/(?:^|\s)' . preg_quote( $t['class']['prefix'], '/' ) . '([\w-]+)/', $e0->getAttribute( 'class' ), $m ) ? $m[1] : '';
	}
	if ( ! empty( $t['href'] ) ) {
		$a = 'a' === $e0->nodeName ? $e0 : $xp->query( 'descendant::a', $e0 )->item( 0 );
		return $a ? $a->getAttribute( 'href' ) : '';
	}
	if ( ! empty( $t['src'] ) ) {
		$img = 'img' === $e0->nodeName ? $e0 : $xp->query( 'descendant::img', $e0 )->item( 0 );
		return $img ? $img->getAttribute( 'src' ) : '';
	}
	if ( ! empty( $t['text'] ) ) {
		return trim( preg_replace( '/\s+/u', ' ', $e0->textContent ) );
	}
	return '';
}

/**
 * Checks a requested value against the field. Returns the value to write, or a WP_Error.
 *
 * @param array $f Field.
 * @param mixed $v Requested value.
 * @return string|bool|WP_Error
 */
function gend_builder_lib_field_value( array $f, $v ) {
	$type = isset( $f['type'] ) ? (string) $f['type'] : '';
	if ( in_array( $type, array( 'select', 'seg', 'segmented' ), true ) ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		foreach ( gend_builder_lib_field_options( $f ) as $o ) {
			if ( $o[0] === $v || 0 === strcasecmp( $o[1], $v ) ) {
				return $o[0];
			}
		}
		return new WP_Error( 'gsb_value', sprintf( 'choose one of: %s', implode( ', ', array_map( static fn( $o ) => '' === $o[0] ? '"" (' . $o[1] . ')' : $o[0] . ' (' . $o[1] . ')', gend_builder_lib_field_options( $f ) ) ) ) );
	}
	if ( 'range' === $type ) {
		if ( ! is_numeric( $v ) ) {
			return new WP_Error( 'gsb_value', 'a number' );
		}
		$n   = (float) $v;
		$min = isset( $f['min'] ) ? (float) $f['min'] : $n;
		$max = isset( $f['max'] ) ? (float) $f['max'] : $n;
		$n   = max( $min, min( $max, $n ) );
		return rtrim( rtrim( number_format( $n, 3, '.', '' ), '0' ), '.' );
	}
	if ( 'toggle' === $type ) {
		return in_array( $v, array( true, 1, '1', 'yes', 'on', 'true' ), true );
	}
	if ( 'color' === $type ) {
		$v = trim( is_scalar( $v ) ? (string) $v : '' );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $v ) || preg_match( '/^var\(--wp--preset--color--[a-z0-9-]+\)$/', $v ) ) {
			return $v;
		}
		if ( preg_match( '/^[a-z0-9-]+$/', $v ) ) {
			return 'var(--wp--preset--color--' . $v . ')'; // a palette slug
		}
		return new WP_Error( 'gsb_value', 'a palette colour slug (brand-primary, contrast…), var(--wp--preset--color--slug) or a hex colour' );
	}
	return new WP_Error( 'gsb_value', 'this setting is changed through the content' );
}

/**
 * Writes a checked value to the block (same rules as builder tplWrite).
 *
 * @param DOMXPath   $xp   XPath.
 * @param DOMElement $root Template root.
 * @param array      $f    Field.
 * @param mixed      $v    Value from gend_builder_lib_field_value().
 */
function gend_builder_lib_field_write( DOMXPath $xp, DOMElement $root, array $f, $v ) {
	$t    = isset( $f['target'] ) && is_array( $f['target'] ) ? $f['target'] : array();
	$els  = gend_builder_lib_targets( $xp, $root, $t );
	$unit = isset( $f['unit'] ) ? (string) $f['unit'] : '';
	$val  = ( '' === $v || null === $v || is_bool( $v ) ) ? '' : (string) $v; // toggles use $v itself
	if ( '' !== $val && '' !== $unit && preg_match( '/^-?\d/', $val ) && ! preg_match( '/[a-z%]$/i', $val ) ) {
		$val .= $unit;
	}
	if ( isset( $f['map'] ) && 'cols' === $f['map'] ) {
		$n   = (int) $val;
		$val = $n > 0 ? 'repeat(' . $n . ', minmax(0, 1fr))' : '';
	}
	if ( ! empty( $t['var'] ) ) {
		gend_builder_lib_style_set( $root, $t['var'], $val );
		return;
	}
	if ( ! empty( $t['prop'] ) || ( ! empty( $t['props'] ) && is_array( $t['props'] ) ) ) {
		foreach ( ! empty( $t['props'] ) ? $t['props'] : array( $t['prop'] ) as $p ) {
			foreach ( $els as $e ) {
				gend_builder_lib_style_set( $e, $p, $val );
			}
		}
		return;
	}
	if ( ! empty( $t['attr'] ) ) {
		$on  = array_key_exists( 'on', $t ) ? $t['on'] : 'yes';
		$off = array_key_exists( 'off', $t ) ? $t['off'] : 'no';
		foreach ( $els as $e ) {
			if ( isset( $f['type'] ) && 'toggle' === $f['type'] ) {
				if ( $v ) {
					$e->setAttribute( $t['attr'], (string) $on );
				} elseif ( null === $off || '' === $off ) {
					$e->removeAttribute( $t['attr'] );
				} else {
					$e->setAttribute( $t['attr'], (string) $off );
				}
			} elseif ( '' === $val ) {
				$e->removeAttribute( $t['attr'] );
			} else {
				$e->setAttribute( $t['attr'], $val );
			}
		}
		return;
	}
	if ( ! empty( $t['class']['prefix'] ) ) {
		$pre = (string) $t['class']['prefix'];
		foreach ( $els as $e ) {
			$c = trim( preg_replace( '/\s+/', ' ', preg_replace( '/(^|\s)' . preg_quote( $pre, '/' ) . '[\w-]+/', '$1', $e->getAttribute( 'class' ) ) ) );
			$e->setAttribute( 'class', trim( $c . ( '' !== $val ? ' ' . $pre . $val : '' ) ) );
		}
	}
}

/**
 * Applies settings to one template block.
 *
 * @param DOMXPath   $xp       XPath.
 * @param DOMElement $root     Template root.
 * @param array      $schema   Merged schema.
 * @param array      $settings id => value.
 * @return array{applied:array,rejected:array}
 */
function gend_builder_lib_apply_settings( DOMXPath $xp, DOMElement $root, array $schema, array $settings ) {
	$fields = array();
	foreach ( isset( $schema['fields'] ) ? (array) $schema['fields'] : array() as $f ) {
		if ( is_array( $f ) && ! empty( $f['id'] ) ) {
			$fields[ (string) $f['id'] ] = $f;
		}
	}
	$applied  = array();
	$rejected = array();
	foreach ( $settings as $id => $v ) {
		$id = (string) $id;
		if ( ! isset( $fields[ $id ] ) || ! in_array( (string) ( $fields[ $id ]['type'] ?? '' ), gend_builder_lib_setting_types(), true ) ) {
			$rejected[ $id ] = 'no such setting on this template';
			continue;
		}
		if ( ! gend_builder_lib_targets( $xp, $root, isset( $fields[ $id ]['target'] ) ? (array) $fields[ $id ]['target'] : array() ) ) {
			$rejected[ $id ] = 'this template has nothing for it to change';
			continue;
		}
		$val = gend_builder_lib_field_value( $fields[ $id ], $v );
		if ( is_wp_error( $val ) ) {
			$rejected[ $id ] = $val->get_error_message();
			continue;
		}
		// An attribute the setting's own selector looks for cannot be removed: the setting would lose its element.
		$t = (array) ( $fields[ $id ]['target'] ?? array() );
		if ( '' === $val && ! empty( $t['attr'] ) && isset( $t['sel'] ) && false !== strpos( (string) $t['sel'], '[' . $t['attr'] ) ) {
			$rejected[ $id ] = 'it cannot be switched off here, only changed to another choice';
			continue;
		}
		gend_builder_lib_field_write( $xp, $root, $fields[ $id ], $val );
		$applied[ $id ] = $val;
	}
	return array(
		'applied'  => $applied,
		'rejected' => $rejected,
	);
}

/* --------------------------------------------------------------------------------------------
 * Content: slots and list items.
 * ------------------------------------------------------------------------------------------ */

/**
 * Elements holding words of their own, in order (a text slot's own text, an item's heading, answer, label…).
 *
 * @param DOMElement $el Element.
 * @return DOMElement[]
 */
function gend_builder_lib_text_leaves( DOMElement $el ) {
	$out  = array();
	$walk = static function ( DOMElement $n ) use ( &$walk, &$out ) {
		$own = false;
		foreach ( $n->childNodes as $c ) {
			if ( XML_TEXT_NODE === $c->nodeType && '' !== trim( $c->nodeValue ) ) {
				$own = true;
			}
		}
		if ( $own ) {
			$out[] = $n;
			return;
		}
		foreach ( $n->childNodes as $c ) {
			if ( XML_ELEMENT_NODE === $c->nodeType && ! in_array( $c->nodeName, array( 'script', 'style', 'svg' ), true ) ) {
				$walk( $c );
			}
		}
	};
	$walk( $el );
	return $out;
}

/**
 * Replaces the words of an element, keeping its icons (child elements without words).
 *
 * @param DOMElement $el   Element.
 * @param string     $text Plain text.
 */
function gend_builder_lib_set_text( DOMElement $el, $text ) {
	$text   = trim( wp_kses( (string) $text, array( 'em' => array(), 'strong' => array() ) ) );
	$lead   = array(); // icons and tags before the words
	$trail  = array(); // after them
	$words  = false;
	foreach ( iterator_to_array( $el->childNodes ) as $c ) {
		if ( XML_ELEMENT_NODE === $c->nodeType && gend_builder_lib_is_deco( $c ) ) {
			if ( $words ) {
				$trail[] = $c;
			} else {
				$lead[] = $c;
			}
		} elseif ( '' !== trim( $c->textContent ) ) {
			$words = true;
		}
		$el->removeChild( $c );
	}
	foreach ( $lead as $k ) {
		$el->appendChild( $k );
	}
	// Words, with <em> / <strong> highlights (titles use <em> for their accent word).
	foreach ( preg_split( '#(<(?:em|strong)>.*?</(?:em|strong)>)#s', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $part ) {
		if ( preg_match( '#^<(em|strong)>(.*)</\1>$#s', $part, $m ) ) {
			$el->appendChild( $el->ownerDocument->createElement( $m[1] ) )->appendChild( $el->ownerDocument->createTextNode( html_entity_decode( strip_tags( $m[2] ), ENT_QUOTES, 'UTF-8' ) ) );
		} else {
			$el->appendChild( $el->ownerDocument->createTextNode( html_entity_decode( strip_tags( $part ), ENT_QUOTES, 'UTF-8' ) ) );
		}
	}
	foreach ( $trail as $k ) {
		$el->appendChild( $k );
	}
}

/**
 * Parts of a slot that are not its words: icons (no words) and the templates' tags and dots.
 *
 * @param DOMElement $c Element.
 * @return bool
 */
function gend_builder_lib_is_deco( DOMElement $c ) {
	return '' === trim( $c->textContent ) || (bool) preg_match( '/(?:^|\s)gsl-(?:tag|dot|ic)(?:\s|$)/', $c->getAttribute( 'class' ) );
}

/**
 * A slot's words as Leo sees them: highlights kept as <em> / <strong>, tags and icons left out.
 *
 * @param DOMElement $el Element.
 * @return string
 */
function gend_builder_lib_text_of( DOMElement $el ) {
	$out = '';
	foreach ( $el->childNodes as $c ) {
		if ( XML_TEXT_NODE === $c->nodeType ) {
			$out .= $c->nodeValue;
		} elseif ( XML_ELEMENT_NODE === $c->nodeType && ! gend_builder_lib_is_deco( $c ) ) {
			$inner = gend_builder_lib_text_of( $c );
			$out  .= in_array( $c->nodeName, array( 'em', 'strong' ), true ) ? '<' . $c->nodeName . '>' . $inner . '</' . $c->nodeName . '>' : $inner;
		}
	}
	return trim( preg_replace( '/\s+/u', ' ', $out ) );
}

/**
 * Sets a button or link: label and/or address.
 *
 * @param DOMXPath   $xp  XPath.
 * @param DOMElement $el  Slot element.
 * @param mixed      $val String label or {label, href}.
 */
function gend_builder_lib_set_link( DOMXPath $xp, DOMElement $el, $val ) {
	$label = is_array( $val ) ? (string) ( $val['label'] ?? '' ) : (string) $val;
	$href  = is_array( $val ) ? (string) ( $val['href'] ?? '' ) : '';
	$a     = 'a' === $el->nodeName ? $el : $xp->query( 'descendant::a', $el )->item( 0 );
	if ( '' !== $href && $a ) {
		$url = esc_url_raw( $href );
		if ( '' !== $url || '#' === $href ) {
			$a->setAttribute( 'href', '' !== $url ? $url : '#' );
		}
	}
	if ( '' !== trim( $label ) ) {
		$target = $a ? $a : $el;
		$leaves = gend_builder_lib_text_leaves( $target );
		// The first words of the button change; a second line (an app store badge's small line) is kept.
		gend_builder_lib_set_text( $leaves ? $leaves[0] : $target, $label );
	}
}

/**
 * Sets a picture: {src, alt} or a URL.
 *
 * @param DOMXPath   $xp  XPath.
 * @param DOMElement $el  Slot element.
 * @param mixed      $val Picture.
 * @return bool Whether an <img> took it.
 */
function gend_builder_lib_set_image( DOMXPath $xp, DOMElement $el, $val ) {
	$src = is_array( $val ) ? (string) ( $val['src'] ?? '' ) : (string) $val;
	$alt = is_array( $val ) ? (string) ( $val['alt'] ?? '' ) : '';
	$img = 'img' === $el->nodeName ? $el : $xp->query( 'descendant::img', $el )->item( 0 );
	$url = esc_url_raw( $src );
	if ( ! $img || '' === $url ) {
		return false;
	}
	$img->setAttribute( 'src', $url );
	$img->removeAttribute( 'srcset' );
	if ( '' !== $alt || is_array( $val ) ) {
		$img->setAttribute( 'alt', wp_strip_all_tags( $alt ) );
	}
	return true;
}

/**
 * Fills one list item: a list of words (in the order the item shows them) or {texts, link, image}.
 *
 * @param DOMXPath   $xp   XPath.
 * @param DOMElement $item Item element.
 * @param mixed      $val  Item content.
 */
function gend_builder_lib_fill_item( DOMXPath $xp, DOMElement $item, $val ) {
	if ( is_string( $val ) ) {
		$val = array( $val );
	}
	$texts = isset( $val['texts'] ) ? (array) $val['texts'] : ( array_is_list( (array) $val ) ? (array) $val : array() );
	$leaves = array_values( array_filter( gend_builder_lib_text_leaves( $item ), static fn( $l ) => ! $xp->query( 'ancestor-or-self::a', $l )->length || ! isset( $val['link'] ) ) );
	foreach ( array_values( $texts ) as $i => $t ) {
		if ( isset( $leaves[ $i ] ) && is_scalar( $t ) && '' !== trim( (string) $t ) ) {
			gend_builder_lib_set_text( $leaves[ $i ], (string) $t );
		}
	}
	if ( isset( $val['link'] ) ) {
		$a = $xp->query( 'descendant-or-self::a', $item )->item( 0 );
		if ( $a ) {
			gend_builder_lib_set_link( $xp, $a, $val['link'] );
		}
	}
	if ( isset( $val['image'] ) ) {
		gend_builder_lib_set_image( $xp, $item, $val['image'] );
	}
}

/**
 * Fills the template's slots: title, eyebrow, body, note (words), cta/cta2/cta3 (label or {label, href}),
 * media ({src, alt}) and items (a list; each item is a list of its words in order, or {texts, link, image}).
 *
 * @param DOMXPath   $xp      XPath.
 * @param DOMElement $root    Template root.
 * @param array      $schema  Merged schema (repeater min / max).
 * @param array      $content Content.
 * @return array{filled:array,skipped:array}
 */
function gend_builder_lib_fill( DOMXPath $xp, DOMElement $root, array $schema, array $content ) {
	$filled  = array();
	$skipped = array();
	// A top-level slot is one outside the list items (a pricing plan or a quote card has its own title and button).
	$slot    = static fn( $name ) => iterator_to_array( $xp->query( "descendant-or-self::*[@data-gsb-slot='" . $name . "']" . ( 'item' === $name ? '' : "[not(ancestor::*[@data-gsb-slot='item'])]" ), $root ) );
	foreach ( $content as $key => $val ) {
		$key = (string) $key;
		if ( 'items' === $key ) {
			continue;
		}
		if ( ! preg_match( '/^[a-z0-9]+$/', $key ) ) {
			$skipped[ $key ] = 'unknown part';
			continue;
		}
		$els = $slot( $key );
		if ( ! $els ) {
			$skipped[ $key ] = 'this template has no ' . $key;
			continue;
		}
		if ( 0 === strpos( $key, 'cta' ) ) {
			gend_builder_lib_set_link( $xp, $els[0], $val );
		} elseif ( 'media' === $key ) {
			if ( ! gend_builder_lib_set_image( $xp, $els[0], $val ) ) {
				$skipped[ $key ] = 'this template draws its picture itself (change it with the Picture setting)';
				continue;
			}
		} else {
			$leaves = gend_builder_lib_text_leaves( $els[0] );
			gend_builder_lib_set_text( $leaves ? $leaves[0] : $els[0], is_scalar( $val ) ? (string) $val : '' );
		}
		$filled[] = $key;
	}
	if ( isset( $content['items'] ) && is_array( $content['items'] ) ) {
		$items = $slot( 'item' );
		$want  = array_values( $content['items'] );
		if ( ! $items ) {
			$skipped['items'] = 'this template has no list';
		} elseif ( $want ) {
			$min = 1;
			$max = 24;
			foreach ( (array) ( $schema['fields'] ?? array() ) as $f ) {
				if ( 'repeater' === ( $f['type'] ?? '' ) ) {
					$min = max( 1, (int) ( $f['min'] ?? 1 ) );
					$max = max( $min, (int) ( $f['max'] ?? 24 ) );
				}
			}
			$want = array_slice( $want, 0, $max );
			// Items live in one list: grow by copying the last one, shrink from the end, never below the minimum.
			while ( count( $items ) < count( $want ) ) {
				$last = end( $items );
				$copy = $last->cloneNode( true );
				$last->parentNode->insertBefore( $copy, $last->nextSibling );
				$items[] = $copy;
			}
			while ( count( $items ) > max( $min, count( $want ) ) ) {
				$gone = array_pop( $items );
				$gone->parentNode->removeChild( $gone );
			}
			foreach ( $want as $i => $val ) {
				gend_builder_lib_fill_item( $xp, $items[ $i ], $val );
			}
			$filled[] = 'items (' . count( $want ) . ')';
		}
	}
	return array(
		'filled'  => $filled,
		'skipped' => $skipped,
	);
}

/* --------------------------------------------------------------------------------------------
 * Reading a block for Leo.
 * ------------------------------------------------------------------------------------------ */

/**
 * What a block holds: its settings (with current values and choices) and its content.
 *
 * @param string $html   Block HTML.
 * @param array  $schema Merged schema.
 * @return array
 */
function gend_builder_lib_describe( $html, array $schema ) {
	list( , $wrap, $xp ) = gend_builder_lib_dom( $html );
	$root                = gend_builder_lib_dom_first( $wrap );
	if ( ! $root ) {
		return array();
	}
	$settings = array();
	foreach ( (array) ( $schema['fields'] ?? array() ) as $f ) {
		if ( ! is_array( $f ) || empty( $f['id'] ) || ! in_array( (string) ( $f['type'] ?? '' ), gend_builder_lib_setting_types(), true ) ) {
			continue;
		}
		if ( ! gend_builder_lib_targets( $xp, $root, (array) ( $f['target'] ?? array() ) ) ) {
			continue;
		}
		$row = array(
			'id'    => (string) $f['id'],
			'label' => (string) ( $f['label'] ?? $f['id'] ),
			'type'  => (string) $f['type'],
			'now'   => gend_builder_lib_field_read( $xp, $root, $f ),
		);
		if ( 'range' === $f['type'] ) {
			$row['min']  = $f['min'] ?? null;
			$row['max']  = $f['max'] ?? null;
			$row['unit'] = $f['unit'] ?? '';
		} elseif ( 'color' !== $f['type'] && 'toggle' !== $f['type'] ) {
			$row['choices'] = array_map( static fn( $o ) => $o[0] . ( $o[1] !== $o[0] ? ' = ' . $o[1] : '' ), gend_builder_lib_field_options( $f ) );
		}
		$settings[] = $row;
	}
	$content = array();
	foreach ( array( 'eyebrow', 'title', 'body', 'note', 'cta', 'cta2', 'cta3', 'media' ) as $name ) {
		$el = $xp->query( "descendant-or-self::*[@data-gsb-slot='" . $name . "'][not(ancestor::*[@data-gsb-slot='item'])]", $root )->item( 0 );
		if ( ! $el ) {
			continue;
		}
		if ( 0 === strpos( $name, 'cta' ) ) {
			$a                = 'a' === $el->nodeName ? $el : $xp->query( 'descendant::a', $el )->item( 0 );
			$content[ $name ] = array(
				'label' => gend_builder_lib_text_of( $a ? $a : $el ),
				'href'  => $a ? $a->getAttribute( 'href' ) : '',
			);
		} elseif ( 'media' === $name ) {
			$img              = 'img' === $el->nodeName ? $el : $xp->query( 'descendant::img', $el )->item( 0 );
			$content[ $name ] = $img ? array( 'src' => $img->getAttribute( 'src' ), 'alt' => $img->getAttribute( 'alt' ) ) : 'drawn by the template (Picture setting)';
		} else {
			$content[ $name ] = gend_builder_lib_text_of( $el );
		}
	}
	$items = $xp->query( "descendant::*[@data-gsb-slot='item']", $root );
	if ( $items->length ) {
		$list = array();
		foreach ( $items as $it ) {
			$list[] = array_map( 'gend_builder_lib_text_of', gend_builder_lib_text_leaves( $it ) );
		}
		$min = 1;
		$max = 24;
		foreach ( (array) ( $schema['fields'] ?? array() ) as $f ) {
			if ( 'repeater' === ( $f['type'] ?? '' ) ) {
				$min = (int) ( $f['min'] ?? 1 );
				$max = (int) ( $f['max'] ?? 24 );
			}
		}
		$content['items'] = array(
			'count' => count( $list ),
			'min'   => $min,
			'max'   => $max,
			'now'   => $list,
		);
	}
	return array(
		'settings' => $settings,
		'content'  => $content,
	);
}

/* --------------------------------------------------------------------------------------------
 * Building and changing blocks.
 * ------------------------------------------------------------------------------------------ */

/**
 * Applies settings and content to a block's HTML.
 *
 * @param string $html     Block HTML (one root element).
 * @param array  $schema   Merged schema.
 * @param array  $settings Settings.
 * @param array  $content  Content.
 * @return array{html:string,applied:array,rejected:array,filled:array,skipped:array}|WP_Error
 */
function gend_builder_lib_change( $html, array $schema, array $settings, array $content ) {
	list( , $wrap, $xp ) = gend_builder_lib_dom( $html );
	$root                = gend_builder_lib_dom_first( $wrap );
	if ( ! $root ) {
		return new WP_Error( 'gsb_lib_html', 'The block could not be read.' );
	}
	$s = gend_builder_lib_apply_settings( $xp, $root, $schema, $settings );
	$c = gend_builder_lib_fill( $xp, $root, $schema, $content );
	return array_merge(
		array( 'html' => gend_builder_lib_dom_inner( $wrap ) ),
		$s,
		$c
	);
}

/**
 * Template blocks in stored content, in order: [{start, end, tpl, slug, version, html}]. A block is the element that
 * carries data-gsb-tpl, up to its matching closing tag.
 *
 * @param string $content Stored content.
 * @return array
 */
function gend_builder_lib_blocks_in( $content ) {
	$content = (string) $content;
	$out     = array();
	$offset  = 0;
	while ( preg_match( '/\sdata-gsb-tpl="([a-z0-9-]+\/[a-z0-9-]+)(?:@(\d+))?"/', $content, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
		$at    = $m[0][1];
		$start = strrpos( substr( $content, 0, $at ), '<' );
		if ( false === $start || ! preg_match( '/^<([a-z][a-z0-9-]*)/i', substr( $content, $start, 40 ), $tm ) ) {
			$offset = $at + 10;
			continue;
		}
		$tag   = strtolower( $tm[1] );
		$depth = 0;
		$end   = false;
		$pos   = $start;
		while ( preg_match( '#<(/?)' . $tag . '\b[^>]*>#i', $content, $t, PREG_OFFSET_CAPTURE, $pos ) ) {
			$depth += '/' === $t[1][0] ? -1 : 1;
			$pos    = $t[0][1] + strlen( $t[0][0] );
			if ( 0 === $depth ) {
				$end = $pos;
				break;
			}
		}
		if ( false === $end ) {
			break;
		}
		$out[]  = array(
			'start'   => $start,
			'end'     => $end,
			'slug'    => $m[1][0],
			'version' => isset( $m[2][0] ) && '' !== $m[2][0] ? (int) $m[2][0] : 1,
			'html'    => substr( $content, $start, $end - $start ),
		);
		$offset = $end;
	}
	return $out;
}

/**
 * Top-level sections of a builder page in stored content (to insert after one): [{start, end, heading}].
 *
 * @param string $content Stored content.
 * @return array
 */
function gend_builder_lib_sections_in( $content ) {
	$content = (string) $content;
	$out     = array();
	$pos     = 0;
	while ( preg_match( '#<section\b[^>]*>#i', $content, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		$start = $m[0][1];
		$depth = 0;
		$end   = false;
		$p     = $start;
		while ( preg_match( '#<(/?)section\b[^>]*>#i', $content, $t, PREG_OFFSET_CAPTURE, $p ) ) {
			$depth += '/' === $t[1][0] ? -1 : 1;
			$p      = $t[0][1] + strlen( $t[0][0] );
			if ( 0 === $depth ) {
				$end = $p;
				break;
			}
		}
		if ( false === $end ) {
			break;
		}
		$html  = substr( $content, $start, $end - $start );
		$out[] = array(
			'start'   => $start,
			'end'     => $end,
			'heading' => preg_match( '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $html, $h ) ? wp_html_excerpt( trim( wp_strip_all_tags( $h[1] ) ), 60, '…' ) : '',
			'tpl'     => preg_match( '/^<[^>]*\sdata-gsb-tpl="([^"@]+)/', $html, $tp ) ? $tp[1] : '',
		);
		$pos   = $end;
	}
	return $out;
}

/**
 * Puts a block into stored content: after top-level section $after (0-based), at the start (-1) or at the end (null).
 * Builder pages keep one wp:html block; other content gets the block in a wp:html block of its own.
 *
 * @param string   $content Stored content.
 * @param string   $block   Block HTML.
 * @param int|null $after   Section index.
 * @return string|WP_Error
 */
function gend_builder_lib_insert_into( $content, $block, $after = null ) {
	$content  = (string) $content;
	$sections = gend_builder_lib_sections_in( $content );
	if ( null !== $after && -1 !== $after ) {
		if ( ! isset( $sections[ $after ] ) ) {
			return new WP_Error( 'gsb_lib_after', sprintf( 'The page has %d sections (0 to %d).', count( $sections ), max( 0, count( $sections ) - 1 ) ) );
		}
		$at = $sections[ $after ]['end'];
		return substr( $content, 0, $at ) . "\n" . $block . substr( $content, $at );
	}
	if ( -1 === $after && $sections ) {
		$at = $sections[0]['start'];
		return substr( $content, 0, $at ) . $block . "\n" . substr( $content, $at );
	}
	$close = strrpos( $content, '<!-- /wp:html -->' );
	if ( false !== $close && $sections && $close > end( $sections )['end'] ) {
		return substr( $content, 0, $close ) . "\n" . $block . "\n" . substr( $content, $close );
	}
	$wrapped = "<!-- wp:html -->\n" . $block . "\n<!-- /wp:html -->";
	if ( -1 === $after ) {
		return $wrapped . "\n\n" . $content;
	}
	return rtrim( $content ) . ( '' === trim( $content ) ? '' : "\n\n" ) . $wrapped . "\n";
}
