<?php
/**
 * The My Account dashboard of a member web app.
 *
 * A sub-site set up through the chat (gend_society_sb_scoped()) gets its WooCommerce account as a dashboard in the
 * web app's own style guide: a greeting header, stat tiles that link to their sections, quick actions, recent orders,
 * a user block above the menu, a title and help line on each page, and designed empty states. Everything is
 * rendered by PHP on the page request from WooCommerce / WordPress functions: no new AJAX or REST route, no new
 * data collected or sent anywhere, and no change to checkout, cart, payment or the account's endpoint slugs.
 *
 * The look is assets/account-dashboard.css, keyed to the style guide's colours (the theme's palette variables), its
 * font roles and the design DNA classes on <body>. gend.me's own site (the main site) is never scoped: nothing here
 * adds a class, a stylesheet, a hook or markup there.
 *
 * Hooks used:
 *   body_class                       gs-acct-dash on a web app's account page (the stylesheet's scope)
 *   wp_enqueue_scripts (100)         the stylesheet, after store-pages.css and brand-dashboards.css
 *   woocommerce_before_account_navigation   the user block above the menu
 *   woocommerce_account_content (4, 6, 11)  the dashboard (or a page title), the Invoices/Downloads/Assets panel frame
 *   woocommerce_my_account_my_orders_column_order-status   a status chip in the orders list
 *   woocommerce_before_account_orders / _downloads, woocommerce_account_subscriptions_endpoint (9)   empty states
 *   wp_footer                        scrolls the phone menu to the current page (no data, no requests)
 *
 * @package GendSociety
 */

defined( 'ABSPATH' ) || exit;

/** Is this a web app's My Account page? The main site (gend.me) is not. */
function gend_society_ad_on() {
	static $on = null;
	if ( null === $on ) {
		$on = function_exists( 'is_account_page' ) && function_exists( 'gend_society_sb_scoped' ) && ! is_admin() && is_account_page() && gend_society_sb_scoped();
	}
	return $on;
}

add_filter( 'body_class', 'gend_society_ad_body_class' );
/** The stylesheet's scope. */
function gend_society_ad_body_class( $classes ) {
	if ( gend_society_ad_on() ) {
		$classes[] = 'gs-acct-dash';
	}
	return $classes;
}

add_action( 'wp_enqueue_scripts', 'gend_society_ad_css', 100 );
/** The dashboard's stylesheet, after the store's and the brand dashboards' own. */
function gend_society_ad_css() {
	if ( ! gend_society_ad_on() ) {
		return;
	}
	$deps = array();
	foreach ( array( 'gend-society-store-pages', 'gend-society-brand-dashboards' ) as $handle ) {
		if ( wp_style_is( $handle, 'enqueued' ) ) {
			$deps[] = $handle;
		}
	}
	wp_enqueue_style( 'gend-society-account-dashboard', GEND_SOCIETY_URL . 'assets/account-dashboard.css', $deps, GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/account-dashboard.css' ) );
}

add_action( 'wp', 'gend_society_ad_hooks' );
/** The hooks that change what an account page prints are added only where they apply. */
function gend_society_ad_hooks() {
	if ( ! gend_society_ad_on() || ! is_user_logged_in() ) {
		return;
	}
	add_action( 'woocommerce_before_account_navigation', 'gend_society_ad_user_block' );
	add_action( 'woocommerce_account_content', 'gend_society_ad_content_open', 4 );
	add_action( 'woocommerce_account_content', 'gend_society_ad_content_mid', 6 );
	add_action( 'woocommerce_account_content', 'gend_society_ad_content_close', 11 );
	add_action( 'woocommerce_my_account_my_orders_column_order-status', 'gend_society_ad_order_status_cell' );
	add_action( 'woocommerce_before_account_orders', 'gend_society_ad_orders_empty' );
	add_action( 'woocommerce_before_account_downloads', 'gend_society_ad_downloads_empty' );
	add_action( 'woocommerce_account_subscriptions_endpoint', 'gend_society_ad_subscriptions_empty', 9 );
	add_action( 'wp_footer', 'gend_society_ad_footer_js', 30 );
}

// ---- Icons ----

/** Icon bodies on a 24 x 24 grid, drawn with the current colour (stroke only). */
function gend_society_ad_icons() {
	return array(
		'home' => "<path d='M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z'/>",
		'wallet' => "<rect x='2' y='6' width='20' height='14' rx='2'/><path d='M2 10h20'/><circle cx='17' cy='15' r='1.5'/>",
		'orders' => "<path d='M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z'/><path d='M3 6h18'/><path d='M16 10a4 4 0 0 1-8 0'/>",
		'projects' => "<rect x='3' y='3' width='18' height='18' rx='2'/><path d='M9 3v18'/><path d='M15 3v18'/><path d='M3 9h6'/><path d='M15 14h6'/>",
		'subscriptions' => "<path d='m17 2 4 4-4 4'/><path d='M3 11v-1a4 4 0 0 1 4-4h14'/><path d='m7 22-4-4 4-4'/><path d='M21 13v1a4 4 0 0 1-4 4H3'/>",
		'downloads' => "<path d='M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4'/><path d='m7 10 5 5 5-5'/><path d='M12 15V3'/>",
		'address' => "<path d='M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z'/><circle cx='12' cy='10' r='3'/>",
		'user' => "<path d='M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2'/><circle cx='12' cy='7' r='4'/>",
		'gift' => "<rect x='3' y='8' width='18' height='4' rx='1'/><path d='M12 8v13'/><path d='M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7'/><path d='M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5'/>",
		'logout' => "<path d='M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4'/><path d='m16 17 5-5-5-5'/><path d='M21 12H9'/>",
		'shop' => "<path d='m3 9 1.5-5h15L21 9'/><path d='M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0'/><path d='M5 21V12'/><path d='M19 21V12'/><path d='M3 21h18'/>",
		'arrow' => "<path d='M5 12h14'/><path d='m13 6 6 6-6 6'/>",
		'inbox' => "<path d='M22 12h-6l-2 3h-4l-2-3H2'/><path d='M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z'/>",
		'card' => "<rect x='2' y='5' width='20' height='14' rx='2'/><path d='M2 10h20'/>",
		'award' => "<circle cx='12' cy='8' r='6'/><path d='M15.5 13.5 17 22l-5-3-5 3 1.5-8.5'/>",
		'trend' => "<path d='m22 7-8.5 8.5-5-5L2 17'/><path d='M16 7h6v6'/>",
		'grid' => "<rect x='3' y='3' width='7' height='7' rx='1'/><rect x='14' y='3' width='7' height='7' rx='1'/><rect x='14' y='14' width='7' height='7' rx='1'/><rect x='3' y='14' width='7' height='7' rx='1'/>",
	);
}

/** An inline SVG icon in the current text colour. */
function gend_society_ad_icon( $name, $size = 20 ) {
	$icons = gend_society_ad_icons();
	$body  = isset( $icons[ $name ] ) ? $icons[ $name ] : $icons['grid'];
	return '<svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup from the list above
}

// ---- Who is looking ----

/** The first name, or the display name. */
function gend_society_ad_name( $user ) {
	$first = trim( (string) $user->first_name );
	return '' !== $first ? $first : (string) $user->display_name;
}

/** The member's avatar. Only a picture this site itself holds is used; anything else (a third party's picture service) is replaced by the initial, so no new request leaves the site. */
function gend_society_ad_avatar( $user, $size = 48 ) {
	$name = gend_society_ad_name( $user );
	$init = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
	$url  = get_avatar_url( (int) $user->ID, array( 'size' => (int) $size * 2 ) );
	$own  = array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( content_url(), PHP_URL_HOST ), wp_parse_url( network_home_url(), PHP_URL_HOST ) );
	$img  = $url && in_array( wp_parse_url( $url, PHP_URL_HOST ), $own, true ) ? '<img src="' . esc_url( $url ) . '" alt="" width="' . (int) $size . '" height="' . (int) $size . '" loading="lazy" decoding="async">' : '';
	return '<span class="gs-acct-avatar" aria-hidden="true"><span>' . esc_html( $init ) . '</span>' . $img . '</span>';
}

/** The small account block above the menu. */
function gend_society_ad_user_block() {
	$user = wp_get_current_user();
	if ( ! $user->exists() ) {
		return;
	}
	echo '<div class="gs-acct-user">' . gend_society_ad_avatar( $user, 44 ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
		. '<div class="gs-acct-user__who"><strong>' . esc_html( $user->display_name ) . '</strong><span>' . esc_html( $user->user_email ) . '</span></div></div>';
}

// ---- The numbers ----

/** What the member has, for the tiles and the recent orders. Computed once per request from WooCommerce / the site's own plugins. */
function gend_society_ad_data( $uid ) {
	static $cache = array();
	if ( isset( $cache[ $uid ] ) ) {
		return $cache[ $uid ];
	}
	$d = array(
		'orders'    => 0,
		'open'      => 0,
		'recent'    => array(),
		'subs'      => null,
		'subs_all'  => 0,
		'downloads' => null,
		'wallet'    => null,
		'projects'  => null,
	);
	$batch = array();
	if ( function_exists( 'wc_get_orders' ) ) {
		$res         = wc_get_orders( array( 'customer_id' => $uid, 'limit' => 20, 'paginate' => true, 'type' => 'shop_order', 'orderby' => 'date', 'order' => 'DESC' ) );
		$batch       = is_object( $res ) ? (array) $res->orders : array();
		$d['orders'] = is_object( $res ) ? (int) $res->total : 0;
		$d['recent'] = array_slice( $batch, 0, 5 );
		$open        = wc_get_orders( array( 'customer_id' => $uid, 'limit' => 1, 'paginate' => true, 'return' => 'ids', 'type' => 'shop_order', 'status' => array( 'pending', 'processing', 'on-hold' ) ) );
		$d['open']   = is_object( $open ) ? (int) $open->total : 0;
	}
	// Subscriptions (online-store): active ones, out of all the member has.
	if ( function_exists( 'os_get_subscriptions' ) ) {
		$subs = (array) os_get_subscriptions( array( 'meta_key' => '_customer_id', 'meta_value' => $uid ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- the same query the Subscriptions page makes
		$act  = 0;
		foreach ( $subs as $sub ) {
			if ( isset( $sub->post_status ) && 'wc-active' === $sub->post_status ) {
				++$act;
			}
		}
		$d['subs']     = $act;
		$d['subs_all'] = count( $subs );
	}
	// Downloads the member can use now.
	if ( function_exists( 'wc_get_customer_available_downloads' ) ) {
		$d['downloads'] = count( (array) wc_get_customer_available_downloads( $uid ) );
	}
	// The wallet: the web app's own point type with a balance (the same list and filter the wallet page uses).
	if ( function_exists( 'mycred_get_types' ) && function_exists( 'mycred_get_users_balance' ) ) {
		$held = 0;
		$pick = null;
		foreach ( (array) mycred_get_types() as $slug => $label ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug ) {
				continue;
			}
			if ( function_exists( 'gend_society_hb_on_subsite' ) && gend_society_hb_on_subsite() && function_exists( 'gend_society_hb_network_point_types' ) && in_array( $slug, gend_society_hb_network_point_types(), true ) ) {
				continue;
			}
			$bal  = (float) mycred_get_users_balance( $uid, $slug );
			$item = array( 'slug' => $slug, 'label' => is_string( $label ) && '' !== $label ? $label : $slug, 'bal' => $bal );
			if ( $bal > 0 ) {
				++$held;
			}
			if ( null === $pick || ( $bal > 0 && $pick['bal'] <= 0 ) ) {
				$pick = $item;
			}
		}
		if ( $pick ) {
			$pick['fmt']   = function_exists( 'gend_wallet_format_balance' ) ? wp_strip_all_tags( (string) gend_wallet_format_balance( $pick['slug'], $pick['bal'] ) ) : number_format_i18n( $pick['bal'] );
			$pick['held']  = $held;
			$d['wallet']   = $pick;
		}
	}
	// Projects bought as a service: how many deliveries are still in progress (same lookup as the [gs_live] "my projects" widget).
	if ( $batch && function_exists( 'gend_society_live_pm' ) ) {
		$pm = gend_society_live_pm();
		if ( '' !== $pm ) {
			$ids = array();
			foreach ( $batch as $order ) {
				foreach ( $order->get_items() as $item ) {
					$tid = (int) $item->get_meta( '_psoo_pm_task_id' );
					if ( $tid ) {
						$ids[ $tid ] = true;
					}
				}
			}
			$total = count( $ids );
			$done  = 0;
			if ( $ids ) {
				global $wpdb;
				$in   = implode( ',', array_map( 'intval', array_keys( $ids ) ) );
				$done = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pm}tasks WHERE id IN ($in) AND status = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, ids cast to int
			}
			$d['projects'] = array( 'open' => max( 0, $total - $done ), 'all' => $total );
		}
	}
	$cache[ $uid ] = $d;
	return $d;
}

/** A status chip: a dot in the status' tone, the text always in the page's text colour. */
function gend_society_ad_chip( $status ) {
	$tone = array(
		'completed'  => 'ok',
		'processing' => 'info',
		'on-hold'    => 'warn',
		'pending'    => 'warn',
		'failed'     => 'bad',
		'cancelled'  => 'muted',
		'refunded'   => 'muted',
	);
	$status = (string) $status;
	return '<span class="gs-acct-chip gs-acct-chip--' . esc_attr( isset( $tone[ $status ] ) ? $tone[ $status ] : 'muted' ) . '">' . esc_html( wc_get_order_status_name( $status ) ) . '</span>';
}

/** The orders list's status column, as a chip. */
function gend_society_ad_order_status_cell( $order ) {
	if ( is_object( $order ) ) {
		echo gend_society_ad_chip( $order->get_status() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
	}
}

// ---- Pieces ----

/** A button or link: the primary or the quiet one. */
function gend_society_ad_btn( $url, $label, $ghost = false, $icon = '' ) {
	return '<a class="gs-acct-btn' . ( $ghost ? ' gs-acct-btn--ghost' : '' ) . '" href="' . esc_url( $url ) . '">' . ( $icon ? gend_society_ad_icon( $icon, 16 ) : '' ) . '<span>' . esc_html( $label ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icon markup is fixed
}

/** An empty state: an icon, a title, one line of help and a way forward. */
function gend_society_ad_empty( $icon, $title, $help, $url, $label ) {
	return '<div class="gs-acct-empty" role="status"><span class="gs-acct-empty__ico">' . gend_society_ad_icon( $icon, 26 ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput -- icon markup is fixed
		. '<h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $help ) . '</p>' . gend_society_ad_btn( $url, $label ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the functions
}

/** The shop's address. */
function gend_society_ad_shop_url() {
	return function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/' );
}

/** The endpoint being shown, '' on the dashboard. */
function gend_society_ad_endpoint() {
	return function_exists( 'WC' ) && WC()->query ? (string) WC()->query->get_current_endpoint() : '';
}

/** Dashboard, or a page of the account? The same test WooCommerce makes. */
function gend_society_ad_is_dashboard() {
	return function_exists( 'is_wc_endpoint_url' ) && ! is_wc_endpoint_url();
}

/** Does the Invoices / Downloads / Assets block print on the dashboard (reward-programs/includes/wallet-account-tabs.php)? */
function gend_society_ad_wallet_block() {
	return is_user_logged_in() && shortcode_exists( 'gend_wallet' ) && function_exists( 'gw_acct_account_dashboard_on' ) && gw_acct_account_dashboard_on();
}

// ---- The dashboard ----

/** Greeting, tiles, quick actions and recent orders. $greet false leaves the greeting out (a designed tab has its own title). */
function gend_society_ad_home( $user, $greet = true ) {
	$items = function_exists( 'wc_get_account_menu_items' ) ? wc_get_account_menu_items() : array();
	$d     = gend_society_ad_data( (int) $user->ID );
	$hour  = (int) current_time( 'G' );
	if ( $hour < 12 ) {
		/* translators: %s: first name */
		$hello = __( 'Good morning, %s', 'gend-society' );
	} elseif ( $hour < 18 ) {
		/* translators: %s: first name */
		$hello = __( 'Good afternoon, %s', 'gend-society' );
	} else {
		/* translators: %s: first name */
		$hello = __( 'Good evening, %s', 'gend-society' );
	}
	if ( $d['open'] > 0 ) {
		/* translators: %s: number of orders */
		$lead = sprintf( _n( 'You have %s order in progress.', 'You have %s orders in progress.', $d['open'], 'gend-society' ), number_format_i18n( $d['open'] ) );
	} elseif ( $d['orders'] > 0 ) {
		$lead = __( 'Everything you ordered is complete. Here is your account at a glance.', 'gend-society' );
	} else {
		$lead = __( 'Here is your account at a glance. Your orders, wallet and downloads will appear as you use the site.', 'gend-society' );
	}
	$since = $user->user_registered ? date_i18n( 'F Y', strtotime( $user->user_registered ) ) : '';
	$logo  = (int) get_theme_mod( 'custom_logo' ) ?: (int) get_option( 'site_logo' );
	$logo  = $logo ? wp_get_attachment_image_url( $logo, 'thumbnail' ) : '';

	$out  = '<div class="gs-acct-home">';
	$out .= '<section class="gs-acct-hero" aria-labelledby="gs-acct-hello">' . gend_society_ad_avatar( $user, 72 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
	$out .= '<div class="gs-acct-hero__text"><p class="gs-acct-eyebrow">' . ( $logo ? '<img src="' . esc_url( $logo ) . '" alt="" width="20" height="20" decoding="async">' : '' ) . esc_html( get_bloginfo( 'name' ) ) . '</p>';
	$out .= '<h1 id="gs-acct-hello">' . esc_html( sprintf( $hello, gend_society_ad_name( $user ) ) ) . '</h1><p class="gs-acct-lead">' . esc_html( $lead ) . '</p></div>';
	if ( $since ) {
		/* translators: %s: month and year */
		$out .= '<p class="gs-acct-since">' . esc_html( sprintf( __( 'Member since %s', 'gend-society' ), $since ) ) . '</p>';
	}
	$out .= '</section>';
	if ( ! $greet ) {
		$out = '<div class="gs-acct-home">';
	}

	// Tiles: only what this web app has, each a link to its page.
	$tiles = array();
	if ( isset( $items['orders'] ) ) {
		$tiles[] = array(
			'orders',
			$items['orders'],
			number_format_i18n( $d['orders'] ),
			$d['open'] > 0 ? sprintf( /* translators: %s: number */ _n( '%s in progress', '%s in progress', $d['open'], 'gend-society' ), number_format_i18n( $d['open'] ) ) : ( $d['orders'] ? __( 'All complete', 'gend-society' ) : __( 'None yet', 'gend-society' ) ),
			wc_get_account_endpoint_url( 'orders' ),
		);
	}
	if ( isset( $items['wallet'] ) && $d['wallet'] ) {
		$w       = $d['wallet'];
		$tiles[] = array(
			'wallet',
			$items['wallet'],
			$w['fmt'],
			$w['held'] > 1 ? sprintf( /* translators: 1: point type, 2: number */ __( '%1$s and %2$s more', 'gend-society' ), $w['label'], number_format_i18n( $w['held'] - 1 ) ) : $w['label'],
			wc_get_account_endpoint_url( 'wallet' ),
		);
	}
	if ( isset( $items['my-projects'] ) && $d['projects'] ) {
		$p       = $d['projects'];
		$tiles[] = array(
			'projects',
			$items['my-projects'],
			number_format_i18n( $p['open'] ),
			$p['all'] ? sprintf( /* translators: 1: delivered number, 2: all */ __( 'in progress, %1$s of %2$s delivered', 'gend-society' ), number_format_i18n( $p['all'] - $p['open'] ), number_format_i18n( $p['all'] ) ) : __( 'Nothing in progress', 'gend-society' ),
			wc_get_account_endpoint_url( 'my-projects' ),
		);
	} elseif ( isset( $items['my-projects'] ) ) {
		$tiles[] = array( 'projects', $items['my-projects'], '0', __( 'Nothing in progress', 'gend-society' ), wc_get_account_endpoint_url( 'my-projects' ) );
	}
	if ( isset( $items['subscriptions'] ) && null !== $d['subs'] ) {
		$tiles[] = array(
			'subscriptions',
			$items['subscriptions'],
			number_format_i18n( $d['subs'] ),
			$d['subs'] ? __( 'Active', 'gend-society' ) : __( 'No active plan', 'gend-society' ),
			wc_get_account_endpoint_url( 'subscriptions' ),
		);
	}
	if ( isset( $items['downloads'] ) && null !== $d['downloads'] ) {
		$tiles[] = array(
			'downloads',
			$items['downloads'],
			number_format_i18n( $d['downloads'] ),
			$d['downloads'] ? __( 'Ready to download', 'gend-society' ) : __( 'Nothing yet', 'gend-society' ),
			wc_get_account_endpoint_url( 'downloads' ),
		);
	}
	if ( $tiles ) {
		$out .= '<section class="gs-acct-tiles" aria-label="' . esc_attr__( 'Your account at a glance', 'gend-society' ) . '">';
		foreach ( $tiles as $t ) {
			$out .= '<a class="gs-acct-tile gs-acct-tile--' . esc_attr( $t[0] ) . '" href="' . esc_url( $t[4] ) . '"><span class="gs-acct-tile__ico">' . gend_society_ad_icon( $t[0], 20 ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
				. '<span class="gs-acct-tile__label">' . esc_html( $t[1] ) . '</span><strong class="gs-acct-tile__num">' . esc_html( $t[2] ) . '</strong><span class="gs-acct-tile__sub">' . esc_html( $t[3] ) . '</span>'
				. '<span class="gs-acct-tile__go">' . gend_society_ad_icon( 'arrow', 18 ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
		}
		$out .= '</section>';
	}

	// Quick actions.
	$acts   = array();
	$acts[] = array( 'shop', __( 'Browse the shop', 'gend-society' ), __( 'See what is new and available.', 'gend-society' ), gend_society_ad_shop_url() );
	if ( isset( $items['wallet'] ) ) {
		$acts[] = array( 'wallet', __( 'Open your wallet', 'gend-society' ), __( 'Balances, transfers and history.', 'gend-society' ), wc_get_account_endpoint_url( 'wallet' ) );
	}
	if ( isset( $items['my-projects'] ) ) {
		$acts[] = array( 'projects', __( 'Follow a project', 'gend-society' ), __( 'Progress on the work you ordered.', 'gend-society' ), wc_get_account_endpoint_url( 'my-projects' ) );
	}
	if ( isset( $items['edit-account'] ) ) {
		$acts[] = array( 'user', __( 'Update your details', 'gend-society' ), __( 'Name, email and password.', 'gend-society' ), wc_get_account_endpoint_url( 'edit-account' ) );
	}
	if ( isset( $items['edit-address'] ) ) {
		$acts[] = array( 'address', __( 'Manage addresses', 'gend-society' ), __( 'Billing and shipping details.', 'gend-society' ), wc_get_account_endpoint_url( 'edit-address' ) );
	}
	if ( isset( $items['affiliate'] ) ) {
		$acts[] = array( 'gift', (string) $items['affiliate'], __( 'Invite people and track what you earn.', 'gend-society' ), wc_get_account_endpoint_url( 'affiliate' ) );
	}
	$out .= '<section class="gs-acct-block" aria-labelledby="gs-acct-qa"><h2 id="gs-acct-qa" class="gs-acct-h2">' . esc_html__( 'Quick actions', 'gend-society' ) . '</h2><ul class="gs-acct-actions">';
	foreach ( array_slice( $acts, 0, 6 ) as $a ) {
		$out .= '<li><a href="' . esc_url( $a[3] ) . '"><span class="gs-acct-actions__ico">' . gend_society_ad_icon( $a[0], 20 ) . '</span><span class="gs-acct-actions__txt"><b>' . esc_html( $a[1] ) . '</b><small>' . esc_html( $a[2] ) . '</small></span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
	}
	$out .= '</ul></section>';

	// Recent orders, or an invitation to place the first.
	if ( isset( $items['orders'] ) ) {
		$out .= '<section class="gs-acct-panel gs-acct-recent" aria-labelledby="gs-acct-ro"><header class="gs-acct-panel__head"><h2 id="gs-acct-ro" class="gs-acct-h2">' . esc_html__( 'Recent orders', 'gend-society' ) . '</h2>';
		if ( $d['recent'] ) {
			$out .= '<a class="gs-acct-more" href="' . esc_url( wc_get_account_endpoint_url( 'orders' ) ) . '">' . esc_html__( 'View all', 'gend-society' ) . gend_society_ad_icon( 'arrow', 16 ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
		}
		$out .= '</header>';
		if ( $d['recent'] ) {
			$out .= '<ul class="gs-acct-orders">';
			foreach ( $d['recent'] as $order ) {
				$date  = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
				$count = (int) $order->get_item_count();
				/* translators: %s: number of items */
				$meta  = trim( $date . ' · ' . sprintf( _n( '%s item', '%s items', $count, 'gend-society' ), number_format_i18n( $count ) ), ' ·' );
				$out  .= '<li class="gs-acct-order"><span class="gs-acct-order__ico">' . gend_society_ad_icon( 'orders', 18 ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
					. '<span class="gs-acct-order__txt"><a class="gs-acct-order__link" href="' . esc_url( $order->get_view_order_url() ) . '"><b>' . esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'gend-society' ), $order->get_order_number() ) ) . '</b></a><small>' . esc_html( $meta ) . '</small></span>'
					. gend_society_ad_chip( $order->get_status() ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
					. '<strong class="gs-acct-order__total">' . wp_kses_post( $order->get_formatted_order_total() ) . '</strong>'
					. ( $order->needs_payment() ? '<a class="gs-acct-btn gs-acct-btn--sm" href="' . esc_url( $order->get_checkout_payment_url() ) . '">' . esc_html__( 'Pay now', 'gend-society' ) . '</a>' : '' )
					. '</li>';
			}
			$out .= '</ul>';
		} else {
			$out .= gend_society_ad_empty( 'inbox', __( 'No orders yet', 'gend-society' ), __( 'When you buy something it shows up here with its status and a receipt.', 'gend-society' ), gend_society_ad_shop_url(), __( 'Browse the shop', 'gend-society' ) );
		}
		$out .= '</section>';
	}
	return $out . '</div>';
}

/** The page title and help line of an endpoint. */
function gend_society_ad_pagehead() {
	$endpoint = gend_society_ad_endpoint();
	if ( '' === $endpoint || ! function_exists( 'WC' ) || ! WC()->query ) {
		return '';
	}
	$title = (string) WC()->query->get_endpoint_title( $endpoint );
	if ( '' === $title ) {
		return '';
	}
	$help = array(
		'orders'        => __( 'Track what you bought and open any receipt.', 'gend-society' ),
		'wallet'        => __( 'Your balances, transfers and history.', 'gend-society' ),
		'my-projects'   => __( 'Follow the work you ordered, step by step.', 'gend-society' ),
		'subscriptions' => __( 'Plans that renew on their own.', 'gend-society' ),
		'downloads'     => __( 'Files you bought, ready to download.', 'gend-society' ),
		'edit-address'  => __( 'Where we bill you and send things.', 'gend-society' ),
		'edit-account'  => __( 'Your name, email and password.', 'gend-society' ),
	);
	return '<header class="gs-acct-pagehead"><h1>' . esc_html( $title ) . '</h1>' . ( isset( $help[ $endpoint ] ) ? '<p>' . esc_html( $help[ $endpoint ] ) . '</p>' : '' ) . '</header>';
}

/** Start of the account's content: the dashboard, or the title of the page being shown. */
function gend_society_ad_content_open() {
	if ( isset( $GLOBALS['gend_society_wc_ep_override'] ) && false === $GLOBALS['gend_society_wc_ep_override'] ) {
		return; // This tab has its own designed page, just printed on the same priority: no second title or dashboard.
	}
	$user = wp_get_current_user();
	if ( ! $user->exists() || ! function_exists( 'wc_get_account_menu_items' ) ) {
		return;
	}
	if ( gend_society_ad_is_dashboard() ) {
		echo gend_society_ad_home( $user ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the functions
		if ( gend_society_ad_wallet_block() ) {
			// The Invoices | Downloads | Assets block (reward-programs) is one panel of the dashboard.
			echo '<section class="gs-acct-panel gs-acct-tabs" aria-labelledby="gs-acct-ida"><header class="gs-acct-panel__head"><h2 id="gs-acct-ida" class="gs-acct-h2">' . esc_html__( 'Invoices, downloads and assets', 'gend-society' ) . '</h2></header>';
		} else {
			// Without that block WooCommerce's own dashboard text is replaced, and the dashboard hook still runs (step 6).
			remove_action( 'woocommerce_account_content', 'woocommerce_account_content' );
		}
		return;
	}
	echo gend_society_ad_pagehead() . '<div class="gs-acct-body">'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
}

/** After the notices (priority 5) and the wallet block: closes the panel, or runs the dashboard hook. */
function gend_society_ad_content_mid() {
	if ( ! wp_get_current_user()->exists() || ! gend_society_ad_is_dashboard() ) {
		return;
	}
	if ( gend_society_ad_wallet_block() ) {
		echo '</section>';
	} else {
		do_action( 'woocommerce_account_dashboard' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
	}
}

/** After the page's own content (priority 10): closes the page body. */
function gend_society_ad_content_close() {
	if ( wp_get_current_user()->exists() && ! gend_society_ad_is_dashboard() ) {
		echo '</div>';
	}
}

// ---- Empty states ----

/** No orders: a designed state in place of WooCommerce's one-line notice (the notice is hidden by the stylesheet). */
function gend_society_ad_orders_empty( $has_orders ) {
	if ( ! $has_orders ) {
		echo gend_society_ad_empty( 'orders', __( 'No orders yet', 'gend-society' ), __( 'Everything you buy shows up here with its status and receipt.', 'gend-society' ), gend_society_ad_shop_url(), __( 'Browse the shop', 'gend-society' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
	}
}

/** No downloads. */
function gend_society_ad_downloads_empty( $has_downloads ) {
	if ( ! $has_downloads ) {
		echo gend_society_ad_empty( 'downloads', __( 'No downloads yet', 'gend-society' ), __( 'Files from products you buy are kept here, ready whenever you need them.', 'gend-society' ), gend_society_ad_shop_url(), __( 'Browse the shop', 'gend-society' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
	}
}

/** No subscriptions (the stylesheet hides the plugin's own heading and sentence after it). */
function gend_society_ad_subscriptions_empty() {
	if ( function_exists( 'os_get_subscriptions' ) && ! os_get_subscriptions( array( 'meta_key' => '_customer_id', 'meta_value' => get_current_user_id() ) ) ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- the same query the page makes
		echo gend_society_ad_empty( 'subscriptions', __( 'No active subscriptions', 'gend-society' ), __( 'Plans you subscribe to are listed here with their next payment.', 'gend-society' ), gend_society_ad_shop_url(), __( 'Browse the shop', 'gend-society' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
	}
}

/** Phone menu: a row of pills that scrolls sideways; bring the current page into view. Reads nothing, sends nothing. */
function gend_society_ad_footer_js() {
	echo '<script id="gs-acct-nav-js">(function(){var u=document.querySelector(".gs-acct-dash .woocommerce-MyAccount-navigation ul"),a=u&&u.querySelector(".is-active");if(u&&a&&u.scrollWidth>u.clientWidth){u.scrollLeft=Math.max(0,a.offsetLeft-(u.clientWidth-a.offsetWidth)/2);}})();</script>';
}
