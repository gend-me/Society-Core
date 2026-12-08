<?php
/**
 * The store pages of a member web app: shop, category, single product, cart, checkout and order received.
 *
 * A sub-site set up through the chat (gend_society_sb_scoped()) gets its WooCommerce pages in the web app's own
 * style guide, in the same card language as the My Account dashboard (inc/account-dashboard.php). The look is
 * assets/store-templates.css. This file only adds what CSS cannot: a body class (the stylesheet's scope), a few
 * presentational wrappers around what WooCommerce already prints, and two buttons. Everything is built by PHP on the
 * page request from WooCommerce / WordPress functions: no new AJAX or REST route, no new data collected or sent
 * anywhere, and no change to the cart, the checkout form, its fields, validation, payment or any price. gend.me's
 * own shop (the main site) is never scoped: nothing here adds a class, a stylesheet, a filter result or markup there.
 *
 * Hooks used (all return early unless gend_society_st_on()):
 *   body_class                                         gs-store-dash (the stylesheet's scope)
 *   wp_enqueue_scripts (100)                           the stylesheet, after store-pages.css
 *   render_block_woocommerce/product-image             a brand panel with the initial instead of the grey placeholder, Sale / New / Sold out badges
 *   render_block_woocommerce/product-image-gallery     the same panel on a product with no picture
 *   woocommerce_placeholder_img                        the same panel in the classic product loop and gallery
 *   render_block_woocommerce/add-to-cart-form, woocommerce_single_product_summary (35)   the trust row under the buy button
 *   render_block_woocommerce/empty-cart-block          an icon and a "Browse the shop" button in the empty cart
 *   render_block_woocommerce/product-collection-no-results   an icon, and a button back to the whole shop from an empty search or category
 *   woocommerce_before_thankyou, woocommerce_thankyou (99)   the confirmation mark, and the next-step buttons (WooCommerce only fires these for a viewer who may see the order)
 *
 * @package GendSociety
 */

defined( 'ABSPATH' ) || exit;

/** Is this a web app's store page? The main site (gend.me), the account and the admin are not. */
function gend_society_st_on() {
	if ( ! did_action( 'wp' ) || ! function_exists( 'gend_society_sb_scoped' ) || ! function_exists( 'is_woocommerce' ) ) {
		return false;
	}
	static $on = null;
	if ( null === $on ) {
		$on = ! is_admin() && gend_society_sb_scoped() && ! is_account_page() && ( is_woocommerce() || is_cart() || is_checkout() );
	}
	return $on;
}

add_filter( 'body_class', 'gend_society_st_body_class' );
/** The stylesheet's scope. */
function gend_society_st_body_class( $classes ) {
	if ( gend_society_st_on() ) {
		$classes[] = 'gs-store-dash';
	}
	return $classes;
}

add_action( 'wp_enqueue_scripts', 'gend_society_st_css', 100 );
/** The stylesheet, after the store's own (store-pages.css) so equal rules take the new look. */
function gend_society_st_css() {
	if ( ! gend_society_st_on() ) {
		return;
	}
	$deps = wp_style_is( 'gend-society-store-pages', 'enqueued' ) ? array( 'gend-society-store-pages' ) : array();
	wp_enqueue_style( 'gend-society-store-templates', GEND_SOCIETY_URL . 'assets/store-templates.css', $deps, GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/store-templates.css' ) );
}

// ---- Icons ----

/** Icon bodies on a 24 x 24 grid, drawn with the current colour (stroke only), the same set and style as the account dashboard. */
function gend_society_st_icons() {
	return array(
		'lock'  => "<rect x='4' y='11' width='16' height='10' rx='2'/><path d='M8 11V7a4 4 0 0 1 8 0v4'/>",
		'zap'   => "<path d='M13 2 4 14h7l-1 8 9-12h-7z'/>",
		'truck' => "<path d='M2 6h11v11H2z'/><path d='M13 10h4l4 4v3h-8z'/><circle cx='7' cy='18' r='2'/><circle cx='17' cy='18' r='2'/>",
		'globe' => "<circle cx='12' cy='12' r='9'/><path d='M3 12h18'/><path d='M12 3a14 14 0 0 1 0 18'/><path d='M12 3a14 14 0 0 0 0 18'/>",
		'mail'  => "<rect x='3' y='5' width='18' height='14' rx='2'/><path d='m3 7 9 6 9-6'/>",
		'check' => "<path d='M20 6 9 17l-5-5'/>",
		'cart'  => "<circle cx='9' cy='21' r='1'/><circle cx='20' cy='21' r='1'/><path d='M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6'/>",
		'search' => "<circle cx='11' cy='11' r='8'/><path d='m21 21-4.3-4.3'/>",
		'alert' => "<circle cx='12' cy='12' r='9'/><path d='M12 8v5'/><path d='M12 16.5v.01'/>",
	);
}

/** An inline SVG icon in the current text colour. */
function gend_society_st_icon( $name, $size = 20 ) {
	$icons = gend_society_st_icons();
	$body  = isset( $icons[ $name ] ) ? $icons[ $name ] : $icons['check'];
	return '<svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup from the list above
}

/** A button as a link, in the same style as the account dashboard's. */
function gend_society_st_btn( $url, $label, $ghost = false ) {
	return '<a class="gs-st-btn' . ( $ghost ? ' gs-st-btn--ghost' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

/** The shop's address. */
function gend_society_st_shop_url() {
	return function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/' );
}

// ---- Products with no picture ----

/** The stand-in for a missing product picture: a panel tinted with the brand colour holding the product's initial. */
function gend_society_st_placeholder( $post_id = 0 ) {
	$title = $post_id ? get_the_title( (int) $post_id ) : get_the_title();
	$title = trim( wp_strip_all_tags( (string) $title ) );
	$init  = '' === $title ? '' : ( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $title, 0, 1 ) ) : strtoupper( substr( $title, 0, 1 ) ) );
	return '<span class="gs-st-ph" aria-hidden="true"><span class="gs-st-ph__mark">' . esc_html( $init ) . '</span></span>';
}

add_filter( 'woocommerce_placeholder_img', 'gend_society_st_placeholder_img' );
/** The classic loop and gallery's placeholder. */
function gend_society_st_placeholder_img( $html ) {
	return gend_society_st_on() ? gend_society_st_placeholder() : $html;
}

add_filter( 'render_block_woocommerce/product-image', 'gend_society_st_product_image', 10, 3 );
/** A product card's picture: the brand panel instead of the grey placeholder, and the Sale / New / Sold out badges. */
function gend_society_st_product_image( $html, $parsed_block = array(), $block = null ) {
	if ( ! gend_society_st_on() || '' === trim( (string) $html ) ) {
		return $html;
	}
	$id = ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) ? (int) $block->context['postId'] : (int) get_the_ID();
	if ( false !== strpos( $html, 'woocommerce-placeholder' ) ) {
		$html = preg_replace( '~<img[^>]*woocommerce-placeholder[^>]*>~i', gend_society_st_placeholder( $id ), $html, 1 );
	}
	$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
	if ( ! $product ) {
		return $html;
	}
	$badges = '';
	if ( ! $product->is_in_stock() ) {
		$badges .= '<span class="gs-st-badge gs-st-badge--out">' . esc_html__( 'Sold out', 'gend-society' ) . '</span>';
	} elseif ( $product->is_on_sale() && false === strpos( $html, 'sale-badge' ) ) {
		$badges .= '<span class="gs-st-badge gs-st-badge--sale">' . esc_html__( 'Sale', 'gend-society' ) . '</span>';
	}
	$made = $product->get_date_created();
	if ( $made && ( time() - $made->getTimestamp() ) < 14 * DAY_IN_SECONDS ) {
		$badges .= '<span class="gs-st-badge gs-st-badge--new">' . esc_html__( 'New', 'gend-society' ) . '</span>';
	}
	if ( '' === $badges ) {
		return $html;
	}
	return preg_replace( '~^(\s*<div[^>]*>)~', '$1<span class="gs-st-badges">' . $badges . '</span>', $html, 1 );
}

add_filter( 'render_block_woocommerce/product-image-gallery', 'gend_society_st_gallery', 10, 3 );
/** A product with no picture: the brand panel in the gallery's place. */
function gend_society_st_gallery( $html, $parsed_block = array(), $block = null ) {
	if ( ! gend_society_st_on() || false === strpos( $html, 'woocommerce-product-gallery__image--placeholder' ) ) {
		return $html;
	}
	$id = ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) ? (int) $block->context['postId'] : (int) get_the_ID();
	return preg_replace( '~(<div[^>]*woocommerce-product-gallery__image--placeholder[^>]*>)\s*<img[^>]*>~i', '$1' . gend_society_st_placeholder( $id ), $html, 1 );
}

// ---- The trust row under the buy button ----

/** Three short reassurances; the second says how the product reaches the buyer. */
function gend_society_st_trust( $product ) {
	if ( ! $product ) {
		return '';
	}
	if ( $product->is_downloadable() ) {
		$how = array( 'zap', __( 'Instant access', 'gend-society' ) );
	} elseif ( $product->is_virtual() ) {
		$how = array( 'globe', __( 'Delivered online', 'gend-society' ) );
	} else {
		$how = array( 'truck', __( 'Delivery options at checkout', 'gend-society' ) );
	}
	$rows = array( array( 'lock', __( 'Secure checkout', 'gend-society' ) ), $how, array( 'mail', __( 'Receipt by email', 'gend-society' ) ) );
	$out  = '<ul class="gs-st-trust">';
	foreach ( $rows as $row ) {
		$out .= '<li>' . gend_society_st_icon( $row[0], 20 ) . '<span>' . esc_html( $row[1] ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icon markup is fixed
	}
	return $out . '</ul>';
}

add_filter( 'render_block_woocommerce/add-to-cart-form', 'gend_society_st_trust_block', 10, 3 );
/** The trust row after the main product's add-to-cart form (block page). */
function gend_society_st_trust_block( $html, $parsed_block = array(), $block = null ) {
	if ( ! gend_society_st_on() || ! is_product() ) {
		return $html;
	}
	$id = ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) ? (int) $block->context['postId'] : (int) get_queried_object_id();
	if ( $id !== (int) get_queried_object_id() || '' === trim( (string) $html ) ) {
		return $html;
	}
	$GLOBALS['gend_society_st_trust_done'] = true;
	return $html . gend_society_st_trust( wc_get_product( $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
}

add_action( 'woocommerce_single_product_summary', 'gend_society_st_trust_classic', 35 );
/** The same, on a product page printed by the classic template. */
function gend_society_st_trust_classic() {
	if ( ! gend_society_st_on() || ! empty( $GLOBALS['gend_society_st_trust_done'] ) ) {
		return;
	}
	$GLOBALS['gend_society_st_trust_done'] = true;
	echo gend_society_st_trust( wc_get_product( get_queried_object_id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
}

// ---- Empty states ----

/** An empty-state icon in a brand disc, the same as the account dashboard's. */
function gend_society_st_empty_ico( $icon ) {
	return '<span class="gs-st-empty__ico">' . gend_society_st_icon( $icon, 26 ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
}

add_filter( 'render_block_woocommerce/empty-cart-block', 'gend_society_st_empty_cart', 10 );
/** The empty cart gets an icon and a way forward: its title becomes a card holding an icon, the title and a button to the shop. */
function gend_society_st_empty_cart( $html ) {
	if ( ! gend_society_st_on() || false !== strpos( $html, 'gs-st-empty' ) ) {
		return $html;
	}
	$cta = '<p class="gs-st-empty-cta">' . gend_society_st_btn( gend_society_st_shop_url(), __( 'Browse the shop', 'gend-society' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
	$ico = gend_society_st_empty_ico( 'cart' );
	return preg_replace_callback(
		'~<h2[^>]*>.*?</h2>~s',
		static function ( $m ) use ( $ico, $cta ) {
			return '<div class="gs-st-empty" role="status">' . $ico . $m[0] . $cta . '</div>';
		},
		$html,
		1
	);
}

add_filter( 'render_block_woocommerce/product-collection-no-results', 'gend_society_st_no_results', 10 );
/** Nothing found: an icon, and a way back to the whole shop from an empty search or category. */
function gend_society_st_no_results( $html ) {
	if ( ! gend_society_st_on() || '' === trim( (string) $html ) ) {
		return $html;
	}
	$html = preg_replace( '~^(\s*<div[^>]*>)~', '$1' . gend_society_st_empty_ico( 'search' ), $html, 1 );
	if ( is_shop() && ! is_search() ) {
		return $html;
	}
	return preg_replace( '~</div>\s*$~', '<p class="gs-st-empty-cta">' . gend_society_st_btn( gend_society_st_shop_url(), __( 'View all products', 'gend-society' ) ) . '</p></div>', $html, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
}

// ---- Order received ----

add_action( 'woocommerce_before_thankyou', 'gend_society_st_confirm_mark' );
/** The mark above the confirmation title: a check, or an alert for a failed or cancelled order. WooCommerce fires this only for a viewer who may see the order. */
function gend_society_st_confirm_mark( $order_id ) {
	if ( ! gend_society_st_on() ) {
		return;
	}
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
	$bad   = $order && $order->has_status( array( 'failed', 'cancelled' ) );
	echo '<span class="gs-st-confirm gs-st-confirm--' . ( $bad ? 'bad' : 'ok' ) . '" aria-hidden="true">' . gend_society_st_icon( $bad ? 'alert' : 'check', 34 ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
}

add_action( 'woocommerce_thankyou', 'gend_society_st_next_steps', 99 );
/** Where to go next. */
function gend_society_st_next_steps( $order_id ) {
	if ( ! gend_society_st_on() ) {
		return;
	}
	$out = gend_society_st_btn( gend_society_st_shop_url(), __( 'Continue shopping', 'gend-society' ) );
	if ( is_user_logged_in() && function_exists( 'wc_get_account_endpoint_url' ) ) {
		$out .= gend_society_st_btn( wc_get_account_endpoint_url( 'orders' ), __( 'View my orders', 'gend-society' ), true );
	}
	echo '<nav class="gs-st-next" aria-label="' . esc_attr__( 'Next steps', 'gend-society' ) . '">' . $out . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the functions
}
