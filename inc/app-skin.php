<?php
/**
 * App skin (2026-11-26, owner: "presentable as coming from a professional web design agency").
 *
 * The hub's apps embedded on a member web app (Projects board, the Sales Team affiliate portal) arrive in gend.me's
 * own dark neon look, which reads as another product dropped into the page. On a branded web app this restyles them
 * in the site's style guide: a deep surface made from the brand's own dark and primary colours, the brand's primary
 * and highlight colours in place of magenta, cyan and green, and the site's heading and body fonts. Colours come from
 * the theme's palette presets, so a style guide change carries through. Inert on the main site and on web apps
 * without a style guide (gend_society_sb_scoped()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function gend_society_skin_on() {
	return function_exists( 'gend_society_sb_scoped' ) && gend_society_sb_scoped() && ! is_admin();
}

add_filter( 'body_class', 'gend_society_skin_body_class' );
function gend_society_skin_body_class( $classes ) {
	if ( gend_society_skin_on() ) {
		$classes[] = 'gs-app-skin';
	}
	return $classes;
}

// Late, after the apps' own stylesheets, so equal rules take the brand.
add_action( 'wp_enqueue_scripts', 'gend_society_skin_css', 120 );
function gend_society_skin_css() {
	if ( ! gend_society_skin_on() ) {
		return;
	}
	wp_enqueue_style( 'gend-society-app-skin', GEND_SOCIETY_URL . 'assets/app-skin.css', array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/app-skin.css' ) );
}

/**
 * 2026-11-26: the team's Projects board and dashboards on a web app, for someone who can't use them: a card in the
 * site's style (sign in, or ask to join the team) instead of an empty page or the board's "Network error".
 */
add_filter( 'do_shortcode_tag', 'gend_society_skin_locked', 10, 3 );
function gend_society_skin_locked( $out, $tag, $attr ) {
	if ( ! in_array( $tag, array( 'psoo_pm_group_projects', 'psoo_dashboard' ), true ) || ! gend_society_skin_on() ) {
		return $out;
	}
	$uid = get_current_user_id();
	$gid = (int) ( is_array( $attr ) ? ( $attr['group_id'] ?? 0 ) : 0 );
	if ( 'psoo_dashboard' === $tag ) {
		$ok = '' !== trim( (string) $out );
	} else {
		$ok = $uid && ( is_super_admin( $uid ) || gend_society_skin_on_team( $uid, $gid ) || ( is_array( $attr ) && 'profile' === ( $attr['scope'] ?? '' ) ) );
	}
	if ( $ok ) {
		return $out;
	}
	$here = is_singular() ? (string) get_permalink() : home_url( '/' );
	if ( ! $uid ) {
		$title = __( 'Sign in to open the workspace', 'gend-society' );
		$text  = __( 'Projects, tasks and the team\'s numbers live here. Sign in with your account to see them.', 'gend-society' );
		$link  = '<a class="gs-skin-locked__go" href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Sign in', 'gend-society' ) . '</a>';
	} else {
		$title = __( 'This is the team\'s workspace', 'gend-society' );
		$text  = __( 'Only the people on the team can open it. If you work with us, ask the site owner to add you to the team.', 'gend-society' );
		$link  = '<a class="gs-skin-locked__go" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the home page', 'gend-society' ) . '</a>';
	}
	return '<div class="gs-skin-locked" role="note"><span class="gs-skin-locked__mark" aria-hidden="true"></span><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $text ) . '</p><p>' . $link . '</p></div>';
}

/** On the group's team on gend.me: a confirmed member of the BuddyPress group (stored on the main site). */
function gend_society_skin_on_team( $uid, $gid ) {
	if ( $uid <= 0 || $gid <= 0 ) {
		return false;
	}
	global $wpdb;
	$table = $wpdb->base_prefix . 'bp_groups_members';
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE group_id = %d AND user_id = %d AND is_confirmed = 1 AND is_banned = 0 LIMIT 1", $gid, $uid ) );
}
