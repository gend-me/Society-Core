<?php
/**
 * Dashboard pages: the Design Studio panels for Wallet, Projects and Store My Account, in the same style
 * as Group/Profile Pages (owner 2026-11-30).
 *
 * Each area lists 1) its page layouts (Standard or Customised, the pages that use them, Preview, Edit in
 * the GenD Builder) and 2) its dashboards' tabs: drag order, rename and hide, site-wide. The tab choices
 * apply wherever the dashboard shows (shortcode or block): hidden tabs and their panels are hidden, the
 * tab buttons take the chosen order, renamed labels replace the built-in ones. My Account's menu uses
 * WooCommerce's own menu filter (real order, names and hidden pages).
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_DP_OPTION = 'gend_society_dash_tabs';

/**
 * The areas: pages (template slug, title, feature tag) and dashboards (tag, title, how its tabs are marked).
 *
 * @return array[]
 */
function gend_society_dp_areas() {
	// Filterable (2026-12-01: the project workspace's tabs, inc/pm-popups.php).
	return (array) apply_filters( 'gend_society_dp_areas', array(
		'wallet'   => array(
			'title'      => __( 'Wallet Pages', 'gend-society' ),
			'intro'      => __( 'Everything the wallet shows, on one page: the page layouts members see, and the wallet’s tabs (order, names and which ones show).', 'gend-society' ),
			'pages'      => array(
				array( 'page-wallet', __( 'Wallet page', 'gend-society' ), 'gend_wallet' ),
				array( 'page-wallet-points', __( 'Points & Rewards page', 'gend-society' ), 'psoo_wallet_dashboard' ),
			),
			'dashboards' => array(
				array(
					'tag'    => 'gend_wallet',
					'title'  => __( 'Wallet tabs', 'gend-society' ),
					'button' => '.gend-wallet__tab[data-tab="%s"]',
					'panel'  => '#gwp-%s',
					'tabs'   => array(
						'overview' => __( 'Overview', 'gend-society' ),
						'transfer' => __( 'Transfer', 'gend-society' ),
						'spend'    => __( 'Spend', 'gend-society' ),
						'withdraw' => __( 'Withdraw', 'gend-society' ),
						'history'  => __( 'History', 'gend-society' ),
					),
					'attr'   => 'data-tab',
				),
				array(
					'tag'    => 'psoo_wallet_dashboard',
					'title'  => __( 'Points wallet tabs', 'gend-society' ),
					'button' => '.psoo-pm-tab[data-view="%s"]',
					'panel'  => '.psoo-pm-panel[data-view="%s"]',
					'tabs'   => array(
						'balances' => __( 'Balances', 'gend-society' ),
						'transfer' => __( 'Transfer', 'gend-society' ),
						'exchange' => __( 'Exchange', 'gend-society' ),
						'withdraw' => __( 'Withdraw', 'gend-society' ),
						'spend'    => __( 'Spend', 'gend-society' ),
					),
					'attr'   => 'data-view',
				),
			),
			'presets'    => 'wallet',
		),
		'projects' => array(
			'title'      => __( 'Project Pages', 'gend-society' ),
			'intro'      => __( 'Everything project dashboards show, on one page: the page layouts for teams, vendors and careers, and the dashboards’ tabs (order, names and which ones show).', 'gend-society' ),
			'pages'      => array(
				array( 'page-team-dashboard', __( 'Team dashboard page', 'gend-society' ), 'psoo_dashboard' ),
				array( 'page-project-vendor', __( 'Vendor dashboard page', 'gend-society' ), 'psoo_vendor_dashboard' ),
				array( 'proposal-page', __( 'Proposal page', 'gend-society' ), 'gend_proposal_viewer' ),
			),
			'dashboards' => array(
				array(
					'tag'    => 'psoo_vendor_dashboard',
					'title'  => __( 'Vendor dashboard tabs', 'gend-society' ),
					'button' => '.psoo-pm-tab[data-view="%s"]',
					'panel'  => '.psoo-pm-panel[data-view="%s"]',
					'tabs'   => array(
						'projects'            => __( 'Active Projects', 'gend-society' ),
						'open-contracts'      => __( 'Open Contracts', 'gend-society' ),
						'applied-contracts'   => __( 'Applied Contracts', 'gend-society' ),
						'completed-contracts' => __( 'Completed Contracts', 'gend-society' ),
					),
					'attr'   => 'data-view',
				),
				array(
					'tag'    => 'psoo_project_manager_groups',
					'title'  => __( 'Project manager tabs', 'gend-society' ),
					'button' => '.psoo-pm-tab[data-view="%s"]',
					'panel'  => '.psoo-pm-panel[data-view="%s"]',
					'tabs'   => array(
						'apps'       => __( 'Accounts', 'gend-society' ),
						'rfp'        => __( 'Request For Proposal', 'gend-society' ),
						'tasks'      => __( 'Active Contracts', 'gend-society' ),
						'unassigned' => __( 'Unassigned', 'gend-society' ),
					),
					'attr'   => 'data-view',
				),
			),
			'presets'    => 'projects',
			'blocks'     => array( 'team-dashboard', 'dash-hero', 'dash-tabs', 'vendor-section', 'pm-section', 'dash-kpis', 'group-app-section' ),
		),
		'careers'  => array(
			'title'      => __( 'Careers & Jobs', 'gend-society' ),
			'intro'      => __( 'The careers page and its Talk Flows sections: the heading, open roles, partner programmes, application status and forms. Edit the page layout to arrange them; each section has its own settings.', 'gend-society' ),
			'pages'      => array(
				array( 'page-jobs', __( 'Careers & jobs page', 'gend-society' ), 'em_careers' ),
			),
			'dashboards' => array(),
			'blocks'     => array( 'careers-hero', 'careers-roles', 'application-status', 'talk-flows-chat-form', 'talk-flows-form' ),
		),
		'sales'    => array(
			'title'      => __( 'Affiliate Pages', 'gend-society' ),
			'intro'      => __( 'Everything the affiliate dashboard shows, on one page: its style, its page layout and its tabs (order, names and which ones show).', 'gend-society' ),
			'pages'      => array(
				array( 'page-affiliate-dashboard', __( 'Affiliate dashboard page', 'gend-society' ), 'affiliate_sales_dashboard' ),
			),
			'dashboards' => array(
				array(
					'tag'    => 'affiliate_sales_dashboard',
					'title'  => __( 'Affiliate dashboard tabs', 'gend-society' ),
					'button' => '[data-aas-tab="%s"]',
					'panel'  => '[data-aas-panel="%s"]',
					'tabs'   => array(
						'referral-sales' => __( 'Tracking', 'gend-society' ),
						'sales-team'     => __( 'Sales Team', 'gend-society' ),
						'payments'       => __( 'Payments', 'gend-society' ),
					),
					'attr'   => 'data-aas-tab',
				),
			),
			'presets'    => 'sales',
		),
		'account'  => array(
			'title'      => __( 'My Account', 'gend-society' ),
			'intro'      => __( 'Everything My Account shows, on one page: its page layout, and its menu (order, names, which pages show, and each page’s own design).', 'gend-society' ),
			'pages'      => array(
				array( 'page-wc-account', __( 'My Account page', 'gend-society' ), 'woocommerce_my_account' ),
			),
			'dashboards' => array(),
			'wc'         => true,
			'look'       => 'woocommerce_my_account',
		),
	) );
}

/** Every configured dashboard by tag. */
function gend_society_dp_dashboards() {
	$out = array();
	foreach ( gend_society_dp_areas() as $area ) {
		foreach ( $area['dashboards'] as $d ) {
			$out[ $d['tag'] ] = $d;
		}
	}
	return $out;
}

/** Saved tab choices for a tag: [ order => keys[], tabs => key => [ label, hidden ] ]. */
function gend_society_dp_get( $tag ) {
	$all = get_option( GEND_SOCIETY_DP_OPTION, array() );
	$s   = is_array( $all ) && isset( $all[ $tag ] ) && is_array( $all[ $tag ] ) ? $all[ $tag ] : array();
	return wp_parse_args(
		$s,
		array(
			'order' => array(),
			'tabs'  => array(),
		)
	);
}

// The tab choices on the dashboards' own output (shortcodes and live blocks alike).
add_filter(
	'do_shortcode_tag',
	static function ( $output, $tag ) {
		if ( ! is_string( $output ) || '' === $output ) {
			return $output;
		}
		$all = get_option( GEND_SOCIETY_DP_OPTION, array() );
		if ( empty( $all[ $tag ] ) ) {
			return $output;
		}
		$dash = gend_society_dp_dashboards();
		return isset( $dash[ $tag ] ) ? gend_society_dp_apply( $output, $dash[ $tag ], gend_society_dp_get( $tag ) ) : $output;
	},
	25,
	2
);

/**
 * Applies a dashboard's tab choices to its output.
 *
 * @param string $html Dashboard output.
 * @param array  $d    Dashboard config.
 * @param array  $s    Saved choices.
 * @return string
 */
function gend_society_dp_apply( $html, $d, $s ) {
	$scope = 'gs-dt-' . sanitize_html_class( $d['tag'] );
	$css   = '';
	$hide  = array();
	foreach ( $d['tabs'] as $key => $default ) {
		$t = isset( $s['tabs'][ $key ] ) ? (array) $s['tabs'][ $key ] : array();
		if ( ! empty( $t['hidden'] ) ) {
			$hide[] = '.' . $scope . ' ' . sprintf( $d['button'], $key );
			$hide[] = '.' . $scope . ' ' . sprintf( $d['panel'], $key );
		}
		$label = isset( $t['label'] ) ? trim( (string) $t['label'] ) : '';
		if ( '' !== $label ) {
			// The button's label is its last text (after any icon), or its label span.
			$html = preg_replace_callback(
				'#(<button\b[^>]*\b' . preg_quote( $d['attr'], '#' ) . '="' . preg_quote( $key, '#' ) . '"[^>]*>)(.*?)(</button>)#s',
				static function ( $m ) use ( $label ) {
					$inner = $m[2];
					if ( preg_match( '#(<span[^>]*class="[^"]*tab-label[^"]*"[^>]*>)[^<]*(</span>)#', $inner ) ) {
						$inner = preg_replace( '#(<span[^>]*class="[^"]*tab-label[^"]*"[^>]*>)[^<]*(</span>)#', '${1}' . esc_html( $label ) . '${2}', $inner, 1 );
					} else {
						$inner = preg_replace( '#(^|>)([^<>]*\S[^<>]*)(\s*)$#s', '${1}' . esc_html( $label ) . '${3}', $inner, 1 );
					}
					return $m[1] . $inner . $m[3];
				},
				$html
			);
		}
	}
	if ( $hide ) {
		$css .= implode( ',', $hide ) . '{display:none!important}';
	}
	// Order: the tab buttons are moved in the HTML itself (a tab bar is not always a flex row, so CSS order
	// would not apply). Only the first run of adjacent tab buttons - the tab bar - is reordered.
	$order = array_values( array_filter( (array) $s['order'], static function ( $k ) use ( $d ) {
		return isset( $d['tabs'][ $k ] );
	} ) );
	if ( $order && preg_match_all( '#<button\b[^>]*\b' . preg_quote( $d['attr'], '#' ) . '="([a-z0-9-]+)"[^>]*>.*?</button>#s', $html, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		$run = array();
		foreach ( $mm as $m ) {
			$start = $m[0][1];
			if ( $run ) {
				$last = end( $run );
				if ( '' !== trim( substr( $html, $last['end'], $start - $last['end'] ) ) ) {
					break;
				}
			}
			$run[] = array(
				'key'   => $m[1][0],
				'html'  => $m[0][0],
				'start' => $start,
				'end'   => $start + strlen( $m[0][0] ),
			);
		}
		if ( count( $run ) > 1 ) {
			$sorted = $run;
			usort(
				$sorted,
				static function ( $a, $b ) use ( $order, $run ) {
					$ia = array_search( $a['key'], $order, true );
					$ib = array_search( $b['key'], $order, true );
					$ia = false === $ia ? 100 + array_search( $a, $run, true ) : $ia;
					$ib = false === $ib ? 100 + array_search( $b, $run, true ) : $ib;
					return $ia - $ib;
				}
			);
			$first = $run[0]['start'];
			$end   = $run[ count( $run ) - 1 ]['end'];
			$html  = substr( $html, 0, $first ) . implode( "\n", wp_list_pluck( $sorted, 'html' ) ) . substr( $html, $end );
		}
	}
	$out = '<div class="' . esc_attr( $scope ) . '" style="display:contents">' . $html . '</div>';
	if ( '' !== $css ) {
		$out .= '<style>' . $css . '</style>'; // phpcs:ignore -- built from fixed selectors and sanitised keys.
	}
	if ( $hide ) {
		// A hidden tab may be the one that opens first: open the first one still shown.
		$out .= '<script>(function(){var w=document.currentScript.previousElementSibling;while(w&&!w.classList.contains("' . esc_js( $scope ) . '")){w=w.previousElementSibling;}if(!w){return;}var b=[].slice.call(w.querySelectorAll("[role=tab],.psoo-pm-tab,.aas-dashboard-tab,.gend-wallet__tab"));var a=b.filter(function(x){return/\bis-active\b|--active/.test(x.className)||x.getAttribute("aria-selected")==="true";})[0];if(a&&a.offsetParent===null){var n=b.filter(function(x){return x.offsetParent!==null;})[0];if(n){n.click();}}})();</script>';
	}
	return $out;
}

// My Account: the menu's order, names and hidden pages (WooCommerce's own menu).
add_filter(
	'woocommerce_account_menu_items',
	static function ( $items ) {
		if ( ! is_array( $items ) || ! empty( $GLOBALS['gend_society_scx_reading_wc_menu'] ) || ! empty( $GLOBALS['gend_society_dp_reading'] ) ) {
			return $items;
		}
		$s = gend_society_dp_get( 'woocommerce_my_account' );
		if ( ! $s['order'] && ! $s['tabs'] ) {
			return $items;
		}
		foreach ( $s['tabs'] as $ep => $t ) {
			if ( ! isset( $items[ $ep ] ) ) {
				continue;
			}
			if ( ! empty( $t['hidden'] ) && 'customer-logout' !== $ep ) {
				unset( $items[ $ep ] );
			} elseif ( ! empty( $t['label'] ) ) {
				$items[ $ep ] = $t['label'];
			}
		}
		$sorted = array();
		foreach ( (array) $s['order'] as $ep ) {
			if ( isset( $items[ $ep ] ) ) {
				$sorted[ $ep ] = $items[ $ep ];
			}
		}
		return $sorted + $items;
	},
	10001
);

add_action( 'rest_api_init', 'gend_society_dp_rest' );
/** REST: an area's panel data; saving a dashboard's tabs. */
function gend_society_dp_rest() {
	$can = static function () {
		return current_user_can( 'edit_theme_options' );
	};
	register_rest_route(
		'gend-society/v1',
		'/dashboard-pages/(?P<area>[a-z]+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'gend_society_dp_rest_get',
			'permission_callback' => $can,
		)
	);
	register_rest_route(
		'gend-society/v1',
		'/dashboard-pages/tabs',
		array(
			'methods'             => 'POST',
			'callback'            => 'gend_society_dp_rest_tabs',
			'permission_callback' => $can,
		)
	);
}

/**
 * Pages (posts) that show a feature, by its shortcode or its live block.
 *
 * @param string $tag Feature tag.
 * @return array[]
 */
function gend_society_dp_used_by( $tag ) {
	global $wpdb;
	$block = function_exists( 'gend_society_lb_block_for_tag' ) ? gend_society_lb_block_for_tag( $tag ) : '';
	$where = $wpdb->prepare( 'post_content LIKE %s', '%[' . $wpdb->esc_like( $tag ) . '%' );
	if ( $block ) {
		$where .= $wpdb->prepare( ' OR post_content LIKE %s', '%wp:' . $wpdb->esc_like( $block ) . '%' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- editor-only lookup; parts prepared above.
	$rows = $wpdb->get_results( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( {$where} ) ORDER BY post_modified DESC LIMIT 12" );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[] = array(
			'id'      => (int) $r->ID,
			'title'   => $r->post_title,
			'url'     => get_permalink( $r->ID ),
			'editUrl' => admin_url( 'post.php?post=' . (int) $r->ID . '&action=edit&gs_studio_embed=1' ),
		);
	}
	return $out;
}

/**
 * GET an area.
 *
 * @param WP_REST_Request $r Request.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_dp_rest_get( WP_REST_Request $r ) {
	$areas = gend_society_dp_areas();
	$key   = (string) $r['area'];
	if ( ! isset( $areas[ $key ] ) ) {
		return new WP_Error( 'gs_dp_area', __( 'Unknown area.', 'gend-society' ), array( 'status' => 404 ) );
	}
	$area  = $areas[ $key ];
	$pages = array();
	foreach ( $area['pages'] as $p ) {
		list( $slug, $title, $tag ) = $p;
		$tpl = null;
		foreach ( get_block_templates( array( 'slug__in' => array( $slug ) ), 'wp_template' ) as $t ) {
			$tpl = $t;
		}
		if ( ! $tpl ) {
			continue;
		}
		$used    = apply_filters( 'gend_society_dp_page_used_by', gend_society_dp_used_by( $tag ), $tag );
		$pages[] = array(
			'slug'       => $slug,
			'title'      => $title,
			'customised' => 'custom' === $tpl->source,
			'usedBy'     => $used,
			'previewUrl' => $used ? $used[0]['url'] : add_query_arg( 'gs_studio_shortcode', $tag, home_url( '/' ) ),
			'editUrl'    => admin_url( 'site-editor.php?p=/wp_template/' . $tpl->id . '&canvas=edit&gs_studio_embed=1' ),
		);
	}
	$dash = array();
	foreach ( $area['dashboards'] as $d ) {
		if ( empty( $d['noPages'] ) && ! shortcode_exists( $d['tag'] ) ) { // noPages: tabs drawn by a script (project workspace).
			continue;
		}
		$s    = gend_society_dp_get( $d['tag'] );
		$keys = array_keys( $d['tabs'] );
		usort(
			$keys,
			static function ( $a, $b ) use ( $s ) {
				$ia = array_search( $a, (array) $s['order'], true );
				$ib = array_search( $b, (array) $s['order'], true );
				return ( false === $ia ? 99 : $ia ) - ( false === $ib ? 99 : $ib );
			}
		);
		$tabs = array();
		foreach ( $keys as $k ) {
			$t      = isset( $s['tabs'][ $k ] ) ? (array) $s['tabs'][ $k ] : array();
			$tabs[] = array(
				'key'          => $k,
				'defaultLabel' => $d['tabs'][ $k ],
				'label'        => isset( $t['label'] ) ? (string) $t['label'] : '',
				'hidden'       => ! empty( $t['hidden'] ),
			);
		}
		$dash[] = array(
			'tag'     => $d['tag'],
			'title'   => $d['title'],
			'tabs'    => $tabs,
			'noPages' => ! empty( $d['noPages'] ),
		);
	}
	$out = array(
		'title'      => $area['title'],
		'intro'      => $area['intro'],
		'pages'      => $pages,
		'dashboards' => $dash,
		'links'      => isset( $area['links'] ) ? array_map(
			static function ( $l ) {
				return array(
					'title' => $l[0],
					'blurb' => $l[1],
					'url'   => $l[2],
				);
			},
			$area['links']
		) : array(),
		'presets'    => isset( $area['presets'] ) ? $area['presets'] : '',
		'blocks'     => gend_society_dp_blocks( isset( $area['blocks'] ) ? $area['blocks'] : array() ),
		'look'       => isset( $area['look'] ) ? $area['look'] : '',
	);
	if ( ! empty( $area['wc'] ) && function_exists( 'wc_get_account_menu_items' ) ) {
		$GLOBALS['gend_society_dp_reading'] = true;
		$builtin                            = function_exists( 'gend_society_scx_wc_menu_items' ) ? gend_society_scx_wc_menu_items() : wc_get_account_menu_items();
		$GLOBALS['gend_society_dp_reading'] = false;
		$eps   = gend_society_chat_tools_rest_json_safe( 'GET', '/gend-society/v1/studio/wc-account-endpoints' );
		$byep  = array();
		foreach ( isset( $eps['endpoints'] ) ? (array) $eps['endpoints'] : array() as $e ) {
			$byep[ $e['endpoint'] ] = $e;
		}
		$s    = gend_society_dp_get( 'woocommerce_my_account' );
		$keys = array_keys( $builtin );
		usort(
			$keys,
			static function ( $a, $b ) use ( $s, $keys ) {
				$ia = array_search( $a, (array) $s['order'], true );
				$ib = array_search( $b, (array) $s['order'], true );
				return ( false === $ia ? 99 + array_search( $a, $keys, true ) : $ia ) - ( false === $ib ? 99 + array_search( $b, $keys, true ) : $ib );
			}
		);
		$menu = array();
		foreach ( $keys as $ep ) {
			$t      = isset( $s['tabs'][ $ep ] ) ? (array) $s['tabs'][ $ep ] : array();
			$e      = isset( $byep[ $ep ] ) ? $byep[ $ep ] : array();
			$menu[] = array(
				'key'          => $ep,
				'defaultLabel' => wp_strip_all_tags( (string) $builtin[ $ep ] ),
				'label'        => isset( $t['label'] ) ? (string) $t['label'] : '',
				'hidden'       => ! empty( $t['hidden'] ),
				'canEdit'      => ! empty( $e['canEdit'] ),
				'customised'   => ! empty( $e['customized'] ),
				'editUrl'      => isset( $e['editUrl'] ) ? (string) $e['editUrl'] : '',
				'locked'       => 'customer-logout' === $ep,
			);
		}
		$out['wcMenu'] = $menu;
	}
	/**
	 * An area's panel data (inc/dashboard-builder.php adds the custom dashboards and popups to Project Pages).
	 *
	 * @param array  $out Data.
	 * @param string $key Area.
	 */
	return rest_ensure_response( apply_filters( 'gend_society_dp_area_data', $out, $key ) );
}

/**
 * The blocks an area offers (title, what it shows), for the panel's Blocks section.
 *
 * @param string[] $slugs Live block slugs.
 * @return array[]
 */
function gend_society_dp_blocks( $slugs ) {
	$reg  = function_exists( 'gend_society_lb_registry' ) ? gend_society_lb_registry() : array();
	$info = function_exists( 'gend_society_studio_shortcodes' ) ? gend_society_studio_shortcodes() : array();
	$out  = array();
	foreach ( $slugs as $slug ) {
		if ( ! isset( $reg[ $slug ] ) ) {
			continue;
		}
		$tag   = $reg[ $slug ]['tag'];
		$out[] = array(
			'block' => 'gend-society/live-' . $slug,
			'tag'   => $tag,
			'title' => isset( $info[ $tag ]['label'] ) ? $info[ $tag ]['label'] : $slug,
			'about' => isset( $info[ $tag ]['description'] ) ? $info[ $tag ]['description'] : '',
		);
	}
	return $out;
}

/** Internal REST GET without the chat tools file. */
function gend_society_chat_tools_rest_json_safe( $method, $route ) {
	$res = rest_do_request( new WP_REST_Request( $method, $route ) );
	if ( $res->is_error() ) {
		return array();
	}
	$data = $res->get_data();
	return is_object( $data ) ? (array) $data : (array) $data;
}

/**
 * POST a dashboard's tabs: tag, tabs [ { key, label, hidden } ] in order.
 *
 * @param WP_REST_Request $r Request.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_dp_rest_tabs( WP_REST_Request $r ) {
	$tag  = sanitize_key( (string) $r->get_param( 'tag' ) );
	$dash = gend_society_dp_dashboards();
	if ( 'woocommerce_my_account' !== $tag && ! isset( $dash[ $tag ] ) ) {
		return new WP_Error( 'gs_dp_tag', __( 'Unknown dashboard.', 'gend-society' ), array( 'status' => 400 ) );
	}
	$order = array();
	$tabs  = array();
	foreach ( (array) $r->get_param( 'tabs' ) as $t ) {
		$k = isset( $t['key'] ) ? sanitize_key( (string) $t['key'] ) : '';
		if ( '' === $k || ( isset( $dash[ $tag ] ) && ! isset( $dash[ $tag ]['tabs'][ $k ] ) ) ) {
			continue;
		}
		$order[] = $k;
		$label   = isset( $t['label'] ) ? mb_substr( trim( wp_strip_all_tags( (string) $t['label'] ) ), 0, 60 ) : '';
		$hidden  = ! empty( $t['hidden'] ) && 'customer-logout' !== $k;
		if ( '' !== $label || $hidden ) {
			$tabs[ $k ] = array_filter(
				array(
					'label'  => $label,
					'hidden' => $hidden,
				)
			);
		}
	}
	$all         = get_option( GEND_SOCIETY_DP_OPTION, array() );
	$all         = is_array( $all ) ? $all : array();
	$all[ $tag ] = array(
		'order' => $order,
		'tabs'  => $tabs,
	);
	update_option( GEND_SOCIETY_DP_OPTION, $all, true );
	return rest_ensure_response( array( 'saved' => true ) );
}
