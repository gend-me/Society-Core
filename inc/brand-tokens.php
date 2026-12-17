<?php
/**
 * Brand font roles.
 *
 * Global Styles name a font per element (headings, body, buttons, the Code
 * block) but print no variable a page's own CSS can follow. This prints the
 * four roles as variables, from the site's Global Styles (Design Studio ›
 * Font Types), so hand-written CSS in custom HTML blocks can use
 * var(--gs-font-heading) and change with the rest of the site:
 *   --gs-font-heading  All headings
 *   --gs-font-body     Paragraph (the site's text)
 *   --gs-font-button   Buttons
 *   --gs-font-mono     Labels & code (the Code block)
 *
 * @package GendSociety
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns a theme.json value ("var:preset|font-family|x") into CSS.
 *
 * @param mixed $value Raw value.
 * @return string CSS value, or '' when unset.
 */
function gend_society_bt_css_value( $value ) {
	if ( ! is_string( $value ) || '' === trim( $value ) ) {
		return '';
	}
	$value = trim( $value );
	if ( 0 === strpos( $value, 'var:' ) ) {
		$value = 'var(--wp--' . str_replace( '|', '--', substr( $value, 4 ) ) . ')';
	}
	// One declaration value: never let it close the rule or the <style> element.
	return preg_replace( '/[;{}<>]/', '', $value );
}

/**
 * The font roles' CSS for a theme.json tree.
 *
 * @param array $styles Raw "styles" of the merged theme.json data.
 * @return string
 */
function gend_society_bt_role_css( $styles ) {
	$get = function ( $path ) use ( $styles ) {
		$v = $styles;
		foreach ( $path as $k ) {
			if ( ! is_array( $v ) || ! isset( $v[ $k ] ) ) {
				return '';
			}
			$v = $v[ $k ];
		}
		return gend_society_bt_css_value( $v );
	};
	$body    = $get( array( 'typography', 'fontFamily' ) );
	$heading = $get( array( 'elements', 'heading', 'typography', 'fontFamily' ) );
	$button  = $get( array( 'elements', 'button', 'typography', 'fontFamily' ) );
	$mono    = $get( array( 'blocks', 'core/code', 'typography', 'fontFamily' ) );
	$body    = $body ? $body : 'inherit';
	$vars    = array(
		'--gs-font-body'    => $body,
		'--gs-font-heading' => $heading ? $heading : $body,
		'--gs-font-button'  => $button ? $button : $body,
		'--gs-font-mono'    => $mono ? $mono : 'ui-monospace,SFMono-Regular,Menlo,Consolas,monospace',
	);
	$css = '';
	foreach ( $vars as $k => $v ) {
		$css .= $k . ':' . $v . ';';
	}
	return ':root{' . $css . '}';
}

/**
 * The roles for the site as saved.
 *
 * @return string
 */
function gend_society_bt_site_css() {
	if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
		return '';
	}
	$raw = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data();
	return gend_society_bt_role_css( isset( $raw['styles'] ) ? $raw['styles'] : array() );
}

add_filter( 'wp_theme_json_data_user', 'gend_society_bt_font_fallbacks', 20 );
/**
 * 2026-12-16 (a customer's My Account): a font saved as a bare name ("Montserrat") that the web app never installed fell back to
 * the browser's serif (Times) on every button; 25 web apps had one. On the front end such a name gets the site's body
 * font after it (or sans-serif), so it still shows when installed and reads cleanly when not.
 *
 * @param WP_Theme_JSON_Data $data The user's Global Styles.
 * @return WP_Theme_JSON_Data
 */
function gend_society_bt_font_fallbacks( $data ) {
	if ( is_admin() || ! is_object( $data ) || ! method_exists( $data, 'get_data' ) || ! method_exists( $data, 'update_with' ) ) {
		return $data;
	}
	$tree = $data->get_data();
	if ( empty( $tree['styles'] ) || ! is_array( $tree['styles'] ) ) {
		return $data;
	}
	$body    = isset( $tree['styles']['typography']['fontFamily'] ) ? (string) $tree['styles']['typography']['fontFamily'] : '';
	$body_fb = 0 === strpos( $body, 'var' ) ? gend_society_bt_css_value( $body ) . ',sans-serif' : 'sans-serif';
	$changed = false;
	$walk    = function ( array $node ) use ( &$walk, &$changed, $body_fb ) {
		foreach ( $node as $k => $v ) {
			if ( is_array( $v ) ) {
				$node[ $k ] = $walk( $v );
			} elseif ( 'fontFamily' === $k && is_string( $v ) ) {
				$name = trim( $v );
				if ( '' === $name || 0 === strpos( $name, 'var' ) || false !== strpos( $name, ',' ) || preg_match( '/^(?:inherit|initial|unset|revert|serif|sans-serif|monospace|cursive|fantasy|system-ui)$/i', $name ) ) {
					continue;
				}
				$name       = preg_match( '/\s/', $name ) && ! preg_match( '/^["\']/', $name ) ? '"' . str_replace( '"', '', $name ) . '"' : $name;
				$node[ $k ] = $name . ',' . $body_fb; // a raw body font gets sans-serif ($body_fb), never itself
				$changed    = true;
			}
		}
		return $node;
	};
	$styles = $walk( $tree['styles'] );
	if ( ! $changed ) {
		return $data;
	}
	$tree['styles'] = $styles;
	return $data->update_with( $tree );
}

add_action( 'wp_enqueue_scripts', 'gend_society_bt_enqueue', 20 );
/**
 * Front end: after the global styles.
 */
function gend_society_bt_enqueue() {
	$css = gend_society_bt_site_css();
	if ( '' === $css ) {
		return;
	}
	if ( wp_style_is( 'global-styles', 'enqueued' ) ) {
		wp_add_inline_style( 'global-styles', $css );
		return;
	}
	wp_register_style( 'gend-society-brand-tokens', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline only.
	wp_enqueue_style( 'gend-society-brand-tokens' );
	wp_add_inline_style( 'gend-society-brand-tokens', $css );
}

add_filter( 'block_editor_settings_all', 'gend_society_bt_editor_styles', 20 );
/**
 * Block editors (canvas styles), so custom HTML previews use the same fonts.
 *
 * @param array $settings Editor settings.
 * @return array
 */
function gend_society_bt_editor_styles( $settings ) {
	$css = gend_society_bt_site_css();
	if ( '' !== $css ) {
		$settings['styles']   = isset( $settings['styles'] ) && is_array( $settings['styles'] ) ? $settings['styles'] : array();
		$settings['styles'][] = array( 'css' => $css );
	}
	return $settings;
}

add_filter( 'the_generator', '__return_empty_string' );

add_action( 'wp_enqueue_scripts', 'gend_society_bt_built_pages_css', 21 );
/**
 * The look of pages built through the chat (one HTML block of plain sections). A stylesheet rather than a style tag,
 * which WordPress strips from a sub-site admin's content.
 */
function gend_society_bt_built_pages_css() {
	$post = is_singular() ? get_post() : null;
	if ( ! $post || false === strpos( (string) $post->post_content, 'gs-page' ) ) {
		return;
	}
	gend_society_bt_enqueue_built_pages();
	// A scene behind a section is plain markup, so WordPress doesn't know to bring the block's files.
	if ( false !== strpos( (string) $post->post_content, 'gss--section' ) ) {
		wp_enqueue_style( 'gend-society-scroll-scene' );
		wp_enqueue_script( 'gend-society-scroll-scene' );
	}
}

function gend_society_bt_clean_style_tokens( array $tokens ) {
	$rules = array(
		'radius'       => '/^\d{1,3}px$/',
		'buttonRadius' => '/^\d{1,3}px$/',
		'space'        => '/^\d?\.?\d{1,2}$/',
		'entrance'     => '/^(gs-rise|gs-fade|none)$/',
		'blur'         => '/^\d{1,2}px$/',
		'glass'        => '/^\d{1,3}%$/',
		'tilt'         => '/^\d{1,2}deg$/',
		'headerPosition' => '/^(sticky|static)$/',
	);
	$clean = array();
	foreach ( $rules as $key => $rule ) {
		if ( isset( $tokens[ $key ] ) && is_string( $tokens[ $key ] ) && preg_match( $rule, $tokens[ $key ] ) ) {
			$clean[ $key ] = $tokens[ $key ];
		}
	}
	// The design DNA: an array of allowed keys and values only. An array that cleans to nothing clears a saved DNA.
	if ( isset( $tokens['dna'] ) && ( is_array( $tokens['dna'] ) || is_object( $tokens['dna'] ) ) ) {
		$clean['dna'] = gend_society_bt_clean_dna( (array) $tokens['dna'] );
	}
	return $clean;
}

function gend_society_bt_style_tokens() {
	return gend_society_bt_clean_style_tokens( (array) get_option( 'gend_society_style_tokens', array() ) );
}

/**
 * The design DNA: a web app's visual personality, one value per key. The first value of each key is the look a site
 * has without a DNA. Colours and fonts are not part of it: they come from the brand.
 *
 * @return array[] Key => allowed values.
 */
function gend_society_bt_dna_values() {
	return array(
		'hero'     => array( 'split', 'centered', 'fullbleed', 'stack', 'form' ),
		'density'  => array( 'regular', 'compact', 'airy' ),
		'shape'    => array( 'soft', 'sharp', 'round', 'pill' ),
		'cards'    => array( 'glass', 'outline', 'flat', 'elevated' ),
		'grid'     => array( 'even', 'bento', 'offset' ),
		'divider'  => array( 'none', 'line', 'wave', 'angle' ),
		'motion'   => array( 'subtle', 'none', 'lively' ),
		'imagery'  => array( 'plain', 'rounded', 'framed', 'duotone' ),
		'headings' => array( 'display', 'classic', 'caps' ),
		'rhythm'   => array( 'clear', 'alternate', 'bands' ),
	);
}

/**
 * A DNA with only the allowed keys and values; anything else is dropped.
 *
 * @param array $dna Raw DNA.
 * @return array
 */
function gend_society_bt_clean_dna( array $dna ) {
	$clean = array();
	foreach ( gend_society_bt_dna_values() as $key => $values ) {
		if ( isset( $dna[ $key ] ) && is_string( $dna[ $key ] ) && in_array( $dna[ $key ], $values, true ) ) {
			$clean[ $key ] = $dna[ $key ];
		}
	}
	return $clean;
}

/**
 * The saved DNA, cleaned. Keys that aren't set are absent.
 *
 * @return array
 */
function gend_society_bt_dna() {
	$tokens = gend_society_bt_style_tokens();
	return isset( $tokens['dna'] ) && is_array( $tokens['dna'] ) ? $tokens['dna'] : array();
}

/**
 * One class per saved key, gs-dna-<key>-<value>, space separated; '' without a DNA.
 *
 * @return string
 */
function gend_society_bt_dna_classes() {
	$classes = array();
	foreach ( gend_society_bt_dna() as $key => $value ) {
		$classes[] = sanitize_html_class( 'gs-dna-' . $key . '-' . $value );
	}
	return implode( ' ', $classes );
}

add_filter( 'body_class', 'gend_society_bt_dna_body_class' );
/**
 * The front end's body carries the DNA's classes, plus gs-dna, only when a DNA is saved: built pages follow them.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function gend_society_bt_dna_body_class( $classes ) {
	if ( is_admin() ) {
		return $classes;
	}
	$dna = gend_society_bt_dna_classes();
	if ( '' === $dna ) {
		return $classes;
	}
	return array_merge( (array) $classes, array( 'gs-dna' ), explode( ' ', $dna ) );
}

/**
 * A site's own styling, written through the chat, or '' when it isn't acceptable. No way out of the style tag and nothing
 * that loads from elsewhere: a sub-site admin can't normally add CSS at all, so this stays narrower than a stylesheet.
 */
function gend_society_bt_clean_css( $css ) {
	$css = trim( (string) preg_replace( '~/\*.*?\*/~s', '', (string) $css ) );
	if ( '' === $css || strlen( $css ) > 8000 || substr_count( $css, '{' ) !== substr_count( $css, '}' ) ) {
		return '';
	}
	return preg_match( '~url\s*\(|@import|@charset|@namespace|@font-face|expression\s*\(|javascript:|behavior\s*:|-moz-binding|image-set|<|\\\\~i', $css ) ? '' : $css;
}

function gend_society_bt_enqueue_built_pages() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_enqueue_style( 'gend-society-built-pages', GEND_SOCIETY_URL . 'assets/built-pages.css', array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/built-pages.css' ) );
	wp_enqueue_script( 'gend-society-built-pages', GEND_SOCIETY_URL . 'assets/built-pages.js', array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/built-pages.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
	$vars = '';
	foreach ( gend_society_bt_style_tokens() as $key => $value ) {
		// The DNA is an array of classes, not a variable.
		if ( ! is_string( $value ) ) {
			continue;
		}
		$vars .= '--wp--custom--gs--' . _wp_to_kebab_case( $key ) . ':' . $value . ';';
	}
	if ( '' !== $vars ) {
		wp_add_inline_style( 'gend-society-built-pages', ':root{' . $vars . '}' );
	}
	// 2026-12-11: a designed page's own blocks are named gx-<page slug>-<n> (the page designer). Each page prints its own
	// and every other block (gx-base-…, headers, footers, the site's own), not the other pages' (220 KB on a 9-page site).
	$skip = gend_society_bt_other_page_prefixes();
	foreach ( (array) get_option( 'gend_society_site_css', array() ) as $name => $css ) {
		if ( $skip && preg_match( '/^(gx-[a-z0-9_-]+-)\d+$/', (string) $name, $m ) && isset( $skip[ $m[1] ] ) ) {
			continue;
		}
		$css = gend_society_bt_clean_css( $css );
		if ( '' !== $css ) {
			wp_add_inline_style( 'gend-society-built-pages', $css );
		}
	}
}

/**
 * The block-name prefixes (gx-<slug>-) of the published pages other than the one being shown. Empty when the request
 * is not for a page: then every block prints, as before.
 */
function gend_society_bt_other_page_prefixes() {
	$q = get_queried_object();
	if ( ! ( $q instanceof WP_Post ) || 'page' !== $q->post_type ) {
		return array();
	}
	$pre  = static function ( $slug ) {
		return 'gx-' . substr( sanitize_key( (string) $slug ), 0, 18 ) . '-';
	};
	$mine = $pre( $q->post_name );
	$out  = array();
	foreach ( get_pages( array( 'post_status' => 'publish', 'number' => 300 ) ) as $p ) {
		$k = $pre( $p->post_name );
		if ( $k !== $mine && 'gx-base-' !== $k ) {
			$out[ $k ] = true;
		}
	}
	return $out;
}

add_filter( 'render_block_core/group', 'gend_society_bt_built_chrome_css', 10, 2 );
/** A built header or footer shows on every page, built or not. A block theme renders its template before wp_head, so this is in time. */
function gend_society_bt_built_chrome_css( $html, $block ) {
	$class = (string) ( $block['attrs']['className'] ?? '' );
	if ( false !== strpos( $class, 'gs-site-header' ) || false !== strpos( $class, 'gs-site-footer' ) ) {
		gend_society_bt_enqueue_built_pages();
	}
	return $html;
}
