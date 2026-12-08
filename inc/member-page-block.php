<?php
/**
 * Member Page block (owner 2026-12-01: "the custom page builder that we use on gend.me overview page needs to become a
 * block that can style as well and add to any of the pages" - the page each member builds for their Overview Cover).
 *
 * [gend_member_page who="shown|me|user" user="<username>" edit="yes|no"]: the member's own built page
 * (gdc_profile_page), rendered as their Overview shows it, on any page. Live block live-member-page with colours,
 * wording and Buttons & motion; its empty message shows when the member has not built a page. Pages live on the
 * main site only. Never creates a page for anyone.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whose page.
 *
 * @param array $a Attributes.
 * @return int User id (0 = nobody).
 */
function gend_society_mpb_user( array $a ) {
	if ( 'user' === $a['who'] ) {
		$u = get_user_by( 'login', sanitize_user( (string) $a['user'] ) );
		if ( ! $u ) {
			$u = get_user_by( 'slug', sanitize_title( (string) $a['user'] ) );
		}
		return $u ? (int) $u->ID : 0;
	}
	if ( 'shown' === $a['who'] && function_exists( 'bp_displayed_user_id' ) && bp_displayed_user_id() ) {
		return (int) bp_displayed_user_id();
	}
	$editing = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	// "Me", or no profile being viewed: the signed-in member (in the builder, the editor as the example).
	return ( 'me' === $a['who'] || $editing ) ? (int) get_current_user_id() : 0;
}

/**
 * [gend_member_page] - a member's own built page.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_mpb_render( $atts = array() ) {
	$a = shortcode_atts( array( 'who' => 'shown', 'user' => '', 'edit' => 'no' ), $atts, 'gend_member_page' );
	if ( is_multisite() && ! is_main_site() ) {
		return '';
	}
	$uid = gend_society_mpb_user( $a );
	$pid = $uid ? (int) get_user_meta( $uid, '_gend_society_profile_page_id', true ) : 0;
	$p   = $pid ? get_post( $pid ) : null;
	if ( ! $p || 'publish' !== $p->post_status || (int) $p->post_author !== $uid || '' === trim( (string) $p->post_content ) ) {
		return '';
	}
	$key  = 'gend_society_ppe_html_' . $pid; // The Overview's own cache (busted when the page is saved).
	$html = get_transient( $key );
	if ( false === $html ) {
		$html = apply_filters( 'the_content', do_blocks( $p->post_content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		set_transient( $key, $html, HOUR_IN_SECONDS );
	}
	if ( false !== strpos( (string) $html, 'data-gsb' ) && function_exists( 'gend_builder_maybe_enqueue_runtime' ) ) {
		gend_builder_maybe_enqueue_runtime( (string) $html, array() );
	}
	$edit = '';
	if ( 'yes' === $a['edit'] && get_current_user_id() === $uid && function_exists( 'bp_members_get_user_url' ) ) {
		$edit = '<p class="gs-mpb-edit"><a class="gs-mpb-edit__btn" href="' . esc_url( bp_members_get_user_url( $uid ) ) . '">' . esc_html__( 'Edit your page', 'gend-society' ) . '</a></p>';
	}
	return '<div class="gs-mpb" data-member="' . (int) $uid . '">' . $edit . $html . '</div>';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_member_page', 'gend_society_mpb_render' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['member-page'] = array( 'tag' => 'gend_member_page', 'category' => 'gend-fields' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_member_page'] = array(
			'label'       => __( 'Member Page', 'gend-society' ),
			'description' => __( 'The page a member built for their profile Overview, shown here: the member whose profile is open, the signed-in member, or one chosen member.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_member_page' === $tag ? array( array( 'name' => 'who', 'default' => 'shown' ), array( 'name' => 'user', 'default' => '' ), array( 'name' => 'edit', 'default' => 'no' ) ) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$opts['gend_member_page']['who']  = array( array( 'shown', __( 'The member whose profile is open', 'gend-society' ) ), array( 'me', __( 'The signed-in member', 'gend-society' ) ), array( 'user', __( 'One member (username below)', 'gend-society' ) ) );
		$opts['gend_member_page']['edit'] = array( array( 'no', __( 'No edit link', 'gend-society' ) ), array( 'yes', __( 'Edit link for its owner', 'gend-society' ) ) );
		return $opts;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		if ( isset( $schema['gend_dash_part'] ) ) {
			$schema['gend_member_page'] = $schema['gend_dash_part'];
		}
		return $schema;
	},
	50
);
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'gend-society-mpb', false, array(), GEND_SOCIETY_VERSION );
		wp_enqueue_style( 'gend-society-mpb' );
		wp_add_inline_style( 'gend-society-mpb', '.gs-mpb{width:100%}.gs-mpb-edit{margin:0 0 12px;text-align:right}.gs-mpb-edit__btn{display:inline-flex;padding:8px 14px;border-radius:999px;border:1px solid currentColor;font-size:13px;text-decoration:none!important;opacity:.85}' );
	},
	41
);
