<?php
/**
 * The profile header and the group menu as editable blocks (owner 2026-12-01).
 *
 * Profile: the built-in header ([profile-header-classic]) is cut, from one render, into its parts - cover photo
 * (with the change-cover button), identity card, groups & gas card, balance cards, profile menu - each a block,
 * placed inside the header's own section / hub / metrics wrappers so its styles apply. The builder splits the
 * one-piece header into these automatically when a profile header is opened (GSB_LIVE.autoSplit).
 *
 * Group: [gend_group_menu] is the group's menu (the same tiles the group header draws). Placed in a group header
 * layout, the header's own menu row is hidden so the menu shows once, where it was placed.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The profile header's parts for the member being shown (one render per request and member).
 *
 * @return array|null assets, extras, cover, identity, groups, balances, nav.
 */
function gend_society_hp_profile_parts() {
	static $cache = array();
	$uid = function_exists( 'bp_displayed_user_id' ) ? (int) bp_displayed_user_id() : 0;
	$key = $uid . ':' . get_current_user_id();
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	if ( ! function_exists( 'gend_society_ldp_find' ) || ! WP_Block_Type_Registry::get_instance()->is_registered( 'gend-society/profile-header-classic' ) ) {
		$cache[ $key ] = null;
		return null;
	}
	$html = (string) render_block(
		array(
			'blockName'    => 'gend-society/profile-header-classic',
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	);
	$sec = gend_society_ldp_find( $html, '<section\b[^>]*class="[^"]*\bgdc-profile-uplink\b[^"]*"[^>]*>' );
	if ( ! $sec ) {
		$cache[ $key ] = null;
		return null;
	}
	$cut  = array();
	$take = static function ( $r ) use ( &$cut, $html ) {
		if ( ! $r ) {
			return '';
		}
		$cut[] = $r;
		return substr( $html, $r[0], $r[1] - $r[0] );
	};
	$p    = array(
		'boot'     => $take( gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bgdc-boot-fx\b[^"]*"[^>]*>', $sec[0] ) ),
		'button'   => $take( gend_society_ldp_find( $html, '<button\b[^>]*id="gdc-cover-edit-btn"[^>]*>', $sec[0] ) ),
		'identity' => $take( gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bgdc-identity-wrap\b[^"]*"[^>]*>', $sec[0] ) ),
		'balances' => '',
		'groups'   => '',
		'nav'      => '',
	);
	$port = gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bgdc-metrics-port\b[^"]*"[^>]*>', $sec[0] );
	$bal  = gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bgdc-balance-grid\b[^"]*"[^>]*>', $sec[0] );
	if ( $port ) {
		// The groups & gas card: the first card in the metrics column before the balance grid.
		$grp = gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bgdc-kbx\b[^"]*"[^>]*>', $port[0] + 5 );
		if ( $grp && ( ! $bal || $grp[1] <= $bal[0] ) && $grp[1] <= $port[1] ) {
			$p['groups'] = $take( $grp );
		}
	}
	$p['balances'] = $take( $bal );
	$p['nav']      = $take( gend_society_ldp_find( $html, '<nav\b[^>]*id="gdc-profile-nav"[^>]*>', $sec[0] ) );
	preg_match_all( '#<(style|script)\b[^>]*>.*?</\1>|<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#is', $html, $am );
	$p['assets'] = implode( "\n", $am[0] );
	// Anything printed around the section (popups, the wallet source…), shown once with the first part.
	$outside      = substr( $html, 0, $sec[0] ) . substr( $html, $sec[1] );
	$p['extras']  = trim( str_replace( $am[0], '', $outside ) );
	$cache[ $key ] = $p;
	return $p;
}

/**
 * One profile header part (styles, scripts and popups come with the first part on the page).
 *
 * @param string $part cover|identity|groups|balances|nav.
 * @return string
 */
function gend_society_hp_profile_part( $part ) {
	static $once = false;
	$p = gend_society_hp_profile_parts();
	if ( ! $p ) {
		return '';
	}
	$html = 'cover' === $part ? $p['boot'] . $p['button'] : ( isset( $p[ $part ] ) ? (string) $p[ $part ] : '' );
	if ( '' === trim( $html ) ) {
		if ( function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ) {
			$notes = array(
				'groups'   => __( 'The groups and gas card shows here for members who run a web app.', 'gend-society' ),
				'balances' => __( 'The balance cards show here on wide screens.', 'gend-society' ),
			);
			return '<div class="gs-field-note">' . esc_html( isset( $notes[ $part ] ) ? $notes[ $part ] : __( 'Shown on member profiles.', 'gend-society' ) ) . '</div>';
		}
		return '';
	}
	$pre = '';
	if ( ! $once ) {
		$once = true;
		$pre  = $p['assets'] . ( function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ? '' : $p['extras'] );
	}
	if ( 'cover' === $part ) {
		// The cover image is the header section's ::before; in an editor's preview it needs a box of its own.
		$html = '<div class="gs-ph-cover-part">' . $html . '</div>';
	}
	return $pre . $html;
}

/**
 * The block layout the one-piece profile header becomes.
 *
 * @return string
 */
function gend_society_hp_profile_layout() {
	$ph = static function ( $slug ) {
		return '<div data-gs-live-block="gend-society/live-' . $slug . '"></div>';
	};
	return '<section data-gsb="section" class="gdc-profile-uplink gs-ph-split">'
		. $ph( 'profile-cover-photo' )
		. '<div data-gsb="container" class="gdc-profile-hub">'
		. ( function_exists( 'gend_society_hp_identity_layout' ) ? gend_society_hp_identity_layout() : $ph( 'profile-identity-card' ) ) // 2026-12-01: in its pieces.
		. '<div data-gsb="container" class="gdc-metrics-port">' . $ph( 'profile-groups-card' ) . $ph( 'profile-balance-cards' ) . '</div>'
		. '</div>'
		. $ph( 'profile-menu-bar' )
		. '</section>';
}

/* ── Group menu ────────────────────────────────────────────────────────── */

/**
 * [gend_group_menu] - the group's menu tiles.
 *
 * @return string
 */
function gend_society_hp_group_menu() {
	static $inside = false;
	if ( $inside || ! function_exists( 'gdc_gs_render_group_header_shell' ) ) {
		return '';
	}
	$prev = function_exists( 'gend_society_ld_demo_group_start' ) ? gend_society_ld_demo_group_start() : null;
	$gid  = function_exists( 'bp_get_current_group_id' ) ? (int) bp_get_current_group_id() : 0;
	if ( ! $gid ) {
		if ( function_exists( 'gend_society_ld_demo_group_end' ) ) {
			gend_society_ld_demo_group_end( $prev );
		}
		return '';
	}
	$inside = true;
	ob_start();
	try {
		gdc_gs_render_group_header_shell( $gid );
	} finally {
		$shell  = (string) ob_get_clean();
		$inside = false;
		if ( function_exists( 'gend_society_ld_demo_group_end' ) ) {
			gend_society_ld_demo_group_end( $prev );
		}
	}
	$nav = function_exists( 'gend_society_ldp_find' ) ? gend_society_ldp_find( $shell, '<nav\b[^>]*class="[^"]*\bbridge-menu\b[^"]*"[^>]*>' ) : null;
	$menu = $nav ? substr( $shell, $nav[0], $nav[1] - $nav[0] ) : '';
	if ( false === strpos( $menu, 'menu-item' ) && function_exists( 'gend_society_hp_group_menu_live' ) ) {
		// 2026-12-01: the example group's real menu as its page shows it (items, order, accents).
		$menu = gend_society_hp_group_menu_live( $gid );
	}
	if ( false === strpos( $menu, 'menu-item' ) ) {
		// The group's menu is only registered on its own pages: editors get the tiles from the Group Pages menu.
		$menu = gend_society_hp_group_menu_from_settings( $gid );
	}
	if ( '' === $menu ) {
		return '';
	}
	preg_match_all( '#<style\b[^>]*>.*?</style>#is', $shell, $st );
	static $styled = false;
	$css    = $styled ? '' : implode( '', $st[0] );
	$styled = true;
	// Outside a group header (an editor, another page) the tiles still need the header's frame for their styles.
	return $css . '<div class="gs-group-menu bp-bridge-header-container is-ready"><div class="bridge-row">' . $menu . '</div></div>';
}

/**
 * The group menu's tiles from the Group Pages menu settings (labels, order, hidden), for editors.
 *
 * @param int $gid Group.
 * @return string
 */
function gend_society_hp_group_menu_from_settings( $gid ) {
	if ( ! function_exists( 'gend_society_sp_menu' ) ) {
		return '';
	}
	$group = function_exists( 'groups_get_group' ) ? groups_get_group( (int) $gid ) : null;
	$base  = $group ? ( function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $group ) : bp_get_group_permalink( $group ) ) : '';
	$out   = '';
	$first = true;
	foreach ( (array) gend_society_sp_menu( 'groups' ) as $r ) {
		if ( ! empty( $r['hidden'] ) ) {
			continue;
		}
		$label = '' !== (string) $r['label'] ? (string) $r['label'] : (string) $r['defaultLabel'];
		$icon  = function_exists( 'psoo_bridge_nav_icon' ) ? psoo_bridge_nav_icon( $r['slug'] ) : '';
		$out  .= '<a href="' . esc_url( trailingslashit( $base ) . $r['slug'] . '/' ) . '" class="menu-item bridge-panel' . ( $first ? ' is-active' : '' ) . '">' . $icon . esc_html( $label ) . '</a>';
		$first = false;
	}
	return '' === $out ? '' : '<nav class="bridge-menu" aria-label="' . esc_attr__( 'Web app menu', 'gend-society' ) . '">' . $out . '</nav>';
}

/* ── Registration ──────────────────────────────────────────────────────── */

/** tag => [ slug, label, description, part ]. */
function gend_society_hp_defs() {
	return array(
		'gend_ph_cover'    => array( 'profile-cover-photo', __( 'Profile Cover Photo', 'gend-society' ), __( 'The member’s cover photo behind the header, with the change-cover button for the member.', 'gend-society' ), 'cover' ),
		'gend_ph_identity' => array( 'profile-identity-card', __( 'Profile Identity Card', 'gend-society' ), __( 'Photo, name and member type card.', 'gend-society' ), 'identity' ),
		'gend_ph_groups'   => array( 'profile-groups-card', __( 'Profile Groups & Gas Card', 'gend-society' ), __( 'The member’s web app group and its gas.', 'gend-society' ), 'groups' ),
		'gend_ph_balances' => array( 'profile-balance-cards', __( 'Profile Balance Cards', 'gend-society' ), __( 'DGEN coins, AI builder tokens, task services and store credits.', 'gend-society' ), 'balances' ),
		'gend_ph_nav'      => array( 'profile-menu-bar', __( 'Profile Menu Bar', 'gend-society' ), __( 'The profile menu with its notification and settings buttons.', 'gend-society' ), 'nav' ),
		'gend_group_menu'  => array( 'group-menu', __( 'Group Menu', 'gend-society' ), __( 'The group’s menu tiles (Business Plan, Members, Marketing…). In a group header it replaces the header’s own menu row.', 'gend-society' ), '' ),
	);
}

add_action(
	'init',
	static function () {
		foreach ( gend_society_hp_defs() as $tag => $d ) {
			if ( 'gend_group_menu' === $tag ) {
				add_shortcode( $tag, 'gend_society_hp_group_menu' );
				continue;
			}
			$part = $d[3];
			add_shortcode(
				$tag,
				static function () use ( $part ) {
					return gend_society_hp_profile_part( $part );
				}
			);
		}
	},
	5
);

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_hp_defs() as $tag => $d ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $d[0] ] = array(
					'tag'      => $tag,
					'category' => 'gend-fields',
				);
			}
		}
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_hp_defs() as $tag => $d ) {
			$info[ $tag ] = array_merge(
				isset( $info[ $tag ] ) ? (array) $info[ $tag ] : array(),
				array(
					'label'       => $d[1],
					'description' => $d[2],
				)
			) + array(
				'shows'    => array(),
				'audience' => '',
			);
		}
		return $info;
	}
);

// Only offered where they work.
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		foreach ( gend_society_hp_defs() as $tag => $d ) {
			$map[ 'gend-society/live-' . $d[0] ] = 'gend_group_menu' === $tag ? array( 'gdc_group_header', 'gdc_group_page', 'gdc_bp_layout' ) : array( 'gdc_profile_header', 'gdc_profile_tab', 'gdc_bp_layout' );
		}
		return $map;
	}
);

// The one-piece profile header becomes these parts when the builder opens it.
add_filter(
	'gend_society_lf_layouts_extra',
	static function ( $layouts ) {
		$layouts['gend-society/profile-header-classic'] = gend_society_hp_profile_layout();
		return $layouts;
	},
	30
);
add_filter(
	'gend_society_lb_auto_split',
	static function ( $names ) {
		$names[] = 'gend-society/profile-header-classic';
		return $names;
	}
);

// A group header with the Group Menu block: its own menu row steps aside; the menu spans the header's width.
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'gend-society-header-parts', false, array(), GEND_SOCIETY_VERSION );
		wp_enqueue_style( 'gend-society-header-parts' );
		wp_add_inline_style(
			'gend-society-header-parts',
			'.bp-bridge-header-container:has(.bridge-row--cards .gs-group-menu)>.bridge-row:not(.bridge-row--cards):not(.bridge-row--token){display:none}'
			. '.bridge-row--cards:has(.gs-group-menu){flex-wrap:wrap}.bridge-row--cards .gsb-live:has(.gs-group-menu),.bridge-row--cards .gs-group-menu{flex:1 0 100%;width:100%}'
			. '.bridge-row--cards .gs-group-menu.bp-bridge-header-container{background:none!important;padding:0!important;margin:0!important;min-height:0!important;box-shadow:none!important;border:0!important}'
			. '.gs-group-menu.bp-bridge-header-container{min-height:0!important;background-image:none!important}.gs-group-menu .bp-bridge-overlay{display:none}'
			. '.gs-ph-split>.gsb-live,.gs-ph-split .gdc-profile-hub>.gsb-live,.gs-ph-split .gdc-metrics-port>.gsb-live{min-width:0}'
			. '.gsb-editing .gs-ph-cover-part{min-height:64px}'
		);
	},
	40
);

// A group header always has its menu (added when the builder opens one without it; the header's own row steps aside).
add_filter(
	'gend_society_lb_ensure',
	static function ( $ensure ) {
		$ensure['gdc_group_header'] = array( 'gend-society/live-group-menu' );
		return $ensure;
	}
);

/**
 * The group header's frame around the builder canvas (cover, top banner, menu row), drawn for an example group,
 * so the header looks as it does on group pages.
 */
add_filter(
	'gend_builder_canvas_frame',
	static function ( $frame, $post ) {
		if ( ! $post || 'gdc_group_header' !== $post->post_type || ! function_exists( 'gdc_gs_render_group_header_shell' ) || ! function_exists( 'gend_society_ldp_find' ) ) {
			return $frame;
		}
		$prev = function_exists( 'gend_society_ld_demo_group_start' ) ? gend_society_ld_demo_group_start() : null;
		$gid  = function_exists( 'bp_get_current_group_id' ) ? (int) bp_get_current_group_id() : 0;
		$html = '';
		if ( $gid ) {
			ob_start();
			try {
				gdc_gs_render_group_header_shell( $gid );
			} finally {
				$html = (string) ob_get_clean();
			}
		}
		if ( function_exists( 'gend_society_ld_demo_group_end' ) ) {
			gend_society_ld_demo_group_end( $prev );
		}
		$row = $html ? gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bbridge-row--cards\b[^"]*"[^>]*>' ) : null;
		if ( ! $row || ! preg_match( '#^<div\b[^>]*>#', substr( $html, $row[0] ), $open ) ) {
			return $frame;
		}
		$before = substr( $html, 0, $row[0] ) . $open[0];
		$after  = '</div>' . substr( $html, $row[1] );
		// No page scripts in the canvas; the header shows in its finished state.
		$strip  = static function ( $s ) {
			$s = preg_replace( '#<script\b.*?</script>#is', '', $s );
			return preg_replace( '#class="bp-bridge-header-container"#', 'class="bp-bridge-header-container is-ready gs-gh-frame"', $s, 1 );
		};
		return array( $strip( $before ), $strip( $after ) );
	},
	10,
	2
);

// Layout of the header's cards when the builder's wrappers sit between them and the row (canvas and saved pages).
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_add_inline_style(
			'gend-society-header-parts',
			'.bridge-row--cards>:has(.gs-group-menu){flex:1 0 100%;width:100%}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root{flex:1 1 100%;width:100%;max-width:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:20px;align-items:stretch}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>*{margin:0!important;max-width:none!important}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-live{flex:1 1 0;min-width:280px}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-live .bridge-panel{height:100%;width:100%;box-sizing:border-box;min-width:0}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-live:has(.identity-shield){flex-grow:1.25}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-section{flex:1 0 100%;width:100%}'
			// 2026-12-01: cards as tall as each other (as on the site), and no extra space around the menu rows.
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-live>.gsb-live-preview,.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-live>.gsb-live-preview>.bridge-panel{height:100%;box-sizing:border-box}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-section{padding:0!important;min-height:0!important;margin:0!important}'
			. '.gs-gh-frame .bridge-row--cards>#gsb-root>.gsb-section>.gsb-c{padding:0!important;min-height:0!important}'
		);
	},
	41
);


/* ── The identity card in pieces (owner 2026-12-01: the profile header parts should open broken into their pieces,
 * the member's own values staying live) ─────────────────────────────────────────────────────────────────────
 * Photo, name, authorization line and action buttons are each a block (Profile Piece), placed inside the card's own
 * containers so it looks exactly as before; each can be moved, restyled or removed. */

/** piece => [ label, regex for its element (void elements end at their tag) ]. */
function gend_society_hp_pieces() {
	return array(
		'avatar'  => array( __( 'Profile Photo', 'gend-society' ), '<img\b[^>]*class="[^"]*\bgdc-avatar\b[^"]*"[^>]*>', true ),
		'name'    => array( __( 'Profile Name', 'gend-society' ), '<h1\b[^>]*class="[^"]*\bgdc-identity-name\b[^"]*"[^>]*>', false ),
		'auth'    => array( __( 'Profile Authorization Line', 'gend-society' ), '<p\b[^>]*class="[^"]*\bgdc-identity-auth\b[^"]*"[^>]*>', false ),
		'actions' => array( __( 'Profile Action Buttons', 'gend-society' ), '<div\b[^>]*id="gs-profile-actions"[^>]*>', false ),
	);
}

/**
 * [gend_ph_piece piece="name"] - one piece of the profile identity card, for the member shown.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_hp_piece( $atts = array() ) {
	static $assets = false;
	$a      = shortcode_atts( array( 'piece' => 'name' ), $atts, 'gend_ph_piece' );
	$pieces = gend_society_hp_pieces();
	$def    = isset( $pieces[ $a['piece'] ] ) ? $pieces[ $a['piece'] ] : null;
	$p      = gend_society_hp_profile_parts();
	if ( ! $def || ! $p || '' === (string) $p['identity'] ) {
		return '';
	}
	$html = (string) $p['identity'];
	if ( $def[2] ) {
		$out = preg_match( '#' . $def[1] . '#', $html, $m ) ? $m[0] : '';
	} else {
		$el  = gend_society_ldp_find( $html, $def[1] );
		$out = $el ? substr( $html, $el[0], $el[1] - $el[0] ) : '';
	}
	if ( '' !== $out && ! $assets ) {
		$assets = true;
		$out    = $p['assets'] . $out; // The header's styles come with the first piece too.
	}
	return $out;
}

/** The identity card as its pieces, inside the card's own containers. */
function gend_society_hp_identity_layout() {
	$ph = static function ( $piece, $label ) {
		return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '"><div data-gs-live-block="gend-society/live-profile-piece" data-gs-attrs=\'' . wp_json_encode( array( 'atts' => array( 'piece' => $piece ) ) ) . '\'></div></div>';
	};
	$inner = '';
	foreach ( gend_society_hp_pieces() as $k => $d ) {
		$inner .= $ph( $k, $d[0] );
	}
	return '<div data-gsb="container" class="gdc-identity-wrap gdc-stagger-1"><div data-gsb="container" class="gdc-kbx"><div data-gsb="container" class="gdc-identity-inner">' . $inner . '</div></div></div>';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_ph_piece', 'gend_society_hp_piece' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['profile-piece'] = array( 'tag' => 'gend_ph_piece', 'category' => 'gend-fields' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_ph_piece'] = array( 'label' => __( 'Profile Piece', 'gend-society' ), 'description' => __( 'One piece of the profile card for the member shown: photo, name, authorization line or action buttons.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_ph_piece' === $tag ? array( array( 'name' => 'piece', 'default' => 'name' ) ) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		foreach ( gend_society_hp_pieces() as $k => $d ) {
			$opts['gend_ph_piece']['piece'][] = array( $k, $d[0] );
		}
		return $opts;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		if ( isset( $schema['gend_dash_part'] ) ) {
			$schema['gend_ph_piece'] = $schema['gend_dash_part'];
		}
		return $schema;
	},
	50
);
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		$map['gend-society/live-profile-piece'] = array( 'gdc_profile_header', 'gdc_profile_tab', 'gdc_bp_layout' );
		return $map;
	}
);
// Make it editable on an Identity Card already placed: its pieces.
add_filter(
	'gend_society_lf_layouts_extra',
	static function ( $layouts ) {
		$layouts['gend-society/live-profile-identity-card'] = gend_society_hp_identity_layout();
		return $layouts;
	},
	31
);


/* ── Group header in the builder: right group, real menu, sticky menu (owner 2026-12-01: "in the group header it is
 * still not showing the same styling and the middle block is missing the details button … There is a sticky menu
 * that is used on the gend.me groups that also can't see or edit") ─────────────────────────────────────────── */

// The header cards (identity, connected web app, consultant) render the builder's example group, like the rest.
add_filter(
	'gdc_gs_header_preview_group',
	static function ( $gid ) {
		if ( $gid || ! function_exists( 'gend_society_pv_group_id' ) ) {
			return $gid;
		}
		$editing = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
		return $editing || is_admin() ? (int) gend_society_pv_group_id( 0 ) : $gid;
	}
);

/**
 * The example group's real menu, as its own group page shows it to this editor (cached 10 minutes).
 *
 * @param int $gid Group.
 * @return string The nav element, or ''.
 */
function gend_society_hp_group_menu_live( $gid ) {
	$key = 'gend_society_hp_gmenu_' . get_current_user_id() . '_' . (int) $gid;
	$got = get_transient( $key );
	if ( is_string( $got ) ) {
		return $got;
	}
	$got   = '';
	$group = function_exists( 'groups_get_group' ) ? groups_get_group( (int) $gid ) : null;
	$url   = $group && ! empty( $group->id ) ? ( function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $group ) : bp_get_group_permalink( $group ) ) : '';
	if ( $url && function_exists( 'gend_society_ldp_find' ) ) {
		$cookies = array();
		foreach ( $_COOKIE as $name => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed back to this site only.
			if ( 0 === strpos( (string) $name, 'wordpress_logged_in_' ) || 0 === strpos( (string) $name, 'wordpress_sec_' ) ) {
				$cookies[] = new WP_Http_Cookie( array( 'name' => $name, 'value' => (string) $value ) );
			}
		}
		$r = wp_remote_get( $url, array( 'timeout' => 20, 'cookies' => $cookies, 'user-agent' => 'gend-builder-bot (preview)' ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			$html = (string) wp_remote_retrieve_body( $r );
			$nav  = gend_society_ldp_find( $html, '<nav\b[^>]*class="[^"]*\bbridge-menu\b[^"]*"[^>]*>' );
			if ( $nav ) {
				$got = substr( $html, $nav[0], $nav[1] - $nav[0] );
			}
		}
	}
	set_transient( $key, $got, 10 * MINUTE_IN_SECONDS );
	return $got;
}

/* The sticky menu: the header's menu, pinned to the top once the page scrolls past the header. */

/** Its settings, cleaned. */
function gend_society_hp_sticky_atts( $atts ) {
	$a   = shortcode_atts( array( 'sticky' => 'on', 'background' => '', 'blur' => '', 'radius' => '', 'gap' => '', 'shadow' => 'default' ), $atts, 'gend_group_sticky_menu' );
	$hex = static function ( $v ) {
		$v = trim( (string) $v );
		return preg_match( '/^#[0-9a-f]{3,8}$/i', $v ) || preg_match( '/^rgba?\([\d\s.,%]+\)$/i', $v ) ? $v : '';
	};
	$num = static function ( $v, $max ) {
		return '' !== trim( (string) $v ) && is_numeric( $v ) ? max( 0, min( $max, (int) $v ) ) : null;
	};
	return array(
		'on'     => 'off' !== $a['sticky'],
		'bg'     => $hex( $a['background'] ),
		'blur'   => $num( $a['blur'], 40 ),
		'radius' => $num( $a['radius'], 40 ),
		'gap'    => $num( $a['gap'], 40 ),
		'shadow' => in_array( $a['shadow'], array( 'none', 'soft', 'strong', 'default' ), true ) ? $a['shadow'] : 'default',
	);
}

/** CSS for a selector from the settings. */
function gend_society_hp_sticky_css( $sel, array $s ) {
	$r = '';
	if ( '' !== $s['bg'] ) {
		$r .= 'background:' . $s['bg'] . '!important;';
	}
	if ( null !== $s['blur'] ) {
		$r .= 'backdrop-filter:blur(' . $s['blur'] . 'px)!important;-webkit-backdrop-filter:blur(' . $s['blur'] . 'px)!important;';
	}
	if ( null !== $s['radius'] ) {
		$r .= 'border-radius:0 0 ' . $s['radius'] . 'px ' . $s['radius'] . 'px!important;';
	}
	if ( null !== $s['gap'] ) {
		$r .= 'gap:' . $s['gap'] . 'px!important;';
	}
	$shadows = array( 'none' => 'none', 'soft' => '0 8px 24px rgba(0,0,0,.25)', 'strong' => '0 14px 40px rgba(0,0,0,.55)' );
	if ( isset( $shadows[ $s['shadow'] ] ) ) {
		$r .= 'box-shadow:' . $shadows[ $s['shadow'] ] . '!important;';
	}
	return '' === $r ? '' : $sel . '{' . $r . '}';
}

/**
 * [gend_group_sticky_menu] - on the site: its settings for the sticky menu; in the builder: a preview of it.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_hp_sticky_menu( $atts = array() ) {
	$s       = gend_society_hp_sticky_atts( $atts );
	$editing = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	if ( ! $editing ) {
		return '<style>' . ( $s['on'] ? gend_society_hp_sticky_css( '#bridge-sticky-bar', $s ) : '#bridge-sticky-bar{display:none!important}' ) . '</style>';
	}
	$gid  = function_exists( 'gend_society_pv_group_id' ) ? (int) gend_society_pv_group_id( 0 ) : 0;
	$menu = $gid ? gend_society_hp_group_menu_live( $gid ) : '';
	$menu = '' !== $menu ? preg_replace( '#^<nav\b[^>]*>|</nav>$#', '', trim( $menu ) ) : '';
	$note = $s['on'] ? __( 'Sticky menu — pinned to the top once the page scrolls past the header', 'gend-society' ) : __( 'Sticky menu is off', 'gend-society' );
	return '<div class="gs-sticky-prev"><p class="gs-sticky-prev__note">' . esc_html( $note ) . '</p>'
		. ( $s['on'] ? '<nav id="bridge-sticky-bar" class="is-visible gs-sticky-prev__bar">' . $menu . '</nav>' : '' )
		. '<style>.gs-sticky-prev{width:100%;margin:12px 0}.gs-sticky-prev__note{margin:0 0 6px;font:600 11px/1.4 Inter,system-ui,sans-serif;letter-spacing:.06em;text-transform:uppercase;color:#c084fc}.gs-sticky-prev #bridge-sticky-bar.gs-sticky-prev__bar{position:relative!important;top:auto!important;left:auto!important;right:auto!important;transform:none!important;opacity:1!important;visibility:visible!important;display:flex!important;z-index:1!important}'
		. ( $s['on'] ? gend_society_hp_sticky_css( '.gs-sticky-prev #bridge-sticky-bar', $s ) : '' ) . '</style></div>';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_group_sticky_menu', 'gend_society_hp_sticky_menu' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['group-sticky-menu'] = array( 'tag' => 'gend_group_sticky_menu', 'category' => 'gend-fields' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_group_sticky_menu'] = array( 'label' => __( 'Group Sticky Menu', 'gend-society' ), 'description' => __( 'The group menu that stays pinned to the top while scrolling: on or off, background, blur, corners, spacing and shadow.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_group_sticky_menu' === $tag ? array(
			array( 'name' => 'sticky', 'default' => 'on' ),
			array( 'name' => 'background', 'default' => '' ),
			array( 'name' => 'blur', 'default' => '' ),
			array( 'name' => 'radius', 'default' => '' ),
			array( 'name' => 'gap', 'default' => '' ),
			array( 'name' => 'shadow', 'default' => 'default' ),
		) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$opts['gend_group_sticky_menu']['sticky'] = array( array( 'on', __( 'On', 'gend-society' ) ), array( 'off', __( 'Off', 'gend-society' ) ) );
		$opts['gend_group_sticky_menu']['shadow'] = array( array( 'default', __( 'As designed', 'gend-society' ) ), array( 'none', __( 'None', 'gend-society' ) ), array( 'soft', __( 'Soft', 'gend-society' ) ), array( 'strong', __( 'Strong', 'gend-society' ) ) );
		return $opts;
	}
);
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		$map['gend-society/live-group-sticky-menu'] = array( 'gdc_group_header' );
		return $map;
	}
);
// Every group header has it (added when the builder opens one without it).
add_filter(
	'gend_society_lb_ensure',
	static function ( $ensure ) {
		$ensure['gdc_group_header'] = array_values( array_unique( array_merge( (array) ( $ensure['gdc_group_header'] ?? array() ), array( 'gend-society/live-group-sticky-menu' ) ) ) );
		return $ensure;
	},
	20
);
