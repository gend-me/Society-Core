<?php
/**
 * My Account: one layout for every tab (owner 2026-12-01: "is there a way to design the layout of the account
 * shortcode or have to edit each tab to match?" … "should be able to design the navigation menu, either vertical or
 * horizontal tabs, decide either ajax or load the page, or make the navigation individual buttons that could be
 * fully styled").
 *
 * - The Account layout (gs_dash_page, meta _gs_acct_layout) is designed once in the GenD Builder: the Account Menu,
 *   the Account Tab Content slot and anything around them. On the site it replaces [woocommerce_my_account]'s output
 *   for signed-in members, on every tab; each tab's own page (Design page) fills the slot.
 * - Account Menu block ([gend_acct_nav]): horizontal or vertical; pills, tabs, underline or plain; colours and
 *   Buttons & motion like every live block. "Make it editable" turns it into individual Button blocks (one per menu
 *   item, data-gs-acct-ep) that are styled one by one; the current tab still lights up (.is-active).
 * - Account Tab Content block ([gend_acct_content]): switching tabs reloads the page, or (ajax) swaps only the
 *   content and keeps the address bar in step.
 * - Making the layout removes the menu copy each tab page carried (revisions kept).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The menu items (studio order, names and hidden tabs applied by WooCommerce's own filter). */
function gend_society_acct_items() {
	return function_exists( 'wc_get_account_menu_items' ) ? (array) wc_get_account_menu_items() : array();
}

/** The tab being shown. */
function gend_society_acct_current() {
	if ( ! function_exists( 'WC' ) || ! WC()->query ) {
		return 'dashboard';
	}
	$ep = (string) WC()->query->get_current_endpoint();
	return '' === $ep ? 'dashboard' : $ep;
}

/** A tab's address. */
function gend_society_acct_url( $ep ) {
	if ( 'customer-logout' === $ep || 'logout' === $ep ) {
		return function_exists( 'wc_logout_url' ) ? wc_logout_url() : wp_logout_url();
	}
	return function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( $ep ) : home_url( '/my-account/' );
}

/**
 * [gend_acct_nav orientation="horizontal|vertical" style="pills|tabs|underline|plain" align="start|center|end|stretch"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_acct_nav( $atts = array() ) {
	$a     = shortcode_atts( array( 'orientation' => 'horizontal', 'style' => 'pills', 'align' => 'start' ), $atts, 'gend_acct_nav' );
	$o     = 'vertical' === $a['orientation'] ? 'vertical' : 'horizontal';
	$style = in_array( $a['style'], array( 'pills', 'tabs', 'underline', 'plain' ), true ) ? $a['style'] : 'pills';
	$align = in_array( $a['align'], array( 'start', 'center', 'end', 'stretch' ), true ) ? $a['align'] : 'start';
	$cur   = gend_society_acct_current();
	$items = '';
	foreach ( gend_society_acct_items() as $ep => $label ) {
		$on     = $ep === $cur;
		$items .= '<a class="gs-acct-nav__item' . ( $on ? ' is-active' : '' ) . '" data-gs-acct-ep="' . esc_attr( $ep ) . '" href="' . esc_url( gend_society_acct_url( $ep ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( wp_strip_all_tags( (string) $label ) ) . '</a>';
	}
	return gend_society_acct_css() . '<nav class="gs-acct-nav is-' . esc_attr( $o ) . ' is-' . esc_attr( $style ) . ' is-align-' . esc_attr( $align ) . '" aria-label="' . esc_attr__( 'Account', 'gend-society' ) . '">' . $items . '</nav>';
}

/**
 * [gend_acct_content mode="reload|ajax"] - the tab's own content.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_acct_content( $atts = array() ) {
	$a    = shortcode_atts( array( 'mode' => 'reload' ), $atts, 'gend_acct_content' );
	$mode = 'ajax' === $a['mode'] ? 'ajax' : 'reload';
	if ( ! function_exists( 'WC' ) ) {
		return '';
	}
	if ( function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() && empty( $GLOBALS['gend_society_acct_rendering'] ) ) {
		// In the builder: the Dashboard tab as a sample, labelled.
		$sample = shortcode_exists( 'woocommerce_my_account' ) ? do_shortcode( '[woocommerce_my_account endpoint="dashboard"]' ) : '';
		return '<div class="gs-acct-content" data-gs-acct-content data-mode="' . esc_attr( $mode ) . '"><p class="gs-field-note">' . esc_html__( 'Each tab’s own page shows here (Design page next to each tab in Store › My Account). Sample: Dashboard.', 'gend-society' ) . '</p>' . $sample . '</div>';
	}
	ob_start();
	if ( function_exists( 'wc_print_notices' ) ) {
		wc_print_notices();
	}
	do_action( 'woocommerce_account_content' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
	return '<div class="gs-acct-content woocommerce" data-gs-acct-content data-mode="' . esc_attr( $mode ) . '"><div class="woocommerce-MyAccount-content">' . ob_get_clean() . '</div></div>' . ( 'ajax' === $mode ? gend_society_acct_script() : '' );
}

/** The menu's look (variables; colours and Buttons & motion from the block's settings sit on top). */
function gend_society_acct_css() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<style id="gs-acct-css">'
		. '.gs-acct-nav{display:flex;flex-wrap:wrap;gap:var(--gan-gap,8px);margin:0 0 20px;padding:var(--gan-pad,0);background:var(--gan-bar,transparent);border-radius:var(--gan-bar-radius,0)}'
		. '.gs-acct-nav.is-vertical{flex-direction:column;flex-wrap:nowrap;min-width:200px}'
		. '.gs-acct-nav.is-align-center{justify-content:center}.gs-acct-nav.is-align-end{justify-content:flex-end}.gs-acct-nav.is-align-stretch>.gs-acct-nav__item{flex:1 1 0;justify-content:center}'
		. '.gs-acct-nav__item{display:inline-flex;align-items:center;gap:8px;padding:var(--gan-pad-y,9px) var(--gan-pad-x,16px);font-weight:500;font-size:var(--gan-size,14px);line-height:1.2;color:var(--gan-color,inherit);text-decoration:none!important;white-space:nowrap;transition:background .2s ease,color .2s ease,border-color .2s ease,transform .2s ease}'
		. '.gs-acct-nav.is-pills .gs-acct-nav__item{border-radius:var(--gan-radius,999px);background:var(--gan-bg,rgba(127,127,127,.10));border:1px solid var(--gan-border,rgba(127,127,127,.22))}'
		. '.gs-acct-nav.is-pills .gs-acct-nav__item.is-active,.gs-acct-nav.is-pills .gs-acct-nav__item:hover{background:var(--gan-active-bg,var(--wp--preset--color--brand-primary,#b608c9));border-color:var(--gan-active-bg,var(--wp--preset--color--brand-primary,#b608c9));color:var(--gan-active-color,#fff)}'
		. '.gs-acct-nav.is-tabs{gap:0;border-bottom:1px solid var(--gan-border,rgba(127,127,127,.25))}.gs-acct-nav.is-tabs.is-vertical{border-bottom:0;border-right:1px solid var(--gan-border,rgba(127,127,127,.25))}'
		. '.gs-acct-nav.is-tabs .gs-acct-nav__item{border:1px solid transparent;border-bottom:0;border-radius:var(--gan-radius,10px) var(--gan-radius,10px) 0 0;margin-bottom:-1px}'
		. '.gs-acct-nav.is-tabs.is-vertical .gs-acct-nav__item{border-radius:var(--gan-radius,10px) 0 0 var(--gan-radius,10px);border:1px solid transparent;border-right:0;margin:0 -1px 0 0}'
		. '.gs-acct-nav.is-tabs .gs-acct-nav__item.is-active{background:var(--gan-active-bg,rgba(127,127,127,.12));border-color:var(--gan-border,rgba(127,127,127,.25));color:var(--gan-active-color,inherit)}'
		. '.gs-acct-nav.is-underline{gap:22px;border-bottom:1px solid var(--gan-border,rgba(127,127,127,.2))}.gs-acct-nav.is-underline .gs-acct-nav__item{padding-left:0;padding-right:0;border-bottom:2px solid transparent;margin-bottom:-1px}'
		. '.gs-acct-nav.is-underline.is-vertical{gap:6px;border-bottom:0}.gs-acct-nav.is-underline.is-vertical .gs-acct-nav__item{border-bottom:0;border-left:2px solid transparent;padding-left:12px}'
		. '.gs-acct-nav.is-underline .gs-acct-nav__item.is-active,.gs-acct-nav.is-underline .gs-acct-nav__item:hover{border-color:var(--gan-active-bg,var(--wp--preset--color--brand-primary,#b608c9));color:var(--gan-active-color,inherit)}'
		. '.gs-acct-nav.is-plain .gs-acct-nav__item.is-active{color:var(--gan-active-bg,var(--wp--preset--color--brand-primary,#b608c9));font-weight:700}'
		// Individual buttons (the menu made editable): the current one, and while the next tab loads.
		. '.gs-acct-btn.is-active{box-shadow:inset 0 0 0 2px var(--gan-active-bg,var(--wp--preset--color--brand-primary,#b608c9))}'
		. '.gs-acct-content.is-loading{opacity:.45;transition:opacity .2s ease;pointer-events:none}'
		. '.gs-acct-row{display:flex;gap:24px;align-items:flex-start}.gs-acct-row>.gs-acct-main{flex:1 1 auto;min-width:0}'
		. '@media (max-width:780px){.gs-acct-row{flex-direction:column}.gs-acct-nav.is-vertical{flex-direction:row;flex-wrap:wrap;min-width:0}}'
		. '</style>';
}

/** Switching tabs without a reload (content block in ajax mode). */
function gend_society_acct_script() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<script>(function(){if(window.__gsAcct)return;window.__gsAcct=1;'
		. 'function box(){return document.querySelector("[data-gs-acct-content][data-mode=ajax]");}'
		. 'function mark(ep){document.querySelectorAll("[data-gs-acct-ep]").forEach(function(a){var on=a.getAttribute("data-gs-acct-ep")===ep;a.classList.toggle("is-active",on);if(on)a.setAttribute("aria-current","page");else a.removeAttribute("aria-current");});}'
		. 'function run(scope){scope.querySelectorAll("script").forEach(function(old){var s=document.createElement("script");[].slice.call(old.attributes).forEach(function(at){s.setAttribute(at.name,at.value);});s.text=old.text;old.parentNode.replaceChild(s,old);});}'
		. 'function go(url,ep,push){var b=box();if(!b){location.href=url;return;}b.classList.add("is-loading");fetch(url,{credentials:"same-origin"}).then(function(r){return r.text();}).then(function(html){var d=new DOMParser().parseFromString(html,"text/html");var n=d.querySelector("[data-gs-acct-content]");if(!n){location.href=url;return;}'
		. 'd.querySelectorAll("head link[rel=stylesheet]").forEach(function(l){if(l.href&&!document.querySelector("link[href=\""+l.href+"\"]"))document.head.appendChild(l.cloneNode());});'
		. 'b.innerHTML=n.innerHTML;b.classList.remove("is-loading");run(b);mark(ep);if(push)history.pushState({gsAcct:ep},"",url);if(d.title)document.title=d.title;var t=b.getBoundingClientRect().top;if(t<0)window.scrollBy({top:t-90,behavior:"smooth"});document.dispatchEvent(new CustomEvent("gs:acct-tab",{detail:{tab:ep}}));}).catch(function(){location.href=url;});}'
		. 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[data-gs-acct-ep]");if(!a||!box()||e.metaKey||e.ctrlKey||e.shiftKey||e.button!==0)return;var ep=a.getAttribute("data-gs-acct-ep");if(ep==="customer-logout")return;e.preventDefault();go(a.href,ep,true);});'
		. 'window.addEventListener("popstate",function(e){if(e.state&&e.state.gsAcct&&box())go(location.href,e.state.gsAcct,false);});'
		. 'if(box())history.replaceState({gsAcct:(document.querySelector("[data-gs-acct-ep].is-active")||{getAttribute:function(){return "dashboard";}}).getAttribute("data-gs-acct-ep")},"",location.href);'
		. '})();</script>';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_acct_nav', 'gend_society_acct_nav' );
		add_shortcode( 'gend_acct_content', 'gend_society_acct_content' );
	},
	5
);

/* ── Blocks ────────────────────────────────────────────────────────────── */

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['account-nav']         = array( 'tag' => 'gend_acct_nav', 'category' => 'gend-account' );
		$blocks['account-tab-content'] = array( 'tag' => 'gend_acct_content', 'category' => 'gend-account' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_acct_nav']     = array( 'label' => __( 'Account Menu', 'gend-society' ), 'description' => __( 'The My Account menu: horizontal or vertical, pills, tabs, underline or plain. Make it editable to style every menu item as its own button.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		$info['gend_acct_content'] = array( 'label' => __( 'Account Tab Content', 'gend-society' ), 'description' => __( 'Where each My Account tab shows its content. Switch tabs by loading the page or without a reload.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		if ( 'gend_acct_nav' === $tag ) {
			return array( array( 'name' => 'orientation', 'default' => 'horizontal' ), array( 'name' => 'style', 'default' => 'pills' ), array( 'name' => 'align', 'default' => 'start' ) );
		}
		if ( 'gend_acct_content' === $tag ) {
			return array( array( 'name' => 'mode', 'default' => 'reload' ) );
		}
		return $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$opts['gend_acct_nav']['orientation'] = array( array( 'horizontal', __( 'Horizontal', 'gend-society' ) ), array( 'vertical', __( 'Vertical', 'gend-society' ) ) );
		$opts['gend_acct_nav']['style']       = array( array( 'pills', __( 'Pills', 'gend-society' ) ), array( 'tabs', __( 'Tabs', 'gend-society' ) ), array( 'underline', __( 'Underline', 'gend-society' ) ), array( 'plain', __( 'Plain links', 'gend-society' ) ) );
		$opts['gend_acct_nav']['align']       = array( array( 'start', __( 'Start', 'gend-society' ) ), array( 'center', __( 'Centre', 'gend-society' ) ), array( 'end', __( 'End', 'gend-society' ) ), array( 'stretch', __( 'Fill the width', 'gend-society' ) ) );
		$opts['gend_acct_content']['mode']    = array( array( 'reload', __( 'Load the page', 'gend-society' ) ), array( 'ajax', __( 'Without reloading (ajax)', 'gend-society' ) ) );
		return $opts;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$schema['gend_acct_nav'] = array(
			'textNodes' => true,
			'colors'    => array(
				'bar'      => array( __( 'Menu background', 'gend-society' ), array( '--gan-bar' ), array() ),
				'item'     => array( __( 'Items', 'gend-society' ), array( '--gan-bg' ), array() ),
				'itemtxt'  => array( __( 'Item text', 'gend-society' ), array( '--gan-color' ), array() ),
				'active'   => array( __( 'Active item', 'gend-society' ), array( '--gan-active-bg' ), array() ),
				'acttxt'   => array( __( 'Active item text', 'gend-society' ), array( '--gan-active-color' ), array() ),
				'border'   => array( __( 'Borders', 'gend-society' ), array( '--gan-border' ), array() ),
			),
			'sections'  => array(),
		);
		return $schema;
	},
	40
);

// "Make it editable" on the Account Menu: one Button block per menu item (styled one by one; the current tab lights up).
add_filter(
	'gend_society_lf_layouts_extra',
	static function ( $layouts ) {
		$btns = '';
		foreach ( gend_society_acct_items() as $ep => $label ) {
			$btns .= '<a data-gsb="widget" data-gsb-kind="button" class="gsb-btn gs-acct-btn" data-gs-acct-ep="' . esc_attr( $ep ) . '" href="#' . esc_attr( $ep ) . '">' . esc_html( wp_strip_all_tags( (string) $label ) ) . '</a>';
		}
		$layouts['gend-society/live-account-nav'] = '<div data-gsb="container" class="gsb-c gs-acct-buttons" style="flex-direction:row;flex-wrap:wrap;gap:8px;padding:0;align-items:center;">' . $btns . '</div>';
		return $layouts;
	},
	30
);

/* ── The layout page ───────────────────────────────────────────────────── */

/** The account layout page. */
function gend_society_acct_layout( $any = false ) {
	$ids = get_posts(
		array(
			'post_type'      => 'gs_dash_page',
			'post_status'    => $any ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_gs_acct_layout', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one post.
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? get_post( (int) $ids[0] ) : null;
}

/** Its starting design: the menu on top, then the tab. */
function gend_society_acct_layout_default() {
	$ph = static function ( $slug, $label, array $atts ) {
		return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '"><div data-gs-live-block="gend-society/live-' . $slug . '" data-gs-attrs=\'' . wp_json_encode( array( 'atts' => $atts ) ) . '\'></div></div>';
	};
	return "<!-- wp:html -->\n" . '<section data-gsb="section" class="gsb-section alignfull gs-acct-layout" style="padding:32px 28px 0;gap:4px;">'
		. $ph( 'account-nav', __( 'Account Menu', 'gend-society' ), array( 'orientation' => 'horizontal', 'style' => 'pills' ) )
		. $ph( 'account-tab-content', __( 'Account Tab Content', 'gend-society' ), array( 'mode' => 'reload' ) )
		. "</section>\n<!-- /wp:html -->";
}

// On the site: the layout replaces the account's own output for signed-in members (every tab).
add_filter(
	'pre_do_shortcode_tag',
	static function ( $out, $tag, $attr ) {
		if ( 'woocommerce_my_account' !== $tag || ! empty( $GLOBALS['gend_society_acct_rendering'] ) || ! is_user_logged_in() || ( is_array( $attr ) && ! empty( $attr['endpoint'] ) ) ) {
			return $out;
		}
		$p = gend_society_acct_layout();
		if ( ! $p ) {
			return $out;
		}
		$GLOBALS['gend_society_acct_rendering'] = true;
		$html                                   = do_shortcode( do_blocks( $p->post_content ) );
		$GLOBALS['gend_society_acct_rendering'] = false;
		// Individual menu buttons: their #tab links become the tab addresses; the current one lights up.
		$cur  = gend_society_acct_current();
		$html = preg_replace_callback(
			'#<a\b([^>]*\bdata-gs-acct-ep="([\w-]+)"[^>]*)>#',
			static function ( $m ) use ( $cur ) {
				$tag = preg_replace( '#\bhref="[^"]*"#', 'href="' . esc_url( gend_society_acct_url( $m[2] ) ) . '"', $m[0] );
				if ( $m[2] === $cur && false === strpos( $tag, 'is-active' ) ) {
					$tag = preg_replace( '#\bclass="([^"]*)"#', 'class="$1 is-active" aria-current="page"', $tag, 1 );
				}
				return $tag;
			},
			$html
		);
		return '<div class="woocommerce gs-acct">' . gend_society_acct_css() . $html . '</div>';
	},
	20,
	3
);

/**
 * Takes the menu copy out of the tab pages (the layout shows it once now). Revisions are kept.
 *
 * @return int[] Page ids changed.
 */
function gend_society_acct_strip_menus() {
	$saved   = (array) get_option( 'gend_society_wc_endpoint_pages', array() );
	$changed = array();
	foreach ( $saved as $ep => $pid ) {
		$p = get_post( (int) $pid );
		if ( ! $p || 'page' !== $p->post_type || ! function_exists( 'gend_society_ldp_find' ) ) {
			continue;
		}
		$c = (string) $p->post_content;
		// The menu row: a container holding only button links to #tabs.
		if ( ! preg_match_all( '#<div data-gsb="container"[^>]*>#', $c, $opens, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}
		foreach ( $opens[0] as $o ) {
			$el = gend_society_ldp_find( $c, preg_quote( $o[0], '#' ), $o[1] );
			if ( ! $el || $el[0] !== $o[1] ) {
				continue;
			}
			$inner = substr( $c, $el[0] + strlen( $o[0] ), $el[1] - $el[0] - strlen( $o[0] ) - 6 );
			$rest  = trim( preg_replace( '#<a\b[^>]*class="gsb-btn[^"]*"[^>]*href="\#[\w-]+"[^>]*>[^<]*</a>#', '', $inner ) );
			if ( '' === $rest && preg_match_all( '#href="\#[\w-]+"#', $inner ) >= 3 ) {
				wp_save_post_revision( $p->ID );
				$c = substr( $c, 0, $el[0] ) . substr( $c, $el[1] );
				wp_update_post( wp_slash( array( 'ID' => $p->ID, 'post_content' => $c ) ) );
				$changed[] = (int) $p->ID;
				break;
			}
		}
	}
	return $changed;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/account-layout',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function () {
					$p        = gend_society_acct_layout( true );
					$stripped = array();
					if ( ! $p ) {
						$id = wp_insert_post(
							wp_slash(
								array(
									'post_type'    => 'gs_dash_page',
									'post_status'  => 'publish',
									'post_title'   => __( 'Account layout', 'gend-society' ),
									'post_content' => gend_society_acct_layout_default(),
								)
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_acct_layout', '1' );
						$p        = get_post( $id );
						$stripped = gend_society_acct_strip_menus();
					}
					return rest_ensure_response(
						array(
							'pageId'   => (int) $p->ID,
							'editUrl'  => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ),
							'stripped' => $stripped,
						)
					);
				},
			)
		);
	}
);

// The My Account panel shows the layout card.
add_filter(
	'gend_society_dp_area_data',
	static function ( $out ) {
		if ( empty( $out['wcMenu'] ) && false === strpos( (string) wp_json_encode( $out ), 'woocommerce_my_account' ) ) {
			return $out;
		}
		$p                    = gend_society_acct_layout( true );
		$out['accountLayout'] = array(
			'pageId'  => $p ? (int) $p->ID : 0,
			'editUrl' => $p ? admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) : '',
		);
		return $out;
	},
	40
);


/* ── Account Tab block (owner 2026-12-01: "editing any pages on the my-account page is just showing inactive widget
 * blocks that can't be edited") ──────────────────────────────────────────────────────────────────────────────
 * One tab's own content (orders table, address and account forms, downloads, payment methods, the wallet…) as a GenD
 * block with the account's colours and parts, every label renamable and Buttons & motion. These are WooCommerce's
 * working forms and lists, so they stay live (never fixed text). */

/**
 * [gend_acct_tab endpoint="orders"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_acct_tab( $atts = array() ) {
	$a  = shortcode_atts( array( 'endpoint' => 'dashboard' ), $atts, 'gend_acct_tab' );
	$ep = sanitize_key( (string) $a['endpoint'] );
	return shortcode_exists( 'woocommerce_my_account' ) ? do_shortcode( '[woocommerce_my_account endpoint="' . esc_attr( '' === $ep ? 'dashboard' : $ep ) . '"]' ) : '';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_acct_tab', 'gend_society_acct_tab' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['account-tab'] = array( 'tag' => 'gend_acct_tab', 'category' => 'gend-account' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_acct_tab'] = array( 'label' => __( 'Account Tab', 'gend-society' ), 'description' => __( 'One My Account tab’s own content (orders, addresses, account details, downloads, payment methods, wallet…), live for each member.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_acct_tab' === $tag ? array( array( 'name' => 'endpoint', 'default' => 'dashboard' ) ) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$list = array();
		foreach ( gend_society_acct_items() as $ep => $label ) {
			if ( 'customer-logout' !== $ep ) {
				$list[] = array( $ep, wp_strip_all_tags( (string) $label ) );
			}
		}
		$opts['gend_acct_tab']['endpoint'] = $list;
		return $opts;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$base                    = isset( $schema['woocommerce_my_account'] ) ? $schema['woocommerce_my_account'] : array( 'colors' => array(), 'sections' => array() );
		$schema['gend_acct_tab'] = array(
			'textNodes' => true,
			'colors'    => isset( $base['colors'] ) ? $base['colors'] : array(),
			'sections'  => array_values(
				array_filter(
					isset( $base['sections'] ) ? (array) $base['sections'] : array(),
					static function ( $s ) {
						return 0 !== strpos( (string) ( $s['key'] ?? '' ), 'wc-' ); // The menu items belong to the Account Menu.
					}
				)
			),
		);
		return $schema;
	},
	45
);

/**
 * The Account Tab placeholder for a tab page.
 *
 * @param string $ep Tab.
 * @return string
 */
function gend_society_acct_tab_widget( $ep ) {
	$items = gend_society_acct_items();
	$label = isset( $items[ $ep ] ) ? wp_strip_all_tags( (string) $items[ $ep ] ) : ucwords( str_replace( '-', ' ', $ep ) );
	return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '"><div data-gs-live-block="gend-society/live-account-tab" data-gs-attrs=\'' . wp_json_encode( array( 'atts' => array( 'endpoint' => $ep ) ) ) . '\'></div></div>';
}

/**
 * Tab pages: their bare account shortcode widget becomes the Account Tab block (revisions kept).
 *
 * @return int[] Pages changed.
 */
function gend_society_acct_tab_upgrade() {
	$changed = array();
	foreach ( (array) get_option( 'gend_society_wc_endpoint_pages', array() ) as $ep => $pid ) {
		$p = get_post( (int) $pid );
		if ( ! $p || 'page' !== $p->post_type ) {
			continue;
		}
		$c   = (string) $p->post_content;
		$new = preg_replace_callback(
			'#<div data-gsb="widget" data-gsb-kind="live" class="gsb-live"[^>]*><div class="gsb-live-src">\[woocommerce_my_account endpoint=(?:"|&quot;)([\w-]+)(?:"|&quot;)\]</div>(?:<div class="gsb-live-preview".*?</div>)?</div>#s',
			static function ( $m ) {
				return gend_society_acct_tab_widget( $m[1] );
			},
			$c
		);
		if ( $new !== $c && null !== $new ) {
			wp_save_post_revision( $p->ID );
			wp_update_post( wp_slash( array( 'ID' => $p->ID, 'post_content' => $new ) ) );
			$changed[] = (int) $p->ID;
		}
	}
	return $changed;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/account-tabs/upgrade',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function () {
					return rest_ensure_response( array( 'changed' => gend_society_acct_tab_upgrade() ) );
				},
			)
		);
	}
);

// The account's own card lists as blocks too (orders, downloads, payment methods): colours, every label renamable,
// Buttons & motion. The builder turns their bare widgets into these blocks when a page opens.
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( array( 'account-orders' => 'gend_order_cards', 'account-downloads' => 'gend_download_cards', 'account-payment-methods' => 'gend_payment_cards' ) as $slug => $tag ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $slug ] = array( 'tag' => $tag, 'category' => 'gend-account' );
			}
		}
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$names = array(
			'gend_order_cards'    => array( __( 'Account Orders', 'gend-society' ), __( 'The member’s orders as cards, with pay, view and cancel.', 'gend-society' ) ),
			'gend_download_cards' => array( __( 'Account Downloads', 'gend-society' ), __( 'The member’s downloads as cards.', 'gend-society' ) ),
			'gend_payment_cards'  => array( __( 'Account Payment Methods', 'gend-society' ), __( 'The member’s saved payment methods.', 'gend-society' ) ),
		);
		foreach ( $names as $tag => $n ) {
			$info[ $tag ] = array_merge( isset( $info[ $tag ] ) ? (array) $info[ $tag ] : array(), array( 'label' => $n[0], 'description' => $n[1] ) ) + array( 'shows' => array(), 'audience' => '' );
		}
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$base = isset( $schema['gend_acct_tab'] ) ? $schema['gend_acct_tab'] : array( 'textNodes' => true, 'colors' => array(), 'sections' => array() );
		foreach ( array( 'gend_order_cards', 'gend_download_cards', 'gend_payment_cards' ) as $tag ) {
			$schema[ $tag ] = array(
				'textNodes' => true,
				'colors'    => isset( $schema[ $tag ]['colors'] ) && $schema[ $tag ]['colors'] ? $schema[ $tag ]['colors'] : $base['colors'],
				'sections'  => isset( $schema[ $tag ]['sections'] ) ? $schema[ $tag ]['sections'] : array(),
			);
		}
		return $schema;
	},
	46
);
