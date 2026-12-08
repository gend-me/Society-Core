<?php
/**
 * Pages for group app tabs (Payments, Marketing, Activity, Feature Suite, Compute Gas…).
 *
 * Endpoint tabs already show a page (projects plugin resolver). App tabs are drawn by their own code, so
 * here, when a tab has a page for this viewer (Design Studio › Social › Group Pages: a default page or one
 * per audience - group role, member type, group type, plan feature), the tab's output is captured and the
 * page is shown instead. The page's "Group App Tab" block ([gend_group_tab_app]) puts the app back where
 * it is placed, so a page can wrap the app with its own sections, restyle it, or leave it out.
 *
 * In the editors the block shows the app for an example group in a frame (?gs_tab_only=1 shows just the
 * group body, the app as it is without any page).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a group tab is an app tab (not an endpoint the projects resolver already pages).
 *
 * @param string $slug Tab.
 * @return bool
 */
function gend_society_gap_is_app_tab( $slug ) {
	$slug = sanitize_key( (string) $slug );
	if ( '' === $slug || ! function_exists( 'gdc_gs_full_nav_manageable_slugs' ) ) {
		return false;
	}
	$endpoints = function_exists( 'gdc_gs_endpoints' ) ? gdc_gs_endpoints() : array();
	return isset( gdc_gs_full_nav_manageable_slugs()[ $slug ] ) && ! isset( $endpoints[ $slug ] );
}

/** Whether this request only shows the group body (the editors' frame). */
function gend_society_gap_tab_only() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view of a page the viewer can open anyway.
	return ! empty( $_GET['gs_tab_only'] ) && is_user_logged_in() && current_user_can( 'edit_theme_options' );
}

/**
 * The page a group app tab shows this viewer, or null.
 *
 * @param int    $group_id Group.
 * @param string $slug     Tab.
 * @return WP_Post|null
 */
function gend_society_gap_page( $group_id, $slug ) {
	if ( ! function_exists( 'gend_society_sp_pick' ) ) {
		return null;
	}
	$p = gend_society_sp_pick( 'groups', $slug, (int) $group_id );
	// Other tabs: a page made for this viewer's audience replaces whatever the tab shows them (e.g. its visitor page).
	if ( ! gend_society_gap_is_app_tab( $slug ) ) {
		return $p && 'publish' === $p->post_status ? $p : null;
	}
	if ( ! $p && function_exists( 'gend_society_sp_default_page' ) ) {
		$p = gend_society_sp_default_page( 'groups', $slug );
	}
	return $p && 'publish' === $p->post_status ? $p : null;
}

/** The tab being shown on a group page ('' on the group's home). */
function gend_society_gap_current_slug() {
	if ( ! function_exists( 'bp_is_group' ) || ! bp_is_group() ) {
		return '';
	}
	$slug = function_exists( 'bp_current_action' ) ? (string) bp_current_action() : '';
	if ( ( '' === $slug || 'home' === $slug ) && function_exists( 'gdc_gs_get_protected_landing_slug' ) ) {
		$slug = (string) gdc_gs_get_protected_landing_slug();
	}
	return sanitize_key( $slug );
}

add_action( 'bp_before_group_body', 'gend_society_gap_start', -1000 );
/** Starts capturing an app tab that has a page. */
function gend_society_gap_start() {
	if ( gend_society_gap_tab_only() || ! empty( $GLOBALS['gend_society_gap'] ) ) {
		return;
	}
	$slug = gend_society_gap_current_slug();
	$gid  = function_exists( 'bp_get_current_group_id' ) ? (int) bp_get_current_group_id() : 0;
	$page = $slug && $gid ? gend_society_gap_page( $gid, $slug ) : null;
	if ( ! $page ) {
		return;
	}
	$GLOBALS['gend_society_gap'] = array(
		'slug' => $slug,
		'page' => $page,
		'html' => null,
	);
	ob_start();
}

add_action( 'bp_after_group_body', 'gend_society_gap_end', PHP_INT_MAX );
/** Shows the page in place of the captured tab (the app goes where the page's Group App Tab block is). */
function gend_society_gap_end() {
	if ( empty( $GLOBALS['gend_society_gap'] ) || null !== $GLOBALS['gend_society_gap']['html'] ) {
		return;
	}
	$GLOBALS['gend_society_gap']['html'] = (string) ob_get_clean();
	$page                                = $GLOBALS['gend_society_gap']['page'];
	$out                                 = do_blocks( $page->post_content );
	// The page left the app out but it printed scripts other parts rely on: nothing else to add - the page decides.
	echo '<div class="gs-group-app-page" data-tab="' . esc_attr( $GLOBALS['gend_society_gap']['slug'] ) . '" data-page="' . (int) $page->ID . '">' . $out . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks of an admin-authored page.
}

/**
 * [gend_group_tab_app slug="payments"] - the app a group tab shows.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_gap_shortcode( $atts ) {
	$a    = shortcode_atts(
		array(
			'slug'   => '',
			'height' => '900',
		),
		$atts,
		'gend_group_tab_app'
	);
	$slug = sanitize_key( $a['slug'] );
	$cap  = isset( $GLOBALS['gend_society_gap'] ) ? $GLOBALS['gend_society_gap'] : null;
	if ( $cap && null !== $cap['html'] && ( '' === $slug || $slug === $cap['slug'] ) ) {
		$html                                = $cap['html'];
		$GLOBALS['gend_society_gap']['html'] = ''; // Once.
		return $html;
	}
	if ( ! function_exists( 'gend_society_ld_editing' ) || ! gend_society_ld_editing() ) {
		return '';
	}
	// Editors: the app for an example group, in a frame.
	$gid   = function_exists( 'gend_society_pv_group_id' ) ? (int) gend_society_pv_group_id( 0 ) : 0;
	$group = $gid && function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
	if ( ! $group || ! $slug || ! function_exists( 'bp_get_group_url' ) && ! function_exists( 'bp_get_group_permalink' ) ) {
		return '<div class="gs-field-note">' . esc_html__( 'The group app shows here on group pages.', 'gend-society' ) . '</div>';
	}
	$base = function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $group ) : bp_get_group_permalink( $group );
	$url  = add_query_arg( 'gs_tab_only', '1', trailingslashit( $base ) . $slug . '/' );
	$h    = max( 300, min( 3000, (int) $a['height'] ) );
	return '<div class="gs-group-tab-app-frame"><div class="gs-field-note" style="margin:0 0 8px">' . esc_html( sprintf( /* translators: %s: group name */ __( 'The app as it shows in %s. It runs on the group page; place blocks around it or remove it.', 'gend-society' ), $group->name ) ) . '</div>'
		. '<iframe src="' . esc_url( $url ) . '" title="' . esc_attr( $slug ) . '" loading="lazy" style="width:100%;height:' . $h . 'px;border:0;border-radius:14px;background:#0b0e14"></iframe></div>';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_group_tab_app', 'gend_society_gap_shortcode' );
	},
	5
);

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['group-tab-app'] = array(
			'tag'      => 'gend_group_tab_app',
			'category' => 'gend-dashboards',
		);
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_group_tab_app'] = array_merge(
			isset( $info['gend_group_tab_app'] ) ? (array) $info['gend_group_tab_app'] : array(),
			array(
				'label'       => __( 'Group App Tab', 'gend-society' ),
				'description' => __( 'The app a group tab shows (Payments, Marketing, Activity, Feature Suite…), as it is. Put your own blocks around it.', 'gend-society' ),
			)
		) + array(
			'shows'    => array(),
			'audience' => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		if ( 'gend_group_tab_app' !== $tag ) {
			return $atts;
		}
		return array(
			array(
				'name'    => 'slug',
				'default' => '',
			),
			array(
				'name'    => 'height',
				'default' => '900',
			),
		);
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$tabs = array();
		foreach ( function_exists( 'gdc_gs_full_nav_manageable_slugs' ) ? gdc_gs_full_nav_manageable_slugs() : array() as $slug => $label ) {
			if ( gend_society_gap_is_app_tab( $slug ) ) {
				$tabs[] = array( (string) $slug, wp_strip_all_tags( (string) $label ) );
			}
		}
		$opts['gend_group_tab_app']['slug'] = $tabs;
		return $opts;
	}
);

// The editors' frame: only the group body, the app as it is.
add_action(
	'wp_head',
	static function () {
		if ( ! gend_society_gap_tab_only() || ! function_exists( 'bp_is_group' ) || ! bp_is_group() ) {
			return;
		}
		echo '<style id="gs-tab-only">html{margin-top:0!important}#wpadminbar{display:none!important}'
			. '#youzify-group-body{position:fixed!important;inset:0!important;z-index:2147483000!important;overflow:auto!important;margin:0!important;max-width:none!important;width:auto!important;padding:16px!important;background:var(--wp--preset--color--base,#0b0e14)!important}</style>';
	},
	99
);

/* ── The built-in visitor pages (projects plugin, group-visitor-sales.php) ── */

/** Tab slug => visitor page key, for the tabs that have one. */
function gend_society_gap_visitor_tabs() {
	if ( ! function_exists( 'psoo_gvs_tabs' ) || ! function_exists( 'psoo_gvs_render' ) ) {
		return array();
	}
	$have = psoo_gvs_tabs();
	$out  = array();
	foreach ( array( 'files' => 'marketing', 'projects' => 'contracts', 'payments' => 'payments', 'business-plan' => 'business-plan', 'members-hub' => 'organization', 'proposals' => 'proposals' ) as $slug => $key ) {
		if ( isset( $have[ $key ] ) ) {
			$out[ $slug ] = $key;
		}
	}
	return $out;
}
add_filter(
	'gend_society_sp_visitor_tabs',
	static function ( $tabs ) {
		return array_merge( (array) $tabs, gend_society_gap_visitor_tabs() );
	}
);

/**
 * [gend_group_visitor_page tab="payments" as="out"] - a tab's built-in visitor page: what is inside and how to get in
 * (sign in / join / request). On group pages it follows the viewer; in editors "as" picks signed out or a signed-in
 * non-member, shown for an example group.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_gap_visitor_page( $atts ) {
	$a = shortcode_atts(
		array(
			'tab' => 'payments',
			'as'  => 'out',
		),
		$atts,
		'gend_group_visitor_page'
	);
	if ( ! function_exists( 'psoo_gvs_render' ) ) {
		return '';
	}
	$editing = function_exists( 'gend_society_ld_editing' ) && gend_society_ld_editing();
	$prev    = function_exists( 'gend_society_ld_demo_group_start' ) ? gend_society_ld_demo_group_start() : null;
	$gid     = function_exists( 'bp_get_current_group_id' ) ? (int) bp_get_current_group_id() : 0;
	$uid     = get_current_user_id();
	if ( $editing && 'out' === $a['as'] ) {
		wp_set_current_user( 0 ); // Only for drawing the preview; restored right after.
	}
	try {
		$html = $gid ? (string) psoo_gvs_render( $gid, sanitize_key( $a['tab'] ) ) : '';
	} finally {
		if ( $editing && 'out' === $a['as'] ) {
			wp_set_current_user( $uid );
		}
		if ( function_exists( 'gend_society_ld_demo_group_end' ) ) {
			gend_society_ld_demo_group_end( $prev );
		}
	}
	if ( '' === $html ) {
		return $editing ? '<div class="gs-field-note">' . esc_html__( 'The visitor page shows here on group pages.', 'gend-society' ) . '</div>' : '';
	}
	static $css = false;
	$link = '';
	if ( ! $css && defined( 'PSOO_FILE' ) && defined( 'PSOO_PATH' ) && file_exists( PSOO_PATH . 'assets/group-visitor-sales.css' ) ) {
		$css  = true;
		$link = '<link rel="stylesheet" href="' . esc_url( plugin_dir_url( PSOO_FILE ) . 'assets/group-visitor-sales.css?ver=' . (int) filemtime( PSOO_PATH . 'assets/group-visitor-sales.css' ) ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- printed once with the visitor sales section (also inside AJAX-loaded tabs).
	}
	return $link . $html;
}
add_action(
	'init',
	static function () {
		add_shortcode( 'gend_group_visitor_page', 'gend_society_gap_visitor_page' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['group-visitor-page'] = array(
			'tag'      => 'gend_group_visitor_page',
			'category' => 'gend-fields',
		);
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_group_visitor_page'] = array(
			'label'       => __( 'Group Visitor Page', 'gend-society' ),
			'description' => __( 'What a tab shows people outside the group: what is inside and how to get in (sign in, join or request).', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_group_visitor_page' === $tag ? array( array( 'name' => 'tab', 'default' => 'payments' ), array( 'name' => 'as', 'default' => 'out' ) ) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$tabs = array();
		foreach ( function_exists( 'psoo_gvs_tabs' ) ? psoo_gvs_tabs() : array() as $k => $t ) {
			$tabs[] = array( (string) $k, ucwords( str_replace( '-', ' ', (string) $k ) ) );
		}
		$opts['gend_group_visitor_page']['tab'] = $tabs;
		$opts['gend_group_visitor_page']['as']  = array( array( 'out', __( 'Signed-out visitors', 'gend-society' ) ), array( 'in', __( 'Signed-in non-members', 'gend-society' ) ) );
		return $opts;
	}
);
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		$map['gend-society/live-group-visitor-page'] = array( 'gdc_group_header', 'gdc_group_page', 'gdc_bp_layout' );
		return $map;
	}
);

// Editors: a group app section shows for an example group (it rendered empty without a group being viewed).
add_filter(
	'pre_render_block',
	static function ( $pre, $block ) {
		if ( isset( $block['blockName'] ) && 'gdc-blocks/endpoint-panel' === $block['blockName'] && function_exists( 'gend_society_ld_demo_group_start' ) && function_exists( 'gend_society_ld_editing' ) && gend_society_ld_editing() ) {
			$GLOBALS['gend_society_gap_demo'][] = gend_society_ld_demo_group_start();
			ob_start(); // Some app sections print their HTML instead of returning it: keep it inside the block.
		}
		return $pre;
	},
	10,
	2
);
add_filter(
	'render_block_gdc-blocks/endpoint-panel',
	static function ( $html ) {
		if ( ! empty( $GLOBALS['gend_society_gap_demo'] ) && function_exists( 'gend_society_ld_demo_group_end' ) ) {
			$printed = (string) ob_get_clean();
			gend_society_ld_demo_group_end( array_pop( $GLOBALS['gend_society_gap_demo'] ) );
			$html = $printed . $html;
		}
		return $html;
	}
);
