<?php
/**
 * Site live blocks: header and footer parts as live blocks, and the same settings for the
 * existing social and group blocks.
 *
 * 1. Header parts (GenD blocks in the builder, not studio items): Cart Button (the visitor's
 *    real item count, rendered per request - never a saved copy), Account Button (Log in for
 *    visitors, avatar and name for members), Wallet Chip (a member's balance) and Notifications
 *    Bell. Each is a gend-society/live-* block with the full live block settings.
 * 2. Social and group blocks (profile name, avatar, menu, activity feed, group cards...) get
 *    Heading, Colours, Visibility, Empty state and Advanced CSS. With none of these set their
 *    output is exactly what it was.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ── 1. Header parts ─────────────────────────────────────────────────── */

/** The header part features: shortcode tag => [ block slug, label, description ]. */
function gend_society_lbsite_parts() {
	return array(
		'gend_cart_button'        => array( 'cart-button', __( 'Cart Button', 'gend-society' ), __( 'The shopping cart button with the visitor\'s real item count; opens the mini cart.', 'gend-society' ) ),
		'gend_account_button'     => array( 'account-button', __( 'Account Button', 'gend-society' ), __( 'Log in for visitors; the member\'s photo and name, linking to their profile or account, once signed in.', 'gend-society' ) ),
		'gend_wallet_chip'        => array( 'wallet-chip', __( 'Wallet Chip', 'gend-society' ), __( 'A signed-in member\'s balance of one point type, as a small chip.', 'gend-society' ) ),
		'gend_notifications_bell' => array( 'notifications-bell', __( 'Notifications Bell', 'gend-society' ), __( 'A bell with the member\'s unread notifications, linking to their notifications.', 'gend-society' ) ),
	);
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_cart_button', 'gend_society_lbsite_cart_button' );
		add_shortcode( 'gend_account_button', 'gend_society_lbsite_account_button' );
		add_shortcode( 'gend_wallet_chip', 'gend_society_lbsite_wallet_chip' );
		add_shortcode( 'gend_notifications_bell', 'gend_society_lbsite_bell' );
	},
	5
);

/**
 * [gend_cart_button] - the cart button with the real count (the mini cart script reuses it).
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_lbsite_cart_button( $atts ) {
	$a = shortcode_atts(
		array(
			'show_count' => 'yes',
			'hide_empty' => 'no',
			'label'      => '',
			'size'       => '22',
		),
		$atts,
		'gend_cart_button'
	);
	if ( ! function_exists( 'WC' ) ) {
		return '';
	}
	$count = function_exists( 'gend_society_mini_cart_count' ) ? gend_society_mini_cart_count() : ( WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0 );
	if ( 'yes' === $a['hide_empty'] && ! $count ) {
		return '';
	}
	$size  = max( 14, min( 48, (int) $a['size'] ) );
	/* translators: %s: number of items */
	$aria  = $count ? sprintf( _n( 'Shopping cart, %s item', 'Shopping cart, %s items', $count, 'gend-society' ), number_format_i18n( $count ) ) : __( 'Shopping cart, empty', 'gend-society' );
	$svg   = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>';
	$label = '' !== trim( $a['label'] ) ? '<span class="gs-live-cart__label">' . esc_html( $a['label'] ) . '</span>' : '';
	$badge = 'no' !== $a['show_count'] ? '<span id="gs-mini-cart-count" class="gs-mini-cart-count"' . ( $count ? '' : ' style="display:none"' ) . '>' . ( $count > 99 ? '99+' : (int) $count ) . '</span>' : '';
	return '<a href="' . esc_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '#' ) . '" id="gs-mini-cart-btn" class="gs-mini-cart-btn gs-live-cart" aria-controls="gs-mini-cart-overlay" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr( $aria ) . '">' . $svg . $label . $badge . '</a>';
}

/**
 * [gend_account_button] - Log in for visitors, the member's photo and name when signed in.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_lbsite_account_button( $atts ) {
	$a = shortcode_atts(
		array(
			'login_label' => __( 'Log in', 'gend-society' ),
			'link'        => 'profile',
			'show_name'   => 'yes',
			'avatar_size' => '32',
		),
		$atts,
		'gend_account_button'
	);
	if ( ! is_user_logged_in() ) {
		$here = isset( $_SERVER['REQUEST_URI'] ) ? home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : home_url( '/' );
		return '<a href="' . esc_url( wp_login_url( $here ) ) . '" class="btn-header-action btn-login gs-live-account" data-gs-login="">' . esc_html( $a['login_label'] ) . '</a>';
	}
	$user = wp_get_current_user();
	$url  = '';
	if ( 'account' === $a['link'] && function_exists( 'wc_get_account_endpoint_url' ) ) {
		$url = wc_get_account_endpoint_url( 'dashboard' );
	} elseif ( function_exists( 'bp_members_get_user_url' ) ) {
		$url = bp_members_get_user_url( $user->ID );
	} elseif ( function_exists( 'bp_core_get_user_domain' ) ) {
		$url = bp_core_get_user_domain( $user->ID );
	}
	$url  = $url ? $url : admin_url( 'profile.php' );
	$size = max( 20, min( 64, (int) $a['avatar_size'] ) );
	$name = 'no' !== $a['show_name'] ? '<span class="gs-live-account__name">' . esc_html( $user->display_name ) . '</span>' : '';
	return '<a href="' . esc_url( $url ) . '" class="gs-live-account is-member">' . get_avatar( $user->ID, $size, '', '', array( 'class' => 'gs-live-account__photo' ) ) . $name . '</a>';
}

/**
 * [gend_wallet_chip] - a signed-in member's balance of one point type.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_lbsite_wallet_chip( $atts ) {
	$a = shortcode_atts(
		array(
			'type'     => '',
			'label'    => '',
			'decimals' => '2',
		),
		$atts,
		'gend_wallet_chip'
	);
	if ( ! is_user_logged_in() || ! function_exists( 'mycred_get_users_balance' ) ) {
		return '';
	}
	$type = sanitize_key( $a['type'] );
	if ( '' === $type ) {
		$type = function_exists( 'aas_chain_withdraw_point_type' ) ? aas_chain_withdraw_point_type() : 'mycred_default';
	}
	$bal   = (float) mycred_get_users_balance( get_current_user_id(), $type );
	$label = '' !== trim( $a['label'] ) ? $a['label'] : ( function_exists( 'mycred_get_point_type_name' ) ? mycred_get_point_type_name( $type, false ) : '' );
	return '<span class="gs-live-chip"><span class="gs-live-chip__label">' . esc_html( $label ) . '</span><strong class="gs-live-chip__value">' . esc_html( number_format_i18n( $bal, max( 0, min( 4, (int) $a['decimals'] ) ) ) ) . '</strong></span>';
}

/**
 * [gend_notifications_bell] - unread notifications for the signed-in member.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_lbsite_bell( $atts ) {
	$a = shortcode_atts(
		array(
			'show_count' => 'yes',
			'size'       => '22',
		),
		$atts,
		'gend_notifications_bell'
	);
	if ( ! is_user_logged_in() || ! function_exists( 'bp_notifications_get_unread_notification_count' ) ) {
		return '';
	}
	$uid   = get_current_user_id();
	$count = (int) bp_notifications_get_unread_notification_count( $uid );
	$base  = function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $uid ) : ( function_exists( 'bp_core_get_user_domain' ) ? bp_core_get_user_domain( $uid ) : home_url( '/' ) );
	$size  = max( 14, min( 48, (int) $a['size'] ) );
	/* translators: %d: unread notifications */
	$aria  = sprintf( _n( 'Notifications, %d unread', 'Notifications, %d unread', $count, 'gend-society' ), $count );
	$badge = 'no' !== $a['show_count'] && $count ? '<span class="gs-live-bell__count">' . ( $count > 99 ? '99+' : $count ) . '</span>' : '';
	return '<a href="' . esc_url( trailingslashit( $base ) . 'notifications/' ) . '" class="gs-live-bell" aria-label="' . esc_attr( $aria ) . '"><svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>' . $badge . '</a>';
}

// They are live blocks (category Site & header), with studio labels and colour roles.
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_lbsite_parts() as $tag => $p ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $p[0] ] = array(
					'tag'      => $tag,
					'category' => 'gend-site',
				);
			}
		}
		return $blocks;
	}
);
add_filter(
	'block_categories_all',
	static function ( $cats ) {
		if ( ! in_array( 'gend-site', wp_list_pluck( $cats, 'slug' ), true ) ) {
			$cats[] = array(
				'slug'  => 'gend-site',
				'title' => __( 'Site & header', 'gend-society' ),
				'icon'  => null,
			);
		}
		return $cats;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_lbsite_parts() as $tag => $p ) {
			$info[ $tag ] = array(
				'label'       => $p[1],
				'description' => $p[2],
				'shows'       => array(),
				'audience'    => '',
			);
		}
		return $info;
	}
);
/** Colour roles for the small header parts. */
function gend_society_lbsite_roles() {
	return array(
		'accent'  => array( __( 'Count badge', 'gend-society' ), array(), array( '& :is(.gs-mini-cart-count,.gs-live-bell__count){background:%c!important}' ) ),
		'text'    => array( __( 'Icon & text', 'gend-society' ), array(), array( '&{color:%c}', '& :is(a,.gs-live-chip,.gs-live-account,.gs-live-cart,.gs-live-bell){color:%c!important}' ) ),
		'surface' => array( __( 'Background', 'gend-society' ), array(), array( '& :is(.gs-live-chip,.gs-live-account,.gs-live-cart,.gs-live-bell,.btn-login){background:%c!important}' ) ),
		'border'  => array( __( 'Border', 'gend-society' ), array(), array( '& :is(.gs-live-chip,.gs-live-account,.gs-live-cart,.gs-live-bell,.btn-login){border-color:%c!important}' ) ),
	);
}

add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		foreach ( array_keys( gend_society_lbsite_parts() ) as $tag ) {
			$schema[ $tag ] = array( 'colors' => gend_society_lbsite_roles() );
		}
		foreach ( gend_society_lbsite_extend() as $name ) {
			$schema[ 'block:' . $name ] = array( 'colors' => gend_society_lbsite_roles_generic() );
		}
		return $schema;
	},
	20
);

/* ── Social pages open in the GenD Builder ───────────────────────────── */

// Profile/group headers, tab pages and layouts are edited in the visual builder like pages (owner 2026-11-30).
// Not gdc_profile_page: those are each member's own Overview page.
add_filter(
	'gend_builder_post_types',
	static function ( $types ) {
		return array_values( array_unique( array_merge( (array) $types, array( 'gdc_profile_header', 'gdc_profile_tab', 'gdc_bp_layout', 'gdc_group_header', 'gdc_group_page' ) ) ) );
	}
);

/**
 * Unused since 2026-11-30 (the builder rebuilds the header from blocks: gend_society_lf_layouts()). Kept for reference.
 * The built-in profile header rebuilt as editable HTML: {{member.*}} tokens fill each member's own details,
 * the buttons and the profile menu stay live. Used by the GenD Builder's "Rebuild as editable parts".
 *
 * @return string
 */
function gend_society_lbsite_profile_starter_html() {
	return '<section class="gs-ph" style="position:relative;overflow:hidden;border-radius:24px;background:#0b0e14;color:#f8fafc">'
		. '<div class="gs-ph__cover" style="height:260px;background:linear-gradient(135deg,#2a0f3a,#0b0e14);background-size:cover;background-position:center;{{#if member.cover}}background-image:url({{member.cover}});{{/if}}"></div>'
		. '<div class="gs-ph__card" style="position:relative;margin:-120px 32px 0;padding:32px 24px;border-radius:24px;background:#0e111a;text-align:center">'
		. '<img class="gs-ph__avatar" src="{{member.avatar}}" alt="{{member.name}}" style="width:176px;height:176px;border-radius:50%;object-fit:cover;border:3px solid #b608c9">'
		. '<h1 class="gs-ph__name" style="margin:16px 0 4px">{{member.name}}</h1>'
		. '<p class="gs-ph__type" style="margin:0;letter-spacing:.24em;text-transform:uppercase;font-size:13px;color:#6ec1e4">{{member.type}}</p>'
		. '<p class="gs-ph__handle" style="margin:6px 0 0;opacity:.7">@{{member.username}}</p>'
		. '{{#if member.bio_html}}<div class="gs-ph__bio" style="max-width:640px;margin:16px auto 0">{{member.bio_html}}</div>{{/if}}'
		. '<div data-gs-live-block="gend-society/profile-actions"></div>'
		. '</div>'
		. '<div data-gs-live-block="gend-society/profile-nav"></div>'
		. '</section>';
}

/* ── 2. Settings for the social and group blocks ─────────────────────── */

/** Existing blocks that get the live settings (rendered on the server, no settings of their own before). */
function gend_society_lbsite_extend() {
	return (array) apply_filters(
		'gend_society_live_blocks_extend',
		array(
			'gend-society/activity-feed',
			'gend-society/activity-post-form',
			'gend-society/activity-sidebar',
			'gend-society/activity-tabs',
			'gend-society/group-about',
			'gend-society/group-members',
			'gend-society/groups-directory',
			'gend-society/members-directory',
			'gend-society/profile-actions',
			'gend-society/profile-avatar',
			'gend-society/profile-bio',
			'gend-society/profile-cover',
			'gend-society/profile-handle',
			'gend-society/profile-header-classic',
			'gend-society/profile-member-type',
			'gend-society/profile-name',
			'gend-society/profile-nav',
			'gend-society/profile-tab-content',
			'gend-society/profile-widget',
			'gdc-blocks/group-identity-card',
			'gdc-blocks/group-connected-app-card',
			'gdc-blocks/group-pm-console-card',
			'gdc-blocks/financial-projections',
			'gdc-blocks/investment-contract',
			'gdc-blocks/slide-deck',
		)
	);
}

/**
 * Editors only: make the signed-in editor the displayed member while a profile block renders.
 *
 * @return object|false|null The previous displayed member to restore, or null when nothing changed.
 */
function gend_society_lbsite_demo_member_start() {
	if ( ! function_exists( 'buddypress' ) || ! function_exists( 'bp_displayed_user_id' ) || bp_displayed_user_id() || ! function_exists( 'gend_society_lb_is_editing' ) || ! gend_society_lb_is_editing() ) {
		return null;
	}
	$uid = get_current_user_id();
	$bp  = buddypress();
	if ( ! $uid || ! $bp ) {
		return null;
	}
	$prev                = isset( $bp->displayed_user ) ? $bp->displayed_user : false;
	$bp->displayed_user  = (object) array(
		'id'       => $uid,
		'domain'   => function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $uid ) : '',
		'fullname' => function_exists( 'bp_core_get_user_displayname' ) ? bp_core_get_user_displayname( $uid ) : '',
		'userdata' => get_userdata( $uid ),
	);
	return $prev;
}

/**
 * Puts the displayed member back.
 *
 * @param object|false|null $prev What gend_society_lbsite_demo_member_start() returned.
 */
function gend_society_lbsite_demo_member_end( $prev ) {
	if ( null === $prev || ! function_exists( 'buddypress' ) ) {
		return;
	}
	$bp = buddypress();
	if ( false === $prev ) {
		unset( $bp->displayed_user );
	} else {
		$bp->displayed_user = $prev;
	}
}

/** Generic colour roles for any block. */
function gend_society_lbsite_roles_generic() {
	return array(
		'accent'  => array( __( 'Buttons & links', 'gend-society' ), array(), array( '& :is(button,.button,.btn,[class*="btn"],input[type=submit]){background:%c!important;border-color:%c!important}', '& a:not([class*="btn"]):not(.button){color:%c}' ) ),
		'text'    => array( __( 'Text', 'gend-society' ), array(), array( '&{color:%c}', '& :is(h1,h2,h3,h4,h5,p,li,span,label){color:%c}' ) ),
		'surface' => array( __( 'Cards', 'gend-society' ), array(), array( '& :is([class*="card"]:not([class*="__"]),[class*="item"]:not([class*="__"])){background:%c!important}' ) ),
		'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& :is([class*="card"]:not([class*="__"]),[class*="item"]:not([class*="__"]),input,select,textarea){border-color:%c!important}' ) ),
	);
}

/** Titles for group blocks registered without one. */
const GEND_SOCIETY_LBSITE_TITLES = array(
	'gdc-blocks/group-identity-card'      => 'Group Identity Card',
	'gdc-blocks/group-connected-app-card' => 'Group Connected App Card',
	'gdc-blocks/group-pm-console-card'    => 'Group Project Console Card',
	'gdc-blocks/financial-projections'    => 'Financial Projections',
	'gdc-blocks/investment-contract'      => 'Investment Contract',
	'gdc-blocks/slide-deck'               => 'Slide Deck',
	'gdc-blocks/endpoint-panel'           => 'Group App Section',
	'gdc-blocks/leo-wireframe'            => 'Wireframe',
);

add_filter(
	'register_block_type_args',
	static function ( $args, $name ) {
		if ( empty( $args['title'] ) && isset( GEND_SOCIETY_LBSITE_TITLES[ $name ] ) ) {
			$args['title'] = GEND_SOCIETY_LBSITE_TITLES[ $name ];
		}
		if ( ! in_array( $name, gend_society_lbsite_extend(), true ) || empty( $args['render_callback'] ) || ! is_callable( $args['render_callback'] ) ) {
			return $args;
		}
		$extra = gend_society_lb_attributes();
		unset( $extra['atts'] );
		$args['attributes']      = array_merge( $extra, isset( $args['attributes'] ) ? (array) $args['attributes'] : array() );
		$orig                    = $args['render_callback'];
		$args['render_callback'] = static function ( $attrs, $content = '', $block = null ) use ( $orig, $name ) {
			$attrs = (array) $attrs;
			if ( ! empty( $attrs['visibility'] ) && ! gend_society_lb_visible( (array) $attrs['visibility'] ) && ! gend_society_lb_is_editing() ) {
				return '';
			}
			// In an editor with no profile being viewed, profile blocks show your own profile (real widgets and data)
			// instead of a "Shown on member profiles" placeholder. The displayed member is put back right after.
			$as_me = 0 === strpos( $name, 'gend-society/profile-' ) ? gend_society_lbsite_demo_member_start() : null;
			try {
				$html = call_user_func( $orig, $attrs, $content, $block );
			} finally {
				gend_society_lbsite_demo_member_end( $as_me );
			}
			return gend_society_lbsite_dress( $name, (string) $html, $attrs );
		};
		return $args;
	},
	20,
	2
);

/**
 * Heading, empty message, colours and CSS around a block's own output; unchanged when none are set.
 *
 * @param string $name  Block name.
 * @param string $html  Its output.
 * @param array  $attrs Attributes.
 * @return string
 */
function gend_society_lbsite_dress( $name, $html, $attrs ) {
	static $n  = 0;
	$heading   = isset( $attrs['heading'] ) ? trim( (string) $attrs['heading'] ) : '';
	$empty_msg = isset( $attrs['emptyMessage'] ) ? trim( (string) $attrs['emptyMessage'] ) : '';
	$custom    = isset( $attrs['custom'] ) && is_array( $attrs['custom'] ) ? array_filter( $attrs['custom'] ) : array();
	if ( '' === $heading && '' === $empty_msg && ! $custom ) {
		return $html;
	}
	if ( '' !== $empty_msg && '' === trim( wp_strip_all_tags( preg_replace( '#<(script|style)\b.*?</\1>#is', '', $html ) ) ) && ! preg_match( '/<(img|canvas|svg|iframe|video)\b/i', $html ) ) {
		$html = '<p class="gs-live-empty">' . esc_html( $empty_msg ) . '</p>';
	}
	if ( $custom && function_exists( 'gend_society_scx_render' ) ) {
		++$n;
		$tag  = 'block:' . $name;
		$html = gend_society_scx_render( $html, $tag, gend_society_scx_merge( $tag, gend_society_scx_sanitize( $tag, $custom ) ), 'gs-scx-x' . $n );
	}
	if ( '' !== $heading ) {
		$level = isset( $attrs['headingLevel'] ) ? max( 1, min( 6, (int) $attrs['headingLevel'] ) ) : 2;
		$html  = '<h' . $level . ' class="gs-live-heading">' . esc_html( $heading ) . '</h' . $level . '>' . $html;
	}
	return '<div class="gs-live-extend">' . $html . '</div>';
}

// The builder canvas of a profile or group layout (or a page with profile blocks): the profile page's styles.
// Those load only on profile pages (bp_is_user), so the header drew unstyled in the builder (2026-12-01).
add_action(
	'wp_enqueue_scripts',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks styles for an editor's canvas.
		$id = isset( $_REQUEST['gsb_canvas'] ) ? absint( $_REQUEST['gsb_canvas'] ) : 0;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$post = get_post( $id );
		if ( ! $post ) {
			return;
		}
		$types = array( 'gdc_profile_header', 'gdc_profile_tab', 'gdc_bp_layout', 'gdc_group_header', 'gdc_group_page' );
		if ( ! in_array( $post->post_type, $types, true ) && false === strpos( (string) $post->post_content, 'gend-society/profile-' ) ) {
			return;
		}
		if ( function_exists( 'gend_society_global_youzify_css' ) && ! wp_style_is( 'gdc-youzify-global' ) ) {
			wp_register_style( 'gdc-youzify-global', false, array(), GEND_SOCIETY_VERSION );
			wp_enqueue_style( 'gdc-youzify-global' );
			wp_add_inline_style( 'gdc-youzify-global', gend_society_global_youzify_css() );
		}
		if ( function_exists( 'gend_society_profile_header_css' ) && ! wp_style_is( 'gdc-profile-header' ) ) {
			wp_register_style( 'gdc-profile-header', false, array(), GEND_SOCIETY_VERSION );
			wp_enqueue_style( 'gdc-profile-header' );
			wp_add_inline_style( 'gdc-profile-header', gend_society_profile_header_css() );
		}
	},
	30
);

/**
 * Where a block made for one kind of page belongs: block name => post types (2026-12-01, owner: blocks that only
 * work on certain pages are only offered when editing those pages). Others are offered everywhere.
 *
 * @return array<string,string[]>
 */
function gend_society_lbsite_block_contexts() {
	$group   = array( 'gdc_group_header', 'gdc_group_page', 'gdc_bp_layout' );
	$profile = array( 'gdc_profile_header', 'gdc_profile_tab', 'gdc_bp_layout' );
	$map     = array();
	foreach ( array( 'group-name', 'group-description', 'group-avatar', 'group-status', 'group-members-count', 'group-last-active', 'group-link', 'app-name', 'app-link', 'pm-avatar', 'pm-name', 'group-buttons', 'app-sections', 'pm-chat', 'invest-button', 'group-app-section', 'group-tab-app', 'group-projects' ) as $slug ) {
		$map[ 'gend-society/live-' . $slug ] = $group;
	}
	$map['gend-society/live-proposal-title'] = array_merge( $group, array( 'st_proposal' ) );
	foreach ( array( 'gdc-blocks/endpoint-panel', 'gdc-blocks/group-identity-card', 'gdc-blocks/group-connected-app-card', 'gdc-blocks/group-pm-console-card', 'gend-society/group-members', 'gend-society/group-about' ) as $name ) {
		$map[ $name ] = $group;
	}
	foreach ( array( 'profile-header-classic', 'profile-cover', 'profile-avatar', 'profile-name', 'profile-handle', 'profile-member-type', 'profile-bio', 'profile-actions', 'profile-nav', 'profile-tab-content', 'profile-widget' ) as $slug ) {
		$map[ 'gend-society/' . $slug ] = $profile;
	}
	/**
	 * Blocks offered only on some kinds of page.
	 *
	 * @param array $map Block name => post types.
	 */
	return (array) apply_filters( 'gend_society_block_contexts', $map );
}

add_filter(
	'gend_builder_app_widgets',
	static function ( $widgets, $context ) {
		$type = isset( $context['postType'] ) ? (string) $context['postType'] : '';
		if ( '' === $type ) {
			return $widgets;
		}
		$map = gend_society_lbsite_block_contexts();
		return array_filter(
			(array) $widgets,
			static function ( $w ) use ( $map, $type ) {
				if ( ! isset( $w['h'] ) || ! preg_match( '/data-gs-live-block="([^"]+)"/', (string) $w['h'], $m ) || ! isset( $map[ $m[1] ] ) ) {
					return true;
				}
				return in_array( $type, $map[ $m[1] ], true );
			}
		);
	},
	10,
	2
);

/**
 * The library's store blocks split into Shop, Products, Orders and Account, and one entry per feature (the
 * generic shortcode list repeated the named My Account entries). 2026-12-01, owner.
 */
add_filter(
	'gend_builder_app_widgets',
	static function ( $widgets ) {
		$src = static function ( $h ) {
			if ( preg_match( '/data-gs-live-block="([^"]+)"/', (string) $h, $m ) ) {
				return 'block:' . $m[1];
			}
			if ( preg_match( '/gsb-live-src">([^<]*)/', (string) $h, $m ) ) {
				return 'sc:' . trim( html_entity_decode( $m[1] ) );
			}
			return '';
		};
		$part = static function ( $s ) {
			$rules = array(
				'Account'  => '#^(sc:\[(woocommerce_my_account|gend_account_|gend_(order|download|payment)_cards)|block:gend-society/live-(spend-summary|balance))#',
				'Orders'   => '#^(sc:\[(woocommerce_(cart|checkout|order_tracking|messages)|gdc_wc_checkout|shop_messages)|block:woocommerce/(order-confirmation|mini-cart|cart|checkout|payment-method|classic-shortcode)|block:woocommerce-paypal|block:gend-society/live-woo-(cart|checkout))#',
				'Products' => '#^(sc:\[(product |product\]|product_page|product_attribute|add_to_cart|gend_price|gend_variation|related_products)|block:woocommerce/(add-to-cart|product-(details|image-gallery|meta|reviews|review-form)|reviews-by|all-reviews|featured-product)|block:gend-society/live-(variation-cards|purchase-options|low-stock|stock-))#',
			);
			foreach ( $rules as $g => $re ) {
				if ( preg_match( $re, $s ) ) {
					return $g;
				}
			}
			return 'Shop';
		};
		$seen = array();
		$out  = array();
		// Later entries are the hand-named ones (curated list): keep those when the same feature is listed twice.
		foreach ( array_reverse( (array) $widgets ) as $w ) {
			$s = isset( $w['h'] ) ? $src( $w['h'] ) : '';
			if ( '' !== $s && isset( $seen[ $s ] ) ) {
				continue;
			}
			if ( '' !== $s ) {
				$seen[ $s ] = true;
			}
			if ( isset( $w['g'] ) && 'Store' === $w['g'] ) {
				$w['g'] = $part( $s );
			}
			$out[] = $w;
		}
		return array_reverse( $out );
	},
	20
);

/**
 * Wallet & rewards split into Wallet and Rewards; the points plugin's referral (affiliate) stats are not offered -
 * gend.me's own affiliate programme replaced them (owner 2026-12-01).
 */
add_filter(
	'gend_builder_app_widgets',
	static function ( $widgets ) {
		$out = array();
		foreach ( (array) $widgets as $w ) {
			$h = isset( $w['h'] ) ? (string) $w['h'] : '';
			if ( preg_match( '/data-gs-live-block="gend-society\/live-referral-stats"|\[mycred_(referral|affiliate)/', $h ) ) {
				continue;
			}
			if ( isset( $w['g'] ) && 'Wallet & rewards' === $w['g'] ) {
				$w['g'] = preg_match( '/live-(badges|my-badges|badges-list|ranks-list|my-rank|my-ranks|rank-progress|leaderboard|leaderboard-position|reward-trigger)"|\[action_hooks_list/', $h ) ? 'Rewards' : 'Wallet';
			}
			$out[] = $w;
		}
		return $out;
	},
	30
);

// wp-admin: the left icon menu and the Design Studio's right icon rail sit in the middle of the screen's height
// (owner 2026-12-01). "safe" keeps a long list starting at the top instead of cutting it off.
add_action(
	'admin_head',
	static function () {
		// The standard WordPress admin (the free build, or the skin switched off) keeps its own menu layout:
		// only the Design Studio's rail is centred there.
		$gs_native_admin = function_exists( 'gend_society_admin_experience' ) && 'native' === gend_society_admin_experience();
		echo '<style id="gs-rails-centre">'
			. ( $gs_native_admin ? '' : '#adminmenu{display:flex!important;flex-direction:column;justify-content:safe center;min-height:calc(100vh - var(--wp-admin--admin-bar--height,32px) - 28px);margin-top:0!important;margin-bottom:0!important}#adminmenu>li{flex:none}#adminmenu>#collapse-menu{order:99}' )
			. '.gs-studio .gs-st-nav{display:flex!important;flex-direction:column;justify-content:safe center;padding-bottom:12px!important}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	}
);


/* ── The activity feed's blocks: colours, parts and wording (owner 2026-12-01) ──────────────────────
 * "the activity feed all the sections should be able to be edited and stylized: the names on the buttons, the
 * individual text formatting, button animations and styling". Each activity block gets colour roles, parts that
 * can be hidden and every label renamable (textNodes); Buttons & motion comes with every live widget. */
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$sec = static function ( $key, $label, $sel ) {
			return array(
				'key'       => $key,
				'label'     => $label,
				'selectors' => (array) $sel,
			);
		};
		$schema['block:gend-society/activity-tabs'] = array(
			'textNodes' => true,
			'colors'    => array(
				'bar'     => array( __( 'Tab bar background', 'gend-society' ), array(), array( '& .item-list-tabs,& .activity-type-tabs{background:%c!important}' ) ),
				'tab'     => array( __( 'Tabs', 'gend-society' ), array(), array( '& .item-list-tabs li a{background:%c!important}' ) ),
				'tabtxt'  => array( __( 'Tab text', 'gend-society' ), array(), array( '& .item-list-tabs li a{color:%c!important}' ) ),
				'active'  => array( __( 'Active tab', 'gend-society' ), array(), array( '& .item-list-tabs li.selected a,& .item-list-tabs li.current a{background:%c!important;border-color:%c!important}' ) ),
				'acttxt'  => array( __( 'Active tab text', 'gend-society' ), array(), array( '& .item-list-tabs li.selected a,& .item-list-tabs li.current a{color:%c!important}' ) ),
				'count'   => array( __( 'Counters', 'gend-society' ), array(), array( '& .item-list-tabs li a span{background:%c!important}' ) ),
				'icons'   => array( __( 'Icons (filter, search)', 'gend-society' ), array(), array( '& .youzify-activity-show-filter i,& .youzify-activity-show-search i,& .youzify-mobile-nav-item i{color:%c!important}' ) ),
				'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& .item-list-tabs li a{border-color:%c!important}' ) ),
			),
			'sections'  => array(
				$sec( 'all', __( 'All Members tab', 'gend-society' ), '#activity-all' ),
				$sec( 'friends', __( 'My Friends tab', 'gend-society' ), '#activity-friends' ),
				$sec( 'groups', __( 'My Groups tab', 'gend-society' ), '#activity-groups' ),
				$sec( 'mentions', __( 'Mentions tab', 'gend-society' ), '#activity-mentions' ),
				$sec( 'counts', __( 'Counters', 'gend-society' ), '.item-list-tabs li a span' ),
				$sec( 'filter', __( 'Filter', 'gend-society' ), array( '.youzify-activity-show-filter', '#activity-filter-select', '.youzify-show-activity-filter' ) ),
				$sec( 'search', __( 'Search', 'gend-society' ), array( '.youzify-activity-show-search', '.youzify-activity-search', '.youzify-show-activity-search' ) ),
				$sec( 'mobile', __( 'Phone menu bar', 'gend-society' ), '.youzify-mobile-nav' ),
			),
		);
		$schema['block:gend-society/activity-post-form'] = array(
			'textNodes' => true,
			'colors'    => array(
				'box'     => array( __( 'Form background', 'gend-society' ), array(), array( '& .youzify-wall-form{background:%c!important}' ) ),
				'field'   => array( __( 'Writing area', 'gend-society' ), array(), array( '& .youzify-wall-textarea,& textarea{background:%c!important}' ) ),
				'text'    => array( __( 'Text', 'gend-society' ), array(), array( '& textarea,& label,& .youzify-wall-form{color:%c!important}' ) ),
				'type'    => array( __( 'Post type buttons', 'gend-society' ), array(), array( '& .youzify-wall-opts-item label{background:%c!important}' ) ),
				'typetxt' => array( __( 'Post type text', 'gend-society' ), array(), array( '& .youzify-wall-opts-item label{color:%c!important}' ) ),
				'typeon'  => array( __( 'Chosen post type', 'gend-society' ), array(), array( '& .youzify-wall-opts-item input:checked+label,& .youzify-wall-opts-item label.active{background:%c!important}' ) ),
				'post'    => array( __( 'Post button', 'gend-society' ), array(), array( '& button[type=submit],& .youzify-wall-post{background:%c!important;border-color:%c!important}' ) ),
				'posttxt' => array( __( 'Post button text', 'gend-society' ), array(), array( '& button[type=submit],& .youzify-wall-post{color:%c!important}' ) ),
				'tools'   => array( __( 'Tool icons', 'gend-society' ), array(), array( '& .youzify-form-tool i,& .youzify-form-tool{color:%c!important}' ) ),
				'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& .youzify-wall-form,& textarea,& select{border-color:%c!important}' ) ),
			),
			'sections'  => array(
				$sec( 'types', __( 'Post types (Status, Photo…)', 'gend-society' ), '.youzify-wall-options' ),
				$sec( 'tools', __( 'Attach, emoji and tag tools', 'gend-society' ), '.youzify-form-tool' ),
				$sec( 'attach', __( 'Attachments area', 'gend-society' ), '.youzify-attachments' ),
				$sec( 'privacy', __( 'Privacy choice', 'gend-society' ), array( '.youzify-wall-privacy', 'select[name="privacy"]' ) ),
				$sec( 'postin', __( '“Post in” choice', 'gend-society' ), array( '.youzify-wall-post-in', '#whats-new-post-in-box' ) ),
			),
		);
		$schema['block:gend-society/activity-feed'] = array(
			'textNodes' => true,
			'colors'    => array(
				'card'    => array( __( 'Post cards', 'gend-society' ), array(), array( '& .activity-list>li,& .activity-item{background:%c!important}' ) ),
				'text'    => array( __( 'Post text', 'gend-society' ), array(), array( '& .activity-inner,& .activity-content p{color:%c!important}' ) ),
				'name'    => array( __( 'Names and links', 'gend-society' ), array(), array( '& .activity-header a,& .activity-content a{color:%c!important}' ) ),
				'meta'    => array( __( 'Time and details', 'gend-society' ), array(), array( '& .time-since,& .youzify-timestamp-area,& .activity-header{color:%c!important}' ) ),
				'button'  => array( __( 'Buttons', 'gend-society' ), array(), array( '& .generic-button a,& .activity-meta a,& a.button,& button{background:%c!important;border-color:%c!important}' ) ),
				'btntxt'  => array( __( 'Button text', 'gend-society' ), array(), array( '& .generic-button a,& .activity-meta a,& a.button,& button{color:%c!important}' ) ),
				'comment' => array( __( 'Comments area', 'gend-society' ), array(), array( '& .activity-comments{background:%c!important}' ) ),
				'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& .activity-list>li,& .activity-item,& .activity-comments{border-color:%c!important}' ) ),
			),
			'sections'  => array(
				$sec( 'avatars', __( 'Pictures', 'gend-society' ), '.activity-avatar' ),
				$sec( 'time', __( 'Time and privacy', 'gend-society' ), '.youzify-timestamp-area' ),
				$sec( 'stats', __( 'Likes and comment counts', 'gend-society' ), '.youzify-activity-statistics' ),
				$sec( 'actions', __( 'Like, comment and share buttons', 'gend-society' ), '.activity-meta' ),
				$sec( 'comments', __( 'Comments', 'gend-society' ), '.activity-comments' ),
				$sec( 'friend', __( 'Add friend / message buttons', 'gend-society' ), array( '.friendship-button', '.generic-button' ) ),
				$sec( 'tools', __( 'Post menu (…)', 'gend-society' ), '.youzify-show-item-tools' ),
			),
		);
		$schema['block:gend-society/activity-sidebar'] = array(
			'textNodes' => true,
			'colors'    => array(
				'card'   => array( __( 'Cards', 'gend-society' ), array(), array( '& .widget,& .widget_block,& .youzify-widget{background:%c!important}' ) ),
				'text'   => array( __( 'Text', 'gend-society' ), array(), array( '& .widget,& .youzify-widget{color:%c!important}' ) ),
				'link'   => array( __( 'Links', 'gend-society' ), array(), array( '& a{color:%c!important}' ) ),
				'border' => array( __( 'Borders', 'gend-society' ), array(), array( '& .widget,& .youzify-widget{border-color:%c!important}' ) ),
			),
			'sections'  => array(),
		);
		return $schema;
	},
	40
);
