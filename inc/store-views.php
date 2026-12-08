<?php
/**
 * Store views in the GenD Builder (owner 2026-12-01: "for the store pages should be able to select views with
 * different demo data to edit the different variations").
 *
 * The builder's canvas for a store page (cart, checkout, order received, mini-cart, My Account) loads with demo
 * data the editor picks: a cart with products, a full cart, an empty cart, or a placed order. The demo cart only
 * lives in that canvas request: it uses an in-memory session, no persistent cart, no cart cookies, and it never
 * runs add-to-cart hooks, so the editor's real cart and the store's numbers are untouched.
 *
 * WooCommerce's cart and checkout blocks draw themselves with scripts, which the edit canvas does not run: there
 * they preview with the same server-rendered cart / checkout so every part shows and can be styled.
 *
 * @package GenD_Society
 */

defined( 'ABSPATH' ) || exit;

/**
 * The views.
 *
 * @return array<string,string>
 */
function gend_society_sv_views() {
	return array(
		'items' => __( 'Cart with products', 'gend-society' ),
		'many'  => __( 'Full cart (5 products)', 'gend-society' ),
		'empty' => __( 'Empty cart', 'gend-society' ),
		'order' => __( 'Order placed', 'gend-society' ),
	);
}

/**
 * The editor's chosen view.
 *
 * @return string
 */
function gend_society_sv_view() {
	$v = (string) get_user_meta( get_current_user_id(), 'gs_store_view', true );
	return isset( gend_society_sv_views()[ $v ] ) ? $v : 'items';
}

/**
 * Whether a template or page is a store page.
 *
 * @param string $slug    Template slug / id or page slug.
 * @param string $content Its content.
 * @return bool
 */
function gend_society_sv_is_store( $slug, $content ) {
	if ( ! function_exists( 'WC' ) ) {
		return false;
	}
	if ( preg_match( '/(^|\/)(page-)?(cart|checkout|order-confirmation|order-received|my-account|myaccount|mini-cart)$/', (string) $slug ) ) {
		return true;
	}
	return (bool) preg_match( '#wp:woocommerce/(cart|checkout|mini-cart|order-confirmation|page-content-wrapper)|\[(woocommerce_cart|woocommerce_checkout|woocommerce_my_account|gdc_wc_checkout)#', (string) $content );
}

/* ── The builder: the picker ───────────────────────────────────────────── */

add_filter(
	'gend_builder_config',
	static function ( $config, $post ) {
		if ( $post && function_exists( 'wc_get_page_id' ) ) {
			$wc  = array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ), (int) wc_get_page_id( 'myaccount' ) );
			$hit = in_array( (int) $post->ID, $wc, true ) || gend_society_sv_is_store( $post->post_name, $post->post_content );
			if ( $hit ) {
				$config = gend_society_sv_config( $config );
			}
		}
		return $config;
	},
	10,
	2
);
add_filter(
	'gend_builder_template_config',
	static function ( $config, $tpl ) {
		return $tpl && gend_society_sv_is_store( (string) $tpl->slug, (string) $tpl->content ) ? gend_society_sv_config( $config ) : $config;
	},
	10,
	2
);

/**
 * Adds the picker to a builder config.
 *
 * @param array $config Config.
 * @return array
 */
function gend_society_sv_config( $config ) {
	$list = array();
	foreach ( gend_society_sv_views() as $k => $label ) {
		$list[] = array( $k, $label );
	}
	$config['storeViews']   = $list;
	$config['storeView']    = gend_society_sv_view();
	$config['storeViewUrl'] = rest_url( 'gend-society/v1/store-view' );
	return $config;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/store-view',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' ) || current_user_can( 'edit_pages' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$v = sanitize_key( (string) $r->get_param( 'view' ) );
					if ( ! isset( gend_society_sv_views()[ $v ] ) ) {
						return new WP_Error( 'gs_store_view', __( 'Unknown view.', 'gend-society' ), array( 'status' => 400 ) );
					}
					update_user_meta( get_current_user_id(), 'gs_store_view', $v );
					return rest_ensure_response( array( 'view' => $v ) );
				},
			)
		);
	}
);

/* ── The canvas: demo data ─────────────────────────────────────────────── */

// gend-society loads before WooCommerce: the class is defined when the canvas needs it.

/**
 * A session that lives only for this request.
 */
function gend_society_sv_define_session() {
	if ( class_exists( 'GEND_Society_SV_Session' ) || ! class_exists( 'WC_Session_Handler' ) ) {
		return;
	}
	// phpcs:disable Generic.Files.OneObjectStructurePerFile, Generic.Classes.OpeningBraceSameLine
	/**
	 * In-memory WooCommerce session for the builder's demo cart.
	 */
	class GEND_Society_SV_Session extends WC_Session_Handler {
		/** Starts empty; no cookie. */
		public function init() {
			$this->_customer_id = (string) ( get_current_user_id() ? get_current_user_id() : 't_gsb_demo' );
			$this->_data        = array();
			$this->_dirty       = false;
		}
		/** @return bool */
		public function has_session() {
			return true;
		}
		/** No cookie. @param bool $set Unused. */
		public function set_customer_session_cookie( $set ) {}
		/** Nothing is stored. @param int $old_session_key Unused. */
		public function save_data( $old_session_key = 0 ) {}
		/** Nothing to forget. */
		public function forget_session() {}
		/** Nothing to destroy. */
		public function destroy_session() {}
		/** Nothing to update. @param string $customer_id Unused. @param int $timestamp Unused. */
		public function update_session_timestamp( $customer_id, $timestamp ) {}
	}
	// phpcs:enable
}

add_action( 'gend_builder_canvas_context', 'gend_society_sv_canvas', 10, 4 );

/**
 * Sets the canvas up with the chosen view.
 *
 * @param bool   $is_tpl  Template canvas.
 * @param int    $post_id Post.
 * @param string $mode    edit|front|live.
 * @param string $raw     Posted content (or '').
 */
function gend_society_sv_canvas( $is_tpl, $post_id, $mode, $raw = '' ) {
	gend_society_sv_define_session();
	if ( ! function_exists( 'WC' ) || ! class_exists( 'GEND_Society_SV_Session' ) ) {
		return;
	}
	$slug    = '';
	$content = (string) $raw;
	if ( $is_tpl ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- the canvas checked its nonce.
		$slug = isset( $_REQUEST['gsb_tpl'] ) ? (string) wp_unslash( $_REQUEST['gsb_tpl'] ) : '';
	} else {
		$p = get_post( $post_id );
		if ( ! $p ) {
			return;
		}
		$slug     = $p->post_name;
		$content .= $p->post_content;
		$wc       = function_exists( 'wc_get_page_id' ) ? array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ), (int) wc_get_page_id( 'myaccount' ) ) : array();
		if ( in_array( (int) $post_id, $wc, true ) ) {
			$slug = 'cart';
		}
	}
	if ( ! gend_society_sv_is_store( $slug, $content ) ) {
		return;
	}
	$view = gend_society_sv_view();
	$GLOBALS['gend_society_sv_active'] = $view;
	if ( 'front' !== $mode ) {
		// The edit canvas runs no scripts, so WooCommerce's script-drawn cart and checkout blocks (wherever they
		// sit: in the page, in a page wrapper) preview with the same server-rendered cart / checkout.
		foreach ( array( 'woocommerce/checkout' => '[woocommerce_checkout]', 'woocommerce/cart' => '[woocommerce_cart]' ) as $bn => $sc ) {
			add_filter(
				'render_block_' . $bn,
				static function ( $html ) use ( $sc, $bn ) {
					$out = do_shortcode( $sc );
					return '' === trim( wp_strip_all_tags( $out, true ) ) ? $html : '<div class="woocommerce gs-sv-preview" data-gs-sv="' . esc_attr( $bn ) . '">' . $out . '</div>';
				},
				20
			);
		}
	}

	// Nothing from this request reaches the editor's real cart.
	add_filter( 'woocommerce_persistent_cart_enabled', '__return_false', 999 );
	add_filter( 'woocommerce_set_cart_cookies', '__return_false', 999 );
	WC()->session = new GEND_Society_SV_Session();
	WC()->session->init();
	if ( ! WC()->customer || ! is_a( WC()->customer, 'WC_Customer' ) ) {
		WC()->customer = new WC_Customer( get_current_user_id(), true );
	}
	WC()->cart = new WC_Cart();

	if ( 'items' === $view || 'many' === $view ) {
		gend_society_sv_fill_cart( 'many' === $view ? 5 : 2 );
	}
	if ( 'order' === $view ) {
		$order = gend_society_sv_order();
		if ( $order ) {
			global $wp;
			$wp->query_vars['order-received'] = (string) $order->get_id();
			set_query_var( 'order-received', (string) $order->get_id() );
			$_GET['key']     = $order->get_order_key();
			$_REQUEST['key'] = $_GET['key'];
		}
	}
}

/**
 * Puts products in the demo cart without add-to-cart hooks.
 *
 * @param int $n How many.
 */
function gend_society_sv_fill_cart( $n ) {
	$ids = wc_get_products(
		array(
			'status'       => 'publish',
			'type'         => array( 'simple' ),
			'stock_status' => 'instock',
			'visibility'   => 'catalog',
			'limit'        => $n * 3,
			'orderby'      => 'popularity',
			'return'       => 'ids',
		)
	);
	$items = array();
	foreach ( (array) $ids as $id ) {
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_purchasable() || (float) $product->get_price() <= 0 ) {
			continue;
		}
		$qty           = 1 + ( count( $items ) % 2 );
		$key           = WC()->cart->generate_cart_id( $id );
		$items[ $key ] = array(
			'key'          => $key,
			'product_id'   => $id,
			'variation_id' => 0,
			'variation'    => array(),
			'quantity'     => $qty,
			'data'         => $product,
			'data_hash'    => wc_get_cart_item_data_hash( $product ),
		);
		if ( count( $items ) >= $n ) {
			break;
		}
	}
	if ( $items ) {
		WC()->cart->set_cart_contents( $items );
		WC()->cart->calculate_totals();
	}
}

/**
 * The order shown for "Order placed": the editor's own latest paid order, or else the store's latest.
 *
 * @return WC_Order|null
 */
function gend_society_sv_order() {
	$args = array(
		'limit'   => 1,
		'status'  => array( 'wc-completed', 'wc-processing' ),
		'type'    => 'shop_order',
		'orderby' => 'date',
		'order'   => 'DESC',
	);
	$got = wc_get_orders( $args + array( 'customer_id' => get_current_user_id() ) );
	if ( empty( $got ) && current_user_can( 'manage_woocommerce' ) ) {
		$got = wc_get_orders( $args );
	}
	return empty( $got ) ? null : $got[0];
}

/* ── Script-drawn store blocks: a server-rendered preview in the canvas ── */

add_filter(
	'gend_builder_block_preview',
	static function ( $preview, $block ) {
		if ( empty( $GLOBALS['gend_society_sv_active'] ) && ! function_exists( 'WC' ) ) {
			return $preview;
		}
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$map  = array(
			'woocommerce/mini-cart-contents' => 'minicart',
		);
		if ( ! isset( $map[ $name ] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $preview;
		}
		if ( 'minicart' === $map[ $name ] ) {
			$empty = WC()->cart->is_empty();
			// The drawer shows the filled or the empty part; preview the one the store view has.
			$part  = null;
			foreach ( (array) $block['innerBlocks'] as $ib ) {
				if ( ( $empty ? 'woocommerce/empty-mini-cart-contents-block' : 'woocommerce/filled-mini-cart-contents-block' ) === $ib['blockName'] ) {
					$part = $ib;
				}
			}
			ob_start();
			if ( ! $empty && function_exists( 'woocommerce_mini_cart' ) ) {
				echo '<style>.gs-sv-minicart{max-width:420px;padding:20px;border-radius:16px;background:color-mix(in srgb,currentColor 4%,transparent);border:1px solid color-mix(in srgb,currentColor 12%,transparent)}.gs-sv-minicart ul.woocommerce-mini-cart{list-style:none;margin:0 0 16px;padding:0}.gs-sv-minicart .woocommerce-mini-cart-item{position:relative;display:grid;grid-template-columns:56px 1fr;gap:4px 12px;padding:14px 28px 14px 0;border-bottom:1px solid color-mix(in srgb,currentColor 10%,transparent);align-items:center}.gs-sv-minicart .woocommerce-mini-cart-item>a:not(.remove){display:contents;font-weight:700;text-decoration:none;color:inherit}.gs-sv-minicart .woocommerce-mini-cart-item img{grid-row:span 2;width:56px!important;height:56px!important;object-fit:cover;border-radius:10px;margin:0!important}.gs-sv-minicart .woocommerce-mini-cart-item .quantity{grid-column:2;opacity:.75;font-size:14px}.gs-sv-minicart a.remove{position:absolute;right:0;top:14px;text-decoration:none;opacity:.6}.gs-sv-minicart .woocommerce-mini-cart__total{display:flex;justify-content:space-between;font-weight:700;margin:0 0 14px}.gs-sv-minicart .woocommerce-mini-cart__buttons{display:flex;gap:10px;margin:0}.gs-sv-minicart .woocommerce-mini-cart__buttons a{flex:1;text-align:center}</style><div class="gs-sv-minicart widget_shopping_cart_content">';
				woocommerce_mini_cart();
				echo '</div>';
			}
			$inner = (string) ob_get_clean();
			$own   = $part ? render_block( $part ) : '';
			return $empty ? $own : $inner . gend_society_sv_strip_empty_divs( $own );
		}
		$html = do_shortcode( $map[ $name ] );
		if ( '' === trim( wp_strip_all_tags( $html, true ) ) ) {
			return $preview;
		}
		return '<div class="woocommerce gs-sv-preview" data-gs-sv="' . esc_attr( $name ) . '">' . $html . '</div>';
	},
	10,
	2
);

/**
 * Drops the empty placeholders WooCommerce's mini-cart blocks print (their scripts fill them on the site).
 *
 * @param string $html HTML.
 * @return string
 */
function gend_society_sv_strip_empty_divs( $html ) {
	return (string) preg_replace( '#<div class="wp-block-woocommerce-mini-cart-[a-z-]+-block[^"]*"[^>]*>\s*</div>#', '', (string) $html );
}
