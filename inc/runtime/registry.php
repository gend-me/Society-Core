<?php
/**
 * Runtime module registry (Canvas Block Library, 2026-12-07).
 *
 * A module is the styles and script of one behaviour the builder's blocks can use: accordion, tabs, carousel,
 * counters, marquee, modal, charts… Each declares the tokens that appear in a block's HTML when it is used.
 * A page loads only the modules whose tokens occur in its rendered blocks; the builder's edit canvas loads the
 * styles only, so every item, panel and slide stays visible and editable. Templates in the library never carry
 * scripts: behaviour is this shipped code.
 *
 * Module shape (filter `gend_society_runtime_modules`, keyed by id):
 *   label  string           for the library and settings
 *   sniff  string[]         substrings that mean "this module is used"
 *   css    callable|string  inline CSS provider, or a stylesheet URL, or null
 *   js     callable|string  inline JS provider, or a script URL, or null
 *   deps   string[]         module ids that must load first
 *   canvas bool             its script runs in the edit canvas too (it only draws, and marks what it draws
 *                           [data-gsb-runtime] so the builder never saves it: charts)
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every registered module.
 *
 * @return array<string,array>
 */
function gend_society_runtime_modules() {
	static $mods = null;
	if ( null === $mods ) {
		$mods = (array) apply_filters( 'gend_society_runtime_modules', array() );
	}
	return $mods;
}

/**
 * Module ids whose tokens appear in the HTML (dependencies first).
 *
 * @param string $html Rendered HTML.
 * @return string[]
 */
function gend_society_runtime_needed( $html ) {
	$html = (string) $html;
	$need = array();
	foreach ( gend_society_runtime_modules() as $id => $m ) {
		foreach ( isset( $m['sniff'] ) ? (array) $m['sniff'] : array() as $tok ) {
			if ( '' !== $tok && false !== strpos( $html, $tok ) ) {
				$need[] = $id;
				break;
			}
		}
	}
	$out = array();
	$add = static function ( $id ) use ( &$add, &$out ) {
		if ( in_array( $id, $out, true ) ) {
			return;
		}
		$mods = gend_society_runtime_modules();
		foreach ( isset( $mods[ $id ]['deps'] ) ? (array) $mods[ $id ]['deps'] : array() as $d ) {
			$add( $d );
		}
		$out[] = $id;
	};
	foreach ( $need as $id ) {
		$add( $id );
	}
	return $out;
}

/**
 * Loads one module: its styles always, its script when $script is true. Each part loads once per request.
 *
 * @param string $id     Module id.
 * @param bool   $script With the script.
 */
function gend_society_runtime_enqueue( $id, $script = true ) {
	static $css_done = array(), $js_done = array();
	$mods = gend_society_runtime_modules();
	if ( ! isset( $mods[ $id ] ) ) {
		return;
	}
	$m   = $mods[ $id ];
	$h   = 'gend-society-rt-' . sanitize_key( $id );
	$ver = defined( 'GEND_SOCIETY_VERSION' ) ? GEND_SOCIETY_VERSION : '1';
	if ( ! isset( $css_done[ $id ] ) && ! empty( $m['css'] ) ) {
		$css_done[ $id ] = true;
		if ( is_callable( $m['css'] ) ) {
			wp_register_style( $h, false, array(), $ver );
			wp_enqueue_style( $h );
			wp_add_inline_style( $h, (string) call_user_func( $m['css'] ) );
		} else {
			wp_enqueue_style( $h, (string) $m['css'], array(), $ver );
		}
	}
	if ( ( $script || ! empty( $m['canvas'] ) ) && ! isset( $js_done[ $id ] ) && ! empty( $m['js'] ) ) {
		$js_done[ $id ] = true;
		if ( is_callable( $m['js'] ) ) {
			wp_register_script( $h, false, array(), $ver, true );
			wp_enqueue_script( $h );
			wp_add_inline_script( $h, (string) call_user_func( $m['js'] ) );
		} else {
			wp_enqueue_script( $h, (string) $m['js'], array(), $ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
}

/**
 * Loads every module the HTML uses.
 *
 * @param string $html   Rendered HTML.
 * @param bool   $script With scripts.
 * @return string[] Module ids loaded.
 */
function gend_society_runtime_enqueue_for( $html, $script = true ) {
	$ids = gend_society_runtime_needed( $html );
	foreach ( $ids as $id ) {
		gend_society_runtime_enqueue( $id, $script );
	}
	return $ids;
}

/**
 * Whether this request is the builder's edit canvas (no page scripts run there).
 *
 * @return bool
 */
function gend_society_runtime_is_edit_canvas() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	return ! empty( $_REQUEST['gsb_canvas'] ) && ( ! isset( $_REQUEST['gsb_mode'] ) || 'edit' === $_REQUEST['gsb_mode'] );
	// phpcs:enable
}

// Every rendered block: load what it uses (scripts off in the edit canvas).
add_filter(
	'render_block',
	static function ( $html ) {
		if ( ! is_admin() && is_string( $html ) && '' !== $html && ( false !== strpos( $html, 'gs-' ) || false !== strpos( $html, 'data-gs' ) ) ) {
			gend_society_runtime_enqueue_for( $html, ! gend_society_runtime_is_edit_canvas() );
		}
		return $html;
	},
	9
);

// The builder canvas (edit and preview) gets every module's styles, so a block looks right the moment it is dropped in.
add_action(
	'wp_enqueue_scripts',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( empty( $_REQUEST['gsb_canvas'] ) ) {
			return;
		}
		$front = isset( $_REQUEST['gsb_mode'] ) && 'front' === $_REQUEST['gsb_mode'];
		// phpcs:enable
		foreach ( array_keys( gend_society_runtime_modules() ) as $id ) {
			gend_society_runtime_enqueue( $id, $front );
		}
	},
	30
);

// Built HTML rendered outside blocks (term descriptions, previews, Leo saves): callers pass it through this filter.
add_filter(
	'gend_society_runtime_html',
	static function ( $html ) {
		gend_society_runtime_enqueue_for( (string) $html, ! gend_society_runtime_is_edit_canvas() );
		return $html;
	}
);

// Modules flagged "canvas" keep their script in the edit canvas, which otherwise runs no page scripts.
add_filter(
	'gend_builder_canvas_scripts',
	static function ( $handles ) {
		foreach ( gend_society_runtime_modules() as $id => $m ) {
			if ( ! empty( $m['canvas'] ) && ! empty( $m['js'] ) ) {
				$handles[] = 'gend-society-rt-' . sanitize_key( $id );
			}
		}
		return $handles;
	}
);
