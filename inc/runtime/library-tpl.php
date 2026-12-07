<?php
/**
 * Canvas Library look: runtime modules "tpl" and "tpl-<family>" (2026-12-07).
 *
 * Templates from the GenD Builder's block library keep their inline styles WordPress-safe and take tints, glows,
 * glass, masks, icons and drawn placeholder art from stylesheets built in the Canvas-Library repo:
 *   assets/runtime/tpl/base.css      shared look, loaded on pages that use any gsl- class;
 *   assets/runtime/tpl/<family>.css  one family's extra classes, loaded only where gsl-<family>- appears.
 * Every colour comes from the site's palette, so a template follows each site's brand. The builder canvas loads
 * every module's styles.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'gend_society_runtime_modules',
	static function ( $mods ) {
		$root = dirname( __DIR__, 2 );
		$dir  = $root . '/assets/runtime/tpl';
		/**
		 * Filters the base URL the library stylesheets are served from (no trailing slash; empty string: off).
		 *
		 * @param string $url Folder URL.
		 */
		$base = (string) apply_filters( 'gend_society_tpl_css_base', plugins_url( 'assets/runtime/tpl', $root . '/gend-society.php' ) );
		if ( '' === $base || ! is_file( $dir . '/base.css' ) ) {
			return $mods;
		}
		$url = static function ( $name ) use ( $dir, $base ) {
			return add_query_arg( 'v', (string) filemtime( $dir . '/' . $name . '.css' ), $base . '/' . $name . '.css' );
		};
		$mods['tpl'] = array(
			'label' => 'Library template look',
			'sniff' => array( 'gsl-' ),
			'css'   => $url( 'base' ),
			'js'    => null,
		);
		foreach ( (array) glob( $dir . '/*.css' ) as $file ) {
			$fam = basename( (string) $file, '.css' );
			if ( 'base' === $fam || ! preg_match( '/^[a-z0-9-]+$/', $fam ) ) {
				continue;
			}
			$mods[ 'tpl-' . $fam ] = array(
				'label' => 'Library template look: ' . $fam,
				'sniff' => array( 'gsl-' . $fam . '-' ),
				'css'   => $url( $fam ),
				'js'    => null,
				'deps'  => array( 'tpl' ),
			);
		}
		return $mods;
	}
);

/**
 * Light (true), dark (false) or unknown (null) for one palette colour: #rgb, #rrggbb or #rrggbbaa, following
 * var(--wp--preset--color--<slug>) references inside the palette.
 *
 * @param string $slug Palette slug.
 * @param array  $pal  slug => colour.
 * @return bool|null
 */
function gend_society_tpl_is_light( $slug, array $pal ) {
	$c = isset( $pal[ $slug ] ) ? trim( (string) $pal[ $slug ] ) : '';
	for ( $hop = 0; $hop < 4 && preg_match( '/^var\(\s*--wp--preset--color--([a-z0-9-]+)\s*(?:,[^)]*)?\)$/i', $c, $m ); $hop++ ) {
		$c = isset( $pal[ strtolower( $m[1] ) ] ) ? trim( (string) $pal[ strtolower( $m[1] ) ] ) : '';
	}
	if ( preg_match( '/^#([0-9a-f]{3})$/i', $c, $m ) ) {
		$c = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	}
	if ( ! preg_match( '/^#([0-9a-f]{6})(?:[0-9a-f]{2})?$/i', $c, $m ) ) {
		return null;
	}
	$l = ( 0.2126 * hexdec( substr( $m[1], 0, 2 ) ) + 0.7152 * hexdec( substr( $m[1], 2, 2 ) ) + 0.0722 * hexdec( substr( $m[1], 4, 2 ) ) ) / 255;
	return $l > 0.5;
}

/**
 * Templates draw their cards and panels on --gsl-surface (the palette's brand-surface) with the page's text colour.
 * The theme ships brand-surface as gend.me's near-black while its base is white, so a site that kept those defaults
 * would get dark panels with dark text. When brand-surface and base disagree (one light, one dark), templates follow
 * the page: base and contrast. Sites whose palette agrees (gend.me, onboarded web apps) are unchanged.
 *
 * @return string CSS, or '' when nothing needs changing.
 */
function gend_society_tpl_palette_css() {
	static $css = null;
	if ( null !== $css ) {
		return $css;
	}
	$css = '';
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $css;
	}
	$sets = (array) wp_get_global_settings( array( 'color', 'palette' ) );
	$pal  = array();
	foreach ( array( 'default', 'theme', 'custom' ) as $origin ) { // later origins win, as in the generated CSS.
		foreach ( isset( $sets[ $origin ] ) && is_array( $sets[ $origin ] ) ? $sets[ $origin ] : array() as $c ) {
			if ( isset( $c['slug'], $c['color'] ) ) {
				$pal[ strtolower( (string) $c['slug'] ) ] = (string) $c['color'];
			}
		}
	}
	if ( ! isset( $pal['brand-surface'], $pal['base'] ) ) {
		return $css;
	}
	$surface = gend_society_tpl_is_light( 'brand-surface', $pal );
	$base    = gend_society_tpl_is_light( 'base', $pal );
	if ( null !== $surface && null !== $base && $surface !== $base ) {
		$css = ':root{--gsl-surface:var(--wp--preset--color--base);--gsl-on:var(--wp--preset--color--contrast)}';
	}
	return $css;
}

// The palette guard prints right after the shared template stylesheet, and after the builder's front stylesheet for
// its own glass cards (.gsb-glass reads brand-surface too), wherever those load (page or builder canvas).
add_filter(
	'style_loader_tag',
	static function ( $tag, $handle ) {
		if ( 'gend-society-rt-tpl' !== $handle && 'gend-builder-front' !== $handle ) {
			return $tag;
		}
		if ( '' === gend_society_tpl_palette_css() ) {
			return $tag;
		}
		if ( 'gend-society-rt-tpl' === $handle ) {
			return $tag . '<style id="gend-society-rt-tpl-palette">' . gend_society_tpl_palette_css() . "</style>\n";
		}
		return $tag . '<style id="gend-builder-front-palette">.gsb-glass{background:color-mix(in srgb,var(--wp--preset--color--base) 55%,transparent)}</style>' . "\n";
	},
	10,
	2
);
