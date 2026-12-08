<?php
/**
 * Profile tab pages in parts (owner 2026-12-01: "yes continue" - the profile tab content as blocks).
 *
 * A profile tab's content is BuddyPress's screen for the member shown, captured while their profile loads
 * (profile-styling.php gend_society_ps_tab_open/close). The editor takes the editor's own profile's version of the
 * tab as a sample and cuts it into its sections: fixed wording becomes editable text, every other section becomes a
 * Profile Tab Part block, matched on the site by its structure so each member sees their own. A tab page that still
 * holds only the starting block is split when it is opened (a revision is kept).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The editor's own profile's version of a tab: its content as the tab page would receive it.
 *
 * @param string $slug Tab.
 * @return string
 */
function gend_society_ptp_sample( $slug ) {
	$uid = get_current_user_id();
	$key = 'gend_society_ptp_' . $uid . '_' . md5( $slug );
	$got = get_transient( $key );
	if ( is_string( $got ) ) {
		return $got;
	}
	$got = '';
	$url = function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $uid ) : ( function_exists( 'bp_core_get_user_domain' ) ? bp_core_get_user_domain( $uid ) : '' );
	if ( $url ) {
		$cookies = array();
		foreach ( $_COOKIE as $name => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed back to this site only.
			if ( 0 === strpos( (string) $name, 'wordpress_logged_in_' ) || 0 === strpos( (string) $name, 'wordpress_sec_' ) ) {
				$cookies[] = new WP_Http_Cookie( array( 'name' => $name, 'value' => (string) $value ) );
			}
		}
		$r = wp_remote_get( trailingslashit( $url ) . trailingslashit( $slug ) . '?gs_ptp_raw=1', array( 'timeout' => 20, 'cookies' => $cookies, 'user-agent' => 'gend-builder-bot (preview)' ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			$html = (string) wp_remote_retrieve_body( $r );
			$el   = function_exists( 'gend_society_ldp_find' ) ? gend_society_ldp_find( $html, '<div\b[^>]*id="gs-ptp-raw"[^>]*>' ) : null;
			if ( $el && preg_match( '#^<div\b[^>]*>#', substr( $html, $el[0] ), $o ) ) {
				$got = substr( $html, $el[0] + strlen( $o[0] ), $el[1] - $el[0] - strlen( $o[0] ) - 6 );
			}
		}
	}
	set_transient( $key, $got, 10 * MINUTE_IN_SECONDS );
	return $got;
}

// The sample request: the tab's captured content, marked (only for editors).
add_filter(
	'gend_society_ps_tab_output',
	static function ( $out ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only marker for editors.
		if ( empty( $_GET['gs_ptp_raw'] ) || ! current_user_can( 'edit_theme_options' ) ) {
			return $out;
		}
		return '<div id="gs-ptp-raw">' . gend_society_ps_tab_content() . '</div>' . $out;
	},
	1
);

/**
 * A tab content's sections: [ html, label, fixed wording?, signature ].
 *
 * @param string $html Content.
 * @return array[]
 */
function gend_society_ptp_parts( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) || ! function_exists( 'gend_society_dtp_scan' ) ) {
		return array();
	}
	$list = gend_society_dtp_scan( $html, 0, strlen( $html ) );
	for ( $d = 0; $d < 6 && 1 === count( $list ); $d++ ) {
		$one = $list[0];
		$sub = gend_society_dtp_scan( $html, $one[0] + strlen( $one[2] ), $one[1] - strlen( '</' . $one[3] . '>' ) );
		if ( count( $sub ) < 2 ) {
			break;
		}
		$list = $sub;
	}
	$out = array();
	foreach ( $list as $it ) {
		$part   = substr( $html, $it[0], $it[1] - $it[0] );
		$clean  = preg_replace( '#<(script|style|svg)\b.*?</\1>#is', '', $part );
		$static = ! preg_match( '#<(form|input|select|textarea|button|table|canvas|img|video|iframe)\b#i', $part ) && (bool) preg_match( '#<h[1-6]\b#i', $part ) && ! preg_match( '#>[^<>]*\d[^<>]*<#', $clean );
		$label  = preg_match( '#<h[1-5]\b[^>]*>(.*?)</h[1-5]>#is', $part, $hm ) ? trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $hm[1] ), ENT_QUOTES ) ) ) : '';
		if ( '' === $label || mb_strlen( $label ) > 48 ) {
			$cls   = preg_match( '#class="([^"]*)"#', $it[2], $cm ) ? preg_split( '/\s+/', trim( $cm[1] ) )[0] : $it[3];
			$label = ucfirst( trim( str_replace( array( '-', '_' ), ' ', preg_replace( '/^(youzify-|bp-|gdc-|gs-|item-)/', '', (string) $cls ) ) ) );
		}
		$out[] = array( $part, __( 'Tab', 'gend-society' ) . ': ' . $label, $static, function_exists( 'gend_society_dsec_sig' ) ? gend_society_dsec_sig( $part ) : '' );
	}
	return $out;
}

/**
 * [gend_ptab_part sig="div.item-list" n="2"] - one section of the tab for the member shown.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_ptp_part( $atts = array() ) {
	$a    = shortcode_atts( array( 'sig' => '', 'n' => 1, 'slug' => '' ), $atts, 'gend_ptab_part' );
	$edit = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	$html = function_exists( 'gend_society_ps_tab_content' ) ? (string) gend_society_ps_tab_content() : '';
	if ( '' === $html && $edit && '' !== $a['slug'] ) {
		$html = gend_society_ptp_sample( sanitize_key( $a['slug'] ) );
	}
	$parts = gend_society_ptp_parts( $html );
	foreach ( $parts as $p ) {
		if ( '' !== $a['sig'] && $p[3] === $a['sig'] ) {
			return $p[0];
		}
	}
	// Not found by structure: by position, else nothing (the member has no such section).
	$i = max( 1, (int) $a['n'] ) - 1;
	return '' === $a['sig'] && isset( $parts[ $i ] ) ? $parts[ $i ][0] : '';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_ptab_part', 'gend_society_ptp_part' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['profile-tab-part'] = array( 'tag' => 'gend_ptab_part', 'category' => 'gend-fields' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_ptab_part'] = array( 'label' => __( 'Profile Tab Part', 'gend-society' ), 'description' => __( 'One section of a profile tab, live for the member shown.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_ptab_part' === $tag ? array( array( 'name' => 'slug', 'default' => '' ), array( 'name' => 'sig', 'default' => '' ), array( 'name' => 'n', 'default' => '1' ) ) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		if ( isset( $schema['gend_dash_part'] ) ) {
			$schema['gend_ptab_part'] = $schema['gend_dash_part'];
		}
		return $schema;
	},
	50
);
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		$map['gend-society/live-profile-tab-part'] = array( 'gdc_profile_tab' );
		return $map;
	}
);

/**
 * A tab page's content from the sample: wording as text, sections as parts ('' when there is nothing to split).
 *
 * @param string $slug Tab.
 * @return string
 */
function gend_society_ptp_split_content( $slug ) {
	$parts = gend_society_ptp_parts( gend_society_ptp_sample( $slug ) );
	if ( count( $parts ) < 2 ) {
		return '';
	}
	$ctx  = function_exists( 'gend_society_lh_context' ) ? (array) gend_society_lh_context() : array();
	$html = '';
	foreach ( $parts as $i => $p ) {
		if ( $p[2] ) {
			$fixed = preg_replace( '#<script\b.*?</script>#is', '', $p[0] );
			$html .= function_exists( 'gend_society_mk_tokenize' ) ? gend_society_mk_tokenize( $fixed, $ctx ) : $fixed;
			continue;
		}
		$attrs = wp_json_encode( array( 'atts' => array( 'slug' => $slug, 'sig' => $p[3], 'n' => (string) ( $i + 1 ) ) ) );
		$html .= '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $p[1] ) . '"><div data-gs-live-block="gend-society/live-profile-tab-part" data-gs-attrs=\'' . str_replace( "'", '&#39;', $attrs ) . '\'></div></div>';
	}
	return "<!-- wp:html -->\n<section data-gsb=\"section\" class=\"gsb-section gs-ptp\">" . $html . "</section>\n<!-- /wp:html -->";
}

// Opening a tab page that still holds only its starting block: split from the editor's own profile (revision kept).
add_action(
	'load-post.php',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opening the editor.
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$p  = $id ? get_post( $id ) : null;
		if ( ! $p || 'gdc_profile_tab' !== $p->post_type || ! current_user_can( 'edit_post', $id ) || wp_check_post_lock( $id ) ) {
			return;
		}
		if ( ! preg_match( '#^\s*<!-- wp:gend-society/profile-tab-content(?:\s+\{[^}]*\})?\s*/-->\s*$#', (string) $p->post_content ) ) {
			return;
		}
		$slug  = sanitize_key( (string) get_post_meta( $id, '_gdc_tab_slug', true ) );
		$split = '' !== $slug ? gend_society_ptp_split_content( $slug ) : '';
		if ( '' === $split ) {
			return;
		}
		wp_save_post_revision( $id );
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $split ) ) );
	},
	5
);
