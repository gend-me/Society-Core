<?php
/**
 * My Account live blocks: the store account features' real colour variables and parts.
 *
 * Store Plans and Spend Summary are drawn with the --gsh-* palette (brand presets); the
 * purchase options card is Sales Team markup.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'gend_society_shortcode_customizer', 'gend_society_lba_schema', 20 );
/**
 * The account features' colours and sections.
 *
 * @param array $schema Customiser schema.
 * @return array
 */
function gend_society_lba_schema( $schema ) {
	$sec = static function ( $key, $label, $selectors ) {
		return array(
			'key'       => $key,
			'label'     => $label,
			'selectors' => (array) $selectors,
		);
	};
	$gsh = array(
		'accent'    => array( __( 'Accent', 'gend-society' ), array( '--gsh-m' ) ),
		'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--gsh-b' ) ),
		'success'   => array( __( 'Success', 'gend-society' ), array( '--gsh-g' ) ),
		'second'    => array( __( 'Second accent', 'gend-society' ), array( '--gsh-v' ) ),
		'text'      => array( __( 'Text', 'gend-society' ), array( '--gsh-ink' ) ),
		'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--gsh-mut' ) ),
		'surface'   => array( __( 'Background', 'gend-society' ), array( '--gsh-bg', '--gsh-deep' ) ),
		'cards'     => array( __( 'Cards', 'gend-society' ), array( '--gsh-card' ) ),
		'border'    => array( __( 'Lines', 'gend-society' ), array( '--gsh-line' ) ),
	);
	$schema['gend_shop_plans'] = array(
		'colors'   => $gsh,
		'sections' => array( $sec( 'head', __( 'Heading', 'gend-society' ), '.gsh-head' ) ),
	);
	$schema['gend_shop_spend'] = array(
		'colors'   => $gsh,
		'sections' => array(
			$sec( 'head', __( 'Credits heading', 'gend-society' ), '.gsh-head' ),
			$sec( 'apps', __( 'Your web apps', 'gend-society' ), '.gsh-apps' ),
			$sec( 'grid', __( 'Ways to spend', 'gend-society' ), '.gsh-spend__grid' ),
		),
	);
	if ( isset( $schema['affiliate_link']['colors'] ) ) {
		$schema['store_purchase_options'] = array(
			'colors'   => $schema['affiliate_link']['colors'],
			'sections' => array(
				$sec( 'header', __( 'Card heading', 'gend-society' ), '.aas-spend-card__header' ),
			),
		);
	}
	return $schema;
}


/* ── Cart and checkout as GenD blocks (owner 2026-12-01: "the cart is not editable") ── */

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( array( 'woo-cart' => 'woocommerce_cart', 'woo-checkout' => 'woocommerce_checkout' ) as $slug => $tag ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $slug ] = array(
					'tag'      => $tag,
					'category' => 'gend-account',
				);
			}
		}
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		if ( empty( $info['woocommerce_cart'] ) ) {
			$info['woocommerce_cart'] = array(
				'label'       => __( 'Cart', 'gend-society' ),
				'description' => __( 'The shopper’s cart: products, quantities, coupon and totals.', 'gend-society' ),
				'shows'       => array(),
				'audience'    => '',
			);
		}
		if ( empty( $info['woocommerce_checkout'] ) ) {
			$info['woocommerce_checkout'] = array(
				'label'       => __( 'Checkout', 'gend-society' ),
				'description' => __( 'The checkout form: billing details, payment and the order summary.', 'gend-society' ),
				'shows'       => array(),
				'audience'    => '',
			);
		}
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$btn    = '.button,button[type=submit],#place_order,.checkout-button,.wc-forward';
		$fields = 'input.input-text,select,textarea,.qty,.select2-selection';
		$colors = array(
			'surface' => array( __( 'Boxes', 'gend-society' ), array(), array( '& :is(.shop_table,.cart_totals,.woocommerce-checkout-review-order,#customer_details,.woocommerce-checkout-payment){background:%c!important}' ) ),
			'text'    => array( __( 'Text', 'gend-society' ), array(), array( '&{color:%c}', '& :is(td,th,label,p,h2,h3,.product-name a){color:%c!important}' ) ),
			'labels'  => array( __( 'Labels', 'gend-society' ), array(), array( '& :is(td::before,th,label,h3){color:%c!important}' ) ),
			'price'   => array( __( 'Prices', 'gend-society' ), array(), array( '& :is(.amount,.woocommerce-Price-amount){color:%c!important}' ) ),
			'accent'  => array( __( 'Buttons', 'gend-society' ), array(), array( '& :is(' . $btn . '){background:%c!important;border-color:%c!important}' ) ),
			'btntxt'  => array( __( 'Button text', 'gend-society' ), array(), array( '& :is(' . $btn . '){color:%c!important}' ) ),
			'field'   => array( __( 'Fields', 'gend-society' ), array(), array( '& :is(' . $fields . '){background:%c!important}' ) ),
			'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& :is(.shop_table,.shop_table td,.shop_table th,.cart_totals,' . $fields . '){border-color:%c!important}' ) ),
			'remove'  => array( __( 'Remove icon', 'gend-society' ), array(), array( '& a.remove{color:%c!important}' ) ),
		);
		$sec    = static function ( $key, $label, $sel ) {
			return array(
				'key'       => $key,
				'label'     => $label,
				'selectors' => (array) $sel,
			);
		};
		$schema['woocommerce_cart']     = array(
			'colors'   => $colors,
			'sections' => array(
				$sec( 'coupon', __( 'Coupon', 'gend-society' ), '.coupon' ),
				$sec( 'update', __( 'Update cart button', 'gend-society' ), 'button[name="update_cart"]' ),
				$sec( 'images', __( 'Product images', 'gend-society' ), '.product-thumbnail' ),
				$sec( 'totals', __( 'Cart totals', 'gend-society' ), '.cart_totals' ),
				$sec( 'cross', __( 'You may also like', 'gend-society' ), '.cross-sells' ),
				$sec( 'notices', __( 'Notices', 'gend-society' ), '.woocommerce-notices-wrapper' ),
			),
		);
		$schema['woocommerce_checkout'] = array(
			'colors'   => $colors,
			'sections' => array(
				$sec( 'coupon', __( 'Coupon prompt', 'gend-society' ), array( '.woocommerce-form-coupon-toggle', 'form.checkout_coupon' ) ),
				$sec( 'login', __( 'Sign-in prompt', 'gend-society' ), array( '.woocommerce-form-login-toggle', 'form.woocommerce-form-login' ) ),
				$sec( 'shipping', __( 'Shipping address', 'gend-society' ), '.woocommerce-shipping-fields' ),
				$sec( 'extra', __( 'Additional information', 'gend-society' ), '.woocommerce-additional-fields' ),
				$sec( 'notes', __( 'Order notes', 'gend-society' ), '#order_comments_field' ),
				$sec( 'review', __( 'Order summary', 'gend-society' ), array( '#order_review_heading', '.woocommerce-checkout-review-order-table' ) ),
				$sec( 'terms', __( 'Terms checkbox', 'gend-society' ), '.woocommerce-terms-and-conditions-wrapper' ),
			),
		);
		return $schema;
	},
	30
);
