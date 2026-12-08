<?php
/**
 * "Make it editable" for any block drawn by code (owner 2026-12-01: everything in the theme builder editable).
 *
 * The GenD Builder sends a live widget (a live block placeholder or a shortcode); this renders it as the editor
 * sees it (example group / member), then hands back ordinary HTML the builder edits like any page: every heading,
 * text, button, image and box its own part. What differs per group or member becomes a {{token}} the site fills
 * for each one (group name and address, member name and photo…), security codes in links and forms become tokens
 * that are made fresh on every view, and sign-in / sign-up links follow the page they are on. Styles and scripts
 * the block needs come along (kept together in one hidden part).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Actions whose security codes (nonces) are made fresh on every view when found in converted HTML. */
function gend_society_mk_nonce_actions() {
	return (array) apply_filters( 'gend_society_mk_nonce_actions', array( 'groups_join_group', 'groups_request_membership', 'groups_leave_group', 'groups_accept_invite', 'groups_reject_invite', 'friends_add_friend', 'friends_remove_friend', 'wp_rest', 'bp_nouveau_groups', 'bp_nouveau_members', 'gend_wallet_nonce', 'psoo_nonce', 'gs_join' ) );
}

// Tokens for converted HTML: where to sign in / sign up from this page, and fresh security codes.
add_filter(
	'gend_society_lh_context',
	static function ( $ctx ) {
		$here                    = isset( $_SERVER['REQUEST_URI'] ) ? home_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : home_url( '/' );
		$ctx['site.login_url']    = wp_login_url( $here );
		$ctx['site.register_url'] = wp_registration_url();
		$ctx['site.logout_url']   = wp_logout_url( $here );
		foreach ( gend_society_mk_nonce_actions() as $action ) {
			$ctx[ 'site.nonce_' . sanitize_key( $action ) ] = wp_create_nonce( $action );
		}
		return $ctx;
	}
);

/**
 * Puts tokens where a rendered block holds per-group / per-member values.
 *
 * @param string $html Body HTML (no styles or scripts).
 * @param array  $ctx  Token values of the example the block was drawn for.
 * @return string
 */
function gend_society_mk_tokenize( $html, array $ctx ) {
	// Security codes first (they are short and could collide with other values).
	$actions = gend_society_mk_nonce_actions();
	$html    = preg_replace_callback(
		'/\b[a-f0-9]{10}\b/',
		static function ( $m ) use ( $actions ) {
			foreach ( $actions as $a ) {
				if ( wp_verify_nonce( $m[0], $a ) ) {
					return '{{site.nonce_' . sanitize_key( $a ) . '}}';
				}
			}
			return $m[0];
		},
		$html
	);
	// Sign-in / sign-up links follow the page they end up on.
	$html = preg_replace_callback(
		'#https?://[^"\'\s<>]*wp-login\.php(?:\?[^"\'\s<>]*)?#',
		static function ( $m ) {
			return false !== strpos( $m[0], 'action=register' ) ? '{{site.register_url}}' : '{{site.login_url}}';
		},
		$html
	);
	$reg = wp_registration_url();
	if ( $reg && false === strpos( $reg, 'wp-login.php' ) ) {
		$html = str_replace( array( esc_url( $reg ), $reg ), '{{site.register_url}}', $html );
	}
	// Per-group / per-member values, longest first.
	$skip = array( 'link', 'name', '__app', 'group.id', 'member.id', 'pm.id', 'group.initial', 'member.initial', 'pm.initial', 'app.initial', 'group.status', 'group.status_color', 'user.logged_in', 'site.url' );
	$vals = array();
	foreach ( $ctx as $k => $v ) {
		if ( ! is_scalar( $v ) || in_array( $k, $skip, true ) || 0 === strpos( (string) $k, 'site.nonce_' ) || 0 === strpos( (string) $k, 'can.' ) ) {
			continue;
		}
		$v = trim( (string) $v );
		if ( mb_strlen( $v ) < 4 || '1' === $v ) {
			continue;
		}
		$vals[ $k ] = $v;
	}
	uasort(
		$vals,
		static function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	foreach ( $vals as $k => $v ) {
		$forms = array_unique( array_filter( array( $v, esc_html( $v ), esc_attr( $v ), esc_url( $v ), untrailingslashit( $v ), esc_url( untrailingslashit( $v ) ) ) ) );
		usort(
			$forms,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $forms as $f ) {
			if ( mb_strlen( $f ) >= 4 ) {
				$html = str_replace( $f, '{{' . $k . '}}', $html );
			}
		}
	}
	return $html;
}

/**
 * A live widget's source turned into editable HTML.
 *
 * @param string $source  Live block placeholder (<div data-gs-live-block…>) or shortcode text.
 * @param int    $post_id The page being edited (its group / member).
 * @return array|WP_Error { html, tokens }
 */
function gend_society_mk_convert( $source, $post_id ) {
	$source = trim( (string) $source );
	if ( '' === $source ) {
		return new WP_Error( 'gs_mk_empty', __( 'Nothing to convert.', 'gend-society' ), array( 'status' => 400 ) );
	}
	if ( $post_id ) {
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- resolves the template's group / member.
	}
	$gprev = function_exists( 'gend_society_ld_demo_group_start' ) ? gend_society_ld_demo_group_start() : null;
	$mprev = function_exists( 'gend_society_lbsite_demo_member_start' ) ? gend_society_lbsite_demo_member_start() : null;
	global $wp_styles;
	$before = $wp_styles instanceof WP_Styles ? $wp_styles->queue : array();
	ob_start();
	try {
		if ( '[' === $source[0] ) {
			$html = do_shortcode( $source );
		} elseif ( function_exists( 'gend_society_lh_fill' ) ) {
			$html = gend_society_lh_fill( $source, gend_society_lh_context( (int) $post_id ), false );
		} else {
			$html = do_blocks( $source );
		}
		$ctx = function_exists( 'gend_society_lh_context' ) ? gend_society_lh_context( (int) $post_id ) : array();
	} finally {
		$printed = (string) ob_get_clean();
		if ( function_exists( 'gend_society_lbsite_demo_member_end' ) ) {
			gend_society_lbsite_demo_member_end( $mprev );
		}
		if ( function_exists( 'gend_society_ld_demo_group_end' ) ) {
			gend_society_ld_demo_group_end( $gprev );
		}
	}
	$html = $printed . (string) $html;
	if ( '' === trim( wp_strip_all_tags( preg_replace( '#<(style|script)\b.*?</\1>#is', '', $html ) ) ) && ! preg_match( '#<(img|svg|video|iframe|canvas)\b#i', $html ) ) {
		return new WP_Error( 'gs_mk_blank', __( 'This block shows nothing here to edit (it may only show on its own page or for some viewers).', 'gend-society' ), array( 'status' => 400 ) );
	}
	// Styles the block loaded while drawing, and its own styles and scripts: one hidden part.
	$assets = '';
	if ( $wp_styles instanceof WP_Styles ) {
		foreach ( array_diff( $wp_styles->queue, $before ) as $h ) {
			$st = isset( $wp_styles->registered[ $h ] ) ? $wp_styles->registered[ $h ] : null;
			if ( $st && $st->src ) {
				$src     = preg_match( '#^(https?:)?//#', $st->src ) ? $st->src : site_url( $st->src );
				$assets .= '<link rel="stylesheet" href="' . esc_url( add_query_arg( 'ver', $st->ver ? $st->ver : GEND_SOCIETY_VERSION, $src ) ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- styles a block queued while drawing, carried in the returned editable part.
			}
			$inline = $wp_styles->get_data( $h, 'after' );
			if ( $inline ) {
				$assets .= '<style>' . implode( "\n", (array) $inline ) . '</style>';
			}
		}
	}
	preg_match_all( '#<(style|script)\b[^>]*>.*?</\1>|<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#is', $html, $am );
	$assets .= implode( "\n", $am[0] );
	// Same-site files load from the site's own address (no http/https mix-ups), each once.
	$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$assets = preg_replace( '#(href|src)=(["\'])https?://' . preg_quote( $host, '#' ) . '/#i', '$1=$2/', $assets );
	$seen   = array();
	$assets = preg_replace_callback(
		'#<link\b[^>]*href=["\']([^"\'?]+)[^>]*>#i',
		static function ( $m ) use ( &$seen ) {
			if ( isset( $seen[ $m[1] ] ) ) {
				return '';
			}
			$seen[ $m[1] ] = true;
			return $m[0];
		},
		$assets
	);
	$body    = trim( str_replace( $am[0], '', $html ) );
	$body    = gend_society_mk_tokenize( $body, $ctx );
	$tokens  = array();
	if ( preg_match_all( '/\{\{([a-z]+\.[\w.]+)\}\}/', $body, $tm ) ) {
		$tokens = array_values( array_unique( $tm[1] ) );
	}
	$out = ( '' !== $assets ? '<div data-gsb="html" class="gs-mk-assets" style="display:none">' . $assets . '</div>' : '' ) . $body;
	return array(
		'html'   => $out,
		'tokens' => $tokens,
	);
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/live-html/editable',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' ) && current_user_can( 'unfiltered_html' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$res = gend_society_mk_convert( (string) $r->get_param( 'source' ), (int) $r->get_param( 'postId' ) );
					return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
				},
			)
		);
	}
);

// Mostly-content blocks become editable as soon as the builder opens a page with them.
add_filter(
	'gend_society_lb_auto_editable',
	static function ( $names ) {
		$names[] = 'gend-society/live-group-visitor-page';
		return $names;
	}
);

// The builder's URL for it.
add_filter(
	'gend_society_lb_editable_url',
	static function () {
		return rest_url( 'gend-society/v1/live-html/editable' );
	}
);
