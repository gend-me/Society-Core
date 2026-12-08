<?php
/**
 * Canvas Library behaviour modules (rounds 6b and 6c, 2026-12-07): popups, toasts and dismissible alerts, headers, charts.
 *
 * Each module is a small stylesheet and script in assets/runtime/ that the runtime registry loads only on pages whose
 * blocks use it (the builder's edit canvas gets the styles only, so every popup, toast and menu stays editable in
 * place):
 *   modal  .gs-modal + [data-gs-modal-open]                     popups (focus kept inside, Esc, backdrop, auto-open)
 *   toast  .gs-toast, [data-gs-dismissible], [data-gs-dismiss]   corner toasts and alerts a visitor can close
 *   hdr    .gs-hdr                                               headers: phone menu button, sticky bar
 *   chart  .gs-chart + data-gs-values                           charts drawn as SVG (round 6c; runs in the canvas too)
 *   count     .gs-count + data-gs-count-to                      countdowns to a date (round 6e)
 *   compare   .gs-compare                                       before and after pictures with a drag control (round 6e)
 *   marquee   .gs-marquee                                       scrolling strips of logos or words, with pause (round 6e)
 *   lightbox  .gs-lightbox + [data-gs-lb]                       full-screen picture viewer for a gallery (round 6e)
 *   tip       [data-gs-tip]                                     Esc dismisses CSS-only tooltips (round 6e)
 * Templates carry only markup and data attributes (no <script>), so they pass a member's save unchanged.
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
		$dir  = $root . '/assets/runtime/';
		$url  = static function ( $file ) use ( $root, $dir ) {
			return add_query_arg( 'v', (string) filemtime( $dir . $file ), plugins_url( 'assets/runtime/' . $file, $root . '/gend-society.php' ) );
		};
		$defs = array(
			'modal' => array( 'Popups', array( 'gs-modal' ), 'modal.css', 'modal.js' ),
			'toast' => array( 'Toasts and dismissible alerts', array( 'gs-toast', 'data-gs-dismiss' ), 'toast.css', 'toast.js' ),
			'hdr'   => array( 'Headers: phone menu and sticky bar', array( 'gs-hdr' ), 'hdr.css', 'hdr.js' ),
			// Round 6c: charts drawn from the numbers in the page; also runs in the edit canvas, so they redraw as edited.
			'chart' => array( 'Charts', array( 'gs-chart' ), 'chart.css', 'chart.js', true ),
			// Round 6e: countdowns, before and after, marquees and a picture viewer. Page only: the canvas shows the
			// template as written (numbers as typed, split at its position, a still row, an ordinary gallery).
			'count'    => array( 'Countdowns', array( 'gs-count' ), 'count.css', 'count.js' ),
			'compare'  => array( 'Before and after', array( 'gs-compare' ), 'compare.css', 'compare.js' ),
			'marquee'  => array( 'Scrolling strips', array( 'gs-marquee' ), 'marquee.css', 'marquee.js' ),
			'lightbox' => array( 'Picture viewer', array( 'gs-lightbox' ), 'lightbox.css', 'lightbox.js' ),
			// CSS-only tooltips: this only lets Esc dismiss a showing tip (WCAG 1.4.13).
			'tip'      => array( 'Tooltips: Esc to dismiss', array( 'data-gs-tip' ), 'tip.css', 'tip.js' ),
		);
		foreach ( $defs as $id => $d ) {
			if ( ! is_file( $dir . $d[2] ) || ! is_file( $dir . $d[3] ) ) {
				continue;
			}
			$mods[ $id ] = array(
				'label' => $d[0],
				'sniff' => $d[1],
				'css'   => $url( $d[2] ),
				'js'    => $url( $d[3] ),
			);
			if ( ! empty( $d[4] ) ) {
				$mods[ $id ]['canvas'] = true;
			}
		}
		return $mods;
	}
);
