<?php
/**
 * Popups: build and manage the site's popups (Design Studio › App › Popups).
 *
 * Each popup is a page of the GenD Builder (post type gs_popup) with its settings in _gs_popup: size, position,
 * look, overlay, animation, when it opens (a link, after a delay, on scroll, when leaving), where (all pages, only
 * or except some), who (everyone, signed in or out, roles), devices and how often. Any link to #popup-<slug> (or
 * an element with data-gs-popup="<slug>") opens it; [data-gs-popup-close] or #close-popup inside closes it.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_POPUP_TYPE = 'gs_popup';

/* ── Post type ─────────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		$caps = array();
		foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ) as $cap ) {
			$caps[ $cap ] = 'edit_theme_options';
		}
		register_post_type(
			GEND_SOCIETY_POPUP_TYPE,
			array(
				'label'        => __( 'Popups', 'gend-society' ),
				'labels'       => array(
					'name'          => __( 'Popups', 'gend-society' ),
					'singular_name' => __( 'Popup', 'gend-society' ),
					'edit_item'     => __( 'Edit Popup', 'gend-society' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'revisions' ),
				'capabilities' => $caps,
				'map_meta_cap' => false,
				'rewrite'      => false,
			)
		);
	},
	5
);

add_filter(
	'gend_builder_post_types',
	static function ( $types ) {
		$types[] = GEND_SOCIETY_POPUP_TYPE;
		return array_values( array_unique( (array) $types ) );
	}
);

/* ── Settings ──────────────────────────────────────────────────────────── */

/** Default settings. */
function gend_society_pop_defaults() {
	return array(
		'width'            => 560,
		'max_height'       => 90,
		'position'         => 'center',
		'padding'          => 32,
		'radius'           => 20,
		'background'       => '',
		'text'             => '',
		'shadow'           => 'strong',
		'overlay_color'    => '#05070f',
		'overlay_opacity'  => 70,
		'overlay_blur'     => 6,
		'close_button'     => 'yes',
		'close_on_overlay' => 'yes',
		'close_on_esc'     => 'yes',
		'animation'        => 'zoom',
		'duration'         => 300,
		'trigger'          => 'click',
		'delay'            => 3,
		'scroll'           => 50,
		'frequency'        => 'session',
		'days'             => 7,
		'pages'            => 'all',
		'page_ids'         => array(),
		'paths'            => '',
		'audience'         => 'all',
		'roles'            => array(),
		'devices'          => 'all',
	);
}

/**
 * Cleans settings (unknown keys dropped, every value from its allowed set or range).
 *
 * @param array $in Raw.
 * @return array
 */
function gend_society_pop_clean( $in ) {
	$d   = gend_society_pop_defaults();
	$in  = is_array( $in ) ? $in : array();
	$out = $d;
	$int = static function ( $k, $min, $max ) use ( $in, $d ) {
		return isset( $in[ $k ] ) && '' !== $in[ $k ] && is_numeric( $in[ $k ] ) ? max( $min, min( $max, (int) $in[ $k ] ) ) : $d[ $k ];
	};
	$one = static function ( $k, $allowed ) use ( $in, $d ) {
		return isset( $in[ $k ] ) && in_array( (string) $in[ $k ], $allowed, true ) ? (string) $in[ $k ] : $d[ $k ];
	};
	$col = static function ( $k ) use ( $in, $d ) {
		$v = isset( $in[ $k ] ) ? trim( (string) $in[ $k ] ) : '';
		return preg_match( '/^(#[0-9a-f]{3,8}|rgba?\(\s*[\d.\s,%]+\))$/i', $v ) ? $v : ( '' === $v ? ( 'overlay_color' === $k ? $d[ $k ] : '' ) : $d[ $k ] );
	};
	$yn  = array( 'yes', 'no' );
	$out['width']            = $int( 'width', 240, 1600 );
	$out['max_height']       = $int( 'max_height', 20, 100 );
	$out['position']         = $one( 'position', array( 'center', 'top', 'bottom', 'left', 'right', 'bottom-right', 'bottom-left', 'top-right', 'top-left' ) );
	$out['padding']          = $int( 'padding', 0, 120 );
	$out['radius']           = $int( 'radius', 0, 60 );
	$out['background']       = $col( 'background' );
	$out['text']             = $col( 'text' );
	$out['shadow']           = $one( 'shadow', array( 'none', 'soft', 'strong' ) );
	$out['overlay_color']    = $col( 'overlay_color' );
	$out['overlay_opacity']  = $int( 'overlay_opacity', 0, 100 );
	$out['overlay_blur']     = $int( 'overlay_blur', 0, 30 );
	$out['close_button']     = $one( 'close_button', $yn );
	$out['close_on_overlay'] = $one( 'close_on_overlay', $yn );
	$out['close_on_esc']     = $one( 'close_on_esc', $yn );
	$out['animation']        = $one( 'animation', array( 'none', 'fade', 'zoom', 'slide-up', 'slide-down', 'slide-left', 'slide-right' ) );
	$out['duration']         = $int( 'duration', 0, 2000 );
	$out['trigger']          = $one( 'trigger', array( 'click', 'load', 'scroll', 'exit' ) );
	$out['delay']            = $int( 'delay', 0, 600 );
	$out['scroll']           = $int( 'scroll', 0, 100 );
	$out['frequency']        = $one( 'frequency', array( 'always', 'session', 'days', 'once' ) );
	$out['days']             = $int( 'days', 1, 365 );
	$out['pages']            = $one( 'pages', array( 'all', 'only', 'except' ) );
	$out['page_ids']         = array_values( array_unique( array_filter( array_map( 'absint', isset( $in['page_ids'] ) ? (array) $in['page_ids'] : array() ) ) ) );
	$out['paths']            = isset( $in['paths'] ) ? implode( "\n", array_slice( array_filter( array_map( static function ( $l ) {
		return preg_replace( '#[^a-z0-9/_*.-]#i', '', trim( $l ) );
	}, preg_split( '/\r?\n/', (string) $in['paths'] ) ) ), 0, 50 ) ) : '';
	$out['audience']         = $one( 'audience', array( 'all', 'in', 'out' ) );
	$out['roles']            = array_values( array_filter( array_map( 'sanitize_key', isset( $in['roles'] ) ? (array) $in['roles'] : array() ) ) );
	$out['devices']          = $one( 'devices', array( 'all', 'desktop', 'mobile' ) );
	return $out;
}

/**
 * A popup's settings.
 *
 * @param int $id Popup.
 * @return array
 */
function gend_society_pop_get( $id ) {
	$raw = get_post_meta( (int) $id, '_gs_popup', true );
	return gend_society_pop_clean( is_string( $raw ) ? json_decode( $raw, true ) : $raw );
}

/**
 * The popup's link slug (its post name).
 *
 * @param WP_Post $p Popup.
 * @return string
 */
function gend_society_pop_slug( $p ) {
	return '' !== (string) $p->post_name ? (string) $p->post_name : 'popup-' . (int) $p->ID;
}

/* ── Where and to whom it shows ────────────────────────────────────────── */

/**
 * Whether this page and viewer are in the popup's audience.
 *
 * @param array $s Settings.
 * @return bool
 */
function gend_society_pop_matches( array $s ) {
	$in = is_user_logged_in();
	if ( ( 'in' === $s['audience'] && ! $in ) || ( 'out' === $s['audience'] && $in ) ) {
		return false;
	}
	if ( $s['roles'] && 'out' !== $s['audience'] && ! array_intersect( $s['roles'], (array) wp_get_current_user()->roles ) ) {
		return false;
	}
	if ( 'all' === $s['pages'] ) {
		return true;
	}
	$here = (int) get_queried_object_id();
	$hit  = $here && in_array( $here, $s['page_ids'], true );
	if ( ! $hit && '' !== $s['paths'] ) {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH );
		foreach ( preg_split( '/\n/', $s['paths'] ) as $pat ) {
			$re = '#^' . str_replace( '\*', '.*', preg_quote( rtrim( $pat, '/' ), '#' ) ) . '/?$#i';
			if ( '' !== $pat && preg_match( $re, rtrim( $path, '/' ) . '/' ) ) {
				$hit = true;
				break;
			}
		}
	}
	return 'only' === $s['pages'] ? $hit : ! $hit;
}

/* ── Front end ─────────────────────────────────────────────────────────── */

/**
 * The popup's markup.
 *
 * @param WP_Post $p Popup.
 * @param array   $s Settings.
 * @param string  $content Rendered content.
 * @return string
 */
function gend_society_pop_markup( $p, array $s, $content ) {
	$slug  = gend_society_pop_slug( $p );
	$vars  = array(
		'--gs-pop-w:' . (int) $s['width'] . 'px',
		'--gs-pop-mh:' . (int) $s['max_height'] . 'vh',
		'--gs-pop-pad:' . (int) $s['padding'] . 'px',
		'--gs-pop-r:' . (int) $s['radius'] . 'px',
		'--gs-pop-dur:' . (int) $s['duration'] . 'ms',
		'--gs-pop-blur:' . (int) $s['overlay_blur'] . 'px',
		'--gs-pop-ov-o:' . ( (int) $s['overlay_opacity'] / 100 ),
		'--gs-pop-ov:' . $s['overlay_color'],
	);
	if ( '' !== $s['background'] ) {
		$vars[] = '--gs-pop-bg:' . $s['background'];
	}
	if ( '' !== $s['text'] ) {
		$vars[] = '--gs-pop-fg:' . $s['text'];
	}
	$data = array(
		'data-gs-pop'       => $slug,
		'data-trigger'      => $s['trigger'],
		'data-delay'        => (int) $s['delay'],
		'data-scroll'       => (int) $s['scroll'],
		'data-freq'         => $s['frequency'],
		'data-days'         => (int) $s['days'],
		'data-devices'      => $s['devices'],
		'data-close-ov'     => $s['close_on_overlay'],
		'data-close-esc'    => $s['close_on_esc'],
	);
	$attrs = '';
	foreach ( $data as $k => $v ) {
		$attrs .= ' ' . $k . '="' . esc_attr( (string) $v ) . '"';
	}
	return '<div id="popup-' . esc_attr( $slug ) . '" class="gs-pop gs-pop--' . esc_attr( $s['position'] ) . ' gs-pop--' . esc_attr( $s['animation'] ) . ' gs-pop--shadow-' . esc_attr( $s['shadow'] ) . '"' . $attrs . ' role="dialog" aria-modal="true" aria-label="' . esc_attr( get_the_title( $p ) ) . '" hidden style="' . esc_attr( implode( ';', $vars ) ) . '">'
		. '<div class="gs-pop__overlay"></div>'
		. '<div class="gs-pop__box" tabindex="-1">'
		. ( 'yes' === $s['close_button'] ? '<button type="button" class="gs-pop__close" data-gs-popup-close aria-label="' . esc_attr__( 'Close', 'gend-society' ) . '">&times;</button>' : '' )
		. '<div class="gs-pop__body">' . $content . '</div></div></div>';
}

add_action( 'wp_footer', 'gend_society_pop_print', 20 );
/** Prints the popups this page and viewer get (link-opened ones on every page where the viewer is in the audience). */
function gend_society_pop_print() {
	if ( is_admin() || ! empty( $_REQUEST['gsb_canvas'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the builder canvas shows its own content only.
		return;
	}
	$popups = get_posts(
		array(
			'post_type'      => GEND_SOCIETY_POPUP_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 40,
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
		)
	);
	if ( ! $popups ) {
		return;
	}
	$out = '';
	foreach ( $popups as $p ) {
		$s = gend_society_pop_get( $p->ID );
		// A popup opened by its link works wherever it is linked; the page rules decide where it opens by itself.
		$keep = gend_society_pop_matches( $s );
		if ( ! $keep && 'click' === $s['trigger'] ) {
			$t = $s;
			$t['pages'] = 'all';
			$keep = gend_society_pop_matches( $t );
		}
		if ( ! $keep ) {
			continue;
		}
		$out .= gend_society_pop_markup( $p, $s, do_shortcode( do_blocks( $p->post_content ) ) );
	}
	if ( '' === $out ) {
		return;
	}
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-built popups, escaped parts.
	echo '<style id="gs-popups-css">' . gend_society_pop_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	echo '<script id="gs-popups-js">' . gend_society_pop_js() . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script.
}

/** The popups' styles. */
function gend_society_pop_css() {
	return '.gs-pop{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:20px;box-sizing:border-box}'
		. '.gs-pop[hidden]{display:none}.gs-pop--top{align-items:flex-start}.gs-pop--bottom{align-items:flex-end}.gs-pop--left{justify-content:flex-start}.gs-pop--right{justify-content:flex-end}'
		. '.gs-pop--top-left{align-items:flex-start;justify-content:flex-start}.gs-pop--top-right{align-items:flex-start;justify-content:flex-end}.gs-pop--bottom-left{align-items:flex-end;justify-content:flex-start}.gs-pop--bottom-right{align-items:flex-end;justify-content:flex-end}'
		. '.gs-pop__overlay{position:absolute;inset:0;background:var(--gs-pop-ov,#05070f);opacity:0;backdrop-filter:blur(var(--gs-pop-blur,6px));-webkit-backdrop-filter:blur(var(--gs-pop-blur,6px));transition:opacity var(--gs-pop-dur,300ms) ease}'
		. '.gs-pop.is-open .gs-pop__overlay{opacity:var(--gs-pop-ov-o,.7)}'
		. '.gs-pop__box{position:relative;width:min(var(--gs-pop-w,560px),100%);max-height:var(--gs-pop-mh,90vh);overflow:auto;box-sizing:border-box;padding:var(--gs-pop-pad,32px);border-radius:var(--gs-pop-r,20px);background:var(--gs-pop-bg,var(--wp--preset--color--base,#0f1220));color:var(--gs-pop-fg,inherit);outline:0;opacity:0;transition:opacity var(--gs-pop-dur,300ms) ease,transform var(--gs-pop-dur,300ms) cubic-bezier(.2,.8,.2,1)}'
		. '.gs-pop--shadow-soft .gs-pop__box{box-shadow:0 12px 40px rgba(0,0,0,.3)}.gs-pop--shadow-strong .gs-pop__box{box-shadow:0 30px 90px rgba(0,0,0,.55)}'
		. '.gs-pop--zoom .gs-pop__box{transform:scale(.92)}.gs-pop--slide-up .gs-pop__box{transform:translateY(40px)}.gs-pop--slide-down .gs-pop__box{transform:translateY(-40px)}.gs-pop--slide-left .gs-pop__box{transform:translateX(40px)}.gs-pop--slide-right .gs-pop__box{transform:translateX(-40px)}'
		. '.gs-pop.is-open .gs-pop__box{opacity:1;transform:none}.gs-pop--none .gs-pop__box,.gs-pop--none .gs-pop__overlay{transition:none}'
		. '.gs-pop__close{position:absolute;top:10px;right:12px;z-index:2;width:36px;height:36px;border:0;border-radius:50%;background:rgba(255,255,255,.08);color:inherit;font-size:22px;line-height:36px;cursor:pointer}.gs-pop__close:hover{background:rgba(255,255,255,.16)}'
		. 'html.gs-pop-lock{overflow:hidden}'
		. '@media (prefers-reduced-motion:reduce){.gs-pop__box,.gs-pop__overlay{transition:none!important}}';
}

/** The popups' script: links, triggers, frequency, closing. */
function gend_society_pop_js() {
	return '(function(){var D=document,open=null;'
		. 'function key(s){return "gs_pop_"+s;}'
		. 'function seen(el){var f=el.getAttribute("data-freq");if(f==="always")return false;var k=key(el.getAttribute("data-gs-pop"));try{if(f==="session")return !!sessionStorage.getItem(k);var t=+localStorage.getItem(k)||0;if(!t)return false;if(f==="once")return true;return Date.now()-t<(+el.getAttribute("data-days")||7)*864e5;}catch(e){return false;}}'
		. 'function mark(el){var k=key(el.getAttribute("data-gs-pop"));try{sessionStorage.setItem(k,"1");localStorage.setItem(k,String(Date.now()));}catch(e){}}'
		. 'function device(el){var d=el.getAttribute("data-devices"),m=window.matchMedia("(max-width: 767px)").matches;return d==="all"||(d==="mobile"?m:!m);}'
		. 'function show(el){if(!el||open===el)return;if(open)hide(open);open=el;el.hidden=false;D.documentElement.classList.add("gs-pop-lock");requestAnimationFrame(function(){requestAnimationFrame(function(){el.classList.add("is-open");var b=el.querySelector(".gs-pop__box");if(b)b.focus({preventScroll:true});});});mark(el);el.dispatchEvent(new CustomEvent("gs:popup-open",{bubbles:true}));}'
		. 'function hide(el){if(!el)return;el.classList.remove("is-open");var d=parseInt(getComputedStyle(el).getPropertyValue("--gs-pop-dur"))||0;setTimeout(function(){if(!el.classList.contains("is-open"))el.hidden=true;},d);if(open===el)open=null;D.documentElement.classList.remove("gs-pop-lock");el.dispatchEvent(new CustomEvent("gs:popup-close",{bubbles:true}));}'
		. 'function bySlug(s){return D.querySelector(\'[data-gs-pop="\'+String(s).replace(/"/g,"")+\'"]\');}'
		. 'window.gsPopup={open:function(s){show(bySlug(s));},close:function(){hide(open);}};'
		. 'D.addEventListener("click",function(e){var t=e.target;if(!t.closest)return;'
		. 'var c=t.closest("[data-gs-popup-close],a[href=\'#close-popup\']");if(c&&open&&open.contains(c)){e.preventDefault();hide(open);return;}'
		. 'if(open&&t.classList.contains("gs-pop__overlay")&&open.getAttribute("data-close-ov")!=="no"){hide(open);return;}'
		. 'var a=t.closest("[data-gs-popup],a[href*=\'#popup-\']");if(!a)return;var s=a.getAttribute("data-gs-popup")||(a.getAttribute("href")||"").split("#popup-")[1];var el=s&&bySlug(s);if(el){e.preventDefault();show(el);}});'
		. 'D.addEventListener("keydown",function(e){if(e.key==="Escape"&&open&&open.getAttribute("data-close-esc")!=="no")hide(open);});'
		. 'function auto(){D.querySelectorAll("[data-gs-pop]").forEach(function(el){if(!device(el))return;var tr=el.getAttribute("data-trigger");if(tr==="click"||seen(el))return;'
		. 'if(tr==="load")setTimeout(function(){if(!open)show(el);},(+el.getAttribute("data-delay")||0)*1000);'
		. 'else if(tr==="scroll"){var p=+el.getAttribute("data-scroll")||50,f=function(){var h=D.documentElement;if((h.scrollTop+innerHeight)/h.scrollHeight*100>=p){removeEventListener("scroll",f);if(!open)show(el);}};addEventListener("scroll",f,{passive:true});}'
		. 'else if(tr==="exit"){var x=function(e){if(e.clientY<=0){D.removeEventListener("mouseout",x);if(!open)show(el);}};D.addEventListener("mouseout",x);}});'
		. 'var h=(window.__gsPopHash||location.hash||"").match(/^#popup-([\w-]+)/),q=new URLSearchParams(location.search).get("popup");if(h||q)show(bySlug(h?h[1]:q));}'
		. 'if(D.readyState!=="loading")auto();else D.addEventListener("DOMContentLoaded",auto);})();';
}

// Some pages tidy the address before the footer runs: keep a #popup-<slug> from the very start of the page.
add_action(
	'wp_head',
	static function () {
		echo '<script>window.__gsPopHash=location.hash;</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script.
	},
	-1000
);

/* ── The builder: the popup drawn at its size, on its overlay ──────────── */

add_filter(
	'gend_builder_canvas_frame',
	static function ( $frame, $post ) {
		if ( ! $post || GEND_SOCIETY_POPUP_TYPE !== $post->post_type ) {
			return $frame;
		}
		$s    = gend_society_pop_get( $post->ID );
		$vars = '--gs-pop-w:' . (int) $s['width'] . 'px;--gs-pop-pad:' . (int) $s['padding'] . 'px;--gs-pop-r:' . (int) $s['radius'] . 'px;--gs-pop-ov:' . $s['overlay_color'] . ';--gs-pop-ov-o:' . ( (int) $s['overlay_opacity'] / 100 )
			. ( '' !== $s['background'] ? ';--gs-pop-bg:' . $s['background'] : '' ) . ( '' !== $s['text'] ? ';--gs-pop-fg:' . $s['text'] : '' );
		$css  = '<style>.gs-pop-canvas{position:relative;min-height:calc(100vh - 40px);display:flex;align-items:center;justify-content:center;padding:40px 20px;box-sizing:border-box}'
			. '.gs-pop-canvas::before{content:"";position:absolute;inset:0;background:var(--gs-pop-ov);opacity:var(--gs-pop-ov-o)}'
			. '.gs-pop-canvas .gs-pop__box{position:relative;width:min(var(--gs-pop-w),100%);box-sizing:border-box;padding:var(--gs-pop-pad);border-radius:var(--gs-pop-r);background:var(--gs-pop-bg,var(--wp--preset--color--base,#0f1220));color:var(--gs-pop-fg,inherit);box-shadow:0 30px 90px rgba(0,0,0,.55)}'
			. '.gs-pop-canvas #gsb-root{max-width:none!important;padding:0!important;margin:0!important}'
			. '.gs-pop-canvas .gs-pop__close{position:absolute;top:10px;right:12px;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.08);color:inherit;display:grid;place-items:center;font-size:22px;pointer-events:none}</style>';
		return array(
			$css . '<div class="gs-pop-canvas" style="' . esc_attr( $vars ) . '"><div class="gs-pop__box">' . ( 'yes' === $s['close_button'] ? '<span class="gs-pop__close" aria-hidden="true">&times;</span>' : '' ),
			'</div></div>',
		);
	},
	10,
	2
);

// Link targets for the builder's link settings.
add_filter(
	'gend_society_lb_popups',
	static function ( $list ) {
		foreach ( get_posts( array( 'post_type' => GEND_SOCIETY_POPUP_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
			$list[] = array(
				'href'  => '#popup-' . gend_society_pop_slug( $p ),
				'title' => get_the_title( $p ) ? get_the_title( $p ) : gend_society_pop_slug( $p ),
			);
		}
		return $list;
	}
);

/* ── Starting designs ──────────────────────────────────────────────────── */

/**
 * Content for a new popup.
 *
 * @param string $tpl   blank|newsletter|announcement|offer|contact.
 * @param string $title Popup name.
 * @return string
 */
function gend_society_pop_template( $tpl, $title ) {
	$h   = esc_html( $title );
	$sec = static function ( $inner ) {
		return "<!-- wp:html -->\n" . '<section data-gsb="section" class="gsb-section"><div data-gsb="container" class="gsb-c" style="align-items:center;text-align:center;gap:14px">' . $inner . '</div></section>' . "\n<!-- /wp:html -->";
	};
	switch ( $tpl ) {
		case 'newsletter':
			return $sec( '<p class="gsb-eyebrow">' . esc_html__( 'Newsletter', 'gend-society' ) . '</p><h2>' . esc_html__( 'Get the good stuff first', 'gend-society' ) . '</h2><p>' . esc_html__( 'One short email a week. No spam, unsubscribe any time.', 'gend-society' ) . '</p><div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="Talk Flows Form"><div data-gs-live-block="gend-society/live-talk-flows-form"></div></div>' );
		case 'announcement':
			return $sec( '<p class="gsb-eyebrow">' . esc_html__( 'New', 'gend-society' ) . '</p><h2>' . $h . '</h2><p>' . esc_html__( 'Tell visitors what changed and why it matters to them.', 'gend-society' ) . '</p><a class="gsb-btn gsb-btn--primary" href="#">' . esc_html__( 'See what’s new', 'gend-society' ) . '</a>' );
		case 'offer':
			return $sec( '<p class="gsb-eyebrow">' . esc_html__( 'Limited offer', 'gend-society' ) . '</p><h2>' . esc_html__( '20% off your first month', 'gend-society' ) . '</h2><p>' . esc_html__( 'Use the code below at checkout.', 'gend-society' ) . '</p><p style="font-size:28px;font-weight:800;letter-spacing:.12em">WELCOME20</p><a class="gsb-btn gsb-btn--primary" href="/shop/">' . esc_html__( 'Shop now', 'gend-society' ) . '</a><a class="gsb-btn gsb-btn--ghost" href="#close-popup">' . esc_html__( 'No thanks', 'gend-society' ) . '</a>' );
		case 'contact':
			return $sec( '<h2>' . esc_html__( 'Talk to us', 'gend-society' ) . '</h2><p>' . esc_html__( 'Ask anything - we usually answer within the hour.', 'gend-society' ) . '</p><div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="Talk Flows Chat Form"><div data-gs-live-block="gend-society/live-talk-flows-chat-form"></div></div>' );
	}
	return $sec( '<h2>' . $h . '</h2><p>' . esc_html__( 'Add anything here: text, images, forms, live blocks.', 'gend-society' ) . '</p>' );
}

/* ── Design Studio: the Popups panel ───────────────────────────────────── */

add_filter(
	'gend_society_studio_sections',
	static function ( $sections ) {
		foreach ( $sections as $i => $sec ) {
			if ( isset( $sec['id'] ) && 'app' === $sec['id'] && ! empty( $sec['groups'][0]['items'] ) ) {
				$sections[ $i ]['groups'][0]['items'][] = array(
					'id'    => 'popups',
					'label' => __( 'Popups', 'gend-society' ),
					'kind'  => 'panel',
					'panel' => 'popups',
				);
			}
		}
		return $sections;
	}
);

add_action(
	'admin_enqueue_scripts',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
		if ( ! isset( $_GET['page'] ) || 'gs-design-studio' !== $_GET['page'] ) {
			return;
		}
		$js = 'assets/popups-panel.js';
		wp_enqueue_script( 'gs-popups-panel', GEND_SOCIETY_URL . $js, array( 'wp-i18n' ), GEND_SOCIETY_VERSION . '.' . (int) @filemtime( GEND_SOCIETY_DIR . $js ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	},
	5
);

/**
 * A popup for the panel.
 *
 * @param WP_Post $p Popup.
 * @return array
 */
function gend_society_pop_row( $p ) {
	return array(
		'id'       => (int) $p->ID,
		'title'    => get_the_title( $p ),
		'slug'     => gend_society_pop_slug( $p ),
		'status'   => $p->post_status,
		'settings' => gend_society_pop_get( $p->ID ),
		'editUrl'  => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ),
		'modified' => get_post_modified_time( 'U', true, $p ),
	);
}

add_action(
	'rest_api_init',
	static function () {
		$can  = static function () {
			return current_user_can( 'edit_theme_options' );
		};
		$list = static function () {
			$rows = array();
			foreach ( get_posts( array( 'post_type' => GEND_SOCIETY_POPUP_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) ) as $p ) {
				$rows[] = gend_society_pop_row( $p );
			}
			return $rows;
		};
		register_rest_route(
			'gend-society/v1',
			'/popups',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => static function () use ( $list ) {
						$pages = array();
						foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 300, 'orderby' => 'title', 'order' => 'ASC' ) ) as $pg ) {
							$pages[] = array( (int) $pg->ID, get_the_title( $pg ) ? get_the_title( $pg ) : '#' . $pg->ID );
						}
						$roles = array();
						foreach ( wp_roles()->get_names() as $k => $n ) {
							$roles[] = array( $k, translate_user_role( $n ) );
						}
						return rest_ensure_response(
							array(
								'popups'   => $list(),
								'pages'    => $pages,
								'roles'    => $roles,
								'defaults' => gend_society_pop_defaults(),
								'siteUrl'  => home_url( '/' ),
							)
						);
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) use ( $list ) {
						$title = mb_substr( sanitize_text_field( (string) $r->get_param( 'title' ) ), 0, 80 );
						if ( '' === $title ) {
							return new WP_Error( 'gs_pop_title', __( 'Give the popup a name.', 'gend-society' ), array( 'status' => 400 ) );
						}
						$tpl = sanitize_key( (string) $r->get_param( 'template' ) );
						$id  = wp_insert_post(
							wp_slash(
								array(
									'post_type'    => GEND_SOCIETY_POPUP_TYPE,
									'post_status'  => 'draft',
									'post_title'   => $title,
									'post_name'    => sanitize_title( $title ),
									'post_content' => gend_society_pop_template( $tpl, $title ),
								)
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_popup', wp_slash( wp_json_encode( gend_society_pop_defaults() ) ) );
						return rest_ensure_response( array( 'popup' => gend_society_pop_row( get_post( $id ) ), 'popups' => $list() ) );
					},
				),
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/popups/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$p = get_post( (int) $r['id'] );
						if ( ! $p || GEND_SOCIETY_POPUP_TYPE !== $p->post_type ) {
							return new WP_Error( 'gs_pop_id', __( 'That popup was not found.', 'gend-society' ), array( 'status' => 404 ) );
						}
						$upd = array( 'ID' => $p->ID );
						if ( null !== $r->get_param( 'title' ) && '' !== trim( (string) $r->get_param( 'title' ) ) ) {
							$upd['post_title'] = mb_substr( sanitize_text_field( (string) $r->get_param( 'title' ) ), 0, 80 );
						}
						if ( null !== $r->get_param( 'slug' ) ) {
							$slug = sanitize_title( (string) $r->get_param( 'slug' ) );
							if ( '' !== $slug ) {
								$upd['post_name'] = wp_unique_post_slug( $slug, $p->ID, 'publish', GEND_SOCIETY_POPUP_TYPE, 0 );
							}
						}
						if ( in_array( $r->get_param( 'status' ), array( 'publish', 'draft' ), true ) ) {
							$upd['post_status'] = $r->get_param( 'status' );
						}
						if ( count( $upd ) > 1 ) {
							wp_update_post( wp_slash( $upd ) );
						}
						if ( is_array( $r->get_param( 'settings' ) ) ) {
							update_post_meta( $p->ID, '_gs_popup', wp_slash( wp_json_encode( gend_society_pop_clean( $r->get_param( 'settings' ) ) ) ) );
						}
						return rest_ensure_response( array( 'popup' => gend_society_pop_row( get_post( $p->ID ) ) ) );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$p = get_post( (int) $r['id'] );
						if ( ! $p || GEND_SOCIETY_POPUP_TYPE !== $p->post_type ) {
							return new WP_Error( 'gs_pop_id', __( 'That popup was not found.', 'gend-society' ), array( 'status' => 404 ) );
						}
						wp_trash_post( $p->ID );
						return rest_ensure_response( array( 'deleted' => true ) );
					},
				),
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/popups/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) use ( $list ) {
					$p = get_post( (int) $r['id'] );
					if ( ! $p || GEND_SOCIETY_POPUP_TYPE !== $p->post_type ) {
						return new WP_Error( 'gs_pop_id', __( 'That popup was not found.', 'gend-society' ), array( 'status' => 404 ) );
					}
					/* translators: %s: popup name */
					$title = sprintf( __( '%s (copy)', 'gend-society' ), get_the_title( $p ) );
					$id    = wp_insert_post(
						wp_slash(
							array(
								'post_type'    => GEND_SOCIETY_POPUP_TYPE,
								'post_status'  => 'draft',
								'post_title'   => $title,
								'post_name'    => sanitize_title( $title ),
								'post_content' => $p->post_content,
							)
						),
						true
					);
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					update_post_meta( $id, '_gs_popup', wp_slash( wp_json_encode( gend_society_pop_get( $p->ID ) ) ) );
					return rest_ensure_response( array( 'popups' => $list() ) );
				},
			)
		);
	}
);
